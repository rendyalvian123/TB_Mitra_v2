<?php
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/database.php';

/**
 * Menghasilkan atau mengambil CSRF token untuk form sensitif.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Memvalidasi CSRF token dari request POST.
 */
function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Menetapkan flash message ke session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus flash message dari session.
 */
function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Validasi URL redirect agar tetap aman di dalam aplikasi lokal.
 */
function sanitize_redirect_url(?string $url, string $default = 'index.php'): string
{
    if (empty($url)) {
        return $default;
    }

    $url = trim($url);

    // Tolak URL eksternal atau skema berbahaya
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $url)) {
        return $default;
    }

    $url = ltrim($url, '/');
    return $url !== '' ? $url : $default;
}

/**
 * Mengambil data user yang sedang login.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id'        => (int) $_SESSION['user_id'],
        'full_name' => (string) ($_SESSION['user_name'] ?? ''),
        'email'     => (string) ($_SESSION['user_email'] ?? ''),
        'role'      => (string) ($_SESSION['user_role'] ?? 'pengunjung'),
        'avatar'    => $_SESSION['user_avatar'] ?? null,
    ];
}

/**
 * Menyinkronkan keranjang session (jika sempat ditambahkan) ke tabel cart_items milik pelanggan.
 */
function sync_session_cart_to_db(PDO $pdo, int $userId): void
{
    if (empty($_SESSION['pending_cart_item']) || !is_array($_SESSION['pending_cart_item'])) {
        return;
    }

    $productId = (int) ($_SESSION['pending_cart_item']['product_id'] ?? 0);
    $qty       = max(1, (int) ($_SESSION['pending_cart_item']['qty'] ?? 1));
    unset($_SESSION['pending_cart_item']);

    if ($productId <= 0) {
        return;
    }

    $stmtProd = $pdo->prepare('SELECT id, stock, status FROM products WHERE id = :id LIMIT 1');
    $stmtProd->execute([':id' => $productId]);
    $product = $stmtProd->fetch();

    if (!$product || $product['status'] !== 'aktif' || (int) $product['stock'] <= 0) {
        return;
    }

    $safeQty = min($qty, (int) $product['stock']);

    $sql = 'INSERT INTO cart_items (user_id, product_id, qty)
            VALUES (:user_id, :product_id, :qty)
            ON DUPLICATE KEY UPDATE qty = LEAST(qty + VALUES(qty), :max_stock)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id'    => $userId,
        ':product_id' => $productId,
        ':qty'        => $safeQty,
        ':max_stock'  => (int) $product['stock'],
    ]);
}

/**
 * Memuat ulang jumlah total item di keranjang dari database untuk pelanggan.
 */
function refresh_cart_session(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare('SELECT product_id, qty FROM cart_items WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $userId]);
    $rows = $stmt->fetchAll();

    $cart = [];
    foreach ($rows as $row) {
        $cart[(int) $row['product_id']] = (int) $row['qty'];
    }
    $_SESSION['cart'] = $cart;
}

/**
 * Memproses login berdasarkan email/no. HP dan password.
 */
function attempt_login(string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'message' => 'Email/nomor HP dan kata sandi wajib diisi.'];
    }

    $pdo  = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, phone, password_hash, role, avatar, is_active
         FROM users
         WHERE email = :email OR phone = :phone
         LIMIT 1'
    );
    $stmt->execute([
        ':email' => strtolower($identifier),
        ':phone' => $identifier,
    ]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'message' => 'Email/nomor HP atau kata sandi tidak sesuai.'];
    }

    if ((int) $user['is_active'] !== 1) {
        return ['ok' => false, 'message' => 'Akun Anda sedang nonaktif. Silakan hubungi admin toko.'];
    }

    session_regenerate_id(true);

    $_SESSION['user_id']     = (int) $user['id'];
    $_SESSION['user_name']   = (string) $user['full_name'];
    $_SESSION['user_email']  = (string) $user['email'];
    $_SESSION['user_phone']  = (string) $user['phone'];
    $_SESSION['user_role']   = (string) $user['role'];
    $_SESSION['user_avatar'] = $user['avatar'];

    if ($user['role'] === 'pelanggan') {
        sync_session_cart_to_db($pdo, (int) $user['id']);
        refresh_cart_session($pdo, (int) $user['id']);
    } else {
        unset($_SESSION['cart'], $_SESSION['pending_cart_item']);
    }

    return ['ok' => true, 'role' => (string) $user['role']];
}

/**
 * Mendaftarkan akun baru khusus role 'pelanggan'.
 */
function register_pelanggan(array $data): array
{
    $fullName = trim($data['full_name'] ?? '');
    $email    = strtolower(trim($data['email'] ?? ''));
    $phone    = trim($data['phone'] ?? '');
    $password = (string) ($data['password'] ?? '');
    $confirm  = (string) ($data['password_confirmation'] ?? '');
    $address  = trim($data['address_detail'] ?? '');
    $city     = trim($data['city'] ?? '');

    if ($fullName === '' || $email === '' || $phone === '' || $password === '') {
        return ['ok' => false, 'message' => 'Nama lengkap, email, nomor HP, dan kata sandi wajib diisi.'];
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Format alamat email tidak valid.'];
    }

    if (strlen($password) < 8) {
        return ['ok' => false, 'message' => 'Kata sandi minimal 8 karakter.'];
    }

    if ($password !== $confirm) {
        return ['ok' => false, 'message' => 'Konfirmasi kata sandi tidak cocok.'];
    }

    $pdo = get_db();

    $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmtCheck->execute([':email' => $email]);
    if ($stmtCheck->fetch()) {
        return ['ok' => false, 'message' => 'Email sudah terdaftar. Silakan masuk menggunakan akun tersebut.'];
    }

    try {
        $pdo->beginTransaction();

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $stmtInsert   = $pdo->prepare(
            'INSERT INTO users (full_name, email, phone, password_hash, role, segment_label, is_active)
             VALUES (:full_name, :email, :phone, :password_hash, "pelanggan", "Individu / Renovasi", 1)'
        );
        $stmtInsert->execute([
            ':full_name'     => $fullName,
            ':email'         => $email,
            ':phone'         => $phone,
            ':password_hash' => $passwordHash,
        ]);

        $newUserId = (int) $pdo->lastInsertId();

        if ($address !== '' && $city !== '') {
            $stmtAddr = $pdo->prepare(
                'INSERT INTO user_addresses (user_id, label, recipient_name, recipient_phone, address_detail, city, is_default)
                 VALUES (:user_id, "Rumah (Utama)", :recipient_name, :recipient_phone, :address_detail, :city, 1)'
            );
            $stmtAddr->execute([
                ':user_id'         => $newUserId,
                ':recipient_name'  => $fullName,
                ':recipient_phone' => $phone,
                ':address_detail'  => $address,
                ':city'            => $city,
            ]);
        }

        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION['user_id']     = $newUserId;
        $_SESSION['user_name']   = $fullName;
        $_SESSION['user_email']  = $email;
        $_SESSION['user_phone']  = $phone;
        $_SESSION['user_role']   = 'pelanggan';
        $_SESSION['user_avatar'] = null;

        sync_session_cart_to_db($pdo, $newUserId);
        refresh_cart_session($pdo, $newUserId);

        return ['ok' => true, 'role' => 'pelanggan'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Register error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Gagal membuat akun. Silakan coba lagi.'];
    }
}

/**
 * Middleware wajib login dengan role tertentu.
 * Contoh: require_role('admin') atau require_role('pelanggan').
 */
function require_role(string $requiredRole): void
{
    if (!is_logged_in()) {
    $scriptName  = $_SERVER['SCRIPT_NAME'] ?? '';
    $inSubfolder = str_contains($scriptName, '/pelanggan/') || str_contains($scriptName, '/admin/');
    $loginPath   = $inSubfolder ? '../login.php' : 'login.php';

    // Tujuan redirect dihitung dari root proyek (tempat login.php berada)
    $target = basename($scriptName);
    if ($inSubfolder) {
        $target = basename(dirname($scriptName)) . '/' . $target;
    }
    if (!empty($_SERVER['QUERY_STRING'])) {
        $target .= '?' . $_SERVER['QUERY_STRING'];
    }

    set_flash('warning', 'Silakan masuk terlebih dahulu untuk mengakses fitur tersebut.');
    header('Location: ' . $loginPath . '?redirect=' . urlencode(sanitize_redirect_url($target)));
    exit;
}

    if (current_user_role() !== $requiredRole) {
        http_response_code(403);
        $role = current_user_role();
        $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        $inSubfolder = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/pelanggan/') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/');
        $prefix = $inSubfolder ? '../' : '';

        set_flash('danger', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        if ($role === 'admin') {
            header('Location: ' . $prefix . 'admin/dashboard.php');
        } else {
            header('Location: ' . $prefix . 'index.php');
        }
        exit;
    }
}