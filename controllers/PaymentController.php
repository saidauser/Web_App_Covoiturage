<?php
/**
 * PaymentController — paiement simulé sous séquestre.
 * Passager   : pay           -> fonds "bloque", réservation "confirmee"
 * Conducteur : validate_pin  -> fonds "verse_au_conducteur", réservation "terminee" (JSON)
 */
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../models/Booking.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/_helpers.php';
$bookingModel = new Booking($pdo);
$paymentModel = new Payment($pdo);
$action = $_GET['action'] ?? '';

function isValidSimulatedCard(): bool
{
    $number = preg_replace('/\D/', '', (string) ($_POST['card_number'] ?? ''));
    $expiry = (string) ($_POST['card_expiry'] ?? '');
    $cvv = (string) ($_POST['card_cvv'] ?? '');

    if (strlen($number) !== 16 || !preg_match('/^\d{3}$/', $cvv)) {
        return false;
    }
    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $m)) {
        return false;
    }
    $expiresAt = DateTime::createFromFormat('y-m-d', "{$m[2]}-{$m[1]}-01")->modify('last day of this month');
    if ($expiresAt < new DateTime('today')) {
        return false;
    }

    // Contrôle de Luhn.
    $sum = 0;
    foreach (str_split(strrev($number)) as $i => $digit) {
        $d = (int) $digit * ($i % 2 ? 2 : 1);
        $sum += $d > 9 ? $d - 9 : $d;
    }
    return $sum % 10 === 0;
}

switch ($action) {

    case 'pay':
        $passengerId = requireRole('passenger');
        requirePostWithCsrf();

        $bookingId = postInt('booking_id');
        $mode = $_POST['mode_paiement'] ?? '';
        $back = PASSENGER_VIEWS . 'my-bookings.php?pay=' . $bookingId;

        $booking = $bookingModel->findForPassenger($bookingId, $passengerId);
        if (!$booking || $booking['statut'] !== 'en_attente') {
            redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'danger', 'Cette réservation ne peut pas être payée.');
        }
        if ($paymentModel->findByBooking($bookingId)) {
            redirectWithFlash(PASSENGER_VIEWS . 'my-bookings.php', 'warning', 'Cette réservation est déjà payée.');
        }
        if (!in_array($mode, ['simulation_carte', 'paypal'], true)) {
            redirectWithFlash($back, 'danger', 'Choisissez un mode de paiement.');
        }
        if ($mode === 'simulation_carte' && !isValidSimulatedCard()) {
            redirectWithFlash($back, 'danger', 'Carte invalide. Test : 4242 4242 4242 4242, date future, CVV 123.');
        }

        // Le montant vient de la base (bookings.prix_final) ; le champ "montant" du formulaire est indicatif.
        $pdo->beginTransaction();
        try {
            $ref = $paymentModel->createBlocked($bookingId, (float) $booking['prix_final'], $mode);
            $bookingModel->setStatus($bookingId, 'confirmee');
            notifyUser(
                $pdo,
                $passengerId,
                'Réservation confirmée',
                "Votre code secret pour monter dans le véhicule est : {$booking['pin_code']}",
                'rappel'
            );
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            redirectWithFlash($back, 'danger', 'Le paiement a échoué, aucun montant n\'a été prélevé.');
        }

        redirectWithFlash(
            PASSENGER_VIEWS . 'my-bookings.php?ticket=' . $bookingId,
            'success',
            "Paiement sécurisé effectué (réf. {$ref}). Vos fonds sont bloqués jusqu'à la validation du code PIN."
        );

    case 'validate_pin':
        $driverId = requireRole('driver', true);
        requirePostWithCsrf(true);

        $bookingId = postInt('booking_id');
        $pin = preg_replace('/\D/', '', (string) ($_POST['pin_code'] ?? ''));

        if (strlen($pin) !== 4 || !$bookingModel->verifyPin($bookingId, $driverId, $pin)) {
            jsonResponse(['success' => false, 'message' => 'Code PIN incorrect.'], 422);
        }

        $pdo->beginTransaction();
        $paymentModel->release($bookingId);
        $bookingModel->setStatus($bookingId, 'terminee');
        $pdo->commit();

        jsonResponse(['success' => true, 'message' => 'PIN validé, les fonds sont versés au conducteur.']);

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
