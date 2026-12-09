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
$userId = (int) ($_SESSION['user_id'] ?? 0);
$db = Database::getInstance();

$flashMessage = null;
$flashType = 'info';

// Chargement initial de l'utilisateur
$userStmt = $db->prepare("
    SELECT id, nom, prenom, email, telephone, role, photo, bio, created_at
    FROM users
    WHERE id = :id
    LIMIT 1
");
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $authController->logout('/Web_App_Covoiturage/views/auth/login.php');
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!$authController->verifyCsrfToken($token)) {
        $flashMessage = 'Jeton de sécurité invalide. Veuillez réessayer.';
        $flashType = 'warning';
    } else {
        $action = (string) ($_POST['action'] ?? 'update_profile');

        if ($action === 'update_profile') {
            $prenom = trim((string) ($_POST['prenom'] ?? ''));
            $nom = trim((string) ($_POST['nom'] ?? ''));
            $telephone = trim((string) ($_POST['telephone'] ?? ''));
            $bio = trim((string) ($_POST['bio'] ?? ''));

            if ($prenom === '' || $nom === '') {
                $flashMessage = 'Le prénom et le nom sont obligatoires.';
                $flashType = 'warning';
            } else {
                $photoPath = $user['photo'] ?? null;
                $uploadError = null;

                // Gestion sécurisée de la photo de profil
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                        $uploadError = 'Erreur lors du téléversement de la photo.';
                    } elseif ($_FILES['photo']['size'] > 2 * 1024 * 1024) {
                        $uploadError = 'La photo ne doit pas dépasser 2 Mo.';
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mimeType = $finfo->file($_FILES['photo']['tmp_name']);
                        $allowedMimes = [
                            'image/jpeg' => 'jpg',
                            'image/png'  => 'png',
                            'image/webp' => 'webp',
                        ];

                        if (!array_key_exists($mimeType, $allowedMimes)) {
                            $uploadError = 'Format d’image non autorisé (JPG, PNG ou WebP uniquement).';
                        } else {
                            $uploadDir = __DIR__ . '/../../uploads/avatars/';
                            if (!is_dir($uploadDir)) {
                                mkdir($uploadDir, 0755, true);
                            }

                            $fileName = 'avatar_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mimeType];
                            $destination = $uploadDir . $fileName;

                            if (move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                                // Suppression de l'ancienne photo locale si présente
                                if (!empty($photoPath) && str_starts_with((string) $photoPath, 'uploads/avatars/')) {
                                    $oldFile = __DIR__ . '/../../' . $photoPath;
                                    if (is_file($oldFile)) {
                                        @unlink($oldFile);
                                    }
                                }
                                $photoPath = 'uploads/avatars/' . $fileName;
                            } else {
                                $uploadError = 'Impossible d’enregistrer la photo sur le serveur.';
                            }
                        }
                    }
                }

                if ($uploadError !== null) {
                    $flashMessage = $uploadError;
                    $flashType = 'warning';
                } else {
                    $updateStmt = $db->prepare("
                        UPDATE users
                        SET prenom = :prenom,
                            nom = :nom,
                            telephone = :telephone,
                            bio = :bio,
                            photo = :photo
                        WHERE id = :id
                    ");
                    $updateStmt->execute([
                        ':prenom'    => $prenom,
                        ':nom'       => $nom,
                        ':telephone' => $telephone !== '' ? $telephone : null,
                        ':bio'       => $bio !== '' ? $bio : null,
                        ':photo'     => $photoPath,
                        ':id'        => $userId,
                    ]);

                    // Synchronisation immédiate avec la session / navbar
                    $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
                    $_SESSION['prenom'] = $prenom;
                    $_SESSION['nom'] = $nom;
                    $_SESSION['photo'] = $photoPath;

                    $flashMessage = 'Votre profil a été mis à jour avec succès.';
                    $flashType = 'info';
                }
            }
        } elseif ($action === 'update_password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            $pwdStmt = $db->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
            $pwdStmt->execute([':id' => $userId]);
            $currentHash = (string) $pwdStmt->fetchColumn();

            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                $flashMessage = 'Veuillez remplir tous les champs du mot de passe.';
                $flashType = 'warning';
            } elseif (!password_verify($currentPassword, $currentHash)) {
                $flashMessage = 'Le mot de passe actuel est incorrect.';
                $flashType = 'warning';
            } elseif (strlen($newPassword) < 6) {
                $flashMessage = 'Le nouveau mot de passe doit contenir au moins 6 caractères.';
                $flashType = 'warning';
            } elseif (!hash_equals($newPassword, $confirmPassword)) {
                $flashMessage = 'La confirmation du nouveau mot de passe ne correspond pas.';
                $flashType = 'warning';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updPwd = $db->prepare("UPDATE users SET password = :password WHERE id = :id");
                $updPwd->execute([
                    ':password' => $newHash,
                    ':id'       => $userId,
                ]);

                $flashMessage = 'Votre mot de passe a été modifié avec succès.';
                $flashType = 'info';
            }
        }

        // Rechargement des données à jour
        $userStmt->execute([':id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Données spécifiques selon le rôle (Conducteur ou Passager)
$roleRaw = (string) ($user['role'] ?? ROLE_PASSENGER);
$driverInfo = null;
$passengerInfo = null;

if ($roleRaw === ROLE_DRIVER) {
    $driverStmt = $db->prepare("
        SELECT permis_numero, is_verified, note_moyenne, co2_economise_total
        FROM drivers
        WHERE user_id = :user_id
        LIMIT 1
    ");
    $driverStmt->execute([':user_id' => $userId]);
    $driverInfo = $driverStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} elseif ($roleRaw === ROLE_PASSENGER) {
    $passStmt = $db->prepare("
        SELECT nb_trajets_reserves, co2_economise_total
        FROM passengers
        WHERE user_id = :user_id
        LIMIT 1
    ");
    $passStmt->execute([':user_id' => $userId]);
    $passengerInfo = $passStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$roleLabel = match ($roleRaw) {
    ROLE_ADMIN  => 'Administrateur',
    ROLE_DRIVER => 'Conducteur',
    default     => 'Passager',
};

$roleBadgeClass = match ($roleRaw) {
    ROLE_ADMIN  => 'dash-badge--cancel',
    ROLE_DRIVER => 'dash-badge--full',
    default     => 'dash-badge--active',
};

$avatarUrl = !empty($user['photo'])
    ? '/Web_App_Covoiturage/' . ltrim((string) $user['photo'], '/')
    : null;

$initials = mb_strtoupper(
    mb_substr((string) ($user['prenom'] ?? 'U'), 0, 1) .
    mb_substr((string) ($user['nom'] ?? ''), 0, 1)
);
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

<?php
if (file_exists(__DIR__ . '/../includes/navbar.php')) {
    require_once __DIR__ . '/../includes/navbar.php';
}
?>

<section class="dash-page">
    <div class="container" style="max-width: 960px;">

        <!-- En-tête identique aux tableaux de bord -->
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-person-circle"></i> ESPACE PERSONNEL</span>
                <h1 class="dash-title">Mon Profil</h1>
                <p class="dash-subtitle">Consultez et mettez à jour vos informations personnelles et votre sécurité</p>
            </div>
            <div class="dash-hero-actions">
                <?php if ($roleRaw === ROLE_ADMIN): ?>
                    <a href="/Web_App_Covoiturage/views/admin/dashboard.php" class="btn-outline-login">
                        <i class="bi bi-speedometer2"></i> Tableau de bord Admin
                    </a>
                <?php elseif ($roleRaw === ROLE_DRIVER): ?>
                    <a href="/Web_App_Covoiturage/views/driver/dashboard.php" class="btn-outline-login">
                        <i class="bi bi-car-front"></i> Espace Conducteur
                    </a>
                <?php else: ?>
                    <a href="/Web_App_Covoiturage/views/passenger/search.php" class="btn-outline-login">
                        <i class="bi bi-search"></i> Rechercher un trajet
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="dash-alert <?php echo $flashType === 'warning' ? 'dash-alert--warning' : 'dash-alert--info'; ?>" role="alert">
                <i class="bi <?php echo $flashType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'; ?>"></i>
                <div><?php echo htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Colonne gauche : Carte récapitulative & statistiques -->
            <div class="col-lg-4">
                <div class="feature-card dash-panel text-center mb-4">
                    <div class="mx-auto mb-3" style="width: 96px; height: 96px;">
                        <?php if ($avatarUrl !== null): ?>
                            <img src="<?php echo htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Photo de profil"
                                 class="rounded-circle object-fit-cover w-100 h-100"
                                 style="border: 3px solid var(--green);">
                        <?php else: ?>
                            <div class="rounded-circle d-grid place-items-center w-100 h-100 fw-bold fs-3"
                                 style="background: var(--green-light, #e8f5ee); color: var(--green); border: 2px solid var(--green); display: grid; place-items: center;">
                                <?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <h2 class="h5 fw-bold mb-1" style="color: var(--ink);">
                        <?php echo htmlspecialchars(trim((string) $user['prenom'] . ' ' . (string) $user['nom']), ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <p class="small mb-3" style="color: var(--muted);">
                        <?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    </p>

                    <span class="dash-badge <?php echo htmlspecialchars($roleBadgeClass, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                    </span>

                    <?php if ($driverInfo !== null): ?>
                        <hr style="border-color: var(--line); margin: 20px 0;">
                        <div class="text-start small d-flex flex-column gap-2">
                            <div class="d-flex justify-content-between">
                                <span style="color: var(--muted);">Statut dossier</span>
                                <?php if (!empty($driverInfo['is_verified'])): ?>
                                    <span class="fw-bold text-success"><i class="bi bi-patch-check-fill"></i> Vérifié</span>
                                <?php else: ?>
                                    <span class="fw-bold text-warning"><i class="bi bi-hourglass-split"></i> En attente</span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span style="color: var(--muted);">Note moyenne</span>
                                <strong style="color: var(--ink);">
                                    <?php echo number_format((float) ($driverInfo['note_moyenne'] ?? 0), 1, ',', ' '); ?> / 5
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span style="color: var(--muted);">CO₂ économisé</span>
                                <strong class="dash-money">
                                    +<?php echo number_format((float) ($driverInfo['co2_economise_total'] ?? 0), 1, ',', ' '); ?> kg
                                </strong>
                            </div>
                        </div>
                    <?php elseif ($passengerInfo !== null): ?>
                        <hr style="border-color: var(--line); margin: 20px 0;">
                        <div class="text-start small d-flex flex-column gap-2">
                            <div class="d-flex justify-content-between">
                                <span style="color: var(--muted);">Trajets réservés</span>
                                <strong style="color: var(--ink);">
                                    <?php echo (int) ($passengerInfo['nb_trajets_reserves'] ?? 0); ?>
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span style="color: var(--muted);">CO₂ économisé</span>
                                <strong class="dash-money">
                                    +<?php echo number_format((float) ($passengerInfo['co2_economise_total'] ?? 0), 1, ',', ' '); ?> kg
                                </strong>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Colonne droite : Édition profil & Mot de passe -->
            <div class="col-lg-8">
                <!-- Panneau 1 : Informations personnelles -->
                <div class="feature-card dash-panel mb-4">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-person-lines-fill"></i> Informations du compte</h3>
                    </div>

                    <form method="POST" enctype="multipart/form-data" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="prenom" class="form-label fw-semibold small" style="color: var(--ink);">Prénom *</label>
                                <input type="text"
                                       id="prenom"
                                       name="prenom"
                                       class="form-control"
                                       required
                                       value="<?php echo htmlspecialchars((string) ($user['prenom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="col-sm-6">
                                <label for="nom" class="form-label fw-semibold small" style="color: var(--ink);">Nom *</label>
                                <input type="text"
                                       id="nom"
                                       name="nom"
                                       class="form-control"
                                       required
                                       value="<?php echo htmlspecialchars((string) ($user['nom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="email" class="form-label fw-semibold small" style="color: var(--ink);">Adresse e-mail</label>
                                <input type="email"
                                       id="email"
                                       class="form-control"
                                       disabled
                                       value="<?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="col-sm-6">
                                <label for="telephone" class="form-label fw-semibold small" style="color: var(--ink);">Téléphone</label>
                                <input type="text"
                                       id="telephone"
                                       name="telephone"
                                       class="form-control"
                                       placeholder="06XXXXXXXX"
                                       value="<?php echo htmlspecialchars((string) ($user['telephone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="photo" class="form-label fw-semibold small" style="color: var(--ink);">Photo de profil (JPG, PNG, WebP — 2 Mo max)</label>
                            <input type="file"
                                   id="photo"
                                   name="photo"
                                   class="form-control"
                                   accept="image/jpeg,image/png,image/webp">
                        </div>

                        <div class="mb-4">
                            <label for="bio" class="form-label fw-semibold small" style="color: var(--ink);">Présentation / Bio</label>
                            <textarea id="bio"
                                      name="bio"
                                      rows="3"
                                      class="form-control"
                                      placeholder="Parlez brièvement de vos habitudes de trajet..."><?php echo htmlspecialchars((string) ($user['bio'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>

                        <button type="submit" class="btn-green">
                            <i class="bi bi-check2-circle"></i> Enregistrer les modifications
                        </button>
                    </form>
                </div>

                <!-- Panneau 2 : Sécurité / Mot de passe -->
                <div class="feature-card dash-panel">
                    <div class="dash-panel-head">
                        <h3><i class="bi bi-shield-lock-fill"></i> Sécurité du mot de passe</h3>
                    </div>

                    <form method="POST" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="update_password">

                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-semibold small" style="color: var(--ink);">Mot de passe actuel *</label>
                            <input type="password" id="current_password" name="current_password" class="form-control" required>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <label for="new_password" class="form-label fw-semibold small" style="color: var(--ink);">Nouveau mot de passe *</label>
                                <input type="password" id="new_password" name="new_password" class="form-control" minlength="6" required>
                            </div>
                            <div class="col-sm-6">
                                <label for="confirm_password" class="form-label fw-semibold small" style="color: var(--ink);">Confirmer le mot de passe *</label>
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-outline-login">
                            <i class="bi bi-key"></i> Mettre à jour le mot de passe
                        </button>
                    </form>
                </div>
            </div>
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