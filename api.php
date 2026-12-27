<?php
declare(strict_types=1);

/**
 * Family Fund App — Backend API (Hostinger Pro · PHP 7.4+/8.x + SQLite)
 * Stores shared family contributions and Krishna's admin expenditure log in data/familyfund.sqlite.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
    (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
);

session_name('FAMILYFUND_SESS');
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 7, // 7 days
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

const DEFAULT_MEMBERS = [
    'Padma',
    'Komali',
    'Krishna',
    'Srinivas',
    'Bharani',
    'Harani',
    'Ramya',
    'Raghu',
    'Sarigama',
];

const ALLOWED_CATEGORIES = [
    'Old Age Home Fee',
    'Medicines',
    'Doctor / Medical',
    'Food & Personal Care',
    'Attendant / Nursing',
    'Other',
];

function respond(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function isValidMonth(string $month): bool {
    return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month);
}

function isValidDate(string $date): bool {
    return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $date);
}

function todayIndia(): string {
    $tz = new DateTimeZone('Asia/Kolkata');
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d');
}

function currentMonthIndia(): string {
    $tz = new DateTimeZone('Asia/Kolkata');
    return (new DateTimeImmutable('now', $tz))->format('Y-m');
}

function nowIso(): string {
    return gmdate('Y-m-d\TH:i:s\Z');
}

function getDb(): PDO {
    $dataDir = __DIR__ . '/data';
    if (!is_dir($dataDir)) {
        if (!@mkdir($dataDir, 0755, true) && !is_dir($dataDir)) {
            respond(['ok' => false, 'error' => 'Cannot create data directory. Check folder permissions.'], 500);
        }
    }

    $dbPath = $dataDir . '/familyfund.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    initSchema($pdo);
    return $pdo;
}

function initSchema(PDO $pdo): void {
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS members (
            name TEXT PRIMARY KEY,
            sort_order INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS payments (
            month TEXT NOT NULL,
            member_name TEXT NOT NULL,
            amount INTEGER NOT NULL,
            paid_date TEXT NOT NULL,
            ref TEXT NOT NULL DEFAULT "",
            updated_at TEXT NOT NULL,
            PRIMARY KEY (month, member_name)
        );
        CREATE TABLE IF NOT EXISTS expenses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            month TEXT NOT NULL,
            title TEXT NOT NULL,
            category TEXT NOT NULL,
            amount INTEGER NOT NULL,
            expense_date TEXT NOT NULL,
            notes TEXT NOT NULL DEFAULT "",
            recorded_by TEXT NOT NULL,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_payments_month ON payments(month);
        CREATE INDEX IF NOT EXISTS idx_expenses_month ON expenses(month);
    ');

    $defaultSettings = [
        'phone' => '9440653533',
        'upi_id' => 'malkrigama-3@oksbi',
        'payee_name' => 'Family Fund',
        'monthly_amount' => '2500',
        'admin_name' => 'Krishna',
        'admin_pin_hash' => password_hash('1234', PASSWORD_DEFAULT),
    ];

    $insertSetting = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)');
    foreach ($defaultSettings as $k => $v) {
        $insertSetting->execute([':k' => $k, ':v' => $v]);
    }

    $memberCount = (int)$pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();
    if ($memberCount === 0) {
        $insertMember = $pdo->prepare('INSERT OR IGNORE INTO members (name, sort_order) VALUES (:name, :ord)');
        foreach (DEFAULT_MEMBERS as $idx => $name) {
            $insertMember->execute([':name' => $name, ':ord' => $idx + 1]);
        }
    }
}

function loadSettings(PDO $pdo): array {
    $rows = $pdo->query('SELECT key, value FROM settings')->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[$row['key']] = $row['value'];
    }
    return [
        'phone' => $map['phone'] ?? '9440653533',
        'upiId' => $map['upi_id'] ?? 'malkrigama-3@oksbi',
        'payeeName' => $map['payee_name'] ?? 'Family Fund',
        'monthlyAmount' => (int)($map['monthly_amount'] ?? 2500),
        'adminName' => $map['admin_name'] ?? 'Krishna',
    ];
}

function getPinHash(PDO $pdo): string {
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE key = "admin_pin_hash"');
    $stmt->execute();
    $hash = $stmt->fetchColumn();
    return is_string($hash) ? $hash : '';
}

function isAdmin(): bool {
    return !empty($_SESSION['is_admin']);
}

function requireAdmin(): void {
    if (!isAdmin()) {
        respond(['ok' => false, 'error' => 'Admin access required (Krishna). Please unlock with Admin PIN.'], 403);
    }
}

function buildState(PDO $pdo, string $month): array {
    $settings = loadSettings($pdo);

    $members = $pdo->query('SELECT name FROM members ORDER BY sort_order ASC, name ASC')->fetchAll(PDO::FETCH_COLUMN);

    $payStmt = $pdo->prepare('SELECT member_name, amount, paid_date, ref, updated_at FROM payments WHERE month = :m');
    $payStmt->execute([':m' => $month]);
    $payments = [];
    foreach ($payStmt->fetchAll() as $row) {
        $payments[$row['member_name']] = [
            'paid' => true,
            'amount' => (int)$row['amount'],
            'date' => $row['paid_date'],
            'ref' => $row['ref'],
            'updatedAt' => $row['updated_at'],
        ];
    }

    $expStmt = $pdo->prepare('SELECT id, title, category, amount, expense_date, notes, recorded_by, created_at FROM expenses WHERE month = :m ORDER BY expense_date DESC, id DESC');
    $expStmt->execute([':m' => $month]);
    $expenses = [];
    foreach ($expStmt->fetchAll() as $row) {
        $expenses[] = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'category' => $row['category'],
            'amount' => (int)$row['amount'],
            'date' => $row['expense_date'],
            'notes' => $row['notes'],
            'recordedBy' => $row['recorded_by'],
            'createdAt' => $row['created_at'],
        ];
    }

    $allCollected = (int)$pdo->query('SELECT COALESCE(SUM(amount), 0) FROM payments')->fetchColumn();
    $allSpent = (int)$pdo->query('SELECT COALESCE(SUM(amount), 0) FROM expenses')->fetchColumn();

    return [
        'ok' => true,
        'month' => $month,
        'today' => todayIndia(),
        'isAdmin' => isAdmin(),
        'settings' => $settings,
        'members' => $members,
        'payments' => (object)$payments,
        'expenses' => $expenses,
        'overall' => [
            'collected' => $allCollected,
            'spent' => $allSpent,
            'balance' => $allCollected - $allSpent,
        ],
    ];
}

try {
    $action = isset($_GET['action']) ? (string)$_GET['action'] : 'state';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'health') {
        $pdo = getDb();
        $pdo->query('SELECT 1')->fetchColumn();
        respond([
            'ok' => true,
            'php' => PHP_VERSION,
            'sqlite' => true,
            'today' => todayIndia(),
        ]);
    }

    $pdo = getDb();

    if ($action === 'state' && $method === 'GET') {
        $month = isset($_GET['month']) ? trim((string)$_GET['month']) : currentMonthIndia();
        if (!isValidMonth($month)) {
            $month = currentMonthIndia();
        }
        respond(buildState($pdo, $month));
    }

    if ($method !== 'POST') {
        respond(['ok' => false, 'error' => 'Method not allowed'], 405);
    }

    $body = getJsonBody();

    switch ($action) {
        case 'record_payment': {
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            $member = trim((string)($body['member'] ?? ''));
            $ref = mb_substr(trim((string)($body['ref'] ?? '')), 0, 80);

            if (!isValidMonth($month)) {
                respond(['ok' => false, 'error' => 'Invalid month format.'], 400);
            }

            $chk = $pdo->prepare('SELECT 1 FROM members WHERE name = :n');
            $chk->execute([':n' => $member]);
            if (!$chk->fetchColumn()) {
                respond(['ok' => false, 'error' => 'Unknown family member.'], 400);
            }

            $settings = loadSettings($pdo);
            $amount = isset($body['amount']) && (int)$body['amount'] >= 100 && isAdmin()
                ? (int)$body['amount']
                : $settings['monthlyAmount'];

            $stmt = $pdo->prepare('
                INSERT INTO payments (month, member_name, amount, paid_date, ref, updated_at)
                VALUES (:m, :n, :a, :d, :r, :u)
                ON CONFLICT(month, member_name) DO UPDATE SET
                    amount = excluded.amount,
                    paid_date = excluded.paid_date,
                    ref = excluded.ref,
                    updated_at = excluded.updated_at
            ');
            $stmt->execute([
                ':m' => $month,
                ':n' => $member,
                ':a' => $amount,
                ':d' => todayIndia(),
                ':r' => $ref,
                ':u' => nowIso(),
            ]);

            respond(buildState($pdo, $month));
        }

        case 'admin_login': {
            $now = time();
            $lockedUntil = (int)($_SESSION['pin_locked_until'] ?? 0);
            if ($lockedUntil > $now) {
                $wait = $lockedUntil - $now;
                respond(['ok' => false, 'error' => "Too many attempts. Try again in {$wait}s."], 429);
            }

            $pin = trim((string)($body['pin'] ?? ''));
            $hash = getPinHash($pdo);
            if ($pin !== '' && $hash !== '' && password_verify($pin, $hash)) {
                session_regenerate_id(true);
                $_SESSION['is_admin'] = true;
                $_SESSION['pin_fails'] = 0;
                $_SESSION['pin_locked_until'] = 0;
                $month = trim((string)($body['month'] ?? currentMonthIndia()));
                if (!isValidMonth($month)) $month = currentMonthIndia();
                respond(buildState($pdo, $month));
            }

            $fails = (int)($_SESSION['pin_fails'] ?? 0) + 1;
            $_SESSION['pin_fails'] = $fails;
            if ($fails >= 5) {
                $_SESSION['pin_locked_until'] = $now + 60;
                $_SESSION['pin_fails'] = 0;
                respond(['ok' => false, 'error' => 'Too many incorrect PIN attempts. Locked for 60 seconds.'], 429);
            }
            respond(['ok' => false, 'error' => 'Incorrect Admin PIN.'], 401);
        }

        case 'admin_logout': {
            $_SESSION['is_admin'] = false;
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            if (!isValidMonth($month)) $month = currentMonthIndia();
            respond(buildState($pdo, $month));
        }

        case 'undo_payment': {
            requireAdmin();
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            $member = trim((string)($body['member'] ?? ''));
            if (!isValidMonth($month) || $member === '') {
                respond(['ok' => false, 'error' => 'Invalid month or member.'], 400);
            }
            $stmt = $pdo->prepare('DELETE FROM payments WHERE month = :m AND member_name = :n');
            $stmt->execute([':m' => $month, ':n' => $member]);
            respond(buildState($pdo, $month));
        }

        case 'save_expense': {
            requireAdmin();
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            $id = isset($body['id']) && $body['id'] !== '' ? (int)$body['id'] : 0;
            $title = mb_substr(trim((string)($body['title'] ?? '')), 0, 140);
            $category = trim((string)($body['category'] ?? 'Other'));
            $amount = (int)($body['amount'] ?? 0);
            $date = trim((string)($body['date'] ?? todayIndia()));
            $notes = mb_substr(trim((string)($body['notes'] ?? '')), 0, 400);

            if (!isValidMonth($month)) {
                respond(['ok' => false, 'error' => 'Invalid month.'], 400);
            }
            if ($title === '' || $amount <= 0 || $amount > 10000000) {
                respond(['ok' => false, 'error' => 'Enter a valid description and amount.'], 400);
            }
            if (!isValidDate($date)) {
                $date = todayIndia();
            }
            if (!in_array($category, ALLOWED_CATEGORIES, true)) {
                $category = 'Other';
            }

            $settings = loadSettings($pdo);

            if ($id > 0) {
                $stmt = $pdo->prepare('
                    UPDATE expenses
                    SET title = :t, category = :c, amount = :a, expense_date = :d, notes = :n
                    WHERE id = :id AND month = :m
                ');
                $stmt->execute([
                    ':t' => $title,
                    ':c' => $category,
                    ':a' => $amount,
                    ':d' => $date,
                    ':n' => $notes,
                    ':id' => $id,
                    ':m' => $month,
                ]);
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO expenses (month, title, category, amount, expense_date, notes, recorded_by, created_at)
                    VALUES (:m, :t, :c, :a, :d, :n, :by, :ts)
                ');
                $stmt->execute([
                    ':m' => $month,
                    ':t' => $title,
                    ':c' => $category,
                    ':a' => $amount,
                    ':d' => $date,
                    ':n' => $notes,
                    ':by' => $settings['adminName'],
                    ':ts' => nowIso(),
                ]);
            }

            respond(buildState($pdo, $month));
        }

        case 'delete_expense': {
            requireAdmin();
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            $id = (int)($body['id'] ?? 0);
            if (!isValidMonth($month) || $id <= 0) {
                respond(['ok' => false, 'error' => 'Invalid expense ID.'], 400);
            }
            $stmt = $pdo->prepare('DELETE FROM expenses WHERE id = :id AND month = :m');
            $stmt->execute([':id' => $id, ':m' => $month]);
            respond(buildState($pdo, $month));
        }

        case 'save_settings': {
            requireAdmin();
            $month = trim((string)($body['month'] ?? currentMonthIndia()));
            if (!isValidMonth($month)) $month = currentMonthIndia();

            $phone = preg_replace('/[^0-9+]/', '', trim((string)($body['phone'] ?? '')));
            $upiId = mb_substr(trim((string)($body['upiId'] ?? '')), 0, 100);
            $payeeName = mb_substr(trim((string)($body['payeeName'] ?? 'Family Fund')), 0, 60);
            $monthlyAmount = (int)($body['monthlyAmount'] ?? 2500);
            $newPin = trim((string)($body['newPin'] ?? ''));

            if ($phone === '' || strlen($phone) < 10) {
                respond(['ok' => false, 'error' => 'Enter a valid 10-digit GPay phone number.'], 400);
            }
            if ($upiId === '' || strpos($upiId, '@') === false) {
                respond(['ok' => false, 'error' => 'Enter a valid UPI ID (example: name@oksbi).'], 400);
            }
            if ($monthlyAmount < 100 || $monthlyAmount > 1000000) {
                respond(['ok' => false, 'error' => 'Monthly amount must be between ₹100 and ₹10,00,000.'], 400);
            }
            if ($newPin !== '' && !preg_match('/^\d{4,8}$/', $newPin)) {
                respond(['ok' => false, 'error' => 'New Admin PIN must be 4 to 8 digits.'], 400);
            }

            $updates = [
                'phone' => $phone,
                'upi_id' => $upiId,
                'payee_name' => $payeeName !== '' ? $payeeName : 'Family Fund',
                'monthly_amount' => (string)$monthlyAmount,
            ];
            if ($newPin !== '') {
                $updates['admin_pin_hash'] = password_hash($newPin, PASSWORD_DEFAULT);
            }

            $stmt = $pdo->prepare('INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
            foreach ($updates as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => $v]);
            }

            respond(buildState($pdo, $month));
        }

        case 'clear_month': {
            requireAdmin();
            $month = trim((string)($body['month'] ?? ''));
            if (!isValidMonth($month)) {
                respond(['ok' => false, 'error' => 'Invalid month.'], 400);
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM payments WHERE month = :m')->execute([':m' => $month]);
            $pdo->prepare('DELETE FROM expenses WHERE month = :m')->execute([':m' => $month]);
            $pdo->commit();
            respond(buildState($pdo, $month));
        }

        default:
            respond(['ok' => false, 'error' => 'Unknown action'], 400);
    }
} catch (Throwable $e) {
    respond(['ok' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
