<?php
// Vérifier la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isLogged = !empty($_SESSION['user_id']);
$userRole = $_SESSION['role'] ?? '';
$userName = $_SESSION['prenom'] ?? $_SESSION['nom'] ?? 'Mon Compte';
$co2Saved = $_SESSION['co2_total'] ?? '12.4';
?>

<header class="container pt-3">
    <nav class="navbar navbar-expand-lg bg-white rounded-pill shadow-sm px-4 py-2 border" style="border-color: #edf2ed !important;">
        
        <!-- 1. LOGO INDRIVE COVOITURAGE -->
        <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none me-4" href="/Web_App_Covoiturage/index.php">
            <span class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle shadow-sm" style="width: 36px; height: 36px;">
                <i class="bi bi-tree-fill fs-6"></i>
            </span>
            <div class="lh-1">
                <span class="fw-bolder fs-5 text-dark" style="letter-spacing: -0.03em;">InDrive</span>
                <span class="text-secondary small fw-bold d-block" style="font-size: 0.65rem;">Covoiturage</span>
            </div>
        </a>

        <!-- Bouton Hamburger Mobile -->
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#appNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="appNav">
            
            <!-- 2. LIENS CENTRAUX MODERNES -->
            <ul class="navbar-nav me-auto align-items-lg-center gap-1">
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-dark active" style="background-color: #e8f5e9; color: #14532d !important;" href="/Web_App_Covoiturage/index.php">Accueil</a>
                </li>
                
                <li class="nav-item">
                    <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/views/passenger/search.php">
                        <i class="bi bi-search me-1"></i> Trajets
                    </a>
                </li>

                <?php if ($isLogged && $userRole === 'passenger'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/views/passenger/my-bookings.php">
                            <i class="bi bi-ticket-perforated me-1"></i> Mes réservations
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($isLogged && $userRole === 'driver'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/views/driver/publish-ride.php">
                            <i class="bi bi-plus-circle me-1"></i> Publier un trajet
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/views/driver/vehicles.php">
                            <i class="bi bi-car-front me-1"></i> Mes Véhicules
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/views/driver/publish-ride.php">Offrir un trajet</a>
                    </li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link px-3 py-1 rounded-pill fw-semibold text-secondary" href="/Web_App_Covoiturage/index.php#how-it-works">Comment ça marche</a>
                </li>
            </ul>

            <!-- 3. ACTIONS À DROITE (PROFIL, CO2 & AUTH) -->
            <div class="d-flex align-items-center gap-3 mt-3 mt-lg-0">
                
                <?php if ($isLogged): ?>
                    <!-- Badge CO2 Vert -->
                    <div class="d-none d-md-flex align-items-center gap-2 px-3 py-1 rounded-pill border" style="background: #f0fdf4; border-color: #bbf7d0 !important;">
                        <i class="bi bi-leaf-fill text-success"></i>
                        <span class="small fw-bold text-success">+<?= htmlspecialchars($co2Saved) ?> kg CO₂</span>
                    </div>

                    <!-- Cloche Notifications -->
                    <a href="#" class="btn btn-light rounded-circle p-2 border position-relative d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="bi bi-bell text-secondary"></i>
                        <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-white rounded-circle"></span>
                    </a>

                    <!-- Dropdown Profil Utilisateur -->
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-2 text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                            <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=80&q=80" 
                                 class="rounded-circle border border-2 border-success" 
                                 style="width: 38px; height: 38px; object-fit: cover;">
                            <span class="fw-bold small text-dark d-none d-xl-inline"><?= htmlspecialchars($userName) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2 mt-2">
                            <li><a class="dropdown-item rounded-3 small py-2" href="/Web_App_Covoiturage/views/profile/index.php"><i class="bi bi-person me-2"></i>Mon Profil</a></li>
                            <?php if ($userRole === 'admin'): ?>
                                <li><a class="dropdown-item rounded-3 small py-2 text-warning fw-bold" href="/Web_App_Covoiturage/views/admin/dashboard.php"><i class="bi bi-speedometer2 me-2"></i>Administration</a></li>
                            <?php endif; ?>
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