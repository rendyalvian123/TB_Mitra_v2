<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

$defaultStart = date('Y-m-01');
$defaultEnd   = date('Y-m-d');

$startDate     = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['start_date'] ?? ''))
    ? (string) $_GET['start_date']
    : $defaultStart;
$endDate       = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['end_date'] ?? ''))
    ? (string) $_GET['end_date']
    : $defaultEnd;
$paymentFilter = (string) ($_GET['payment_method'] ?? 'semua');

$allowedPayments = ['semua', 'cash', 'qris', 'transfer_bca'];
if (!in_array($paymentFilter, $allowedPayments, true)) {
    $paymentFilter = 'semua';
}

$where  = [
    'o.order_status != "dibatalkan"',
    'DATE(o.created_at) >= :start_date',
    'DATE(o.created_at) <= :end_date',
];
$params = [
    ':start_date' => $startDate,
    ':end_date'   => $endDate,
];

if ($paymentFilter !== 'semua') {
    $where[] = 'o.payment_method = :pmethod';
    $params[':pmethod'] = $paymentFilter;
}

$whereSql = implode(' AND ', $where);

// Ringkasan KPI Laporan
$stmtSummary = $pdo->prepare(
    "SELECT
        COUNT(*) AS order_count,
        COALESCE(SUM(subtotal), 0) AS total_subtotal,
        COALESCE(SUM(shipping_cost), 0) AS total_shipping,
        COALESCE(SUM(total_amount), 0) AS total_revenue,
        COALESCE(SUM(CASE WHEN order_status = 'selesai' THEN total_amount ELSE 0 END), 0) AS completed_revenue
     FROM orders o
     WHERE $whereSql"
);
$stmtSummary->execute($params);
$summary = $stmtSummary->fetch() ?: [
    'order_count'       => 0,
    'total_subtotal'    => 0,
    'total_shipping'    => 0,
    'total_revenue'     => 0,
    'completed_revenue' => 0,
];

$orderCount   = (int) $summary['order_count'];
$totalRevenue = (float) $summary['total_revenue'];
$avgOrderVal  = $orderCount > 0 ? ($totalRevenue / $orderCount) : 0.0;

// Rekap Pendapatan per Metode Pembayaran
$stmtByPay = $pdo->prepare(
    "SELECT
        o.payment_method,
        COUNT(*) AS trx_count,
        COALESCE(SUM(o.total_amount), 0) AS amount_sum
     FROM orders o
     WHERE $whereSql
     GROUP BY o.payment_method
     ORDER BY amount_sum DESC"
);
$stmtByPay->execute($params);
$byPayment = $stmtByPay->fetchAll();

// Rekap Produk Terlaris dalam Periode
$stmtTopProducts = $pdo->prepare(
    "SELECT
        oi.product_sku,
        oi.product_name,
        COALESCE(SUM(oi.qty), 0) AS qty_sold,
        COALESCE(SUM(oi.subtotal), 0) AS sales_amount
     FROM order_items oi
     INNER JOIN orders o ON o.id = oi.order_id
     WHERE $whereSql
     GROUP BY oi.product_id, oi.product_sku, oi.product_name
     ORDER BY qty_sold DESC, sales_amount DESC
     LIMIT 8"
);
$stmtTopProducts->execute($params);
$topProducts = $stmtTopProducts->fetchAll();

// Daftar Transaksi Rinci
$stmtRows = $pdo->prepare(
    "SELECT
        o.invoice_code,
        o.created_at,
        o.shipping_recipient,
        o.shipping_phone,
        o.payment_method,
        o.payment_status,
        o.order_status,
        o.subtotal,
        o.shipping_cost,
        o.total_amount
     FROM orders o
     WHERE $whereSql
     ORDER BY o.created_at DESC"
);
$stmtRows->execute($params);
$reportRows = $stmtRows->fetchAll();

$paymentLabel = static function (string $method): string {
    return match ($method) {
        'cash'         => 'Cash',
        'qris'         => 'QRIS',
        'transfer_bca' => 'Transfer BCA',
        default        => strtoupper($method),
    };
};

// Ekspor ke CSV jika diminta (?export=csv)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-penjualan-' . $startDate . '-sd-' . $endDate . '.csv"');

    $out = fopen('php://output', 'w');
    if ($out !== false) {
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, [
            'Invoice',
            'Tanggal',
            'Pelanggan',
            'No. HP',
            'Metode Pembayaran',
            'Status Pembayaran',
            'Status Pesanan',
            'Subtotal',
            'Ongkir',
            'Total Pendapatan',
        ]);

        foreach ($reportRows as $r) {
            fputcsv($out, [
                $r['invoice_code'],
                $r['created_at'],
                $r['shipping_recipient'],
                $r['shipping_phone'],
                $paymentLabel((string) $r['payment_method']),
                $r['payment_status'],
                $r['order_status'],
                (float) $r['subtotal'],
                (float) $r['shipping_cost'],
                (float) $r['total_amount'],
            ]);
        }
        fclose($out);
    }
    exit;
}

$pageTitle = 'Laporan Penjualan & Pendapatan - Admin ' . STORE_NAME;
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
    <style>
        @media print {
            header, footer, .no-print { display: none !important; }
            body { background: #fff !important; }
            .card { box-shadow: none !important; }
        }
    </style>
</head>
<body class="bg-light text-dark d-flex flex-column min-vh-100">

<!-- Topbar Admin -->
<header class="sticky-top bg-white border-bottom shadow-2xs no-print">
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavRep">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavRep">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="produk.php"><i class="bi bi-box-seam me-1"></i> Produk</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="kategori.php"><i class="bi bi-tags me-1"></i> Kategori</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="pesanan.php"><i class="bi bi-receipt me-1"></i> Pesanan</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="laporan.php"><i class="bi bi-bar-chart-line me-1"></i> Laporan</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="pengaturan-toko.php"><i class="bi bi-gear me-1"></i> Info Toko</a></li>
                </ul>

                <div class="d-flex align-items-center gap-2">
                    <a href="../index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-globe me-1"></i> Web Toko</a>
                    <a href="../logout.php" class="btn btn-outline-danger btn-sm fw-semibold"><i class="bi bi-box-arrow-right me-1"></i> Logout</a>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4">
    <div class="container-fluid px-lg-4">

        <!-- Header Laporan -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Laporan Penjualan &amp; Pendapatan</h1>
                <p class="small text-muted mb-0">
                    Periode: <strong><?= date('d M Y', strtotime($startDate)) ?></strong> &ndash; <strong><?= date('d M Y', strtotime($endDate)) ?></strong>
                    (tidak termasuk pesanan dibatalkan)
                </p>
            </div>
            <div class="d-flex gap-2 no-print">
                <a href="laporan.php?start_date=<?= urlencode($startDate) ?>&end_date=<?= urlencode($endDate) ?>&payment_method=<?= urlencode($paymentFilter) ?>&export=csv"
                   class="btn btn-outline-primary btn-sm fw-semibold px-3">
                    <i class="bi bi-download me-1"></i> Ekspor CSV
                </a>
                <button type="button" onclick="window.print()" class="btn btn-primary btn-sm fw-semibold px-3">
                    <i class="bi bi-printer me-1"></i> Cetak Laporan
                </button>
            </div>
        </div>

        <!-- Filter Periode & Metode Pembayaran -->
        <div class="card border rounded-4 bg-white shadow-2xs p-3 mb-4 no-print">
            <form action="laporan.php" method="GET" class="row g-2 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Tanggal Mulai</label>
                    <input type="date" name="start_date" class="form-control form-control-sm"
                           value="<?= htmlspecialchars($startDate) ?>" required>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                    <input type="date" name="end_date" class="form-control form-control-sm"
                           value="<?= htmlspecialchars($endDate) ?>" required>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Metode Pembayaran</label>
                    <select name="payment_method" class="form-select form-select-sm">
                        <option value="semua" <?= $paymentFilter === 'semua' ? 'selected' : '' ?>>Semua Metode</option>
                        <option value="cash" <?= $paymentFilter === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="qris" <?= $paymentFilter === 'qris' ? 'selected' : '' ?>>QRIS</option>
                        <option value="transfer_bca" <?= $paymentFilter === 'transfer_bca' ? 'selected' : '' ?>>Transfer BCA</option>
                    </select>
                </div>
                <div class="col-sm-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold flex-grow-1">
                        <i class="bi bi-funnel me-1"></i> Terapkan
                    </button>
                    <a href="laporan.php" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>

        <!-- Kartu Ringkasan Pendapatan -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="small text-muted fw-semibold text-uppercase mb-1">Total Pendapatan</div>
                    <div class="h4 fw-bold text-primary mb-1"><?= format_rupiah($totalRevenue) ?></div>
                    <small class="text-secondary">Termasuk ongkos kirim periode terpilih</small>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="small text-muted fw-semibold text-uppercase mb-1">Pendapatan Selesai</div>
                    <div class="h4 fw-bold text-success mb-1"><?= format_rupiah((float) $summary['completed_revenue']) ?></div>
                    <small class="text-secondary">Pesanan berstatus selesai</small>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="small text-muted fw-semibold text-uppercase mb-1">Jumlah Pesanan</div>
                    <div class="h3 fw-bold text-dark mb-1"><?= number_format($orderCount, 0, ',', '.') ?></div>
                    <small class="text-secondary">Transaksi aktif &amp; selesai</small>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <div class="small text-muted fw-semibold text-uppercase mb-1">Rata-Rata / Pesanan</div>
                    <div class="h4 fw-bold text-dark mb-1"><?= format_rupiah($avgOrderVal) ?></div>
                    <small class="text-secondary">Nilai rata-rata per transaksi</small>
                </div>
            </div>
        </div>

        <!-- Rekap Metode Pembayaran & Produk Terlaris -->
        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <h2 class="h6 fw-bold text-dark mb-3">
                        <i class="bi bi-credit-card text-primary me-2"></i>Pendapatan per Metode Pembayaran
                    </h2>

                    <?php if (empty($byPayment)): ?>
                        <p class="small text-muted mb-0">Belum ada data transaksi pada periode ini.</p>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($byPayment as $bp): ?>
                                <?php
                                $amt = (float) $bp['amount_sum'];
                                $pct = $totalRevenue > 0 ? round(($amt / $totalRevenue) * 100, 1) : 0;
                                ?>
                                <div class="p-3 rounded-3 bg-light border">
                                    <div class="d-flex justify-content-between align-items-center small mb-1">
                                        <span class="fw-bold text-dark">
                                            <?= htmlspecialchars($paymentLabel((string) $bp['payment_method'])) ?>
                                            <span class="text-muted fw-normal">(<?= (int) $bp['trx_count'] ?> trx)</span>
                                        </span>
                                        <span class="fw-bold text-primary"><?= format_rupiah($amt) ?></span>
                                    </div>
                                    <div class="progress" style="height: 6px;">
                                        <div class="progress-bar bg-primary" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <div class="text-end text-muted mt-1" style="font-size: 0.75rem;"><?= $pct ?>%</div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 h-100">
                    <h2 class="h6 fw-bold text-dark mb-3">
                        <i class="bi bi-trophy text-primary me-2"></i>Produk Terlaris pada Periode
                    </h2>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="bg-light text-secondary">
                                <tr>
                                    <th class="py-2">SKU</th>
                                    <th class="py-2">Nama Produk</th>
                                    <th class="py-2 text-center">Terjual</th>
                                    <th class="py-2 text-end">Penjualan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($topProducts)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-muted">Belum ada data penjualan produk.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($topProducts as $tp): ?>
                                        <tr>
                                            <td class="py-2 text-secondary fw-semibold"><?= htmlspecialchars((string) $tp['product_sku']) ?></td>
                                            <td class="py-2 fw-bold text-dark"><?= htmlspecialchars((string) $tp['product_name']) ?></td>
                                            <td class="py-2 text-center fw-semibold"><?= (int) $tp['qty_sold'] ?></td>
                                            <td class="py-2 text-end fw-bold text-primary"><?= format_rupiah((float) $tp['sales_amount']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Rincian Transaksi -->
        <div class="card border rounded-4 bg-white shadow-2xs overflow-hidden">
            <div class="card-header bg-white border-bottom p-4">
                <h2 class="h6 fw-bold text-dark mb-0">Rincian Transaksi Penjualan</h2>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="bg-light text-secondary">
                        <tr>
                            <th class="ps-4 py-3">Invoice</th>
                            <th class="py-3">Tanggal</th>
                            <th class="py-3">Pelanggan</th>
                            <th class="py-3">Pembayaran</th>
                            <th class="py-3">Status</th>
                            <th class="pe-4 py-3 text-end">Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reportRows)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">Tidak ada transaksi pada rentang filter ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($reportRows as $rr): ?>
                                <tr>
                                    <td class="ps-4 py-3 fw-bold text-dark">#<?= htmlspecialchars((string) $rr['invoice_code']) ?></td>
                                    <td class="py-3 text-muted text-nowrap"><?= date('d M Y, H:i', strtotime((string) $rr['created_at'])) ?></td>
                                    <td class="py-3">
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars((string) $rr['shipping_recipient']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars((string) $rr['shipping_phone']) ?></div>
                                    </td>
                                    <td class="py-3">
                                        <span class="badge bg-light text-dark border">
                                            <?= htmlspecialchars($paymentLabel((string) $rr['payment_method'])) ?>
                                        </span>
                                    </td>
                                    <td class="py-3 text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', (string) $rr['order_status'])) ?></td>
                                    <td class="pe-4 py-3 text-end fw-bold text-primary text-nowrap">
                                        <?= format_rupiah((float) $rr['total_amount']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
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