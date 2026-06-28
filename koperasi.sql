-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 28, 2026 at 10:39 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `koperasi`
--

-- --------------------------------------------------------

--
-- Table structure for table `angsuran`
--

CREATE TABLE `angsuran` (
  `id` int(11) NOT NULL,
  `id_pinjaman` int(11) NOT NULL,
  `jumlah_setor` decimal(15,2) NOT NULL,
  `waktu_bayar` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `angsuran`
--

INSERT INTO `angsuran` (`id`, `id_pinjaman`, `jumlah_setor`, `waktu_bayar`) VALUES
(1, 2, 560000.00, '2026-06-23 06:53:15'),
(2, 5, 516666.67, '2026-06-23 15:02:04'),
(3, 8, 3083333.33, '2026-06-23 15:19:52'),
(4, 8, 3083333.33, '2026-06-23 15:25:53'),
(5, 8, 3083333.33, '2026-06-23 15:32:10'),
(6, 4, 308333.33, '2026-06-23 15:37:38'),
(7, 8, 3083333.33, '2026-06-23 15:43:45'),
(8, 8, 3083333.33, '2026-06-23 16:20:58'),
(9, 8, 3083333.00, '2026-06-23 11:32:23'),
(10, 6, 620000.00, '2026-06-23 16:33:37'),
(11, 5, 516666.67, '2026-06-23 16:35:45'),
(12, 6, 555933.33, '2026-06-23 16:36:07'),
(13, 7, 35333.33, '2026-06-23 16:38:49'),
(14, 8, 3083333.33, '2026-06-23 16:39:49'),
(15, 8, 3083333.33, '2026-06-23 16:40:05'),
(16, 2, 560000.00, '2026-06-24 09:15:43'),
(17, 2, 560000.00, '2026-06-27 10:32:37');

-- --------------------------------------------------------

--
-- Table structure for table `barang_retail`
--

CREATE TABLE `barang_retail` (
  `id` int(11) NOT NULL,
  `nama_barang` varchar(255) NOT NULL,
  `harga` int(11) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `barang_retail`
--

INSERT INTO `barang_retail` (`id`, `nama_barang`, `harga`, `stok`, `created_at`) VALUES
(1, 'Beras_Ramos 5kg', 56000, 50, '2026-06-23 10:18:25');

-- --------------------------------------------------------

--
-- Table structure for table `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id` int(11) NOT NULL,
  `waktu_aktivitas` timestamp NOT NULL DEFAULT current_timestamp(),
  `operator` varchar(100) DEFAULT NULL,
  `role_akses` varchar(50) DEFAULT NULL,
  `aktivitas_operasional` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `log_aktivitas`
--

INSERT INTO `log_aktivitas` (`id`, `waktu_aktivitas`, `operator`, `role_akses`, `aktivitas_operasional`) VALUES
(1, '2026-06-23 04:11:32', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk Arjuna sebesar Rp 5.000.000 dengan tenor 12 bulan.'),
(2, '2026-06-23 04:28:52', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk Arjuna sebesar Rp 3.000.000 dengan tenor 6 bulan.'),
(3, '2026-06-22 23:42:44', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-2 dengan keputusan: Disetujui'),
(4, '2026-06-22 23:46:21', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-1 dengan keputusan: Ditolak'),
(5, '2026-06-23 04:47:39', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk Arjuna sebesar Rp 4.000.000 dengan tenor 12 bulan.'),
(6, '2026-06-22 23:52:03', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-3 dengan keputusan: Ditolak'),
(7, '2026-06-23 04:53:15', 'Bayu Adrian', 'Staff', 'Menerima setoran pinjaman bulanan otomatis untuk ID Kredit #PNJ-2 sebesar Rp 560.000'),
(8, '2026-06-23 04:58:47', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk Putri Andriyani sebesar Rp 5.000.000 dengan tenor 24 bulan.'),
(9, '2026-06-22 23:59:17', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-4 dengan keputusan: Disetujui'),
(10, '2026-06-23 06:29:50', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk rapli sinaga sebesar Rp 5.000.000 dengan tenor 12 bulan.'),
(11, '2026-06-23 01:30:16', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-5 dengan keputusan: Disetujui'),
(12, '2026-06-23 08:06:01', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk rapli sinaga sebesar Rp 6.000.000 dengan tenor 12 bulan.'),
(13, '2026-06-23 03:06:27', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-6 dengan keputusan: Disetujui'),
(14, '2026-06-23 08:16:30', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk rapli sinaga sebesar Rp 100.000 dengan tenor 3 bulan.'),
(15, '2026-06-23 03:16:57', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-7 dengan keputusan: Disetujui'),
(16, '2026-06-23 08:18:05', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk Putri Andriyani sebesar Rp 50.000.000 dengan tenor 24 bulan.'),
(17, '2026-06-23 03:18:32', 'Difki Putra Ramadhan', 'manager', 'Manager mengotorisasi pinjaman ID #PNJ-8 dengan keputusan: Disetujui'),
(18, '2026-06-23 08:37:38', 'Putri Andriyani', 'nasabah', 'Nasabah Putri Andriyani membayar cicilan ID Kredit #PNJ-4 via QRIS sebesar Rp 308.333'),
(19, '2026-06-23 08:43:45', 'Putri Andriyani', 'nasabah', 'Nasabah Putri Andriyani membayar cicilan ID Kredit #PNJ-8 via QRIS sebesar Rp 3.083.333'),
(20, '2026-06-23 09:20:58', 'Putri Andriyani', 'nasabah', 'Nasabah Putri Andriyani membayar cicilan ID Kredit #PNJ-8 via Potong Saldo sebesar Rp 3.083.333'),
(21, '2026-06-23 09:32:23', 'Bayu Adrian', 'Staff', 'Menerima setoran pinjaman bulanan otomatis untuk ID Kredit #PNJ-8 sebesar Rp 3.083.333'),
(22, '2026-06-23 09:33:37', 'rapli sinaga', 'nasabah', 'Nasabah rapli sinaga membayar cicilan ID Kredit #PNJ-6 via QRIS sebesar Rp 620.000'),
(23, '2026-06-23 09:35:45', 'rapli sinaga', 'nasabah', 'Nasabah rapli sinaga membayar cicilan ID Kredit #PNJ-5 via QRIS sebesar Rp 516.667'),
(24, '2026-06-23 09:36:07', 'rapli sinaga', 'nasabah', 'Nasabah rapli sinaga membayar cicilan ID Kredit #PNJ-6 via QRIS sebesar Rp 555.933'),
(25, '2026-06-23 09:38:49', 'rapli sinaga', 'nasabah', 'Nasabah rapli sinaga membayar cicilan ID Kredit #PNJ-7 via Potong Saldo sebesar Rp 35.333'),
(26, '2026-06-23 09:39:49', 'Putri Andriyani', 'nasabah', 'Nasabah Putri Andriyani membayar cicilan ID Kredit #PNJ-8 via QRIS sebesar Rp 3.083.333'),
(27, '2026-06-23 09:40:05', 'Putri Andriyani', 'nasabah', 'Nasabah Putri Andriyani membayar cicilan ID Kredit #PNJ-8 via QRIS sebesar Rp 3.083.333'),
(28, '2026-06-23 09:54:55', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(29, '2026-06-23 09:57:23', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(30, '2026-06-23 09:58:02', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 14.000'),
(31, '2026-06-23 10:00:39', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 14.000'),
(32, '2026-06-23 10:03:45', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 14.000'),
(33, '2026-06-23 10:06:56', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 14.000'),
(34, '2026-06-23 10:10:08', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 14.000'),
(35, '2026-06-23 10:10:45', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(36, '2026-06-23 10:15:39', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(37, '2026-06-23 10:16:59', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(38, '2026-06-23 10:17:35', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 60.000'),
(39, '2026-06-24 07:15:43', 'Bayu Adrian', 'Staff', 'Menerima setoran pinjaman bulanan otomatis untuk ID Kredit #PNJ-2 sebesar Rp 560.000'),
(40, '2026-06-24 07:19:05', 'Bayu Adrian', 'Staff', 'Mengajukan permohonan pinjaman kredit untuk reza awang sebesar Rp 5.000.000 dengan tenor 3 bulan.'),
(41, '2026-06-25 07:10:16', 'Bayu Adrian', 'Staff', 'Mencatat transaksi penjualan retail sebesar Rp 56.000'),
(42, '2026-06-27 08:32:37', 'Bayu Adrian', 'Staff', 'Menerima setoran pinjaman bulanan otomatis untuk ID Kredit #PNJ-2 sebesar Rp 560.000');

-- --------------------------------------------------------

--
-- Table structure for table `pembayaran_cicilan`
--

CREATE TABLE `pembayaran_cicilan` (
  `id` int(11) NOT NULL,
  `id_nasabah` int(11) NOT NULL,
  `id_pinjaman` int(11) NOT NULL,
  `jumlah_bayar` decimal(15,2) NOT NULL,
  `metode_bayar` varchar(50) DEFAULT 'Cicilan Mandiri',
  `bukti_transfer` varchar(255) NOT NULL,
  `status_verifikasi` enum('Menunggu Konfirmasi','Dikonfirmasi') DEFAULT 'Menunggu Konfirmasi',
  `tanggal_bayar` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `penjualan_retail`
--

CREATE TABLE `penjualan_retail` (
  `id` int(11) NOT NULL,
  `id_transaksi` varchar(50) DEFAULT NULL,
  `waktu_pencatatan` timestamp NOT NULL DEFAULT current_timestamp(),
  `total_transaksi` decimal(15,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `penjualan_retail`
--

INSERT INTO `penjualan_retail` (`id`, `id_transaksi`, `waktu_pencatatan`, `total_transaksi`) VALUES
(1, 'TRX-1782208495', '2026-06-23 09:54:55', 60000.00),
(2, 'TRX-1782208643', '2026-06-23 09:57:23', 60000.00),
(3, 'TRX-1782208682', '2026-06-23 09:58:02', 14000.00),
(4, 'TRX-1782208839', '2026-06-23 10:00:39', 14000.00),
(5, 'TRX-1782209025', '2026-06-23 10:03:45', 14000.00),
(6, 'TRX-1782209216', '2026-06-23 10:06:56', 14000.00),
(7, 'TRX-1782209408', '2026-06-23 10:10:08', 14000.00),
(8, 'TRX-1782209445', '2026-06-23 10:10:45', 60000.00),
(9, 'TRX-1782209739', '2026-06-23 10:15:39', 60000.00),
(10, 'TRX-1782209819', '2026-06-23 10:16:59', 60000.00),
(11, 'TRX-1782209855', '2026-06-23 10:17:35', 60000.00),
(12, 'TRX-1782371416', '2026-06-25 07:10:16', 56000.00);

-- --------------------------------------------------------

--
-- Table structure for table `pinjaman`
--

CREATE TABLE `pinjaman` (
  `id` int(11) NOT NULL,
  `id_nasabah` int(11) DEFAULT NULL,
  `id_staff` int(11) NOT NULL,
  `nama_nasabah` varchar(100) DEFAULT NULL,
  `jumlah_pinjaman` decimal(15,2) DEFAULT NULL,
  `tenor` int(11) NOT NULL,
  `keperluan` text DEFAULT NULL,
  `status` enum('Menunggu Otorisasi','Disetujui','Ditolak') DEFAULT 'Menunggu Otorisasi',
  `catatan_manager` text DEFAULT NULL,
  `tanggal_pengajuan` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pinjaman`
--

INSERT INTO `pinjaman` (`id`, `id_nasabah`, `id_staff`, `nama_nasabah`, `jumlah_pinjaman`, `tenor`, `keperluan`, `status`, `catatan_manager`, `tanggal_pengajuan`) VALUES
(1, 3, 0, 'Arjuna', 5000000.00, 12, NULL, 'Ditolak', NULL, '2026-06-23 04:11:32'),
(2, 3, 2, 'Arjuna', 3000000.00, 6, NULL, 'Disetujui', NULL, '2026-06-23 04:28:52'),
(3, 3, 2, 'Arjuna', 4000000.00, 12, NULL, 'Ditolak', NULL, '2026-06-23 04:47:39'),
(4, 4, 2, 'Putri Andriyani', 5000000.00, 24, NULL, 'Disetujui', NULL, '2026-06-23 04:58:47'),
(5, 5, 2, 'rapli sinaga', 4483333.33, 12, NULL, 'Disetujui', NULL, '2026-06-23 06:29:50'),
(6, 5, 2, 'rapli sinaga', 4824066.67, 12, NULL, 'Disetujui', NULL, '2026-06-23 08:06:01'),
(7, 5, 2, 'rapli sinaga', 64666.67, 3, NULL, 'Disetujui', NULL, '2026-06-23 08:16:30'),
(8, 4, 2, 'Putri Andriyani', 43833333.34, 24, NULL, 'Disetujui', NULL, '2026-06-23 08:18:05'),
(9, 6, 2, 'reza awang', 5000000.00, 3, NULL, 'Menunggu Otorisasi', NULL, '2026-06-24 07:19:05');

--
-- Triggers `pinjaman`
--
DELIMITER $$
CREATE TRIGGER `after_pinjaman_approve` AFTER UPDATE ON `pinjaman` FOR EACH ROW BEGIN
    -- Pastikan status diubah menjadi Disetujui dan data sebelumnya bukan Disetujui
    IF NEW.status = 'Disetujui' AND OLD.status != 'Disetujui' THEN
        -- Cek apakah nasabah sudah punya rekam data di tabel saldo_nasabah
        IF EXISTS (SELECT 1 FROM saldo_nasabah WHERE id_nasabah = NEW.id_nasabah) THEN
            -- Jika sudah ada, tambahkan saldonya
            UPDATE saldo_nasabah 
            SET jumlah_saldo = jumlah_saldo + NEW.jumlah_pinjaman 
            WHERE id_nasabah = NEW.id_nasabah;
        ELSE
            -- Jika belum ada, buat data baru dengan saldo awal sebesar pinjaman
            INSERT INTO saldo_nasabah (id_nasabah, jumlah_saldo) 
            VALUES (NEW.id_nasabah, NEW.jumlah_pinjaman);
        END IF;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `saldo_nasabah`
--

CREATE TABLE `saldo_nasabah` (
  `id` int(11) NOT NULL,
  `id_nasabah` int(11) NOT NULL,
  `jumlah_saldo` decimal(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `saldo_nasabah`
--

INSERT INTO `saldo_nasabah` (`id`, `id_nasabah`, `jumlah_saldo`) VALUES
(1, 5, 64666.67),
(2, 4, 37666666.68);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `role` enum('manager','staff','nasabah') DEFAULT NULL,
  `nama` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `foto` varchar(255) DEFAULT 'default.png'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`, `nama`, `email`, `telepon`, `alamat`, `foto`) VALUES
(1, 'difki', 'manager123', 'manager', 'Difki Putra Ramadhan', 'difkiputra123@koperasi.com', '083166848498', 'DSN XIV Tanah Rakyat', 'foto_6a39f09c1d8f5.jpeg'),
(2, 'bayu', 'staff123', 'staff', 'Bayu Adrian', 'bayu003@koperasi.com', '081234567890', 'Sei Kamah Baru', 'foto_6a3a7e49221d3.png'),
(3, 'juna123', '$2y$10$usnBWOr5JNdkPJC9ZnQ0mOB716id9XZu6B3zvkp9uJlqnrULJA1n6', 'nasabah', 'Arjuna', 'juna12@gmail.com', '083154637389', 'Jln. Arwana Kel. Sidomukti', 'default.png'),
(4, 'putri', '$2y$10$Ot5ea/e0DowweAnVC4.voesPSaZYL6fHLwASCIQyuSX7pvGQBJyOq', 'nasabah', 'Putri Andriyani', 'putri@gmail.com', '086564748392', 'Sei piring', 'default.png'),
(5, 'rapli', '$2y$10$ZY4yh9mVqlJogchzrRMqm.h.9fnNDNfG6KecylyuVlucYmJZb3sA6', 'nasabah', 'rapli sinaga', 'rapli123@gmail.comhes', '081245675677', 'hessa', 'default.png'),
(6, 'reza', '$2y$10$SM0HWEcT6gsynoYKH/Epn.lpCgtF4o1OvWRdzUnfKK4j41c4lb/Sa', 'nasabah', 'reza awang', 'reza@gmail.com', '085234556785', 'sei alim', 'default.png');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `angsuran`
--
ALTER TABLE `angsuran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_pinjaman` (`id_pinjaman`);

--
-- Indexes for table `barang_retail`
--
ALTER TABLE `barang_retail`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pembayaran_cicilan`
--
ALTER TABLE `pembayaran_cicilan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_cicilan_nasabah` (`id_nasabah`);

--
-- Indexes for table `penjualan_retail`
--
ALTER TABLE `penjualan_retail`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id_transaksi` (`id_transaksi`);

--
-- Indexes for table `pinjaman`
--
ALTER TABLE `pinjaman`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `saldo_nasabah`
--
ALTER TABLE `saldo_nasabah`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_nasabah_saldo` (`id_nasabah`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `angsuran`
--
ALTER TABLE `angsuran`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `barang_retail`
--
ALTER TABLE `barang_retail`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `pembayaran_cicilan`
--
ALTER TABLE `pembayaran_cicilan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `penjualan_retail`
--
ALTER TABLE `penjualan_retail`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `pinjaman`
--
ALTER TABLE `pinjaman`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `saldo_nasabah`
--
ALTER TABLE `saldo_nasabah`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `angsuran`
--
ALTER TABLE `angsuran`
  ADD CONSTRAINT `fk_angsuran_pinjaman` FOREIGN KEY (`id_pinjaman`) REFERENCES `pinjaman` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `saldo_nasabah`
--
ALTER TABLE `saldo_nasabah`
  ADD CONSTRAINT `fk_nasabah_saldo` FOREIGN KEY (`id_nasabah`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
