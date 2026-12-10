// Live location for the rider page. Nothing is sent until the rider presses "Allow".
// Then the phone's location goes to rider/location.php every 15 seconds while the rider has this order.
// The customer and the shops see it on their map. "Stop sharing" stops it.
(function () {
    var panel = document.querySelector('.share-location');
    if (!panel) {
        return;
    }

    var orderId = panel.dataset.order;
    // Remembered on this phone, so sharing goes on after the page reloads (every 30 seconds)
    var key = 'share-location-' + orderId;
    var state = panel.querySelector('.share-state');
    var watchId = null;
    var lastSent = 0;
    var marker = null;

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
                    ? 'Sharing your live location · last sent ' + new Date().toLocaleTimeString()
                    : 'Could not send your location. Trying again…';
            })
            .catch(function () {
                state.textContent = 'No internet. Trying again…';
            });
    }

    function start() {
        if (!navigator.geolocation) {
            state.textContent = 'This phone can\'t share its location.';
            return;
        }
        localStorage.setItem(key, 'yes');
        panel.classList.add('on');
        state.textContent = 'Finding your location…';
        watchId = navigator.geolocation.watchPosition(send, function () {
            state.textContent = 'Location is blocked. Allow it for this site in the browser settings.';
        }, { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 });
    }

    function stop() {
        localStorage.removeItem(key);
        panel.classList.remove('on');
        if (watchId !== null) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
        state.textContent = 'Not sharing your location.';
    }

    panel.querySelector('.share-start').addEventListener('click', start);
    panel.querySelector('.share-stop').addEventListener('click', stop);

    if (localStorage.getItem(key) === 'yes') {
        start();
    }
})();
