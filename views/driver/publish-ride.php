<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../../config/constants.php';
    $baseUrl = defined('BASE_URL') ? BASE_URL : '/Web_App_Covoiturage';
    $target = rtrim($baseUrl, '/') . '/controllers/RideController.php';
    if (isset($_GET['ride_id'])) {
        $target .= '?ride_id=' . rawurlencode((string) $_GET['ride_id']);
    }
    header('Location: ' . $target, true, 303);
    exit;
}

if (!function_exists('driverRideEscape')) {
    function driverRideEscape($value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

$form = array_replace($rideToEdit ?? [], $oldInput ?? []);
$isEditing = $rideToEdit !== null;
$selectedVehicleId = (string) ($form['vehicle_id'] ?? $rideToEdit['vehicle_id'] ?? '');
$selectedVehicle = null;
foreach ($vehicles as $vehicle) {
    if ((string) $vehicle['id'] === $selectedVehicleId) {
        $selectedVehicle = $vehicle;
        break;
    }
}

$defaultPlaces = $selectedVehicle
    ? (int) $selectedVehicle['places_disponibles']
    : 1;
$placesValue = $form['places']
    ?? ($rideToEdit['places_proposees'] ?? $defaultPlaces);

$dateValue = (string) ($form['date_depart'] ?? '');
if ($dateValue !== '' && strpos($dateValue, 'T') === false) {
    $timestamp = strtotime($dateValue);
    $dateValue = $timestamp === false ? '' : date('Y-m-d\TH:i', $timestamp);
}

$isChecked = static function (string $field) use ($form): bool {
    return in_array($form[$field] ?? null, [1, '1', 'on', true], true);
};

$flashType = ($flash['type'] ?? '') === 'error' ? 'danger' : ($flash['type'] ?? 'info');
$publishUrl = $base . '/controllers/RideController.php';
require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="<?= driverRideEscape($base) ?>/assets/css/style.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script>document.title = '<?= $isEditing ? 'Modifier' : 'Publier' ?> un trajet | InDrive Covoiturage';</script>

<div class="container py-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <span class="text-success fw-bold small">ESPACE CONDUCTEUR</span>
            <h1 class="h2 mb-1"><?= $isEditing ? 'Modifier un trajet' : 'Publier un trajet' ?></h1>
            <p class="text-secondary mb-0">Choisis un véhicule, définis tes préférences et vérifie l’itinéraire.</p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= driverRideEscape($base) ?>/controllers/DriverController.php">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Tableau de bord
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= driverRideEscape($flashType) ?>" role="alert">
            <?= driverRideEscape($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <?php if (!$driverVerified): ?>
        <div class="alert alert-warning" role="status">
            La publication est disponible après validation de vos documents par l’administration.
            <a href="<?= driverRideEscape($base) ?>/views/driver/upload-docs.php" class="alert-link">Vérifier mes documents</a>
        </div>
    <?php elseif (empty($vehicles)): ?>
        <div class="alert alert-info" role="status">
            Ajoute d’abord une voiture ou une moto.
            <a href="<?= driverRideEscape($base) ?>/views/driver/vehicles.php" class="alert-link">Gérer mes véhicules</a>
        </div>
    <?php endif; ?>

    <?php if ($driverVerified && !empty($vehicles)): ?>
        <div class="row g-4">
            <div class="col-lg-7">
                <form id="ride-form" method="post" action="<?= driverRideEscape($publishUrl) ?>" class="card border-0 shadow-sm p-3 p-md-4">
                    <input type="hidden" name="csrf_token" value="<?= driverRideEscape($csrf) ?>">
                    <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                    <?php if ($isEditing): ?>
                        <input type="hidden" name="ride_id" value="<?= (int) $rideToEdit['id'] ?>">
                    <?php endif; ?>

                    <h2 class="h5 mb-3">Détails du trajet</h2>
                    <div class="mb-3">
                        <label class="form-label" for="vehicle_id">Véhicule</label>
                        <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                            <option value="">Choisir un véhicule</option>
                            <?php foreach ($vehicles as $vehicle): ?>
                                <?php
                                $vehicleLabel = strtoupper($vehicle['type_vehicule'])
                                    . ' — ' . $vehicle['marque'] . ' ' . $vehicle['modele']
                                    . ' (' . (int) $vehicle['places_disponibles'] . ' place(s))';
                                ?>
                                <option
                                    value="<?= (int) $vehicle['id'] ?>"
                                    data-type="<?= driverRideEscape($vehicle['type_vehicule']) ?>"
                                    data-seats="<?= (int) $vehicle['places_disponibles'] ?>"
                                    <?= $selectedVehicleId === (string) $vehicle['id'] ? 'selected' : '' ?>
                                >
                                    <?= driverRideEscape($vehicleLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="places">Places proposées</label>
                            <select class="form-select" id="places" name="places" required>
                                <?php for ($seat = 1; $seat <= max(1, (int) $placesValue); $seat++): ?>
                                    <option value="<?= $seat ?>" <?= (int) $placesValue === $seat ? 'selected' : '' ?>>
                                        <?= $seat ?> place<?= $seat > 1 ? 's' : '' ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <div class="form-text">Une moto ne peut proposer qu’une place passager.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="date_depart">Date et heure de départ</label>
                            <input
                                class="form-control"
                                type="datetime-local"
                                id="date_depart"
                                name="date_depart"
                                min="<?= date('Y-m-d\TH:i', time() + 60) ?>"
                                value="<?= driverRideEscape($dateValue) ?>"
                                required
                            >
                        </div>
                    </div>

                    <hr class="my-4">
                    <h2 class="h5 mb-3">Préférences de confort</h2>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pref_fumeur" name="pref_fumeur" value="1" <?= $isChecked('pref_fumeur') ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pref_fumeur">Fumeur accepté</label>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pref_animaux" name="pref_animaux" value="1" <?= $isChecked('pref_animaux') ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pref_animaux">Animaux acceptés</label>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pref_musique" name="pref_musique" value="1" <?= $isChecked('pref_musique') ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pref_musique">Musique à bord</label>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pref_femmes_uniquement" name="pref_femmes_uniquement" value="1" <?= $isChecked('pref_femmes_uniquement') ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pref_femmes_uniquement">Entre femmes uniquement</label>
                            </div>
                        </div>
                        <div class="col-12 mt-3">
                            <label class="form-label" for="taille_bagage">Taille maximale du bagage</label>
                            <?php $bagageValue = (string) ($form['taille_bagage'] ?? 'moyen'); ?>
                            <select class="form-select" id="taille_bagage" name="taille_bagage" required>
                                <?php foreach (['aucun' => 'Aucun', 'petit' => 'Petit', 'moyen' => 'Moyen', 'grand' => 'Grand'] as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= $bagageValue === $value ? 'selected' : '' ?>>
                                        <?= $label ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h2 class="h5 mb-3">Prix par passager</h2>
                    <label class="form-label" for="prix_de_base">Prix demandé (DH)</label>
                    <input
                        class="form-control"
                        type="number"
                        id="prix_de_base"
                        name="prix_de_base"
                        min="0.01"
                        max="100000"
                        step="0.01"
                        value="<?= driverRideEscape($form['prix_de_base'] ?? '') ?>"
                        data-manual="<?= isset($form['prix_de_base']) ? 'true' : 'false' ?>"
                        required
                    >
                    <p class="form-text mb-4" id="price_suggestion" aria-live="polite">
                        L’estimation s’affichera après le calcul de l’itinéraire.
                    </p>

                    <button class="btn btn-success btn-lg" type="submit">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        <?= $isEditing ? 'Enregistrer les modifications' : 'Publier le trajet' ?>
                    </button>
                </form>
            </div>

            <div class="col-lg-5">
                <section class="card border-0 shadow-sm p-3 p-md-4" aria-labelledby="map-title">
                    <h2 class="h5" id="map-title">Itinéraire et estimation</h2>
                    <p class="text-secondary small">
                        Choisis les villes, puis place ou ajuste chaque point sur la carte.
                        L’itinéraire et la durée sont estimés par un service routier OpenStreetMap.
                    </p>

                    <div class="mb-3">
                        <label class="form-label" for="ville_depart">Ville de départ</label>
                        <select
                            class="form-select"
                            id="ville_depart"
                            name="ville_depart"
                            form="ride-form"
                            data-selected="<?= driverRideEscape($form['ville_depart'] ?? '') ?>"
                            required
                        >
                            <option value="">Choisir le départ</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="ville_arrivee">Ville d’arrivée</label>
                        <select
                            class="form-select"
                            id="ville_arrivee"
                            name="ville_arrivee"
                            form="ride-form"
                            data-selected="<?= driverRideEscape($form['ville_arrivee'] ?? '') ?>"
                            required
                        >
                            <option value="">Choisir l’arrivée</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <button
                                class="btn btn-outline-success w-100"
                                id="choose_departure_point"
                                type="button"
                                disabled
                            >
                                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                Placer le départ sur la carte
                            </button>
                            <small
                                class="form-text"
                                id="departure_point_label"
                                aria-live="polite"
                            >Point non défini</small>
                        </div>
                        <div class="col-sm-6">
                            <button
                                class="btn btn-outline-dark w-100"
                                id="choose_arrival_point"
                                type="button"
                                disabled
                            >
                                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                                Placer l’arrivée sur la carte
                            </button>
                            <small
                                class="form-text"
                                id="arrival_point_label"
                                aria-live="polite"
                            >Point non défini</small>
                        </div>
                    </div>

                    <p id="map_status" class="alert alert-info py-2" role="status" aria-live="polite">
                        Chargement de la carte…
                    </p>
                    <div id="map" style="height: 320px; border-radius: 12px;" aria-label="Carte de l’itinéraire"></div>

                    <input
                        type="hidden"
                        id="depart_latitude"
                        name="depart_latitude"
                        form="ride-form"
                        value="<?= driverRideEscape($form['depart_latitude'] ?? '') ?>"
                    >
                    <input
                        type="hidden"
                        id="depart_longitude"
                        name="depart_longitude"
                        form="ride-form"
                        value="<?= driverRideEscape($form['depart_longitude'] ?? '') ?>"
                    >
                    <input
                        type="hidden"
                        id="arrivee_latitude"
                        name="arrivee_latitude"
                        form="ride-form"
                        value="<?= driverRideEscape($form['arrivee_latitude'] ?? '') ?>"
                    >
                    <input
                        type="hidden"
                        id="arrivee_longitude"
                        name="arrivee_longitude"
                        form="ride-form"
                        value="<?= driverRideEscape($form['arrivee_longitude'] ?? '') ?>"
                    >

                    <div class="row g-2 mt-3">
                        <div class="col-6">
                            <label class="form-label" for="distance_km">Distance (km)</label>
                            <input
                                class="form-control"
                                id="distance_km"
                                name="distance_km"
                                form="ride-form"
                                type="number"
                                min="0.01"
                                max="5000"
                                step="0.01"
                                value="<?= driverRideEscape($form['distance_km'] ?? '') ?>"
                                readonly
                                required
                            >
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="duree_minutes">Durée estimée</label>
                            <input class="form-control" id="duree_minutes" type="text" placeholder="—" readonly>
                        </div>
                    </div>
                    <button class="btn btn-outline-success mt-3" id="retry_route" type="button" disabled>
                        Réessayer le calcul
                    </button>
                    <p class="form-text mt-2 mb-0">
                        Suggestion indicative : 1,00 DH/km en voiture et 0,65 DH/km en moto. Vous restez libre de fixer le prix.
                    </p>
                </section>
            </div>
        </div>
    <?php endif; ?>

    <section class="mt-5" aria-labelledby="rides-title">
        <h2 class="h4 mb-3" id="rides-title">Mes trajets publiés</h2>
        <?php if (empty($rides)): ?>
            <p class="text-secondary">Aucun trajet publié pour le moment.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle bg-white">
                    <thead>
                        <tr>
                            <th>Itinéraire</th>
                            <th>Départ</th>
                            <th>Véhicule</th>
                            <th>Places restantes</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rides as $ride): ?>
                            <?php
                            $canChange = in_array($ride['statut'], ['actif', 'complet'], true)
                                && strtotime($ride['date_depart']) > time();
                            ?>
                            <tr>
                                <td><?= driverRideEscape($ride['ville_depart']) ?> → <?= driverRideEscape($ride['ville_arrivee']) ?></td>
                                <td><?= driverRideEscape(date('d/m/Y H:i', strtotime($ride['date_depart']))) ?></td>
                                <td><?= driverRideEscape($ride['marque'] . ' ' . $ride['modele']) ?></td>
                                <td><?= (int) $ride['places_restantes'] ?></td>
                                <td><?= driverRideEscape(ucfirst($ride['statut'])) ?></td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="<?= driverRideEscape($publishUrl) ?>?ride_id=<?= (int) $ride['id'] ?>">Modifier</a>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= driverRideEscape($publishUrl) ?>?page=requests&amp;ride_id=<?= (int) $ride['id'] ?>">Demandes (<?= (int) $ride['demandes_en_attente'] ?>)</a>
                                    <?php if ($canChange): ?>
                                        <form method="post" action="<?= driverRideEscape($publishUrl) ?>" class="d-inline" onsubmit="return confirm('Annuler ce trajet et rembourser les réservations actives ?');">
                                            <input type="hidden" name="csrf_token" value="<?= driverRideEscape($csrf) ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="ride_id" value="<?= (int) $ride['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Annuler</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<script src="<?= driverRideEscape($base) ?>/assets/js/map.js?v=2" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
