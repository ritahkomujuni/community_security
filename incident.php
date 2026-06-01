<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();


$db  = get_db();
$id  = (int)($_GET['id'] ?? 0);
if (!$id) { flash('Invalid incident.','error'); redirect('/incidents.php'); }

$inc = $db->prepare("
    SELECT i.*, u.name as reporter_name, u.zone as reporter_zone, u.role as reporter_role,
           m.name as mod_name, m.role as mod_role
    FROM incidents i
    LEFT JOIN users u ON i.user_id=u.id
    LEFT JOIN users m ON i.verified_by=m.id
    WHERE i.id=?");
$inc->execute([$id]);
$incident = $inc->fetch();
if (!$incident) { flash('Incident not found.','error'); redirect('/incidents.php'); }

// Post comment
if ($_SERVER['REQUEST_METHOD']==='POST' && is_logged_in()) {
    $comment = trim($_POST['comment'] ?? '');
    if ($comment) {
        $user = current_user();
        $db->prepare("INSERT INTO incident_comments (incident_id,user_id,comment,is_official) VALUES (?,?,?,?)")
           ->execute([$id, $user['id'], $comment, is_moderator() ? 1 : 0]);
        audit('comment_added','incident',$id,$comment);
        flash('Comment added.','success');
        redirect('/incident.php?id='.$id);
    }
}

$comments = $db->prepare("
    SELECT c.*, u.name as author, u.role as author_role
    FROM incident_comments c JOIN users u ON c.user_id=u.id
    WHERE c.incident_id=? ORDER BY c.created_at ASC");
$comments->execute([$id]);
$comments = $comments->fetchAll();

// Build timeline (translated)
$timeline = [];
$timeline[] = ['time'=>$incident['created_at'], 'dot'=>'blue', 'title'=>t('lbl_submitted'),
               'desc'=> ($incident['is_anonymous'] ? t('anon_subtitle') : t('lbl_reporter').': '.$incident['reporter_name'])];
if ($incident['verified_at']) {
    $status_map = [
        'verified'=>['green', t('status_verified').' & Broadcast', t('dash_broadcast').'. '.t('lbl_reviewed_by').': '.$incident['mod_name']],
        'rejected'=>['red',   t('status_rejected'),                t('lbl_reviewed_by').': '.$incident['mod_name']],
        'resolved'=>['grey',  t('status_resolved'),                t('lbl_reviewed_by').': '.$incident['mod_name']],
    ];
    $s = $status_map[$incident['status']] ?? ['grey', t('status_pending'), ''];
    $timeline[] = ['time'=>$incident['verified_at'],'dot'=>$s[0],'title'=>$s[1],'desc'=>$s[2]];
}
foreach ($comments as $c) {
    $timeline[] = ['time'=>$c['created_at'],'dot'=>$c['is_official']?'green':'grey',
                   'title'=>($c['is_official'] ? t('lbl_official').' '.t('lbl_notes') : t('lbl_comments')).' — '.$c['author'],
                   'desc'=>$c['comment']];
}
usort($timeline, fn($a,$b)=>strtotime($a['time'])<=>strtotime($b['time']));

audit('view_incident','incident',$id);

$shell_role = is_admin() ? 'admin' : (is_moderator() ? 'moderator' : 'resident');
$page_title = t('lbl_details').' #'.$id;
$page_icon  = '📋';
$page_sub   = h($incident['title']);
$active_nav = 'incidents';

if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell.php';
} else {
    $need_leaflet = (bool)$incident['latitude'];
    require_once __DIR__ . '/includes/admin-shell.php';
}
?>
<style>
.id-breadcrumb{display:flex;align-items:center;gap:.5rem;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.3);margin-bottom:1.1rem}
.id-breadcrumb a{color:rgba(255,255,255,.3);text-decoration:none;transition:color .15s}
.id-breadcrumb a:hover{color:rgba(255,255,255,.7);text-decoration:none}
.id-breadcrumb-sep{color:rgba(255,255,255,.15)}
.id-breadcrumb-cur{color:rgba(255,255,255,.6)}
.id-hdr{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.25rem}
.id-title{font-size:1.5rem;font-weight:900;color:#fff;letter-spacing:-.3px;margin-bottom:.35rem}
.id-meta{font-size:.8rem;color:rgba(255,255,255,.38)}
.id-actions{display:flex;gap:.5rem;flex-wrap:wrap}
.id-btn{display:flex;align-items:center;gap:.4rem;padding:.5rem 1.1rem;font-size:.8rem;font-weight:700;border-radius:8px;cursor:pointer;text-decoration:none;transition:all .15s;border:none;white-space:nowrap}
.id-btn:hover{text-decoration:none;filter:brightness(1.1)}
.id-btn-verify{background:linear-gradient(135deg,#00aa44,#00e676);color:#000}
.id-btn-reject{background:rgba(255,61,87,.15);color:#ff3d57;border:1px solid rgba(255,61,87,.3)}
.id-btn-reject:hover{background:rgba(255,61,87,.25)}
.id-btn-ghost{background:rgba(255,255,255,.07);color:rgba(255,255,255,.55);border:1px solid rgba(255,255,255,.12)}
.id-btn-ghost:hover{background:rgba(255,255,255,.12);color:#fff}
.id-progress{background:#080f1a;border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:1.1rem 1.5rem;margin-bottom:1.1rem}
.id-progress-title{font-size:.65rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;color:rgba(255,255,255,.3);margin-bottom:.85rem}
.id-sf{display:flex;align-items:center;overflow-x:auto}
.id-sf-step{display:flex;align-items:center}
.id-sf-dot{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;flex-shrink:0;border:2px solid}
.id-sf-dot-done  {background:rgba(0,230,118,.15);border-color:#00e676;color:#00e676}
.id-sf-dot-active{background:rgba(0,212,255,.15);border-color:#00d4ff;color:#00d4ff}
.id-sf-dot-wait  {background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.15);color:rgba(255,255,255,.3)}
.id-sf-label{font-size:.62rem;color:rgba(255,255,255,.3);text-align:center;margin-top:.3rem;white-space:nowrap;font-weight:700;text-transform:uppercase;letter-spacing:.05em}
.id-sf-line{flex:1;height:1px;background:rgba(255,255,255,.1);min-width:20px}
.id-sf-line-done{background:#00e676}
.id-body{display:grid;grid-template-columns:1fr 320px;gap:1.1rem;align-items:start}
@media(max-width:900px){.id-body{grid-template-columns:1fr}}
.id-card{background:#080f1a;border:1px solid rgba(255,255,255,.08);border-radius:12px;overflow:hidden;margin-bottom:1rem}
.id-card-hdr{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1.25rem;border-bottom:1px solid rgba(255,255,255,.07)}
.id-card-title{font-size:.85rem;font-weight:800;color:#fff}
.id-card-body{padding:1.25rem}
.id-card-foot{padding:.85rem 1.25rem;border-top:1px solid rgba(255,255,255,.07);background:rgba(255,255,255,.02)}
.id-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:1rem}
.id-detail-cell{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07);border-radius:9px;padding:.85rem}
.id-detail-lbl{font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.28);margin-bottom:.3rem}
.id-detail-val{font-size:.85rem;color:rgba(255,255,255,.75);font-weight:600}
.id-notes{background:rgba(0,230,118,.06);border:1px solid rgba(0,230,118,.18);border-radius:9px;padding:.9rem;margin-top:.85rem}
.id-notes-lbl{font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#00e676;margin-bottom:.35rem}
.id-notes-val{font-size:.85rem;color:rgba(255,255,255,.65);line-height:1.65}
.id-comment{padding:.85rem 1.25rem;border-bottom:1px solid rgba(255,255,255,.06)}
.id-comment:last-child{border-bottom:none}
.id-comment-hdr{display:flex;align-items:center;gap:.5rem;margin-bottom:.35rem}
.id-comment-av{width:26px;height:26px;border-radius:50%;background:rgba(255,255,255,.1);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700;color:rgba(255,255,255,.6);flex-shrink:0}
.id-comment-author{font-size:.83rem;font-weight:700;color:rgba(255,255,255,.8)}
.id-comment-time{font-size:.7rem;color:rgba(255,255,255,.28);margin-left:auto}
.id-comment-body{font-size:.85rem;color:rgba(255,255,255,.55);line-height:1.65;padding-left:2rem}
.id-official-badge{font-size:.62rem;font-weight:800;color:#00e676;background:rgba(0,230,118,.1);border:1px solid rgba(0,230,118,.2);border-radius:99px;padding:1px 7px}
.id-comment-input{width:100%;padding:.6rem .9rem;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:8px;color:#fff;font-size:.875rem;outline:none;transition:border-color .15s}
.id-comment-input:focus{border-color:#0077ff}
.id-comment-input::placeholder{color:rgba(255,255,255,.22)}
.id-post-btn{padding:.55rem 1.1rem;font-size:.8rem;font-weight:800;background:linear-gradient(135deg,#0044cc,#0077ff);color:#fff;border:none;border-radius:8px;cursor:pointer;transition:all .15s;white-space:nowrap}
.id-timeline{position:relative;padding-left:1.5rem}
.id-timeline::before{content:'';position:absolute;left:6px;top:0;bottom:0;width:1px;background:rgba(255,255,255,.08)}
.id-tl-item{position:relative;margin-bottom:1.25rem}
.id-tl-dot{position:absolute;left:-1.5rem;top:3px;width:13px;height:13px;border-radius:50%;border:2px solid;background:#080f1a}
.id-tl-dot-blue  {border-color:#00d4ff;background:rgba(0,212,255,.15)}
.id-tl-dot-green {border-color:#00e676;background:rgba(0,230,118,.12)}
.id-tl-dot-red   {border-color:#ff3d57;background:rgba(255,61,87,.12)}
.id-tl-dot-yellow{border-color:#ffb300;background:rgba(255,179,0,.12)}
.id-tl-dot-grey  {border-color:rgba(255,255,255,.2);background:rgba(255,255,255,.05)}
.id-tl-time{font-size:.7rem;color:rgba(255,255,255,.28);margin-bottom:.2rem;font-weight:600}
.id-tl-title{font-size:.875rem;font-weight:700;color:rgba(255,255,255,.8);margin-bottom:.2rem}
.id-tl-desc{font-size:.8rem;color:rgba(255,255,255,.45);line-height:1.55}
.id-trust{display:flex;align-items:center;gap:1rem;flex-wrap:wrap;padding:.65rem 1rem;background:rgba(0,230,118,.04);border:1px solid rgba(0,230,118,.12);border-radius:9px;font-size:.72rem;color:rgba(255,255,255,.35);margin-top:.85rem}
.id-trust-item{display:flex;align-items:center;gap:.3rem}
.id-trust-item strong{color:#00e676}
/* Reuse inc-type-pill and inc-status-pill from incidents.php */
.inc-type-pill{font-size:.62rem;font-weight:900;text-transform:uppercase;letter-spacing:.07em;padding:3px 10px;border-radius:5px}
.itp-theft{background:rgba(255,61,87,.2);color:#ff6b7a;border:1px solid rgba(255,61,87,.3)}
.itp-burglary{background:rgba(255,112,67,.2);color:#ff8a5c;border:1px solid rgba(255,112,67,.3)}
.itp-assault{background:rgba(176,106,255,.2);color:#c490ff;border:1px solid rgba(176,106,255,.3)}
.itp-suspicious{background:rgba(0,212,255,.15);color:#00d4ff;border:1px solid rgba(0,212,255,.25)}
.itp-vandalism{background:rgba(255,179,0,.15);color:#ffb300;border:1px solid rgba(255,179,0,.25)}
.itp-fraud{background:rgba(255,152,0,.18);color:#ff9800;border:1px solid rgba(255,152,0,.3)}
.itp-fire{background:rgba(255,112,67,.2);color:#ff7043;border:1px solid rgba(255,112,67,.3)}
.itp-other{background:rgba(255,255,255,.08);color:rgba(255,255,255,.5);border:1px solid rgba(255,255,255,.12)}
.inc-status-pill{display:flex;align-items:center;gap:.3rem;font-size:.62rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;padding:3px 9px;border-radius:5px}
.isp-verified{background:rgba(0,230,118,.12);color:#00e676;border:1px solid rgba(0,230,118,.25)}
.isp-pending{background:rgba(255,179,0,.12);color:#ffb300;border:1px solid rgba(255,179,0,.25)}
.isp-rejected{background:rgba(255,61,87,.12);color:#ff3d57;border:1px solid rgba(255,61,87,.25)}
.isp-resolved{background:rgba(176,106,255,.12);color:#b06aff;border:1px solid rgba(176,106,255,.25)}
</style>

<!-- Breadcrumb -->
<div class="id-breadcrumb">
  <a href="<?= url(is_admin()?'/admin/index.php':(is_moderator()?'/moderator/index.php':'/dashboard.php')) ?>">System</a>
  <span class="id-breadcrumb-sep">›</span>
  <a href="<?= url('/incidents.php') ?>">All Incidents</a>
  <span class="id-breadcrumb-sep">›</span>
  <span class="id-breadcrumb-cur">#<?= $id ?></span>
</div>

<!-- Header -->
<div class="id-hdr">
  <div>
    <?php
    $tpc=['theft'=>'itp-theft','burglary'=>'itp-burglary','assault'=>'itp-assault','suspicious'=>'itp-suspicious','vandalism'=>'itp-vandalism','fraud'=>'itp-fraud','fire'=>'itp-fire','other'=>'itp-other'];
    $spc=['verified'=>'isp-verified','pending'=>'isp-pending','rejected'=>'isp-rejected','resolved'=>'isp-resolved'];
    $sic=['verified'=>'✓','pending'=>'○','rejected'=>'✕','resolved'=>'●'];
    ?>
    <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;margin-bottom:.5rem;">
      <span class="inc-type-pill <?= $tpc[$incident['type']]??'itp-other' ?>"><?= strtoupper(INCIDENT_TYPES[$incident['type']]??$incident['type']) ?></span>
      <span class="inc-status-pill <?= $spc[$incident['status']]??'isp-pending' ?>"><?= $sic[$incident['status']]??'○' ?> <?= strtoupper($incident['status']) ?></span>
      <?php if($incident['is_anonymous']): ?><span style="font-size:.68rem;color:rgba(255,255,255,.35);">🕵 Anonymous</span><?php endif; ?>
    </div>
    <div class="id-title"><?= h($incident['title']) ?></div>
    <div class="id-meta">Reported <?= ago($incident['created_at']) ?> · <?= date('d M Y, H:i',strtotime($incident['created_at'])) ?></div>
  </div>
  <div class="id-actions">
    <?php if(is_moderator()&&$incident['status']==='pending'): ?>
    <form method="POST" action="<?= url('/moderator/action.php') ?>" style="display:contents;">
      <input type="hidden" name="incident_id" value="<?= $id ?>">
      <button name="action" value="verify" type="submit" class="id-btn id-btn-verify">✅ Verify &amp; Broadcast</button>
      <button name="action" value="reject" type="submit" class="id-btn id-btn-reject" onclick="return confirm('Reject?')">✕ Reject</button>
    </form>
    <?php endif; ?>
    <button onclick="window.print()" class="id-btn id-btn-ghost">🖨 Print</button>
    <a href="<?= url('/incidents.php') ?>" class="id-btn id-btn-ghost">← Back</a>
  </div>
</div>

<!-- Progress -->
<div class="id-progress">
  <div class="id-progress-title">Incident Progress</div>
  <div class="id-sf">
    <?php
    $stages=[t('lbl_submitted'),t('lbl_under_review'),t('status_verified'),t('lbl_resolved')];
    $stage_map=['pending'=>1,'verified'=>2,'resolved'=>3,'rejected'=>3];
    $current=$stage_map[$incident['status']]??1;
    foreach($stages as $i=>$label):
      $done=$i<$current; $active=$i===$current;
      $cls=$done?'id-sf-dot-done':($active?'id-sf-dot-active':'id-sf-dot-wait');
    ?>
    <div class="id-sf-step">
      <div style="display:flex;flex-direction:column;align-items:center;gap:.3rem;">
        <div class="id-sf-dot <?= $cls ?>"><?= $done?'✓':($i+1) ?></div>
        <div class="id-sf-label"><?= $label ?></div>
      </div>
      <?php if($i<count($stages)-1): ?><div class="id-sf-line <?= $done?'id-sf-line-done':'' ?>"></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Body -->
<div class="id-body">
  <div>
    <?php if($incident['photo']): ?>
    <div class="id-card">
      <div class="id-card-hdr"><div class="id-card-title">📷 Photo Evidence</div></div>
      <div style="padding:.75rem;"><img src="<?= url('/').UPLOAD_URL.h($incident['photo']) ?>" alt="Evidence" style="width:100%;max-height:280px;object-fit:cover;border-radius:9px;border:1px solid rgba(255,255,255,.08);" onclick="this.requestFullscreen&&this.requestFullscreen()"></div>
    </div>
    <?php endif; ?>
    <div class="id-card">
      <div class="id-card-hdr"><div class="id-card-title">📋 Incident Details</div></div>
      <div class="id-card-body">
        <p style="font-size:.9rem;color:rgba(255,255,255,.65);line-height:1.75;margin-bottom:1rem;"><?= nl2br(h($incident['description'])) ?></p>
        <div class="id-detail-grid">
          <div class="id-detail-cell"><div class="id-detail-lbl">Location</div><div class="id-detail-val">📍 <?= h($incident['location']?:'—') ?></div></div>
          <div class="id-detail-cell"><div class="id-detail-lbl">Reporter</div><div class="id-detail-val"><?= $incident['is_anonymous']?'🕵 Anonymous':h($incident['reporter_name']??'—') ?><?php if($incident['reporter_zone']&&!$incident['is_anonymous']): ?> <span style="font-size:.68rem;color:rgba(255,255,255,.35);">(<?= h($incident['reporter_zone']) ?>)</span><?php endif; ?></div></div>
          <?php if($incident['latitude']&&$incident['longitude']): ?>
          <div class="id-detail-cell"><div class="id-detail-lbl">GPS</div><div class="id-detail-val" style="color:#00d4ff;font-size:.78rem;">🗺 <?= number_format($incident['latitude'],5) ?>, <?= number_format($incident['longitude'],5) ?></div></div>
          <?php endif; ?>
          <?php if($incident['mod_name']): ?>
          <div class="id-detail-cell"><div class="id-detail-lbl">Reviewed By</div><div class="id-detail-val">👮 <?= h($incident['mod_name']) ?> <span style="font-size:.68rem;color:rgba(255,255,255,.35);">(<?= h($incident['mod_role']) ?>)</span></div></div>
          <?php endif; ?>
        </div>
        <?php if($incident['notes']): ?><div class="id-notes"><div class="id-notes-lbl">Moderator Notes</div><div class="id-notes-val"><?= nl2br(h($incident['notes'])) ?></div></div><?php endif; ?>
      </div>
    </div>
    <div class="id-card">
      <div class="id-card-hdr">
        <div class="id-card-title">💬 Comments</div>
        <span style="font-size:.72rem;font-weight:800;color:rgba(255,255,255,.3);background:rgba(255,255,255,.07);padding:2px 8px;border-radius:99px;"><?= count($comments) ?></span>
      </div>
      <?php if(empty($comments)): ?><div style="padding:2rem;text-align:center;color:rgba(255,255,255,.25);font-size:.85rem;">No comments yet.</div>
      <?php else: ?><?php foreach($comments as $c): ?>
      <div class="id-comment">
        <div class="id-comment-hdr">
          <div class="id-comment-av"><?= strtoupper(substr($c['author'],0,1)) ?></div>
          <span class="id-comment-author"><?= h($c['author']) ?></span>
          <?php if($c['is_official']): ?><span class="id-official-badge">✓ Official</span><?php endif; ?>
          <span class="id-comment-time"><?= ago($c['created_at']) ?></span>
        </div>
        <div class="id-comment-body"><?= nl2br(h($c['comment'])) ?></div>
      </div>
      <?php endforeach; ?><?php endif; ?>
      <div class="id-card-foot">
        <form method="POST">
          <div style="display:flex;gap:.6rem;">
            <input type="text" name="comment" class="id-comment-input" placeholder="Add a comment..." required style="flex:1;">
            <button type="submit" class="id-post-btn">Post</button>
          </div>
          <?php if(is_moderator()): ?><div style="font-size:.72rem;color:#00e676;margin-top:.4rem;">✓ Your comment will be marked as an Official Update</div><?php endif; ?>
        </form>
      </div>
    </div>
  </div>
  <div>
    <div class="id-card">
      <div class="id-card-hdr"><div class="id-card-title">⏱ Activity Timeline</div></div>
      <div class="id-card-body">
        <div class="id-timeline">
          <?php foreach($timeline as $tl): ?>
          <div class="id-tl-item">
            <div class="id-tl-dot id-tl-dot-<?= h($tl['dot']) ?>"></div>
            <div class="id-tl-time"><?= date('d M H:i',strtotime($tl['time'])) ?> · <?= ago($tl['time']) ?></div>
            <div class="id-tl-title"><?= h($tl['title']) ?></div>
            <div class="id-tl-desc"><?= h($tl['desc']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php if($incident['latitude']&&$incident['longitude']): ?>
    <div class="id-card">
      <div class="id-card-hdr"><div class="id-card-title">🗺 Location</div></div>
      <div style="padding:.75rem;"><div id="inc-map" style="height:220px;border-radius:9px;border:1px solid rgba(255,255,255,.08);"></div></div>
    </div>
    <?php endif; ?>
    <div class="id-trust">
      <div class="id-trust-item">🔒 <strong>Encrypted</strong></div>
      <div class="id-trust-item">✓ <strong>Verified System</strong></div>
      <div class="id-trust-item">🛡 <strong>Data Protected</strong></div>
    </div>
    <?php if(is_moderator()&&$incident['status']==='pending'): ?>
    <div class="id-card" style="margin-top:.85rem;border-color:rgba(255,179,0,.2);">
      <div class="id-card-hdr"><div class="id-card-title" style="color:#ffb300;">⚡ Quick Action</div></div>
      <div class="id-card-body">
        <form method="POST" action="<?= url('/moderator/action.php') ?>">
          <input type="hidden" name="incident_id" value="<?= $id ?>">
          <div style="margin-bottom:.75rem;"><label style="font-size:.65rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.3);display:block;margin-bottom:.35rem;">Moderator Notes</label><textarea name="notes" class="id-comment-input" rows="3" placeholder="e.g. Verified with LC chairman..."></textarea></div>
          <div style="display:flex;gap:.5rem;">
            <button name="action" value="verify" type="submit" class="id-btn id-btn-verify" style="flex:1;justify-content:center;">✅ Verify</button>
            <button name="action" value="reject" type="submit" class="id-btn id-btn-reject" onclick="return confirm('Reject?')" style="flex:1;justify-content:center;">✕ Reject</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if($incident['latitude']&&$incident['longitude']): ?>
<script>
const imap=L.map('inc-map',{zoomControl:false,scrollWheelZoom:false,attributionControl:false}).setView([<?= (float)$incident['latitude'] ?>,<?= (float)$incident['longitude'] ?>],16);
L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png').addTo(imap);
const TC={theft:'#ff3d57',burglary:'#ff7043',assault:'#b06aff',suspicious:'#00d4ff',vandalism:'#ffb300',fire:'#ff7043',other:'#7fb3d3'};
const ic=TC['<?= h($incident['type']) ?>']||'#ff3d57';
L.circleMarker([<?= (float)$incident['latitude'] ?>,<?= (float)$incident['longitude'] ?>],{radius:14,color:ic,fillColor:ic,fillOpacity:.75,weight:3}).addTo(imap).bindPopup(`<div style="background:#0a1929;color:#eaf2fb;padding:8px;border-radius:8px;font-size:12px;border:1px solid rgba(255,255,255,.1);"><b style="color:${ic};"><?= h(addslashes($incident['title'])) ?></b></div>`).openPopup();
</script>
<?php endif; ?>
<a href="<?= url('/report.php') ?>" class="fab" title="Report new incident">+</a>
<?php
if($shell_role==='resident'){require_once __DIR__.'/includes/resident-shell-foot.php';}
else{require_once __DIR__.'/includes/admin-shell-foot.php';}
?>
    <div>
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.5rem;">
            <span class="incident-type-badge type-<?= h($incident['type']) ?>"><?= h(INCIDENT_TYPES[$incident['type']] ?? $incident['type']) ?></span>
            <span class="status-badge status-<?= h($incident['status']) ?>"><?= h($incident['status']) ?></span>
            <?php if ($incident['is_anonymous']): ?><span class="anon-badge">🕵 <?= t('inc_anonymous') ?></span><?php endif; ?>
        </div>
        <h1><?= h($incident['title']) ?></h1>
        <p>Reported <?= ago($incident['created_at']) ?> · <?= date('d M Y, H:i', strtotime($incident['created_at'])) ?></p>
    </div>
    <div class="btn-group">
        <?php if (is_moderator() && $incident['status']==='pending'): ?>
        <form method="POST" action="<?= url('/moderator/action.php') ?>" style="display:flex;gap:.5rem;">
            <input type="hidden" name="incident_id" value="<?= $id ?>">
            <button name="action" value="verify" type="submit" class="btn btn-success btn-sm">✅ <?= t('status_verified') ?></button>
            <button name="action" value="reject" type="submit" class="btn btn-danger btn-sm" onclick="return confirm('<?= t('status_rejected') ?>?')">❌ <?= t('status_rejected') ?></button>
        </form>
        <?php endif; ?>
        <button onclick="printPage()" class="btn btn-ghost btn-sm">🖨 <?= t('btn_print') ?></button>
        <a href="<?= url('/incidents.php') ?>" class="btn btn-ghost btn-sm">← <?= t('btn_back') ?></a>
    </div>
</div>

<!-- Print header (hidden on screen) -->
<div class="print-header" style="border-bottom:2px solid #000;padding-bottom:1rem;margin-bottom:1rem;">
    <h2 style="font-size:1.2rem;">SafeKyebando — Incident Report #<?= $id ?></h2>
    <p><?= WARD_NAME ?> · Generated <?= date('d M Y H:i') ?></p>
</div>

<!-- Status flow -->
<div class="card mb-2 animate-fade-up">
    <div class="card-body" style="padding:1rem 1.5rem;">
        <div class="section-title" style="margin-bottom:.85rem;"><?= t('lbl_progress') ?></div>
        <div class="status-flow" role="progressbar" aria-label="Incident status">
            <?php
            $stages = [
                [t('lbl_submitted'),'blue'],
                [t('lbl_under_review'),'yellow'],
                [t('status_verified'),'green'],
                [t('lbl_resolved'),'grey'],
            ];
            $stage_map = ['pending'=>1,'verified'=>2,'resolved'=>3,'rejected'=>3];
            $current   = $stage_map[$incident['status']] ?? 1;
            foreach ($stages as $i=>[$label,$col]):
                $done   = $i < $current;
                $active = $i === $current;
                $cls    = $done ? 'sf-dot-done' : ($active ? 'sf-dot-active' : 'sf-dot-wait');
            ?>
            <div class="sf-step">
                <div style="display:flex;flex-direction:column;align-items:center;gap:.3rem;">
                    <div class="sf-dot <?= $cls ?>" aria-label="<?= $label ?>"><?= $done ? '✓' : ($i+1) ?></div>
                    <span style="font-size:.65rem;color:var(--text3);white-space:nowrap;"><?= $label ?></span>
                </div>
                <?php if ($i < count($stages)-1): ?>
                <div class="sf-line <?= $done ? 'sf-line-done' : '' ?>"></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid-2" style="align-items:start;">

<!-- LEFT: Details -->
<div>
    <?php if ($incident['photo']): ?>
    <div class="card mb-2 animate-fade-up" style="animation-delay:.05s;">
        <div class="card-header"><h3>📷 <?= t('lbl_evidence') ?></h3></div>
        <div class="card-body" style="padding:.75rem;">
            <div class="photo-gallery">
                <img src="<?= url('/') . UPLOAD_URL . h($incident['photo']) ?>" alt="Evidence photo" onclick="this.requestFullscreen && this.requestFullscreen()">
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card mb-2 animate-fade-up" style="animation-delay:.08s;">
        <div class="card-header"><h3>📋 <?= t('lbl_details') ?></h3></div>
        <div class="card-body">
            <p style="font-size:.92rem;color:var(--text2);line-height:1.75;margin-bottom:1.25rem;"><?= nl2br(h($incident['description'])) ?></p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;font-size:.82rem;">
                <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.75rem;">
                    <div style="color:var(--text3);font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;"><?= t('lbl_location') ?></div>
                    <div style="color:var(--text);">📍 <?= h($incident['location'] ?: '—') ?></div>
                </div>
                <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.75rem;">
                    <div style="color:var(--text3);font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;"><?= t('lbl_reporter') ?></div>
                    <div style="color:var(--text);">
                        <?php if ($incident['is_anonymous']): ?>
                        <span class="anon-badge">🕵 <?= t('inc_anonymous') ?></span>
                        <?php else: ?>
                        <?= h($incident['reporter_name'] ?? '—') ?>
                        <?php if ($incident['reporter_zone']): ?>
                        <span class="zone-badge" style="margin-left:.35rem;"><?= h($incident['reporter_zone']) ?></span>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($incident['latitude'] && $incident['longitude']): ?>
                <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.75rem;">
                    <div style="color:var(--text3);font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;">GPS</div>
                    <div style="color:var(--info);font-size:.78rem;">🗺 <?= number_format($incident['latitude'],5) ?>, <?= number_format($incident['longitude'],5) ?></div>
                </div>
                <?php endif; ?>
                <?php if ($incident['mod_name']): ?>
                <div style="background:var(--bg3);border-radius:var(--radius-sm);padding:.75rem;">
                    <div style="color:var(--text3);font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem;"><?= t('lbl_reviewed_by') ?></div>
                    <div style="color:var(--text);">👮 <?= h($incident['mod_name']) ?> <span class="zone-badge"><?= h($incident['mod_role']) ?></span></div>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($incident['notes']): ?>
            <div style="background:rgba(0,230,118,.07);border:1px solid rgba(0,230,118,.2);border-radius:var(--radius-sm);padding:.85rem;margin-top:1rem;">
                <div style="font-size:.7rem;color:var(--success);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.35rem;"><?= t('lbl_notes') ?></div>
                <div style="font-size:.85rem;color:var(--text2);"><?= nl2br(h($incident['notes'])) ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Comments -->
    <div class="card animate-fade-up" style="animation-delay:.12s;">
        <div class="card-header"><h3>💬 <?= t('lbl_comments') ?> <span class="badge badge-primary"><?= count($comments) ?></span></h3></div>
        <?php if (empty($comments)): ?>
        <div class="card-body"><div class="empty-state" style="padding:1.5rem;"><p><?= t('no_comment') ?></p></div></div>
        <?php else: ?>
        <?php foreach ($comments as $c): ?>
        <div style="padding:.85rem 1.25rem;border-bottom:1px solid var(--border);">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.35rem;">
                <div style="width:26px;height:26px;border-radius:50%;background:var(--bg4);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700;color:var(--text2);"><?= strtoupper(substr($c['author'],0,1)) ?></div>
                <strong style="font-size:.83rem;color:var(--text);"><?= h($c['author']) ?></strong>
                <?php if ($c['is_official']): ?><span class="verified-badge">✓ <?= t('lbl_official') ?></span><?php endif; ?>
                <span style="font-size:.72rem;color:var(--text3);margin-left:auto;"><?= ago($c['created_at']) ?></span>
            </div>
            <p style="font-size:.85rem;color:var(--text2);line-height:1.6;padding-left:2rem;"><?= nl2br(h($c['comment'])) ?></p>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
        <div class="card-footer">
            <form method="POST">
                <div style="display:flex;gap:.65rem;">
                    <input type="text" name="comment" class="form-control" placeholder="<?= t('lbl_add_comment') ?>" required aria-label="<?= t('lbl_add_comment') ?>" style="flex:1;">
                    <button type="submit" class="btn btn-primary btn-sm"><?= t('lbl_post') ?></button>
                </div>
                <?php if (is_moderator()): ?>
                <p style="font-size:.72rem;color:var(--success);margin-top:.4rem;">✓ <?= t('official_update') ?></p>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- RIGHT: Timeline + map -->
<div>
    <div class="card mb-2 animate-slide-right" style="animation-delay:.06s;">
        <div class="card-header"><h3>⏱ <?= t('lbl_timeline') ?></h3></div>
        <div class="card-body">
            <div class="timeline" role="log" aria-label="Incident activity timeline">
            <?php foreach ($timeline as $tl): ?>
            <div class="tl-item">
                <div class="tl-dot tl-dot-<?= h($tl['dot']) ?>"></div>
                <div class="tl-time"><?= date('d M H:i', strtotime($tl['time'])) ?> · <?= ago($tl['time']) ?></div>
                <div class="tl-title"><?= h($tl['title']) ?></div>
                <div class="tl-desc"><?= h($tl['desc']) ?></div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if ($incident['latitude'] && $incident['longitude']): ?>
    <div class="card animate-fade-up" style="animation-delay:.1s;">
        <div class="card-header"><h3>🗺 <?= t('lbl_location') ?></h3></div>
        <div style="padding:.75rem;">
            <div id="inc-map" style="height:220px;border-radius:var(--radius-sm);border:1px solid var(--border);"></div>
        </div>
    </div>
    <?php endif; ?>

    <div class="trust-strip mt-2 animate-fade-up" style="animation-delay:.15s;" role="region" aria-label="Security and trust information">
        <div class="trust-item">🔒 <strong>Encrypted</strong></div>
        <div class="trust-item">✓ <strong><?= t('status_verified') ?></strong></div>
        <div class="trust-item">🛡 <strong>Data Protected</strong></div>
    </div>
</div>
</div>
</div>

<?php if ($incident['latitude'] && $incident['longitude']): ?>
<script>
const map = L.map('inc-map', {zoomControl:false,scrollWheelZoom:false})
             .setView([<?= (float)$incident['latitude'] ?>,<?= (float)$incident['longitude'] ?>],16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'© OSM'}).addTo(map);
const TYPE_COLORS={theft:'#f85149',burglary:'#f97316',assault:'#bc8cff',suspicious:'#58a6ff',vandalism:'#d29922',fire:'#ff6b35',other:'#8b949e'};
const c=TYPE_COLORS['<?= h($incident['type']) ?>']||'#f85149';
L.circleMarker([<?= (float)$incident['latitude'] ?>,<?= (float)$incident['longitude'] ?>],
  {radius:14,color:c,fillColor:c,fillOpacity:.7,weight:3}).addTo(map)
 .bindPopup('<?= h($incident['title']) ?>').openPopup();
</script>
<?php endif; ?>

<a href="<?= url('/report.php') ?>" class="fab" title="Report new incident" aria-label="Report new incident">+</a>
<?php
if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell-foot.php';
} else {
    require_once __DIR__ . '/includes/admin-shell-foot.php';
}
?>
