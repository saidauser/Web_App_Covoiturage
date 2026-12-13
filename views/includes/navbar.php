<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/Database.php';

$isLogged = !empty($_SESSION['user_id']);
$userId   = $isLogged ? (int) $_SESSION['user_id'] : 0;
$role     = $_SESSION['role'] ?? '';

// 1. VALEURS DE SECOURS (Si aucun utilisateur n'est connecté)
$userName      = 'Mon Compte';
$userPhoto     = 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=80&q=80';
$co2Saved      = 0.0;
$unreadCount   = 0;
$notifications = [];

// 2. SI CONNECTÉ : CHARGEMENT 100% RÉEL DEPUIS MYSQL
if ($isLogged && $userId > 0) {
    $db = Database::getInstance();

    // A. Récupération du vrai nom, prénom et photo de la table `users`
    $stmtUser = $db->prepare("SELECT nom, prenom, photo, role FROM users WHERE id = :id LIMIT 1");
    $stmtUser->execute([':id' => $userId]);
    $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

    if ($userRow) {
        $role = $userRow['role'] ?: $role;
        $_SESSION['role'] = $role;

        $prenom = $userRow['prenom'] ?? '';
        $nom    = $userRow['nom'] ?? '';
        $userName = trim($prenom . ' ' . $nom) ?: 'Mon Compte';

        // B. SYNCHRONISATION DIRECTE DE LA PHOTO SANS BLOCAGE file_exists
        if (!empty($userRow['photo'])) {
            if (filter_var($userRow['photo'], FILTER_VALIDATE_URL)) {
                $userPhoto = $userRow['photo'];
            } else {
                // Utilise le dossier réel où ta photo a été enregistrée
                $userPhoto = '/Web_App_Covoiturage/uploads/avatars/' . rawurlencode($userRow['photo']);
            }
        }
    }

    // C. Le badge CO2 concerne les passagers ; le conducteur consulte ses avis sur son profil.
    if ($role === 'passenger') {
        $stmtCo2 = $db->prepare("SELECT co2_economise_total FROM passengers WHERE user_id = :id LIMIT 1");
        $stmtCo2->execute([':id' => $userId]);
        $co2Saved = (float) ($stmtCo2->fetchColumn() ?: 0.0);
    }

    // D. Récupération des notifications
    if (file_exists(__DIR__ . '/../../controllers/NotificationController.php')) {
        require_once __DIR__ . '/../../controllers/NotificationController.php';
        $notifCtrl = new NotificationController();
        $notifData = $notifCtrl->getNavbarData(5);
        $unreadCount = $notifData['unreadCount'] ?? 0;
        $notifications = $notifData['notifications'] ?? [];
    }
}

// Détection dynamique et automatique de la page actuelle
$currentPage = basename($_SERVER['SCRIPT_NAME']);

if (!function_exists('activeClass')) {
    function activeClass(bool $condition): string {
        return $condition ? 'active-pill fw-bold' : 'text-secondary hover-pill fw-semibold';
    }
}
?>

<header class="container pt-3">
    <nav class="navbar navbar-expand-lg bg-white rounded-pill shadow-sm px-4 py-2 border position-relative" style="border-color: #edf2ed !important;">
        
        <!-- 1. LE VRAI LOGO AVEC L'ÉCLAIR BLANC SVG -->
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
            
            <!-- 2. LIENS DYNAMIQUES AVEC DÉTECTION DU CLIC / DE LA PAGE ACTUELLE -->
            <ul class="navbar-nav me-auto align-items-lg-center gap-1">
                

                <!-- A. SI L'UTILISATEUR EST UN PASSAGER -->
                <?php if ($isLogged && $role === 'passenger'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'search.php' || $currentPage === 'ride-details.php') ?>" 
                           href="/Web_App_Covoiturage/views/passenger/search.php">
                            Trouver un trajet
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'my-bookings.php') ?>" 
                           href="/Web_App_Covoiturage/views/passenger/my-bookings.php">
                            Mes réservations
                        </a>
                    </li>

                <!-- B. SI L'UTILISATEUR EST UN CONDUCTEUR -->
                <?php elseif ($isLogged && $role === 'driver'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'DriverController.php' || $currentPage === 'dashboard.php') ?>"
                           href="/Web_App_Covoiturage/controllers/DriverController.php">
                            Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'publish-ride.php') ?>" 
                           href="/Web_App_Covoiturage/views/driver/publish-ride.php">
                            Publier un trajet
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'vehicles.php') ?>" 
                           href="/Web_App_Covoiturage/views/driver/vehicles.php">
                            Mes véhicules
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'ride-requests.php') ?>" 
                           href="/Web_App_Covoiturage/views/driver/ride-requests.php">
                            Demandes reçues
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'validate-pin.php') ?>"
                           href="/Web_App_Covoiturage/views/driver/validate-pin.php">
                            Valider PIN
                        </a>
                    </li>

                <!-- C. SI L'UTILISATEUR EST UN ADMINISTRATEUR -->
                <?php elseif ($isLogged && $role === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'dashboard.php') ?>" 
                           href="/Web_App_Covoiturage/views/admin/dashboard.php">
                            Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'verify-drivers.php') ?>" 
                           href="/Web_App_Covoiturage/views/admin/verify-drivers.php">
                            Vérifier permis
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'users.php') ?>" 
                           href="/Web_App_Covoiturage/views/admin/users.php">
                            Utilisateurs
                        </a>
                    </li>

                <!-- D. SI VISITEUR NON CONNECTÉ -->
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'search.php') ?>" 
                           href="/Web_App_Covoiturage/views/passenger/search.php">
                            Trajets
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === 'publish-ride.php') ?>" 
                           href="/Web_App_Covoiturage/views/driver/publish-ride.php">
                            Offrir un trajet
                        </a>
                    </li>
                <?php endif; ?>

                <?php
// Détermination dynamique de la page d'aide selon le rôle connecté
$helpUrl = "/Web_App_Covoiturage/index.php#how-it-works"; // Par défaut (visiteur)
if ($isLogged) {
    if ($role === 'passenger') {
        $helpUrl = "/Web_App_Covoiturage/views/pages/help-passenger.php";
    } elseif ($role === 'driver') {
        $helpUrl = "/Web_App_Covoiturage/views/pages/help-driver.php";
    } elseif ($role === 'admin') {
        $helpUrl = "/Web_App_Covoiturage/views/pages/help-admin.php";
    }
}
?>
<li class="nav-item">
    <a class="nav-link px-3 py-1 rounded-pill <?= activeClass($currentPage === basename($helpUrl)) ?>" 
       href="<?= $helpUrl ?>">
        <i ></i> Guide &amp; Démo
    </a>
</li>
            </ul>

            <!-- 3. ACTIONS À DROITE : CO2, CLOCHE & PROFIL DYNAMIQUES -->
            <div class="d-flex align-items-center gap-3 ms-auto mt-3 mt-lg-0">
                
                <?php if ($isLogged): ?>
                    <!-- Le CO2 économisé concerne uniquement les passagers. -->
                    <?php if ($role === 'passenger'): ?>
                        <div class="d-none d-md-flex align-items-center gap-2 px-3 py-1 rounded-pill" style="background: #e8f5e9; border: 1px solid #c8e6c9;">
                            <span class="small fw-bold text-success">+<?= number_format((float) $co2Saved, 1, ',', ' ') ?> kg CO₂</span>
                        </div>
                    <?php endif; ?>

                    <!-- Cloche de Notifications Interactive -->
                    <div class="dropdown">
                        <a href="#" class="btn btn-light rounded-circle p-2 border position-relative d-flex align-items-center justify-content-center shadow-none" 
                           style="width: 38px; height: 38px;" 
                           data-bs-toggle="dropdown" aria-expanded="false">
                            
                            <i class="bi bi-bell text-secondary"></i>
                            
                            <?php if ($unreadCount > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-white rounded-circle">
                                    <span class="visually-hidden">Nouvelles notifications</span>
                                </span>
                            <?php endif; ?>
                        </a>

                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2 mt-2" style="width: 300px;">
                            <li class="px-3 py-2 fw-bold border-bottom small">Notifications</li>
                            
                            <?php if (empty($notifications)): ?>
                                <li class="px-3 py-3 text-muted text-center small">Aucune notification</li>
                            <?php else: ?>
                                <?php foreach ($notifications as $notif): ?>
                                    <li class="dropdown-item p-2 small <?= $notif['is_read'] ? 'bg-white' : 'bg-light' ?>" style="white-space: normal;">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($notif['titre']) ?></div>
                                        <div class="text-secondary" style="font-size: 0.75rem;"><?= htmlspecialchars($notif['message']) ?></div>
                                        <time class="text-muted d-block mt-1" style="font-size: 0.7rem;" datetime="<?= htmlspecialchars((string) $notif['created_at'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= !empty($notif['created_at']) && strtotime((string) $notif['created_at']) ? htmlspecialchars(date('d/m/Y à H:i', strtotime((string) $notif['created_at'])), ENT_QUOTES, 'UTF-8') : 'Date inconnue' ?>
                                        </time>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($role === 'driver' || $role === 'passenger'): ?>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li>
                                    <a class="dropdown-item rounded-3 small py-2 text-success fw-semibold"
                                       href="<?= $role === 'driver'
                                           ? '/Web_App_Covoiturage/controllers/DriverNotificationController.php'
                                           : '/Web_App_Covoiturage/controllers/PassengerNotificationController.php' ?>">
                                        <i class="bi bi-gear me-2" aria-hidden="true"></i>Gérer mes notifications
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <!-- Menu Profil Déroulant avec Vrai Nom et Vraie Photo -->
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-2 text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                            <img src="<?= htmlspecialchars($userPhoto, ENT_QUOTES, 'UTF-8') ?>" 
                                 class="rounded-circle border border-2 border-success" 
                                 style="width: 38px; height: 38px; object-fit: cover;" alt="Profil">
                            <span class="fw-bold small text-dark d-none d-xl-inline"><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2 mt-2">
                            <li><a class="dropdown-item rounded-3 small py-2" href="/Web_App_Covoiturage/views/profile/index.php"><i class="bi bi-person me-2"></i>Mon Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item rounded-3 small py-2 text-danger" href="/Web_App_Covoiturage/controllers/AuthController.php?action=logout"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
                        </ul>
                    </div>

                <?php else: ?>
                    <a href="/Web_App_Covoiturage/views/auth/login.php" class="btn btn-outline-secondary rounded-pill px-4 btn-sm fw-bold">Connexion</a>
                    <a href="/Web_App_Covoiturage/views/auth/register.php" class="btn text-white rounded-pill px-4 btn-sm fw-bold" style="background-color: #14532d;">Inscription</a>
                <?php endif; ?>

            </div>

        </div>
    </nav>
</header>

<style>
/* Style actif vert pastel doux InDrive */
.active-pill {
    background-color: #e8f5e9 !important;
    color: #14532d !important;
}

/* Style au survol pour les boutons inactifs */
.hover-pill:hover {
    color: #14532d !important;
    background-color: #f8faf8;
}
</style>