<?php
require_once __DIR__ . '/../config/auth.php';
require_role('pelanggan');

$pdo    = get_db();
$userId = (int) $_SESSION['user_id'];

// Tangani pembatalan pesanan pelanggan sesuai ketentuan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'cancel_order') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: pesanan.php');
        exit;
    }

    $orderId = (int) ($_POST['order_id'] ?? 0);
    $reason  = trim((string) ($_POST['cancel_reason'] ?? 'Dibatalkan oleh pelanggan'));

    if ($orderId <= 0) {
        set_flash('danger', 'ID pesanan tidak valid.');
        header('Location: pesanan.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmtOrd = $pdo->prepare(
            'SELECT id, invoice_code, order_status
             FROM orders
             WHERE id = :oid AND user_id = :uid
             FOR UPDATE'
        );
        $stmtOrd->execute([':oid' => $orderId, ':uid' => $userId]);
        $order = $stmtOrd->fetch();

        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        // Ketentuan pembatalan: hanya boleh dibatalkan selama belum dikirim atau selesai
        $cancellableStatuses = ['menunggu_konfirmasi', 'diproses'];
        if (!in_array($order['order_status'], $cancellableStatuses, true)) {
            throw new RuntimeException(
                'Pesanan #' . $order['invoice_code'] . ' tidak dapat dibatalkan karena statusnya sudah "' . str_replace('_', ' ', $order['order_status']) . '".'
            );
        }

        // Kembalikan stok produk yang dipesan
        $stmtItems = $pdo->prepare('SELECT product_id, qty FROM order_items WHERE order_id = :oid');
        $stmtItems->execute([':oid' => $orderId]);
        $items = $stmtItems->fetchAll();

        $stmtRestore = $pdo->prepare('UPDATE products SET stock = stock + :qty WHERE id = :pid');
        foreach ($items as $item) {
            $stmtRestore->execute([
                ':qty' => (int) $item['qty'],
                ':pid' => (int) $item['product_id'],
            ]);
        }

        $stmtCancel = $pdo->prepare(
            'UPDATE orders
             SET order_status = "dibatalkan",
                 cancel_reason = :reason,
                 cancelled_by = "pelanggan"
             WHERE id = :oid AND user_id = :uid'
        );
        $stmtCancel->execute([
            ':reason' => $reason !== '' ? mb_substr($reason, 0, 250) : 'Dibatalkan oleh pelanggan',
            ':oid'    => $orderId,
            ':uid'    => $userId,
        ]);

        $pdo->commit();
        set_flash('success', 'Pesanan #' . $order['invoice_code'] . ' berhasil dibatalkan dan stok produk telah dikembalikan.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal membatalkan pesanan.');
    }

    header('Location: pesanan.php');
    exit;
}

// Tangani upload bukti pembayaran pelanggan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'upload_proof') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: pesanan.php');
        exit;
    }

    $orderId     = (int) ($_POST['order_id'] ?? 0);
    $newFilePath = null;
    $oldFilePath = null;

    try {
        if ($orderId <= 0) {
            throw new RuntimeException('ID pesanan tidak valid.');
        }

        // --- Validasi file (di sisi server) ---
        $file = $_FILES['proof'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Pilih file bukti pembayaran terlebih dahulu.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new RuntimeException('Ukuran file terlalu besar. Maksimal 2 MB.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Upload gagal. Silakan coba lagi.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new RuntimeException('Ukuran file terlalu besar. Maksimal 2 MB.');
        }

        $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset($allowedMime[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new RuntimeException('Format file harus gambar JPG, PNG, atau WEBP.');
        }

        $pdo->beginTransaction();

        $stmtOrd = $pdo->prepare(
            'SELECT id, invoice_code, order_status, payment_method, payment_proof
             FROM orders
             WHERE id = :oid AND user_id = :uid
             FOR UPDATE'
        );
        $stmtOrd->execute([':oid' => $orderId, ':uid' => $userId]);
        $order = $stmtOrd->fetch();

        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }
        if ($order['order_status'] !== 'menunggu_konfirmasi') {
            throw new RuntimeException('Bukti pembayaran hanya bisa diunggah saat pesanan berstatus Menunggu Konfirmasi.');
        }
        if ($order['payment_method'] === 'cash') {
            throw new RuntimeException('Pesanan dengan metode Cash tidak memerlukan bukti pembayaran.');
        }

        // Simpan di folder uploads (nama file diacak)
        $dir = dirname(__DIR__) . '/uploads/payment_proofs';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new RuntimeException('Folder penyimpanan tidak dapat dibuat.');
        }

        $filename    = $order['invoice_code'] . '-' . bin2hex(random_bytes(8)) . '.' . $allowedMime[$mime];
        $newFilePath = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $newFilePath)) {
            $newFilePath = null;
            throw new RuntimeException('Gagal menyimpan file. Silakan coba lagi.');
        }

        if (!empty($order['payment_proof'])) {
            $oldFilePath = $dir . '/' . basename((string) $order['payment_proof']);
        }

        $stmtUp = $pdo->prepare(
            'UPDATE orders
             SET payment_proof = :proof,
                 payment_proof_uploaded_at = NOW(),
                 payment_verification = "menunggu_verifikasi",
                 payment_reject_reason = NULL
             WHERE id = :oid AND user_id = :uid'
        );
        $stmtUp->execute([':proof' => $filename, ':oid' => $orderId, ':uid' => $userId]);

        $pdo->commit();

        if ($oldFilePath !== null && is_file($oldFilePath)) {
            @unlink($oldFilePath);
        }
        set_flash('success', 'Bukti pembayaran pesanan #' . $order['invoice_code'] . ' berhasil dikirim dan menunggu verifikasi admin.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newFilePath !== null && is_file($newFilePath)) {
            @unlink($newFilePath);
        }
        set_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal mengunggah bukti pembayaran.');
    }

    header('Location: pesanan.php');
    exit;
}

// Tangani pengiriman penilaian (testimoni) produk
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'submit_review') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: pesanan.php?status=selesai');
        exit;
    }

    $orderItemId = (int) ($_POST['order_item_id'] ?? 0);
    $rating      = (int) ($_POST['rating'] ?? 0);
    $comment     = trim((string) ($_POST['comment'] ?? ''));

    try {
        if ($orderItemId <= 0) {
            throw new RuntimeException('Item pesanan tidak valid.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new RuntimeException('Pilih rating bintang 1 sampai 5.');
        }
        $comment = mb_substr($comment, 0, 500);

        // Pastikan item milik pelanggan ini & pesanannya sudah selesai
        $stmtChk = $pdo->prepare(
            'SELECT oi.id, oi.product_id
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             WHERE oi.id = :iid AND o.user_id = :uid AND o.order_status = "selesai"
             LIMIT 1'
        );
        $stmtChk->execute([':iid' => $orderItemId, ':uid' => $userId]);
        $target = $stmtChk->fetch();
        if (!$target) {
            throw new RuntimeException('Anda hanya dapat menilai produk dari pesanan yang sudah selesai.');
        }

        $stmtDup = $pdo->prepare('SELECT id FROM product_reviews WHERE order_item_id = :iid LIMIT 1');
        $stmtDup->execute([':iid' => $orderItemId]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Produk ini sudah Anda nilai sebelumnya.');
        }

        $stmtIns = $pdo->prepare(
            'INSERT INTO product_reviews (product_id, user_id, order_item_id, rating, comment)
             VALUES (:pid, :uid, :iid, :rating, :comment)'
        );
        $stmtIns->execute([
            ':pid'     => (int) $target['product_id'],
            ':uid'     => $userId,
            ':iid'     => $orderItemId,
            ':rating'  => $rating,
            ':comment' => $comment !== '' ? $comment : null,
        ]);

        set_flash('success', 'Terima kasih! Penilaian Anda sudah dikirim dan tampil di halaman testimoni produk.');
    } catch (Throwable $e) {
        set_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal mengirim penilaian.');
    }

    header('Location: pesanan.php?status=selesai');
    exit;
}

// Filter status tab
$statusFilter = (string) ($_GET['status'] ?? 'semua');
$allowedTabs  = ['semua', 'menunggu_konfirmasi', 'diproses', 'dikirim', 'selesai', 'dibatalkan'];
if (!in_array($statusFilter, $allowedTabs, true)) {
    $statusFilter = 'semua';
}

$sqlOrders = 'SELECT * FROM orders WHERE user_id = :uid';
$params    = [':uid' => $userId];

if ($statusFilter !== 'semua') {
    $sqlOrders .= ' AND order_status = :status';
    $params[':status'] = $statusFilter;
}

$sqlOrders .= ' ORDER BY created_at DESC';
$stmtOrders = $pdo->prepare($sqlOrders);
$stmtOrders->execute($params);
$orders = $stmtOrders->fetchAll();

// Ambil item untuk tiap pesanan yang tampil
$orderItemsMap = [];
if (!empty($orders)) {
    $orderIds     = array_map(static fn($o) => (int) $o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmtOi       = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC");
    $stmtOi->execute($orderIds);
    foreach ($stmtOi->fetchAll() as $oi) {
        $orderItemsMap[(int) $oi['order_id']][] = $oi;
    }
}

// Penilaian yang sudah diberikan (per item pesanan)
$reviewedMap = [];
$allItemIds  = [];
foreach ($orderItemsMap as $list) {
    foreach ($list as $oi) {
        $allItemIds[] = (int) $oi['id'];
    }
}
if (!empty($allItemIds)) {
    $ph       = implode(',', array_fill(0, count($allItemIds), '?'));
    $stmtRv   = $pdo->prepare("SELECT order_item_id, rating FROM product_reviews WHERE order_item_id IN ($ph)");
    $stmtRv->execute($allItemIds);
    foreach ($stmtRv->fetchAll() as $rv) {
        $reviewedMap[(int) $rv['order_item_id']] = (int) $rv['rating'];
    }
}

$statusBadge = static function (string $status): array {
    return match ($status) {
        'menunggu_konfirmasi' => ['Menunggu Konfirmasi', 'bg-warning-subtle text-dark border border-warning-subtle'],
        'diproses'            => ['Diproses', 'bg-info-subtle text-dark border border-info-subtle'],
        'dikirim'             => ['Dikirim', 'bg-primary-subtle text-primary border border-primary-subtle'],
        'selesai'             => ['Selesai', 'bg-success-subtle text-success border border-success-subtle'],
        'dibatalkan'          => ['Dibatalkan', 'bg-danger-subtle text-danger border border-danger-subtle'],
        default               => [ucfirst($status), 'bg-light text-secondary border'],
    };
};

$paymentLabel = static function (string $method): string {
    return match ($method) {
        'cash'         => 'Cash (Bayar di Tempat / Toko)',
        'qris'         => 'QRIS',
        'transfer_bca' => 'Transfer BCA',
        default        => strtoupper($method),
    };
};

$flash       = get_flash();
$highlightId = trim((string) ($_GET['highlight'] ?? ''));
$pageTitle   = 'Pesanan Saya - ' . STORE_NAME;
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
        .star-rating { display: inline-flex; flex-direction: row-reverse; gap: .25rem; position: relative; }
        .star-rating input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .star-rating label { font-size: 2.1rem; line-height: 1; color: #cbd5e1; cursor: pointer; transition: color .15s; }
        .star-rating label:hover,
        .star-rating label:hover ~ label,
        .star-rating input:checked ~ label { color: #f59e0b; }
        .star-rating input:focus-visible + label { outline: 2px solid #1d4ed8; border-radius: 4px; }
    </style>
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
                <a href="akun.php" class="btn btn-outline-primary btn-sm fw-semibold">
                    <i class="bi bi-person me-1"></i> Akun Saya
                </a>
                <a href="../logout.php" class="btn btn-light border btn-sm text-danger fw-semibold" title="Logout">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4 py-lg-5">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">
                    <i class="bi bi-receipt-cutoff text-primary me-2"></i>Pesanan Saya
                </h1>
                <p class="small text-muted mb-0">
                    Pantau status transaksi, rincian material, dan kelola pembatalan pesanan sesuai ketentuan
                </p>
            </div>
            <a href="../katalog.php" class="btn btn-primary btn-sm px-3 fw-semibold">
                <i class="bi bi-plus-lg me-1"></i> Belanja Lagi
            </a>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Ketentuan Pembatalan -->
        <div class="alert alert-info bg-primary-subtle border-primary-subtle text-dark small rounded-3 mb-4">
            <i class="bi bi-info-circle-fill text-primary me-2"></i>
            <strong>Ketentuan Pembatalan Pesanan:</strong> Pesanan dapat dibatalkan selama statusnya masih
            <strong>Menunggu Konfirmasi</strong> atau <strong>Diproses</strong>. Pesanan yang sudah <strong>Dikirim</strong> atau <strong>Selesai</strong> tidak dapat dibatalkan.
        </div>

        <!-- Tab Filter Status -->
        <ul class="nav nav-pills gap-2 mb-4 overflow-auto flex-nowrap pb-1">
            <?php
            $tabs = [
                'semua'               => 'Semua',
                'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
                'diproses'            => 'Diproses',
                'dikirim'             => 'Dikirim',
                'selesai'             => 'Selesai',
                'dibatalkan'          => 'Dibatalkan',
            ];
            foreach ($tabs as $key => $label):
            ?>
                <li class="nav-item">
                    <a class="nav-link fw-semibold small text-nowrap <?= $statusFilter === $key ? 'active' : 'bg-white text-secondary border' ?>"
                       href="pesanan.php?status=<?= urlencode($key) ?>">
                        <?= htmlspecialchars($label) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if (empty($orders)): ?>
            <div class="card border rounded-4 bg-white p-5 text-center shadow-2xs">
                <i class="bi bi-bag-x display-4 text-secondary mb-3"></i>
                <h2 class="h5 fw-bold text-dark">Belum Ada Pesanan</h2>
                <p class="text-muted small mb-4">
                    Tidak ada riwayat pesanan pada kategori status yang dipilih.
                </p>
                <div>
                    <a href="../katalog.php" class="btn btn-primary px-4 fw-semibold">Mulai Belanja</a>
                </div>
            </div>
        <?php else: ?>
            <div class="d-grid gap-4">
                <?php foreach ($orders as $ord): ?>
                    <?php
                    [$badgeText, $badgeClass] = $statusBadge((string) $ord['order_status']);
                    $items = $orderItemsMap[(int) $ord['id']] ?? [];
                    $canCancel = in_array($ord['order_status'], ['menunggu_konfirmasi', 'diproses'], true);
                    $canUpload = $ord['order_status'] === 'menunggu_konfirmasi' && $ord['payment_method'] !== 'cash';
                    $hasProof  = !empty($ord['payment_proof']);
                    $verif     = (string) ($ord['payment_verification'] ?? 'belum_bayar');
                    $isHighlighted = ($highlightId !== '' && $highlightId === $ord['invoice_code']);
                    ?>
                    <div class="card border rounded-4 bg-white shadow-2xs overflow-hidden <?= $isHighlighted ? 'border-primary border-2' : '' ?>">
                        <div class="card-header bg-light border-bottom px-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <span class="fw-bold text-dark">#<?= htmlspecialchars($ord['invoice_code']) ?></span>
                                <span class="text-muted small ms-2">
                                    <i class="bi bi-calendar3 me-1"></i>
                                    <?= date('d M Y, H:i', strtotime((string) $ord['created_at'])) ?> WIB
                                </span>
                            </div>
                            <span class="badge rounded-pill px-3 py-2 fw-semibold <?= $badgeClass ?>">
                                <?= htmlspecialchars($badgeText) ?>
                            </span>
                        </div>

                        <div class="card-body p-4">
                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="small fw-bold text-secondary text-uppercase mb-2">Rincian Produk</div>
                                    <div class="d-grid gap-2">
                                        <?php foreach ($items as $it): ?>
                                            <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3 bg-light border">
                                                <div>
                                                    <div class="fw-semibold text-dark small"><?= htmlspecialchars($it['product_name']) ?></div>
                                                    <div class="text-muted" style="font-size: 0.78rem;">
                                                        SKU: <?= htmlspecialchars($it['product_sku']) ?> &bull;
                                                        <?= (int) $it['qty'] ?> x <?= format_rupiah((float) $it['unit_price']) ?>
                                                    </div>
                                                </div>
                                                <div class="text-end">
                                                    <div class="fw-semibold text-dark small">
                                                        <?= format_rupiah((float) $it['subtotal']) ?>
                                                    </div>
                                                    <?php if ($ord['order_status'] === 'selesai'): ?>
                                                        <?php $itemId = (int) $it['id']; ?>
                                                        <div class="mt-1">
                                                            <?php if (isset($reviewedMap[$itemId])): ?>
                                                                <a href="../testimoni.php?id=<?= (int) $it['product_id'] ?>"
                                                                   class="small text-decoration-none text-success fw-semibold">
                                                                    <i class="bi bi-star-fill text-warning"></i> Dinilai <?= $reviewedMap[$itemId] ?>/5
                                                                </a>
                                                            <?php else: ?>
                                                                <button type="button" class="btn btn-warning btn-sm py-0 px-2 fw-semibold"
                                                                        style="font-size: 0.78rem;"
                                                                        data-bs-toggle="modal" data-bs-target="#reviewModal"
                                                                        data-item-id="<?= $itemId ?>"
                                                                        data-product-name="<?= htmlspecialchars($it['product_name']) ?>">
                                                                    <i class="bi bi-star me-1"></i>Beri Nilai
                                                                </button>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="col-lg-5 border-lg-start">
                                    <div class="small fw-bold text-secondary text-uppercase mb-2">Pengiriman &amp; Pembayaran</div>
                                    <div class="small text-dark mb-1">
                                        <strong>Penerima:</strong> <?= htmlspecialchars($ord['shipping_recipient']) ?> (<?= htmlspecialchars($ord['shipping_phone']) ?>)
                                    </div>
                                    <div class="small text-secondary mb-2">
                                        <strong>Alamat:</strong> <?= htmlspecialchars($ord['shipping_address']) ?>, <?= htmlspecialchars($ord['shipping_city']) ?>
                                    </div>
                                    <div class="small text-dark mb-2">
                                        <strong>Pembayaran:</strong> <?= htmlspecialchars($paymentLabel((string) $ord['payment_method'])) ?>
                                    </div>

                                    <?php if ($ord['payment_method'] !== 'cash' && $ord['order_status'] !== 'dibatalkan' && ($hasProof || $canUpload)): ?>
                                        <div class="small mb-2">
                                            <strong>Bukti Bayar:</strong>
                                            <?php if ($verif === 'terverifikasi'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Terverifikasi</span>
                                            <?php elseif ($verif === 'ditolak'): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Ditolak</span>
                                            <?php elseif ($hasProof): ?>
                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle">Menunggu verifikasi</span>
                                            <?php else: ?>
                                                <span class="text-muted">Belum diunggah</span>
                                            <?php endif; ?>
                                            <?php if ($hasProof): ?>
                                                <a href="../uploads/payment_proofs/<?= rawurlencode((string) $ord['payment_proof']) ?>" target="_blank" rel="noopener" class="ms-1">Lihat bukti</a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($verif === 'ditolak' && !empty($ord['payment_reject_reason'])): ?>
                                            <div class="small text-danger bg-danger-subtle rounded-2 p-2 mb-2">
                                                <strong>Alasan ditolak:</strong> <?= htmlspecialchars($ord['payment_reject_reason']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if (!empty($ord['cancel_reason'])): ?>
                                        <div class="small text-danger bg-danger-subtle rounded-2 p-2 mb-2">
                                            <strong>Alasan Batal:</strong> <?= htmlspecialchars($ord['cancel_reason']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php
                                    $ordWeightKg   = (float) ($ord['total_weight_kg'] ?? 0);
                                    $ordWeightCost = (float) ($ord['shipping_weight_cost'] ?? 0);
                                    $ordShipTotal  = (float) $ord['shipping_cost'];
                                    $ordDistCost   = max(0.0, $ordShipTotal - $ordWeightCost);
                                    $ordDistKm     = $ord['shipping_distance_km'] ?? null;
                                    $ordIsPickup   = ($ord['delivery_method'] ?? 'delivery') === 'pickup';
                                    ?>
                                    <div class="pt-2 mt-2 border-top small">
                                        <div class="d-flex justify-content-between text-secondary mb-1">
                                            <span>Subtotal produk</span>
                                            <span><?= format_rupiah((float) $ord['subtotal']) ?></span>
                                        </div>
                                        <?php if ($ordIsPickup): ?>
                                            <div class="d-flex justify-content-between text-secondary mb-1">
                                                <span>Ongkos kirim (ambil di toko)</span>
                                                <span>Gratis</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="d-flex justify-content-between text-secondary mb-1">
                                                <span>Ongkos kirim jarak<?= $ordDistKm !== null ? ' (' . number_format((float) $ordDistKm, 1, ',', '.') . ' km)' : '' ?></span>
                                                <span><?= format_rupiah($ordDistCost) ?></span>
                                            </div>
                                            <?php if ($ordWeightCost > 0): ?>
                                                <div class="d-flex justify-content-between text-secondary mb-1">
                                                    <span>Biaya berat (<?= rtrim(rtrim(number_format($ordWeightKg, 2, ',', '.'), '0'), ',') ?> kg)</span>
                                                    <span><?= format_rupiah($ordWeightCost) ?></span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="pt-2 mt-2 border-top d-flex justify-content-between align-items-center">
                                        <span class="small text-muted">Total Tagihan (termasuk ongkir):</span>
                                        <span class="fs-5 fw-bold text-primary"><?= format_rupiah((float) $ord['total_amount']) ?></span>
                                    </div>
                                </div>
                            </div>

                            <?php if ($canCancel || $canUpload): ?>
                                <div class="mt-4 pt-3 border-top d-flex flex-wrap justify-content-end gap-2">
                                    <?php if ($canUpload): ?>
                                        <button type="button" class="btn btn-primary btn-sm fw-semibold"
                                                data-bs-toggle="modal" data-bs-target="#uploadModal<?= (int) $ord['id'] ?>">
                                            <i class="bi bi-upload me-1"></i> <?= $hasProof ? 'Ganti Bukti Bayar' : 'Upload Bukti Bayar' ?>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canCancel): ?>
                                        <button type="button" class="btn btn-outline-danger btn-sm fw-semibold"
                                                data-bs-toggle="modal" data-bs-target="#cancelModal<?= (int) $ord['id'] ?>">
                                            <i class="bi bi-x-circle me-1"></i> Batalkan Pesanan
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($canUpload): ?>
                                <!-- Modal Upload Bukti Pembayaran -->
                                <div class="modal fade" id="uploadModal<?= (int) $ord['id'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content rounded-4 border-0 shadow">
                                            <form action="pesanan.php" method="POST" enctype="multipart/form-data">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                <input type="hidden" name="form_action" value="upload_proof">
                                                <input type="hidden" name="order_id" value="<?= (int) $ord['id'] ?>">

                                                <div class="modal-header border-bottom">
                                                    <h5 class="modal-title fw-bold">Upload Bukti Pembayaran</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                                </div>

                                                <div class="modal-body">
                                                    <div class="small text-secondary mb-3">
                                                        Pesanan <strong>#<?= htmlspecialchars($ord['invoice_code']) ?></strong><br>
                                                        Metode: <?= htmlspecialchars($paymentLabel((string) $ord['payment_method'])) ?><br>
                                                        Total yang harus dibayar:
                                                        <strong class="text-primary"><?= format_rupiah((float) $ord['total_amount']) ?></strong>
                                                    </div>

                                                    <label class="form-label small fw-semibold">Foto / Screenshot Bukti Bayar</label>
                                                    <input type="file" name="proof" class="form-control proof-input"
                                                           accept="image/png,image/jpeg,image/webp"
                                                           data-preview="proofPreview<?= (int) $ord['id'] ?>" required>
                                                    <div class="form-text">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</div>

                                                    <img id="proofPreview<?= (int) $ord['id'] ?>" alt="Preview bukti pembayaran"
                                                         class="img-fluid rounded-3 border mt-3 d-none" style="max-height: 320px;">
                                                </div>

                                                <div class="modal-footer border-top">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" class="btn btn-primary fw-semibold">Kirim Bukti</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($canCancel): ?>
                                <!-- Modal Konfirmasi Batal Pesanan -->
                                <div class="modal fade" id="cancelModal<?= (int) $ord['id'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content rounded-4 border-0 shadow">
                                            <form action="pesanan.php" method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                <input type="hidden" name="form_action" value="cancel_order">
                                                <input type="hidden" name="order_id" value="<?= (int) $ord['id'] ?>">

                                                <div class="modal-header border-bottom">
                                                    <h5 class="modal-title fw-bold">Batalkan Pesanan #<?= htmlspecialchars($ord['invoice_code']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                                </div>

                                                <div class="modal-body">
                                                    <p class="small text-secondary mb-3">
                                                        Apakah Anda yakin ingin membatalkan pesanan ini? Stok material akan dikembalikan secara otomatis.
                                                    </p>
                                                    <label class="form-label small fw-semibold">Alasan Pembatalan</label>
                                                    <select name="cancel_reason" class="form-select">
                                                        <option value="Salah memilih jumlah / produk">Salah memilih jumlah / produk</option>
                                                        <option value="Perubahan jadwal proyek / pengiriman">Perubahan jadwal proyek / pengiriman</option>
                                                        <option value="Ingin mengganti metode pembayaran">Ingin mengganti metode pembayaran</option>
                                                        <option value="Dibatalkan atas permintaan pelanggan">Lainnya</option>
                                                    </select>
                                                </div>

                                                <div class="modal-footer border-top">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                                                    <button type="submit" class="btn btn-danger fw-semibold">Ya, Batalkan Pesanan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<footer class="text-white py-4 mt-auto" style="background-color: #0b2545;">
    <div class="container text-center small text-white-50">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?>. Semua Hak Dilindungi.
    </div>
</footer>

<!-- Modal Beri Nilai (dipakai bersama untuk semua item) -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="pesanan.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="form_action" value="submit_review">
                <input type="hidden" name="order_item_id" id="reviewItemId" value="">

                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold">Beri Nilai Produk</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="fw-semibold text-dark mb-3" id="reviewProductName"></div>

                    <label class="form-label small fw-semibold d-block">Rating</label>
                    <div class="star-rating mb-3" role="radiogroup" aria-label="Rating bintang">
                        <?php for ($s = 5; $s >= 1; $s--): ?>
                            <input type="radio" name="rating" id="star<?= $s ?>" value="<?= $s ?>" <?= $s === 5 ? 'required' : '' ?>>
                            <label for="star<?= $s ?>" title="<?= $s ?> bintang"><i class="bi bi-star-fill"></i></label>
                        <?php endfor; ?>
                    </div>

                    <label for="reviewComment" class="form-label small fw-semibold">Komentar (opsional)</label>
                    <textarea name="comment" id="reviewComment" class="form-control" rows="3" maxlength="500"
                              placeholder="Ceritakan kualitas produk, kesesuaian deskripsi, dan pengalaman Anda..."></textarea>
                    <div class="form-text">Penilaian Anda akan tampil untuk semua pengunjung. Nama Anda disamarkan.</div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Kirim Penilaian</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.proof-input').forEach(function (input) {
    input.addEventListener('change', function () {
        var img  = document.getElementById(input.dataset.preview);
        var file = input.files[0];
        if (!file) { img.classList.add('d-none'); return; }
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran file maksimal 2 MB.');
            input.value = '';
            img.classList.add('d-none');
            return;
        }
        img.src = URL.createObjectURL(file);
        img.classList.remove('d-none');
    });
});

var reviewModal = document.getElementById('reviewModal');
if (reviewModal) {
    reviewModal.addEventListener('show.bs.modal', function (e) {
        var btn = e.relatedTarget;
        if (!btn) { return; }
        document.getElementById('reviewItemId').value = btn.dataset.itemId || '';
        document.getElementById('reviewProductName').textContent = btn.dataset.productName || '';
        reviewModal.querySelectorAll('input[name="rating"]').forEach(function (r) { r.checked = false; });
        document.getElementById('reviewComment').value = '';
    });
}
</script>
</body>
</html>