<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Itinéraire du trajet — Covoiturage</title>

    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    >

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px 16px;
            background: #f3f6f5;
            color: #24332d;
            font-family: Arial, sans-serif;
            line-height: 1.6;
        }

        main {
            max-width: 1050px;
            margin: auto;
        }

        .back {
            color: #087443;
        }

        .card {
            margin-top: 20px;
            padding: 28px;
            background: white;
            border: 1px solid #dce7e1;
            border-radius: 16px;
        }

        h1 {
            margin: 0 0 10px;
        }

        .intro {
            margin-top: 0;
            color: #53645c;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        select,
        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #aebfb5;
            border-radius: 8px;
            background: white;
            font: inherit;
        }

        input[readonly] {
            background: #f5f8f6;
        }

        select:focus,
        button:focus-visible {
            outline: 3px solid #aadfc5;
            outline-offset: 2px;
        }

        #map_status {
            margin: 20px 0;
            padding: 14px;
            border-radius: 8px;
            background: #edf3fa;
            color: #294c70;
        }

        #map_status[data-state="success"] {
            background: #e5f5ec;
            color: #175a36;
        }

        #map_status[data-state="error"] {
            background: #fff0ee;
            color: #932d23;
        }

        #map {
            width: 100%;
            height: 440px;
            border: 1px solid #dce7e1;
            border-radius: 10px;
            margin-bottom: 22px;
        }

        button {
            padding: 12px 20px;
            margin-top: 18px;
            border: 0;
            border-radius: 8px;
            background: #087443;
            color: white;
            font: inherit;
            cursor: pointer;
        }

        button:disabled {
            opacity: 0.5;
            cursor: default;
        }

        .note {
            color: #53645c;
            font-size: 14px;
        }

        @media (max-width: 600px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 18px;
            }

            #map {
                height: 340px;
            }
        }
    </style>

    <script
        src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        defer
    ></script>

    <script src="../../assets/js/map.js" defer></script>
</head>
<body>
<main>
    <a class="back" href="dashboard.php">
        ← Retour à l’espace conducteur
    </a>

    <section class="card">
        <h1>Itinéraire du trajet</h1>

        <p class="intro">
            Choisis les villes : la carte trace automatiquement
            l’itinéraire routier proposé.
        </p>

        <noscript>
            <p>
                Active JavaScript dans ton navigateur pour utiliser
                la carte interactive.
            </p>
        </noscript>

        <div class="grid">
            <div>
                <label for="ville_depart">Ville de départ</label>
                <select id="ville_depart" name="ville_depart" required>
                    <option value="">Choisir le départ</option>
                </select>
            </div>

            <div>
                <label for="ville_arrivee">Ville d’arrivée</label>
                <select id="ville_arrivee" name="ville_arrivee" required>
                    <option value="">Choisir l’arrivée</option>
                </select>
            </div>
        </div>

        <p id="map_status" role="status" aria-live="polite">
            Chargement de la carte…
        </p>

        <div id="map" aria-label="Carte de l’itinéraire"></div>

        <div class="grid">
            <div>
                <label for="distance_km">Distance routière (km)</label>
                <input
                    id="distance_km"
                    name="distance_km"
                    type="text"
                    placeholder="Calculée automatiquement"
                    readonly
                >
            </div>

            <div>
                <label for="duree_minutes">Durée estimée (minutes)</label>
                <input
                    id="duree_minutes"
                    name="duree_minutes"
                    type="text"
                    placeholder="Calculée automatiquement"
                    readonly
                >
            </div>
        </div>

        <button id="retry_route" type="button" disabled>
            Réessayer le calcul
        </button>

        <p class="note">
            Estimation entre les centres des villes, sans prise en compte
            du trafic en temps réel. Le calcul utilise un profil routier
            automobile, pas un profil spécifique aux motos.
        </p>
    </section>
</main>
</body>
</html>