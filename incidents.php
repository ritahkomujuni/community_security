<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$db     = get_db();
$user   = current_user();
$lang   = get_lang();
$type   = $_GET['type']   ?? 'all';
$status = $_GET['status'] ?? 'all';
$q      = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 12;
$offset = ($page - 1) * $per;

$where  = ['1=1'];
$params = [];
if ($type   !== 'all') { $where[] = 'i.type=?';   $params[] = $type; }
if ($status !== 'all') { $where[] = 'i.status=?';  $params[] = $status; }
if ($q !== '')         { $where[] = '(i.title LIKE ? OR i.description LIKE ? OR i.location LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
$where_sql = implode(' AND ', $where);

$total_rows = $db->prepare("SELECT COUNT(*) FROM incidents i WHERE {$where_sql}");
$total_rows->execute($params);
$total_count = $total_rows->fetchColumn();
$total_pages = max(1, ceil($total_count / $per));

$stmt = $db->prepare("
    SELECT i.*, u.name as reporter_name, u.role as reporter_role
    FROM incidents i LEFT JOIN users u ON i.user_id=u.id
    WHERE {$where_sql}
    ORDER BY i.created_at DESC LIMIT {$per} OFFSET {$offset}
");
$stmt->execute($params);
$incidents = $stmt->fetchAll();

$page_title = t('inc_title');
$page_icon  = '📋';
$page_sub   = $total_count.' '.t('inc_found').($q ? ' — "'.$q.'"' : ' · '.t('ward_name'));
$active_nav = 'incidents';
$shell_role = is_admin() ? 'admin' : (is_moderator() ? 'moderator' : 'resident');

if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell.php';
} else {
    require_once __DIR__ . '/includes/admin-shell.php';
}
?>
<style>
/* ── Incidents page specific ── */
.inc-breadcrumb{
  display:flex;align-items:center;gap:.5rem;
  font-size:.72rem;font-weight:700;text-transform:uppercase;
  letter-spacing:.08em;color:rgba(255,255,255,.3);
  margin-bottom:1.1rem;
}
.inc-breadcrumb a{color:rgba(255,255,255,.3);text-decoration:none;transition:color .15s}
.inc-breadcrumb a:hover{color:rgba(255,255,255,.7);text-decoration:none}
.inc-breadcrumb-sep{color:rgba(255,255,255,.15)}
.inc-breadcrumb-cur{color:rgba(255,255,255,.65)}

.inc-page-hdr{
  display:flex;align-items:flex-start;justify-content:space-between;
  flex-wrap:wrap;gap:1rem;margin-bottom:1.35rem;
}
.inc-page-title{font-size:1.75rem;font-weight:900;color:#fff;letter-spacing:-.4px}
.inc-page-count{
  display:inline-flex;align-items:center;gap:.4rem;
  padding:.3rem .85rem;
  background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.1);
  border-radius:99px;font-size:.78rem;font-weight:700;color:rgba(255,255,255,.6);
  margin-left:.75rem;vertical-align:middle;
}
.inc-report-btn{
  display:flex;align-items:center;gap:.5rem;
  padding:.6rem 1.35rem;
  background:linear-gradient(135deg,#cc0015,#ff1a3a);
  color:#fff;font-weight:800;font-size:.85rem;
  border:none;border-radius:9px;cursor:pointer;
  text-decoration:none;white-space:nowrap;
  box-shadow:0 4px 18px rgba(255,61,87,.35);
  transition:all .15s;
}
.inc-report-btn:hover{filter:brightness(1.1);color:#fff;text-decoration:none;transform:translateY(-1px)}

/* Filter bar */
.inc-filter-bar{
  background:#080f1a;
  border:1px solid rgba(255,255,255,.08);
  border-radius:12px;padding:1.1rem 1.25rem;
  display:flex;align-items:flex-end;gap:.85rem;
  flex-wrap:wrap;margin-bottom:1.35rem;
}
.inc-filter-group{display:flex;flex-direction:column;gap:.3rem}
.inc-filter-label{
  font-size:.62rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.09em;color:rgba(255,255,255,.3);
}
.inc-filter-input{
  display:flex;align-items:center;gap:.4rem;
  background:rgba(255,255,255,.05);
  border:1px solid rgba(255,255,255,.1);
  border-radius:8px;padding:.5rem .85rem;
  min-width:220px;
}
.inc-filter-input input{
  background:none;border:none;outline:none;
  color:#fff;font-size:.85rem;width:100%;
}
.inc-filter-input input::placeholder{color:rgba(255,255,255,.25)}
.inc-filter-select{
  background:rgba(255,255,255,.05);
  border:1px solid rgba(255,255,255,.1);
  border-radius:8px;padding:.5rem .85rem;
  color:#fff;font-size:.85rem;cursor:pointer;
  min-width:150px;
}
.inc-filter-select option{background:#080f1a}
.inc-filter-btn{
  padding:.55rem 1.25rem;font-size:.82rem;font-weight:800;
  background:rgba(255,255,255,.08);color:#fff;
  border:1px solid rgba(255,255,255,.15);border-radius:8px;
  cursor:pointer;transition:all .15s;white-space:nowrap;
}
.inc-filter-btn:hover{background:rgba(255,255,255,.14)}
.inc-filter-btn.primary{background:linear-gradient(135deg,#0044cc,#0077ff);border-color:transparent;box-shadow:0 2px 12px rgba(0,119,255,.3)}
.inc-filter-btn.primary:hover{filter:brightness(1.1)}
.inc-filter-reset{
  padding:.55rem 1rem;font-size:.82rem;font-weight:700;
  background:transparent;color:rgba(255,255,255,.4);
  border:1px solid rgba(255,255,255,.1);border-radius:8px;
  cursor:pointer;transition:all .15s;text-decoration:none;
  display:flex;align-items:center;
}
.inc-filter-reset:hover{color:#fff;text-decoration:none}

/* Card grid */
.inc-grid{
  display:grid;
  grid-template-columns:repeat(2,1fr);
  gap:1rem;
}
@media(max-width:900px){.inc-grid{grid-template-columns:1fr}}

/* Incident card */
.inc-card{
  background:#080f1a;
  border:1px solid rgba(255,255,255,.08);
  border-radius:14px;overflow:hidden;
  transition:border-color .2s,transform .2s,box-shadow .2s;
  display:flex;flex-direction:column;
}
.inc-card:hover{
  border-color:rgba(255,255,255,.18);
  transform:translateY(-2px);
  box-shadow:0 8px 32px rgba(0,0,0,.4);
}
.inc-card-body{padding:1.1rem 1.25rem;flex:1}
.inc-card-top{
  display:flex;align-items:center;justify-content:space-between;
  margin-bottom:.65rem;
}
.inc-type-pill{
  font-size:.62rem;font-weight:900;text-transform:uppercase;
  letter-spacing:.07em;padding:3px 10px;border-radius:5px;
}
/* Type pill colors */
.itp-theft    {background:rgba(255,61,87,.2);color:#ff6b7a;border:1px solid rgba(255,61,87,.3)}
.itp-burglary {background:rgba(255,112,67,.2);color:#ff8a5c;border:1px solid rgba(255,112,67,.3)}
.itp-assault  {background:rgba(176,106,255,.2);color:#c490ff;border:1px solid rgba(176,106,255,.3)}
.itp-suspicious{background:rgba(0,212,255,.15);color:#00d4ff;border:1px solid rgba(0,212,255,.25)}
.itp-vandalism{background:rgba(255,179,0,.15);color:#ffb300;border:1px solid rgba(255,179,0,.25)}
.itp-fraud    {background:rgba(255,152,0,.18);color:#ff9800;border:1px solid rgba(255,152,0,.3)}
.itp-fire     {background:rgba(255,112,67,.2);color:#ff7043;border:1px solid rgba(255,112,67,.3)}
.itp-other    {background:rgba(255,255,255,.08);color:rgba(255,255,255,.5);border:1px solid rgba(255,255,255,.12)}

/* Status pill */
.inc-status-pill{
  display:flex;align-items:center;gap:.3rem;
  font-size:.62rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;padding:3px 9px;border-radius:5px;
}
.isp-verified{background:rgba(0,230,118,.12);color:#00e676;border:1px solid rgba(0,230,118,.25)}
.isp-pending {background:rgba(255,179,0,.12);color:#ffb300;border:1px solid rgba(255,179,0,.25)}
.isp-rejected{background:rgba(255,61,87,.12);color:#ff3d57;border:1px solid rgba(255,61,87,.25)}
.isp-resolved{background:rgba(176,106,255,.12);color:#b06aff;border:1px solid rgba(176,106,255,.25)}

.inc-card-title{
  font-size:1rem;font-weight:800;color:#fff;
  margin-bottom:.3rem;line-height:1.35;
}
.inc-card-reporter{
  font-size:.75rem;color:rgba(255,255,255,.38);
  margin-bottom:.65rem;
}
.inc-card-desc{
  font-size:.85rem;color:rgba(255,255,255,.55);
  line-height:1.65;margin-bottom:.75rem;
}
.inc-card-loc{
  display:flex;align-items:center;gap:.35rem;
  font-size:.78rem;color:rgba(255,255,255,.35);
}
.inc-card-loc-icon{font-size:.85rem;opacity:.6}

/* Card footer */
.inc-card-footer{
  display:flex;gap:.6rem;
  padding:.75rem 1.25rem;
  border-top:1px solid rgba(255,255,255,.06);
  background:rgba(255,255,255,.02);
}
.inc-btn-view{
  flex:1;padding:.5rem;font-size:.78rem;font-weight:700;
  background:transparent;color:rgba(255,255,255,.5);
  border:1px solid rgba(255,255,255,.12);border-radius:8px;
  cursor:pointer;text-decoration:none;text-align:center;
  transition:all .15s;
}
.inc-btn-view:hover{background:rgba(255,255,255,.07);color:#fff;text-decoration:none}
.inc-btn-review{
  flex:1;padding:.5rem;font-size:.78rem;font-weight:800;
  background:rgba(0,119,255,.15);color:#0099ff;
  border:1px solid rgba(0,119,255,.3);border-radius:8px;
  cursor:pointer;text-decoration:none;text-align:center;
  transition:all .15s;display:flex;align-items:center;justify-content:center;gap:.3rem;
}
.inc-btn-review:hover{background:rgba(0,119,255,.25);color:#fff;text-decoration:none}

/* Empty state */
.inc-empty{
  grid-column:1/-1;
  display:flex;flex-direction:column;align-items:center;
  padding:4rem 2rem;text-align:center;
  background:#080f1a;border:1px solid rgba(255,255,255,.07);
  border-radius:14px;color:rgba(255,255,255,.3);
}
.inc-empty-icon{font-size:2.5rem;margin-bottom:.85rem;opacity:.5}

/* Pagination */
.inc-pagination{
  display:flex;gap:.4rem;flex-wrap:wrap;
  margin-top:1.25rem;justify-content:center;
}
.inc-page-btn{
  padding:.38rem .85rem;border:1px solid rgba(255,255,255,.1);
  border-radius:7px;font-size:.8rem;font-weight:700;
  color:rgba(255,255,255,.35);background:rgba(255,255,255,.04);
  cursor:pointer;transition:all .15s;text-decoration:none;
}
.inc-page-btn:hover{background:rgba(255,255,255,.08);color:#fff;text-decoration:none}
.inc-page-btn.active{background:#0077ff;color:#fff;border-color:#0077ff}
</style>

<!-- Breadcrumb -->
<div class="inc-breadcrumb">
  <a href="<?= url(is_admin() ? '/admin/index.php' : (is_moderator() ? '/moderator/index.php' : '/dashboard.php')) ?>">System</a>
  <span class="inc-breadcrumb-sep">›</span>
  <span class="inc-breadcrumb-cur">All Incidents</span>
</div>

<!-- Page header -->
<div class="inc-page-hdr">
  <div>
    <div class="inc-page-title">
      All Incidents
      <span class="inc-page-count"><?= $total_count ?> incidents found · <?= t('ward_name') ?></span>
    </div>
  </div>
  <a href="<?= url('/report.php') ?>" class="inc-report-btn">
    ⚠ Report Incident
  </a>
</div>

<!-- Filter bar -->
<form method="GET" class="inc-filter-bar">
  <div class="inc-filter-group">
    <div class="inc-filter-label">Search Incidents</div>
    <div class="inc-filter-input">
      <span style="color:rgba(255,255,255,.3);font-size:.9rem;">🔍</span>
      <input type="text" name="q" placeholder="Search by title or reporter..." value="<?= h($q) ?>">
    </div>
  </div>
  <div class="inc-filter-group">
    <div class="inc-filter-label">Incident Type</div>
    <select name="type" class="inc-filter-select">
      <option value="all" <?= $type==='all'?'selected':'' ?>>All Types</option>
      <?php foreach (INCIDENT_TYPES as $k => $v): ?>
      <option value="<?= h($k) ?>" <?= $type===$k?'selected':'' ?>><?= h($v) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="inc-filter-group">
    <div class="inc-filter-label">Verification Status</div>
    <select name="status" class="inc-filter-select">
      <option value="all" <?= $status==='all'?'selected':'' ?>>All Status</option>
      <?php foreach (['pending','verified','rejected','resolved'] as $s): ?>
      <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="inc-filter-btn primary">Filter</button>
  <a href="<?= url('/incidents.php') ?>" class="inc-filter-reset">Reset</a>
</form>

<!-- Incident cards grid -->
<?php
$type_pill_class = [
    'theft'      => 'itp-theft',
    'burglary'   => 'itp-burglary',
    'assault'    => 'itp-assault',
    'suspicious' => 'itp-suspicious',
    'vandalism'  => 'itp-vandalism',
    'fraud'      => 'itp-fraud',
    'fire'       => 'itp-fire',
    'other'      => 'itp-other',
];
$status_pill_class = [
    'verified' => 'isp-verified',
    'pending'  => 'isp-pending',
    'rejected' => 'isp-rejected',
    'resolved' => 'isp-resolved',
];
$status_icon = [
    'verified' => '✓',
    'pending'  => '○',
    'rejected' => '✕',
    'resolved' => '●',
];
?>

<div class="inc-grid">
<?php if (empty($incidents)): ?>
  <div class="inc-empty">
    <div class="inc-empty-icon">🔍</div>
    <div style="font-size:.95rem;font-weight:700;margin-bottom:.4rem;">No incidents found</div>
    <div style="font-size:.82rem;">Try adjusting your filters or search terms.</div>
    <a href="<?= url('/incidents.php') ?>" style="margin-top:1rem;padding:.5rem 1.25rem;background:rgba(255,255,255,.07);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.12);border-radius:8px;text-decoration:none;font-size:.82rem;font-weight:700;">Reset Filters</a>
  </div>
<?php else: ?>
<?php foreach ($incidents as $inc):
  $tpc = $type_pill_class[$inc['type']] ?? 'itp-other';
  $spc = $status_pill_class[$inc['status']] ?? 'isp-pending';
  $sic = $status_icon[$inc['status']] ?? '○';
  $type_label = strtoupper(str_replace(['/','-'], ' / ', INCIDENT_TYPES[$inc['type']] ?? $inc['type']));
?>
<div class="inc-card">
  <?php if ($inc['photo']): ?>
  <img src="<?= url('/') . UPLOAD_URL . h($inc['photo']) ?>" alt="Evidence" style="width:100%;height:160px;object-fit:cover;border-bottom:1px solid rgba(255,255,255,.07);" loading="lazy">
  <?php endif; ?>
  <div class="inc-card-body">
    <div class="inc-card-top">
      <span class="inc-type-pill <?= $tpc ?>"><?= $type_label ?></span>
      <span class="inc-status-pill <?= $spc ?>"><?= $sic ?> <?= strtoupper($inc['status']) ?></span>
    </div>
    <div class="inc-card-title"><?= h($inc['title']) ?></div>
    <div class="inc-card-reporter">
      By <?= $inc['is_anonymous'] ? 'Anonymous' : h($inc['reporter_name'] ?? 'Unknown') ?>
      · <?= ago($inc['created_at']) ?>
    </div>
    <div class="inc-card-desc"><?= h(mb_strimwidth($inc['description'], 0, 140, '…')) ?></div>
    <?php if ($inc['location']): ?>
    <div class="inc-card-loc">
      <span class="inc-card-loc-icon">📍</span>
      <?= h($inc['location']) ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="inc-card-footer">
    <a href="<?= url('/incident.php?id='.$inc['id']) ?>" class="inc-btn-view">View Details</a>
    <?php if (is_moderator()): ?>
    <a href="<?= url('/moderator/index.php') ?>" class="inc-btn-review">
      <span style="font-size:.8rem;">🔐</span> Review
    </a>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="inc-pagination">
  <?php for ($p = 1; $p <= $total_pages; $p++): ?>
  <a href="?type=<?= h($type) ?>&status=<?= h($status) ?>&q=<?= urlencode($q) ?>&page=<?= $p ?>"
     class="inc-page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>

<a href="<?= url('/report.php') ?>" class="fab" title="Report Incident" aria-label="Report Incident">+</a>
<?php
if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell-foot.php';
} else {
    require_once __DIR__ . '/includes/admin-shell-foot.php';
}
?>
