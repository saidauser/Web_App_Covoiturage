<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';

class Ride
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function isDriverVerified(int $driverId): bool
    {
        $statement = $this->db->prepare(
            'SELECT is_verified
             FROM drivers
             WHERE user_id = :driver_id'
        );
        $statement->execute([':driver_id' => $driverId]);

        return (bool) $statement->fetchColumn();
    }

    public function getVehicles(int $driverId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, type_vehicule, marque, modele, places_disponibles,
                    casque_fourni, immatriculation
             FROM vehicles
             WHERE driver_id = :driver_id
             ORDER BY id DESC'
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getByDriver(int $driverId): array
    {
        $statement = $this->db->prepare(
            'SELECT r.*, v.type_vehicule, v.marque, v.modele,
                    v.immatriculation,
                    (SELECT COUNT(*)
                     FROM bookings b
                     WHERE b.ride_id = r.id
                       AND b.statut = \'en_attente\') AS demandes_en_attente
             FROM rides r
             INNER JOIN vehicles v ON v.id = r.vehicle_id
             WHERE r.driver_id = :driver_id
             ORDER BY r.date_depart DESC'
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $rideId, int $driverId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.*, v.type_vehicule, v.marque, v.modele,
                    v.places_disponibles AS capacite_vehicule,
                    r.places_restantes + COALESCE((
                        SELECT SUM(b.places_reservees)
                        FROM bookings b
                        WHERE b.ride_id = r.id
                          AND b.statut IN (\'en_attente\', \'confirmee\')
                    ), 0) AS places_proposees
             FROM rides r
             INNER JOIN vehicles v ON v.id = r.vehicle_id
             WHERE r.id = :ride_id
               AND r.driver_id = :driver_id'
        );
        $statement->execute([
            ':ride_id' => $rideId,
            ':driver_id' => $driverId,
        ]);
        $ride = $statement->fetch(PDO::FETCH_ASSOC);

        return $ride === false ? null : $ride;
    }

    public function publishRide(int $driverId, array $data): int
    {
        $this->db->beginTransaction();

        try {
            $this->assertDriverVerified($driverId);
            $vehicle = $this->lockOwnedVehicle(
                (int) $data['vehicle_id'],
                $driverId
            );
            $this->validateCapacity($data, (int) $vehicle['places_disponibles']);

            $statement = $this->db->prepare(
                'INSERT INTO rides (
                    driver_id, vehicle_id, ville_depart, ville_arrivee,
                    depart_latitude, depart_longitude,
                    arrivee_latitude, arrivee_longitude,
                    date_depart, distance_km, prix_de_base, places_restantes,
                    pref_fumeur, pref_animaux, pref_musique,
                    pref_femmes_uniquement, taille_bagage, statut
                 ) VALUES (
                    :driver_id, :vehicle_id, :ville_depart, :ville_arrivee,
                    :depart_latitude, :depart_longitude,
                    :arrivee_latitude, :arrivee_longitude,
                    :date_depart, :distance_km, :prix_de_base, :places_restantes,
                    :pref_fumeur, :pref_animaux, :pref_musique,
                    :pref_femmes_uniquement, :taille_bagage, \'actif\'
                 )'
            );
            $statement->execute($this->rideParameters($driverId, $data, (int) $data['places']));
            $rideId = (int) $this->db->lastInsertId();
            $this->db->commit();

            return $rideId;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function update(int $rideId, int $driverId, array $data): void
    {
        $this->db->beginTransaction();

        try {
            $this->assertDriverVerified($driverId);
            $ride = $this->lockOwnedRide($rideId, $driverId);

            if (
                !in_array($ride['statut'], ['actif', 'complet'], true) ||
                strtotime((string) $ride['date_depart']) <= time()
            ) {
                throw new RuntimeException(
                    'Seul un trajet à venir et non annulé peut être modifié.'
                );
            }

            $vehicle = $this->lockOwnedVehicle(
                (int) $data['vehicle_id'],
                $driverId
            );

            $statement = $this->db->prepare(
                'SELECT COALESCE(SUM(places_reservees), 0)
                 FROM bookings
                 WHERE ride_id = :ride_id
                   AND statut IN (\'en_attente\', \'confirmee\')'
            );
            $statement->execute([':ride_id' => $rideId]);
            $reservedSeats = (int) $statement->fetchColumn();

            $this->validateCapacity(
                $data,
                (int) $vehicle['places_disponibles'],
                $reservedSeats
            );

            $remainingSeats = (int) $data['places'] - $reservedSeats;
            $parameters = $this->rideParameters(
                $driverId,
                $data,
                $remainingSeats
            );
            $parameters[':ride_id'] = $rideId;
            $parameters[':statut'] = $remainingSeats === 0 ? 'complet' : 'actif';

            $statement = $this->db->prepare(
                'UPDATE rides
                 SET vehicle_id = :vehicle_id,
                     ville_depart = :ville_depart,
                     ville_arrivee = :ville_arrivee,
                     depart_latitude = :depart_latitude,
                     depart_longitude = :depart_longitude,
                     arrivee_latitude = :arrivee_latitude,
                     arrivee_longitude = :arrivee_longitude,
                     date_depart = :date_depart,
                     distance_km = :distance_km,
                     prix_de_base = :prix_de_base,
                     places_restantes = :places_restantes,
                     pref_fumeur = :pref_fumeur,
                     pref_animaux = :pref_animaux,
                     pref_musique = :pref_musique,
                     pref_femmes_uniquement = :pref_femmes_uniquement,
                     taille_bagage = :taille_bagage,
                     statut = :statut
                 WHERE id = :ride_id
                   AND driver_id = :driver_id'
            );
            $statement->execute($parameters);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function cancelRide(int $rideId, int $driverId): void
    {
        $this->db->beginTransaction();

        try {
            if ($this->getById($rideId, $driverId) === null) {
                throw new RuntimeException(
                    'Trajet introuvable ou non autorisé.'
                );
            }

            $statement = $this->db->prepare(
                'SELECT id
                 FROM bookings
                 WHERE ride_id = :ride_id
                   AND statut IN (\'en_attente\', \'confirmee\')
                 ORDER BY id
                 FOR UPDATE'
            );
            $statement->execute([':ride_id' => $rideId]);
            $statement->fetchAll(PDO::FETCH_COLUMN);

            $ride = $this->lockOwnedRide($rideId, $driverId);

            if (
                !in_array($ride['statut'], ['actif', 'complet'], true) ||
                strtotime((string) $ride['date_depart']) <= time()
            ) {
                throw new RuntimeException(
                    'Ce trajet ne peut plus être annulé.'
                );
            }

            $statement = $this->db->prepare(
                'UPDATE rides
                 SET statut = \'annule\'
                 WHERE id = :ride_id
                   AND driver_id = :driver_id'
            );
            $statement->execute([
                ':ride_id' => $rideId,
                ':driver_id' => $driverId,
            ]);

            $statement = $this->db->prepare(
                'UPDATE bookings
                 SET statut = \'annulee\'
                 WHERE ride_id = :ride_id
                   AND statut IN (\'en_attente\', \'confirmee\')'
            );
            $statement->execute([':ride_id' => $rideId]);

            $statement = $this->db->prepare(
                'UPDATE payments p
                 INNER JOIN bookings b ON b.id = p.booking_id
                 SET p.statut = \'rembourse\'
                 WHERE b.ride_id = :ride_id
                   AND p.statut = \'bloque\''
            );
            $statement->execute([':ride_id' => $rideId]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function respondToRequest(
        int $bookingId,
        int $driverId,
        string $decision
    ): void {
        if (!in_array($decision, ['accept', 'refuse'], true)) {
            throw new InvalidArgumentException('Décision invalide.');
        }

        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'SELECT b.ride_id, r.driver_id
                 FROM bookings b
                 INNER JOIN rides r ON r.id = b.ride_id
                 WHERE b.id = :booking_id'
            );
            $statement->execute([
                ':booking_id' => $bookingId,
            ]);
            $request = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$request || (int) $request['driver_id'] !== $driverId) {
                throw new RuntimeException(
                    'Demande introuvable ou non autorisée.'
                );
            }

            $statement = $this->db->prepare(
                'SELECT statut, places_reservees, ride_id
                 FROM bookings
                 WHERE id = :booking_id
                 FOR UPDATE'
            );
            $statement->execute([':booking_id' => $bookingId]);
            $booking = $statement->fetch(PDO::FETCH_ASSOC);

            if (
                !$booking ||
                (int) $booking['ride_id'] !== (int) $request['ride_id']
            ) {
                throw new RuntimeException(
                    'Demande introuvable ou non autorisée.'
                );
            }

            $ride = $this->lockOwnedRide(
                (int) $booking['ride_id'],
                $driverId
            );

            if (
                !in_array($ride['statut'], ['actif', 'complet'], true) ||
                strtotime((string) $ride['date_depart']) <= time()
            ) {
                throw new RuntimeException(
                    'Ce trajet n’accepte plus de décision.'
                );
            }

            if ($booking['statut'] !== 'en_attente') {
                throw new RuntimeException(
                    'Cette demande a déjà été traitée.'
                );
            }

            $newStatus = $decision === 'accept' ? 'confirmee' : 'refusee';
            $statement = $this->db->prepare(
                'UPDATE bookings
                 SET statut = :statut
                 WHERE id = :booking_id
                   AND statut = \'en_attente\''
            );
            $statement->execute([
                ':statut' => $newStatus,
                ':booking_id' => $bookingId,
            ]);

            if ($decision === 'refuse') {
                $statement = $this->db->prepare(
                    'UPDATE rides
                     SET places_restantes = places_restantes + :places,
                         statut = IF(statut = \'complet\', \'actif\', statut)
                     WHERE id = :ride_id
                       AND driver_id = :driver_id'
                );
                $statement->execute([
                    ':places' => (int) $booking['places_reservees'],
                    ':ride_id' => $ride['id'],
                    ':driver_id' => $driverId,
                ]);

                $statement = $this->db->prepare(
                    'UPDATE payments
                     SET statut = \'rembourse\'
                     WHERE booking_id = :booking_id
                       AND statut = \'bloque\''
                );
                $statement->execute([':booking_id' => $bookingId]);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function getRequests(int $driverId, ?int $rideId = null): array
    {
        $sql = 'SELECT b.id AS booking_id, b.ride_id, b.places_reservees,
                       b.prix_final, b.statut AS booking_statut,
                       b.date_reservation, r.ville_depart, r.ville_arrivee,
                       r.date_depart, r.statut AS ride_statut,
                       u.prenom, u.nom, u.photo,
                       p.statut AS paiement_statut
                FROM bookings b
                INNER JOIN rides r ON r.id = b.ride_id
                INNER JOIN users u ON u.id = b.passenger_id
                LEFT JOIN payments p ON p.booking_id = b.id
                WHERE r.driver_id = :driver_id';
        $parameters = [':driver_id' => $driverId];

        if ($rideId !== null) {
            $sql .= ' AND r.id = :ride_id';
            $parameters[':ride_id'] = $rideId;
        }

        $sql .= ' ORDER BY r.date_depart DESC, b.date_reservation DESC';

        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function assertDriverVerified(int $driverId): void
    {
        if (!$this->isDriverVerified($driverId)) {
            throw new RuntimeException(
                'La publication est réservée aux conducteurs dont les documents ont été validés.'
            );
        }
    }

    private function lockOwnedVehicle(int $vehicleId, int $driverId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, places_disponibles
             FROM vehicles
             WHERE id = :vehicle_id
               AND driver_id = :driver_id
             FOR UPDATE'
        );
        $statement->execute([
            ':vehicle_id' => $vehicleId,
            ':driver_id' => $driverId,
        ]);
        $vehicle = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$vehicle) {
            throw new RuntimeException(
                'Sélectionne un véhicule qui t’appartient.'
            );
        }

        return $vehicle;
    }

    private function lockOwnedRide(int $rideId, int $driverId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, statut, date_depart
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

        if (!$ride) {
            throw new RuntimeException(
                'Trajet introuvable ou non autorisé.'
            );
        }

        return $ride;
    }

    private function validateCapacity(
        array $data,
        int $vehicleCapacity,
        int $reservedSeats = 0
    ): void {
        $places = (int) $data['places'];

        if (
            $places < 1 ||
            $places > min(6, $vehicleCapacity) ||
            $places < $reservedSeats
        ) {
            throw new InvalidArgumentException(
                'Le nombre de places doit couvrir les demandes existantes sans dépasser la capacité du véhicule.'
            );
        }
    }

    private function rideParameters(
        int $driverId,
        array $data,
        int $remainingSeats
    ): array {
        return [
            ':driver_id' => $driverId,
            ':vehicle_id' => (int) $data['vehicle_id'],
            ':ville_depart' => $data['ville_depart'],
            ':ville_arrivee' => $data['ville_arrivee'],
            ':depart_latitude' => $data['depart_latitude'],
            ':depart_longitude' => $data['depart_longitude'],
            ':arrivee_latitude' => $data['arrivee_latitude'],
            ':arrivee_longitude' => $data['arrivee_longitude'],
            ':date_depart' => $data['date_depart'],
            ':distance_km' => $data['distance_km'],
            ':prix_de_base' => $data['prix_de_base'],
            ':places_restantes' => $remainingSeats,
            ':pref_fumeur' => $data['pref_fumeur'],
            ':pref_animaux' => $data['pref_animaux'],
            ':pref_musique' => $data['pref_musique'],
            ':pref_femmes_uniquement' => $data['pref_femmes_uniquement'],
            ':taille_bagage' => $data['taille_bagage'],
        ];
    }
}
