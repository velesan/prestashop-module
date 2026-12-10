/**
 * 2007-2026 PrestaShop.
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2026 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 */

/*
 * Checkout pickup point widget (PrestaShop 1.7.7+, 8, 9; Classic, Hummingbird, One Page Checkout).
 *
 * One widget per PS carrier bound to a GlobKurier carrier + service code. On entering the
 * delivery step it lists the 5 points nearest to the delivery address (searched server-side:
 * 1 km, 2 km, then 10 km only when still empty), so most customers pick a point without
 * searching. A text search and the map ("Show more on the map", Leaflet loaded on demand)
 * cover the rest. All GK calls go through the module's restinterface controller, which adds
 * the shop's token; nothing here talks to the GK API directly.
 */
(() => {
    'use strict';

    const LIST_SIZE = 5;
    const SEARCH_MIN_LENGTH = 3;
    const SEARCH_DEBOUNCE_MS = 300;
    const LEAFLET = {
        css: 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        js: 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
        clusterCss: 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css',
        clusterDefaultCss: 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css',
        clusterJs: 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js',
    };

    // Carrier radios of the checkout; the widget's own point radios are excluded everywhere
    const CARRIER_RADIOS = [
        '.delivery-option input[type=radio]',
        '.delivery-options__item input[type=radio]',
        '.js-delivery-option input[type=radio]',
    ].map((selector) => `${selector}:not(.gk-pickup-radio)`).join(',');

    // PrestaShop 9.2 One Page Checkout (ps_onepagecheckout): the carrier list is re-rendered
    // over AJAX and the order is placed with #opc-pay-button instead of the #js-delivery form
    const isOpc = () => !!document.getElementById('opc-form');

    const config = (path, fallback = null) => {
        let value = window.GlobKurier && window.GlobKurier.config;
        for (const key of path.split('.')) {
            if (value === null || value === undefined || typeof value !== 'object') {
                return fallback;
            }
            value = value[key];
        }
        return value === undefined || value === null ? fallback : value;
    };

    const t = (key) => config(`i18n.${key}`, key);

    const escapeHtml = (value) => String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    const formatDistance = (meters) => {
        if (meters === null || meters === undefined) {
            return '';
        }
        return meters < 1000 ? `${Math.round(meters)} m` : `${(meters / 1000).toFixed(1).replace('.', ',')} km`;
    };

    const pointAddress = (point) => [point.address, [point.postCode, point.city].filter(Boolean).join(' ')]
        .filter(Boolean).join(', ');

    // --- Widget state (kept on the element, one widget per carrier) ---

    const state = ($widget) => {
        let widgetState = $widget.data('gkState');
        if (!widgetState) {
            widgetState = { points: [], mapPoints: new Map(), selected: null, requestId: 0 };
            $widget.data('gkState', widgetState);
        }
        return widgetState;
    };

    // --- Backend calls (module restinterface controller) ---

    const callBackend = ($widget, action, data = {}) => {
        const el = $widget[0];
        const endpoint = String(config('api.endpoint') || el.getAttribute('data-gk-rest-endpoint') || '').replace(/&amp;/g, '&');
        return $.ajax({
            url: endpoint,
            method: 'POST',
            dataType: 'json',
            data: Object.assign({
                ajax: 1,
                action,
                id_cart: config('cart.id') || el.getAttribute('data-gk-cart-id'),
                token: config('cart.token') || el.getAttribute('data-gk-token'),
            }, data),
        });
    };

    const fetchPoints = ($widget, criteria) => callBackend($widget, 'points', Object.assign({
        id_carrier: $widget.attr('data-gk-carrier-id'),
        country_iso: widgetCountry($widget),
    }, criteria)).then((response) => (response && response.success ? response.points || [] : $.Deferred().reject().promise()));

    // --- Active widget / layout ---

    // Widget of the currently selected carrier radio. Avoids :visible - PS may wrap extra
    // content in a collapsed container (height: 0).
    const getActiveWidget = () => {
        const $checked = $(CARRIER_RADIOS).filter(':checked').first();
        const carrierId = $checked.length ? parseInt($checked.val(), 10) : 0;
        return carrierId ? $(`.gk-pickup-widget[data-gk-carrier-id="${carrierId}"]`).first() : $();
    };

    // Moves each widget from the displayAfterCarrier area into its carrier row, above the
    // submit button. PS 9 Hummingbird: .delivery-option__extra; PS 1.7/8 Classic:
    // .carrier-extra-content, or right after the carrier row.
    const moveWidgetsToCarrierRows = () => {
        // OPC replaces the whole carrier list on every refresh and renders displayAfterCarrier
        // once, so a widget moved into a row would be destroyed: keep it under the list
        if (isOpc()) {
            return;
        }
        $('.gk-pickup-widget').each(function () {
            const $widget = $(this);
            const carrierId = parseInt($widget.attr('data-gk-carrier-id'), 10);
            const $radio = $(CARRIER_RADIOS).filter(function () {
                return parseInt($(this).val(), 10) === carrierId;
            });
            if (!carrierId || !$radio.length) {
                return;
            }

            const $ps9Extra = $radio
                .closest('.delivery-options__item, .delivery-option__item')
                .find('.delivery-option__extra, .js-carrier-extra')
                .first();
            if ($ps9Extra.length) {
                $widget.appendTo($ps9Extra);
                return;
            }

            const $row = $radio.closest('.js-delivery-option, .delivery-option');
            if (!$row.length) {
                return;
            }
            const $extra = $row.nextAll('.carrier-extra-content, .js-carrier-extra-content').first();
            if ($extra.length) {
                $widget.appendTo($extra);
            } else {
                $widget.insertAfter($row);
            }
        });
    };

    const syncWidgetVisibility = () => {
        const $active = getActiveWidget();
        $('.gk-pickup-widget').not($active).hide();
        if ($active.length) {
            $active.show();
            // Classic theme.js also reacts to updatedDeliveryForm: it hides every
            // .carrier-extra-content and slides down the selected one (~400 ms). Re-assert
            // the wrapper is visible now and once the animation has finished.
            const $wrapper = $active.closest('.carrier-extra-content, .js-carrier-extra-content');
            $wrapper.show();
            setTimeout(() => $wrapper.show(), 450);
        }
        updatePickupValidity();
    };

    // --- Validation ---

    // OPC places the order only when its form is natively valid (hidden fields included),
    // so only the active widget's value holder may be invalid
    const updatePickupValidity = () => {
        if (!isOpc()) {
            return;
        }
        const active = getActiveWidget()[0];
        $('.gk-pickup-widget').each(function () {
            const select = $(this).find('select[name="pickup_point"]')[0];
            if (!select || typeof select.setCustomValidity !== 'function') {
                return;
            }
            const missing = this === active && (!select.value || select.value === '0');
            const message = $(this).find('.gk-pickup-error-banner').text().trim();
            select.setCustomValidity(missing ? message : '');
        });
    };

    const showPickupError = ($widget) => {
        $widget.find('.gk-pickup-error-banner').addClass('is-visible');
        $widget.addClass('gk-field-error');
        setTimeout(() => $widget.removeClass('gk-field-error'), 600);
        $widget[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const hasPickup = ($widget) => {
        const value = $widget.find('select[name="pickup_point"]').val();
        return !!value && value !== '0';
    };

    const onDeliverySubmit = (e) => {
        const $widget = getActiveWidget();
        if ($widget.length && !hasPickup($widget)) {
            e.stopImmediatePropagation();
            e.preventDefault();
            showPickupError($widget);
        }
    };

    // OPC: capture phase, before OPC's own handlers check the form validity
    const onOpcSubmit = (e) => {
        const target = e.target;
        const isPlaceOrder = e.type === 'submit'
            ? target && target.id === 'opc-form'
            : target && target.closest && target.closest('#opc-pay-button');
        if (!isPlaceOrder) {
            return;
        }
        updatePickupValidity();
        const $widget = getActiveWidget();
        if ($widget.length && !hasPickup($widget)) {
            showPickupError($widget);
        }
    };

    const bindDeliveryValidation = () => {
        const form = document.getElementById('js-delivery');
        if (!form || form.gkValidationBound) {
            return;
        }
        // Capture phase runs before PrestaShop's own submit handler
        form.addEventListener('submit', onDeliverySubmit, true);
        form.gkValidationBound = true;
    };

    // --- List ---

    const setLoading = ($widget, loading) => {
        $widget.find('.gk-pickup-loader').toggle(loading);
        if (loading) {
            $widget.find('.gk-pickup-empty').hide();
        }
    };

    const renderList = ($widget) => {
        const widgetState = state($widget);
        const carrierId = $widget.attr('data-gk-carrier-id');
        const points = widgetState.points.slice(0, LIST_SIZE);
        // A point picked on the map (or restored from the cart) that isn't among the nearest
        // ones is added as an extra, sixth item, so the selection stays visible in the list
        if (widgetState.selected && !points.some((point) => point.id === widgetState.selected.id)) {
            points.push(widgetState.selected);
        }

        const html = points.map((point, index) => {
            const checked = widgetState.selected && widgetState.selected.id === point.id;
            // For a map point GK measures the distance from the map view's center, not from
            // the delivery address, so the extra item shows none
            const distance = index < LIST_SIZE ? formatDistance(point.distance) : '';
            const hours = point.openingHours ? ` title="${escapeHtml(`${t('openingHours')}: ${point.openingHours}`)}"` : '';
            return `
                <li class="gk-pickup-item${checked ? ' is-selected' : ''}">
                    <label class="gk-pickup-card"${hours}>
                        <input type="radio" class="gk-pickup-radio" name="gk_pickup_${escapeHtml(carrierId)}"
                               value="${escapeHtml(point.id)}"${checked ? ' checked' : ''}>
                        <span class="gk-pickup-card-body">
                            <span class="gk-pickup-card-name">${escapeHtml(point.name || point.id)}</span>
                            <span class="gk-pickup-card-address">${escapeHtml(pointAddress(point))}</span>
                        </span>
                        <span class="gk-pickup-card-distance">${escapeHtml(distance)}</span>
                    </label>
                </li>`;
        }).join('');

        $widget.find('.gk-pickup-list').html(html);
        $widget.find('.gk-pickup-empty').toggle(points.length === 0);
    };

    // The map shows every point of the current search (the list its first 5); a new
    // search replaces them. Panning or zooming loads nothing.
    const showPoints = ($widget, points) => {
        const widgetState = state($widget);
        widgetState.points = points;
        widgetState.mapPoints = new Map(points.map((point) => [point.id, point]));
        if (widgetState.selected) {
            widgetState.mapPoints.set(widgetState.selected.id, widgetState.selected);
        }
        renderList($widget);
        if (activeMap.$widget && activeMap.$widget[0] === $widget[0] && activeMap.map) {
            activeMap.cluster.clearLayers();
            Object.assign(activeMap, { markers: new Map(), fitted: false, selectedId: null });
            refreshMarkers(true);
            if (widgetState.selected) {
                highlightMarker(widgetState.selected.id);
            }
        }
    };

    const loadNearest = ($widget) => {
        const postcode = String($widget.attr('data-gk-delivery-postcode') || config('address.postcode') || '').trim();
        const widgetState = state($widget);
        const requestId = ++widgetState.requestId;
        if (!postcode) {
            showPoints($widget, []);
            return;
        }
        setLoading($widget, true);
        fetchPoints($widget, { mode: 'nearest', postcode })
            .then((points) => {
                if (requestId === widgetState.requestId) {
                    widgetState.lastSource = 'list';
                    // Search replaces the message text; the nearest list uses the default one
                    const $empty = $widget.find('.gk-pickup-empty');
                    $empty.text($empty.attr('data-default-text') || $empty.text());
                    showPoints($widget, points);
                }
            }, () => {
                if (requestId === widgetState.requestId) {
                    showPoints($widget, []);
                    $widget.find('.gk-pickup-empty').text(t('error')).show();
                }
            })
            .always(() => setLoading($widget, false));
    };

    // Post code formats of the delivery country; a query matching one is searched as
    // "nearest points to this post code", anything else as a text filter
    const POSTCODE_PATTERNS = {
        PL: /^\d{2}-?\d{3}$/,
        CZ: /^\d{3} ?\d{2}$/,
        SK: /^\d{3} ?\d{2}$/,
        HU: /^\d{4}$/,
        RO: /^\d{6}$/,
        DE: /^\d{5}$/,
        AT: /^\d{4}$/,
        SE: /^\d{3} ?\d{2}$/,
        DK: /^\d{4}$/,
        NO: /^\d{4}$/,
        FI: /^\d{5}$/,
        LT: /^(LT-?)?\d{5}$/i,
        LV: /^(LV-?)?\d{4}$/i,
        EE: /^\d{5}$/,
        NL: /^\d{4} ?[A-Z]{2}$/i,
        BE: /^\d{4}$/,
        FR: /^\d{5}$/,
        IT: /^\d{5}$/,
        ES: /^\d{5}$/,
    };
    // Other countries: digits are expected in a post code, a point id usually has letters too
    const GENERIC_POSTCODE = /^(?=(?:\D*\d){3})[A-Z0-9][A-Z0-9 -]{2,9}$/i;

    const looksLikePostcode = (query, countryIso) => (POSTCODE_PATTERNS[countryIso] || GENERIC_POSTCODE).test(query);

    const widgetCountry = ($widget) => ($widget.attr('data-gk-delivery-country-iso') || config('address.countryIso') || 'PL').toUpperCase();

    const search = ($widget) => {
        const query = String($widget.find('input[name="pickup_town"]').val() || '').trim();
        if (!query) {
            loadNearest($widget);
            return;
        }
        if (query.length < SEARCH_MIN_LENGTH) {
            $widget.find('.gk-pickup-empty').text(t('searchMin')).show();
            return;
        }
        const widgetState = state($widget);
        const requestId = ++widgetState.requestId;
        const byPostcode = looksLikePostcode(query, widgetCountry($widget));
        const isCurrent = () => requestId === widgetState.requestId;

        setLoading($widget, true);
        $widget.find('.gk-pickup-empty').hide();
        // Polish post codes are stored with a hyphen ("00-001")
        const postcode = widgetCountry($widget) === 'PL' ? query.replace(/^(\d{2})(\d{3})$/, '$1-$2') : query;
        fetchPoints($widget, byPostcode ? { mode: 'nearest', postcode } : { filter: query })
            // Some point ids look like a post code (e.g. a 4-digit Packeta id in Hungary):
            // nothing near such a "post code" means it was probably a point id
            .then((points) => (byPostcode && !points.length ? fetchPoints($widget, { filter: query }) : points))
            .then((points) => {
                if (!isCurrent()) {
                    return;
                }
                widgetState.lastSource = 'search';
                showPoints($widget, points);
                if (!points.length) {
                    $widget.find('.gk-pickup-empty').text(`${t('noResults')} ${query}`).show();
                }
            }, () => {
                if (isCurrent()) {
                    $widget.find('.gk-pickup-empty').text(t('error')).show();
                }
            })
            .always(() => {
                if (isCurrent()) {
                    setLoading($widget, false);
                }
            });
    };

    // --- Selection ---

    const choosePoint = ($widget, point, source) => {
        const widgetState = state($widget);
        widgetState.selected = point;
        widgetState.mapPoints.set(point.id, point);

        const $value = $widget.find('select[name="pickup_point"]');
        $value.html(`<option value="${escapeHtml(point.id)}">${escapeHtml(point.id)}</option>`).val(point.id);
        $widget.find('.gk-pickup-error-banner').removeClass('is-visible');
        renderList($widget);
        highlightMarker(point.id);
        updatePickupValidity();

        callBackend($widget, 'savePickupPoint', {
            id_carrier: $widget.attr('data-gk-carrier-id'),
            point: point.id,
            source,
        }).then((response) => {
            if (!response || !response.success) {
                return $.Deferred().reject().promise();
            }
            enableCheckoutStep();
            return response;
        }).fail(() => {
            widgetState.selected = null;
            $value.html('<option value="0"></option>').val('0');
            renderList($widget);
            updatePickupValidity();
            window.alert(t('saveError'));
        });
    };

    // Restores the point saved for this cart (back navigation, page reload) when it belongs
    // to this widget's carrier; its details come from a search by point id
    const restoreSavedPoint = ($widget) => {
        const savedType = $widget.attr('data-gk-saved-type');
        const savedCode = $widget.attr('data-gk-saved-code');
        if (!savedCode || savedType !== $widget.attr('data-gk-carrier-type')) {
            return;
        }
        const placeholder = { id: savedCode, name: savedCode, address: '', city: '', postCode: '', distance: null };
        state($widget).selected = placeholder;
        $widget.find('select[name="pickup_point"]').html(`<option value="${escapeHtml(savedCode)}">${escapeHtml(savedCode)}</option>`).val(savedCode);
        fetchPoints($widget, { filter: savedCode }).then((points) => {
            const match = points.find((point) => point.id === savedCode);
            if (match && state($widget).selected && state($widget).selected.id === savedCode) {
                state($widget).selected = match;
                renderList($widget);
            }
        });
    };

    const resetWidget = ($widget) => {
        const widgetState = state($widget);
        widgetState.points = [];
        widgetState.mapPoints.clear();
        widgetState.selected = null;
        widgetState.requestId++;
        $widget.attr('data-gk-saved-code', '');
        $widget.find('select[name="pickup_point"]').html('<option value="0"></option>').val('0');
        $widget.find('.gk-pickup-list').empty();
        $widget.find('.gk-pickup-empty').hide();
        $widget.find('.gk-pickup-error-banner').removeClass('is-visible');
        closeMap($widget);
    };

    // --- Map (Leaflet loaded on demand) ---

    const activeMap = { $widget: null, map: null, cluster: null, markers: new Map(), selectedId: null, fitted: false };
    let leafletPromise = null;

    const loadAsset = (tag, attributes) => new Promise((resolve, reject) => {
        const el = document.createElement(tag);
        Object.assign(el, attributes);
        el.onload = resolve;
        el.onerror = reject;
        document.head.appendChild(el);
    });

    const ensureLeaflet = () => {
        if (window.L && window.L.markerClusterGroup) {
            return Promise.resolve();
        }
        if (!leafletPromise) {
            leafletPromise = Promise.all([
                loadAsset('link', { rel: 'stylesheet', href: LEAFLET.css }),
                loadAsset('link', { rel: 'stylesheet', href: LEAFLET.clusterCss }),
                loadAsset('link', { rel: 'stylesheet', href: LEAFLET.clusterDefaultCss }),
                window.L ? Promise.resolve() : loadAsset('script', { src: LEAFLET.js }),
            ])
                .then(() => (window.L.markerClusterGroup ? null : loadAsset('script', { src: LEAFLET.clusterJs })))
                .catch((error) => {
                    leafletPromise = null;
                    throw error;
                });
        }
        return leafletPromise;
    };

    const markerIcon = (selected) => window.L.divIcon({
        className: `gk-map-marker${selected ? ' is-selected' : ''}`,
        html: '<span></span>',
        iconSize: [24, 24],
        iconAnchor: [12, 24],
        popupAnchor: [0, -22],
    });

    const popupHtml = (point) => `
        <div class="marker-info">
            <p><strong>${escapeHtml(point.name || point.id)}</strong></p>
            <p>${escapeHtml(pointAddress(point))}</p>
            ${point.openingHours ? `<p class="marker-info-hours">${escapeHtml(point.openingHours)}</p>` : ''}
            <p><button type="button" class="btn btn-primary btn-sm marker-info-link" data-point-id="${escapeHtml(point.id)}">${escapeHtml(t('select'))}</button></p>
        </div>`;

    const refreshMarkers = (fit) => {
        const { map, cluster, $widget } = activeMap;
        if (!map || !$widget) {
            return;
        }
        const widgetState = state($widget);
        widgetState.mapPoints.forEach((point) => {
            if (activeMap.markers.has(point.id) || typeof point.latitude !== 'number' || typeof point.longitude !== 'number') {
                return;
            }
            const marker = window.L.marker([point.latitude, point.longitude], {
                icon: markerIcon(widgetState.selected && widgetState.selected.id === point.id),
            }).bindPopup(popupHtml(point));
            activeMap.markers.set(point.id, marker);
            cluster.addLayer(marker);
        });
        if (fit && !activeMap.fitted) {
            const listed = widgetState.points.filter((point) => typeof point.latitude === 'number');
            if (listed.length) {
                activeMap.fitted = true;
                map.fitBounds(listed.slice(0, LIST_SIZE).map((point) => [point.latitude, point.longitude]), { padding: [30, 30], maxZoom: 16 });
            }
        }
    };

    const highlightMarker = (pointId) => {
        if (!activeMap.map) {
            return;
        }
        const previous = activeMap.markers.get(activeMap.selectedId);
        if (previous) {
            previous.setIcon(markerIcon(false));
        }
        const marker = activeMap.markers.get(pointId);
        if (marker) {
            marker.setIcon(markerIcon(true));
        }
        activeMap.selectedId = pointId;
    };

    const openMap = ($widget) => {
        const $container = $widget.find('.gk-map-container');
        const $button = $widget.find('.gk-pickup-more');
        if (activeMap.$widget && activeMap.$widget[0] !== $widget[0]) {
            closeMap(activeMap.$widget);
        }
        $container.show();
        $button.text(t('hideMap')).attr('aria-expanded', 'true');

        ensureLeaflet().then(() => {
            if (activeMap.map) {
                activeMap.map.invalidateSize();
                return;
            }
            const widgetState = state($widget);
            const first = widgetState.points.find((point) => typeof point.latitude === 'number');
            const map = window.L.map($container[0], {
                center: first ? [first.latitude, first.longitude] : [52.07, 19.48],
                zoom: first ? 14 : 6,
                scrollWheelZoom: true,
            });
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19,
                minZoom: 3,
            }).addTo(map);
            const cluster = window.L.markerClusterGroup({ maxClusterRadius: 60, spiderfyOnMaxZoom: true, showCoverageOnHover: false });
            map.addLayer(cluster);

            Object.assign(activeMap, { $widget, map, cluster, markers: new Map(), fitted: false, selectedId: null });
            refreshMarkers(true);
            if (widgetState.selected) {
                highlightMarker(widgetState.selected.id);
            }
            setTimeout(() => map.invalidateSize(), 100);
        }).catch(() => {
            $container.html(`<p class="gk-map-error">${escapeHtml(t('mapError'))}</p>`);
        });
    };

    function closeMap($widget) {
        const $container = $widget.find('.gk-map-container');
        $container.hide();
        $widget.find('.gk-pickup-more').text(t('showMap')).attr('aria-expanded', 'false');
        if (activeMap.$widget && activeMap.$widget[0] === $widget[0]) {
            if (activeMap.map) {
                activeMap.map.remove();
            }
            Object.assign(activeMap, { $widget: null, map: null, cluster: null, markers: new Map(), selectedId: null, fitted: false });
            $container.empty();
        }
    }

    // --- Delivery address (One Page Checkout changes it without a page reload) ---

    const applyDeliveryAddress = (address) => {
        const $widgets = $('.gk-pickup-widget');
        const changed = $widgets.first().attr('data-gk-delivery-postcode') !== address.postcode
            || $widgets.first().attr('data-gk-delivery-country-iso') !== address.countryIso;
        $widgets.each(function () {
            const $widget = $(this);
            $widget.attr('data-gk-delivery-city', address.city);
            $widget.attr('data-gk-delivery-postcode', address.postcode);
            if (address.countryIso) {
                $widget.attr('data-gk-delivery-country-iso', address.countryIso);
            }
            if (changed) {
                state($widget).points = [];
            }
        });
        if (window.GlobKurier && window.GlobKurier.config) {
            window.GlobKurier.config.address = Object.assign({}, window.GlobKurier.config.address, address);
        }
    };

    // Inline address fields when filled in (guest, new address), otherwise the cart's address
    const refreshOpcDeliveryAddress = () => {
        const $widget = $('.gk-pickup-widget').first();
        if (!$widget.length) {
            return $.Deferred().resolve().promise();
        }
        const inline = {};
        const $fields = $('#opc-delivery-address-fields');
        if ($fields.length && !$fields.hasClass('d-none')) {
            ['city', 'postcode', 'id_country'].forEach((name) => {
                const value = String($fields.find(`[name="${name}"]`).val() || '').trim();
                if (value) {
                    inline[name] = value;
                }
            });
        }
        return callBackend($widget, 'getDeliveryAddress', { id_country: inline.id_country || '' })
            .then((response) => {
                if (!response || !response.success) {
                    return;
                }
                applyDeliveryAddress(inline.postcode
                    ? { city: inline.city || '', postcode: inline.postcode, countryIso: response.countryIso || '' }
                    : { city: response.city || '', postcode: response.postcode || '', countryIso: response.countryIso || '' });
            })
            .then(null, () => null);
    };

    // PrestaShop's checkout-delivery.js submits the delivery form on a change of any input
    // inside #js-delivery, which would reload the step on every point picked (or on leaving
    // the search field). Change events are therefore handled and stopped on the widget itself.
    const bindWidget = ($widget) => {
        if ($widget.data('gkBound')) {
            return;
        }
        $widget.data('gkBound', true);
        const $empty = $widget.find('.gk-pickup-empty');
        $empty.attr('data-default-text', $empty.text().trim());
        $widget.on('change', 'input', function (e) {
            e.stopPropagation();
            if (!this.classList.contains('gk-pickup-radio')) {
                return;
            }
            const widgetState = state($widget);
            const point = widgetState.points.find((item) => item.id === this.value)
                || (widgetState.selected && widgetState.selected.id === this.value ? widgetState.selected : null)
                || widgetState.mapPoints.get(this.value);
            if (point) {
                choosePoint($widget, point, widgetState.lastSource === 'search' ? 'search' : 'list');
            }
        });
    };

    // --- Entry point: delivery step shown or refreshed ---

    // Carrier checked when the widgets were last activated (see the carrier click handler)
    let checkedCarrierId = null;

    const activateWidget = () => {
        const $checkedRadio = $(CARRIER_RADIOS).filter(':checked').first();
        checkedCarrierId = $checkedRadio.length ? parseInt($checkedRadio.val(), 10) || 0 : 0;
        $('.gk-pickup-widget').each(function () {
            bindWidget($(this));
        });
        moveWidgetsToCarrierRows();
        syncWidgetVisibility();
        const $widget = getActiveWidget();
        if (!$widget.length) {
            return;
        }
        const widgetState = state($widget);
        if (!widgetState.selected) {
            restoreSavedPoint($widget);
        }
        // A list the customer already has stays across checkout refreshes. Without one (first
        // show, or back from another carrier, which clears it) the customer's own query in
        // the search field is run again, otherwise the nearest points are loaded.
        if (widgetState.points.length) {
            renderList($widget);
        } else if (String($widget.find('input[name="pickup_town"]').val() || '').trim()) {
            search($widget);
        } else {
            loadNearest($widget);
        }
    };

    const deletePickupPoint = () => {
        const $widget = $('.gk-pickup-widget').first();
        if ($widget.length) {
            callBackend($widget, 'deletePickupPoint');
        }
    };

    // --- Events ---

    $(document).on('click', '.gk-pickup-widget .search-button', function (e) {
        e.preventDefault();
        search($(this).closest('.gk-pickup-widget'));
    });

    $(document).on('keydown', '.gk-pickup-widget input[name="pickup_town"]', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const $widget = $(this).closest('.gk-pickup-widget');
            clearTimeout(state($widget).typingTimer);
            search($widget);
        }
    });

    // Searches as the customer types: a complete post code of the delivery country gives the
    // 5 nearest points right away, other text is searched from 3 characters on
    $(document).on('input', '.gk-pickup-widget input[name="pickup_town"]', function () {
        const $widget = $(this).closest('.gk-pickup-widget');
        const widgetState = state($widget);
        const query = String(this.value || '').trim();
        $widget.find('.gk-pickup-error-banner').removeClass('is-visible');
        clearTimeout(widgetState.typingTimer);
        if (query && query.length < SEARCH_MIN_LENGTH) {
            return;
        }
        widgetState.typingTimer = setTimeout(() => search($widget), SEARCH_DEBOUNCE_MS);
    });

    $(document).on('click', '.gk-pickup-widget .gk-pickup-more', function (e) {
        e.preventDefault();
        const $widget = $(this).closest('.gk-pickup-widget');
        if ($widget.find('.gk-map-container').is(':visible')) {
            closeMap($widget);
        } else {
            openMap($widget);
        }
    });

    $(document).on('click', '.gk-pickup-widget .marker-info-link', function (e) {
        e.preventDefault();
        const $widget = $(this).closest('.gk-pickup-widget');
        const point = state($widget).mapPoints.get(String($(this).attr('data-point-id')));
        if (point) {
            choosePoint($widget, point, 'map');
        }
        if (activeMap.map) {
            activeMap.map.closePopup();
        }
    });

    // Another carrier picked: the saved point no longer applies. A click on the carrier
    // already picked fires no change, so PS doesn't refresh the step - nothing to reset.
    $(document).on('click', CARRIER_RADIOS, function () {
        const carrierId = parseInt($(this).val(), 10) || 0;
        if (carrierId === checkedCarrierId) {
            // Keeps the point; shows the list again, or loads it if the widget has none
            activateWidget();
            return true;
        }
        checkedCarrierId = carrierId;
        $('.gk-pickup-widget').each(function () {
            resetWidget($(this));
        });
        deletePickupPoint();
        updatePickupValidity();
        return true;
    });

    if (window.prestashop && typeof window.prestashop.on === 'function') {
        window.prestashop.on('updatedDeliveryForm', () => {
            const form = document.getElementById('js-delivery');
            if (form) {
                form.gkValidationBound = false;
            }
            bindDeliveryValidation();
            // Lets PS finish injecting the carrier extra content
            setTimeout(activateWidget, 50);
        });

        // OPC: the carrier list was re-rendered (address change) or a carrier was picked. Both
        // fire together after a refresh - the timer merges them into one search.
        let opcRefreshTimer = null;
        const scheduleOpcRefresh = () => {
            clearTimeout(opcRefreshTimer);
            opcRefreshTimer = setTimeout(() => refreshOpcDeliveryAddress().then(activateWidget), 50);
        };
        window.prestashop.on('opcCarriersUpdated', scheduleOpcRefresh);
        window.prestashop.on('opcCarrierSelected', scheduleOpcRefresh);
    }

    // Unlocks the delivery step continue button after a pickup point is saved
    function enableCheckoutStep() {
        $('#checkout-delivery-step .content').show();
        $('button[name="confirmDeliveryOption"]').prop('disabled', false).removeClass('disabled');
    }

    $(() => {
        document.addEventListener('click', onOpcSubmit, true);
        document.addEventListener('submit', onOpcSubmit, true);
        bindDeliveryValidation();
        setTimeout(activateWidget, 50);
    });
})();
