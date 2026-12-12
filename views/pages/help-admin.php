<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== ROLE_ADMIN) {
    header('Location: /Web_App_Covoiturage/views/auth/login.php');
    exit;
}

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">

<section class="dash-page">
    <div class="container">
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-book"></i> GUIDE ADMINISTRATEUR</span>
                <h1 class="dash-title">Guide &amp; Démo — Administration</h1>
                <p class="dash-subtitle">Repères rapides pour la modération des conducteurs, la gestion des comptes et le suivi des KPI</p>
            </div>
            <div class="dash-hero-actions">
                <a href="/Web_App_Covoiturage/views/admin/dashboard.php" class="btn-outline-login">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a href="/Web_App_Covoiturage/views/admin/verify-drivers.php" class="btn-green">
                    <i class="bi bi-patch-check"></i> Vérifier permis
                </a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="feature-card dash-panel h-100">
                    <h2 class="h5 fw-bold mb-2" style="color: var(--ink);">1. Tableau de bord</h2>
                    <p class="small mb-0" style="color: var(--muted);">
                        Suivez le nombre d&apos;utilisateurs inscrits, les trajets enregistrés, les conducteurs en attente et le volume financier simulé.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-card dash-panel h-100">
                    <h2 class="h5 fw-bold mb-2" style="color: var(--ink);">2. Vérification des permis</h2>
                    <p class="small mb-0" style="color: var(--muted);">
                        Consultez le numéro de permis, la photo du permis et la carte grise avant de valider ou rejeter un dossier conducteur.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-card dash-panel h-100">
                    <h2 class="h5 fw-bold mb-2" style="color: var(--ink);">3. Gestion des utilisateurs</h2>
                    <p class="small mb-0" style="color: var(--muted);">
                        Filtrez les comptes par rôle ou recherche, mettez à jour les rôles et supprimez les comptes inactifs ou problématiques.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
