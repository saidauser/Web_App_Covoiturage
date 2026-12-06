<?php

require_once __DIR__ . '/../config/Database.php';

class Vehicle
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Lister les véhicules d'un conducteur.
     */
    public function getByDriver(int $driverId): array
    {
        $sql = 'SELECT *
                FROM vehicles
                WHERE driver_id = :driver_id
                ORDER BY id DESC';

        $statement = $this->db->prepare($sql);

        $statement->execute([
            'driver_id' => $driverId
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer un véhicule appartenant au conducteur.
     * Retourner null si aucun véhicule ne correspond.
     */
    public function getById(
        int $vehicleId,
        int $driverId
    ): ?array {
        $sql = 'SELECT *
                FROM vehicles
                WHERE id = :id
                  AND driver_id = :driver_id';

        $statement = $this->db->prepare($sql);

        $statement->execute([
            'id' => $vehicleId,
            'driver_id' => $driverId
        ]);

        $vehicle = $statement->fetch(PDO::FETCH_ASSOC);

        return $vehicle === false ? null : $vehicle;
    }

    /**
     * Ajouter un véhicule et retourner son identifiant.
     */
    public function create(
        int $driverId,
        string $type,
        string $marque,
        string $modele,
        string $couleur,
        string $immatriculation,
        int $places,
        bool $casqueFourni
    ): int {
        if ($driverId <= 0) {
            throw new InvalidArgumentException(
                'Conducteur invalide.'
            );
        }

        $data = $this->validateData(
            $type,
            $marque,
            $modele,
            $couleur,
            $immatriculation,
            $places,
            $casqueFourni
        );

        $data['driver_id'] = $driverId;

        $sql = 'INSERT INTO vehicles (
                    driver_id,
                    type_vehicule,
                    marque,
                    modele,
                    couleur,
                    immatriculation,
                    places_disponibles,
                    casque_fourni
                ) VALUES (
                    :driver_id,
                    :type_vehicule,
                    :marque,
                    :modele,
                    :couleur,
                    :immatriculation,
                    :places_disponibles,
                    :casque_fourni
                )';

        $statement = $this->db->prepare($sql);
        $statement->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Modifier un véhicule appartenant au conducteur.
     * Bloquer la modification s'il est déjà lié à un trajet.
     */
    public function update(
        int $vehicleId,
        int $driverId,
        string $type,
        string $marque,
        string $modele,
        string $couleur,
        string $immatriculation,
        int $places,
        bool $casqueFourni
    ): void {
        $data = $this->validateData(
            $type,
            $marque,
            $modele,
            $couleur,
            $immatriculation,
            $places,
            $casqueFourni
        );

        $this->db->beginTransaction();

        try {
            $this->lockOwnedVehicle($vehicleId, $driverId);

            if ($this->hasRides($vehicleId)) {
                throw new RuntimeException(
                    'Ce véhicule est lié à un trajet et ne peut plus être modifié.'
                );
            }

            $sql = 'UPDATE vehicles
                    SET type_vehicule = :type_vehicule,
                        marque = :marque,
                        modele = :modele,
                        couleur = :couleur,
                        immatriculation = :immatriculation,
                        places_disponibles = :places_disponibles,
                        casque_fourni = :casque_fourni
                    WHERE id = :id
                      AND driver_id = :driver_id';

            $data['id'] = $vehicleId;
            $data['driver_id'] = $driverId;

            $statement = $this->db->prepare($sql);
            $statement->execute($data);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Supprimer un véhicule appartenant au conducteur.
     * Bloquer la suppression s'il est lié à un trajet.
     */
    public function delete(
        int $vehicleId,
        int $driverId
    ): void {
        $this->db->beginTransaction();

        try {
            $this->lockOwnedVehicle($vehicleId, $driverId);

            if ($this->hasRides($vehicleId)) {
                throw new RuntimeException(
                    'Ce véhicule est lié à un trajet et ne peut pas être supprimé.'
                );
            }

            $sql = 'DELETE FROM vehicles
                    WHERE id = :id
                      AND driver_id = :driver_id';

            $statement = $this->db->prepare($sql);

            $statement->execute([
                'id' => $vehicleId,
                'driver_id' => $driverId
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Vérifier et nettoyer les données du véhicule.
     * Utilisée pour l'ajout et la modification.
     */
    private function validateData(
        string $type,
        string $marque,
        string $modele,
        string $couleur,
        string $immatriculation,
        int $places,
        bool $casqueFourni
    ): array {
        $marque = trim($marque);
        $modele = trim($modele);
        $couleur = trim($couleur);
        $immatriculation = trim($immatriculation);

        if (!in_array($type, ['voiture', 'moto'], true)) {
            throw new InvalidArgumentException(
                'Type de véhicule invalide.'
            );
        }

        if (
            $marque === '' ||
            $modele === '' ||
            $couleur === '' ||
            $immatriculation === ''
        ) {
            throw new InvalidArgumentException(
                'Tous les renseignements du véhicule sont obligatoires.'
            );
        }

        if (
            mb_strlen($marque) > 50 ||
            mb_strlen($modele) > 50 ||
            mb_strlen($couleur) > 30 ||
            mb_strlen($immatriculation) > 30
        ) {
            throw new InvalidArgumentException(
                'Un renseignement dépasse la longueur autorisée.'
            );
        }

        if ($type === 'voiture') {
            if ($places < 1 || $places > 6) {
                throw new InvalidArgumentException(
                    'Une voiture doit proposer entre 1 et 6 places.'
                );
            }

            $casqueFourni = false;
        } else {
            if ($places !== 1 || !$casqueFourni) {
                throw new InvalidArgumentException(
                    'Une moto doit proposer une seule place et un casque passager.'
                );
            }
        }

        return [
            'type_vehicule' => $type,
            'marque' => $marque,
            'modele' => $modele,
            'couleur' => $couleur,
            'immatriculation' => $immatriculation,
            'places_disponibles' => $places,
            'casque_fourni' => $casqueFourni ? 1 : 0
        ];
    }

    /**
     * Vérifier le propriétaire et verrouiller le véhicule
     * pendant une transaction de modification ou suppression.
     */
    private function lockOwnedVehicle(
        int $vehicleId,
        int $driverId
    ): void {
        if ($vehicleId <= 0 || $driverId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de véhicule ou de conducteur invalide.'
            );
        }

        $sql = 'SELECT id
                FROM vehicles
                WHERE id = :id
                  AND driver_id = :driver_id
                FOR UPDATE';

        $statement = $this->db->prepare($sql);

        $statement->execute([
            'id' => $vehicleId,
            'driver_id' => $driverId
        ]);

        if ($statement->fetchColumn() === false) {
            throw new RuntimeException(
                'Véhicule introuvable ou non autorisé.'
            );
        }
    }

    /**
     * Vérifier si au moins un trajet utilise ce véhicule.
     */
    private function hasRides(int $vehicleId): bool
    {
        $sql = 'SELECT id
                FROM rides
                WHERE vehicle_id = :vehicle_id
                LIMIT 1';

        $statement = $this->db->prepare($sql);

        $statement->execute([
            'vehicle_id' => $vehicleId
        ]);

        return $statement->fetchColumn() !== false;
    }
}