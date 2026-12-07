<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/Database.php';

$depart = trim((string) ($_GET['depart'] ?? ''));
$destination = trim((string) ($_GET['destination'] ?? ''));
$dateDepart = trim((string) ($_GET['date_depart'] ?? ''));
$typeVehicule = trim((string) ($_GET['type_vehicule'] ?? ''));

$searchPerformed = ($depart !== '' || $destination !== '' || $dateDepart !== '' || $typeVehicule !== '');
$ridesResults = [];
$searchError = null;

if ($searchPerformed) {
    try {
        $db = Database::getInstance();
        $sql = "
            SELECT r.id, r.ville_depart, r.ville_arrivee, r.date_depart, r.places_disponibles, r.prix_par_place,
                   v.type_vehicule, v.marque, v.modele,
                   u.prenom, u.nom
            FROM rides r
            LEFT JOIN vehicles v ON v.id = r.vehicle_id
            LEFT JOIN users u ON u.id = r.driver_id
            WHERE 1=1
        ";
        $params = [];

        if ($depart !== '') {
            $sql .= " AND r.ville_depart LIKE :depart";
            $params[':depart'] = '%' . $depart . '%';
        }

        if ($destination !== '') {
            $sql .= " AND r.ville_arrivee LIKE :destination";
            $params[':destination'] = '%' . $destination . '%';
        }

        if ($dateDepart !== '') {
            $sql .= " AND DATE(r.date_depart) = :date_depart";
            $params[':date_depart'] = $dateDepart;
        }

        if ($typeVehicule !== '' && in_array($typeVehicule, [VEHICLE_CAR, VEHICLE_MOTO], true)) {
            $sql .= " AND v.type_vehicule = :type_vehicule";
            $params[':type_vehicule'] = $typeVehicule;
        }

        $sql .= " ORDER BY r.date_depart ASC LIMIT 20";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $ridesResults = $stmt->fetchAll();
    } catch (Throwable $e) {
        $searchError = "La recherche de trajets est momentanément indisponible.";
        $ridesResults = [];
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InDrive Covoiturage — Partagez vos trajets en toute confiance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/theme.css">
    <link rel="stylesheet" href="/Web_App_Covoiturage/assets/css/style.css">
</head>
<body>

<?php require_once __DIR__ . '/views/includes/navbar.php'; ?>

<section class="-section">
    <div class="-photo" aria-hidden="true"></div>
    <div class="-shade" aria-hidden="true"></div>

    <div class="container -content">
        <div class="-copy">
            <span class="eyebrow"><i class="bi bi-lightning-charge-fill"></i> MOBILITÉ PARTAGÉE</span>
            <h1>Partagez la route, <span>réduisez les coûts</span></h1>
            <p class="-lead">
                Trouvez un trajet fiable entre vos villes, voyagez en voiture ou à moto et réduisez votre empreinte carbone au quotidien.
            </p>
            <div class="-trust">
                <span><i class="bi bi-shield-check"></i> Profils vérifiés</span>
                <span><i class="bi bi-wallet2"></i> Prix à partager</span>
                <span><i class="bi bi-leaf"></i> Mobilité durable</span>
            </div>
        </div>

        <div class="search-panel">
            <div class="search-heading">
                <span>RECHERCHER UN TRAJET</span>
                <h2>Où souhaitez-vous aller ?</h2>
            </div>

            <form method="GET" action="/Web_App_Covoiturage/index.php" class="trip-search">
                <div class="search-field">
                    <label for="depart">DÉPART</label>
                    <div class="field-input">
                        <i class="bi bi-geo-alt"></i>
                        <input type="text"
                               id="depart"
                               name="depart"
                               placeholder="Ex. Casablanca"
                               value="<?php echo htmlspecialchars($depart, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="search-field">
                    <label for="destination">DESTINATION</label>
                    <div class="field-input">
                        <i class="bi bi-geo-alt-fill"></i>
                        <input type="text"
                               id="destination"
                               name="destination"
                               placeholder="Ex. El Jadida"
                               value="<?php echo htmlspecialchars($destination, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="search-field">
                    <label for="date_depart">DATE</label>
                    <div class="field-input">
                        <i class="bi bi-calendar3"></i>
                        <input type="date"
                               id="date_depart"
                               name="date_depart"
                               value="<?php echo htmlspecialchars($dateDepart, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="search-field">
                    <label for="type_vehicule">VÉHICULE</label>
                    <div class="field-input">
                        <i class="bi bi-car-front"></i>
                        <select id="type_vehicule" name="type_vehicule">
                            <option value="">Tous</option>
                            <option value="<?php echo htmlspecialchars(VEHICLE_CAR, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $typeVehicule === VEHICLE_CAR ? 'selected' : ''; ?>>Voiture</option>
                            <option value="<?php echo htmlspecialchars(VEHICLE_MOTO, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $typeVehicule === VEHICLE_MOTO ? 'selected' : ''; ?>>Moto</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="search-submit">
                    <i class="bi bi-search me-1"></i> Rechercher
                </button>
            </form>

            <?php if ($searchError !== null): ?>
                <div class="search-notice mt-3">
                    <strong>Information :</strong> <?php echo htmlspecialchars($searchError, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php elseif ($searchPerformed): ?>
                <div class="mt-4">
                    <h3 class="h6 fw-bold mb-3" style="color: var(--ink);">
                        Résultats de recherche (<?php echo count($ridesResults); ?>)
                    </h3>

                    <?php if (empty($ridesResults)): ?>
                        <div class="search-notice">
                            Aucun trajet trouvé pour ces critères. Essayez d'élargir votre recherche ou de modifier la date.
                        </div>
                    <?php else: ?>
                        <div class="dash-ride-list">
                            <?php foreach ($ridesResults as $ride): ?>
                                <div class="dash-ride">
                                    <div class="dash-ride-main">
                                        <div class="dash-route">
                                            <?php echo htmlspecialchars((string) ($ride['ville_depart'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                            <i class="bi bi-arrow-right"></i>
                                            <?php echo htmlspecialchars((string) ($ride['ville_arrivee'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div class="dash-meta">
                                            <span><i class="bi bi-calendar"></i><?php echo htmlspecialchars((string) ($ride['date_depart'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span><i class="bi bi-person"></i><?php echo htmlspecialchars(trim((string) ($ride['prenom'] ?? '') . ' ' . (string) ($ride['nom'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span><i class="bi bi-car-front"></i><?php echo htmlspecialchars((string) ($ride['type_vehicule'] ?? 'Véhicule'), ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span><i class="bi bi-people"></i><?php echo (int) ($ride['places_disponibles'] ?? 0); ?> place(s)</span>
                                        </div>
                                    </div>
                                    <div class="dash-ride-side">
                                        <span class="dash-money">
                                            <?php echo number_format((float) ($ride['prix_par_place'] ?? 0), 2, '.', ' '); ?> DH
                                        </span>
                                        <a href="/Web_App_Covoiturage/views/auth/login.php" class="btn-small">Réserver</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="search-notice">
                    <strong>Astuce :</strong> Renseignez un départ, une destination ou une date pour afficher les trajets disponibles.
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="features-section">
    <div class="container">
        <div class="section-heading">
            <span>POURQUOI NOUS CHOISIR</span>
            <h2>Une expérience simple, sûre et économique</h2>
            <p>Des trajets pensés pour les déplacements réguliers et ponctuels en toute sérénité.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-shield-check"></i></div>
                    <h3>Conducteurs vérifiés</h3>
                    <p>Les justificatifs des conducteurs sont contrôlés afin d'offrir un cadre de confiance à chaque trajet.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-cash-coin"></i></div>
                    <h3>Frais partagés</h3>
                    <p>Répartissez équitablement les frais de carburant et de péage pour voyager à moindre coût.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-bell"></i></div>
                    <h3>Suivi en temps réel</h3>
                    <p>Recevez des notifications claires sur vos demandes, validations et mises à jour de trajet.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="how-it-works" class="how-section">
    <div class="container">
        <div class="section-heading">
            <span>COMMENT ÇA MARCHE</span>
            <h2>Trois étapes pour prendre la route</h2>
            <p>Un parcours fluide de la recherche du trajet jusqu'à l'arrivée à destination.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="step-card">
                    <span class="step-number">01</span>
                    <i class="bi bi-search"></i>
                    <h3>Recherchez votre trajet</h3>
                    <p>Indiquez votre ville de départ, votre destination, la date souhaitée et le type de véhicule.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="step-card">
                    <span class="step-number">02</span>
                    <i class="bi bi-calendar-check"></i>
                    <h3>Réservez ou proposez</h3>
                    <p>Choisissez une place disponible en tant que passager ou publiez vos places libres en tant que conducteur.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="step-card">
                    <span class="step-number">03</span>
                    <i class="bi bi-geo-alt"></i>
                    <h3>Voyagez ensemble</h3>
                    <p>Retrouvez votre point de rendez-vous, effectuez le trajet en toute sécurité et suivez votre impact.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="impact-section">
    <div class="container">
        <div class="impact-content">
            <div class="impact-icon"><i class="bi bi-tree-fill"></i></div>
            <div>
                <span>IMPACT ÉCOLOGIQUE</span>
                <h2>Moins de voitures sur la route, plus d'air pur</h2>
                <p>
                    En partageant chaque siège disponible, chaque trajet limite les émissions de CO₂ et désengorge les axes aux heures de pointe.
                </p>
                <a href="/Web_App_Covoiturage/views/auth/register.php" class="impact-link">
                    Créer un compte gratuitement <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>
</section>

<?php
if (file_exists(__DIR__ . '/views/includes/footer.php')) {
    require_once __DIR__ . '/views/includes/footer.php';
} else {
?>
<footer class="main-footer">
    <div class="container footer-content">
        <a href="/Web_App_Covoiturage/index.php" class="footer-brand">
            <i class="bi bi-lightning-charge-fill"></i> InDrive Covoiturage
        </a>
        <p>Plateforme de covoiturage simple, fiable et responsable.</p>
        <small>&copy; <?php echo date('Y'); ?> Web_App_Covoiturage. Tous droits réservés.</small>
    </div>
</footer>
<?php } ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>