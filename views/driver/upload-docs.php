<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

// Sécurité : Réservé aux conducteurs
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'driver') {
    header('Location: /Web_App_Covoiturage/views/auth/login.php');
    exit;
}

$driverId = (int) $_SESSION['user_id'];
$db = Database::getInstance();

$projectRoot = dirname(__DIR__, 2);
$uploadDirectory = $projectRoot . '/uploads/documents';
$maxFileSize = 5 * 1024 * 1024; // 5 Mo

$error = '';
$success = $_SESSION['driver_docs_success'] ?? '';
unset($_SESSION['driver_docs_success']);

// Fonctions de validation
function validateDriverDoc(string $field, string $label, int $maxSize): array {
    $file = $_FILES[$field] ?? null;
    if (!$file || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException("Veuillez sélectionner le fichier : $label.");
    }
    if ($file['size'] > $maxSize) {
        throw new InvalidArgumentException("Le fichier $label dépasse 5 Mo.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

    if (!isset($allowed[$mime])) {
        throw new InvalidArgumentException("Format non supporté pour $label (seuls JPG, PNG et PDF sont acceptés).");
    }

    return ['tmp_name' => $file['tmp_name'], 'ext' => $allowed[$mime]];
}

// Fonction de sauvegarde propre (enregistre SEULEMENT le nom du fichier)
function saveDocFile(array $doc, string $dir, int $driverId, string $prefix): string {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    // Nom unique : permis_2_1712345.jpg
    $filename = $prefix . '_' . $driverId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $doc['ext'];
    $destination = $dir . '/' . $filename;

    if (!move_uploaded_file($doc['tmp_name'], $destination)) {
        throw new RuntimeException("Impossible d'enregistrer le fichier $prefix.");
    }
    return $filename; // On ne renvoie QUE le nom pour la BDD !
}

// TRAITEMENT DU FORMULAIRE POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $permitDoc = validateDriverDoc('permis', 'Permis de conduire', $maxFileSize);
        $cardDoc   = validateDriverDoc('carte_grise', 'Carte grise', $maxFileSize);

        $savedPermit = saveDocFile($permitDoc, $uploadDirectory, $driverId, 'permis');
        $savedCard   = saveDocFile($cardDoc, $uploadDirectory, $driverId, 'carte_grise');

        // Mise à jour MySQL propre
        $stmt = $db->prepare("
            UPDATE drivers 
            SET permis_photo = :permis, carte_grise_photo = :carte, is_verified = 0 
            WHERE user_id = :uid
        ");
        $stmt->execute([
            ':permis' => $savedPermit,
            ':carte'  => $savedCard,
            ':uid'    => $driverId
        ]);

        $_SESSION['driver_docs_success'] = 'Vos documents ont été envoyés avec succès. Ils sont en attente de validation administrative.';
        header('Location: upload-docs.php');
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Récupération des informations actuelles
$stmt = $db->prepare("SELECT permis_numero, permis_photo, carte_grise_photo, is_verified FROM drivers WHERE user_id = :uid");
$stmt->execute([':uid' => $driverId]);
$driver = $stmt->fetch(PDO::FETCH_ASSOC);

$hasPermit = !empty($driver['permis_photo']);
$hasCard   = !empty($driver['carte_grise_photo']);
$isVerified = (int) ($driver['is_verified'] ?? 0) === 1;

include_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4 mb-5" style="max-width: 800px;">
    
    <!-- En-tête -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3 py-1 mb-2 fw-bold">
                <i class="bi bi-shield-check me-1"></i> Espace Conducteur
            </span>
            <h2 class="fw-bolder mb-1">Mes documents officiels</h2>
            <p class="text-secondary small mb-0">Déposez votre permis de conduire et votre carte grise pour certifier votre compte.</p>
        </div>
        <a href="/Web_App_Covoiturage/views/driver/vehicles.php" class="btn btn-outline-dark rounded-pill btn-sm px-3 fw-bold">
            <i class="bi bi-car-front me-1"></i> Mes véhicules
        </a>
    </div>

    <!-- Messages Flash -->
    <?php if ($success): ?>
        <div class="alert alert-success py-2 px-3 rounded-4 small mb-4 d-flex align-items-center gap-2">
            <i class="bi bi-check-circle-fill"></i>
            <div><?= htmlspecialchars($success) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger py-2 px-3 rounded-4 small mb-4 d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-circle-fill"></i>
            <div><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <!-- CARTE STATUT DU DOSSIER -->
    <div class="app-card p-4 mb-4 border">
        <h5 class="fw-bold text-dark mb-3">Statut de votre dossier</h5>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="p-3 rounded-4 bg-light text-center border">
                    <small class="text-muted d-block mb-1">Permis de conduire</small>
                    <strong class="<?= $hasPermit ? 'text-success' : 'text-danger' ?>">
                        <i class="bi bi-<?= $hasPermit ? 'check-circle-fill' : 'x-circle-fill' ?> me-1"></i>
                        <?= $hasPermit ? 'Document reçu' : 'Non envoyé' ?>
                    </strong>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-4 bg-light text-center border">
                    <small class="text-muted d-block mb-1">Carte grise</small>
                    <strong class="<?= $hasCard ? 'text-success' : 'text-danger' ?>">
                        <i class="bi bi-<?= $hasCard ? 'check-circle-fill' : 'x-circle-fill' ?> me-1"></i>
                        <?= $hasCard ? 'Document reçu' : 'Non envoyée' ?>
                    </strong>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-4 bg-light text-center border">
                    <small class="text-muted d-block mb-1">Validation Admin</small>
                    <?php if ($isVerified): ?>
                        <strong class="text-success"><i class="bi bi-patch-check-fill me-1"></i>Certifié</strong>
                    <?php elseif ($hasPermit && $hasCard): ?>
                        <strong class="text-warning"><i class="bi bi-clock-history me-1"></i>En attente</strong>
                    <?php else: ?>
                        <strong class="text-muted">Incomplet</strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- FORMULAIRE HAUT DE GAMME -->
    <div class="app-card p-4 p-md-5 border shadow-sm">
        <h5 class="fw-bold text-dark mb-2">Téléverser vos justificatifs</h5>
        <p class="text-secondary small mb-4">Formats acceptés : JPG, PNG ou PDF (taille max 5 Mo par fichier).</p>

        <form action="upload-docs.php" method="POST" enctype="multipart/form-data">
            
            <div class="mb-4">
                <label class="form-label small fw-bold text-muted text-uppercase">1. Permis de conduire (Recto / Verso)</label>
                <input type="file" name="permis" class="form-control app-input" accept=".jpg,.jpeg,.png,.pdf" required>
            </div>

            <div class="mb-4">
                <label class="form-label small fw-bold text-muted text-uppercase">2. Carte grise du véhicule</label>
                <input type="file" name="carte_grise" class="form-control app-input" accept=".jpg,.jpeg,.png,.pdf" required>
            </div>

            <button type="submit" class="btn btn-indrive-lime w-100 py-3 fw-bold">
                <i class="bi bi-cloud-arrow-up-fill me-2"></i> Envoyer mes documents
            </button>
        </form>

        <p class="text-muted small mt-4 mb-0 text-center">
            <i class="bi bi-lock-fill me-1"></i> Vos pièces d'identité sont stockées de façon sécurisée et accessibles uniquement par l'administrateur.
        </p>
    </div>

</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>