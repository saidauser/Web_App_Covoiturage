<?php
/**
 * Modèle Booking — table `bookings` + mise à jour de `rides.places_restantes`.
 */
class Booking
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** Code PIN secret à 4 chiffres, cryptographiquement sûr (0000-9999). */
    public static function generatePin(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
    

    /**
     * Crée la réservation dans une transaction :
     * verrouille le trajet, vérifie les places, décrémente, insère le booking.
     * @throws RuntimeException si le trajet n'est plus réservable.
     */
    public function create(int $rideId, int $passengerId, int $places, float $prixFinal): array
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT places_restantes, statut, date_depart FROM rides WHERE id = :id FOR UPDATE"
            );
            $stmt->execute([':id' => $rideId]);
            $ride = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ride || $ride['statut'] !== 'actif') {
                throw new RuntimeException("Ce trajet n'est plus disponible.");
            }
            if (strtotime($ride['date_depart']) <= time()) {
                throw new RuntimeException("Ce trajet est déjà parti.");
            }
            if ((int) $ride['places_restantes'] < $places) {
                throw new RuntimeException("Il ne reste que {$ride['places_restantes']} place(s).");
            }

            $this->db->prepare(
                "UPDATE rides
                 SET statut = IF(places_restantes - :p2 <= 0, 'complet', statut),
                     places_restantes = places_restantes - :p
                 WHERE id = :id"
            )->execute([':p' => $places, ':p2' => $places, ':id' => $rideId]);

            $pin = self::generatePin();
            $this->db->prepare(
                "INSERT INTO bookings (ride_id, passenger_id, places_reservees, prix_final, pin_code, statut)
                 VALUES (:ride_id, :passenger_id, :places, :prix, :pin, 'en_attente')"
            )->execute([
                ':ride_id'      => $rideId,
                ':passenger_id' => $passengerId,
                ':places'       => $places,
                ':prix'         => $prixFinal,
                ':pin'          => $pin,
            ]);
            $bookingId = (int) $this->db->lastInsertId();

            $this->db->prepare(
                "UPDATE passengers SET nb_trajets_reserves = nb_trajets_reserves + 1 WHERE user_id = :id"
            )->execute([':id' => $passengerId]);

            $this->db->commit();
            return ['id' => $bookingId, 'pin_code' => $pin];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function findForPassenger(int $bookingId, int $passengerId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT b.*, r.ville_depart, r.ville_arrivee, r.date_depart, r.distance_km, r.driver_id,
                    r.statut AS ride_statut
             FROM bookings b JOIN rides r ON r.id = b.ride_id
             WHERE b.id = :id AND b.passenger_id = :pid"
        );
        $stmt->execute([':id' => $bookingId, ':pid' => $passengerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Liste des réservations du passager avec trajet, conducteur, véhicule et paiement. */
    public function getByPassenger(int $passengerId): array
    {
        $stmt = $this->db->prepare(
            "SELECT b.*, r.ville_depart, r.ville_arrivee, r.date_depart, r.distance_km,
                    u.prenom AS driver_prenom, u.nom AS driver_nom, u.photo AS driver_photo,
                    u.telephone AS driver_tel, d.note_moyenne,
                    v.type_vehicule, v.marque, v.modele, v.couleur, v.immatriculation,
                    p.statut AS payment_statut, p.mode_paiement, p.transaction_ref,
                    (SELECT COUNT(*) FROM reviews rv
                      WHERE rv.ride_id = b.ride_id AND rv.reviewer_id = b.passenger_id) AS has_review
             FROM bookings b
             JOIN rides r    ON r.id = b.ride_id
             JOIN users u    ON u.id = r.driver_id
             JOIN drivers d  ON d.user_id = r.driver_id
             JOIN vehicles v ON v.id = r.vehicle_id
             LEFT JOIN payments p ON p.booking_id = b.id
             WHERE b.passenger_id = :pid
             ORDER BY r.date_depart DESC"
        );
        $stmt->execute([':pid' => $passengerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function setStatus(int $bookingId, string $statut): bool
    {
        if (!in_array($statut, ['en_attente', 'confirmee', 'refusee', 'annulee', 'terminee'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE bookings SET statut = :s WHERE id = :id");
        $stmt->execute([':s' => $statut, ':id' => $bookingId]);
        return $stmt->rowCount() > 0;
    }

    /** Annulation par le passager : restitue les places au trajet. */
    public function cancel(int $bookingId, int $passengerId): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT ride_id, places_reservees FROM bookings
                 WHERE id = :id AND passenger_id = :pid AND statut IN ('en_attente', 'confirmee')
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $bookingId, ':pid' => $passengerId]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$booking) {
                $this->db->rollBack();
                return false;
            }

            $this->db->prepare("UPDATE bookings SET statut = 'annulee' WHERE id = :id")
                ->execute([':id' => $bookingId]);

            $this->db->prepare(
                "UPDATE rides
                 SET places_restantes = places_restantes + :p,
                     statut = IF(statut = 'complet', 'actif', statut)
                 WHERE id = :rid"
            )->execute([':p' => $booking['places_reservees'], ':rid' => $booking['ride_id']]);

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Côté conducteur : vérifie le PIN annoncé par le passager à bord. */
    public function verifyPin(int $bookingId, int $driverId, string $pin): bool
    {
        $stmt = $this->db->prepare(
            "SELECT b.pin_code FROM bookings b JOIN rides r ON r.id = b.ride_id
             WHERE b.id = :id AND r.driver_id = :did AND b.statut = 'confirmee'"
        );
        $stmt->execute([':id' => $bookingId, ':did' => $driverId]);
        $stored = $stmt->fetchColumn();
        return $stored !== false && hash_equals((string) $stored, $pin);
    }
}
