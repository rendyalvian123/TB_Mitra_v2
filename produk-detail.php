<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/review-helpers.php';

$pdo = get_db();
$flash = get_flash();

$productId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
if ($productId <= 0) {
    header('Location: katalog.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT p.*, c.name AS category_name, c.slug AS category_slug
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE p.id = :id AND p.status = "aktif"
     LIMIT 1'
);
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('warning', 'Produk tidak ditemukan atau sudah tidak aktif.');
    header('Location: katalog.php');
    exit;
}

// Berat produk (mendukung nama kolom: weight / berat / weight_kg / berat_kg)
$weightRaw = null;
foreach (['weight', 'berat', 'weight_kg', 'berat_kg'] as $wcol) {
    if (isset($product[$wcol]) && $product[$wcol] !== '' && (float)$product[$wcol] > 0) {
        $weightRaw = (float)$product[$wcol];
        break;
    }
}
if ($weightRaw === null) {
    $weightText = '-';
} elseif ($weightRaw < 1) {
    $weightText = number_format($weightRaw * 1000, 0, ',', '.') . ' gram';
} else {
    $weightText = rtrim(rtrim(number_format($weightRaw, 2, ',', '.'), '0'), ',') . ' kg';
}

// Produk terkait di kategori yang sama
$stmtRelated = $pdo->prepare(
    'SELECT id, name, price, unit, stock, image
     FROM products
     WHERE category_id = :cat_id AND id != :id AND status = "aktif"
     ORDER BY id DESC
     LIMIT 4'
);
$stmtRelated->execute([
    ':cat_id' => (int) $product['category_id'],
    ':id'     => (int) $product['id'],
]);
$relatedProducts = $stmtRelated->fetchAll();

// Ringkasan testimoni + 3 testimoni terbaru
$stmtRs = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM product_reviews WHERE product_id = :pid');
$stmtRs->execute([':pid' => $productId]);
$reviewSummary = $stmtRs->fetch();
$reviewCount   = (int) $reviewSummary['total'];
$reviewAvg     = (float) $reviewSummary['avg_rating'];

$userNameCol = review_user_name_column($pdo);
$stmtRl = $pdo->prepare(
    'SELECT r.rating, r.comment, r.created_at, u.' . $userNameCol . ' AS reviewer_name
     FROM product_reviews r
     LEFT JOIN users u ON u.id = r.user_id
     WHERE r.product_id = :pid
     ORDER BY r.created_at DESC, r.id DESC
     LIMIT 3'
);
$stmtRl->execute([':pid' => $productId]);
$latestReviews = $stmtRl->fetchAll();

$stock = (int) $product['stock'];
$imgSrc = !empty($product['image']) ? $product['image'] : 'https://placehold.co/600x420/e2e8f0/1e3a8a?text=TB+Mitra';

$pageTitle = htmlspecialchars($product['name']) . ' - ' . STORE_NAME;
$activeNav = 'katalog';

require_once __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-lg-5 bg-light min-vh-75">
    <div class="container">

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show mb-4 shadow-2xs" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Beranda</a></li>
                <li class="breadcrumb-item"><a href="katalog.php" class="text-decoration-none">Katalog</a></li>
                <li class="breadcrumb-item">
                    <a href="katalog.php?kategori=<?= urlencode($product['category_slug']) ?>" class="text-decoration-none">
                        <?= htmlspecialchars($product['category_name']) ?>
                    </a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($product['name']) ?></li>
            </ol>
        </nav>

        <!-- Detail Utama Produk -->
        <div class="card border rounded-4 bg-white shadow-2xs p-4 p-lg-5 mb-5">
            <div class="row g-4 g-lg-5 align-items-start">
                <div class="col-lg-5">
                    <div class="bg-light rounded-4 p-4 border text-center">
                        <img src="<?= htmlspecialchars($imgSrc) ?>"
                             alt="<?= htmlspecialchars($product['name']) ?>"
                             class="img-fluid rounded-3 object-fit-cover w-100"
                             style="max-height: 360px;"
                             onerror="this.src='https://placehold.co/600x420/e2e8f0/1e3a8a?text=TB+Mitra'">
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2">
                            <?= htmlspecialchars($product['category_name']) ?>
                        </span>
                        <span class="badge bg-light text-secondary border px-3 py-2">
                            SKU: <?= htmlspecialchars($product['sku']) ?>
                        </span>
                        <?php if ($stock <= 0): ?>
                            <span class="badge bg-danger-subtle text-danger px-3 py-2">Stok Habis</span>
                        <?php elseif ($stock <= (int) $product['min_stock']): ?>
                            <span class="badge bg-warning-subtle text-dark px-3 py-2">Stok Terbatas (<?= $stock ?> <?= htmlspecialchars($product['unit']) ?>)</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success px-3 py-2">Stok Tersedia (<?= $stock ?> <?= htmlspecialchars($product['unit']) ?>)</span>
                        <?php endif; ?>
                    </div>

                    <h1 class="h3 fw-bold text-dark mb-2"><?= htmlspecialchars($product['name']) ?></h1>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
                        <?php if ($reviewCount > 0): ?>
                            <?= render_stars($reviewAvg) ?>
                            <strong class="text-dark"><?= number_format($reviewAvg, 1) ?></strong>
                            <span class="text-muted">(<?= $reviewCount ?> testimoni)</span>
                            <a href="testimoni.php?id=<?= (int) $product['id'] ?>" class="text-decoration-none fw-semibold">Lihat testimoni</a>
                        <?php else: ?>
                            <span class="text-muted">Belum ada testimoni</span>
                        <?php endif; ?>
                    </div>

                    <div class="p-3 rounded-3 bg-light border mb-4">
                        <div class="text-muted small">Harga Satuan</div>
                        <div class="fs-3 fw-bold text-primary">
                            <?= format_rupiah((float) $product['price']) ?>
                            <span class="fs-6 fw-normal text-secondary">/ <?= htmlspecialchars($product['unit']) ?></span>
                        </div>

                        <?php if (!empty($product['wholesale_price']) && !empty($product['wholesale_min_qty'])): ?>
                            <div class="mt-2 pt-2 border-top small text-secondary">
                                <i class="bi bi-tag-fill text-primary me-1"></i>
                                Harga Grosir: <strong><?= format_rupiah((float) $product['wholesale_price']) ?></strong> / <?= htmlspecialchars($product['unit']) ?>
                                (pembelian minimal <strong><?= (int) $product['wholesale_min_qty'] ?> <?= htmlspecialchars($product['unit']) ?></strong>)
                            </div>
                        <?php endif; ?>
                    </div>

                    <p class="text-secondary mb-4" style="line-height: 1.7;">
                        <?= nl2br(htmlspecialchars($product['description'] ?? 'Material bangunan berkualitas dari Toko Bangunan Mitra untuk kebutuhan proyek dan renovasi.')) ?>
                    </p>

                    <div class="row g-2 small text-secondary mb-4">
                        <div class="col-sm-6">
                            <div class="p-2 px-3 rounded-3 bg-light border">
                                <strong class="text-dark">Satuan Jual:</strong> <?= htmlspecialchars($product['unit']) ?>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="p-2 px-3 rounded-3 bg-light border">
                                <strong class="text-dark">Lokasi Rak:</strong> <?= htmlspecialchars($product['rack_code'] ?: 'Gudang Utama') ?>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="p-2 px-3 rounded-3 bg-light border">
                                <strong class="text-dark">Berat:</strong> <?= htmlspecialchars($weightText) ?>
                            </div>
                        </div>
                    </div>

                    <!-- Aksi Keranjang -->
                    <?php if ($stock <= 0): ?>
                        <button type="button" class="btn btn-secondary btn-lg px-4" disabled>
                            Stok Sedang Habis
                        </button>
                    <?php elseif (is_logged_in() && current_user_role() === 'pelanggan'): ?>
                        <form action="api/cart-add.php" method="POST" class="d-flex flex-wrap align-items-center gap-3 add-to-cart-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">

                            <div class="input-group" style="width: 145px;">
                                <button type="button" class="btn btn-outline-secondary qty-minus" aria-label="Kurangi jumlah">
                                    <i class="bi bi-dash"></i>
                                </button>
                                <input type="number" name="qty" class="form-control text-center fw-semibold qty-input"
                                       value="1" min="1" max="<?= $stock ?>">
                                <button type="button" class="btn btn-outline-secondary qty-plus" aria-label="Tambah jumlah">
                                    <i class="bi bi-plus"></i>
                                </button>
                            </div>

                            <button type="submit" class="btn btn-primary btn-lg px-4 fw-semibold">
                                <i class="bi bi-cart-plus me-2"></i>Tambah ke Keranjang
                            </button>

                            <button type="button" class="btn btn-outline-primary btn-lg px-4 fw-semibold tombol-beli-sekarang"
                                    data-product-id="<?= (int) $product['id'] ?>">
                                <i class="bi bi-lightning-charge-fill me-2"></i>Beli Sekarang
                            </button>
                        </form>
                    <?php elseif (is_logged_in() && current_user_role() === 'admin'): ?>
                        <a href="admin/produk.php?edit=<?= (int) $product['id'] ?>" class="btn btn-outline-primary btn-lg px-4 fw-semibold">
                            <i class="bi bi-pencil-square me-2"></i>Kelola Produk di Admin Panel
                        </a>
                    <?php else: ?>
                        <a href="login.php?redirect=<?= urlencode('katalog.php?add=' . (int) $product['id']) ?>"
                           class="btn btn-primary btn-lg px-4 fw-semibold">
                            <i class="bi bi-cart-plus me-2"></i>Tambah ke Keranjang
                        </a>
                        <a href="login.php?redirect=<?= urlencode('beli-sekarang.php?id=' . (int) $product['id'] . '&qty=1') ?>"
                           class="btn btn-outline-primary btn-lg px-4 fw-semibold ms-2">
                            <i class="bi bi-lightning-charge-fill me-2"></i>Beli Sekarang
                        </a>
                        <div class="form-text mt-2">
                            Login atau daftar akun untuk menambahkannya ke keranjang
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Testimoni Pembeli -->
        <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-5">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold text-dark mb-1">Testimoni Pembeli</h2>
                    <?php if ($reviewCount > 0): ?>
                        <div class="small">
                            <?= render_stars($reviewAvg) ?>
                            <strong class="ms-1"><?= number_format($reviewAvg, 1) ?></strong>
                            <span class="text-muted">dari <?= $reviewCount ?> testimoni</span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($reviewCount > 0): ?>
                    <a href="testimoni.php?id=<?= (int) $product['id'] ?>" class="btn btn-outline-primary btn-sm fw-semibold">
                        Lihat Semua Testimoni <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                <?php endif; ?>
            </div>

            <?php if (empty($latestReviews)): ?>
                <p class="text-muted small mb-0">
                    Belum ada testimoni. Pembeli yang pesanannya sudah selesai dapat memberi nilai dari halaman Pesanan Saya.
                </p>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($latestReviews as $rv): ?>
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <div class="small">
                                    <strong class="text-dark"><?= htmlspecialchars(mask_reviewer_name((string) ($rv['reviewer_name'] ?? ''))) ?></strong>
                                    <span class="ms-2"><?= render_stars((float) $rv['rating']) ?></span>
                                </div>
                                <span class="small text-muted"><?= date('d M Y', strtotime((string) $rv['created_at'])) ?></span>
                            </div>
                            <?php if (!empty($rv['comment'])): ?>
                                <p class="small text-secondary mb-0 mt-2"><?= nl2br(htmlspecialchars($rv['comment'])) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Produk Terkait -->
        <?php if (!empty($relatedProducts)): ?>
            <div>
                <h2 class="h5 fw-bold text-dark mb-3">Produk Lain di Kategori <?= htmlspecialchars($product['category_name']) ?></h2>
                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
                    <?php foreach ($relatedProducts as $rel): ?>
                        <?php $relImg = !empty($rel['image']) ? $rel['image'] : 'https://placehold.co/350x220/e2e8f0/1e3a8a?text=TB+Mitra'; ?>
                        <div class="col">
                            <div class="card h-100 border product-card bg-white rounded-4 overflow-hidden">
                                <a href="produk-detail.php?id=<?= (int) $rel['id'] ?>" class="d-block bg-light p-3 text-center">
                                    <img src="<?= htmlspecialchars($relImg) ?>"
                                         alt="<?= htmlspecialchars($rel['name']) ?>"
                                         class="img-fluid rounded-3 object-fit-cover w-100"
                                         style="height: 135px;"
                                         onerror="this.src='https://placehold.co/350x220/e2e8f0/1e3a8a?text=TB+Mitra'">
                                </a>
                                <div class="card-body p-3 d-flex flex-column">
                                    <h3 class="h6 fw-bold text-dark mb-1">
                                        <a href="produk-detail.php?id=<?= (int) $rel['id'] ?>" class="text-decoration-none text-dark">
                                            <?= htmlspecialchars($rel['name']) ?>
                                        </a>
                                    </h3>
                                    <p class="fw-bold text-primary small mb-0 mt-auto">
                                        <?= format_rupiah((float) $rel['price']) ?>
                                        <span class="text-muted fw-normal">/ <?= htmlspecialchars($rel['unit']) ?></span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const minusBtn = document.querySelector('.qty-minus');
    const plusBtn  = document.querySelector('.qty-plus');
    const qtyInput = document.querySelector('.qty-input');

    // Tombol "Beli Sekarang": kirim qty yang dipilih ke beli-sekarang.php
    const tombolBeliSekarang = document.querySelector('.tombol-beli-sekarang');
    if (tombolBeliSekarang && qtyInput) {
        tombolBeliSekarang.addEventListener('click', function () {
            const max = parseInt(qtyInput.getAttribute('max') || '999', 10);
            let qty = parseInt(qtyInput.value || '1', 10);
            if (isNaN(qty) || qty < 1) qty = 1;
            if (qty > max) qty = max;
            window.location.href = 'beli-sekarang.php?id=' + encodeURIComponent(tombolBeliSekarang.dataset.productId)
                                 + '&qty=' + qty;
        });
    }

    if (minusBtn && plusBtn && qtyInput) {
        const minVal = parseInt(qtyInput.getAttribute('min') || '1', 10);
        const maxVal = parseInt(qtyInput.getAttribute('max') || '999', 10);

        minusBtn.addEventListener('click', function () {
            const current = parseInt(qtyInput.value || '1', 10);
            if (current > minVal) qtyInput.value = current - 1;
        });

        plusBtn.addEventListener('click', function () {
            const current = parseInt(qtyInput.value || '1', 10);
            if (current < maxVal) qtyInput.value = current + 1;
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>