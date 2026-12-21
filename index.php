<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/review-helpers.php';

$pdo = get_db();

// Kategori diambil dari database (sama dengan katalog.php)
$categories = $pdo->query(
    'SELECT id, name, slug, icon FROM categories ORDER BY sort_order ASC, name ASC'
)->fetchAll();

$pillars = [
    ['icon' => 'bi-patch-check', 'title' => 'Produk Berkualitas', 'desc' => 'Menyediakan material bangunan dan alat listrik yang terjamin mutunya untuk proyek maupun rumah.'],
    ['icon' => 'bi-cash-coin', 'title' => 'Harga Terjangkau', 'desc' => 'Menawarkan pilihan harga grosir dan eceran yang kompetitif sesuai kebutuhan Anda.'],
    ['icon' => 'bi-headset', 'title' => 'Pelayanan Ramah', 'desc' => 'Tim siap membantu pelanggan memilih material dan menginformasikan ketersediaan barang.'],
    ['icon' => 'bi-grid-1x2', 'title' => 'Pilihan Produk Lengkap', 'desc' => 'Berbagai kebutuhan bahan bangunan dan alat listrik tersedia dalam satu tempat.'],
];
// Produk pilihan diambil dari database (sama dengan katalog.php)
// Hanya produk aktif & stok tersedia, 6 produk terbaru
$featuredProducts = $pdo->query(
    'SELECT id, name, price, wholesale_price, wholesale_min_qty, unit, stock, min_stock, image
     FROM products
     WHERE status = "aktif" AND stock > 0
     ORDER BY id DESC
     LIMIT 6'
)->fetchAll();

// Keunggulan layanan
$advantages = [
    ['icon' => 'bi-patch-check', 'title' => 'Produk Berkualitas', 'desc' => 'Material original dan standar mutu terjamin untuk konstruksi kuat.'],
    ['icon' => 'bi-cash-coin', 'title' => 'Harga Terjangkau', 'desc' => 'Pilihan harga grosir dan eceran yang kompetitif untuk proyek maupun rumah.'],
    ['icon' => 'bi-headset', 'title' => 'Pelayanan Ramah', 'desc' => 'Siap membantu kebutuhan material dan pengiriman tepat waktu.'],
    ['icon' => 'bi-shield-check', 'title' => 'Pilihan Produk Lengkap', 'desc' => 'Bahan bangunan dasar hingga alat listrik tersedia dalam satu tempat.'],
];

// Testimoni pelanggan: 3 penilaian terbaru yang memiliki komentar (dari tabel product_reviews)
$userNameCol = review_user_name_column($pdo);
$testimonials = $pdo->query(
    'SELECT r.rating, r.comment, r.created_at, p.id AS product_id, p.name AS product_name,
            u.' . $userNameCol . ' AS reviewer_name
     FROM product_reviews r
     INNER JOIN products p ON p.id = r.product_id AND p.status = "aktif"
     LEFT JOIN users u ON u.id = r.user_id
     WHERE r.comment IS NOT NULL AND r.comment <> ""
     ORDER BY r.created_at DESC, r.id DESC
     LIMIT 3'
)->fetchAll();

$pageTitle = 'Beranda - ' . STORE_NAME;
$activeNav = 'beranda';

require_once __DIR__ . '/includes/header.php';
?>
<?php
// Cari file hero-banner dengan ekstensi apa pun (jpg, jpeg, png, webp)
$heroFiles = glob(__DIR__ . '/assets/img/hero-banner.*');
$heroUrl = $heroFiles
    ? 'assets/img/' . basename($heroFiles[0]) . '?v=' . filemtime($heroFiles[0])
    : '';
?>
<!-- Hero Section -->
<section class="py-4 py-lg-5 bg-light border-bottom">
    <div class="container">
        <div class="hero-card rounded-4 overflow-hidden position-relative text-white shadow-sm"
             style="background: linear-gradient(95deg, rgba(11, 45, 91, 0.80) 0%, rgba(19, 75, 143, 0.50) 55%, rgba(15, 23, 42, 0.10) 100%), url('<?= htmlspecialchars($heroUrl) ?>') center/cover no-repeat; min-height: 380px;">
            <div class="row h-100 align-items-center p-4 p-md-5">
                <div class="col-lg-7 py-3">
                    <span class="badge rounded-pill bg-primary-subtle text-primary fw-semibold px-3 py-2 mb-3">
                        <?= strtoupper(STORE_NAME) ?>
                    </span>
                    <h1 class="display-5 fw-bold lh-sm mb-3">
                        Solusi Lengkap untuk Kebutuhan Bangunan Anda
                    </h1>
                    <p class="lead text-white-50 mb-4" style="color: rgba(255,255,255,0.88) !important;">
                        Harga Grosir &amp; Eceran untuk Proyek &amp; Renovasi Rumah Anda.
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <a href="katalog.php" class="btn btn-primary btn-lg px-4 fw-semibold">
                            Belanja Sekarang <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                        <a href="kontak.php" class="btn btn-outline-light btn-lg px-4">
                            Hubungi Kami
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Kategori Produk -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="h4 fw-bold text-dark mb-0 border-start border-4 border-primary ps-3">
                Kategori Produk
            </h2>
            <a href="katalog.php" class="text-decoration-none fw-semibold text-primary small">
                Lihat Semua <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <div class="row row-cols-2 row-cols-sm-4 row-cols-lg-8 g-3">
            <?php foreach ($categories as $cat): ?>
                <div class="col">
                    <a href="katalog.php?kategori=<?= urlencode($cat['slug']) ?>"
                       class="card h-100 text-center text-decoration-none border category-card p-3">
                        <div class="category-icon mx-auto mb-2 d-flex align-items-center justify-content-center rounded-3">
                            <i class="bi <?= htmlspecialchars($cat['icon']) ?> fs-4 text-primary"></i>
                        </div>
                        <span class="small fw-semibold text-dark"><?= htmlspecialchars($cat['name']) ?></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Produk Pilihan -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="h4 fw-bold text-dark mb-0 border-start border-4 border-primary ps-3">
                Produk Pilihan
            </h2>
            <a href="katalog.php" class="text-decoration-none fw-semibold text-primary small">
                Lihat Semua <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <?php if (empty($featuredProducts)): ?>
            <p class="text-muted text-center py-4 mb-0">Belum ada produk tersedia.</p>
        <?php endif; ?>

        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-6 g-3">
            <?php foreach ($featuredProducts as $product): ?>
                <div class="col">
                    <div class="card h-100 border product-card bg-white">
                        <a href="produk-detail.php?id=<?= (int) $product['id'] ?>" class="product-img-wrap d-block bg-light p-3 text-center">
                            <img src="<?= htmlspecialchars(!empty($product['image']) ? $product['image'] : 'https://placehold.co/300x200/e2e8f0/1e3a8a?text=TB+Mitra') ?>"
                                 alt="<?= htmlspecialchars($product['name']) ?>"
                                 class="img-fluid rounded-2 object-fit-cover w-100"
                                 style="height: 130px;"
                                 onerror="this.src='https://placehold.co/300x200/e2e8f0/1e3a8a?text=TB+Mitra'">
                        </a>
                        <div class="card-body d-flex flex-column p-3">
                            <?php
                            if ((int) $product['stock'] <= (int) $product['min_stock']) {
                                $badge = 'Stok Terbatas';
                            } elseif (!empty($product['wholesale_price']) && !empty($product['wholesale_min_qty'])) {
                                $badge = 'Grosir & Ecer';
                            } else {
                                $badge = 'Ready Stock';
                            }
                            ?>
                            <span class="badge bg-secondary-subtle text-secondary align-self-start mb-2">
                                <?= htmlspecialchars($badge) ?>
                            </span>
                            <h3 class="h6 fw-semibold text-dark mb-1">
                                <a href="produk-detail.php?id=<?= (int) $product['id'] ?>" class="text-decoration-none text-dark stretched-link-custom">
                                    <?= htmlspecialchars($product['name']) ?>
                                </a>
                            </h3>
                            <p class="fw-bold text-primary mb-3 mt-auto">
                                <?= format_rupiah((float) $product['price']) ?>
                                <span class="text-muted fw-normal small">/ <?= htmlspecialchars($product['unit']) ?></span>
                            </p>

                            <?php if (is_logged_in() && current_user_role() === 'pelanggan'): ?>
                                <form action="api/cart-add.php" method="POST" class="add-to-cart-form mt-auto">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                    <input type="hidden" name="qty" value="1">
                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                                        <i class="bi bi-cart-plus me-1"></i> + Keranjang
                                    </button>
                                </form>
                                <a href="beli-sekarang.php?id=<?= (int) $product['id'] ?>&amp;qty=1"
                                   class="btn btn-outline-primary btn-sm w-100 fw-semibold mt-2">
                                    <i class="bi bi-lightning-charge-fill me-1"></i> Beli Sekarang
                                </a>
                            <?php else: ?>
                                <a href="login.php?redirect=<?= urlencode('katalog.php?add=' . (int) $product['id']) ?>"
                                   class="btn btn-outline-primary btn-sm w-100 fw-semibold mt-auto">
                                    <i class="bi bi-cart-plus me-1"></i> + Keranjang
                                </a>
                                <a href="login.php?redirect=<?= urlencode('beli-sekarang.php?id=' . (int) $product['id'] . '&qty=1') ?>"
                                   class="btn btn-outline-primary btn-sm w-100 fw-semibold mt-2">
                                    <i class="bi bi-lightning-charge-fill me-1"></i> Beli Sekarang
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Keunggulan Layanan -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
            <?php foreach ($pillars as $p): ?>
                <div class="col">
                    <div class="card h-100 border rounded-4 bg-light p-4">
                        <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center mb-3"
                             style="width: 52px; height: 52px;">
                            <i class="bi <?= htmlspecialchars($p['icon']) ?> fs-4"></i>
                        </div>
                        <h2 class="h6 fw-bold text-dark mb-2"><?= htmlspecialchars($p['title']) ?></h2>
                        <p class="small text-secondary mb-0"><?= htmlspecialchars($p['desc']) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>


<!-- Testimoni Pelanggan -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="h4 fw-bold text-dark mb-0 border-start border-4 border-primary ps-3">
                Testimoni Pelanggan
            </h2>
            <a href="testimoni.php" class="text-decoration-none fw-semibold text-primary small">
                Lihat Semua <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <?php if (empty($testimonials)): ?>
            <div class="card border bg-white p-5 text-center">
                <i class="bi bi-chat-square-text display-5 text-secondary mb-3"></i>
                <p class="text-muted mb-0">Belum ada testimoni. Jadilah yang pertama memberi penilaian setelah pesanan Anda selesai!</p>
            </div>
        <?php else: ?>
        <div class="row row-cols-1 row-cols-md-3 g-4">
            <?php foreach ($testimonials as $item): ?>
                <div class="col">
                    <div class="card h-100 border bg-white p-4">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="avatar-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center rounded-circle">
                                <?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($item['reviewer_name'] ?? 'P'), 0, 1))) ?>
                            </div>
                            <div>
                                <h3 class="h6 fw-bold text-dark mb-0"><?= htmlspecialchars(mask_reviewer_name((string) ($item['reviewer_name'] ?? ''))) ?></h3>
                                <small class="text-muted">
                                    Membeli:
                                    <a href="produk-detail.php?id=<?= (int) $item['product_id'] ?>" class="text-decoration-none text-muted fw-semibold">
                                        <?= htmlspecialchars($item['product_name']) ?>
                                    </a>
                                </small>
                            </div>
                        </div>
                        <div class="mb-2 small"><?= render_stars((float) $item['rating']) ?></div>
                        <p class="text-secondary small mb-0">"<?= htmlspecialchars($item['comment']) ?>"</p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>