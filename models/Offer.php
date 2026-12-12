<?php
/**
 * Modèle Offer — table `ride_offers` (négociation InDrive).
 * Statuts : proposee -> contre_offre -> acceptee | refusee
 */
class Offer
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function create(int $rideId, int $passengerId, float $prixPropose): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO ride_offers (ride_id, passenger_id, prix_propose, statut)
             VALUES (:ride_id, :passenger_id, :prix, 'proposee')"
        );
        $stmt->execute([
            ':ride_id'      => $rideId,
            ':passenger_id' => $passengerId,
            ':prix'         => $prixPropose,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM ride_offers WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Dernière offre encore ouverte (proposee / contre_offre / acceptee) d'un passager sur un trajet. */
    public function findActive(int $rideId, int $passengerId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM ride_offers
             WHERE ride_id = :ride_id AND passenger_id = :passenger_id
               AND statut IN ('proposee', 'contre_offre', 'acceptee')
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':ride_id' => $rideId, ':passenger_id' => $passengerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Le passager relance une nouvelle proposition sur une offre existante. */
    public function updateProposal(int $id, float $prixPropose): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE ride_offers
             SET prix_propose = :prix, contre_offre_prix = NULL, statut = 'proposee'
             WHERE id = :id AND statut IN ('proposee', 'contre_offre')"
        );
        $stmt->execute([':prix' => $prixPropose, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Côté conducteur : contre-proposition. */
    public function counterOffer(int $id, float $contrePrix): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE ride_offers
             SET contre_offre_prix = :prix, statut = 'contre_offre'
             WHERE id = :id AND statut = 'proposee'"
        );
        $stmt->execute([':prix' => $contrePrix, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function setStatus(int $id, string $statut): bool
    {
        if (!in_array($statut, ['proposee', 'contre_offre', 'acceptee', 'refusee'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE ride_offers SET statut = :statut WHERE id = :id");
        $stmt->execute([':statut' => $statut, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Prix négocié retenu : contre-offre si elle existe, sinon la proposition du passager. */
    public static function agreedPrice(array $offer): float
    {
        return (float) ($offer['contre_offre_prix'] ?? $offer['prix_propose']);
    }

    /** Offres reçues par un conducteur (utile pour le Pôle Conducteur). */
    public function getByDriver(int $driverId, ?int $rideId = null): array
    {
        $sql =
            "SELECT o.*, r.ville_depart, r.ville_arrivee, r.date_depart,
                    r.prix_de_base, r.statut AS ride_statut, u.prenom, u.nom
             FROM ride_offers o
             JOIN rides r ON r.id = o.ride_id
             JOIN users u ON u.id = o.passenger_id
             WHERE r.driver_id = :driver_id
               AND o.statut IN ('proposee', 'contre_offre')";
        $params = [':driver_id' => $driverId];

        if ($rideId !== null) {
            $sql .= ' AND r.id = :ride_id';
            $params[':ride_id'] = $rideId;
        }

        $sql .= ' ORDER BY o.updated_at DESC, o.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
