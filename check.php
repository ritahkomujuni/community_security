<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>SafeKyebando — System Check</title>
<style>
body{font-family:Arial,sans-serif;max-width:620px;margin:40px auto;padding:0 20px;background:#f8fafc;color:#1e293b}
h1{color:#0f4c81;font-size:1.3rem;margin-bottom:4px}
p{color:#64748b;font-size:.85rem;margin-bottom:20px}
.row{display:flex;justify-content:space-between;align-items:center;padding:11px 16px;margin-bottom:6px;border-radius:8px;background:white;border:1px solid #e2e8f0;font-size:.88rem}
.ok{color:#065f46;font-weight:bold}.fail{color:#991b1b;font-weight:bold}
.fix{background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;font-size:.82rem;color:#78350f;margin-bottom:8px;line-height:1.6}
.fix code{background:#fde68a;padding:1px 5px;border-radius:4px;font-size:.82rem}
.all-ok{background:#d1fae5;border:1px solid #6ee7b7;border-radius:8px;padding:14px 16px;margin-top:16px;color:#065f46;font-size:.9rem}
.all-fail{background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:14px 16px;margin-top:16px;color:#991b1b;font-size:.9rem}
a.go{display:inline-block;margin-top:14px;padding:11px 24px;background:#0f4c81;color:white;border-radius:8px;text-decoration:none;font-weight:bold;font-size:.9rem}
</style>
</head>
<body>
<h1>&#x1F6E1; SafeKyebando &#x2014; System Check</h1>
<p>This page checks everything the system needs before you log in.</p>

<?php
$all_ok = true;
$fixes  = [];

function check($label, $ok, $fix = '') {
    global $all_ok, $fixes;
    if (!$ok) { $all_ok = false; if ($fix) $fixes[] = $fix; }
    $cls  = $ok ? 'ok'   : 'fail';
    $mark = $ok ? 'OK' : 'FAIL';
    echo "<div class='row'><span>" . htmlspecialchars($label) . "</span><span class='$cls'>$mark</span></div>\n";
}

check('PHP version (' . PHP_VERSION . ')', version_compare(PHP_VERSION, '7.4', '>='),
    'Your PHP version is too old. WAMP should have PHP 7.4 or newer.');

$sqlite_ok = extension_loaded('pdo_sqlite');
check('SQLite extension (pdo_sqlite)', $sqlite_ok,
    '<b>How to enable:</b> Left-click the <b>green WAMP icon</b> in the taskbar &rarr; <b>PHP</b> &rarr; <b>PHP extensions</b> &rarr; find and tick <code>php_pdo_sqlite</code>. WAMP restarts automatically. Then refresh this page.');

$data = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$data_ok = is_dir($data) && is_writable($data);
check('data/ folder writable', $data_ok,
    '<b>How to fix:</b> Open File Explorer, go to <code>C:\wamp64\www\community-security\</code> and create a new folder named <code>data</code>.');

$up = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
$up_ok = is_dir($up) && is_writable($up);
check('uploads/ folder writable', $up_ok,
    '<b>How to fix:</b> Same location &mdash; create a folder named <code>uploads</code> inside community-security\.');

if ($sqlite_ok && $data_ok) {
    $test_db = $data . DIRECTORY_SEPARATOR . '_test.sqlite';
    $write_ok = false;
    try {
        $pdo = new PDO('sqlite:' . $test_db);
        $pdo->exec('CREATE TABLE t (id INTEGER)');
        $pdo = null;
        $write_ok = file_exists($test_db);
        if ($write_ok) unlink($test_db);
    } catch (Exception $e) {}
    check('SQLite database write test', $write_ok,
        'PHP cannot write files. Right-click the community-security folder &rarr; Properties &rarr; Security &rarr; give your user Full Control.');
}

foreach (['config.php','db.php','index.php','layout.php'] as $f) {
    check($f . ' present', file_exists(__DIR__ . DIRECTORY_SEPARATOR . $f));
}

if ($fixes) { echo "<br>"; foreach ($fixes as $fix) echo "<div class='fix'>$fix</div>"; }
?>

<?php if ($all_ok): ?>
<div class='all-ok'><b>All checks passed! Your system is ready.</b></div>
<a class='go' href='index.php'>Open SafeKyebando &rarr;</a>
<?php else: ?>
<div class='all-fail'>Fix the items above, then <a href='check.php' style='color:#991b1b'>refresh this page</a>.</div>
<?php endif; ?>
</body>
</html>
