<?php
/**
 * ReviewController — avis multicritères, moyenne du conducteur et gain CO2.
 * Action : create
 */
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../models/Booking.php';
require_once __DIR__ . '/../models/Review.php';
require_once __DIR__ . '/_helpers.php';
$passengerId = requireRole('passenger');
requirePostWithCsrf();

if (($_GET['action'] ?? '') !== 'create') {
    redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'danger', 'Action inconnue.');
}

$bookingId = postInt('booking_id');
$back = PASSENGER_VIEWS . 'review.php?booking=' . $bookingId;

$booking = (new Booking($pdo))->findForPassenger($bookingId, $passengerId);
if (!$booking || $booking['statut'] !== 'terminee') {
    redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'danger', 'Vous pourrez noter ce trajet une fois terminé.');
}

$reviewModel = new Review($pdo);
if ($reviewModel->exists((int) $booking['ride_id'], $passengerId)) {
    redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'warning', 'Vous avez déjà évalué ce trajet.');
}

$notes = [];
foreach (['note_ponctualite', 'note_courtoisie', 'note_conduite'] as $field) {
    $value = filter_input(INPUT_POST, $field, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    if (!$value) {
        redirectWithFlash($back, 'danger', 'Merci de noter les 3 critères (1 à 5 étoiles).');
    }
    $notes[$field] = $value;
}

$commentaire = trim(strip_tags((string) ($_POST['commentaire'] ?? '')));
if (mb_strlen($commentaire) > 1000) {
    redirectWithFlash($back, 'danger', 'Le commentaire ne doit pas dépasser 1000 caractères.');
}

$stmt = $pdo->prepare("SELECT v.type_vehicule FROM rides r JOIN vehicles v ON v.id = r.vehicle_id WHERE r.id = :id");
$stmt->execute([':id' => $booking['ride_id']]);
$co2 = Review::computeCo2((float) $booking['distance_km'], (string) $stmt->fetchColumn(), (int) $booking['places_reservees']);

$reviewModel->create([
    'ride_id'     => (int) $booking['ride_id'],
    'reviewer_id' => $passengerId,
    'reviewed_id' => (int) $booking['driver_id'],
    'commentaire' => $commentaire,
] + $notes, $co2);

redirectWithFlash(
    PASSENGER_VIEWS . 'my-bookings.php',
    'success',
    'Merci pour votre avis ! Ce trajet partagé a évité ' . number_format($co2, 1, ',', ' ') . ' kg de CO2.'
);
