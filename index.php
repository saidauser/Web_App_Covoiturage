 
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/Database.php';

$loginUrl = 'views/auth/login.php';
$registerUrl = 'views/auth/register.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$depart = trim($_GET['depart'] ?? '');
$destination = trim($_GET['destination'] ?? '');
$date = trim($_GET['date'] ?? '');
$passagers = (int)($_GET['passagers'] ?? 1);

$searchSubmitted = isset($_GET['depart']) || isset($_GET['destination']) || isset($_GET['date']);
$rides = [];

// SI L'UTILISATEUR A LANCÉ UNE RECHERCHE : INTERROGER MYSQL
if ($searchSubmitted && ($depart !== '' || $destination !== '')) {
    try {
        $db = Database::getInstance();
        $sql = "SELECT r.*, v.type_vehicule, v.marque, v.modele, u.prenom, u.nom, u.photo, d.note_moyenne
                FROM rides r
                JOIN vehicles v ON v.id = r.vehicle_id
                JOIN users u    ON u.id = r.driver_id
                JOIN drivers d  ON d.user_id = r.driver_id
                WHERE r.statut = 'actif' AND r.places_restantes >= :passagers";
        
        $params = [':passagers' => $passagers];

        if ($depart !== '') {
            $sql .= " AND r.ville_depart LIKE :depart";
            $params[':depart'] = '%' . $depart . '%';
        }
        if ($destination !== '') {
            $sql .= " AND r.ville_arrivee LIKE :destination";
            $params[':destination'] = '%' . $destination . '%';
        }
        if ($date !== '') {
            $sql .= " AND DATE(r.date_depart) = :date";
            $params[':date'] = $date;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $rides = [];
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="theme-color" content="#087443">
    <meta name="description"
          content="Trouvez votre trajet en covoiturage au Maroc. Partagez les frais et voyagez autrement.">

    <title>InDrive Covoiturage | Voyagez autrement</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- CSS personnalisé -->
    <link rel="stylesheet" href="assets/css/theme.css?v=10">
</head>

<body>

<!-- ================= HEADER ================= -->

<header class="main-header">
    <nav class="navbar navbar-expand-lg container">

        <a class="navbar-brand brand" href="index.php">
            <span class="brand-mark">
                <i class="bi bi-lightning-charge-fill"></i>
            </span>

            <span class="brand-name">
                InDrive
                <small>Covoiturage</small>
            </span>
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav"
                aria-label="Ouvrir le menu">

            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">

            <ul class="navbar-nav mx-auto">

                <li class="nav-item">
                    <a class="nav-link active" href="#accueil">Accueil</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#fonctionnement">
                        Comment ça marche
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#avantages">
                        Avantages
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#impact">
                        Impact écologique
                    </a>
                </li>

            </ul>

            <div class="header-actions">

                <button class="theme-button"
                        id="themeButton"
                        type="button"
                        aria-label="Changer le thème">

                    <i class="bi bi-moon-stars"></i>
                </button>

                <a href="<?= e($loginUrl) ?>"
                   class="btn btn-outline-login">
                    Connexion
                </a>

                <a href="<?= e($registerUrl) ?>"
                   class="btn btn-green">
                    Inscription
                </a>

            </div>

        </div>
    </nav>
</header>


<main>

<!-- =================  ================= -->

<section class="-section" id="accueil">

    <div class="-photo"></div>
    <div class="-shade"></div>

    <div class="container -content">

        <div class="-copy">

            <div class="eyebrow">
                <i class="bi bi-leaf-fill"></i>
                La mobilité qui nous rapproche
            </div>

            <h1>
                La route est plus belle
                <span>à plusieurs.</span>
            </h1>

            <p class="-lead">
                Trouvez votre prochain trajet, partagez les frais
                et faites un geste pour la planète.
                Simplement.
            </p>

            <div class="-trust">

                <span>
                    <i class="bi bi-shield-check"></i>
                    Profils vérifiés
                </span>

                <span>
                    <i class="bi bi-wallet2"></i>
                    Prix à partager
                </span>

                <span>
                    <i class="bi bi-tree"></i>
                    Mobilité responsable
                </span>

            </div>

        </div>


        <!-- ================= SEARCH ================= -->

        <div class="search-panel" id="recherche">

            <div class="search-heading">

                <span>VOTRE PROCHAIN VOYAGE COMMENCE ICI</span>

                <h2>Où souhaitez-vous aller ?</h2>

            </div>

            <form action="index.php"
                  method="GET"
                  class="trip-search">

                <div class="search-field">

                    <label for="depart">VILLE DE DÉPART</label>

                    <div class="field-input">

                        <i class="bi bi-geo-alt"></i>

                        <input
                            type="text"
                            id="depart"
                            name="depart"
                            placeholder="Ex : Casablanca"
                            value="<?= e($depart) ?>"
                            autocomplete="address-level2"
                            required
                        >

                    </div>

                </div>


                <div class="search-field">

                    <label for="destination">DESTINATION</label>

                    <div class="field-input">

                        <i class="bi bi-geo-alt-fill"></i>

                        <input
                            type="text"
                            id="destination"
                            name="destination"
                            placeholder="Ex : Rabat"
                            value="<?= e($destination) ?>"
                            required
                        >

                    </div>

                </div>


                <div class="search-field">

                    <label for="date">DATE DU VOYAGE</label>

                    <div class="field-input">

                        <i class="bi bi-calendar3"></i>

                        <input
                            type="date"
                            id="date"
                            name="date"
                            value="<?= e($date) ?>"
                            required
                        >

                    </div>

                </div>


                <div class="search-field">

                    <label for="passagers">PASSAGERS</label>

                    <div class="field-input">

                        <i class="bi bi-people"></i>

                        <select id="passagers" name="passagers">

                            <?php for ($i = 1; $i <= 8; $i++): ?>

                                <option value="<?= $i ?>"
                                    <?= $passagers === $i ? 'selected' : '' ?>>

                                    <?= $i ?> passager<?= $i > 1 ? 's' : '' ?>

                                </option>

                            <?php endfor; ?>

                        </select>

                    </div>

                </div>


                <button type="submit" class="search-submit">

                    <i class="bi bi-search"></i>

                    Rechercher

                </button>

            </form>
            <?php if ($searchSubmitted): ?>
                <div class="mt-4 pt-3 border-top">
                    <h4 class="fw-bold mb-3" style="font-size: 1.1rem; color: #121212;">
                        Résultats de recherche (<?= count($rides) ?>)
                    </h4>

                    <?php if (empty($rides)): ?>
                        <div class="alert alert-warning small py-2">
                            Aucun trajet ne correspond à votre recherche. Essayez d'autres villes.
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3" style="max-height: 400px; overflow-y: auto;">
                            <?php foreach ($rides as $ride): ?>
                                <div class="p-3 rounded-4 bg-light border d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong class="d-block text-dark"><?= e($ride['ville_depart']) ?> ➔ <?= e($ride['ville_arrivee']) ?></strong>
                                        <small class="text-muted"><?= date('d/m/Y à H:i', strtotime($ride['date_depart'])) ?> • <?= (int)$ride['places_restantes'] ?> places</small>
                                    </div>
                                    <div class="text-end">
                                        <span class="fw-bold text-success d-block"><?= number_format($ride['prix_de_base'], 0) ?> MAD</span>
                                        <a href="views/passenger/ride-details.php?id=<?= $ride['id'] ?>" class="btn btn-sm btn-dark rounded-pill px-3 mt-1" style="font-size: 0.75rem;">Voir</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            


           

        </div>

    </div>

</section>


<!-- ================= AVANTAGES ================= -->

<section class="features-section" id="avantages">

    <div class="container">

        <div class="section-heading">

            <span>POURQUOI NOUS CHOISIR ?</span>

            <h2>Voyager mieux, ensemble.</h2>

            <p>
                Une nouvelle manière de se déplacer,
                plus économique et plus responsable.
            </p>

        </div>


        <div class="row g-4">

            <div class="col-md-4">

                <article class="feature-card">

                    <div class="feature-icon">
                        <i class="bi bi-wallet2"></i>
                    </div>

                    <h3>Économisez sur vos trajets</h3>

                    <p>
                        Partagez les frais de déplacement
                        et profitez de voyages plus accessibles.
                    </p>

                </article>

            </div>


            <div class="col-md-4">

                <article class="feature-card">

                    <div class="feature-icon">
                        <i class="bi bi-shield-check"></i>
                    </div>

                    <h3>Voyagez en confiance</h3>

                    <p>
                        Retrouvez des profils et des informations
                        utiles pour organiser vos déplacements.
                    </p>

                </article>

            </div>


            <div class="col-md-4">

                <article class="feature-card">

                    <div class="feature-icon">
                        <i class="bi bi-tree"></i>
                    </div>

                    <h3>Protégez la planète</h3>

                    <p>
                        Partager une voiture permet de réduire
                        le nombre de véhicules sur la route.
                    </p>

                </article>

            </div>

        </div>

    </div>

</section>


<!-- ================= FONCTIONNEMENT ================= -->

<section class="how-section" id="fonctionnement">

    <div class="container">

        <div class="section-heading">

            <span>SIMPLE ET RAPIDE</span>

            <h2>Comment ça marche ?</h2>

        </div>


        <div class="row g-4">

            <div class="col-md-4">

                <div class="step-card">

                    <span class="step-number">01</span>

                    <i class="bi bi-search"></i>

                    <h3>Recherchez</h3>

                    <p>
                        Indiquez votre ville de départ,
                        votre destination et votre date.
                    </p>

                </div>

            </div>


            <div class="col-md-4">

                <div class="step-card">

                    <span class="step-number">02</span>

                    <i class="bi bi-car-front"></i>

                    <h3>Choisissez</h3>

                    <p>
                        Découvrez les propositions de trajets
                        et choisissez celle qui vous convient.
                    </p>

                </div>

            </div>


            <div class="col-md-4">

                <div class="step-card">

                    <span class="step-number">03</span>

                    <i class="bi bi-signpost-split"></i>

                    <h3>Voyagez</h3>

                    <p>
                        Retrouvez votre conducteur
                        et profitez du voyage partagé.
                    </p>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- ================= IMPACT ECOLOGIQUE ================= -->

<section class="impact-section" id="impact">

    <div class="container">

        <div class="impact-content">

            <div class="impact-icon">
                <i class="bi bi-globe-europe-africa"></i>
            </div>

            <div>

                <span>ENSEMBLE POUR DEMAIN</span>

                <h2>
                    Chaque siège partagé
                    compte pour la planète.
                </h2>

                <p>
                    Le covoiturage encourage une mobilité plus
                    collective et contribue à limiter les trajets
                    effectués avec des véhicules occupés par une
                    seule personne.
                </p>

                <a href="#recherche" class="impact-link">
                    Trouver mon prochain trajet
                    <i class="bi bi-arrow-right"></i>
                </a>

            </div>

        </div>

    </div>

</section>

</main>


<!-- ================= FOOTER ================= -->

<footer class="main-footer">

    <div class="container">

        <div class="footer-content">

            <a href="index.php" class="footer-brand">
                <i class="bi bi-lightning-charge-fill"></i>
                InDrive Covoiturage
            </a>

            <p>
                Voyagez ensemble, agissez pour la planète.
            </p>

            <small>
                © <?= date('Y') ?> InDrive Covoiturage.
                Tous droits réservés.
            </small>

        </div>

    </div>

</footer>


<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- JavaScript personnalisé -->
<script src="assets/js/home.js"></script>

</body>
</html>
