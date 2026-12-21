-- Database: tb_mitra_db
-- Aplikasi E-Commerce UMKM Toko Bangunan Mitra (TB Mitra)

CREATE DATABASE IF NOT EXISTS `tb_mitra_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `tb_mitra_db`;

-- --------------------------------------------------------
-- 1. Tabel Users (Role: pelanggan, admin)
-- Catatan: Pengunjung adalah state belum login (tidak perlu baris di tabel users)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('pelanggan', 'admin') NOT NULL DEFAULT 'pelanggan',
  `segment_label` VARCHAR(80) DEFAULT 'Individu / Renovasi',
  `avatar` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. Tabel User Addresses (Alamat pengiriman pelanggan)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_addresses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(60) NOT NULL DEFAULT 'Rumah (Utama)',
  `recipient_name` VARCHAR(120) NOT NULL,
  `recipient_phone` VARCHAR(25) NOT NULL,
  `address_detail` TEXT NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `postal_code` VARCHAR(15) DEFAULT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addresses_user` (`user_id`),
  CONSTRAINT `fk_addresses_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. Tabel Categories (Kategori produk bahan bangunan)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `icon` VARCHAR(60) NOT NULL DEFAULT 'bi-box-seam',
  `description` VARCHAR(255) DEFAULT NULL,
  `rack_location` VARCHAR(80) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. Tabel Products (Produk, harga, stok, batas stok menipis)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `sku` VARCHAR(40) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `price` DECIMAL(12,2) NOT NULL,
  `wholesale_price` DECIMAL(12,2) DEFAULT NULL,
  `wholesale_min_qty` INT UNSIGNED DEFAULT NULL,
  `unit` VARCHAR(30) NOT NULL DEFAULT 'pcs',
  `stock` INT NOT NULL DEFAULT 0,
  `min_stock` INT NOT NULL DEFAULT 10,
  `rack_code` VARCHAR(40) DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_status` (`status`),
  KEY `idx_products_stock` (`stock`, `min_stock`),
  CONSTRAINT `fk_products_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. Tabel Cart Items (Keranjang belanja per pelanggan)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cart_user_product` (`user_id`, `product_id`),
  KEY `idx_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. Tabel Orders (Pesanan, alamat snapshot, metode bayar, status)
-- Metode pembayaran: cash, qris, transfer_bca
-- Status: menunggu_konfirmasi, diproses, dikirim, selesai, dibatalkan
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_code` VARCHAR(35) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `address_id` INT UNSIGNED DEFAULT NULL,
  `shipping_recipient` VARCHAR(120) NOT NULL,
  `shipping_phone` VARCHAR(25) NOT NULL,
  `shipping_address` TEXT NOT NULL,
  `shipping_city` VARCHAR(100) NOT NULL,
  `payment_method` ENUM('cash', 'qris', 'transfer_bca') NOT NULL,
  `payment_status` ENUM('belum_bayar', 'menunggu_verifikasi', 'lunas') NOT NULL DEFAULT 'belum_bayar',
  `order_status` ENUM('menunggu_konfirmasi', 'diproses', 'dikirim', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'menunggu_konfirmasi',
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `shipping_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `notes` TEXT DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `cancelled_by` ENUM('pelanggan', 'admin', 'sistem') DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_invoice` (`invoice_code`),
  KEY `idx_orders_user` (`user_id`),
  KEY `idx_orders_status` (`order_status`),
  KEY `idx_orders_created` (`created_at`),
  CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_address`
    FOREIGN KEY (`address_id`) REFERENCES `user_addresses` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. Tabel Order Items (Rincian item & snapshot harga produk)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `product_name` VARCHAR(160) NOT NULL,
  `product_sku` VARCHAR(40) NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. Tabel Store Settings (Informasi website, alamat, kontak, rekening)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `store_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_name` VARCHAR(120) NOT NULL,
  `tagline` VARCHAR(160) NOT NULL,
  `about_text` TEXT DEFAULT NULL,
  `vision_text` TEXT DEFAULT NULL,
  `mission_text` TEXT DEFAULT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `address` TEXT NOT NULL,
  `operational_hours` VARCHAR(120) NOT NULL DEFAULT 'Senin - Minggu, 08.00 - 20.00 WIB',
  `shipping_schedule` VARCHAR(160) DEFAULT 'Truk ritase berangkat jam 09.00 & 14.00 WIB setiap hari',
  `default_shipping_cost` DECIMAL(12,2) NOT NULL DEFAULT 15000.00,
  `bca_account_number` VARCHAR(40) NOT NULL DEFAULT '1234567890',
  `bca_account_holder` VARCHAR(120) NOT NULL DEFAULT 'Toko Bangunan Mitra',
  `qris_info` VARCHAR(160) NOT NULL DEFAULT 'QRIS TB Mitra - Scan melalui aplikasi pembayaran atau m-banking',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. Tabel Contact Messages (Pesan masuk dari halaman Kontak)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_name` VARCHAR(120) NOT NULL,
  `sender_email` VARCHAR(150) NOT NULL,
  `sender_phone` VARCHAR(25) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('baru', 'dibalas') NOT NULL DEFAULT 'baru',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contact_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Data Awal (Seed Data)
-- Password default untuk contoh: Password123!
-- --------------------------------------------------------
INSERT INTO `users` (`full_name`, `email`, `phone`, `password_hash`, `role`, `segment_label`, `is_active`) VALUES
('Admin TB Mitra', 'admin@tbmitra.id', '0895-3275-11919', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'Administrator', 1),
('Budi Santoso', 'budi.santoso@example.com', '0812-3456-7890', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pelanggan', 'Kontraktor Proyek', 1),
('Sari Dewi', 'sari.dewi@example.com', '0857-1122-3344', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pelanggan', 'Renovasi Rumah', 1);

INSERT INTO `user_addresses` (`user_id`, `label`, `recipient_name`, `recipient_phone`, `address_detail`, `city`, `postal_code`, `is_default`) VALUES
(2, 'Rumah (Utama)', 'Budi Santoso', '0812-3456-7890', 'Jl. Melati No. 12, RT 04/RW 02', 'Kota Depok', '16513', 1),
(3, 'Rumah (Utama)', 'Sari Dewi', '0857-1122-3344', 'Jl. Pangkalan Jati 2 No. 18, RT 03/RW 05', 'Kota Depok', '16513', 1);

INSERT INTO `categories` (`name`, `slug`, `icon`, `description`, `rack_location`, `sort_order`) VALUES
('Semen', 'semen', 'bi-box-seam', 'Semen Portland & komposit untuk struktur, plester, dan acian', 'Gudang A', 1),
('Cat Tembok', 'cat-tembok', 'bi-paint-bucket', 'Cat interior, eksterior, dan pelapis dinding berbagai ukuran', 'Rak Toko 1', 2),
('Bata Merah', 'bata-merah', 'bi-bricks', 'Bata merah dan material dinding berkualitas', 'Area Terbuka A', 3),
('Pipa PVC', 'pipa-pvc', 'bi-bezier2', 'Pipa PVC, knee, sambungan, dan lem instalasi air', 'Rak Toko 2', 4),
('Keramik & Granit', 'keramik-granit', 'bi-grid-3x3', 'Keramik lantai, dinding, dan granit berbagai motif', 'Gudang B', 5),
('Kayu & Triplek', 'kayu-triplek', 'bi-layers', 'Kasau, reng, papan kayu, dan triplek proyek', 'Gudang B', 6),
('Alat Teknik', 'alat-teknik', 'bi-tools', 'Peralatan tukang, kuas, rol cat, dan perlengkapan kerja', 'Rak Toko 3', 7),
('Perlengkapan Sanitasi', 'perlengkapan-sanitasi', 'bi-droplet', 'Wastafel, kran, avur, dan perlengkapan kamar mandi', 'Rak Toko 4', 8);

INSERT INTO `products` (`category_id`, `sku`, `name`, `slug`, `description`, `price`, `wholesale_price`, `wholesale_min_qty`, `unit`, `stock`, `min_stock`, `rack_code`, `image`, `is_featured`, `status`) VALUES
(1, 'SMN-001', 'Semen Portland Tiga Roda 50kg', 'semen-portland-tiga-roda-50kg', 'Semen Portland Komposit kemasan 50 kg standar SNI untuk cor, plester, dan acian.', 75000.00, 72000.00, 20, 'sak', 8, 15, 'A-01', 'assets/img/products/semen-tiga-roda.jpg', 1, 'aktif'),
(2, 'CAT-001', 'Cat Tembok Interior 5 Kg', 'cat-tembok-interior-5-kg', 'Cat dinding interior hasil halus dengan daya tutup optimal.', 180000.00, 170000.00, 10, 'pail', 5, 10, 'T1-02', 'assets/img/products/cat-tembok.jpg', 1, 'aktif'),
(4, 'PIP-001', 'Lem Pipa PVC', 'lem-pipa-pvc', 'Perekat khusus pipa dan fitting PVC agar sambungan rapat dan anti bocor.', 11000.00, 9500.00, 24, 'kaleng', 45, 15, 'T2-01', 'assets/img/products/lem-pvc.jpg', 1, 'aktif'),
(8, 'SNT-001', 'Wastafel Cuci Piring', 'wastafel-cuci-piring', 'Wastafel dapur stainless steel anti karat untuk rumah dan usaha kuliner.', 160000.00, 150000.00, 5, 'unit', 9, 10, 'T4-01', 'assets/img/products/wastafel.jpg', 1, 'aktif'),
(7, 'ALT-001', 'Ring Boss UK 1 cm', 'ring-boss-uk-1-cm', 'Ring penguat baut dan konstruksi ukuran 1 cm.', 6500.00, 5500.00, 50, 'pcs', 120, 25, 'T3-04', 'assets/img/products/ring-boss.jpg', 1, 'aktif'),
(7, 'ALT-002', 'Terminal Dua Lubang', 'terminal-dua-lubang', 'Stop kontak / terminal listrik 2 lubang dengan material tahan panas.', 26500.00, 24000.00, 20, 'pcs', 38, 12, 'T3-02', 'assets/img/products/terminal-listrik.jpg', 1, 'aktif'),
(6, 'KYU-001', 'Paku Kayu 5cm / Kg', 'paku-kayu-5cm-kg', 'Paku besi ukuran 5 cm untuk pekerjaan kayu, rangka, dan bekisting.', 20000.00, 18500.00, 25, 'kg', 65, 15, 'B-03', 'assets/img/products/paku-kayu.jpg', 1, 'aktif'),
(7, 'ALT-003', 'Bak Baki Roller', 'bak-baki-roller', 'Wadah cat untuk kuas rol mempermudah pengecatan dinding.', 12000.00, 10500.00, 20, 'pcs', 30, 10, 'T3-01', 'assets/img/products/bak-roller.jpg', 1, 'aktif');

INSERT INTO `store_settings` (
  `store_name`, `tagline`, `about_text`, `vision_text`, `mission_text`,
  `phone`, `email`, `address`, `operational_hours`, `shipping_schedule`,
  `default_shipping_cost`, `bca_account_number`, `bca_account_holder`, `qris_info`
) VALUES (
  'Toko Bangunan Mitra',
  'JUAL BAHAN BANGUNAN & ALAT-ALAT LISTRIK',
  'Toko Bangunan Mitra hadir memenuhi kebutuhan bahan bangunan dan alat-alat listrik dengan harga grosir serta eceran yang terjangkau dan pelayanan ramah.',
  'Menjadi toko bahan bangunan terpercaya dalam menyediakan produk berkualitas dengan harga terjangkau untuk kebutuhan pembangunan masyarakat.',
  '1. Menyediakan bahan bangunan berkualitas.\n2. Menawarkan harga grosir dan eceran yang bersaing.\n3. Memberikan pelayanan ramah dan pengiriman tepat waktu.\n4. Menjaga kepercayaan dan kepuasan pelanggan.',
  '0895-3275-11919',
  'mitra@tokobangunan.id',
  'Jl. Pangkalan Jati 2 No. 8a, Kota Depok',
  'Senin - Minggu, 08.00 - 20.00 WIB',
  'Armada pengiriman beroperasi setiap hari sesuai jadwal ritase toko',
  15000.00,
  '1234567890',
  'Toko Bangunan Mitra',
  'Scan kode QRIS resmi Toko Bangunan Mitra saat konfirmasi pembayaran'
);