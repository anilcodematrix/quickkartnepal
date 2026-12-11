<?php
// Leaflet (the map library) from unpkg.com, then our js/map.js.
// Include it at the end of a page that has a map.
// integrity: the browser checks that the files really are Leaflet 1.9.4, not changed by anyone.
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="<?= asset('js/map.js') ?>"></script>
