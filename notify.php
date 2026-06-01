<?php
/**
 * SafeKyebando — Multi-Channel Notification Dispatcher
 * =====================================================
 * Channels:
 *   1. In-app  — stored in notifications table (always on)
 *   2. SMS     — Africa's Talking API (Uganda: +256 numbers)
 *   3. Email   — PHP mail() with proper headers (configurable SMTP)
 *
 * Usage:
 *   require_once 'notify.php';
 *   Notifier::dispatch($incident_id, $alert_id, $title, $message, $severity);
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/PHPMailer/src/Exception.php';
require_once __DIR__ . '/includes/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/includes/PHPMailer/src/SMTP.php';

class Notifier {

    /**
     * Main dispatcher — sends to all enabled channels for all active users
     */
    public static function dispatch(
        ?int   $incident_id,
        ?int   $alert_id,
        string $title,
        string $message,
        string $severity = 'medium',
        string $zone     = 'All'
    ): array {
        $db  = get_db();
        $cfg = notify_config();

        // Fetch all active users (optionally filter by zone)
        $sql = "SELECT id, name, email, phone, zone,
                       COALESCE(us.notify_inapp, 1) as notify_inapp,
                       COALESCE(us.notify_email, 1) as notify_email,
                       COALESCE(us.notify_sms,   0) as notify_sms,
                       COALESCE(us.zone_alerts_only, 0) as zone_only
                FROM users u
                LEFT JOIN user_settings us ON us.user_id = u.id
                WHERE u.status = 'active'";
        $users = $db->query($sql)->fetchAll();

        $results = ['inapp' => 0, 'sms' => 0, 'email' => 0, 'errors' => []];

        foreach ($users as $user) {
            // Zone filter: skip if user wants only their zone alerts and this is a different zone
            if ($user['zone_only'] && $zone !== 'All' && $user['zone'] !== $zone) continue;

            // 1. IN-APP notification
            if ($cfg['inapp_enabled'] && $user['notify_inapp']) {
                self::sendInApp($db, $user['id'], $alert_id, $title, $message);
                $results['inapp']++;
            }

            // 2. SMS notification
            if ($cfg['sms_enabled'] && $user['notify_sms'] && !empty($user['phone'])) {
                $sms_msg = self::formatSMS($title, $message, $severity);
                $status  = self::sendSMS($cfg, $user['phone'], $sms_msg);
                self::logDelivery($db, $incident_id, $alert_id, 'sms', $user['phone'], $sms_msg, $status['ok'] ? 'sent' : 'failed', $status['error'] ?? null);
                if ($status['ok']) $results['sms']++;
                else $results['errors'][] = "SMS to {$user['phone']}: " . ($status['error'] ?? 'Unknown error');
            }

            // 3. EMAIL notification
            if ($cfg['email_enabled'] && $user['notify_email'] && !empty($user['email'])) {
                $status = self::sendEmail($cfg, $user['email'], $user['name'], $title, $message, $severity);
                self::logDelivery($db, $incident_id, $alert_id, 'email', $user['email'], $message, $status['ok'] ? 'sent' : 'failed', $status['error'] ?? null);
                if ($status['ok']) $results['email']++;
                else $results['errors'][] = "Email to {$user['email']}: " . ($status['error'] ?? 'Unknown error');
            }
        }

        return $results;
    }

    /* ── CHANNEL 1: In-App ── */
    private static function sendInApp(PDO $db, int $user_id, ?int $alert_id, string $title, string $message): void {
        // Ensure alert_id is null if 0 or invalid (prevents FK violation)
        $alert_id = ($alert_id && $alert_id > 0) ? $alert_id : null;
        $db->prepare("INSERT INTO notifications (user_id, alert_id, title, message) VALUES (?,?,?,?)")
           ->execute([$user_id, $alert_id, $title, $message]);
    }

    /* ── CHANNEL 2: SMS via Twilio ── */
    private static function sendSMS(array $cfg, string $phone, string $message): array {
        // Normalise Ugandan number to international format
        $phone = self::normalisePhone($phone);
        if (!$phone) return ['ok' => false, 'error' => 'Invalid phone number'];

        $sid   = $cfg['twilio_sid'] ?? '';
        $token = $cfg['twilio_token'] ?? '';
        $from  = $cfg['twilio_from'] ?? '';

        if (!$sid || !$token) return ['ok' => false, 'error' => 'Twilio credentials missing'];

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
        
        $data = http_build_query([
            'To'   => $phone,
            'From' => $from,
            'Body' => $message
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_USERPWD, "{$sid}:{$token}");

        $response = curl_exec($ch);
        $err      = curl_error($ch);
        $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) return ['ok' => false, 'error' => "cURL: $err"];
        if ($code >= 400) {
            $json = json_decode($response, true);
            return ['ok' => false, 'error' => "Twilio error: " . ($json['message'] ?? $response)];
        }

        return ['ok' => true];
    }

    /* ── CHANNEL 3: Email via PHPMailer ── */
    private static function sendEmail(array $cfg, string $to_email, string $to_name, string $title, string $message, string $severity): array {
        $from    = $cfg['from_email'];
        $from_n  = $cfg['from_name'];
        $subject = "[SafeKyebando Alert] " . $title;

        $sev_color = match($severity) {
            'high'   => '#ff3d57',
            'medium' => '#ffb800',
            default  => '#00ff88',
        };

        $html = self::emailTemplate($title, $message, $severity, $sev_color, $from_n, $to_name);

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            if (!empty($cfg['smtp_host'])) {
                $mail->isSMTP();
                $mail->Host       = $cfg['smtp_host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $cfg['smtp_user'];
                $mail->Password   = $cfg['smtp_pass'];
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $cfg['smtp_port'];
            }
            
            $mail->setFrom($from, $from_n);
            $mail->addAddress($to_email, $to_name);
            $mail->addReplyTo($from, $from_n);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            
            if ($severity === 'high') {
                $mail->Priority = 1;
                $mail->AddCustomHeader("X-Priority", "1 (Highest)");
            }

            $mail->send();
            return ['ok' => true];
        } catch (\Exception $e) {
            return ['ok' => false, 'error' => "Mailer Error: {$mail->ErrorInfo}"];
        }
    }

    /* ── Helpers ── */

    private static function normalisePhone(string $phone): ?string {
        $p = preg_replace('/\D/', '', $phone);
        if (strlen($p) === 9)  return '+256' . $p;           // 700000000
        if (strlen($p) === 10 && str_starts_with($p, '0')) return '+256' . substr($p, 1); // 0700000000
        if (strlen($p) === 12 && str_starts_with($p, '256')) return '+' . $p;              // 256700000000
        if (strlen($p) === 13 && str_starts_with($p, '256')) return '+' . substr($p, 1);
        if (strlen($p) >= 10) return '+' . $p;
        return null;
    }

    private static function formatSMS(string $title, string $message, string $severity): string {
        $prefix = match(strtolower($severity)) {
            'high'   => '🚨 URGENT ALERT',
            'medium' => '⚠ SECURITY ALERT',
            default  => '📢 COMMUNITY ALERT',
        };
        $body = mb_strimwidth($message, 0, 130, '...');
        return "{$prefix} - {$title}\n{$body}\n\nSafeKyebando | Kyebando Ward | Emergency: 999";
    }

    private static function logDelivery(PDO $db, ?int $inc_id, ?int $alert_id, string $channel, string $recipient, string $msg, string $status, ?string $err): void {
        try {
            $inc_id = $inc_id ?: null;
            $alert_id = $alert_id ?: null;
            $db->prepare("INSERT INTO notification_log (incident_id,alert_id,channel,recipient,message,status,error_msg) VALUES (?,?,?,?,?,?,?)")
               ->execute([$inc_id, $alert_id, $channel, $recipient, mb_strimwidth($msg, 0, 200), $status, $err]);
        } catch (\Exception $e) {}
    }

    private static function emailTemplate(string $title, string $message, string $severity, string $color, string $from_name, string $to_name): string {
        $sev_label = strtoupper($severity) . ' SEVERITY';
        $ts = date('d M Y, H:i');
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title></head>
<body style="margin:0;padding:0;background:#060d14;font-family:'Segoe UI',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#060d14;padding:32px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#0f1e2d;border-radius:16px;overflow:hidden;border:1px solid #1e3448;">

  <!-- Header -->
  <tr><td style="background:linear-gradient(135deg,#0b1420,#152536);padding:28px 32px;border-bottom:2px solid {$color};">
    <table width="100%" cellpadding="0" cellspacing="0">
    <tr>
      <td><span style="font-size:24px;">🛡</span> <span style="color:#e8f1fa;font-size:18px;font-weight:800;vertical-align:middle;">SafeKyebando</span></td>
      <td align="right"><span style="background:{$color}22;color:{$color};padding:4px 12px;border-radius:99px;font-size:11px;font-weight:800;border:1px solid {$color}44;">{$sev_label}</span></td>
    </tr>
    </table>
  </td></tr>

  <!-- Alert title -->
  <tr><td style="padding:28px 32px 0;">
    <div style="font-size:20px;font-weight:900;color:#e8f1fa;margin-bottom:8px;">{$title}</div>
    <div style="font-size:12px;color:#3d6280;">Issued: {$ts} · Kyebando Ward, Kampala</div>
  </td></tr>

  <!-- Divider -->
  <tr><td style="padding:16px 32px;">
    <div style="height:1px;background:{$color};opacity:.3;"></div>
  </td></tr>

  <!-- Message -->
  <tr><td style="padding:0 32px 28px;">
    <div style="font-size:15px;color:#7fa8c9;line-height:1.8;">{$message}</div>
  </td></tr>

  <!-- Action buttons -->
  <tr><td style="padding:0 32px 28px;">
    <table cellpadding="0" cellspacing="0">
    <tr>
      <td style="padding-right:10px;"><a href="#" style="background:#ff3d57;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:800;font-size:13px;">📞 Call Police: 999</a></td>
      <td><a href="#" style="background:#0f1e2d;color:#00d4ff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700;font-size:13px;border:1px solid #1e3448;">View on Map</a></td>
    </tr>
    </table>
  </td></tr>

  <!-- Privacy note -->
  <tr><td style="padding:16px 32px;background:#060d14;border-top:1px solid #1e3448;">
    <div style="font-size:11px;color:#3d6280;line-height:1.7;">
      Hello {$to_name} — you received this because you are a registered SafeKyebando community member.
      This alert was issued by {$from_name} and verified by an LC official or police officer.
      To update your notification preferences, sign in to your account settings.
      <br><br>
      🔒 SafeKyebando · Kyebando Ward · Kampala · Emergency: 999 or 112
    </div>
  </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
HTML;
    }
}
