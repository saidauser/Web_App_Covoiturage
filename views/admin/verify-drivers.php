<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

// Sécurité Admin
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: /Web_App_Covoiturage/views/auth/login.php');
    exit;
}

$db = Database::getInstance();
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ============================================================================
// TRAITEMENT DES ACTIONS ADMIN
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $driverId = (int) ($_POST['driver_id'] ?? 0);
    $action   = $_POST['action'];

    if ($driverId > 0) {
        
        // 1. VALIDER ET CERTIFIER LE CONDUCTEUR
        if ($action === 'valider') {
            $stmt = $db->prepare("UPDATE drivers SET is_verified = 1 WHERE user_id = :id");
            $stmt->execute([':id' => $driverId]);

            $stmtNotif = $db->prepare("
                INSERT INTO notifications (user_id, titre, message, type_notification) 
                VALUES (:uid, 'Dossier Validé !', 'Félicitations, vos documents ont été validés par l\'administrateur. Vous êtes désormais Conducteur Certifié.', 'alerte')
            ");
            $stmtNotif->execute([':uid' => $driverId]);

            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Le conducteur a été certifié avec succès !'];
        } 
        
        // 2. REJETER LES DOCUMENTS (Le dossier repasse à vide)
        elseif ($action === 'rejeter') {
            $stmt = $db->prepare("UPDATE drivers SET is_verified = 0, permis_photo = NULL, carte_grise_photo = NULL WHERE user_id = :id");
            $stmt->execute([':id' => $driverId]);

            $stmtNotif = $db->prepare("
                INSERT INTO notifications (user_id, titre, message, type_notification) 
                VALUES (:uid, 'Dossier Rejeté', 'Vos documents n\'ont pas été validés (photos floues ou non conformes). Veuillez soumettre à nouveau vos pièces.', 'annulation')
            ");
            $stmtNotif->execute([':uid' => $driverId]);

            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Les documents ont été rejetés. Une notification a été envoyée au conducteur.'];
        }

        // 3. SUSPENDRE / RÉVOQUER LA CERTIFICATION
        elseif ($action === 'suspendre') {
            $stmt = $db->prepare("UPDATE drivers SET is_verified = 0 WHERE user_id = :id");
            $stmt->execute([':id' => $driverId]);

            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'La certification du conducteur a été révoquée.'];
        }

        // 4. SUPPRIMER DÉFINITIVEMENT LE COMPTE (Pour nettoyer les faux comptes)
        elseif ($action === 'supprimer') {
            $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
            $stmt->execute([':id' => $driverId]);

            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Le compte utilisateur et son profil conducteur ont été définitivement supprimés.'];
        }
    }
    header('Location: verify-drivers.php');
    exit;
}

// Récupération des conducteurs : les dossiers avec documents en attente en premier !
$stmt = $db->prepare("
    SELECT d.user_id, d.permis_numero, d.permis_photo, d.carte_grise_photo, d.is_verified,
           u.nom, u.prenom, u.email, u.telephone, u.created_at
    FROM drivers d
    JOIN users u ON d.user_id = u.id
    ORDER BY 
        (d.is_verified = 0 AND d.permis_photo IS NOT NULL) DESC,
        d.is_verified ASC, 
        u.created_at DESC
");
$stmt->execute();
$drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);

include_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4 mb-5" style="max-width: 960px;">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <span class="badge bg-success-subtle text-success rounded-pill px-3 py-1 mb-2 fw-bold">
                <i class="bi bi-shield-check me-1"></i> Modération Administrative
            </span>
            <h2 class="fw-bolder mb-1">Vérification des Conducteurs</h2>
            <p class="text-secondary small mb-0">Contrôlez les justificatifs avant d'accorder le badge certifié.</p>
        </div>
        <span class="badge bg-light text-dark border rounded-pill px-3 py-2 fw-bold">
            Total dossiers : <?= count($drivers) ?>
        </span>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> py-2 px-3 rounded-4 small mb-4 d-flex align-items-center gap-2">
            <i class="bi bi-info-circle-fill"></i>
            <div><?= htmlspecialchars($flash['message']) ?></div>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php if (!empty($drivers)): ?>
            <?php foreach ($drivers as $d): ?>
              <?php
                $hasPermit = !empty($d['permis_photo']);
                $hasCard   = !empty($d['carte_grise_photo']);
                
                // VRAIE VÉRIFICATION PHYSIQUE DU FICHIER SUR LE DISQUE
                $permisFileName = $d['permis_photo'] ? basename($d['permis_photo']) : '';
                $carteFileName  = $d['carte_grise_photo'] ? basename($d['carte_grise_photo']) : '';
                
                $permisServerPath = __DIR__ . '/../../uploads/documents/' . $permisFileName;
                $carteServerPath  = __DIR__ . '/../../uploads/documents/' . $carteFileName;

                $permisPath = ($hasPermit && file_exists($permisServerPath)) ? '/Web_App_Covoiturage/uploads/documents/' . $permisFileName : null;
                $cartePath  = ($hasCard && file_exists($carteServerPath)) ? '/Web_App_Covoiturage/uploads/documents/' . $carteFileName : null;
                
                // Si le fichier existe physiquement, on met $hasPermit à true
                $isDocsComplete = ($permisPath !== null && $cartePath !== null);
                ?>
                <div class="col-12">
                    <div class="app-card p-4 border <?= $d['is_verified'] ? 'border-success' : ($isDocsComplete ? 'border-warning' : 'border-light') ?>">
                        
                        <!-- LIGNE 1 : INFOS DU CONDUCTEUR -->
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 pb-3 border-bottom">
                            <div>
                                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    <?= htmlspecialchars($d['prenom'] . ' ' . $d['nom']) ?>
                                    <?php if ($d['is_verified']): ?>
                                        <i class="bi bi-patch-check-fill text-success fs-5" title="Conducteur Certifié"></i>
                                    <?php endif; ?>
                                </h5>
                                <div class="d-flex gap-3 text-secondary small flex-wrap">
                                    <span><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($d['email']) ?></span>
                                    <span><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($d['telephone'] ?: 'Non renseigné') ?></span>
                                    <span><i class="bi bi-credit-card-2-front me-1"></i>Permis N° : <strong><?= htmlspecialchars($d['permis_numero'] ?: 'Non renseigné') ?></strong></span>
                                </div>
                            </div>
                            <div>
                                <?php if ($d['is_verified']): ?>
                                    <span class="badge bg-success text-white rounded-pill px-3 py-2 fw-bold">
                                        <i class="bi bi-check-circle me-1"></i> Certifié
                                    </span>
                                <?php elseif ($isDocsComplete): ?>
                                    <span class="badge bg-warning text-dark rounded-pill px-3 py-2 fw-bold animate-pulse">
                                        <i class="bi bi-clock-history me-1"></i> En attente d'examen
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border rounded-pill px-3 py-2 fw-bold">
                                        <i class="bi bi-dash-circle me-1"></i> Dossier incomplet
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- LIGNE 2 : APERÇU DES 2 JUSTIFICATIFS -->
                        <div class="row g-3 mb-4">
                            <!-- Permis -->
                            <div class="col-md-6">
                                <div class="p-3 rounded-4 bg-light border text-center h-100">
                                    <label class="form-label small fw-bold text-muted text-uppercase d-block mb-2">Permis de conduire</label>
                                    <?php if ($permisPath): ?>
                                        <a href="<?= $permisPath ?>" target="_blank" class="d-block position-relative">
                                            <img src="<?= $permisPath ?>" class="rounded-3 shadow-sm border" style="max-height: 150px; max-width: 100%; object-fit: contain;" alt="Permis">
                                            <span class="badge bg-dark text-white position-absolute bottom-0 end-0 m-2 small"><i class="bi bi-arrows-fullscreen me-1"></i>Agrandir</span>
                                        </a>
                                    <?php else: ?>
                                        <div class="py-4 text-muted small"><i class="bi bi-file-earmark-x fs-3 d-block mb-1"></i>Aucun document envoyé</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Carte grise -->
                            <div class="col-md-6">
                                <div class="p-3 rounded-4 bg-light border text-center h-100">
                                    <label class="form-label small fw-bold text-muted text-uppercase d-block mb-2">Carte grise</label>
                                    <?php if ($cartePath): ?>
                                        <a href="<?= $cartePath ?>" target="_blank" class="d-block position-relative">
                                            <img src="<?= $cartePath ?>" class="rounded-3 shadow-sm border" style="max-height: 150px; max-width: 100%; object-fit: contain;" alt="Carte Grise">
                                            <span class="badge bg-dark text-white position-absolute bottom-0 end-0 m-2 small"><i class="bi bi-arrows-fullscreen me-1"></i>Agrandir</span>
                                        </a>
                                    <?php else: ?>
                                        <div class="py-4 text-muted small"><i class="bi bi-file-earmark-x fs-3 d-block mb-1"></i>Aucun document envoyé</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- LIGNE 3 : BOUTONS D'ACTION AVEC VRAIE LOGIQUE MÉTIER -->
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <!-- Bouton pour supprimer le compte en cas de spam/test -->
                            <form method="POST" action="" onsubmit="return confirm('Voulez-vous vraiment supprimer définitivement ce compte ?');">
                                <input type="hidden" name="driver_id" value="<?= $d['user_id'] ?>">
                                <input type="hidden" name="action" value="supprimer">
                                <button type="submit" class="btn btn-link text-danger text-decoration-none small p-0">
                                    <i class="bi bi-trash3 me-1"></i> Supprimer ce compte
                                </button>
                            </form>

                            <div class="d-flex gap-2">
                                <!-- Rejeter le dossier si des pièces existent -->
                                <?php if ($hasPermit || $hasCard): ?>
                                    <form method="POST" action="">
                                        <input type="hidden" name="driver_id" value="<?= $d['user_id'] ?>">
                                        <input type="hidden" name="action" value="rejeter">
                                        <button type="submit" class="btn btn-outline-danger rounded-pill px-3 btn-sm fw-bold">
                                            <i class="bi bi-x-circle me-1"></i> Rejeter les pièces
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <!-- Bouton Valider : Uniquement si les pièces sont présentes ! -->
                                <?php if (!$d['is_verified']): ?>
                                    <form method="POST" action="">
                                        <input type="hidden" name="driver_id" value="<?= $d['user_id'] ?>">
                                        <input type="hidden" name="action" value="valider">
                                        <button type="submit" class="btn btn-indrive-lime rounded-pill px-4 btn-sm fw-bold" <?= !$isDocsComplete ? 'disabled title="Impossible de valider sans permis et carte grise"' : '' ?>>
                                            <i class="bi bi-check-circle-fill me-1"></i> Valider et Certifier
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <!-- Si déjà certifié : Bouton pour suspendre -->
                                    <form method="POST" action="">
                                        <input type="hidden" name="driver_id" value="<?= $d['user_id'] ?>">
                                        <input type="hidden" name="action" value="suspendre">
                                        <button type="submit" class="btn btn-outline-warning rounded-pill px-3 btn-sm fw-bold">
                                            <i class="bi bi-pause-circle me-1"></i> Révoquer certification
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>