<?php
$cartCount = get_cart_count();
$profileUrl = 'login.php';
$profileTitle = 'Masuk / Daftar';

if (is_logged_in()) {
    if (current_user_role() === 'admin') {
        $profileUrl = 'admin/dashboard.php';
        $profileTitle = 'Dashboard Admin';
    } else {
        $profileUrl = 'pelanggan/akun.php';
        $profileTitle = 'Akun Saya';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? STORE_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-white text-dark d-flex flex-column min-vh-100">

<header class="sticky-top bg-white border-bottom shadow-2xs">
    <nav class="navbar navbar-expand-lg py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar"
                    aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-3 fw-medium">
                    <li class="nav-item">
                        <a class="nav-link <?= ($activeNav ?? '') === 'beranda' ? 'active text-primary fw-semibold' : 'text-secondary' ?>"
                           href="index.php">Beranda</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activeNav ?? '') === 'katalog' ? 'active text-primary fw-semibold' : 'text-secondary' ?>"
                           href="katalog.php">Katalog</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activeNav ?? '') === 'tentang' ? 'active text-primary fw-semibold' : 'text-secondary' ?>"
                           href="tentang-kami.php">Tentang Kami</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activeNav ?? '') === 'kontak' ? 'active text-primary fw-semibold' : 'text-secondary' ?>"
                           href="kontak.php">Kontak</a>
                    </li>
                </ul>

                <div class="d-flex align-items-center gap-3">
                    <?php if (is_logged_in() && current_user_role() === 'pelanggan'): ?>
                        <a href="pelanggan/keranjang.php"
                           class="btn btn-light border position-relative rounded-circle d-flex align-items-center justify-content-center"
                           style="width: 42px; height: 42px;"
                           title="Keranjang Belanja">
                            <i class="bi bi-cart3 fs-5 text-primary"></i>
                            <span id="cartBadge"
                                  class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-primary">
                                <?= (int) $cartCount ?>
                            </span>
                        </a>
                    <?php else: ?>
                        <a href="login.php?redirect=pelanggan/keranjang.php"
                           class="btn btn-light border position-relative rounded-circle d-flex align-items-center justify-content-center"
                           style="width: 42px; height: 42px;"
                           title="Masuk untuk melihat Keranjang">
                            <i class="bi bi-cart3 fs-5 text-secondary"></i>
                        </a>
                    <?php endif; ?>

                    <a href="<?= htmlspecialchars($profileUrl) ?>"
                       class="btn btn-outline-primary rounded-circle d-flex align-items-center justify-content-center"
                       style="width: 42px; height: 42px;"
                       title="<?= htmlspecialchars($profileTitle) ?>">
                        <i class="bi bi-person fs-5"></i>
                    </a>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1">