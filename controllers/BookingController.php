<?php
/**
 * BookingController — Réservation (directe ou négociée), génération du PIN aléatoire et annulation.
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

/**
 * Génère un code PIN secret aléatoire à 4 chiffres (ex: "8492", "3104")
 * Cryptographiquement sécurisé grâce à random_int()
 */
function generatePinCode(): string
{
    return (string) random_int(1000, 9999);
}

switch ($action) {

    case 'create':
        $rideId = postInt('ride_id');
        $places = postInt('places_reservees');
        $offerId = postInt('offer_id');
        $back = PASSENGER_VIEWS . 'ride-details.php?id=' . $rideId;

        // 1. Vérification du trajet
        $stmt = $pdo->prepare("SELECT driver_id, prix_de_base, places_restantes FROM rides WHERE id = :id");
        $stmt->execute([':id' => $rideId]);
        $ride = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ride) {
            redirectWithFlash(PASSENGER_VIEWS . 'search.php', 'danger', 'Trajet introuvable.');
        }
        if ($places < 1 || $places > (int) $ride['places_restantes']) {
            redirectWithFlash($back, 'danger', 'Nombre de places invalide.');
        }

        // 2. Empêcher les doublons de réservation sur le même trajet
        $dup = $pdo->prepare(
            "SELECT 1 FROM bookings WHERE ride_id = :r AND passenger_id = :p AND statut IN ('en_attente','confirmee')"
        );
        $dup->execute([':r' => $rideId, ':p' => $passengerId]);
        if ($dup->fetchColumn()) {
            redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'warning', 'Vous avez déjà une réservation sur ce trajet.');
        }

        // 3. Calcul du prix (normal ou négocié InDrive)
        $unitPrice = (float) $ride['prix_de_base'];
        if ($offerId > 0) {
            $offer = (new Offer($pdo))->findById($offerId);
            if ($offer
                && (int) $offer['passenger_id'] === $passengerId
                && (int) $offer['ride_id'] === $rideId
                && $offer['statut'] === 'acceptee') {
                $unitPrice = Offer::agreedPrice($offer);
            } else {
                redirectWithFlash(
                    $back,
                    'danger',
                    'Le prix négocié n’est pas encore accepté par le conducteur.'
                );
            }
        }

        $totalPrice = round($unitPrice * $places, 2);

        // 4. GÉNÉRATION DU CODE PIN ALÉATOIRE À 4 CHIFFRES
        $pinCode = generatePinCode();

        try {
            // Création de la réservation avec le code PIN aléatoire
            $booking = $bookingModel->create($rideId, $passengerId, $places, $totalPrice, $pinCode);
        } catch (RuntimeException $e) {
            redirectWithFlash($back, 'danger', $e->getMessage());
        }

        // 5. Notifications automatiques
        notifyUser($pdo, (int) $ride['driver_id'], 'Nouvelle réservation', "{$places} place(s) réservée(s) sur votre trajet.", 'alerte');
        notifyUser($pdo, $passengerId, 'Réservation confirmée', "Votre code secret d'embarquement est le : {$pinCode}", 'rappel');

        // Redirection vers mes réservations avec simulation du paiement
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