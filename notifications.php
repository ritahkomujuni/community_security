<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
auth_check();

$db   = get_db();
$user = current_user();

if (isset($_GET['mark_all'])) {
    $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$user['id']]);
    flash(t('nav_notifications').' — all read.','success');
    header('Location: '.BASE_URL.'/notifications.php'); exit;
}

$notifs = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 80");
$notifs->execute([$user['id']]);
$notifs = $notifs->fetchAll();
$unread = count(array_filter($notifs, fn($n) => !$n['is_read']));

// Mark all read on view
$db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$user['id']]);

$shell_role = is_admin() ? 'admin' : (is_moderator() ? 'moderator' : 'resident');

if ($shell_role === 'resident') {
    $page_title = t('nav_notifications');
    $page_icon  = '🔔';
    $active_nav = 'notifications.php';
    require_once __DIR__ . '/includes/resident-shell.php';
} else {
    $page_title = 'Notifications';
    $page_icon  = '🔔';
    $page_sub   = "{$unread} unread · ".count($notifs)." total";
    $active_nav = 'notifications';
    require_once __DIR__ . '/includes/admin-shell.php';
}
?>

<?php if ($shell_role === 'resident'): ?>
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.75rem;">
  <div style="font-size:.82rem;color:rgba(255,255,255,.4);"><?= $unread ?> unread · <?= count($notifs) ?> total</div>
  <?php if ($unread > 0): ?>
  <a href="?mark_all=1" style="font-size:.78rem;color:var(--neon);text-decoration:none;font-weight:700;padding:.3rem .75rem;border:1px solid rgba(0,212,255,.25);border-radius:6px;">✓ Mark all read</a>
  <?php endif; ?>
</div>
<div class="card animate-fade-up">
    <?php if (empty($notifs)): ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">🔔</div><p><?= t('dash_no_alerts') ?></p></div></div>
    <?php else: ?>
    <?php foreach ($notifs as $n): ?>
    <div class="notif-item <?= !$n['is_read'] ? 'unread' : '' ?>">
        <div class="notif-dot <?= $n['is_read'] ? 'read' : '' ?>"></div>
        <div style="flex:1;">
            <div class="notif-title"><?= h($n['title']) ?></div>
            <div class="notif-msg"><?= h($n['message']) ?></div>
            <div class="notif-time"><?= ago($n['created_at']) ?> · <?= date('d M Y, H:i',strtotime($n['created_at'])) ?></div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php else: ?>

<!-- Admin/Mod shell version -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.75rem;">
  <div style="font-size:.82rem;color:rgba(255,255,255,.4);"><?= $unread ?> unread · <?= count($notifs) ?> total</div>
  <?php if ($unread > 0): ?>
  <a href="?mark_all=1" class="ip-btn ip-btn-ghost ip-btn-sm">✓ Mark all read</a>
  <?php endif; ?>
</div>

<div class="ip-card">
  <?php if (empty($notifs)): ?>
  <div style="padding:3rem;text-align:center;color:rgba(255,255,255,.3);">
    <div style="font-size:2rem;margin-bottom:.75rem;">🔔</div>
    <div>No notifications yet.</div>
  </div>
  <?php else: ?>
  <?php foreach ($notifs as $n): ?>
  <div style="display:flex;align-items:flex-start;gap:.85rem;padding:.9rem 1.1rem;border-bottom:1px solid rgba(255,255,255,.04);<?= !$n['is_read']?'background:rgba(176,106,255,.04);border-left:3px solid #b06aff;':'' ?>">
    <div style="width:8px;height:8px;border-radius:50%;margin-top:.55rem;flex-shrink:0;background:<?= $n['is_read']?'rgba(255,255,255,.15)':'#b06aff' ?>;<?= $n['is_read']?'':'box-shadow:0 0 6px rgba(176,106,255,.6);' ?>"></div>
    <div style="flex:1;">
      <div style="font-size:.88rem;font-weight:700;color:rgba(255,255,255,.82);"><?= h($n['title']) ?></div>
      <div style="font-size:.8rem;color:rgba(255,255,255,.45);margin-top:.2rem;line-height:1.5;"><?= h($n['message']) ?></div>
      <div style="font-size:.7rem;color:rgba(255,255,255,.25);margin-top:.3rem;"><?= ago($n['created_at']) ?> · <?= date('d M Y, H:i',strtotime($n['created_at'])) ?></div>
    </div>
    <?php if ($n['alert_id']): ?>
    <a href="<?= url('/incidents.php') ?>" style="font-size:.72rem;color:#b06aff;font-weight:700;text-decoration:none;white-space:nowrap;flex-shrink:0;">View →</a>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php
if ($shell_role === 'resident') {
    require_once __DIR__ . '/includes/resident-shell-foot.php';
} else {
    require_once __DIR__ . '/includes/admin-shell-foot.php';
}
?>
