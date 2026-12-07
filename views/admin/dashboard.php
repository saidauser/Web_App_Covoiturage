<?php

require_once __DIR__ . '/../../controllers/AdminController.php';

$adminController = new AdminController();
$adminController->requireAdmin('/Web_App_Covoiturage/views/auth/login.php');

$dashboardData = $adminController->getDashboardData();
$totalUsers = (int) $dashboardData['totalUsers'];
$totalRides = (int) $dashboardData['totalRides'];
$pendingDrivers = (int) $dashboardData['pendingDrivers'];
$totalVolume = (float) $dashboardData['totalVolume'];
$dashboardPayload = $dashboardData['chartPayload'];

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">

<section class="dash-page">
    <div class="container">
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-shield-check"></i> ESPACE ADMINISTRATION</span>
                <h1 class="dash-title">Tableau de bord Administrateur</h1>
                <p class="dash-subtitle">Indicateurs clés, activité des trajets et volume financier simulé</p>
            </div>
            <div class="dash-hero-actions">
                <a href="/Web_App_Covoiturage/views/admin/verify-drivers.php" class="btn-green">
                    <i class="bi bi-person-check"></i>
                    Modérer les conducteurs
                    <?php if ($pendingDrivers > 0): ?>
                        <span class="dash-count"><?php echo $pendingDrivers; ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-people-fill"></i></div>
                    <div class="dash-kpi-value"><?php echo $totalUsers; ?></div>
                    <div class="dash-kpi-label">Utilisateurs inscrits</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-signpost-2-fill"></i></div>
                    <div class="dash-kpi-value"><?php echo $totalRides; ?></div>
                    <div class="dash-kpi-label">Trajets enregistrés</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-hourglass-split"></i></div>
                    <div class="dash-kpi-value"><?php echo $pendingDrivers; ?></div>
                    <div class="dash-kpi-label">Conducteurs en attente</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-wallet2"></i></div>
                    <div class="dash-kpi-value"><?php echo number_format($totalVolume, 2, '.', ' '); ?> <small>DH</small></div>
                    <div class="dash-kpi-label">Volume financier simulé</div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-graph-up-arrow"></i> Évolution des trajets (7 derniers jours)</h3>
                    </div>
                    <canvas id="ridesChart" height="140"></canvas>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-pie-chart-fill"></i> Répartition Voitures vs Motos</h3>
                    </div>
                    <canvas id="vehiclesChart" height="180"></canvas>
                </div>
            </div>
            <div class="col-12">
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-cash-stack"></i> Volume financier simulé par statut (DH)</h3>
                    </div>
                    <canvas id="paymentsChart" height="90"></canvas>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
window.ADMIN_DASHBOARD_DATA = <?php echo json_encode($dashboardPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="/Web_App_Covoiturage/assets/js/admin-charts.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>