<?php
/**
 * views/driver/vehicles.php
 * Pôle 1 - Développeur C : Interface dynamique des véhicules
 *
 * Variables fournies par le contrôleur (VehicleController) :
 *   $vehicles : array de véhicules du conducteur connecté
 *               (id, type, marque, modele, couleur, places, immatriculation,
 *                casque_fourni, carte_grise_photo)
 *   $errors   : array d'erreurs de validation (clé = nom du champ)
 *   $old      : anciennes valeurs saisies (après erreur) ou véhicule en édition
 */

// Session, accès conducteur, CSRF ($base, $csrf, driver_pull_flash()...)
require_once __DIR__ . '/_init.php';

$vehicles = $vehicles ?? [];
$errors   = $errors   ?? [];
$old      = $old      ?? [];

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$flash = driver_pull_flash();   // ['type' => 'success|danger', 'message' => '...']

// Routes
$urlStore  = $base . '/index.php?controller=vehicle&action=store';
$urlUpdate = $base . '/index.php?controller=vehicle&action=update';
$urlDelete = $base . '/index.php?controller=vehicle&action=delete';
$urlDocs   = $base . '/views/driver/upload-docs.php';

$isEdit    = !empty($old['id']);
$oldType   = $old['type'] ?? 'voiture';
$oldPlaces = (int)($old['places'] ?? 4);
$oldHelmet = !empty($old['casque_fourni']);

// Le header inclut déjà la navbar et ouvre <main>
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Ressources propres à cette page (le header n'est pas modifié) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/style.css">
<script>document.title = 'Mes véhicules | InDrive Covoiturage';</script>

<div class="vehicle-page">
    <div class="container">

        <div class="section-heading">
            <span><i class="bi bi-speedometer2"></i> ESPACE CONDUCTEUR</span>
            <h2>Mes véhicules</h2>
            <p>Ajoutez votre voiture ou votre moto pour pouvoir publier des trajets.</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type'] ?? 'success') ?> alert-dismissible fade show" role="alert">
                <?= e($flash['message'] ?? '') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- ============ LISTE DES VÉHICULES ============ -->
            <div class="col-lg-7">
                <?php if (empty($vehicles)): ?>
                    <div class="feature-card empty-state">
                        <div class="feature-icon"><i class="bi bi-car-front"></i></div>
                        <h3>Aucun véhicule enregistré</h3>
                        <p>Utilisez le formulaire pour ajouter votre premier véhicule.</p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3" id="vehicleList">
                        <?php foreach ($vehicles as $v):
                            $isMoto = ($v['type'] ?? 'voiture') === 'moto';
                        ?>
                            <div class="feature-card vehicle-card">
                                <div class="feature-icon">
                                    <?php if ($isMoto): ?>🏍️<?php else: ?><i class="bi bi-car-front-fill"></i><?php endif; ?>
                                </div>

                                <div class="flex-grow-1">
                                    <h3><?= e($v['marque']) ?> <?= e($v['modele']) ?></h3>
                                    <span class="vehicle-plate"><?= e($v['immatriculation']) ?></span>

                                    <div class="vehicle-chips">
                                        <span><?= $isMoto ? 'Moto' : 'Voiture' ?></span>
                                        <span><i class="bi bi-palette"></i> <?= e($v['couleur']) ?></span>
                                        <span><i class="bi bi-people"></i> <?= (int)$v['places'] ?> place<?= (int)$v['places'] > 1 ? 's' : '' ?></span>
                                        <?php if ($isMoto && !empty($v['casque_fourni'])): ?>
                                            <span><i class="bi bi-shield-check"></i> Casque fourni</span>
                                        <?php endif; ?>
                                        <?php if (!empty($v['carte_grise_photo'])): ?>
                                            <span><i class="bi bi-file-earmark-check"></i> Documents envoyés</span>
                                        <?php else: ?>
                                            <span class="chip-muted"><i class="bi bi-file-earmark-x"></i> Documents manquants</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="vehicle-actions">
                                        <button type="button"
                                                class="btn-small js-edit"
                                                data-id="<?= (int)$v['id'] ?>"
                                                data-type="<?= e($v['type'] ?? 'voiture') ?>"
                                                data-marque="<?= e($v['marque']) ?>"
                                                data-modele="<?= e($v['modele']) ?>"
                                                data-couleur="<?= e($v['couleur']) ?>"
                                                data-places="<?= (int)$v['places'] ?>"
                                                data-immatriculation="<?= e($v['immatriculation']) ?>"
                                                data-casque="<?= !empty($v['casque_fourni']) ? '1' : '0' ?>">
                                            <i class="bi bi-pencil"></i> Modifier
                                        </button>

                                        <a class="btn-small" href="<?= e($urlDocs) ?>?id=<?= (int)$v['id'] ?>">
                                            <i class="bi bi-upload"></i> Documents
                                        </a>

                                        <form method="post" action="<?= e($urlDelete) ?>" class="d-inline"
                                              onsubmit="return confirm('Supprimer ce véhicule ? Les trajets associés seront aussi supprimés.');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                            <button type="submit" class="btn-small danger">
                                                <i class="bi bi-trash"></i> Supprimer
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ============ FORMULAIRE ADAPTATIF ============ -->
            <div class="col-lg-5">
                <div class="search-panel form-panel" id="formPanel">
                    <div class="search-heading">
                        <span id="formLabel"><?= $isEdit ? 'MODIFICATION' : 'NOUVEAU VÉHICULE' ?></span>
                        <h2 id="formTitle"><?= $isEdit ? 'Modifier le véhicule' : 'Ajouter un véhicule' ?></h2>
                    </div>

                    <form method="post"
                          id="vehicleForm"
                          action="<?= e($isEdit ? $urlUpdate : $urlStore) ?>"
                          data-url-store="<?= e($urlStore) ?>"
                          data-url-update="<?= e($urlUpdate) ?>"
                          novalidate>

                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="id" id="vehicleId" value="<?= $isEdit ? (int)$old['id'] : '' ?>">

                        <!-- Type -->
                        <div class="search-field mb-3">
                            <label>TYPE DE VÉHICULE</label>
                            <div class="type-switch">
                                <div>
                                    <input type="radio" name="type" id="typeVoiture" value="voiture"
                                           <?= $oldType === 'voiture' ? 'checked' : '' ?>>
                                    <label class="type-option" for="typeVoiture">
                                        <span class="type-emoji">🚗</span> Voiture
                                    </label>
                                </div>
                                <div>
                                    <input type="radio" name="type" id="typeMoto" value="moto"
                                           <?= $oldType === 'moto' ? 'checked' : '' ?>>
                                    <label class="type-option" for="typeMoto">
                                        <span class="type-emoji">🏍️</span> Moto
                                    </label>
                                </div>
                            </div>
                            <?php if (isset($errors['type'])): ?>
                                <div class="field-error"><?= e($errors['type']) ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- Marque / Modèle -->
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <div class="search-field">
                                    <label for="marque">MARQUE</label>
                                    <div class="field-input">
                                        <i class="bi bi-tag"></i>
                                        <input type="text" id="marque" name="marque" maxlength="50" required
                                               placeholder="Ex : Dacia"
                                               value="<?= e($old['marque'] ?? '') ?>">
                                    </div>
                                    <?php if (isset($errors['marque'])): ?>
                                        <div class="field-error"><?= e($errors['marque']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="search-field">
                                    <label for="modele">MODÈLE</label>
                                    <div class="field-input">
                                        <i class="bi bi-card-text"></i>
                                        <input type="text" id="modele" name="modele" maxlength="50" required
                                               placeholder="Ex : Logan"
                                               value="<?= e($old['modele'] ?? '') ?>">
                                    </div>
                                    <?php if (isset($errors['modele'])): ?>
                                        <div class="field-error"><?= e($errors['modele']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Couleur / Places -->
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <div class="search-field">
                                    <label for="couleur">COULEUR</label>
                                    <div class="field-input">
                                        <i class="bi bi-palette"></i>
                                        <input type="text" id="couleur" name="couleur" maxlength="30" required
                                               list="couleursList" placeholder="Ex : Blanc"
                                               value="<?= e($old['couleur'] ?? '') ?>">
                                        <datalist id="couleursList">
                                            <option value="Blanc"><option value="Noir"><option value="Gris">
                                            <option value="Rouge"><option value="Bleu"><option value="Vert">
                                            <option value="Jaune"><option value="Orange"><option value="Marron">
                                        </datalist>
                                    </div>
                                    <?php if (isset($errors['couleur'])): ?>
                                        <div class="field-error"><?= e($errors['couleur']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="search-field">
                                    <label for="places">NOMBRE DE PLACES</label>
                                    <div class="field-input">
                                        <i class="bi bi-people"></i>
                                        <select id="places" name="places" required data-selected="<?= $oldPlaces ?>">
                                            <?php
                                            $maxPlaces = ($oldType === 'moto') ? 1 : 6;
                                            $selPlaces = ($oldType === 'moto') ? 1 : min(max($oldPlaces, 1), 6);
                                            for ($i = 1; $i <= $maxPlaces; $i++): ?>
                                            <option value="<?= $i ?>" <?= $i === $selPlaces ? 'selected' : '' ?>>
                                                <?= $i ?> place<?= $i > 1 ? 's' : '' ?>
                                            </option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div class="places-hint" id="placesHint"></div>
                                    <?php if (isset($errors['places'])): ?>
                                        <div class="field-error"><?= e($errors['places']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Immatriculation -->
                        <div class="search-field mb-3">
                            <label for="immatriculation">IMMATRICULATION</label>
                            <div class="field-input">
                                <i class="bi bi-123"></i>
                                <input type="text" id="immatriculation" name="immatriculation" maxlength="30" required
                                       placeholder="Ex : 12345-A-6"
                                       value="<?= e($old['immatriculation'] ?? '') ?>">
                            </div>
                            <?php if (isset($errors['immatriculation'])): ?>
                                <div class="field-error"><?= e($errors['immatriculation']) ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- Casque (Moto uniquement) -->
                        <div class="helmet-box mb-3" id="helmetBox">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="casque" name="casque_fourni" value="1"
                                       <?= $oldHelmet ? 'checked' : '' ?>>
                                <label class="form-check-label" for="casque">
                                    Casque passager fourni <span class="text-danger">*</span>
                                </label>
                            </div>
                            <div class="places-hint">Obligatoire pour proposer des trajets en moto.</div>
                            <?php if (isset($errors['casque_fourni'])): ?>
                                <div class="field-error"><?= e($errors['casque_fourni']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn-green flex-grow-1" id="submitBtn">
                                <i class="bi bi-check-circle"></i>
                                <span id="submitText"><?= $isEdit ? 'Enregistrer les modifications' : 'Ajouter le véhicule' ?></span>
                            </button>
                            <button type="button" class="btn-outline-login" id="cancelEdit"
                                    style="<?= $isEdit ? '' : 'display:none;' ?>">Annuler</button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form        = document.getElementById('vehicleForm');
    var typeInputs  = form.querySelectorAll('input[name="type"]');
    var placesSel   = document.getElementById('places');
    var placesHint  = document.getElementById('placesHint');
    var helmetBox   = document.getElementById('helmetBox');
    var helmet      = document.getElementById('casque');
    var cancelBtn   = document.getElementById('cancelEdit');
    var lastCarPlaces = parseInt(placesSel.dataset.selected, 10) || 4;

    function currentType() {
        return form.querySelector('input[name="type"]:checked').value;
    }

    // Construit la liste de places selon le type de véhicule
    function buildPlaces(max, selected) {
        placesSel.innerHTML = '';
        for (var i = 1; i <= max; i++) {
            var opt = document.createElement('option');
            opt.value = i;
            opt.textContent = i + (i > 1 ? ' places' : ' place');
            if (i === selected) opt.selected = true;
            placesSel.appendChild(opt);
        }
    }

    // Adapte le formulaire au type choisi
    function applyType() {
        if (currentType() === 'moto') {
            // Mémorise le choix voiture avant de forcer 1 place
            if (placesSel.options.length > 1) lastCarPlaces = parseInt(placesSel.value, 10) || lastCarPlaces;

            buildPlaces(1, 1);                       // 1 seule place imposée
            placesHint.textContent = 'Moto : 1 place passager imposée.';
            helmetBox.classList.add('is-visible');
            helmet.required = true;                  // case obligatoire
        } else {
            buildPlaces(6, Math.min(Math.max(lastCarPlaces, 1), 6)); // 1 à 6 places
            placesHint.textContent = 'Voiture : de 1 à 6 places passagers.';
            helmetBox.classList.remove('is-visible');
            helmet.required = false;
            helmet.checked = false;
            helmet.setCustomValidity('');
        }
    }

    typeInputs.forEach(function (r) { r.addEventListener('change', applyType); });

    helmet.addEventListener('change', function () { helmet.setCustomValidity(''); });

    // Validation à l'envoi
    form.addEventListener('submit', function (ev) {
        if (currentType() === 'moto' && !helmet.checked) {
            helmet.setCustomValidity('Vous devez confirmer que le casque passager est fourni.');
        } else {
            helmet.setCustomValidity('');
        }
        if (!form.checkValidity()) {
            ev.preventDefault();
            form.reportValidity();
        }
    });

    // Passage en mode "Modification"
    document.querySelectorAll('.js-