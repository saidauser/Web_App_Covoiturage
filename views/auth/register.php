<?php

require_once __DIR__ . '/../../controllers/AuthController.php';

$authController = new AuthController();
$csrfToken = $authController->getCsrfToken();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $authController->register($_POST, (string) ($_POST['csrf_token'] ?? ''));
    if (empty($result['success'])) {
        $error = $result['error'] ?? 'Erreur lors de la création du compte.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription — InDrive Covoiturage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/theme.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">
</head>
<body>

<section class="dash-page">
    <div class="container" style="max-width: 540px;">
        <div class="feature-card dash-panel">
            <span class="eyebrow mb-2"><i class="bi bi-person-plus"></i> INSCRIPTION</span>
            <h1 class="dash-title mb-2">Créer un compte</h1>
            <p class="dash-subtitle mb-4">Rejoignez la plateforme en tant que passager ou conducteur.</p>

            <?php if ($error !== null): ?>
                <div class="dash-alert dash-alert--warning" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="prenom" class="form-label fw-semibold small" style="color: var(--ink);">Prénom *</label>
                        <input type="text"
                               id="prenom"
                               name="prenom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($_POST['prenom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="nom" class="form-label fw-semibold small" style="color: var(--ink);">Nom *</label>
                        <input type="text"
                               id="nom"
                               name="nom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($_POST['nom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small" style="color: var(--ink);">Adresse e-mail *</label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           required
                           value="<?php echo htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-3">
                    <label for="telephone" class="form-label fw-semibold small" style="color: var(--ink);">Téléphone</label>
                    <input type="text"
                           id="telephone"
                           name="telephone"
                           class="form-control"
                           value="<?php echo htmlspecialchars((string) ($_POST['telephone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-3">
                    <label for="role" class="form-label fw-semibold small" style="color: var(--ink);">Type de compte *</label>
                    <select id="role" name="role" class="form-select">
                        <?php $selectedRole = (string) ($_POST['role'] ?? ROLE_PASSENGER); ?>
                        <option value="<?php echo htmlspecialchars(ROLE_PASSENGER, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selectedRole === ROLE_PASSENGER ? 'selected' : ''; ?>>Passager</option>
                        <option value="<?php echo htmlspecialchars(ROLE_DRIVER, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selectedRole === ROLE_DRIVER ? 'selected' : ''; ?>>Conducteur</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold small" style="color: var(--ink);">Mot de passe (6 caractères min.) *</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="6" required>
                </div>

                <button type="submit" class="btn-green w-100">S'inscrire</button>
            </form>

            <p class="small text-center mt-4 mb-0" style="color: var(--muted);">
                Déjà inscrit ?
                <a href="/Web_App_Covoiturage/views/auth/login.php" class="dash-link">Se connecter</a>
            </p>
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