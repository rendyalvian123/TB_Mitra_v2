<?php
require_once __DIR__ . '/../config/auth.php';
require_role('pelanggan');

$pdo    = get_db();
$userId = (int) $_SESSION['user_id'];

$stmtUser = $pdo->prepare('SELECT id, full_name, email, phone, password_hash, avatar FROM users WHERE id = :uid LIMIT 1');
$stmtUser->execute([':uid' => $userId]);
$user = $stmtUser->fetch();

if (!$user) {
    header('Location: ../logout.php');
    exit;
}

$stmtAddr = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = :uid ORDER BY is_default DESC, id DESC LIMIT 1');
$stmtAddr->execute([':uid' => $userId]);
$address = $stmtAddr->fetch() ?: [
    'id'             => 0,
    'address_detail' => '',
    'city'           => '',
    'postal_code'    => '',
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $fullName      = trim((string) ($_POST['full_name'] ?? ''));
        $email         = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone         = trim((string) ($_POST['phone'] ?? ''));
        $addressDetail = trim((string) ($_POST['address_detail'] ?? ''));
        $city          = trim((string) ($_POST['city'] ?? ''));
        $postalCode    = trim((string) ($_POST['postal_code'] ?? ''));
        $removeAvatar  = !empty($_POST['remove_avatar']);

        $currentPass = (string) ($_POST['current_password'] ?? '');
        $newPass     = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        if ($fullName === '' || $email === '' || $phone === '') {
            $errors[] = 'Nama lengkap, alamat email, dan nomor WhatsApp/telepon wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format alamat email tidak valid.';
        }

        // Cek keunikan email jika diubah
        if (empty($errors) && $email !== (string) $user['email']) {
            $stmtChk = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :uid LIMIT 1');
            $stmtChk->execute([':email' => $email, ':uid' => $userId]);
            if ($stmtChk->fetch()) {
                $errors[] = 'Alamat email sudah digunakan oleh akun lain.';
            }
        }

        // Validasi perubahan kata sandi jika diisi
        $updatePasswordHash = null;
        if ($currentPass !== '' || $newPass !== '' || $confirmPass !== '') {
            if (!password_verify($currentPass, (string) $user['password_hash'])) {
                $errors[] = 'Kata sandi saat ini tidak sesuai.';
            } elseif (strlen($newPass) < 8) {
                $errors[] = 'Kata sandi baru minimal 8 karakter.';
            } elseif ($newPass !== $confirmPass) {
                $errors[] = 'Konfirmasi kata sandi baru tidak cocok.';
            } else {
                $updatePasswordHash = password_hash($newPass, PASSWORD_DEFAULT);
            }
        }

        // Proses upload foto profil (JPG atau PNG, maks 2MB)
        $avatarPath = $user['avatar'];
        if ($removeAvatar && empty($errors)) {
            if (!empty($avatarPath)) {
                $oldDisk = dirname(__DIR__) . '/' . ltrim((string) $avatarPath, '/');
                if (is_file($oldDisk)) {
                    @unlink($oldDisk);
                }
            }
            $avatarPath = null;
        }

        if (empty($errors) && !empty($_FILES['avatar']['name'])) {
            $file = $_FILES['avatar'];
            if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Gagal mengunggah foto profil.';
            } elseif ((int) $file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Ukuran foto profil maksimal 2MB.';
            } else {
                $finfo    = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file((string) $file['tmp_name']);
                $ext      = match ($mimeType) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    default      => null,
                };

                if ($ext === null) {
                    $errors[] = 'Format foto profil harus JPG atau PNG.';
                } else {
                    $uploadDir = dirname(__DIR__) . '/uploads/avatars';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0775, true);
                    }
                    $filename   = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                    $destDisk   = $uploadDir . '/' . $filename;
                    if (move_uploaded_file((string) $file['tmp_name'], $destDisk)) {
                        if (!empty($user['avatar'])) {
                            $prevDisk = dirname(__DIR__) . '/' . ltrim((string) $user['avatar'], '/');
                            if (is_file($prevDisk)) {
                                @unlink($prevDisk);
                            }
                        }
                        $avatarPath = 'uploads/avatars/' . $filename;
                    } else {
                        $errors[] = 'Gagal menyimpan file foto profil ke server.';
                    }
                }
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($updatePasswordHash !== null) {
                    $stmtUpdUser = $pdo->prepare(
                        'UPDATE users
                         SET full_name = :name, email = :email, phone = :phone,
                             password_hash = :phash, avatar = :avatar
                         WHERE id = :uid'
                    );
                    $stmtUpdUser->execute([
                        ':name'   => $fullName,
                        ':email'  => $email,
                        ':phone'  => $phone,
                        ':phash'  => $updatePasswordHash,
                        ':avatar' => $avatarPath,
                        ':uid'    => $userId,
                    ]);
                } else {
                    $stmtUpdUser = $pdo->prepare(
                        'UPDATE users
                         SET full_name = :name, email = :email, phone = :phone, avatar = :avatar
                         WHERE id = :uid'
                    );
                    $stmtUpdUser->execute([
                        ':name'   => $fullName,
                        ':email'  => $email,
                        ':phone'  => $phone,
                        ':avatar' => $avatarPath,
                        ':uid'    => $userId,
                    ]);
                }

                // Update atau tambah alamat utama
                if ($addressDetail !== '' && $city !== '') {
                    if ((int) ($address['id'] ?? 0) > 0) {
                        $stmtUpdAddr = $pdo->prepare(
                            'UPDATE user_addresses
                             SET recipient_name = :rname, recipient_phone = :rphone,
                                 address_detail = :addr, city = :city, postal_code = :postal
                             WHERE id = :aid AND user_id = :uid'
                        );
                        $stmtUpdAddr->execute([
                            ':rname'  => $fullName,
                            ':rphone' => $phone,
                            ':addr'   => $addressDetail,
                            ':city'   => $city,
                            ':postal' => $postalCode !== '' ? $postalCode : null,
                            ':aid'    => (int) $address['id'],
                            ':uid'    => $userId,
                        ]);
                    } else {
                        $stmtInsAddr = $pdo->prepare(
                            'INSERT INTO user_addresses
                                (user_id, label, recipient_name, recipient_phone, address_detail, city, postal_code, is_default)
                             VALUES (:uid, "Rumah (Utama)", :rname, :rphone, :addr, :city, :postal, 1)'
                        );
                        $stmtInsAddr->execute([
                            ':uid'    => $userId,
                            ':rname'  => $fullName,
                            ':rphone' => $phone,
                            ':addr'   => $addressDetail,
                            ':city'   => $city,
                            ':postal' => $postalCode !== '' ? $postalCode : null,
                        ]);
                    }
                }

                $pdo->commit();

                $_SESSION['user_name']   = $fullName;
                $_SESSION['user_email']  = $email;
                $_SESSION['user_phone']  = $phone;
                $_SESSION['user_avatar'] = $avatarPath;

                set_flash('success', 'Pengaturan akun dan profil Anda berhasil diperbarui.');
                header('Location: pengaturan.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Settings update error: ' . $e->getMessage());
                $errors[] = 'Terjadi kesalahan saat menyimpan perubahan.';
            }
        }

        $user['full_name'] = $fullName;
        $user['email']     = $email;
        $user['phone']     = $phone;
        $user['avatar']    = $avatarPath;
        $address['address_detail'] = $addressDetail;
        $address['city']           = $city;
        $address['postal_code']    = $postalCode;
    }
}

$flash     = get_flash();
$pageTitle = 'Pengaturan Akun - ' . STORE_NAME;
$avatarUrl = !empty($user['avatar']) ? '../' . ltrim((string) $user['avatar'], '/') : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light text-dark d-flex flex-column min-vh-100">

<header class="sticky-top bg-white border-bottom shadow-2xs">
    <nav class="navbar navbar-expand-lg py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
                <span class="brand-badge bg-primary text-white fw-bold rounded-2 px-2 py-1">
                    <i class="bi bi-hammer"></i>
                </span>
                <span class="lh-1">
                    <span class="fw-bold text-primary d-block fs-5"><?= htmlspecialchars(STORE_SHORT_NAME) ?></span>
                    <span class="text-secondary fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.4px;">
                        <?= htmlspecialchars(STORE_TAGLINE) ?>
                    </span>
                </span>
            </a>

            <div class="d-flex align-items-center gap-2 ms-auto">
                <a href="akun.php" class="btn btn-outline-primary btn-sm fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i> Kembali ke Akun Saya
                </a>
                <a href="../logout.php" class="btn btn-light border btn-sm text-danger fw-semibold">Logout</a>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4 py-lg-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <h1 class="h3 fw-bold text-dark mb-1">Pengaturan Akun</h1>
                <p class="small text-muted mb-4">Perbarui foto profil, data diri, alamat pengiriman bahan bangunan, dan kata sandi</p>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs" role="alert">
                        <?= htmlspecialchars($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger alert-dismissible fade show shadow-2xs" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <form action="pengaturan.php" method="POST" enctype="multipart/form-data" class="d-grid gap-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">

                    <!-- 1. Foto Profil Pelanggan -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <h2 class="h6 fw-bold text-dark mb-3">Foto Profil Pelanggan</h2>
                        <div class="d-flex flex-wrap align-items-center gap-4">
                            <?php if ($avatarUrl): ?>
                                <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Foto Profil"
                                     class="rounded-circle object-fit-cover border" style="width: 80px; height: 80px;">
                            <?php else: ?>
                                <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center fs-3"
                                     style="width: 80px; height: 80px;">
                                    <?= strtoupper(substr((string) $user['full_name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>

                            <div class="flex-grow-1">
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <label class="btn btn-outline-primary btn-sm fw-semibold mb-0">
                                        <i class="bi bi-upload me-1"></i> Pilih Foto
                                        <input type="file" name="avatar" accept="image/jpeg,image/png" class="d-none">
                                    </label>
                                    <?php if (!empty($user['avatar'])): ?>
                                        <div class="form-check form-check-inline align-self-center ms-2">
                                            <input class="form-check-input" type="checkbox" name="remove_avatar" value="1" id="removeAvatar">
                                            <label class="form-check-label small text-danger" for="removeAvatar">Hapus Foto</label>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="form-text mb-0">Gunakan format JPG atau PNG. Ukuran maksimal 2MB.</div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Data Diri & Kontak -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <h2 class="h6 fw-bold text-dark mb-3">Data Diri &amp; Kontak</h2>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="full_name" class="form-label small fw-semibold">Nama Lengkap *</label>
                                <input type="text" id="full_name" name="full_name" class="form-control"
                                       value="<?= htmlspecialchars((string) $user['full_name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label small fw-semibold">Alamat Email *</label>
                                <input type="email" id="email" name="email" class="form-control"
                                       value="<?= htmlspecialchars((string) $user['email']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label small fw-semibold">Nomor WhatsApp / Telepon *</label>
                                <input type="text" id="phone" name="phone" class="form-control"
                                       value="<?= htmlspecialchars((string) $user['phone']) ?>" required>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Alamat Pengiriman -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <h2 class="h6 fw-bold text-dark mb-3">Alamat Pengiriman (Pengantaran Bahan Bangunan)</h2>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="address_detail" class="form-label small fw-semibold">Alamat Lengkap &amp; Patokan Proyek/Rumah</label>
                                <input type="text" id="address_detail" name="address_detail" class="form-control"
                                       placeholder="Jl. / Blok / RT & RW / Patokan lokasi"
                                       value="<?= htmlspecialchars((string) ($address['address_detail'] ?? '')) ?>">
                            </div>
                            <div class="col-md-8">
                                <label for="city" class="form-label small fw-semibold">Kota / Kabupaten</label>
                                <input type="text" id="city" name="city" class="form-control"
                                       placeholder="Contoh: Kota Depok"
                                       value="<?= htmlspecialchars((string) ($address['city'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="postal_code" class="form-label small fw-semibold">Kode Pos</label>
                                <input type="text" id="postal_code" name="postal_code" class="form-control"
                                       placeholder="16513"
                                       value="<?= htmlspecialchars((string) ($address['postal_code'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <!-- 4. Ubah Kata Sandi -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <h2 class="h6 fw-bold text-dark mb-1">Ubah Kata Sandi</h2>
                        <p class="small text-muted mb-3">Kosongkan bagian ini jika Anda tidak ingin mengganti kata sandi.</p>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="current_password" class="form-label small fw-semibold">Kata Sandi Saat Ini</label>
                                <input type="password" id="current_password" name="current_password" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label for="new_password" class="form-label small fw-semibold">Kata Sandi Baru</label>
                                <input type="password" id="new_password" name="new_password" class="form-control"
                                       placeholder="Minimal 8 karakter">
                            </div>
                            <div class="col-md-4">
                                <label for="confirm_password" class="form-label small fw-semibold">Konfirmasi Sandi Baru</label>
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                                       placeholder="Ulangi sandi baru">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="akun.php" class="btn btn-outline-secondary px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<footer class="text-white py-4 mt-auto" style="background-color: #0b2545;">
    <div class="container text-center small text-white-50">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?>. Semua Hak Dilindungi.
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>