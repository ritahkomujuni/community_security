<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
if (is_logged_in()) { redirect('/dashboard.php'); }

$errors = [];

// Google auto-register handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'google_register') {
    $gname = trim($_POST['gname'] ?? '');
    $gmail = trim($_POST['gmail'] ?? '');
    $zone  = trim($_POST['gzone'] ?? 'General');
    if (!$gname || !$gmail || !filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid name and Google email.';
    } else {
        $db   = get_db();
        $stmt = $db->prepare("SELECT * FROM users WHERE email=? AND status='active'");
        $stmt->execute([$gmail]);
        $user = $stmt->fetch();
        if ($user) {
            $_SESSION['user'] = $user;
            flash("Welcome back, {$user['name']}!", 'success');
            redirect('/dashboard.php');
        }
        $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
           ->execute([$gname, $gmail, '', password_hash(uniqid('g_',true), PASSWORD_DEFAULT), 'resident', $zone]);
        $stmt->execute([$gmail]);
        $user = $stmt->fetch();
        if ($user) {
            $_SESSION['user'] = $user;
            audit('register', 'user', $user['id'], 'Registered via Google');
            flash("Welcome to SafeKyebando, {$user['name']}!", 'success');
            redirect('/dashboard.php');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'google_register') {
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $zone  = trim($_POST['zone'] ?? 'General');
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (!$name)  $errors[] = 'Full name is required.';
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($pass !== $pass2) $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        $db = get_db();
        $exists = $db->prepare("SELECT id FROM users WHERE email=?")->execute([$email]);
        $row = $db->prepare("SELECT id FROM users WHERE email=?");
        $row->execute([$email]);
        if ($row->fetch()) {
            $errors[] = 'An account with this email already exists.';
        } else {
            $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
               ->execute([$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), 'resident', $zone]);
            flash("Account created! Welcome to SafeKyebando.", 'success');
            header('Location: ' . BASE_URL . '/index.php'); exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Register — SafeKyebando</title>
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
</head>
<body>
<div class="auth-wrap">
<div class="auth-card" style="max-width:480px;">
    <div class="auth-logo">
        <span class="shield">🛡</span>
        <h1>Create Account</h1>
        <p>Join the SafeKyebando community</p>
    </div>

    <?php foreach($errors as $e): ?>
    <div class="flash flash-error" style="position:static;transform:none;min-width:auto;margin-bottom:.6rem;">
        <span><?= h($e) ?></span>
    </div>
    <?php endforeach; ?>

    <!-- Google sign in -->
    <button type="button" class="btn btn-ghost btn-full" style="margin-bottom:.6rem;gap:.65rem;justify-content:center;"
        onclick="openGReg()" aria-label="Sign up with Google">
        <svg width="16" height="16" viewBox="0 0 48 48" aria-hidden="true">
            <path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.2l6.8-6.8C35.8 2.3 30.3 0 24 0 14.7 0 6.7 5.4 2.7 13.3l7.9 6.1C12.5 13.3 17.8 9.5 24 9.5z"/>
            <path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 2.9-2.2 5.3-4.6 6.9l7.2 5.6C43.5 37 46.5 31.2 46.5 24.5z"/>
            <path fill="#FBBC05" d="M10.6 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.2.8-4.6L2.4 13.3A23.9 23.9 0 0 0 0 24c0 3.8.9 7.4 2.5 10.6l8.1-6z"/>
            <path fill="#34A853" d="M24 48c6.2 0 11.4-2 15.2-5.5l-7.2-5.6c-2 1.4-4.6 2.1-8 2.1-6.2 0-11.5-3.8-13.4-9.4l-8 6.1C6.6 42.5 14.7 48 24 48z"/>
        </svg>
        Sign up with Google
    </button>

    <div style="display:flex;align-items:center;gap:8px;margin-bottom:.85rem;">
        <div style="flex:1;height:1px;background:var(--border);"></div>
        <span style="font-size:.72rem;color:var(--text3);">or register with email</span>
        <div style="flex:1;height:1px;background:var(--border);"></div>
    </div>

    <form method="POST">
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Full Name <span class="req">*</span></label>
                <input type="text" name="name" class="form-control" placeholder="Kalungi Augustine" value="<?= h($_POST['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Phone Number</label>
                <input type="tel" name="phone" class="form-control" placeholder="0757877667" value="<?= h($_POST['phone'] ?? '') ?>">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Email Address <span class="req">*</span></label>
            <input type="email" name="email" class="form-control" placeholder="your@email.com" value="<?= h($_POST['email'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label class="form-label">Your Zone</label>
            <select name="zone" class="form-control">
                <?php foreach(['Zone A','Zone B','Zone C','Kyebando Market','Kyebando Stage','General'] as $z): ?>
                <option value="<?= h($z) ?>" <?= (($_POST['zone'] ?? 'General') === $z) ? 'selected' : '' ?>><?= h($z) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Password <span class="req">*</span></label>
                <input type="password" name="password" class="form-control" placeholder="Min 6 characters" required>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm Password <span class="req">*</span></label>
                <input type="password" name="password2" class="form-control" placeholder="Repeat password" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-full">Create Account →</button>
    </form>
    <div class="auth-footer">
        Already have an account? <a href="<?= url('/index.php') ?>">Sign in</a>
    </div>
</div>
</div>

<!-- Google Register Modal -->
<div id="g-reg-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:1000;align-items:center;justify-content:center;" onclick="if(event.target===this)this.style.display='none'">
    <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:28px;width:100%;max-width:380px;box-shadow:0 20px 60px rgba(0,0,0,.5);margin:1rem;">
        <div style="text-align:center;font-size:1.75rem;margin-bottom:10px;">G</div>
        <div style="font-size:1rem;font-weight:700;color:var(--text);text-align:center;margin-bottom:5px;">Sign up with Google</div>
        <div style="font-size:.78rem;color:var(--text2);text-align:center;margin-bottom:18px;">A new resident account will be created with your Google email.</div>
        <form method="POST">
            <input type="hidden" name="action" value="google_register">
            <div class="form-group">
                <label class="form-label">Full Name</label>
                <input type="text" name="gname" class="form-control" placeholder="Your full name" required>
            </div>
            <div class="form-group">
                <label class="form-label">Google Email</label>
                <input type="email" name="gmail" class="form-control" placeholder="you@gmail.com" required>
            </div>
            <div class="form-group">
                <label class="form-label">Your Zone</label>
                <select name="gzone" class="form-control">
                    <?php foreach(['Zone A','Zone B','Zone C','Kyebando Market','Kyebando Stage','General'] as $z): ?>
                    <option value="<?= h($z) ?>"><?= h($z) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-full" style="margin-bottom:.5rem;">Create Account →</button>
            <button type="button" class="btn btn-ghost btn-full" onclick="document.getElementById('g-reg-modal').style.display='none'">Cancel</button>
        </form>
    </div>
</div>
<script src="<?= url('/assets/app.js') ?>"></script>
<script>
function openGReg(){ document.getElementById('g-reg-modal').style.display='flex'; }
</script>
</body>
</html>
