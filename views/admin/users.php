<?php

require_once __DIR__ . '/../../controllers/AdminController.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

$adminController = new AdminController();
$authController = new AuthController();

$adminController->requireAdmin('/Web_App_Covoiturage/views/auth/login.php');
$csrfToken = $authController->getCsrfToken();

$db = Database::getInstance();
$adminId = (int) ($_SESSION['user_id'] ?? 0);

$flashMessage = null;
$flashType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        $flashMessage = 'Jeton de sécurité invalide. Veuillez réessayer.';
        $flashType = 'warning';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $targetId = (int) ($_POST['user_id'] ?? 0);

        if ($action === 'change_role' && $targetId > 0) {
            $newRole = (string) ($_POST['role'] ?? '');
            $allowedRoles = [ROLE_PASSENGER, ROLE_DRIVER, ROLE_ADMIN];

            if (!in_array($newRole, $allowedRoles, true)) {
                $flashMessage = 'Rôle utilisateur invalide.';
                $flashType = 'warning';
            } elseif ($targetId === $adminId && $newRole !== ROLE_ADMIN) {
                $flashMessage = 'Vous ne pouvez pas retirer votre propre rôle administrateur.';
                $flashType = 'warning';
            } else {
                try {
                    $db->beginTransaction();

                    $updRole = $db->prepare("UPDATE users SET role = :role WHERE id = :id");
                    $updRole->execute([
                        ':role' => $newRole,
                        ':id'   => $targetId,
                    ]);

                    if ($newRole === ROLE_PASSENGER) {
                        $insPass = $db->prepare("
                            INSERT IGNORE INTO passengers (user_id, co2_economise_total, nb_trajets_reserves)
                            VALUES (:uid, 0.00, 0)
                        ");
                        $insPass->execute([':uid' => $targetId]);
                    } elseif ($newRole === ROLE_DRIVER) {
                        $insDriver = $db->prepare("
                            INSERT IGNORE INTO drivers (user_id, is_verified, note_moyenne, co2_economise_total)
                            VALUES (:uid, 0, 5.00, 0.00)
                        ");
                        $insDriver->execute([':uid' => $targetId]);
                    } elseif ($newRole === ROLE_ADMIN) {
                        $insAdmin = $db->prepare("
                            INSERT IGNORE INTO admins (user_id, niveau_acces, derniere_connexion)
                            VALUES (:uid, 'moderateur', NOW())
                        ");
                        $insAdmin->execute([':uid' => $targetId]);
                    }

                    $db->commit();
                    $flashMessage = 'Le rôle de l’utilisateur a été mis à jour avec succès.';
                    $flashType = 'success';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $flashMessage = 'Erreur lors de la mise à jour du rôle.';
                    $flashType = 'warning';
                }
            }
        } elseif ($action === 'delete_user' && $targetId > 0) {
            if ($targetId === $adminId) {
                $flashMessage = 'Vous ne pouvez pas supprimer votre propre compte administrateur.';
                $flashType = 'warning';
            } else {
                try {
                    $delStmt = $db->prepare("DELETE FROM users WHERE id = :id LIMIT 1");
                    $delStmt->execute([':id' => $targetId]);

                    if ($delStmt->rowCount() > 0) {
                        $flashMessage = 'L’utilisateur a été supprimé avec succès.';
                        $flashType = 'success';
                    } else {
                        $flashMessage = 'Utilisateur introuvable.';
                        $flashType = 'warning';
                    }
                } catch (Throwable $e) {
                    $flashMessage = 'Impossible de supprimer cet utilisateur.';
                    $flashType = 'warning';
                }
            }
        }
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$roleFilter = (string) ($_GET['role'] ?? 'all');
$allowedFilters = ['all', ROLE_PASSENGER, ROLE_DRIVER, ROLE_ADMIN];
if (!in_array($roleFilter, $allowedFilters, true)) {
    $roleFilter = 'all';
}

$countsStmt = $db->query("
    SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN role = 'passenger' THEN 1 ELSE 0 END) AS total_passengers,
        SUM(CASE WHEN role = 'driver' THEN 1 ELSE 0 END) AS total_drivers,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS total_admins
    FROM users
");
$counts = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total_users'      => 0,
    'total_passengers' => 0,
    'total_drivers'    => 0,
    'total_admins'     => 0,
];

$sql = "
    SELECT
        u.id,
        u.nom,
        u.prenom,
        u.email,
        u.telephone,
        u.photo,
        u.role,
        u.created_at,
        d.is_verified AS driver_verified,
        d.note_moyenne AS driver_rating
    FROM users u
    LEFT JOIN drivers d ON d.user_id = u.id
    WHERE 1=1
";
$params = [];

if ($roleFilter !== 'all') {
    $sql .= " AND u.role = :role";
    $params[':role'] = $roleFilter;
}

if ($search !== '') {
    $sql .= " AND (u.prenom LIKE :q OR u.nom LIKE :q OR u.email LIKE :q OR u.telephone LIKE :q)";
    $params[':q'] = '%' . $search . '%';
}

$sql .= " ORDER BY u.created_at DESC, u.id DESC";

$usersStmt = $db->prepare($sql);
$usersStmt->execute($params);
$users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);

$roleLabels = [
    ROLE_ADMIN     => 'Administrateur',
    ROLE_DRIVER    => 'Conducteur',
    ROLE_PASSENGER => 'Passager',
];

$roleBadgeClasses = [
    ROLE_ADMIN     => 'dash-badge--cancel',
    ROLE_DRIVER    => 'dash-badge--full',
    ROLE_PASSENGER => 'dash-badge--active',
];

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">

<section class="dash-page">
    <div class="container">
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-shield-check"></i> ESPACE ADMINISTRATION</span>
                <h1 class="dash-title">Gestion des utilisateurs</h1>
                <p class="dash-subtitle">Consultez les comptes inscrits, gérez les rôles et modérez la plateforme</p>
            </div>
            <div class="dash-hero-actions">
                <a href="/Web_App_Covoiturage/views/admin/dashboard.php" class="btn-outline-login">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a href="/Web_App_Covoiturage/views/admin/verify-drivers.php" class="btn-green">
                    <i class="bi bi-patch-check"></i> Vérifier permis
                </a>
            </div>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="dash-alert <?php echo $flashType === 'warning' ? 'dash-alert--warning' : 'dash-alert--info'; ?>" role="alert">
                <i class="bi <?php echo $flashType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'; ?>"></i>
                <div><?php echo htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-panel h-100">
                    <div class="small" style="color: var(--muted);">Total comptes</div>
                    <div class="fs-3 fw-bold mt-1" style="color: var(--ink);">
                        <?php echo (int) ($counts['total_users'] ?? 0); ?>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-panel h-100">
                    <div class="small" style="color: var(--muted);">Passagers</div>
                    <div class="fs-3 fw-bold mt-1" style="color: var(--green);">
                        <?php echo (int) ($counts['total_passengers'] ?? 0); ?>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-panel h-100">
                    <div class="small" style="color: var(--muted);">Conducteurs</div>
                    <div class="fs-3 fw-bold mt-1" style="color: var(--ink);">
                        <?php echo (int) ($counts['total_drivers'] ?? 0); ?>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="feature-card dash-panel h-100">
                    <div class="small" style="color: var(--muted);">Administrateurs</div>
                    <div class="fs-3 fw-bold mt-1" style="color: var(--ink);">
                        <?php echo (int) ($counts['total_admins'] ?? 0); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="feature-card dash-panel">
            <div class="dash-panel-head flex-wrap gap-3">
                <h3><i class="bi bi-people-fill"></i> Comptes enregistrés (<?php echo count($users); ?>)</h3>

                <form method="GET" action="" class="d-flex flex-wrap gap-2">
                    <input type="text"
                           name="q"
                           class="form-control form-control-sm"
                           style="min-width: 220px;"
                           placeholder="Rechercher nom, e-mail, tél..."
                           value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">

                    <select name="role" class="form-select form-select-sm" style="width: auto;">
                        <option value="all" <?php echo $roleFilter === 'all' ? 'selected' : ''; ?>>Tous les rôles</option>
                        <option value="<?php echo ROLE_PASSENGER; ?>" <?php echo $roleFilter === ROLE_PASSENGER ? 'selected' : ''; ?>>Passagers</option>
                        <option value="<?php echo ROLE_DRIVER; ?>" <?php echo $roleFilter === ROLE_DRIVER ? 'selected' : ''; ?>>Conducteurs</option>
                        <option value="<?php echo ROLE_ADMIN; ?>" <?php echo $roleFilter === ROLE_ADMIN ? 'selected' : ''; ?>>Administrateurs</option>
                    </select>

                    <button type="submit" class="btn-green btn-sm">
                        <i class="bi bi-funnel"></i> Filtrer
                    </button>

                    <?php if ($search !== '' || $roleFilter !== 'all'): ?>
                        <a href="/Web_App_Covoiturage/views/admin/users.php" class="btn-outline-login btn-sm">
                            Réinitialiser
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if (empty($users)): ?>
                <div class="dash-empty">
                    <i class="bi bi-person-x"></i>
                    <p>Aucun utilisateur trouvé pour ces critères.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Utilisateur</th>
                                <th>Contact</th>
                                <th>Rôle</th>
                                <th>Statut / Détails</th>
                                <th>Inscription</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <?php
                                $uId = (int) $u['id'];
                                $uRole = (string) ($u['role'] ?? ROLE_PASSENGER);
                                $fullName = trim((string) ($u['prenom'] ?? '') . ' ' . (string) ($u['nom'] ?? ''));
                                $avatar = !empty($u['photo'])
                                    ? (filter_var($u['photo'], FILTER_VALIDATE_URL)
                                        ? (string) $u['photo']
                                        : '/Web_App_Covoiturage/uploads/avatars/' . rawurlencode(basename((string) $u['photo'])))
                                    : null;
                                $initials = mb_strtoupper(
                                    mb_substr((string) ($u['prenom'] ?? 'U'), 0, 1) .
                                    mb_substr((string) ($u['nom'] ?? ''), 0, 1)
                                );
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($avatar !== null): ?>
                                                <img src="<?php echo htmlspecialchars($avatar, ENT_QUOTES, 'UTF-8'); ?>"
                                                     alt="Avatar"
                                                     class="rounded-circle object-fit-cover"
                                                     style="width: 36px; height: 36px;">
                                            <?php else: ?>
                                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold small"
                                                      style="width: 36px; height: 36px; background: var(--green-light, #e8f5ee); color: var(--green);">
                                                    <?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-bold" style="color: var(--ink);">
                                                    <?php echo htmlspecialchars($fullName !== '' ? $fullName : 'Utilisateur #' . $uId, ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                                <div class="small" style="color: var(--muted);">ID #<?php echo $uId; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small"><?php echo htmlspecialchars((string) ($u['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small" style="color: var(--muted);">
                                            <?php echo htmlspecialchars((string) ($u['telephone'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="dash-badge <?php echo htmlspecialchars($roleBadgeClasses[$uRole] ?? 'dash-badge--active', ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($roleLabels[$uRole] ?? $uRole, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="small">
                                        <?php if ($uRole === ROLE_DRIVER): ?>
                                            <div>
                                                <?php if (!empty($u['driver_verified'])): ?>
                                                    <span class="text-success fw-semibold"><i class="bi bi-patch-check-fill"></i> Permis vérifié</span>
                                                <?php else: ?>
                                                    <span class="text-warning fw-semibold"><i class="bi bi-hourglass-split"></i> En attente</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="color: var(--muted);">
                                                Note : <?php echo number_format((float) ($u['driver_rating'] ?? 5), 2, ',', ' '); ?> / 5
                                            </div>
                                        <?php elseif ($uRole === ROLE_ADMIN): ?>
                                            <span style="color: var(--muted);">Accès administration</span>
                                        <?php else: ?>
                                            <span style="color: var(--muted);">Compte actif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small" style="color: var(--muted);">
                                        <?php echo htmlspecialchars(date('d/m/Y', strtotime((string) ($u['created_at'] ?? 'now'))), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-2">
                                            <form method="POST" action="" class="d-inline-flex align-items-center gap-1">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="change_role">
                                                <input type="hidden" name="user_id" value="<?php echo $uId; ?>">
                                                <select name="role" class="form-select form-select-sm" style="width: auto;" aria-label="Changer le rôle">
                                                    <option value="<?php echo ROLE_PASSENGER; ?>" <?php echo $uRole === ROLE_PASSENGER ? 'selected' : ''; ?>>Passager</option>
                                                    <option value="<?php echo ROLE_DRIVER; ?>" <?php echo $uRole === ROLE_DRIVER ? 'selected' : ''; ?>>Conducteur</option>
                                                    <option value="<?php echo ROLE_ADMIN; ?>" <?php echo $uRole === ROLE_ADMIN ? 'selected' : ''; ?>>Admin</option>
                                                </select>
                                                <button type="submit" class="btn-outline-login btn-sm" title="Mettre à jour le rôle">
                                                    <i class="bi bi-check2"></i>
                                                </button>
                                            </form>

                                            <?php if ($uId !== $adminId): ?>
                                                <form method="POST" action="" class="d-inline"
                                                      onsubmit="return confirm('Supprimer définitivement cet utilisateur ?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?php echo $uId; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill" title="Supprimer">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>


