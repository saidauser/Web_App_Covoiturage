<?php
declare(strict_types=1);

/*
 * Validation du PIN côté conducteur.
 *
 * Réutilise les modèles Booking et Payment de l'équipe.
 * Aucun JavaScript nécessaire.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION['user_id'])
    || ($_SESSION['role'] ?? '') !== 'driver'
) {
    header('Location: ../auth/login.php');
    exit;
}

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../models/Booking.php';
require_once __DIR__ . '/../../models/Payment.php';

$pdo = Database::getInstance();

$driverId = (int) $_SESSION['user_id'];
$bookingModel = new Booking($pdo);
$paymentModel = new Payment($pdo);

if (empty($_SESSION['driver_pin_csrf'])) {
    $_SESSION['driver_pin_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = (string) $_SESSION['driver_pin_csrf'];

$error = '';
$success = (string) ($_SESSION['driver_pin_success'] ?? '');
unset($_SESSION['driver_pin_success']);

$requestedBookingId = filter_var(
    $_GET['booking_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$selectedBookingId = $requestedBookingId === false
    ? 0
    : (int) $requestedBookingId;
$bookings = [];
$listAvailable = true;

/*
 * Limitation des erreurs de PIN dans la session :
 * cinq erreurs maximum, puis quinze minutes d'attente.
 */
$attemptKey = 'driver_pin_attempts_' . $driverId;

if (!isset($_SESSION[$attemptKey])) {
    $_SESSION[$attemptKey] = [
        'count' => 0,
        'blocked_until' => 0,
    ];
}

$attempts = &$_SESSION[$attemptKey];

if (
    (int) $attempts['blocked_until'] > 0
    && (int) $attempts['blocked_until'] <= time()
) {
    $attempts = [
        'count' => 0,
        'blocked_until' => 0,
    ];
}

function pinEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function pinDate(string $value): string
{
    $timestamp = strtotime($value);

    return $timestamp === false
        ? $value
        : date('d/m/Y à H:i', $timestamp);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $rawBookingId = $_POST['booking_id'] ?? '';
    $rawPin = $_POST['pin_code'] ?? '';

    $validBookingId = is_string($rawBookingId)
        ? filter_var(
            $rawBookingId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    $selectedBookingId = $validBookingId === false
        ? 0
        : (int) $validBookingId;

    $pin = is_string($rawPin) ? trim($rawPin) : '';

    if (
        !is_string($submittedToken)
        || !hash_equals($csrfToken, $submittedToken)
    ) {
        $error = 'Le formulaire a expiré. Recharge la page et réessaie.';
    } elseif ((int) $attempts['blocked_until'] > time()) {
        $error = 'Trop de codes incorrects. Réessaie dans quinze minutes.';
    } elseif ($selectedBookingId < 1) {
        $error = 'Sélectionne une réservation.';
    } elseif (!preg_match('/^[0-9]{4}$/D', $pin)) {
        $error = 'Le code PIN doit contenir exactement quatre chiffres.';
    } else {
        try {
            /*
             * Recherche uniquement parmi les trajets
             * appartenant au conducteur connecté.
             */
            $statement = $pdo->prepare(
                'SELECT b.ride_id
                 FROM bookings b
                 INNER JOIN rides r ON r.id = b.ride_id
                 WHERE b.id = :booking_id
                   AND r.driver_id = :driver_id'
            );

            $statement->execute([
                ':booking_id' => $selectedBookingId,
                ':driver_id' => $driverId,
            ]);

            $rideId = $statement->fetchColumn();

            if ($rideId === false) {
                throw new RuntimeException(
                    'Cette réservation ne fait pas partie de tes trajets.'
                );
            }

            $rideId = (int) $rideId;

            $pdo->beginTransaction();

            /*
             * Verrouillage du trajet pour garder les modifications
             * cohérentes pendant la validation.
             */
            $statement = $pdo->prepare(
                'SELECT id, statut
                 FROM rides
                 WHERE id = :ride_id
                   AND driver_id = :driver_id
                 FOR UPDATE'
            );

            $statement->execute([
                ':ride_id' => $rideId,
                ':driver_id' => $driverId,
            ]);

            $ride = $statement->fetch(PDO::FETCH_ASSOC);

            if (
                !$ride
                || !in_array(
                    $ride['statut'],
                    ['actif', 'complet'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Ce trajet est annulé, terminé ou indisponible.'
                );
            }

            /*
             * Verrouillage des réservations du trajet.
             */
            $statement = $pdo->prepare(
                'SELECT id, statut
                 FROM bookings
                 WHERE ride_id = :ride_id
                 ORDER BY id
                 FOR UPDATE'
            );

            $statement->execute([':ride_id' => $rideId]);

            $rideBookings = $statement->fetchAll(PDO::FETCH_ASSOC);
            $selectedBooking = null;

            foreach ($rideBookings as $booking) {
                if ((int) $booking['id'] === $selectedBookingId) {
                    $selectedBooking = $booking;
                    break;
                }
            }

            if (
                !$selectedBooking
                || $selectedBooking['statut'] !== 'confirmee'
            ) {
                throw new RuntimeException(
                    'Cette réservation doit être confirmée et non encore terminée.'
                );
            }

            /*
             * Le paiement doit être bloqué avant la validation.
             */
            $statement = $pdo->prepare(
                'SELECT id, statut
                 FROM payments
                 WHERE booking_id = :booking_id
                 FOR UPDATE'
            );

            $statement->execute([
                ':booking_id' => $selectedBookingId,
            ]);

            $payment = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$payment || $payment['statut'] !== 'bloque') {
                throw new RuntimeException(
                    'Cette réservation ne possède pas de paiement bloqué à valider.'
                );
            }

            /*
             * Vérification avec le modèle existant.
             * Le PIN est conservé comme texte : "0042" reste "0042".
             */
            if (
                !$bookingModel->verifyPin(
                    $selectedBookingId,
                    $driverId,
                    $pin
                )
            ) {
                $attempts['count']++;

                if ((int) $attempts['count'] >= 5) {
                    $attempts['blocked_until'] = time() + 900;

                    throw new RuntimeException(
                        'Cinq codes incorrects. Réessaie dans quinze minutes.'
                    );
                }

                throw new RuntimeException(
                    'Code PIN incorrect. Demande au passager de vérifier son code.'
                );
            }

            if (!$paymentModel->release($selectedBookingId)) {
                throw new RuntimeException(
                    'Le paiement ne peut pas être validé actuellement.'
                );
            }

            if (
                !$bookingModel->setStatus(
                    $selectedBookingId,
                    'terminee'
                )
            ) {
                throw new RuntimeException(
                    'La réservation ne peut pas être terminée actuellement.'
                );
            }

            /*
             * Le trajet est terminé seulement si toutes ses autres
             * réservations sont terminées, annulées ou refusées.
             */
            $hasRemainingBooking = false;

            foreach ($rideBookings as $booking) {
                if ((int) $booking['id'] === $selectedBookingId) {
                    continue;
                }

                if (
                    in_array(
                        $booking['statut'],
                        ['en_attente', 'confirmee'],
                        true
                    )
                ) {
                    $hasRemainingBooking = true;
                    break;
                }
            }

            if (!$hasRemainingBooking) {
                $statement = $pdo->prepare(
                    "UPDATE rides
                     SET statut = 'termine'
                     WHERE id = :ride_id
                       AND driver_id = :driver_id"
                );

                $statement->execute([
                    ':ride_id' => $rideId,
                    ':driver_id' => $driverId,
                ]);
            }

            $pdo->commit();

            $attempts = [
                'count' => 0,
                'blocked_until' => 0,
            ];

            $_SESSION['driver_pin_success'] =
                'PIN validé : réservation terminée et paiement simulé '
                . 'versé au conducteur.'
                . (
                    $hasRemainingBooking
                    ? ' Il reste d’autres réservations à traiter sur ce trajet.'
                    : ' Le trajet est maintenant terminé.'
                );

            /*
             * Évite de renvoyer le formulaire lors d'un rafraîchissement.
             */
            header('Location: validate-pin.php', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception instanceof PDOException) {
                error_log(
                    'Validation PIN : ' . $exception->getMessage()
                );

                $error = 'Une erreur de base de données empêche la validation.';
            } elseif ($exception instanceof RuntimeException) {
                $error = $exception->getMessage();
            } else {
                error_log(
                    'Validation PIN : ' . $exception->getMessage()
                );

                $error = 'La validation a échoué. Réessaie plus tard.';
            }
        }
    }
}

/*
 * Liste des réservations pouvant être validées.
 * Le PIN n'est jamais envoyé dans le HTML.
 */
try {
    $statement = $pdo->prepare(
        "SELECT
            b.id,
            b.places_reservees,
            r.ville_depart,
            r.ville_arrivee,
            r.date_depart,
            u.prenom,
            u.nom
         FROM bookings b
         INNER JOIN rides r ON r.id = b.ride_id
         INNER JOIN users u ON u.id = b.passenger_id
         INNER JOIN payments p ON p.booking_id = b.id
         WHERE r.driver_id = :driver_id
           AND r.statut IN ('actif', 'complet')
           AND b.statut = 'confirmee'
           AND p.statut = 'bloque'
         ORDER BY r.date_depart ASC, b.id ASC"
    );

    $statement->execute([':driver_id' => $driverId]);
    $bookings = $statement->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $selectedBookingId > 0) {
        $bookingIsAvailable = false;
        foreach ($bookings as $booking) {
            if ((int) $booking['id'] === $selectedBookingId) {
                $bookingIsAvailable = true;
                break;
            }
        }

        if (!$bookingIsAvailable) {
            $selectedBookingId = 0;
            $error = 'Cette réservation n’est pas disponible pour la validation du PIN.';
        }
    }
} catch (PDOException $exception) {
    error_log(
        'Liste des réservations PIN : ' . $exception->getMessage()
    );

    $listAvailable = false;
    $error = 'Impossible de charger les réservations actuellement.';
}

$isBlocked = (int) $attempts['blocked_until'] > time();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Validation du PIN — Covoiturage</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 32px 16px;
            background: #f3f6f5;
            color: #24332d;
            font-family: Arial, sans-serif;
            line-height: 1.6;
        }

        main {
            max-width: 720px;
            margin: 0 auto;
        }

        .card {
            padding: 32px;
            background: #fff;
            border: 1px solid #dce7e1;
            border-radius: 16px;
        }

        .eyebrow {
            margin: 0;
            color: #087443;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        h1 {
            margin: 8px 0 12px;
            font-size: 28px;
            line-height: 1.25;
        }

        .intro,
        .help {
            color: #53645c;
        }

        label {
            display: block;
            margin: 22px 0 8px;
            font-weight: bold;
        }

        select,
        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #aebfb5;
            border-radius: 8px;
            background: #fff;
            color: #24332d;
            font: inherit;
        }

        select:focus,
        input:focus,
        button:focus-visible {
            outline: 3px solid #aadfc5;
            outline-offset: 2px;
        }

        #pin_code {
            max-width: 230px;
            font-size: 30px;
            letter-spacing: 12px;
            text-align: center;
        }

        .help {
            margin: 8px 0 0;
            font-size: 14px;
        }

        button {
            width: 100%;
            margin-top: 26px;
            padding: 14px 18px;
            border: 0;
            border-radius: 8px;
            background: #087443;
            color: #fff;
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #065b35;
        }

        .alert {
            margin: 20px 0;
            padding: 14px 16px;
            border-radius: 8px;
        }

        .success {
            background: #e5f5ec;
            color: #175a36;
            border: 1px solid #a9d7bb;
        }

        .error {
            background: #fff0ee;
            color: #932d23;
            border: 1px solid #e9b7b1;
        }

        .info {
            background: #edf3fa;
            color: #294c70;
            border: 1px solid #c5d7ea;
        }

        .explanation {
            margin-top: 26px;
            padding-top: 18px;
            border-top: 1px solid #e0e8e3;
            font-size: 14px;
            color: #53645c;
        }

        @media (max-width: 480px) {
            .card {
                padding: 22px 18px;
            }

            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
<main>
    <section class="card" aria-labelledby="page-title">
        <p><a href="/Web_App_Covoiturage/controllers/RideController.php?page=requests">← Retour aux demandes reçues</a></p>
        <p class="eyebrow">Espace conducteur</p>

        <h1 id="page-title">Valider le code PIN</h1>

        <p class="intro">
            Sélectionne le passager concerné, puis saisis le code
            à quatre chiffres qu’il te communique.
        </p>

        <?php if ($success !== ''): ?>
            <div class="alert success" role="status">
                <?= pinEscape($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert error" role="alert">
                <?= pinEscape($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($isBlocked): ?>
            <div class="alert info">
                La saisie est temporairement bloquée.
                Recharge cette page après la période d’attente.
            </div>

        <?php elseif ($listAvailable && empty($bookings)): ?>
            <div class="alert info">
                Aucune réservation à valider pour le moment.
                Une réservation doit être confirmée, avec un paiement
                bloqué, et appartenir à l’un de tes trajets en cours.
            </div>

        <?php elseif ($listAvailable): ?>
            <form method="post" action="validate-pin.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= pinEscape($csrfToken) ?>"
                >

                <label for="booking_id">
                    Réservation du passager
                </label>

                <select id="booking_id" name="booking_id" required>
                    <option value="">Choisir une réservation</option>

                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        $optionLabel =
                            '#' . $booking['id']
                            . ' — '
                            . $booking['prenom'] . ' ' . $booking['nom']
                            . ' — '
                            . $booking['ville_depart']
                            . ' → '
                            . $booking['ville_arrivee']
                            . ' — '
                            . pinDate($booking['date_depart']);
                        ?>

                        <option
                            value="<?= (int) $booking['id'] ?>"
                            <?= $selectedBookingId === (int) $booking['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= pinEscape($optionLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="pin_code">
                    Code PIN du passager
                </label>

                <input
                    type="text"
                    id="pin_code"
                    name="pin_code"
                    inputmode="numeric"
                    pattern="[0-9]{4}"
                    minlength="4"
                    maxlength="4"
                    placeholder="0000"
                    autocomplete="off"
                    aria-describedby="pin-help"
                    required
                >

                <p id="pin-help" class="help">
                    Saisis les quatre chiffres, y compris les éventuels
                    zéros au début du code.
                </p>

                <button type="submit">
                    Valider le PIN et terminer la réservation
                </button>
            </form>
        <?php endif; ?>

        <div class="explanation">
            La validation termine la réservation et libère son paiement
            simulé. Le trajet est terminé lorsqu’il ne reste aucune
            réservation en attente ou confirmée.
        </div>
    </section>
</main>
</body>
</html>