<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$db   = get_db();
$user = current_user();
$lang = get_lang();

// Ensure settings row exists
$exists = $db->prepare("SELECT user_id FROM user_settings WHERE user_id=?");
$exists->execute([$user['id']]);
if (!$exists->fetch()) {
    $db->prepare("INSERT INTO user_settings (user_id) VALUES (?)")->execute([$user['id']]);
}

$settings = $db->prepare("SELECT * FROM user_settings WHERE user_id=?");
$settings->execute([$user['id']]);
$settings = $settings->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notify_email  = isset($_POST['notify_email'])     ? 1 : 0;
    $notify_sms    = isset($_POST['notify_sms'])       ? 1 : 0;
    $notify_inapp  = isset($_POST['notify_inapp'])     ? 1 : 0;
    $high_contrast = isset($_POST['high_contrast'])    ? 1 : 0;
    $zone_only     = isset($_POST['zone_alerts_only']) ? 1 : 0;
    $language      = in_array($_POST['language'] ?? 'en', ['en','lg']) ? $_POST['language'] : 'en';

    // Apply language to session immediately
    $_SESSION['lang'] = $language;

    // Password change
    $new_pass = trim($_POST['new_password'] ?? '');
    $cur_pass = trim($_POST['current_password'] ?? '');
    if ($new_pass) {
        if (!password_verify($cur_pass, $user['password'])) {
            flash('Current password is incorrect.', 'error');
            redirect('/settings.php');
        }
        if (strlen($new_pass) < 6) {
            flash('New password must be at least 6 characters.', 'error');
            redirect('/settings.php');
        }
        $db->prepare("UPDATE users SET password=? WHERE id=?")
           ->execute([password_hash($new_pass, PASSWORD_DEFAULT), $user['id']]);
    }

    // Profile update
    $name  = trim($_POST['name'] ?? $user['name']);
    $phone = trim($_POST['phone'] ?? '');
    if ($name) $db->prepare("UPDATE users SET name=?, phone=? WHERE id=?")
                  ->execute([$name, $phone, $user['id']]);

    $db->prepare("UPDATE user_settings SET notify_email=?,notify_sms=?,notify_inapp=?,high_contrast=?,zone_alerts_only=?,language=?,updated_at=datetime('now') WHERE user_id=?")
       ->execute([$notify_email,$notify_sms,$notify_inapp,$high_contrast,$zone_only,$language,$user['id']]);

    // Refresh session user
    $fresh = $db->prepare("SELECT * FROM users WHERE id=?");
    $fresh->execute([$user['id']]);
    $_SESSION['user'] = $fresh->fetch();

    audit('settings_updated','user',$user['id']);
    flash(t('set_saved'), 'success');
    redirect('/settings.php');
}

$shell_role = is_admin() ? 'admin' : (is_moderator() ? 'moderator' : 'resident');
$page_title = t('set_title');
$page_icon  = '⚙';
$page_sub   = h($user['name']).' · '.h($user['zone'] ?? 'General');
$active_nav = 'settings';

if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell.php';
} else {
    require_once __DIR__ . '/includes/admin-shell.php';
}
?>

<div style="max-width:780px;margin:0 auto;">
<div class="page-header animate-fade-up">
    <div>
        <h1>⚙ <?= t('set_title') ?></h1>
        <p><?= t('ward_name') ?> · <?= h($user['name']) ?></p>
    </div>
    <a href="<?= url('/dashboard.php') ?>" class="btn btn-ghost btn-sm"><?= t('btn_back') ?></a>
</div>

<form method="POST">

<!-- ── Profile ── -->
<div class="card mb-2 animate-fade-up">
    <div class="card-header"><h3>👤 Profile</h3></div>
    <div class="card-body">
        <!-- Avatar upload widget -->
        <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
        <div style="display:flex;align-items:center;gap:1.25rem;padding:1rem;background:var(--bg3);border-radius:var(--radius-sm);border:1px solid var(--border);margin-bottom:1.25rem;">
            <!-- Avatar circle — clickable to upload -->
            <div style="position:relative;flex-shrink:0;cursor:pointer;" onclick="document.getElementById('avatar-file').click()" title="Click to change profile picture">
                <div id="avatar-preview-wrap">
                    <?= render_avatar($user, 64) ?>
                </div>
                <!-- Camera overlay -->
                <div style="position:absolute;bottom:0;right:0;width:22px;height:22px;border-radius:50%;background:var(--neon);display:flex;align-items:center;justify-content:center;font-size:.7rem;border:2px solid var(--bg3);" title="Upload photo">📷</div>
            </div>
            <div style="flex:1;min-width:0;">
                <div style="font-weight:700;color:var(--text);font-size:.95rem;"><?= h($user['name']) ?></div>
                <div style="font-size:.78rem;color:var(--text3);margin-top:.15rem;"><?= h($user['email']) ?> · <span class="user-role-pill role-<?= h($user['role']) ?>"><?= h($user['role']) ?></span></div>
                <div style="margin-top:.4rem;"><span class="verified-badge">✓ Verified Member</span></div>
                <div style="margin-top:.5rem;display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
                    <button type="button" onclick="document.getElementById('avatar-file').click()"
                        style="padding:.28rem .75rem;font-size:.72rem;font-weight:700;background:rgba(0,212,255,.1);color:var(--neon);border:1px solid rgba(0,212,255,.25);border-radius:6px;cursor:pointer;transition:all .15s;">
                        📷 Change Photo
                    </button>
                    <?php if (!empty($user['avatar'])): ?>
                    <button type="button" id="remove-avatar-btn"
                        style="padding:.28rem .75rem;font-size:.72rem;font-weight:700;background:rgba(255,61,87,.1);color:var(--red);border:1px solid rgba(255,61,87,.25);border-radius:6px;cursor:pointer;transition:all .15s;">
                        ✕ Remove
                    </button>
                    <?php endif; ?>
                    <span style="font-size:.7rem;color:var(--text3);">JPG, PNG, WEBP · max 2MB</span>
                </div>
            </div>
        </div>
        <!-- Hidden file input -->
        <input type="file" id="avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" onchange="uploadAvatar(this)">
        <!-- Upload progress -->
        <div id="avatar-status" style="display:none;font-size:.78rem;padding:.5rem .75rem;border-radius:7px;margin-bottom:.85rem;"></div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="name"><?= t('reg_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" value="<?= h($user['name']) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="phone"><?= t('reg_phone') ?></label>
                <input type="tel" id="phone" name="phone" class="form-control" value="<?= h($user['phone'] ?? '') ?>" placeholder="0700000000">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label"><?= t('login_email') ?></label>
                <input type="email" class="form-control" value="<?= h($user['email']) ?>" disabled style="opacity:.5;cursor:not-allowed;">
                <div class="form-hint">Cannot be changed.</div>
            </div>
            <div class="form-group">
                <label class="form-label"><?= t('reg_zone') ?></label>
                <input type="text" class="form-control" value="<?= h($user['zone'] ?? 'General') ?>" disabled style="opacity:.5;cursor:not-allowed;">
                <div class="form-hint">Contact admin to change.</div>
            </div>
        </div>
    </div>
</div>

<!-- ── Language ── -->
<div class="card mb-2 animate-fade-up" style="animation-delay:.04s;">
    <div class="card-header"><h3>🌍 <?= t('set_language') ?></h3></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;padding:1.25rem;">
        <label style="display:flex;align-items:center;gap:.85rem;cursor:pointer;padding:1rem;background:var(--bg3);border-radius:var(--radius-sm);border:2px solid <?= get_lang()==='en' ? 'var(--neon)' : 'var(--border)' ?>;">
            <input type="radio" name="language" value="en" <?= get_lang()==='en' ? 'checked' : '' ?> style="width:18px;height:18px;">
            <div>
                <div style="font-weight:700;color:var(--text);font-size:.95rem;">🇬🇧 <?= t('set_english') ?></div>
                <div style="font-size:.75rem;color:var(--text3);">English</div>
            </div>
        </label>
        <label style="display:flex;align-items:center;gap:.85rem;cursor:pointer;padding:1rem;background:var(--bg3);border-radius:var(--radius-sm);border:2px solid <?= get_lang()==='lg' ? 'var(--neon)' : 'var(--border)' ?>;">
            <input type="radio" name="language" value="lg" <?= get_lang()==='lg' ? 'checked' : '' ?> style="width:18px;height:18px;">
            <div>
                <div style="font-weight:700;color:var(--text);font-size:.95rem;">🇺🇬 <?= t('set_luganda') ?></div>
                <div style="font-size:.75rem;color:var(--text3);">Oluganda</div>
            </div>
        </label>
    </div>
</div>

<!-- ── Notifications ── -->
<div class="card mb-2 animate-fade-up" style="animation-delay:.08s;">
    <div class="card-header"><h3>🔔 <?= t('set_notifications') ?></h3></div>
    <div>
        <div class="toggle-row">
            <div class="toggle-info">
                <div class="toggle-title"><?= t('set_inapp_notif') ?></div>
                <div class="toggle-desc">Receive alerts inside the system</div>
            </div>
            <label class="toggle">
                <input type="checkbox" name="notify_inapp" <?= ($settings['notify_inapp'] ?? 1) ? 'checked' : '' ?>>
                <span class="toggle-slider"></span>
            </label>
        </div>
        <div class="toggle-row">
            <div class="toggle-info">
                <div class="toggle-title"><?= t('set_email_notif') ?></div>
                <div class="toggle-desc">Get security alerts sent to your email</div>
            </div>
            <label class="toggle">
                <input type="checkbox" name="notify_email" <?= ($settings['notify_email'] ?? 1) ? 'checked' : '' ?>>
                <span class="toggle-slider"></span>
            </label>
        </div>
        <div class="toggle-row">
            <div class="toggle-info">
                <div class="toggle-title"><?= t('set_sms_notif') ?></div>
                <div class="toggle-desc">Receive critical alerts via SMS (requires phone number)</div>
            </div>
            <label class="toggle">
                <input type="checkbox" name="notify_sms" <?= ($settings['notify_sms'] ?? 0) ? 'checked' : '' ?>>
                <span class="toggle-slider"></span>
            </label>
        </div>
        <div class="toggle-row">
            <div class="toggle-info">
                <div class="toggle-title"><?= t('lbl_zone') ?>-Only Alerts</div>
                <div class="toggle-desc">Only receive alerts from <?= h($user['zone'] ?? 'General') ?></div>
            </div>
            <label class="toggle">
                <input type="checkbox" name="zone_alerts_only" <?= ($settings['zone_alerts_only'] ?? 0) ? 'checked' : '' ?>>
                <span class="toggle-slider"></span>
            </label>
        </div>
    </div>
</div>

<!-- ── Change Password ── -->
<div class="card mb-2 animate-fade-up" style="animation-delay:.12s;">
    <div class="card-header"><h3>🔑 Change Password</h3></div>
    <div class="card-body">
        <div class="form-row">
            <div class="form-group">
                <label class="form-label" for="cur-pass">Current Password</label>
                <input type="password" id="cur-pass" name="current_password" class="form-control" placeholder="Enter current password">
            </div>
            <div class="form-group">
                <label class="form-label" for="new-pass">New Password</label>
                <input type="password" id="new-pass" name="new_password" class="form-control" placeholder="Min 6 characters" minlength="6">
            </div>
        </div>
        <div class="form-hint">Leave both fields empty to keep your current password.</div>
    </div>
</div>

<!-- ── Privacy ── -->
<div class="card mb-2 animate-fade-up" style="animation-delay:.16s;">
    <div class="card-header"><h3>🔒 Privacy &amp; Data</h3></div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:1rem;">
            <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.9rem;border:1px solid var(--border);">
                <div style="font-size:.7rem;color:var(--text3);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;">Data Retention</div>
                <div style="color:var(--text);font-weight:700;">90 days</div>
                <div style="font-size:.75rem;color:var(--text3);">Incidents auto-archived</div>
            </div>
            <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.9rem;border:1px solid var(--border);">
                <div style="font-size:.7rem;color:var(--text3);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;">Anonymous Reports</div>
                <div style="color:var(--text);font-weight:700;">Zero Identity</div>
                <div style="font-size:.75rem;color:var(--text3);">No identity stored</div>
            </div>
        </div>
        <p style="font-size:.875rem;color:var(--text2);line-height:1.7;">Your data is stored locally and only accessible to authorised LC officials and police moderators.</p>
    </div>
</div>

<div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-top:.5rem;">
    <button type="submit" class="btn btn-primary btn-lg">💾 <?= t('set_save') ?></button>
    <a href="<?= url('/dashboard.php') ?>" class="btn btn-ghost"><?= t('btn_cancel') ?></a>
</div>
</form>

<script>
// ── Avatar upload ──
function uploadAvatar(input) {
    if (!input.files[0]) return;
    const file = input.files[0];
    const maxSize = 2 * 1024 * 1024;
    const status = document.getElementById('avatar-status');

    if (file.size > maxSize) {
        showAvatarStatus('File too large. Maximum size is 2MB.', 'error');
        return;
    }

    // Show local preview immediately
    const reader = new FileReader();
    reader.onload = e => {
        const wrap = document.getElementById('avatar-preview-wrap');
        if (wrap) {
            wrap.innerHTML = `<img src="${e.target.result}" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:2px solid rgba(255,255,255,.2);">`;
        }
    };
    reader.readAsDataURL(file);

    // Upload to server
    showAvatarStatus('Uploading...', 'info');
    const fd = new FormData();
    fd.append('avatar', file);

    fetch('<?= url('/api/upload-avatar.php') ?>', { method:'POST', body:fd })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                showAvatarStatus('✓ Profile picture updated successfully!', 'success');
                // Update all avatar instances on the page
                document.querySelectorAll('[data-avatar-img]').forEach(el => {
                    el.src = data.avatar + '?t=' + Date.now();
                });
                // Show remove button
                const removeBtn = document.getElementById('remove-avatar-btn');
                if (!removeBtn) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.id = 'remove-avatar-btn';
                    btn.textContent = '✕ Remove';
                    btn.style.cssText = 'padding:.28rem .75rem;font-size:.72rem;font-weight:700;background:rgba(255,61,87,.1);color:var(--red);border:1px solid rgba(255,61,87,.25);border-radius:6px;cursor:pointer;';
                    btn.onclick = removeAvatar;
                    document.querySelector('#avatar-file').parentElement.querySelector('[onclick*="avatar-file"]').after(btn);
                }
            } else {
                showAvatarStatus('✗ ' + (data.error || 'Upload failed'), 'error');
            }
        })
        .catch(() => showAvatarStatus('✗ Network error. Please try again.', 'error'));
}

function showAvatarStatus(msg, type) {
    const el = document.getElementById('avatar-status');
    if (!el) return;
    const styles = {
        success: 'background:rgba(0,230,118,.1);color:var(--green);border:1px solid rgba(0,230,118,.2);',
        error:   'background:rgba(255,61,87,.1);color:var(--red);border:1px solid rgba(255,61,87,.2);',
        info:    'background:rgba(0,212,255,.1);color:var(--neon);border:1px solid rgba(0,212,255,.2);',
    };
    el.style.cssText = 'display:block;font-size:.78rem;padding:.5rem .75rem;border-radius:7px;margin-bottom:.85rem;' + (styles[type] || styles.info);
    el.textContent = msg;
    if (type === 'success') setTimeout(() => { el.style.display = 'none'; }, 4000);
}

// ── Remove avatar ──
const removeBtn = document.getElementById('remove-avatar-btn');
if (removeBtn) {
    removeBtn.onclick = function() {
        if (!confirm('Remove your profile picture?')) return;
        fetch('<?= url('/api/upload-avatar.php') ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'remove=1'
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                location.reload();
            }
        });
    };
}
</script>
</div>
<?php
if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell-foot.php';
} else {
    require_once __DIR__ . '/includes/admin-shell-foot.php';
}
?>
