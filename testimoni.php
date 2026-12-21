<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/review-helpers.php';

$pdo = get_db();

// Tanpa ?id= => tampilkan testimoni semua produk
$productId  = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$globalMode = $productId <= 0;
$product    = null;

if (!$globalMode) {
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.price, p.unit, p.image, c.name AS category_name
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
}

// Kondisi dasar (hanya produk aktif)
$joinSql   = 'FROM product_reviews r INNER JOIN products p ON p.id = r.product_id AND p.status = "aktif"';
$where     = $globalMode ? '1 = 1' : 'r.product_id = :pid';
$baseParam = $globalMode ? [] : [':pid' => $productId];

// Distribusi rating (untuk ringkasan & filter)
$stmtDist = $pdo->prepare("SELECT r.rating, COUNT(*) AS total $joinSql WHERE $where GROUP BY r.rating");
$stmtDist->execute($baseParam);
$dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$sumRating = 0;
foreach ($stmtDist->fetchAll() as $row) {
    $r = (int) $row['rating'];
    if (isset($dist[$r])) {
        $dist[$r]   = (int) $row['total'];
        $sumRating += $r * (int) $row['total'];
    }
}
$totalReviews = array_sum($dist);
$avgRating    = $totalReviews > 0 ? $sumRating / $totalReviews : 0.0;

// Filter & pagination
$filterRating = isset($_GET['rating']) && ctype_digit((string) $_GET['rating']) && (int) $_GET['rating'] >= 1 && (int) $_GET['rating'] <= 5
    ? (int) $_GET['rating'] : 0;
$perPage       = 10;
$totalFiltered = $filterRating > 0 ? $dist[$filterRating] : $totalReviews;
$totalPages    = max(1, (int) ceil($totalFiltered / $perPage));
$page          = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? (int) $_GET['page'] : 1;
$page          = min(max($page, 1), $totalPages);
$offset        = ($page - 1) * $perPage;

$userNameCol = review_user_name_column($pdo);
$sql = 'SELECT r.rating, r.comment, r.created_at, p.id AS product_id, p.name AS product_name,
               u.' . $userNameCol . ' AS reviewer_name
        FROM product_reviews r
        INNER JOIN products p ON p.id = r.product_id AND p.status = "aktif"
        LEFT JOIN users u ON u.id = r.user_id
        WHERE ' . $where;
if ($filterRating > 0) {
    $sql .= ' AND r.rating = :rt';
}
$sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT :lim OFFSET :off';

$stmtList = $pdo->prepare($sql);
if (!$globalMode) {
    $stmtList->bindValue(':pid', $productId, PDO::PARAM_INT);
}
if ($filterRating > 0) {
    $stmtList->bindValue(':rt', $filterRating, PDO::PARAM_INT);
}
$stmtList->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':off', $offset, PDO::PARAM_INT);
$stmtList->execute();
$reviews = $stmtList->fetchAll();

$imgSrc = $product && !empty($product['image']) ? $product['image'] : 'https://placehold.co/600x420/e2e8f0/1e3a8a?text=TB+Mitra';

$buildUrl = static function (array $extra) use ($productId, $globalMode, $filterRating): string {
    $q = array_merge(
        $globalMode ? [] : ['id' => $productId],
        $filterRating > 0 ? ['rating' => $filterRating] : [],
        $extra
    );
    $q = array_filter($q, static fn($v) => $v !== null && $v !== 0);
    return 'testimoni.php' . ($q ? '?' . http_build_query($q) : '');
};
$clearFilterUrl = $globalMode ? 'testimoni.php' : 'testimoni.php?id=' . $productId;

$pageTitle = ($globalMode ? 'Testimoni Pelanggan' : 'Testimoni ' . htmlspecialchars($product['name'])) . ' - ' . STORE_NAME;
$activeNav = $globalMode ? 'beranda' : 'katalog';

require_once __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-lg-5 bg-light min-vh-75">
    <div class="container">

        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Beranda</a></li>
                <?php if ($globalMode): ?>
                    <li class="breadcrumb-item active" aria-current="page">Testimoni Pelanggan</li>
                <?php else: ?>
                    <li class="breadcrumb-item"><a href="katalog.php" class="text-decoration-none">Katalog</a></li>
                    <li class="breadcrumb-item">
                        <a href="produk-detail.php?id=<?= (int) $product['id'] ?>" class="text-decoration-none">
                            <?= htmlspecialchars($product['name']) ?>
                        </a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Testimoni</li>
                <?php endif; ?>
            </ol>
        </nav>

        <div class="row g-4">
            <!-- Ringkasan -->
            <div class="col-lg-4">
                <div class="card border rounded-4 bg-white shadow-2xs p-4">
                    <?php if ($globalMode): ?>
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="rounded-3 bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center"
                                  style="width: 56px; height: 56px;">
                                <i class="bi bi-chat-quote fs-3"></i>
                            </span>
                            <div>
                                <h1 class="h6 fw-bold text-dark mb-0">Testimoni Pelanggan</h1>
                                <div class="small text-muted">Semua produk TB Mitra</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <img src="<?= htmlspecialchars($imgSrc) ?>"
                                 alt="<?= htmlspecialchars($product['name']) ?>"
                                 class="rounded-3 object-fit-cover border"
                                 style="width: 72px; height: 72px;"
                                 onerror="this.src='https://placehold.co/600x420/e2e8f0/1e3a8a?text=TB+Mitra'">
                            <div>
                                <div class="small text-muted"><?= htmlspecialchars($product['category_name']) ?></div>
                                <h1 class="h6 fw-bold text-dark mb-0"><?= htmlspecialchars($product['name']) ?></h1>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="text-center py-3 border-top border-bottom mb-3">
                        <div class="display-5 fw-bold text-dark"><?= number_format($avgRating, 1) ?></div>
                        <div class="fs-5"><?= render_stars((float) $avgRating) ?></div>
                        <div class="small text-muted mt-1"><?= $totalReviews ?> testimoni</div>
                    </div>

                    <div class="d-grid gap-2 mb-2">
                        <?php for ($s = 5; $s >= 1; $s--): ?>
                            <?php $pct = $totalReviews > 0 ? round($dist[$s] / $totalReviews * 100) : 0; ?>
                            <a href="<?= htmlspecialchars($buildUrl(['rating' => $s, 'page' => null])) ?>"
                               class="d-flex align-items-center gap-2 text-decoration-none small <?= $filterRating === $s ? 'fw-bold' : 'text-secondary' ?>">
                                <span style="width: 32px;"><?= $s ?> <i class="bi bi-star-fill text-warning"></i></span>
                                <div class="progress flex-grow-1" style="height: 8px;">
                                    <div class="progress-bar bg-warning" style="width: <?= $pct ?>%"></div>
                                </div>
                                <span class="text-end" style="width: 28px;"><?= $dist[$s] ?></span>
                            </a>
                        <?php endfor; ?>
                    </div>

                    <div class="d-grid gap-2 mt-4">
                        <?php if ($filterRating > 0): ?>
                            <a href="<?= htmlspecialchars($clearFilterUrl) ?>" class="btn btn-outline-secondary btn-sm py-2">
                                <i class="bi bi-x-circle me-1"></i>Hapus filter
                            </a>
                        <?php endif; ?>
                        <?php if ($globalMode): ?>
                            <a href="katalog.php" class="btn btn-primary btn-sm py-2 fw-semibold">
                                <i class="bi bi-grid me-1"></i>Lihat Katalog
                            </a>
                        <?php else: ?>
                            <a href="produk-detail.php?id=<?= (int) $product['id'] ?>" class="btn btn-primary btn-sm py-2 fw-semibold">
                                <i class="bi bi-arrow-left me-1"></i>Kembali ke Produk
                            </a>
                            <a href="testimoni.php" class="btn btn-outline-primary btn-sm py-2 fw-semibold">Semua Testimoni</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Daftar testimoni -->
            <div class="col-lg-8">
                <h2 class="h5 fw-bold text-dark mb-3">
                    Testimoni Pembeli
                    <?php if ($filterRating > 0): ?>
                        <span class="badge bg-warning-subtle text-dark fw-semibold ms-1"><?= $filterRating ?> bintang</span>
                    <?php endif; ?>
                </h2>

                <?php if (empty($reviews)): ?>
                    <div class="card border rounded-4 bg-white p-5 text-center shadow-2xs">
                        <i class="bi bi-chat-square-text display-5 text-secondary mb-3"></i>
                        <p class="text-muted mb-0">
                            <?= $filterRating > 0 ? 'Tidak ada testimoni dengan rating tersebut.' : 'Belum ada testimoni.' ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="d-grid gap-3">
                        <?php foreach ($reviews as $rv): ?>
                            <div class="card border rounded-4 bg-white shadow-2xs p-3 p-lg-4">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="rounded-circle bg-primary-subtle text-primary fw-bold d-inline-flex align-items-center justify-content-center"
                                              style="width: 38px; height: 38px;">
                                            <?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($rv['reviewer_name'] ?? 'P'), 0, 1))) ?>
                                        </span>
                                        <div>
                                            <div class="fw-semibold text-dark small"><?= htmlspecialchars(mask_reviewer_name((string) ($rv['reviewer_name'] ?? ''))) ?></div>
                                            <div class="small"><?= render_stars((float) $rv['rating']) ?></div>
                                        </div>
                                    </div>
                                    <span class="small text-muted text-nowrap"><?= date('d M Y', strtotime((string) $rv['created_at'])) ?></span>
                                </div>
                                <?php if ($globalMode): ?>
                                    <div class="small mt-2">
                                        <span class="text-muted">Produk:</span>
                                        <a href="testimoni.php?id=<?= (int) $rv['product_id'] ?>" class="text-decoration-none fw-semibold">
                                            <?= htmlspecialchars($rv['product_name']) ?>
                                        </a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($rv['comment'])): ?>
                                    <p class="text-secondary mb-0 mt-2" style="line-height: 1.6;">
                                        <?= nl2br(htmlspecialchars($rv['comment'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav class="mt-4" aria-label="Halaman testimoni">
                            <ul class="pagination justify-content-center mb-0">
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars($buildUrl(['page' => $page - 1])) ?>">&laquo;</a>
                                </li>
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= htmlspecialchars($buildUrl(['page' => $i])) ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars($buildUrl(['page' => $page + 1])) ?>">&raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
