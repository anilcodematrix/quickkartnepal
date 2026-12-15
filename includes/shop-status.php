<?php
// The approval steps of a shop, shown to its vendor (vendor/index.php and vendor/shop.php). Needs $shop.
// Nothing is shown once the shop is approved.
if ($shop && $shop['status'] === 'rejected'): ?>
    <div class="msg error shop-status">
        <strong>QuickKart did not approve your shop.</strong>
        <?php if ($shop['admin_note']): ?> They said: "<?= htmlspecialchars($shop['admin_note']) ?>".<?php endif; ?>
        Customers can't see it. Fix it on <a href="<?= BASE_URL ?>vendor/shop.php">My shop</a> and press "Save details" to send it again.
    </div>
<?php elseif ($shop && $shop['status'] === 'waiting'): ?>
    <div class="box shop-status waiting">
        <strong>QuickKart is checking your shop</strong>
        <ol class="status-steps">
            <li class="done">Shop made</li>
            <li class="<?= $shop['latitude'] !== null ? 'done' : 'current' ?>">On the map</li>
            <li class="<?= $shop['latitude'] !== null ? 'current' : '' ?>">QuickKart checks</li>
            <li>Customers see it</li>
        </ol>
        <p class="note">You can add your products now. Customers will see your shop as soon as it is approved<?= $shop['latitude'] === null ? ', after you put it on the map' : '' ?>.</p>
    </div>
<?php endif; ?>
