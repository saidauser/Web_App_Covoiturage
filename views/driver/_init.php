<?php
/**
 * views/driver/_init.php
 * Initialisation commune de l'espace Conducteur.
 *
 * Responsabilités :
 *   - démarrer la session
 *   - contrôler l'accès (rôle "driver")
 *   - fournir le jeton CSRF
 *   - gérer les messages flash
 *
 * À inclure tout en haut de chaque page de views/driver/, AVANT header.php
 * (aucun HTML ne doit avoir été envoyé, sinon la redirection échoue).
 *
 * Variables disponibles après l'inclusion :
 *   $base        : URL de base de l'application
 *   $driverId    : id du conducteur connecté ($_SESSION['user_id'])
 *   $driverName  : prénom du conducteur ($_SESSION['prenom'])
 *   $csrf        : jeton CSRF à mettre dans les formulaires
 *
 * Fonctions disponibles :
 *   driver_csrf_valid($token) : vérifie un jeton CSRF reçu en POST
 *   driver_set_flash($type, $message) : prépare un message pour la page suivante
 *   driver_pull_flash() : récupère (et efface) le message flash
 */

// 1. Constantes globales (header.php fait aussi un require_once : aucun conflit)
require_once __DIR__ . '/../../config/constants.php';

// 2. Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 3. URL de base
$base = defined('BASE_URL') ? BASE_URL : '/Web_App_Covoiturage';

// 4. Contrôle d'accès : seul un conducteur peut continuer
// Pour tester sans authentification, décommente la ligne suivante, puis retire-la :
// $_SESSION['role'] = 'driver';
if (($_SESSION['role'] ?? '') !== 'driver') {
    // Remplacer par la fonction du moteur RBAC du Développeur A quand elle existe
    header('Location: ' . $base . '/views/auth/login.php');
    exit;
}

// 5. Données de session du conducteur
$driverId   = (int)($_SESSION['user_id'] ?? 0);
$driverName = $driverName ?? ($_SESSION['prenom'] ?? 'Conducteur');

// 6. Jeton CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

/** Vérifie un jeton CSRF (à utiliser dans les contrôleurs sur chaque POST). */
function driver_csrf_valid(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** Prépare un message affiché sur la prochaine page (après redirection PRG). */
function driver_set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** Récupère le message flash et l'efface de la session. */
function driver_pull_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}