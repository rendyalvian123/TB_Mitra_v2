<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/password-reset.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pdo = get_db();
pr_ensure_table($pdo);

$errorMsg   = null;
$successMsg = null;
$devLink    = null; // hanya terisi saat dijalankan di localhost

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));

        if ($identifier === '') {
            $errorMsg = 'Masukkan email atau nomor WhatsApp / HP yang terdaftar.';
        } else {
            try {
                $user = pr_find_user($pdo, $identifier);

                if ($user && !empty($user['email'])) {
                    $token = pr_create_token($pdo, (int) $user['id']);

                    if ($token !== null) {
                        $link = pr_build_link($token);
                        $name = (string) ($user['full_name'] ?? $user['name'] ?? '');

                        if (pr_is_local()) {
                            // Di komputer lokal biasanya belum ada mail server: tampilkan tautan langsung.
                            $devLink = $link;
                        } else {
                            pr_send_email((string) $user['email'], $name, $link);
                        }
                    }
                }

                // Pesan selalu sama agar orang lain tidak bisa menebak akun yang terdaftar
                $successMsg = 'Jika akun dengan data tersebut terdaftar, tautan untuk mengatur ulang kata sandi '
                            . 'telah dikirim ke email Anda. Periksa juga folder spam.';
            } catch (Throwable $e) {
                error_log('Lupa sandi error: ' . $e->getMessage());
                $errorMsg = 'Terjadi kesalahan pada server. Silakan coba beberapa saat lagi.';
            }
        }
    }
}

$flash     = get_flash();
$pageTitle = 'Lupa Kata Sandi - ' . STORE_NAME;
$activeNav = '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="py-5 bg-light min-vh-75 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-9 col-lg-6 col-xl-5">

                <?php if ($flash): ?>
                    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs" role="alert">
                        <?= htmlspecialchars($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <?php if ($errorMsg): ?>
                    <div class="alert alert-danger alert-dismissible fade show shadow-2xs" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($errorMsg) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <?php if ($successMsg): ?>
                    <div class="alert alert-success shadow-2xs" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($successMsg) ?>
                    </div>
                <?php endif; ?>

                <?php if ($devLink): ?>
                    <div class="alert alert-warning shadow-2xs small" role="alert">
                        <strong><i class="bi bi-tools me-1"></i>Mode lokal (localhost)</strong><br>
                        Email tidak dikirim di komputer lokal. Gunakan tautan berikut:<br>
                        <a href="<?= htmlspecialchars($devLink) ?>" class="text-break"><?= htmlspecialchars($devLink) ?></a>
                    </div>
                <?php endif; ?>

                <div class="card border rounded-4 shadow-sm bg-white overflow-hidden">
                    <div class="card-body p-4">
                        <div class="text-center mb-4">
                            <div class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center mb-3"
                                 style="width: 56px; height: 56px;">
                                <i class="bi bi-key fs-4"></i>
                            </div>
                            <h1 class="h4 fw-bold text-dark mb-1">Lupa Kata Sandi?</h1>
                            <p class="small text-muted mb-0">
                                Masukkan email atau nomor WhatsApp / HP Anda. Kami akan mengirim tautan untuk membuat kata sandi baru.
                            </p>
                        </div>

                        <form action="lupa-sandi.php" method="POST" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">

                            <div class="mb-4">
                                <label for="identifier" class="form-label small fw-semibold text-dark">
                                    Email atau Nomor WhatsApp / HP
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary">
                                        <i class="bi bi-person"></i>
                                    </span>
                                    <input type="text" id="identifier" name="identifier" class="form-control"
                                           placeholder="contoh: budi.santoso@example.com"
                                           value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>" required autofocus>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                Kirim Tautan Reset <i class="bi bi-send ms-1"></i>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none small text-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali ke halaman Masuk
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>