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

    public function markAsRead(int $notificationId, int $userId): bool {$sql = "UPDATE notifications
                SET is_read = 1
                WHERE id = :id AND user_id = :user_id";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':id'      => $notificationId,
            ':user_id' => $userId,
        ]);
    }

    public function markAllAsRead(int $userId): bool {$sql = "UPDATE notifications
                SET is_read = 1
                WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([':user_id' =>$userId]);
    }
}