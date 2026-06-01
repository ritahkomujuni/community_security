<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$db   = get_db();
$user = current_user();
$lang = get_lang();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_moderator()) {
    $title   = trim($_POST['title']    ?? '');
    $message = trim($_POST['message']  ?? '');
    $type    = trim($_POST['adv_type'] ?? 'general');
    if ($title && $message) {
        $db->prepare("INSERT INTO advisories (created_by,title,message,type) VALUES (?,?,?,?)")
           ->execute([$user['id'], $title, $message, $type]);
        require_once __DIR__ . '/notify.php';
        $results = Notifier::dispatch(0, 0,
            "📢 Advisory: {$title}", $message,
            $type === 'alert' ? 'high' : ($type === 'warning' ? 'medium' : 'low'), 'All'
        );
        flash(t('adv_broadcast').' — '.$results['inapp'].' in-app', 'success');
        redirect('/advisories.php');
    }
}

$advisories = $db->query("
    SELECT ad.*, u.name as author, u.role
    FROM advisories ad JOIN users u ON ad.created_by=u.id
    ORDER BY ad.created_at DESC
")->fetchAll();

$unread_stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$unread_stmt->execute([$user['id']]);
$unread_cnt = (int)$unread_stmt->fetchColumn();

$pending_cnt = (int)$db->query("SELECT COUNT(*) FROM incidents WHERE status='pending'")->fetchColumn();
$initials    = implode('', array_map(fn($w)=>strtoupper($w[0]), array_slice(explode(' ',$user['name']),0,2)));
$is_admin_u  = is_admin();
$is_mod_u    = is_moderator();

$total_adv   = count($advisories);
$alert_count = count(array_filter($advisories, fn($a)=>$a['type']==='alert'));
$warn_count  = count(array_filter($advisories, fn($a)=>$a['type']==='warning'));

$type_config = [
    'general' => ['color'=>'#00d4ff','bg'=>'rgba(0,212,255,.07)','border'=>'rgba(0,212,255,.2)','label'=>'General Notice','icon'=>'📢'],
    'warning' => ['color'=>'#ffb300','bg'=>'rgba(255,179,0,.07)', 'border'=>'rgba(255,179,0,.2)', 'label'=>'Warning',       'icon'=>'⚠'],
    'alert'   => ['color'=>'#ff3d57','bg'=>'rgba(255,61,87,.07)', 'border'=>'rgba(255,61,87,.2)', 'label'=>'Urgent Alert',  'icon'=>'🚨'],
];

$flash_msg = get_flash();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Safety Advisories — SafeKyebando</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;overflow:hidden;font-family:'Inter',system-ui,sans-serif;background:#060c14;color:#eaf2fb}

/* ══ Shell ══ */
.adv-shell{display:flex;height:100vh;overflow:hidden}

/* ══ Sidebar — same as map/admin ══ */
.adv-sidebar{width:210px;flex-shrink:0;background:#04090f;border-right:1px solid rgba(255,255,255,.07);display:flex;flex-direction:column;overflow-y:auto}
.adv-brand{padding:1.1rem 1.1rem .85rem;border-bottom:1px solid rgba(255,255,255,.07)}
.adv-brand-row{display:flex;align-items:center;gap:.55rem;margin-bottom:.15rem}
.adv-brand-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0}
.adv-brand-name{font-size:.9rem;font-weight:900;color:#fff;letter-spacing:-.2px}
.adv-brand-sub{font-size:.58rem;font-weight:800;text-transform:uppercase;letter-spacing:.12em;margin-top:.1rem}
.adv-nav-section{font-size:.58rem;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:rgba(255,255,255,.2);padding:.45rem 1.1rem .2rem;margin-top:.35rem}
.adv-nav-link{display:flex;align-items:center;gap:.65rem;padding:.62rem 1.1rem;font-size:.8rem;font-weight:700;color:rgba(255,255,255,.38);text-decoration:none;border-left:3px solid transparent;transition:all .15s;text-transform:uppercase;letter-spacing:.04em}
.adv-nav-link:hover{background:rgba(255,255,255,.04);color:rgba(255,255,255,.75);text-decoration:none}
.adv-nav-link.active{background:rgba(0,212,255,.1);color:#00d4ff;border-left-color:#00d4ff}
.adv-nav-link.active.purple{background:rgba(176,106,255,.1);color:#b06aff;border-left-color:#b06aff}
.adv-nav-link.active.blue{background:rgba(0,119,255,.1);color:#0099ff;border-left-color:#0099ff}
.adv-nav-icon{font-size:.9rem;width:17px;text-align:center;flex-shrink:0}
.adv-nav-badge{margin-left:auto;background:#ff3d57;color:#fff;font-size:.55rem;font-weight:800;padding:1px 5px;border-radius:99px}
.adv-sidebar-bottom{padding:.7rem 1.1rem .9rem;border-top:1px solid rgba(255,255,255,.07)}
.adv-action-btn{display:flex;align-items:center;justify-content:center;gap:.45rem;width:100%;padding:.7rem;border:none;border-radius:9px;cursor:pointer;font-size:.8rem;font-weight:800;text-decoration:none;text-transform:uppercase;letter-spacing:.05em;transition:all .15s}
.adv-action-btn:hover{filter:brightness(1.1);transform:translateY(-1px);text-decoration:none}
.adv-action-red   {background:linear-gradient(135deg,#aa0015,#ff1a3a);color:#fff;box-shadow:0 4px 18px rgba(255,61,87,.3)}
.adv-action-purple{background:linear-gradient(135deg,#7700cc,#b06aff);color:#fff;box-shadow:0 4px 18px rgba(176,106,255,.3)}
.adv-action-blue  {background:linear-gradient(135deg,#0044aa,#0077ff);color:#fff;box-shadow:0 4px 18px rgba(0,119,255,.3)}
.adv-bottom-links{display:flex;gap:.35rem;margin-top:.55rem;flex-wrap:wrap}
.adv-bottom-link{font-size:.7rem;color:rgba(255,255,255,.28);text-decoration:none;padding:.22rem .32rem;border-radius:4px;transition:color .15s}
.adv-bottom-link:hover{color:rgba(255,255,255,.65);text-decoration:none}
.adv-bottom-link.danger{color:rgba(255,61,87,.6)}
.adv-bottom-link.danger:hover{color:#ff3d57}

/* ══ Main ══ */
.adv-main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}

/* ══ Topbar ══ */
.adv-topbar{height:52px;flex-shrink:0;display:flex;align-items:center;gap:.75rem;padding:0 1.5rem;background:#04090f;border-bottom:1px solid rgba(255,255,255,.07)}
.adv-topbar-title{font-size:1rem;font-weight:900;color:#fff;letter-spacing:.04em;text-transform:uppercase}
.adv-topbar-right{display:flex;align-items:center;gap:.55rem;margin-left:auto;flex-shrink:0}
.adv-topbar-search{display:flex;align-items:center;gap:.4rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:8px;padding:.3rem .75rem;width:200px}
.adv-topbar-search input{background:none;border:none;outline:none;color:#fff;font-size:.8rem;width:100%}
.adv-topbar-search input::placeholder{color:rgba(255,255,255,.3)}
.adv-topbar-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);font-size:.9rem;cursor:pointer;color:rgba(255,255,255,.55);text-decoration:none;position:relative;transition:background .15s;flex-shrink:0}
.adv-topbar-icon:hover{background:rgba(255,255,255,.12);color:#fff;text-decoration:none}
.adv-topbar-badge{position:absolute;top:2px;right:2px;background:#ff3d57;color:#fff;font-size:.5rem;font-weight:800;min-width:13px;height:13px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 2px}
.adv-lang{display:flex;align-items:center;gap:.12rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);border-radius:7px;padding:.2rem .38rem}
.adv-lang a{font-size:.68rem;font-weight:800;color:rgba(255,255,255,.35);padding:.1rem .28rem;border-radius:3px;text-decoration:none;transition:all .15s}
.adv-lang a.active{color:#fff;background:rgba(255,255,255,.12)}
.adv-lang a:hover{color:#fff;text-decoration:none}
.adv-lang span{color:rgba(255,255,255,.15);font-size:.6rem}
.adv-user{display:flex;align-items:center;gap:.4rem;padding:.25rem .55rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);border-radius:7px;cursor:pointer;text-decoration:none;transition:border-color .15s}
.adv-user:hover{border-color:rgba(255,255,255,.25);text-decoration:none}
.adv-user-av{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,#5500cc,#b06aff);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.62rem;color:#fff;flex-shrink:0}
.adv-user-name{font-size:.75rem;font-weight:700;color:#fff;white-space:nowrap}

/* ══ Content ══ */
.adv-content{flex:1;overflow-y:auto;display:flex;gap:0}

/* ══ Left feed ══ */
.adv-feed{flex:1;padding:1.5rem;overflow-y:auto}
.adv-page-hdr{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.25rem}
.adv-page-title{font-size:1.5rem;font-weight:900;color:#fff;letter-spacing:-.3px}
.adv-page-sub{font-size:.82rem;color:rgba(255,255,255,.35);margin-top:.3rem}
.adv-issue-btn{display:flex;align-items:center;gap:.45rem;padding:.55rem 1.25rem;background:linear-gradient(135deg,#cc0015,#ff1a3a);color:#fff;font-weight:800;font-size:.82rem;border:none;border-radius:9px;cursor:pointer;text-decoration:none;box-shadow:0 4px 18px rgba(255,61,87,.3);transition:all .15s}
.adv-issue-btn:hover{filter:brightness(1.1);color:#fff;text-decoration:none;transform:translateY(-1px)}

/* Filter chips */
.adv-filters{display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:1.1rem}
.adv-chip{padding:.32rem .85rem;border-radius:99px;font-size:.75rem;font-weight:700;border:1px solid rgba(255,255,255,.1);color:rgba(255,255,255,.4);background:rgba(255,255,255,.05);cursor:pointer;transition:all .15s}
.adv-chip:hover{color:#fff;background:rgba(255,255,255,.1)}
.adv-chip.active{background:rgba(176,106,255,.15);color:#b06aff;border-color:rgba(176,106,255,.35)}

/* Advisory card */
.adv-card{border-radius:12px;padding:1.1rem 1.25rem;margin-bottom:.85rem;border-left:4px solid;transition:transform .15s;animation:adv-in .3s ease both}
.adv-card:hover{transform:translateX(3px)}
@keyframes adv-in{from{opacity:0;transform:translateX(-8px)}to{opacity:1;transform:translateX(0)}}
.adv-card-meta{display:flex;align-items:center;gap:.5rem;font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.07em;margin-bottom:.45rem;flex-wrap:wrap}
.adv-type-pill{padding:2px 9px;border-radius:4px;font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em}
.adv-card-author{color:rgba(255,255,255,.35);font-weight:600;text-transform:none;letter-spacing:0}
.adv-card-title{font-size:.98rem;font-weight:800;color:#fff;margin-bottom:.45rem;line-height:1.4}
.adv-card-msg{font-size:.875rem;color:rgba(255,255,255,.6);line-height:1.72}
.adv-card-footer{display:flex;align-items:center;justify-content:space-between;margin-top:.65rem;font-size:.7rem;color:rgba(255,255,255,.28);flex-wrap:wrap;gap:.35rem}
.adv-empty{display:flex;flex-direction:column;align-items:center;padding:4rem 2rem;text-align:center;color:rgba(255,255,255,.25)}
.adv-empty-icon{font-size:2.5rem;margin-bottom:.85rem;opacity:.5}

/* ══ Right form panel ══ */
.adv-form-panel{width:310px;flex-shrink:0;background:#04090f;border-left:1px solid rgba(255,255,255,.07);display:flex;flex-direction:column;overflow-y:auto}
.adv-form-stats{display:grid;grid-template-columns:1fr 1fr 1fr;border-bottom:1px solid rgba(255,255,255,.07)}
.adv-form-stat{padding:.75rem .9rem;text-align:center;border-right:1px solid rgba(255,255,255,.06)}
.adv-form-stat:last-child{border-right:none}
.adv-form-stat-val{font-size:1.4rem;font-weight:900;color:#fff;line-height:1}
.adv-form-stat-lbl{font-size:.6rem;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.07em;margin-top:.2rem;font-weight:700}
.adv-form-hdr{display:flex;align-items:center;gap:.55rem;padding:.9rem 1.1rem .75rem;border-bottom:1px solid rgba(255,255,255,.07)}
.adv-form-hdr-icon{width:28px;height:28px;border-radius:7px;background:rgba(176,106,255,.15);display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0}
.adv-form-hdr-title{font-size:.85rem;font-weight:800;color:#fff}
.adv-form-body{padding:1rem 1.1rem;flex:1}
.adv-form-group{margin-bottom:.9rem}
.adv-form-label{display:block;font-size:.62rem;font-weight:800;color:rgba(255,255,255,.32);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.38rem}
.adv-form-label .req{color:#ff3d57}
.adv-input{width:100%;padding:.6rem .85rem;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:8px;color:#fff;font-size:.875rem;transition:border-color .15s}
.adv-input:focus{outline:none;border-color:#b06aff;box-shadow:0 0 0 3px rgba(176,106,255,.12)}
.adv-input::placeholder{color:rgba(255,255,255,.22)}
textarea.adv-input{resize:vertical;min-height:110px}
select.adv-input{cursor:pointer}
select.adv-input option{background:#080f1a}
.adv-type-preview{display:flex;align-items:center;gap:.5rem;padding:.5rem .75rem;border-radius:7px;margin-bottom:.9rem;font-size:.78rem;font-weight:700;transition:all .25s}
.adv-broadcast-btn{display:flex;align-items:center;justify-content:center;gap:.5rem;width:calc(100% - 2.2rem);margin:0 1.1rem .9rem;padding:.8rem;background:linear-gradient(135deg,#aa0015,#ff1a3a);color:#fff;font-weight:800;font-size:.85rem;border:none;border-radius:10px;cursor:pointer;text-transform:uppercase;letter-spacing:.05em;box-shadow:0 4px 20px rgba(255,61,87,.3);transition:all .15s}
.adv-broadcast-btn:hover{filter:brightness(1.1);transform:translateY(-1px)}
.adv-info-box{margin:0 1.1rem .9rem;padding:.75rem .9rem;background:rgba(176,106,255,.06);border:1px solid rgba(176,106,255,.15);border-radius:9px;font-size:.75rem;color:rgba(255,255,255,.4);line-height:1.65}
.adv-form-links{display:flex;gap:.75rem;padding:.65rem 1.1rem;border-top:1px solid rgba(255,255,255,.06)}
.adv-form-link{font-size:.72rem;color:rgba(255,255,255,.3);text-decoration:none;transition:color .15s}
.adv-form-link:hover{color:#fff;text-decoration:none}

/* Flash */
.flash{position:fixed;top:62px;left:50%;transform:translateX(-50%);z-index:999;min-width:280px;max-width:460px;padding:.75rem 1.1rem;border-radius:10px;display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600;font-size:.85rem;backdrop-filter:blur(12px);animation:fl-in .25s ease;box-shadow:0 8px 40px rgba(0,0,0,.6)}
.flash-success{background:rgba(0,230,118,.1);color:#00e676;border:1px solid rgba(0,230,118,.25)}
.flash-error  {background:rgba(255,61,87,.1);color:#ff3d57;border:1px solid rgba(255,61,87,.25)}
.flash-info   {background:rgba(0,212,255,.1);color:#00d4ff;border:1px solid rgba(0,212,255,.25)}
.flash button {background:none;border:none;cursor:pointer;opacity:.6;font-size:1rem;color:inherit}
@keyframes fl-in{from{opacity:0;transform:translateX(-50%) translateY(-12px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}

@media(max-width:860px){.adv-sidebar{display:none}.adv-form-panel{display:none}}
</style>
</head>
<body>
<?php if ($flash_msg): ?>
<div class="flash flash-<?= h($flash_msg['type']) ?>" id="flash-msg">
    <span><?= h($flash_msg['msg']) ?></span>
    <button onclick="this.parentElement.remove()">✕</button>
</div>
<?php endif; ?>

<div class="adv-shell">

<!-- ══ SIDEBAR ══ -->
<aside class="adv-sidebar">
  <div class="adv-brand">
    <div class="adv-brand-row">
      <div class="adv-brand-icon" style="background:<?= $is_admin_u?'linear-gradient(135deg,#5500cc,#9900ff)':($is_mod_u?'linear-gradient(135deg,#0044aa,#0077ff)':'linear-gradient(135deg,#0044aa,#0077ff)') ?>;">🛡</div>
      <div class="adv-brand-name">Command Center</div>
    </div>
    <div class="adv-brand-sub" style="color:<?= $is_admin_u?'#b06aff':($is_mod_u?'#0099ff':'#00d4ff') ?>;">
      <?= $is_admin_u?'System Administrator':($is_mod_u?'Official Moderator':'Vigilance &amp; Precision') ?>
    </div>
  </div>

  <nav style="padding:.55rem 0;flex:1;">
    <div class="adv-nav-section">Main</div>
    <a href="<?= url($is_admin_u?'/admin/index.php':($is_mod_u?'/moderator/index.php':'/dashboard.php')) ?>" class="adv-nav-link"><span class="adv-nav-icon">⊞</span>Dashboard</a>
    <a href="<?= url('/map.php') ?>"         class="adv-nav-link"><span class="adv-nav-icon">🗺</span>Live Map</a>
    <a href="<?= url('/incidents.php') ?>"   class="adv-nav-link">
      <span class="adv-nav-icon">🚨</span><?= $is_admin_u?'Alerts':($is_mod_u?'Pending Reports':'Incidents') ?>
      <?php if($pending_cnt>0): ?><span class="adv-nav-badge"><?= $pending_cnt ?></span><?php endif; ?>
    </a>
    <a href="<?= url('/advisories.php') ?>"  class="adv-nav-link active <?= $is_admin_u?'purple':($is_mod_u?'blue':'') ?>"><span class="adv-nav-icon">📢</span>Advisories</a>
    <a href="<?= url('/notifications.php') ?>" class="adv-nav-link">
      <span class="adv-nav-icon">🔔</span>Notifications
      <?php if($unread_cnt>0): ?><span class="adv-nav-badge"><?= $unread_cnt ?></span><?php endif; ?>
    </a>
    <?php if($is_admin_u||$is_mod_u): ?>
    <a href="<?= url('/broadcast.php') ?>"   class="adv-nav-link"><span class="adv-nav-icon">📡</span>Broadcast</a>
    <?php endif; ?>
    <?php if($is_admin_u): ?>
    <div class="adv-nav-section">System</div>
    <a href="<?= url('/admin/channels.php') ?>"     class="adv-nav-link"><span class="adv-nav-icon">📡</span>Channels</a>
    <a href="<?= url('/admin/delivery-log.php') ?>" class="adv-nav-link"><span class="adv-nav-icon">📋</span>Delivery Log</a>
    <a href="<?= url('/admin/report.php') ?>"       class="adv-nav-link"><span class="adv-nav-icon">📊</span>Reports</a>
    <a href="<?= url('/admin/audit.php') ?>"        class="adv-nav-link"><span class="adv-nav-icon">🔍</span>Audit Log</a>
    <a href="<?= url('/moderator/index.php') ?>"    class="adv-nav-link"><span class="adv-nav-icon">🔐</span>Moderate</a>
    <?php elseif($is_mod_u): ?>
    <div class="adv-nav-section">System</div>
    <a href="<?= url('/admin/delivery-log.php') ?>" class="adv-nav-link"><span class="adv-nav-icon">📡</span>Delivery Log</a>
    <?php endif; ?>
    <a href="<?= url('/settings.php') ?>"    class="adv-nav-link"><span class="adv-nav-icon">⚙</span>Settings</a>
  </nav>

  <div class="adv-sidebar-bottom">
    <?php if($is_admin_u||$is_mod_u): ?>
    <a href="<?= url('/broadcast.php') ?>" class="adv-action-btn <?= $is_admin_u?'adv-action-purple':'adv-action-blue' ?>">📢 Broadcast Alert</a>
    <?php else: ?>
    <a href="<?= url('/report.php') ?>" class="adv-action-btn adv-action-red">🚨 Report Incident</a>
    <?php endif; ?>
    <div class="adv-bottom-links">
      <a href="<?= url('/dashboard.php') ?>" class="adv-bottom-link">← Feed</a>
      <a href="<?= url('/settings.php') ?>"  class="adv-bottom-link">⚙</a>
      <a href="<?= url('/logout.php') ?>"    class="adv-bottom-link danger" style="margin-left:auto;">↩ Logout</a>
    </div>
  </div>
</aside>

<!-- ══ MAIN ══ -->
<div class="adv-main">

  <!-- Topbar -->
  <header class="adv-topbar">
    <div class="adv-topbar-title">📢 Safety Advisories</div>
    <div class="adv-topbar-right">
      <form action="<?= url('/incidents.php') ?>" method="GET" class="adv-topbar-search">
        <span style="color:rgba(255,255,255,.3);font-size:.82rem;">🔍</span>
        <input type="text" name="q" placeholder="Search incidents..." value="<?= h($_GET['q']??'') ?>">
      </form>
      <a href="<?= url('/notifications.php') ?>" class="adv-topbar-icon">
        🔔<?php if($unread_cnt>0): ?><span class="adv-topbar-badge"><?= $unread_cnt ?></span><?php endif; ?>
      </a>
      <div class="adv-lang">
        <a href="?lang=en" class="<?= $lang==='en'?'active':'' ?>">EN</a>
        <span>|</span>
        <a href="?lang=lg" class="<?= $lang==='lg'?'active':'' ?>">LG</a>
      </div>
      <a href="<?= url('/settings.php') ?>" class="adv-user" title="<?= h($user['name']) ?> · Profile &amp; Settings">
        <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
        <?= render_avatar($user, 24) ?>
        <div class="adv-user-name"><?= h(explode(' ',$user['name'])[0]) ?></div>
      </a>
    </div>
  </header>

  <!-- Content: feed + form panel -->
  <div class="adv-content">

    <!-- ── LEFT: Advisory feed ── -->
    <div class="adv-feed">

      <!-- Page header -->
      <div class="adv-page-hdr">
        <div>
          <div class="adv-page-title">Safety Advisories</div>
          <div class="adv-page-sub">Official safety notices from LC officials and police · <?= $total_adv ?> issued</div>
        </div>
        <?php if($is_mod_u): ?>
        <button onclick="document.getElementById('adv-title-input').focus()" class="adv-issue-btn">
          ⚠ Issue New Advisory
        </button>
        <?php endif; ?>
      </div>

      <!-- Filter chips -->
      <div class="adv-filters">
        <button class="adv-chip active" onclick="filterAdv('all',this)">All</button>
        <button class="adv-chip" onclick="filterAdv('general',this)">📢 General Notice</button>
        <button class="adv-chip" onclick="filterAdv('warning',this)">⚠ Warning</button>
        <button class="adv-chip" onclick="filterAdv('alert',this)">🚨 Urgent Alert</button>
      </div>

      <!-- Advisory cards -->
      <?php if(empty($advisories)): ?>
      <div class="adv-empty">
        <div class="adv-empty-icon">📢</div>
        <div style="font-size:.9rem;font-weight:700;margin-bottom:.4rem;">No advisories issued yet.</div>
        <?php if($is_mod_u): ?><div style="font-size:.82rem;color:rgba(255,255,255,.2);">Use the form on the right to issue the first advisory.</div><?php endif; ?>
      </div>
      <?php else: ?>
      <?php foreach($advisories as $adv):
        $tc = $type_config[$adv['type']] ?? $type_config['general'];
      ?>
      <div class="adv-card adv-item" data-type="<?= h($adv['type']) ?>"
           style="background:<?= $tc['bg'] ?>;border-left-color:<?= $tc['color'] ?>;border:1px solid <?= $tc['border'] ?>;border-left:4px solid <?= $tc['color'] ?>;">
        <div class="adv-card-meta">
          <span class="adv-type-pill" style="background:<?= $tc['color'] ?>22;color:<?= $tc['color'] ?>;border:1px solid <?= $tc['color'] ?>44;">
            <?= $tc['icon'] ?> <?= strtoupper($adv['type']) ?>
          </span>
          <span class="adv-card-author">· Issued by <?= h(strtoupper($adv['author'])) ?> (<?= h(strtoupper($adv['role'])) ?>)</span>
        </div>
        <div class="adv-card-title"><?= h($adv['title']) ?></div>
        <div class="adv-card-msg"><?= h($adv['message']) ?></div>
        <div class="adv-card-footer">
          <span style="color:<?= $tc['color'] ?>;opacity:.7;">●</span>
          <?= date('d M Y, H:i',strtotime($adv['created_at'])) ?>
          <span style="margin-left:auto;"><?= ago($adv['created_at']) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>

    </div><!-- /adv-feed -->

    <!-- ── RIGHT: Form panel (mod/admin only) ── -->
    <?php if($is_mod_u): ?>
    <div class="adv-form-panel">

      <!-- Stats strip -->
      <div class="adv-form-stats">
        <div class="adv-form-stat">
          <div class="adv-form-stat-val"><?= $total_adv ?></div>
          <div class="adv-form-stat-lbl">Total</div>
        </div>
        <div class="adv-form-stat">
          <div class="adv-form-stat-val" style="color:#ff3d57;"><?= $alert_count ?></div>
          <div class="adv-form-stat-lbl">Alerts</div>
        </div>
        <div class="adv-form-stat">
          <div class="adv-form-stat-val" style="color:#ffb300;"><?= $warn_count ?></div>
          <div class="adv-form-stat-lbl">Warnings</div>
        </div>
      </div>

      <!-- Form header -->
      <div class="adv-form-hdr">
        <div class="adv-form-hdr-icon">📝</div>
        <div class="adv-form-hdr-title">Issue New Advisory</div>
      </div>

      <!-- Form -->
      <div class="adv-form-body">
        <form method="POST" id="adv-form">
          <div class="adv-form-group">
            <label class="adv-form-label">Advisory Type</label>
            <select name="adv_type" class="adv-input" id="adv-type-select" onchange="updateTypePreview(this.value)">
              <option value="general">General Notice</option>
              <option value="warning">Warning</option>
              <option value="alert">Urgent Alert</option>
            </select>
          </div>
          <!-- Type preview -->
          <div id="type-preview" class="adv-type-preview" style="background:rgba(0,212,255,.07);border:1px solid rgba(0,212,255,.15);color:#00d4ff;">
            📢 General Notice — will be sent as low priority
          </div>
          <div class="adv-form-group">
            <label class="adv-form-label">All Incidents <span class="req">*</span></label>
            <input type="text" name="title" id="adv-title-input" class="adv-input"
                   placeholder="e.g. Night Safety Warning — Zone B" required maxlength="120">
          </div>
          <div class="adv-form-group">
            <label class="adv-form-label">Message <span class="req">*</span></label>
            <textarea name="message" class="adv-input" rows="6"
                      placeholder="Describe the safety advisory. This will be broadcast to all registered community members via in-app, SMS, and email notifications..."
                      required minlength="10"></textarea>
          </div>
        </form>
      </div>

      <!-- Info box -->
      <div class="adv-info-box">
        📡 This advisory will be instantly broadcast to all active residents via in-app notifications. SMS and email delivery depends on channel configuration.
      </div>

      <!-- Broadcast button -->
      <button type="submit" form="adv-form" class="adv-broadcast-btn">
        ⚠ Broadcast Advisory
      </button>

      <!-- Footer links -->
      <div class="adv-form-links">
        <a href="<?= url('/admin/delivery-log.php') ?>" class="adv-form-link">📋 Delivery Log</a>
        <a href="<?= url('/admin/channels.php') ?>"     class="adv-form-link">⚙ Channel Settings</a>
      </div>

    </div><!-- /adv-form-panel -->
    <?php endif; ?>

  </div><!-- /adv-content -->
</div><!-- /adv-main -->
</div><!-- /adv-shell -->

<script>
function filterAdv(type, btn) {
    document.querySelectorAll('.adv-chip').forEach(c => c.classList.remove('active'));
    if (btn) btn.classList.add('active');
    document.querySelectorAll('.adv-item').forEach(card => {
        if (type === 'all' || card.dataset.type === type) {
            card.style.display = ''; card.style.opacity = '1';
        } else {
            card.style.opacity = '0'; card.style.transform = 'scale(.97)';
            setTimeout(() => { if (card.style.opacity === '0') card.style.display = 'none'; }, 200);
        }
    });
}

const typeConfig = {
    general: { bg:'rgba(0,212,255,.07)',  border:'rgba(0,212,255,.15)',  color:'#00d4ff', text:'📢 General Notice — sent as low priority' },
    warning: { bg:'rgba(255,179,0,.07)',  border:'rgba(255,179,0,.15)',  color:'#ffb300', text:'⚠ Warning — sent as medium priority' },
    alert:   { bg:'rgba(255,61,87,.07)',  border:'rgba(255,61,87,.15)',  color:'#ff3d57', text:'🚨 Urgent Alert — sent as HIGH priority' },
};
function updateTypePreview(val) {
    const cfg = typeConfig[val] || typeConfig.general;
    const el  = document.getElementById('type-preview');
    if (!el) return;
    el.style.background  = cfg.bg;
    el.style.borderColor = cfg.border;
    el.style.color       = cfg.color;
    el.textContent       = cfg.text;
}

const fl = document.getElementById('flash-msg');
if (fl) setTimeout(() => { fl.style.opacity='0'; fl.style.transition='opacity .4s'; setTimeout(()=>fl.remove(),400); }, 5000);
</script>
</body>
</html>
