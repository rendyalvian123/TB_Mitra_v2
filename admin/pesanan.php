<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

$allowedOrderStatuses   = ['menunggu_konfirmasi', 'diproses', 'dikirim', 'selesai', 'dibatalkan'];
$allowedPaymentStatuses = ['belum_bayar', 'menunggu_verifikasi', 'lunas'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: pesanan.php');
        exit;
    }

    $action  = (string) ($_POST['action'] ?? '');
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if ($orderId > 0 && $action === 'update_order') {
        $newOrderStatus   = (string) ($_POST['order_status'] ?? '');
        $newPaymentStatus = (string) ($_POST['payment_status'] ?? '');
        $cancelReason     = trim((string) ($_POST['cancel_reason'] ?? 'Dibatalkan oleh admin toko'));

        if (!in_array($newOrderStatus, $allowedOrderStatuses, true) || !in_array($newPaymentStatus, $allowedPaymentStatuses, true)) {
            set_flash('danger', 'Pilihan status pesanan atau pembayaran tidak valid.');
            header('Location: pesanan.php?detail=' . $orderId);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtCur = $pdo->prepare('SELECT id, invoice_code, order_status FROM orders WHERE id = :oid FOR UPDATE');
            $stmtCur->execute([':oid' => $orderId]);
            $current = $stmtCur->fetch();

            if (!$current) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            // Jika berubah menjadi dibatalkan dari status aktif, kembalikan stok produk
            if ($newOrderStatus === 'dibatalkan' && $current['order_status'] !== 'dibatalkan') {
                $stmtItems = $pdo->prepare('SELECT product_id, qty FROM order_items WHERE order_id = :oid');
                $stmtItems->execute([':oid' => $orderId]);
                $stmtRestore = $pdo->prepare('UPDATE products SET stock = stock + :qty WHERE id = :pid');

                foreach ($stmtItems->fetchAll() as $it) {
                    $stmtRestore->execute([
                        ':qty' => (int) $it['qty'],
                        ':pid' => (int) $it['product_id'],
                    ]);
                }

                $stmtUpd = $pdo->prepare(
                    'UPDATE orders
                     SET order_status = :ostatus, payment_status = :pstatus,
                         cancel_reason = :reason, cancelled_by = "admin"
                     WHERE id = :oid'
                );
                $stmtUpd->execute([
                    ':ostatus' => $newOrderStatus,
                    ':pstatus' => $newPaymentStatus,
                    ':reason'  => $cancelReason !== '' ? mb_substr($cancelReason, 0, 250) : 'Dibatalkan oleh admin toko',
                    ':oid'     => $orderId,
                ]);
            } else {
                $stmtUpd = $pdo->prepare(
                    'UPDATE orders
                     SET order_status = :ostatus, payment_status = :pstatus
                     WHERE id = :oid'
                );
                $stmtUpd->execute([
                    ':ostatus' => $newOrderStatus,
                    ':pstatus' => $newPaymentStatus,
                    ':oid'     => $orderId,
                ]);
            }

            // Sinkronkan status verifikasi bukti bayar agar tampilan di halaman pelanggan ikut berubah
            if ($newPaymentStatus === 'lunas') {
                $pdo->prepare('UPDATE orders SET payment_verification = "terverifikasi", payment_reject_reason = NULL WHERE id = :oid AND payment_proof IS NOT NULL')
                    ->execute([':oid' => $orderId]);
            } elseif ($newPaymentStatus === 'menunggu_verifikasi') {
                $pdo->prepare('UPDATE orders SET payment_verification = "menunggu_verifikasi" WHERE id = :oid AND payment_proof IS NOT NULL')
                    ->execute([':oid' => $orderId]);
            }

            $pdo->commit();
            set_flash('success', 'Status pesanan #' . $current['invoice_code'] . ' berhasil diperbarui.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memperbarui pesanan.');
        }

        header('Location: pesanan.php?detail=' . $orderId);
        exit;
    }
}

$statusFilter = (string) ($_GET['status'] ?? 'semua');
if ($statusFilter !== 'semua' && !in_array($statusFilter, $allowedOrderStatuses, true)) {
    $statusFilter = 'semua';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$where  = ['1=1'];
$params = [];

if ($statusFilter !== 'semua') {
    $where[] = 'o.order_status = :status';
    $params[':status'] = $statusFilter;
}

if ($searchQuery !== '') {
    $where[] = '(o.invoice_code LIKE :q1 OR o.shipping_recipient LIKE :q2 OR o.shipping_phone LIKE :q3)';
    $like = '%' . $searchQuery . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$sqlOrders = 'SELECT o.*, u.email AS customer_email
              FROM orders o
              LEFT JOIN users u ON u.id = o.user_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY o.created_at DESC';

$stmtOrders = $pdo->prepare($sqlOrders);
$stmtOrders->execute($params);
$orders = $stmtOrders->fetchAll();

// Hitung pesanan aktif
$activeOrdersCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM orders WHERE order_status IN ("menunggu_konfirmasi", "diproses", "dikirim")'
)->fetchColumn();

// Tentukan pesanan yang tampil di panel Detail Pesanan kanan
$detailOrderId = isset($_GET['detail']) && ctype_digit((string) $_GET['detail'])
    ? (int) $_GET['detail']
    : (!empty($orders) ? (int) $orders[0]['id'] : 0);

$selectedOrder = null;
foreach ($orders as $o) {
    if ((int) $o['id'] === $detailOrderId) {
        $selectedOrder = $o;
        break;
    }
}
if ($selectedOrder === null && !empty($orders)) {
    $selectedOrder = $orders[0];
}

$selectedItems = [];
if ($selectedOrder) {
    $stmtOi = $pdo->prepare(
        'SELECT oi.*, p.weight_kg AS unit_weight
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = :oid
         ORDER BY oi.id ASC'
    );
    $stmtOi->execute([':oid' => (int) $selectedOrder['id']]);
    $selectedItems = $stmtOi->fetchAll();
}

// Bukti pembayaran yang diunggah pelanggan (disimpan di uploads/payment_proofs oleh pelanggan/pesanan.php)
$proofFile     = '';
$proofUrl      = '';
$proofVerif    = 'belum_bayar';
$proofIsActive = false;
if ($selectedOrder) {
    $proofFile = basename((string) ($selectedOrder['payment_proof'] ?? ''));
    if ($proofFile !== '' && is_file(dirname(__DIR__) . '/uploads/payment_proofs/' . $proofFile)) {
        $proofUrl = '../uploads/payment_proofs/' . rawurlencode($proofFile);
    }
    $proofVerif    = (string) ($selectedOrder['payment_verification'] ?? 'belum_bayar');
    $proofIsActive = $selectedOrder['payment_method'] !== 'cash' && $selectedOrder['order_status'] !== 'dibatalkan';
}

$statusBadge = static function (string $status): array {
    return match ($status) {
        'menunggu_konfirmasi' => ['Menunggu', 'bg-warning-subtle text-dark border border-warning-subtle'],
        'diproses'            => ['Diproses', 'bg-info-subtle text-dark border border-info-subtle'],
        'dikirim'             => ['Dikirim', 'bg-primary-subtle text-primary border border-primary-subtle'],
        'selesai'             => ['Selesai', 'bg-success-subtle text-success border border-success-subtle'],
        'dibatalkan'          => ['Dibatalkan', 'bg-danger-subtle text-danger border border-danger-subtle'],
        default               => [ucfirst($status), 'bg-light text-secondary border'],
    };
};

$paymentLabel = static function (string $method): string {
    return match ($method) {
        'cash'         => 'Cash',
        'qris'         => 'QRIS',
        'transfer_bca' => 'Transfer BCA',
        default        => strtoupper($method),
    };
};

$flash     = get_flash();
$pageTitle = 'Kelola Pesanan - Admin ' . STORE_NAME;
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavOrd">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavOrd">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="produk.php"><i class="bi bi-box-seam me-1"></i> Produk</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="kategori.php"><i class="bi bi-tags me-1"></i> Kategori</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="pesanan.php"><i class="bi bi-receipt me-1"></i> Pesanan</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="laporan.php"><i class="bi bi-bar-chart-line me-1"></i> Laporan</a></li>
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

        <!-- Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Kelola Pesanan</h1>
                <p class="small text-muted mb-0">
                    Kelola dan pantau semua transaksi pelanggan &bull;
                    <span class="fw-semibold text-primary">Pesanan Aktif: <?= $activeOrdersCount ?></span>
                </p>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Pencarian & Filter Status -->
        <div class="card border rounded-4 bg-white shadow-2xs p-3 mb-4">
            <form action="pesanan.php" method="GET" class="row g-2 align-items-center">
                <div class="col-md-6">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" class="form-control border-start-0"
                               placeholder="Cari ID Pesanan, Nama Pelanggan, atau No. HP..."
                               value="<?= htmlspecialchars($searchQuery) ?>">
                    </div>
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select" onchange="this.form.submit()">
                        <option value="semua" <?= $statusFilter === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                        <option value="menunggu_konfirmasi" <?= $statusFilter === 'menunggu_konfirmasi' ? 'selected' : '' ?>>Menunggu Konfirmasi</option>
                        <option value="diproses" <?= $statusFilter === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                        <option value="dikirim" <?= $statusFilter === 'dikirim' ? 'selected' : '' ?>>Dikirim</option>
                        <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                        <option value="dibatalkan" <?= $statusFilter === 'dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <a href="pesanan.php" class="btn btn-light border btn-sm py-2">Reset</a>
                </div>
            </form>
        </div>

        <div class="row g-4 align-items-start">
            <!-- Daftar Transaksi -->
            <div class="col-lg-8">
                <div class="card border rounded-4 bg-white shadow-2xs overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="bg-light text-secondary">
                                <tr>
                                    <th class="ps-4 py-3">ID Pesanan</th>
                                    <th class="py-3">Pelanggan</th>
                                    <th class="py-3">Tanggal</th>
                                    <th class="py-3">Metode</th>
                                    <th class="py-3 text-end">Total Tagihan</th>
                                    <th class="pe-4 py-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($orders)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">Tidak ada pesanan yang sesuai dengan filter.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($orders as $ord): ?>
                                        <?php
                                        [$stText, $stClass] = $statusBadge((string) $ord['order_status']);
                                        $isSel = ($selectedOrder && (int) $selectedOrder['id'] === (int) $ord['id']);
                                        ?>
                                        <tr class="<?= $isSel ? 'table-primary' : '' ?>">
                                            <td class="ps-4 py-3">
                                                <a href="pesanan.php?detail=<?= (int) $ord['id'] ?><?= $statusFilter !== 'semua' ? '&status=' . urlencode($statusFilter) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
                                                   class="fw-bold text-dark text-decoration-none">
                                                    #<?= htmlspecialchars((string) $ord['invoice_code']) ?>
                                                </a>
                                            </td>
                                            <td class="py-3">
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars((string) $ord['shipping_recipient']) ?></div>
                                                <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars((string) $ord['shipping_phone']) ?></div>
                                            </td>
                                            <td class="py-3 text-muted text-nowrap">
                                                <?= date('d M Y, H:i', strtotime((string) $ord['created_at'])) ?> WIB
                                            </td>
                                            <td class="py-3 text-nowrap">
                                                <span class="badge bg-light text-dark border">
                                                    <?= htmlspecialchars($paymentLabel((string) $ord['payment_method'])) ?>
                                                </span>
                                            </td>
                                            <td class="py-3 text-end fw-bold text-dark text-nowrap">
                                                <?= format_rupiah((float) $ord['total_amount']) ?>
                                            </td>
                                            <td class="pe-4 py-3 text-center text-nowrap">
                                                <span class="badge rounded-pill px-2 py-1 <?= $stClass ?>">
                                                    <?= htmlspecialchars($stText) ?>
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

            <!-- Panel Detail & Kelola Status Pesanan -->
            <div class="col-lg-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 sticky-lg-top" style="top: 88px;">
                    <h2 class="h6 fw-bold text-dark mb-3 pb-2 border-bottom">Detail Pesanan</h2>

                    <?php if ($selectedOrder): ?>
                        <?php [$selBadgeText, $selBadgeClass] = $statusBadge((string) $selectedOrder['order_status']); ?>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold text-primary">#<?= htmlspecialchars((string) $selectedOrder['invoice_code']) ?></span>
                            <span class="badge rounded-pill px-2 py-1 <?= $selBadgeClass ?>">
                                <?= htmlspecialchars($selBadgeText) ?>
                            </span>
                        </div>
                        <div class="small text-muted mb-3">
                            <?= date('d M Y, H:i', strtotime((string) $selectedOrder['created_at'])) ?> WIB
                        </div>

                        <div class="p-3 rounded-3 bg-light border small mb-3">
                            <div class="fw-bold text-dark mb-1">Data Pelanggan &amp; Pengiriman</div>
                            <div class="text-dark fw-semibold"><?= htmlspecialchars((string) $selectedOrder['shipping_recipient']) ?></div>
                            <div class="text-muted mb-2"><?= htmlspecialchars((string) $selectedOrder['shipping_phone']) ?></div>
                            <div class="text-secondary">
                                <?= htmlspecialchars((string) $selectedOrder['shipping_address']) ?>,
                                <?= htmlspecialchars((string) $selectedOrder['shipping_city']) ?>
                            </div>
                            <?php if (!empty($selectedOrder['notes'])): ?>
                                <div class="mt-2 pt-2 border-top text-secondary">
                                    <strong>Catatan:</strong> <?= htmlspecialchars((string) $selectedOrder['notes']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <div class="small fw-bold text-dark mb-2">Detail Produk</div>
                            <div class="d-grid gap-2 small">
                                <?php foreach ($selectedItems as $si): ?>
                                    <div class="d-flex justify-content-between align-items-center p-2 rounded-2 bg-light border">
                                        <div>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string) $si['product_name']) ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;">
                                                <?= htmlspecialchars((string) $si['product_sku']) ?> &times; <?= (int) $si['qty'] ?>
                                                <?php $siWeight = (float) ($si['unit_weight'] ?? 0) * (int) $si['qty']; ?>
                                                <?php if ($siWeight > 0): ?>
                                                    &bull; <?= rtrim(rtrim(number_format($siWeight, 2, ',', '.'), '0'), ',') ?> kg
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <span class="fw-semibold text-dark"><?= format_rupiah((float) $si['subtotal']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php
                        $selWeightKg   = (float) ($selectedOrder['total_weight_kg'] ?? 0);
                        $selWeightCost = (float) ($selectedOrder['shipping_weight_cost'] ?? 0);
                        $selShipTotal  = (float) ($selectedOrder['shipping_cost'] ?? 0);
                        $selDistCost   = max(0.0, $selShipTotal - $selWeightCost);
                        $selDistKm     = $selectedOrder['shipping_distance_km'] ?? null;
                        $selIsPickup   = ($selectedOrder['delivery_method'] ?? 'delivery') === 'pickup';
                        $selWeightText = $selWeightKg > 0 ? rtrim(rtrim(number_format($selWeightKg, 2, ',', '.'), '0'), ',') . ' kg' : '-';
                        ?>
                        <!-- Pengiriman, Berat & Rincian Ongkir (untuk persiapan armada) -->
                        <div class="mb-3">
                            <div class="small fw-bold text-dark mb-2">Pengiriman &amp; Berat</div>
                            <div class="p-2 rounded-2 bg-light border small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Metode</span>
                                    <span class="fw-semibold text-dark">
                                        <?= $selIsPickup ? 'Ambil di toko' : 'Dikirim' ?>
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Total berat muatan</span>
                                    <span class="fw-bold text-dark"><?= htmlspecialchars($selWeightText) ?></span>
                                </div>
                                <?php if (!$selIsPickup): ?>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">Jarak pengantaran</span>
                                        <span class="fw-semibold text-dark">
                                            <?= $selDistKm !== null ? number_format((float) $selDistKm, 1, ',', '.') . ' km' : '-' ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <div class="border-top mt-2 pt-2">
                                    <div class="d-flex justify-content-between text-secondary mb-1">
                                        <span>Subtotal produk</span>
                                        <span><?= format_rupiah((float) $selectedOrder['subtotal']) ?></span>
                                    </div>
                                    <?php if ($selIsPickup): ?>
                                        <div class="d-flex justify-content-between text-secondary">
                                            <span>Ongkos kirim (ambil di toko)</span>
                                            <span>Gratis</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="d-flex justify-content-between text-secondary mb-1">
                                            <span>Ongkos kirim jarak<?= $selDistKm !== null ? ' (' . number_format((float) $selDistKm, 1, ',', '.') . ' km)' : '' ?></span>
                                            <span><?= format_rupiah($selDistCost) ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between text-secondary mb-1">
                                            <span>Biaya berat<?= $selWeightKg > 0 ? ' (' . htmlspecialchars($selWeightText) . ')' : '' ?></span>
                                            <span><?= format_rupiah($selWeightCost) ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between fw-semibold text-dark">
                                            <span>Total ongkos kirim</span>
                                            <span><?= format_rupiah($selShipTotal) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center py-2 mb-3 border-top border-bottom">
                            <span class="small fw-bold text-dark">Total Pesanan</span>
                            <span class="fs-6 fw-bold text-primary"><?= format_rupiah((float) $selectedOrder['total_amount']) ?></span>
                        </div>

                        <?php if ($proofIsActive): ?>
                            <!-- Bukti Pembayaran dari Pelanggan -->
                            <div class="mb-3 small">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <strong class="text-dark">Bukti Bayar:</strong>
                                    <?php if ($proofVerif === 'terverifikasi'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Terverifikasi</span>
                                    <?php elseif ($proofVerif === 'ditolak'): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Ditolak</span>
                                    <?php elseif ($proofFile !== ''): ?>
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle">Menunggu verifikasi</span>
                                    <?php else: ?>
                                        <span class="text-muted">Belum diunggah</span>
                                    <?php endif; ?>
                                    <?php if ($proofUrl !== ''): ?>
                                        <a href="#" data-bs-toggle="modal" data-bs-target="#proofModal">Lihat bukti</a>
                                    <?php elseif ($proofFile !== ''): ?>
                                        <span class="text-danger">(file tidak ditemukan)</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($proofUrl !== ''): ?>
                                    <a href="#" data-bs-toggle="modal" data-bs-target="#proofModal" class="d-inline-block mt-2">
                                        <img src="<?= htmlspecialchars($proofUrl) ?>" alt="Bukti pembayaran"
                                             class="rounded-2 border object-fit-cover" style="width: 96px; height: 96px;">
                                    </a>
                                    <?php if (!empty($selectedOrder['payment_proof_uploaded_at'])): ?>
                                        <div class="text-muted mt-1" style="font-size: 0.75rem;">
                                            Diunggah <?= date('d M Y, H:i', strtotime((string) $selectedOrder['payment_proof_uploaded_at'])) ?> WIB
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Form Update Status Pesanan & Pembayaran -->
                        <form action="pesanan.php" method="POST" class="d-grid gap-3">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_order">
                            <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id'] ?>">

                            <div>
                                <label class="form-label small fw-semibold">Status Pesanan</label>
                                <select name="order_status" class="form-select form-select-sm">
                                    <?php foreach ($allowedOrderStatuses as $stOpt): ?>
                                        <option value="<?= $stOpt ?>" <?= $selectedOrder['order_status'] === $stOpt ? 'selected' : '' ?>>
                                            <?= ucfirst(str_replace('_', ' ', $stOpt)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label small fw-semibold">Status Pembayaran (<?= htmlspecialchars($paymentLabel((string) $selectedOrder['payment_method'])) ?>)</label>
                                <select name="payment_status" class="form-select form-select-sm">
                                    <?php foreach ($allowedPaymentStatuses as $payOpt): ?>
                                        <option value="<?= $payOpt ?>" <?= $selectedOrder['payment_status'] === $payOpt ? 'selected' : '' ?>>
                                            <?= ucfirst(str_replace('_', ' ', $payOpt)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="form-label small fw-semibold">Catatan Pembatalan (jika dibatalkan)</label>
                                <input type="text" name="cancel_reason" class="form-control form-control-sm"
                                       placeholder="Opsional"
                                       value="<?= htmlspecialchars((string) ($selectedOrder['cancel_reason'] ?? '')) ?>">
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm fw-semibold py-2">
                                <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan Pesanan
                            </button>
                        </form>
                    <?php else: ?>
                        <p class="small text-muted mb-0">Pilih pesanan pada tabel untuk melihat dan mengelola detail transaksi.</p>
                    <?php endif; ?>
                </div>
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

<?php if ($selectedOrder && $proofUrl !== ''): ?>
<!-- Modal Lihat Bukti Pembayaran -->
<div class="modal fade" id="proofModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4">
            <div class="modal-header">
                <h5 class="modal-title fw-bold h6 mb-0">Bukti Pembayaran #<?= htmlspecialchars((string) $selectedOrder['invoice_code']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                <img src="<?= htmlspecialchars($proofUrl) ?>" alt="Bukti pembayaran" class="img-fluid rounded-2 border">
            </div>
            <div class="modal-footer">
                <a href="<?= htmlspecialchars($proofUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Buka di tab baru</a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>