<?php

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/_helpers.php';
class NotificationController
{
    private Notification $notificationModel;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $this->notificationModel = new Notification();
    }

    public function getCurrentUserId(): int
    {
        $rawId = $_SESSION['user_id'] ?? ($_SESSION['id'] ?? 0);
        $userId = (int) $rawId;
        return $userId > 0 ? $userId : 0;
    }

    /**
     * Retourne les données nécessaires à la cloche de la navbar.
     */
    public function getNavbarData(int $limit = 5): array
    {
        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return [
                'userId'        => 0,
                'unreadCount'   => 0,
                'notifications' => [],
            ];
        }

        return [
            'userId'        => $userId,
            'unreadCount'   => (int) $this->notificationModel->getUnreadCount($userId),
            'notifications' => $this->notificationModel->getLatestByUser($userId, $limit),
        ];
    }

    /**
     * Marque une notification comme lue si elle appartient bien à l'utilisateur connecté.
     */
    public function markAsRead(int $notificationId, ?string $csrfToken = null): bool
    {
        $userId = $this->getCurrentUserId();
        if ($userId <= 0 || $notificationId <= 0) {
            return false;
        }

        if ($csrfToken !== null) {
            $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
            if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
                return false;
            }
        }

        return (bool) $this->notificationModel->markAsRead($notificationId, $userId);
    }

    /**
     * Marque toutes les notifications de l'utilisateur connecté comme lues.
     */
    public function markAllAsRead(?string $csrfToken = null): bool
    {
        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return false;
        }

        if ($csrfToken !== null) {
            $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
            if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
                return false;
            }
        }

        return (bool) $this->notificationModel->markAllAsRead($userId);
    }

    /**
     * Crée une notification pour un utilisateur cible.
     */
    public function sendNotification(int $targetUserId, string $titre, string $message, string $type = 'info'): bool
    {
        if ($targetUserId <= 0 || trim($titre) === '' || trim($message) === '') {
            return false;
        }

        return (bool) $this->notificationModel->create($targetUserId, $titre, $message, $type);
    }
}