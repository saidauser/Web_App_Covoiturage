<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../models/Booking.php';

$bookings = (new Booking($pdo))->getByPassenger($passengerId);
$payId = (int) ($_GET['pay'] ?? 0);
$ticketId = (int) ($_GET['ticket'] ?? 0);

$statusLabels = [
    'en_attente' => ['En attente de paiement', 'is-pending'],
    'confirmee'  => ['Confirmée', 'is-confirmed'],
    'terminee'   => ['Terminée', 'is-done'],
    'annulee'    => ['Annulée', 'is-cancelled'],
    'refusee'    => ['Refusée', 'is-cancelled'],
];

$upcoming = array_filter($bookings, fn($b) => in_array($b['statut'], ['en_attente', 'confirmee'], true));
$past = array_filter($bookings, fn($b) => !in_array($b['statut'], ['en_attente', 'confirmee'], true));
$payBooking = null;
foreach ($bookings as $b) {
    if ((int) $b['id'] === $payId && $b['statut'] === 'en_attente' && !$b['payment_statut']) {
        $payBooking = $b;
    }
}

$flash = takeFlash();
$pageTitle = 'Mes réservations';
include __DIR__ . '/../includes/header.php';


function renderBooking(array $b, array $labels, string $csrf, int $ticketId): void
{
    [$label, $cls] = $labels[$b['statut']] ?? [$b['statut'], ''];
    $isMoto = $b['type_vehicule'] === 'moto';
    ?>
    <article class="px-booking<?= $ticketId === (int) $b['id'] ? ' is-highlight' : '' ?>" id="booking-<?= (int) $b['id'] ?>">
        <div class="px-booking-info">
            <div class="px-booking-head">
                <span class="px-status <?= $cls ?>"><?= h($label) ?></span>
                <span class="px-booking-date"><i class="bi bi-calendar3" aria-hidden="true"></i> <?= h(frDate($b['date_depart'])) ?></span>
            </div>
            <h3 class="px-booking-route">
                <?= h($b['ville_depart']) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i><span class="visually-hidden">vers</span> <?= h($b['ville_arrivee']) ?>
            </h3>
            <p class="px-meta">
                <i class="bi <?= $isMoto ? 'bi-scooter' : 'bi-car-front-fill' ?>" aria-hidden="true"></i>
                <?= h($b['marque'] . ' ' . $b['modele'] . ' · ' . $b['couleur']) ?>
                <?php if ($b['statut'] === 'confirmee'): ?> · <span class="font-monospace"><?= h($b['immatriculation']) ?></span><?php endif; ?>
            </p>
            <div class="px-driver">
                <img src="<?= avatarUrl($b['driver_photo']) ?>" alt="" width="40" height="40">
                <div>
                    <p class="px-driver-name"><?= h($b['driver_prenom'] . ' ' . mb_substr($b['driver_nom'], 0, 1) . '.') ?></p>
                    <p class="px-driver-sub"><i class="bi bi-star-fill" aria-hidden="true"></i> <?= number_format((float) $b['note_moyenne'], 1, ',', '') ?></p>
                </div>
            </div>
            <p class="px-booking-price">
                <?= (int) $b['places_reservees'] ?> place<?= $b['places_reservees'] > 1 ? 's' : '' ?> · <strong><?= mad((float) $b['prix_final']) ?></strong>
                <?php if ($b['payment_statut'] === 'bloque'): ?>
                    <span class="px-pill px-pill-eco"><i class="bi bi-lock-fill" aria-hidden="true"></i>Fonds sécurisés</span>
                <?php elseif ($b['payment_statut'] === 'rembourse'): ?>
                    <span class="px-pill"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Remboursé</span>
                <?php endif; ?>
            </p>

            <div class="px-actions">
                <?php if ($b['statut'] === 'en_attente' && !$b['payment_statut']): ?>
                    <a href="my-bookings.php?pay=<?= (int) $b['id'] ?>" class="btn-green"><i class="bi bi-credit-card" aria-hidden="true"></i> Payer et confirmer</a>
                <?php endif; ?>
                <?php if ($b['statut'] === 'terminee' && !(int) $b['has_review']): ?>
                    <a href="review.php?booking=<?= (int) $b['id'] ?>" class="btn-green"><i class="bi bi-star" aria-hidden="true"></i> Évaluer le trajet</a>
                <?php endif; ?>
                <?php if (in_array($b['statut'], ['en_attente', 'confirmee'], true)): ?>
                    <form method="post" action="../../controllers/BookingController.php?action=cancel"
                          onsubmit="return confirm('Annuler cette réservation ? Les fonds bloqués vous seront remboursés.');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                        <button type="submit" class="btn-outline-login">Annuler</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($b['statut'] === 'confirmee'): ?>
            <div class="px-ticket" aria-labelledby="pin-<?= (int) $b['id'] ?>">
                <p class="px-ticket-label"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Code PIN d&apos;embarquement</p>
                <p class="px-pin" id="pin-<?= (int) $b['id'] ?>" aria-label="Code PIN <?= implode(' ', str_split($b['pin_code'])) ?>">
                    <?php foreach (str_split($b['pin_code']) as $digit): ?><span aria-hidden="true"><?= h($digit) ?></span><?php endforeach; ?>
                </p>
                <p class="px-ticket-note">À communiquer verbalement au conducteur uniquement lors de votre montée dans le véhicule.</p>
                <p class="px-ticket-ref">Réf. <?= h($b['transaction_ref']) ?></p>
            </div>
        <?php endif; ?>
    </article>
    <?php
}
?>
<link rel="stylesheet" href="../../assets/css/passenger.css">

<main class="px-page">
    <div class="container">
        <?php passengerNav('bookings', $me); ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> px-alert" role="alert"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <header class="px-head">
            <span class="section-label"><i class="bi bi-ticket-perforated" aria-hidden="true"></i> MES VOYAGES</span>
            <h1>Mes réservations</h1>
        </header>

        <?php if (!$bookings): ?>
            <div class="px-empty">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <h2>Aucune réservation pour l&apos;instant</h2>
                <p>Trouvez un trajet et voyagez à petit prix.</p>
                <a href="search.php" class="btn-green">Rechercher un trajet</a>
            </div>
        <?php else: ?>
            <section aria-labelledby="up-title" class="px-section">
                <h2 id="up-title" class="px-section-title">À venir <span><?= count($upcoming) ?></span></h2>
                <?php if (!$upcoming): ?><p class="px-muted-box">Aucun trajet à venir.</p><?php endif; ?>
                <?php foreach ($upcoming as $b) renderBooking($b, $statusLabels, $csrfToken, $ticketId); ?>
            </section>

            <?php if ($past): ?>
                <section aria-labelledby="past-title" class="px-section">
                    <h2 id="past-title" class="px-section-title">Historique <span><?= count($past) ?></span></h2>
                    <?php foreach ($past as $b) renderBooking($b, $statusLabels, $csrfToken, $ticketId); ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<?php if ($payBooking): ?>
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content px-modal" method="post" action="../../controllers/PaymentController.php?action=pay">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <input type="hidden" name="booking_id" value="<?= (int) $payBooking['id'] ?>">

            <div class="modal-header">
                <h2 class="modal-title" id="paymentTitle">Paiement sécurisé</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <div class="px-pay-summary">
                    <span><?= h($payBooking['ville_depart'] . ' → ' . $payBooking['ville_arrivee']) ?> · <?= (int) $payBooking['places_reservees'] ?> place(s)</span>
                    <label for="montant" class="visually-hidden">Montant</label>
                    <input id="montant" name="montant" class="px-pay-amount" value="<?= h(mad((float) $payBooking['prix_final'])) ?>" readonly>
                </div>

                <fieldset class="px-pay-modes">
                    <legend class="px-label">Mode de paiement</legend>
                    <input type="radio" class="btn-check" name="mode_paiement" id="mode-carte" value="simulation_carte" checked>
                    <label for="mode-carte"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i> Carte bancaire</label>
                    <input type="radio" class="btn-check" name="mode_paiement" id="mode-paypal" value="paypal">
                    <label for="mode-paypal"><i class="bi bi-paypal" aria-hidden="true"></i> PayPal</label>
                </fieldset>

                <div id="card-fields" class="px-card-fields">
                    <div>
                        <label for="card_number" class="px-label">Numéro de carte</label>
                        <input id="card_number" name="card_number" class="form-control px-input" inputmode="numeric"
                               autocomplete="cc-number" placeholder="4242 4242 4242 4242" maxlength="19" required>
                    </div>
                    <div class="px-card-row">
                        <div>
                            <label for="card_expiry" class="px-label">Expiration</label>
                            <input id="card_expiry" name="card_expiry" class="form-control px-input" placeholder="MM/AA"
                                   autocomplete="cc-exp" maxlength="5" pattern="(0[1-9]|1[0-2])/[0-9]{2}" required>
                        </div>
                        <div>
                            <label for="card_cvv" class="px-label">CVV</label>
                            <input id="card_cvv" name="card_cvv" class="form-control px-input" inputmode="numeric"
                                   autocomplete="cc-csc" maxlength="3" pattern="[0-9]{3}" required>
                        </div>
                    </div>
                    <p class="px-hint mb-0">Paiement simulé : aucune donnée bancaire n&apos;est enregistrée.</p>
                </div>

                <div class="px-escrow">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <p>Vos fonds restent bloqués et sécurisés. L&apos;argent n&apos;est versé au conducteur qu&apos;une fois votre code PIN validé à bord.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn-green w-100">Payer <?= mad((float) $payBooking['prix_final']) ?></button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('paymentModal');
    var cardFields = document.getElementById('card-fields');
    var cardInputs = cardFields.querySelectorAll('input');

    document.querySelectorAll('input[name="mode_paiement"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var isCard = this.value === 'simulation_carte';
            cardFields.hidden = !isCard;
            cardInputs.forEach(function (i) { i.required = isCard; });
        });
    });

    document.getElementById('card_number').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 16).replace(/(.{4})(?=.)/g, '$1 ');
    });
    document.getElementById('card_expiry').addEventListener('input', function () {
        var v = this.value.replace(/\D/g, '').slice(0, 4);
        this.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v;
    });

    if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
