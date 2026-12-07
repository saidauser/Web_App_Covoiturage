<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../controllers/AuthController.php';

$authController = new AuthController();
if (!$authController->isAuthenticated()) {
    header('Location: /Web_App_Covoiturage/views/auth/login.php');
    exit;
}

$csrfToken = $authController->getCsrfToken();
$userId = (int) $_SESSION['user_id'];
$db = Database::getInstance();

$flashMessage = null;
$flashType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!$authController->verifyCsrfToken($token)) {
        $flashMessage = 'Jeton de sécurité invalide. Veuillez réessayer.';
        $flashType = 'warning';
    } else {
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $telephone = trim((string) ($_POST['telephone'] ?? ''));

        if ($prenom === '' || $nom === '') {
            $flashMessage = 'Le prénom et le nom sont obligatoires.';
            $flashType = 'warning';
        } else {
            $updateStmt = $db->prepare("
                UPDATE users
                SET prenom = :prenom, nom = :nom, telephone = :telephone
                WHERE id = :id
            ");
            $updateStmt->execute([
                ':prenom'    => $prenom,
                ':nom'       => $nom,
                ':telephone' => $telephone !== '' ? $telephone : null,
                ':id'        => $userId,
            ]);

            $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
            $_SESSION['prenom'] = $prenom;
            $_SESSION['nom'] = $nom;

            $flashMessage = 'Vos informations de profil ont été mises à jour.';
            $flashType = 'info';
        }
    }
}

$userStmt = $db->prepare("
    SELECT id, nom, prenom, email, telephone, role
    FROM users
    WHERE id = :id
    LIMIT 1
");
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();

if (!$user) {
    $authController->logout('/Web_App_Covoiturage/views/auth/login.php');
}

$driverInfo = null;
if (($user['role'] ?? '') === ROLE_DRIVER) {
    $driverStmt = $db->prepare("
        SELECT permis_numero, is_verified, note_moyenne
        FROM drivers
        WHERE user_id = :user_id
        LIMIT 1
    ");
    $driverStmt->execute([':user_id' => $userId]);
    $driverInfo = $driverStmt->fetch() ?: null;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil — InDrive Covoiturage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/theme.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">
</head>
<body>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<section class="dash-page">
    <div class="container" style="max-width: 720px;">
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-person-circle"></i> ESPACE PERSONNEL</span>
                <h1 class="dash-title">Mon Profil</h1>
                <p class="dash-subtitle">Consultez et mettez à jour vos informations personnelles</p>
            </div>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="dash-alert <?php echo $flashType === 'warning' ? 'dash-alert--warning' : 'dash-alert--info'; ?>" role="alert">
                <i class="bi <?php echo $flashType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'; ?>"></i>
                <div><?php echo htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        <?php endif; ?>

        <div class="feature-card dash-panel mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold m-0" style="color: var(--ink);">Informations du compte</h2>
                <span class="dash-badge">
                    <?php echo htmlspecialchars((string) ($user['role'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>

            <?php if ($driverInfo !== null): ?>
                <div class="mb-3 small" style="color: var(--muted);">
                    <strong style="color: var(--ink);">Statut conducteur :</strong>
                    <?php if (!empty($driverInfo['is_verified'])): ?>
                        <span class="text-success fw-semibold">Vérifié</span>
                    <?php else: ?>
                        <span class="text-warning fw-semibold">En attente de validation</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="update_profile" value="1">

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="prenom" class="form-label fw-semibold small">Prénom *</label>
                        <input type="text"
                               id="prenom"
                               name="prenom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($user['prenom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="nom" class="form-label fw-semibold small">Nom *</label>
                        <input type="text"
                               id="nom"
                               name="nom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($user['nom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small">Adresse e-mail</label>
                    <input type="email"
                           id="email"
                           class="form-control"
                           disabled
                           value="<?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-4">
                    <label for="telephone" class="form-label fw-semibold small">Téléphone</label>
                    <input type="text"
                           id="telephone"
                           name="telephone"
                           class="form-control"
                           value="<?php echo htmlspecialchars((string) ($user['telephone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <button type="submit" class="btn-green">Enregistrer les modifications</button>
            </form>
        </div>
    </div>
</section>

<?php
if (file_exists(__DIR__ . '/../includes/footer.php')) {
    require_once __DIR__ . '/../includes/footer.php';
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>