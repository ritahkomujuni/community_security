<?php
require_once __DIR__ . '/config.php';

function get_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = dirname(DB_PATH);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    init_schema($pdo);
    return $pdo;
}

function init_schema(PDO $db) {
    $db->exec("
    CREATE TABLE IF NOT EXISTS users (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        name       TEXT NOT NULL,
        email      TEXT UNIQUE NOT NULL,
        phone      TEXT,
        password   TEXT NOT NULL,
        role       TEXT NOT NULL DEFAULT 'resident',
        zone       TEXT DEFAULT 'General',
        status     TEXT NOT NULL DEFAULT 'active',
        avatar     TEXT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS incidents (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id     INTEGER,
        title       TEXT NOT NULL,
        type        TEXT NOT NULL,
        description TEXT NOT NULL,
        location    TEXT,
        latitude    REAL,
        longitude   REAL,
        photo       TEXT,
        status      TEXT NOT NULL DEFAULT 'pending',
        is_anonymous INTEGER NOT NULL DEFAULT 0,
        verified_by  INTEGER,
        verified_at  DATETIME,
        notes        TEXT,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id),
        FOREIGN KEY(verified_by) REFERENCES users(id)
    );
    CREATE TABLE IF NOT EXISTS alerts (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        incident_id INTEGER NOT NULL,
        message     TEXT NOT NULL,
        zone        TEXT DEFAULT 'All',
        severity    TEXT DEFAULT 'medium',
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(incident_id) REFERENCES incidents(id)
    );
    CREATE TABLE IF NOT EXISTS notifications (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL,
        alert_id   INTEGER,
        title      TEXT NOT NULL,
        message    TEXT NOT NULL,
        is_read    INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id),
        FOREIGN KEY(alert_id) REFERENCES alerts(id)
    );
    CREATE TABLE IF NOT EXISTS advisories (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        created_by INTEGER NOT NULL,
        title      TEXT NOT NULL,
        message    TEXT NOT NULL,
        type       TEXT DEFAULT 'general',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(created_by) REFERENCES users(id)
    );
    CREATE TABLE IF NOT EXISTS notification_log (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        incident_id INTEGER,
        alert_id    INTEGER,
        channel     TEXT NOT NULL,
        recipient   TEXT NOT NULL,
        message     TEXT NOT NULL,
        status      TEXT NOT NULL DEFAULT 'sent',
        error_msg   TEXT,
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS audit_log (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER,
        action     TEXT NOT NULL,
        entity     TEXT,
        entity_id  INTEGER,
        detail     TEXT,
        ip         TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS incident_comments (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        incident_id INTEGER NOT NULL,
        user_id     INTEGER NOT NULL,
        comment     TEXT NOT NULL,
        is_official INTEGER DEFAULT 0,
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(incident_id) REFERENCES incidents(id),
        FOREIGN KEY(user_id) REFERENCES users(id)
    );
    CREATE TABLE IF NOT EXISTS user_settings (
        user_id         INTEGER PRIMARY KEY,
        notify_email    INTEGER DEFAULT 1,
        notify_sms      INTEGER DEFAULT 0,
        notify_inapp    INTEGER DEFAULT 1,
        high_contrast   INTEGER DEFAULT 0,
        language        TEXT DEFAULT 'en',
        zone_alerts_only INTEGER DEFAULT 0,
        updated_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id)
    );
    CREATE TABLE IF NOT EXISTS anonymous_tips (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        type        TEXT NOT NULL,
        description TEXT NOT NULL,
        location    TEXT,
        latitude    REAL,
        longitude   REAL,
        status      TEXT DEFAULT 'pending',
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    ");
    seed_demo_data($db);

    // ── Migrations: add columns if missing ──
    try { $db->exec("ALTER TABLE users ADD COLUMN avatar TEXT DEFAULT NULL"); } catch(\Exception $e) {}
}

function seed_demo_data(PDO $db) {
    $count = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count > 0) return;

    // Seed admin
    $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
       ->execute(['System Admin','admin@safekyebando.ug','0700000001',password_hash('admin123',PASSWORD_DEFAULT),'admin','All Zones']);

    // Seed moderators
    $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
       ->execute(['LC1 Ssemakula','lc1@safekyebando.ug','0700000002',password_hash('mod123',PASSWORD_DEFAULT),'moderator','Zone A']);
    $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
       ->execute(['Officer Nakato','police@safekyebando.ug','0700000003',password_hash('mod123',PASSWORD_DEFAULT),'moderator','Zone B']);

    // Seed residents
    $residents = [
        ['Kalungi Augustine','kalungi@email.com','0757877667','Zone A'],
        ['Tumusiime Robert','robert@email.com','0790622520','Zone B'],
        ['Nakamya Sarah','sarah@email.com','0701234567','Zone A'],
        ['Mukasa John','john@email.com','0782345678','Zone C'],
    ];
    foreach ($residents as $r) {
        $db->prepare("INSERT INTO users (name,email,phone,password,role,zone) VALUES (?,?,?,?,?,?)")
           ->execute([$r[0],$r[1],$r[2],password_hash('pass123',PASSWORD_DEFAULT),'resident',$r[3]]);
    }

    // Seed sample incidents
    $incidents = [
        [4,'Phone Snatching','theft','A phone was snatched from a pedestrian near Kyebando Market entrance. Suspect fled towards Bwaise road.','Kyebando Market',0.3490,32.5830,'verified',0],
        [5,'Break-in Attempt','burglary','Heard glass breaking at the hardware shop on Lane 4. Suspected break-in attempt around 2am.','Lane 4, Zone B',0.3465,32.5815,'verified',0],
        [6,'Suspicious Men','suspicious','Three unknown men seen loitering near the school fence for over an hour, observing the compound.','Kyebando Primary School',0.3480,32.5840,'pending',0],
        [4,'Boda Boda Robbery','theft','Rider stopped at knife-point near the stage and robbed of cash and phone. Happened after dark.','Kyebando Stage',0.3455,32.5800,'verified',0],
        [5,'Shop Vandalism','vandalism','Front window of Nalubega Groceries shattered overnight. No clear motive, owner upset.','Zone A Shopping Strip',0.3500,32.5820,'resolved',0],
        [6,'Night Thugs','assault','Group of youths assaulted a man returning home late. Victim is at Mulago Hospital.','Kyebando Road',0.3470,32.5810,'verified',0],
    ];

    $stmt = $db->prepare("INSERT INTO incidents (user_id,title,type,description,location,latitude,longitude,status,is_anonymous,created_at) VALUES (?,?,?,?,?,?,?,?,?,datetime('now',?))");
    foreach ($incidents as $i => $inc) {
        $stmt->execute([$inc[0],$inc[1],$inc[2],$inc[3],$inc[4],$inc[5],$inc[6],$inc[7],$inc[8],'-' . ($i * 2 + 1) . ' days']);
    }

    // Create alerts for verified incidents
    $verified = $db->query("SELECT id,title,description,type FROM incidents WHERE status='verified'")->fetchAll();
    $alertStmt = $db->prepare("INSERT INTO alerts (incident_id,message,zone,severity) VALUES (?,?,?,?)");
    $types = ['theft'=>'high','burglary'=>'high','assault'=>'high','suspicious'=>'medium','vandalism'=>'low'];
    foreach ($verified as $v) {
        $alertStmt->execute([$v['id'], "SECURITY ALERT: {$v['title']} — {$v['description']}", 'All', $types[$v['type']] ?? 'medium']);
    }

    // Sample advisory
    $db->prepare("INSERT INTO advisories (created_by,title,message,type) VALUES (?,?,?,?)")
       ->execute([2,'Night Safety Advisory','Residents are advised to avoid walking alone after 9pm in Zone B following recent incidents. Travel in groups and report suspicious activity immediately.','warning']);
}
