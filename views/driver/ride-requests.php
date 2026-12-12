<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../../config/constants.php';
    $baseUrl = defined('BASE_URL') ? BASE_URL : '/Web_App_Covoiturage';
    $target = rtrim($baseUrl, '/') . '/controllers/RideController.php?page=requests';
    if (isset($_GET['ride_id'])) {
        $target .= '&ride_id=' . rawurlencode((string) $_GET['ride_id']);
    }
    header('Location: ' . $target, true, 303);
    exit;
}

if (!function_exists('driverRequestEscape')) {
    function driverRequestEscape($value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

$requestsUrl = $base . '/controllers/RideController.php?page=requests';
$publishUrl = $base . '/controllers/RideController.php';
$statusLabels = [
    'en_attente' => 'En attente',
    'confirmee' => 'Confirmée',
    'refusee' => 'Refusée',
    'annulee' => 'Annulée',
    'terminee' => 'Terminée',
];
$flashType = ($flash['type'] ?? '') === 'error'
    ? 'danger'
    : ($flash['type'] ?? 'info');

require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="<?= driverRequestEscape($base) ?>/assets/css/style.css">
<script>document.title = 'Demandes reçues | InDrive Covoiturage';</script>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="text-success fw-bold small">ESPACE CONDUCTEUR</span>
            <h1 class="h2 mb-1">Demandes de réservation</h1>
            <p class="text-secondary mb-0">Accepte ou refuse les demandes reçues pour tes trajets.</p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= driverRequestEscape($base) ?>/controllers/RideController.php">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Mes trajets
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= driverRequestEscape($flashType) ?>" role="alert">
            <?= driverRequestEscape($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <form method="get" action="<?= driverRequestEscape($publishUrl) ?>" class="card card-body border-0 shadow-sm mb-4">
        <input type="hidden" name="page" value="requests">
        <label class="form-label" for="ride-filter">Filtrer par trajet</label>
        <div class="d-flex gap-2">
            <select class="form-select" id="ride-filter" name="ride_id">
                <option value="">Tous mes trajets</option>
                <?php foreach ($rides as $ride): ?>
                    <option
                        value="<?= (int) $ride['id'] ?>"
                        <?= isset($_GET['ride_id']) && (int) $_GET['ride_id'] === (int) $ride['id'] ? 'selected' : '' ?>
                    >
                        <?= driverRequestEscape($ride['ville_depart'] . ' → ' . $ride['ville_arrivee']) ?>
                        — <?= driverRequestEscape(date('d/m/Y H:i', strtotime($ride['date_depart']))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-success" type="submit">Filtrer</button>
        </div>
    </form>

    <?php if (empty($requests)): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="bi bi-inbox fs-1 text-success" aria-hidden="true"></i>
            <h2 class="h5 mt-2">Aucune demande reçue</h2>
            <p class="text-secondary mb-0">Les demandes de réservation apparaîtront ici.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle bg-white shadow-sm">
                <thead>
                    <tr>
                        <th>Passager</th>
                        <th>Trajet</th>
                        <th>Départ</th>
                        <th>Places</th>
                        <th>Prix proposé</th>
                        <th>Paiement</th>
                        <th>Statut</th>
                        <th>Décision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $request): ?>
                        <?php
                        $canRespond = $request['booking_statut'] === 'en_attente'
                            && in_array($request['ride_statut'], ['actif', 'complet'], true)
                            && strtotime($request['date_depart']) > time();
                        $bookingStatus = $statusLabels[$request['booking_statut']]
                            ?? $request['booking_statut'];
                        ?>
                        <tr>
                            <td><?= driverRequestEscape(trim($request['prenom'] . ' ' . $request['nom'])) ?></td>
                            <td>
                                <?= driverRequestEscape($request['ville_depart']) ?>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                <?= driverRequestEscape($request['ville_arrivee']) ?>
                            </td>
                            <td><?= driverRequestEscape(date('d/m/Y H:i', strtotime($request['date_depart']))) ?></td>
                            <td><?= (int) $request['places_reservees'] ?></td>
                            <td><?= number_format((float) $request['prix_final'], 2, ',', ' ') ?> DH</td>
                            <td><?= driverRequestEscape($request['paiement_statut'] ?? 'Non payé') ?></td>
                            <td>
                                <span class="badge rounded-pill text-bg-<?= $request['booking_statut'] === 'confirmee' ? 'success' : ($request['booking_statut'] === 'en_attente' ? 'warning' : 'secondary') ?>">
                                    <?= driverRequestEscape($bookingStatus) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($canRespond): ?>
                                    <div class="d-flex gap-2">
                                        <form method="post" action="<?= driverRequestEscape($requestsUrl) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= driverRequestEscape($csrf) ?>">
                                            <input type="hidden" name="action" value="respond">
                                            <input type="hidden" name="booking_id" value="<?= (int) $request['booking_id'] ?>">
                                            <input type="hidden" name="decision" value="accept">
                                            <button class="btn btn-sm btn-success" type="submit">Accepter</button>
                                        </form>
                                        <form method="post" action="<?= driverRequestEscape($requestsUrl) ?>" onsubmit="return confirm('Refuser cette demande et libérer la place ?');">
                                            <input type="hidden" name="csrf_token" value="<?= driverRequestEscape($csrf) ?>">
                                            <input type="hidden" name="action" value="respond">
                                            <input type="hidden" name="booking_id" value="<?= (int) $request['booking_id'] ?>">
                                            <input type="hidden" name="decision" value="refuse">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Refuser</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
