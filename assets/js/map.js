"use strict";

/*
 * Carte de publication d'un trajet.
 * Dépendance : Leaflet, chargé avant ce fichier.
 *
 * Les villes servent à la recherche; les points choisis sur la carte
 * déterminent l’itinéraire routier précis.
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
    const vehicleSelect = document.getElementById("vehicle_id");
    const priceInput = document.getElementById("prix_de_base");
    const priceSuggestion = document.getElementById("price_suggestion");
    const departurePointButton = document.getElementById("choose_departure_point");
    const arrivalPointButton = document.getElementById("choose_arrival_point");
    const departurePointLabel = document.getElementById("departure_point_label");
    const arrivalPointLabel = document.getElementById("arrival_point_label");
    const departureLatitudeInput = document.getElementById("depart_latitude");
    const departureLongitudeInput = document.getElementById("depart_longitude");
    const arrivalLatitudeInput = document.getElementById("arrivee_latitude");
    const arrivalLongitudeInput = document.getElementById("arrivee_longitude");

    if (
        !mapContainer ||
        !departureSelect ||
        !arrivalSelect ||
        !status ||
        !distanceInput ||
        !durationInput ||
        !retryButton ||
        !departurePointButton ||
        !arrivalPointButton ||
        !departurePointLabel ||
        !arrivalPointLabel ||
        !departureLatitudeInput ||
        !departureLongitudeInput ||
        !arrivalLatitudeInput ||
        !arrivalLongitudeInput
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

    for (const select of [departureSelect, arrivalSelect]) {
        const selectedCity = select.dataset.selected;
        if (selectedCity && cities[selectedCity]) {
            select.value = selectedCity;
        }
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

    const endpoints = {
        departure: {
            select: departureSelect,
            button: departurePointButton,
            label: departurePointLabel,
            latitude: departureLatitudeInput,
            longitude: departureLongitudeInput,
            name: "départ",
            color: "#087443",
            point: null
        },
        arrival: {
            select: arrivalSelect,
            button: arrivalPointButton,
            label: arrivalPointLabel,
            latitude: arrivalLatitudeInput,
            longitude: arrivalLongitudeInput,
            name: "arrivée",
            color: "#d65b32",
            point: null
        }
    };

    let selectingEndpoint = null;
    let routeLayer = null;
    let activeRequest = null;
    let debounceTimer = null;
    let requestVersion = 0;
    let lastRequestTime = 0;

    const routeCache = new Map();

    for (const endpoint of Object.values(endpoints)) {
        const latitude = Number.parseFloat(endpoint.latitude.value);
        const longitude = Number.parseFloat(endpoint.longitude.value);

        if (
            Number.isFinite(latitude) &&
            Number.isFinite(longitude) &&
            latitude >= 20 &&
            latitude <= 37 &&
            longitude >= -18 &&
            longitude <= 0
        ) {
            endpoint.point = [latitude, longitude];
        }
    }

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
        updatePriceSuggestion();
    }

    function updatePriceSuggestion() {
        if (!priceInput || !priceSuggestion) {
            return;
        }

        const distanceKm = Number.parseFloat(distanceInput.value);
        const selectedVehicle = vehicleSelect?.selectedOptions?.[0];
        const type = selectedVehicle?.dataset.type;

        if (!Number.isFinite(distanceKm) || distanceKm <= 0 || !type) {
            priceSuggestion.textContent =
                "L’estimation s’affichera après le calcul de l’itinéraire et le choix du véhicule.";
            return;
        }

        const rate = type === "moto" ? 0.65 : 1;
        const suggestedPrice = Math.round(distanceKm * rate * 100) / 100;

        priceSuggestion.textContent =
            `Suggestion indicative : ${suggestedPrice.toLocaleString("fr-FR", {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            })} DH par passager (${rate.toLocaleString("fr-FR", {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            })} DH/km). Tu peux fixer un autre prix.`;

        if (priceInput.dataset.manual !== "true") {
            priceInput.value = suggestedPrice.toFixed(2);
        }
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

    function distanceInKilometers(firstPoint, secondPoint) {
        const toRadians = degrees => degrees * Math.PI / 180;
        const latitudeDifference = toRadians(secondPoint[0] - firstPoint[0]);
        const longitudeDifference = toRadians(secondPoint[1] - firstPoint[1]);
        const firstLatitude = toRadians(firstPoint[0]);
        const secondLatitude = toRadians(secondPoint[0]);
        const haversine = Math.sin(latitudeDifference / 2) ** 2
            + Math.cos(firstLatitude)
            * Math.cos(secondLatitude)
            * Math.sin(longitudeDifference / 2) ** 2;

        return 6371 * 2 * Math.atan2(
            Math.sqrt(haversine),
            Math.sqrt(1 - haversine)
        );
    }

    function refreshEndpointControls() {
        for (const [key, endpoint] of Object.entries(endpoints)) {
            endpoint.button.disabled = !endpoint.select.value;
            endpoint.button.classList.toggle(
                "active",
                selectingEndpoint === key
            );
            endpoint.button.setAttribute(
                "aria-pressed",
                selectingEndpoint === key ? "true" : "false"
            );

            endpoint.label.textContent = endpoint.point
                ? `Point choisi : ${endpoint.point[0].toFixed(5)}, ${endpoint.point[1].toFixed(5)}`
                : "Point non défini";
        }
    }

    function renderPointMarkers() {
        markers.clearLayers();

        for (const endpoint of Object.values(endpoints)) {
            if (!endpoint.point) {
                continue;
            }

            const city = endpoint.select.value;
            createMarker(
                endpoint.point,
                `${endpoint.name} : ${city}`,
                endpoint.color
            );
        }
    }

    function activatePointSelection(key) {
        const endpoint = endpoints[key];

        if (!endpoint.select.value) {
            showStatus(
                `Choisis d’abord la ville de ${endpoint.name}.`,
                "error"
            );
            return;
        }

        requestVersion++;
        clearTimeout(debounceTimer);
        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }
        clearRoute();
        retryButton.disabled = true;

        selectingEndpoint = key;
        refreshEndpointControls();
        map.setView(cities[endpoint.select.value], 13);
        showStatus(
            `Clique sur la carte dans un rayon de 35 km de ${endpoint.select.value} pour placer le point de ${endpoint.name}.`
        );
    }

    function handleCityChange(key) {
        const endpoint = endpoints[key];
        endpoint.point = null;
        endpoint.latitude.value = "";
        endpoint.longitude.value = "";

        if (selectingEndpoint === key) {
            selectingEndpoint = null;
        }

        refreshEndpointControls();

        const cityCenter = cities[endpoint.select.value];
        if (cityCenter) {
            map.setView(cityCenter, 12);
        }

        updateRoute();
    }

    function handleMapClick(event) {
        if (!selectingEndpoint) {
            return;
        }

        const endpoint = endpoints[selectingEndpoint];
        const cityCenter = cities[endpoint.select.value];
        const point = [event.latlng.lat, event.latlng.lng];

        if (distanceInKilometers(cityCenter, point) > 35) {
            showStatus(
                `Le point doit rester à proximité de ${endpoint.select.value}.`,
                "error"
            );
            return;
        }

        endpoint.point = point;
        endpoint.latitude.value = point[0].toFixed(7);
        endpoint.longitude.value = point[1].toFixed(7);
        selectingEndpoint = null;
        refreshEndpointControls();
        updateRoute();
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
        updatePriceSuggestion();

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

    async function calculateRoute(version, departurePoint, arrivalPoint) {
        if (version !== requestVersion) {
            return;
        }

        const cacheKey = [
            ...departurePoint,
            ...arrivalPoint
        ].map(value => value.toFixed(7)).join("|");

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

        const [departureLat, departureLng] = departurePoint;
        const [arrivalLat, arrivalLng] = arrivalPoint;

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
        renderPointMarkers();
        retryButton.disabled = true;

        const departurePoint = endpoints.departure.point;
        const arrivalPoint = endpoints.arrival.point;

        if (!departurePoint || !arrivalPoint) {
            if (!departureSelect.value || !arrivalSelect.value) {
                showStatus("Choisis les villes de départ et d’arrivée.");
            } else {
                showStatus(
                    "Place les points de départ et d’arrivée sur la carte."
                );
            }
            return;
        }

        if (distanceInKilometers(departurePoint, arrivalPoint) < 0.1) {
            showStatus(
                "Les points de départ et d’arrivée doivent être différents.",
                "error"
            );
            return;
        }

        map.fitBounds(L.latLngBounds(departurePoint, arrivalPoint), {
            padding: [40, 40],
            maxZoom: 12
        });

        showStatus("Préparation de l’itinéraire…");

        debounceTimer = setTimeout(() => {
            calculateRoute(version, departurePoint, arrivalPoint);
        }, 600);
    }

    departureSelect.addEventListener("change", () => {
        handleCityChange("departure");
    });
    arrivalSelect.addEventListener("change", () => {
        handleCityChange("arrival");
    });
    departurePointButton.addEventListener("click", () => {
        activatePointSelection("departure");
    });
    arrivalPointButton.addEventListener("click", () => {
        activatePointSelection("arrival");
    });
    map.on("click", handleMapClick);
    retryButton.addEventListener("click", updateRoute);
    vehicleSelect?.addEventListener("change", () => {
        updatePriceSuggestion();

        if (!vehicleSelect.value) {
            return;
        }

        const selectedOption = vehicleSelect.selectedOptions[0];
        const capacity = Number.parseInt(selectedOption.dataset.seats, 10);
        const placesSelect = document.getElementById("places");

        if (!placesSelect || !Number.isInteger(capacity) || capacity < 1) {
            return;
        }

        const currentPlaces = Number.parseInt(placesSelect.value, 10) || 1;
        placesSelect.replaceChildren();

        for (let places = 1; places <= Math.min(capacity, 6); places++) {
            const option = new Option(
                `${places} place${places > 1 ? "s" : ""}`,
                String(places)
            );
            option.selected = places === Math.min(currentPlaces, capacity);
            placesSelect.add(option);
        }
    });

    priceInput?.addEventListener("input", () => {
        priceInput.dataset.manual = "true";
    });

    if (vehicleSelect?.value) {
        vehicleSelect.dispatchEvent(new Event("change"));
    }

    refreshEndpointControls();
    renderPointMarkers();
    updatePriceSuggestion();
    if (endpoints.departure.point && endpoints.arrival.point) {
        updateRoute();
    } else if (endpoints.departure.point || endpoints.arrival.point) {
        map.setView(
            endpoints.departure.point || endpoints.arrival.point,
            13
        );
        showStatus("Place l’autre point sur la carte.");
    } else if (!departureSelect.value || !arrivalSelect.value) {
        showStatus("Choisis les villes de départ et d’arrivée.");
    } else {
        showStatus("Place les points de départ et d’arrivée sur la carte.");
    }
});