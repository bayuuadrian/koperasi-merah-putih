<?php
include 'koneksi.php';

// Memulai sesi jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validasi login dan akses khusus Manager
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'manager') {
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

// 1. Proses Otorisasi Kredit (ACC / Tolak) - Diarahkan ke dashboard.php setelah selesai
if (isset($_POST['simpan_otorisasi'])) {
    $id_pinjaman = $_POST['id_pinjaman'];
    $keputusan = $_POST['keputusan']; // 'Disetujui' atau 'Ditolak'

    // Update status pinjaman di database
    $stmt_update = $conn->prepare("UPDATE pinjaman SET status = ? WHERE id = ?");
    $stmt_update->bind_param("si", $keputusan, $id_pinjaman);
    
    if ($stmt_update->execute()) {
        // Catat ke log aktivitas operasional secara otomatis
        $waktu_aktivitas = date('Y-m-d H:i:s');
        $aktivitas = "Manager mengotorisasi pinjaman ID #PNJ-$id_pinjaman dengan keputusan: $keputusan";
        $operator = $user['nama'];
        $role_akses = $role;

        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (waktu_aktivitas, operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?, ?)");
        $stmt_log->bind_param("ssss", $waktu_aktivitas, $operator, $role_akses, $aktivitas);
        $stmt_log->execute();

        echo "<script>alert('Keputusan otorisasi berhasil disimpan! Status pinjaman telah diperbarui.'); window.location='dashboard.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal memproses otorisasi.');</script>";
    }
}

// 2. Proses update biodata & foto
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
        echo "<script>alert('Biodata dan foto berhasil diperbarui!'); window.location='dashboard_manager.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal memperbarui biodata.');</script>";
    }
}

$query_berkas = $conn->query("SELECT * FROM pinjaman WHERE status = 'Menunggu Otorisasi'");
$query_rekap = $conn->query("SELECT p.*, u.telepon FROM pinjaman p JOIN users u ON p.id_nasabah = u.id WHERE p.status != 'Menunggu Otorisasi' ORDER BY p.id DESC");
$query_log = $conn->query("SELECT * FROM log_aktivitas ORDER BY waktu_aktivitas DESC");
$query_penjualan = $conn->query("SELECT * FROM penjualan_retail ORDER BY waktu_pencatatan DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Otorisasi <?= ucfirst($role); ?> - Koperasi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        /* PALET WARNA TEMA PROFESIONAL */
        :root {
            --bg-deep-indigo: #101235;   /* Deep Indigo Background */
            --card-deep-indigo: #1a1d4d;  /* Sedikit lebih terang untuk kontras card */
            --text-sea-mint: #45f3c3;     /* Sea Mint Accent Text */
            --border-indigo: #2c317a;     /* Border soft indigo */
            --text-soft: #a5b4fc;        /* Text sekunder */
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
        }
        .sidebar h4 {
            color: var(--text-sea-mint) !important;
            letter-spacing: 0.5px;
        }
        .sidebar a { 
            color: #cbd5e1; 
            padding: 14px 22px; 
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

        /* TYPOGRAPHY SEA MINT */
        .text-sea-mint { color: var(--text-sea-mint) !important; }
        
        .text-sea-mint-hover:hover {
            color: var(--text-sea-mint) !important;
        }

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
        .btn-outline-sea-mint {
            border: 2px solid var(--text-sea-mint);
            color: var(--text-sea-mint);
            background: transparent;
            font-weight: 600;
            border-radius: 8px;
            padding: 10px 20px;
            transition: all 0.2s ease;
        }
        .btn-outline-sea-mint:hover {
            background-color: var(--text-sea-mint);
            color: var(--bg-deep-indigo);
        }

        .btn-keluar { position: absolute; bottom: 30px; width: 228px; left: 16px; }
        
        /* STYLING TABEL SEA MINT / INDIGO */
        .table-custom { color: #fff; background-color: var(--card-deep-indigo); }
        .table-custom th { 
            color: var(--text-sea-mint) !important; 
            border-color: var(--border-indigo); 
            background-color: #0e1131;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
        }
        .table-custom td { color: #f8fafc; border-color: var(--border-indigo); background-color: var(--card-deep-indigo); }
        .table>:not(caption)>*>* { border-color: var(--border-indigo); }
        .table-responsive { border-radius: 10px; overflow: hidden; border: 1px solid var(--border-indigo); }

        /* Bingkai Foto Kotak Sudut Tumpul Ukuran Besar */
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
        
        /* Modal Styling */
        .modal-content { background-color: var(--bg-deep-indigo) !important; border: 2px solid var(--border-indigo) !important; border-radius: 16px !important; }
        
        hr { border-color: var(--border-indigo) !important; opacity: 0.5 !important; }

        .content-section { display: none; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h4 class="px-4 mb-4 fw-bold"><i class="bi bi-bank2 me-2"></i>Koperasi Modern<span class="text-sea-mint">.</span></h4>
        <a href="#ringkasan" class="active" onclick="showSection('ringkasan')"><i class="bi bi-house-door-fill me-2"></i> Ringkasan</a>
        <a href="#otorisasi" onclick="showSection('otorisasi')"><i class="bi bi-lock-fill me-2"></i> Otorisasi Kredit</a>
        <a href="#rekap" onclick="showSection('rekap')"><i class="bi bi-card-checklist me-2"></i> Rekapitulasi Kredit</a>
        <a href="#audit" onclick="showSection('audit')"><i class="bi bi-shield-lock me-2"></i> Audit Keamanan</a>
        <a href="#penjualan" onclick="showSection('penjualan')"><i class="bi bi-cart-fill me-2"></i> Penjualan Retail</a>

        <hr class="text-secondary mx-4 mt-5">
        <a href="logout.php" class="text-danger btn-keluar rounded"><i class="bi bi-box-arrow-left me-2"></i> Keluar Sistem</a>
    </div>

    <div class="main-content">
        
        <div class="d-flex justify-content-between align-items-center top-bar mb-4">
            <div>
                <h3 class="mb-0">Panel Otorisasi <?= ucfirst($role); ?></h3>
                <small class="text-soft">Sistem Pengambilan Keputusan Koperasi.</small>
            </div>
            <div class="text-end">
                <div class="text-sea-mint fw-bold fs-6">Login sebagai: <?= htmlspecialchars($user['nama']); ?></div>
                <small class="text-soft">ID Otorisator: @<?= htmlspecialchars($user['username']); ?></small>
            </div>
        </div>

        <div id="section-ringkasan" class="content-section" style="display: block;">
            <div class="card-custom mb-4" style="background: linear-gradient(135deg, #1a1d4d 0%, #0e1131 100%); border-left: 5px solid var(--text-sea-mint);">
                <h4 class="text-sea-mint">Selamat Bertugas, Bapak/Ibu <?= htmlspecialchars($user['nama']); ?> 👋</h4>
                <p class="text-light mb-0 small opacity-75">
                    Dashboard ini merupakan panel kendali utama untuk memantau performa harian operasional koperasi. Anda dapat meninjau rekapitulasi kas retail, melihat status pinjaman, dan mengotorisasi pengajuan kredit dari anggota.
                </p>
            </div>

            <h5 class="text-sea-mint mb-3 fw-bold"><i class="bi bi-person-badge-fill me-2"></i> Profil Detail & Otoritas <?= ucfirst($role); ?></h5>
            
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
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Otoritas Jabatan</small>
                                    <strong class="fs-5 text-sea-mint text-uppercase">MANAGER PENGAMBIL KEPUTUSAN</strong>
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
                                    <small class="text-soft d-block text-uppercase fw-bold mb-1">Alamat Domisili Tetap</small>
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

        <div id="section-otorisasi" class="content-section">
            <div class="card-custom">
                <h5 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-shield-lock me-2"></i> Panel Otorisasi Kredit Anggota</h5>
                <p class="text-soft mb-4 small">
                    Silakan pilih pengajuan kredit yang berstatus <em>Menunggu Otorisasi</em> untuk diputuskan Setuju atau Ditolak. Data yang telah di-ACC otomatis akan diarahkan menuju dashboard rekapitulasi.
                </p>

                <form method="POST" action="dashboard.php">
                    <div class="mb-4">
                        <label class="form-label text-light fw-bold text-uppercase small">Pilih Berkas Pengajuan Kredit</label>
                        <select class="form-select shadow-none" name="id_pinjaman" required>
                            <option value="" selected disabled>-- Berkas Pinjaman Yang Perlu Keputusan --</option>
                            <?php if ($query_berkas->num_rows > 0): ?>
                                <?php while ($row = $query_berkas->fetch_assoc()): ?>
                                    <option value="<?= $row['id']; ?>">
                                        ID Berkas: #<?= $row['id']; ?> | <?= htmlspecialchars($row['nama_nasabah']); ?> | Rp <?= number_format($row['jumlah_pinjaman'], 0, ',', '.'); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <option value="" disabled>Tidak ada pengajuan pinjaman yang menunggu otorisasi</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label class="form-label text-light fw-bold text-uppercase small">Keputusan Otorisasi</label>
                        <select class="form-select shadow-none" name="keputusan" required>
                            <option value="" selected disabled>-- Pilih Keputusan --</option>
                            <option value="Disetujui">✔ Setuju / ACC Kredit</option>
                            <option value="Ditolak">✖ Tolak Kredit</option>
                        </select>
                    </div>

                    <input type="hidden" name="simpan_otorisasi" value="1">
                    <button type="submit" class="btn-sea-mint px-4 py-3"><i class="bi bi-check-circle me-1"></i> Simpan Keputusan Otorisasi</button>
                </form>
            </div>
        </div>

        <div id="section-rekap" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-card-checklist me-2"></i> Rekapitulasi Kontrak Kredit Anggota</h4>
                <p class="text-soft mb-4 small">Daftar seluruh transaksi pinjaman/kredit yang telah diputuskan oleh manager (otomatis tersinkronisasi dengan histori dashboard staff).</p>
                
                <div class="table-responsive">
                    <table class="table table-custom table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID KREDIT</th>
                                <th>NAMA DEBITUR</th>
                                <th>PLAFON POKOK</th>
                                <th>ANGSURAN / BULAN</th>
                                <th>TENOR (BLN)</th>
                                <th>STATUS PENGAJUAN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($query_rekap->num_rows > 0): ?>
                                <?php while ($rk = $query_rekap->fetch_assoc()): ?>
                                    <?php 
                                    $tenor = !empty($rk['tenor']) ? $rk['tenor'] : 12; 
                                    $angsuran = $rk['jumlah_pinjaman'] / $tenor; 
                                    ?>
                                    <tr>
                                        <td>#PNJ-<?= $rk['id']; ?></td>
                                        <td><?= htmlspecialchars($rk['nama_nasabah']); ?></td>
                                        <td>Rp <?= number_format($rk['jumlah_pinjaman'], 0, ',', '.'); ?></td>
                                        <td>Rp <?= number_format($angsuran, 0, ',', '.'); ?></td>
                                        <td><?= $tenor; ?></td>
                                        <td>
                                            <?php if ($rk['status'] == 'Disetujui'): ?>
                                                <span style="color: var(--text-sea-mint);" class="fw-bold text-uppercase">DISETUJUI</span>
                                            <?php else: ?>
                                                <span class="text-danger fw-bold text-uppercase">DITOLAK</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-soft py-3">Belum ada riwayat otorisasi kontrak kredit.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="section-audit" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-shield-lock me-2"></i> Log Sistem & Audit Keamanan</h4>
                <p class="text-soft mb-4 small">Monitor rekam jejak aktivitas login dan aksi yang dilakukan operator staf di sistem koperasi.</p>
                
                <div class="table-responsive">
                    <table class="table table-custom table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th>WAKTU AKTIVITAS</th>
                                <th>OPERATOR</th>
                                <th>ROLE/AKSES</th>
                                <th>AKTIVITAS OPERASIONAL</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($query_log->num_rows > 0): ?>
                                <?php while ($lg = $query_log->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('Y-m-d H:i:s', strtotime($lg['waktu_aktivitas'])); ?></td>
                                        <td><?= htmlspecialchars($lg['operator']); ?></td>
                                        <td>
                                            <?php if (strtolower($lg['role_akses']) == 'manager'): ?>
                                                <span style="color: var(--text-sea-mint);" class="fw-bold"><?= strtoupper($lg['role_akses']); ?></span>
                                            <?php elseif (strtolower($lg['role_akses']) == 'staff'): ?>
                                                <span class="text-info fw-bold"><?= strtoupper($lg['role_akses']); ?></span>
                                            <?php else: ?>
                                                <span class="text-success fw-bold"><?= strtoupper($lg['role_akses']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($lg['aktivitas_operasional']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center text-soft py-3">Tidak ada log aktivitas.</td>
                                    </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="section-penjualan" class="content-section">
            <div class="card-custom">
                <h4 class="text-sea-mint mb-1 fw-bold"><i class="bi bi-cart-fill me-2"></i> Total Penjualan Retail Keseluruhan</h4>
                <p class="text-soft mb-4 small">Daftar rekapitulasi nominal total transaksi pada toko retail koperasi.</p>
                
                <div class="table-responsive">
                    <table class="table table-custom table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID TRANSAKSI</th>
                                <th>WAKTU PENCATATAN</th>
                                <th>TOTAL TRANSAKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($query_penjualan->num_rows > 0): ?>
                                <?php while ($trx = $query_penjualan->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($trx['id_transaksi']); ?></td>
                                        <td><?= date('Y-m-d H:i:s', strtotime($trx['waktu_pencatatan'])); ?></td>
                                        <td class="text-sea-mint fw-bold">Rp <?= number_format($trx['total_transaksi'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" class="text-center text-soft py-3">Belum ada data penjualan toko.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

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
                            <small class="text-soft d-block mt-1">Format yang diizinkan: JPG, JPEG, PNG.</small>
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
        function showSection(sectionId) {
            // Sembunyikan semua section konten
            const sections = document.querySelectorAll('.content-section');
            sections.forEach(section => {
                section.style.display = 'none';
            });

            // Tampilkan section yang dipilih
            const targetSection = document.getElementById('section-' + sectionId);
            if (targetSection) {
                targetSection.style.display = 'block';
            }

            // Atur status active pada link sidebar
            const links = document.querySelectorAll('.sidebar a');
            links.forEach(link => {
                link.classList.remove('active');
                if (link.getAttribute('href') && link.getAttribute('href').includes(sectionId)) {
                    link.classList.add('active');
                }
            });
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>