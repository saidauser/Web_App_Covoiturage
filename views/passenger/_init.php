<?php
/**
 * Initialisation commune aux 4 vues passager :
 * session, garde d'accès, connexion PDO, jeton CSRF, helpers d'affichage et navigation.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// --- AJOUTEZ CECI TEMPORAIREMENT POUR VOS TESTS LOCAUX ---
$_SESSION['user_id'] = 1;             // Un ID existant dans votre BDD
$_SESSION['role'] = 'passenger';     // Le rôle requis par la page
// ---------------------------------------------------------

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
    <div class="px-toolbar">
        <nav class="px-tabs" aria-label="Espace passager">
            <?php foreach ($tabs as $key => [$href, $icon, $label]): ?>
                <a href="<?= $href ?>" class="px-tab<?= $active === $key ? ' active' : '' ?>"
                   <?= $active === $key ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $icon ?>" aria-hidden="true"></i><?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-me">
            <span class="px-pill px-pill-eco">
                <i class="bi bi-tree-fill" aria-hidden="true"></i>
                <?= number_format((float) $me['co2_economise_total'], 1, ',', ' ') ?> kg CO<sub>2</sub> économisés
            </span>
            <a href="../profile/notifications.php" class="px-icon-btn" aria-label="Notifications (<?= (int) $me['unread'] ?> non lues)">
                <i class="bi bi-bell" aria-hidden="true"></i>
                <?php if ((int) $me['unread'] > 0): ?><span class="px-dot" aria-hidden="true"></span><?php endif; ?>
            </a>
            <img src="<?= avatarUrl($me['photo']) ?>" alt="" class="px-avatar" width="40" height="40">
        </div>
    </div>
    <?php
}
