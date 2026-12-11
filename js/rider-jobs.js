// Rider Jobs page (rider/index.php):
// 1. Every 10 seconds, ask rider/check.php if anything changed (a new offer, a shop packed...) and load the page again if so.
// 2. The countdown ring on a job offer. When it reaches 0 the page loads again and the offer goes to the next rider.
// 3. "Go online" saves the phone's location once (only if the rider allows it), to get the nearest jobs.
(function () {
    var page = document.querySelector('.rider-page[data-state]');
    if (!page) {
        return;
    }

    // 1. Check for changes
    setInterval(function () {
        fetch(page.dataset.checkUrl, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                return response.ok ? response.text() : null;
            })
            .then(function (state) {
                if (state && state.trim() !== page.dataset.state) {
                    location.reload();
                }
            })
            .catch(function () {
                // No internet for a moment: try again next time
            });
    }, 10000);

    // 2. Countdown ring
    var timer = document.querySelector('.offer-timer');
    if (timer) {
        var left = parseInt(timer.dataset.seconds, 10);
        var total = parseInt(timer.dataset.total, 10);
        var bar = timer.querySelector('.timer-bar');
        var text = timer.querySelector('.timer-text');
        var length = 2 * Math.PI * 26;   // the circle's radius is 26
        bar.style.strokeDasharray = length;

        var tick = function () {
            text.textContent = Math.max(left, 0);
            bar.style.strokeDashoffset = length * (1 - Math.max(left, 0) / total);
            if (left <= 10) {
                timer.classList.add('ending');
            }
            if (left <= 0) {
                location.reload();
                return;
            }
            left--;
            setTimeout(tick, 1000);
        };
        tick();
    }

    // 3. Go online with the phone's location
    var goOnline = document.querySelector('form.go-online');
    if (goOnline && navigator.geolocation) {
        goOnline.addEventListener('submit', function (event) {
            if (goOnline.dataset.asked) {
                return;   // already asked: send the form as it is
            }
            event.preventDefault();
            goOnline.dataset.asked = 'yes';
            goOnline.querySelector('button').textContent = 'Going online…';

            navigator.geolocation.getCurrentPosition(function (position) {
                goOnline.elements.latitude.value = position.coords.latitude.toFixed(6);
                goOnline.elements.longitude.value = position.coords.longitude.toFixed(6);
                goOnline.submit();
            }, function () {
                goOnline.submit();   // not allowed or not found: go online without it
            }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 });
        });
    }
})();
