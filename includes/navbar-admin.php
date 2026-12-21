<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$storeDisplayName = defined('STORE_NAME') ? STORE_NAME : 'Toko Bangunan Mitra';
$currentScript    = basename((string) ($_SERVER['PHP_SELF'] ?? ''));

$activeNavKey = $activeAdminNav ?? match ($currentScript) {
    'dashboard.php'       => 'dashboard',
    'produk.php'          => 'produk',
    'kategori.php'        => 'kategori',
    'pesanan.php'         => 'pesanan',
    'pelanggan.php'       => 'pelanggan',
    'laporan.php'         => 'laporan',
    'pengaturan-toko.php' => 'pengaturan',
    default               => 'dashboard',
};

$adminLowStockCount = 0;
if (function_exists('get_db')) {
    try {
        $adminLowStockCount = (int) get_db()->query(
            'SELECT COUNT(*) FROM products WHERE status = "aktif" AND stock <= min_stock'
        )->fetchColumn();
    } catch (Throwable $e) {
        $adminLowStockCount = 0;
    }
}

$adminNavItems = [
    'dashboard'  => ['href' => 'dashboard.php',       'icon' => 'bi-speedometer2',   'label' => 'Dashboard'],
    'produk'     => ['href' => 'produk.php',          'icon' => 'bi-box-seam',       'label' => 'Produk'],
    'kategori'   => ['href' => 'kategori.php',        'icon' => 'bi-tags',           'label' => 'Kategori'],
    'pesanan'    => ['href' => 'pesanan.php',         'icon' => 'bi-receipt',        'label' => 'Pesanan'],
    'pelanggan'  => ['href' => 'pelanggan.php',       'icon' => 'bi-people',         'label' => 'Pelanggan'],
    'laporan'    => ['href' => 'laporan.php',         'icon' => 'bi-bar-chart-line', 'label' => 'Laporan'],
    'pengaturan' => ['href' => 'pengaturan-toko.php', 'icon' => 'bi-gear',           'label' => 'Info Toko'],
];
?>

<style>
    :root {
        /* Ubah lebar default sidebar sesuai keinginan, misal: 220px, 260px, atau 300px */
        --admin-sidebar-width: 250px;
        --admin-sidebar-min: 185px;
        --admin-sidebar-max: 420px;
    }

    @media (min-width: 992px) {
        .admin-sidebar {
            width: var(--admin-sidebar-width);
            min-width: var(--admin-sidebar-min);
            max-width: var(--admin-sidebar-max);
            min-height: 100vh;
            position: relative;
        }

        .admin-sidebar.is-resizing {
            user-select: none;
        }

        .admin-sidebar-resizer {
            position: absolute;
            top: 0;
            right: -3px;
            width: 6px;
            height: 100%;
            cursor: col-resize;
            z-index: 30;
            transition: background-color 0.15s ease;
        }

        .admin-sidebar-resizer:hover,
        .admin-sidebar.is-resizing .admin-sidebar-resizer {
            background-color: var(--bs-primary);
            opacity: 0.45;
        }
    }

    @media print {
        .no-print {
            display: none !important;
        }
    }
</style>

<aside id="adminSidebar"
       class="bg-white border-end shadow-2xs sticky-lg-top align-self-lg-start w-100 admin-sidebar no-print">
    <div class="d-flex flex-column h-100 p-3">
        <!-- Brand & Tombol Toggle Mobile -->
        <div class="d-flex align-items-center justify-content-between mb-lg-3">
            <a class="d-flex align-items-center gap-2 text-decoration-none min-w-0" href="dashboard.php">
                <span class="bg-primary text-white fw-bold rounded-2 px-2 py-1 flex-shrink-0">
                    <i class="bi bi-shield-lock"></i>
                </span>
                <span class="lh-1 text-truncate">
                    <span class="fw-bold text-primary d-block fs-6 text-truncate">Admin Panel</span>
                    <span class="text-secondary fw-semibold d-block text-truncate" style="font-size: 0.7rem;">
                        <?= htmlspecialchars($storeDisplayName) ?>
                    </span>
                </span>
            </a>

            <button class="btn btn-outline-secondary btn-sm d-lg-none flex-shrink-0" type="button"
                    data-bs-toggle="collapse" data-bs-target="#adminSidebarCollapse"
                    aria-controls="adminSidebarCollapse" aria-expanded="false"
                    aria-label="Buka navigasi admin">
                <i class="bi bi-list fs-5"></i>
            </button>
        </div>

        <!-- Menu & Tombol Aksi -->
        <div class="collapse d-lg-flex flex-column flex-grow-1 mt-2 mt-lg-0" id="adminSidebarCollapse">
            <ul class="nav nav-pills flex-column gap-1 small fw-semibold mb-3">
                <?php foreach ($adminNavItems as $key => $item): ?>
                    <?php $isActive = ($activeNavKey === $key); ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 rounded-3 d-flex align-items-center justify-content-between gap-2 <?= $isActive ? 'active bg-primary-subtle text-primary' : 'text-secondary' ?>"
                           href="<?= htmlspecialchars($item['href']) ?>"
                           <?= $isActive ? 'aria-current="page"' : '' ?>>
                            <span class="d-flex align-items-center text-truncate">
                                <i class="bi <?= htmlspecialchars($item['icon']) ?> me-2 fs-6 flex-shrink-0"></i>
                                <span class="text-truncate"><?= htmlspecialchars($item['label']) ?></span>
                            </span>
                            <?php if ($key === 'produk' && $adminLowStockCount > 0): ?>
                                <span class="badge bg-warning text-dark rounded-pill flex-shrink-0">
                                    <?= (int) $adminLowStockCount ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="mt-auto pt-3 border-top d-flex flex-column gap-2">
                <?php if ($adminLowStockCount > 0): ?>
                    <a href="produk.php?filter_stock=low"
                       class="btn btn-warning-subtle border border-warning-subtle text-dark btn-sm rounded-3 px-3 py-2 fw-semibold d-flex align-items-center justify-content-between">
                        <span class="text-truncate">
                            <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                            Stok Menipis
                        </span>
                        <span class="badge bg-warning text-dark rounded-pill flex-shrink-0">
                            <?= (int) $adminLowStockCount ?>
                        </span>
                    </a>
                <?php endif; ?>

                <a href="../index.php" class="btn btn-outline-secondary btn-sm py-2 text-start text-nowrap" title="Lihat Website Toko">
                    <i class="bi bi-globe me-2"></i> Toko
                </a>

                <a href="../logout.php" class="btn btn-outline-danger btn-sm py-2 fw-semibold text-start text-nowrap">
                    <i class="bi bi-box-arrow-right me-2"></i> Logout
                </a>
            </div>
        </div>
    </div>

    <!-- Handle geser lebar sidebar di desktop -->
    <div id="adminSidebarResizer" class="admin-sidebar-resizer d-none d-lg-block"
         title="Tarik untuk mengubah lebar sidebar"></div>
</aside>

<script>
(function () {
    const sidebar = document.getElementById('adminSidebar');
    const resizer = document.getElementById('adminSidebarResizer');
    if (!sidebar || !resizer) return;

    const storageKey = 'admin_sidebar_width_px';
    const minW = 185;
    const maxW = 420;

    const setSidebarWidth = (px) => {
        const clamped = Math.min(maxW, Math.max(minW, px));
        document.documentElement.style.setProperty('--admin-sidebar-width', `${clamped}px`);
    };

    const saved = localStorage.getItem(storageKey);
    if (saved && !Number.isNaN(parseInt(saved, 10))) {
        setSidebarWidth(parseInt(saved, 10));
    }

    resizer.addEventListener('pointerdown', (e) => {
        if (window.innerWidth < 992) return;
        e.preventDefault();
        sidebar.classList.add('is-resizing');
        resizer.setPointerCapture(e.pointerId);

        const onMove = (ev) => {
            setSidebarWidth(ev.clientX);
        };

        const onUp = () => {
            sidebar.classList.remove('is-resizing');
            const current = parseInt(
                getComputedStyle(document.documentElement).getPropertyValue('--admin-sidebar-width'),
                10
            );
            if (!Number.isNaN(current)) {
                localStorage.setItem(storageKey, String(current));
            }
            resizer.removeEventListener('pointermove', onMove);
            resizer.removeEventListener('pointerup', onUp);
        };

        resizer.addEventListener('pointermove', onMove);
        resizer.addEventListener('pointerup', onUp);
    });
})();
</script>