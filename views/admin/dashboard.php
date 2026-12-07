<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
//$_SESSION['role'] = 'admin';
//$_SESSION['user_id'] = 1;

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

$currentRole = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? null);
if ($currentRole !== ROLE_ADMIN) {
    header('Location: /Web_App_Covoiturage/index.php');
    exit;
}

$db = Database::getInstance();

// KPI
$totalUsers = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalRides = (int) $db->query("SELECT COUNT(*) FROM rides")->fetchColumn();
$pendingDrivers = (int) $db->query("SELECT COUNT(*) FROM drivers WHERE is_verified = 0")->fetchColumn();
$totalVolume = (float) $db->query("SELECT COALESCE(SUM(montant), 0) FROM payments")->fetchColumn();

// Répartition Voitures vs Motos
$stmtVehicles = $db->query("
    SELECT type_vehicule, COUNT(*) AS total
    FROM vehicles
    GROUP BY type_vehicule
");
$vehiclesData = [
    VEHICLE_CAR  => 0,
    VEHICLE_MOTO => 0,
];
foreach ($stmtVehicles->fetchAll() as $row) {
    $type = (string) $row['type_vehicule'];
    if (array_key_exists($type, $vehiclesData)) {
        $vehiclesData[$type] = (int) $row['total'];
    }
}

// Évolution des trajets sur les 7 derniers jours
$stmtRidesWeek = $db->query("
    SELECT DATE(created_at) AS jour, COUNT(*) AS total
    FROM rides
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
    ORDER BY jour ASC
");
$ridesLabels = [];
$ridesCounts = [];
foreach ($stmtRidesWeek->fetchAll() as $row) {
    $ridesLabels[] = (string) $row['jour'];
    $ridesCounts[] = (int) $row['total'];
}

// Répartition financière simulée par statut de paiement
$stmtPayments = $db->query("
    SELECT statut, COALESCE(SUM(montant), 0) AS total_montant
    FROM payments
    GROUP BY statut
");
$paymentsByStatus = [
    PAYMENT_BLOCKED  => 0.0,
    PAYMENT_RELEASED => 0.0,
    PAYMENT_REFUNDED => 0.0,
];
foreach ($stmtPayments->fetchAll() as $row) {
    $status = (string) $row['statut'];
    if (array_key_exists($status, $paymentsByStatus)) {
        $paymentsByStatus[$status] = (float) $row['total_montant'];
    }
}

$dashboardPayload = [
    'ridesLabels'     => $ridesLabels,
    'ridesCounts'     => $ridesCounts,
    'voiture'         => $vehiclesData[VEHICLE_CAR],
    'moto'            => $vehiclesData[VEHICLE_MOTO],
    'paymentBlocked'  => $paymentsByStatus[PAYMENT_BLOCKED],
    'paymentReleased' => $paymentsByStatus[PAYMENT_RELEASED],
    'paymentRefunded' => $paymentsByStatus[PAYMENT_REFUNDED],
];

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