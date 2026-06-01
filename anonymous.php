<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$errors  = [];
$success = false;
$preType = $_GET['type'] ?? '';
$isAnon  = isset($_GET['anon']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type        = trim($_POST['type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location    = trim($_POST['location'] ?? '');
    $latitude    = !empty($_POST['latitude'])  ? (float)$_POST['latitude']  : null;
    $longitude   = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : null;

    if (!$type)        $errors[] = 'Please select an incident type.';
    if (!$description) $errors[] = 'Description is required.';
    if (strlen($description) < 15) $errors[] = 'Please provide more detail.';

    if (empty($errors)) {
        $db = get_db();
        $db->prepare("INSERT INTO anonymous_tips (type,description,location,latitude,longitude) VALUES (?,?,?,?,?)")
           ->execute([$type, $description, $location, $latitude, $longitude]);

        // Also log as an incident (anonymous)
        $sys_user = $db->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetchColumn();
        if ($sys_user) {
            $db->prepare("INSERT INTO incidents (user_id,title,type,description,location,latitude,longitude,is_anonymous) VALUES (?,?,?,?,?,?,?,1)")
               ->execute([$sys_user, "Anonymous tip: {$type}", $type, $description, $location, $latitude, $longitude]);
        }
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= get_lang() ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= t('anon_title') ?> — SafeKyebando</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
</head>
<body>
<nav class="navbar">
    <a class="nav-brand" href="<?= url('/index.php') ?>">
        <span class="brand-shield">🛡</span>
        <span class="brand-text">Safe<span class="brand-glow">Kyebando</span></span>
    </a>
    <div class="nav-links" style="margin-left:auto;">
        <!-- Language switcher -->
        <div class="lang-switcher">
            <a href="?lang=en" class="lang-btn <?= get_lang() === 'en' ? 'active' : '' ?>">EN</a>
            <span class="lang-sep">|</span>
            <a href="?lang=lg" class="lang-btn <?= get_lang() === 'lg' ? 'active' : '' ?>">LG</a>
        </div>
        <a href="<?= url('/index.php') ?>"    class="nav-link"><?= t('sign_in') ?></a>
        <a href="<?= url('/register.php') ?>" class="nav-link"><?= t('register') ?></a>
    </div>
</nav>
<main class="main-content" style="max-width:700px;">

<?php if ($success): ?>
<div class="card animate-scale-in" style="text-align:center;padding:3rem 2rem;">
    <div style="font-size:3.5rem;margin-bottom:1rem;">✅</div>
    <h2 style="font-size:1.4rem;margin-bottom:.5rem;color:var(--green);"><?= t('anon_success') ?></h2>
    <p style="color:var(--text2);margin-bottom:1.5rem;font-size:.95rem;line-height:1.7;"><?= t('anon_success_msg') ?></p>
    <div style="display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap;">
        <a href="<?= url('/anonymous.php') ?>" class="btn btn-primary"><?= t('anon_another') ?></a>
        <a href="<?= url('/index.php') ?>"     class="btn btn-ghost"><?= t('sign_in') ?></a>
    </div>
</div>
<?php else: ?>

<div class="page-header animate-fade-up">
    <div>
        <h1>🕵 <?= t('anon_title') ?></h1>
        <p><?= t('anon_subtitle') ?></p>
    </div>
</div>

<div class="card animate-fade-up" style="background:rgba(0,230,118,.05);border-color:rgba(0,230,118,.2);margin-bottom:1.25rem;">
    <div class="card-body" style="display:flex;gap:.85rem;align-items:flex-start;padding:1rem 1.25rem;">
        <span style="font-size:1.4rem;">🔒</span>
        <div style="font-size:.9rem;color:var(--text2);line-height:1.7;">
            <strong style="color:var(--green);"><?= t('rep_privacy') ?>.</strong> <?= t('anon_privacy') ?>
        </div>
    </div>
</div>

<div class="card animate-fade-up" style="animation-delay:.05s;">
    <div class="card-header"><h2>🕵 <?= t('anon_title') ?></h2></div>
    <div class="card-body">
        <?php foreach ($errors as $e): ?>
        <div class="flash flash-error" style="position:static;transform:none;min-width:auto;margin-bottom:.65rem;animation:none;"><span><?= h($e) ?></span></div>
        <?php endforeach; ?>

        <form method="POST">
            <div class="form-group">
                <label class="form-label"><?= t('inc_type') ?> <span class="req">*</span></label>
                <select name="type" class="form-control" required>
                    <option value="">— <?= t('rep_choose_type') ?> —</option>
                    <?php foreach (INCIDENT_TYPES as $k => $v): ?>
                    <option value="<?= h($k) ?>" <?= (($_POST['type'] ?? $preType) === $k) ? 'selected' : '' ?>><?= h($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label"><?= t('rep_description') ?> <span class="req">*</span></label>
                <textarea name="description" class="form-control" rows="6" placeholder="<?= t('rep_desc_ph') ?>" required><?= h($_POST['description'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label"><?= t('rep_location') ?></label>
                <input type="text" name="location" class="form-control" placeholder="<?= t('rep_loc_ph') ?>" value="<?= h($_POST['location'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">GPS (optional)</label>
                <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
                    <input type="text" id="latitude"  name="latitude"  class="form-control" style="flex:1;min-width:120px;" placeholder="Latitude"  value="<?= h($_POST['latitude'] ?? '') ?>">
                    <input type="text" id="longitude" name="longitude" class="form-control" style="flex:1;min-width:120px;" placeholder="Longitude" value="<?= h($_POST['longitude'] ?? '') ?>">
                    <button type="button" id="gps-btn" class="btn btn-ghost btn-sm" onclick="captureLocation()"><?= t('rep_gps') ?></button>
                </div>
                <div class="form-hint" id="gps-info">Optional. Click GPS to auto-detect.</div>
            </div>
            <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-top:.5rem;">
                <button type="submit" class="btn btn-accent btn-lg">🕵 <?= t('anon_submit') ?></button>
                <a href="<?= url('/index.php') ?>" class="btn btn-ghost"><?= t('btn_cancel') ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</main>
<footer style="text-align:center;padding:1.5rem;font-size:.78rem;color:var(--text3);border-top:1px solid var(--border);margin-top:2rem;">
    SafeKyebando · <?= t('ward_name') ?> · <?= t('emergency_police') ?>
</footer>
<script src="<?= url('/assets/app.js') ?>"></script>
</body>
</html>
