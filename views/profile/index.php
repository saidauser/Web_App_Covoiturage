<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/Database.php';

// Vérification de connexion
if (empty($_SESSION['user_id'])) {
    header('Location: /Web_App_Covoiturage/views/auth/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$db     = Database::getInstance();

$flashMessage = null;
$flashType    = 'info';

// ============================================================================
// 1. TRAITEMENT : MODIFICATION DES INFOS PERSONNELLES, EMAIL, BIO & PHOTO
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $prenom    = trim((string) ($_POST['prenom'] ?? ''));
    $nom       = trim((string) ($_POST['nom'] ?? ''));
    $email     = trim((string) ($_POST['email'] ?? ''));
    $telephone = trim((string) ($_POST['telephone'] ?? ''));
    $bio       = trim((string) ($_POST['bio'] ?? ''));

    if ($prenom === '' || $nom === '' || $email === '') {
        $flashMessage = 'Le prénom, le nom et l\'adresse e-mail sont obligatoires.';
        $flashType    = 'warning';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flashMessage = 'Format d\'adresse e-mail invalide.';
        $flashType    = 'warning';
    } else {
        // Vérifier si le nouvel email est déjà utilisé par quelqu'un d'autre
        $stmtCheck = $db->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
        $stmtCheck->execute([':email' => $email, ':id' => $userId]);
        
        if ($stmtCheck->fetch()) {
            $flashMessage = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
            $flashType    = 'warning';
        } else {
            // Récupérer la photo actuelle
            $stmtPhoto = $db->prepare("SELECT photo FROM users WHERE id = :id");
            $stmtPhoto->execute([':id' => $userId]);
            $photoName = $stmtPhoto->fetchColumn() ?: null;

            // Gestion de l'upload de photo
            if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
                $fileExt = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));

                if (in_array($fileExt, $allowedExts)) {
                    $newPhotoName = 'avatar_' . $userId . '_' . time() . '.' . $fileExt;
                    $targetDir = __DIR__ . '/../../uploads/avatars/';

                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0777, true);
                    }

                    if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetDir . $newPhotoName)) {
                        $photoName = $newPhotoName;
                        $_SESSION['photo'] = $photoName;
                    }
                } else {
                    $flashMessage = 'Format d\'image non valide (seuls JPG, PNG, WebP sont acceptés).';
                    $flashType    = 'warning';
                }
            }

            // Mise à jour SQL dans la table users
            if ($flashType !== 'warning') {
                $updateStmt = $db->prepare("
                    UPDATE users
                    SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone, bio = :bio, photo = :photo
                    WHERE id = :id
                ");
                $updateStmt->execute([
                    ':prenom'    => $prenom,
                    ':nom'       => $nom,
                    ':email'     => $email,
                    ':telephone' => $telephone !== '' ? $telephone : null,
                    ':bio'       => $bio !== '' ? $bio : null,
                    ':photo'     => $photoName,
                    ':id'        => $userId,
                ]);

                // Synchronisation session
                $_SESSION['prenom']    = $prenom;
                $_SESSION['nom']       = $nom;
                $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
                $_SESSION['email']     = $email;

                $flashMessage = 'Vos informations ont été mises à jour avec succès.';
                $flashType    = 'success';
            }
        }
    }
}

// ============================================================================
// 2. TRAITEMENT : MODIFICATION DU MOT DE PASSE (SÉCURITÉ)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword     = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $flashMessage = 'Veuillez renseigner tous les champs du mot de passe.';
        $flashType    = 'warning';
    } elseif ($newPassword !== $confirmPassword) {
        $flashMessage = 'Le nouveau mot de passe et sa confirmation ne correspondent pas.';
        $flashType    = 'warning';
    } elseif (strlen($newPassword) < 6) {
        $flashMessage = 'Le nouveau mot de passe doit comporter au moins 6 caractères.';
        $flashType    = 'warning';
    } else {
        // Vérifier l'ancien mot de passe en base
        $stmtPwd = $db->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
        $stmtPwd->execute([':id' => $userId]);
        $storedHash = $stmtPwd->fetchColumn();

        if ($storedHash && password_verify($currentPassword, $storedHash)) {
            // Hachage et mise à jour
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            $updatePwdStmt = $db->prepare("UPDATE users SET password = :pwd WHERE id = :id");
            $updatePwdStmt->execute([':pwd' => $newHash, ':id' => $userId]);

            $flashMessage = 'Votre mot de passe a été modifié avec succès.';
            $flashType    = 'success';
        } else {
            $flashMessage = 'Le mot de passe actuel est incorrect.';
            $flashType    = 'danger';
        }
    }
}

// ============================================================================
// 3. CHARGEMENT DES DONNÉES FRAÎCHES
// ============================================================================
$userStmt = $db->prepare("SELECT id, nom, prenom, email, telephone, photo, bio, role FROM users WHERE id = :id LIMIT 1");
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

// Statistiques passager et avis conducteur
$co2Saved = 0.0;
$nbTrajets = 0;
$driverRating = 0.0;
$driverReviewCount = 0;
$driverReviews = [];
if (($user['role'] ?? '') === 'passenger') {
    $stmtPass = $db->prepare("SELECT co2_economise_total, nb_trajets_reserves FROM passengers WHERE user_id = :id");
    $stmtPass->execute([':id' => $userId]);
    $pData = $stmtPass->fetch();
    $co2Saved  = (float) ($pData['co2_economise_total'] ?? 0.0);
    $nbTrajets = (int) ($pData['nb_trajets_reserves'] ?? 0);
} elseif (($user['role'] ?? '') === 'driver') {
    require_once __DIR__ . '/../../models/Review.php';
    $stmtDriver = $db->prepare("
        SELECT note_moyenne,
               (SELECT COUNT(*) FROM reviews WHERE reviewed_id = :reviewed_id) AS review_count
        FROM drivers
        WHERE user_id = :id
        LIMIT 1
    ");
    $stmtDriver->execute([
        ':reviewed_id' => $userId,
        ':id' => $userId,
    ]);
    $driverSummary = $stmtDriver->fetch(PDO::FETCH_ASSOC) ?: [];
    $driverRating = (float) ($driverSummary['note_moyenne'] ?? 0.0);
    $driverReviewCount = (int) ($driverSummary['review_count'] ?? 0);
    $driverReviews = (new Review($db))->getForDriver($userId, 10);
}

// Photo réelle ou défaut
$avatarUrl = !empty($user['photo']) && file_exists(__DIR__ . '/../../uploads/avatars/' . $user['photo'])
    ? '/Web_App_Covoiturage/uploads/avatars/' . rawurlencode($user['photo'])
    : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=150&q=80';

include_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4 mb-5" style="max-width: 960px;">
    
    <!-- En-tête -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <span class="badge bg-success-subtle text-success rounded-pill px-3 py-1 mb-2 fw-bold">
                <i class="bi bi-person-circle me-1"></i> Espace Personnel
            </span>
            <h2 class="fw-bolder mb-1">Mon Profil</h2>
            <p class="text-secondary small mb-0">Consultez et mettez à jour vos informations et votre sécurité</p>
        </div>
        <a href="/Web_App_Covoiturage/views/passenger/search.php" class="btn btn-outline-dark rounded-pill btn-sm px-3 fw-bold">
            <i class="bi bi-search me-1"></i> Trouver un trajet
        </a>
    </div>

    <!-- Message Flash (Succès / Alerte) -->
    <?php if ($flashMessage): ?>
        <div class="alert alert-<?= $flashType === 'success' ? 'success' : ($flashType === 'danger' ? 'danger' : 'warning') ?> py-2 px-3 rounded-4 small mb-4 d-flex align-items-center gap-2">
            <i class="bi bi-<?= $flashType === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?>"></i>
            <div><?= htmlspecialchars($flashMessage) ?></div>
        </div>
    <?php endif; ?>

    <div class="row g-4 align-items-start">
        
        <!-- COLONNE GAUCHE : APERÇU UTILISATEUR ET INDICATEURS DU RÔLE -->
        <div class="col-lg-4">
            <div class="app-card text-center p-4">
                <div class="position-relative d-inline-block mb-3">
                    <img src="<?= htmlspecialchars($avatarUrl) ?>" 
                         class="rounded-circle border border-3 border-success shadow-sm" 
                         style="width: 110px; height: 110px; object-fit: cover;" alt="Avatar">
                </div>

                <h5 class="fw-bold mb-1"><?= htmlspecialchars(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')) ?></h5>
                <p class="text-secondary small mb-2"><?= htmlspecialchars($user['email'] ?? '') ?></p>
                
                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-1 mb-4 text-capitalize fw-bold">
                    <?= htmlspecialchars($user['role'] ?? 'Utilisateur') ?>
                </span>

                <?php if (($user['role'] ?? '') === 'passenger'): ?>
                    <div class="d-flex justify-content-between border-top pt-3 small text-muted">
                        <span>Trajets réservés</span>
                        <strong class="text-dark"><?= $nbTrajets ?></strong>
                    </div>
                    <div class="d-flex justify-content-between pt-2 small text-muted">
                        <span>CO₂ économisé</span>
                        <strong class="text-success fw-bold">+<?= number_format($co2Saved, 1, ',', ' ') ?> kg</strong>
                    </div>
                <?php elseif (($user['role'] ?? '') === 'driver'): ?>
                    <div class="border-top pt-3">
                        <div class="d-flex justify-content-between small text-muted">
                            <span>Note moyenne</span>
                            <strong class="text-success">
                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                                <?= $driverReviewCount > 0 ? number_format($driverRating, 1, ',', '') . ' / 5' : 'Pas encore noté' ?>
                            </strong>
                        </div>
                        <div class="d-flex justify-content-between pt-2 small text-muted">
                            <span>Avis des passagers</span>
                            <strong class="text-dark"><?= $driverReviewCount ?></strong>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- COLONNE DROITE : LES 2 FORMULAIRES BIEN EMBÔTÉS -->
        <div class="col-lg-8">
            
            <!-- BLOC 1 : INFOS DU COMPTE & PHOTO -->
            <div class="app-card p-4 mb-4">
                <h5 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark">
                    <i class="bi bi-person-lines-fill text-success"></i> Informations personnelles
                </h5>

                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="update_profile" value="1">

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Prénom *</label>
                            <input type="text" name="prenom" class="form-control app-input" 
                                   value="<?= htmlspecialchars($user['prenom'] ?? '') ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Nom *</label>
                            <input type="text" name="nom" class="form-control app-input" 
                                   value="<?= htmlspecialchars($user['nom'] ?? '') ?>" required>
                        </div>
                    </div>

                    <!-- E-mail modifiable -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Adresse e-mail *</label>
                        <input type="email" name="email" class="form-control app-input" 
                               value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Téléphone</label>
                        <input type="tel" name="telephone" class="form-control app-input" 
                               value="<?= htmlspecialchars($user['telephone'] ?? '') ?>" placeholder="0612345678">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Changer la photo de profil (JPG, PNG, WebP)</label>
                        <input type="file" name="photo" class="form-control app-input" accept="image/png, image/jpeg, image/webp">
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold text-muted text-uppercase">Présentation / Bio</label>
                        <textarea name="bio" class="form-control" rows="2" style="border-radius: 12px;" 
                                  placeholder="Présentez-vous brièvement..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-indrive-lime w-100 py-3 fw-bold">
                        Enregistrer les informations
                    </button>
                </form>
            </div>

            <!-- BLOC 2 : SÉCURITÉ DU MOT DE PASSE -->
            <div class="app-card p-4">
                <h5 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark">
                    <i class="bi bi-shield-lock-fill text-success"></i> Sécurité du mot de passe
                </h5>

                <form method="POST" action="">
                    <input type="hidden" name="update_password" value="1">

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-uppercase">Mot de passe actuel *</label>
                        <input type="password" name="current_password" class="form-control app-input" placeholder="••••••••" required>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Nouveau mot de passe *</label>
                            <input type="password" name="new_password" class="form-control app-input" placeholder="Min. 6 caractères" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-muted text-uppercase">Confirmer le mot de passe *</label>
                            <input type="password" name="confirm_password" class="form-control app-input" placeholder="Confirmer" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-outline-dark rounded-pill py-2 px-4 fw-bold">
                        <i class="bi bi-key me-1"></i> Mettre à jour le mot de passe
                    </button>
                </form>
            </div>

            <?php if (($user['role'] ?? '') === 'driver'): ?>
                <section class="app-card p-4 mt-4" aria-labelledby="driver-reviews-title">
                    <h5 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark" id="driver-reviews-title">
                        <i class="bi bi-chat-square-text-fill text-success" aria-hidden="true"></i>
                        Avis et notes des passagers
                    </h5>

                    <?php if (empty($driverReviews)): ?>
                        <p class="text-secondary mb-0">Vous n’avez pas encore reçu d’avis après un trajet terminé.</p>
                    <?php else: ?>
                        <p class="text-secondary small mb-3">
                            <?= $driverReviewCount ?> avis au total · note moyenne
                            <strong class="text-success"><?= number_format($driverRating, 1, ',', '') ?>/5</strong>
                            · affichage des <?= count($driverReviews) ?> plus récents
                        </p>

                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($driverReviews as $review): ?>
                                <?php
                                $reviewDate = strtotime((string) $review['created_at']);
                                $reviewerName = trim((string) ($review['prenom'] ?? '') . ' ' . (string) ($review['nom'] ?? ''));
                                $reviewerName = $reviewerName !== '' ? $reviewerName : 'Passager';
                                ?>
                                <article class="border rounded-3 p-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                        <div>
                                            <strong><?= htmlspecialchars($reviewerName, ENT_QUOTES, 'UTF-8') ?></strong>
                                            <div class="small text-secondary">
                                                <?= htmlspecialchars($review['ville_depart'] . ' → ' . $review['ville_arrivee'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <span class="text-warning fw-bold">
                                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                                                <?= number_format((float) $review['note_globale'], 1, ',', '') ?>/5
                                            </span>
                                            <?php if ($reviewDate): ?>
                                                <time class="d-block small text-secondary" datetime="<?= htmlspecialchars((string) $review['created_at'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= date('d/m/Y', $reviewDate) ?>
                                                </time>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-3 small text-secondary mt-2">
                                        <span>Ponctualité : <?= number_format((float) $review['note_ponctualite'], 1, ',', '') ?>/5</span>
                                        <span>Courtoisie : <?= number_format((float) $review['note_courtoisie'], 1, ',', '') ?>/5</span>
                                        <?php if ($review['note_conduite'] !== null): ?>
                                            <span>Conduite : <?= number_format((float) $review['note_conduite'], 1, ',', '') ?>/5</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($review['commentaire'])): ?>
                                        <p class="mb-0 mt-2"><?= nl2br(htmlspecialchars($review['commentaire'], ENT_QUOTES, 'UTF-8')) ?></p>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

        </div>

    </div>

</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>