<?php
// The end of every admin page. Loads the map and chart scripts when the page has a map or a chart:
// set $hasMap or $hasChart to true before including this.
?>
    </main>

</div>
<?php if (!empty($hasMap)): ?>
    <?php include __DIR__ . '/map-scripts.php'; ?>
<?php endif; ?>
<?php if (!empty($hasChart)): ?>
    <script src="<?= asset('js/charts.js') ?>"></script>
<?php endif; ?>
</body>
</html>
