<?php
/**
 * BookingController — réservation (directe ou au prix négocié), PIN et annulation.
 * Actions : create | cancel
 */
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../models/Booking.php';
require_once __DIR__ . '/../models/Offer.php';
require_once __DIR__ . '/../models/Payment.php';

$passengerId = requireRole('passenger');
requirePostWithCsrf();

$bookingModel = new Booking($pdo);
$action = $_GET['action'] ?? '';

switch ($action) {

    case 'create':
        $rideId = postInt('ride_id');
        $places = postInt('places_reservees');
        $offerId = postInt('offer_id');
        $back = PASSENGER_VIEWS . 'ride-details.php?id=' . $rideId;

        $stmt = $pdo->prepare("SELECT driver_id, prix_de_base, places_restantes FROM rides WHERE id = :id");
        $stmt->execute([':id' => $rideId]);
        $ride = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ride) {
            redirectWithFlash(PASSENGER_VIEWS . 'search.php', 'danger', 'Trajet introuvable.');
        }
        if ($places < 1 || $places > (int) $ride['places_restantes']) {
            redirectWithFlash($back, 'danger', 'Nombre de places invalide.');
        }

        $dup = $pdo->prepare(
            "SELECT 1 FROM bookings WHERE ride_id = :r AND passenger_id = :p AND statut IN ('en_attente','confirmee')"
        );
        $dup->execute([':r' => $rideId, ':p' => $passengerId]);
        if ($dup->fetchColumn()) {
            redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'warning', 'Vous avez déjà une réservation sur ce trajet.');
        }

        // Le prix est toujours recalculé côté serveur : jamais celui envoyé par le navigateur.
        $unitPrice = (float) $ride['prix_de_base'];
        if ($offerId > 0) {
            $offer = (new Offer($pdo))->findById($offerId);
            if ($offer
                && (int) $offer['passenger_id'] === $passengerId
                && (int) $offer['ride_id'] === $rideId
                && $offer['statut'] === 'acceptee') {
                $unitPrice = Offer::agreedPrice($offer);
            }
        }

        try {
            $booking = $bookingModel->create($rideId, $passengerId, $places, round($unitPrice * $places, 2));
        } catch (RuntimeException $e) {
            redirectWithFlash($back, 'danger', $e->getMessage());
        }

        notifyUser($pdo, (int) $ride['driver_id'], 'Nouvelle réservation', "{$places} place(s) réservée(s) sur votre trajet.", 'alerte');

        header('Location: ' . PASSENGER_VIEWS . 'my-bookings.php?pay=' . $booking['id']);
        exit;

    case 'cancel':
        $bookingId = postInt('booking_id');
        if (!$bookingModel->cancel($bookingId, $passengerId)) {
            redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'danger', 'Cette réservation ne peut plus être annulée.');
        }
        $refunded = (new Payment($pdo))->refund($bookingId);
        redirectWithFlash(
            PASSENGER_VIEWS . 'my-bookings.php',
            'success',
            $refunded ? 'Réservation annulée. Vos fonds bloqués vous ont été remboursés.' : 'Réservation annulée.'
        );

    default:
        redirectWithFlash(PASSENGER_VIEWS . 'search.php', 'danger', 'Action inconnue.');
}
