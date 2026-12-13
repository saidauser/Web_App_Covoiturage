<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../models/Review.php';


$filters = [
    'depart'     => trim((string) ($_GET['depart'] ?? '')),
    'arrivee'    => trim((string) ($_GET['arrivee'] ?? '')),
    'date'       => (string) ($_GET['date'] ?? ''),
    'type'       => in_array($_GET['type'] ?? '', ['voiture', 'moto'], true) ? $_GET['type'] : 'tous',
    'femmes'     => !empty($_GET['femmes']),
    'non_fumeur' => !empty($_GET['non_fumeur']),
    'animaux'    => !empty($_GET['animaux']),
    'bagage'     => in_array($_GET['bagage'] ?? '', ['aucun', 'petit', 'moyen', 'grand'], true) ? $_GET['bagage'] : ''
];

$sql = "SELECT r.*, v.type_vehicule, v.marque, v.modele, v.casque_fourni,
               u.prenom, u.nom, u.photo, d.note_moyenne, d.is_verified
        FROM rides r
        JOIN vehicles v ON v.id = r.vehicle_id
        JOIN users u    ON u.id = r.driver_id
        JOIN drivers d  ON d.user_id = r.driver_id
        WHERE r.statut = 'actif' AND r.places_restantes > 0 AND r.date_depart > NOW()";
$params = [];

if ($filters['depart'] !== '') {
    $sql .= " AND r.ville_depart LIKE :depart";
    $params[':depart'] = '%' . $filters['depart'] . '%';
}
if ($filters['arrivee'] !== '') {
    $sql .= " AND r.ville_arrivee LIKE :arrivee";
    $params[':arrivee'] = '%' . $filters['arrivee'] . '%';
}
$validDate = false;
if ($filters['date'] !== '') {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['date']);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validDate = $parsedDate !== false
        && ($dateErrors === false
            || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $parsedDate->format('Y-m-d') === $filters['date'];
}
if ($validDate) {
    $sql .= " AND DATE(r.date_depart) = :date";
    $params[':date'] = $filters['date'];
}
if ($filters['type'] !== 'tous') {
    $sql .= " AND v.type_vehicule = :type";
    $params[':type'] = $filters['type'];
}
if ($filters['femmes']) {
    $sql .= " AND r.pref_femmes_uniquement = 1";
}
if ($filters['non_fumeur']) {
    $sql .= " AND r.pref_fumeur = 0";
}
if ($filters['animaux']) {
    $sql .= " AND r.pref_animaux = 1";
}
if ($filters['bagage'] !== '') {
    $sql .= " AND r.taille_bagage = :bagage";
    $params[':bagage'] = $filters['bagage'];
}
$sql .= " ORDER BY r.date_depart ASC";

$hasSearched = $filters['depart'] !== ''
    || $filters['arrivee'] !== ''
    || $validDate
    || $filters['type'] !== 'tous'
    || $filters['femmes']
    || $filters['non_fumeur']
    || $filters['animaux']
    || $filters['bagage'] !== '';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
$reviewModel = new Review($pdo);
$reviewsByDriver = [];
$mapRides = [];
$mapCityCenters = [
    'Agadir' => [30.4278, -9.5981],
    'Béni Mellal' => [32.3373, -6.3498],
    'Casablanca' => [33.5731, -7.5898],
    'El Jadida' => [33.2316, -8.5007],
    'Essaouira' => [31.5085, -9.7595],
    'Fès' => [34.0331, -5.0003],
    'Kénitra' => [34.2610, -6.5802],
    'Marrakech' => [31.6295, -7.9811],
    'Meknès' => [33.8935, -5.5473],
    'Nador' => [35.1681, -2.9335],
    'Ouarzazate' => [30.9189, -6.8934],
    'Oujda' => [34.6814, -1.9086],
    'Rabat' => [34.0209, -6.8416],
    'Safi' => [32.2994, -9.2372],
    'Tanger' => [35.7595, -5.8340],
    'Tétouan' => [35.5889, -5.3626],
];
$ridesWithoutMapLocation = 0;
foreach ($rides as $ride) {
    $storedCoordinates = [
        $ride['depart_latitude'] ?? null,
        $ride['depart_longitude'] ?? null,
        $ride['arrivee_latitude'] ?? null,
        $ride['arrivee_longitude'] ?? null,
    ];
    $validMapPoint = static function (?array $point): bool {
        return $point !== null
            && $point[0] >= 20 && $point[0] <= 37
            && $point[1] >= -18 && $point[1] <= 0;
    };
    $storedDeparturePoint = is_numeric($storedCoordinates[0]) && is_numeric($storedCoordinates[1])
        ? [(float) $storedCoordinates[0], (float) $storedCoordinates[1]]
        : null;
    $storedArrivalPoint = is_numeric($storedCoordinates[2]) && is_numeric($storedCoordinates[3])
        ? [(float) $storedCoordinates[2], (float) $storedCoordinates[3]]
        : null;
    if (!$validMapPoint($storedDeparturePoint)) {
        $storedDeparturePoint = null;
    }
    if (!$validMapPoint($storedArrivalPoint)) {
        $storedArrivalPoint = null;
    }
    $departurePoint = $storedDeparturePoint ?? ($mapCityCenters[(string) $ride['ville_depart']] ?? null);
    $arrivalPoint = $storedArrivalPoint ?? ($mapCityCenters[(string) $ride['ville_arrivee']] ?? null);
    $hasExactCoordinates = $storedDeparturePoint !== null && $storedArrivalPoint !== null;
    if (!$validMapPoint($departurePoint) || !$validMapPoint($arrivalPoint)) {
        $ridesWithoutMapLocation++;
        continue;
    }

    $mapRides[] = [
        'id' => (int) $ride['id'],
        'departureCity' => (string) $ride['ville_depart'],
        'arrivalCity' => (string) $ride['ville_arrivee'],
        'departurePoint' => $departurePoint,
        'arrivalPoint' => $arrivalPoint,
        'locationApproximate' => !$hasExactCoordinates,
        'date' => (string) $ride['date_depart'],
        'dateLabel' => frDate((string) $ride['date_depart']),
        'distance' => (float) $ride['distance_km'],
        'seats' => (int) $ride['places_restantes'],
        'price' => (float) $ride['prix_de_base'],
        'vehicle' => trim((string) $ride['marque'] . ' ' . (string) $ride['modele']),
        'vehicleType' => (string) $ride['type_vehicule'],
        'driver' => trim((string) $ride['prenom'] . ' ' . (string) $ride['nom']),
        'rating' => (float) $ride['note_moyenne'],
        'verified' => (bool) $ride['is_verified'],
        'photo' => avatarUrl($ride['photo']),
    ];
}

$bagageLabels = ['aucun' => 'Sans bagage', 'petit' => 'Petit bagage', 'moyen' => 'Bagage moyen', 'grand' => 'Grand bagage'];
$flash = takeFlash();

$pageTitle = 'Rechercher un trajet';
include __DIR__ . '/../includes/header.php';

?>
<link rel="stylesheet" href="../../assets/css/passenger.css?v=<?= filemtime(__DIR__ . '/../../assets/css/passenger.css') ?>">

<main class="px-page">
    <div class="container">
        <?php passengerNav('search', $me); ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> px-alert" role="alert"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <header class="px-head">
            <span class="section-label"><i class="bi bi-signpost-split" aria-hidden="true"></i> TROUVER UN TRAJET</span>
            <h1>Où allez-vous aujourd&apos;hui ?</h1>
        </header>

        <form class="px-filters" id="ride-search-form" method="get" action="search.php" role="search">
            <div class="field-input">
                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                <label class="visually-hidden" for="f-depart">Ville de départ</label>
                <input id="f-depart" type="text" name="depart" placeholder="Départ" value="<?= h($filters['depart']) ?>" autocomplete="address-level2">
            </div>
            <div class="field-input">
                <i class="bi bi-flag-fill" aria-hidden="true"></i>
                <label class="visually-hidden" for="f-arrivee">Ville d’arrivée</label>
                <input id="f-arrivee" type="text" name="arrivee" placeholder="Arrivée" value="<?= h($filters['arrivee']) ?>" autocomplete="address-level2">
            </div>
            <div class="field-input">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <label class="visually-hidden" for="f-date">Date du voyage</label>
                <input id="f-date" type="date" name="date" value="<?= h($filters['date']) ?>" min="<?= date('Y-m-d') ?>">
            </div>

            <fieldset class="px-segmented">
                <legend class="visually-hidden">Type de véhicule</legend>
                <?php foreach (['tous' => ['bi-grid', 'Tous'], 'voiture' => ['bi-car-front-fill', 'Voitures'], 'moto' => ['bi-scooter', 'Motos']] as $val => [$icon, $label]): ?>
                    <input type="radio" class="btn-check" name="type" id="type-<?= $val ?>" value="<?= $val ?>" <?= $filters['type'] === $val ? 'checked' : '' ?>>
                    <label for="type-<?= $val ?>"><i class="bi <?= $icon ?>" aria-hidden="true"></i><?= $label ?></label>
                <?php endforeach; ?>
            </fieldset>

            <?php
$activeCount = (int) $filters['femmes']
             + (int) $filters['non_fumeur']
             + (int) $filters['animaux']
             + ($filters['bagage'] !== '' ? 1 : 0);
?>
<div class="dropdown px-filter-dd">
    <button type="button"
            class="px-filter-btn <?= $activeCount ? 'is-active' : '' ?>"
            data-bs-toggle="dropdown"
            data-bs-auto-close="outside"
            aria-expanded="false"
            aria-label="Filtres avancés"
            title="Filtres avancés">
        <i class="bi bi-sliders" aria-hidden="true"></i>
        <?php if ($activeCount): ?>
            <span class="px-filter-count"><?= $activeCount ?></span>
        <?php endif; ?>
    </button>

    <div class="dropdown-menu dropdown-menu-end px-filter-menu">
        <p class="px-filter-title">Filtres avancés</p>

        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="f-femmes" name="femmes" value="1" <?= $filters['femmes'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="f-femmes"><i class="bi bi-gender-female"></i> Entre femmes uniquement</label>
        </div>

        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="f-nonfumeur" name="non_fumeur" value="1" <?= $filters['non_fumeur'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="f-nonfumeur"><i class="bi bi-slash-circle"></i> Non-fumeur</label>
        </div>

        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="f-animaux" name="animaux" value="1" <?= $filters['animaux'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="f-animaux"><i class="bi bi-balloon-heart"></i> Animaux acceptés</label>
        </div>

        <label class="px-filter-sub" for="f-bagage"><i class="bi bi-bag"></i> Taille de bagage</label>
        <select id="f-bagage" name="bagage" class="form-select px-select">
            <option value="">Indifférent</option>
            <?php foreach (['aucun' => 'Aucun', 'petit' => 'Petit', 'moyen' => 'Moyen', 'grand' => 'Grand'] as $v => $l): ?>
                <option value="<?= $v ?>" <?= $filters['bagage'] === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>

        <div class="px-filter-actions">
            <button type="button" class="px-filter-reset" id="px-filter-reset">Réinitialiser</button>
            <button type="submit" class="px-filter-apply">Appliquer</button>
        </div>
    </div>
</div>

            <button type="submit" class="search-submit"><i class="bi bi-search me-2" aria-hidden="true"></i>Rechercher</button>
        </form>

        <p class="px-count mt-4" aria-live="polite">
            <?= count($rides) ?> trajet<?= count($rides) > 1 ? 's' : '' ?> disponible<?= count($rides) > 1 ? 's' : '' ?>
        </p>

        <section class="px-search-map-panel" aria-labelledby="search-map-title">
            <div class="px-search-map-heading">
                <div>
                    <h2 id="search-map-title"><i class="bi bi-map me-2" aria-hidden="true"></i>Trajets disponibles sur la carte</h2>
                    <p class="mb-0">Cliquez sur un prix, une ligne ou un repère pour comparer et sélectionner un trajet.</p>
                </div>
                <button class="px-map-fit-button" type="button" id="fit-ride-map">
                    <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i> Voir tous les trajets
                </button>
            </div>
            <p class="px-search-map-status" id="search-map-status" role="status" aria-live="polite">
                <?= count($mapRides) ?> trajet<?= count($mapRides) === 1 ? '' : 's' ?> à afficher sur la carte.
            </p>
            <div id="search-map" class="px-search-map" aria-label="Carte des itinéraires disponibles"></div>
            <p class="px-search-map-help mb-0">
                Sélectionnez un trajet pour afficher son itinéraire routier. Les autres trajets restent cliquables pour les comparer.
            </p>
            <section class="px-map-ride-summary mt-3" id="selected-ride-panel" aria-labelledby="selected-ride-title" aria-live="polite" hidden>
                <div class="px-map-ride-summary-head">
                    <div>
                        <span class="px-map-ride-eyebrow">TRAJET SÉLECTIONNÉ</span>
                        <span class="px-map-location-accuracy" id="selected-ride-location-accuracy" hidden>
                            <i class="bi bi-info-circle" aria-hidden="true"></i> Position approximative par ville
                        </span>
                        <h3 id="selected-ride-title">
                            <span id="selected-ride-departure"></span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            <span id="selected-ride-arrival"></span>
                        </h3>
                    </div>
                    <strong class="px-map-ride-price" id="selected-ride-price"></strong>
                </div>
                <div class="px-map-ride-info">
                    <span><i class="bi bi-calendar3" aria-hidden="true"></i> <span id="selected-ride-date"></span></span>
                    <span><i class="bi bi-signpost-2" aria-hidden="true"></i> <span id="selected-ride-distance"></span></span>
                    <span><i class="bi bi-person" aria-hidden="true"></i> <span id="selected-ride-seats"></span></span>
                    <span><i class="bi bi-car-front" aria-hidden="true"></i> <span id="selected-ride-vehicle"></span></span>
                </div>
                <div class="px-map-ride-driver">
                    <img id="selected-ride-photo" src="../../uploads/avatars/default_avatar.png" alt="" width="42" height="42">
                    <div>
                        <strong id="selected-ride-driver"></strong>
                        <span class="px-map-ride-rating"><i class="bi bi-star-fill" aria-hidden="true"></i> <span id="selected-ride-rating"></span>/5</span>
                    </div>
                    <span class="px-map-ride-verified" id="selected-ride-verified" hidden>
                        <i class="bi bi-patch-check-fill" aria-hidden="true"></i> Conducteur vérifié
                    </span>
                </div>
                <div class="px-map-ride-actions">
                    <a class="btn-outline-login" id="selected-ride-details" href="#">Voir le trajet</a>
                    <a class="btn-green" id="selected-ride-book" href="#">Réserver direct</a>
                </div>
            </section>
        </section>

        <?php if (empty($rides)): ?>
            <div class="px-empty">
                <i class="bi bi-compass" aria-hidden="true"></i>
                <h2><?= $hasSearched ? 'Aucun trajet ne correspond' : 'Aucun trajet disponible pour le moment' ?></h2>
                <p>
                    <?= $hasSearched
                        ? 'Essayez une autre date ou élargissez vos filtres.'
                        : 'Les prochains trajets publiés apparaîtront ici. Vous pouvez aussi affiner la recherche avec les filtres ci-dessus.' ?>
                </p>
                <?php if ($hasSearched): ?>
                    <a href="search.php" class="btn-outline-login">Réinitialiser les filtres</a>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- État : Résultats trouvés -->
            <div class="px-grid">
                <?php foreach ($rides as $ride):
                    $isMoto = $ride['type_vehicule'] === 'moto';
                    $co2 = round((float) $ride['distance_km'] * ($isMoto ? 0.08 : 0.12), 1);
                    $driverId = (int) $ride['driver_id'];
                    if (!array_key_exists($driverId, $reviewsByDriver)) {
                        $reviewsByDriver[$driverId] = $reviewModel->getForDriver($driverId, 5);
                    }
                    $driverReviews = $reviewsByDriver[$driverId];
                    $reviewsPanelId = 'driver-reviews-' . (int) $ride['id'];
                ?>
                    <article class="px-card" id="ride-card-<?= (int) $ride['id'] ?>">
                        <div class="px-card-top">
                            <div class="px-route">
                                <div class="px-route-line" aria-hidden="true"><span></span><span></span></div>
                                <div>
                                    <p class="px-city"><?= h($ride['ville_depart']) ?></p>
                                    <p class="px-city"><?= h($ride['ville_arrivee']) ?></p>
                                </div>
                            </div>
                            <div class="px-price">
                                <strong><?= mad((float) $ride['prix_de_base']) ?></strong>
                                <small>par place</small>
                            </div>
                        </div>

                        <p class="px-meta">
                            <i class="bi bi-clock" aria-hidden="true"></i> <?= h(frDate($ride['date_depart'])) ?>
                            <span aria-hidden="true">·</span> <?= number_format((float) $ride['distance_km'], 0) ?> km
                            <span aria-hidden="true">·</span> <?= (int) $ride['places_restantes'] ?> place<?= $ride['places_restantes'] > 1 ? 's' : '' ?>
                        </p>
                        <ul class="px-badges">

                            <?php if (!$ride['pref_fumeur']): ?><li><i class="bi bi-slash-circle" aria-hidden="true"></i>Non-fumeur</li><?php endif; ?>
                            <?php if ($ride['pref_musique']): ?><li><i class="bi bi-music-note-beamed" aria-hidden="true"></i>Musique</li><?php endif; ?>
                            <?php if ($ride['pref_animaux']): ?><li><i class="bi bi-heart" aria-hidden="true"></i>Animaux OK</li><?php endif; ?>
                            <li><i class="bi bi-suitcase2" aria-hidden="true"></i><?= h($bagageLabels[$ride['taille_bagage']] ?? '') ?></li>
                            <?php if ($ride['pref_femmes_uniquement']): ?><li><i class="bi bi-gender-female" aria-hidden="true"></i>Entre femmes</li><?php endif; ?>
                            <?php if ($isMoto && $ride['casque_fourni']): ?><li><i class="bi bi-shield-check" aria-hidden="true"></i>Casque fourni</li><?php endif; ?>
                            <li class="is-eco"><i class="bi bi-tree-fill" aria-hidden="true"></i>-<?= number_format($co2, 1, ',', '') ?> kg CO<sub>2</sub></li>
                        </ul>

                        <div class="px-driver">
                            <img src="<?= avatarUrl($ride['photo']) ?>" alt="" width="44" height="44">
                            <div>
                                <p class="px-driver-name">
                                    <?= h($ride['prenom'] . ' ' . mb_substr($ride['nom'], 0, 1) . '.') ?>
                                    <?php if ($ride['is_verified']): ?><i class="bi bi-patch-check-fill text-success" aria-label="Conducteur vérifié"></i><?php endif; ?>
                                </p>
                                <p class="px-driver-sub">
                                    <i class="bi bi-star-fill" aria-hidden="true"></i> <?= number_format((float) $ride['note_moyenne'], 1, ',', '') ?>
                                    <span aria-hidden="true">·</span>
                                    <i class="bi <?= $isMoto ? 'bi-scooter' : 'bi-car-front-fill' ?>" aria-hidden="true"></i>
                                    <?= h($ride['marque'] . ' ' . $ride['modele']) ?>
                                </p>
                                <button type="button" class="btn-outline-login px-driver-reviews-toggle"
                                        data-bs-toggle="collapse" data-bs-target="#<?= h($reviewsPanelId) ?>"
                                        aria-expanded="false" aria-controls="<?= h($reviewsPanelId) ?>">
                                    <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                                    Voir les avis<?= $driverReviews ? ' (' . count($driverReviews) . ')' : '' ?>
                                </button>
                            </div>
                        </div>

                        <div class="collapse" id="<?= h($reviewsPanelId) ?>">
                            <section class="px-card-reviews" aria-label="Avis sur le conducteur">
                                <?php if ($driverReviews): ?>
                                    <ul class="px-reviews">
                                        <?php foreach ($driverReviews as $review): ?>
                                            <?php
                                            $reviewerName = trim((string) ($review['prenom'] ?? '') . ' ' . (string) ($review['nom'] ?? ''));
                                            $reviewDate = strtotime((string) $review['created_at']);
                                            ?>
                                            <li>
                                                <p class="px-review-head">
                                                    <strong><?= h($reviewerName !== '' ? $reviewerName : 'Passager') ?></strong>
                                                    <span><i class="bi bi-star-fill" aria-hidden="true"></i> <?= number_format((float) $review['note_globale'], 1, ',', '') ?>/5</span>
                                                </p>
                                                <p class="small">
                                                    <?= h($review['ville_depart'] . ' → ' . $review['ville_arrivee']) ?>
                                                    <?php if ($reviewDate): ?>
                                                        · <time datetime="<?= h($review['created_at']) ?>"><?= date('d/m/Y', $reviewDate) ?></time>
                                                    <?php endif; ?>
                                                </p>
                                                <?php if ($review['commentaire']): ?>
                                                    <p><?= nl2br(h($review['commentaire'])) ?></p>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="mb-0 small text-secondary">Ce conducteur n’a pas encore reçu d’avis.</p>
                                <?php endif; ?>
                            </section>
                        </div>

                        <div class="px-actions">
                            <a href="ride-details.php?id=<?= (int) $ride['id'] ?>&amp;negocier=1" class="btn-outline-login">
                                <i class="bi bi-lightning-charge" aria-hidden="true"></i> Proposer mon prix
                            </a>
                            <a href="ride-details.php?id=<?= (int) $ride['id'] ?>#reserver" class="btn-green">Réserver direct</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<script type="application/json" id="search-map-rides"><?= json_encode(
    $mapRides,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
) ?></script>
<script type="application/json" id="search-map-unlocated-count"><?= (int) $ridesWithoutMapLocation ?></script>
<script>
document.getElementById('px-filter-reset')?.addEventListener('click', function () {
    document.querySelectorAll('.px-filter-menu input[type="checkbox"]').forEach(function (c) { c.checked = false; });
    document.getElementById('f-bagage').value = '';
});
</script>
<script src="../../assets/js/search-map.js?v=<?= filemtime(__DIR__ . '/../../assets/js/search-map.js') ?>" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
