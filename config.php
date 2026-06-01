<?php
// ═══════════════════════════════════════════════════════
//  SafeKyebando — Core Configuration & Helpers
// ═══════════════════════════════════════════════════════

define('APP_NAME',    'SafeKyebando');
define('APP_VERSION', '1.0.0');
define('DB_PATH',     __DIR__ . '/data/database.sqlite');
define('UPLOAD_PATH', __DIR__ . '/uploads/');
define('UPLOAD_URL',  'uploads/');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB
define('WARD_NAME',   'Kyebando Ward');
define('WARD_LAT',    0.3476);
define('WARD_LNG',    32.5825);
define('BASE_URL',    '/community-security');

// Incident type labels
define('INCIDENT_TYPES', [
    'theft'      => 'Theft / Robbery',
    'burglary'   => 'Burglary / Break-in',
    'assault'    => 'Assault / Violence',
    'suspicious' => 'Suspicious Activity',
    'vandalism'  => 'Vandalism / Property Damage',
    'fraud'      => 'Fraud / Scam',
    'fire'       => 'Fire / Emergency',
    'other'      => 'Other Security Concern',
]);

session_start();
require_once __DIR__ . '/lang.php';

// ── Language switcher ─────────────────────────────────
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'lg'])) {
    $_SESSION['lang'] = $_GET['lang'];
    // Redirect back without the lang param
    $url = strtok($_SERVER['REQUEST_URI'], '?');
    $params = $_GET;
    unset($params['lang']);
    header('Location: ' . $url . (!empty($params) ? '?' . http_build_query($params) : ''));
    exit;
}

// ── URL helpers ──────────────────────────────────────────
function url(string $path = ''): string { return BASE_URL . $path; }
function redirect(string $path): void   { header('Location: ' . BASE_URL . $path); exit; }
function h(string $s): string           { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// ── Time helper ───────────────────────────────────────────
function ago(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)    return 'just now';
    if ($diff < 3600)  return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    return floor($diff / 86400) . 'd ago';
}

// ── Session helpers ──────────────────────────────────────
function flash(string $msg, string $type = 'info'): void {
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}
function get_flash(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ── Auth helpers ─────────────────────────────────────────
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function is_logged_in(): bool   { return !empty($_SESSION['user']); }
function is_admin(): bool       { return ($_SESSION['user']['role'] ?? '') === 'admin'; }
function is_moderator(): bool   { return in_array($_SESSION['user']['role'] ?? '', ['admin', 'moderator']); }

function auth_check(?string $role = null): void {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/index.php'); exit;
    }
    if ($role && current_user()['role'] !== $role && !is_admin()) {
        redirect('/dashboard.php');
    }
}

// ── Audit logger ─────────────────────────────────────────
function audit(string $action, ?string $entity = null, ?int $entity_id = null, ?string $detail = null): void {
    try {
        $db = get_db();
        $u  = current_user();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $db->prepare("INSERT INTO audit_log (user_id,action,entity,entity_id,detail,ip) VALUES (?,?,?,?,?,?)")
           ->execute([$u['id'] ?? null, $action, $entity, $entity_id, $detail, $ip]);
    } catch (Exception $e) { /* never crash on audit failure */ }
}

// ── Notification channel configuration ───────────────────
// Admin saves settings via admin/channels.php → data/notify.json
function notify_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $defaults = [
        // Twilio SMS
        'twilio_sid'    => '',
        'twilio_token'  => '',
        'twilio_from'   => '',
        'sms_enabled'   => false,
        // Email / SMTP
        'email_enabled' => false,
        'smtp_host'     => 'smtp.gmail.com',
        'smtp_port'     => 587,
        'smtp_user'     => '',
        'smtp_pass'     => '',
        'from_email'    => 'alerts@safekyebando.ug',
        'from_name'     => 'SafeKyebando Alerts',
        // In-app always on
        'inapp_enabled' => true,
    ];
    $path = __DIR__ . '/data/notify.json';
    if (file_exists($path)) {
        $saved = json_decode(file_get_contents($path), true);
        if (is_array($saved)) {
            $cfg = array_merge($defaults, $saved);
            return $cfg;
        }
    }
    $cfg = $defaults;
    return $cfg;
}
