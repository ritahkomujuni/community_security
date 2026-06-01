<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
if (is_logged_in()) { header('Location: ' . BASE_URL . '/dashboard.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';
    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $pass  = trim($_POST['password'] ?? '');
        if ($email && $pass) {
            $db = get_db();
            $stmt = $db->prepare("SELECT * FROM users WHERE email=? AND status='active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user && password_verify($pass, $user['password'])) {
                $_SESSION['user'] = $user;
                audit('login','user',$user['id'],'Email/password login');
                flash("Welcome back, {$user['name']}!", 'success');
                header('Location: ' . BASE_URL . '/dashboard.php'); exit;
            } else { $error = 'Invalid email or password. Please try again.'; }
        } else { $error = 'Please enter your email and password.'; }
    }
    if ($action === 'google') {
        $gname = trim($_POST['gname'] ?? '');
        $gmail = trim($_POST['gmail'] ?? '');
        if ($gmail && filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
            $db = get_db();
            $stmt = $db->prepare("SELECT * FROM users WHERE email=? AND status='active'");
            $stmt->execute([$gmail]);
            $user = $stmt->fetch();
            if (!$user) {
                $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
                   ->execute([$gname ?: 'Google User', $gmail, '', password_hash(uniqid(),PASSWORD_DEFAULT), 'resident', 'General']);
                $stmt->execute([$gmail]);
                $user = $stmt->fetch();
            }
            if ($user) {
                $_SESSION['user'] = $user;
                audit('login','user',$user['id'],'Google login');
                flash("Welcome, {$user['name']}!", 'success');
                header('Location: ' . BASE_URL . '/dashboard.php'); exit;
            }
        } else { $error = 'Please enter a valid Google email.'; }
    }

    if ($action === 'send_otp') {
        $phone = trim($_POST['phone'] ?? '');
        $phone_clean = preg_replace('/\D/', '', $phone);
        if (strlen($phone_clean) === 9) $phone_clean = '+256' . $phone_clean;
        elseif (strlen($phone_clean) === 10 && str_starts_with($phone_clean, '0')) $phone_clean = '+256' . substr($phone_clean, 1);
        elseif (strlen($phone_clean) >= 10 && !str_starts_with($phone_clean, '256')) $phone_clean = '+' . $phone_clean;
        elseif (strlen($phone_clean) >= 12 && str_starts_with($phone_clean, '256')) $phone_clean = '+' . $phone_clean;

        if ($phone_clean) {
            $db = get_db();
            $stmt = $db->prepare("SELECT * FROM users WHERE phone=? AND status='active'");
            $stmt->execute([$phone_clean]);
            $user = $stmt->fetch();
            
            if (!$user && strlen($phone_clean) > 4) {
                $local_phone = '0' . substr($phone_clean, 4);
                $stmt->execute([$local_phone]);
                $user = $stmt->fetch();
            }

            if ($user) {
                $otp = random_int(100000, 999999);
                $_SESSION['login_otp'] = $otp;
                $_SESSION['login_phone'] = $user['phone'];
                
                $cfg = notify_config();
                if ($cfg['sms_enabled'] && !empty($cfg['twilio_sid'])) {
                    $sid = $cfg['twilio_sid'];
                    $token = $cfg['twilio_token'];
                    $from = $cfg['twilio_from'];
                    $msg = "Your SafeKyebando login code is: {$otp}";
                    
                    $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json");
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => http_build_query(['To' => $user['phone'], 'From' => $from, 'Body' => $msg]),
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT => 5,
                        CURLOPT_USERPWD => "{$sid}:{$token}",
                    ]);
                    curl_exec($ch);
                    curl_close($ch);
                    flash("OTP sent to your phone via SMS.", "success");
                } else {
                    flash("OTP sent! (Demo mode: your code is {$otp})", "success");
                }
                
                $_SESSION['otp_modal_open'] = true;
                header('Location: ' . BASE_URL . '/index.php'); exit;
            } else {
                $error = 'Phone number not registered or account inactive.';
            }
        } else {
            $error = 'Invalid phone number format.';
        }
    }

    if ($action === 'verify_otp') {
        $otp = trim($_POST['otp'] ?? '');
        if (isset($_SESSION['login_otp']) && $otp == $_SESSION['login_otp']) {
            $db = get_db();
            $stmt = $db->prepare("SELECT * FROM users WHERE phone=? AND status='active'");
            $stmt->execute([$_SESSION['login_phone']]);
            $user = $stmt->fetch();
            if ($user) {
                $_SESSION['user'] = $user;
                unset($_SESSION['login_otp'], $_SESSION['login_phone'], $_SESSION['otp_modal_open']);
                audit('login','user',$user['id'],'Phone OTP login');
                flash("Welcome back, {$user['name']}!", 'success');
                header('Location: ' . BASE_URL . '/dashboard.php'); exit;
            } else {
                $error = 'User not found.';
            }
        } else {
            $error = 'Invalid or expired OTP code.';
            $_SESSION['otp_modal_open'] = true;
        }
    }
}

if (isset($_GET['cancel_otp'])) {
    unset($_SESSION['login_otp'], $_SESSION['login_phone'], $_SESSION['otp_modal_open']);
    header('Location: ' . BASE_URL . '/index.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="<?= get_lang() ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>SafeKyebando — Community Security Alert System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
<style>
/* ══ Login page — Neon cybersecurity theme ══ */
body { overflow-x: hidden; }

/* Animated cybersecurity background */
.login-bg {
    position: fixed; inset: 0; z-index: 0;
    background: radial-gradient(ellipse at 20% 50%, #001a2e 0%, #060d14 50%, #010608 100%);
    overflow: hidden;
}
/* Circuit grid lines */
.login-bg::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        linear-gradient(rgba(0,212,255,.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(0,212,255,.04) 1px, transparent 1px);
    background-size: 50px 50px;
    animation: grid-move 20s linear infinite;
}
@keyframes grid-move { from{transform:translateY(0)} to{transform:translateY(50px)} }

/* Neon orbs */
.orb { position: absolute; border-radius: 50%; filter: blur(80px); pointer-events: none; animation: orb-float 8s ease-in-out infinite; }
.orb-1 { width: 400px; height: 400px; background: rgba(0,212,255,.08); top: -100px; left: -100px; animation-delay: 0s; }
.orb-2 { width: 300px; height: 300px; background: rgba(255,61,87,.06); bottom: 100px; right: -50px; animation-delay: -3s; }
.orb-3 { width: 250px; height: 250px; background: rgba(168,85,247,.06); top: 40%; left: 30%; animation-delay: -5s; }
@keyframes orb-float { 0%,100%{transform:translateY(0) scale(1)} 50%{transform:translateY(-30px) scale(1.05)} }

/* Floating security particles */
.particles { position: absolute; inset: 0; pointer-events: none; }
.particle {
    position: absolute; width: 2px; height: 2px; background: var(--neon);
    border-radius: 50%; opacity: 0; animation: particle-rise 6s ease-in infinite;
    box-shadow: 0 0 4px rgba(0,212,255,.8);
}
@keyframes particle-rise { 0%{opacity:0;transform:translateY(0)} 10%{opacity:.8} 90%{opacity:.2} 100%{opacity:0;transform:translateY(-100vh)} }

/* Shield watermark */
.shield-watermark {
    position: absolute; right: 5%; top: 50%; transform: translateY(-50%);
    font-size: 340px; opacity: .025; pointer-events: none;
    color: var(--neon); text-shadow: 0 0 80px rgba(0,212,255,.3);
    animation: pulse-shield 4s ease-in-out infinite;
    user-select: none;
}
@keyframes pulse-shield { 0%,100%{opacity:.025} 50%{opacity:.04} }

/* Scanning line effect */
.scan-line {
    position: absolute; left: 0; right: 0; height: 2px;
    background: linear-gradient(90deg, transparent, rgba(0,212,255,.4), transparent);
    animation: scan 4s ease-in-out infinite;
    box-shadow: 0 0 10px rgba(0,212,255,.3);
}
@keyframes scan { 0%{top:0%;opacity:0} 5%{opacity:1} 95%{opacity:.5} 100%{top:100%;opacity:0} }

/* Corner brackets */
.corner { position: absolute; width: 30px; height: 30px; pointer-events: none; }
.corner-tl { top: 24px; left: 24px; border-top: 2px solid rgba(0,212,255,.4); border-left: 2px solid rgba(0,212,255,.4); }
.corner-tr { top: 24px; right: 24px; border-top: 2px solid rgba(0,212,255,.4); border-right: 2px solid rgba(0,212,255,.4); }
.corner-bl { bottom: 24px; left: 24px; border-bottom: 2px solid rgba(0,212,255,.4); border-left: 2px solid rgba(0,212,255,.4); }
.corner-br { bottom: 24px; right: 24px; border-bottom: 2px solid rgba(0,212,255,.4); border-right: 2px solid rgba(0,212,255,.4); }

/* Page layout */
.login-wrap {
    position: relative; z-index: 1;
    min-height: 100vh; display: grid;
    grid-template-columns: 1fr 460px;
}

/* LEFT HERO */
.l-panel { padding: 48px 52px; display: flex; flex-direction: column; }
.l-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 36px; }
.l-brand-ico {
    width: 42px; height: 42px; border-radius: 10px;
    background: rgba(0,212,255,.1); border: 1px solid rgba(0,212,255,.3);
    display: flex; align-items: center; justify-content: center; font-size: 1.25rem;
    box-shadow: 0 0 16px rgba(0,212,255,.2);
}
.l-brand-name { color: #fff; font-size: 1.1rem; font-weight: 900; letter-spacing: -.4px; }
.l-brand-name span { color: var(--neon); text-shadow: var(--neon-glow); }

.live-pill {
    display: inline-flex; align-items: center; gap: 7px;
    background: rgba(0,255,136,.08); border: 1px solid rgba(0,255,136,.25);
    border-radius: 99px; padding: 5px 14px; font-size: .73rem; font-weight: 700;
    color: var(--green); margin-bottom: 20px; width: fit-content;
    box-shadow: 0 0 12px rgba(0,255,136,.15);
    text-transform: uppercase; letter-spacing: .06em;
}
.live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--green);
            box-shadow: 0 0 8px rgba(0,255,136,.8); animation: blink 1.8s ease infinite; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }

.l-title { color: #fff; font-size: 2.5rem; font-weight: 900; line-height: 1.2; margin-bottom: 14px; letter-spacing: -.8px; }
.l-title .neon { color: var(--neon); text-shadow: var(--neon-glow); }
.l-sub { color: rgba(255,255,255,.45); font-size: .84rem; line-height: 1.75; margin-bottom: 32px; max-width: 420px; }

.feat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 32px; }
.feat-card {
    background: rgba(255,255,255,.03); border: 1px solid rgba(255,255,255,.07);
    border-radius: 12px; padding: 14px 16px;
    transition: border-color .2s, background .2s;
}
.feat-card:hover { border-color: rgba(0,212,255,.2); background: rgba(0,212,255,.04); }
.feat-row { display: flex; align-items: center; gap: 10px; margin-bottom: 5px; }
.feat-ico { width: 28px; height: 28px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: .9rem; flex-shrink: 0; }
.feat-name { color: #fff; font-size: .82rem; font-weight: 700; }
.feat-desc { color: rgba(255,255,255,.3); font-size: .72rem; padding-left: 38px; }

/* Urgent banner */
.urgent-banner {
    background: rgba(255,61,87,.08);
    border: 1px solid rgba(255,61,87,.25);
    border-radius: 14px; padding: 18px 20px; margin-bottom: 28px;
    box-shadow: 0 0 20px rgba(255,61,87,.1);
}
.urg-head { display: flex; align-items: center; gap: 9px; margin-bottom: 8px; }
.urg-pulse { width: 9px; height: 9px; border-radius: 50%; background: var(--red);
             box-shadow: 0 0 8px rgba(255,61,87,.8); animation: blink 1.4s ease infinite; flex-shrink: 0; }
.urg-title { color: #ff8a8a; font-size: .84rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; }
.urg-body { color: rgba(255,255,255,.45); font-size: .78rem; line-height: 1.65; margin-bottom: 14px; }
.urg-btn {
    background: linear-gradient(135deg, var(--red), #cc2040);
    border-radius: 10px; padding: 12px 18px;
    display: flex; align-items: center; justify-content: center; gap: 8px;
    cursor: pointer; border: none; width: 100%; transition: filter .15s;
    box-shadow: var(--red-glow);
}
.urg-btn:hover { filter: brightness(1.15); }
.urg-btn span { color: #fff; font-size: .84rem; font-weight: 800; letter-spacing: .02em; }

.l-stats { display: flex; gap: 32px; padding-top: 24px; border-top: 1px solid rgba(255,255,255,.06); margin-top: auto; }
.l-stat-n { color: var(--neon); font-size: 1.3rem; font-weight: 900; text-shadow: var(--neon-glow); }
.l-stat-l { color: rgba(255,255,255,.3); font-size: .7rem; margin-top: 2px; text-transform: uppercase; letter-spacing: .06em; }

/* RIGHT PANEL */
.r-panel {
    background: rgba(10,20,32,.85);
    border-left: 1px solid rgba(0,212,255,.12);
    backdrop-filter: blur(20px);
    display: flex; flex-direction: column;
    overflow-y: auto; max-height: 100vh;
    box-shadow: -20px 0 60px rgba(0,0,0,.5);
}
.r-inner { padding: 40px 36px 50px; display: flex; flex-direction: column; gap: 0; }

.r-title { font-size: 1.35rem; font-weight: 900; color: #fff; margin-bottom: 4px; letter-spacing: -.4px; }
.r-sub { font-size: .78rem; color: rgba(255,255,255,.4); margin-bottom: 24px; }

/* Error box */
.err-box { background: var(--danger-bg); border: 1px solid var(--danger-b); border-radius: 10px; padding: 10px 14px; margin-bottom: 16px; font-size: .82rem; color: var(--red); font-weight: 600; }

/* Social buttons */
.btn-google {
    width: 100%; height: 44px;
    background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.12);
    border-radius: 10px; display: flex; align-items: center; justify-content: center;
    gap: 11px; font-size: .875rem; font-weight: 700; color: #fff;
    cursor: pointer; margin-bottom: 10px; transition: all .15s; text-decoration: none;
}
.btn-google:hover { background: rgba(255,255,255,.09); border-color: rgba(255,255,255,.2); color: #fff; text-decoration: none; }
.btn-phone {
    width: 100%; height: 44px;
    background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1);
    border-radius: 10px; display: flex; align-items: center; justify-content: center;
    gap: 11px; font-size: .875rem; font-weight: 700; color: rgba(255,255,255,.8);
    cursor: pointer; margin-bottom: 20px; transition: all .15s;
}
.btn-phone:hover { background: rgba(255,255,255,.07); }

.or-row { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
.or-line { flex: 1; height: 1px; background: rgba(255,255,255,.08); }
.or-txt { font-size: .72rem; color: rgba(255,255,255,.3); font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }

/* Login form fields */
.login-field { margin-bottom: 16px; }
.login-label { display: block; font-size: .7rem; font-weight: 800; color: rgba(255,255,255,.4); margin-bottom: 7px; text-transform: uppercase; letter-spacing: .08em; }
.login-input {
    width: 100%; height: 44px; padding: 0 14px;
    background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.1);
    border-radius: 10px; color: #fff; font-size: .88rem; transition: all .15s;
}
.login-input:focus { outline: none; border-color: var(--neon); background: rgba(0,212,255,.06); box-shadow: 0 0 0 3px rgba(0,212,255,.12); }
.login-input::placeholder { color: rgba(255,255,255,.25); }

.forgot { text-align: right; margin-bottom: 16px; }
.forgot a { font-size: .74rem; color: var(--neon); font-weight: 600; }

.btn-login {
    width: 100%; height: 46px;
    background: linear-gradient(135deg, #0055aa, #0099ff);
    border-radius: 10px; border: none; color: #fff;
    font-size: .92rem; font-weight: 800; cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: 8px;
    margin-bottom: 14px; transition: filter .15s;
    box-shadow: 0 0 24px rgba(0,153,255,.3);
    letter-spacing: .02em;
}
.btn-login:hover { filter: brightness(1.1); }

.signup-row { text-align: center; font-size: .78rem; color: rgba(255,255,255,.35); margin-bottom: 22px; }
.signup-row a { color: var(--neon); font-weight: 700; }

/* Guest section */
.guest-section { border: 1px solid rgba(0,212,255,.15); border-radius: 14px; overflow: hidden; margin-bottom: 18px; }
.guest-head {
    background: rgba(0,212,255,.07);
    border-bottom: 1px solid rgba(0,212,255,.12);
    padding: 14px 18px; display: flex; align-items: center; gap: 12px;
}
.guest-head-ico { width: 32px; height: 32px; border-radius: 8px; background: rgba(255,61,87,.15); display: flex; align-items: center; justify-content: center; font-size: .9rem; }
.guest-head-title { color: #fff; font-size: .88rem; font-weight: 800; }
.guest-head-sub { color: rgba(255,255,255,.4); font-size: .72rem; margin-top: 1px; }
.guest-body { padding: 16px 18px; background: rgba(0,0,0,.2); }
.cat-label-sm { font-size: .67rem; color: rgba(255,255,255,.35); text-transform: uppercase; letter-spacing: .08em; font-weight: 700; margin-bottom: 10px; }
.cat-mini { display: grid; grid-template-columns: repeat(3,1fr); gap: 7px; margin-bottom: 14px; }
.cat-mini-btn {
    border: 1px solid rgba(255,255,255,.1); border-radius: 10px;
    padding: 10px 6px; display: flex; flex-direction: column; align-items: center;
    gap: 5px; cursor: pointer; background: rgba(255,255,255,.04);
    transition: all .15s; text-decoration: none;
}
.cat-mini-btn:hover { border-color: rgba(0,212,255,.4); background: rgba(0,212,255,.08); }
.cat-mini-ico { width: 28px; height: 28px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: .85rem; }
.cat-mini-name { font-size: .65rem; color: rgba(255,255,255,.6); text-align: center; line-height: 1.3; font-weight: 600; }
.btn-guest-report {
    width: 100%; height: 40px; background: linear-gradient(135deg,var(--red),#cc2040);
    border-radius: 10px; border: none; color: #fff; font-size: .84rem; font-weight: 800;
    display: flex; align-items: center; justify-content: center; gap: 7px;
    cursor: pointer; margin-bottom: 8px; box-shadow: 0 0 16px rgba(255,61,87,.25);
    text-decoration: none; transition: filter .15s;
}
.btn-guest-report:hover { filter: brightness(1.1); color: #fff; text-decoration: none; }
.btn-anon {
    width: 100%; height: 38px; border: 1px solid rgba(168,85,247,.3);
    border-radius: 10px; background: rgba(168,85,247,.07); color: var(--purple);
    font-size: .82rem; font-weight: 700; display: flex; align-items: center;
    justify-content: center; gap: 7px; cursor: pointer; margin-bottom: 12px;
    text-decoration: none; transition: filter .15s;
}
.btn-anon:hover { filter: brightness(1.1); color: var(--purple); text-decoration: none; }
.privacy-note {
    background: rgba(0,255,136,.05); border: 1px solid rgba(0,255,136,.12);
    border-radius: 8px; padding: 10px 13px; display: flex; gap: 9px; align-items: flex-start;
}
.privacy-text { font-size: .71rem; color: rgba(255,255,255,.4); line-height: 1.6; }
.privacy-text strong { color: var(--green); }

/* Trust & emergency */
.trust-mini { display: flex; justify-content: center; gap: 16px; margin-bottom: 14px; flex-wrap: wrap; }
.trust-mini-item { font-size: .68rem; color: rgba(255,255,255,.3); display: flex; align-items: center; gap: 4px; font-weight: 600; }
.emg-bar-login {
    background: rgba(255,61,87,.06); border: 1px solid rgba(255,61,87,.18);
    border-radius: 9px; padding: 10px 14px;
    display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;
    margin-bottom: 16px;
}
.emg-label-login { font-size: .74rem; color: rgba(255,255,255,.35); }
.emg-num-login { font-size: .82rem; font-weight: 800; color: var(--red); }

/* Demo box */
.demo-box-login {
    background: rgba(255,255,255,.03); border: 1px solid rgba(255,255,255,.07);
    border-radius: 10px; padding: 14px 16px;
}
.demo-title-login { font-size: .65rem; color: rgba(255,255,255,.25); text-transform: uppercase; letter-spacing: .08em; font-weight: 800; margin-bottom: 10px; }
.demo-row-login { display: flex; align-items: center; justify-content: space-between; padding: 4px 0; }
.demo-badge-login { font-size: .62rem; padding: 2px 8px; border-radius: 99px; font-weight: 800; }
.db-a { background: rgba(168,85,247,.15); color: var(--purple); border: 1px solid rgba(168,85,247,.25); }
.db-m { background: rgba(0,255,136,.1); color: var(--green); border: 1px solid rgba(0,255,136,.2); }
.db-r { background: rgba(0,212,255,.1); color: var(--neon); border: 1px solid rgba(0,212,255,.2); }
.demo-cred-login { font-size: .65rem; color: rgba(255,255,255,.3); font-family: monospace; }

/* Modal */
.modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.75); z-index: 1000; align-items: center; justify-content: center; backdrop-filter: blur(6px); }
.modal-overlay.open { display: flex; }
.modal-box { background: #0f1e2d; border: 1px solid rgba(0,212,255,.2); border-radius: 18px; padding: 30px; width: 100%; max-width: 390px; box-shadow: 0 0 60px rgba(0,0,0,.7), 0 0 30px rgba(0,212,255,.08); margin: 1rem; }
.modal-title { font-size: 1rem; font-weight: 800; color: #fff; text-align: center; margin-bottom: 5px; }
.modal-sub { font-size: .78rem; color: rgba(255,255,255,.4); text-align: center; margin-bottom: 20px; line-height: 1.6; }

@media(max-width: 900px) {
    .login-wrap { grid-template-columns: 1fr; }
    .l-panel { display: none; }
    .r-panel { max-height: none; background: var(--bg); border-left: none; }
    .login-bg::before { background-size: 35px 35px; }
}
</style>
</head>
<body>

<!-- Animated background -->
<div class="login-bg" aria-hidden="true">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="shield-watermark">🛡</div>
    <div class="scan-line"></div>
    <div class="particles" id="particles"></div>
    <div class="corner corner-tl"></div>
    <div class="corner corner-tr"></div>
    <div class="corner corner-bl"></div>
    <div class="corner corner-br"></div>
</div>

<div class="login-wrap">

<!-- ══ LEFT ══ -->
<div class="l-panel">
    <div class="l-brand">
        <div class="l-brand-ico">🛡</div>
        <span class="l-brand-name">Safe<span>Kyebando</span></span>
    </div>
    <div class="live-pill"><div class="live-dot"></div> System Active — 24/7</div>
    <div class="l-title">Community<br><span class="neon">Security Alert</span><br>System</div>
    <div class="l-sub">Kyebando Ward, Kampala · Mountains of the Moon University · Faculty of Science, Technology and Innovation · Online incident reporting, real-time alert broadcasting, and crime analytics.</div>

    <div class="feat-grid">
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(255,61,87,.12);">🚨</div><span class="feat-name">Real-time alerts</span></div><div class="feat-desc">Instant broadcast to all residents</div></div>
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(0,212,255,.1);">🗺</div><span class="feat-name">Incident map</span></div><div class="feat-desc">Live heatmap &amp; crime hotspots</div></div>
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(168,85,247,.1);">🕵</div><span class="feat-name">Anonymous tips</span></div><div class="feat-desc">Zero identity stored for tips</div></div>
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(0,255,136,.1);">✅</div><span class="feat-name">LC Verified</span></div><div class="feat-desc">Official moderation by LC &amp; Police</div></div>
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(255,184,0,.1);">📊</div><span class="feat-name">Analytics</span></div><div class="feat-desc">Crime trends &amp; monthly reports</div></div>
        <div class="feat-card"><div class="feat-row"><div class="feat-ico" style="background:rgba(255,61,87,.1);">📋</div><span class="feat-name">Audit trail</span></div><div class="feat-desc">Tamper-evident activity log</div></div>
    </div>

    <div class="urgent-banner">
        <div class="urg-head"><div class="urg-pulse"></div><span class="urg-title">⚡ Want to report urgently?</span></div>
        <div class="urg-body">No account needed. Fully anonymous. Submit directly as a guest — takes under 60 seconds. Tap below to start immediately.</div>
        <button class="urg-btn" onclick="window.location.href='<?= BASE_URL ?>/anonymous.php'" type="button" aria-label="Report anonymously">
            <span>🕵 Report Anonymously — No Login Needed</span>
        </button>
    </div>

    <div class="l-stats">
        <div><div class="l-stat-n">15K+</div><div class="l-stat-l">Residents</div></div>
        <div><div class="l-stat-n">24/7</div><div class="l-stat-l">Monitoring</div></div>
        <div><div class="l-stat-n">100%</div><div class="l-stat-l">Encrypted</div></div>
        <div><div class="l-stat-n">0ms</div><div class="l-stat-l">Alert delay</div></div>
    </div>
</div>

<!-- ══ RIGHT PANEL ══ -->
<div class="r-panel">
<div class="r-inner">
    <div class="r-title"><?= t('login_title') ?></div>
    <div class="r-sub">Resident · LC Official · Police · Admin</div>

    <!-- Language switcher on login page -->
    <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;padding:.5rem .75rem;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:8px;">
        <span style="font-size:.72rem;color:rgba(255,255,255,.35);font-weight:600;"><?= t('set_language') ?>:</span>
        <a href="?lang=en" style="font-size:.75rem;font-weight:800;padding:.2rem .5rem;border-radius:5px;text-decoration:none;<?= get_lang()==='en' ? 'background:rgba(0,212,255,.15);color:var(--neon);' : 'color:rgba(255,255,255,.35);' ?>">EN</a>
        <span style="color:rgba(255,255,255,.2);">|</span>
        <a href="?lang=lg" style="font-size:.75rem;font-weight:800;padding:.2rem .5rem;border-radius:5px;text-decoration:none;<?= get_lang()==='lg' ? 'background:rgba(0,212,255,.15);color:var(--neon);' : 'color:rgba(255,255,255,.35);' ?>">LG — Oluganda</a>
    </div>

    <?php if ($error): ?>
    <div class="err-box">⚠ <?= h($error) ?></div>
    <?php endif; ?>

    <!-- Google -->
    <button class="btn-google" type="button" onclick="document.getElementById('google-modal').classList.add('open')" aria-label="Sign in with Google">
        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.2l6.8-6.8C35.8 2.3 30.3 0 24 0 14.7 0 6.7 5.4 2.7 13.3l7.9 6.1C12.5 13.3 17.8 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 2.9-2.2 5.3-4.6 6.9l7.2 5.6C43.5 37 46.5 31.2 46.5 24.5z"/><path fill="#FBBC05" d="M10.6 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.2.8-4.6L2.4 13.3A23.9 23.9 0 0 0 0 24c0 3.8.9 7.4 2.5 10.6l8.1-6z"/><path fill="#34A853" d="M24 48c6.2 0 11.4-2 15.2-5.5l-7.2-5.6c-2 1.4-4.6 2.1-8 2.1-6.2 0-11.5-3.8-13.4-9.4l-8 6.1C6.6 42.5 14.7 48 24 48z"/></svg>
        Continue with Google
    </button>
    <button class="btn-phone" type="button" onclick="document.getElementById('phone-modal').classList.add('open')" aria-label="Continue with phone">
        📞 Continue with Phone Number
    </button>

    <div class="or-row"><div class="or-line"></div><span class="or-txt">or sign in with email</span><div class="or-line"></div></div>

    <form method="POST">
        <input type="hidden" name="action" value="login">
        <div class="login-field">
            <label class="login-label" for="email"><?= t('login_email') ?></label>
            <input type="email" id="email" name="email" class="login-input" placeholder="your@email.com" value="<?= h($_POST['email'] ?? '') ?>" required autofocus aria-required="true">
        </div>
        <div class="login-field">
            <label class="login-label" for="password"><?= t('login_pass') ?></label>
            <input type="password" id="password" name="password" class="login-input" placeholder="••••••••" required aria-required="true">
        </div>
        <div class="forgot"><a href="#">Forgot password?</a></div>
        <button type="submit" class="btn-login"><?= t('login_btn') ?> →</button>
    </form>

    <div class="signup-row"><?= t('login_register') ?> <a href="<?= BASE_URL ?>/register.php"><?= t('register') ?></a></div>

    <div style="height:1px;background:rgba(255,255,255,.07);margin-bottom:18px;"></div>

    <!-- Guest section -->
    <div class="guest-section" role="region" aria-labelledby="guest-lbl">
        <div class="guest-head">
            <div class="guest-head-ico">⚡</div>
            <div>
                <div class="guest-head-title" id="guest-lbl">Public Reporting — No Account Needed</div>
                <div class="guest-head-sub">Select a category to report as guest instantly</div>
            </div>
        </div>
        <div class="guest-body">
            <div class="cat-label-sm">Select incident type</div>
            <div class="cat-mini">
                <?php $cats=[['suspicious','👁','Suspicious','rgba(0,212,255,.1)'],['theft','💰','Theft','rgba(255,61,87,.1)'],['burglary','🏠','Burglary','rgba(168,85,247,.1)'],['fire','🔥','Fire/Smoke','rgba(255,107,53,.1)'],['assault','⚠','Assault','rgba(255,184,0,.1)'],['other','⚙','Other','rgba(136,135,128,.1)']];
                foreach($cats as [$k,$ic,$n,$bg]): ?>
                <a href="<?= BASE_URL ?>/anonymous.php?type=<?= $k ?>" class="cat-mini-btn" aria-label="Report <?= $n ?>">
                    <div class="cat-mini-ico" style="background:<?= $bg ?>;"><?= $ic ?></div>
                    <span class="cat-mini-name"><?= $n ?></span>
                </a>
                <?php endforeach; ?>
            </div>
            <a href="<?= BASE_URL ?>/anonymous.php" class="btn-guest-report">🚨 Submit Report as Guest</a>
            <a href="<?= BASE_URL ?>/anonymous.php?anon=1" class="btn-anon">🕵 Submit Fully Anonymous Tip</a>
            <div class="privacy-note">
                <span style="font-size:1rem;flex-shrink:0;">🔒</span>
                <span class="privacy-text">Your identity is <strong>never stored</strong> for guest or anonymous reports. No IP logging. Reports go directly to LC officials and police for review.</span>
            </div>
        </div>
    </div>

    <!-- Trust -->
    <div class="trust-mini" role="list">
        <div class="trust-mini-item" role="listitem">🔒 Encrypted</div>
        <div class="trust-mini-item" role="listitem">🛡 Verified</div>
        <div class="trust-mini-item" role="listitem">🕵 Anonymous</div>
        <div class="trust-mini-item" role="listitem">✅ Secure</div>
    </div>

    <!-- Emergency -->
    <div class="emg-bar-login" role="complementary" aria-label="Emergency contacts">
        <span class="emg-label-login">🆘 Emergency?</span>
        <span class="emg-num-login">Police: 999</span>
        <span class="emg-label-login">·</span>
        <span class="emg-num-login">Emergency: 112</span>
    </div>

    <!-- Demo -->
    <div class="demo-box-login">
        <div class="demo-title-login">Demo Accounts</div>
        <div class="demo-row-login"><span class="demo-badge-login db-a">Admin</span><span class="demo-cred-login">admin@safekyebando.ug / admin123</span></div>
        <div class="demo-row-login"><span class="demo-badge-login db-m">LC Official</span><span class="demo-cred-login">lc1@safekyebando.ug / mod123</span></div>
        <div class="demo-row-login"><span class="demo-badge-login db-r">Resident</span><span class="demo-cred-login">kalungi@email.com / pass123</span></div>
    </div>
</div>
</div>
</div>

<!-- Google Modal -->
<div class="modal-overlay" id="google-modal" role="dialog" aria-modal="true" onclick="if(event.target===this)this.classList.remove('open')">
<div class="modal-box">
    <div style="text-align:center;font-size:1.8rem;margin-bottom:12px;"><svg width="32" height="32" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.2l6.8-6.8C35.8 2.3 30.3 0 24 0 14.7 0 6.7 5.4 2.7 13.3l7.9 6.1C12.5 13.3 17.8 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 2.9-2.2 5.3-4.6 6.9l7.2 5.6C43.5 37 46.5 31.2 46.5 24.5z"/><path fill="#FBBC05" d="M10.6 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.2.8-4.6L2.4 13.3A23.9 23.9 0 0 0 0 24c0 3.8.9 7.4 2.5 10.6l8.1-6z"/><path fill="#34A853" d="M24 48c6.2 0 11.4-2 15.2-5.5l-7.2-5.6c-2 1.4-4.6 2.1-8 2.1-6.2 0-11.5-3.8-13.4-9.4l-8 6.1C6.6 42.5 14.7 48 24 48z"/></svg></div>
    <div class="modal-title">Sign in with Google</div>
    <div class="modal-sub">Enter your Google account details. A resident account is auto-created if you are new.</div>
    <form method="POST">
        <input type="hidden" name="action" value="google">
        <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="gname" class="form-control" placeholder="Your full name" required></div>
        <div class="form-group"><label class="form-label">Google Email</label><input type="email" name="gmail" class="form-control" placeholder="you@gmail.com" required></div>
        <button type="submit" class="btn-login" style="margin-bottom:.6rem;">Continue →</button>
        <button type="button" class="btn btn-ghost btn-full" onclick="document.getElementById('google-modal').classList.remove('open')">Cancel</button>
    </form>
</div>
</div>

<!-- Phone Modal -->
<?php $is_phone_open = isset($_SESSION['otp_modal_open']) || (isset($_POST['action']) && in_array($_POST['action'], ['send_otp', 'verify_otp'])); ?>
<div class="modal-overlay <?= $is_phone_open ? 'open' : '' ?>" id="phone-modal" role="dialog" aria-modal="true" onclick="if(event.target===this)this.classList.remove('open')">
<div class="modal-box">
    <div style="text-align:center;font-size:2rem;margin-bottom:12px;">📞</div>
    
    <?php if ($error && in_array($_POST['action'] ?? '', ['send_otp', 'verify_otp'])): ?>
        <div class="err-box" style="margin-bottom:1rem;">⚠ <?= h($error) ?></div>
    <?php endif; ?>

    <?php if (isset($_SESSION['login_otp'])): ?>
        <div class="modal-title">Enter Verification Code</div>
        <div class="modal-sub">We sent a 6-digit code to <?= h($_SESSION['login_phone']) ?> via SMS.</div>
        <form method="POST">
            <input type="hidden" name="action" value="verify_otp">
            <div class="form-group">
                <label class="form-label" style="text-align:center;display:block;">6-Digit OTP</label>
                <input type="text" name="otp" class="form-control" placeholder="123456" pattern="\d{6}" required autofocus autocomplete="one-time-code" style="text-align:center; font-size:1.5rem; letter-spacing:0.2em;">
            </div>
            <button type="submit" class="btn-login" style="margin-bottom:.6rem;">Verify & Login →</button>
            <a href="?cancel_otp=1" class="btn btn-ghost btn-full" style="text-align:center; display:block; text-decoration:none;">Cancel</a>
        </form>
    <?php else: ?>
        <div class="modal-title">Sign in with Phone</div>
        <div class="modal-sub">Enter your phone number to receive a verification code.</div>
        <form method="POST">
            <input type="hidden" name="action" value="send_otp">
            <div class="form-group">
                <label class="form-label">Phone Number</label>
                <div style="display:flex;gap:.5rem;">
                    <select class="form-control" style="width:100px;" aria-label="Country code"><option>🇺🇬 +256</option></select>
                    <input type="tel" name="phone" class="form-control" placeholder="700 000 000" aria-label="Phone number" required autofocus>
                </div>
            </div>
            <button type="submit" class="btn-login" style="margin-bottom:.6rem;">Send OTP Code →</button>
            <button type="button" class="btn btn-ghost btn-full" onclick="document.getElementById('phone-modal').classList.remove('open')">Close</button>
        </form>
    <?php endif; ?>
</div>
</div>

<script>
// Generate floating particles
const pc = document.getElementById('particles');
for (let i = 0; i < 35; i++) {
    const p = document.createElement('div');
    p.className = 'particle';
    p.style.cssText = `left:${Math.random()*100}%;bottom:${Math.random()*20}%;animation-delay:${Math.random()*6}s;animation-duration:${5+Math.random()*4}s;opacity:${Math.random()*.6}`;
    pc.appendChild(p);
}
</script>
<script src="<?= BASE_URL ?>/assets/app.js"></script>
</body>
</html>
