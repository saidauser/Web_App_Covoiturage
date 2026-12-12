<?php
/**
 * OfferController — négociation InDrive (AJAX passager, formulaires conducteur).
 *
 * Passager : propose | status | accept | refuse
 * Conducteur : counter | driver_accept | driver_refuse
 */
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../models/Offer.php';

/** Le passager ne peut pas proposer moins de 50 % du prix conducteur. */
const MIN_PRICE_RATIO = 0.5;

$offerModel = new Offer($pdo);
$action = $_GET['action'] ?? '';

function loadRide(PDO $pdo, int $rideId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, driver_id, prix_de_base, statut, ville_depart,
                ville_arrivee, date_depart, places_restantes
         FROM rides
         WHERE id = :id'
    );
    $stmt->execute([':id' => $rideId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function offerPayload(array $offer): array
{
    return [
        'id'                => (int) $offer['id'],
        'statut'            => $offer['statut'],
        'prix_propose'      => (float) $offer['prix_propose'],
        'contre_offre_prix' => $offer['contre_offre_prix'] !== null ? (float) $offer['contre_offre_prix'] : null,
        'prix_final'        => Offer::agreedPrice($offer),
    ];
}

function validOfferCsrf(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? null;
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    return is_string($submittedToken)
        && is_string($sessionToken)
        && $sessionToken !== ''
        && hash_equals($sessionToken, $submittedToken);
}

function respondToDriverOffer(
    bool $success,
    string $message,
    int $rideId = 0,
    int $httpStatus = 200
): void {
    if (($_POST['form_redirect'] ?? '') === '1') {
        $url = '/Web_App_Covoiturage/controllers/RideController.php?page=requests';
        if ($rideId > 0) {
            $url .= '&ride_id=' . $rideId;
        }

        redirectWithFlash($url, $success ? 'success' : 'error', $message);
    }

    jsonResponse([
        'success' => $success,
        'message' => $message,
    ], $httpStatus);
}

switch ($action) {

    case 'propose':
        $passengerId = requireRole('passenger', true);
        requirePostWithCsrf(true);
        if (!validOfferCsrf()) {
            jsonResponse(['success' => false, 'message' => 'Le formulaire a expiré. Rechargez la page.'], 403);
        }

        $rideId = postInt('ride_id');
        $prix = postPrice('prix_propose');
        $ride = loadRide($pdo, $rideId);

        if (
            !$ride
            || $ride['statut'] !== 'actif'
            || (int) $ride['places_restantes'] < 1
            || strtotime((string) $ride['date_depart']) <= time()
        ) {
            jsonResponse(['success' => false, 'message' => "Ce trajet n'accepte plus d'offres."], 404);
        }
        $base = (float) $ride['prix_de_base'];
        $min = ceil($base * MIN_PRICE_RATIO);
        if ($prix === null || $prix < $min || $prix > $base) {
            jsonResponse([
                'success' => false,
                'message' => "Votre offre doit être comprise entre {$min} et {$base} MAD.",
            ], 422);
        }

        $existing = $offerModel->findActive($rideId, $passengerId);
        if ($existing && $existing['statut'] === 'acceptee') {
            jsonResponse(['success' => false, 'message' => 'Une offre est déjà acceptée pour ce trajet.'], 409);
        }
        if ($existing) {
            if (!$offerModel->updateProposal((int) $existing['id'], $prix)) {
                jsonResponse(['success' => false, 'message' => 'Cette offre vient d’être modifiée. Rechargez la page.'], 409);
            }
            $offerId = (int) $existing['id'];
        } else {
            $offerId = $offerModel->create($rideId, $passengerId, $prix);
        }

        notifyUser(
            $pdo,
            (int) $ride['driver_id'],
            'Nouvelle offre de prix',
            "Un passager propose {$prix} MAD pour {$ride['ville_depart']} → {$ride['ville_arrivee']}.",
            'offre'
        );

        $offer = $offerModel->findById($offerId);
        if (!$offer) {
            jsonResponse(['success' => false, 'message' => 'Impossible de charger votre offre.'], 500);
        }
        jsonResponse(['success' => true, 'offer' => offerPayload($offer)]);

    case 'status':
        $passengerId = requireRole('passenger', true);
        $offer = $offerModel->findById((int) ($_GET['offer_id'] ?? 0));
        if (!$offer || (int) $offer['passenger_id'] !== $passengerId) {
            jsonResponse(['success' => false, 'message' => 'Offre introuvable.'], 404);
        }
        jsonResponse(['success' => true, 'offer' => offerPayload($offer)]);

    case 'accept':
    case 'refuse':
        $passengerId = requireRole('passenger', true);
        requirePostWithCsrf(true);
        if (!validOfferCsrf()) {
            jsonResponse(['success' => false, 'message' => 'Le formulaire a expiré. Rechargez la page.'], 403);
        }
        $offer = $offerModel->findById(postInt('offer_id'));
        if (!$offer || (int) $offer['passenger_id'] !== $passengerId || $offer['statut'] !== 'contre_offre') {
            jsonResponse(['success' => false, 'message' => "Aucune contre-offre en attente."], 409);
        }
        if (!$offerModel->setStatus((int) $offer['id'], $action === 'accept' ? 'acceptee' : 'refusee')) {
            jsonResponse(['success' => false, 'message' => 'Cette contre-offre vient d’être modifiée. Rechargez la page.'], 409);
        }
        jsonResponse(['success' => true, 'offer' => offerPayload($offerModel->findById((int) $offer['id']))]);

    case 'counter':
    case 'driver_accept':
    case 'driver_refuse':
        $driverId = requireRole('driver', true);
        requirePostWithCsrf(true);
        if (!validOfferCsrf()) {
            respondToDriverOffer(false, 'Le formulaire a expiré. Recharge la page.', 0, 403);
        }
        $offer = $offerModel->findById(postInt('offer_id'));
        $ride = $offer ? loadRide($pdo, (int) $offer['ride_id']) : null;
        if (
            !$offer
            || !$ride
            || (int) $ride['driver_id'] !== $driverId
            || $offer['statut'] !== 'proposee'
            || $ride['statut'] !== 'actif'
            || (int) $ride['places_restantes'] < 1
            || strtotime((string) $ride['date_depart']) <= time()
        ) {
            respondToDriverOffer(false, 'Cette proposition n’est plus modifiable.', 0, 409);
        }

        if ($action === 'counter') {
            $contre = postPrice('contre_offre_prix');
            if ($contre === null || $contre <= (float) $offer['prix_propose'] || $contre > (float) $ride['prix_de_base']) {
                respondToDriverOffer(false, 'La contre-offre doit être supérieure au prix proposé et ne pas dépasser le prix de base.', (int) $ride['id'], 422);
            }
            if (!$offerModel->counterOffer((int) $offer['id'], $contre)) {
                respondToDriverOffer(false, 'Cette proposition vient d’être modifiée. Recharge la page.', (int) $ride['id'], 409);
            }
            notifyUser($pdo, (int) $offer['passenger_id'], 'Contre-offre reçue', "Le conducteur vous propose {$contre} MAD.", 'offre');
        } else {
            $accepted = $action === 'driver_accept';
            if (!$offerModel->setStatus((int) $offer['id'], $accepted ? 'acceptee' : 'refusee')) {
                respondToDriverOffer(false, 'Cette proposition vient d’être modifiée. Recharge la page.', (int) $ride['id'], 409);
            }
            notifyUser(
                $pdo,
                (int) $offer['passenger_id'],
                $accepted ? 'Offre acceptée' : 'Offre refusée',
                $accepted ? 'Le conducteur a accepté votre prix. Vous pouvez finaliser votre réservation.' : 'Le conducteur a refusé votre offre.',
                'offre'
            );
        }
        $updatedOffer = $offerModel->findById((int) $offer['id']);
        if (!$updatedOffer) {
            respondToDriverOffer(false, 'Impossible de charger la proposition mise à jour.', (int) $ride['id'], 500);
        }

        if (($_POST['form_redirect'] ?? '') === '1') {
            $message = $action === 'counter'
                ? 'Ta contre-offre a été envoyée au passager.'
                : ($action === 'driver_accept'
                    ? 'Le prix proposé est accepté. Le passager peut maintenant finaliser sa réservation.'
                    : 'La proposition a été refusée.');
            respondToDriverOffer(true, $message, (int) $ride['id']);
        }

        jsonResponse(['success' => true, 'offer' => offerPayload($updatedOffer)]);

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
