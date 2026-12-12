<?php

require_once __DIR__ . '/../config/Database.php';

class Driver
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function isVerified(int $driverId): bool
    {
        $statement = $this->db->prepare(
            'SELECT is_verified
             FROM drivers
             WHERE user_id = :driver_id'
        );
        $statement->execute([':driver_id' => $driverId]);
        $verified = $statement->fetchColumn();

        if ($verified === false) {
            throw new RuntimeException('Le profil conducteur est introuvable.');
        }

        return (int) $verified === 1;
    }

    public function getDashboardStats(int $driverId): array
    {
        $statement = $this->db->prepare(
            "SELECT
                COUNT(DISTINCT CASE
                    WHEN r.statut IN ('actif', 'complet') THEN r.id
                END) AS active_rides,
                COUNT(DISTINCT CASE
                    WHEN r.statut = 'termine' THEN r.id
                END) AS finished_rides,
                COUNT(DISTINCT CASE
                    WHEN b.statut = 'en_attente' THEN b.id
                END) AS pending_requests,
                COALESCE(SUM(CASE
                    WHEN b.statut = 'terminee' THEN b.prix_final
                    ELSE 0
                END), 0) AS earnings
             FROM rides r
             LEFT JOIN bookings b ON b.ride_id = r.id
             WHERE r.driver_id = :driver_id"
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [
            'active_rides' => 0,
            'finished_rides' => 0,
            'pending_requests' => 0,
            'earnings' => 0,
        ];
    }

    public function getUpcomingRides(int $driverId): array
    {
        $statement = $this->db->prepare(
            "SELECT
                r.id,
                r.ville_depart,
                r.ville_arrivee,
                r.date_depart,
                r.prix_de_base,
                r.places_restantes AS places_disponibles,
                r.statut,
                COALESCE((
                    SELECT SUM(b.places_reservees)
                    FROM bookings b
                    WHERE b.ride_id = r.id
                      AND b.statut IN ('en_attente', 'confirmee')
                ), 0) AS places_reservees,
                (
                    SELECT COUNT(*)
                    FROM bookings b
                    WHERE b.ride_id = r.id
                      AND b.statut = 'en_attente'
                ) AS demandes_en_attente,
                CONCAT_WS(' ', v.marque, v.modele) AS vehicule,
                v.type_vehicule
             FROM rides r
             INNER JOIN vehicles v ON v.id = r.vehicle_id
             WHERE r.driver_id = :driver_id
               AND r.statut IN ('actif', 'complet')
             ORDER BY r.date_depart ASC"
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getVehicles(int $driverId): array
    {
        $statement = $this->db->prepare(
            'SELECT
                v.id,
                v.type_vehicule AS type,
                v.marque,
                v.modele,
                v.couleur,
                v.immatriculation,
                v.places_disponibles AS places,
                v.casque_fourni,
                d.carte_grise_photo
             FROM vehicles v
             LEFT JOIN drivers d ON d.user_id = v.driver_id
             WHERE v.driver_id = :driver_id
             ORDER BY v.id DESC'
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRideHistory(int $driverId): array
    {
        $statement = $this->db->prepare(
            "SELECT
                r.id,
                r.ville_depart,
                r.ville_arrivee,
                r.date_depart,
                CONCAT_WS(' ', v.marque, v.modele) AS vehicule,
                COALESCE(SUM(b.places_reservees), 0) AS nb_passagers,
                COALESCE(SUM(b.prix_final), 0) AS revenu,
                r.distance_km
             FROM rides r
             INNER JOIN vehicles v ON v.id = r.vehicle_id
             LEFT JOIN bookings b
                ON b.ride_id = r.id
               AND b.statut = 'terminee'
             WHERE r.driver_id = :driver_id
               AND r.statut = 'termine'
             GROUP BY
                r.id,
                r.ville_depart,
                r.ville_arrivee,
                r.date_depart,
                r.distance_km,
                v.marque,
                v.modele
             ORDER BY r.date_depart DESC
             LIMIT 20"
        );
        $statement->execute([':driver_id' => $driverId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
