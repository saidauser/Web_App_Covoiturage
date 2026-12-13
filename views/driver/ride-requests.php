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
$offersUrl = $base . '/controllers/OfferController.php';
$statusLabels = [
    'en_attente' => 'En attente',
    'confirmee' => 'Confirmée',
    'refusee' => 'Refusée',
    'annulee' => 'Annulée',
    'terminee' => 'Terminée',
];
$offerStatusLabels = [
    'proposee' => ['En attente de votre décision', 'warning'],
    'contre_offre' => ['Contre-offre envoyée', 'info'],
    'acceptee' => ['Prix accepté', 'success'],
    'refusee' => ['Refusée', 'secondary'],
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
            <p class="text-secondary mb-0">Traite les propositions de prix et consulte les réservations reçues.</p>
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

    <?php if (empty($requests) && empty($offers)): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="bi bi-inbox fs-1 text-success" aria-hidden="true"></i>
            <h2 class="h5 mt-2">Aucune demande ni proposition reçue</h2>
            <p class="text-secondary mb-0">Les réservations directes et offres de prix apparaîtront ici.</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($offers)): ?>
        <section class="mb-4" aria-labelledby="offers-title">
            <div class="mb-3">
                <h2 class="h4 mb-1" id="offers-title">Propositions de prix</h2>
                <p class="text-secondary mb-0">
                    Une offre reste en attente jusqu’à ta décision. Après acceptation du prix, le passager doit finaliser sa réservation et son paiement.
                </p>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle bg-white shadow-sm">
                    <thead>
                        <tr>
                            <th>Passager</th>
                            <th>Trajet</th>
                            <th>Départ</th>
                            <th>Prix proposé</th>
                            <th>Ta contre-offre</th>
                            <th>État</th>
                            <th>Décision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($offers as $offer): ?>
                            <?php
                            $offerStatus = $offerStatusLabels[$offer['statut']]
                                ?? [$offer['statut'], 'secondary'];
                            $canManageOffer = $offer['statut'] === 'proposee'
                                && $offer['ride_statut'] === 'actif'
                                && strtotime($offer['date_depart']) > time();
                            $counterMinimum = number_format(
                                (float) $offer['prix_propose'] + 0.01,
                                2,
                                '.',
                                ''
                            );
                            ?>
                            <tr>
                                <td><?= driverRequestEscape(trim($offer['prenom'] . ' ' . $offer['nom'])) ?></td>
                                <td>
                                    <?= driverRequestEscape($offer['ville_depart']) ?>
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    <?= driverRequestEscape($offer['ville_arrivee']) ?>
                                </td>
                                <td><?= driverRequestEscape(date('d/m/Y H:i', strtotime($offer['date_depart']))) ?></td>
                                <td class="fw-semibold"><?= number_format((float) $offer['prix_propose'], 2, ',', ' ') ?> DH</td>
                                <td>
                                    <?= $offer['contre_offre_prix'] !== null
                                        ? number_format((float) $offer['contre_offre_prix'], 2, ',', ' ') . ' DH'
                                        : '—' ?>
                                </td>
                                <td>
                                    <span class="badge rounded-pill text-bg-<?= driverRequestEscape($offerStatus[1]) ?>">
                                        <?= driverRequestEscape($offerStatus[0]) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($canManageOffer): ?>
                                        <div class="d-flex flex-column gap-2">
                                            <form method="post" action="<?= driverRequestEscape($offersUrl) ?>?action=driver_accept">
                                                <input type="hidden" name="csrf_token" value="<?= driverRequestEscape($csrf) ?>">
                                                <input type="hidden" name="form_redirect" value="1">
                                                <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                                <button class="btn btn-sm btn-success w-100" type="submit">Accepter le prix</button>
                                            </form>
                                            <?php if ((float) $offer['prix_propose'] < (float) $offer['prix_de_base']): ?>
                                                <details>
                                                    <summary class="btn btn-sm btn-outline-success">Faire une contre-offre</summary>
                                                    <form method="post" action="<?= driverRequestEscape($offersUrl) ?>?action=counter" class="mt-2">
                                                        <input type="hidden" name="csrf_token" value="<?= driverRequestEscape($csrf) ?>">
                                                        <input type="hidden" name="form_redirect" value="1">
                                                        <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                                        <label class="form-label small" for="counter-price-<?= (int) $offer['id'] ?>">Prix proposé (MAD)</label>
                                                        <input
                                                            class="form-control form-control-sm mb-2"
                                                            id="counter-price-<?= (int) $offer['id'] ?>"
                                                            type="number"
                                                            name="contre_offre_prix"
                                                            min="<?= driverRequestEscape($counterMinimum) ?>"
                                                            max="<?= driverRequestEscape(number_format((float) $offer['prix_de_base'], 2, '.', '')) ?>"
                                                            step="0.01"
                                                            value="<?= driverRequestEscape(number_format((float) $offer['prix_de_base'], 2, '.', '')) ?>"
                                                            required
                                                        >
                                                        <button class="btn btn-sm btn-outline-success w-100" type="submit">Envoyer la contre-offre</button>
                                                    </form>
                                                </details>
                                            <?php endif; ?>
                                            <form
                                                method="post"
                                                action="<?= driverRequestEscape($offersUrl) ?>?action=driver_refuse"
                                                onsubmit="return confirm('Refuser cette proposition de prix ?');"
                                            >
                                                <input type="hidden" name="csrf_token" value="<?= driverRequestEscape($csrf) ?>">
                                                <input type="hidden" name="form_redirect" value="1">
                                                <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger w-100" type="submit">Refuser</button>
                                            </form>
                                        </div>
                                    <?php elseif ($offer['statut'] === 'acceptee'): ?>
                                        <span class="text-secondary">En attente de la réservation du passager</span>
                                    <?php elseif ($offer['statut'] === 'contre_offre'): ?>
                                        <span class="text-secondary">En attente de la réponse du passager</span>
                                    <?php else: ?>
                                        <span class="text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($requests)): ?>
        <section aria-labelledby="bookings-title">
            <h2 class="h4 mb-3" id="bookings-title">Réservations reçues</h2>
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
                        $canValidatePin = $request['booking_statut'] === 'confirmee'
                            && ($request['paiement_statut'] ?? '') === 'bloque'
                            && in_array($request['ride_statut'], ['actif', 'complet'], true);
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
                                <?php elseif ($canValidatePin): ?>
                                    <a
                                        class="btn btn-sm btn-outline-success"
                                        href="<?= driverRequestEscape($base) ?>/views/driver/validate-pin.php?booking_id=<?= (int) $request['booking_id'] ?>"
                                    >
                                        <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                        Valider PIN
                                    </a>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </section>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
