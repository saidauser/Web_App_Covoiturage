<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../models/Booking.php';
require_once __DIR__ . '/../../models/Review.php';

$bookingId = (int) ($_GET['booking'] ?? 0);
$booking = (new Booking($pdo))->findForPassenger($bookingId, $passengerId);
$reviewModel = new Review($pdo);

if (!$booking || $booking['statut'] !== 'terminee' || $reviewModel->exists((int) $booking['ride_id'], $passengerId)) {
    $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Ce trajet ne peut pas être évalué.'];
    header('Location: my-bookings.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT u.prenom, u.photo, v.type_vehicule FROM rides r
     JOIN users u ON u.id = r.driver_id JOIN vehicles v ON v.id = r.vehicle_id WHERE r.id = :id"
);
$stmt->execute([':id' => $booking['ride_id']]);
$driver = $stmt->fetch(PDO::FETCH_ASSOC);

$co2 = Review::computeCo2((float) $booking['distance_km'], $driver['type_vehicule'], (int) $booking['places_reservees']);

$criteria = [
    'note_ponctualite' => ['Ponctualité', 'Le conducteur était-il à l\'heure ?'],
    'note_courtoisie'  => ['Courtoisie & sympathie', 'L\'ambiance à bord était-elle agréable ?'],
    'note_conduite'    => ['Conduite', 'Vous êtes-vous senti en sécurité ?'],
];
$starLabels = [1 => 'Très mauvais', 2 => 'Moyen', 3 => 'Bien', 4 => 'Très bien', 5 => 'Excellent'];

$flash = takeFlash();
$pageTitle = 'Évaluer votre trajet';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<link rel="stylesheet" href="../../assets/css/passenger.css">

<main class="px-page">
    <div class="container px-narrow">
        <?php passengerNav('bookings', $me); ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> px-alert" role="alert"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <div class="px-panel">
            <div class="px-review-intro">
                <img src="<?= avatarUrl($driver['photo']) ?>" alt="" width="64" height="64">
                <div>
                    <h1>Comment s&apos;est passé votre trajet avec <?= h($driver['prenom']) ?> ?</h1>
                    <p class="px-meta"><?= h($booking['ville_depart'] . ' → ' . $booking['ville_arrivee']) ?> · <?= h(frDate($booking['date_depart'], 'd MMMM yyyy')) ?></p>
                </div>
            </div>

            <div class="px-co2-badge">
                <i class="bi bi-tree-fill" aria-hidden="true"></i>
                <div>
                    <strong>Bravo, <?= number_format($co2, 1, ',', ' ') ?> kg de CO<sub>2</sub> épargnés !</strong>
                    <span>C&apos;est l&apos;impact positif de ce trajet partagé.</span>
                </div>
            </div>

            <form method="post" action="../../controllers/ReviewController.php?action=create" class="px-review-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">

                <?php foreach ($criteria as $name => [$title, $hint]): ?>
                    <fieldset class="px-criterion">
                        <legend><?= h($title) ?><span><?= h($hint) ?></span></legend>
                        <div class="px-stars">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" id="<?= $name . '-' . $i ?>" name="<?= $name ?>" value="<?= $i ?>" required>
                                <label for="<?= $name . '-' . $i ?>" title="<?= $starLabels[$i] ?>">
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                    <span class="visually-hidden"><?= $i ?> étoile<?= $i > 1 ? 's' : '' ?> — <?= $starLabels[$i] ?></span>
                                </label>
                            <?php endfor; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>

                <div>
                    <label for="commentaire" class="px-label">Commentaire (facultatif)</label>
                    <textarea id="commentaire" name="commentaire" class="form-control px-input" rows="4" maxlength="1000"
                              placeholder="Partagez votre expérience avec la communauté…"></textarea>
                </div>

                <button type="submit" class="btn-green w-100">Publier mon avis</button>
            </form>
        </div>
    </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
