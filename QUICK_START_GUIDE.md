# SafeKyebando SMS & Email Integration - Quick Start Guide

## What Was Created

I've integrated a complete SMS and Email notification system for SafeKyebando. Here's what's now available:

### 📁 New Files Created

1. **API Endpoints** (in `/api/` folder):
   - `send-sms.php` - Send SMS messages
   - `send-email.php` - Send emails
   - `send-alert.php` - Broadcast alerts to multiple residents
   - `test-channels.php` - Test SMS/Email configuration
   - `update-config.php` - Save API credentials
   - `delivery-logs.php` - View sent message history

2. **Documentation**:
   - `API_DOCUMENTATION.md` - Complete API reference
   - `QUICK_START_GUIDE.md` - This file!

### 🎯 Features

✅ **Multi-Channel Delivery**

- SMS via Africa's Talking API
- Email via SMTP or PHP mail()
- In-app notifications (always enabled)

✅ **User Preferences**

- Users can control which channels they receive notifications
- Zone-based alerts (only get alerts from their zone)

✅ **Admin Controls**

- Configure SMS and Email credentials
- Send messages to individuals, zones, or broadcast
- Test channels before going live
- View delivery logs and statistics

✅ **Security**

- Role-based access (admin/moderator only)
- Audit logging for all actions
- Sensitive data masking in logs

## 🚀 Getting Started (Step-by-Step)

### Step 1: Get API Credentials

#### For SMS (Africa's Talking):

1. Go to https://africastalking.com/
2. Sign up for a free account
3. Go to Dashboard → API Settings
4. Copy your **API Key**
5. Note your **Username** (usually your email)
6. Create a **Sender ID** (max 11 characters, e.g., "SafeKeb")

#### For Email (Optional - Choose One):

**Option A: Use Gmail (Easiest)**

1. Go to https://myaccount.google.com/
2. Enable 2-Factor Authentication
3. Create an "App Password" (App Passwords section)
4. SMTP Details:
   - Host: `smtp.gmail.com`
   - Port: `587`
   - Username: `your-email@gmail.com`
   - Password: (the App Password you created)

**Option B: Use Your Server's Mail**

- Just leave SMTP fields blank
- System will use PHP mail() function
- Requires mail service running on server

### Step 2: Configure via Admin Panel

1. Log in as Admin
2. Go to Admin → Notification Channels (or use API)
3. Fill in your credentials:

```
SMS Configuration:
✓ Enable SMS Notifications
  Username: sandbox (or your AT username)
  API Key: your_api_key_here
  Sender ID: SafeKeb

Email Configuration:
✓ Enable Email Notifications
  From Email: alerts@safekyebando.ug
  From Name: SafeKyebando Alerts
  SMTP Host: smtp.gmail.com (or leave blank)
  SMTP Port: 587
  SMTP Username: your-email@gmail.com
  SMTP Password: your-app-password
```

4. Click "Save Configuration"
5. Test each channel to verify it works

### Step 3: Use the APIs

## 📱 Send SMS Examples

### Send SMS to a Specific User

```bash
curl -X POST http://localhost/api/send-sms.php \
  -H "Content-Type: application/json" \
  -d '{
    "recipient_type": "user_id",
    "recipient": "5",
    "message": "Security alert: Suspicious activity reported near market",
    "severity": "high"
  }'
```

### Send SMS to All Users in a Zone

```bash
curl -X POST http://localhost/api/send-sms.php \
  -H "Content-Type: application/json" \
  -d '{
    "recipient_type": "zone",
    "recipient": "Zone A",
    "message": "Armed robbery reported",
    "severity": "high"
  }'
```

### Send SMS to a Phone Number

```bash
curl -X POST http://localhost/api/send-sms.php \
  -H "Content-Type: application/json" \
  -d '{
    "recipient_type": "phone",
    "recipient": "0700123456",
    "message": "Test message",
    "severity": "medium"
  }'
```

## 📧 Send Email Examples

### Send Email to Specific User

```bash
curl -X POST http://localhost/api/send-email.php \
  -H "Content-Type: application/json" \
  -d '{
    "recipient_type": "user_id",
    "recipient": "5",
    "subject": "Security Alert",
    "message": "A theft has been reported near your zone.",
    "severity": "high"
  }'
```

### Send Email to Zone

```bash
curl -X POST http://localhost/api/send-email.php \
  -H "Content-Type: application/json" \
  -d '{
    "recipient_type": "zone",
    "recipient": "Zone B",
    "subject": "Community Alert",
    "message": "Please be alert to suspicious activities.",
    "severity": "medium"
  }'
```

## 📢 Broadcast Alert (All Channels)

```bash
curl -X POST http://localhost/api/send-alert.php \
  -H "Content-Type: application/json" \
  -d '{
    "title": "URGENT: Armed Robbery",
    "message": "Armed robbery reported at Central Market. Police are responding. Stay indoors.",
    "severity": "high",
    "zone": "All"
  }'
```

Response shows how many residents received it via each channel:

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

## 🧪 Test Configuration

```bash
# Test SMS with a phone number
curl "http://localhost/api/test-channels.php?channel=sms&phone=0700123456"

# Test Email with an address
curl "http://localhost/api/test-channels.php?channel=email&email=test@example.com"

# Test both
curl "http://localhost/api/test-channels.php?channel=all&phone=0700123456&email=test@example.com"
```

## 📊 View Delivery Logs

```bash
# Get recent SMS messages
curl "http://localhost/api/delivery-logs.php?channel=sms&days=7"

# Get failed email deliveries
curl "http://localhost/api/delivery-logs.php?channel=email&status=failed&days=30"

# Get all logs for an incident
curl "http://localhost/api/delivery-logs.php?incident_id=123"

# Get paginated results
curl "http://localhost/api/delivery-logs.php?limit=50&offset=0"
```

## 🔧 JavaScript/AJAX Examples

### Send Alert from JavaScript

```javascript
async function sendAlert(title, message) {
  const response = await fetch("/api/send-alert.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      title: title,
      message: message,
      severity: "high",
      zone: "All",
    }),
  });

  const result = await response.json();
  if (result.ok) {
    console.log("Alert sent to:", result.summary);
  } else {
    console.error("Error:", result.error);
  }
}

// Use it
sendAlert("Armed Robbery", "Armed robbery at Central Market");
```

### Get Delivery Status

```javascript
async function getDeliveryStatus(incidentId) {
  const response = await fetch(
    `/api/delivery-logs.php?incident_id=${incidentId}`,
  );
  const result = await response.json();

  console.log(`Delivered to ${result.stats.sent} residents`);
  console.log("By channel:", result.stats.by_channel);

  // Show failures
  result.logs
    .filter((l) => l.status === "failed")
    .forEach((log) => {
      console.warn(
        `Failed to ${log.channel} ${log.recipient}: ${log.error_msg}`,
      );
    });
}
```

## 💡 Integration Tips

### When Someone Reports an Incident

```javascript
// 1. Create the incident
const incident = {
  title: "Armed Robbery",
  type: "theft",
  description: "Armed robbery at Central Market",
  location: "Central Market",
  latitude: 0.3476,
  longitude: 32.5825,
};

// 2. Send alert to residents
fetch("/api/send-alert.php", {
  method: "POST",
  headers: { "Content-Type": "application/json" },
  body: JSON.stringify({
    title: incident.title,
    message: incident.description,
    severity: "high",
    incident_id: incidentId, // Link to incident
  }),
});
```

### When Moderator Verifies Incident

```javascript
// Send follow-up message
fetch("/api/send-alert.php", {
  method: "POST",
  headers: { "Content-Type": "application/json" },
  body: JSON.stringify({
    title: "Alert Status Update",
    message: "The reported theft has been verified. Police are investigating.",
    severity: "medium",
    zone: "Zone A", // Only alert the specific zone
  }),
});
```

## 🔐 Security Notes

1. **Always use HTTPS** in production
2. **Store credentials securely** (they're saved in `data/notify.json`)
3. **Limit API access** to admins/moderators only
4. **Monitor delivery logs** for failed messages
5. **Test before going live** with test channels
6. **Set up rate limiting** to prevent abuse

## ⚠️ Troubleshooting

### SMS Not Sending

- [ ] Africa's Talking API key is correct
- [ ] Account has SMS credits (check dashboard)
- [ ] Phone number is in valid format
- [ ] Check `delivery-logs.php` for error messages
- [ ] Verify SMS is enabled in configuration

### Email Not Sending

- [ ] Check `delivery-logs.php` for error details
- [ ] If using SMTP: verify host, port, credentials
- [ ] If using PHP mail(): check server configuration
- [ ] Test with `/api/test-channels.php`
- [ ] Verify `from_email` is valid

### Configuration Not Saving

- [ ] Check if `data/` directory exists and is writable
- [ ] Verify file permissions: `chmod 755 data/`
- [ ] Check browser console for JS errors
- [ ] Try using API: `POST /api/update-config.php`

## 📞 Support Resources

- Africa's Talking Help: https://africastalking.com/faq
- Gmail App Passwords: https://support.google.com/accounts/answer/185833
- SMTP Settings: Check your email provider's documentation
- SafeKyebando Issues: Check `admin/audit.php` and `admin/delivery-log.php`

## 📚 Full Documentation

See `API_DOCUMENTATION.md` for:

- Complete API reference
- Database schema
- Error codes
- Advanced usage

---

**Next Steps:**

1. Set up API credentials (Africa's Talking + Email)
2. Configure via Admin Panel
3. Test channels
4. Integrate into incident workflow
5. Train moderators on sending messages
