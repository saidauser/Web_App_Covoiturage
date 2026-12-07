<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isLogged = !empty($_SESSION['user_id']);
$userName = $_SESSION['prenom'] ?? $_SESSION['nom'] ?? 'Salma Chraibi';
$co2Saved = $_SESSION['co2_total'] ?? '12.4';
$currentUrl = $_SERVER['REQUEST_URI'];
$isHome = strpos($currentUrl, 'index.php') !== false || substr($currentUrl, -1) === '/';
?>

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
                        <span class="small fw-bold text-success">+<?= htmlspecialchars($co2Saved) ?> kg CO₂</span>
                    </div>

                    <!-- Cloche de Notifications -->
                    <a href="#" class="btn btn-light rounded-circle p-2 border position-relative d-flex align-items-center justify-content-center shadow-none" style="width: 38px; height: 38px;">
                        <i class="bi bi-bell text-secondary"></i>
                        <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-white rounded-circle"></span>
                    </a>

                    <!-- Menu Profil Déroulant -->
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-2 text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                            <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=80&q=80" 
                                 class="rounded-circle border border-2 border-success" 
                                 style="width: 38px; height: 38px; object-fit: cover;" alt="Profil">
                            <span class="fw-bold small text-dark d-none d-xl-inline"><?= htmlspecialchars($userName) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2 mt-2">
                            <li><a class="dropdown-item rounded-3 small py-2" href="/Web_App_Covoiturage/views/profile/index.php"><i class="bi bi-person me-2"></i>Mon Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item rounded-3 small py-2 text-danger" href="/Web_App_Covoiturage/controllers/AuthController.php?action=logout"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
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