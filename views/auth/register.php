<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Jeton de sécurité invalide. Veuillez réessayer.";
    } else {
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $telephone = trim((string) ($_POST['telephone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $roleInput = (string) ($_POST['role'] ?? ROLE_PASSENGER);

        $allowedRoles = [ROLE_PASSENGER, ROLE_DRIVER];
        $role = in_array($roleInput, $allowedRoles, true) ? $roleInput : ROLE_PASSENGER;

        if ($nom === '' || $prenom === '' || $email === '' || $password === '') {
            $error = "Veuillez remplir tous les champs obligatoires.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Veuillez saisir une adresse e-mail valide.";
        } elseif (strlen($password) < 8) {
            $error = "Le mot de passe doit contenir au moins 8 caractères.";
        } else {
            $db = Database::getInstance();

            $checkStmt = $db->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
            $checkStmt->execute([':email' => $email]);

            if ($checkStmt->fetch()) {
                $error = "Un compte existe déjà avec cette adresse e-mail.";
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $db->beginTransaction();
                try {
                    $insertUser = $db->prepare("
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

                    $newUserId = (int) $db->lastInsertId();

                    if ($role === ROLE_DRIVER) {
                        $insertDriver = $db->prepare("
                            INSERT INTO drivers (user_id, is_verified) VALUES (:user_id, 0)
                        ");
                        $insertDriver->execute([':user_id' => $newUserId]);
                    } else {
                        $insertPassenger = $db->prepare("
                            INSERT INTO passengers (user_id) VALUES (:user_id)
                        ");
                        $insertPassenger->execute([':user_id' => $newUserId]);
                    }

                    $db->commit();

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $newUserId;
                    $_SESSION['role'] = $role;
                    $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
                    $_SESSION['user_email'] = $email;

                    if ($role === ROLE_DRIVER) {
                        header('Location: /Web_App_Covoiturage/views/driver/dashboard.php');
                    } else {
                        header('Location: /Web_App_Covoiturage/index.php');
                    }
                    exit;
                } catch (Throwable $e) {
                    $db->rollBack();
                    $error = "Erreur lors de la création du compte.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription — Covoiturage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/theme.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">
</head>
<body>

<section class="dash-page">
    <div class="container" style="max-width: 540px;">
        <div class="feature-card dash-panel">
            <span class="eyebrow mb-2">INSCRIPTION</span>
            <h1 class="h3 fw-bold mb-2" style="color: var(--ink);">Créer un compte</h1>
            <p class="small mb-4" style="color: var(--muted);">Rejoignez la plateforme en tant que passager ou conducteur.</p>

            <?php if ($error !== null): ?>
                <div class="dash-alert dash-alert--warning" role="alert">
                    <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="prenom" class="form-label fw-semibold small">Prénom *</label>
                        <input type="text"
                               id="prenom"
                               name="prenom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($_POST['prenom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="nom" class="form-label fw-semibold small">Nom *</label>
                        <input type="text"
                               id="nom"
                               name="nom"
                               class="form-control"
                               required
                               value="<?php echo htmlspecialchars((string) ($_POST['nom'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small">Adresse e-mail *</label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           required
                           value="<?php echo htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-3">
                    <label for="telephone" class="form-label fw-semibold small">Téléphone</label>
                    <input type="text"
                           id="telephone"
                           name="telephone"
                           class="form-control"
                           value="<?php echo htmlspecialchars((string) ($_POST['telephone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-3">
                    <label for="role" class="form-label fw-semibold small">Type de compte *</label>
                    <select id="role" name="role" class="form-select">
                        <?php $selectedRole = (string) ($_POST['role'] ?? ROLE_PASSENGER); ?>
                        <option value="<?php echo ROLE_PASSENGER; ?>" <?php echo $selectedRole === ROLE_PASSENGER ? 'selected' : ''; ?>>Passager</option>
                        <option value="<?php echo ROLE_DRIVER; ?>" <?php echo $selectedRole === ROLE_DRIVER ? 'selected' : ''; ?>>Conducteur</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold small">Mot de passe (8 caractères min.) *</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="8" required>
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

</body>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</html>
