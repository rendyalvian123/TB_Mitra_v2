<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

require_once __DIR__ . '/../includes/riwayat-produk.php';
pastikan_tabel_riwayat_produk($pdo);

function make_slug(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'produk-' . time();
}

// Tangani aksi POST (tambah produk, ubah data produk, tambah stok cepat, hapus produk)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: produk.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_product' || $action === 'update_product') {
        $productId        = (int) ($_POST['product_id'] ?? 0);
        $categoryId       = (int) ($_POST['category_id'] ?? 0);
        $sku              = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        $name             = trim((string) ($_POST['name'] ?? ''));
        $description      = trim((string) ($_POST['description'] ?? ''));
        $price            = (float) ($_POST['price'] ?? 0);
        $wholesaleRaw     = trim((string) ($_POST['wholesale_price'] ?? ''));
        $wholesalePrice   = $wholesaleRaw !== '' ? (float) $wholesaleRaw : null;
        $wholesaleMinRaw  = trim((string) ($_POST['wholesale_min_qty'] ?? ''));
        $wholesaleMinQty  = $wholesaleMinRaw !== '' ? max(1, (int) $wholesaleMinRaw) : null;
        $unit             = trim((string) ($_POST['unit'] ?? 'pcs'));
        $weightKg         = max(0.0, min(99999.0, round((float) str_replace(',', '.', (string) ($_POST['weight_kg'] ?? '0')), 2)));
        $stock            = max(0, (int) ($_POST['stock'] ?? 0));
        $minStock         = max(0, (int) ($_POST['min_stock'] ?? LOW_STOCK_THRESHOLD));
        $rackCode         = trim((string) ($_POST['rack_code'] ?? ''));
        $status           = ($_POST['status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        $isFeatured       = !empty($_POST['is_featured']) ? 1 : 0;

        if ($name === '' || $sku === '' || $categoryId <= 0 || $price <= 0) {
            set_flash('danger', 'Nama produk, SKU, kategori, dan harga satuan wajib diisi dengan benar.');
            header('Location: produk.php');
            exit;
        }

        // Validasi keunikan SKU
        if ($action === 'create_product') {
            $stmtSku = $pdo->prepare('SELECT id FROM products WHERE sku = :sku LIMIT 1');
            $stmtSku->execute([':sku' => $sku]);
        } else {
            $stmtSku = $pdo->prepare('SELECT id FROM products WHERE sku = :sku AND id != :id LIMIT 1');
            $stmtSku->execute([':sku' => $sku, ':id' => $productId]);
        }

        if ($stmtSku->fetch()) {
            set_flash('danger', 'SKU "' . $sku . '" sudah digunakan oleh produk lain.');
            header('Location: produk.php');
            exit;
        }

        // Proses upload foto produk (opsional)
        $imagePath = null;
        $oldRow    = null;
        if ($action === 'update_product' && $productId > 0) {
            $stmtOld = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
            $stmtOld->execute([':id' => $productId]);
            $oldRow = $stmtOld->fetch();
            $imagePath = $oldRow['image'] ?? null;
        }

        if (!empty($_FILES['image']['name']) && (int) $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            if ((int) $_FILES['image']['size'] <= 2 * 1024 * 1024) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file((string) $_FILES['image']['tmp_name']);
                $ext   = match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                    default      => null,
                };
                if ($ext !== null) {
                    $dir = dirname(__DIR__) . '/assets/img/products';
                    if (!is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                    $fname = 'prod_' . time() . '_' . random_int(100, 999) . '.' . $ext;
                    if (move_uploaded_file((string) $_FILES['image']['tmp_name'], $dir . '/' . $fname)) {
                        $imagePath = 'assets/img/products/' . $fname;
                    }
                }
            }
        }

        try {
            if ($action === 'create_product') {
                $slug = make_slug($name) . '-' . random_int(10, 99);
                $stmt = $pdo->prepare(
                    'INSERT INTO products (
                        category_id, sku, name, slug, description,
                        price, wholesale_price, wholesale_min_qty, unit, weight_kg,
                        stock, min_stock, rack_code, image, is_featured, status
                     ) VALUES (
                        :cat_id, :sku, :name, :slug, :desc,
                        :price, :wprice, :wmin, :unit, :weight_kg,
                        :stock, :min_stock, :rack, :img, :feat, :status
                     )'
                );
                $stmt->execute([
                    ':cat_id'     => $categoryId,
                    ':sku'        => $sku,
                    ':name'       => $name,
                    ':slug'       => $slug,
                    ':desc'       => $description !== '' ? $description : null,
                    ':price'      => $price,
                    ':wprice'     => $wholesalePrice,
                    ':wmin'       => $wholesaleMinQty,
                    ':unit'       => $unit !== '' ? $unit : 'pcs',
                    ':weight_kg'  => $weightKg,
                    ':stock'      => $stock,
                    ':min_stock'  => $minStock,
                    ':rack'       => $rackCode !== '' ? $rackCode : null,
                    ':img'        => $imagePath,
                    ':feat'       => $isFeatured,
                    ':status'     => $status,
                ]);
                $newProductId = (int) $pdo->lastInsertId();
                catat_riwayat_produk($pdo, [
                    'produk_id'    => $newProductId,
                    'sku'          => $sku,
                    'nama_produk'  => $name,
                    'aksi'         => 'dibuat',
                    'stok_sebelum' => 0,
                    'stok_sesudah' => $stock,
                    'catatan'      => 'Produk baru ditambahkan ke katalog (stok awal ' . $stock . ' ' . $unit . ')',
                ]);
                set_flash('success', 'Produk "' . $name . '" berhasil ditambahkan ke katalog.');
            } elseif ($action === 'update_product' && $productId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE products
                     SET category_id = :cat_id, sku = :sku, name = :name, description = :desc,
                         price = :price, wholesale_price = :wprice, wholesale_min_qty = :wmin,
                         unit = :unit, weight_kg = :weight_kg, stock = :stock, min_stock = :min_stock,
                         rack_code = :rack, image = :img, is_featured = :feat, status = :status
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':cat_id'     => $categoryId,
                    ':sku'        => $sku,
                    ':name'       => $name,
                    ':desc'       => $description !== '' ? $description : null,
                    ':price'      => $price,
                    ':wprice'     => $wholesalePrice,
                    ':wmin'       => $wholesaleMinQty,
                    ':unit'       => $unit !== '' ? $unit : 'pcs',
                    ':weight_kg'  => $weightKg,
                    ':stock'      => $stock,
                    ':min_stock'  => $minStock,
                    ':rack'       => $rackCode !== '' ? $rackCode : null,
                    ':img'        => $imagePath,
                    ':feat'       => $isFeatured,
                    ':status'     => $status,
                    ':id'         => $productId,
                ]);
                if ($oldRow) {
                    $peta_kategori = $pdo->query('SELECT id, name FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
                    $dataBaru = [
                        'category_id'       => $categoryId,
                        'sku'               => $sku,
                        'name'              => $name,
                        'description'       => $description !== '' ? $description : null,
                        'price'             => $price,
                        'wholesale_price'   => $wholesalePrice,
                        'wholesale_min_qty' => $wholesaleMinQty,
                        'unit'              => $unit !== '' ? $unit : 'pcs',
                        'weight_kg'         => $weightKg,
                        'stock'             => $stock,
                        'min_stock'         => $minStock,
                        'rack_code'         => $rackCode !== '' ? $rackCode : null,
                        'is_featured'       => $isFeatured,
                        'status'            => $status,
                    ];
                    $daftarUbah = bandingkan_data_produk($oldRow, $dataBaru, $peta_kategori);
                    if (($oldRow['image'] ?? null) !== $imagePath) {
                        $daftarUbah[] = ['label' => 'Foto Produk', 'lama' => !empty($oldRow['image']) ? 'Foto lama' : '-', 'baru' => 'Foto diganti'];
                    }
                    if (!empty($daftarUbah)) {
                        catat_riwayat_produk($pdo, [
                            'produk_id'    => $productId,
                            'sku'          => $sku,
                            'nama_produk'  => $name,
                            'aksi'         => 'diubah',
                            'stok_sebelum' => (int) $oldRow['stock'],
                            'stok_sesudah' => $stock,
                            'perubahan'    => $daftarUbah,
                        ]);
                    }
                }
                set_flash('success', 'Data produk "' . $name . '" berhasil diperbarui.');
            }
        } catch (Throwable $e) {
            error_log('Product save error: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan data produk.');
        }

        header('Location: produk.php');
        exit;
    }

    if ($action === 'add_stock' || $action === 'reduce_stock') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $qtyUbah   = max(1, (int) ($_POST['add_qty'] ?? 0));
        $catatan   = trim((string) ($_POST['note'] ?? ''));
        $isKurang  = ($action === 'reduce_stock');

        if ($productId > 0) {
            try {
                $pdo->beginTransaction();

                $stmtP = $pdo->prepare('SELECT id, sku, name, stock, unit FROM products WHERE id = :id FOR UPDATE');
                $stmtP->execute([':id' => $productId]);
                $prodStok = $stmtP->fetch();
                if (!$prodStok) {
                    throw new RuntimeException('Produk tidak ditemukan.');
                }

                $stokSebelum = (int) $prodStok['stock'];
                if ($isKurang && $qtyUbah > $stokSebelum) {
                    throw new RuntimeException('Stok tidak cukup. Stok saat ini hanya ' . $stokSebelum . ' ' . $prodStok['unit'] . '.');
                }
                $stokSesudah = $isKurang ? $stokSebelum - $qtyUbah : $stokSebelum + $qtyUbah;

                $pdo->prepare('UPDATE products SET stock = :stok WHERE id = :id')
                    ->execute([':stok' => $stokSesudah, ':id' => $productId]);

                catat_riwayat_produk($pdo, [
                    'produk_id'    => $productId,
                    'sku'          => $prodStok['sku'],
                    'nama_produk'  => $prodStok['name'],
                    'aksi'         => $isKurang ? 'stok_kurang' : 'stok_tambah',
                    'stok_sebelum' => $stokSebelum,
                    'stok_sesudah' => $stokSesudah,
                    'catatan'      => $catatan,
                ]);

                $pdo->commit();
                set_flash('success', $isKurang
                    ? 'Stok produk berhasil dikurangi sebanyak ' . $qtyUbah . ' unit.'
                    : 'Stok produk berhasil ditambah sebanyak ' . $qtyUbah . ' unit.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal mengubah stok produk.');
            }
        }
        header('Location: produk.php?detail=' . $productId);
        exit;
    }

    if ($action === 'delete_product') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        if ($productId > 0) {
            // Jika sudah pernah muncul di order_items, nonaktifkan agar riwayat transaksi tetap utuh
            $stmtInfo = $pdo->prepare('SELECT sku, name, stock FROM products WHERE id = :id LIMIT 1');
            $stmtInfo->execute([':id' => $productId]);
            $infoProduk = $stmtInfo->fetch();

            $stmtUsed = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = :id');
            $stmtUsed->execute([':id' => $productId]);
            if ((int) $stmtUsed->fetchColumn() > 0) {
                $pdo->prepare('UPDATE products SET status = "nonaktif" WHERE id = :id')->execute([':id' => $productId]);
                if ($infoProduk) {
                    catat_riwayat_produk($pdo, [
                        'produk_id' => $productId, 'sku' => $infoProduk['sku'], 'nama_produk' => $infoProduk['name'],
                        'aksi' => 'dinonaktifkan', 'catatan' => 'Produk punya riwayat pesanan sehingga dinonaktifkan (tidak dihapus)',
                    ]);
                }
                set_flash('info', 'Produk memiliki riwayat pesanan sehingga diubah menjadi Nonaktif.');
            } else {
                $pdo->prepare('DELETE FROM products WHERE id = :id')->execute([':id' => $productId]);
                if ($infoProduk) {
                    catat_riwayat_produk($pdo, [
                        'produk_id' => $productId, 'sku' => $infoProduk['sku'], 'nama_produk' => $infoProduk['name'],
                        'aksi' => 'dihapus', 'stok_sebelum' => (int) $infoProduk['stock'], 'stok_sesudah' => 0,
                        'catatan' => 'Produk dihapus dari katalog',
                    ]);
                }
                set_flash('success', 'Produk berhasil dihapus dari katalog.');
            }
        }
        header('Location: produk.php');
        exit;
    }
}

// Ambil daftar kategori untuk dropdown & filter
$categories = $pdo->query('SELECT id, name, slug FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

// Filter & pencarian
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$catFilter   = (int) ($_GET['category_id'] ?? 0);
$statusFilter = (string) ($_GET['status'] ?? '');
$stockFilter  = (string) ($_GET['filter_stock'] ?? '');

$where  = ['1=1'];
$params = [];

if ($searchQuery !== '') {
    $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2)';
    $like = '%' . $searchQuery . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
}

if ($catFilter > 0) {
    $where[] = 'p.category_id = :cid';
    $params[':cid'] = $catFilter;
}

if (in_array($statusFilter, ['aktif', 'nonaktif'], true)) {
    $where[] = 'p.status = :st';
    $params[':st'] = $statusFilter;
}

if ($stockFilter === 'low') {
    $where[] = 'p.stock <= p.min_stock';
}

$sql = 'SELECT p.*, c.name AS category_name
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.id DESC';

$stmtProd = $pdo->prepare($sql);
$stmtProd->execute($params);
$products = $stmtProd->fetchAll();

// Produk yang dipilih untuk panel Detail Produk di kanan
$detailId = isset($_GET['detail']) && ctype_digit((string) $_GET['detail'])
    ? (int) $_GET['detail']
    : (!empty($products) ? (int) $products[0]['id'] : 0);

$selectedProduct = null;
foreach ($products as $p) {
    if ((int) $p['id'] === $detailId) {
        $selectedProduct = $p;
        break;
    }
}
if ($selectedProduct === null && !empty($products)) {
    $selectedProduct = $products[0];
}

// Riwayat produk yang sedang dipilih (100 catatan terbaru)
$riwayatProduk = [];
if ($selectedProduct) {
    $stmtRiwayat = $pdo->prepare('SELECT * FROM riwayat_produk WHERE produk_id = :pid ORDER BY id DESC LIMIT 100');
    $stmtRiwayat->execute([':pid' => (int) $selectedProduct['id']]);
    $riwayatProduk = $stmtRiwayat->fetchAll();
}

// Produk yang sedang diedit (jika ?edit=ID)
$editProduct = null;
if (!empty($_GET['edit']) && ctype_digit((string) $_GET['edit'])) {
    $stmtEdit = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
    $stmtEdit->execute([':id' => (int) $_GET['edit']]);
    $editProduct = $stmtEdit->fetch() ?: null;
}

$flash     = get_flash();
$pageTitle = 'Kelola Produk - Admin ' . STORE_NAME;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* Modal produk: form jadi flex container agar body bisa scroll,
           header & footer (tombol Simpan) selalu terlihat */
        #productModal .modal-dialog { max-height: calc(100% - 1rem); }
        #productModal .modal-content { max-height: calc(100vh - 1rem); overflow: hidden; }
        #productModal #productForm { display: flex; flex-direction: column; min-height: 0; max-height: inherit; overflow: hidden; }
        #productModal .modal-header,
        #productModal .modal-footer { flex-shrink: 0; }
        #productModal .modal-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
        @media (max-width: 575.98px) {
            #productModal .modal-footer .btn { flex: 1 1 auto; }
        }
    </style>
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavProd">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavProd">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="produk.php"><i class="bi bi-box-seam me-1"></i> Produk</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="kategori.php"><i class="bi bi-tags me-1"></i> Kategori</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="pesanan.php"><i class="bi bi-receipt me-1"></i> Pesanan</a></li>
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

        <!-- Header Kelola Produk -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Kelola Produk</h1>
                <p class="small text-muted mb-0">Kelola katalog, harga satuan/grosir, batas stok menipis, dan ketersediaan barang</p>
            </div>
            <button type="button" class="btn btn-primary fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#productModal">
                <i class="bi bi-plus-lg me-1"></i> Tambah Produk
            </button>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Filter & Pencarian -->
        <div class="card border rounded-4 bg-white shadow-2xs p-3 mb-4">
            <form action="produk.php" method="GET" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" class="form-control border-start-0"
                               placeholder="Cari produk (nama, SKU, dll)..."
                               value="<?= htmlspecialchars($searchQuery) ?>">
                    </div>
                </div>

                <div class="col-sm-4 col-md-2">
                    <select name="category_id" class="form-select" onchange="this.form.submit()">
                        <option value="0">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $catFilter === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-sm-4 col-md-2">
                    <select name="status" class="form-select" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>

                <div class="col-sm-4 col-md-2">
                    <select name="filter_stock" class="form-select" onchange="this.form.submit()">
                        <option value="">Semua Stok</option>
                        <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Stok Menipis</option>
                    </select>
                </div>

                <div class="col-md-1 d-grid">
                    <a href="produk.php" class="btn btn-light border btn-sm py-2" title="Reset Filter">Reset</a>
                </div>
            </form>
        </div>

        <div class="row g-4 align-items-start">
            <!-- Tabel Produk -->
            <div class="col-lg-8">
                <div class="card border rounded-4 bg-white shadow-2xs overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="bg-light text-secondary">
                                <tr>
                                    <th class="ps-3 py-3">Foto</th>
                                    <th class="py-3">SKU</th>
                                    <th class="py-3">Nama Produk</th>
                                    <th class="py-3">Kategori</th>
                                    <th class="py-3 text-center">Stok</th>
                                    <th class="py-3 text-end">Harga</th>
                                    <th class="py-3 text-center">Status</th>
                                    <th class="pe-3 py-3 text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-muted">Tidak ada produk yang sesuai dengan filter.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($products as $prod): ?>
                                        <?php
                                        $st = (int) $prod['stock'];
                                        $mst = (int) $prod['min_stock'];
                                        $isLow = ($st <= $mst);
                                        $imgSrc = !empty($prod['image'])
                                            ? '../' . ltrim((string) $prod['image'], '/')
                                            : 'https://placehold.co/80x80/e2e8f0/1e3a8a?text=TB';
                                        $isRowSelected = ($selectedProduct && (int) $selectedProduct['id'] === (int) $prod['id']);
                                        ?>
                                        <tr class="<?= $isRowSelected ? 'table-primary' : '' ?>">
                                            <td class="ps-3 py-2">
                                                <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($prod['name']) ?>"
                                                     class="rounded-2 border object-fit-cover bg-light" style="width: 44px; height: 44px;"
                                                     onerror="this.src='https://placehold.co/80x80/e2e8f0/1e3a8a?text=TB'">
                                            </td>
                                            <td class="py-2 fw-semibold text-secondary text-nowrap"><?= htmlspecialchars($prod['sku']) ?></td>
                                            <td class="py-2">
                                                <a href="produk.php?detail=<?= (int) $prod['id'] ?><?= $stockFilter === 'low' ? '&filter_stock=low' : '' ?>"
                                                   class="fw-bold text-dark text-decoration-none d-block">
                                                    <?= htmlspecialchars($prod['name']) ?>
                                                </a>
                                                <span class="text-muted" style="font-size: 0.75rem;">Satuan: <?= htmlspecialchars($prod['unit']) ?><?= (float) $prod['weight_kg'] > 0 ? ' &bull; ' . rtrim(rtrim(number_format((float) $prod['weight_kg'], 2, ',', '.'), '0'), ',') . ' kg/' . htmlspecialchars($prod['unit']) : '' ?></span>
                                            </td>
                                            <td class="py-2">
                                                <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($prod['category_name']) ?></span>
                                            </td>
                                            <td class="py-2 text-center">
                                                <span class="badge rounded-pill px-2 py-1 <?= $isLow ? 'bg-danger-subtle text-danger border border-danger-subtle fw-bold' : 'bg-light text-dark border' ?>">
                                                    <?= $st ?> <?= htmlspecialchars($prod['unit']) ?>
                                                </span>
                                                <?php if ($isLow): ?>
                                                    <div class="text-danger fw-semibold" style="font-size: 0.7rem;">Min: <?= $mst ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-2 text-end fw-bold text-dark text-nowrap">
                                                <?= format_rupiah((float) $prod['price']) ?>
                                            </td>
                                            <td class="py-2 text-center">
                                                <?php if ($prod['status'] === 'aktif'): ?>
                                                    <span class="badge bg-success-subtle text-success">&bull; Aktif</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary">&bull; Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="pe-3 py-2 text-end text-nowrap">
                                                <button type="button"
                                                        class="btn btn-outline-primary btn-sm edit-product-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#productModal"
                                                        data-id="<?= (int) $prod['id'] ?>"
                                                        data-category="<?= (int) $prod['category_id'] ?>"
                                                        data-sku="<?= htmlspecialchars((string) $prod['sku'], ENT_QUOTES) ?>"
                                                        data-name="<?= htmlspecialchars((string) $prod['name'], ENT_QUOTES) ?>"
                                                        data-description="<?= htmlspecialchars((string) ($prod['description'] ?? ''), ENT_QUOTES) ?>"
                                                        data-price="<?= (float) $prod['price'] ?>"
                                                        data-wholesale="<?= $prod['wholesale_price'] !== null ? (float) $prod['wholesale_price'] : '' ?>"
                                                        data-wholesale-min="<?= $prod['wholesale_min_qty'] !== null ? (int) $prod['wholesale_min_qty'] : '' ?>"
                                                        data-unit="<?= htmlspecialchars((string) $prod['unit'], ENT_QUOTES) ?>"
                                                        data-weight="<?= (float) $prod['weight_kg'] ?>"
                                                        data-stock="<?= (int) $prod['stock'] ?>"
                                                        data-min-stock="<?= (int) $prod['min_stock'] ?>"
                                                        data-rack="<?= htmlspecialchars((string) ($prod['rack_code'] ?? ''), ENT_QUOTES) ?>"
                                                        data-status="<?= htmlspecialchars((string) $prod['status'], ENT_QUOTES) ?>"
                                                        data-featured="<?= (int) $prod['is_featured'] ?>"
                                                        title="Ubah Data">
                                                    <i class="bi bi-pencil"></i>
                                                </button>

                                                <form action="produk.php" method="POST" class="d-inline"
                                                      onsubmit="return confirm('Hapus atau nonaktifkan produk ini?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete_product">
                                                    <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Panel Detail Produk -->
            <div class="col-lg-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 sticky-lg-top" style="top: 88px;">
                    <h2 class="h6 fw-bold text-dark mb-3 pb-2 border-bottom">Detail Produk</h2>

                    <?php if ($selectedProduct): ?>
                        <?php
                        $selImg = !empty($selectedProduct['image'])
                            ? '../' . ltrim((string) $selectedProduct['image'], '/')
                            : 'https://placehold.co/400x260/e2e8f0/1e3a8a?text=TB+Mitra';
                        $selLow = ((int) $selectedProduct['stock'] <= (int) $selectedProduct['min_stock']);
                        ?>
                        <div class="bg-light rounded-3 p-3 border text-center mb-3">
                            <img src="<?= htmlspecialchars($selImg) ?>" alt="<?= htmlspecialchars($selectedProduct['name']) ?>"
                                 class="img-fluid rounded-2 object-fit-cover w-100" style="max-height: 170px;"
                                 onerror="this.src='https://placehold.co/400x260/e2e8f0/1e3a8a?text=TB+Mitra'">
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($selectedProduct['category_name']) ?></span>
                            <span class="badge <?= $selectedProduct['status'] === 'aktif' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                <?= ucfirst((string) $selectedProduct['status']) ?>
                            </span>
                        </div>

                        <h3 class="h6 fw-bold text-dark mb-3"><?= htmlspecialchars($selectedProduct['name']) ?></h3>

                        <div class="small d-grid gap-2 mb-3 pb-3 border-bottom">
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">SKU</span>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($selectedProduct['sku']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Berat per <?= htmlspecialchars($selectedProduct['unit']) ?></span>
                                <span class="fw-semibold text-dark">
                                    <?= (float) $selectedProduct['weight_kg'] > 0
                                        ? rtrim(rtrim(number_format((float) $selectedProduct['weight_kg'], 2, ',', '.'), '0'), ',') . ' kg'
                                        : '-' ?>
                                </span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Stok Tersedia</span>
                                <span class="fw-bold <?= $selLow ? 'text-danger' : 'text-dark' ?>">
                                    <?= (int) $selectedProduct['stock'] ?> <?= htmlspecialchars($selectedProduct['unit']) ?>
                                    (Min: <?= (int) $selectedProduct['min_stock'] ?>)
                                </span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Harga Satuan</span>
                                <span class="fw-bold text-primary"><?= format_rupiah((float) $selectedProduct['price']) ?></span>
                            </div>
                            <?php if (!empty($selectedProduct['wholesale_price']) && !empty($selectedProduct['wholesale_min_qty'])): ?>
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted">Harga Grosir (min. <?= (int) $selectedProduct['wholesale_min_qty'] ?>)</span>
                                    <span class="fw-semibold text-dark"><?= format_rupiah((float) $selectedProduct['wholesale_price']) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Lokasi Rak</span>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($selectedProduct['rack_code'] ?: '-') ?></span>
                            </div>
                        </div>

                        <!-- Form Ubah Stok Cepat (tambah / kurangi) -->
                        <form action="produk.php" method="POST" class="mb-3">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $selectedProduct['id'] ?>">

                            <label class="form-label small fw-semibold text-dark">Ubah Stok Cepat</label>
                            <input type="number" name="add_qty" class="form-control form-control-sm mb-2" min="1" value="10" required>
                            <input type="text" name="note" class="form-control form-control-sm mb-2" maxlength="255"
                                   placeholder="Catatan (opsional), mis. barang datang dari supplier">
                            <div class="d-flex gap-2">
                                <button type="submit" name="action" value="add_stock" class="btn btn-primary btn-sm fw-semibold flex-fill">
                                    <i class="bi bi-plus-circle me-1"></i> Tambah
                                </button>
                                <button type="submit" name="action" value="reduce_stock" class="btn btn-outline-danger btn-sm fw-semibold flex-fill"
                                        onclick="return confirm('Kurangi stok produk ini?');">
                                    <i class="bi bi-dash-circle me-1"></i> Kurangi
                                </button>
                            </div>
                        </form>

                        <button type="button"
                                class="btn btn-outline-primary btn-sm w-100 fw-semibold edit-product-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#productModal"
                                data-id="<?= (int) $selectedProduct['id'] ?>"
                                data-category="<?= (int) $selectedProduct['category_id'] ?>"
                                data-sku="<?= htmlspecialchars((string) $selectedProduct['sku'], ENT_QUOTES) ?>"
                                data-name="<?= htmlspecialchars((string) $selectedProduct['name'], ENT_QUOTES) ?>"
                                data-description="<?= htmlspecialchars((string) ($selectedProduct['description'] ?? ''), ENT_QUOTES) ?>"
                                data-price="<?= (float) $selectedProduct['price'] ?>"
                                data-wholesale="<?= $selectedProduct['wholesale_price'] !== null ? (float) $selectedProduct['wholesale_price'] : '' ?>"
                                data-wholesale-min="<?= $selectedProduct['wholesale_min_qty'] !== null ? (int) $selectedProduct['wholesale_min_qty'] : '' ?>"
                                data-unit="<?= htmlspecialchars((string) $selectedProduct['unit'], ENT_QUOTES) ?>"
                                data-weight="<?= (float) $selectedProduct['weight_kg'] ?>"
                                data-stock="<?= (int) $selectedProduct['stock'] ?>"
                                data-min-stock="<?= (int) $selectedProduct['min_stock'] ?>"
                                data-rack="<?= htmlspecialchars((string) ($selectedProduct['rack_code'] ?? ''), ENT_QUOTES) ?>"
                                data-status="<?= htmlspecialchars((string) $selectedProduct['status'], ENT_QUOTES) ?>"
                                data-featured="<?= (int) $selectedProduct['is_featured'] ?>">
                            <i class="bi bi-pencil-square me-1"></i> Ubah Data Lengkap
                        </button>

                        <button type="button" class="btn btn-outline-secondary btn-sm w-100 fw-semibold mt-2"
                                data-bs-toggle="modal" data-bs-target="#riwayatModal">
                            <i class="bi bi-clock-history me-1"></i> Riwayat Produk
                            <span class="badge text-bg-secondary ms-1"><?= count($riwayatProduk) ?></span>
                        </button>
                    <?php else: ?>
                        <p class="small text-muted mb-0">Pilih salah satu produk pada tabel untuk melihat detailnya.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal Tambah / Ubah Produk -->
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="produk.php" method="POST" enctype="multipart/form-data" id="productForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" id="prodFormAction" value="create_product">
                <input type="hidden" name="product_id" id="prodId" value="0">

                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="productModalTitle">Tambah Produk Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">SKU *</label>
                            <input type="text" name="sku" id="prodSku" class="form-control" placeholder="Contoh: SMN-002" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Nama Produk *</label>
                            <input type="text" name="name" id="prodName" class="form-control" placeholder="Contoh: Semen Gresik 50kg" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Kategori *</label>
                            <select name="category_id" id="prodCategory" class="form-select" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Satuan *</label>
                            <input type="text" name="unit" id="prodUnit" class="form-control" value="sak" placeholder="sak, pcs, kg, batang" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Kode Rak</label>
                            <input type="text" name="rack_code" id="prodRack" class="form-control" placeholder="Contoh: A-02">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Harga Satuan (Rp) *</label>
                            <input type="number" name="price" id="prodPrice" class="form-control" min="0" step="100" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Harga Grosir (Rp)</label>
                            <input type="number" name="wholesale_price" id="prodWholesale" class="form-control" min="0" step="100" placeholder="Opsional">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Min. Qty Grosir</label>
                            <input type="number" name="wholesale_min_qty" id="prodWholesaleMin" class="form-control" min="1" placeholder="Opsional">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Berat per Satuan (kg) *</label>
                            <div class="input-group">
                                <input type="number" name="weight_kg" id="prodWeight" class="form-control" min="0" step="0.01" value="0" placeholder="Contoh: 50" required>
                                <span class="input-group-text">kg</span>
                            </div>
                            <div class="form-text">Berat 1 satuan jual (mis. 1 sak semen = 50). Dipakai untuk hitung ongkir.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Stok Awal / Saat Ini *</label>
                            <input type="number" name="stock" id="prodStock" class="form-control" min="0" value="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Batas Stok Menipis *</label>
                            <input type="number" name="min_stock" id="prodMinStock" class="form-control" min="0" value="<?= (int) LOW_STOCK_THRESHOLD ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="prodStatus" class="form-select">
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                            </select>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Foto Produk (JPG/PNG/WEBP, maks 2MB)</label>
                            <input type="file" name="image" id="prodImage" class="form-control" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_featured" value="1" id="prodFeatured">
                                <label class="form-check-label small" for="prodFeatured">Produk Pilihan Beranda</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Deskripsi Produk</label>
                            <textarea name="description" id="prodDescription" rows="3" class="form-control"
                                      placeholder="Spesifikasi, kegunaan, atau catatan pengiriman..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan Produk</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($selectedProduct): ?>
<!-- Modal Riwayat Produk -->
<div class="modal fade" id="riwayatModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Produk</h5>
                    <div class="small text-muted"><?= htmlspecialchars($selectedProduct['name']) ?> &bull; SKU <?= htmlspecialchars($selectedProduct['sku']) ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <span class="small text-muted">Menampilkan maksimal 100 catatan terbaru.</span>
                    <select id="filterRiwayat" class="form-select form-select-sm" style="max-width: 220px;">
                        <option value="">Semua Aktivitas</option>
                        <option value="dibuat">Produk Dibuat</option>
                        <option value="diubah">Data Diubah</option>
                        <option value="stok_tambah">Stok Ditambah</option>
                        <option value="stok_kurang">Stok Dikurangi</option>
                        <option value="terjual">Terjual (Pesanan)</option>
                        <option value="dinonaktifkan">Dinonaktifkan</option>
                    </select>
                </div>

                <?php if (empty($riwayatProduk)): ?>
                    <p class="text-muted text-center py-4 mb-0">Belum ada riwayat untuk produk ini. Aktivitas berikutnya akan tercatat di sini.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle small mb-0">
                            <thead class="bg-light text-secondary">
                                <tr>
                                    <th class="py-2 text-nowrap">Waktu</th>
                                    <th class="py-2">Aktivitas</th>
                                    <th class="py-2">Keterangan</th>
                                    <th class="py-2 text-center text-nowrap">Stok</th>
                                    <th class="py-2">Oleh</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayatProduk as $r): ?>
                                    <?php
                                    [$lblAksi, $warna, $ikon] = label_aksi_riwayat((string) $r['aksi']);
                                    $daftarPerubahan = !empty($r['perubahan']) ? (json_decode((string) $r['perubahan'], true) ?: []) : [];
                                    $selisihStok = $r['perubahan_stok'] !== null ? (int) $r['perubahan_stok'] : null;
                                    ?>
                                    <tr class="baris-riwayat" data-aksi="<?= htmlspecialchars((string) $r['aksi']) ?>">
                                        <td class="text-nowrap text-secondary"><?= date('d M Y H:i', strtotime((string) $r['dibuat_pada'])) ?></td>
                                        <td>
                                            <span class="badge bg-<?= $warna ?>-subtle text-<?= $warna ?>-emphasis">
                                                <i class="bi <?= $ikon ?> me-1"></i><?= htmlspecialchars($lblAksi) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($daftarPerubahan)): ?>
                                                <ul class="list-unstyled mb-0">
                                                    <?php foreach ($daftarPerubahan as $pb): ?>
                                                        <li>
                                                            <span class="fw-semibold"><?= htmlspecialchars((string) $pb['label']) ?>:</span>
                                                            <span class="text-muted"><?= htmlspecialchars((string) $pb['lama']) ?></span>
                                                            <i class="bi bi-arrow-right mx-1 text-secondary"></i>
                                                            <span class="fw-semibold text-dark"><?= htmlspecialchars((string) $pb['baru']) ?></span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                            <?php if (!empty($r['catatan'])): ?>
                                                <div class="text-secondary"><i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars((string) $r['catatan']) ?></div>
                                            <?php elseif (empty($daftarPerubahan)): ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if ($r['stok_sebelum'] !== null && $r['stok_sesudah'] !== null): ?>
                                                <?= (int) $r['stok_sebelum'] ?> <i class="bi bi-arrow-right text-secondary"></i> <strong><?= (int) $r['stok_sesudah'] ?></strong>
                                                <?php if ($selisihStok !== null && $selisihStok !== 0): ?>
                                                    <div class="fw-bold <?= $selisihStok > 0 ? 'text-success' : 'text-danger' ?>">
                                                        <?= $selisihStok > 0 ? '+' : '' ?><?= $selisihStok ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars((string) ($r['nama_user'] ?: '-')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container-fluid px-lg-4 d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <span>&copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?> &bull; Admin Panel</span>
        <span>Hak Akses: Administrator</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const productModal = document.getElementById('productModal');
    const modalTitle   = document.getElementById('productModalTitle');
    const formAction   = document.getElementById('prodFormAction');
    const prodId       = document.getElementById('prodId');

    productModal.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (btn && btn.classList.contains('edit-product-btn')) {
            modalTitle.textContent = 'Ubah Data Produk';
            formAction.value     = 'update_product';
            prodId.value         = btn.dataset.id || '0';

            document.getElementById('prodSku').value           = btn.dataset.sku || '';
            document.getElementById('prodName').value          = btn.dataset.name || '';
            document.getElementById('prodCategory').value      = btn.dataset.category || '';
            document.getElementById('prodUnit').value          = btn.dataset.unit || 'pcs';
            document.getElementById('prodWeight').value        = btn.dataset.weight || '0';
            document.getElementById('prodRack').value          = btn.dataset.rack || '';
            document.getElementById('prodPrice').value         = btn.dataset.price || '0';
            document.getElementById('prodWholesale').value     = btn.dataset.wholesale || '';
            document.getElementById('prodWholesaleMin').value  = btn.dataset.wholesaleMin || '';
            document.getElementById('prodStock').value         = btn.dataset.stock || '0';
            document.getElementById('prodMinStock').value      = btn.dataset.minStock || '10';
            document.getElementById('prodStatus').value        = btn.dataset.status || 'aktif';
            document.getElementById('prodDescription').value   = btn.dataset.description || '';
            document.getElementById('prodFeatured').checked    = btn.dataset.featured === '1';
        } else {
            modalTitle.textContent = 'Tambah Produk Baru';
            formAction.value     = 'create_product';
            prodId.value         = '0';
            document.getElementById('productForm').reset();
            document.getElementById('prodUnit').value = 'sak';
            document.getElementById('prodWeight').value = '0';
            document.getElementById('prodMinStock').value = '<?= (int) LOW_STOCK_THRESHOLD ?>';
        }
    });

    // Filter riwayat produk berdasarkan jenis aktivitas
    const filterRiwayat = document.getElementById('filterRiwayat');
    if (filterRiwayat) {
        filterRiwayat.addEventListener('change', function () {
            document.querySelectorAll('.baris-riwayat').forEach(function (tr) {
                tr.classList.toggle('d-none', filterRiwayat.value !== '' && tr.dataset.aksi !== filterRiwayat.value);
            });
        });
    }
});
</script>
</body>
</html>