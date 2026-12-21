<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/password-reset.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pdo = get_db();
pr_ensure_table($pdo);

$token    = trim((string) ($_GET['token'] ?? ($_POST['token'] ?? '')));
$resetRow = pr_find_valid_token($pdo, $token);
$errorMsg = null;

if ($resetRow && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirmation'] ?? '');

        if (strlen($password) < 8) {
            $errorMsg = 'Kata sandi minimal 8 karakter.';
        } elseif ($password !== $confirm) {
            $errorMsg = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            try {
                pr_reset_password($pdo, (int) $resetRow['id'], (int) $resetRow['user_id'], $password);
                set_flash('success', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru Anda.');
                header('Location: login.php');
                exit;
            } catch (Throwable $e) {
                error_log('Reset sandi error: ' . $e->getMessage());
                $errorMsg = 'Terjadi kesalahan pada server. Silakan coba lagi.';
            }
        }
    }
}

$pageTitle = 'Atur Ulang Kata Sandi - ' . STORE_NAME;
$activeNav = '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="py-5 bg-light min-vh-75 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-9 col-lg-6 col-xl-5">

                <?php if (!$resetRow): ?>
                    <div class="card border rounded-4 shadow-sm bg-white">
                        <div class="card-body p-4 text-center">
                            <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3"
                                 style="width: 56px; height: 56px;">
                                <i class="bi bi-x-circle fs-4"></i>
                            </div>
                            <h1 class="h5 fw-bold text-dark mb-2">Tautan Tidak Valid</h1>
                            <p class="small text-muted mb-4">
                                Tautan reset kata sandi ini sudah kedaluwarsa, sudah pernah dipakai, atau tidak benar.
                                Silakan minta tautan yang baru.
                            </p>
                            <a href="lupa-sandi.php" class="btn btn-primary px-4 fw-semibold">Minta Tautan Baru</a>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if ($errorMsg): ?>
                        <div class="alert alert-danger alert-dismissible fade show shadow-2xs" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($errorMsg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                        </div>
                    <?php endif; ?>

                    <div class="card border rounded-4 shadow-sm bg-white overflow-hidden">
                        <div class="card-body p-4">
                            <div class="text-center mb-4">
                                <div class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center mb-3"
                                     style="width: 56px; height: 56px;">
                                    <i class="bi bi-shield-lock fs-4"></i>
                                </div>
                                <h1 class="h4 fw-bold text-dark mb-1">Buat Kata Sandi Baru</h1>
                                <p class="small text-muted mb-0">Masukkan kata sandi baru untuk akun Anda.</p>
                            </div>

                            <form action="reset-sandi.php" method="POST" novalidate>
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                                <div class="mb-3">
                                    <label for="new_password" class="form-label small fw-semibold text-dark">Kata Sandi Baru *</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-secondary"><i class="bi bi-lock"></i></span>
                                        <input type="password" id="new_password" name="password" class="form-control"
                                               placeholder="Min. 8 karakter" minlength="8" required autofocus>
                                        <button type="button" class="btn btn-outline-secondary toggle-password" data-target="new_password"
                                                aria-label="Tampilkan kata sandi" tabindex="-1">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="new_password_confirmation" class="form-label small fw-semibold text-dark">Konfirmasi Kata Sandi *</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-secondary"><i class="bi bi-lock-fill"></i></span>
                                        <input type="password" id="new_password_confirmation" name="password_confirmation"
                                               class="form-control" placeholder="Ulangi kata sandi baru" required>
                                        <button type="button" class="btn btn-outline-secondary toggle-password" data-target="new_password_confirmation"
                                                aria-label="Tampilkan kata sandi" tabindex="-1">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                    Simpan Kata Sandi Baru <i class="bi bi-check2-circle ms-1"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none small text-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali ke halaman Masuk
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    .toggle-password { border-color: var(--bs-border-color); color: var(--bs-secondary-color); }
    .toggle-password:hover, .toggle-password:focus { background: var(--bs-light); color: var(--bs-primary); }
</style>

<script>
document.querySelectorAll('.toggle-password').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.target);
        var icon  = btn.querySelector('i');
        var show  = input.type === 'password';
        input.type = show ? 'text' : 'password';
        icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>