// Shows a small box with the numbers when you move over (or tap) a part of a chart.
// Any element with a data-tip="..." attribute gets this box.
(function () {
    var tip = document.createElement('div');
    tip.className = 'chart-tip';
    tip.hidden = true;
    document.body.appendChild(tip);

    function show(event) {
        var target = event.target.closest('[data-tip]');
        if (!target) {
            tip.hidden = true;
            return;
        }
        tip.textContent = target.getAttribute('data-tip');
        tip.hidden = false;

        // Keep the box inside the window
        var x = event.clientX + 14;
        var y = event.clientY + 14;
        if (x + tip.offsetWidth > window.innerWidth - 8) {
            x = event.clientX - tip.offsetWidth - 14;
        }
        if (y + tip.offsetHeight > window.innerHeight - 8) {
            y = event.clientY - tip.offsetHeight - 14;
        }
        tip.style.left = x + 'px';
        tip.style.top = y + 'px';
    }

    document.addEventListener('mousemove', show);
    document.addEventListener('click', show);
    window.addEventListener('scroll', function () {
        tip.hidden = true;
    });
})();
