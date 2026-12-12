"use strict";

/*
 * Carte de publication d'un trajet.
 * Dépendance : Leaflet, chargé avant ce fichier.
 *
 * Les coordonnées correspondent aux centres des villes.
 * Aucun enregistrement en base n'est effectué ici.
 */

document.addEventListener("DOMContentLoaded", () => {
    const mapContainer = document.getElementById("map");
    const departureSelect = document.getElementById("ville_depart");
    const arrivalSelect = document.getElementById("ville_arrivee");
    const status = document.getElementById("map_status");
    const distanceInput = document.getElementById("distance_km");
    const durationInput = document.getElementById("duree_minutes");
    const retryButton = document.getElementById("retry_route");

    if (
        !mapContainer ||
        !departureSelect ||
        !arrivalSelect ||
        !status ||
        !distanceInput ||
        !durationInput ||
        !retryButton
    ) {
        console.error("Les éléments HTML nécessaires à la carte manquent.");
        return;
    }

    if (typeof window.L === "undefined") {
        status.textContent =
            "La bibliothèque de carte n’a pas été chargée. Vérifie Internet puis recharge la page.";
        status.dataset.state = "error";
        return;
    }

    /*
     * Liste initiale des villes proposées.
     * latitude puis longitude.
     */
    const cities = {
        "Agadir": [30.4278, -9.5981],
        "Béni Mellal": [32.3373, -6.3498],
        "Casablanca": [33.5731, -7.5898],
        "El Jadida": [33.2316, -8.5007],
        "Essaouira": [31.5085, -9.7595],
        "Fès": [34.0331, -5.0003],
        "Kénitra": [34.2610, -6.5802],
        "Marrakech": [31.6295, -7.9811],
        "Meknès": [33.8935, -5.5473],
        "Nador": [35.1681, -2.9335],
        "Ouarzazate": [30.9189, -6.8934],
        "Oujda": [34.6814, -1.9086],
        "Rabat": [34.0209, -6.8416],
        "Safi": [32.2994, -9.2372],
        "Tanger": [35.7595, -5.8340],
        "Tétouan": [35.5889, -5.3626]
    };

    for (const city of Object.keys(cities)) {
        departureSelect.add(new Option(city, city));
        arrivalSelect.add(new Option(city, city));
    }

    const map = L.map(mapContainer).setView([32.2, -6.5], 6);

    const tiles = L.tileLayer(
        "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
        {
            maxZoom: 19,
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">' +
                "OpenStreetMap</a> contributors"
        }
    ).addTo(map);

    tiles.on("tileerror", () => {
        if (status.dataset.state !== "error") {
            status.textContent =
                "Le fond de carte ne se charge pas correctement. Vérifie ta connexion Internet.";
        }
    });

    const markers = L.layerGroup().addTo(map);

    let routeLayer = null;
    let activeRequest = null;
    let debounceTimer = null;
    let requestVersion = 0;
    let lastRequestTime = 0;

    const routeCache = new Map();

    function showStatus(message, state = "info") {
        status.textContent = message;
        status.dataset.state = state;
    }

    function clearRoute() {
        if (routeLayer) {
            map.removeLayer(routeLayer);
            routeLayer = null;
        }

        distanceInput.value = "";
        durationInput.value = "";
    }

    function createMarker(coordinates, label, color) {
        const marker = L.circleMarker(coordinates, {
            radius: 9,
            color: "#ffffff",
            weight: 3,
            fillColor: color,
            fillOpacity: 1
        }).addTo(markers);

        const tooltip = document.createElement("span");
        tooltip.textContent = label;

        marker.bindTooltip(tooltip);
    }

    function displayRoute(route, version) {
        if (version !== requestVersion) {
            return;
        }

        routeLayer = L.geoJSON(route.geometry, {
            style: {
                color: "#087443",
                weight: 5,
                opacity: 0.9
            }
        }).addTo(map);

        const distanceKm = route.distance / 1000;
        const totalMinutes = Math.max(1, Math.ceil(route.duration / 60));

        distanceInput.value = distanceKm.toFixed(2);
        durationInput.value = String(totalMinutes);

        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;

        const durationText = hours > 0
            ? `${hours} h ${minutes} min`
            : `${minutes} min`;

        showStatus(
            `Itinéraire calculé : ${distanceKm.toLocaleString("fr-FR", {
                maximumFractionDigits: 2
            })} km — durée estimée : ${durationText}.`,
            "success"
        );

        map.fitBounds(routeLayer.getBounds(), {
            padding: [30, 30],
            maxZoom: 12
        });
    }

    async function calculateRoute(version, departure, arrival) {
        if (version !== requestVersion) {
            return;
        }

        const cacheKey = `${departure}|${arrival}`;

        if (routeCache.has(cacheKey)) {
            displayRoute(routeCache.get(cacheKey), version);
            return;
        }

        /*
         * Espacement des appels de cette page vers le serveur de démo.
         */
        const waitTime = Math.max(
            0,
            1100 - (Date.now() - lastRequestTime)
        );

        if (waitTime > 0) {
            await new Promise(resolve => setTimeout(resolve, waitTime));
        }

        if (version !== requestVersion) {
            return;
        }

        const [departureLat, departureLng] = cities[departure];
        const [arrivalLat, arrivalLng] = cities[arrival];

        const coordinates =
            `${departureLng},${departureLat};${arrivalLng},${arrivalLat}`;

        const url =
            `https://router.project-osrm.org/route/v1/driving/${coordinates}` +
            "?overview=full&geometries=geojson&alternatives=false&steps=false";

        const controller = new AbortController();
        activeRequest = controller;

        let timedOut = false;

        const timeout = setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, 15000);

        showStatus("Calcul de l’itinéraire…");
        retryButton.disabled = true;
        lastRequestTime = Date.now();

        try {
            const response = await fetch(url, {
                signal: controller.signal,
                headers: {
                    "Accept": "application/json"
                }
            });

            if (!response.ok) {
                throw new Error(
                    "Le service d’itinéraire est temporairement indisponible."
                );
            }

            const data = await response.json();
            const route = data.routes?.[0];

            if (
                data.code !== "Ok" ||
                !route ||
                route.geometry?.type !== "LineString" ||
                !Array.isArray(route.geometry.coordinates) ||
                route.geometry.coordinates.length < 2 ||
                !Number.isFinite(route.distance) ||
                !Number.isFinite(route.duration) ||
                route.distance < 0 ||
                route.duration < 0
            ) {
                throw new Error(
                    "Aucun itinéraire routier exploitable n’a été trouvé."
                );
            }

            if (version !== requestVersion) {
                return;
            }

            routeCache.set(cacheKey, route);
            displayRoute(route, version);
        } catch (error) {
            if (version !== requestVersion) {
                return;
            }

            clearRoute();

            if (timedOut) {
                showStatus(
                    "Le calcul prend trop de temps. Clique sur Réessayer.",
                    "error"
                );
            } else if (error.name !== "AbortError") {
                showStatus(
                    error instanceof TypeError
                        ? "Connexion au service impossible. Vérifie Internet puis réessaie."
                        : error.message,
                    "error"
                );
            }
        } finally {
            clearTimeout(timeout);

            if (activeRequest === controller) {
                activeRequest = null;
            }

            if (version === requestVersion) {
                retryButton.disabled = false;
            }
        }
    }

    function updateRoute() {
        requestVersion++;
        const version = requestVersion;

        clearTimeout(debounceTimer);

        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }

        clearRoute();
        markers.clearLayers();
        retryButton.disabled = true;

        const departure = departureSelect.value;
        const arrival = arrivalSelect.value;

        if (cities[departure]) {
            createMarker(
                cities[departure],
                `Départ : ${departure}`,
                "#087443"
            );
        }

        if (cities[arrival]) {
            createMarker(
                cities[arrival],
                `Arrivée : ${arrival}`,
                "#d65b32"
            );
        }

        if (!cities[departure] || !cities[arrival]) {
            showStatus("Choisis une ville de départ et une ville d’arrivée.");
            return;
        }

        if (departure === arrival) {
            showStatus(
                "Le départ et l’arrivée doivent être deux villes différentes.",
                "error"
            );
            return;
        }

        map.fitBounds(
            L.latLngBounds([cities[departure], cities[arrival]]),
            {
                padding: [40, 40],
                maxZoom: 12
            }
        );

        showStatus("Préparation de l’itinéraire…");

        debounceTimer = setTimeout(() => {
            calculateRoute(version, departure, arrival);
        }, 600);
    }

    departureSelect.addEventListener("change", updateRoute);
    arrivalSelect.addEventListener("change", updateRoute);
    retryButton.addEventListener("click", updateRoute);

    showStatus("Choisis une ville de départ et une ville d’arrivée.");
});