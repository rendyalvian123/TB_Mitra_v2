<?php
require_once __DIR__ . '/../config/auth.php';
require_role('pelanggan');

$pdo    = get_db();
$userId = (int) $_SESSION['user_id'];

// Tangani pembaruan kuantitas atau penghapusan item via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: keranjang.php');
        exit;
    }

    $action    = (string) ($_POST['action'] ?? '');
    $productId = (int) ($_POST['product_id'] ?? 0);

    if ($productId > 0) {
        if ($action === 'remove') {
            $stmtDel = $pdo->prepare('DELETE FROM cart_items WHERE user_id = :uid AND product_id = :pid');
            $stmtDel->execute([':uid' => $userId, ':pid' => $productId]);
            refresh_cart_session($pdo, $userId);
            set_flash('info', 'Produk dihapus dari keranjang belanja.');
        } elseif (in_array($action, ['increase', 'decrease', 'set'], true)) {
            $stmtCur = $pdo->prepare(
                'SELECT ci.qty, p.stock, p.name, p.status
                 FROM cart_items ci
                 INNER JOIN products p ON p.id = ci.product_id
                 WHERE ci.user_id = :uid AND ci.product_id = :pid
                 LIMIT 1'
            );
            $stmtCur->execute([':uid' => $userId, ':pid' => $productId]);
            $row = $stmtCur->fetch();

            if ($row) {
                $currentQty = (int) $row['qty'];
                $maxStock   = (int) $row['stock'];

                $newQty = match ($action) {
                    'increase' => $currentQty + 1,
                    'decrease' => $currentQty - 1,
                    'set'      => (int) ($_POST['qty'] ?? $currentQty),
                };

                if ($newQty <= 0) {
                    $stmtDel = $pdo->prepare('DELETE FROM cart_items WHERE user_id = :uid AND product_id = :pid');
                    $stmtDel->execute([':uid' => $userId, ':pid' => $productId]);
                    set_flash('info', '"' . $row['name'] . '" dihapus dari keranjang.');
                } elseif ($maxStock <= 0 || $row['status'] !== 'aktif') {
                    $stmtDel = $pdo->prepare('DELETE FROM cart_items WHERE user_id = :uid AND product_id = :pid');
                    $stmtDel->execute([':uid' => $userId, ':pid' => $productId]);
                    set_flash('warning', 'Stok "' . $row['name'] . '" habis sehingga dikeluarkan dari keranjang.');
                } else {
                    if ($newQty > $maxStock) {
                        $newQty = $maxStock;
                        set_flash('warning', 'Jumlah maksimal untuk "' . $row['name'] . '" mengikuti sisa stok (' . $maxStock . ').');
                    }
                    $stmtUpd = $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE user_id = :uid AND product_id = :pid');
                    $stmtUpd->execute([':qty' => $newQty, ':uid' => $userId, ':pid' => $productId]);
                }

                refresh_cart_session($pdo, $userId);
            }
        }
    }

    header('Location: keranjang.php');
    exit;
}

// Ambil isi keranjang pelanggan beserta detail produk terkini
$stmtItems = $pdo->prepare(
    'SELECT ci.id AS cart_id, ci.qty,
            p.id AS product_id, p.sku, p.name, p.unit, p.price,
            p.wholesale_price, p.wholesale_min_qty, p.stock, p.image, p.status, p.weight_kg
     FROM cart_items ci
     INNER JOIN products p ON p.id = ci.product_id
     WHERE ci.user_id = :uid
     ORDER BY ci.created_at DESC'
);
$stmtItems->execute([':uid' => $userId]);
$cartRows = $stmtItems->fetchAll();

$cartItems    = [];
$totalQty     = 0;
$totalAmount  = 0.0;
$totalWeight  = 0.0;

// Tarif biaya berat (sama dengan checkout; bisa diubah lewat tabel store_settings)
$storeCfg       = $pdo->query('SELECT * FROM store_settings LIMIT 1')->fetch() ?: [];
$weightStepKg   = max(0.1, (float) ($storeCfg['weight_step_kg'] ?? 5));
$weightStepCost = (float) ($storeCfg['shipping_cost_per_weight_step'] ?? 15000);
$hasStockIssue = false;

foreach ($cartRows as $item) {
    $qty   = (int) $item['qty'];
    $stock = (int) $item['stock'];
    $isAvailable = ($item['status'] === 'aktif' && $stock > 0);

    if (!$isAvailable || $qty > $stock) {
        $hasStockIssue = true;
    }

    // Hitung harga satuan aktif (grosir vs eceran)
    $effectivePrice = (float) $item['price'];
    $isWholesale    = false;
    if (
        !empty($item['wholesale_price']) &&
        !empty($item['wholesale_min_qty']) &&
        $qty >= (int) $item['wholesale_min_qty']
    ) {
        $effectivePrice = (float) $item['wholesale_price'];
        $isWholesale    = true;
    }

    $subtotal = $effectivePrice * $qty;
    $totalQty += $qty;
    $totalAmount += $subtotal;
    $totalWeight += (float) ($item['weight_kg'] ?? 0) * $qty;

    $item['effective_price'] = $effectivePrice;
    $item['is_wholesale']    = $isWholesale;
    $item['subtotal']        = $subtotal;
    $item['is_available']    = $isAvailable;
    $cartItems[] = $item;
}

// Estimasi biaya berat (dibulatkan ke atas per kelipatan weight step)
$weightSteps       = $totalWeight > 0 ? (int) ceil(round($totalWeight / $weightStepKg, 6)) : 0;
$weightFeeEstimate = $weightSteps * $weightStepCost;
$fmtKg = static function (float $n): string {
    return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
};

$flash     = get_flash();
$pageTitle = 'Keranjang Belanja - ' . STORE_NAME;
$activeNav = '';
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

<!-- Header Pelanggan -->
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#custNavbar">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="custNavbar">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-3 fw-medium">
                    <li class="nav-item"><a class="nav-link text-secondary" href="../index.php">Beranda</a></li>
                    <li class="nav-item"><a class="nav-link text-secondary" href="../katalog.php">Katalog</a></li>
                    <li class="nav-item"><a class="nav-link text-secondary" href="../tentang-kami.php">Tentang Kami</a></li>
                    <li class="nav-item"><a class="nav-link text-secondary" href="../kontak.php">Kontak</a></li>
                </ul>

                <div class="d-flex align-items-center gap-3">
                    <a href="keranjang.php"
                       class="btn btn-primary-subtle border border-primary position-relative rounded-circle d-flex align-items-center justify-content-center"
                       style="width: 42px; height: 42px;" title="Keranjang Belanja">
                        <i class="bi bi-cart3 fs-5 text-primary"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-primary">
                            <?= (int) $totalQty ?>
                        </span>
                    </a>
                    <a href="akun.php"
                       class="btn btn-outline-primary rounded-circle d-flex align-items-center justify-content-center"
                       style="width: 42px; height: 42px;" title="Akun Saya">
                        <i class="bi bi-person fs-5"></i>
                    </a>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4 py-lg-5">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Keranjang Belanja</h1>
                <p class="small text-muted mb-0">
                    Total <strong><?= (int) $totalQty ?></strong> item siap diproses ke tahap pengiriman &amp; pembayaran
                </p>
            </div>
            <a href="../katalog.php" class="btn btn-outline-primary fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Lanjut Belanja
            </a>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>
            <div class="card border rounded-4 bg-white p-5 text-center shadow-2xs">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary"
                     style="width: 72px; height: 72px;">
                    <i class="bi bi-cart-x fs-1"></i>
                </div>
                <h2 class="h5 fw-bold text-dark">Keranjang Belanja Masih Kosong</h2>
                <p class="text-muted small mb-4">
                    Silakan pilih material bangunan atau alat listrik dari katalog kami terlebih dahulu.
                </p>
                <div>
                    <a href="../katalog.php" class="btn btn-primary px-4 fw-semibold">
                        Jelajahi Katalog Produk
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="card border rounded-4 bg-white shadow-2xs overflow-hidden">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="bg-light text-secondary small text-uppercase">
                            <tr>
                                <th class="ps-4 py-3">Produk</th>
                                <th class="py-3">Harga</th>
                                <th class="py-3 text-center" style="width: 170px;">Jumlah</th>
                                <th class="py-3 text-end">Subtotal</th>
                                <th class="pe-4 py-3 text-center" style="width: 70px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cartItems as $item): ?>
                                <?php
                                $imgSrc = !empty($item['image'])
                                    ? '../' . ltrim($item['image'], '/')
                                    : 'https://placehold.co/120x120/e2e8f0/1e3a8a?text=TB';
                                ?>
                                <tr>
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="<?= htmlspecialchars($imgSrc) ?>"
                                                 alt="<?= htmlspecialchars($item['name']) ?>"
                                                 class="rounded-3 border object-fit-cover bg-light"
                                                 style="width: 64px; height: 64px;"
                                                 onerror="this.src='https://placehold.co/120x120/e2e8f0/1e3a8a?text=TB'">
                                            <div>
                                                <a href="../produk-detail.php?id=<?= (int) $item['product_id'] ?>"
                                                   class="fw-bold text-dark text-decoration-none d-block">
                                                    <?= htmlspecialchars($item['name']) ?>
                                                </a>
                                                <div class="small text-muted">
                                                    SKU: <?= htmlspecialchars($item['sku']) ?> &bull; Satuan: <?= htmlspecialchars($item['unit']) ?>
                                                    <?php if ((float) $item['weight_kg'] > 0): ?>
                                                        &bull; Berat: <?= $fmtKg((float) $item['weight_kg']) ?> kg/<?= htmlspecialchars($item['unit']) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($item['is_wholesale']): ?>
                                                    <span class="badge bg-primary-subtle text-primary mt-1">Harga Grosir Aktif</span>
                                                <?php endif; ?>
                                                <?php if (!$item['is_available'] || (int) $item['qty'] > (int) $item['stock']): ?>
                                                    <span class="badge bg-danger-subtle text-danger mt-1">
                                                        Stok tersisa: <?= (int) $item['stock'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="py-3">
                                        <span class="fw-semibold text-dark">
                                            <?= format_rupiah($item['effective_price']) ?>
                                        </span>
                                        <?php if ($item['is_wholesale']): ?>
                                            <small class="text-muted text-decoration-line-through d-block">
                                                <?= format_rupiah((float) $item['price']) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td class="py-3">
                                        <div class="d-flex justify-content-center align-items-center gap-1">
                                            <form action="keranjang.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                                                <input type="hidden" name="action" value="decrease">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm px-2" title="Kurangi">
                                                    <i class="bi bi-dash"></i>
                                                </button>
                                            </form>

                                            <span class="px-3 py-1 border rounded-2 bg-light fw-semibold small">
                                                <?= (int) $item['qty'] ?>
                                            </span>

                                            <form action="keranjang.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                                                <input type="hidden" name="action" value="increase">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm px-2"
                                                        title="Tambah"
                                                        <?= (int) $item['qty'] >= (int) $item['stock'] ? 'disabled' : '' ?>>
                                                    <i class="bi bi-plus"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>

                                    <td class="py-3 text-end fw-bold text-primary">
                                        <?= format_rupiah($item['subtotal']) ?>
                                    </td>

                                    <td class="pe-4 py-3 text-center">
                                        <form action="keranjang.php" method="POST"
                                              onsubmit="return confirm('Hapus produk ini dari keranjang?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                            <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus item">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="bg-light p-4 border-top d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <span class="text-muted small d-block">Total Belanja (Belum termasuk ongkos kirim):</span>
                        <span class="fs-4 fw-bold text-dark"><?= format_rupiah($totalAmount) ?></span>
                        <?php if ($totalWeight > 0): ?>
                            <span class="small text-muted d-block mt-1">
                                <i class="bi bi-box-seam me-1"></i>Total berat: <strong><?= $fmtKg($totalWeight) ?> kg</strong>
                                &bull; biaya berat pengiriman <strong><?= format_rupiah($weightFeeEstimate) ?></strong>
                                (<?= format_rupiah($weightStepCost) ?> per <?= $fmtKg($weightStepKg) ?> kg).
                                Ongkir jarak dihitung di halaman checkout.
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="../katalog.php" class="btn btn-outline-secondary px-4">
                            Lanjut Belanja
                        </a>
                        <?php if ($hasStockIssue): ?>
                            <button type="button" class="btn btn-primary px-4 fw-semibold" disabled>
                                Sesuaikan Stok Item Terlebih Dahulu
                            </button>
                        <?php else: ?>
                            <a href="checkout.php" class="btn btn-primary px-4 fw-semibold">
                                Checkout <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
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