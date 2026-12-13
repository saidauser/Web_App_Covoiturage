<?php
/**
 * Modèle Review — table `reviews` (évaluation multicritères)
 * + mise à jour de drivers.note_moyenne et des compteurs CO2.
 */
class Review
{
    /** kg de CO2 évités par km et par passager embarqué (valeur ADEME arrondie). */
    public const CO2_KG_PER_KM = ['voiture' => 0.12, 'moto' => 0.08];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public static function computeCo2(float $distanceKm, string $typeVehicule, int $places = 1): float
    {
        $factor = self::CO2_KG_PER_KM[$typeVehicule] ?? self::CO2_KG_PER_KM['voiture'];
        return round($distanceKm * $factor * max(1, $places), 2);
    }

    public function exists(int $rideId, int $reviewerId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM reviews WHERE ride_id = :rid AND reviewer_id = :uid LIMIT 1"
        );
        $stmt->execute([':rid' => $rideId, ':uid' => $reviewerId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Insère l'avis, recalcule la note du conducteur et crédite le CO2 économisé,
     * le tout dans une seule transaction.
     */
    public function create(array $data, float $co2Kg): int
    {
        $notes = array_filter([
            $data['note_ponctualite'],
            $data['note_courtoisie'],
            $data['note_conduite'] ?? null,
        ], fn($n) => $n !== null);
        $globale = round(array_sum($notes) / count($notes), 2);

        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "INSERT INTO reviews (ride_id, reviewer_id, reviewed_id, note_ponctualite,
                                      note_courtoisie, note_conduite, note_globale, commentaire)
                 VALUES (:ride_id, :reviewer_id, :reviewed_id, :ponct, :court, :cond, :glob, :comm)"
            )->execute([
                ':ride_id'     => $data['ride_id'],
                ':reviewer_id' => $data['reviewer_id'],
                ':reviewed_id' => $data['reviewed_id'],
                ':ponct'       => $data['note_ponctualite'],
                ':court'       => $data['note_courtoisie'],
                ':cond'        => $data['note_conduite'] ?? null,
                ':glob'        => $globale,
                ':comm'        => $data['commentaire'] !== '' ? $data['commentaire'] : null,
            ]);
            $reviewId = (int) $this->db->lastInsertId();

            $this->db->prepare(
                "UPDATE drivers SET
                    note_moyenne = (SELECT ROUND(AVG(note_globale), 2) FROM reviews WHERE reviewed_id = :id1),
                    co2_economise_total = co2_economise_total + :co2
                 WHERE user_id = :id2"
            )->execute([':id1' => $data['reviewed_id'], ':id2' => $data['reviewed_id'], ':co2' => $co2Kg]);

            $this->db->prepare(
                "UPDATE passengers SET co2_economise_total = co2_economise_total + :co2 WHERE user_id = :id"
            )->execute([':co2' => $co2Kg, ':id' => $data['reviewer_id']]);

            $this->db->commit();
            return $reviewId;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function getForDriver(int $driverId, int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            "SELECT rv.*, u.prenom, u.nom, u.photo,
                    r.ville_depart, r.ville_arrivee
             FROM reviews rv
             JOIN users u ON u.id = rv.reviewer_id
             JOIN rides r ON r.id = rv.ride_id
             WHERE rv.reviewed_id = :id ORDER BY rv.created_at DESC LIMIT :lim"
        );
        $stmt->bindValue(':id', $driverId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
