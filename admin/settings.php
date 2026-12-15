<?php
// Admin settings: fees, commission, rider pay, job offers and stock warnings (the list is SETTINGS in includes/helpers.php).
// A change is saved in the settings table and used straight away on every page.
// New numbers only count for new orders: each order keeps the fee, commission and rider pay it was made with.
// Saving needs the admin's password again, so nobody can change money settings on a computer left logged in.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

// The numbers in use now
$values = [];
foreach (SETTINGS as $name => $setting) {
    $values[$name] = (string) constant(strtoupper($name));
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (SETTINGS as $name => [$label, $default, $min, $max, $unit]) {
        $value = trim($_POST[$name] ?? '');
        $values[$name] = $value;
        if (!ctype_digit($value) || $value < $min || $value > $max) {
            $errors[] = $label . ' must be a whole number from ' . number_format($min) . ' to ' . number_format($max) . ' ' . $unit . '.';
        }
    }

    $stmt = mysqli_prepare($conn, 'SELECT password FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
    mysqli_stmt_execute($stmt);
    $hash = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

    if (!tokenOk()) {
        $errors[] = 'Please try again.';
    } elseif (!$hash || !password_verify($_POST['password'] ?? '', $hash)) {
        $errors[] = 'Your password is wrong. Type your admin password to save.';
    }

    if (!$errors) {
        $changes = [];
        foreach (SETTINGS as $name => $setting) {
            $old = (string) constant(strtoupper($name));
            $new = (string) (int) $values[$name];
            if ($old !== $new) {
                $stmt = mysqli_prepare($conn, 'INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
                mysqli_stmt_bind_param($stmt, 'ss', $name, $new);
                mysqli_stmt_execute($stmt);
                $changes[] = $setting[0] . ': ' . $old . ' → ' . $new;
            }
        }

        if ($changes) {
            auditLog($conn, $user['user_id'], 'settings changed', implode('; ', $changes));
            flash('Saved: ' . implode('; ', $changes) . '.');
        } else {
            flash('Nothing changed.');
        }
        header('Location: settings.php');
        exit;
    }
}

$groups = [
    'Money' => ['commission_percent', 'delivery_fee', 'free_delivery_from'],
    'Riders' => ['rider_earning', 'rider_extra_shop', 'offer_seconds', 'max_offers'],
    'Shops' => ['low_stock', 'low_stock_grams', 'near_expiry_days'],
];

$page = 'admin/settings.php';
$title = 'Settings';
$subtitle = 'Fees, commission, rider pay and warnings. New numbers are used for new orders.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <div class="panel-grid">
            <form method="post" action="settings.php" class="box form settings-form">
                <?= tokenField() ?>
                <?php foreach ($errors as $error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>

                <?php foreach ($groups as $group => $names): ?>
                    <h2 class="form-section"><?= $group ?></h2>
                    <div class="settings-grid">
                        <?php foreach ($names as $name): ?>
                            <?php [$label, $default, $min, $max, $unit] = SETTINGS[$name]; ?>
                            <div>
                                <label for="<?= $name ?>"><?= htmlspecialchars($label) ?></label>
                                <div class="unit-input">
                                    <input type="number" name="<?= $name ?>" id="<?= $name ?>" value="<?= htmlspecialchars($values[$name]) ?>" min="<?= $min ?>" max="<?= $max ?>" required>
                                    <span><?= $unit ?></span>
                                </div>
                                <small class="muted">Usual: <?= number_format($default) ?> <?= $unit ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <h2 class="form-section">Confirm</h2>
                <label for="password">Your admin password</label>
                <input type="password" name="password" id="password" autocomplete="current-password" required>
                <button type="submit" class="btn btn-green">Save settings</button>
            </form>

            <aside>
                <section class="box">
                    <h2>How it works</h2>
                    <ul class="plain-list">
                        <li>Each order keeps the delivery fee, commission and rider pay it was placed with, so changing them now does not change old orders or payouts.</li>
                        <li>Free delivery: when the items cost at least that much, the customer pays no delivery fee.</li>
                        <li>A rider earns the delivery pay, plus the extra for each more shop in the same order.</li>
                        <li>A job is offered to one rider at a time for the seconds you set. After the number of riders you set say no, it shows on the Overview for you to give by hand.</li>
                        <li>Every change is written in the <a href="audit.php">audit log</a>.</li>
                    </ul>
                </section>
                <section class="box">
                    <h2>Fixed in the code</h2>
                    <p class="bill-line"><span>Weights for vegetables and fruits</span> <strong><?= implode(', ', array_map('weightLabel', WEIGHTS)) ?></strong></p>
                    <p class="bill-line"><span>Categories</span> <strong><?= count(CATEGORIES) ?></strong></p>
                    <p class="note">These are in includes/helpers.php.</p>
                </section>
            </aside>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
