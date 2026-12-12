<?php
/**
 * OfferController — cœur de la négociation InDrive (réponses JSON pour negotiation.js).
 *
 * Passager : propose | status | accept | refuse
 * Conducteur : counter | driver_accept | driver_refuse
 */
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../models/Offer.php';
require_once __DIR__ . '/_helpers.php';
/**
 * Démo soutenance : tant que le Pôle Conducteur n'est pas branché,
 * le "conducteur" répond automatiquement. Passer à false en production.
 */
//const AUTO_COUNTER_DEMO = true;

/** Le passager ne peut pas proposer moins de 50 % du prix conducteur. */
const MIN_PRICE_RATIO = 0.5;

$offerModel = new Offer($pdo);
$action = $_GET['action'] ?? '';

function loadRide(PDO $pdo, int $rideId): ?array
{
    $stmt = $pdo->prepare("SELECT id, driver_id, prix_de_base, statut, ville_depart, ville_arrivee FROM rides WHERE id = :id");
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

function simulateDriverAnswer(Offer $model, array $offer, float $basePrice): array
{
    $proposed = (float) $offer['prix_propose'];
    if ($proposed >= $basePrice * 0.9) {
        $model->setStatus((int) $offer['id'], 'acceptee');
    } else {
        $counter = round(($proposed + $basePrice) / 2);
        $model->counterOffer((int) $offer['id'], $counter);
    }
    return $model->findById((int) $offer['id']);
}

switch ($action) {

    case 'propose':
        $passengerId = requireRole('passenger', true);
        requirePostWithCsrf(true);

        $rideId = postInt('ride_id');
        $prix = postPrice('prix_propose');
        $ride = loadRide($pdo, $rideId);

        if (!$ride || $ride['statut'] !== 'actif') {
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
            $offerModel->updateProposal((int) $existing['id'], $prix);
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
        if (AUTO_COUNTER_DEMO) {
            $offer = simulateDriverAnswer($offerModel, $offer, $base);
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
        $offer = $offerModel->findById(postInt('offer_id'));
        if (!$offer || (int) $offer['passenger_id'] !== $passengerId || $offer['statut'] !== 'contre_offre') {
            jsonResponse(['success' => false, 'message' => "Aucune contre-offre en attente."], 409);
        }
        $offerModel->setStatus((int) $offer['id'], $action === 'accept' ? 'acceptee' : 'refusee');
        jsonResponse(['success' => true, 'offer' => offerPayload($offerModel->findById((int) $offer['id']))]);

    case 'counter':
    case 'driver_accept':
    case 'driver_refuse':
        $driverId = requireRole('driver', true);
        requirePostWithCsrf(true);
        $offer = $offerModel->findById(postInt('offer_id'));
        $ride = $offer ? loadRide($pdo, (int) $offer['ride_id']) : null;
        if (!$offer || !$ride || (int) $ride['driver_id'] !== $driverId || $offer['statut'] !== 'proposee') {
            jsonResponse(['success' => false, 'message' => 'Offre non modifiable.'], 409);
        }

        if ($action === 'counter') {
            $contre = postPrice('contre_offre_prix');
            if ($contre === null || $contre <= (float) $offer['prix_propose'] || $contre > (float) $ride['prix_de_base']) {
                jsonResponse(['success' => false, 'message' => 'Contre-offre invalide.'], 422);
            }
            $offerModel->counterOffer((int) $offer['id'], $contre);
            notifyUser($pdo, (int) $offer['passenger_id'], 'Contre-offre reçue', "Le conducteur vous propose {$contre} MAD.", 'offre');
        } else {
            $accepted = $action === 'driver_accept';
            $offerModel->setStatus((int) $offer['id'], $accepted ? 'acceptee' : 'refusee');
            notifyUser(
                $pdo,
                (int) $offer['passenger_id'],
                $accepted ? 'Offre acceptée' : 'Offre refusée',
                $accepted ? 'Le conducteur a accepté votre prix. Vous pouvez réserver.' : 'Le conducteur a refusé votre offre.',
                'offre'
            );
        }
        jsonResponse(['success' => true, 'offer' => offerPayload($offerModel->findById((int) $offer['id']))]);

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
