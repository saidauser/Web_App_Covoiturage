<?php
/**
 * Fichier d'aide global pour les contrôleurs (Sessions, Sécurité, JSON, Redirections)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/constants.php';

// Instance PDO globale
$pdo = Database::getInstance();

/**
 * Vérifie le rôle (compatible avec le paramètre optionnel $json)
 */
function requireRole(string $role, bool $json = false): int {
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== $role) {
        if ($json) {
            jsonResponse(['success' => false, 'message' => 'Accès non autorisé. Connectez-vous.'], 401);
        }
        header('Location: /Web_App_Covoiturage/views/auth/login.php');
        exit;
    }
    return (int) $_SESSION['user_id'];
}

/**
 * Vérifie la méthode POST (compatible avec $json)
 */
function requirePostWithCsrf(bool $json = false): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if ($json) {
            jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
        }
        http_response_code(405);
        exit('Méthode non autorisée');
    }
}

/**
 * Renvoie une réponse au format JSON pour les requêtes AJAX
 */
function jsonResponse(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Récupère un entier en POST ou GET
 */
function postInt(string $key): int {
    return isset($_POST[$key]) ? (int) $_POST[$key] : (int) ($_GET[$key] ?? 0);
}

/**
 * Récupère un prix décimal (gère les virgules et points)
 */
function postPrice(string $key): ?float {
    $raw = $_POST[$key] ?? ($_GET[$key] ?? null);
    if ($raw === null || $raw === '') {
        return null;
    }
    $clean = str_replace(',', '.', trim((string) $raw));
    return is_numeric($clean) ? (float) $clean : null;
}

/**
 * Redirige avec un message Flash
 */
function redirectWithFlash(string $url, string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $url);
    exit;
}

/**
 * Envoie une notification système
 */
function notifyUser(PDO $pdo, int $userId, string $titre, string $message, string $type = 'alerte'): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, titre, message, type_notification) VALUES (:uid, :titre, :msg, :type)");
        $stmt->execute([':uid' => $userId, ':titre' => $titre, ':msg' => $message, ':type' => $type]);
    } catch (Exception $e) {
        // Ignore
    }
}

// Chemins absolus
define('PASSENGER_VIEWS', '/Web_App_Covoiturage/views/passenger/');