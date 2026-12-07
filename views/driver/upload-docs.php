<?php

require_once __DIR__ . '/../../config/Database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
 * Vérification du conducteur connecté.
 */
$sessionUserId = $_SESSION['user_id'] ?? null;
$sessionRole = $_SESSION['role'] ?? null;

$driverId = false;

if (is_string($sessionUserId) || is_int($sessionUserId)) {
    $driverId = filter_var(
        $sessionUserId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
}

if ($driverId === false) {
    http_response_code(401);
    exit('Vous devez vous connecter pour accéder à cette page.');
}

if ($sessionRole !== 'driver') {
    http_response_code(403);
    exit('Cette page est réservée aux conducteurs.');
}

/*
 * Jeton de protection des formulaires.
 */
if (
    !isset($_SESSION['driver_docs_csrf']) ||
    !is_string($_SESSION['driver_docs_csrf'])
) {
    $_SESSION['driver_docs_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['driver_docs_csrf'];

$error = '';
$success = $_SESSION['driver_docs_success'] ?? '';

unset($_SESSION['driver_docs_success']);

$pdo = null;
$driver = null;

$projectRoot = dirname(__DIR__, 2);
$uploadDirectory = $projectRoot . '/uploads/documents';

$maxFileSize = 5 * 1024 * 1024;

/*
 * Échapper les textes lors de leur affichage dans le HTML.
 */
function escapeDocumentHtml(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
 * Vérifier un fichier reçu.
 *
 * Le type MIME est détecté côté serveur :
 * on ne se fie pas au nom ni au type fourni par le navigateur.
 */
function validateDriverDocument(
    string $field,
    string $label,
    int $maxSize
): array {
    $file = $_FILES[$field] ?? null;

    if (
        !is_array($file) ||
        !isset($file['error'], $file['tmp_name']) ||
        !is_int($file['error']) ||
        !is_string($file['tmp_name'])
    ) {
        throw new InvalidArgumentException(
            'Le fichier « ' . $label . ' » est manquant ou invalide.'
        );
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $message = match ($file['error']) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE =>
                'Le fichier « ' . $label . ' » est trop volumineux.',

            UPLOAD_ERR_PARTIAL =>
                'Le transfert de « ' . $label . ' » est incomplet.',

            UPLOAD_ERR_NO_FILE =>
                'Sélectionnez le fichier « ' . $label . ' ».',

            default =>
                'Impossible de recevoir le fichier « ' . $label . ' ».'
        };

        throw new InvalidArgumentException($message);
    }

    $temporaryPath = $file['tmp_name'];

    if (!is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException(
            'Le fichier reçu est invalide.'
        );
    }

    $actualSize = filesize($temporaryPath);

    if (
        $actualSize === false ||
        $actualSize <= 0 ||
        $actualSize > $maxSize
    ) {
        throw new InvalidArgumentException(
            'Le fichier « ' . $label . ' » doit faire entre 1 octet et 5 Mo.'
        );
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($temporaryPath);

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf'
    ];

    if (
        !is_string($mimeType) ||
        !isset($allowedTypes[$mimeType])
    ) {
        throw new InvalidArgumentException(
            'Pour « ' . $label . ' », utilisez un fichier JPG, PNG ou PDF.'
        );
    }

    if ($mimeType === 'image/jpeg' || $mimeType === 'image/png') {
        $imageInfo = @getimagesize($temporaryPath);

        if (
            $imageInfo === false ||
            ($imageInfo['mime'] ?? '') !== $mimeType
        ) {
            throw new InvalidArgumentException(
                'L’image « ' . $label . ' » est invalide.'
            );
        }
    }

    return [
        'temporary_path' => $temporaryPath,
        'extension' => $allowedTypes[$mimeType]
    ];
}

/*
 * Déplacer un fichier validé vers le dossier protégé.
 */
function saveDriverDocument(
    array $document,
    string $directory,
    int $driverId,
    string $prefix
): array {
    // Le nom d'origine n'est jamais utilisé pour le stockage.
    $filename = $prefix
        . '_'
        . $driverId
        . '_'
        . bin2hex(random_bytes(16))
        . '.'
        . $document['extension'];

    $absolutePath = $directory . '/' . $filename;
    $relativePath = 'uploads/documents/' . $filename;

    if (
        !move_uploaded_file(
            $document['temporary_path'],
            $absolutePath
        )
    ) {
        throw new RuntimeException(
            'Impossible de sauvegarder le document.'
        );
    }

    return [
        'absolute_path' => $absolutePath,
        'relative_path' => $relativePath
    ];
}

try {
    $pdo = Database::getInstance();

    /*
     * Vérifier que le profil conducteur existe dans la base.
     */
    $statement = $pdo->prepare(
        'SELECT user_id, permis_photo, carte_grise_photo, is_verified
         FROM drivers
         WHERE user_id = :user_id'
    );

    $statement->execute([
        'user_id' => $driverId
    ]);

    $driver = $statement->fetch(PDO::FETCH_ASSOC);

    if ($driver === false) {
        http_response_code(403);
        exit('Votre profil conducteur est introuvable.');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $newFiles = [];

        try {
            /*
             * PHP peut vider POST et FILES si post_max_size est dépassé.
             */
            if (empty($_POST) && empty($_FILES)) {
                throw new InvalidArgumentException(
                    'Aucun fichier reçu. La taille totale dépasse peut-être '
                    . 'la limite autorisée par PHP.'
                );
            }

            $submittedToken = $_POST['csrf_token'] ?? '';

            if (
                !is_string($submittedToken) ||
                !hash_equals($csrfToken, $submittedToken)
            ) {
                http_response_code(403);

                throw new InvalidArgumentException(
                    'Le formulaire a expiré. Rechargez la page et réessayez.'
                );
            }

            /*
             * Valider les deux documents avant de les enregistrer.
             */
            $permit = validateDriverDocument(
                'permis',
                'Permis de conduire',
                $maxFileSize
            );

            $registration = validateDriverDocument(
                'carte_grise',
                'Carte grise',
                $maxFileSize
            );

            /*
             * Le dossier doit être préparé et protégé avant les envois.
             */
            if (
                !is_dir($uploadDirectory) ||
                !is_writable($uploadDirectory)
            ) {
                throw new RuntimeException(
                    'Le dossier des documents est absent ou non accessible.'
                );
            }

            /*
             * Vérifier la présence de la règle Apache attendue.
             * L'application ne remplace pas la configuration du serveur.
             */
            $protectionFile = $uploadDirectory . '/.htaccess';

            $protection = is_file($protectionFile)
                ? file_get_contents($protectionFile)
                : false;

            if (
                $protection === false ||
                !preg_match(
                    '/^\s*Require\s+all\s+denied\s*$/mi',
                    $protection
                )
            ) {
                throw new RuntimeException(
                    'La protection du dossier des documents est absente.'
                );
            }

            /*
             * Sauvegarder les fichiers avec des noms aléatoires.
             */
            $savedPermit = saveDriverDocument(
                $permit,
                $uploadDirectory,
                $driverId,
                'permis'
            );

            $newFiles[] = $savedPermit['absolute_path'];

            $savedRegistration = saveDriverDocument(
                $registration,
                $uploadDirectory,
                $driverId,
                'carte_grise'
            );

            $newFiles[] = $savedRegistration['absolute_path'];

            /*
             * Mettre à jour les deux chemins dans une transaction.
             */
            $pdo->beginTransaction();

            $lock = $pdo->prepare(
                'SELECT user_id
                 FROM drivers
                 WHERE user_id = :user_id
                 FOR UPDATE'
            );

            $lock->execute([
                'user_id' => $driverId
            ]);

            if ($lock->fetchColumn() === false) {
                throw new RuntimeException(
                    'Le profil conducteur n’existe plus.'
                );
            }

            $update = $pdo->prepare(
                'UPDATE drivers
                 SET permis_photo = :permis_photo,
                     carte_grise_photo = :carte_grise_photo,
                     is_verified = 0
                 WHERE user_id = :user_id'
            );

            $update->execute([
                'permis_photo' => $savedPermit['relative_path'],
                'carte_grise_photo' => $savedRegistration['relative_path'],
                'user_id' => $driverId
            ]);

            $pdo->commit();

            $_SESSION['driver_docs_success'] =
                'Vos documents ont été envoyés. '
                . 'Ils sont en attente de validation administrative.';

            // Éviter un deuxième envoi en actualisant la page.
            header('Location: upload-docs.php', true, 303);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Retirer uniquement les nouveaux fichiers de l'envoi échoué.
            foreach ($newFiles as $path) {
                if (is_file($path) && !@unlink($path)) {
                    error_log(
                        'Impossible de nettoyer un document après échec : '
                        . $path
                    );
                }
            }

            if ($e instanceof InvalidArgumentException) {
                $error = $e->getMessage();
            } else {
                error_log(
                    'Upload documents conducteur : ' . $e->getMessage()
                );

                http_response_code(500);

                $error =
                    'L’envoi a échoué. Vérifiez la configuration du dossier '
                    . 'et réessayez.';
            }
        }
    }
} catch (Throwable $e) {
    error_log(
        'Chargement documents conducteur : ' . $e->getMessage()
    );

    http_response_code(500);

    $error = 'Impossible de charger votre dossier conducteur.';
}

$hasPermit = is_array($driver) && !empty($driver['permis_photo']);
$hasRegistration = is_array($driver)
    && !empty($driver['carte_grise_photo']);

$isVerified = is_array($driver)
    && (int) $driver['is_verified'] === 1;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mes documents conducteur</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 32px 16px;
            background: #f4f6f3;
            color: #182018;
            font-family: Arial, sans-serif;
            line-height: 1.6;
        }

        main {
            max-width: 780px;
            margin: auto;
        }

        .card {
            padding: 28px;
            background: #fff;
            border: 1px solid #dde4d9;
            border-radius: 16px;
        }

        h1 {
            margin-top: 0;
            line-height: 1.2;
        }

        .intro {
            color: #52604e;
        }

        .status-list {
            padding: 16px 20px;
            background: #f4f6f3;
            border-radius: 10px;
            list-style: none;
        }

        .status-list li + li {
            margin-top: 8px;
        }

        .alert {
            padding: 14px 18px;
            margin-bottom: 20px;
            border-radius: 10px;
        }

        .alert-success {
            background: #e9f7e8;
            color: #235b20;
            border: 1px solid #b8dcb5;
        }

        .alert-error {
            background: #fff0f0;
            color: #8b2020;
            border: 1px solid #edbdbd;
        }

        .field {
            margin: 24px 0;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 700;
        }

        input[type="file"] {
            width: 100%;
            padding: 14px;
            background: #fafbf9;
            border: 1px solid #aebaa8;
            border-radius: 8px;
        }

        .help {
            margin: 6px 0 0;
            color: #52604e;
            font-size: 0.9rem;
        }

        button {
            padding: 13px 22px;
            border: 0;
            border-radius: 9px;
            background: #b5ef47;
            color: #182018;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        button:hover {
            background: #a3de35;
        }

        button:focus-visible,
        input:focus-visible {
            outline: 3px solid #376700;
            outline-offset: 3px;
        }

        .notice {
            margin-top: 22px;
            color: #52604e;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
<main>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success" role="status">
            <?= escapeDocumentHtml($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error" role="alert">
            <?= escapeDocumentHtml($error) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h1>Mes documents conducteur</h1>

        <p class="intro">
            Envoyez une copie lisible de votre permis de conduire
            et de votre carte grise pour faire vérifier votre dossier.
        </p>

        <?php if (is_array($driver)): ?>
            <ul class="status-list">
                <li>
                    <strong>Permis de conduire :</strong>
                    <?= $hasPermit ? 'Document reçu' : 'Non envoyé' ?>
                </li>

                <li>
                    <strong>Carte grise :</strong>
                    <?= $hasRegistration ? 'Document reçu' : 'Non envoyée' ?>
                </li>

                <li>
                    <strong>Validation :</strong>

                    <?php if ($isVerified): ?>
                        Conducteur validé
                    <?php elseif ($hasPermit && $hasRegistration): ?>
                        En attente de validation
                    <?php else: ?>
                        Dossier à compléter
                    <?php endif; ?>
                </li>
            </ul>

            <form
                action="upload-docs.php"
                method="post"
                enctype="multipart/form-data"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeDocumentHtml($csrfToken) ?>"
                >

                <input
                    type="hidden"
                    name="MAX_FILE_SIZE"
                    value="<?= $maxFileSize ?>"
                >

                <div class="field">
                    <label for="permis">
                        Permis de conduire
                    </label>

                    <input
                        type="file"
                        id="permis"
                        name="permis"
                        accept=".jpg,.jpeg,.png,.pdf"
                        aria-describedby="permis-help"
                        required
                    >

                    <p class="help" id="permis-help">
                        JPG, PNG ou PDF — 5 Mo maximum.
                    </p>
                </div>

                <div class="field">
                    <label for="carte_grise">
                        Carte grise
                    </label>

                    <input
                        type="file"
                        id="carte_grise"
                        name="carte_grise"
                        accept=".jpg,.jpeg,.png,.pdf"
                        aria-describedby="carte-grise-help"
                        required
                    >

                    <p class="help" id="carte-grise-help">
                        JPG, PNG ou PDF — 5 Mo maximum.
                    </p>
                </div>

                <button type="submit">
                    Envoyer mes documents
                </button>
            </form>

            <p class="notice">
                Pour actualiser votre dossier, renvoyez les deux documents.
                Chaque nouvel envoi nécessite une nouvelle validation
                administrative.
            </p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>