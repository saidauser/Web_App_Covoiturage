<?php

require_once __DIR__ . '/../config/Database.php';

class User
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, nom, prenom, email, telephone, photo, bio, role, created_at
            FROM users
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, nom, prenom, email, telephone, password, photo, bio, role
            FROM users
            WHERE email = :email
            LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function emailExists(string $email, ?int $excludeUserId = null): bool
    {
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $stmt = $this->db->prepare("
                SELECT 1 FROM users WHERE email = :email AND id != :id LIMIT 1
            ");
            $stmt->execute([':email' => $email, ':id' => $excludeUserId]);
        } else {
            $stmt = $this->db->prepare("
                SELECT 1 FROM users WHERE email = :email LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
        }

        return (bool) $stmt->fetchColumn();
    }

    public function updateProfile(
        int $id,
        string $prenom,
        string $nom,
        string $email,
        string $telephone,
        ?string $bio,
        ?string $photo
    ): bool {
        $stmt = $this->db->prepare("
            UPDATE users
            SET prenom = :prenom,
                nom = :nom,
                email = :email,
                telephone = :telephone,
                bio = :bio,
                photo = :photo
            WHERE id = :id
        ");

        return $stmt->execute([
            ':prenom'    => $prenom,
            ':nom'       => $nom,
            ':email'     => $email,
            ':telephone' => $telephone,
            ':bio'       => $bio,
            ':photo'     => $photo,
            ':id'        => $id,
        ]);
    }

    public function updatePassword(int $id, string $passwordHash): bool
    {
        $stmt = $this->db->prepare("
            UPDATE users
            SET password = :password
            WHERE id = :id
        ");

        return $stmt->execute([
            ':password' => $passwordHash,
            ':id'       => $id,
        ]);
    }
}