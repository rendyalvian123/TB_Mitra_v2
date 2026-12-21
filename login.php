<?php
require_once __DIR__ . '/config/auth.php';

$redirectTarget = sanitize_redirect_url($_GET['redirect'] ?? ($_POST['redirect'] ?? ''), '');

// Jika sudah login, arahkan sesuai role
if (is_logged_in()) {
    if (current_user_role() === 'admin') {
        header('Location: ' . ($redirectTarget !== '' && str_starts_with($redirectTarget, 'admin/') ? $redirectTarget : 'admin/dashboard.php'));
        exit;
    }
    header('Location: ' . ($redirectTarget !== '' ? $redirectTarget : 'index.php'));
    exit;
}

$activeTab = ($_GET['tab'] ?? ($_POST['form_type'] ?? 'login')) === 'register' ? 'register' : 'login';
$errorMsg  = null;
$successMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $formType = $_POST['form_type'] ?? 'login';

        if ($formType === 'login') {
            $activeTab = 'login';
            $result    = attempt_login($_POST['identifier'] ?? '', $_POST['password'] ?? '');

            if ($result['ok']) {
                if ($result['role'] === 'admin') {
                    $dest = ($redirectTarget !== '' && str_starts_with($redirectTarget, 'admin/'))
                        ? $redirectTarget
                        : 'admin/dashboard.php';
                } else {
                    $dest = $redirectTarget !== '' ? $redirectTarget : 'index.php';
                }
                set_flash('success', 'Selamat datang kembali di ' . STORE_NAME . '!');
                header('Location: ' . $dest);
                exit;
            }
            $errorMsg = $result['message'];
        } elseif ($formType === 'register') {
            $activeTab = 'register';
            $result    = register_pelanggan($_POST);

            if ($result['ok']) {
                $dest = $redirectTarget !== '' ? $redirectTarget : 'index.php';
                set_flash('success', 'Registrasi berhasil! Akun pelanggan Anda sudah aktif.');
                header('Location: ' . $dest);
                exit;
            }
            $errorMsg = $result['message'];
        }
    }
}

$flash = get_flash();
$pageTitle = 'Masuk / Daftar - ' . STORE_NAME;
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
                    <div class="alert alert-success alert-dismissible fade show shadow-2xs" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($successMsg) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <div class="card border rounded-4 shadow-sm bg-white overflow-hidden">
                    <div class="card-header bg-white border-bottom pt-4 px-4 pb-0">
                        <div class="text-center mb-3">
                            <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-2">
                                <?= htmlspecialchars(STORE_SHORT_NAME) ?>
                            </span>
                            <h1 class="h4 fw-bold text-dark mb-1">Akses Akun Toko</h1>
                            <p class="small text-muted mb-0">
                                Masuk untuk belanja, kelola pesanan, atau akses panel admin
                            </p>
                        </div>

                        <ul class="nav nav-pills nav-fill bg-light p-1 rounded-3 mb-3" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link fw-semibold <?= $activeTab === 'login' ? 'active' : 'text-secondary' ?>"
                                        id="tab-login" data-bs-toggle="pill" data-bs-target="#pane-login"
                                        type="button" role="tab" aria-selected="<?= $activeTab === 'login' ? 'true' : 'false' ?>">
                                    Masuk
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link fw-semibold <?= $activeTab === 'register' ? 'active' : 'text-secondary' ?>"
                                        id="tab-register" data-bs-toggle="pill" data-bs-target="#pane-register"
                                        type="button" role="tab" aria-selected="<?= $activeTab === 'register' ? 'true' : 'false' ?>">
                                    Daftar 
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div class="card-body p-4">
                        <div class="tab-content">
                            <!-- Form Login -->
                            <div class="tab-pane fade <?= $activeTab === 'login' ? 'show active' : '' ?>"
                                 id="pane-login" role="tabpanel" aria-labelledby="tab-login">
                                <form action="login.php" method="POST" novalidate>
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="form_type" value="login">
                                    <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirectTarget) ?>">

                                    <div class="mb-3">
                                        <label for="identifier" class="form-label small fw-semibold text-dark">
                                            Email atau Nomor WhatsApp / HP
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light text-secondary">
                                                <i class="bi bi-person"></i>
                                            </span>
                                            <input type="text" id="identifier" name="identifier"
                                                   class="form-control"
                                                   placeholder="contoh: budi.santoso@example.com"
                                                   value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>"
                                                   required>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label for="login_password" class="form-label small fw-semibold text-dark">
                                            Kata Sandi
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light text-secondary">
                                                <i class="bi bi-lock"></i>
                                            </span>
                                            <input type="password" id="login_password" name="password"
                                                   class="form-control"
                                                   placeholder="Masukkan kata sandi"
                                                   required>
                                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="login_password"
                                                    aria-label="Tampilkan kata sandi" tabindex="-1">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                        <div class="text-end mt-2">
                                            <a href="lupa-sandi.php" class="small text-decoration-none fw-semibold">Lupa kata sandi?</a>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                        Masuk Sekarang <i class="bi bi-box-arrow-in-right ms-1"></i>
                                    </button>
                                </form>

                            </div>

                            <!-- Form Register Pelanggan -->
                            <div class="tab-pane fade <?= $activeTab === 'register' ? 'show active' : '' ?>"
                                 id="pane-register" role="tabpanel" aria-labelledby="tab-register">
                                <form action="login.php?tab=register" method="POST" novalidate>
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="form_type" value="register">
                                    <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirectTarget) ?>">

                                    <div class="mb-3">
                                        <label for="full_name" class="form-label small fw-semibold text-dark">
                                            Nama Lengkap *
                                        </label>
                                        <input type="text" id="full_name" name="full_name" class="form-control"
                                               placeholder="Masukkan nama lengkap"
                                               value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-sm-6">
                                            <label for="reg_email" class="form-label small fw-semibold text-dark">
                                                Email *
                                            </label>
                                            <input type="email" id="reg_email" name="email" class="form-control"
                                                   placeholder="nama@email.com"
                                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="reg_phone" class="form-label small fw-semibold text-dark">
                                                No. WhatsApp / HP *
                                            </label>
                                            <input type="text" id="reg_phone" name="phone" class="form-control"
                                                   placeholder="0812-xxxx-xxxx"
                                                   value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="address_detail" class="form-label small fw-semibold text-dark">
                                            Alamat Pengiriman Utama (Opsional)
                                        </label>
                                        <input type="text" id="address_detail" name="address_detail" class="form-control"
                                               placeholder="Jl. / Blok / RT & RW / Patokan"
                                               value="<?= htmlspecialchars($_POST['address_detail'] ?? '') ?>">
                                    </div>

                                    <div class="mb-3">
                                        <label for="city" class="form-label small fw-semibold text-dark">
                                            Kota / Kabupaten
                                        </label>
                                        <input type="text" id="city" name="city" class="form-control"
                                               placeholder="Contoh: Kota Depok"
                                               value="<?= htmlspecialchars($_POST['city'] ?? '') ?>">
                                    </div>

                                    <div class="row g-2 mb-4">
                                        <div class="col-sm-6">
                                            <label for="reg_password" class="form-label small fw-semibold text-dark">
                                                Kata Sandi *
                                            </label>
                                            <div class="input-group">
                                                <input type="password" id="reg_password" name="password" class="form-control"
                                                       placeholder="Min. 8 karakter" required>
                                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="reg_password"
                                                    aria-label="Tampilkan kata sandi" tabindex="-1">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="reg_password_confirmation" class="form-label small fw-semibold text-dark">
                                                Konfirmasi Sandi *
                                            </label>
                                            <div class="input-group">
                                                <input type="password" id="reg_password_confirmation" name="password_confirmation"
                                                       class="form-control" placeholder="Ulangi sandi" required>
                                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="reg_password_confirmation"
                                                    aria-label="Tampilkan kata sandi" tabindex="-1">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                        Daftar Akun <i class="bi bi-person-plus ms-1"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-center mt-3">
                    <a href="index.php" class="text-decoration-none small text-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali ke Beranda
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    /* Teks tab aktif selalu putih, tab tidak aktif abu-abu (walau class berubah via JS) */
    .nav-pills .nav-link.active { color: #fff !important; }
    .nav-pills .nav-link:not(.active) { color: var(--bs-secondary-color) !important; }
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