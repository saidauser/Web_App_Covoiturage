<?php
declare(strict_types=1);

require_once __DIR__ . '/../views/driver/_init.php';
require_once __DIR__ . '/../models/Notification.php';

if ($driverId < 1) {
    http_response_code(403);
    exit('Accès conducteur requis.');
}

$pageUrl = $base . '/controllers/DriverNotificationController.php';
$allowedStatuses = ['all', 'unread', 'read'];
$status = (string) ($_GET['status'] ?? 'all');
$status = in_array($status, $allowedStatuses, true) ? $status : 'all';
$sort = (string) ($_GET['sort'] ?? 'newest');
$sort = in_array($sort, ['newest', 'oldest'], true) ? $sort : 'newest';
$search = trim(substr((string) ($_GET['q'] ?? ''), 0, 100));
$type = trim(substr((string) ($_GET['type'] ?? ''), 0, 80));
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page !== false ? max(1, $page) : 1;
$perPage = 20;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!driver_csrf_valid(isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null)) {
        http_response_code(403);
        exit('Formulaire expiré ou invalide. Recharge la page.');
    }

    $status = (string) ($_POST['filter_status'] ?? 'all');
    $status = in_array($status, $allowedStatuses, true) ? $status : 'all';
    $sort = (string) ($_POST['filter_sort'] ?? 'newest');
    $sort = in_array($sort, ['newest', 'oldest'], true) ? $sort : 'newest';
    $search = trim(substr((string) ($_POST['filter_q'] ?? ''), 0, 100));
    $type = trim(substr((string) ($_POST['filter_type'] ?? ''), 0, 80));
    $page = filter_var($_POST['filter_page'] ?? 1, FILTER_VALIDATE_INT);
    $page = $page !== false ? max(1, $page) : 1;

    try {
        $notificationModel = new Notification();
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'mark_all_read') {
            $notificationModel->markAllAsRead($driverId);
            driver_set_flash('success', 'Toutes les notifications ont été marquées comme lues.');
        } elseif (in_array($action, ['mark_read', 'delete'], true)) {
            $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
            if ($notificationId === false || $notificationId < 1) {
                http_response_code(400);
                exit('Identifiant de notification invalide.');
            }

            if ($action === 'mark_read') {
                if ($notificationModel->markAsRead($notificationId, $driverId)) {
                    driver_set_flash('success', 'Notification marquée comme lue.');
                } else {
                    driver_set_flash('error', 'Cette notification est introuvable ou déjà lue.');
                }
            } elseif ($notificationModel->deleteForUser($notificationId, $driverId)) {
                driver_set_flash('success', 'Notification supprimée.');
            } else {
                driver_set_flash('error', 'Cette notification est introuvable.');
            }
        } else {
            http_response_code(400);
            exit('Action de notification invalide.');
        }
    } catch (PDOException $exception) {
        error_log('Driver notification action error: ' . $exception->getMessage());
        driver_set_flash('error', 'Impossible de modifier la notification. Réessaie plus tard.');
    }

    $query = http_build_query([
        'status' => $status,
        'sort' => $sort,
        'q' => $search,
        'type' => $type,
        'page' => $page,
    ]);
    header('Location: ' . $pageUrl . '?' . $query, true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Méthode HTTP non autorisée.');
}

try {
    $notificationModel = new Notification();
    $types = $notificationModel->getTypesByUser($driverId);
    if ($type !== '' && !in_array($type, $types, true)) {
        $type = '';
    }

    $result = $notificationModel->getPageForUser(
        $driverId,
        $status,
        $type,
        $search,
        $sort,
        $perPage,
        ($page - 1) * $perPage
    );
    $driverNotifications = $result['notifications'];
    $totalNotifications = $result['total'];
    $totalPages = max(1, (int) ceil($totalNotifications / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $result = $notificationModel->getPageForUser(
            $driverId,
            $status,
            $type,
            $search,
            $sort,
            $perPage,
            ($page - 1) * $perPage
        );
        $driverNotifications = $result['notifications'];
    }
    $unreadCount = $notificationModel->getUnreadCount($driverId);
} catch (PDOException $exception) {
    error_log('Driver notifications read error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les notifications actuellement.');
}

$flash = driver_pull_flash();
require __DIR__ . '/../views/driver/notifications.php';
