<?php

require_once __DIR__ . '/../../controllers/AdminController.php';
require_once __DIR__ . '/../../controllers/AuthController.php';

$adminController = new AdminController();
$authController = new AuthController();

$adminController->requireAdmin('/Web_App_Covoiturage/views/auth/login.php');
$csrfToken = $authController->getCsrfToken();

$flashMessage = null;
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['driver_id'], $_POST['action'])) {
    $moderationResult = $adminController->moderateDriver(
        (int) $_POST['driver_id'],
        (string) $_POST['action'],
        (string) ($_POST['csrf_token'] ?? '')
    );

    if ($moderationResult !== null) {
        $flashMessage = $moderationResult['message'];
        $flashType = $moderationResult['type'];
    }
}

$pendingDrivers = $adminController->getPendingDrivers();

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">

<section class="dash-page">
    <div class="container">
        <div class="dash-hero">
            <div>
                <span class="eyebrow"><i class="bi bi-person-badge"></i> VÉRIFICATION DES DOSSIERS</span>
                <h1 class="dash-title">Modération des conducteurs</h1>
                <p class="dash-subtitle">Vérification des permis de conduire et cartes grises en attente</p>
            </div>
            <div class="dash-hero-actions">
                <a href="/Web_App_Covoiturage/views/admin/dashboard.php" class="btn-outline-login">
                    <i class="bi bi-arrow-left"></i> Retour au dashboard
                </a>
            </div>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="dash-alert <?php echo $flashType === 'warning' ? 'dash-alert--warning' : 'dash-alert--info'; ?>" role="alert">
                <i class="bi <?php echo $flashType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'; ?>"></i>
                <div><?php echo htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        <?php endif; ?>

        <?php if (empty($pendingDrivers)): ?>
            <div class="feature-card dash-panel">
                <div class="dash-empty">
                    <i class="bi bi-check2-circle"></i>
                    <p>Aucun conducteur en attente de validation pour le moment.</p>
                    <a href="/Web_App_Covoiturage/views/admin/dashboard.php" class="btn-green">Retourner au tableau de bord</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($pendingDrivers as $driver): ?>
                    <?php
                        $permisFile = !empty($driver['permis_photo']) ? basename((string) $driver['permis_photo']) : '';
                        $carteGriseFile = !empty($driver['carte_grise_photo']) ? basename((string) $driver['carte_grise_photo']) : '';
                        $permisUrl = $permisFile !== '' ? '/Web_App_Covoiturage/uploads/documents/' . rawurlencode($permisFile) : '';
                        $carteGriseUrl = $carteGriseFile !== '' ? '/Web_App_Covoiturage/uploads/documents/' . rawurlencode($carteGriseFile) : '';
                    ?>
                    <div class="col-md-6">
                        <div class="feature-card dash-panel">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                <div>
                                    <h2 class="h5 fw-bold mb-1" style="color: var(--ink);">
                                        <?php echo htmlspecialchars((string) $driver['prenom'] . ' ' . (string) $driver['nom'], ENT_QUOTES, 'UTF-8'); ?>
                                    </h2>
                                    <div class="dash-meta m-0">
                                        <span><i class="bi bi-envelope"></i><?php echo htmlspecialchars((string) $driver['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span><i class="bi bi-telephone"></i><?php echo htmlspecialchars((string) $driver['telephone'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                </div>
                                <span class="dash-badge dash-badge--full">En attente</span>
                            </div>

                            <p class="mb-3 small" style="color: var(--muted);">
                                <strong style="color: var(--ink);">Numéro de permis :</strong>
                                <?php echo htmlspecialchars((string) ($driver['permis_numero'] ?? 'Non renseigné'), ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <div class="row g-3 mb-4">
                                <div class="col-6">
                                    <div class="p-2 text-center" style="border: 1px solid var(--line); border-radius: 14px; background: var(--paper);">
                                        <div class="small fw-semibold mb-2" style="color: var(--ink);">Permis de conduire</div>
                                        <?php if ($permisUrl !== ''): ?>
                                            <img src="<?php echo htmlspecialchars($permisUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="Permis de conduire"
                                                 class="img-fluid rounded"
                                                 style="max-height: 150px; object-fit: cover;">
                                        <?php else: ?>
                                            <span class="small" style="color: var(--muted);">Aucun fichier</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="p-2 text-center" style="border: 1px solid var(--line); border-radius: 14px; background: var(--paper);">
                                        <div class="small fw-semibold mb-2" style="color: var(--ink);">Carte grise</div>
                                        <?php if ($carteGriseUrl !== ''): ?>
                                            <img src="<?php echo htmlspecialchars($carteGriseUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="Carte grise"
                                                 class="img-fluid rounded"
                                                 style="max-height: 150px; object-fit: cover;">
                                        <?php else: ?>
                                            <span class="small" style="color: var(--muted);">Aucun fichier</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <form method="POST" class="d-flex gap-2">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="driver_id" value="<?php echo (int) $driver['id']; ?>">
                                <button type="submit" name="action" value="valider" class="btn-green flex-fill justify-content-center d-inline-flex align-items-center gap-2">
                                    <i class="bi bi-check-lg"></i> Valider
                                </button>
                                <button type="submit" name="action" value="rejeter" class="btn-small flex-fill justify-content-center" style="border-color: #fde2e2; color: #b42323;">
                                    <i class="bi bi-x-lg"></i> Rejeter
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>