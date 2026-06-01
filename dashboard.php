<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
auth_check();

$db   = get_db();
$user = current_user();
$lang = get_lang();

// ── Data queries ──
$total    = $db->query("SELECT COUNT(*) FROM incidents")->fetchColumn();
$pending  = $db->query("SELECT COUNT(*) FROM incidents WHERE status='pending'")->fetchColumn();
$verified = $db->query("SELECT COUNT(*) FROM incidents WHERE status='verified'")->fetchColumn();
$today    = $db->query("SELECT COUNT(*) FROM incidents WHERE date(created_at)=date('now')")->fetchColumn();
$week_inc = $db->query("SELECT COUNT(*) FROM incidents WHERE status='verified' AND created_at>=date('now','-7 days')")->fetchColumn();
$safety   = max(60, 100 - ($week_inc * 4));
$total_members = $db->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();
$avg_resp = $db->query("SELECT AVG((julianday(verified_at)-julianday(created_at))*1440) FROM incidents WHERE verified_at IS NOT NULL")->fetchColumn();
$avg_resp = $avg_resp ? round($avg_resp) . ' min' : 'N/A';

$alerts = $db->query("
    SELECT a.*, i.type, i.title, i.location, i.description
    FROM alerts a JOIN incidents i ON a.incident_id=i.id
    ORDER BY a.created_at DESC LIMIT 30
")->fetchAll();

$advisories = $db->query("
    SELECT ad.*, u.name as author FROM advisories ad JOIN users u ON ad.created_by=u.id
    ORDER BY ad.created_at DESC LIMIT 5
")->fetchAll();

$stmt = $db->prepare("SELECT * FROM incidents WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$user['id']]);
$my_reports = $stmt->fetchAll();

// Map incidents
$map_incs = $db->query("
    SELECT id,title,type,description,location,latitude,longitude,status
    FROM incidents WHERE latitude IS NOT NULL AND longitude IS NOT NULL
    ORDER BY created_at DESC LIMIT 50
")->fetchAll();
$map_json = json_encode(array_map(fn($i)=>[
    'id'=>$i['id'],'title'=>$i['title'],'type'=>$i['type'],
    'desc'=>mb_strimwidth($i['description'],0,80,'…'),
    'loc'=>$i['location'],'status'=>$i['status'],
    'lat'=>(float)$i['latitude'],'lng'=>(float)$i['longitude'],
],$map_incs));

// Safety tips (rotate daily)
$tips_en = [
    ['Secure Your Perimeter','Ensure all entry points are well-lit at night. Motion-activated lighting is 70% more effective at deterring unauthorized entry than static lighting.'],
    ['Travel in Groups','Avoid walking alone after 9 PM. Travel with neighbours and use well-lit routes through Kyebando Ward.'],
    ['Know Your Neighbours','A connected community is a safer one. Introduce yourself to neighbours — they are your first line of defence.'],
    ['Report Suspicious Activity','If something feels wrong, report it immediately. Early reports prevent incidents from escalating.'],
    ['Keep Emergency Numbers Ready','Save 999 (Police) and 112 (Emergency) on your phone. Every second counts in an emergency.'],
    ['Lock Up Properly','Double-check doors and windows before sleeping. Most burglaries happen through unlocked entry points.'],
    ['Use Anonymous Tips','You can report without revealing your identity. Anonymous tips are just as valuable to our officers.'],
];
$tips_lg = [
    ['Linda Ekifo Kyo','Kakasa nti ebisulo byonna birina omusana ekiro. Omusana ogukozesa motion gukuuma obulungi okusingira omusana ogutaliwo.'],
    ['Tambula n\'Abantu','Weewale okutambula wekka oluvannyuma lwa 9 PM. Tambula n\'abantu ab\'ekitundu era kozesa ebiira ebiriko omusana.'],
    ['Manya Abantu b\'Ekitundu','Ekitundu ekimanyana kirinzibwa bulungi. Weebaza eri abantu ab\'ekitundu — bo balinda obukuumi bwo.'],
    ['Tunga Ebikolwa Ebyekisa','Bw\'olaba ekintu ekikyamu, tunga mangu. Okutunga mangu kukuuma ebikolwa okuva mu kukula.'],
    ['Tereka Enamba z\'Obuyambi','Tereka 999 (Abapoliisi) ne 112 (Obuyambi) ku simu yo. Ekiseera kyonna kirina omuwendo mu kiseera ky\'entiisa.'],
    ['Ssa Emikutu Bulungi','Kebera emikutu n\'emizigo nga togenda kulala. Obubbi bungi butuuka mu bisulo ebitassibwa.'],
    ['Kozesa Bubuuzo Obutali na Linnya','Osobola okutunga nga tolina linnya. Bubuuzo obutali na linnya bwagasa abapoliisi nga bubuuzo obulina linnya.'],
];
$tips = $lang === 'lg' ? $tips_lg : $tips_en;
$tip  = $tips[date('N') % count($tips)]; // rotate by day of week

// Status determination
$status_label = $lang === 'lg' ? 'OBUKUUMI: BULUNGI' : 'COMMUNITY SECURITY STATUS: SECURE';
$status_color = '#00e676';
$status_dot   = '#00e676';
if ($week_inc >= 5) {
    $status_label = $lang === 'lg' ? 'OBUKUUMI: MULANGIRA' : 'COMMUNITY SECURITY STATUS: ELEVATED';
    $status_color = '#ffb300'; $status_dot = '#ffb300';
}
if ($week_inc >= 10) {
    $status_label = $lang === 'lg' ? 'OBUKUUMI: ENTIISA' : 'COMMUNITY SECURITY STATUS: HIGH ALERT';
    $status_color = '#ff3d57'; $status_dot = '#ff3d57';
}
$status_sub = $lang === 'lg'
    ? "Kikuumuddwako " . ago(date('Y-m-d H:i:s')) . " | Ebisenge byonna bikolagana mu ngeri entuufu"
    : "Updated " . ago(date('Y-m-d H:i:s')) . " | All sectors responding within normal parameters";

// Unread notifications
$unread_notif = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$unread_notif->execute([$user['id']]);
$unread_cnt = (int)$unread_notif->fetchColumn();

$initials = implode('', array_map(fn($w)=>strtoupper($w[0]), array_slice(explode(' ',$user['name']),0,2)));

// Render — NO standard layout wrapper, we build our own shell
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $lang==='lg' ? 'Amakuru g\'Obukuumi' : 'Command Center' ?> — SafeKyebando</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
/* ── Command Center Shell ── */
.cc-shell{display:flex;height:100vh;overflow:hidden;background:var(--bg)}

/* ── Left Sidebar ── */
.cc-sidebar{
  width:210px;flex-shrink:0;
  background:#060e18;
  border-right:1px solid var(--border);
  display:flex;flex-direction:column;
  overflow-y:auto;
}
.cc-sidebar-brand{
  padding:1.25rem 1.1rem .9rem;
  border-bottom:1px solid var(--border);
}
.cc-brand-top{display:flex;align-items:center;gap:.55rem;margin-bottom:.2rem}
.cc-brand-icon{
  width:32px;height:32px;border-radius:8px;
  background:linear-gradient(135deg,#0055aa,#0099ff);
  display:flex;align-items:center;justify-content:center;
  font-size:1rem;flex-shrink:0;
}
.cc-brand-name{font-size:.95rem;font-weight:900;color:var(--text);letter-spacing:-.2px}
.cc-brand-sub{font-size:.62rem;color:var(--text3);text-transform:uppercase;letter-spacing:.1em;font-weight:700;margin-left:2.4rem}

.cc-nav{padding:.75rem 0;flex:1}
.cc-nav-section{
  font-size:.6rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.1em;color:var(--text3);
  padding:.5rem 1.1rem .3rem;margin-top:.5rem;
}
.cc-nav-link{
  display:flex;align-items:center;gap:.7rem;
  padding:.65rem 1.1rem;
  font-size:.85rem;font-weight:600;color:var(--text3);
  text-decoration:none;transition:all .15s;
  border-left:3px solid transparent;
  position:relative;
}
.cc-nav-link:hover{background:rgba(255,255,255,.04);color:var(--text);text-decoration:none}
.cc-nav-link.active{
  background:rgba(0,153,255,.1);color:var(--neon);
  border-left-color:var(--neon);
}
.cc-nav-icon{font-size:.95rem;width:18px;text-align:center;flex-shrink:0}
.cc-nav-badge{
  margin-left:auto;background:var(--red);color:#fff;
  font-size:.58rem;font-weight:800;padding:1px 6px;border-radius:99px;
}

.cc-sidebar-bottom{
  padding:.75rem 1.1rem 1rem;
  border-top:1px solid var(--border);
}
.cc-report-btn{
  display:flex;align-items:center;justify-content:center;gap:.5rem;
  width:100%;padding:.75rem;
  background:linear-gradient(135deg,var(--red),#cc1f38);
  color:#fff;font-weight:800;font-size:.85rem;
  border:none;border-radius:var(--radius-sm);
  cursor:pointer;text-decoration:none;
  box-shadow:var(--glow-red);transition:all .15s;
  text-transform:uppercase;letter-spacing:.05em;
}
.cc-report-btn:hover{filter:brightness(1.12);color:#fff;text-decoration:none}
.cc-sidebar-settings{
  display:flex;gap:.5rem;margin-top:.65rem;
}
.cc-set-link{
  display:flex;align-items:center;gap:.35rem;
  font-size:.75rem;color:var(--text3);text-decoration:none;
  padding:.3rem .4rem;border-radius:5px;transition:color .15s;
}
.cc-set-link:hover{color:var(--text);text-decoration:none}

/* ── Main area ── */
.cc-main{
  flex:1;display:flex;flex-direction:column;
  overflow:hidden;min-width:0;
}

/* ── Top bar ── */
.cc-topbar{
  height:56px;flex-shrink:0;
  display:flex;align-items:center;gap:.75rem;
  padding:0 1.5rem;
  background:#060e18;border-bottom:1px solid var(--border);
}
.cc-topbar-title{
  font-size:1.1rem;font-weight:900;color:var(--text);
  letter-spacing:.05em;text-transform:uppercase;
}
.cc-topbar-search{
  display:flex;align-items:center;gap:.4rem;
  background:var(--bg3);border:1px solid var(--border);
  border-radius:var(--radius-sm);padding:.32rem .75rem;
  flex:1;max-width:280px;margin-left:auto;
}
.cc-topbar-search input{background:none;border:none;outline:none;color:var(--text);font-size:.82rem;width:100%}
.cc-topbar-search input::placeholder{color:var(--text3)}
.cc-topbar-icon{
  width:36px;height:36px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  background:var(--bg3);border:1px solid var(--border);
  font-size:1rem;cursor:pointer;color:var(--text2);
  text-decoration:none;position:relative;transition:background .15s;
  flex-shrink:0;
}
.cc-topbar-icon:hover{background:var(--bg4);color:var(--text);text-decoration:none}
.cc-topbar-badge{
  position:absolute;top:2px;right:2px;
  background:var(--red);color:#fff;
  font-size:.52rem;font-weight:800;
  min-width:14px;height:14px;border-radius:99px;
  display:flex;align-items:center;justify-content:center;padding:0 2px;
}
.cc-lang{
  display:flex;align-items:center;gap:.15rem;
  background:var(--bg3);border:1px solid var(--border);
  border-radius:var(--radius-sm);padding:.25rem .4rem;
  flex-shrink:0;
}
.cc-lang a{font-size:.68rem;font-weight:800;color:var(--text3);padding:.1rem .28rem;border-radius:3px;text-decoration:none;transition:all .15s}
.cc-lang a.active{color:var(--neon);background:rgba(0,212,255,.1)}
.cc-lang a:hover{color:var(--neon);text-decoration:none}
.cc-lang span{color:var(--border2);font-size:.6rem}

.cc-user{
  display:flex;align-items:center;gap:.5rem;
  padding:.3rem .6rem;background:var(--bg3);
  border:1px solid var(--border);border-radius:var(--radius-sm);
  cursor:pointer;flex-shrink:0;
  text-decoration:none;
}
.cc-user:hover{border-color:var(--neon);text-decoration:none}
.cc-user-av{
  width:28px;height:28px;border-radius:50%;
  background:linear-gradient(135deg,var(--primary),var(--purple));
  display:flex;align-items:center;justify-content:center;
  font-weight:800;font-size:.65rem;color:#fff;flex-shrink:0;
}
.cc-user-name{font-size:.78rem;font-weight:700;color:var(--text);max-width:90px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* ── Content area ── */
.cc-content{
  flex:1;overflow-y:auto;
  padding:1.25rem 1.5rem;
  display:flex;flex-direction:column;gap:1.1rem;
}

/* ── Status Banner ── */
.cc-status-banner{
  border-radius:var(--radius);
  padding:1.5rem 2rem;
  background:linear-gradient(135deg,#060e18 0%,#0a1929 60%,#060e18 100%);
  border:1px solid var(--border);
  position:relative;overflow:hidden;
  display:flex;align-items:center;gap:1.25rem;
  min-height:90px;
}
.cc-status-banner::before{
  content:'';position:absolute;inset:0;
  background-image:
    linear-gradient(rgba(0,212,255,.025) 1px,transparent 1px),
    linear-gradient(90deg,rgba(0,212,255,.025) 1px,transparent 1px);
  background-size:40px 40px;
}
.cc-status-dot{
  width:14px;height:14px;border-radius:50%;
  flex-shrink:0;position:relative;z-index:1;
  animation:status-pulse 2s ease infinite;
}
@keyframes status-pulse{0%,100%{box-shadow:0 0 0 0 currentColor}50%{box-shadow:0 0 0 8px transparent}}
.cc-status-text{position:relative;z-index:1}
.cc-status-title{font-size:1.35rem;font-weight:900;color:#fff;letter-spacing:.04em;text-transform:uppercase}
.cc-status-sub{font-size:.8rem;color:rgba(255,255,255,.5);margin-top:.25rem}
.cc-status-stats{
  margin-left:auto;display:flex;gap:1.5rem;
  position:relative;z-index:1;flex-shrink:0;
}
.cc-stat-mini{text-align:center}
.cc-stat-mini-val{font-size:1.5rem;font-weight:900;color:var(--text);line-height:1}
.cc-stat-mini-lbl{font-size:.65rem;color:var(--text3);text-transform:uppercase;letter-spacing:.07em;font-weight:700;margin-top:.2rem}

/* ── Two-column body ── */
.cc-body{display:grid;grid-template-columns:1fr 300px;gap:1.1rem;align-items:start}

/* ── Alert Feed Card ── */
.cc-feed-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius)}
.cc-feed-header{
  display:flex;align-items:center;justify-content:space-between;
  padding:.85rem 1.25rem;border-bottom:1px solid var(--border);
}
.cc-feed-title{
  display:flex;align-items:center;gap:.55rem;
  font-size:.9rem;font-weight:800;color:var(--text);
}
.cc-live-dot{
  width:8px;height:8px;border-radius:50%;
  background:var(--green);box-shadow:0 0 8px rgba(0,230,118,.8);
  animation:blink 1.5s ease infinite;
}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.cc-feed-link{font-size:.78rem;color:var(--neon);text-decoration:none;font-weight:600}
.cc-feed-link:hover{text-decoration:underline}

/* ── Alert row ── */
.cc-alert-row{
  display:flex;align-items:flex-start;gap:.85rem;
  padding:.9rem 1.25rem;border-bottom:1px solid var(--border);
  transition:background .12s;cursor:pointer;
}
.cc-alert-row:hover{background:var(--bg3)}
.cc-alert-row:last-child{border-bottom:none}
.cc-alert-bar{width:3px;min-height:44px;border-radius:99px;flex-shrink:0;margin-top:2px}
.cc-alert-body{flex:1;min-width:0}
.cc-alert-meta{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.3rem}
.cc-alert-sev{
  font-size:.62rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;padding:2px 8px;border-radius:4px;
}
.cc-sev-high  {background:#ff3d57;color:#fff}
.cc-sev-medium{background:#ffb300;color:#000}
.cc-sev-low   {background:#00e676;color:#000}
.cc-sev-advisory{background:rgba(0,212,255,.15);color:var(--neon);border:1px solid rgba(0,212,255,.3)}
.cc-alert-time{font-size:.72rem;color:var(--text3);font-weight:600}
.cc-alert-verified{
  display:flex;align-items:center;gap:.25rem;
  font-size:.65rem;color:var(--green);font-weight:700;
}
.cc-alert-title{font-size:.9rem;font-weight:700;color:var(--text);margin-bottom:.2rem}
.cc-alert-loc{font-size:.75rem;color:var(--text3);display:flex;align-items:center;gap:.25rem}
.cc-alert-share{
  width:28px;height:28px;border-radius:6px;
  background:var(--bg3);border:1px solid var(--border);
  display:flex;align-items:center;justify-content:center;
  font-size:.75rem;cursor:pointer;flex-shrink:0;
  color:var(--text3);transition:all .15s;
}
.cc-alert-share:hover{background:var(--bg4);color:var(--text)}

/* ── Right column ── */
.cc-right{display:flex;flex-direction:column;gap:1rem}

/* SOS button */
.cc-sos{
  display:flex;align-items:center;gap:1rem;
  padding:1.1rem 1.25rem;
  background:linear-gradient(135deg,#cc0020,#ff1a3a);
  border-radius:var(--radius);
  text-decoration:none;
  box-shadow:0 4px 24px rgba(255,61,87,.4);
  transition:all .15s;
}
.cc-sos:hover{filter:brightness(1.1);transform:translateY(-1px);text-decoration:none;box-shadow:0 6px 32px rgba(255,61,87,.55)}
.cc-sos-icon{
  width:42px;height:42px;border-radius:50%;
  background:rgba(255,255,255,.15);
  display:flex;align-items:center;justify-content:center;
  font-size:1.2rem;flex-shrink:0;
}
.cc-sos-text{}
.cc-sos-title{font-size:.9rem;font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:.05em}
.cc-sos-sub{font-size:.72rem;color:rgba(255,255,255,.7);margin-top:.15rem}

/* Mini map */
.cc-map-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden}
.cc-map-header{
  display:flex;align-items:center;justify-content:space-between;
  padding:.75rem 1rem;border-bottom:1px solid var(--border);
}
.cc-map-title{font-size:.85rem;font-weight:700;color:var(--text)}
.cc-map-locate{font-size:.9rem;cursor:pointer;color:var(--text3);transition:color .15s}
.cc-map-locate:hover{color:var(--neon)}
#cc-mini-map{height:180px}
.cc-map-stats{
  display:flex;justify-content:space-between;
  padding:.65rem 1rem;border-top:1px solid var(--border);
  font-size:.75rem;
}
.cc-map-stat-lbl{color:var(--text3)}
.cc-map-stat-val{color:var(--text);font-weight:700}

/* Tip of the day */
.cc-tip-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1rem 1.1rem}
.cc-tip-label{
  font-size:.62rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.1em;color:var(--text3);
  display:flex;align-items:center;gap:.35rem;margin-bottom:.6rem;
}
.cc-tip-title{font-size:.9rem;font-weight:800;color:var(--text);margin-bottom:.4rem}
.cc-tip-body{font-size:.8rem;color:var(--text2);line-height:1.65}
.cc-tip-more{
  display:inline-flex;align-items:center;gap:.3rem;
  font-size:.75rem;color:var(--neon);font-weight:700;
  margin-top:.65rem;text-decoration:none;
}
.cc-tip-more:hover{text-decoration:underline}

/* My reports tab */
.cc-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:0}
.cc-tab{
  padding:.6rem 1rem;font-size:.82rem;font-weight:700;
  color:var(--text3);border:none;background:none;
  cursor:pointer;border-bottom:2px solid transparent;
  margin-bottom:-2px;white-space:nowrap;transition:all .15s;
}
.cc-tab:hover{color:var(--text)}
.cc-tab.active{color:var(--neon);border-color:var(--neon)}
.cc-tab-pane{display:none}
.cc-tab-pane.active{display:block}

/* Flash */
.flash{position:fixed;top:calc(56px + 10px);left:50%;transform:translateX(-50%);z-index:999;min-width:300px;max-width:500px;padding:.8rem 1.2rem;border-radius:var(--radius);display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600;font-size:.88rem;backdrop-filter:blur(12px);animation:slideDown .25s ease;box-shadow:var(--shadow-lg)}
.flash-success{background:rgba(0,230,118,.1);color:var(--green);border:1px solid rgba(0,230,118,.25)}
.flash-error  {background:rgba(255,61,87,.1);color:var(--red);border:1px solid rgba(255,61,87,.25)}
.flash-info   {background:rgba(0,212,255,.12);color:var(--neon);border:1px solid rgba(0,212,255,.3)}
.flash button {background:none;border:none;cursor:pointer;opacity:.6;font-size:1rem;color:inherit}
@keyframes slideDown{from{opacity:0;transform:translateX(-50%) translateY(-14px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}

/* Mobile responsive */
@media(max-width:900px){
  .cc-sidebar{display:none}
  .cc-body{grid-template-columns:1fr}
  .cc-right{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
  .cc-sos{grid-column:span 2}
  .cc-status-stats{display:none}
}
@media(max-width:600px){
  .cc-right{grid-template-columns:1fr}
  .cc-sos{grid-column:auto}
  .cc-topbar-title{font-size:.9rem}
  .cc-content{padding:.85rem}
}
</style>
</head>
<body style="overflow:hidden;">
<?php
$flash = get_flash();
if ($flash): ?>
<div class="flash flash-<?= h($flash['type']) ?>" id="flash-msg">
    <span><?= h($flash['msg']) ?></span>
    <button onclick="this.parentElement.remove()">✕</button>
</div>
<?php endif; ?>

<div class="cc-shell">

<!-- ══════════ LEFT SIDEBAR ══════════ -->
<aside class="cc-sidebar" role="navigation" aria-label="Main navigation">

    <!-- Brand -->
    <div class="cc-sidebar-brand">
        <div class="cc-brand-top">
            <div class="cc-brand-icon">🛡</div>
            <div class="cc-brand-name">SafeKyebando</div>
        </div>
        <div class="cc-brand-sub"><?= $lang==='lg' ? 'Okukuuma Ekitundu' : 'Vigilance &amp; Precision' ?></div>
    </div>

    <!-- Nav -->
    <nav class="cc-nav">
        <?php
        $_res_nav = basename($_SERVER['PHP_SELF']);
        if (!function_exists('res_active')) {
            function res_active(string $key, string $cur): string { return $cur === $key ? 'active' : ''; }
        }
        ?>
        <div class="cc-nav-section"><?= $lang==='lg' ? 'Entambula' : 'Main' ?></div>

        <a href="<?= url('/dashboard.php') ?>" class="cc-nav-link <?= res_active('dashboard.php',$_res_nav) ?>">
            <span class="cc-nav-icon">⊞</span>
            <?= $lang==='lg' ? 'Pulpit' : 'Dashboard' ?>
        </a>
        <a href="<?= url('/map.php') ?>" class="cc-nav-link <?= res_active('map.php',$_res_nav) ?>">
            <span class="cc-nav-icon">🗺</span>
            <?= $lang==='lg' ? 'Mapu' : 'Live Map' ?>
        </a>
        <a href="<?= url('/incidents.php') ?>" class="cc-nav-link <?= res_active('incidents.php',$_res_nav) ?>">
            <span class="cc-nav-icon">📋</span>
            <?= $lang==='lg' ? 'Ebikolwa' : 'Incident Reports' ?>
            <?php if ($pending > 0): ?>
            <span class="cc-nav-badge"><?= $pending ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= url('/advisories.php') ?>" class="cc-nav-link <?= res_active('advisories.php',$_res_nav) ?>">
            <span class="cc-nav-icon">📢</span>
            <?= $lang==='lg' ? 'Obubaka' : 'Advisories' ?>
        </a>
        <a href="<?= url('/notifications.php') ?>" class="cc-nav-link <?= res_active('notifications.php',$_res_nav) ?>">
            <span class="cc-nav-icon">🔔</span>
            <?= $lang==='lg' ? 'Obubaka' : 'Notifications' ?>
            <?php if ($unread_cnt > 0): ?>
            <span class="cc-nav-badge"><?= $unread_cnt ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= url('/report.php') ?>" class="cc-nav-link <?= res_active('report.php',$_res_nav) ?>">
            <span class="cc-nav-icon">🚨</span>
            <?= $lang==='lg' ? 'Tunga' : 'Report Incident' ?>
        </a>

        <div class="cc-nav-section" style="margin-top:.75rem;"><?= $lang==='lg' ? 'Omulamuzi' : 'Account' ?></div>
        <a href="<?= url('/settings.php') ?>" class="cc-nav-link <?= res_active('settings.php',$_res_nav) ?>">
            <span class="cc-nav-icon">⚙</span>
            <?= $lang==='lg' ? 'Entegeka' : 'Member Profile' ?>
        </a>
        <?php if (is_moderator()): ?>
        <a href="<?= url('/moderator/index.php') ?>" class="cc-nav-link">
            <span class="cc-nav-icon">🔐</span>
            <?= $lang==='lg' ? 'Kebera' : 'Moderate' ?>
        </a>
        <?php endif; ?>
        <?php if (is_admin()): ?>
        <a href="<?= url('/admin/index.php') ?>" class="cc-nav-link">
            <span class="cc-nav-icon">🛠</span>
            Admin Panel
        </a>
        <?php endif; ?>
    </nav>

    <!-- Bottom: Report + Settings -->
    <div class="cc-sidebar-bottom">
        <a href="<?= url('/report.php') ?>" class="cc-report-btn">
            🚨 <?= $lang==='lg' ? 'Tunga Ekyakolwa' : 'Report Incident' ?>
        </a>
        <div class="cc-sidebar-settings">
            <a href="<?= url('/settings.php') ?>" class="cc-set-link">⚙ <?= $lang==='lg' ? 'Entegeka' : 'Settings' ?></a>
            <a href="<?= url('/check.php') ?>" class="cc-set-link">✅ <?= $lang==='lg' ? 'Enkola' : 'Support' ?></a>
            <a href="<?= url('/logout.php') ?>" class="cc-set-link" style="color:var(--red);margin-left:auto;">↩</a>
        </div>
    </div>

</aside>

<!-- ══════════ MAIN AREA ══════════ -->
<div class="cc-main">

    <!-- Top bar -->
    <header class="cc-topbar">
        <div class="cc-topbar-title">
            <?= $lang==='lg' ? 'KYEBANDO SECURE' : 'KYEBANDO SECURE' ?>
        </div>

        <form action="<?= url('/incidents.php') ?>" method="GET" class="cc-topbar-search" role="search">
            <span style="color:var(--text3);font-size:.85rem;">🔍</span>
            <input type="text" name="q" placeholder="<?= $lang==='lg' ? 'Noonya ebikolwa...' : 'Search incidents...' ?>" value="<?= h($_GET['q'] ?? '') ?>">
        </form>

        <!-- Bell -->
        <a href="<?= url('/notifications.php') ?>" class="cc-topbar-icon" title="Notifications">
            🔔
            <?php if ($unread_cnt > 0): ?>
            <span class="cc-topbar-badge"><?= $unread_cnt > 9 ? '9+' : $unread_cnt ?></span>
            <?php endif; ?>
        </a>

        <!-- Language -->
        <div class="cc-lang">
            <a href="?lang=en" class="<?= $lang==='en' ? 'active' : '' ?>">EN</a>
            <span>|</span>
            <a href="?lang=lg" class="<?= $lang==='lg' ? 'active' : '' ?>">LG</a>
        </div>

        <!-- User -->
        <a href="<?= url('/settings.php') ?>" class="cc-user" title="<?= h($user['name']) ?> · Profile &amp; Settings">
            <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
            <?= render_avatar($user, 28) ?>
            <div>
                <div class="cc-user-name"><?= h(explode(' ',$user['name'])[0]) ?> <?= h(explode(' ',$user['name'])[1] ?? '') ?></div>
                <div style="font-size:.62rem;color:var(--text3);"><?= h($user['email']) ?></div>
            </div>
        </a>
    </header>

    <!-- Scrollable content -->
    <div class="cc-content">

        <!-- ── Status Banner ── -->
        <div class="cc-status-banner">
            <div class="cc-status-dot" style="background:<?= $status_color ?>;color:<?= $status_color ?>;"></div>
            <div class="cc-status-text">
                <div class="cc-status-title" style="color:<?= $status_color ?>;"><?= $status_label ?></div>
                <div class="cc-status-sub"><?= $status_sub ?></div>
            </div>
            <div class="cc-status-stats">
                <div class="cc-stat-mini">
                    <div class="cc-stat-mini-val"><?= $total ?></div>
                    <div class="cc-stat-mini-lbl"><?= $lang==='lg' ? 'Ebikolwa' : 'Incidents' ?></div>
                </div>
                <div class="cc-stat-mini">
                    <div class="cc-stat-mini-val" style="color:var(--green);"><?= $safety ?></div>
                    <div class="cc-stat-mini-lbl"><?= $lang==='lg' ? 'Amangu' : 'Safety Score' ?></div>
                </div>
                <div class="cc-stat-mini">
                    <div class="cc-stat-mini-val"><?= $total_members ?></div>
                    <div class="cc-stat-mini-lbl"><?= $lang==='lg' ? 'Abantu' : 'Members' ?></div>
                </div>
                <div class="cc-stat-mini">
                    <div class="cc-stat-mini-val" style="color:var(--neon);"><?= $avg_resp ?></div>
                    <div class="cc-stat-mini-lbl"><?= $lang==='lg' ? 'Obudde' : 'Avg Response' ?></div>
                </div>
            </div>
        </div>

        <!-- ── Body: Feed + Right column ── -->
        <div class="cc-body">

            <!-- ── LEFT: Alert Feed ── -->
            <div class="cc-feed-card">
                <!-- Tabs -->
                <div class="cc-tabs">
                    <button class="cc-tab active" onclick="ccTab('feed',this)">
                        📡 <?= $lang==='lg' ? 'Amakuru' : 'Live Alert Feed' ?>
                    </button>
                    <button class="cc-tab" onclick="ccTab('mine',this)">
                        📋 <?= $lang==='lg' ? 'Ebibuuzo Byange' : 'My Reports' ?>
                    </button>
                    <button class="cc-tab" onclick="ccTab('adv',this)">
                        📢 <?= $lang==='lg' ? 'Obubaka' : 'Advisories' ?>
                    </button>
                </div>

                <!-- Feed tab -->
                <div id="cc-tab-feed" class="cc-tab-pane active">
                    <div class="cc-feed-header">
                        <div class="cc-feed-title">
                            <div class="cc-live-dot"></div>
                            <?= $lang==='lg' ? 'Amakuru g\'Obukuumi' : 'Live Alert Feed' ?>
                        </div>
                        <a href="<?= url('/incidents.php') ?>" class="cc-feed-link">
                            <?= $lang==='lg' ? 'Laba Byonna' : 'View History' ?> →
                        </a>
                    </div>

                    <?php if (empty($alerts)): ?>
                    <div style="padding:3rem;text-align:center;color:var(--text3);">
                        <div style="font-size:2rem;margin-bottom:.75rem;">📭</div>
                        <p><?= $lang==='lg' ? 'Tewali makuru mangu.' : 'No alerts yet.' ?></p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($alerts as $a): ?>
                    <a href="<?= url('/incident.php?id=' . $a['incident_id']) ?>" class="cc-alert-row" style="text-decoration:none;">
                        <div class="cc-alert-bar" style="background:<?= $a['severity']==='high' ? 'var(--red)' : ($a['severity']==='medium' ? 'var(--gold)' : 'var(--green)') ?>;"></div>
                        <div class="cc-alert-body">
                            <div class="cc-alert-meta">
                                <span class="cc-alert-sev cc-sev-<?= h($a['severity']) ?>">
                                    <?= strtoupper($a['severity']) ?>
                                </span>
                                <span class="cc-alert-time"><?= date('H:i', strtotime($a['created_at'])) ?></span>
                                <span class="cc-alert-verified">✓ <?= $lang==='lg' ? 'Kikakasizibwa' : 'VERIFIED' ?></span>
                            </div>
                            <div class="cc-alert-title"><?= h($a['title']) ?></div>
                            <?php if ($a['location']): ?>
                            <div class="cc-alert-loc">📍 <?= h($a['location']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="cc-alert-share" onclick="event.preventDefault();navigator.share&&navigator.share({title:'<?= h(addslashes($a['title'])) ?>',url:window.location.href})" title="Share">⤴</div>
                    </a>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- My Reports tab -->
                <div id="cc-tab-mine" class="cc-tab-pane">
                    <div class="cc-feed-header">
                        <div class="cc-feed-title">📋 <?= $lang==='lg' ? 'Ebibuuzo Byange' : 'My Reports' ?></div>
                        <a href="<?= url('/report.php') ?>" class="cc-feed-link">+ <?= $lang==='lg' ? 'Tunga' : 'New Report' ?></a>
                    </div>
                    <?php if (empty($my_reports)): ?>
                    <div style="padding:3rem;text-align:center;color:var(--text3);">
                        <div style="font-size:2rem;margin-bottom:.75rem;">📝</div>
                        <p><?= $lang==='lg' ? 'Tonaatuma bubuuzo.' : "You haven't submitted any reports yet." ?></p>
                        <a href="<?= url('/report.php') ?>" style="display:inline-flex;align-items:center;gap:.4rem;margin-top:1rem;padding:.6rem 1.25rem;background:var(--red);color:#fff;border-radius:var(--radius-sm);font-weight:700;font-size:.85rem;text-decoration:none;">
                            🚨 <?= $lang==='lg' ? 'Tunga Ekyakolwa' : 'Report Incident' ?>
                        </a>
                    </div>
                    <?php else: ?>
                    <?php foreach ($my_reports as $r): ?>
                    <a href="<?= url('/incident.php?id=' . $r['id']) ?>" class="cc-alert-row" style="text-decoration:none;">
                        <div class="cc-alert-bar" style="background:<?= $r['status']==='verified' ? 'var(--green)' : ($r['status']==='pending' ? 'var(--gold)' : 'var(--red)') ?>;"></div>
                        <div class="cc-alert-body">
                            <div class="cc-alert-meta">
                                <span class="incident-type-badge type-<?= h($r['type']) ?>" style="font-size:.62rem;"><?= h(INCIDENT_TYPES[$r['type']] ?? $r['type']) ?></span>
                                <span class="cc-alert-time"><?= ago($r['created_at']) ?></span>
                            </div>
                            <div class="cc-alert-title"><?= h($r['title']) ?></div>
                            <?php if ($r['location']): ?>
                            <div class="cc-alert-loc">📍 <?= h($r['location']) ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="status-badge status-<?= h($r['status']) ?>"><?= h($r['status']) ?></span>
                    </a>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Advisories tab -->
                <div id="cc-tab-adv" class="cc-tab-pane">
                    <div class="cc-feed-header">
                        <div class="cc-feed-title">📢 <?= $lang==='lg' ? 'Obubaka' : 'Safety Advisories' ?></div>
                        <a href="<?= url('/advisories.php') ?>" class="cc-feed-link"><?= $lang==='lg' ? 'Laba Byonna' : 'View All' ?> →</a>
                    </div>
                    <?php if (empty($advisories)): ?>
                    <div style="padding:3rem;text-align:center;color:var(--text3);">
                        <div style="font-size:2rem;margin-bottom:.75rem;">📢</div>
                        <p><?= $lang==='lg' ? 'Tewali bubaka.' : 'No advisories yet.' ?></p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($advisories as $adv): ?>
                    <div class="cc-alert-row" style="cursor:default;">
                        <div class="cc-alert-bar" style="background:<?= $adv['type']==='alert' ? 'var(--red)' : ($adv['type']==='warning' ? 'var(--gold)' : 'var(--neon)') ?>;"></div>
                        <div class="cc-alert-body">
                            <div class="cc-alert-meta">
                                <span class="cc-alert-sev cc-sev-advisory"><?= strtoupper($adv['type']) ?></span>
                                <span class="cc-alert-time"><?= ago($adv['created_at']) ?></span>
                            </div>
                            <div class="cc-alert-title"><?= h($adv['title']) ?></div>
                            <div style="font-size:.8rem;color:var(--text2);margin-top:.2rem;line-height:1.55;"><?= h(mb_strimwidth($adv['message'],0,120,'…')) ?></div>
                            <div class="cc-alert-loc" style="margin-top:.25rem;">👤 <?= h($adv['author']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            </div><!-- /cc-feed-card -->

            <!-- ── RIGHT column ── -->
            <div class="cc-right">

                <!-- SOS Button -->
                <a href="tel:999" class="cc-sos">
                    <div class="cc-sos-icon">🚨</div>
                    <div class="cc-sos-text">
                        <div class="cc-sos-title"><?= $lang==='lg' ? 'YITA ABAPOLIISI' : 'SOS / EMERGENCY CALL' ?></div>
                        <div class="cc-sos-sub"><?= $lang==='lg' ? 'Obutumibwa Mangu ku Kifo Kyo' : 'Immediate Dispatch to Your GPS Location' ?></div>
                    </div>
                </a>

                <!-- Mini Map -->
                <div class="cc-map-card">
                    <div class="cc-map-header">
                        <div class="cc-map-title">📍 <?= $lang==='lg' ? 'Ebikolwa Okumpi' : 'Nearby Incidents' ?></div>
                        <span class="cc-map-locate" onclick="locateMe()" title="Locate me">◎</span>
                    </div>
                    <div id="cc-mini-map"></div>
                    <div class="cc-map-stats">
                        <div>
                            <div class="cc-map-stat-lbl"><?= $lang==='lg' ? 'Abantu okumpi:' : 'Active units nearby:' ?></div>
                        </div>
                        <div style="font-weight:700;color:var(--text);"><?= str_pad($total_members, 2, '0', STR_PAD_LEFT) ?></div>
                    </div>
                    <div class="cc-map-stats" style="border-top:none;padding-top:0;">
                        <div>
                            <div class="cc-map-stat-lbl"><?= $lang==='lg' ? 'Obudde bw\'Okutuukirira:' : 'Avg. Response Time:' ?></div>
                        </div>
                        <div style="font-weight:700;color:var(--text);"><?= $avg_resp ?></div>
                    </div>
                </div>

                <!-- Tip of the Day -->
                <div class="cc-tip-card">
                    <div class="cc-tip-label">
                        📍 <?= $lang==='lg' ? 'OBUBAKA BW\'OLUNAKU' : 'TIP OF THE DAY' ?>
                    </div>
                    <div class="cc-tip-title"><?= h($tip[0]) ?></div>
                    <div class="cc-tip-body"><?= h($tip[1]) ?></div>
                    <a href="<?= url('/advisories.php') ?>" class="cc-tip-more">
                        <?= $lang==='lg' ? 'Laba Obubaka Bwonna' : 'View All Advisories' ?> →
                    </a>
                </div>

            </div><!-- /cc-right -->

        </div><!-- /cc-body -->

    </div><!-- /cc-content -->
</div><!-- /cc-main -->
</div><!-- /cc-shell -->

<script src="<?= url('/assets/app.js') ?>"></script>
<script>
// ── Tab switching ──
function ccTab(id, btn) {
    document.querySelectorAll('.cc-tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.cc-tab').forEach(b => b.classList.remove('active'));
    document.getElementById('cc-tab-' + id).classList.add('active');
    btn.classList.add('active');
}

// ── Mini map ──
const MAP_DATA = <?= $map_json ?>;
const TYPE_COLORS = {
    theft:'#ff3d57',burglary:'#ff3d57',assault:'#b06aff',
    suspicious:'#00d4ff',vandalism:'#ffb300',fraud:'#ffb300',
    fire:'#ff7043',other:'#7fb3d3'
};
const miniMap = L.map('cc-mini-map', {
    zoomControl:false, scrollWheelZoom:false, attributionControl:false
}).setView([<?= WARD_LAT ?>, <?= WARD_LNG ?>], 15);

L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
    attribution:'© OSM © CARTO'
}).addTo(miniMap);

MAP_DATA.forEach(inc => {
    const c = TYPE_COLORS[inc.type] || '#7fb3d3';
    L.circleMarker([inc.lat, inc.lng], {
        radius: 7, color: c, fillColor: c, fillOpacity: .75, weight: 2
    }).addTo(miniMap)
    .bindPopup(`<div style="background:#0f2035;color:#eaf2fb;padding:8px;border-radius:8px;min-width:160px;font-size:12px;">
        <b>${inc.title}</b><br>
        <span style="color:#7fb3d3;">${inc.desc}</span>
        ${inc.loc ? '<br><span style="color:#3d6a8a;">📍 '+inc.loc+'</span>' : ''}
    </div>`);
});

function locateMe() {
    if (!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(pos => {
        miniMap.setView([pos.coords.latitude, pos.coords.longitude], 16);
        L.circleMarker([pos.coords.latitude, pos.coords.longitude], {
            radius:10, color:'#00d4ff', fillColor:'#00d4ff', fillOpacity:.9, weight:3
        }).addTo(miniMap).bindPopup('<?= $lang==="lg" ? "Eno ye kifo kyo" : "You are here" ?>').openPopup();
    });
}

// ── Flash dismiss ──
const fl = document.getElementById('flash-msg');
if (fl) setTimeout(() => { fl.style.opacity='0'; fl.style.transition='opacity .4s'; setTimeout(()=>fl.remove(),400); }, 5000);
</script>
</body>
</html>
