# SafeKyebando SMS & Email Integration API

Complete guide to integrating SMS and Email notifications with SafeKyebando.

## Overview

The notification system supports three delivery channels:

1. **In-app Notifications** — Stored in database (always enabled)
2. **SMS** — Via Africa's Talking API (Uganda numbers)
3. **Email** — Via PHP mail() or SMTP

## Quick Start

### 1. Get API Credentials

#### Africa's Talking (SMS)

1. Visit https://africastalking.com/
2. Sign up for a free account
3. Go to Dashboard → API Settings
4. Copy your `API Key` and set `Username`
5. Get a `Sender ID` (e.g., "SafeKeb")

#### Email (SMTP - Optional)

Use Gmail, Mailgun, SendGrid, or your own SMTP server:

- **Gmail**: `smtp.gmail.com:587` (requires "App Password")
- **Mailgun**: `smtp.mailgun.org:587`
- **SendGrid**: `smtp.sendgrid.net:587`
- **Custom**: Your mail server details

### 2. Configure Channels

**POST** `/api/update-config.php` (Admin only)

```json
{
  "sms_enabled": true,
  "at_username": "sandbox",
  "at_api_key": "YOUR_API_KEY_HERE",
  "at_sender_id": "SafeKeb",
  "at_sandbox": true,

  "email_enabled": true,
  "smtp_host": "smtp.gmail.com",
  "smtp_port": 587,
  "smtp_user": "your-email@gmail.com",
  "smtp_pass": "your-app-password",
  "from_email": "alerts@safekyebando.ug",
  "from_name": "SafeKyebando Alerts"
}
```

### 3. Test Configuration

**GET** `/api/test-channels.php?channel=all&phone=0700123456&email=test@example.com` (Admin only)

Tests SMS and Email with sample messages.

## API Endpoints

### 1. Send SMS to Individual User

**POST** `/api/send-sms.php` (Admin/Moderator)

```json
{
  "recipient_type": "user_id",
  "recipient": "5",
  "message": "Critical theft reported near Central Market",
  "severity": "high",
  "incident_id": 123
}
```

**Response:**

```json
{
  "ok": true,
  "sent": 1,
  "failed": 0,
  "recipients": [
    {
      "phone": "+256700123456",
      "name": "John Ssemakula",
      "status": "sent"
    }
  ]
}
```

### 2. Send SMS to Zone

**POST** `/api/send-sms.php` (Admin/Moderator)

```json
{
  "recipient_type": "zone",
  "recipient": "Zone A",
  "message": "URGENT: Armed robbery reported",
  "severity": "high"
}
```

### 3. Send SMS to Phone Number

**POST** `/api/send-sms.php` (Admin/Moderator)

```json
{
  "recipient_type": "phone",
  "recipient": "0700123456",
  "message": "Test message from SafeKyebando",
  "severity": "medium"
}
```

Phone format options:

- `700000000` (9 digits)
- `0700000000` (Uganda format)
- `+256700000000` (International)
- `256700000000` (Alternative)

### 4. Send Email to Individual User

**POST** `/api/send-email.php` (Admin/Moderator)

```json
{
  "recipient_type": "user_id",
  "recipient": "5",
  "subject": "Security Alert - Zone A",
  "message": "A burglary has been reported near your location. Please stay alert and report any suspicious activity.",
  "severity": "high",
  "incident_id": 123
}
```

### 5. Send Email to Zone

**POST** `/api/send-email.php` (Admin/Moderator)

```json
{
  "recipient_type": "zone",
  "recipient": "Zone B",
  "subject": "Community Security Alert",
  "message": "Armed robbery reported in Zone B. Police are responding. Residents are advised to stay indoors.",
  "severity": "high"
}
```

### 6. Send Email to Address

**POST** `/api/send-email.php` (Admin/Moderator)

```json
{
  "recipient_type": "email",
  "recipient": "officer@police.ug",
  "subject": "Incident Report",
  "message": "New incident reported...",
  "severity": "high"
}
```

### 7. Broadcast Alert to All/Zone

**POST** `/api/send-alert.php` (Admin/Moderator)

Sends via all enabled channels (In-app + SMS + Email)

```json
{
  "title": "URGENT: Armed Robbery",
  "message": "Armed robbery reported at Central Market. Police are responding. Stay indoors.",
  "severity": "high",
  "zone": "All",
  "incident_id": 123
}
```

**Response:**

```json
{
  "ok": true,
  "alert_id": 42,
  "summary": {
    "inapp": 156,
    "sms": 45,
    "email": 89
  }
}
```

### 8. Get Delivery Logs

**GET** `/api/delivery-logs.php?incident_id=123&channel=sms&status=sent&days=7&limit=50` (Admin/Moderator)

```json
{
  "ok": true,
  "logs": [
    {
      "id": 1,
      "incident_id": 123,
      "channel": "sms",
      "recipient": "0700****456",
      "message": "🚨 URGENT - Armed robbery at Central Market",
      "status": "sent",
      "error_msg": null,
      "created_at": "2024-05-12 14:23:45",
      "time_ago": "2h ago"
    }
  ],
  "pagination": {
    "total": 156,
    "limit": 50,
    "offset": 0,
    "pages": 4,
    "current_page": 1
  },
  "stats": {
    "total": 156,
    "sent": 145,
    "failed": 11,
    "by_channel": {
      "sms": { "sent": 45, "failed": 2 },
      "email": { "sent": 89, "failed": 8 },
      "inapp": { "sent": 11, "failed": 1 }
    }
  }
}
```

## JavaScript Client Example

### Send SMS from JavaScript

```javascript
async function sendSMS(userId, message) {
  const response = await fetch("/api/send-sms.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      recipient_type: "user_id",
      recipient: userId,
      message: message,
      severity: "high",
    }),
  });

  return await response.json();
}

// Usage
sendSMS(5, "Test message").then((result) => {
  if (result.ok) {
    console.log(`Sent to ${result.sent} recipient(s)`);
  } else {
    console.error(result.errors);
  }
});
```

### Send Broadcast Alert

```javascript
async function broadcastAlert(title, message, zone = "All") {
  const response = await fetch("/api/send-alert.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      title: title,
      message: message,
      severity: "high",
      zone: zone,
    }),
  });

  return await response.json();
}

// Usage
broadcastAlert(
  "URGENT: Armed Robbery",
  "Armed robbery reported at Central Market. Police are responding.",
  "All",
).then((result) => {
  console.log(`Alert ${result.alert_id} sent to:`, result.summary);
});
```

### Test Channels

```javascript
async function testChannels() {
  const response = await fetch(
    "/api/test-channels.php?channel=all&phone=0700123456&email=test@example.com",
  );
  return await response.json();
}

testChannels().then((result) => {
  console.log("SMS Status:", result.channels.sms);
  console.log("Email Status:", result.channels.email);
});
```

## Error Handling

All endpoints return JSON responses:

**Success (200):**

```json
{ "ok": true, ... }
```

**Partial Success (206):**

```json
{
  "ok": true,
  "sent": 3,
  "failed": 2,
  "errors": ["SMS to +256700000001: Network error"]
}
```

**Client Error (400):**

```json
{ "ok": false, "error": "Invalid phone number format" }
```

**Unauthorized (403):**

```json
{ "ok": false, "error": "Only admins can access this" }
```

**Service Error (503):**

```json
{ "ok": false, "error": "SMS service not configured" }
```

## User Preferences

Users can control which channels they receive notifications on:

**Update User Preferences:**

```sql
UPDATE user_settings
SET notify_email = 1, notify_sms = 1, notify_inapp = 1, zone_alerts_only = 1
WHERE user_id = 5;
```

**Fields:**

- `notify_email` (0/1) — Receive email alerts
- `notify_sms` (0/1) — Receive SMS alerts (default: 0)
- `notify_inapp` (0/1) — Receive in-app notifications (default: 1)
- `zone_alerts_only` (0/1) — Only alerts for user's zone (default: 0)

## Troubleshooting

### SMS Not Sending

1. Check API key is correct: `GET /api/test-channels.php?channel=sms&phone=0700000000`
2. Verify account has SMS credits (Africa's Talking)
3. Check phone numbers are in international format: `+256...`
4. Review delivery logs: `GET /api/delivery-logs.php?channel=sms&status=failed`

### Email Not Sending

1. Test with PHP mail(): `GET /api/test-channels.php?channel=email&email=test@example.com`
2. If using SMTP, verify credentials
3. Check server firewall allows SMTP port (587/465/25)
4. Review delivery logs: `GET /api/delivery-logs.php?channel=email&status=failed`

### Database Errors

- Ensure `notification_log` and `user_settings` tables exist
- Run: `php -r "require 'db.php'; get_db();"`

## Security Best Practices

1. **Protect API credentials** — Store in `data/notify.json` with restricted permissions
2. **Require authentication** — All endpoints check `auth_check()` and role permissions
3. **Audit logging** — All actions logged to `audit_log` table
4. **Rate limiting** — Implement in production to prevent abuse
5. **HTTPS only** — Always use HTTPS in production
6. **Mask sensitive data** — Delivery logs mask partial phone/email

## Database Schema

### notification_log

```sql
CREATE TABLE notification_log (
  id INTEGER PRIMARY KEY,
  incident_id INTEGER,
  alert_id INTEGER,
  channel TEXT (sms|email|inapp),
  recipient TEXT,
  message TEXT,
  status TEXT (sent|failed),
  error_msg TEXT,
  created_at DATETIME
);
```

### user_settings

```sql
CREATE TABLE user_settings (
  user_id INTEGER PRIMARY KEY,
  notify_email INTEGER DEFAULT 1,
  notify_sms INTEGER DEFAULT 0,
  notify_inapp INTEGER DEFAULT 1,
  zone_alerts_only INTEGER DEFAULT 0,
  updated_at DATETIME
);
```

## Configuration File

Location: `data/notify.json`

```json
{
  "sms_enabled": true,
  "at_username": "sandbox",
  "at_api_key": "YOUR_KEY",
  "at_sender_id": "SafeKeb",
  "at_sandbox": false,
  "email_enabled": true,
  "smtp_host": "smtp.gmail.com",
  "smtp_port": 587,
  "smtp_user": "email@gmail.com",
  "smtp_pass": "password",
  "from_email": "alerts@safekyebando.ug",
  "from_name": "SafeKyebando Alerts",
  "inapp_enabled": true
}
```

## Support

For issues or questions:

- Check `/admin/delivery-log.php` for message history
- Review `audit_log` for action history
- Test endpoints with sample data first
