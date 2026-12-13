"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const mapContainer = document.getElementById("search-map");
    const status = document.getElementById("search-map-status");
    const ridesData = document.getElementById("search-map-rides");
    const unlocatedCountData = document.getElementById("search-map-unlocated-count");
    const detailsPanel = document.getElementById("selected-ride-panel");
    const fitButton = document.getElementById("fit-ride-map");

    if (!mapContainer || !status || !ridesData || !detailsPanel) {
        return;
    }

    if (typeof window.L === "undefined") {
        status.textContent = "La carte n’a pas pu être chargée. Vérifiez votre connexion Internet.";
        return;
    }

    let rides;
    const unlocatedCount = Number.parseInt(unlocatedCountData?.textContent || "0", 10) || 0;
    try {
        rides = JSON.parse(ridesData.textContent);
    } catch (error) {
        console.error("Impossible de lire les trajets destinés à la carte.", error);
        status.textContent = "Les trajets ne peuvent pas être affichés sur la carte.";
        return;
    }

    const map = L.map(mapContainer).setView([32.2, -6.5], 6);
    const tiles = L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);
    tiles.on("tileerror", () => {
        status.textContent = "Le fond de carte ne se charge pas. Vérifiez votre connexion Internet.";
    });

    const routes = new Map();
    const allPoints = [];
    const selectedMarkers = L.layerGroup().addTo(map);
    const routeCache = new Map();
    let selectedRideId = null;
    let activeRequest = null;
    let selectionVersion = 0;
    let lastRoutingRequest = 0;

    function setText(id, value) {
        const element = document.getElementById(id);
        if (element) {
            element.textContent = value;
        }
    }

    function priceText(price) {
        return `${new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 2 }).format(Number(price))} MAD`;
    }

    function makeIcon(className, label, size, anchor) {
        const element = document.createElement("span");
        element.className = className;
        element.textContent = label;
        return L.divIcon({
            className: "",
            html: element,
            iconSize: size,
            iconAnchor: anchor
        });
    }

    function showSelectedMarkers(ride) {
        selectedMarkers.clearLayers();
        const startMarker = L.marker(ride.departurePoint, {
            icon: makeIcon("px-map-route-endpoint is-start", "D", [25, 25], [12, 12]),
            zIndexOffset: 1000
        });
        const endMarker = L.marker(ride.arrivalPoint, {
            icon: makeIcon("px-map-route-endpoint is-end", "A", [25, 25], [12, 12]),
            zIndexOffset: 1000
        });
        startMarker.bindTooltip(`Départ · ${ride.departureCity}`);
        endMarker.bindTooltip(`Arrivée · ${ride.arrivalCity}`);
        selectedMarkers.addLayer(startMarker);
        selectedMarkers.addLayer(endMarker);
    }

    function populateRideDetails(ride) {
        setText("selected-ride-departure", ride.departureCity);
        setText("selected-ride-arrival", ride.arrivalCity);
        setText("selected-ride-price", `${priceText(ride.price)} / place`);
        setText("selected-ride-date", ride.dateLabel);
        setText("selected-ride-distance", `${Number(ride.distance).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} km`);
        setText("selected-ride-seats", `${ride.seats} place${Number(ride.seats) > 1 ? "s" : ""} disponible${Number(ride.seats) > 1 ? "s" : ""}`);
        setText("selected-ride-vehicle", ride.vehicle);
        setText("selected-ride-driver", ride.driver);
        setText("selected-ride-rating", Number(ride.rating).toLocaleString("fr-FR", { minimumFractionDigits: 1, maximumFractionDigits: 1 }));

        const photo = document.getElementById("selected-ride-photo");
        if (photo) {
            photo.src = ride.photo;
            photo.alt = `Photo de ${ride.driver}`;
        }

        const verified = document.getElementById("selected-ride-verified");
        if (verified) {
            verified.hidden = !ride.verified;
        }
        const locationAccuracy = document.getElementById("selected-ride-location-accuracy");
        if (locationAccuracy) {
            locationAccuracy.hidden = !ride.locationApproximate;
        }

        const detailsUrl = `ride-details.php?id=${encodeURIComponent(ride.id)}`;
        const detailsLink = document.getElementById("selected-ride-details");
        const bookingLink = document.getElementById("selected-ride-book");
        if (detailsLink) {
            detailsLink.href = detailsUrl;
        }
        if (bookingLink) {
            bookingLink.href = `${detailsUrl}#reserver`;
        }

        document.querySelectorAll(".px-card.is-map-selected").forEach(card => {
            card.classList.remove("is-map-selected");
        });
        document.getElementById(`ride-card-${Number(ride.id)}`)?.classList.add("is-map-selected");
        detailsPanel.hidden = false;
    }

    async function loadRoadRoute(ride, version) {
        if (routeCache.has(Number(ride.id))) {
            return routeCache.get(Number(ride.id));
        }

        const waitTime = Math.max(0, 1100 - (Date.now() - lastRoutingRequest));
        if (waitTime > 0) {
            await new Promise(resolve => window.setTimeout(resolve, waitTime));
        }
        if (version !== selectionVersion) {
            return null;
        }

        const [departureLatitude, departureLongitude] = ride.departurePoint;
        const [arrivalLatitude, arrivalLongitude] = ride.arrivalPoint;
        const coordinates = `${departureLongitude},${departureLatitude};${arrivalLongitude},${arrivalLatitude}`;
        const url = `https://router.project-osrm.org/route/v1/driving/${coordinates}?overview=full&geometries=geojson&alternatives=false&steps=false`;
        const controller = new AbortController();
        activeRequest = controller;
        lastRoutingRequest = Date.now();
        const timeout = window.setTimeout(() => controller.abort(), 12000);

        try {
            const response = await fetch(url, {
                signal: controller.signal,
                headers: { Accept: "application/json" }
            });
            if (!response.ok) {
                throw new Error(`Le service routier a répondu avec le statut ${response.status}.`);
            }

            const result = await response.json();
            const coordinates = result.routes?.[0]?.geometry?.coordinates;
            if (result.code !== "Ok" || !Array.isArray(coordinates) || coordinates.length < 2) {
                throw new Error("Le service routier n’a pas trouvé d’itinéraire.");
            }

            const routePoints = coordinates.map(([longitude, latitude]) => [latitude, longitude]);
            if (!routePoints.every(point => point.length === 2 && point.every(Number.isFinite))) {
                throw new Error("Le service routier a renvoyé un itinéraire invalide.");
            }
            routeCache.set(Number(ride.id), routePoints);
            return routePoints;
        } finally {
            window.clearTimeout(timeout);
            if (activeRequest === controller) {
                activeRequest = null;
            }
        }
    }

    async function selectRide(ride) {
        const rideId = Number(ride.id);
        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }
        const version = ++selectionVersion;
        selectedRideId = rideId;

        for (const [id, route] of routes) {
            const isSelected = id === rideId;
            route.layer.setStyle({
                color: isSelected ? "#087443" : "#91a89b",
                weight: isSelected ? 7 : 4,
                opacity: isSelected ? 1 : 0.42
            });
            route.priceMarker.setZIndexOffset(isSelected ? 2000 : 500);
            const markerElement = route.priceMarker.getElement()?.querySelector(".px-map-price-marker");
            markerElement?.classList.toggle("is-selected", isSelected);
        }

        const currentRoute = routes.get(rideId);
        if (currentRoute) {
            currentRoute.layer.setLatLngs(routeCache.get(rideId) || currentRoute.points);
            currentRoute.layer.bringToFront();
            const currentBounds = currentRoute.layer.getBounds();
            map.fitBounds(currentBounds, {
                padding: [55, 55],
                maxZoom: currentBounds.getNorthEast().distanceTo(currentBounds.getSouthWest()) < 7000 ? 14 : 11
            });
        }

        showSelectedMarkers(ride);
        populateRideDetails(ride);
        if (ride.locationApproximate) {
            status.textContent = `Calcul de l’itinéraire routier approximatif entre les centres de ${ride.departureCity} et ${ride.arrivalCity}… Les points précis ne sont pas enregistrés.`;
        } else {
            status.textContent = `Calcul de l’itinéraire routier : ${ride.departureCity} → ${ride.arrivalCity}…`;
        }

        try {
            const roadPoints = await loadRoadRoute(ride, version);
            if (version !== selectionVersion || !roadPoints) {
                return;
            }

            const route = routes.get(rideId);
            route.layer.setLatLngs(roadPoints);
            const middlePoint = roadPoints[Math.floor(roadPoints.length / 2)];
            route.priceMarker.setLatLng(middlePoint);
            map.fitBounds(route.layer.getBounds(), { padding: [55, 55], maxZoom: 14 });
            status.textContent = ride.locationApproximate
                ? `Itinéraire routier approximatif affiché entre les centres de ${ride.departureCity} et ${ride.arrivalCity}; les points précis ne sont pas enregistrés.`
                : `Itinéraire routier affiché : ${ride.departureCity} → ${ride.arrivalCity}.`;
        } catch (error) {
            if (version !== selectionVersion) {
                return;
            }
            if (error.name === "AbortError") {
                status.textContent = ride.locationApproximate
                    ? "Le calcul de l’itinéraire approximatif a dépassé le délai. La ligne droite entre les centres-villes reste affichée à titre indicatif."
                    : "Le calcul de l’itinéraire a dépassé le délai. La ligne droite est affichée à titre indicatif.";
            } else {
                console.error(`Impossible de calculer le trajet routier ${rideId}.`, error);
                status.textContent = ride.locationApproximate
                    ? `Itinéraire routier approximatif indisponible : ${error.message} La ligne droite entre les centres-villes reste affichée à titre indicatif.`
                    : `Itinéraire routier indisponible : ${error.message} La ligne droite reste un aperçu indicatif.`;
            }
        }
    }

    rides.forEach(ride => {
        if (
            !Array.isArray(ride.departurePoint) || ride.departurePoint.length !== 2 ||
            !Array.isArray(ride.arrivalPoint) || ride.arrivalPoint.length !== 2
        ) {
            return;
        }

        const departure = ride.departurePoint.map(Number);
        const arrival = ride.arrivalPoint.map(Number);
        if (
            !departure.every(Number.isFinite) || !arrival.every(Number.isFinite) ||
            departure[0] < 20 || departure[0] > 37 || arrival[0] < 20 || arrival[0] > 37 ||
            departure[1] < -18 || departure[1] > 0 || arrival[1] < -18 || arrival[1] > 0
        ) {
            return;
        }
        ride.departurePoint = departure;
        ride.arrivalPoint = arrival;

        const points = [departure, arrival];
        const layer = L.polyline(points, {
            color: "#91a89b",
            weight: 4,
            opacity: 0.58,
            lineCap: "round",
            dashArray: ride.locationApproximate ? "8 8" : null
        }).addTo(map).on("click", () => selectRide(ride));
        const midpoint = [(departure[0] + arrival[0]) / 2, (departure[1] + arrival[1]) / 2];
        const priceMarker = L.marker(midpoint, {
            icon: makeIcon("px-map-price-marker", priceText(ride.price), [1, 1], [0, 0]),
            keyboard: true,
            zIndexOffset: 500
        }).addTo(map).on("click", () => selectRide(ride));

        routes.set(Number(ride.id), { layer, priceMarker, points });
        allPoints.push(departure, arrival);
    });

    if (fitButton) {
        fitButton.addEventListener("click", () => {
            if (allPoints.length > 0) {
                map.fitBounds(allPoints, { padding: [45, 45], maxZoom: 14 });
            } else {
                map.setView([32.2, -6.5], 6);
            }
        });
    }

    if (routes.size > 0) {
        map.fitBounds(allPoints, { padding: [45, 45], maxZoom: 14 });
        const approximateCount = rides.filter(ride => ride.locationApproximate).length;
        const approximateNotice = approximateCount > 0
            ? ` ${approximateCount} position${approximateCount > 1 ? 's' : ''} approximative${approximateCount > 1 ? 's' : ''} basée${approximateCount > 1 ? 's' : ''} sur la ville.`
            : "";
        const missingNotice = unlocatedCount > 0
            ? ` ${unlocatedCount} trajet${unlocatedCount > 1 ? 's' : ''} sans coordonnées de ville ne ${unlocatedCount > 1 ? 'sont' : 'est'} pas affiché${unlocatedCount > 1 ? 's' : ''} sur la carte.`
            : "";
        status.textContent = `${routes.size} trajet${routes.size > 1 ? "s" : ""} affiché${routes.size > 1 ? "s" : ""}. Cliquez sur un prix, une ligne ou un repère pour les comparer.${approximateNotice}${missingNotice}`;
    } else if (rides.length > 0) {
        status.textContent = "Des trajets ont été trouvés, mais ils n’ont pas encore de coordonnées pour être affichés sur la carte. Consultez la liste ci-dessous.";
    } else {
        status.textContent = unlocatedCount > 0
            ? `${unlocatedCount} trajet${unlocatedCount > 1 ? 's' : ''} trouvé${unlocatedCount > 1 ? 's' : ''}, mais aucune ville correspondante ne possède de coordonnées cartographiques. Consultez la liste ci-dessous.`
            : "Aucun trajet disponible à afficher pour cette recherche.";
    }

    map.whenReady(() => window.setTimeout(() => map.invalidateSize(), 0));
});
