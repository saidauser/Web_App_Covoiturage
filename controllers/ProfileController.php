<?php

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/AuthController.php';

class ProfileController
{
    private PDO $db;
    private AuthController $authController;

    public function __construct(?AuthController $authController = null, ?PDO $db = null)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->authController = $authController ?? new AuthController();
        $this->db = $db ?? Database::getInstance();
    }

    public function getCsrfToken(): string
    {
        return $this->authController->getCsrfToken();
    }

    /**
     * Vérifie que l'utilisateur est connecté ; sinon redirige vers login.php.
     */
    public function requireAuthenticatedUser(): int
    {
        if (!$this->authController->isAuthenticated()) {
            header('Location: /Web_App_Covoiturage/views/auth/login.php');
            exit;
        }

        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /**
     * Charge les informations utilisateur et les statistiques associées au rôle.
     */
    public function getProfileData(int $userId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, nom, prenom, email, telephone, photo, bio, role, created_at
            FROM users
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return null;
        }

        $roleRaw = (string) ($user['role'] ?? ROLE_PASSENGER);
        $co2Saved = 0.0;
        $nbTrajets = 0;
        $driverInfo = null;
        $adminInfo = null;

        if ($roleRaw === ROLE_PASSENGER) {
            $passStmt = $this->db->prepare("
                SELECT co2_economise_total, nb_trajets_reserves
                FROM passengers
                WHERE user_id = :id
                LIMIT 1
            ");
            $passStmt->execute([':id' => $userId]);
            $pData = $passStmt->fetch(PDO::FETCH_ASSOC);
            if ($pData) {
                $co2Saved = (float) ($pData['co2_economise_total'] ?? 0.0);
                $nbTrajets = (int) ($pData['nb_trajets_reserves'] ?? 0);
            }
        } elseif ($roleRaw === ROLE_DRIVER) {
            $driverStmt = $this->db->prepare("
                SELECT permis_numero, is_verified, note_moyenne, co2_economise_total
                FROM drivers
                WHERE user_id = :id
                LIMIT 1
            ");
            $driverStmt->execute([':id' => $userId]);
            $driverInfo = $driverStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($driverInfo) {
                $co2Saved = (float) ($driverInfo['co2_economise_total'] ?? 0.0);
            }
        } elseif ($roleRaw === ROLE_ADMIN) {
            $adminStmt = $this->db->prepare("
                SELECT niveau_acces, derniere_connexion
                FROM admins
                WHERE user_id = :id
                LIMIT 1
            ");
            $adminStmt->execute([':id' => $userId]);
            $adminInfo = $adminStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return [
            'user'       => $user,
            'roleRaw'    => $roleRaw,
            'co2Saved'   => $co2Saved,
            'nbTrajets'  => $nbTrajets,
            'driverInfo' => $driverInfo,
            'adminInfo'  => $adminInfo,
        ];
    }

    /**
     * Point d'entrée pour les requêtes POST (modification profil ou mot de passe).
     */
    public function handlePost(int $userId, array $postData, array $filesData = []): array
    {
        $token = (string) ($postData['csrf_token'] ?? '');
        if (!$this->authController->verifyCsrfToken($token)) {
            return [
                'message' => 'Jeton de sécurité invalide. Veuillez réessayer.',
                'type'    => 'warning',
            ];
        }

        $current = $this->getProfileData($userId);
        if ($current === null) {
            $this->authController->logout('/Web_App_Covoiturage/views/auth/login.php');
        }

        if (isset($postData['update_password']) || (($postData['action'] ?? '') === 'update_password')) {
            return $this->updatePassword($userId, $postData);
        }

        return $this->updateProfile($userId, $current['user'], $postData, $filesData);
    }

    private function updateProfile(int $userId, array $currentUser, array $postData, array $filesData): array
    {
        $prenom = trim((string) ($postData['prenom'] ?? ''));
        $nom = trim((string) ($postData['nom'] ?? ''));
        $email = trim((string) ($postData['email'] ?? ''));
        $telephone = trim((string) ($postData['telephone'] ?? ''));
        $bio = trim((string) ($postData['bio'] ?? ''));

        if ($prenom === '' || $nom === '' || $email === '') {
            return [
                'message' => "Le prénom, le nom et l'adresse e-mail sont obligatoires.",
                'type'    => 'warning',
            ];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'message' => "Format d'adresse e-mail invalide.",
                'type'    => 'warning',
            ];
        }

        $stmtCheck = $this->db->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
        $stmtCheck->execute([':email' => $email, ':id' => $userId]);
        if ($stmtCheck->fetch()) {
            return [
                'message' => 'Cette adresse e-mail est déjà utilisée par un autre compte.',
                'type'    => 'warning',
            ];
        }

        $photoName = $currentUser['photo'] ?? null;

        if (!empty($filesData['photo']['name']) && ($filesData['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = $this->handleAvatarUpload($userId, $filesData['photo'], is_string($photoName) ? $photoName : null);
            if (!$uploadResult['success']) {
                return [
                    'message' => $uploadResult['error'],
                    'type'    => 'warning',
                ];
            }
            $photoName = $uploadResult['filename'];
        }

        $updateStmt = $this->db->prepare("
            UPDATE users
            SET prenom = :prenom,
                nom = :nom,
                email = :email,
                telephone = :telephone,
                bio = :bio,
                photo = :photo
            WHERE id = :id
        ");
        $updateStmt->execute([
            ':prenom'    => $prenom,
            ':nom'       => $nom,
            ':email'     => $email,
            ':telephone' => $telephone !== '' ? $telephone : '',
            ':bio'       => $bio !== '' ? $bio : null,
            ':photo'     => $photoName,
            ':id'        => $userId,
        ]);

        $_SESSION['prenom'] = $prenom;
        $_SESSION['nom'] = $nom;
        $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
        $_SESSION['email'] = $email;
        if ($photoName !== null) {
            $_SESSION['photo'] = $photoName;
        }

        return [
            'message' => 'Vos informations ont été mises à jour avec succès.',
            'type'    => 'success',
        ];
    }

    private function updatePassword(int $userId, array $postData): array
    {
        $currentPassword = (string) ($postData['current_password'] ?? '');
        $newPassword = (string) ($postData['new_password'] ?? '');
        $confirmPassword = (string) ($postData['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return [
                'message' => 'Veuillez renseigner tous les champs du mot de passe.',
                'type'    => 'warning',
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'message' => 'Le nouveau mot de passe et sa confirmation ne correspondent pas.',
                'type'    => 'warning',
            ];
        }

        if (strlen($newPassword) < 6) {
            return [
                'message' => 'Le nouveau mot de passe doit comporter au moins 6 caractères.',
                'type'    => 'warning',
            ];
        }

        $stmtPwd = $this->db->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
        $stmtPwd->execute([':id' => $userId]);
        $storedHash = (string) $stmtPwd->fetchColumn();

        if ($storedHash === '' || !password_verify($currentPassword, $storedHash)) {
            return [
                'message' => 'Le mot de passe actuel est incorrect.',
                'type'    => 'danger',
            ];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updatePwdStmt = $this->db->prepare("UPDATE users SET password = :pwd WHERE id = :id");
        $updatePwdStmt->execute([
            ':pwd' => $newHash,
            ':id'  => $userId,
        ]);

        return [
            'message' => 'Votre mot de passe a été modifié avec succès.',
            'type'    => 'success',
        ];
    }

    private function handleAvatarUpload(int $userId, array $file, ?string $oldPhoto): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Erreur lors du téléversement de la photo.'];
        }

        if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['success' => false, 'error' => 'La photo ne doit pas dépasser 2 Mo.'];
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['success' => false, 'error' => 'Fichier téléversé invalide.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tmpName);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!array_key_exists($mimeType, $allowedMimes)) {
            return ['success' => false, 'error' => "Format d'image non valide (seuls JPG, PNG, WebP sont acceptés)."];
        }

        $targetDir = __DIR__ . '/../uploads/avatars/';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $newPhotoName = 'avatar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mimeType];
        if (!move_uploaded_file($tmpName, $targetDir . $newPhotoName)) {
            return ['success' => false, 'error' => "Impossible d'enregistrer la photo sur le serveur."];
        }

        if ($oldPhoto !== null && $oldPhoto !== '' && $oldPhoto !== 'default_avatar.png') {
            $oldPath = $targetDir . basename($oldPhoto);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        return [
            'success'  => true,
            'filename' => $newPhotoName,
        ];
    }
}