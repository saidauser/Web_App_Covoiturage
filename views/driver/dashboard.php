<?php
/**
 * views/driver/dashboard.php
 * Pôle 1 - Développeur C : Tableau de bord Conducteur
 *
 * Variables fournies par le contrôleur :
 *
 *   $driverVerified : bool, true si l'admin a validé ses documents (drivers.is_verified)
 *
 *   $stats = [
 *       'active_rides'     => int,    // trajets actifs ou complets
 *       'pending_requests' => int,    // demandes en attente (toutes courses)
 *       'finished_rides'   => int,    // courses terminées
 *       'earnings'         => float,  // somme des prix_final des courses terminées
 *   ];
 *
 *   $upcomingRides : trajets publiés (statut actif / complet), chaque ligne :
 *       id, ville_depart, ville_arrivee, date_depart, prix_de_base, statut,
 *       places_disponibles, places_reservees, demandes_en_attente, vehicule (ex "Dacia Logan")
 *
 *   $vehicles : véhicules du conducteur, chaque ligne :
 *       id, type, marque, modele, immatriculation, places, carte_grise_photo
 *
 *   $history : courses terminées (les plus récentes d'abord), chaque ligne :
 *       id, ville_depart, ville_arrivee, date_depart, vehicule,
 *       nb_passagers, revenu, distance_km (optionnel)
 *
 * $driverName, $driverId et $base viennent de _init.php.
 */

require_once __DIR__ . '/../../config/constants.php';

$base = defined('BASE_URL')
    ? rtrim(BASE_URL, '/')
    : '/Web_App_Covoiturage';

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header(
        'Location: ' . $base . '/controllers/DriverController.php',
        true,
        303
    );
    exit;
}

// Session, accès conducteur ($base, $driverId, $driverName...)
require_once __DIR__ . '/_init.php';

$stats          = $stats          ?? [];
$upcomingRides  = $upcomingRides  ?? [];
$vehicles       = $vehicles       ?? [];
$history        = $history        ?? [];
$driverVerified = !empty($driverVerified);

$stats = array_merge([
    'active_rides'     => count($upcomingRides),
    'pending_requests' => 0,
    'finished_rides'   => count($history),
    'earnings'         => 0,
], $stats);

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('fmtDate')) {
    function fmtDate(?string $date, bool $withTime = true): string {
        if (!$date) return '-';
        $ts = strtotime($date);
        return $ts ? date($withTime ? 'd/m/Y \à H:i' : 'd/m/Y', $ts) : '-';
    }
}

// Routes
$urlPublish  = $base . '/controllers/RideController.php';
$urlRequests = $base . '/controllers/RideController.php?page=requests';
$urlVehicles = $base . '/views/driver/vehicles.php';
$urlDocs     = $base . '/views/driver/upload-docs.php';

$rideStatus = [
    'actif'   => ['Actif',   'dash-badge--active'],
    'complet' => ['Places complètes', 'dash-badge--full'],
    'termine' => ['Terminé', 'dash-badge--done'],
    'annule'  => ['Annulé',  'dash-badge--cancel'],
];

$hasVehicles = !empty($vehicles);
$canPublish  = $hasVehicles && $driverVerified;

// Le header inclut déjà la navbar et ouvre <main>
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Ressources propres à cette page (le header n'est pas modifié) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/style.css">
<script>document.title = 'Tableau de bord | InDrive Covoiturage';</script>

<div class="dash-page">
    <div class="container">

        <!-- ============ EN-TÊTE ============ -->
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-speedometer2"></i> ESPACE CONDUCTEUR</span>
                <h1 class="dash-title">Bonjour <?= e($driverName) ?></h1>
                <p class="dash-subtitle">Suivez vos trajets, vos véhicules et vos courses terminées.</p>
            </div>

            <div class="dash-hero-actions">
                <?php if ($canPublish): ?>
                    <a href="<?= e($urlPublish) ?>" class="btn-green">
                        <i class="bi bi-plus-circle"></i> Publier un trajet
                    </a>
                <?php else: ?>
                    <span class="btn-green is-disabled" aria-disabled="true"
                          title="Ajoutez un véhicule et attendez la validation de vos documents">
                        <i class="bi bi-lock"></i> Publier un trajet
                    </span>
                <?php endif; ?>
                <a href="<?= e($urlVehicles) ?>" class="btn-outline-login">
                    <i class="bi bi-car-front"></i> Mes véhicules
                </a>
            </div>
        </div>

        <!-- ============ ALERTES D'ÉTAT ============ -->
        <?php if (!$hasVehicles): ?>
            <div class="dash-alert dash-alert--warning">
                <i class="bi bi-exclamation-triangle"></i>
                <div>
                    <strong>Aucun véhicule enregistré.</strong>
                    Ajoutez votre voiture ou votre moto pour pouvoir publier des trajets.
                    <a href="<?= e($urlVehicles) ?>">Ajouter un véhicule</a>
                </div>
            </div>
        <?php elseif (!$driverVerified): ?>
            <div class="dash-alert dash-alert--info">
                <i class="bi bi-hourglass-split"></i>
                <div>
                    <strong>Vérification en cours.</strong>
                    L'administrateur doit valider votre permis et votre carte grise avant que vous puissiez publier un trajet.
                </div>
            </div>
        <?php endif; ?>

        <!-- ============ INDICATEURS ============ -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-signpost-2"></i></div>
                    <div class="dash-kpi-value"><?= (int)$stats['active_rides'] ?></div>
                    <div class="dash-kpi-label">Trajets publiés</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-bell"></i></div>
                    <div class="dash-kpi-value"><?= (int)$stats['pending_requests'] ?></div>
                    <div class="dash-kpi-label">Demandes en attente</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-check2-circle"></i></div>
                    <div class="dash-kpi-value"><?= (int)$stats['finished_rides'] ?></div>
                    <div class="dash-kpi-label">Courses terminées</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-kpi">
                    <div class="dash-kpi-icon"><i class="bi bi-cash-coin"></i></div>
                    <div class="dash-kpi-value"><?= number_format((float)$stats['earnings'], 0, ',', ' ') ?> <small>DH</small></div>
                    <div class="dash-kpi-label">Revenus (courses terminées)</div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">

            <!-- ============ TRAJETS PUBLIÉS ============ -->
            <div class="col-lg-8">
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-signpost-split"></i> Mes trajets publiés</h3>

                        <div class="dash-filters" id="rideFilters">
                            <button type="button" class="dash-filter is-active" data-filter="all">Tous</button>
                            <button type="button" class="dash-filter" data-filter="actif">Actifs</button>
                            <button type="button" class="dash-filter" data-filter="complet">Places complètes</button>
                        </div>
                    </div>

                    <?php if (empty($upcomingRides)): ?>
                        <div class="dash-empty">
                            <i class="bi bi-signpost"></i>
                            <p>Vous n'avez publié aucun trajet pour le moment.</p>
                            <?php if ($canPublish): ?>
                                <a href="<?= e($urlPublish) ?>" class="btn-green">Publier mon premier trajet</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="dash-ride-list" id="rideList">
                            <?php foreach ($upcomingRides as $r):
                                $st        = $r['statut'] ?? 'actif';
                                [$stLabel, $stClass] = $rideStatus[$st] ?? [$st, 'dash-badge--done'];
                                $reserved  = (int)($r['places_reservees'] ?? 0);
                                $remaining = (int)($r['places_disponibles'] ?? 0);
                                $total     = max($reserved + $remaining, 1);
                                $percent   = (int)round($reserved / $total * 100);
                                $pending   = (int)($r['demandes_en_attente'] ?? 0);
                                $vehicleIcon = ($r['type_vehicule'] ?? '') === 'moto'
                                    ? 'bi-scooter'
                                    : 'bi-car-front';
                            ?>
                                <div class="dash-ride" data-status="<?= e($st) ?>">
                                    <div class="dash-ride-main">
                                        <div class="dash-route">
                                            <?= e($r['ville_depart']) ?>
                                            <i class="bi bi-arrow-right"></i>
                                            <?= e($r['ville_arrivee']) ?>
                                        </div>
                                        <div class="dash-meta">
                                            <span><i class="bi bi-calendar-event"></i> <?= e(fmtDate($r['date_depart'])) ?></span>
                                            <?php if (!empty($r['vehicule'])): ?>
                                                <span><i class="bi <?= e($vehicleIcon) ?>"></i> <?= e($r['vehicule']) ?></span>
                                            <?php endif; ?>
                                            <span><i class="bi bi-tag"></i> <?= number_format((float)$r['prix_de_base'], 0, ',', ' ') ?> DH</span>
                                        </div>

                                        <div class="dash-occupancy">
                                            <div class="dash-progress" role="progressbar"
                                                 aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                                                <span style="width: <?= $percent ?>%"></span>
                                            </div>
                                            <small><?= $reserved ?> réservée<?= $reserved > 1 ? 's' : '' ?> · <?= $remaining ?> restante<?= $remaining > 1 ? 's' : '' ?></small>
                                        </div>
                                    </div>

                                    <div class="dash-ride-side">
                                        <span class="dash-badge <?= e($stClass) ?>"><?= e($stLabel) ?></span>
                                        <a href="<?= e($urlRequests) ?>&amp;ride_id=<?= (int)$r['id'] ?>" class="btn-small">
                                            <i class="bi bi-inbox"></i> Demandes
                                            <?php if ($pending > 0): ?>
                                                <span class="dash-count"><?= $pending ?></span>
                                            <?php endif; ?>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="dash-empty-filter" id="rideEmptyFilter" hidden>Aucun trajet dans cette catégorie.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ============ STATUT DES VÉHICULES ============ -->
            <div class="col-lg-4">
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-car-front"></i> Mes véhicules</h3>
                        <a href="<?= e($urlVehicles) ?>" class="dash-link">Gérer</a>
                    </div>

                    <?php if (empty($vehicles)): ?>
                        <div class="dash-empty">
                            <i class="bi bi-car-front"></i>
                            <p>Aucun véhicule enregistré.</p>
                            <a href="<?= e($urlVehicles) ?>" class="btn-green">Ajouter un véhicule</a>
                        </div>
                    <?php else: ?>
                        <ul class="dash-vehicles">
                            <?php foreach ($vehicles as $v):
                                $isMoto  = ($v['type'] ?? 'voiture') === 'moto';
                                $hasDocs = !empty($v['carte_grise_photo']);

                                if (!$hasDocs) {
                                    $vLabel = 'Documents manquants'; $vClass = 'dash-badge--cancel';
                                } elseif (!$driverVerified) {
                                    $vLabel = 'En attente de validation'; $vClass = 'dash-badge--full';
                                } else {
                                    $vLabel = 'Validé'; $vClass = 'dash-badge--active';
                                }
                            ?>
                                <li>
                                    <div class="dash-vehicle-icon">
                                        <?php if ($isMoto): ?>🏍️<?php else: ?><i class="bi bi-car-front-fill"></i><?php endif; ?>
                                    </div>
                                    <div class="dash-vehicle-info">
                                        <strong><?= e($v['marque']) ?> <?= e($v['modele']) ?></strong>
                                        <small><?= e($v['immatriculation']) ?> · <?= (int)$v['places'] ?> place<?= (int)$v['places'] > 1 ? 's' : '' ?></small>
                                        <span class="dash-badge <?= e($vClass) ?>"><?= e($vLabel) ?></span>
                                        <?php if (!$hasDocs): ?>
                                            <a href="<?= e($urlDocs) ?>?id=<?= (int)$v['id'] ?>" class="dash-link">Envoyer les documents</a>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ============ HISTORIQUE DES COURSES TERMINÉES ============ -->
        <div class="feature-card dash-panel">
            <div class="dash-panel-head">
                <h3><i class="bi bi-clock-history"></i> Historique des courses terminées</h3>
            </div>

            <?php if (empty($history)): ?>
                <div class="dash-empty">
                    <i class="bi bi-clock-history"></i>
                    <p>
                        Les trajets apparaissent ici après leur départ et la validation des PIN.
                        « Places complètes » signifie qu’il ne reste aucune place, pas que le trajet est terminé.
                    </p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Trajet</th>
                                <th>Véhicule</th>
                                <th class="text-center">Passagers</th>
                                <th class="text-end">Distance</th>
                                <th class="text-end">Revenu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $h): ?>
                                <tr>
                                    <td><?= e(fmtDate($h['date_depart'], false)) ?></td>
                                    <td>
                                        <strong><?= e($h['ville_depart']) ?></strong>
                                        <i class="bi bi-arrow-right"></i>
                                        <strong><?= e($h['ville_arrivee']) ?></strong>
                                    </td>
                                    <td><?= e($h['vehicule'] ?? '-') ?></td>
                                    <td class="text-center"><?= (int)($h['nb_passagers'] ?? 0) ?></td>
                                    <td class="text-end">
                                        <?= isset($h['distance_km']) && $h['distance_km'] !== null
                                            ? number_format((float)$h['distance_km'], 0, ',', ' ') . ' km'
                                            : '-' ?>
                                    </td>
                                    <td class="text-end dash-money"><?= number_format((float)($h['revenu'] ?? 0), 0, ',', ' ') ?> DH</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
// Filtre des trajets publiés (Tous / Actifs / Places complètes)
document.addEventListener('DOMContentLoaded', function () {
    var filters = document.querySelectorAll('#rideFilters .dash-filter');
    var rides   = document.querySelectorAll('#rideList .dash-ride');
    var empty   = document.getElementById('rideEmptyFilter');
    if (!filters.length || !empty) return;

    filters.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var f = btn.dataset.filter;
            var visible = 0;

            filters.forEach(function (b) { b.classList.remove('is-active'); });
            btn.classList.add('is-active');

            rides.forEach(function (r) {
                var show = (f === 'all' || r.dataset.status === f);
                r.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            empty.hidden = visible > 0;
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>