<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();
if (!is_moderator()) { redirect('/dashboard.php'); }

$db   = get_db();
$user = current_user();
$lang = get_lang();

// ── Handle broadcast POST ──
$deploy_result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deploy'])) {
    $title    = trim($_POST['title']    ?? '');
    $message  = trim($_POST['message']  ?? '');
    $severity = trim($_POST['severity'] ?? 'general');
    $zone     = trim($_POST['zone']     ?? 'All');

    if ($title && $message) {
        $type = match($severity) {
            'critical','high' => 'alert',
            'warning','medium' => 'warning',
            default => 'general',
        };
        $db->prepare("INSERT INTO advisories (created_by,title,message,type) VALUES (?,?,?,?)")
           ->execute([$user['id'], $title, $message, $type]);
        $adv_id = (int)$db->lastInsertId();

        require_once __DIR__ . '/notify.php';
        $sev_map = ['critical'=>'high','high'=>'high','warning'=>'medium','routine'=>'low','general'=>'low'];
        $results = Notifier::dispatch(0, $adv_id, "📢 {$title}", $message, $sev_map[$severity] ?? 'low', $zone);

        audit('broadcast_deployed','advisories',$adv_id,"Severity:{$severity} Zone:{$zone} InApp:{$results['inapp']}");
        $deploy_result = ['ok'=>true,'inapp'=>$results['inapp'],'sms'=>$results['sms'],'email'=>$results['email'],'title'=>$title];
        flash("✅ Broadcast deployed — {$results['inapp']} in-app · {$results['sms']} SMS · {$results['email']} email",'success');
    }
}

// ── Data ──
$history = $db->query("
    SELECT ad.*, u.name as author
    FROM advisories ad JOIN users u ON ad.created_by=u.id
    ORDER BY ad.created_at DESC LIMIT 20
")->fetchAll();

$zones = $db->query("SELECT DISTINCT zone FROM users WHERE status='active' AND zone IS NOT NULL ORDER BY zone")->fetchAll(PDO::FETCH_COLUMN);

$unread_stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$unread_stmt->execute([$user['id']]);
$unread_cnt = (int)$unread_stmt->fetchColumn();

$initials = implode('', array_map(fn($w)=>strtoupper($w[0]), array_slice(explode(' ',$user['name']),0,2)));

// Latest advisory for device preview
$latest = $history[0] ?? null;
$flash_msg = get_flash();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Broadcast Console — SafeKyebando</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;overflow:hidden;font-family:'Inter',system-ui,sans-serif;background:#060c14;color:#eaf2fb}

/* ══ Shell ══ */
.bc-shell{display:flex;height:100vh;overflow:hidden}

/* ══ Sidebar ══ */
.bc-sidebar{
  width:200px;flex-shrink:0;background:#04090f;
  border-right:1px solid rgba(255,255,255,.07);
  display:flex;flex-direction:column;
}
.bc-brand{
  padding:1.1rem 1.1rem .9rem;
  border-bottom:1px solid rgba(255,255,255,.07);
  display:flex;align-items:center;gap:.6rem;
}
.bc-brand-icon{
  width:34px;height:34px;border-radius:9px;
  background:linear-gradient(135deg,#0044aa,#0077ff);
  display:flex;align-items:center;justify-content:center;
  font-size:1rem;flex-shrink:0;
}
.bc-brand-text{}
.bc-brand-name{font-size:.82rem;font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:.04em}
.bc-brand-sub {font-size:.58rem;color:rgba(255,255,255,.3);font-weight:600;text-transform:uppercase;letter-spacing:.08em;margin-top:.05rem}
.bc-nav{padding:.6rem 0;flex:1}
.bc-nav-link{
  display:flex;align-items:center;gap:.65rem;
  padding:.65rem 1.1rem;font-size:.8rem;font-weight:700;
  color:rgba(255,255,255,.38);text-decoration:none;
  border-left:3px solid transparent;transition:all .15s;
  text-transform:uppercase;letter-spacing:.04em;
}
.bc-nav-link:hover{background:rgba(255,255,255,.04);color:rgba(255,255,255,.75);text-decoration:none}
.bc-nav-link.active{background:rgba(0,119,255,.12);color:#0099ff;border-left-color:#0099ff}
.bc-nav-icon{font-size:.9rem;width:17px;text-align:center;flex-shrink:0}
.bc-sidebar-user{
  padding:.85rem 1.1rem;border-top:1px solid rgba(255,255,255,.07);
  display:flex;align-items:center;gap:.65rem;
}
.bc-user-av{
  width:32px;height:32px;border-radius:50%;
  background:linear-gradient(135deg,#5500cc,#b06aff);
  display:flex;align-items:center;justify-content:center;
  font-weight:800;font-size:.7rem;color:#fff;flex-shrink:0;
}
.bc-user-name{font-size:.78rem;font-weight:700;color:rgba(255,255,255,.75)}
.bc-user-email{font-size:.65rem;color:rgba(255,255,255,.28);margin-top:.05rem}
.bc-logout{margin-left:auto;color:rgba(255,255,255,.25);font-size:.85rem;text-decoration:none;transition:color .15s;flex-shrink:0}
.bc-logout:hover{color:#ff3d57;text-decoration:none}

/* ══ Main ══ */
.bc-main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}

/* ══ Topbar ══ */
.bc-topbar{
  height:52px;flex-shrink:0;
  display:flex;align-items:center;gap:1rem;
  padding:0 1.75rem;
  background:#04090f;border-bottom:1px solid rgba(255,255,255,.07);
}
.bc-topbar-title{font-size:1.05rem;font-weight:900;color:#fff;letter-spacing:-.2px}
.bc-live-pill{
  display:flex;align-items:center;gap:.35rem;
  padding:.25rem .75rem;border-radius:99px;
  background:rgba(0,119,255,.12);border:1px solid rgba(0,119,255,.25);
  font-size:.68rem;font-weight:800;color:#0099ff;
  text-transform:uppercase;letter-spacing:.06em;
}
.bc-live-dot{width:6px;height:6px;border-radius:50%;background:#0099ff;box-shadow:0 0 6px rgba(0,119,255,.8);animation:bc-blink 1.5s ease infinite}
@keyframes bc-blink{0%,100%{opacity:1}50%{opacity:.3}}
.bc-topbar-right{display:flex;align-items:center;gap:.65rem;margin-left:auto}
.bc-emg-status{display:flex;align-items:center;gap:.4rem;font-size:.75rem;font-weight:700;color:#00e676}
.bc-emg-dot{width:7px;height:7px;border-radius:50%;background:#00e676;box-shadow:0 0 6px rgba(0,230,118,.8)}
.bc-topbar-icon{
  width:32px;height:32px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);
  font-size:.9rem;cursor:pointer;color:rgba(255,255,255,.55);
  text-decoration:none;position:relative;transition:background .15s;
}
.bc-topbar-icon:hover{background:rgba(255,255,255,.12);color:#fff;text-decoration:none}
.bc-topbar-badge{position:absolute;top:2px;right:2px;background:#ff3d57;color:#fff;font-size:.5rem;font-weight:800;min-width:13px;height:13px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 2px}

/* ══ Content ══ */
.bc-content{
  flex:1;overflow-y:auto;
  padding:1.5rem 1.75rem;
  display:grid;
  grid-template-columns:1fr 280px;
  gap:1.25rem;
  align-items:start;
}

/* ══ Draft panel ══ */
.bc-draft{
  background:#080f1a;border:1px solid rgba(255,255,255,.08);
  border-radius:14px;overflow:hidden;
}
.bc-draft-hdr{
  display:flex;align-items:center;gap:.75rem;
  padding:1.1rem 1.5rem;border-bottom:1px solid rgba(255,255,255,.07);
}
.bc-draft-hdr-icon{
  width:32px;height:32px;border-radius:8px;
  background:rgba(0,119,255,.15);
  display:flex;align-items:center;justify-content:center;font-size:.9rem;flex-shrink:0;
}
.bc-draft-hdr-title{font-size:.82rem;font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:.06em}
.bc-draft-body{padding:1.35rem 1.5rem}
.bc-field-row{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.1rem}
.bc-field{margin-bottom:1.1rem}
.bc-label{
  display:block;font-size:.65rem;font-weight:800;
  color:rgba(255,255,255,.35);text-transform:uppercase;
  letter-spacing:.09em;margin-bottom:.4rem;
}
.bc-input{
  width:100%;padding:.65rem .9rem;
  background:rgba(255,255,255,.05);
  border:1px solid rgba(255,255,255,.1);
  border-radius:9px;color:#fff;font-size:.875rem;
  transition:border-color .15s,box-shadow .15s;
}
.bc-input:focus{outline:none;border-color:#0077ff;box-shadow:0 0 0 3px rgba(0,119,255,.12)}
.bc-input::placeholder{color:rgba(255,255,255,.2)}
select.bc-input{cursor:pointer}
select.bc-input option{background:#080f1a}
textarea.bc-input{resize:vertical;min-height:120px}
.bc-char-row{
  display:flex;justify-content:space-between;
  font-size:.68rem;color:rgba(255,255,255,.25);
  margin-top:.3rem;
}
.bc-actions{
  display:flex;align-items:center;gap:.75rem;
  padding:1rem 1.5rem;border-top:1px solid rgba(255,255,255,.07);
}
.bc-clear-btn{
  padding:.65rem 1.5rem;font-size:.82rem;font-weight:700;
  background:transparent;color:rgba(255,255,255,.45);
  border:1px solid rgba(255,255,255,.12);border-radius:9px;
  cursor:pointer;text-transform:uppercase;letter-spacing:.05em;
  transition:all .15s;
}
.bc-clear-btn:hover{background:rgba(255,255,255,.06);color:#fff}
.bc-deploy-btn{
  display:flex;align-items:center;gap:.5rem;
  padding:.65rem 1.75rem;font-size:.85rem;font-weight:900;
  background:linear-gradient(135deg,#0044cc,#0077ff);
  color:#fff;border:none;border-radius:9px;cursor:pointer;
  text-transform:uppercase;letter-spacing:.06em;
  box-shadow:0 4px 20px rgba(0,119,255,.35);
  transition:all .15s;
}
.bc-deploy-btn:hover{filter:brightness(1.12);transform:translateY(-1px)}
.bc-deploy-btn:active{transform:translateY(0)}

/* ══ History table ══ */
.bc-history{
  background:#080f1a;border:1px solid rgba(255,255,255,.08);
  border-radius:14px;overflow:hidden;margin-top:1.25rem;
}
.bc-history-hdr{
  display:flex;align-items:center;justify-content:space-between;
  padding:.9rem 1.5rem;border-bottom:1px solid rgba(255,255,255,.07);
}
.bc-history-title{font-size:.82rem;font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:.06em}
.bc-history-link{font-size:.75rem;font-weight:700;color:#0099ff;text-decoration:none;transition:color .15s}
.bc-history-link:hover{color:#fff;text-decoration:none}
.bc-table{width:100%;border-collapse:collapse}
.bc-table th{
  padding:.55rem 1.25rem;font-size:.62rem;font-weight:800;
  text-transform:uppercase;letter-spacing:.08em;
  color:rgba(255,255,255,.25);border-bottom:1px solid rgba(255,255,255,.06);
  text-align:left;
}
.bc-table td{
  padding:.82rem 1.25rem;border-bottom:1px solid rgba(255,255,255,.04);
  color:rgba(255,255,255,.6);font-size:.82rem;vertical-align:middle;
}
.bc-table tr:last-child td{border-bottom:none}
.bc-table tr:hover td{background:rgba(255,255,255,.02)}
.bc-sev-pill{
  display:inline-block;padding:2px 9px;border-radius:4px;
  font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;
}
.bc-sev-advisory{background:rgba(0,119,255,.2);color:#0099ff;border:1px solid rgba(0,119,255,.3)}
.bc-sev-critical {background:rgba(255,61,87,.2);color:#ff3d57;border:1px solid rgba(255,61,87,.3)}
.bc-sev-warning  {background:rgba(255,179,0,.15);color:#ffb300;border:1px solid rgba(255,179,0,.25)}
.bc-sev-routine  {background:rgba(255,255,255,.08);color:rgba(255,255,255,.5);border:1px solid rgba(255,255,255,.12)}

/* ══ Right: Device preview ══ */
.bc-preview{
  background:#080f1a;border:1px solid rgba(255,255,255,.08);
  border-radius:14px;overflow:hidden;
  position:sticky;top:0;
}
.bc-preview-hdr{
  display:flex;align-items:center;gap:.6rem;
  padding:.9rem 1.1rem;border-bottom:1px solid rgba(255,255,255,.07);
}
.bc-preview-hdr-icon{
  width:28px;height:28px;border-radius:7px;
  background:rgba(255,255,255,.07);
  display:flex;align-items:center;justify-content:center;font-size:.82rem;flex-shrink:0;
}
.bc-preview-title{font-size:.78rem;font-weight:800;color:#fff;text-transform:uppercase;letter-spacing:.06em}
.bc-preview-sub  {font-size:.62rem;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.07em;margin-top:.05rem}

/* Phone mockup */
.bc-phone{
  margin:1rem auto;
  width:200px;
  background:#0d1b2a;
  border-radius:22px;
  border:2px solid rgba(255,255,255,.12);
  overflow:hidden;
  box-shadow:0 8px 32px rgba(0,0,0,.5);
}
.bc-phone-status{
  display:flex;align-items:center;justify-content:space-between;
  padding:.4rem .75rem .25rem;
  font-size:.6rem;color:rgba(255,255,255,.6);font-weight:700;
}
.bc-phone-notif{
  margin:.25rem .5rem .5rem;
  background:#1a2a3a;border-radius:12px;
  padding:.6rem .75rem;
  border-left:3px solid #0077ff;
}
.bc-phone-notif-app{
  display:flex;align-items:center;gap:.4rem;
  font-size:.58rem;font-weight:800;color:rgba(255,255,255,.5);
  text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;
}
.bc-phone-notif-app-icon{
  width:14px;height:14px;border-radius:4px;
  background:linear-gradient(135deg,#0044aa,#0077ff);
  display:flex;align-items:center;justify-content:center;font-size:.5rem;
}
.bc-phone-notif-title{font-size:.72rem;font-weight:800;color:#fff;margin-bottom:.2rem;line-height:1.3}
.bc-phone-notif-body{font-size:.65rem;color:rgba(255,255,255,.5);line-height:1.5}
.bc-phone-notif-footer{font-size:.58rem;color:rgba(255,255,255,.3);margin-top:.3rem;display:flex;justify-content:space-between}
.bc-phone-divider{height:1px;background:rgba(255,255,255,.06);margin:.25rem .5rem}
.bc-phone-notif-2{
  margin:.25rem .5rem .75rem;
  background:#1a2a3a;border-radius:12px;
  padding:.5rem .75rem;
  border-left:3px solid rgba(255,255,255,.15);
  opacity:.5;
}
.bc-phone-notif-2-title{font-size:.65rem;font-weight:700;color:rgba(255,255,255,.6)}
.bc-phone-notif-2-label{font-size:.55rem;color:rgba(255,255,255,.3);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.2rem}
.bc-phone-bottom{
  display:flex;justify-content:space-around;
  padding:.5rem .5rem .6rem;
  border-top:1px solid rgba(255,255,255,.07);
}
.bc-phone-tab{display:flex;flex-direction:column;align-items:center;gap:.15rem;font-size:.55rem;color:rgba(255,255,255,.35);font-weight:700;text-transform:uppercase;letter-spacing:.04em}
.bc-phone-tab.active{color:#0099ff}
.bc-phone-tab-icon{font-size:.85rem}

/* Tip box */
.bc-tip{
  margin:.75rem 1.1rem 1rem;
  padding:.65rem .85rem;
  background:rgba(255,255,255,.04);
  border:1px solid rgba(255,255,255,.08);
  border-radius:9px;
  font-size:.72rem;color:rgba(255,255,255,.4);line-height:1.65;
}
.bc-tip strong{color:rgba(255,255,255,.65)}

/* Flash */
.flash{position:fixed;top:62px;left:50%;transform:translateX(-50%);z-index:999;min-width:300px;max-width:500px;padding:.8rem 1.2rem;border-radius:10px;display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600;font-size:.85rem;backdrop-filter:blur(12px);animation:fl-in .25s ease;box-shadow:0 8px 40px rgba(0,0,0,.6)}
.flash-success{background:rgba(0,230,118,.1);color:#00e676;border:1px solid rgba(0,230,118,.25)}
.flash-error  {background:rgba(255,61,87,.1);color:#ff3d57;border:1px solid rgba(255,61,87,.25)}
.flash button {background:none;border:none;cursor:pointer;opacity:.6;font-size:1rem;color:inherit}
@keyframes fl-in{from{opacity:0;transform:translateX(-50%) translateY(-12px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}

@media(max-width:900px){
  .bc-sidebar{display:none}
  .bc-content{grid-template-columns:1fr}
  .bc-preview{display:none}
}
</style>
</head>
<body>
<?php if ($flash_msg): ?>
<div class="flash flash-<?= h($flash_msg['type']) ?>" id="flash-msg">
    <span><?= h($flash_msg['msg']) ?></span>
    <button onclick="this.parentElement.remove()">✕</button>
</div>
<?php endif; ?>

<div class="bc-shell">

<!-- ══ SIDEBAR ══ -->
<aside class="bc-sidebar">
  <div class="bc-brand">
    <div class="bc-brand-icon">🛡</div>
    <div class="bc-brand-text">
      <div class="bc-brand-name">SafeKyebando</div>
      <div class="bc-brand-sub">Moderator Command</div>
    </div>
  </div>

  <nav class="bc-nav">
    <a href="<?= url(is_admin() ? '/admin/index.php' : '/moderator/index.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">⊞</span>Command Center
    </a>
    <a href="<?= url('/admin/index.php?tab=analytics') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">📊</span>Analytics
    </a>
    <a href="<?= url('/incidents.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">📋</span>Pending Reports
    </a>
    <a href="<?= url('/broadcast.php') ?>" class="bc-nav-link active">
      <span class="bc-nav-icon">📡</span>Broadcast Console
    </a>
    <a href="<?= url('/advisories.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">📢</span>Advisories
    </a>
    <a href="<?= url('/map.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">🗺</span>Live Map
    </a>
    <?php if (is_admin()): ?>
    <a href="<?= url('/admin/channels.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">⚙</span>Channels
    </a>
    <a href="<?= url('/admin/audit.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">🔍</span>Audit Log
    </a>
    <?php endif; ?>
    <a href="<?= url('/notifications.php') ?>" class="bc-nav-link">
      <span class="bc-nav-icon">🔔</span>Notifications
    </a>
  </nav>

  <div class="bc-sidebar-user">
    <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
    <a href="<?= url('/settings.php') ?>" style="text-decoration:none;flex-shrink:0;" title="<?= h($user['name']) ?> · Profile &amp; Settings">
      <?= render_avatar($user, 32) ?>
    </a>
    <div>
      <div class="bc-user-name"><?= h($user['name']) ?></div>
      <div class="bc-user-email"><?= h($user['email']) ?></div>
    </div>
    <a href="<?= url('/logout.php') ?>" class="bc-logout" title="Logout">↩</a>
  </div>
</aside>

<!-- ══ MAIN ══ -->
<div class="bc-main">

  <!-- Topbar -->
  <header class="bc-topbar">
    <div class="bc-topbar-title">Broadcast Control Console</div>
    <div class="bc-live-pill">
      <div class="bc-live-dot"></div>
      Live Status: Operational
    </div>
    <div class="bc-topbar-right">
      <div class="bc-emg-status">
        <div class="bc-emg-dot"></div>
        Emergency Channel Active
      </div>
      <span style="color:rgba(255,255,255,.12);font-size:.8rem;">|</span>
      <a href="<?= url('/notifications.php') ?>" class="bc-topbar-icon">
        🔔<?php if($unread_cnt>0): ?><span class="bc-topbar-badge"><?= $unread_cnt ?></span><?php endif; ?>
      </a>
      <a href="<?= url('/settings.php') ?>" class="bc-topbar-icon">⚙</a>
    </div>
  </header>

  <!-- Content -->
  <div class="bc-content">

    <!-- ── LEFT: Draft + History ── -->
    <div>

      <!-- Draft panel -->
      <div class="bc-draft">
        <div class="bc-draft-hdr">
          <div class="bc-draft-hdr-icon">📡</div>
          <div class="bc-draft-hdr-title">Draft New Security Broadcast</div>
        </div>
        <div class="bc-draft-body">
          <form method="POST" id="bc-form">
            <input type="hidden" name="deploy" value="1">

            <div class="bc-field-row">
              <!-- Target Sectors -->
              <div class="bc-field">
                <label class="bc-label">Target Sectors</label>
                <select name="zone" class="bc-input" id="bc-zone">
                  <option value="All">All Zones (Global)</option>
                  <?php foreach ($zones as $z): ?>
                  <option value="<?= h($z) ?>"><?= h($z) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <!-- Severity Level -->
              <div class="bc-field">
                <label class="bc-label">Severity Level</label>
                <select name="severity" class="bc-input" id="bc-severity" onchange="updatePreview()">
                  <option value="routine">Routine Notification</option>
                  <option value="general">General Advisory</option>
                  <option value="warning">Warning</option>
                  <option value="critical">Critical Alert</option>
                </select>
              </div>
            </div>

            <!-- Message Subject -->
            <div class="bc-field">
              <label class="bc-label">Message Subject</label>
              <input type="text" name="title" class="bc-input" id="bc-title"
                     placeholder="e.g., Suspicious Vehicle Activity — Sector Alpha"
                     maxlength="120" required oninput="updatePreview()">
            </div>

            <!-- Message Payload -->
            <div class="bc-field">
              <label class="bc-label">Message Payload</label>
              <textarea name="message" class="bc-input" id="bc-message" rows="5"
                        placeholder="Detail the situation clearly. Include specific locations and recommended actions for residents."
                        maxlength="500" required oninput="updateCharCount();updatePreview()"></textarea>
              <div class="bc-char-row">
                <span>Maximum character limit: 500</span>
                <span>Characters used: <span id="char-count">0</span></span>
              </div>
            </div>
          </form>
        </div>
        <div class="bc-actions">
          <button type="button" class="bc-clear-btn" onclick="clearDraft()">Clear Draft</button>
          <button type="submit" form="bc-form" class="bc-deploy-btn">
            ⚠ Deploy Broadcast
          </button>
        </div>
      </div>

      <!-- Broadcast Deployment History -->
      <div class="bc-history">
        <div class="bc-history-hdr">
          <div class="bc-history-title">Broadcast Deployment History</div>
          <a href="<?= url('/admin/delivery-log.php') ?>" class="bc-history-link">View All Logs →</a>
        </div>
        <?php if (empty($history)): ?>
        <div style="padding:2.5rem;text-align:center;color:rgba(255,255,255,.25);">
          <div style="font-size:1.8rem;margin-bottom:.65rem;">📡</div>
          <div style="font-size:.85rem;font-weight:600;">No broadcasts deployed yet.</div>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto;">
        <table class="bc-table">
          <thead>
            <tr>
              <th>Timestamp</th>
              <th>Target</th>
              <th>Severity</th>
              <th>Message Snippet</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($history as $h_item):
            $sev_class = match($h_item['type']) {
                'alert'   => 'bc-sev-critical',
                'warning' => 'bc-sev-warning',
                default   => 'bc-sev-advisory',
            };
            $sev_label = match($h_item['type']) {
                'alert'   => 'CRITICAL',
                'warning' => 'WARNING',
                default   => 'ADVISORY',
            };
          ?>
          <tr>
            <td style="white-space:nowrap;color:rgba(255,255,255,.5);">
              <?= date('d M, H:i', strtotime($h_item['created_at'])) ?>
            </td>
            <td style="font-weight:700;color:rgba(255,255,255,.8);">Global</td>
            <td><span class="bc-sev-pill <?= $sev_class ?>"><?= $sev_label ?></span></td>
            <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:rgba(255,255,255,.5);">
              <strong style="color:rgba(255,255,255,.75);"><?= h($h_item['title']) ?></strong>
              — <?= h(mb_strimwidth($h_item['message'],0,60,'…')) ?>
            </td>
            <td>
              <a href="<?= url('/advisories.php') ?>" style="font-size:.72rem;color:#0099ff;font-weight:700;text-decoration:none;">View</a>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <?php endif; ?>
      </div>

    </div><!-- /left -->

    <!-- ── RIGHT: Live Device Preview ── -->
    <div class="bc-preview">
      <div class="bc-preview-hdr">
        <div class="bc-preview-hdr-icon">📱</div>
        <div>
          <div class="bc-preview-title">Live Device Preview</div>
          <div class="bc-preview-sub">Real-time resident viewport</div>
        </div>
      </div>

      <!-- Phone mockup -->
      <div class="bc-phone">
        <!-- Status bar -->
        <div class="bc-phone-status">
          <span>9:41</span>
          <span>▐▐▐ ▲ ●</span>
        </div>

        <!-- Live notification preview -->
        <div class="bc-phone-notif" id="preview-notif">
          <div class="bc-phone-notif-app">
            <div class="bc-phone-notif-app-icon">🛡</div>
            SafeKyebando
          </div>
          <div class="bc-phone-notif-title" id="preview-title">
            <?= $latest ? h(mb_strimwidth($latest['title'],0,45,'…')) : 'Your broadcast title will appear here' ?>
          </div>
          <div class="bc-phone-notif-body" id="preview-body">
            <?= $latest ? h(mb_strimwidth($latest['message'],0,80,'…')) : 'Message preview will update as you type...' ?>
          </div>
          <div class="bc-phone-notif-footer">
            <span id="preview-type" style="font-size:.55rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#0099ff;">
              <?= $latest ? strtoupper($latest['type']) : 'GENERAL ADVISORY' ?>
            </span>
            <span>Just Now</span>
          </div>
        </div>

        <div class="bc-phone-divider"></div>

        <!-- Second notification (dimmed) -->
        <div class="bc-phone-notif-2">
          <div class="bc-phone-notif-2-label">Routine</div>
          <div class="bc-phone-notif-2-title">Neighborhood Watch Meeting</div>
        </div>

        <!-- Bottom nav -->
        <div class="bc-phone-bottom">
          <div class="bc-phone-tab active">
            <div class="bc-phone-tab-icon">🏠</div>
            Feed
          </div>
          <div class="bc-phone-tab">
            <div class="bc-phone-tab-icon">⚠</div>
            Report
          </div>
          <div class="bc-phone-tab">
            <div class="bc-phone-tab-icon">👤</div>
            Profile
          </div>
        </div>
      </div>

      <!-- Tip box -->
      <div class="bc-tip">
        <strong>Tip:</strong> Critical alerts will bypass user silent modes and trigger a unique audible warning on mobile devices.
      </div>

    </div><!-- /bc-preview -->

  </div><!-- /bc-content -->
</div><!-- /bc-main -->
</div><!-- /bc-shell -->

<script>
// ── Character counter ──
function updateCharCount() {
    const msg = document.getElementById('bc-message');
    const cnt = document.getElementById('char-count');
    if (msg && cnt) {
        cnt.textContent = msg.value.length;
        cnt.style.color = msg.value.length > 450 ? '#ff3d57' : 'rgba(255,255,255,.25)';
    }
}

// ── Live preview update ──
const sevColors = {
    routine:  { color:'rgba(255,255,255,.5)', border:'rgba(255,255,255,.15)', label:'ROUTINE' },
    general:  { color:'#0099ff',              border:'#0077ff',               label:'GENERAL ADVISORY' },
    warning:  { color:'#ffb300',              border:'#ffb300',               label:'WARNING' },
    critical: { color:'#ff3d57',              border:'#ff3d57',               label:'CRITICAL ALERT' },
};
function updatePreview() {
    const title   = document.getElementById('bc-title')?.value || 'Your broadcast title will appear here';
    const message = document.getElementById('bc-message')?.value || 'Message preview will update as you type...';
    const sev     = document.getElementById('bc-severity')?.value || 'general';
    const cfg     = sevColors[sev] || sevColors.general;

    const notif = document.getElementById('preview-notif');
    if (notif) notif.style.borderLeftColor = cfg.border;

    const pt = document.getElementById('preview-title');
    if (pt) pt.textContent = title.substring(0, 45) + (title.length > 45 ? '…' : '');

    const pb = document.getElementById('preview-body');
    if (pb) pb.textContent = message.substring(0, 80) + (message.length > 80 ? '…' : '');

    const ptype = document.getElementById('preview-type');
    if (ptype) { ptype.textContent = cfg.label; ptype.style.color = cfg.color; }
}

// ── Clear draft ──
function clearDraft() {
    document.getElementById('bc-title').value   = '';
    document.getElementById('bc-message').value = '';
    document.getElementById('bc-severity').value = 'routine';
    document.getElementById('bc-zone').value     = 'All';
    updateCharCount();
    updatePreview();
}

// ── Flash dismiss ──
const fl = document.getElementById('flash-msg');
if (fl) setTimeout(() => { fl.style.opacity='0'; fl.style.transition='opacity .4s'; setTimeout(()=>fl.remove(),400); }, 5000);
</script>
</body>
</html>
