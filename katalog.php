<?php
require_once __DIR__ . '/config/auth.php';

$pdo = get_db();
$flash = get_flash();

// Tangani parameter ?add=ID setelah pelanggan baru saja login/register
if (!empty($_GET['add']) && ctype_digit((string) $_GET['add'])) {
    $addProductId = (int) $_GET['add'];
    if (is_logged_in() && current_user_role() === 'pelanggan') {
        $stmtP = $pdo->prepare('SELECT id, name, stock, status FROM products WHERE id = :id LIMIT 1');
        $stmtP->execute([':id' => $addProductId]);
        $prod = $stmtP->fetch();

        if ($prod && $prod['status'] === 'aktif' && (int) $prod['stock'] > 0) {
            $stmtCart = $pdo->prepare(
                'INSERT INTO cart_items (user_id, product_id, qty)
                 VALUES (:user_id, :product_id, 1)
                 ON DUPLICATE KEY UPDATE qty = LEAST(qty + 1, :max_stock)'
            );
            $stmtCart->execute([
                ':user_id'    => (int) $_SESSION['user_id'],
                ':product_id' => $addProductId,
                ':max_stock'  => (int) $prod['stock'],
            ]);
            refresh_cart_session($pdo, (int) $_SESSION['user_id']);
            set_flash('success', '"' . $prod['name'] . '" berhasil ditambahkan ke keranjang.');
        } else {
            set_flash('warning', 'Produk tidak tersedia atau stok sedang habis.');
        }
        header('Location: katalog.php');
        exit;
    } elseif (!is_logged_in()) {
        $_SESSION['pending_cart_item'] = ['product_id' => $addProductId, 'qty' => 1];
        header('Location: login.php?redirect=' . urlencode('katalog.php?add=' . $addProductId));
        exit;
    }
}

// Ambil semua kategori untuk sidebar & filter
$categories = $pdo->query(
    'SELECT c.id, c.name, c.slug, c.icon, COUNT(p.id) AS total_products
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.status = "aktif"
     GROUP BY c.id, c.name, c.slug, c.icon
     ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();

// Filter & sorting
$selectedCategory = trim((string) ($_GET['kategori'] ?? ''));
$searchQuery      = trim((string) ($_GET['q'] ?? ''));
$sortOption       = (string) ($_GET['sort'] ?? 'terbaru');

$where  = ['p.status = "aktif"'];
$params = [];

if ($selectedCategory !== '' && $selectedCategory !== 'semua') {
    $where[] = 'c.slug = :slug';
    $params[':slug'] = $selectedCategory;
}

if ($searchQuery !== '') {
    $where[] = '(p.name LIKE :q_name OR p.sku LIKE :q_sku OR p.description LIKE :q_desc)';
    $like = '%' . $searchQuery . '%';
    $params[':q_name'] = $like;
    $params[':q_sku']  = $like;
    $params[':q_desc'] = $like;
}

$orderBy = match ($sortOption) {
    'termurah'  => 'p.price ASC, p.id DESC',
    'termahal'  => 'p.price DESC, p.id DESC',
    'nama_az'   => 'p.name ASC',
    default     => 'p.id DESC',
};

$sqlProducts = 'SELECT p.id, p.sku, p.name, p.slug, p.price, p.wholesale_price, p.wholesale_min_qty,
                       p.unit, p.stock, p.min_stock, p.image, c.name AS category_name, c.slug AS category_slug
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $orderBy;

$stmtProducts = $pdo->prepare($sqlProducts);
$stmtProducts->execute($params);
$products = $stmtProducts->fetchAll();

$pageTitle = 'Katalog Produk - ' . STORE_NAME;
$activeNav = 'katalog';
$flash = $flash ?? get_flash();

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

        <div class="row g-4">
            <!-- Sidebar Kategori -->
            <aside class="col-lg-3">
                <div class="card border rounded-4 bg-white shadow-2xs p-3 sticky-lg-top" style="top: 88px;">
                    <h2 class="h6 fw-bold text-dark mb-3 px-2">Kategori</h2>
                    <div class="list-group list-group-flush small">
                        <a href="katalog.php<?= $searchQuery !== '' ? '?q=' . urlencode($searchQuery) : '' ?>"
                           class="list-group-item list-group-item-action border-0 rounded-3 d-flex justify-content-between align-items-center py-2 px-3 <?= $selectedCategory === '' || $selectedCategory === 'semua' ? 'active fw-semibold' : 'text-secondary' ?>">
                            <span><i class="bi bi-grid me-2"></i>Semua Produk</span>
                        </a>

                        <?php foreach ($categories as $cat): ?>
                            <?php $isActiveCat = ($selectedCategory === $cat['slug']); ?>
                            <a href="katalog.php?kategori=<?= urlencode($cat['slug']) ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
                               class="list-group-item list-group-item-action border-0 rounded-3 d-flex justify-content-between align-items-center py-2 px-3 <?= $isActiveCat ? 'active fw-semibold' : 'text-secondary' ?>">
                                <span class="text-truncate pe-2">
                                    <i class="bi <?= htmlspecialchars($cat['icon']) ?> me-2"></i><?= htmlspecialchars($cat['name']) ?>
                                </span>
                                <span class="badge rounded-pill <?= $isActiveCat ? 'bg-white text-primary' : 'bg-light text-secondary border' ?>">
                                    <?= (int) $cat['total_products'] ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>

            <!-- Konten Katalog Produk -->
            <div class="col-lg-9">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5">
                            <h1 class="h4 fw-bold text-dark mb-1">Katalog Produk</h1>
                            <p class="small text-muted mb-0">
                                Menampilkan <strong><?= count($products) ?></strong> produk bahan bangunan &amp; perlengkapan
                            </p>
                        </div>

                        <div class="col-md-7">
                            <form action="katalog.php" method="GET" class="row g-2">
                                <?php if ($selectedCategory !== ''): ?>
                                    <input type="hidden" name="kategori" value="<?= htmlspecialchars($selectedCategory) ?>">
                                <?php endif; ?>

                                <div class="col-sm-7">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-end-0 text-secondary">
                                            <i class="bi bi-search"></i>
                                        </span>
                                        <input type="text" name="q" class="form-control border-start-0"
                                               placeholder="Cari produk atau SKU..."
                                               value="<?= htmlspecialchars($searchQuery) ?>">
                                    </div>
                                </div>

                                <div class="col-sm-5">
                                    <select name="sort" class="form-select" onchange="this.form.submit()">
                                        <option value="terbaru" <?= $sortOption === 'terbaru' ? 'selected' : '' ?>>Urutkan: Terbaru</option>
                                        <option value="termurah" <?= $sortOption === 'termurah' ? 'selected' : '' ?>>Harga Terendah</option>
                                        <option value="termahal" <?= $sortOption === 'termahal' ? 'selected' : '' ?>>Harga Tertinggi</option>
                                        <option value="nama_az" <?= $sortOption === 'nama_az' ? 'selected' : '' ?>>Nama (A - Z)</option>
                                    </select>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <?php if (empty($products)): ?>
                    <div class="card border rounded-4 bg-white p-5 text-center">
                        <i class="bi bi-box-seam display-4 text-secondary mb-3"></i>
                        <h2 class="h5 fw-bold text-dark">Produk tidak ditemukan</h2>
                        <p class="text-muted small mb-4">
                            Coba gunakan kata kunci lain atau reset filter kategori yang sedang aktif.
                        </p>
                        <div>
                            <a href="katalog.php" class="btn btn-primary px-4">Reset Filter</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-4">
                        <?php foreach ($products as $prod): ?>
                            <?php
                            $stock = (int) $prod['stock'];
                            $imgSrc = !empty($prod['image']) ? $prod['image'] : 'https://placehold.co/400x260/e2e8f0/1e3a8a?text=TB+Mitra';
                            ?>
                            <div class="col">
                                <div class="card h-100 border product-card bg-white rounded-4 overflow-hidden">
                                    <a href="produk-detail.php?id=<?= (int) $prod['id'] ?>" class="d-block bg-light p-3 text-center">
                                        <img src="<?= htmlspecialchars($imgSrc) ?>"
                                             alt="<?= htmlspecialchars($prod['name']) ?>"
                                             class="img-fluid rounded-3 object-fit-cover w-100"
                                             style="height: 165px;"
                                             onerror="this.src='https://placehold.co/400x260/e2e8f0/1e3a8a?text=TB+Mitra'">
                                    </a>

                                    <div class="card-body d-flex flex-column p-3">
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                            <span class="badge bg-primary-subtle text-primary fw-semibold">
                                                <?= htmlspecialchars($prod['category_name']) ?>
                                            </span>
                                            <?php if ($stock <= 0): ?>
                                                <span class="badge bg-danger-subtle text-danger">Stok Habis</span>
                                            <?php elseif ($stock <= (int) $prod['min_stock']): ?>
                                                <span class="badge bg-warning-subtle text-dark">Stok Terbatas</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Stok: <?= $stock ?> <?= htmlspecialchars($prod['unit']) ?></span>
                                            <?php endif; ?>
                                        </div>

                                        <h2 class="h6 fw-bold text-dark mb-1">
                                            <a href="produk-detail.php?id=<?= (int) $prod['id'] ?>" class="text-decoration-none text-dark">
                                                <?= htmlspecialchars($prod['name']) ?>
                                            </a>
                                        </h2>

                                        <div class="mt-auto pt-2">
                                            <p class="fw-bold text-primary fs-6 mb-1">
                                                <?= format_rupiah((float) $prod['price']) ?>
                                                <span class="text-muted fw-normal small">/ <?= htmlspecialchars($prod['unit']) ?></span>
                                            </p>

                                            <?php if (!empty($prod['wholesale_price']) && !empty($prod['wholesale_min_qty'])): ?>
                                                <p class="small text-secondary mb-3">
                                                    Grosir min. <?= (int) $prod['wholesale_min_qty'] ?> <?= htmlspecialchars($prod['unit']) ?>:
                                                    <strong class="text-dark"><?= format_rupiah((float) $prod['wholesale_price']) ?></strong>
                                                </p>
                                            <?php else: ?>
                                                <div class="mb-3"></div>
                                            <?php endif; ?>

                                            <?php if ($stock <= 0): ?>
                                                <button type="button" class="btn btn-secondary btn-sm w-100" disabled>
                                                    Stok Habis
                                                </button>
                                            <?php elseif (is_logged_in() && current_user_role() === 'pelanggan'): ?>
                                                <form action="api/cart-add.php" method="POST" class="add-to-cart-form">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                    <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                                                    <input type="hidden" name="qty" value="1">
                                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold py-2">
                                                        <i class="bi bi-cart-plus me-1"></i> Tambah ke Keranjang
                                                    </button>
                                                </form>
                                                <a href="beli-sekarang.php?id=<?= (int) $prod['id'] ?>&amp;qty=1"
                                                   class="btn btn-outline-primary btn-sm w-100 fw-semibold py-2 mt-2">
                                                    <i class="bi bi-lightning-charge-fill me-1"></i> Beli Sekarang
                                                </a>
                                            <?php elseif (is_logged_in() && current_user_role() === 'admin'): ?>
                                                <a href="admin/produk.php?edit=<?= (int) $prod['id'] ?>" class="btn btn-outline-primary btn-sm w-100 fw-semibold py-2">
                                                    <i class="bi bi-pencil-square me-1"></i> Kelola Produk
                                                </a>
                                            <?php else: ?>
                                                <a href="login.php?redirect=<?= urlencode('katalog.php?add=' . (int) $prod['id']) ?>"
                                                   class="btn btn-primary btn-sm w-100 fw-semibold py-2">
                                                    <i class="bi bi-cart-plus me-1"></i> Tambah ke Keranjang
                                                </a>
                                                <a href="login.php?redirect=<?= urlencode('beli-sekarang.php?id=' . (int) $prod['id'] . '&qty=1') ?>"
                                                   class="btn btn-outline-primary btn-sm w-100 fw-semibold py-2 mt-2">
                                                    <i class="bi bi-lightning-charge-fill me-1"></i> Beli Sekarang
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>