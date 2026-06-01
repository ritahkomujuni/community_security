<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$user   = current_user();
$lang   = get_lang();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['final_submit'])) {
    $title       = trim($_POST['title'] ?? '');
    $type        = trim($_POST['type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location    = trim($_POST['location'] ?? '');
    $latitude    = !empty($_POST['latitude'])  ? (float)$_POST['latitude']  : null;
    $longitude   = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : null;
    $is_anon     = isset($_POST['anonymous']) ? 1 : 0;

    if (!$title)                              $errors[] = t('inc_title') . ' is required.';
    if (!$type)                               $errors[] = t('inc_type')  . ' is required.';
    if (!$description || strlen($description) < 15) $errors[] = t('rep_description') . ' (min 15 chars).';

    $photo_name = null;
    if (!empty($_FILES['photo']['name'])) {
        $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
        if (in_array($_FILES['photo']['type'], $allowed) && $_FILES['photo']['size'] <= MAX_UPLOAD_SIZE) {
            $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $photo_name = uniqid('inc_', true) . '.' . $ext;
            if (!is_dir(UPLOAD_PATH)) mkdir(UPLOAD_PATH, 0755, true);
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], UPLOAD_PATH . $photo_name)) $photo_name = null;
        }
    }

    if (empty($errors)) {
        $db   = get_db();
        $stmt = $db->prepare("INSERT INTO incidents (user_id,title,type,description,location,latitude,longitude,photo,is_anonymous) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$user['id'],$title,$type,$description,$location,$latitude,$longitude,$photo_name,$is_anon]);
        $mods = $db->query("SELECT id FROM users WHERE role IN ('moderator','admin') AND status='active'")->fetchAll();
        $notif = $db->prepare("INSERT INTO notifications (user_id,title,message) VALUES (?,?,?)");
        foreach ($mods as $m) $notif->execute([$m['id'], t('inc_report_new').": {$title}", "{$type}: {$description}"]);
        audit('incident_reported', 'incidents', (int)$db->lastInsertId());
        flash(t('rep_submit') . ' ✓', 'success');
        redirect('/dashboard.php');
    }
}

// Category list with translated names
$categories = [
    ['key'=>'suspicious','icon'=>'👁',  'name'=>t('type_suspicious')],
    ['key'=>'theft',     'icon'=>'💰',  'name'=>t('type_theft')],
    ['key'=>'vandalism', 'icon'=>'🔨',  'name'=>t('type_vandalism')],
    ['key'=>'burglary',  'icon'=>'🏠',  'name'=>t('type_burglary')],
    ['key'=>'assault',   'icon'=>'⚠',   'name'=>t('type_assault')],
    ['key'=>'fraud',     'icon'=>'🎭',  'name'=>t('type_fraud')],
    ['key'=>'fire',      'icon'=>'🔥',  'name'=>t('type_fire')],
    ['key'=>'other',     'icon'=>'⚙',   'name'=>t('type_other')],
];

$page_title  = t('rep_title');
$page_icon   = '🚨';
$page_sub    = t('rep_subtitle').' · '.t('ward_name');
$active_nav  = 'report';
$shell_role  = is_admin() ? 'admin' : (is_moderator() ? 'moderator' : 'resident');

if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell.php';
} else {
    require_once __DIR__ . '/includes/admin-shell.php';
}
?>

<div style="max-width:700px;margin:0 auto;">
<div class="page-header animate-fade-up">
    <div>
        <h1>🚨 <?= t('rep_title') ?></h1>
        <p><?= t('rep_subtitle') ?> · <?= t('ward_name') ?></p>
    </div>
    <a href="<?= url('/dashboard.php') ?>" class="btn btn-ghost btn-sm"><?= t('btn_back') ?></a>
</div>

<!-- Step Progress -->
<div class="step-progress" id="step-progress">
    <div class="step-dot active" id="dot1">1</div>
    <div class="step-line" id="line1"></div>
    <div class="step-dot" id="dot2">2</div>
    <div class="step-line" id="line2"></div>
    <div class="step-dot" id="dot3">3</div>
</div>
<div class="step-labels">
    <span class="step-lbl active" id="lbl1"><?= t('rep_step1') ?></span>
    <span class="step-lbl"        id="lbl2"><?= t('rep_step2') ?></span>
    <span class="step-lbl"        id="lbl3"><?= t('rep_step4') ?></span>
</div>

<?php foreach ($errors as $e): ?>
<div class="flash flash-error" style="position:static;transform:none;min-width:auto;margin-bottom:.75rem;animation:none;"><span><?= h($e) ?></span></div>
<?php endforeach; ?>

<form method="POST" enctype="multipart/form-data" id="report-form">
<input type="hidden" name="final_submit" value="1">
<input type="hidden" name="type" id="selected-type" value="<?= h($_POST['type'] ?? '') ?>">

<!-- ── STEP 1: Category ── -->
<div id="step1" class="card animate-fade-up" style="padding:1.5rem;">
    <div style="font-size:.75rem;color:var(--text3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:1rem;font-weight:700;">
        1/3 — <?= t('rep_choose_type') ?>
    </div>
    <div class="cat-grid">
    <?php foreach ($categories as $cat): ?>
    <button type="button"
            class="cat-btn <?= (($_POST['type'] ?? '') === $cat['key']) ? 'selected' : '' ?>"
            onclick="selectCat('<?= $cat['key'] ?>', this)">
        <span class="cat-icon"><?= $cat['icon'] ?></span>
        <span class="cat-name"><?= $cat['name'] ?></span>
    </button>
    <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-primary btn-full" id="next1" onclick="goStep(2)" disabled>
        <?= t('rep_next') ?>
    </button>
</div>

<!-- ── STEP 2: Details ── -->
<div id="step2" class="card animate-fade-up" style="padding:1.5rem;display:none;">
    <div style="font-size:.75rem;color:var(--text3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:1.25rem;font-weight:700;">
        2/3 — <?= t('rep_step2') ?>
    </div>

    <div class="form-group">
        <label class="form-label" for="title-input"><?= t('inc_title') ?> <span class="req">*</span></label>
        <input type="text" name="title" id="title-input" class="form-control"
               placeholder="e.g. <?= t('type_theft') ?> at market entrance"
               value="<?= h($_POST['title'] ?? '') ?>" required>
    </div>
    <div class="form-group">
        <label class="form-label"><?= t('rep_description') ?> <span class="req">*</span></label>
        <textarea name="description" class="form-control" rows="5"
                  placeholder="<?= t('rep_desc_ph') ?>" required><?= h($_POST['description'] ?? '') ?></textarea>
    </div>
    <div class="form-group">
        <label class="form-label"><?= t('rep_location') ?></label>
        <input type="text" name="location" class="form-control"
               placeholder="<?= t('rep_loc_ph') ?>"
               value="<?= h($_POST['location'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label class="form-label">GPS (optional)</label>
        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
            <input type="text" id="latitude"  name="latitude"  class="form-control" style="flex:1;" placeholder="Latitude"  value="<?= h($_POST['latitude'] ?? '') ?>">
            <input type="text" id="longitude" name="longitude" class="form-control" style="flex:1;" placeholder="Longitude" value="<?= h($_POST['longitude'] ?? '') ?>">
            <button type="button" id="gps-btn" class="btn btn-ghost btn-sm" onclick="captureLocation()"><?= t('rep_gps') ?></button>
        </div>
        <div class="form-hint" id="gps-info">Optional — tap GPS to auto-detect.</div>
    </div>
    <div class="form-group">
        <label class="form-label"><?= t('rep_photo') ?></label>
        <input type="file" name="photo" class="form-control" accept="image/*" onchange="previewPhoto(this)">
        <img id="photo-preview" class="photo-preview" style="display:none;" alt="Preview">
    </div>
    <div style="display:flex;gap:.75rem;margin-top:.5rem;">
        <button type="button" class="btn btn-ghost" onclick="goStep(1)"><?= t('rep_back') ?></button>
        <button type="button" class="btn btn-primary" style="flex:1;" onclick="goStep(3)"><?= t('rep_next') ?></button>
    </div>
</div>

<!-- ── STEP 3: Review & Submit ── -->
<div id="step3" class="card animate-fade-up" style="padding:1.5rem;display:none;">
    <div style="font-size:.75rem;color:var(--text3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:1.25rem;font-weight:700;">
        3/3 — <?= t('rep_step4') ?>
    </div>

    <!-- Summary box -->
    <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:1.1rem;margin-bottom:1.25rem;border:1px solid var(--border);">
        <div style="font-size:.72rem;color:var(--text3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:.6rem;font-weight:700;">Summary</div>
        <div id="review-type"  style="margin-bottom:.4rem;"></div>
        <div id="review-title" style="font-size:1rem;font-weight:700;color:var(--text);margin-bottom:.35rem;"></div>
        <div id="review-desc"  style="font-size:.875rem;color:var(--text2);line-height:1.65;"></div>
        <div id="review-loc"   style="font-size:.78rem;color:var(--text3);margin-top:.4rem;"></div>
    </div>

    <!-- What happens next -->
    <div style="background:rgba(0,230,118,.07);border:1px solid rgba(0,230,118,.2);border-radius:var(--radius-sm);padding:.9rem;margin-bottom:1.25rem;font-size:.875rem;color:var(--text2);line-height:1.7;">
        🔒 <strong style="color:var(--success);"><?= t('rep_privacy') ?>.</strong>
        An LC official or police officer will review your report. If verified, it will be broadcast to all community members.
    </div>

    <!-- Anonymous toggle -->
    <label style="display:flex;align-items:center;gap:.75rem;cursor:pointer;padding:.9rem;background:var(--bg3);border-radius:var(--radius-sm);border:1px solid var(--border);margin-bottom:1.25rem;">
        <input type="checkbox" name="anonymous" style="width:18px;height:18px;cursor:pointer;" <?= isset($_POST['anonymous']) ? 'checked' : '' ?>>
        <div>
            <div style="font-size:.9rem;font-weight:700;color:var(--text);">🕵 <?= t('rep_anonymous') ?></div>
            <div style="font-size:.78rem;color:var(--text3);"><?= t('rep_privacy') ?></div>
        </div>
    </label>

    <div style="display:flex;gap:.75rem;">
        <button type="button" class="btn btn-ghost" onclick="goStep(2)"><?= t('rep_back') ?></button>
        <button type="submit" class="btn btn-accent btn-lg" style="flex:1;">🚨 <?= t('rep_submit') ?></button>
    </div>
</div>
</form>

<!-- Emergency strip -->
<div class="card mt-2 animate-fade-up" style="border-left:4px solid var(--red);">
    <div class="card-body" style="display:flex;align-items:center;gap:1rem;padding:.9rem 1.25rem;">
        <div style="font-size:1.6rem;">🆘</div>
        <div>
            <div style="font-size:.9rem;font-weight:700;color:var(--text);">In immediate danger?</div>
            <div style="font-size:.82rem;color:var(--text2);">
                Call <a href="tel:999" style="color:var(--red);font-weight:800;">Police: 999</a> or
                <a href="tel:112" style="color:var(--neon);font-weight:800;">Emergency: 112</a> right now.
            </div>
        </div>
    </div>
</div>
</div>

<script>
const typeLabels = <?= json_encode(array_column($categories, 'name', 'key')) ?>;
const typeIcons  = <?= json_encode(array_column($categories, 'icon', 'key')) ?>;
let currentStep  = 1;

function selectCat(key, el) {
    document.querySelectorAll('.cat-btn').forEach(b => b.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById('selected-type').value = key;
    document.getElementById('next1').disabled = false;
}

function goStep(n) {
    if (n === 3) {
        const title = document.getElementById('title-input').value.trim();
        const desc  = document.querySelector('[name=description]').value.trim();
        if (!title || desc.length < 15) {
            alert('<?= t('rep_description') ?> (min 15 chars)');
            return;
        }
        const type = document.getElementById('selected-type').value;
        document.getElementById('review-type').innerHTML =
            `<span class="incident-type-badge type-${type}">${typeIcons[type]||''} ${typeLabels[type]||type}</span>`;
        document.getElementById('review-title').textContent = title;
        document.getElementById('review-desc').textContent  = desc;
        const loc = document.querySelector('[name=location]').value;
        document.getElementById('review-loc').textContent   = loc ? '📍 ' + loc : '';
    }
    document.getElementById('step' + currentStep).style.display = 'none';
    document.getElementById('step' + n).style.display = 'block';
    [1,2,3].forEach(i => {
        document.getElementById('dot' + i).className = 'step-dot' + (i < n ? ' done' : i === n ? ' active' : '');
        document.getElementById('lbl' + i).className = 'step-lbl' + (i < n ? ' done' : i === n ? ' active' : '');
    });
    [1,2].forEach(i => {
        const line = document.getElementById('line' + i);
        if (line) line.className = 'step-line' + (i < n ? ' done' : '');
    });
    currentStep = n;
    window.scrollTo({top: 0, behavior: 'smooth'});
}

// Re-select on error return
const preType = document.getElementById('selected-type').value;
if (preType) {
    document.getElementById('next1').disabled = false;
    <?php if (!empty($errors) && !empty($_POST['type'])): ?>
    goStep(2);
    <?php endif; ?>
}
</script>
<?php
if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell-foot.php';
} else {
    require_once __DIR__ . '/includes/admin-shell-foot.php';
}
?>
