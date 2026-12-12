<?php

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/_helpers.php';
class AuthController
{
    private PDO $db;

    public function __construct()
    {
        $this->ensureSessionStarted();
        $this->db = Database::getInstance();
    }

    private function ensureSessionStarted(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public function getCsrfToken(): string
    {
        $this->ensureSessionStarted();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf_token'];
    }

    public function verifyCsrfToken(?string $token): bool
    {
        $this->ensureSessionStarted();
        if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    /**
     * Traite une tentative de connexion.
     */
    public function login(array $postData, string $csrfToken): array
    {
        if (!$this->verifyCsrfToken($csrfToken)) {
            return [
                'success' => false,
                'error'   => 'Jeton de sécurité invalide. Veuillez réessayer.',
            ];
        }

        $email = trim((string) ($postData['email'] ?? ''));
        $password = (string) ($postData['password'] ?? '');

        if ($email === '' || $password === '') {
            return [
                'success' => false,
                'error'   => 'Veuillez renseigner votre adresse e-mail et votre mot de passe.',
            ];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'error'   => "Format d'adresse e-mail invalide.",
            ];
        }

        $stmt = $this->db->prepare(
            "SELECT id, nom, prenom, email, photo, password, role FROM users WHERE email = :email LIMIT 1"
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int) $user['id'];
            $_SESSION['role']       = (string) $user['role'];
            $_SESSION['prenom']     = (string) $user['prenom']; // <-- AJOUT POUR LA NAVBAR
            $_SESSION['nom']        = (string) $user['nom'];    // <-- AJOUT POUR LA NAVBAR
            $_SESSION['user_name']  = trim((string) $user['prenom'] . ' ' . (string) $user['nom']);
            $_SESSION['user_email'] = (string) $user['email'];
            $_SESSION['photo']      = $user['photo'];

            $this->redirectByRole((string) $user['role']);
        }

        return [
            'success' => false,
            'error'   => 'Identifiants incorrects.',
        ];
    }

    /**
     * Traite l'inscription d'un passager ou d'un conducteur.
     */
    public function register(array $postData, string $csrfToken): array
    {
        if (!$this->verifyCsrfToken($csrfToken)) {
            return [
                'success' => false,
                'error'   => 'Jeton de sécurité invalide. Veuillez réessayer.',
            ];
        }

        $nom = trim((string) ($postData['nom'] ?? ''));
        $prenom = trim((string) ($postData['prenom'] ?? ''));
        $email = trim((string) ($postData['email'] ?? ''));
        $telephone = trim((string) ($postData['telephone'] ?? ''));
        $password = (string) ($postData['password'] ?? '');
        $roleInput = (string) ($postData['role'] ?? ROLE_PASSENGER);

        $allowedRoles = [ROLE_PASSENGER, ROLE_DRIVER];
        $role = in_array($roleInput, $allowedRoles, true) ? $roleInput : ROLE_PASSENGER;

        if ($nom === '' || $prenom === '' || $email === '' || $password === '') {
            return [
                'success' => false,
                'error'   => 'Veuillez remplir tous les champs obligatoires.',
            ];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'error'   => 'Veuillez saisir une adresse e-mail valide.',
            ];
        }

        if (strlen($password) < 6) { // 6 caractères recommandés pour simplifier vos tests
            return [
                'success' => false,
                'error'   => 'Le mot de passe doit contenir au moins 6 caractères.',
            ];
        }

        $checkStmt = $this->db->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
        $checkStmt->execute([':email' => $email]);

        if ($checkStmt->fetch()) {
            return [
                'success' => false,
                'error'   => 'Un compte existe déjà avec cette adresse e-mail.',
            ];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $this->db->beginTransaction();
        try {
            $insertUser = $this->db->prepare("
                INSERT INTO users (nom, prenom, email, telephone, password, role)
                VALUES (:nom, :prenom, :email, :telephone, :password, :role)
            ");
            $insertUser->execute([
                ':nom'       => $nom,
                ':prenom'    => $prenom,
                ':email'     => $email,
                ':telephone' => $telephone !== '' ? $telephone : null,
                ':password'  => $passwordHash,
                ':role'      => $role,
            ]);

            $newUserId = (int) $this->db->lastInsertId();

            if ($role === ROLE_DRIVER) {
                $insertDriver = $this->db->prepare(
                    "INSERT INTO drivers (user_id, is_verified) VALUES (:user_id, 0)"
                );
                $insertDriver->execute([':user_id' => $newUserId]);
            } else {
                $insertPassenger = $this->db->prepare(
                    "INSERT INTO passengers (user_id) VALUES (:user_id)"
                );
                $insertPassenger->execute([':user_id' => $newUserId]);
            }

            $this->db->commit();

            session_regenerate_id(true);
            $_SESSION['user_id']    = $newUserId;
            $_SESSION['role']       = $role;
            $_SESSION['prenom']     = $prenom;
            $_SESSION['nom']        = $nom;
            $_SESSION['user_name']  = trim($prenom . ' ' . $nom);
            $_SESSION['user_email'] = $email;

            $this->redirectByRole($role);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return [
                'success' => false,
                'error'   => 'Erreur lors de la création du compte : ' . $e->getMessage(),
            ];
        }

        return [
            'success' => false,
            'error'   => 'Erreur lors de la création du compte.',
        ];
    }

    /**
     * Déconnecte proprement l'utilisateur et redirige vers la page de connexion.
     */
    public function logout(string $redirectTo = '/Web_App_Covoiturage/views/auth/login.php'): void
    {
        $this->ensureSessionStarted();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
        header('Location: ' . $redirectTo);
        exit;
    }

    public function isAuthenticated(): bool
    {
        $this->ensureSessionStarted();
        return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
    }

    public function getCurrentRole(): ?string
    {
        $this->ensureSessionStarted();
        $role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? null);
        return is_string($role) && $role !== '' ? $role : null;
    }

    public function redirectByRole(string $role): void
    {
        if ($role === ROLE_ADMIN) {
            header('Location: /Web_App_Covoiturage/views/admin/dashboard.php');
        } elseif ($role === ROLE_DRIVER) {
            header('Location: /Web_App_Covoiturage/controllers/DriverController.php');
        } else {
            // REDIRECTION DU PASSAGER DIRECTEMENT VERS SON MOTEUR DE RECHERCHE
            header('Location: /Web_App_Covoiturage/views/passenger/search.php');
        }
        exit;
    }
}

// ============================================================================
// ÉCOUTEUR D'ACTIONS (Pour traiter la Déconnexion au clic dans la Navbar)
// ============================================================================
$action = $_GET['action'] ?? '';
if ($action === 'logout') {
    $auth = new AuthController();
    $auth->logout();
}