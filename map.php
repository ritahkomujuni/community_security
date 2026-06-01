<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$db   = get_db();
$user = current_user();
$lang = get_lang();

$incidents = $db->query("
    SELECT id,title,type,description,location,latitude,longitude,status,created_at
    FROM incidents WHERE latitude IS NOT NULL AND longitude IS NOT NULL
    ORDER BY created_at DESC
")->fetchAll();

$incidents_json = json_encode(array_map(fn($i) => [
    'id'          => $i['id'],
    'title'       => $i['title'],
    'type'        => $i['type'],
    'description' => mb_strimwidth($i['description'],0,120,'…'),
    'location'    => $i['location'],
    'status'      => $i['status'],
    'lat'         => (float)$i['latitude'],
    'lng'         => (float)$i['longitude'],
], $incidents));

$type_counts = $db->query("SELECT type, COUNT(*) as c FROM incidents GROUP BY type ORDER BY c DESC")->fetchAll();
$total_map   = array_sum(array_column($type_counts,'c'));
$pending_cnt = (int)$db->query("SELECT COUNT(*) FROM incidents WHERE status='pending'")->fetchColumn();

$unread_stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$unread_stmt->execute([$user['id']]);
$unread_cnt = (int)$unread_stmt->fetchColumn();

$initials    = implode('', array_map(fn($w)=>strtoupper($w[0]), array_slice(explode(' ',$user['name']),0,2)));
$is_admin_u  = is_admin();
$is_mod_u    = is_moderator();

// Active nav detection
$_cur_nav = 'map.php';
if (!function_exists('map_active')) {
    function map_active(string $key, string $cur): string { return $cur === $key ? 'active' : ''; }
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Live Map — SafeKyebando</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.heat@0.2.0/dist/leaflet-heat.js"></script>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;overflow:hidden;font-family:'Inter',system-ui,sans-serif;background:#060c14;color:#eaf2fb}

/* ══ Full shell with sidebar ══ */
.map-shell{display:flex;height:100vh;overflow:hidden}

/* ══ Sidebar — identical to admin/moderator ══ */
.map-sidebar{
  width:210px;flex-shrink:0;background:#04090f;
  border-right:1px solid rgba(255,255,255,.07);
  display:flex;flex-direction:column;overflow-y:auto;
}
.map-brand{padding:1.1rem 1.1rem .85rem;border-bottom:1px solid rgba(255,255,255,.07)}
.map-brand-row{display:flex;align-items:center;gap:.55rem;margin-bottom:.15rem}
.map-brand-icon{
  width:32px;height:32px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  font-size:1rem;flex-shrink:0;
}
.map-brand-name{font-size:.9rem;font-weight:900;color:#fff;letter-spacing:-.2px}
.map-brand-sub{font-size:.58rem;font-weight:800;text-transform:uppercase;letter-spacing:.12em;margin-top:.1rem}
.map-nav-section{font-size:.58rem;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:rgba(255,255,255,.2);padding:.45rem 1.1rem .2rem;margin-top:.35rem}
.map-nav-link{
  display:flex;align-items:center;gap:.65rem;
  padding:.62rem 1.1rem;font-size:.8rem;font-weight:700;
  color:rgba(255,255,255,.38);text-decoration:none;
  border-left:3px solid transparent;transition:all .15s;
  text-transform:uppercase;letter-spacing:.04em;
}
.map-nav-link:hover{background:rgba(255,255,255,.04);color:rgba(255,255,255,.75);text-decoration:none}
.map-nav-link.active{background:rgba(0,212,255,.1);color:#00d4ff;border-left-color:#00d4ff}
.map-nav-link.active.purple{background:rgba(176,106,255,.1);color:#b06aff;border-left-color:#b06aff}
.map-nav-link.active.blue{background:rgba(0,119,255,.1);color:#0099ff;border-left-color:#0099ff}
.map-nav-icon{font-size:.9rem;width:17px;text-align:center;flex-shrink:0}
.map-nav-badge{margin-left:auto;background:#ff3d57;color:#fff;font-size:.55rem;font-weight:800;padding:1px 5px;border-radius:99px}
.map-sidebar-bottom{padding:.7rem 1.1rem .9rem;border-top:1px solid rgba(255,255,255,.07)}
.map-action-btn{
  display:flex;align-items:center;justify-content:center;gap:.45rem;
  width:100%;padding:.7rem;border:none;border-radius:9px;cursor:pointer;
  font-size:.8rem;font-weight:800;text-decoration:none;
  text-transform:uppercase;letter-spacing:.05em;transition:all .15s;
}
.map-action-btn:hover{filter:brightness(1.1);transform:translateY(-1px);text-decoration:none}
.map-action-red   {background:linear-gradient(135deg,#aa0015,#ff1a3a);color:#fff;box-shadow:0 4px 18px rgba(255,61,87,.3)}
.map-action-purple{background:linear-gradient(135deg,#7700cc,#b06aff);color:#fff;box-shadow:0 4px 18px rgba(176,106,255,.3)}
.map-action-blue  {background:linear-gradient(135deg,#0044aa,#0077ff);color:#fff;box-shadow:0 4px 18px rgba(0,119,255,.3)}
.map-bottom-links{display:flex;gap:.35rem;margin-top:.55rem;flex-wrap:wrap}
.map-bottom-link{font-size:.7rem;color:rgba(255,255,255,.28);text-decoration:none;padding:.22rem .32rem;border-radius:4px;transition:color .15s}
.map-bottom-link:hover{color:rgba(255,255,255,.65);text-decoration:none}
.map-bottom-link.danger{color:rgba(255,61,87,.6)}
.map-bottom-link.danger:hover{color:#ff3d57}

/* ══ Main area ══ */
.map-main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}

/* ══ Topbar ══ */
.map-topbar{
  height:52px;flex-shrink:0;display:flex;align-items:center;gap:.75rem;
  padding:0 1.5rem;background:#04090f;
  border-bottom:1px solid rgba(255,255,255,.07);
}
.map-topbar-title{font-size:1rem;font-weight:900;color:#fff;letter-spacing:.04em;text-transform:uppercase}
.map-topbar-tabs{display:flex;align-items:center;height:100%;margin-left:.5rem}
.map-topbar-tab{
  display:flex;align-items:center;height:100%;
  padding:0 .9rem;font-size:.8rem;font-weight:600;
  color:rgba(255,255,255,.4);text-decoration:none;
  border-bottom:2px solid transparent;transition:all .15s;white-space:nowrap;
}
.map-topbar-tab:hover{color:rgba(255,255,255,.75);text-decoration:none}
.map-topbar-tab.active{color:#fff;border-bottom-color:#fff}
.map-topbar-right{display:flex;align-items:center;gap:.55rem;margin-left:auto;flex-shrink:0}
.map-topbar-search{
  display:flex;align-items:center;gap:.4rem;
  background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);
  border-radius:8px;padding:.3rem .75rem;width:200px;
}
.map-topbar-search input{background:none;border:none;outline:none;color:#fff;font-size:.8rem;width:100%}
.map-topbar-search input::placeholder{color:rgba(255,255,255,.3)}
.map-topbar-icon{
  width:32px;height:32px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);
  font-size:.9rem;cursor:pointer;color:rgba(255,255,255,.55);
  text-decoration:none;position:relative;transition:background .15s;flex-shrink:0;
}
.map-topbar-icon:hover{background:rgba(255,255,255,.12);color:#fff;text-decoration:none}
.map-topbar-badge{position:absolute;top:2px;right:2px;background:#ff3d57;color:#fff;font-size:.5rem;font-weight:800;min-width:13px;height:13px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 2px}
.map-lang{display:flex;align-items:center;gap:.12rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);border-radius:7px;padding:.2rem .38rem}
.map-lang a{font-size:.68rem;font-weight:800;color:rgba(255,255,255,.35);padding:.1rem .28rem;border-radius:3px;text-decoration:none;transition:all .15s}
.map-lang a.active{color:#fff;background:rgba(255,255,255,.12)}
.map-lang a:hover{color:#fff;text-decoration:none}
.map-lang span{color:rgba(255,255,255,.15);font-size:.6rem}
.map-user{display:flex;align-items:center;gap:.4rem;padding:.25rem .55rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);border-radius:7px;cursor:pointer;text-decoration:none;transition:border-color .15s}
.map-user:hover{border-color:rgba(255,255,255,.25);text-decoration:none}
.map-user-av{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,#5500cc,#b06aff);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.62rem;color:#fff;flex-shrink:0}
.map-user-name{font-size:.75rem;font-weight:700;color:#fff;white-space:nowrap}

/* ══ Secondary system bar ══ */
.map-sysbar{
  height:32px;flex-shrink:0;display:flex;align-items:center;
  padding:0 1.5rem;gap:0;
  background:#04090f;border-bottom:1px solid rgba(255,255,255,.05);
}
.map-sysbar-label{font-size:.65rem;font-weight:700;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.08em;margin-right:.5rem}
.map-sysbar-link{font-size:.7rem;font-weight:600;color:rgba(255,255,255,.38);text-decoration:none;padding:0 .5rem;transition:color .15s}
.map-sysbar-link:hover{color:#fff;text-decoration:none}
.map-sysbar-sep{color:rgba(255,255,255,.12);font-size:.65rem}
.map-sysbar-right{margin-left:auto;display:flex;align-items:center;gap:.75rem;font-size:.7rem}
.map-sysbar-live{display:flex;align-items:center;gap:.35rem;color:#00e676;font-weight:700}
.map-sysbar-live-dot{width:6px;height:6px;border-radius:50%;background:#00e676;box-shadow:0 0 6px rgba(0,230,118,.8);animation:sbl 1.5s ease infinite}
@keyframes sbl{0%,100%{opacity:1}50%{opacity:.3}}

/* ══ Map body ══ */
.map-body{display:flex;flex:1;overflow:hidden}
.map-area{flex:1;position:relative;overflow:hidden;display:flex;flex-direction:column}

/* Filter overlay */
.map-filter-bar{
  position:absolute;top:14px;left:14px;z-index:100;
  background:rgba(6,12,20,.9);border:1px solid rgba(255,255,255,.1);
  border-radius:12px;padding:.65rem 1rem;
  backdrop-filter:blur(12px);
  display:flex;flex-direction:column;gap:.55rem;
}
.map-filter-title{display:flex;align-items:center;gap:.5rem;font-size:.82rem;font-weight:800;color:#fff}
.map-filter-btns{display:flex;gap:.35rem;flex-wrap:wrap}
.map-filter-btn{
  padding:.28rem .65rem;font-size:.68rem;font-weight:800;
  background:rgba(255,255,255,.07);color:rgba(255,255,255,.5);
  border:1px solid rgba(255,255,255,.1);border-radius:5px;
  cursor:pointer;text-transform:uppercase;letter-spacing:.05em;transition:all .15s;
}
.map-filter-btn:hover{background:rgba(255,255,255,.12);color:#fff}
.map-filter-btn.af{background:rgba(255,255,255,.18);color:#fff;border-color:rgba(255,255,255,.35)}
.map-filter-btn.heat{background:rgba(255,61,87,.12);color:#ff3d57;border-color:rgba(255,61,87,.25)}
.map-filter-btn.heat.af{background:rgba(255,61,87,.25);color:#fff;border-color:#ff3d57}
#map{flex:1;width:100%;height:100%}

/* ══ Right panel ══ */
.map-panel{
  width:255px;flex-shrink:0;background:#04090f;
  border-left:1px solid rgba(255,255,255,.07);
  display:flex;flex-direction:column;overflow-y:auto;
}
.map-panel-section{padding:.85rem 1.1rem .65rem;border-bottom:1px solid rgba(255,255,255,.06)}
.map-panel-section:last-child{border-bottom:none}
.map-panel-title{display:flex;align-items:center;gap:.5rem;font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.3);margin-bottom:.75rem}
.legend-item{display:flex;align-items:center;gap:.65rem;padding:.3rem 0;font-size:.82rem;color:rgba(255,255,255,.65)}
.legend-dot{width:11px;height:11px;border-radius:50%;flex-shrink:0}
.legend-divider{border:none;border-top:1px solid rgba(255,255,255,.06);margin:.5rem 0}
.legend-status{display:flex;align-items:center;gap:.65rem;padding:.28rem 0;font-size:.72rem;color:rgba(255,255,255,.4)}
.legend-status-dot{width:13px;height:13px;border-radius:50%;border:2px solid;flex-shrink:0}
.stat-row{margin-bottom:.72rem}
.stat-row-hdr{display:flex;justify-content:space-between;font-size:.8rem;margin-bottom:.25rem}
.stat-row-lbl{color:rgba(255,255,255,.65)}
.stat-row-val{color:rgba(255,255,255,.38);font-weight:700}
.stat-bar-bg{height:3px;background:rgba(255,255,255,.07);border-radius:99px;overflow:hidden}
.stat-bar-fill{height:100%;border-radius:99px;transition:width .5s}
.map-export-btn{
  display:flex;align-items:center;justify-content:center;gap:.5rem;
  width:calc(100% - 2.2rem);margin:0 1.1rem .9rem;padding:.7rem;
  background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);
  border-radius:9px;font-size:.78rem;font-weight:700;color:rgba(255,255,255,.55);
  cursor:pointer;text-decoration:none;transition:all .15s;
  text-transform:uppercase;letter-spacing:.05em;
}
.map-export-btn:hover{background:rgba(255,255,255,.1);color:#fff;text-decoration:none}
.map-panel-footer{margin-top:auto;padding:.75rem 1.1rem;border-top:1px solid rgba(255,255,255,.05);font-size:.62rem;color:rgba(255,255,255,.2);line-height:1.6}

/* Flash */
.flash{position:fixed;top:94px;left:50%;transform:translateX(-50%);z-index:999;min-width:280px;max-width:460px;padding:.75rem 1.1rem;border-radius:10px;display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600;font-size:.85rem;backdrop-filter:blur(12px);animation:fl-in .25s ease;box-shadow:0 8px 40px rgba(0,0,0,.6)}
.flash-success{background:rgba(0,230,118,.1);color:#00e676;border:1px solid rgba(0,230,118,.25)}
.flash-error  {background:rgba(255,61,87,.1);color:#ff3d57;border:1px solid rgba(255,61,87,.25)}
.flash button {background:none;border:none;cursor:pointer;opacity:.6;font-size:1rem;color:inherit}
@keyframes fl-in{from{opacity:0;transform:translateX(-50%) translateY(-12px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}

@media(max-width:900px){.map-sidebar{display:none}.map-panel{display:none}}
</style>
</head>
<body>
<?php $flash = get_flash(); if ($flash): ?>
<div class="flash flash-<?= h($flash['type']) ?>" id="flash-msg">
    <span><?= h($flash['msg']) ?></span>
    <button onclick="this.parentElement.remove()">✕</button>
</div>
<?php endif; ?>

<div class="map-shell">

<!-- ══ SIDEBAR ══ -->
<aside class="map-sidebar">
  <div class="map-brand">
    <div class="map-brand-row">
      <div class="map-brand-icon" style="background:<?= $is_admin_u?'linear-gradient(135deg,#5500cc,#9900ff)':($is_mod_u?'linear-gradient(135deg,#0044aa,#0077ff)':'linear-gradient(135deg,#0044aa,#0077ff)') ?>;">🛡</div>
      <div class="map-brand-name">Command Center</div>
    </div>
    <div class="map-brand-sub" style="color:<?= $is_admin_u?'#b06aff':($is_mod_u?'#0099ff':'#00d4ff') ?>;">
      <?= $is_admin_u?'System Administrator':($is_mod_u?'Official Moderator':'Vigilance &amp; Precision') ?>
    </div>
  </div>

  <nav style="padding:.55rem 0;flex:1;">
    <div class="map-nav-section">Main</div>
    <a href="<?= url($is_admin_u?'/admin/index.php':($is_mod_u?'/moderator/index.php':'/dashboard.php')) ?>" class="map-nav-link"><span class="map-nav-icon">⊞</span>Dashboard</a>
    <a href="<?= url('/map.php') ?>" class="map-nav-link active <?= $is_admin_u?'purple':($is_mod_u?'blue':'') ?>"><span class="map-nav-icon">🗺</span>Live Map</a>
    <a href="<?= url('/incidents.php') ?>" class="map-nav-link">
      <span class="map-nav-icon">🚨</span><?= $is_admin_u?'Alerts':($is_mod_u?'Pending Reports':'Incidents') ?>
      <?php if($pending_cnt>0): ?><span class="map-nav-badge"><?= $pending_cnt ?></span><?php endif; ?>
    </a>
    <a href="<?= url('/advisories.php') ?>" class="map-nav-link"><span class="map-nav-icon">📢</span>Advisories</a>
    <a href="<?= url('/notifications.php') ?>" class="map-nav-link">
      <span class="map-nav-icon">🔔</span>Notifications
      <?php if($unread_cnt>0): ?><span class="map-nav-badge"><?= $unread_cnt ?></span><?php endif; ?>
    </a>
    <?php if($is_admin_u||$is_mod_u): ?>
    <a href="<?= url('/broadcast.php') ?>" class="map-nav-link"><span class="map-nav-icon">📡</span>Broadcast</a>
    <?php endif; ?>
    <?php if($is_admin_u): ?>
    <div class="map-nav-section">System</div>
    <a href="<?= url('/admin/channels.php') ?>"     class="map-nav-link"><span class="map-nav-icon">📡</span>Channels</a>
    <a href="<?= url('/admin/delivery-log.php') ?>" class="map-nav-link"><span class="map-nav-icon">📋</span>Delivery Log</a>
    <a href="<?= url('/admin/report.php') ?>"       class="map-nav-link"><span class="map-nav-icon">📊</span>Reports</a>
    <a href="<?= url('/admin/audit.php') ?>"        class="map-nav-link"><span class="map-nav-icon">🔍</span>Audit Log</a>
    <a href="<?= url('/moderator/index.php') ?>"    class="map-nav-link"><span class="map-nav-icon">🔐</span>Moderate</a>
    <?php elseif($is_mod_u): ?>
    <div class="map-nav-section">System</div>
    <a href="<?= url('/admin/delivery-log.php') ?>" class="map-nav-link"><span class="map-nav-icon">📡</span>Delivery Log</a>
    <?php endif; ?>
    <a href="<?= url('/settings.php') ?>" class="map-nav-link"><span class="map-nav-icon">⚙</span>Settings</a>
  </nav>

  <div class="map-sidebar-bottom">
    <a href="<?= url('/report.php') ?>" class="map-action-btn map-action-red">🚨 Report Incident</a>
    <div class="map-bottom-links">
      <a href="<?= url('/dashboard.php') ?>" class="map-bottom-link">← Feed</a>
      <a href="<?= url('/settings.php') ?>"  class="map-bottom-link">⚙</a>
      <a href="<?= url('/logout.php') ?>"    class="map-bottom-link danger" style="margin-left:auto;">↩ Logout</a>
    </div>
  </div>
</aside>

<!-- ══ MAIN ══ -->
<div class="map-main">

  <!-- Topbar -->
  <header class="map-topbar">
    <div class="map-topbar-title">Kyebando Security</div>
    <div class="map-topbar-tabs">
      <a href="<?= url($is_admin_u?'/admin/index.php':($is_mod_u?'/moderator/index.php':'/dashboard.php')) ?>" class="map-topbar-tab">Dashboard</a>
      <a href="<?= url('/map.php') ?>"         class="map-topbar-tab active">Live Map</a>
      <a href="<?= url('/incidents.php') ?>"   class="map-topbar-tab">Alerts</a>
      <a href="<?= url('/advisories.php') ?>"  class="map-topbar-tab">Advisories</a>
      <?php if($is_admin_u): ?>
      <a href="<?= url('/admin/index.php?tab=analytics') ?>" class="map-topbar-tab">Analytics</a>
      <a href="<?= url('/admin/users.php') ?>"              class="map-topbar-tab">Users</a>
      <?php endif; ?>
    </div>
    <div class="map-topbar-right">
      <form action="<?= url('/incidents.php') ?>" method="GET" class="map-topbar-search">
        <span style="color:rgba(255,255,255,.3);font-size:.82rem;">🔍</span>
        <input type="text" name="q" placeholder="Search incidents..." value="<?= h($_GET['q']??'') ?>">
      </form>
      <a href="<?= url('/notifications.php') ?>" class="map-topbar-icon">
        🔔<?php if($unread_cnt>0): ?><span class="map-topbar-badge"><?= $unread_cnt ?></span><?php endif; ?>
      </a>
      <div class="map-lang">
        <a href="?lang=en" class="<?= $lang==='en'?'active':'' ?>">EN</a>
        <span>|</span>
        <a href="?lang=lg" class="<?= $lang==='lg'?'active':'' ?>">LG</a>
      </div>
      <a href="<?= url('/settings.php') ?>" class="map-user" title="<?= h($user['name']) ?> · Profile &amp; Settings">
        <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
        <?= render_avatar($user, 24) ?>
        <div class="map-user-name"><?= h(explode(' ',$user['name'])[0]) ?></div>
      </a>
    </div>
  </header>

  <!-- Secondary system bar -->
  <div class="map-sysbar">
    <?php if($is_admin_u): ?>
    <span class="map-sysbar-label">System:</span>
    <a href="<?= url('/admin/channels.php') ?>"     class="map-sysbar-link">Channels</a>
    <span class="map-sysbar-sep">|</span>
    <a href="<?= url('/admin/delivery-log.php') ?>" class="map-sysbar-link">Delivery Log</a>
    <span class="map-sysbar-sep">|</span>
    <a href="<?= url('/admin/report.php') ?>"       class="map-sysbar-link">Reports</a>
    <span class="map-sysbar-sep">|</span>
    <a href="<?= url('/admin/audit.php') ?>"        class="map-sysbar-link">Audit Log</a>
    <?php elseif($is_mod_u): ?>
    <span class="map-sysbar-label">Moderator:</span>
    <a href="<?= url('/moderator/index.php') ?>"    class="map-sysbar-link">Dashboard</a>
    <span class="map-sysbar-sep">|</span>
    <a href="<?= url('/broadcast.php') ?>"          class="map-sysbar-link">Broadcast</a>
    <?php else: ?>
    <span class="map-sysbar-label">Quick:</span>
    <a href="<?= url('/report.php') ?>"             class="map-sysbar-link">🚨 Report</a>
    <span class="map-sysbar-sep">|</span>
    <a href="<?= url('/anonymous.php') ?>"          class="map-sysbar-link">🕵 Anonymous Tip</a>
    <?php endif; ?>
    <div class="map-sysbar-right">
      <div class="map-sysbar-live"><div class="map-sysbar-live-dot"></div>Live Map: <?= count($incidents) ?> incidents plotted</div>
      <span style="color:rgba(255,255,255,.25);"><?= WARD_NAME ?></span>
    </div>
  </div>

  <!-- Map body -->
  <div class="map-body">

    <!-- Map area -->
    <div class="map-area">
      <div class="map-filter-bar">
        <div class="map-filter-title">📍 <?= WARD_NAME ?> — Incident Map</div>
        <div class="map-filter-btns">
          <button class="map-filter-btn af" id="filter-all"        onclick="filterMap('all',this)">All</button>
          <button class="map-filter-btn"    id="filter-theft"      onclick="filterMap('theft',this)">Theft</button>
          <button class="map-filter-btn"    id="filter-burglary"   onclick="filterMap('burglary',this)">Burglary</button>
          <button class="map-filter-btn"    id="filter-assault"    onclick="filterMap('assault',this)">Assault</button>
          <button class="map-filter-btn"    id="filter-suspicious" onclick="filterMap('suspicious',this)">Suspicious</button>
          <button class="map-filter-btn"    id="filter-vandalism"  onclick="filterMap('vandalism',this)">Vandalism</button>
          <button class="map-filter-btn heat" id="filter-heat"     onclick="toggleHeat(this)">🔴 Heatmap</button>
        </div>
      </div>
      <div id="map"></div>
    </div>

    <!-- Right panel -->
    <div class="map-panel">

      <!-- Legend -->
      <div class="map-panel-section">
        <div class="map-panel-title">🗺 Map Legend</div>
        <?php
        $legend=[['#ff3d57','Theft / Robbery'],['#ff7043','Burglary'],['#b06aff','Assault'],['#00d4ff','Suspicious Activity'],['#ffb300','Vandalism'],['#ff9800','Fraud'],['#ff5722','Fire']];
        foreach($legend as [$col,$lbl]):
        ?>
        <div class="legend-item">
          <div class="legend-dot" style="background:<?= $col ?>;box-shadow:0 0 5px <?= $col ?>66;"></div>
          <?= $lbl ?>
        </div>
        <?php endforeach; ?>
        <hr class="legend-divider">
        <div class="legend-status"><div class="legend-status-dot" style="border-color:rgba(255,255,255,.6);width:15px;height:15px;"></div><span style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;">Verified Incident</span></div>
        <div class="legend-status"><div class="legend-status-dot" style="border-color:rgba(255,255,255,.3);width:10px;height:10px;"></div><span style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;">Pending Verification</span></div>
      </div>

      <!-- Statistical Breakdown -->
      <div class="map-panel-section">
        <div class="map-panel-title">📊 Statistical Breakdown</div>
        <?php
        $bar_colors=['theft'=>'#ff3d57','burglary'=>'#ff7043','assault'=>'#b06aff','suspicious'=>'#00d4ff','vandalism'=>'#ffb300','fraud'=>'#ff9800','fire'=>'#ff5722','other'=>'#7fb3d3'];
        if(empty($type_counts)):
        ?>
        <div style="font-size:.8rem;color:rgba(255,255,255,.3);">No incidents with GPS data yet.</div>
        <?php else: ?>
        <?php foreach($type_counts as $tc):
          $pct=$total_map?round($tc['c']/$total_map*100):0;
          $col=$bar_colors[$tc['type']]??'#7fb3d3';
        ?>
        <div class="stat-row">
          <div class="stat-row-hdr">
            <span class="stat-row-lbl"><?= h(INCIDENT_TYPES[$tc['type']]??$tc['type']) ?></span>
            <span class="stat-row-val"><?= $tc['c'] ?></span>
          </div>
          <div class="stat-bar-bg"><div class="stat-bar-fill" style="width:<?= $pct ?>%;background:<?= $col ?>;"></div></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- Export -->
      <a href="<?= url('/admin/report.php') ?>" class="map-export-btn">📋 Export Incident Report</a>

      <!-- Footer -->
      <div class="map-panel-footer">
        KYEBANDO COMMUNITY SECURITY SYSTEM<br>
        V<?= APP_VERSION ?> · SECURED ACCESS ONLY
      </div>

    </div><!-- /map-panel -->
  </div><!-- /map-body -->
</div><!-- /map-main -->
</div><!-- /map-shell -->

<script>
const INCIDENTS = <?= $incidents_json ?>;
const TYPE_COLORS = {theft:'#ff3d57',burglary:'#ff7043',assault:'#b06aff',suspicious:'#00d4ff',vandalism:'#ffb300',fraud:'#ff9800',fire:'#ff5722',other:'#7fb3d3'};

const map = L.map('map',{zoomControl:false,attributionControl:false}).setView([<?= WARD_LAT ?>,<?= WARD_LNG ?>],14);
L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',{maxZoom:19}).addTo(map);
L.control.zoom({position:'bottomleft'}).addTo(map);

let markers=[],heatLayer=null,heatOn=false;

function addMarkers(data){
    markers.forEach(m=>map.removeLayer(m));markers=[];
    data.forEach(inc=>{
        const c=TYPE_COLORS[inc.type]||'#7fb3d3';
        const r=inc.status==='verified'?12:7;
        const mk=L.circleMarker([inc.lat,inc.lng],{radius:r,color:c,fillColor:c,fillOpacity:inc.status==='verified'?.85:.55,weight:inc.status==='verified'?2.5:1.5}).addTo(map);
        mk.bindPopup(`<div style="background:#0a1929;color:#eaf2fb;padding:10px;border-radius:9px;min-width:200px;font-size:12px;border:1px solid rgba(255,255,255,.1);">
            <b style="color:${c};">${inc.title}</b><br>
            <span style="color:rgba(255,255,255,.5);">${inc.description}</span>
            ${inc.location?'<br><span style="color:rgba(255,255,255,.3);">📍 '+inc.location+'</span>':''}
            <br><div style="margin-top:6px;display:flex;justify-content:space-between;">
                <span style="font-size:10px;color:rgba(255,255,255,.3);text-transform:uppercase;">${inc.type}·${inc.status}</span>
                <a href="/community-security/incident.php?id=${inc.id}" style="font-size:11px;color:#b06aff;font-weight:700;text-decoration:none;">View →</a>
            </div></div>`);
        markers.push(mk);
    });
}

function filterMap(type,btn){
    document.querySelectorAll('.map-filter-btn:not(.heat)').forEach(b=>{b.classList.remove('af')});
    if(btn&&!btn.classList.contains('heat'))btn.classList.add('af');
    addMarkers(type==='all'?INCIDENTS:INCIDENTS.filter(i=>i.type===type));
}

function toggleHeat(btn){
    heatOn=!heatOn;
    if(heatOn){
        heatLayer=L.heatLayer(INCIDENTS.map(i=>[i.lat,i.lng,.8]),{radius:35,blur:25,maxZoom:17,gradient:{0.2:'#3fb950',0.5:'#d29922',0.8:'#f85149',1:'#ff0000'}}).addTo(map);
        markers.forEach(m=>map.removeLayer(m));
        btn.classList.add('af');btn.textContent='📍 Markers';
    }else{
        if(heatLayer){map.removeLayer(heatLayer);heatLayer=null;}
        addMarkers(INCIDENTS);
        btn.classList.remove('af');btn.textContent='🔴 Heatmap';
    }
}

addMarkers(INCIDENTS);

const fl=document.getElementById('flash-msg');
if(fl)setTimeout(()=>{fl.style.opacity='0';fl.style.transition='opacity .4s';setTimeout(()=>fl.remove(),400);},5000);
</script>
</body>
</html>
