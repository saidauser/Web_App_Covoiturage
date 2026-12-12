<?php
/* Vue raccordée au contrôleur véhicules existant. */

require_once __DIR__ . '/../../config/constants.php';

$base = defined('BASE_URL')
    ? rtrim(BASE_URL, '/')
    : '/Web_App_Covoiturage';

// Une ouverture directe de la vue passe par le contrôleur,
// qui charge les véhicules et prépare les données du formulaire.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header(
        'Location: ' . $base . '/controllers/VehicleController.php',
        true,
        303
    );
    exit;
}

require_once __DIR__ . '/_init.php';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

// Variables fournies par VehicleController::index().
$csrf = $csrfToken;
$errors = [];

if (is_array($flash) && ($flash['type'] ?? '') === 'error') {
    $flash['type'] = 'danger';
}

// Adapter les noms de la BDD à ceux utilisés par l'interface.
foreach ($vehicles as &$vehicleRow) {
    $vehicleRow['type'] = $vehicleRow['type_vehicule'];
    $vehicleRow['places'] = $vehicleRow['places_disponibles'];
}
unset($vehicleRow);

$old = array_replace(
    $vehicleToEdit ?? [],
    $oldInput ?? []
);

$old['type'] = $old['type_vehicule'] ?? 'voiture';
$old['places'] = $old['places_disponibles'] ?? 4;

$isEdit = $vehicleToEdit !== null;
$oldType = $old['type'];
$oldPlaces = (int) $old['places'];
$oldHelmet = !empty($old['casque_fourni']);

$urlStore = $base . '/controllers/VehicleController.php';
$urlUpdate = $urlStore;
$urlDelete = $urlStore;
$urlDocs = $base . '/views/driver/upload-docs.php';

// Le header inclut la navbar et ouvre <main>.
require_once __DIR__ . '/../includes/header.php';
?>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    rel="stylesheet"
>
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/style.css">

<script>
document.title = 'Mes véhicules | InDrive Covoiturage';
</script>

<div class="vehicle-page">
    <div class="container">

        <div class="section-heading">
            <span>
                <i class="bi bi-speedometer2"></i>
                ESPACE CONDUCTEUR
            </span>
            <h2>Mes véhicules</h2>
            <p>
                Ajoutez votre voiture ou votre moto pour pouvoir publier
                des trajets.
            </p>
        </div>

        <?php if ($flash): ?>
            <div
                class="alert alert-<?= e($flash['type'] ?? 'success') ?> alert-dismissible fade show"
                role="alert"
            >
                <?= e($flash['message'] ?? '') ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer"
                ></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- LISTE DES VÉHICULES -->
            <div class="col-lg-7">
                <?php if (empty($vehicles)): ?>
                    <div class="feature-card empty-state">
                        <div class="feature-icon">
                            <i class="bi bi-car-front"></i>
                        </div>

                        <h3>Aucun véhicule enregistré</h3>
                        <p>
                            Utilisez le formulaire pour ajouter votre
                            premier véhicule.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3" id="vehicleList">
                        <?php foreach ($vehicles as $v): ?>
                            <?php
                            $isMoto = ($v['type'] ?? 'voiture') === 'moto';
                            ?>

                            <div class="feature-card vehicle-card">
                                <div class="feature-icon">
                                    <?php if ($isMoto): ?>
                                        🏍️
                                    <?php else: ?>
                                        <i class="bi bi-car-front-fill"></i>
                                    <?php endif; ?>
                                </div>

                                <div class="flex-grow-1">
                                    <h3>
                                        <?= e($v['marque']) ?>
                                        <?= e($v['modele']) ?>
                                    </h3>

                                    <span class="vehicle-plate">
                                        <?= e($v['immatriculation']) ?>
                                    </span>

                                    <div class="vehicle-chips">
                                        <span>
                                            <?= $isMoto ? 'Moto' : 'Voiture' ?>
                                        </span>

                                        <span>
                                            <i class="bi bi-palette"></i>
                                            <?= e($v['couleur']) ?>
                                        </span>

                                        <span>
                                            <i class="bi bi-people"></i>
                                            <?= (int) $v['places'] ?>
                                            place<?= (int) $v['places'] > 1 ? 's' : '' ?>
                                        </span>

                                        <?php if ($isMoto && !empty($v['casque_fourni'])): ?>
                                            <span>
                                                <i class="bi bi-shield-check"></i>
                                                Casque fourni
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="vehicle-actions">
                                        <button
                                            type="button"
                                            class="btn-small js-edit"
                                            data-id="<?= (int) $v['id'] ?>"
                                            data-type="<?= e($v['type'] ?? 'voiture') ?>"
                                            data-marque="<?= e($v['marque']) ?>"
                                            data-modele="<?= e($v['modele']) ?>"
                                            data-couleur="<?= e($v['couleur']) ?>"
                                            data-places="<?= (int) $v['places'] ?>"
                                            data-immatriculation="<?= e($v['immatriculation']) ?>"
                                            data-casque="<?= !empty($v['casque_fourni']) ? '1' : '0' ?>"
                                        >
                                            <i class="bi bi-pencil"></i>
                                            Modifier
                                        </button>

                                        <a
                                            class="btn-small"
                                            href="<?= e($urlDocs) ?>"
                                        >
                                            <i class="bi bi-upload"></i>
                                            Documents
                                        </a>

                                        <form
                                            method="post"
                                            action="<?= e($urlDelete) ?>"
                                            class="d-inline"
                                            onsubmit="return confirm('Supprimer ce véhicule ? La suppression sera refusée si ce véhicule est lié à un trajet.');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrf) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="vehicle_id"
                                                value="<?= (int) $v['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn-small danger"
                                            >
                                                <i class="bi bi-trash"></i>
                                                Supprimer
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- FORMULAIRE ADAPTATIF -->
            <div class="col-lg-5">
                <div class="search-panel form-panel" id="formPanel">
                    <div class="search-heading">
                        <span id="formLabel">
                            <?= $isEdit ? 'MODIFICATION' : 'NOUVEAU VÉHICULE' ?>
                        </span>

                        <h2 id="formTitle">
                            <?= $isEdit ? 'Modifier le véhicule' : 'Ajouter un véhicule' ?>
                        </h2>
                    </div>

                    <form
                        method="post"
                        id="vehicleForm"
                        action="<?= e($isEdit ? $urlUpdate : $urlStore) ?>"
                        data-url-store="<?= e($urlStore) ?>"
                        data-url-update="<?= e($urlUpdate) ?>"
                        novalidate
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($csrf) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            id="vehicleAction"
                            value="<?= $isEdit ? 'update' : 'create' ?>"
                        >

                        <input
                            type="hidden"
                            name="vehicle_id"
                            id="vehicleId"
                            value="<?= $isEdit ? (int) $old['id'] : '' ?>"
                        >

                        <!-- Type -->
                        <div class="search-field mb-3">
                            <label>TYPE DE VÉHICULE</label>

                            <div class="type-switch">
                                <div>
                                    <input
                                        type="radio"
                                        name="type_vehicule"
                                        id="typeVoiture"
                                        value="voiture"
                                        <?= $oldType === 'voiture' ? 'checked' : '' ?>
                                    >

                                    <label class="type-option" for="typeVoiture">
                                        <span class="type-emoji">🚗</span>
                                        Voiture
                                    </label>
                                </div>

                                <div>
                                    <input
                                        type="radio"
                                        name="type_vehicule"
                                        id="typeMoto"
                                        value="moto"
                                        <?= $oldType === 'moto' ? 'checked' : '' ?>
                                    >

                                    <label class="type-option" for="typeMoto">
                                        <span class="type-emoji">🏍️</span>
                                        Moto
                                    </label>
                                </div>
                            </div>

                            <?php if (isset($errors['type'])): ?>
                                <div class="field-error">
                                    <?= e($errors['type']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Marque / Modèle -->
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <div class="search-field">
                                    <label for="marque">MARQUE</label>

                                    <div class="field-input">
                                        <i class="bi bi-tag"></i>

                                        <input
                                            type="text"
                                            id="marque"
                                            name="marque"
                                            maxlength="50"
                                            required
                                            placeholder="Ex : Dacia"
                                            value="<?= e($old['marque'] ?? '') ?>"
                                        >
                                    </div>

                                    <?php if (isset($errors['marque'])): ?>
                                        <div class="field-error">
                                            <?= e($errors['marque']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="col-6">
                                <div class="search-field">
                                    <label for="modele">MODÈLE</label>

                                    <div class="field-input">
                                        <i class="bi bi-card-text"></i>

                                        <input
                                            type="text"
                                            id="modele"
                                            name="modele"
                                            maxlength="50"
                                            required
                                            placeholder="Ex : Logan"
                                            value="<?= e($old['modele'] ?? '') ?>"
                                        >
                                    </div>

                                    <?php if (isset($errors['modele'])): ?>
                                        <div class="field-error">
                                            <?= e($errors['modele']) ?>
                                        </div>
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

                                        <input
                                            type="text"
                                            id="couleur"
                                            name="couleur"
                                            maxlength="30"
                                            required
                                            list="couleursList"
                                            placeholder="Ex : Blanc"
                                            value="<?= e($old['couleur'] ?? '') ?>"
                                        >

                                        <datalist id="couleursList">
                                            <option value="Blanc">
                                            <option value="Noir">
                                            <option value="Gris">
                                            <option value="Rouge">
                                            <option value="Bleu">
                                            <option value="Vert">
                                            <option value="Jaune">
                                            <option value="Orange">
                                            <option value="Marron">
                                        </datalist>
                                    </div>

                                    <?php if (isset($errors['couleur'])): ?>
                                        <div class="field-error">
                                            <?= e($errors['couleur']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="col-6">
                                <div class="search-field">
                                    <label for="places">NOMBRE DE PLACES</label>

                                    <div class="field-input">
                                        <i class="bi bi-people"></i>

                                        <select
                                            id="places"
                                            name="places_disponibles"
                                            required
                                            data-selected="<?= $oldPlaces ?>"
                                        >
                                            <?php
                                            $maxPlaces = $oldType === 'moto' ? 1 : 6;
                                            $selPlaces = $oldType === 'moto'
                                                ? 1
                                                : min(max($oldPlaces, 1), 6);
                                            ?>

                                            <?php for ($i = 1; $i <= $maxPlaces; $i++): ?>
                                                <option
                                                    value="<?= $i ?>"
                                                    <?= $i === $selPlaces ? 'selected' : '' ?>
                                                >
                                                    <?= $i ?> place<?= $i > 1 ? 's' : '' ?>
                                                </option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>

                                    <div class="places-hint" id="placesHint"></div>

                                    <?php if (isset($errors['places'])): ?>
                                        <div class="field-error">
                                            <?= e($errors['places']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Immatriculation -->
                        <div class="search-field mb-3">
                            <label for="immatriculation">
                                IMMATRICULATION
                            </label>

                            <div class="field-input">
                                <i class="bi bi-123"></i>

                                <input
                                    type="text"
                                    id="immatriculation"
                                    name="immatriculation"
                                    maxlength="30"
                                    required
                                    placeholder="Ex : 12345-A-6"
                                    value="<?= e($old['immatriculation'] ?? '') ?>"
                                >
                            </div>

                            <?php if (isset($errors['immatriculation'])): ?>
                                <div class="field-error">
                                    <?= e($errors['immatriculation']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Casque : moto uniquement -->
                        <div class="helmet-box mb-3" id="helmetBox">
                            <div class="form-check mb-0">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="casque"
                                    name="casque_fourni"
                                    value="1"
                                    <?= $oldHelmet ? 'checked' : '' ?>
                                >

                                <label class="form-check-label" for="casque">
                                    Casque passager fourni
                                    <span class="text-danger">*</span>
                                </label>
                            </div>

                            <div class="places-hint">
                                Obligatoire pour proposer des trajets en moto.
                            </div>

                            <?php if (isset($errors['casque_fourni'])): ?>
                                <div class="field-error">
                                    <?= e($errors['casque_fourni']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex gap-2">
                            <button
                                type="submit"
                                class="btn-green flex-grow-1"
                                id="submitBtn"
                            >
                                <i class="bi bi-check-circle"></i>

                                <span id="submitText">
                                    <?= $isEdit
                                        ? 'Enregistrer les modifications'
                                        : 'Ajouter le véhicule' ?>
                                </span>
                            </button>

                            <button
                                type="button"
                                class="btn-outline-login"
                                id="cancelEdit"
                                style="<?= $isEdit ? '' : 'display:none;' ?>"
                            >
                                Annuler
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<style>
    #helmetBox {
        display: none;
    }

    #helmetBox.is-visible {
        display: block;
    }

    .vehicle-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 12px;
    }

    .vehicle-chips {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        margin-top: 12px;
    }

    .vehicle-card {
        display: flex;
        gap: 20px;
    }

    .type-switch {
        display: flex;
        gap: 20px;
    }

    .field-error {
        color: #b42318;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('vehicleForm');
    const places = document.getElementById('places');
    const helmet = document.getElementById('casque');
    const helmetBox = document.getElementById('helmetBox');
    const cancel = document.getElementById('cancelEdit');
    const action = document.getElementById('vehicleAction');

    let carPlaces = Number(places.dataset.selected) || 4;

    function currentType() {
        return form.querySelector(
            'input[name="type_vehicule"]:checked'
        ).value;
    }

    function applyType() {
        const moto = currentType() === 'moto';

        if (moto && places.options.length > 1) {
            carPlaces = Number(places.value) || 4;
        }

        places.replaceChildren();

        const maximum = moto ? 1 : 6;
        const selected = moto
            ? 1
            : Math.min(6, Math.max(1, carPlaces));

        for (let number = 1; number <= maximum; number++) {
            places.add(
                new Option(
                    number + (number > 1 ? ' places' : ' place'),
                    String(number),
                    false,
                    number === selected
                )
            );
        }

        document.getElementById('placesHint').textContent = moto
            ? 'Moto : une place passager et casque obligatoires.'
            : 'Voiture : de 1 à 6 places passagers.';

        helmetBox.classList.toggle('is-visible', moto);
        helmet.required = moto;
        helmet.disabled = !moto;

        if (!moto) {
            helmet.checked = false;
        }

        helmet.setCustomValidity('');
    }

    form.querySelectorAll(
        'input[name="type_vehicule"]'
    ).forEach(function (input) {
        input.addEventListener('change', applyType);
    });

    places.addEventListener('change', function () {
        if (currentType() === 'voiture') {
            carPlaces = Number(places.value);
        }
    });

    helmet.addEventListener('change', function () {
        helmet.setCustomValidity('');
    });

    form.addEventListener('submit', function (event) {
        helmet.setCustomValidity(
            currentType() === 'moto' && !helmet.checked
                ? 'Confirmez que le casque passager est fourni.'
                : ''
        );

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
        }
    });

    document.querySelectorAll('.js-edit').forEach(function (button) {
        button.addEventListener('click', function () {
            const data = button.dataset;

            action.value = 'update';
            document.getElementById('vehicleId').value = data.id;

            document.getElementById('typeMoto').checked =
                data.type === 'moto';

            document.getElementById('typeVoiture').checked =
                data.type !== 'moto';

            [
                'marque',
                'modele',
                'couleur',
                'immatriculation'
            ].forEach(function (field) {
                document.getElementById(field).value = data[field] || '';
            });

            carPlaces = Number(data.places) || 4;
            applyType();

            helmet.checked =
                data.type === 'moto' && data.casque === '1';

            form.action = form.dataset.urlUpdate;

            document.getElementById('formLabel').textContent =
                'MODIFICATION';

            document.getElementById('formTitle').textContent =
                'Modifier le véhicule';

            form.querySelector('button[type="submit"]').textContent =
                'Enregistrer les modifications';

            cancel.style.display = '';

            document.getElementById('formPanel').scrollIntoView({
                behavior: 'smooth'
            });

            document.getElementById('marque').focus({
                preventScroll: true
            });
        });
    });

    cancel.addEventListener('click', function () {
        window.location.assign(form.dataset.urlStore);
    });

    applyType();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>