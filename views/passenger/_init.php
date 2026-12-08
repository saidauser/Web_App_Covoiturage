<?php
/**
 * Initialisation commune aux 4 vues passager :
 * session, garde d'accès, connexion PDO, jeton CSRF, helpers d'affichage et navigation.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'passenger') {
    header('Location: ../auth/login.php');
    exit;
}

require_once __DIR__ . '/../../config/database.php';
if (!isset($pdo) || !$pdo instanceof PDO) {
    $pdo = Database::getInstance();
}

$passengerId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function mad(float $amount): string
{
    return number_format($amount, ($amount == floor($amount)) ? 0 : 2, ',', ' ') . ' MAD';
}

function frDate(string $datetime, string $format = 'EEE d MMM · HH:mm'): string
{
    if (class_exists('IntlDateFormatter')) {
        $fmt = new IntlDateFormatter('fr_FR', IntlDateFormatter::NONE, IntlDateFormatter::NONE, null, null, $format);
        return ucfirst($fmt->format(new DateTime($datetime)));
    }
    return date('d/m/Y H:i', strtotime($datetime));
}

function avatarUrl(?string $photo): string
{
    return '../../uploads/avatars/' . rawurlencode($photo ?: 'default_avatar.png');
}

function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

$stmt = $pdo->prepare(
    "SELECT u.prenom, u.photo, p.co2_economise_total,
            (SELECT COUNT(*) FROM notifications n WHERE n.user_id = u.id AND n.is_read = 0) AS unread
     FROM users u JOIN passengers p ON p.user_id = u.id WHERE u.id = :id"
);
$stmt->execute([':id' => $passengerId]);
$me = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['prenom' => '', 'photo' => null, 'co2_economise_total' => 0, 'unread' => 0];

function passengerNav(string $active, array $me): void
{
    $tabs = [
        'search'   => ['search.php', 'bi-search', 'Rechercher'],
        'bookings' => ['my-bookings.php', 'bi-ticket-perforated', 'Mes réservations'],
    ];
    ?>
    <div class="px-toolbar mb-4">
        <nav class="px-tabs" aria-label="Espace passager">
            <?php foreach ($tabs as $key => [$href, $icon, $label]): ?>
                <a href="<?= $href ?>" class="px-tab<?= $active === $key ? ' active' : '' ?>"
                   <?= $active === $key ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $icon ?> me-1" aria-hidden="true"></i><?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php
}
        
