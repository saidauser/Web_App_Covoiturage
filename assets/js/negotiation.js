/**
 * negotiation.js — Modale InDrive (Pôle Passager).
 * Envoie l'offre en AJAX à OfferController.php, affiche la contre-offre,
 * et réinjecte le prix accepté dans le formulaire de réservation.
 */
$(function () {
    var $modal = $('#negotiationModal');

    var formatMad = function (n) {
        return Number(n).toLocaleString('fr-FR', { maximumFractionDigits: 2 }) + ' MAD';
    };

    // Total dynamique (places x prix unitaire)
    var $unit = $('#unit-price');
    var refreshTotal = function () {
        var places = parseInt($('#places').val(), 10) || 1;
        $('#total-price').text(formatMad(parseFloat($unit.data('price')) * places));
    };
    $('#places').on('change', refreshTotal);

    if (!$modal.length) return;

    var cfg = {
        rideId: $modal.data('ride-id'),
        base: parseFloat($modal.data('base-price')),
        min: parseFloat($modal.data('min-price')),
        endpoint: $modal.data('endpoint'),
        csrf: $modal.data('csrf')
    };
    var currentOffer = null;
    var pollTimer = null;
    var $input = $('#prix_propose');
    var $error = $modal.find('.neg-error');

    var showStep = function (step) {
        $modal.find('.neg-step').attr('hidden', true);
        $modal.find('[data-step="' + step + '"]').removeAttr('hidden');
    };

    var stopPolling = function () {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    };

    var render = function (offer) {
        currentOffer = offer;
        $modal.find('.neg-proposed').text(formatMad(offer.prix_propose));

        switch (offer.statut) {
            case 'proposee':
                showStep('waiting');
                startPolling();
                break;
            case 'contre_offre':
                stopPolling();
                $modal.find('.neg-counter-price').text(formatMad(offer.contre_offre_prix));
                $modal.find('.neg-counter-field').val(offer.contre_offre_prix);
                showStep('counter');
                break;
            case 'acceptee':
                stopPolling();
                var finalPrice = offer.contre_offre_prix !== null ? offer.contre_offre_prix : offer.prix_propose;
                $modal.find('.neg-final').text(formatMad(finalPrice));
                $('#offer-id-field').val(offer.id);
                $unit.data('price', finalPrice).html(formatMad(finalPrice) + '<small> / place</small>');
                refreshTotal();
                showStep('accepted');
                break;
            case 'refusee':
                stopPolling();
                showStep('refused');
                break;
        }
    };

    var post = function (action, data) {
        return $.ajax({
            url: cfg.endpoint + '?action=' + action,
            method: 'POST',
            dataType: 'json',
            data: $.extend({ csrf_token: cfg.csrf }, data)
        });
    };

    var handleFail = function (xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Erreur réseau, réessayez.';
        showStep('propose');
        $error.text(msg).removeAttr('hidden');
    };

    function startPolling() {
        if (pollTimer) return;
        pollTimer = setInterval(function () {
            $.getJSON(cfg.endpoint, { action: 'status', offer_id: currentOffer.id })
                .done(function (res) { if (res.success && res.offer.statut !== 'proposee') render(res.offer); });
        }, 4000);
    }

    // Boutons +/- 5 MAD
    $modal.on('click', '.px-step-btn', function () {
        var next = (parseFloat($input.val()) || cfg.min) + parseFloat($(this).data('delta'));
        $input.val(Math.min(cfg.base, Math.max(cfg.min, next)));
    });

    // Envoi de l'offre
    $('#offer-form').on('submit', function (e) {
        e.preventDefault();
        var prix = parseFloat(String($input.val()).replace(',', '.'));
        $error.attr('hidden', true);

        if (isNaN(prix) || prix < cfg.min || prix > cfg.base) {
            $error.text('Votre offre doit être comprise entre ' + formatMad(cfg.min) + ' et ' + formatMad(cfg.base) + '.')
                .removeAttr('hidden');
            return;
        }

        $modal.find('.neg-proposed').text(formatMad(prix));
        showStep('waiting');

        post('propose', { ride_id: cfg.rideId, prix_propose: prix })
            .done(function (res) {
                // Petit délai pour rendre la réponse du conducteur perceptible
                setTimeout(function () { render(res.offer); }, 900);
            })
            .fail(handleFail);
    });

    $modal.on('click', '.neg-accept', function () {
        post('accept', { offer_id: currentOffer.id }).done(function (res) { render(res.offer); }).fail(handleFail);
    });

    $modal.on('click', '.neg-refuse', function () {
        post('refuse', { offer_id: currentOffer.id }).done(function (res) { render(res.offer); }).fail(handleFail);
    });

    $modal.on('click', '.neg-restart', function () { showStep('propose'); });

    $modal.on('click', '.neg-book', function () {
        $('.px-book-form').trigger('submit');
    });

    $modal.on('hidden.bs.modal', stopPolling);
    $modal.on('shown.bs.modal', function () {
        if (currentOffer && currentOffer.statut === 'proposee') startPolling();
        if (!$modal.find('[data-step="propose"]').is('[hidden]')) $input.trigger('focus');
    });

    // État initial : reprise d'une offre existante
    var existing = $modal.attr('data-offer');
    if (existing) {
        try { render(JSON.parse(existing)); stopPolling(); } catch (err) { /* offre illisible : on repart de zéro */ }
    }

    if (String($modal.data('open')) === '1' && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance($modal[0]).show();
    }
});
