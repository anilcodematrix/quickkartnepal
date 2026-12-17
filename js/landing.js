// Home page (index.php):
// 1. The top bar gets a soft shadow once the page is scrolled down.
// 2. Boxes with the "reveal" class slide in when they come onto the screen (css/landing.css).

var topBar = document.querySelector('.nav');

function updateTopBar() {
    topBar.classList.toggle('scrolled', window.scrollY > 8);
}

updateTopBar();
window.addEventListener('scroll', updateTopBar, { passive: true });

var boxes = document.querySelectorAll('.reveal');

if ('IntersectionObserver' in window) {
    var watcher = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('shown');
                watcher.unobserve(entry.target);   // it only needs to slide in once
            }
        });
    }, { rootMargin: '0px 0px -40px 0px' });

    boxes.forEach(function (box) {
        watcher.observe(box);
    });
} else {
    // Very old browser: just show everything
    boxes.forEach(function (box) {
        box.classList.add('shown');
    });
}
