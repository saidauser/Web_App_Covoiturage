<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

if (empty($_SESSION['csrf_token'])) {$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token =$_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {$error = "Jeton de sécurité invalide. Veuillez réessayer.";
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {$error = "Veuillez renseigner votre adresse e-mail et votre mot de passe.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {$error = "Format d'adresse e-mail invalide.";
        } else {
            $db = Database::getInstance();
            $stmt =$db->prepare("SELECT id, nom, prenom, email, password, role FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' =>$email]);
            $user =$stmt->fetch();

            if ($user && password_verify($password, (string)$user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];$_SESSION['role'] = (string) $user['role'];$_SESSION['user_name'] = trim((string) $user['prenom'] . ' ' . (string)$user['nom']);
                $_SESSION['user_email'] = (string)$user['email'];

                if ($_SESSION['role'] === ROLE_ADMIN) { header('Location: /Web_App_Covoiturage/views/admin/dashboard.php'); } elseif ($_SESSION['role'] === ROLE_DRIVER) {
                    header('Location: /Web_App_Covoiturage/views/driver/dashboard.php');
                } else {
                    header('Location: /Web_App_Covoiturage/index.php');
                }
                exit;
            }

            $error = "Identifiants incorrects.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — Covoiturage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/theme.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">
</head>
<body>

<section class="dash-page">
    <div class="container" style="max-width: 480px;">
        <div class="feature-card dash-panel">
            <span class="eyebrow mb-2">CONNEXION</span>
            <h1 class="h3 fw-bold mb-2" style="color: var(--ink);">Se connecter</h1>
            <p class="small mb-4" style="color: var(--muted);">Accédez à votre espace covoiturage.</p>

            <?php if ($error !== null): ?>
                <div class="dash-alert dash-alert--warning" role="alert">
                    <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small">Adresse e-mail</label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           required
                           value="<?php echo htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold small">Mot de passe</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>

                <button type="submit" class="btn-green w-100">Connexion</button>
            </form>

            <p class="small text-center mt-4 mb-0" style="color: var(--muted);">
                Pas encore de compte ?
                <a href="/Web_App_Covoiturage/views/auth/register.php" class="dash-link">Créer un compte</a>
            </p>
        </div>
    </div>
</section>

</body>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</html>