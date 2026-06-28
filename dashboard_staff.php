<?php
include 'koneksi.php';

// Memulai session jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validasi login dan akses khusus Staff
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Ambil data user dari database
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// 1. Proses Update Biodata Staff
if (isset($_POST['update_biodata'])) {
    $nama = $_POST['nama'];
    $email = $_POST['email'];
    $telepon = $_POST['telepon'];
    $alamat = $_POST['alamat'];
    
    $foto_nama = $user['foto'];
    if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['foto_profil']['tmp_name'];
        $file_name = $_FILES['foto_profil']['name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        $allowed_ext = ['jpg', 'jpeg', 'png'];
        
        if (in_array($file_ext, $allowed_ext)) {
            $foto_nama = uniqid('foto_') . '.' . $file_ext;
            $upload_dir = 'uploads/';
            
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            if (move_uploaded_file($file_tmp, $upload_dir . $foto_nama)) {
                if ($user['foto'] !== 'default.png' && file_exists($upload_dir . $user['foto'])) {
                    unlink($upload_dir . $user['foto']);
                }
            } else {
                $foto_nama = $user['foto'];
            }
        }
    }

    $update = $conn->prepare("UPDATE users SET nama = ?, email = ?, telepon = ?, alamat = ?, foto = ? WHERE id = ?");
    $update->bind_param("sssssi", $nama, $email, $telepon, $alamat, $foto_nama, $user_id);
    
    if ($update->execute()) {
        echo "<script>alert('Biodata dan foto berhasil diperbarui!'); window.location='dashboard_staff.php';</script>";
    } else {
        echo "<script>alert('Gagal memperbarui biodata.');</script>";
    }
}

// 2. Proses Registrasi Anggota / Nasabah Baru
if (isset($_POST['proses_registrasi'])) {
    $reg_nama = trim($_POST['reg_nama']);
    $reg_username = trim($_POST['reg_username']);
    $reg_email = trim($_POST['reg_email']);
    $reg_telepon = trim($_POST['reg_telepon']);
    $reg_alamat = trim($_POST['reg_alamat']);
    $reg_role = 'nasabah';
    $reg_pass = password_hash(trim($_POST['reg_password']), PASSWORD_BCRYPT);
    $check_user = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $check_user->bind_param("ss", $reg_username, $reg_email);
    $check_user->execute();
    if ($check_user->get_result()->num_rows > 0) {
        echo "<script>alert('Gagal: Username atau Email telah digunakan.');</script>";
    } else {
        $insert_user = $conn->prepare("INSERT INTO users (nama, username, email, telepon, alamat, role, password, foto) VALUES (?, ?, ?, ?, ?, ?, ?, 'default.png')");
        $insert_user->bind_param("sssssss", $reg_nama, $reg_username, $reg_email, $reg_telepon, $reg_alamat, $reg_role, $reg_pass);
        if ($insert_user->execute()) {
            echo "<script>alert('Registrasi akun nasabah baru berhasil didaftarkan!'); window.location='dashboard_staff.php#section-registrasi';</script>";
        } else {
            echo "<script>alert('Kesistem gagal memproses registrasi.');</script>";
        }
    }
}

// 3. Pengajuan Kredit Pinjaman (Menyertakan id_staff)
if (isset($_POST['ajukan_kredit'])) {
    $id_nasabah = $_POST['id_nasabah'];
    $stmt_nasabah = $conn->prepare("SELECT nama FROM users WHERE id = ?");
    $stmt_nasabah->bind_param("i", $id_nasabah);
    $stmt_nasabah->execute();
    $nasabah = $stmt_nasabah->get_result()->fetch_assoc();
    
    $nama_nasabah = $nasabah['nama'];
    $jumlah_pinjaman = preg_replace("/[^0-9]/", "", $_POST['jumlah_pinjaman']);
    $tenor = $_POST['tenor'];
    $status = 'Menunggu Otorisasi';
    $stmt_kredit = $conn->prepare("INSERT INTO pinjaman (id_nasabah, id_staff, nama_nasabah, jumlah_pinjaman, tenor, status) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt_kredit->bind_param("iisiss", $id_nasabah, $user_id, $nama_nasabah, $jumlah_pinjaman, $tenor, $status);
    
    if ($stmt_kredit->execute()) {
        $op = $user['nama'];
        $ra = 'Staff';
        $akt = "Mengajukan permohonan pinjaman kredit untuk $nama_nasabah sebesar Rp " . number_format($jumlah_pinjaman,0,',','.') . " dengan tenor $tenor bulan.";
        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
        $stmt_log->bind_param("sss", $op, $ra, $akt);
        $stmt_log->execute();

        echo "<script>alert('Pengajuan kredit berhasil masuk dan menunggu otorisasi manager!'); window.location='dashboard_staff.php#section-history-kredit';</script>";
    } else {
        echo "<script>alert('Gagal mengajukan kredit.');</script>";
    }
}

// 4. Setoran Pinjaman Bulanan 
$query_pinjaman_lunas = $conn->query("SELECT * FROM pinjaman WHERE status = 'Disetujui'");
if (isset($_POST['setor_angsuran'])) {
    $id_pinjaman = $_POST['id_pinjaman'];
    
    $stmt_get_pnj = $conn->prepare("SELECT * FROM pinjaman WHERE id = ?");
    $stmt_get_pnj->bind_param("i", $id_pinjaman);
    $stmt_get_pnj->execute();
    $pnj_data = $stmt_get_pnj->get_result()->fetch_assoc();
    
    if ($pnj_data) {
        $plafon = $pnj_data['jumlah_pinjaman'];
        $tenor = $pnj_data['tenor'];
        
        $pokok_per_bulan = $plafon / $tenor;
        $bunga_per_bulan = $plafon * 0.02;
        $jumlah_setor = $pokok_per_bulan + $bunga_per_bulan;
        $waktu_bayar = date('Y-m-d H:i:s');
        
        $stmt_setor = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor, waktu_bayar) VALUES (?, ?, ?)");
        $stmt_setor->bind_param("iis", $id_pinjaman, $jumlah_setor, $waktu_bayar);
        if ($stmt_setor->execute()) {
            $op = $user['nama'];
            $ra = 'Staff';
            $akt = "Menerima setoran pinjaman bulanan otomatis untuk ID Kredit #PNJ-$id_pinjaman sebesar Rp " . number_format($jumlah_setor,0,',','.');
            $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
            $stmt_log->bind_param("sss", $op, $ra, $akt);
            $stmt_log->execute();
            echo "<script>alert('Setoran pinjaman bulanan ditarik otomatis dan berhasil dicatat!'); window.location='dashboard_staff.php#section-history-angsuran';</script>";
        } else {
            echo "<script>alert('Gagal mencatat setoran sistem.');</script>";
        }
    } else {
        echo "<script>alert('ID Pinjaman tidak ditemukan.');</script>";
    }
}

// 5. Kasir Toko Retail (Menyimpan transaksi POS)
if (isset($_POST['catat_penjualan'])) {
    $id_transaksi = 'TRX-' . time();
    $total_transaksi = preg_replace("/[^0-9]/", "", $_POST['total_transaksi']);
    
    $stmt_retail = $conn->prepare("INSERT INTO penjualan_retail (id_transaksi, total_transaksi) VALUES (?, ?)");
    $stmt_retail->bind_param("si", $id_transaksi, $total_transaksi);
    
    if ($stmt_retail->execute()) {
        $op = $user['nama'];
        $ra = 'Staff';
        $akt = "Mencatat transaksi penjualan retail sebesar Rp " . number_format($total_transaksi,0,',','.');
        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
        $stmt_log->bind_param("sss", $op, $ra, $akt);
        $stmt_log->execute();
        
        echo "<script>alert('Transaksi penjualan retail kasir berhasil dicatat!'); window.location='dashboard_staff.php#section-history-penjualan';</script>";
    } else {
        echo "<script>alert('Gagal mencatat transaksi kasir.');</script>";
    }
}

// 6. Penambahan Fitur Input Master Barang Retail (Database Barang Toko)
$conn->query("CREATE TABLE IF NOT EXISTS `barang_retail` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_barang` VARCHAR(255) NOT NULL,
    `harga` INT NOT NULL,
    `stok` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Tambah Barang
if (isset($_POST['tambah_barang'])) {
    $nama_barang = trim($_POST['nama_barang']);
    $harga = preg_replace("/[^0-9]/", "", $_POST['harga']);
    $stok = preg_replace("/[^0-9]/", "", $_POST['stok']);

    $stmt_check_brg = $conn->prepare("SELECT id FROM barang_retail WHERE LOWER(nama_barang) = LOWER(?)");
    $stmt_check_brg->bind_param("s", $nama_barang);
    $stmt_check_brg->execute();
    
    if ($stmt_check_brg->get_result()->num_rows > 0) {
        echo "<script>alert('Gagal: Nama barang sudah terdaftar di database toko.'); window.location='dashboard_staff.php#section-input-barang';</script>";
    } else {
        $stmt_add_brg = $conn->prepare("INSERT INTO barang_retail (nama_barang, harga, stok) VALUES (?, ?, ?)");
        $stmt_add_brg->bind_param("sii", $nama_barang, $harga, $stok);
        
        if ($stmt_add_brg->execute()) {
            echo "<script>alert('Barang baru berhasil ditambahkan ke master data toko!'); window.location='dashboard_staff.php#section-input-barang';</script>";
        } else {
            echo "<script>alert('Gagal menambahkan barang.');</script>";
        }
    }
}

// Edit Barang
if (isset($_POST['edit_barang'])) {
    $id_barang = $_POST['id_barang'];
    $nama_barang = trim($_POST['nama_barang']);
    $harga = preg_replace("/[^0-9]/", "", $_POST['harga']);
    $stok = preg_replace("/[^0-9]/", "", $_POST['stok']);

    $stmt_edit_brg = $conn->prepare("UPDATE barang_retail SET nama_barang = ?, harga = ?, stok = ? WHERE id = ?");
    $stmt_edit_brg->bind_param("siii", $nama_barang, $harga, $stok, $id_barang);
    
    if ($stmt_edit_brg->execute()) {
        echo "<script>alert('Data barang berhasil diperbarui!'); window.location='dashboard_staff.php#section-input-barang';</script>";
    } else {
        echo "<script>alert('Gagal memperbarui data barang.');</script>";
    }
}

// Hapus Barang
if (isset($_POST['hapus_barang'])) {
    $id_barang = $_POST['id_barang'];
    
    $stmt_hapus_brg = $conn->prepare("DELETE FROM barang_retail WHERE id = ?");
    $stmt_hapus_brg->bind_param("i", $id_barang);
    
    if ($stmt_hapus_brg->execute()) {
        echo "<script>alert('Barang berhasil dihapus dari database toko!'); window.location='dashboard_staff.php#section-input-barang';</script>";
    } else {
        echo "<script>alert('Gagal menghapus barang.');</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Operasional <?= ucfirst($role); ?> - Koperasi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        :root {
            --bg-deep-indigo: #101235;
            --card-deep-indigo: #1a1d4d;  
            --text-sea-mint: #45f3c3;     
            --border-indigo: #2c317a;     
            --text-soft: #a5b4fc;         
        }

        body { 
            background-color: var(--bg-deep-indigo);
            color: #ffffff; 
            font-family: 'Inter', sans-serif; 
        }

        h1, h2, h3, h4, h5, h6, .card-title, .modal-title, .fw-bold, strong {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
        }

        /* SIDEBAR STYLING */
        .sidebar { 
            background-color: var(--card-deep-indigo);
            height: 100vh; 
            position: fixed; 
            width: 260px; 
            padding-top: 20px; 
            border-right: 1px solid var(--border-indigo);
            box-shadow: 5px 0 25px rgba(0,0,0,0.3);
            overflow-y: auto;
        }
        .sidebar h4 {
            color: var(--text-sea-mint) !important;
            letter-spacing: 0.5px;
        }
        .sidebar a { 
            color: #cbd5e1;
            padding: 12px 22px; 
            display: block; 
            text-decoration: none; 
            font-weight: 500; 
            border-radius: 6px;
            margin: 4px 16px;
            transition: all 0.3s ease;
        }
        .sidebar a:hover, .sidebar a.active { 
            color: var(--bg-deep-indigo) !important;
            background-color: var(--text-sea-mint); 
            font-weight: 600;
        }
        .sidebar a i {
            font-size: 1.1rem;
        }
        .sidebar a:hover i, .sidebar a.active i {
            color: var(--bg-deep-indigo) !important;
        }

        .main-content { margin-left: 260px; padding: 40px; }
        
        /* TOP BAR */
        .top-bar { 
            background-color: var(--card-deep-indigo);
            padding: 20px 30px; 
            border-radius: 12px; 
            border: 1px solid var(--border-indigo);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .top-bar h3 { color: var(--text-sea-mint) !important; font-weight: 700; }

        /* CARD CUSTOM */
        .card-custom { 
            background-color: var(--card-deep-indigo);
            border: 1px solid var(--border-indigo); 
            border-radius: 14px; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.25);
            padding: 25px;
            margin-bottom: 25px;
        }

        .text-sea-mint { color: var(--text-sea-mint) !important; }

        /* FORM CONTROLS */
        .form-control, .form-control:focus { 
            background-color: #0e1131;
            color: white; 
            border-color: var(--border-indigo); 
            border-radius: 8px;
            padding: 12px;
            font-family: 'Inter', sans-serif;
        }
        .form-control:focus {
            box-shadow: 0 0 0 0.25rem rgba(69, 243, 195, 0.25);
            border-color: var(--text-sea-mint);
        }
        .form-select { 
            background-color: #0e1131 !important;
            color: white !important; 
            border-color: var(--border-indigo) !important; 
            border-radius: 8px;
            padding: 12px;
            font-family: 'Inter', sans-serif;
        }
        .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(69, 243, 195, 0.25);
            border-color: var(--text-sea-mint);
        }
        .form-select option { background-color: var(--bg-deep-indigo); color: white; }

        /* BUTTONS */
        .btn-sea-mint {
            background-color: var(--text-sea-mint);
            color: var(--bg-deep-indigo);
            font-weight: 600;
            border-radius: 8px;
            border: none;
            padding: 10px 20px;
            transition: all 0.2s ease;
        }
        .btn-sea-mint:hover {
            background-color: #34d399;
            transform: translateY(-2px);
        }

        .btn-keluar { position: absolute; bottom: 30px; width: 228px; left: 16px; }

        /* BINGKAI FOTO */
        .foto-kotak-tumpul-besar {
            width: 170px;
            height: 170px; 
            object-fit: cover;
            border-radius: 1.5rem; 
            border: 3px solid var(--text-sea-mint);
            padding: 6px;
            background-color: #0e1131;
            box-shadow: 0 10px 25px rgba(0,0,0,0.4);
        }
        
        /* TABEL */
        .table {
            --bs-table-bg: var(--card-deep-indigo);
            --bs-table-color: #ffffff;
            --bs-table-border-color: var(--border-indigo);
            --bs-table-striped-bg: #0e1131;
            --bs-table-striped-color: #ffffff;
            color: #fff;
            vertical-align: middle;
        }
        
        .modal-content { background-color: var(--bg-deep-indigo) !important; border: 2px solid var(--border-indigo) !important; border-radius: 16px !important; }
        hr { border-color: var(--border-indigo) !important; opacity: 0.5 !important; }
        .copyright-text { color: #64748b; font-size: 0.825rem; text-align: center; margin-top: 35px; font-family: 'Inter', sans-serif; }

        /* --- LOGIKA TAMPILAN TAB BERBASIS CSS --- */
        .content-section { display: none; }
        .content-section:target { display: block; }
        #section-ringkasan:not(:target) { display: none; }
        body:not(:has(.content-section:target)) #section-ringkasan { display: block; }
        
        /* POS Struk / Kasir Styling */
        .pos-cart-table th, .pos-cart-table td { color: #fff; }
        .pos-cart-table { background-color: #0e1131; }

        /* Autocomplete / Live Search Dropdown */
        .autocomplete-suggestions {
            position: absolute;
            background-color: #0e1131;
            border: 1px solid var(--border-indigo);
            border-radius: 0 0 8px 8px;
            max-height: 150px;
            overflow-y: auto;
            z-index: 1000;
            width: calc(100% - 32px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }
        .autocomplete-suggestion {
            padding: 10px 15px;
            color: #fff;
            cursor: pointer;
            border-bottom: 1px solid rgba(44, 49, 122, 0.4);
        }
        .autocomplete-suggestion:hover {
            background-color: var(--text-sea-mint);
            color: var(--bg-deep-indigo);
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h4 class="px-4 mb-3 fw-bold"><i class="bi bi-bank2 me-2"></i>Koperasi Merah Putih<span class="text-sea-mint">.</span></h4>
        
        <a href="#section-ringkasan" class="active"><i class="bi bi-person-circle me-2"></i> Biodata</a>
        <a href="#section-registrasi"><i class="bi bi-people me-2"></i> Registrasi Anggota</a>
        <a href="#section-kredit"><i class="bi bi-credit-card-2-front me-2"></i> Ajukan Kredit</a>
        <a href="#section-history-kredit"><i class="bi bi-journal-text me-2"></i> History Pengajuan</a>
        <a href="#section-angsuran"><i class="bi bi-cash-stack me-2"></i> Setoran Angsuran</a>
        <a href="#section-history-angsuran"><i class="bi bi-clock-history me-2"></i> History Angsuran</a>
        
        <a href="#section-input-barang"><i class="bi bi-box-seam me-2"></i> Input Master Barang</a>
        
        <a href="#section-kasir"><i class="bi bi-cart4 me-2"></i> Kasir Retail Toko</a>
        <a href="#section-history-penjualan"><i class="bi bi-receipt-cutoff me-2"></i> History Penjualan</a>

        <hr class="text-secondary mx-4 mt-2">
        <a href="logout.php" class="text-danger btn-keluar rounded"><i class="bi bi-box-arrow-left me-2"></i> Keluar Sistem</a>
    </div>

    <div class="main-content">
        
        <div class="d-flex justify-content-between align-items-center top-bar mb-4">
            <div>
                <h3 class="mb-0">Panel Operasional Staff</h3>
                <small class="text-soft">Sistem Pelayanan Harian Koperasi.</small>
            </div>
            <div class="text-end">
                <div class="text-sea-mint fw-bold fs-6">Login sebagai: <?= htmlspecialchars($user['nama']); ?></div>
                <small class="text-soft">ID Operator: @<?= htmlspecialchars($user['username']); ?></small>
            </div>
        </div>

        <div id="section-ringkasan" class="content-section">
            <h5 class="text-sea-mint mb-3 fw-bold"><i class="bi bi-person-badge-fill me-2"></i> Profil Detail & Otoritas Staff</h5>
            <div class="card-custom">
                <div class="row g-4 align-items-center">
                    <div class="col-md-3 text-center border-end border-indigo pe-4">
                        <?php 
                        $foto_profil = (!empty($user['foto']) && file_exists('uploads/' . $user['foto'])) ? 'uploads/' . $user['foto'] : 'https://i.imgur.com/1ZkyApL.png'; 
                        ?>
                        <img src="<?= $foto_profil; ?>" alt="Foto Profil" class="foto-kotak-tumpul-besar mb-3">
                        <div class="d-block">
                            <span class="badge px-4 py-2 text-uppercase fw-bold" style="background-color: var(--text-sea-mint); color: var(--bg-deep-indigo); border-radius: 20px;"><?= strtoupper($role); ?></span>
                        </div>
                    </div>
                    
                    <div class="col-md-9 ps-md-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border border-indigo h-100" style="background-color: #0e1131;">
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Nama Lengkap</small>
                                    <strong class="fs-5 text-light"><?= htmlspecialchars($user['nama']); ?></strong>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border border-indigo h-100" style="background-color: #0e1131;">
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Akses Jabatan</small>
                                    <strong class="fs-5 text-sea-mint text-uppercase">STAF OPERASIONAL</strong>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border border-indigo h-100" style="background-color: #0e1131;">
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Alamat Email Resmi</small>
                                    <strong class="fs-5 text-light"><?= htmlspecialchars($user['email']); ?></strong>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border border-indigo h-100" style="background-color: #0e1131;">
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Nomor Handphone / WhatsApp</small>
                                    <strong class="fs-5 text-light"><?= htmlspecialchars($user['telepon']); ?></strong>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="p-3 rounded-3 border border-indigo" style="background-color: #0e1131;">
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Alamat Domisili</small>
                                    <strong class="fs-5 text-light"><?= htmlspecialchars($user['alamat']); ?></strong>
                                </div>
                            </div>
                        </div>
                  
                        <div class="mt-4 text-end">
                            <button class="btn-sea-mint px-4 py-2" data-bs-toggle="modal" data-bs-target="#editModal"><i class="bi bi-pencil-square me-1"></i> Ubah Biodata</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="section-registrasi" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-person-add me-2"></i> Pendaftaran Nasabah / Anggota Baru</h4>
                <p class="text-soft mb-4 small">Formulir pendaftaran anggota / nasabah baru koperasi.</p>
                
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Nama Lengkap</label>
                            <input type="text" class="form-control shadow-none" name="reg_nama" placeholder="Nama lengkap nasabah" required autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Username Login</label>
                            <input type="text" class="form-control shadow-none" name="reg_username" placeholder="Username login unik" required autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Alamat Email</label>
                            <input type="email" class="form-control shadow-none" name="reg_email" placeholder="email@nasabah.com" required autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Nomor Telepon / WhatsApp</label>
                            <input type="text" class="form-control shadow-none" name="reg_telepon" placeholder="08xxxxxxxx" required autocomplete="off">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label text-soft small text-uppercase fw-bold">Alamat Lengkap</label>
                            <textarea class="form-control shadow-none" name="reg_alamat" rows="2" placeholder="Domisili tetap" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label text-soft small text-uppercase fw-bold">Kata Sandi (Password Akses)</label>
                            <input type="password" class="form-control shadow-none" name="reg_password" placeholder="••••••••" required>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" name="proses_registrasi" class="btn-sea-mint px-4 py-3"><i class="bi bi-check-circle me-1"></i> Daftarkan Nasabah</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="section-kredit" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-credit-card-2-front me-2"></i> Form Pengajuan Kredit Kontrak Reguler (Bunga Flat 2%/Bulan)</h4>
                <p class="text-soft mb-4 small">Input form untuk mengajukan kredit pinjaman nasabah / anggota koperasi.</p>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-soft small text-uppercase fw-bold">Pilih Debitur / Nasabah</label>
                        <select class="form-select shadow-none" name="id_nasabah" required>
                            <option value="" selected disabled>-- Cari & Pilih Nama Anggota --</option>
                            <?php 
                            $query_nasabah = $conn->query("SELECT id, nama FROM users WHERE role = 'nasabah' ORDER BY nama ASC");
                            while ($n = $query_nasabah->fetch_assoc()): 
                            ?>
                                <option value="<?= $n['id']; ?>"><?= htmlspecialchars($n['nama']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-soft small text-uppercase fw-bold">Plafon Pinjaman Pokok (Rp)</label>
                        <input type="text" class="form-control shadow-none" name="jumlah_pinjaman" placeholder="Contoh: 5000000" required onkeyup="formatRupiah(this)">
                    </div>
                    <div class="mb-4">
                        <label class="form-label text-soft small text-uppercase fw-bold">Tenor Kontrak Angsuran</label>
                        <select class="form-select shadow-none" name="tenor" required>
                            <option value="3">3 Bulan (Jangka Pendek)</option>
                            <option value="6">6 Bulan</option>
                            <option value="12" selected>12 Bulan (1 Tahun)</option>
                            <option value="24">24 Bulan (2 Tahun)</option>
                        </select>
                    </div>
                    <button type="submit" name="ajukan_kredit" class="btn-sea-mint px-4 py-3 w-100 w-md-auto"><i class="bi bi-send-plus-fill me-1"></i> Ajukan Kredit Pinjaman</button>
                </form>
            </div>
        </div>

        <div id="section-history-kredit" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-journal-text me-2"></i> History Status Pengajuan Kredit</h4>
                <p class="text-soft mb-4 small">Memantau status pengajuan kredit pinjaman yang Anda ajukan.</p>
                
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle border border-indigo">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-sea-mint">ID Kredit</th>
                                <th class="text-sea-mint">Nama Nasabah</th>
                                <th class="text-sea-mint">Jumlah Plafon</th>
                                <th class="text-sea-mint">Tenor</th>
                                <th class="text-sea-mint">Status ACC Manager</th>
                                <th class="text-sea-mint">Catatan Manager</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $stmt_hk = $conn->prepare("SELECT id, nama_nasabah, jumlah_pinjaman, tenor, status, catatan_manager FROM pinjaman WHERE id_staff = ? ORDER BY id DESC");
                            $stmt_hk->bind_param("i", $user_id);
                            $stmt_hk->execute();
                            $query_kredit_history = $stmt_hk->get_result();
                            
                            if ($query_kredit_history && $query_kredit_history->num_rows > 0):
                                while ($hk = $query_kredit_history->fetch_assoc()):
                                    $badge_color = "bg-secondary";
                                    if ($hk['status'] == "Disetujui") {
                                        $badge_color = "bg-success text-dark";
                                    } else if ($hk['status'] == "Ditolak") {
                                        $badge_color = "bg-danger";
                                    } else if ($hk['status'] == "Menunggu Otorisasi") {
                                        $badge_color = "bg-warning text-dark";
                                    }
                            ?>
                                <tr>
                                    <td class="fw-bold">#PNJ-<?= $hk['id']; ?></td>
                                    <td><?= htmlspecialchars($hk['nama_nasabah']); ?></td>
                                    <td>Rp <?= number_format($hk['jumlah_pinjaman'], 0, ',', '.'); ?></td>
                                    <td><?= $hk['tenor']; ?> Bulan</td>
                                    <td>
                                        <span class="badge <?= $badge_color; ?> px-2 py-1"><?= $hk['status']; ?></span>
                                    </td>
                                    <td>
                                        <?= !empty($hk['catatan_manager']) ? htmlspecialchars($hk['catatan_manager']) : '-'; ?>
                                    </td>
                                </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="6" class="text-center text-soft py-4">Belum ada history pengajuan kredit pinjaman yang Anda input.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="section-angsuran" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-cash-stack me-2"></i> Penerimaan Setoran Cicilan Kredit Debitur (Otomatis + Bunga)</h4>
                <p class="text-soft mb-4 small">Panel penerimaan setoran cicilan kredit pinjaman dari debitur.</p>
                
                <form method="POST">
                    <div class="mb-2">
                        <label class="form-label text-soft small text-uppercase fw-bold">Pilih ID Pinjaman Debitur Aktif</label>
                        <select class="form-select shadow-none" name="id_pinjaman" required>
                            <option value="" selected disabled>-- Cari ID Pinjaman Anggota yang Memiliki Tagihan --</option>
                            <?php 
                            while ($pl = $query_pinjaman_lunas->fetch_assoc()): 
                            ?>
                                <option value="<?= $pl['id']; ?>">ID Kredit: #PNJ-<?= $pl['id']; ?> | Debitur: <?= htmlspecialchars($pl['nama_nasabah']); ?> | Plafon: Rp <?= number_format($pl['jumlah_pinjaman'],0,',','.'); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <small class="fst-italic" style="color: #64748b !important;">*Sistem akan secara otomatis menarik cicilan pokok + bunga (2%/bulan) sesuai dengan cicilan wajib per bulan yang telah disetujui pada kontrak, sekaligus membukukannya ke dalam Kas Toko.</small>
                    </div>
                    
                    <input type="hidden" name="jumlah_setor" value="0">

                    <button type="submit" name="setor_angsuran" class="btn-sea-mint px-4 py-3 fw-bold"><i class="bi bi-check2-circle me-1"></i> Proses & Tarik Pembayaran Angsuran</button>
                </form>
            </div>
        </div>

        <div id="section-history-angsuran" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-clock-history me-2"></i> History Pembayaran Bulanan Nasabah</h4>
                <p class="text-soft mb-4 small">Rekapitulasi riwayat setoran angsuran / cicilan pinjaman seluruh nasabah.</p>
                
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle border border-indigo">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-sea-mint">ID Transaksi</th>
                                <th class="text-sea-mint">ID Kredit</th>
                                <th class="text-sea-mint">Nama Debitur</th>
                                <th class="text-sea-mint">Waktu Pembayaran</th>
                                <th class="text-sea-mint">Nominal Setoran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $query_history = $conn->query("SELECT angsuran.id, angsuran.id_pinjaman, angsuran.jumlah_setor, angsuran.waktu_bayar, pinjaman.nama_nasabah FROM angsuran JOIN pinjaman ON angsuran.id_pinjaman = pinjaman.id ORDER BY angsuran.waktu_bayar DESC");
                            if ($query_history && $query_history->num_rows > 0):
                                while ($h = $query_history->fetch_assoc()):
                            ?>
                                <tr>
                                    <td>#TRS-<?= $h['id']; ?></td>
                                    <td>#PNJ-<?= $h['id_pinjaman']; ?></td>
                                    <td><?= htmlspecialchars($h['nama_nasabah']); ?></td>
                                    <td><?= date('d-m-Y H:i', strtotime($h['waktu_bayar'])); ?></td>
                                    <td class="fw-bold">Rp <?= number_format($h['jumlah_setor'], 0, ',', '.'); ?></td>
                                </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="5" class="text-center text-soft py-4">Belum ada history pembayaran angsuran nasabah.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="section-input-barang" class="content-section">
            <div class="card-custom mb-4">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-box-seam me-2"></i> Input Master Data Barang Retail</h4>
                <p class="text-soft mb-4 small">Formulir untuk mendaftarkan barang baru, harga, dan stok ke dalam database kasir toko.</p>
                
                <form method="POST">
                    <div class="row g-3 mb-3">
                        <div class="col-md-12">
                            <label class="form-label text-soft small text-uppercase fw-bold">Nama / Jenis Barang</label>
                            <input type="text" class="form-control shadow-none" name="nama_barang" placeholder="Ketik nama barang..." required autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Harga Satuan (Rp)</label>
                            <input type="text" class="form-control shadow-none" name="harga" placeholder="Contoh: 15000" required onkeyup="formatRupiah(this)" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-soft small text-uppercase fw-bold">Stok Barang</label>
                            <input type="number" class="form-control shadow-none" name="stok" placeholder="Contoh: 100" value="0" min="0" required>
                        </div>
                    </div>
                    <button type="submit" name="tambah_barang" class="btn btn-sea-mint px-4 py-3 fw-bold"><i class="bi bi-plus-square-dotted me-1"></i> Simpan Barang ke Database Toko</button>
                </form>
            </div>

            <div class="card-custom">
                <h5 class="text-light fw-bold mb-3"><i class="bi bi-table me-2"></i> Daftar Master Barang Tersedia</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border border-indigo">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-sea-mint">No</th>
                                <th class="text-sea-mint">Nama Barang</th>
                                <th class="text-sea-mint">Harga Satuan</th>
                                <th class="text-sea-mint">Stok Tersedia</th>
                                <th class="text-sea-mint text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $q_brg = $conn->query("SELECT * FROM barang_retail ORDER BY nama_barang ASC");
                            if ($q_brg->num_rows > 0):
                                $no = 1;
                                while($brg = $q_brg->fetch_assoc()):
                            ?>
                            <tr>
                                <td><?= $no++; ?></td>
                                <td class="fw-bold text-light"><?= htmlspecialchars($brg['nama_barang']); ?></td>
                                <td>Rp <?= number_format($brg['harga'], 0, ',', '.'); ?></td>
                                <td><?= number_format($brg['stok'], 0, ',', '.'); ?> pcs</td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-outline-warning me-1" data-bs-toggle="modal" data-bs-target="#editBarangModal<?= $brg['id']; ?>" title="Edit Barang">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#hapusBarangModal<?= $brg['id']; ?>" title="Hapus Barang">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>

                            <div class="modal fade" id="editBarangModal<?= $brg['id']; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST">
                                        <div class="modal-content text-light border">
                                            <div class="modal-header border-indigo">
                                                <h5 class="modal-title text-sea-mint fw-bold"><i class="bi bi-pencil-square me-2"></i> Edit Data Barang</h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body text-start">
                                                <input type="hidden" name="id_barang" value="<?= $brg['id']; ?>">
                                                <div class="mb-3">
                                                    <label class="form-label text-soft small text-uppercase fw-bold">Nama / Jenis Barang</label>
                                                    <input type="text" class="form-control" name="nama_barang" value="<?= htmlspecialchars($brg['nama_barang']); ?>" required autocomplete="off">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label text-soft small text-uppercase fw-bold">Harga Satuan (Rp)</label>
                                                    <input type="text" class="form-control" name="harga" value="<?= $brg['harga']; ?>" required onkeyup="formatRupiah(this)" autocomplete="off">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label text-soft small text-uppercase fw-bold">Stok Barang</label>
                                                    <input type="number" class="form-control" name="stok" value="<?= $brg['stok']; ?>" min="0" required>
                                                </div>
                                            </div>
                                            <div class="modal-footer border-indigo">
                                                <button type="button" class="btn btn-outline-secondary text-light" data-bs-dismiss="modal">Batal</button>
                                                <button type="submit" name="edit_barang" class="btn-sea-mint">Simpan Perubahan</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="modal fade" id="hapusBarangModal<?= $brg['id']; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST">
                                        <div class="modal-content text-light border">
                                            <div class="modal-header border-indigo">
                                                <h5 class="modal-title text-danger fw-bold"><i class="bi bi-exclamation-triangle me-2"></i> Konfirmasi Hapus</h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body text-start">
                                                <input type="hidden" name="id_barang" value="<?= $brg['id']; ?>">
                                                <p class="mb-0">Apakah Anda yakin ingin menghapus barang <strong><?= htmlspecialchars($brg['nama_barang']); ?></strong> dari database toko?</p>
                                            </div>
                                            <div class="modal-footer border-indigo">
                                                <button type="button" class="btn btn-outline-secondary text-light" data-bs-dismiss="modal">Batal</button>
                                                <button type="submit" name="hapus_barang" class="btn btn-danger">Ya, Hapus</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <?php 
                                endwhile;
                            else: 
                            ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted fst-italic py-3">Belum ada barang yang diinput ke database toko</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div id="section-kasir" class="content-section">
            <div class="card-custom mb-4">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-cart4 me-2"></i> Kasir Toko Koperasi (Sistem POS)</h4>
                <p class="text-soft mb-4 small">Pencatatan harian pembayaran konsumen ritel secara fisik terintegrasi sistem POS.</p>
                
                <div class="row g-4">
                    <div class="col-md-5">
                        <div class="p-3 rounded border border-indigo" style="background-color: #0e1131;">
                            <h6 class="text-sea-mint fw-bold mb-3"><i class="bi bi-basket me-2"></i> Tambah Barang Belanjaan</h6>
                            
                            <div class="mb-2 position-relative">
                                <label class="form-label text-soft small text-uppercase fw-bold">Nama / Jenis Barang (Ketik Pencarian)</label>
                                <input type="text" id="pos_nama_barang" class="form-control shadow-none" placeholder="Ketik nama barang..." autocomplete="off" oninput="posCariBarang(this.value)">
                                <div id="pos_autocomplete_list" class="autocomplete-suggestions" style="display: none;"></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label text-soft small text-uppercase fw-bold">Harga Satuan (Rp)</label>
                                <input type="text" id="pos_harga_barang" class="form-control shadow-none" placeholder="0" onkeyup="formatRupiah(this)" autocomplete="off">
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-soft small text-uppercase fw-bold">Kuantitas / Jumlah</label>
                                <input type="number" id="pos_qty" class="form-control shadow-none" value="1" min="1">
                            </div>
                            <button type="button" class="btn btn-sea-mint w-100 py-2 fw-bold" onclick="posTambahItem()"><i class="bi bi-plus-circle me-1"></i> Masukkan ke Keranjang</button>
                        </div>
                    </div>

                    <div class="col-md-7">
                        <div class="p-3 rounded border border-indigo h-100 d-flex flex-column justify-content-between" style="background-color: #0e1131;">
                            <div>
                                <h6 class="text-light fw-bold mb-3"><i class="bi bi-cart-check me-2"></i> Keranjang Belanja Konsumen</h6>
                                <div class="table-responsive mb-3" style="max-height: 180px; overflow-y: auto;">
                                    <table class="table table-sm pos-cart-table m-0 align-middle text-center">
                                        <thead>
                                            <tr class="table-active">
                                                <th>Barang</th>
                                                <th>Harga</th>
                                                <th>Qty</th>
                                                <th>Subtotal</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="pos_cart_body">
                                            <tr><td colspan="5" class="text-muted fst-italic py-3">Belum ada barang di keranjang</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div>
                                <div class="d-flex justify-content-between align-items-center bg-deep-indigo p-3 rounded mb-3 border border-indigo">
                                    <span class="text-sea-mint fs-5 fw-bold text-uppercase">Total Belanja:</span>
                                    <span id="pos_lbl_total" class="fs-4 fw-bold text-light">Rp 0</span>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label text-soft small text-uppercase">Nominal Pembayaran Tunai (Uang Diterima)</label>
                                    <input type="text" id="pos_uang_diterima" class="form-control shadow-none fs-5 fw-bold" placeholder="Rp 0" onkeyup="formatRupiah(this); posHitungKembalian();" autocomplete="off">
                                </div>

                                <div class="d-flex justify-content-between align-items-center bg-dark p-2 rounded mb-3 border border-secondary">
                                    <span class="text-warning fw-bold">Kembalian:</span>
                                    <span id="pos_lbl_kembalian" class="fw-bold fs-5 text-warning">Rp 0</span>
                                </div>

                                <form method="POST" id="form_transaksi_retail" onsubmit="return posValidasiSimpan()">
                                    <input type="hidden" name="total_transaksi" id="pos_hidden_total" value="0">
                                    <button type="submit" name="catat_penjualan" class="btn btn-success w-100 py-3 fw-bold text-uppercase"><i class="bi bi-printer-fill me-1"></i> Selesaikan Transaksi & Cetak Struk</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div id="section-history-penjualan" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-receipt-cutoff me-2"></i> History Penjualan Ritel Toko</h4>
                <p class="text-soft mb-4 small">Rekapitulasi riwayat transaksi penjualan ritel yang telah diselesaikan melalui kasir POS.</p>
                
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle border border-indigo">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-sea-mint">ID Transaksi</th>
                                <th class="text-sea-mint">Waktu Pencatatan</th>
                                <th class="text-sea-mint">Total Transaksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $query_penjualan = $conn->query("SELECT id_transaksi, waktu_pencatatan, total_transaksi FROM penjualan_retail ORDER BY waktu_pencatatan DESC");
                            if ($query_penjualan && $query_penjualan->num_rows > 0):
                                while ($p = $query_penjualan->fetch_assoc()):
                            ?>
                                <tr>
                                    <td class="fw-bold"><?= htmlspecialchars($p['id_transaksi']); ?></td>
                                    <td><?= date('d-m-Y H:i', strtotime($p['waktu_pencatatan'])); ?></td>
                                    <td class="fw-bold">Rp <?= number_format($p['total_transaksi'], 0, ',', '.'); ?></td>
                                </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="3" class="text-center text-soft py-4">Belum ada history penjualan ritel saat ini.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="copyright-text">&copy; 2026 Koperasi. All Rights Reserved.</div>
    </div>

    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-content text-light border">
                    <div class="modal-header border-indigo">
                        <h5 class="modal-title text-sea-mint fw-bold"><i class="bi bi-pencil-square me-2"></i> Edit Biodata Diri & Foto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label text-soft small text-uppercase fw-bold">Nama Lengkap</label>
                            <input type="text" class="form-control" name="nama" value="<?= htmlspecialchars($user['nama']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-soft small text-uppercase fw-bold">Alamat Email Resmi</label>
                            <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($user['email']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-soft small text-uppercase fw-bold">Nomor Telepon / WhatsApp</label>
                            <input type="text" class="form-control" name="telepon" value="<?= htmlspecialchars($user['telepon']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-soft small text-uppercase fw-bold">Alamat Domisili Tetap</label>
                            <textarea class="form-control" name="alamat" rows="3" required><?= htmlspecialchars($user['alamat']); ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-soft small text-uppercase fw-bold">Ganti Foto Profil (Opsional)</label>
                            <input type="file" class="form-control" name="foto_profil" accept="image/png, image/jpeg, image/jpg">
                            <small class="text-soft d-block mt-1">Format diizinkan: JPG, JPEG, PNG.</small>
                        </div>
                    </div>
                    <div class="modal-footer border-indigo">
                        <button type="button" class="btn btn-outline-secondary text-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="update_biodata" class="btn-sea-mint">Simpan Perubahan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Format Rupiah Standar
        function formatRupiah(angka, prefix) {
            var number_string = angka.value.replace(/[^,\d]/g, '').toString(),
            split       = number_string.split(','),
            sisa        = split[0].length % 3,
            rupiah      = split[0].substr(0, sisa),
            ribuan      = split[0].substr(sisa).match(/\d{3}/gi);
            if (ribuan) {
                separator = sisa ? '.' : '';
                rupiah += separator + ribuan.join('.');
            }
            rupiah = split[1] != undefined ? rupiah + ',' + split[1] : rupiah;
            angka.value = prefix == undefined ? rupiah : (rupiah ? 'Rp ' + rupiah : '');
        }

        function cleanRupiah(rupiahStr) {
            if (!rupiahStr) return 0;
            return parseInt(rupiahStr.replace(/[^0-9]/g, '')) || 0;
        }

        function toRupiah(angka) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(angka);
        }

        // --- DATABASE MASTER BARANG DINAMIS ---
        const masterBarang = [
            <?php 
            $data_master = $conn->query("SELECT nama_barang, harga FROM barang_retail");
            while($dm = $data_master->fetch_assoc()):
            ?>
            { nama: "<?= addslashes($dm['nama_barang']); ?>", harga: <?= $dm['harga']; ?> },
            <?php endwhile; ?>
        ];

        function posCariBarang(keyword) {
            let suggestionsBox = document.getElementById('pos_autocomplete_list');
            
            if (keyword.length < 1) {
                suggestionsBox.style.display = 'none';
                return;
            }

            let matches = masterBarang.filter(item => item.nama.toLowerCase().includes(keyword.toLowerCase()));

            if (matches.length > 0) {
                let html = '';
                matches.forEach(match => {
                    html += `<div class="autocomplete-suggestion" onclick="posPilihBarangFromList('${match.nama.replace(/'/g, "\\'")}', ${match.harga})">${match.nama} - ${toRupiah(match.harga)}</div>`;
                });
                suggestionsBox.innerHTML = html;
                suggestionsBox.style.display = 'block';
            } else {
                suggestionsBox.innerHTML = `<div class="autocomplete-suggestion fst-italic text-muted">Barang '${escapeHtml(keyword)}' tidak ditemukan. Dapat tetap diketik manual.</div>`;
                suggestionsBox.style.display = 'block';
            }
        }

        function posPilihBarangFromList(nama, harga) {
            document.getElementById('pos_nama_barang').value = nama;
            document.getElementById('pos_harga_barang').value = harga;
            formatRupiah(document.getElementById('pos_harga_barang'));
            
            document.getElementById('pos_autocomplete_list').style.display = 'none';
            document.getElementById('pos_qty').focus();
        }

        document.addEventListener('click', function(e) {
            let inputBarang = document.getElementById('pos_nama_barang');
            let sugList = document.getElementById('pos_autocomplete_list');
            if (inputBarang && sugList && !inputBarang.contains(e.target) && !sugList.contains(e.target)) {
                sugList.style.display = 'none';
            }
        });

        // --- LOGIKA KERANJANG POS KASIR ---
        let posCart = [];

        function posTambahItem() {
            let namaBarang = document.getElementById('pos_nama_barang').value.trim();
            let hargaStr = document.getElementById('pos_harga_barang').value;
            let qty = parseInt(document.getElementById('pos_qty').value);
            let harga = cleanRupiah(hargaStr);

            if (namaBarang === "" || harga <= 0 || qty <= 0) {
                alert("Lengkapi data barang (Nama barang wajib dipilih/diketik, Harga > 0, dan Qty > 0)!");
                return;
            }

            let existItem = posCart.find(item => item.nama.toLowerCase() === namaBarang.toLowerCase() && item.harga === harga);
            if (existItem) {
                existItem.qty += qty;
                existItem.subtotal = existItem.harga * existItem.qty;
            } else {
                posCart.push({
                    nama: namaBarang,
                    harga: harga,
                    qty: qty,
                    subtotal: harga * qty
                });
            }

            document.getElementById('pos_nama_barang').value = '';
            document.getElementById('pos_harga_barang').value = '';
            document.getElementById('pos_qty').value = 1;

            posRenderCart();
        }

        function posHapusItem(index) {
            posCart.splice(index, 1);
            posRenderCart();
        }

        function posRenderCart() {
            let cartBody = document.getElementById('pos_cart_body');
            cartBody.innerHTML = '';

            if (posCart.length === 0) {
                cartBody.innerHTML = '<tr><td colspan="5" class="text-muted fst-italic py-3">Belum ada barang di keranjang</td></tr>';
                document.getElementById('pos_lbl_total').innerText = toRupiah(0);
                document.getElementById('pos_hidden_total').value = 0;
                posHitungKembalian();
                return;
            }

            let totalBelanja = 0;
            posCart.forEach((item, index) => {
                totalBelanja += item.subtotal;
                let row = `<tr>
                    <td>${escapeHtml(item.nama)}</td>
                    <td>${toRupiah(item.harga)}</td>
                    <td>${item.qty}</td>
                    <td>${toRupiah(item.subtotal)}</td>
                    <td><button type="button" class="btn btn-danger btn-sm" onclick="posHapusItem(${index})"><i class="bi bi-trash"></i></button></td>
                </tr>`;
                cartBody.innerHTML += row;
            });

            document.getElementById('pos_lbl_total').innerText = toRupiah(totalBelanja);
            document.getElementById('pos_hidden_total').value = totalBelanja;
            
            posHitungKembalian();
        }

        function escapeHtml(string) {
            return String(string).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function posHitungKembalian() {
            let totalStr = document.getElementById('pos_hidden_total').value;
            let totalBelanja = parseFloat(totalStr) || 0;
            
            let uangDiterimaStr = document.getElementById('pos_uang_diterima').value;
            let uangDiterima = cleanRupiah(uangDiterimaStr);

            let lblKembalian = document.getElementById('pos_lbl_kembalian');
            
            if (uangDiterima >= totalBelanja && totalBelanja > 0) {
                let kembalian = uangDiterima - totalBelanja;
                lblKembalian.innerText = toRupiah(kembalian);
            } else {
                lblKembalian.innerText = toRupiah(0);
            }
        }

        function posValidasiSimpan() {
            let totalStr = document.getElementById('pos_hidden_total').value;
            let totalBelanja = parseFloat(totalStr) || 0;
            
            let uangDiterimaStr = document.getElementById('pos_uang_diterima').value;
            let uangDiterima = cleanRupiah(uangDiterimaStr);

            if (posCart.length === 0 || totalBelanja <= 0) {
                alert("Keranjang belanja masih kosong!");
                return false;
            }

            if (uangDiterima < totalBelanja) {
                alert("Uang pembayaran dari pelanggan kurang dari total transaksi belanja!");
                return false;
            }

            return confirm(`Total Transaksi: ${toRupiah(totalBelanja)} \nLanjutkan proses pencatatan penjualan?`);
        }

        document.addEventListener("DOMContentLoaded", function(){
            const menuLinks = document.querySelectorAll(".sidebar a");
            
            function setActiveMenu() {
                const currentHash = window.location.hash || "#section-ringkasan";
                
                menuLinks.forEach(link => {
                    link.classList.remove("active");
                    if (link.getAttribute("href") === currentHash) {
                        link.classList.add("active");
                    }
                });
            }

            setActiveMenu();

            menuLinks.forEach(link => {
                link.addEventListener("click", function(e) {
                    if (this.getAttribute("href").startsWith("#")) {
                        setTimeout(() => {
                            setActiveMenu();
                        }, 10);
                    }
                });
            });
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>