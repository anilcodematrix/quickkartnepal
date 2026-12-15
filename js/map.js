// Maps, made with Leaflet (leafletjs.com) and OpenStreetMap. Both are free and need no key.
// Leaflet itself is loaded by includes/map-scripts.php, before this file.
//
// Two kinds of map:
// 1. Pick a spot (includes/map-picker.php): click the map, drag the pin, "Use my location"
//    or search for a place. The spot is written into the hidden latitude / longitude inputs.
// 2. Show spots (class "map-show"): shops, the delivery spot and the rider, from data-points.
(function () {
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
})();
