<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

// KPI Utama
$totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE status = "aktif"')->fetchColumn();
$totalOrders   = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$totalUsers    = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE role = "pelanggan"')->fetchColumn();
$totalRevenue  = (float) $pdo->query(
    'SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE order_status != "dibatalkan"'
)->fetchColumn();

// Peringatan Stok Menipis (stock <= min_stock)
$stmtLowStock = $pdo->query(
    'SELECT p.id, p.sku, p.name, p.stock, p.min_stock, p.unit, p.rack_code, c.name AS category_name
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE p.status = "aktif" AND p.stock <= p.min_stock
     ORDER BY p.stock ASC, p.name ASC'
);
$lowStockProducts = $stmtLowStock->fetchAll();
$lowStockCount    = count($lowStockProducts);

// Pesanan Terbaru (5 terbaru)
$stmtRecentOrders = $pdo->query(
    'SELECT o.id, o.invoice_code, o.shipping_recipient, o.total_amount, o.order_status, o.payment_method, o.created_at
     FROM orders o
     ORDER BY o.created_at DESC
     LIMIT 5'
);
$recentOrders = $stmtRecentOrders->fetchAll();

// Distribusi Kategori Produk
$stmtCatDist = $pdo->query(
    'SELECT c.id, c.name, c.slug, COUNT(p.id) AS item_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.status = "aktif"
     GROUP BY c.id, c.name, c.slug
     ORDER BY item_count DESC, c.sort_order ASC'
);
$categoryDist = $stmtCatDist->fetchAll();
$totalActiveItems = array_sum(array_map(static fn($r) => (int) $r['item_count'], $categoryDist));

$orderStatusBadge = static function (string $status): array {
    return match ($status) {
        'menunggu_konfirmasi' => ['Menunggu', 'bg-warning-subtle text-dark'],
        'diproses'            => ['Diproses', 'bg-info-subtle text-dark'],
        'dikirim'             => ['Dikirim', 'bg-primary-subtle text-primary'],
        'selesai'             => ['Selesai', 'bg-success-subtle text-success'],
        'dibatalkan'          => ['Batal', 'bg-danger-subtle text-danger'],
        default               => [ucfirst($status), 'bg-light text-secondary'],
    };
};

$flash     = get_flash();
$pageTitle = 'Dashboard Admin - ' . STORE_NAME;
$activeAdminNav = 'dashboard';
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

<!-- Topbar Admin -->
<header class="sticky-top bg-white border-bottom shadow-2xs">
    <nav class="navbar navbar-expand-lg py-3">
        <div class="container-fluid px-lg-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="dashboard.php">
                <span class="bg-primary text-white fw-bold rounded-2 px-2 py-1">
                    <i class="bi bi-shield-lock"></i>
                </span>
                <span class="lh-1">
                    <span class="fw-bold text-primary d-block fs-6">Admin Panel</span>
                    <span class="text-secondary fw-semibold" style="font-size: 0.72rem;"><?= htmlspecialchars(STORE_NAME) ?></span>
                </span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavbar">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 text-secondary" href="produk.php">
                            <i class="bi bi-box-seam me-1"></i> Produk
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 text-secondary" href="kategori.php">
                            <i class="bi bi-tags me-1"></i> Kategori
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 text-secondary" href="pesanan.php">
                            <i class="bi bi-receipt me-1"></i> Pesanan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 text-secondary" href="laporan.php">
                            <i class="bi bi-bar-chart-line me-1"></i> Laporan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-3 text-secondary" href="pengaturan-toko.php">
                            <i class="bi bi-gear me-1"></i> Info Toko
                        </a>
                    </li>
                </ul>

                <div class="d-flex align-items-center gap-2">
                    <?php if ($lowStockCount > 0): ?>
                        <a href="produk.php?filter_stock=low"
                           class="btn btn-warning-subtle border border-warning-subtle text-dark btn-sm rounded-pill px-3 fw-semibold"
                           title="Ada produk dengan stok menipis">
                            <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                            Stok Menipis (<?= $lowStockCount ?>)
                        </a>
                    <?php endif; ?>
                    <a href="../index.php" class="btn btn-outline-secondary btn-sm" title="Lihat Website Toko">
                        <i class="bi bi-globe me-1"></i> Web Toko
                    </a>
                    <a href="../logout.php" class="btn btn-outline-danger btn-sm fw-semibold">
                        <i class="bi bi-box-arrow-right me-1"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4">
    <div class="container-fluid px-lg-4">

        <!-- Header Sambutan -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Selamat Datang, Admin!</h1>
                <p class="small text-muted mb-0">Kelola katalog, stok, pesanan, laporan pendapatan, dan informasi <?= htmlspecialchars(STORE_NAME) ?></p>
            </div>
            <div class="d-flex gap-2">
                <a href="produk.php" class="btn btn-primary btn-sm px-3 fw-semibold">
                    <i class="bi bi-plus-lg me-1"></i> Kelola Produk
                </a>
                <a href="pesanan.php" class="btn btn-outline-primary btn-sm px-3 fw-semibold">
                    <i class="bi bi-list-check me-1"></i> Kelola Pesanan
                </a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Peringatan Stok Menipis (Banner Alert) -->
        <?php if ($lowStockCount > 0): ?>
            <div class="alert alert-warning border-warning-subtle bg-warning-subtle text-dark rounded-4 p-3 px-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-2xs" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5 text-warning"></i>
                    <div class="small">
                        <strong>Peringatan Stok Menipis!</strong> Terdapat <strong><?= $lowStockCount ?></strong> produk aktif yang stoknya berada pada atau di bawah batas minimum.
                    </div>
                </div>
                <a href="produk.php?filter_stock=low" class="btn btn-warning btn-sm fw-semibold text-dark">
                    Restock Sekarang <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
        <?php endif; ?>

        <!-- 4 Kartu KPI -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="small text-muted fw-semibold text-uppercase mb-1">Total Produk</div>
                            <div class="h3 fw-bold text-dark mb-1"><?= number_format($totalProducts, 0, ',', '.') ?></div>
                            <small class="text-secondary">Produk aktif di katalog</small>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-3">
                            <i class="bi bi-box-seam fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="small text-muted fw-semibold text-uppercase mb-1">Pesanan Masuk</div>
                            <div class="h3 fw-bold text-dark mb-1"><?= number_format($totalOrders, 0, ',', '.') ?></div>
                            <small class="text-secondary">Seluruh transaksi pelanggan</small>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-3">
                            <i class="bi bi-cart-check fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="small text-muted fw-semibold text-uppercase mb-1">Pelanggan</div>
                            <div class="h3 fw-bold text-dark mb-1"><?= number_format($totalUsers, 0, ',', '.') ?></div>
                            <small class="text-secondary">Akun pelanggan terdaftar</small>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-3">
                            <i class="bi bi-people fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="small text-muted fw-semibold text-uppercase mb-1">Omzet / Pendapatan</div>
                            <div class="h4 fw-bold text-primary mb-1"><?= format_rupiah($totalRevenue) ?></div>
                            <small class="text-secondary">Akumulasi pesanan aktif &amp; selesai</small>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-3">
                            <i class="bi bi-cash-stack fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Baris Tengah: Daftar Stok Menipis & Pesanan Terbaru -->
        <div class="row g-4 mb-4">
            <!-- Panel Stok Menipis -->
            <div class="col-lg-5">
                <div class="card border rounded-4 bg-white shadow-2xs h-100">
                    <div class="card-header bg-white border-bottom p-4 d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold text-dark mb-0">
                            <i class="bi bi-exclamation-triangle text-warning me-2"></i>Peringatan Stok Menipis
                        </h2>
                        <a href="produk.php?filter_stock=low" class="small text-decoration-none fw-semibold text-primary">
                            Lihat Semua <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                    <div class="card-body p-3">
                        <?php if (empty($lowStockProducts)): ?>
                            <div class="text-center py-5 text-muted small">
                                <i class="bi bi-check-circle text-success fs-2 d-block mb-2"></i>
                                Semua stok produk berada di atas batas minimum.
                            </div>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                                <?php foreach (array_slice($lowStockProducts, 0, 5) as $lp): ?>
                                    <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center gap-2">
                                        <div>
                                            <div class="fw-bold text-dark small"><?= htmlspecialchars($lp['name']) ?></div>
                                            <div class="text-muted" style="font-size: 0.78rem;">
                                                SKU: <?= htmlspecialchars($lp['sku']) ?> &bull; Min: <?= (int) $lp['min_stock'] ?> <?= htmlspecialchars($lp['unit']) ?>
                                            </div>
                                        </div>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 fw-bold text-nowrap">
                                            <?= (int) $lp['stock'] ?> <?= htmlspecialchars($lp['unit']) ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center small">
                                <span class="text-muted"><?= $lowStockCount ?> produk di bawah batas minimum</span>
                                <a href="produk.php?filter_stock=low" class="btn btn-primary btn-sm fw-semibold px-3">
                                    Restock
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Panel Pesanan Terbaru -->
            <div class="col-lg-7">
                <div class="card border rounded-4 bg-white shadow-2xs h-100">
                    <div class="card-header bg-white border-bottom p-4 d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold text-dark mb-0">
                            <i class="bi bi-clock-history text-primary me-2"></i>Pesanan Terbaru
                        </h2>
                        <a href="pesanan.php" class="small text-decoration-none fw-semibold text-primary">
                            Kelola Semua Pesanan <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="bg-light text-secondary">
                                <tr>
                                    <th class="ps-4 py-3">ID Pesanan</th>
                                    <th class="py-3">Pelanggan</th>
                                    <th class="py-3">Tanggal</th>
                                    <th class="py-3 text-end">Total</th>
                                    <th class="pe-4 py-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentOrders)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-5 text-muted">Belum ada pesanan masuk.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentOrders as $ro): ?>
                                        <?php [$stLabel, $stClass] = $orderStatusBadge((string) $ro['order_status']); ?>
                                        <tr>
                                            <td class="ps-4 py-3 fw-bold text-dark">#<?= htmlspecialchars($ro['invoice_code']) ?></td>
                                            <td class="py-3"><?= htmlspecialchars($ro['shipping_recipient']) ?></td>
                                            <td class="py-3 text-muted"><?= date('d M Y, H:i', strtotime((string) $ro['created_at'])) ?></td>
                                            <td class="py-3 text-end fw-semibold text-dark"><?= format_rupiah((float) $ro['total_amount']) ?></td>
                                            <td class="pe-4 py-3 text-center">
                                                <span class="badge rounded-pill px-2 py-1 <?= $stClass ?>">
                                                    <?= htmlspecialchars($stLabel) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Distribusi Kategori Produk -->
        <div class="card border rounded-4 bg-white shadow-2xs p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold text-dark mb-0">
                    <i class="bi bi-pie-chart text-primary me-2"></i>Distribusi Kategori Produk
                </h2>
                <a href="kategori.php" class="small text-decoration-none fw-semibold text-primary">
                    Kelola Kategori <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="row g-3">
                <?php foreach ($categoryDist as $cd): ?>
                    <?php
                    $cnt = (int) $cd['item_count'];
                    $pct = $totalActiveItems > 0 ? round(($cnt / $totalActiveItems) * 100, 1) : 0;
                    ?>
                    <div class="col-md-6 col-xl-3">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="d-flex justify-content-between align-items-center mb-1 small">
                                <span class="fw-bold text-dark"><?= htmlspecialchars($cd['name']) ?></span>
                                <span class="fw-semibold text-primary"><?= $pct ?>%</span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-primary" role="progressbar" style="width: <?= $pct ?>%;"></div>
                            </div>
                            <div class="text-muted" style="font-size: 0.78rem;"><?= $cnt ?> produk aktif</div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

    </div>
</main>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container-fluid px-lg-4 d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <span>&copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?> &bull; Admin Panel</span>
        <span>Hak Akses: Administrator</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>