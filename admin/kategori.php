<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

function cat_make_slug(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'kategori-' . time();
}

$allowedIcons = [
    'bi-box-seam'    => 'Kotak / Semen',
    'bi-paint-bucket'=> 'Cat & Pelapis',
    'bi-bricks'      => 'Bata & Dinding',
    'bi-bezier2'     => 'Pipa & Fitting',
    'bi-grid-3x3'    => 'Keramik & Granit',
    'bi-layers'      => 'Kayu & Triplek',
    'bi-tools'       => 'Alat Teknik',
    'bi-droplet'     => 'Sanitasi & Air',
    'bi-lightning'   => 'Alat Listrik',
    'bi-building'    => 'Konstruksi',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: kategori.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_category' || $action === 'update_category') {
        $catId       = (int) ($_POST['category_id'] ?? 0);
        $name        = trim((string) ($_POST['name'] ?? ''));
        $icon        = (string) ($_POST['icon'] ?? 'bi-box-seam');
        $description = trim((string) ($_POST['description'] ?? ''));
        $rackLoc     = trim((string) ($_POST['rack_location'] ?? ''));
        $sortOrder   = (int) ($_POST['sort_order'] ?? 0);

        if (!array_key_exists($icon, $allowedIcons)) {
            $icon = 'bi-box-seam';
        }

        if ($name === '') {
            set_flash('danger', 'Nama kategori wajib diisi.');
            header('Location: kategori.php');
            exit;
        }

        $slug = cat_make_slug($name);

        try {
            if ($action === 'create_category') {
                // Pastikan slug unik
                $stmtChk = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE slug = :slug');
                $stmtChk->execute([':slug' => $slug]);
                if ((int) $stmtChk->fetchColumn() > 0) {
                    $slug .= '-' . random_int(10, 99);
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO categories (name, slug, icon, description, rack_location, sort_order)
                     VALUES (:name, :slug, :icon, :desc, :rack, :sort)'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':slug' => $slug,
                    ':icon' => $icon,
                    ':desc' => $description !== '' ? $description : null,
                    ':rack' => $rackLoc !== '' ? $rackLoc : null,
                    ':sort' => $sortOrder,
                ]);
                set_flash('success', 'Kategori "' . $name . '" berhasil ditambahkan.');
            } elseif ($action === 'update_category' && $catId > 0) {
                $stmtChk = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE slug = :slug AND id != :id');
                $stmtChk->execute([':slug' => $slug, ':id' => $catId]);
                if ((int) $stmtChk->fetchColumn() > 0) {
                    $slug .= '-' . $catId;
                }

                $stmt = $pdo->prepare(
                    'UPDATE categories
                     SET name = :name, slug = :slug, icon = :icon,
                         description = :desc, rack_location = :rack, sort_order = :sort
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':slug' => $slug,
                    ':icon' => $icon,
                    ':desc' => $description !== '' ? $description : null,
                    ':rack' => $rackLoc !== '' ? $rackLoc : null,
                    ':sort' => $sortOrder,
                    ':id'   => $catId,
                ]);
                set_flash('success', 'Kategori "' . $name . '" berhasil diperbarui.');
            }
        } catch (Throwable $e) {
            error_log('Category save error: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan kategori.');
        }

        header('Location: kategori.php');
        exit;
    }

    if ($action === 'delete_category') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        if ($catId > 0) {
            $stmtUsed = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = :id');
            $stmtUsed->execute([':id' => $catId]);
            if ((int) $stmtUsed->fetchColumn() > 0) {
                set_flash('warning', 'Kategori tidak dapat dihapus karena masih memiliki produk terdaftar.');
            } else {
                $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $catId]);
                set_flash('success', 'Kategori berhasil dihapus.');
            }
        }
        header('Location: kategori.php');
        exit;
    }

    if ($action === 'update_category_min_stock') {
        $catId    = (int) ($_POST['category_id'] ?? 0);
        $minStock = max(0, (int) ($_POST['min_stock'] ?? LOW_STOCK_THRESHOLD));

        if ($catId > 0) {
            $stmt = $pdo->prepare('UPDATE products SET min_stock = :min_stock WHERE category_id = :cid');
            $stmt->execute([':min_stock' => $minStock, ':cid' => $catId]);
            set_flash('success', 'Batas minimum stok seluruh produk pada kategori tersebut diperbarui menjadi ' . $minStock . ' unit.');
        }
        header('Location: kategori.php');
        exit;
    }
}

$searchCat = trim((string) ($_GET['q'] ?? ''));
$sortCat   = (string) ($_GET['sort'] ?? 'terbanyak');

$sql = 'SELECT c.*,
               COUNT(p.id) AS total_items,
               COALESCE(SUM(CASE WHEN p.status = "aktif" THEN 1 ELSE 0 END), 0) AS active_items,
               COALESCE(SUM(CASE WHEN p.status = "aktif" AND p.stock <= p.min_stock THEN 1 ELSE 0 END), 0) AS low_stock_items
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id';

$params = [];
if ($searchCat !== '') {
    $sql .= ' WHERE c.name LIKE :q OR c.description LIKE :q2 OR c.rack_location LIKE :q3';
    $like = '%' . $searchCat . '%';
    $params[':q']  = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$sql .= ' GROUP BY c.id';
$sql .= match ($sortCat) {
    'nama_az' => ' ORDER BY c.name ASC',
    'urutan'  => ' ORDER BY c.sort_order ASC, c.name ASC',
    default   => ' ORDER BY total_items DESC, c.sort_order ASC, c.name ASC',
};

$stmtCats = $pdo->prepare($sql);
$stmtCats->execute($params);
$categories = $stmtCats->fetchAll();

$totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$totalProductsAll = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE status = "aktif"')->fetchColumn();
$totalLowStockAll = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE status = "aktif" AND stock <= min_stock')->fetchColumn();

$flash     = get_flash();
$pageTitle = 'Kelola Kategori - Admin ' . STORE_NAME;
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

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavCat">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavCat">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="produk.php"><i class="bi bi-box-seam me-1"></i> Produk</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="kategori.php"><i class="bi bi-tags me-1"></i> Kategori</a></li>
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

        <!-- Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <span class="badge bg-primary-subtle text-primary fw-semibold mb-1">Katalog Master</span>
                <h1 class="h3 fw-bold text-dark mb-1">Kelola Kategori</h1>
                <p class="small text-muted mb-0">Atur klasifikasi kategori produk, lokasi rak/gudang, dan ambang stok minimum</p>
            </div>
            <button type="button" class="btn btn-primary fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#categoryModal">
                <i class="bi bi-plus-lg me-1"></i> Tambah Kategori
            </button>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <!-- Ringkasan Kategori -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-3">
                    <div class="small text-muted fw-semibold">Total Kategori</div>
                    <div class="h3 fw-bold text-primary mb-0"><?= $totalCategories ?> Kategori</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-3">
                    <div class="small text-muted fw-semibold">Total Item Aktif</div>
                    <div class="h3 fw-bold text-dark mb-0"><?= number_format($totalProductsAll, 0, ',', '.') ?> Produk</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-3">
                    <div class="small text-muted fw-semibold">Produk Stok Menipis</div>
                    <div class="h3 fw-bold <?= $totalLowStockAll > 0 ? 'text-danger' : 'text-success' ?> mb-0">
                        <?= $totalLowStockAll ?> Item
                    </div>
                </div>
            </div>
        </div>

        <!-- Pencarian & Urutan -->
        <div class="card border rounded-4 bg-white shadow-2xs p-3 mb-4">
            <form action="kategori.php" method="GET" class="row g-2 align-items-center">
                <div class="col-md-7">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" class="form-control border-start-0"
                               placeholder="Cari kategori (misal: Semen, Cat, Pipa, Gudang)..."
                               value="<?= htmlspecialchars($searchCat) ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="sort" class="form-select" onchange="this.form.submit()">
                        <option value="terbanyak" <?= $sortCat === 'terbanyak' ? 'selected' : '' ?>>Urutkan: Produk Terbanyak</option>
                        <option value="nama_az" <?= $sortCat === 'nama_az' ? 'selected' : '' ?>>Urutkan: Nama (A - Z)</option>
                        <option value="urutan" <?= $sortCat === 'urutan' ? 'selected' : '' ?>>Urutkan: Nomor Urut</option>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <a href="kategori.php" class="btn btn-light border btn-sm py-2">Reset</a>
                </div>
            </form>
        </div>

        <!-- Grid Kartu Kategori -->
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4">
            <?php foreach ($categories as $cat): ?>
                <?php
                $itemCnt = (int) $cat['total_items'];
                $lowCnt  = (int) $cat['low_stock_items'];
                $share   = $totalProductsAll > 0 ? round(((int) $cat['active_items'] / $totalProductsAll) * 100, 1) : 0;
                ?>
                <div class="col">
                    <div class="card border rounded-4 bg-white shadow-2xs h-100 p-4 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"
                                     style="width: 48px; height: 48px; flex-shrink: 0;">
                                    <i class="bi <?= htmlspecialchars((string) $cat['icon']) ?> fs-4"></i>
                                </div>
                                <div>
                                    <h2 class="h6 fw-bold text-dark mb-0"><?= htmlspecialchars((string) $cat['name']) ?></h2>
                                    <small class="text-muted">
                                        <?= $itemCnt ?> Produk &bull; <?= $share ?>% porsi aktif
                                    </small>
                                </div>
                            </div>

                            <?php if ($lowCnt > 0): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                    <?= $lowCnt ?> Stok Menipis
                                </span>
                            <?php endif; ?>
                        </div>

                        <p class="small text-secondary mb-3">
                            <?= htmlspecialchars((string) ($cat['description'] ?: 'Klasifikasi produk bahan bangunan & perlengkapan toko.')) ?>
                        </p>

                        <div class="small text-muted mb-3">
                            <i class="bi bi-geo-alt me-1 text-primary"></i>
                            Lokasi: <strong class="text-dark"><?= htmlspecialchars((string) ($cat['rack_location'] ?: 'Belum diatur')) ?></strong>
                        </div>

                        <!-- Form Atur Ambang Minimum Stok per Kategori -->
                        <form action="kategori.php" method="POST" class="bg-light rounded-3 p-2 px-3 border mb-3 mt-auto">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_category_min_stock">
                            <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">

                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <label class="small text-secondary mb-0 text-nowrap">Batas Min. Stok:</label>
                                <div class="input-group input-group-sm" style="max-width: 155px;">
                                    <input type="number" name="min_stock" class="form-control" min="0"
                                           value="<?= (int) LOW_STOCK_THRESHOLD ?>" required>
                                    <button type="submit" class="btn btn-outline-primary fw-semibold">Terapkan</button>
                                </div>
                            </div>
                        </form>

                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <a href="produk.php?category_id=<?= (int) $cat['id'] ?>" class="small fw-semibold text-primary text-decoration-none">
                                Lihat Produk <i class="bi bi-arrow-right"></i>
                            </a>

                            <div class="d-flex gap-2">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm edit-cat-btn"
                                        data-bs-toggle="modal"
                                        data-bs-target="#categoryModal"
                                        data-id="<?= (int) $cat['id'] ?>"
                                        data-name="<?= htmlspecialchars((string) $cat['name'], ENT_QUOTES) ?>"
                                        data-icon="<?= htmlspecialchars((string) $cat['icon'], ENT_QUOTES) ?>"
                                        data-description="<?= htmlspecialchars((string) ($cat['description'] ?? ''), ENT_QUOTES) ?>"
                                        data-rack="<?= htmlspecialchars((string) ($cat['rack_location'] ?? ''), ENT_QUOTES) ?>"
                                        data-sort="<?= (int) $cat['sort_order'] ?>">
                                    <i class="bi bi-pencil"></i> Ubah
                                </button>

                                <form action="kategori.php" method="POST" class="d-inline"
                                      onsubmit="return confirm('Hapus kategori ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus Kategori">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<!-- Modal Tambah / Ubah Kategori -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="kategori.php" method="POST" id="categoryForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" id="catFormAction" value="create_category">
                <input type="hidden" name="category_id" id="catId" value="0">

                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="categoryModalTitle">Tambah Kategori Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label small fw-semibold">Nama Kategori *</label>
                        <input type="text" name="name" id="catName" class="form-control" placeholder="Contoh: Besi & Baja" required>
                    </div>

                    <div class="row g-2">
                        <div class="col-sm-7">
                            <label class="form-label small fw-semibold">Ikon Kategori</label>
                            <select name="icon" id="catIcon" class="form-select">
                                <?php foreach ($allowedIcons as $iconKey => $iconLabel): ?>
                                    <option value="<?= htmlspecialchars($iconKey) ?>"><?= htmlspecialchars($iconLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label small fw-semibold">Urutan Tampil</label>
                            <input type="number" name="sort_order" id="catSort" class="form-control" value="0">
                        </div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Lokasi Rak / Area Gudang</label>
                        <input type="text" name="rack_location" id="catRack" class="form-control" placeholder="Contoh: Gudang A / Rak Toko 1">
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Deskripsi Singkat</label>
                        <textarea name="description" id="catDescription" rows="2" class="form-control"
                                  placeholder="Keterangan singkat jenis produk dalam kategori ini"></textarea>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan Kategori</button>
                </div>
            </form>
        </div>
    </div>
</div>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container-fluid px-lg-4 d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <span>&copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?> &bull; Admin Panel</span>
        <span>Hak Akses: Administrator</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl   = document.getElementById('categoryModal');
    const titleEl   = document.getElementById('categoryModalTitle');
    const actionEl  = document.getElementById('catFormAction');
    const idEl      = document.getElementById('catId');

    modalEl.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (btn && btn.classList.contains('edit-cat-btn')) {
            titleEl.textContent  = 'Ubah Kategori';
            actionEl.value     = 'update_category';
            idEl.value         = btn.dataset.id || '0';
            document.getElementById('catName').value        = btn.dataset.name || '';
            document.getElementById('catIcon').value        = btn.dataset.icon || 'bi-box-seam';
            document.getElementById('catSort').value        = btn.dataset.sort || '0';
            document.getElementById('catRack').value        = btn.dataset.rack || '';
            document.getElementById('catDescription').value = btn.dataset.description || '';
        } else {
            titleEl.textContent  = 'Tambah Kategori Baru';
            actionEl.value     = 'create_category';
            idEl.value         = '0';
            document.getElementById('categoryForm').reset();
        }
    });
});
</script>
</body>
</html>