<?php
require_once __DIR__ . '/../config/auth.php';
require_role('pelanggan');

$pdo    = get_db();
$userId = (int) $_SESSION['user_id'];

// Data profil pelanggan
$stmtUser = $pdo->prepare('SELECT id, full_name, email, phone, segment_label, avatar, created_at FROM users WHERE id = :uid LIMIT 1');
$stmtUser->execute([':uid' => $userId]);
$user = $stmtUser->fetch();

if (!$user) {
    header('Location: ../logout.php');
    exit;
}

// Ringkasan jumlah pesanan
$stmtCount = $pdo->prepare(
    'SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN order_status IN ("menunggu_konfirmasi", "diproses", "dikirim") THEN 1 ELSE 0 END) AS active_orders,
        COALESCE(SUM(CASE WHEN order_status != "dibatalkan" THEN total_amount ELSE 0 END), 0) AS total_spent
     FROM orders
     WHERE user_id = :uid'
);
$stmtCount->execute([':uid' => $userId]);
$stats = $stmtCount->fetch() ?: ['total_orders' => 0, 'active_orders' => 0, 'total_spent' => 0];

// Alamat utama pelanggan
$stmtAddr = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = :uid ORDER BY is_default DESC, id DESC LIMIT 1');
$stmtAddr->execute([':uid' => $userId]);
$primaryAddress = $stmtAddr->fetch();

// 3 pesanan terbaru
$stmtRecent = $pdo->prepare('SELECT * FROM orders WHERE user_id = :uid ORDER BY created_at DESC LIMIT 3');
$stmtRecent->execute([':uid' => $userId]);
$recentOrders = $stmtRecent->fetchAll();

$flash     = get_flash();
$pageTitle = 'Akun Saya - ' . STORE_NAME;
$avatarUrl = !empty($user['avatar']) ? '../' . ltrim($user['avatar'], '/') : null;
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

            <div class="d-flex align-items-center gap-2 gap-sm-3 ms-auto">
                <a href="../katalog.php" class="btn btn-outline-secondary btn-sm fw-semibold">Katalog</a>
                <a href="keranjang.php" class="btn btn-light border btn-sm position-relative fw-semibold">
                    <i class="bi bi-cart3 text-primary me-1"></i> Keranjang
                    <span class="badge rounded-pill bg-primary ms-1"><?= (int) get_cart_count() ?></span>
                </a>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4 py-lg-5">
    <div class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Sidebar Menu Akun Saya -->
            <aside class="col-lg-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <?php if ($avatarUrl): ?>
                            <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Foto Profil"
                                 class="rounded-circle object-fit-cover border" style="width: 64px; height: 64px;">
                        <?php else: ?>
                            <div class="rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center fs-4"
                                 style="width: 64px; height: 64px; flex-shrink: 0;">
                                <?= strtoupper(substr((string) $user['full_name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <span class="badge bg-primary-subtle text-primary mb-1">Pelanggan</span>
                            <h1 class="h5 fw-bold text-dark mb-0"><?= htmlspecialchars($user['full_name']) ?></h1>
                            <div class="small text-muted"><?= htmlspecialchars($user['email']) ?></div>
                        </div>
                    </div>

                    <div class="small text-secondary mb-3">
                        <i class="bi bi-telephone me-1 text-primary"></i> <?= htmlspecialchars($user['phone']) ?>
                    </div>

                    <hr class="my-3">

                    <div class="list-group list-group-flush small d-grid gap-1">
                        <a href="akun.php" class="list-group-item list-group-item-action active rounded-3 border-0 fw-semibold py-2 px-3">
                            <i class="bi bi-person-badge me-2"></i> Profil &amp; Ringkasan
                        </a>
                        <a href="pesanan.php" class="list-group-item list-group-item-action rounded-3 border-0 fw-semibold py-2 px-3 d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-receipt me-2"></i> Pesanan Saya</span>
                            <span class="badge bg-primary rounded-pill"><?= (int) $stats['total_orders'] ?></span>
                        </a>
                        <a href="pengaturan.php" class="list-group-item list-group-item-action rounded-3 border-0 fw-semibold py-2 px-3">
                            <i class="bi bi-gear me-2"></i> Pengaturan
                        </a>
                        <a href="../logout.php" class="list-group-item list-group-item-action rounded-3 border-0 fw-semibold py-2 px-3 text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i> Logout
                        </a>
                    </div>
                </div>
            </aside>

            <!-- Konten Utama Akun Saya -->
            <div class="col-lg-8">
                <!-- Kartu Ringkasan Jumlah Pesanan -->
                <div class="row g-3 mb-4">
                    <div class="col-sm-4">
                        <div class="card border rounded-4 bg-white shadow-2xs p-3 h-100">
                            <div class="small text-muted mb-1">Jumlah Pesanan</div>
                            <div class="h3 fw-bold text-primary mb-0"><?= (int) $stats['total_orders'] ?></div>
                            <small class="text-secondary">Total transaksi tercatat</small>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="card border rounded-4 bg-white shadow-2xs p-3 h-100">
                            <div class="small text-muted mb-1">Pesanan Aktif</div>
                            <div class="h3 fw-bold text-dark mb-0"><?= (int) $stats['active_orders'] ?></div>
                            <small class="text-secondary">Menunggu / diproses / dikirim</small>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="card border rounded-4 bg-white shadow-2xs p-3 h-100">
                            <div class="small text-muted mb-1">Total Belanja</div>
                            <div class="h5 fw-bold text-dark mb-0"><?= format_rupiah((float) $stats['total_spent']) ?></div>
                            <small class="text-secondary">Akumulasi pesanan valid</small>
                        </div>
                    </div>
                </div>

                <!-- Alamat Pengiriman Utama -->
                <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h6 fw-bold text-dark mb-0">
                            <i class="bi bi-geo-alt text-primary me-2"></i>Alamat Pengiriman Utama
                        </h2>
                        <a href="pengaturan.php" class="small text-decoration-none fw-semibold text-primary">Ubah Data</a>
                    </div>
                    <?php if ($primaryAddress): ?>
                        <p class="small text-dark fw-semibold mb-1">
                            <?= htmlspecialchars($primaryAddress['recipient_name']) ?> &bull; <?= htmlspecialchars($primaryAddress['recipient_phone']) ?>
                        </p>
                        <p class="small text-secondary mb-0">
                            <?= htmlspecialchars($primaryAddress['address_detail']) ?>, <?= htmlspecialchars($primaryAddress['city']) ?>
                            <?= !empty($primaryAddress['postal_code']) ? ' ' . htmlspecialchars($primaryAddress['postal_code']) : '' ?>
                        </p>
                    <?php else: ?>
                        <p class="small text-muted mb-0">
                            Alamat pengiriman belum diatur. Silakan lengkapi di menu <a href="pengaturan.php">Pengaturan</a>.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Riwayat Pesanan Terbaru -->
                <div class="card border rounded-4 bg-white shadow-2xs p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h6 fw-bold text-dark mb-0">Riwayat Pesanan Terbaru</h2>
                        <a href="pesanan.php" class="small text-decoration-none fw-semibold text-primary">Lihat Semua</a>
                    </div>

                    <?php if (empty($recentOrders)): ?>
                        <p class="small text-muted mb-0">Belum ada pesanan yang dibuat.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($recentOrders as $ro): ?>
                                <a href="pesanan.php" class="list-group-item list-group-item-action px-0 py-3 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-bold text-dark small">#<?= htmlspecialchars($ro['invoice_code']) ?></div>
                                        <div class="text-muted" style="font-size: 0.78rem;">
                                            <?= date('d M Y, H:i', strtotime((string) $ro['created_at'])) ?> &bull;
                                            Status: <span class="text-capitalize fw-semibold"><?= htmlspecialchars(str_replace('_', ' ', (string) $ro['order_status'])) ?></span>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-bold text-primary small"><?= format_rupiah((float) $ro['total_amount']) ?></div>
                                        <small class="text-muted"><i class="bi bi-chevron-right"></i></small>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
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