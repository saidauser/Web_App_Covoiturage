<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../models/Offer.php';
require_once __DIR__ . '/../../models/Review.php';

$rideId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT r.*, v.type_vehicule, v.marque, v.modele, v.couleur, v.casque_fourni,
            u.prenom, u.nom, u.photo, u.bio, d.note_moyenne, d.is_verified
     FROM rides r
     JOIN vehicles v ON v.id = r.vehicle_id
     JOIN users u    ON u.id = r.driver_id
     JOIN drivers d  ON d.user_id = r.driver_id
     WHERE r.id = :id"
);
$stmt->execute([':id' => $rideId]);
$ride = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ride) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Trajet introuvable.'];
    header('Location: search.php');
    exit;
}

$offer = (new Offer($pdo))->findActive($rideId, $passengerId);
$reviews = (new Review($pdo))->getForDriver((int) $ride['driver_id'], 3);

$isMoto = $ride['type_vehicule'] === 'moto';
$basePrice = (float) $ride['prix_de_base'];
$minPrice = ceil($basePrice * 0.5);
$unitPrice = ($offer && $offer['statut'] === 'acceptee') ? Offer::agreedPrice($offer) : $basePrice;
$bookable = $ride['statut'] === 'actif' && (int) $ride['places_restantes'] > 0 && strtotime($ride['date_depart']) > time();
$co2 = Review::computeCo2((float) $ride['distance_km'], $ride['type_vehicule']);
$durationMin = (int) round((float) $ride['distance_km'] / 80 * 60);
$arrival = date('Y-m-d H:i:s', strtotime($ride['date_depart']) + $durationMin * 60);

$prefs = [
    ['bi-slash-circle', $ride['pref_fumeur'] ? 'Fumeur accepté' : 'Non-fumeur'],
    ['bi-music-note-beamed', $ride['pref_musique'] ? 'Musique à bord' : 'Trajet calme'],
    ['bi-heart', $ride['pref_animaux'] ? 'Animaux acceptés' : 'Pas d\'animaux'],
    ['bi-suitcase2', 'Bagage : ' . $ride['taille_bagage']],
];
if ($ride['pref_femmes_uniquement']) {
    $prefs[] = ['bi-gender-female', 'Entre femmes uniquement'];
}
if ($isMoto) {
    $prefs[] = ['bi-shield-check', $ride['casque_fourni'] ? 'Casque fourni' : 'Apportez votre casque'];
}

$flash = takeFlash();
$pageTitle = $ride['ville_depart'] . ' → ' . $ride['ville_arrivee'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<link rel="stylesheet" href="../../assets/css/passenger.css">

<main class="px-page">
    <div class="container">
        <?php passengerNav('search', $me); ?>

        <a href="search.php" class="px-back"><i class="bi bi-arrow-left" aria-hidden="true"></i> Retour aux résultats</a>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> px-alert" role="alert"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <div class="px-detail">
            <div class="px-detail-main">
                <section class="px-panel" aria-labelledby="itin-title">
                    <h1 id="itin-title" class="px-panel-title"><?= h(frDate($ride['date_depart'], 'EEEE d MMMM')) ?></h1>
                    <ol class="px-timeline">
                        <li>
                            <time><?= date('H:i', strtotime($ride['date_depart'])) ?></time>
                            <div><strong><?= h($ride['ville_depart']) ?></strong><span>Point de départ</span></div>
                        </li>
                        <li class="px-timeline-mid">
                            <span><?= number_format((float) $ride['distance_km'], 0) ?> km · env. <?= intdiv($durationMin, 60) ?>h<?= str_pad((string) ($durationMin % 60), 2, '0', STR_PAD_LEFT) ?></span>
                        </li>
                        <li>
                            <time><?= date('H:i', strtotime($arrival)) ?></time>
                            <div><strong><?= h($ride['ville_arrivee']) ?></strong><span>Arrivée estimée</span></div>
                        </li>
                    </ol>
                    <div class="px-eco-note">
                        <i class="bi bi-tree-fill" aria-hidden="true"></i>
                        En partageant ce trajet, vous évitez environ <strong><?= number_format($co2, 1, ',', ' ') ?> kg de CO<sub>2</sub></strong>.
                    </div>
                </section>

                <section class="px-panel" aria-labelledby="driver-title">
                    <h2 id="driver-title" class="px-panel-title">Votre conducteur</h2>
                    <div class="px-driver px-driver-lg">
                        <img src="<?= avatarUrl($ride['photo']) ?>" alt="" width="64" height="64">
                        <div>
                            <p class="px-driver-name">
                                <?= h($ride['prenom'] . ' ' . mb_substr($ride['nom'], 0, 1) . '.') ?>
                                <?php if ($ride['is_verified']): ?><span class="px-pill px-pill-eco"><i class="bi bi-shield-check" aria-hidden="true"></i>Profil vérifié</span><?php endif; ?>
                            </p>
                            <p class="px-driver-sub"><i class="bi bi-star-fill" aria-hidden="true"></i> <?= number_format((float) $ride['note_moyenne'], 2, ',', '') ?> / 5</p>
                        </div>
                    </div>
                    <?php if ($ride['bio']): ?><p class="px-bio"><?= nl2br(h($ride['bio'])) ?></p><?php endif; ?>

                    <dl class="px-vehicle">
                        <div><dt>Véhicule</dt><dd><i class="bi <?= $isMoto ? 'bi-scooter' : 'bi-car-front-fill' ?>" aria-hidden="true"></i> <?= h($ride['marque'] . ' ' . $ride['modele']) ?></dd></div>
                        <div><dt>Couleur</dt><dd><?= h($ride['couleur']) ?></dd></div>
                    </dl>

                    <ul class="px-badges px-badges-lg">
                        <?php foreach ($prefs as [$icon, $label]): ?>
                            <li><i class="bi <?= $icon ?>" aria-hidden="true"></i><?= h($label) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <?php if ($reviews): ?>
                    <section class="px-panel" aria-labelledby="reviews-title">
                        <h2 id="reviews-title" class="px-panel-title">Derniers avis</h2>
                        <ul class="px-reviews">
                            <?php foreach ($reviews as $rv): ?>
                                <li>
                                    <p class="px-review-head">
                                        <strong><?= h($rv['prenom']) ?></strong>
                                        <span><i class="bi bi-star-fill" aria-hidden="true"></i> <?= number_format((float) $rv['note_globale'], 1, ',', '') ?></span>
                                    </p>
                                    <?php if ($rv['commentaire']): ?><p><?= h($rv['commentaire']) ?></p><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="px-detail-side" id="reserver">
                <div class="px-panel px-book">
                    <p class="px-book-label">Prix <?= $unitPrice < $basePrice ? 'négocié' : 'conducteur' ?></p>
                    <p class="px-book-price" id="unit-price" data-price="<?= h((string) $unitPrice) ?>"><?= mad($unitPrice) ?><small> / place</small></p>
                    <?php if ($unitPrice < $basePrice): ?>
                        <p class="px-strike">Au lieu de <?= mad($basePrice) ?></p>
                    <?php endif; ?>

                    <?php if (!$bookable): ?>
                        <p class="px-muted-box">Ce trajet n&apos;est plus réservable.</p>
                    <?php else: ?>
                        <form method="post" action="../../controllers/BookingController.php?action=create" class="px-book-form">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="ride_id" value="<?= (int) $ride['id'] ?>">
                            <input type="hidden" name="offer_id" id="offer-id-field" value="<?= ($offer && $offer['statut'] === 'acceptee') ? (int) $offer['id'] : '' ?>">

                            <label for="places" class="px-label">Nombre de places</label>
                            <select id="places" name="places_reservees" class="form-select px-select">
                                <?php for ($i = 1; $i <= min(4, (int) $ride['places_restantes']); $i++): ?>
                                    <option value="<?= $i ?>"><?= $i ?> place<?= $i > 1 ? 's' : '' ?></option>
                                <?php endfor; ?>
                            </select>

                            <p class="px-total">Total <strong id="total-price"><?= mad($unitPrice) ?></strong></p>

                            <button type="submit" class="btn-green w-100">Réserver<?= $unitPrice < $basePrice ? ' au prix négocié' : ' direct' ?></button>
                        </form>

                        <?php if (!$offer || $offer['statut'] !== 'acceptee'): ?>
                            <div class="px-or"><span>ou</span></div>
                            <button type="button" class="btn-outline-login w-100" data-bs-toggle="modal" data-bs-target="#negotiationModal">
                                <i class="bi bi-lightning-charge" aria-hidden="true"></i> Proposer mon prix
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>

                    <p class="px-secure"><i class="bi bi-lock-fill" aria-hidden="true"></i> Paiement bloqué jusqu&apos;à votre montée à bord</p>
                </div>
            </aside>
        </div>
    </div>
</main>

<?php if ($bookable): ?>
<div class="modal fade" id="negotiationModal" tabindex="-1" aria-labelledby="negotiationTitle" aria-hidden="true"
     data-ride-id="<?= (int) $ride['id'] ?>"
     data-base-price="<?= h((string) $basePrice) ?>"
     data-min-price="<?= h((string) $minPrice) ?>"
     data-endpoint="../../controllers/OfferController.php"
     data-csrf="<?= h($csrfToken) ?>"
     data-open="<?= !empty($_GET['negocier']) ? '1' : '0' ?>"
     data-offer='<?= $offer ? h(json_encode([
         'id' => (int) $offer['id'],
         'statut' => $offer['statut'],
         'prix_propose' => (float) $offer['prix_propose'],
         'contre_offre_prix' => $offer['contre_offre_prix'] !== null ? (float) $offer['contre_offre_prix'] : null,
     ])) : '' ?>'>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content px-modal">
            <div class="modal-header">
                <h2 class="modal-title" id="negotiationTitle">Proposez votre prix</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <!-- Étape 1 : proposition -->
                <div class="neg-step" data-step="propose">
                    <p class="px-neg-suggested">Prix suggéré par le conducteur <strong><?= mad($basePrice) ?></strong></p>
                    <form id="offer-form" novalidate>
                        <label for="prix_propose" class="px-label">Votre offre (MAD)</label>
                        <div class="px-neg-input">
                            <button type="button" class="px-step-btn" data-delta="-5" aria-label="Diminuer de 5 MAD"><i class="bi bi-dash" aria-hidden="true"></i></button>
                            <input type="number" id="prix_propose" name="prix_propose" inputmode="decimal"
                                   min="<?= h((string) $minPrice) ?>" max="<?= h((string) $basePrice) ?>" step="1"
                                   value="<?= h((string) max($minPrice, round($basePrice * 0.8))) ?>" required>
                            <button type="button" class="px-step-btn" data-delta="5" aria-label="Augmenter de 5 MAD"><i class="bi bi-plus" aria-hidden="true"></i></button>
                        </div>
                        <p class="px-hint">Entre <?= mad($minPrice) ?> et <?= mad($basePrice) ?>.</p>
                        <p class="neg-error text-danger small" role="alert" hidden></p>
                        <button type="submit" class="btn-green w-100">Envoyer mon offre</button>
                    </form>
                </div>

                <!-- Étape 2 : attente -->
                <div class="neg-step text-center" data-step="waiting" hidden>
                    <div class="spinner-border text-success" role="status"><span class="visually-hidden">Chargement</span></div>
                    <p class="mt-3 mb-0">Offre de <strong class="neg-proposed"></strong> envoyée. En attente du conducteur…</p>
                </div>

                <!-- Étape 3 : contre-offre -->
                <div class="neg-step" data-step="counter" hidden>
                    <p class="px-neg-counter-label"><i class="bi bi-arrow-left-right" aria-hidden="true"></i> Le conducteur vous fait une contre-proposition</p>
                    <p class="px-neg-counter"><span class="neg-counter-price"></span></p>
                    <p class="px-hint text-center">Votre offre : <span class="neg-proposed"></span></p>
                    <input type="hidden" name="contre_offre_prix" class="neg-counter-field">
                    <div class="d-grid gap-2">
                        <button type="button" class="btn-green neg-accept">Accepter à <span class="neg-counter-price"></span></button>
                        <button type="button" class="btn-outline-login neg-refuse">Refuser</button>
                    </div>
                </div>

                <!-- Étape 4 : accord -->
                <div class="neg-step text-center" data-step="accepted" hidden>
                    <i class="bi bi-check-circle-fill px-neg-ok" aria-hidden="true"></i>
                    <p class="h5 mt-2">Accord trouvé à <span class="neg-final"></span></p>
                    <p class="px-hint">Finalisez votre réservation pour bloquer votre place.</p>
                    <button type="button" class="btn-green w-100 neg-book">Réserver à ce prix</button>
                </div>

                <!-- Étape 5 : refus -->
                <div class="neg-step text-center" data-step="refused" hidden>
                    <i class="bi bi-x-circle px-neg-ko" aria-hidden="true"></i>
                    <p class="mt-2">Offre refusée. Vous pouvez faire une nouvelle proposition ou réserver au prix conducteur.</p>
                    <button type="button" class="btn-outline-login w-100 neg-restart">Nouvelle offre</button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="../../assets/js/negotiation.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
