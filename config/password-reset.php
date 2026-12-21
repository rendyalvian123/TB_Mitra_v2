<?php
/**
 * Helper fitur Lupa Kata Sandi.
 * Dipakai oleh lupa-sandi.php dan reset-sandi.php (require setelah config/auth.php).
 */

const PASSWORD_RESET_TTL_MINUTES = 60;   // masa berlaku tautan
const PASSWORD_RESET_COOLDOWN_SEC = 60;  // jeda minimal antar permintaan per akun

/** Buat tabel password_resets bila belum ada. */
function pr_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS password_resets (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id     INT UNSIGNED NOT NULL,
            token_hash  CHAR(64) NOT NULL,
            expires_at  DATETIME NOT NULL,
            used_at     DATETIME NULL DEFAULT NULL,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_token_hash (token_hash),
            KEY idx_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

/** Deteksi nama kolom password di tabel users (password_hash atau password). */
function pr_password_column(PDO $pdo): string
{
    static $col = null;
    if ($col !== null) {
        return $col;
    }
    $rows = $pdo->query(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
           AND COLUMN_NAME IN ('password_hash', 'password')"
    )->fetchAll(PDO::FETCH_COLUMN);

    $col = in_array('password_hash', $rows, true) ? 'password_hash' : 'password';
    return $col;
}

/** Normalisasi nomor HP: hanya angka, awalan 62 / +62 diubah menjadi 0. */
function pr_normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (str_starts_with($digits, '62')) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

/** Cari user berdasarkan email atau nomor HP/WhatsApp. */
function pr_find_user(PDO $pdo, string $identifier): ?array
{
    $identifier = trim($identifier);
    if ($identifier === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE email = :email OR phone IN (:p1, :p2) LIMIT 1'
    );
    $stmt->execute([
        ':email' => $identifier,
        ':p1'    => $identifier,
        ':p2'    => pr_normalize_phone($identifier),
    ]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user ?: null;
}

/**
 * Buat token reset baru. Mengembalikan token mentah (untuk tautan),
 * atau null jika masih dalam masa jeda (anti-spam).
 */
function pr_create_token(PDO $pdo, int $userId): ?string
{
    $recent = $pdo->prepare(
        'SELECT COUNT(*) FROM password_resets
         WHERE user_id = :uid AND created_at > DATE_SUB(NOW(), INTERVAL ' . PASSWORD_RESET_COOLDOWN_SEC . ' SECOND)'
    );
    $recent->execute([':uid' => $userId]);
    if ((int) $recent->fetchColumn() > 0) {
        return null;
    }

    // Matikan token lama milik user ini
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND used_at IS NULL')
        ->execute([':uid' => $userId]);

    $token = bin2hex(random_bytes(32));
    $pdo->prepare(
        'INSERT INTO password_resets (user_id, token_hash, expires_at)
         VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL ' . PASSWORD_RESET_TTL_MINUTES . ' MINUTE))'
    )->execute([
        ':uid'  => $userId,
        ':hash' => hash('sha256', $token),
    ]);

    return $token;
}

/** Cari token yang masih valid (belum dipakai & belum kedaluwarsa). */
function pr_find_valid_token(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT id, user_id FROM password_resets
         WHERE token_hash = :hash AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([':hash' => hash('sha256', $token)]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/** Tautan reset absolut. */
function pr_build_link(string $token): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

    return $scheme . '://' . $host . $dir . '/reset-sandi.php?token=' . $token;
}

/** True bila aplikasi diakses dari komputer lokal (XAMPP/Laragon, dsb). */
function pr_is_local(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || str_ends_with($host, '.test') || str_ends_with($host, '.local');
}

/** Kirim email tautan reset via mail(). */
function pr_send_email(string $to, string $name, string $link): bool
{
    $store   = defined('STORE_NAME') ? STORE_NAME : 'Toko';
    $host    = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $from    = 'noreply@' . $host;
    $subject = mb_encode_mimeheader('Atur Ulang Kata Sandi - ' . $store, 'UTF-8');

    $body = "Halo " . ($name !== '' ? $name : 'Pelanggan') . ",\r\n\r\n"
          . "Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda di " . $store . ".\r\n"
          . "Klik tautan berikut untuk membuat kata sandi baru (berlaku " . PASSWORD_RESET_TTL_MINUTES . " menit):\r\n\r\n"
          . $link . "\r\n\r\n"
          . "Jika Anda tidak merasa meminta ini, abaikan email ini. Kata sandi Anda tidak akan berubah.\r\n\r\n"
          . $store;

    $headers = 'From: ' . mb_encode_mimeheader($store, 'UTF-8') . ' <' . $from . ">\r\n"
             . "MIME-Version: 1.0\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    return @mail($to, $subject, $body, $headers);
}

/** Simpan kata sandi baru & tandai token terpakai (atomik). */
function pr_reset_password(PDO $pdo, int $resetId, int $userId, string $newPassword): void
{
    $col = pr_password_column($pdo);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE users SET `$col` = :pw WHERE id = :uid")
            ->execute([':pw' => password_hash($newPassword, PASSWORD_DEFAULT), ':uid' => $userId]);

        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND used_at IS NULL')
            ->execute([':uid' => $userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}