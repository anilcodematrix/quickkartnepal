<?php
// A map to pick a spot, inside a form. Used by vendor/shop.php, customer/location.php and customer/checkout.php.
// The form then sends "latitude" and "longitude".
// Needs: $pickLat and $pickLng (the spot now, or '' if there is none yet) and $pickLetter ('S' for a shop, 'H' for home).
// Optional: $pickKmInput, the id of a select with the delivery distance in km (drawn as a circle).
?>
<div class="map-picker">
    <div class="map-tools">
        <input type="text" class="map-search-text" placeholder="Search a place, like Tokha Chandeshwori" aria-label="Search a place">
        <button type="button" class="btn btn-outline map-search">Find</button>
        <button type="button" class="btn btn-outline map-mine">Use my location</button>
    </div>

    <div class="map map-pick" data-letter="<?= $pickLetter ?>" data-start-lat="<?= DEFAULT_LAT ?>" data-start-lng="<?= DEFAULT_LNG ?>"
         data-km-input="<?= $pickKmInput ?? '' ?>"></div>

    <input type="hidden" name="latitude" value="<?= htmlspecialchars((string) $pickLat) ?>">
    <input type="hidden" name="longitude" value="<?= htmlspecialchars((string) $pickLng) ?>">

    <p class="map-message note">
        <?= (string) $pickLat === '' ? 'Click the map to put the pin on the exact spot. You can drag it after.' : 'Drag the pin, or click the map, to change the spot.' ?>
    </p>
</div>
