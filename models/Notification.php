<?php

require_once __DIR__ . '/../config/Database.php';

class Notification {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function create(int $userId, string $titre, string$message, string $type = 'alerte'): bool {$allowedTypes = ['alerte', 'offre', 'rappel', 'annulation'];
        if (!in_array($type, $allowedTypes, true)) {$type = 'alerte';
        }

        $sql = "INSERT INTO notifications (user_id, titre, message, type_notification, is_read)
                VALUES (:user_id, :titre, :message, :type_notification, 0)";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':user_id'           => $userId,
            ':titre'             => trim($titre),
            ':message'           => trim($message),
            ':type_notification' => $type,
        ]);
    }

    public function getUnreadCount(int $userId): int {$sql = "SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' =>$userId]);

        return (int) $stmt->fetchColumn();
    }

    public function getLatestByUser(int $userId, int $limit = 10): array {$safeLimit = max(1, min(50, $limit));$sql = "SELECT id, titre, message, type_notification, is_read, created_at
                FROM notifications
                WHERE user_id = :user_id
                ORDER BY created_at DESC
                LIMIT :limit";
        $stmt =$this->db->prepare($sql);$stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);$stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);$stmt->execute();

        return $stmt->fetchAll();
    }

    public function getTypesByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT DISTINCT type_notification
             FROM notifications
             WHERE user_id = :user_id
             ORDER BY type_notification ASC'
        );
        $stmt->execute([':user_id' => $userId]);

        return array_column($stmt->fetchAll(), 'type_notification');
    }

    public function getPageForUser(
        int $userId,
        string $status,
        string $type,
        string $search,
        string $sort,
        int $limit,
        int $offset
    ): array {
        [$where, $params] = $this->buildUserFilters($userId, $status, $type, $search);
        $order = $sort === 'oldest' ? 'ASC' : 'DESC';

        $listSql = 'SELECT id, titre, message, type_notification, is_read, created_at
                    FROM notifications
                    WHERE ' . $where . '
                    ORDER BY created_at ' . $order . ', id ' . $order . '
                    LIMIT :limit OFFSET :offset';
        $listStmt = $this->db->prepare($listSql);
        foreach ($params as $key => $value) {
            $listStmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $listStmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $listStmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $listStmt->execute();

        $countStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM notifications WHERE ' . $where
        );
        $countStmt->execute($params);

        return [
            'notifications' => $listStmt->fetchAll(),
            'total' => (int) $countStmt->fetchColumn(),
        ];
    }

    public function deleteForUser(int $notificationId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM notifications WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':id' => $notificationId,
            ':user_id' => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    private function buildUserFilters(
        int $userId,
        string $status,
        string $type,
        string $search
    ): array {
        $conditions = ['user_id = :user_id'];
        $params = [':user_id' => $userId];

        if ($status === 'unread') {
            $conditions[] = 'is_read = 0';
        } elseif ($status === 'read') {
            $conditions[] = 'is_read = 1';
        }

        if ($type !== '') {
            $conditions[] = 'type_notification = :type';
            $params[':type'] = $type;
        }

        if ($search !== '') {
            $conditions[] = '(titre LIKE :search_title OR message LIKE :search_message)';
            $searchTerm = '%' . $search . '%';
            $params[':search_title'] = $searchTerm;
            $params[':search_message'] = $searchTerm;
        }

        return [implode(' AND ', $conditions), $params];
    }

    public function markAsRead(int $notificationId, int $userId): bool {$sql = "UPDATE notifications
                SET is_read = 1
                WHERE id = :id AND user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            ':id'      => $notificationId,
            ':user_id' => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function markAllAsRead(int $userId): bool {$sql = "UPDATE notifications
                SET is_read = 1
                WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([':user_id' =>$userId]);
    }
}