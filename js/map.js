// Maps, made with Leaflet (leafletjs.com) and OpenStreetMap. Both are free, no key needed.
// Leaflet itself is loaded by includes/map-scripts.php, before this file.
//
// Two kinds of map:
// 1. Pick a spot (includes/map-picker.php): click the map, drag the pin, "Use my location"
//    or search for a place. The spot is written into the hidden latitude / longitude inputs.
// 2. Show spots (class "map-show"): shops, the delivery spot and the rider, from data-points.
// 3. Shops near you (class "map-near", customer dashboard): the shops with pins that show open / closed,
//    linked to the shop list next to the map.
(function () {
    // The map pictures come from OpenStreetMap. Their name must be shown on the map.
    var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var CREDIT = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
    var COLOURS = { S: 'green', H: 'red', R: 'blue' };   // S = shop, H = home (delivery spot), R = rider

    function newMap(box, lat, lng, zoom) {
        var map = L.map(box, { scrollWheelZoom: false }).setView([lat, lng], zoom);
        L.tileLayer(TILES, { maxZoom: 19, attribution: CREDIT }).addTo(map);
        return map;
    }

    // A round pin with a letter on it. The middle of the circle is the spot.
    function pin(letter) {
        return L.divIcon({
            className: 'map-pin pin-' + (COLOURS[letter] || 'green'),
            html: '<span>' + letter + '</span>',
            iconSize: [30, 30],
            iconAnchor: [15, 15],
            popupAnchor: [0, -14]
        });
    }

    // ---------- 1. Pick a spot ----------
    function pickSpot(picker) {
        var box = picker.querySelector('.map-pick');
        var latInput = picker.querySelector('input[name="latitude"]');
        var lngInput = picker.querySelector('input[name="longitude"]');
        var message = picker.querySelector('.map-message');
        // Optional: a select with the delivery distance in km, shown as a circle round the pin
        var kmInput = box.dataset.kmInput ? document.getElementById(box.dataset.kmInput) : null;

        var hasSpot = latInput.value !== '' && lngInput.value !== '';
        var map = hasSpot
            ? newMap(box, latInput.value, lngInput.value, 16)
            : newMap(box, box.dataset.startLat, box.dataset.startLng, 14);
        var marker = null;
        var circle = null;

        function say(text, isError) {
            message.textContent = text;
            message.classList.toggle('error', !!isError);
        }

        function drawCircle() {
            if (!kmInput || !marker) {
                return;
            }
            var metres = parseFloat(kmInput.value) * 1000;
            if (circle) {
                circle.setLatLng(marker.getLatLng()).setRadius(metres);
            } else {
                circle = L.circle(marker.getLatLng(), { radius: metres, color: '#12803F', weight: 1, fillOpacity: 0.08 }).addTo(map);
            }
        }

        function setSpot(latlng, moveMap) {
            if (marker) {
                marker.setLatLng(latlng);
            } else {
                marker = L.marker(latlng, { icon: pin(box.dataset.letter), draggable: true }).addTo(map);
                marker.on('dragend', function () {
                    setSpot(marker.getLatLng(), false);
                });
            }

            latInput.value = latlng.lat.toFixed(6);
            lngInput.value = latlng.lng.toFixed(6);
            drawCircle();

            if (moveMap) {
                map.setView(latlng, 16);
            }
            say('Pin saved at ' + latInput.value + ', ' + lngInput.value + '. Drag it if it is not exactly right.');
        }

        if (hasSpot) {
            setSpot(L.latLng(latInput.value, lngInput.value), false);
        }

        map.on('click', function (event) {
            setSpot(event.latlng, false);
        });

        if (kmInput) {
            kmInput.addEventListener('change', function () {
                drawCircle();
                if (circle) {
                    map.fitBounds(circle.getBounds());
                }
            });
        }

        // "Use my location": the browser asks the person first. Works on localhost and https sites.
        var mine = picker.querySelector('.map-mine');
        mine.addEventListener('click', function () {
            if (!navigator.geolocation) {
                say('This browser can\'t find your location. Click your spot on the map instead.', true);
                return;
            }
            mine.disabled = true;
            say('Finding your location…');
            navigator.geolocation.getCurrentPosition(function (position) {
                mine.disabled = false;
                setSpot(L.latLng(position.coords.latitude, position.coords.longitude), true);
            }, function () {
                mine.disabled = false;
                say('Could not get your location. Click your spot on the map instead.', true);
            }, { enableHighAccuracy: true, timeout: 15000 });
        });

        // Search a place by name, with OpenStreetMap's free search (Nominatim). One search for each click.
        var searchText = picker.querySelector('.map-search-text');
        var searchButton = picker.querySelector('.map-search');

        function search() {
            var words = searchText.value.trim();
            if (words === '') {
                return;
            }
            say('Searching…');
            fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=np&q=' + encodeURIComponent(words))
                .then(function (response) { return response.json(); })
                .then(function (places) {
                    if (!places.length) {
                        say('No place found for "' + words + '". Try a bigger place, like "Tokha", then click your spot.', true);
                        return;
                    }
                    map.setView([places[0].lat, places[0].lon], 16);
                    say('Found it. Now click your exact spot on the map.');
                })
                .catch(function () {
                    say('Search is not working now. Move the map and click your spot instead.', true);
                });
        }

        searchButton.addEventListener('click', search);
        // Enter in the search box searches, instead of sending the whole form
        searchText.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                search();
            }
        });
    }

    // ---------- 2. Show spots ----------
    // data-points: a list of {lat, lng, letter, label, link}. Letter S, H or R is a pin; "dot" is a small red dot.
    // data-line="1": draw a dashed line through the spots in order (the trip).
    function showSpots(box) {
        var points = JSON.parse(box.dataset.points);
        if (!points.length) {
            return;
        }

        var map = newMap(box, points[0].lat, points[0].lng, 15);
        var spots = [];

        points.forEach(function (point) {
            // letter "dot": a see-through red dot (many dots in one place look darker: where orders come from)
            if (point.letter === 'dot') {
                L.circleMarker([point.lat, point.lng], { radius: 8, stroke: false, fillColor: '#DC143C', fillOpacity: 0.3 })
                    .addTo(map).bindTooltip(point.label);
                spots.push([point.lat, point.lng]);
                return;
            }

            var marker = L.marker([point.lat, point.lng], { icon: pin(point.letter) }).addTo(map);

            // The label is made with textContent, so a shop name can't add HTML to the page
            var label = document.createElement(point.link ? 'a' : 'span');
            label.textContent = point.label;
            if (point.link) {
                label.href = point.link;
            }
            marker.bindPopup(label);
            marker.bindTooltip(point.label, { direction: 'top', offset: [0, -14] });
            spots.push([point.lat, point.lng]);
        });

        if (box.dataset.line && spots.length > 1) {
            L.polyline(spots, { color: '#2563EB', weight: 3, dashArray: '6 8' }).addTo(map);
        }
        if (spots.length > 1) {
            map.fitBounds(spots, { padding: [36, 36], maxZoom: 16 });
        }

        // Other scripts (js/rider-location.js) can add to this map
        box.leafletMap = map;
    }

    // ---------- 3. Shops near you ----------
    // data-you: {lat, lng, label} (the customer's delivery spot).
    // data-shops: a list of {id, name, initials, lat, lng, km, minutes, radius, open, delivers, link}.
    // Each shop card in the list next to the map has data-shop="id". Pointing at a card shows that shop
    // on the map: how far it delivers (a circle) and a line to you with the distance. Clicking a pin
    // opens a small card with "Open shop" and lights up the shop in the list.
    function nearShops(box) {
        var you = JSON.parse(box.dataset.you);
        var shops = JSON.parse(box.dataset.shops);
        var wrap = box.parentNode;
        var map = newMap(box, you.lat, you.lng, 14);
        map.zoomControl.setPosition('bottomright');

        // You: a red dot with a soft ring that grows and fades
        var youPin = L.divIcon({
            className: 'near-you',
            html: '<span class="near-ring"></span><span class="near-dot"></span>',
            iconSize: [22, 22],
            iconAnchor: [11, 11]
        });
        L.marker([you.lat, you.lng], { icon: youPin, zIndexOffset: 1000 })
            .addTo(map)
            .bindTooltip(textBox('span', you.label), { direction: 'top', offset: [0, -12] });

        var markers = {};
        var byId = {};
        var area = null;
        var line = null;
        var allSpots = [[you.lat, you.lng]];
        var deliverSpots = [[you.lat, you.lng]];

        shops.forEach(function (shop) {
            // green = open and delivers to you, grey = closed, light grey = too far
            var state = !shop.delivers ? 'far' : (shop.open ? 'open' : 'closed');
            var icon = L.divIcon({
                className: 'near-pin near-' + state,
                html: '<span><b>' + shop.initials.replace(/[<>&"]/g, '') + '</b></span>',
                iconSize: [36, 36],
                iconAnchor: [18, 44],
                popupAnchor: [0, -40]
            });
            var marker = L.marker([shop.lat, shop.lng], { icon: icon }).addTo(map);
            marker.bindTooltip(textBox('span', shop.name), { direction: 'top', offset: [0, -42] });
            // autoPanPaddingTopLeft: the map moves so the card opens below the spot box and "Show all"
            marker.bindPopup(shopCard(shop, state), { closeButton: false, minWidth: 200, autoPanPaddingTopLeft: [10, 70] });
            marker.on('click', function () {
                pickShop(shop.id);
            });
            marker.on('popupclose', function () {
                clearShop();
            });

            markers[shop.id] = marker;
            byId[shop.id] = shop;
            allSpots.push([shop.lat, shop.lng]);
            if (shop.delivers) {
                deliverSpots.push([shop.lat, shop.lng]);
            }
        });

        // Start with you and the shops that deliver to you (all shops if none do)
        function showAll() {
            var spots = deliverSpots.length > 1 ? deliverSpots : allSpots;
            if (spots.length > 1) {
                // More room at the top, where the spot box and "Show all" sit over the map
                map.fitBounds(spots, { paddingTopLeft: [40, 80], paddingBottomRight: [40, 40], maxZoom: 15 });
            } else {
                map.setView(spots[0], 14);
            }
        }
        showAll();

        // Show one shop: its delivery circle, a dashed line to you, and its card in the list lit up
        function pickShop(id) {
            var shop = byId[id];
            clearShop();
            area = L.circle([shop.lat, shop.lng], {
                radius: shop.radius * 1000,
                color: shop.delivers ? '#12803F' : '#9CA3AF',
                weight: 1.5,
                dashArray: '4 6',
                fillOpacity: 0.07,
                interactive: false
            }).addTo(map);
            line = L.polyline([[you.lat, you.lng], [shop.lat, shop.lng]], {
                color: '#073B1F',
                weight: 2.5,
                dashArray: '6 8',
                interactive: false
            }).addTo(map);
            line.bindTooltip(shop.km + ' · about ' + shop.minutes + ' min', {
                permanent: true,
                direction: 'center',
                className: 'near-line-label'
            });

            // The shop is outside the part of the map on screen: move the map so you and the shop both show
            if (!map.getBounds().contains([shop.lat, shop.lng])) {
                map.fitBounds([[you.lat, you.lng], [shop.lat, shop.lng]], { paddingTopLeft: [40, 80], paddingBottomRight: [40, 40], maxZoom: 15 });
            }

            markers[id].getElement().classList.add('near-picked');
            document.querySelectorAll('[data-shop="' + id + '"]').forEach(function (card) {
                card.classList.add('picked');
            });
        }

        function clearShop() {
            if (area) {
                map.removeLayer(area);
                map.removeLayer(line);
                area = null;
                line = null;
            }
            document.querySelectorAll('.near-picked').forEach(function (pinBox) {
                pinBox.classList.remove('near-picked');
            });
            document.querySelectorAll('[data-shop].picked').forEach(function (card) {
                card.classList.remove('picked');
            });
        }

        // Pointing at a shop card (or moving to it with the Tab key) shows it on the map
        document.querySelectorAll('.near-list [data-shop]').forEach(function (card) {
            var id = card.dataset.shop;
            if (!byId[id]) {
                return;
            }
            card.addEventListener('mouseenter', function () { pickShop(id); });
            card.addEventListener('focus', function () { pickShop(id); });
            card.addEventListener('mouseleave', clearShop);
            card.addEventListener('blur', clearShop);
        });

        var allButton = wrap.querySelector('.near-all');
        if (allButton) {
            allButton.addEventListener('click', function () {
                map.closePopup();
                clearShop();
                showAll();
            });
        }
    }

    // An element with text in it. textContent keeps a name like "<b>" as plain text, not HTML.
    function textBox(tag, text) {
        var element = document.createElement(tag);
        element.textContent = text;
        return element;
    }

    // The small card that opens from a shop's pin
    function shopCard(shop, state) {
        var card = textBox('div', '');
        card.className = 'near-pop';
        card.appendChild(textBox('strong', shop.name));

        var status = textBox('span', state === 'far' ? 'Too far to deliver to you' : (shop.open ? 'Open now' : 'Closed now'));
        status.className = 'near-pop-status near-pop-' + state;
        card.appendChild(status);
        card.appendChild(textBox('small', shop.km + ' away · about ' + shop.minutes + ' min'));

        var link = textBox('a', 'Open shop →');
        link.href = shop.link;
        link.className = 'near-pop-btn';
        card.appendChild(link);
        return card;
    }

    // No internet: Leaflet did not load, so say so in each map box instead of showing an empty box
    if (typeof L === 'undefined') {
        document.querySelectorAll('.map').forEach(function (box) {
            box.textContent = 'The map could not load. Check the internet connection and reload the page.';
            box.classList.add('map-failed');
        });
        return;
    }

    window.mapPin = pin;
    document.querySelectorAll('.map-picker').forEach(pickSpot);
    document.querySelectorAll('.map-show').forEach(showSpots);
    document.querySelectorAll('.map-near').forEach(nearShops);
})();
