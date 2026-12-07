<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../controllers/NotificationController.php';
require_once __DIR__ . '/../../controllers/AuthController.php';

$notificationController = new NotificationController();
$authController = new AuthController();
$csrfToken = $authController->getCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notif_action'])) {
    $notifAction = (string) $_POST['notif_action'];
    $notifToken = (string) ($_POST['csrf_token'] ?? '');

    if ($notifAction === 'mark_all_read') {
        $notificationController->markAllAsRead($notifToken);
    } elseif ($notifAction === 'mark_read' && isset($_POST['notification_id'])) {
        $notificationController->markAsRead((int) $_POST['notification_id'], $notifToken);
    }

    $currentUri = $_SERVER['REQUEST_URI'] ?? '/Web_App_Covoiturage/index.php';
    $safeRedirect = filter_var($currentUri, FILTER_SANITIZE_URL);
    if (!is_string($safeRedirect) || $safeRedirect === '' || str_starts_with($safeRedirect, '//')) {
        $safeRedirect = '/Web_App_Covoiturage/index.php';
    }
    header('Location: ' . $safeRedirect);
    exit;
}

$navbarNotifData = $notificationController->getNavbarData(5);
$currentNotifUserId = (int) $navbarNotifData['userId'];
$unreadNotificationsCount = (int) $navbarNotifData['unreadCount'];
$latestNotifications = $navbarNotifData['notifications'];

$isLogged = $authController->isAuthenticated();
$userName = $_SESSION['prenom'] ?? $_SESSION['nom'] ?? $_SESSION['user_name'] ?? 'Salma Chraibi';
$co2Saved = $_SESSION['co2_total'] ?? '12.4';
$currentUrl = $_SERVER['REQUEST_URI'] ?? '';
$isHome = strpos($currentUrl, 'index.php') !== false || substr($currentUrl, -1) === '/';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<header class="container pt-3">
    <nav class="navbar navbar-expand-lg bg-white rounded-pill shadow-sm px-4 py-2 border" style="border-color: #edf2ed !important;">
        
        <!-- 1. GAUCHE : LE VRAI LOGO AVEC L'ÉCLAIR BLANC SVG -->
        <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none me-3" href="/Web_App_Covoiturage/index.php">
            <div class="d-inline-flex align-items-center justify-content-center shadow-sm" 
                 style="width: 38px; height: 38px; background-color: #10723a; border-radius: 11px;">
                <svg width="18" height="18" viewBox="0 0 16 16" fill="#ffffff" xmlns="http://www.w3.org/2000/svg">
                    <path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/>
                </svg>
            </div>
            <div class="lh-1">
                <span class="fw-bolder fs-5 text-dark" style="letter-spacing: -0.02em;">InDrive</span>
                <span class="text-secondary small fw-bold d-block" style="font-size: 0.65rem;">Covoiturage</span>
            </div>
        </a>

        <!-- Bouton Menu Mobile -->
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#appNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="appNav">
            
            <!-- 2. MILIEU : UNIQUEMENT LES 2 LIENS COMMUNS À TOUT LE MONDE -->
            <ul class="navbar-nav me-auto align-items-lg-center gap-2">
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 rounded-pill fw-semibold <?= $isHome ? 'active-pill' : 'text-secondary hover-pill' ?>" 
                       href="/Web_App_Covoiturage/index.php">
                        Accueil
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary hover-pill" 
                       href="/Web_App_Covoiturage/index.php#how-it-works">
                        Comment ça marche
                    </a>
                </li>
            </ul>

            <!-- 3. DROITE : BADGE CO2, CLOCHE & PROFIL (POUR TOUS LES UTILISATEURS CONNECTÉS) -->
            <div class="d-flex align-items-center gap-3 mt-3 mt-lg-0">
                
                <?php if ($isLogged): ?>
                    <!-- Badge CO2 Écologique pour tout le monde -->
                    <div class="d-none d-md-flex align-items-center gap-2 px-3 py-1 rounded-pill" style="background: #e8f5e9; border: 1px solid #c8e6c9;">
                        <span class="small fw-bold text-success">+<?= htmlspecialchars((string) $co2Saved, ENT_QUOTES, 'UTF-8') ?> kg CO₂</span>
                    </div>

                    <!-- Cloche de Notifications -->
                    <?php if ($currentNotifUserId > 0): ?>
                        <div class="dropdown">
                            <button type="button"
                                    class="btn btn-light rounded-circle p-2 border position-relative d-flex align-items-center justify-content-center shadow-none"
                                    style="width: 38px; height: 38px;"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false"
                                    aria-label="Notifications">
                                <i class="bi bi-bell text-secondary"></i>
                                <?php if ($unreadNotificationsCount > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                                        <?= $unreadNotificationsCount ?>
                                    </span>
                                <?php endif; ?>
                            </button>

                            <div class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-3 mt-2" style="min-width: 310px;">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold small text-dark">Notifications</span>
                                    <?php if ($unreadNotificationsCount > 0): ?>
                                        <form method="POST" class="m-0">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="notif_action" value="mark_all_read">
                                            <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none" style="color: #10723a;">
                                                Tout marquer lu
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>

                                <?php if (empty($latestNotifications)): ?>
                                    <div class="text-secondary small py-2">Aucune notification pour le moment.</div>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($latestNotifications as $notif): ?>
                                            <?php $isUnread = empty($notif['is_read']) && empty($notif['lu']); ?>
                                            <div class="list-group-item px-0 py-2 <?= $isUnread ? 'fw-semibold' : '' ?>">
                                                <div class="small text-dark">
                                                    <?= htmlspecialchars((string) ($notif['titre'] ?? 'Notification'), ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="small text-secondary">
                                                    <?= htmlspecialchars((string) ($notif['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <?php if ($isUnread && isset($notif['id'])): ?>
                                                    <form method="POST" class="mt-1">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="notif_action" value="mark_read">
                                                        <input type="hidden" name="notification_id" value="<?= (int) $notif['id'] ?>">
                                                        <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none" style="color: #10723a;">
                                                            Marquer comme lu
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Menu Profil Déroulant -->
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-2 text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                            <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=80&q=80" 
                                 class="rounded-circle border border-2 border-success" 
                                 style="width: 38px; height: 38px; object-fit: cover;" alt="Profil">
                            <span class="fw-bold small text-dark d-none d-xl-inline"><?= htmlspecialchars((string) $userName, ENT_QUOTES, 'UTF-8') ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2 mt-2">
                            <li><a class="dropdown-item rounded-3 small py-2" href="/Web_App_Covoiturage/views/profile/index.php"><i class="bi bi-person me-2"></i>Mon Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item rounded-3 small py-2 text-danger" href="/Web_App_Covoiturage/views/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
                        </ul>
                    </div>

                <?php else: ?>
                    <!-- Si visiteur non connecté -->
                    <a href="/Web_App_Covoiturage/views/auth/login.php" class="btn btn-outline-secondary rounded-pill px-4 btn-sm fw-bold">Connexion</a>
                    <a href="/Web_App_Covoiturage/views/auth/register.php" class="btn text-white rounded-pill px-4 btn-sm fw-bold" style="background-color: #14532d;">Inscription</a>
                <?php endif; ?>

            </div>

        </div>
    </nav>
</header>

<style>
.active-pill {
    background-color: #e8f5e9 !important;
    color: #14532d !important;
}
.hover-pill:hover {
    color: #14532d !important;
    background-color: #f8faf8;
}
</style>