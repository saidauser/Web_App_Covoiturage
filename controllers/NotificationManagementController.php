<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$notificationRequiredRole = $notificationRequiredRole ?? '';
$sessionRole = (string) ($_SESSION['role'] ?? '');
if (!in_array($notificationRequiredRole, ['driver', 'passenger'], true)
    || $sessionRole !== $notificationRequiredRole
) {
    http_response_code(403);
    exit('Accès refusé.');
}

if ($notificationRequiredRole === 'driver') {
    require_once __DIR__ . '/../views/driver/_init.php';
    $notificationUserId = $driverId;
    $notificationBackUrl = $base . '/controllers/DriverController.php';
    $notificationBackLabel = 'Tableau de bord';
    $notificationAreaLabel = 'ESPACE CONDUCTEUR';
} else {
    require_once __DIR__ . '/../views/passenger/_init.php';
    $base = defined('BASE_URL') ? BASE_URL : '/Web_App_Covoiturage';
    $notificationUserId = $passengerId;
    $csrf = $csrfToken;
    $notificationBackUrl = $base . '/views/passenger/search.php';
    $notificationBackLabel = 'Rechercher un trajet';
    $notificationAreaLabel = 'ESPACE PASSAGER';
}

$role = $notificationRequiredRole;
require_once __DIR__ . '/../models/Notification.php';

$pageUrl = $base . '/controllers/' . (
    $notificationRequiredRole === 'driver'
        ? 'DriverNotificationController.php'
        : 'PassengerNotificationController.php'
);
$notificationPageDescription = 'Consultez, recherchez et organisez les notifications reçues.';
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
    $submittedToken = $_POST['csrf_token'] ?? null;
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    if (!is_string($submittedToken) || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        http_response_code(403);
        exit('Formulaire expiré ou invalide. Rechargez la page.');
    }

    $status = (string) ($_POST['filter_status'] ?? 'all');
    $status = in_array($status, $allowedStatuses, true) ? $status : 'all';
    $sort = (string) ($_POST['filter_sort'] ?? 'newest');
    $sort = in_array($sort, ['newest', 'oldest'], true) ? $sort : 'newest';
    $search = trim(substr((string) ($_POST['filter_q'] ?? ''), 0, 100));
    $type = trim(substr((string) ($_POST['filter_type'] ?? ''), 0, 80));
    $page = filter_var($_POST['filter_page'] ?? 1, FILTER_VALIDATE_INT);
    $page = $page !== false ? max(1, $page) : 1;

    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, ['mark_all_read', 'mark_read', 'delete'], true)) {
        http_response_code(400);
        exit('Action de notification invalide.');
    }

    try {
        $notificationModel = new Notification();
        if ($action === 'mark_all_read') {
            $notificationModel->markAllAsRead($notificationUserId);
            $_SESSION['flash'] = [
                'type' => 'success',
                'message' => 'Toutes les notifications ont été marquées comme lues.',
            ];
        } else {
            $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
            if ($notificationId === false || $notificationId < 1) {
                http_response_code(400);
                exit('Identifiant de notification invalide.');
            }

            if ($action === 'mark_read') {
                $updated = $notificationModel->markAsRead($notificationId, $notificationUserId);
                $_SESSION['flash'] = $updated
                    ? ['type' => 'success', 'message' => 'Notification marquée comme lue.']
                    : ['type' => 'error', 'message' => 'Cette notification est introuvable ou déjà lue.'];
            } else {
                $deleted = $notificationModel->deleteForUser($notificationId, $notificationUserId);
                $_SESSION['flash'] = $deleted
                    ? ['type' => 'success', 'message' => 'Notification supprimée.']
                    : ['type' => 'error', 'message' => 'Cette notification est introuvable.'];
            }
        }
    } catch (PDOException $exception) {
        error_log('Notification management action error: ' . $exception->getMessage());
        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Impossible de modifier la notification. Réessayez plus tard.',
        ];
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
    $types = $notificationModel->getTypesByUser($notificationUserId);
    if ($type !== '' && !in_array($type, $types, true)) {
        $type = '';
    }

    $result = $notificationModel->getPageForUser(
        $notificationUserId,
        $status,
        $type,
        $search,
        $sort,
        $perPage,
        ($page - 1) * $perPage
    );
    $notificationsForPage = $result['notifications'];
    $totalNotifications = $result['total'];
    $totalPages = max(1, (int) ceil($totalNotifications / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $result = $notificationModel->getPageForUser(
            $notificationUserId,
            $status,
            $type,
            $search,
            $sort,
            $perPage,
            ($page - 1) * $perPage
        );
        $notificationsForPage = $result['notifications'];
    }
    $unreadCount = $notificationModel->getUnreadCount($notificationUserId);
} catch (PDOException $exception) {
    error_log('Notification management read error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les notifications actuellement.');
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require __DIR__ . '/../views/includes/notification-management.php';
