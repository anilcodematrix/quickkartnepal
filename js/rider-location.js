// Live location for the rider's job. Nothing is sent until the rider presses "Allow".
// Then the phone's location goes to rider/location.php every 15 seconds while the rider has this order.
// The customer and the shops see it on their map.
// The panel has 3 states: asking (Allow / Not now), sharing (green bar with Stop), and "not now" (a small link to ask again).
(function () {
    var panel = document.querySelector('.share-location');
    if (!panel) {
        return;
    }

    var orderId = panel.dataset.order;
    // Remembered on this phone, so sharing goes on after the page loads again
    var key = 'share-location-' + orderId;
    var laterKey = 'share-later-' + orderId;
    var state = panel.querySelector('.share-state');
    var watchId = null;
    var lastSent = 0;
    var marker = null;

    function remember(name, value) {
        try {
            if (value) {
                localStorage.setItem(name, value);
            } else {
                localStorage.removeItem(name);
            }
        } catch (e) {
            // Private window: it is just not remembered
        }
    }

    function remembered(name) {
        try {
            return localStorage.getItem(name);
        } catch (e) {
            return null;
        }
    }

    // The blue "R" pin on the rider's own map
    function showOnMap(lat, lng) {
        var box = document.querySelector('.map-show');
        if (!box || !box.leafletMap) {
            return;
        }
        if (marker) {
            marker.setLatLng([lat, lng]);
        } else {
            marker = L.marker([lat, lng], { icon: window.mapPin('R') }).addTo(box.leafletMap).bindTooltip('You');
        }
    }

    function send(position) {
        var lat = position.coords.latitude;
        var lng = position.coords.longitude;
        showOnMap(lat, lng);

        if (Date.now() - lastSent < 15000) {
            return;   // every 15 seconds is enough
        }
        lastSent = Date.now();

        var data = new FormData();
        data.append('token', panel.querySelector('input[name="token"]').value);
        data.append('order_id', orderId);
        data.append('latitude', lat.toFixed(6));
        data.append('longitude', lng.toFixed(6));

        fetch(panel.dataset.url, { method: 'POST', body: data })
            .then(function (response) {
                state.textContent = response.ok
                    ? 'Sharing live location · sent ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
                    : 'Could not send your location. Trying again…';
            })
            .catch(function () {
                state.textContent = 'No internet. Trying again…';
            });
    }

    function start() {
        if (!navigator.geolocation) {
            panel.classList.add('later');
            panel.querySelector('.share-again').textContent = 'This phone can\'t share its location.';
            return;
        }
        remember(key, 'yes');
        remember(laterKey, null);
        panel.classList.add('on');
        panel.classList.remove('later');
        state.textContent = 'Finding your location…';
        watchId = navigator.geolocation.watchPosition(send, function () {
            state.textContent = 'Location is blocked. Allow it for this site in the browser settings.';
        }, { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 });
    }

    function stop() {
        remember(key, null);
        remember(laterKey, 'yes');
        panel.classList.remove('on');
        panel.classList.add('later');
        if (watchId !== null) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
    }

    panel.querySelector('.share-start').addEventListener('click', start);
    panel.querySelector('.share-again').addEventListener('click', start);
    panel.querySelector('.share-stop').addEventListener('click', stop);
    panel.querySelector('.share-later').addEventListener('click', function () {
        remember(laterKey, 'yes');
        panel.classList.add('later');
    });

    if (remembered(key) === 'yes') {
        start();
    } else if (remembered(laterKey) === 'yes') {
        panel.classList.add('later');
    }
})();
