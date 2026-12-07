<?php

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/constants.php';

class Admin
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getDashboardKpis(): array
    {
        $usersCount = (int) $this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $ridesCount = (int) $this->db->query("SELECT COUNT(*) FROM rides")->fetchColumn();

        $pendingStmt = $this->db->prepare("SELECT COUNT(*) FROM drivers WHERE is_verified = :verified");
        $pendingStmt->execute([':verified' => 0]);
        $pendingDrivers = (int) $pendingStmt->fetchColumn();

        $revenueStmt = $this->db->prepare("SELECT COALESCE(SUM(montant), 0) FROM payments WHERE statut = :statut");
        $revenueStmt->execute([':statut' => 'completed']);
        $totalRevenue = (float) $revenueStmt->fetchColumn();

        return [
            'users_count'     => $usersCount,
            'rides_count'     => $ridesCount,
            'pending_drivers' => $pendingDrivers,
            'total_revenue'   => $totalRevenue,
        ];
    }

    public function getPendingDrivers(): array
    {
        $stmt = $this->db->prepare("
            SELECT d.id AS driver_id, d.user_id, d.permis_numero, d.permis_photo, d.carte_grise_photo,
                   u.nom, u.prenom, u.email, u.telephone
            FROM drivers d
            INNER JOIN users u ON u.id = d.user_id
            WHERE d.is_verified = :verified
            ORDER BY d.id DESC
        ");
        $stmt->execute([':verified' => 0]);

        return $stmt->fetchAll();
    }

    public function approveDriver(int $driverId): bool
    {
        $stmt = $this->db->prepare("UPDATE drivers SET is_verified = :verified WHERE id = :id");
        return $stmt->execute([
            ':verified' => 1,
            ':id'       => $driverId,
        ]);
    }

    public function rejectDriver(int $driverId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM drivers WHERE id = :id AND is_verified = :verified");
        return $stmt->execute([
            ':id'       => $driverId,
            ':verified' => 0,
        ]);
    }
}