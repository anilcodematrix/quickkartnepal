// Tilts the basket scene a little when the mouse moves over its area,
// so the floating things look like they are in 3D.
// The area has data-tilt on it (the green side of login / sign up, the top of the home page).

var area = document.querySelector('[data-tilt]');
var scene = area ? area.querySelector('.scene') : null;
var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (area && scene && !reduceMotion) {
    area.addEventListener('mousemove', function (event) {
        var box = area.getBoundingClientRect();

        // From -0.5 (left / top edge) to 0.5 (right / bottom edge)
        var x = (event.clientX - box.left) / box.width - 0.5;
        var y = (event.clientY - box.top) / box.height - 0.5;

        scene.style.transform = 'rotateY(' + (x * 16) + 'deg) rotateX(' + (-y * 12) + 'deg)';
    });

    area.addEventListener('mouseleave', function () {
        scene.style.transform = '';
    });
}
