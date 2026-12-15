<?php
// Rider account.
// A new rider (or one whose documents were rejected) becomes a rider in 4 steps:
//   1. You: name, mobile number and a photo (customers see who is coming)
//   2. Vehicle: motorbike, scooter or bicycle, bike number and licence number
//   3. Documents: photos of the citizenship card, driving licence and bike blue book
//   4. Payouts: where QuickKart sends money, and the location promise. Then "Send to QuickKart".
// Each step is saved when the rider presses Next, so nothing is lost.
// While QuickKart checks it, and after it is approved, the details are shown but can't be changed here.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';
require_once __DIR__ . '/../includes/avatar.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];
$rider = riderProfile($conn, $riderId);
$canEdit = in_array($rider['status'], ['new', 'rejected']);
$done = riderStepsDone($user, $rider);

// The step to show: the one asked for, or the first one that is not finished
$step = (int) ($_GET['step'] ?? 0);
if (!isset(RIDER_STEPS[$step])) {
    $step = (int) (array_search(false, $done, true) ?: 4);
}

$errors = [];
$values = array_merge($rider, ['name' => $user['name'], 'phone' => $user['phone']]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $step = (int) ($_POST['step'] ?? 1);

    if (!tokenOk()) {
        $errors[] = 'Please try again.';

    // ---------- 1. You ----------
    } elseif ($step === 1) {
        $values['name'] = trim($_POST['name'] ?? '');
        $values['phone'] = trim($_POST['phone'] ?? '');

        if ($values['name'] === '' || mb_strlen($values['name']) > 100) {
            $errors[] = 'Please type your full name.';
        }
        if (!preg_match('/^9\d{9}$/', $values['phone'])) {
            $errors[] = 'Please type your 10 digit mobile number, like 98XXXXXXXX. Customers and shops call you on it.';
        }

        // Name and number are saved even if the photo is still missing
        if (!$errors) {
            $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'ssi', $values['name'], $values['phone'], $riderId);
            mysqli_stmt_execute($stmt);
            $_SESSION['name'] = $values['name'];
            $user['name'] = $values['name'];
            $user['phone'] = $values['phone'];
        }

        [$path, $error] = savePhoto($_FILES['photo'] ?? null, 'profile', 'user_' . $riderId);
        if ($error) {
            $errors[] = 'Photo: ' . $error;
        } elseif ($path) {
            deleteUpload($user['photo']);
            $stmt = mysqli_prepare($conn, 'UPDATE users SET photo = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $path, $riderId);
            mysqli_stmt_execute($stmt);
            $user['photo'] = $path;
        }
        if (!$user['photo'] && !$error) {
            $errors[] = 'Please add a photo of your face, so customers know who is coming.';
        }

    // ---------- 2. Vehicle ----------
    } elseif ($step === 2) {
        $values['vehicle'] = $_POST['vehicle'] ?? '';
        $values['vehicle_number'] = strtoupper(trim(preg_replace('/\s+/', ' ', $_POST['vehicle_number'] ?? '')));
        $values['licence_number'] = trim($_POST['licence_number'] ?? '');
        $bicycle = $values['vehicle'] === 'bicycle';

        if (!isset(VEHICLES[$values['vehicle']])) {
            $errors[] = 'Please choose your vehicle.';
        }
        if (!$bicycle && !preg_match('/^[A-Z0-9][A-Z0-9 -]{3,19}$/', $values['vehicle_number'])) {
            $errors[] = 'Please type your bike number, like BA 12 PA 3456.';
        }
        if (!$bicycle && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \/-]{4,29}$/', $values['licence_number'])) {
            $errors[] = 'Please type your driving licence number.';
        }

        if (!$errors) {
            $vehicleNumber = $values['vehicle_number'] === '' ? null : $values['vehicle_number'];
            $licence = $values['licence_number'] === '' ? null : $values['licence_number'];
            $stmt = mysqli_prepare($conn, 'UPDATE riders SET vehicle = ?, vehicle_number = ?, licence_number = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sssi', $values['vehicle'], $vehicleNumber, $licence, $riderId);
            mysqli_stmt_execute($stmt);
        }

    // ---------- 3. Documents ----------
    } elseif ($step === 3) {
        // Each new photo is saved straight away, so a mistake in another box does not mean choosing it again
        riderDocumentsFolder();
        foreach (RIDER_DOCUMENTS as $column => $label) {
            [$path, $error] = savePhoto($_FILES[$column] ?? null, 'riders', 'rider_' . $riderId . '_' . explode('_', $column)[0]);
            if ($error) {
                $errors[] = $label . ': ' . $error;
            } elseif ($path) {
                deleteUpload($rider[$column]);
                $stmt = mysqli_prepare($conn, "UPDATE riders SET $column = ? WHERE user_id = ?");
                mysqli_stmt_bind_param($stmt, 'si', $path, $riderId);
                mysqli_stmt_execute($stmt);
                $rider[$column] = $path;
            }
        }
        foreach (neededDocuments($rider['vehicle']) as $column => $label) {
            if (!$rider[$column]) {
                $errors[] = 'Please add a photo of your ' . strtolower($label) . '.';
            }
        }

    // ---------- 4. Payouts, then send ----------
    } elseif ($step === 4) {
        $values['payout_method'] = $_POST['payout_method'] ?? '';
        $values['payout_account'] = trim($_POST['payout_account'] ?? '');
        $values['payout_name'] = trim($_POST['payout_name'] ?? '');

        if (!isset(PAYOUT_METHODS[$values['payout_method']])) {
            $errors[] = 'Please choose how QuickKart pays you.';
        } elseif ($values['payout_method'] !== 'bank' && !preg_match('/^9\d{9}$/', $values['payout_account'])) {
            $errors[] = 'Please type the 10 digit mobile number of your ' . PAYOUT_METHODS[$values['payout_method']] . ' account.';
        } elseif ($values['payout_method'] === 'bank' && (mb_strlen($values['payout_account']) < 8 || mb_strlen($values['payout_account']) > 60)) {
            $errors[] = 'Please type the bank name and account number, like Nabil Bank, 01234567890123.';
        }
        if ($values['payout_name'] === '' || mb_strlen($values['payout_name']) > 100) {
            $errors[] = 'Please type the name on the account.';
        }
        if (empty($_POST['agree'])) {
            $errors[] = 'Please agree to share your location only while you are online or delivering.';
        }

        if (!$errors) {
            $stmt = mysqli_prepare($conn, 'UPDATE riders SET payout_method = ?, payout_account = ?, payout_name = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sssi', $values['payout_method'], $values['payout_account'], $values['payout_name'], $riderId);
            mysqli_stmt_execute($stmt);

            // Every step done? Then send it to QuickKart.
            $rider = riderProfile($conn, $riderId);
            $done = riderStepsDone($user, $rider);
            $missing = array_keys($done, false, true);

            if ($missing) {
                $errors[] = 'Please finish step ' . implode(' and ', $missing) . ' first (' . implode(', ', array_map(fn($n) => RIDER_STEPS[$n], $missing)) . ').';
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE riders SET status = 'waiting', admin_note = NULL, sent_at = NOW() WHERE user_id = ? AND status IN ('new', 'rejected')");
                mysqli_stmt_bind_param($stmt, 'i', $riderId);
                mysqli_stmt_execute($stmt);

                flash('Sent! QuickKart will check your details. You can go online after they are approved.');
                header('Location: account.php');
                exit;
            }
        }
    }

    // A step saved without problems: go to the next one
    if (!$errors && $step < 4) {
        header('Location: account.php?step=' . ($step + 1));
        exit;
    }

    // Show the form again with the newest saved values
    $done = riderStepsDone($user, $rider);
}

$statusText = [
    'new'      => ['status-grey', 'Not sent yet'],
    'waiting'  => ['status-yellow', 'Waiting for QuickKart to check'],
    'approved' => ['status-green', 'Approved' . ($rider['approved_at'] ? ' on ' . date('j M Y', strtotime($rider['approved_at'])) : '')],
    'rejected' => ['status-red', 'Not approved'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account - Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="rider-body">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <?= showFlash() ?>

        <?php if ($canEdit): ?>
            <h1 class="rider-title">Become a QuickKart rider</h1>

            <?php if ($rider['status'] === 'rejected' && $rider['admin_note']): ?>
                <p class="admin-note">QuickKart says: <?= htmlspecialchars(rtrim($rider['admin_note'], '. ')) ?>. Please fix it and send again.</p>
            <?php endif; ?>

            <ol class="wizard-steps">
                <?php foreach (RIDER_STEPS as $n => $label): ?>
                    <li class="<?= $n === $step ? 'current' : '' ?> <?= $done[$n] ? 'done' : '' ?>">
                        <a href="account.php?step=<?= $n ?>"><span><?= $done[$n] && $n !== $step ? '✓' : $n ?></span><?= $label ?></a>
                    </li>
                <?php endforeach; ?>
            </ol>

            <form method="post" action="account.php?step=<?= $step ?>" enctype="multipart/form-data" class="box form rider-form">
                <?= tokenField() ?>
                <input type="hidden" name="step" value="<?= $step ?>">
                <p class="step-count">Step <?= $step ?> of 4</p>

                <?php foreach ($errors as $error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>

                <?php if ($step === 1): ?>
                    <h2>About you</h2>
                    <div class="photo-pick">
                        <?php showAvatar($user['name'], $user['photo'], 'avatar avatar-big'); ?>
                        <div>
                            <label for="photo">Your photo <span class="optional">(a clear photo of your face)</span></label>
                            <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">
                            <p class="note">Customers see it when you bring their order. JPG, PNG or WEBP, up to 2 MB.</p>
                        </div>
                    </div>

                    <label for="name">Full name</label>
                    <input type="text" name="name" id="name" value="<?= htmlspecialchars($values['name'] ?? '') ?>" maxlength="100" required>

                    <label for="phone">Mobile number</label>
                    <input type="tel" name="phone" id="phone" value="<?= htmlspecialchars($values['phone'] ?? '') ?>" placeholder="98XXXXXXXX" maxlength="10" inputmode="numeric" required>
                    <p class="note">Customers and shops call you on this number during a delivery.</p>

                <?php elseif ($step === 2): ?>
                    <h2>Your vehicle</h2>
                    <div class="vehicle-pick">
                        <?php foreach (VEHICLES as $key => $label): ?>
                            <label class="vehicle-option">
                                <input type="radio" name="vehicle" value="<?= $key ?>" <?= ($values['vehicle'] ?? 'bike') === $key ? 'checked' : '' ?>>
                                <span><?= $label ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <label for="vehicle_number">Bike number <span class="optional">(not for a bicycle)</span></label>
                    <input type="text" name="vehicle_number" id="vehicle_number" value="<?= htmlspecialchars($values['vehicle_number'] ?? '') ?>" placeholder="BA 12 PA 3456" maxlength="20">

                    <label for="licence_number">Driving licence number <span class="optional">(not for a bicycle)</span></label>
                    <input type="text" name="licence_number" id="licence_number" value="<?= htmlspecialchars($values['licence_number'] ?? '') ?>" placeholder="03-06-12345678" maxlength="30">

                <?php elseif ($step === 3): ?>
                    <h2>Photos of your documents</h2>
                    <p class="note">Take a clear photo of each one. Only QuickKart can see them. A bicycle needs only the citizenship card.</p>
                    <div class="doc-grid">
                        <?php foreach (neededDocuments($rider['vehicle']) as $column => $label): ?>
                            <div class="doc-box">
                                <span class="doc-label"><?= $label ?></span>
                                <?php if ($rider[$column]): ?>
                                    <img src="document.php?doc=<?= $column ?>" alt="<?= $label ?>">
                                    <label for="<?= $column ?>" class="doc-change">Change photo</label>
                                <?php else: ?>
                                    <label for="<?= $column ?>" class="doc-empty">+ Add photo</label>
                                <?php endif; ?>
                                <input type="file" name="<?= $column ?>" id="<?= $column ?>" accept="image/jpeg,image/png,image/webp">
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php else: ?>
                    <h2>How QuickKart pays you</h2>
                    <p class="note">You keep your earnings from the cash you collect. In a week when you earned more than you collected, QuickKart sends you the rest here.</p>
                    <div class="vehicle-pick">
                        <?php foreach (PAYOUT_METHODS as $key => $label): ?>
                            <label class="vehicle-option">
                                <input type="radio" name="payout_method" value="<?= $key ?>" <?= ($values['payout_method'] ?? '') === $key ? 'checked' : '' ?>>
                                <span><?= $label ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <label for="payout_account">eSewa / Khalti number, or bank name and account number</label>
                    <input type="text" name="payout_account" id="payout_account" value="<?= htmlspecialchars($values['payout_account'] ?? '') ?>" placeholder="98XXXXXXXX or Nabil Bank, 01234567890123" maxlength="60">

                    <label for="payout_name">Name on the account</label>
                    <input type="text" name="payout_name" id="payout_name" value="<?= htmlspecialchars($values['payout_name'] ?? $user['name']) ?>" maxlength="100">

                    <label class="check agree">
                        <input type="checkbox" name="agree" value="1" <?= !empty($_POST['agree']) ? 'checked' : '' ?>>
                        I agree to share my location only while I am online or delivering. QuickKart keeps only my last spot and deletes it after each delivery.
                    </label>
                <?php endif; ?>

                <div class="wizard-buttons">
                    <?php if ($step > 1): ?>
                        <a href="account.php?step=<?= $step - 1 ?>" class="btn btn-outline">Back</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-green"><?= $step < 4 ? 'Save and next' : 'Send to QuickKart' ?></button>
                </div>
            </form>

        <?php else: ?>
            <h1 class="rider-title">Account</h1>

            <section class="box rider-me">
                <?php showAvatar($user['name'], $user['photo'], 'avatar avatar-big'); ?>
                <div>
                    <strong><?= htmlspecialchars($user['name']) ?></strong>
                    <span class="muted"><?= htmlspecialchars($user['phone'] ?? '') ?> · <?= htmlspecialchars($user['email']) ?></span>
                    <span class="rider-rating"><?= ratingText(riderRating($conn, $riderId)) ?></span>
                    <span class="status <?= $statusText[$rider['status']][0] ?>"><?= $statusText[$rider['status']][1] ?></span>
                </div>
            </section>

            <section class="box">
                <h2>Rider details</h2>
                <?php if ($rider['status'] === 'waiting'): ?>
                    <p class="note">QuickKart is checking your details. You can go online after they are approved.</p>
                <?php else: ?>
                    <p class="note">To change your vehicle, documents or payout account, contact QuickKart.</p>
                <?php endif; ?>
                <p class="bill-line"><span>Vehicle</span> <strong><?= htmlspecialchars(vehicleText($rider)) ?></strong></p>
                <p class="bill-line"><span>Licence number</span> <strong><?= htmlspecialchars($rider['licence_number'] ?? '—') ?></strong></p>
                <p class="bill-line"><span>Payouts</span> <strong><?= htmlspecialchars(payoutText($rider)) ?></strong></p>
                <div class="doc-grid">
                    <?php foreach (RIDER_DOCUMENTS as $column => $label): ?>
                        <?php if ($rider[$column]): ?>
                            <div class="doc-box">
                                <span class="doc-label"><?= $label ?></span>
                                <img src="document.php?doc=<?= $column ?>" alt="<?= $label ?>">
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="box">
                <h2>Your location</h2>
                <p class="note">
                    When you go online, your phone's location is saved once, so jobs are offered to the nearest rider. It is deleted when you go offline.
                    During a delivery you can press <strong>Allow</strong> to share your live location with the customer and the shops. It is sent every 15 seconds,
                    only while you have that order, and it is wiped when the order is delivered.
                </p>
            </section>

            <a href="<?= BASE_URL ?>account/profile.php" class="btn btn-outline btn-full">Change my photo, mobile number or password</a>
            <a href="<?= BASE_URL ?>account/logout.php" class="btn btn-outline btn-full logout-btn">Log out</a>
        <?php endif; ?>
    </main>

    <?= riderTabs('account.php') ?>
</body>
</html>
