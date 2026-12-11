<?php
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Notification.php';

class AdminController
{
    private PDO $db;
    private Notification $notificationModel;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $this->db = Database::getInstance();
        $this->notificationModel = new Notification();
    }

    /**
     * Vérifie que l'utilisateur courant possède le rôle administrateur.
     */
    public function requireAdmin(string $redirectTo = '/Web_App_Covoiturage/index.php'): void
    {
        $currentRole = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? null);
        if ($currentRole !== ROLE_ADMIN) {
            header('Location: ' . $redirectTo);
            exit;
        }
    }

    /**
     * Retourne les indicateurs KPI et le payload destiné à admin-charts.js.
     */
    public function getDashboardData(): array
    {
        $totalUsers = (int) $this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $totalRides = (int) $this->db->query("SELECT COUNT(*) FROM rides")->fetchColumn();
        $pendingDrivers = (int) $this->db->query("SELECT COUNT(*) FROM drivers WHERE is_verified = 0")->fetchColumn();
        $totalVolume = (float) $this->db->query("SELECT COALESCE(SUM(montant), 0) FROM payments")->fetchColumn();

        $stmtVehicles = $this->db->query("
            SELECT type_vehicule, COUNT(*) AS total
            FROM vehicles
            GROUP BY type_vehicule
        ");
        $vehiclesData = [
            VEHICLE_CAR  => 0,
            VEHICLE_MOTO => 0,
        ];
        foreach ($stmtVehicles->fetchAll() as $row) {
            $type = (string) $row['type_vehicule'];
            if (array_key_exists($type, $vehiclesData)) {
                $vehiclesData[$type] = (int) $row['total'];
            }
        }

        $stmtRidesWeek = $this->db->query("
            SELECT DATE(created_at) AS jour, COUNT(*) AS total
            FROM rides
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            GROUP BY DATE(created_at)
            ORDER BY jour ASC
        ");
        $ridesLabels = [];
        $ridesCounts = [];
        foreach ($stmtRidesWeek->fetchAll() as $row) {
            $ridesLabels[] = (string) $row['jour'];
            $ridesCounts[] = (int) $row['total'];
        }

        $stmtPayments = $this->db->query("
            SELECT statut, COALESCE(SUM(montant), 0) AS total_montant
            FROM payments
            GROUP BY statut
        ");
        $paymentsByStatus = [
            PAYMENT_BLOCKED  => 0.0,
            PAYMENT_RELEASED => 0.0,
            PAYMENT_REFUNDED => 0.0,
        ];
        foreach ($stmtPayments->fetchAll() as $row) {
            $status = (string) $row['statut'];
            if (array_key_exists($status, $paymentsByStatus)) {
                $paymentsByStatus[$status] = (float) $row['total_montant'];
            }
        }

        $chartPayload = [
            'ridesLabels'     => $ridesLabels,
            'ridesCounts'     => $ridesCounts,
            'voiture'         => $vehiclesData[VEHICLE_CAR],
            'moto'            => $vehiclesData[VEHICLE_MOTO],
            'paymentBlocked'  => $paymentsByStatus[PAYMENT_BLOCKED],
            'paymentReleased' => $paymentsByStatus[PAYMENT_RELEASED],
            'paymentRefunded' => $paymentsByStatus[PAYMENT_REFUNDED],
        ];

        return [
            'totalUsers'     => $totalUsers,
            'totalRides'     => $totalRides,
            'pendingDrivers' => $pendingDrivers,
            'totalVolume'    => $totalVolume,
            'chartPayload'   => $chartPayload,
        ];
    }

    /**
     * Récupère la liste des conducteurs en attente de vérification.
     */
    public function getPendingDrivers(): array
    {
        $stmt = $this->db->query("
            SELECT u.id, u.nom, u.prenom, u.email, u.telephone,
                   d.permis_numero, d.permis_photo, d.carte_grise_photo, d.is_verified, d.note_moyenne
            FROM drivers d
            INNER JOIN users u ON u.id = d.user_id
            WHERE d.is_verified = 0
            ORDER BY u.id DESC
        ");

        return $stmt->fetchAll();
    }

    /**
     * Valide ou rejette un dossier conducteur et envoie la notification associée.
     */
    public function moderateDriver(int $driverId, string $action, ?string $csrfToken = null): ?array
    {
        if ($csrfToken !== null) {
            $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
            if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
                return [
                    'message' => 'Jeton de sécurité invalide. Veuillez réessayer.',
                    'type'    => 'warning',
                ];
            }
        }

        if ($driverId <= 0 || !in_array($action, ['valider', 'rejeter'], true)) {
            return null;
        }

        if ($action === 'valider') {
            $stmt = $this->db->prepare("UPDATE drivers SET is_verified = 1 WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $driverId]);

            $this->notificationModel->create(
                $driverId,
                'Compte conducteur validé',
                "Vos justificatifs ont été validés par l'administration. Vous pouvez publier des trajets.",
                'alerte'
            );

            return [
                'message' => "Le conducteur #$driverId a été validé.",
                'type'    => 'success',
            ];
        }

        $stmt = $this->db->prepare("UPDATE drivers SET is_verified = 0 WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $driverId]);

        $this->notificationModel->create(
            $driverId,
            'Documents refusés',
            "Vos documents n'ont pas été validés. Merci de vérifier votre permis et votre carte grise.",
            'alerte'
        );

        return [
            'message' => "Le dossier du conducteur #$driverId a été rejeté.",
            'type'    => 'warning',
        ];
    }
}