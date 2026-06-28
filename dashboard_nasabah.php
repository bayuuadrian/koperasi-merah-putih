<?php
include 'koneksi.php';

// Memulai sesi jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// KEAMANAN: Validasi login dan otorisasi khusus nasabah
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'nasabah') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil data nasabah dari database tabel users
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Ambil data total saldo nasabah dari tabel saldo_nasabah
$stmt_saldo = $conn->prepare("SELECT jumlah_saldo FROM saldo_nasabah WHERE id_nasabah = ?");
$stmt_saldo->bind_param("i", $user_id);
$stmt_saldo->execute();
$res_saldo = $stmt_saldo->get_result();
$saldo_data = $res_saldo->fetch_assoc();
$total_saldo = $saldo_data['jumlah_saldo'] ?? 0;

// Ambil daftar pinjaman yang disetujui milik nasabah ini
$stmt_pinjaman = $conn->prepare("SELECT id, jumlah_pinjaman, tenor FROM pinjaman WHERE id_nasabah = ? AND status = 'Disetujui'");
$stmt_pinjaman->bind_param("i", $user_id);
$stmt_pinjaman->execute();
$list_pinjaman = $stmt_pinjaman->get_result();

$stmt_pinjaman_js = $conn->prepare("SELECT id, jumlah_pinjaman, tenor FROM pinjaman WHERE id_nasabah = ? AND status = 'Disetujui'");
$stmt_pinjaman_js->bind_param("i", $user_id);
$stmt_pinjaman_js->execute();
$js_pinjaman_data = $stmt_pinjaman_js->get_result()->fetch_all(MYSQLI_ASSOC);

$pesan_sukses = "";
$pesan_error = "";

// PROSES INPUT FORM CICILAN MANDIRI KETIKA DISUBMIT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pinjaman'])) {
    $id_pinjaman = $_POST['id_pinjaman'];
    $jumlah_setor = $_POST['auto_jumlah_bayar']; // Nominal otomatis (angsuran pokok + bunga)
    
    // Mencegah error undefined index apabila radio button belum terisi
    $metode_bayar = isset($_POST['metode_bayar']) ? $_POST['metode_bayar'] : ""; 
    
    // KEAMANAN TAMBAHAN: Cek ulang sisa pinjaman saat disubmit agar tidak bayar lebih dari sisa tagihan
    $stmt_cek_sisa = $conn->prepare("SELECT jumlah_pinjaman FROM pinjaman WHERE id = ?");
    $stmt_cek_sisa->bind_param("i", $id_pinjaman);
    $stmt_cek_sisa->execute();
    $res_sisa = $stmt_cek_sisa->get_result()->fetch_assoc();
    $sisa_tagihan_terakhir = $res_sisa['jumlah_pinjaman'] ?? 0;

    if ($jumlah_setor > $sisa_tagihan_terakhir) {
        $pesan_error = "Pembayaran GAGAL! Nominal pembayaran melebihi sisa tagihan pinjaman Anda yang tersisa Rp " . number_format($sisa_tagihan_terakhir, 0, ',', '.');
    } else {
        if ($metode_bayar === 'saldo') {
            // CEK SALDO NASABAH TERLEBIH DAHULU
            $stmt_cek_saldo = $conn->prepare("SELECT jumlah_saldo FROM saldo_nasabah WHERE id_nasabah = ?");
            $stmt_cek_saldo->bind_param("i", $user_id);
            $stmt_cek_saldo->execute();
            $res_cek_saldo = $stmt_cek_saldo->get_result()->fetch_assoc();
            $saldo_saat_ini = $res_cek_saldo['jumlah_saldo'] ?? 0;

            if ($saldo_saat_ini >= $jumlah_setor) {
                $conn->begin_transaction();
                try {
                    // 1. Kurangi saldo nasabah
                    $stmt_kurang_saldo = $conn->prepare("UPDATE saldo_nasabah SET jumlah_saldo = jumlah_saldo - ? WHERE id_nasabah = ?");
                    $stmt_kurang_saldo->bind_param("di", $jumlah_setor, $user_id);
                    $stmt_kurang_saldo->execute();

                    // 2. Catat pembayaran ke tabel angsuran
                    $stmt_simpan_angsuran = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor) VALUES (?, ?)");
                    $stmt_simpan_angsuran->bind_param("id", $id_pinjaman, $jumlah_setor);
                    $stmt_simpan_angsuran->execute();

                    // 2b. Kurangi sisa tanggungan pokok pada tabel pinjaman
                    $stmt_update_pinjam = $conn->prepare("UPDATE pinjaman SET jumlah_pinjaman = jumlah_pinjaman - ? WHERE id = ?");
                    $stmt_update_pinjam->bind_param("di", $jumlah_setor, $id_pinjaman);
                    $stmt_update_pinjam->execute();

                    // 3. Catat ke log aktivitas
                    $aktivitas = "Nasabah " . ($user['nama'] ?? $user['username']) . " membayar cicilan ID Kredit #PNJ-$id_pinjaman via Potong Saldo sebesar Rp " . number_format($jumlah_setor, 0, ',', '.');
                    $role_log = "nasabah";
                    $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
                    $stmt_log->bind_param("sss", $user['nama'], $role_log, $aktivitas);
                    $stmt_log->execute();

                    $conn->commit();
                    $pesan_sukses = "Pembayaran cicilan mandiri via Saldo sebesar Rp " . number_format($jumlah_setor, 0, ',', '.') . " berhasil!";
                    $total_saldo = $saldo_saat_ini - $jumlah_setor;
                } catch (Exception $e) {
                    $conn->rollback();
                    $pesan_error = "Terjadi kesalahan sistem saat memproses pembayaran.";
                }
            } else {
                $pesan_error = "Pembayaran GAGAL! Saldo Akun Anda saat ini (Rp " . number_format($saldo_saat_ini, 0, ',', '.') . ") tidak mencukupi.";
            }
        } elseif ($metode_bayar === 'qris') {
            // Simpan data pembayaran ke session untuk di-render QRIS & diverifikasi di halaman ini
            $_SESSION['qris_pending'] = [
                'id_pinjaman'  => $id_pinjaman,
                'jumlah_setor' => $jumlah_setor,
                'nama_nasabah' => $user['nama'] ?? $user['username']
            ];
            
            // Reload halaman dengan parameter qris=true agar pop-up modal langsung terbuka
            echo "<script>window.location.href='dashboard_nasabah.php?qris=true';</script>";
            exit;
        }
    }
}

// PROSES VERIFIKASI SELESAI SCAN QRIS (Tombol "Saya Sudah Bayar" diklik)
if (isset($_GET['qris_success']) && isset($_SESSION['qris_pending'])) {
    $q_data = $_SESSION['qris_pending'];
    
    // Validasi ulang sisa pinjaman saat eksekusi QRIS
    $stmt_cek_sisa_q = $conn->prepare("SELECT jumlah_pinjaman FROM pinjaman WHERE id = ?");
    $stmt_cek_sisa_q->bind_param("i", $q_data['id_pinjaman']);
    $stmt_cek_sisa_q->execute();
    $res_sisa_q = $stmt_cek_sisa_q->get_result()->fetch_assoc();
    $sisa_tagihan_q = $res_sisa_q['jumlah_pinjaman'] ?? 0;

    if ($q_data['jumlah_setor'] > $sisa_tagihan_q) {
        unset($_SESSION['qris_pending']);
        $pesan_error = "Verifikasi GAGAL! Nominal pembayaran melebihi sisa tagihan pinjaman.";
    } else {
        $conn->begin_transaction();
        try {
            // Catat pembayaran ke tabel angsuran
            $stmt_simpan_ang = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor) VALUES (?, ?)");
            $stmt_simpan_ang->bind_param("id", $q_data['id_pinjaman'], $q_data['jumlah_setor']);
            $stmt_simpan_ang->execute();

            // Update sisa tanggungan pokok pada tabel pinjaman untuk QRIS
            $stmt_update_pinjam_qris = $conn->prepare("UPDATE pinjaman SET jumlah_pinjaman = jumlah_pinjaman - ? WHERE id = ?");
            $stmt_update_pinjam_qris->bind_param("di", $q_data['jumlah_setor'], $q_data['id_pinjaman']);
            $stmt_update_pinjam_qris->execute();

            // Catat ke log aktivitas operasional
            $aktivitas = "Nasabah " . $q_data['nama_nasabah'] . " membayar cicilan ID Kredit #PNJ-".$q_data['id_pinjaman']." via QRIS sebesar Rp " . number_format($q_data['jumlah_setor'], 0, ',', '.');
            $role_log = "nasabah";
            $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
            $stmt_log->bind_param("sss", $q_data['nama_nasabah'], $role_log, $aktivitas);
            $stmt_log->execute();

            $conn->commit();
            unset($_SESSION['qris_pending']);
            $pesan_sukses = "Pembayaran cicilan via QRIS berhasil diverifikasi dan tercatat di sistem.";
        } catch (Exception $e) {
            $conn->rollback();
            $pesan_error = "Gagal memverifikasi pembayaran QRIS.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Dashboard Nasabah - Koperasi Modern</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        :root {
            --bg-main: #0b112c;
            --card-bg: #131b43;
            --accent-mint: #10b981;
            --border-glow: #314088;
            --text-white: #ffffff;
            --text-muted: #94a3b8;
            --accent-red: #ef4444;
        }

        body { background-color: var(--bg-main); color: var(--text-white); font-family: 'Inter', sans-serif; overflow-x: hidden; }
        h1, h2, h3, h4, h5, h6, .card-title, .modal-title, .fw-bold, strong { font-family: 'Plus Jakarta Sans', sans-serif !important; }

        .sidebar { background-color: var(--card-bg); height: 100vh; position: fixed; width: 260px; padding-top: 25px; border-right: 1px solid var(--border-glow); box-shadow: 5px 0 25px rgba(0,0,0,0.3); z-index: 1000; transition: all 0.3s; }
        .brand-logo { color: var(--text-white) !important; font-weight: 700; font-size: 1.5rem; padding: 10px 25px 25px; display: block; text-decoration: none; line-height: 1.2; }
        .brand-logo span { color: var(--accent-mint); }
        
        .nav-link { color: var(--text-muted) !important; padding: 15px 25px; display: flex; align-items: center; text-decoration: none; font-weight: 500; border-radius: 8px; margin: 6px 16px; transition: all 0.3s ease; cursor: pointer; }
        .nav-link:hover, .nav-link.active { color: #0b112c !important; background-color: var(--accent-mint); font-weight: 600; }
        .nav-link i { font-size: 1.2rem; margin-right: 15px; }
        .nav-link:hover i, .nav-link.active i { color: #0b112c !important; }

        .sidebar-footer { position: absolute; bottom: 30px; width: 228px; left: 16px; }
        .sidebar-footer a { color: var(--accent-red); text-decoration: none; display: flex; align-items: center; font-weight: 600; padding: 15px; transition: all 0.2s ease; border-radius: 8px; }
        .sidebar-footer a:hover { background-color: rgba(239, 68, 68, 0.1); }
        .sidebar-footer a i { font-size: 1.2rem; margin-right: 15px; }

        .main-content { margin-left: 260px; padding: 40px; min-height: 100vh; transition: margin-left 0.3s; }

        .top-banner { background-color: var(--card-bg); border-radius: 12px; border: 1px solid var(--border-glow); padding: 24px 30px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .top-banner h4 { color: var(--text-white); font-weight: 700; margin-bottom: 4px; }
        .top-banner p { color: var(--text-muted); margin: 0; font-size: 0.9rem; }
        .top-right-badge { text-align: right; }
        .top-right-badge .login-info { color: var(--text-muted); font-size: 0.825rem; display: block; }
        .top-right-badge .id-user { color: var(--text-white); font-weight: 600; }

        .welcome-hero { background-color: var(--card-bg); border-radius: 12px; border-left: 6px solid var(--accent-mint); padding: 25px 30px; margin-bottom: 30px; }
        .welcome-hero h5 { color: var(--text-white); font-weight: 700; margin-bottom: 8px; }
        .welcome-hero p { color: var(--text-muted); font-size: 0.875rem; margin: 0; }

        .card-custom { background-color: var(--card-bg); border: 1px solid var(--border-glow); border-radius: 12px; padding: 30px; margin-bottom: 25px; position: relative; }
        .card-title-custom { font-size: 1.15rem; font-weight: 700; color: var(--text-white); margin-bottom: 30px; display: flex; align-items: center; }
        .card-title-custom i { margin-right: 10px; color: var(--accent-mint); }

        .logo-display-wrapper { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; }
        .logo-box { width: 130px; height: 130px; background-color: #0b112c; border: 3px solid var(--border-glow); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 15px; }
        .logo-box i { font-size: 4.5rem; color: var(--accent-mint); }
        
        .info-group { width: 100%; background: rgba(11, 17, 44, 0.4); border-radius: 8px; padding: 15px 20px; border: 1px solid var(--border-glow); margin-bottom: 18px; }
        .info-label { font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 700; margin-bottom: 3px; letter-spacing: 0.5px; }
        .info-value { font-weight: 600; color: var(--text-white); font-size: 1.1rem; }

        .balance-card { background: rgba(19, 27, 67, 0.5); border: 1px solid var(--border-glow); border-radius: 12px; padding: 50px 25px; text-align: center; }
        .balance-card i { font-size: 5rem; color: var(--accent-mint); margin-bottom: 15px; }
        .balance-card h6.label { color: var(--text-muted); text-transform: uppercase; font-weight: 600; font-size: 0.9rem; letter-spacing: 0.5px; margin-bottom: 10px; }
        .balance-card h2 { font-weight: 800; font-size: 3.2rem; color: var(--text-white); margin-bottom: 25px; }
        .balance-card p.desc { color: var(--text-muted); font-size: 0.95rem; max-width: 500px; margin: 0 auto; line-height: 1.6; }
        
        .form-control, .form-select { background-color: #0b112c; border: 1px solid var(--border-glow); color: #fff; }
        .form-control:focus, .form-select:focus { background-color: #0b112c; color: #fff; border-color: var(--accent-mint); box-shadow: none; }
        .btn-mint { background-color: var(--accent-mint); color: #0b112c; font-weight: 700; border: none; }
        .btn-mint:hover { background-color: #059669; color: #fff; }

        .content-section { display: none; }

        @media (max-width: 992px) {
            .sidebar { width: 70px; }
            .sidebar .brand-logo, .sidebar .nav-link span { display: none; }
            .sidebar .nav-link { justify-content: center; margin: 10px auto; border-radius: 50%; width: 45px; height: 45px; padding: 0; }
            .sidebar .nav-link i { margin: 0; font-size: 1.4rem; }
            .sidebar-footer { width: 45px; left: 12px; }
            .sidebar-footer a span { display: none; }
            .sidebar-footer a { padding: 10px 0; border-radius: 50%; width: 45px; height: 45px; justify-content: center; }
            .main-content { margin-left: 70px; padding: 25px; }
        }
    </style>
</head>
<body>

    <nav class="sidebar">
        <a href="#" class="brand-logo"><i class="bi bi-bank me-2"></i>Koperasi<br><span>Modern.</span></a>
        
        <ul class="nav flex-column mt-2">
            <li class="nav-item"><a class="nav-link active" onclick="showSection('ringkasan')"><i class="bi bi-house-door-fill"></i> <span>Ringkasan</span></a></li>
            <li class="nav-item"><a class="nav-link" onclick="showSection('rekening')"><i class="bi bi-wallet2"></i> <span>Saldo / Rekening</span></a></li>
            <li class="nav-item"><a class="nav-link" onclick="showSection('sisa-tagihan')"><i class="bi bi-receipt"></i> <span>Cek Sisa Tagihan</span></a></li>
            <li class="nav-item"><a class="nav-link" onclick="showSection('cicilan')"><i class="bi bi-credit-card-2-front"></i> <span>Cicilan Mandiri</span></a></li>
            <li class="nav-item"><a class="nav-link" onclick="showSection('riwayat')"><i class="bi bi-clock-history"></i> <span>Riwayat Pembayaran</span></a></li>
        </ul>

        <div class="sidebar-footer">
            <a href="logout.php"><i class="bi bi-box-arrow-left"></i> <span>Keluar Sistem</span></a>
        </div>
    </nav>

    <div class="main-content">
        
        <header class="top-banner">
            <div>
                <h4>Panel Otorisasi Anggota</h4>
                <p>Sistem Pengambilan Keputusan Koperasi.</p>
            </div>
            <div class="top-right-badge">
                <span class="login-info">Login sebagai:</span>
                <span class="id-user"><?= htmlspecialchars($user['nama'] ?? $user['username']); ?></span>
                <span class="login-info">ID Anggota: @<?= htmlspecialchars($user['username']); ?></span>
            </div>
        </header>

        <section class="welcome-hero">
            <h5>Selamat Bertugas, Bapak/Ibu <?= htmlspecialchars($user['nama'] ?? $user['username']); ?> 👋</h5>
            <p>Dashboard ini merupakan panel kendali utama anggota koperasi. Anda dapat meninjau identitas data diri dan melihat akumulasi saldo/plafon pinjaman kredit.</p>
        </section>

        <?php if($pesan_sukses): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= $pesan_sukses; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if($pesan_error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= $pesan_error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <section id="section-ringkasan" class="content-section" style="display: block;">
            <div class="card-custom">
                <div class="card-title-custom"><i class="bi bi-person-badge-fill"></i> Profil Detail Anggota</div>
                
                <div class="row align-items-center g-4">
                    <div class="col-md-4">
                        <div class="logo-display-wrapper">
                            <div class="logo-box"><i class="bi bi-bank"></i></div>
                            <span class="fw-bold text-success fs-5 mt-2">ANGGOTA NASABAH</span>
                        </div>
                    </div>

                    <div class="col-md-8">
                        <div class="info-group">
                            <div class="info-label"><i class="bi bi-person me-1"></i> Nama Lengkap</div>
                            <div class="info-value"><?= htmlspecialchars($user['nama'] ?? '-'); ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label"><i class="bi bi-envelope me-1"></i> Alamat Email Resmi</div>
                            <div class="info-value"><?= htmlspecialchars($user['email'] ?? '-'); ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label"><i class="bi bi-telephone me-1"></i> Nomor Handphone / WhatsApp</div>
                            <div class="info-value"><?= htmlspecialchars($user['telepon'] ?? '-'); ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label"><i class="bi bi-geo-alt me-1"></i> Alamat Domisili Tetap</div>
                            <div class="info-value"><?= htmlspecialchars($user['alamat'] ?? '-'); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="section-rekening" class="content-section">
            <div class="card-custom">
                <div class="card-title-custom"><i class="bi bi-bank"></i> Akumulasi Saldo / Plafon Pencairan</div>
                <div class="balance-card">
                    <i class="bi bi-wallet-fill"></i>
                    <h6 class="label mb-2">Total Saldo Kredit Tersedia</h6>
                    <h2>Rp <?= number_format($total_saldo, 0, ',', '.'); ?></h2>
                    <p class="desc fst-italic">Saldo ini akan bertambah secara otomatis apabila manager telah mengesahkan (ACC) permohonan pengajuan pinjaman kredit Anda.</p>
                </div>
            </div>
        </section>

        <section id="section-sisa-tagihan" class="content-section">
            <div class="card-custom">
                <h4 class="fw-bold mb-4 text-warning card-title-custom">
                    <i class="bi bi-receipt me-2"></i> Menu Pengecekan Sisa Tagihan
                </h4>
                
                <div class="mb-4">
                    <label class="form-label text-muted small text-uppercase fw-bold">Pilih ID Pinjaman / Kredit</label>
                    <select id="select_pinjaman_tagihan" class="form-select" onchange="tampilkanSisaTagihanDetail()">
                        <option value="" selected disabled>-- Pilih ID Pinjaman untuk Cek Tagihan --</option>
                        <?php foreach($js_pinjaman_data as $pinj): ?>
                            <option value="<?= $pinj['id']; ?>">ID #PNJ-<?= $pinj['id']; ?> - Plafon Awal: Rp <?= number_format($pinj['jumlah_pinjaman'], 0, ',', '.'); ?> (Tenor: <?= $pinj['tenor']; ?> bulan)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="alert alert-warning border border-warning py-3" id="info_sisa_tagihan_detail" style="display: none;">
                    <h6 class="fw-bold text-dark"><i class="bi bi-exclamation-triangle-fill me-1"></i> Status Tagihan Saat Ini</h6>
                    <hr class="my-2 border-dark">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-dark fw-bold">Sisa Total Tagihan Keseluruhan (Pokok):</span>
                        <span id="lbl_sisa_tagihan_val" class="fw-bold fs-4 text-danger">Rp 0</span>
                    </div>
                </div>
            </div>
        </section>
        <section id="section-cicilan" class="content-section">
            <div class="card-custom">
                <h4 class="fw-bold mb-4 text-success card-title-custom">
                    <i class="bi bi-credit-card-2-front me-2"></i> Form Pembayaran Cicilan Mandiri
                </h4>

                <form action="dashboard_nasabah.php" method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small text-uppercase fw-bold">Pilih ID Pinjaman / Kredit Aktif</label>
                        <select name="id_pinjaman" id="select_pinjaman" class="form-select" onchange="tampilkanOtomatisTagihan()" required>
                            <option value="" selected disabled>-- Pilih Pinjaman --</option>
                            <?php foreach($js_pinjaman_data as $pinj): ?>
                                <option value="<?= $pinj['id']; ?>">ID #PNJ-<?= $pinj['id']; ?> - Plafon Awal: Rp <?= number_format($pinj['jumlah_pinjaman'], 0, ',', '.'); ?> (Tenor: <?= $pinj['tenor']; ?> bulan)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="alert alert-info border border-primary mb-4 py-3" id="info_kalkulasi" style="display: none;">
                        <h6 class="fw-bold text-primary"><i class="bi bi-info-circle-fill me-1"></i> Rincian Angsuran Per Bulan</h6>
                        <hr class="my-2 border-primary">
                        <div class="d-flex justify-content-between mb-1">
                            <span>Angsuran Pokok Bulanan:</span>
                            <span id="lbl_pokok" class="fw-bold">Rp 0</span>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span>Estimasi Bunga Bulanan (2% flat):</span>
                            <span id="lbl_bunga" class="fw-bold">Rp 0</span>
                        </div>
                        <hr class="my-2 border-primary border-dashed">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold fs-6 text-white">Total Tagihan Kewajiban per Bulan:</span>
                            <span id="lbl_total_bulanan_view" class="fw-bold text-success fs-4">Rp 0</span>
                        </div>

                        <input type="hidden" name="auto_jumlah_bayar" id="auto_jumlah_bayar" value="0">
                    </div>
                    
                    <div id="div_metode" class="mb-4" style="display: none;">
                        <label class="form-label fw-bold text-muted small text-uppercase">Pilih Metode Pembayaran</label>
                        <div class="d-flex gap-4 mt-2">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="metode_bayar" id="metode_saldo" value="saldo" required onchange="ubahTujuanForm('saldo')">
                                <label class="form-check-label text-white" for="metode_saldo"><i class="bi bi-wallet2 me-1"></i> Potong Saldo Akun</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="metode_bayar" id="metode_qris" value="qris" required onchange="ubahTujuanForm('qris')">
                                <label class="form-check-label text-white" for="metode_qris"><i class="bi bi-qr-code-scan me-1"></i> Scan QRIS (Semua Bank)</label>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-mint w-100 py-2 mt-2" id="btn_kirim" style="display: none;"><i class="bi bi-send me-2"></i> Lanjutkan Pembayaran</button>
                </form>
            </div>
        </section>

        <section id="section-riwayat" class="content-section">
            <div class="card-custom">
                <div class="card-title-custom"><i class="bi bi-clock-history"></i> Riwayat Pembayaran Cicilan Mandiri</div>
                <div class="table-responsive">
                    <table class="table table-dark table-striped table-bordered align-middle text-center m-0">
                        <thead>
                            <tr class="table-active text-success">
                                <th>ID Kredit</th>
                                <th>Nominal Setoran</th>
                                <th>Waktu Pembayaran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $stmt_riwayat = $conn->prepare("
                                SELECT a.*, p.id_nasabah 
                                FROM angsuran a 
                                JOIN pinjaman p ON a.id_pinjaman = p.id 
                                WHERE p.id_nasabah = ? 
                                ORDER BY a.waktu_bayar DESC
                            ");
                            $stmt_riwayat->bind_param("i", $user_id);
                            $stmt_riwayat->execute();
                            $res_riwayat = $stmt_riwayat->get_result();
                            
                            if($res_riwayat->num_rows > 0):
                                while($rw = $res_riwayat->fetch_assoc()):
                            ?>
                            <tr>
                                <td>#PNJ-<?= $rw['id_pinjaman']; ?></td>
                                <td>Rp <?= number_format($rw['jumlah_setor'], 0, ',', '.'); ?></td>
                                <td><?= date('d M Y H:i', strtotime($rw['waktu_bayar'])); ?></td>
                            </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                            <tr><td colspan="3" class="text-muted fst-italic py-3">Belum ada riwayat setoran angsuran cicilan.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="qrisModal" tabindex="-1" aria-labelledby="qrisModalLabel" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background-color: #131b43; border: 1px solid #314088; color: #fff;">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title text-success fw-bold" id="qrisModalLabel"><i class="bi bi-qr-code-scan me-2"></i> Pembayaran Cicilan via QRIS</h5>
                </div>
                <div class="modal-body text-center py-4">
                    <p class="text-muted small">Silakan scan QR Code di bawah ini menggunakan Google Lens, Kamera HP, Mobile Banking, atau E-Wallet Anda.</p>
                    
                    <div class="bg-white p-3 rounded d-inline-block my-3">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=Pembayaran_Cicilan_Koperasi_<?= $_SESSION['qris_pending']['jumlah_setor'] ?? 0; ?>" alt="QRIS Koperasi" class="img-fluid">
                    </div>
                    
                    <div class="fs-4 fw-bold text-warning mt-2">
                        Nominal Tagihan: Rp <?= number_format($_SESSION['qris_pending']['jumlah_setor'] ?? 0, 0, ',', '.'); ?>
                    </div>
                    <div class="text-info fst-italic mt-1 small">Penerima: Koperasi Modern Indonesia</div>
                </div>
                <div class="modal-footer border-secondary justify-content-center gap-3">
                    <a href="dashboard_nasabah.php?section=cicilan" class="btn btn-outline-secondary py-2 px-4"><i class="bi bi-x-circle me-1"></i> Batalkan</a>
                    <a href="dashboard_nasabah.php?qris_success=true" class="btn btn-mint py-2 px-4"><i class="bi bi-check-circle me-1"></i> Saya Sudah Bayar</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const listPinjamanJs = <?= json_encode($js_pinjaman_data); ?>;

        function showSection(sectionId) {
            const sections = document.querySelectorAll('.content-section');
            sections.forEach(sec => sec.style.display = 'none');
            
            const targetSection = document.getElementById('section-' + sectionId);
            if (targetSection) targetSection.style.display = 'block';

            const links = document.querySelectorAll('.sidebar .nav-link');
            links.forEach(link => {
                link.classList.remove('active');
                if (link.getAttribute('onclick') && link.getAttribute('onclick').includes(sectionId)) {
                    link.classList.add('active');
                }
            });
        }

        function formatRupiah(angka) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(angka);
        }

        // Menampilkan sisa tagihan secara detail pada menu "Cek Sisa Tagihan"
        function tampilkanSisaTagihanDetail() {
            const selectId = document.getElementById('select_pinjaman_tagihan').value;
            const infoBox = document.getElementById('info_sisa_tagihan_detail');
            
            if (selectId) {
                const pinj = listPinjamanJs.find(item => item.id == selectId);
                if (pinj) {
                    const sisaPokok = parseFloat(pinj.jumlah_pinjaman);
                    document.getElementById('lbl_sisa_tagihan_val').innerText = formatRupiah(sisaPokok);
                    infoBox.style.display = 'block';
                }
            }
        }

        function tampilkanOtomatisTagihan() {
            const selectId = document.getElementById('select_pinjaman').value;
            const infoBox = document.getElementById('info_kalkulasi');
            const divMetode = document.getElementById('div_metode');
            const btnKirim = document.getElementById('btn_kirim');
            
            if (!selectId) {
                infoBox.style.display = 'none';
                divMetode.style.display = 'none';
                btnKirim.style.display = 'none';
                return;
            }

            const pinj = listPinjamanJs.find(item => item.id == selectId);
            if (pinj) {
                const pokok = parseFloat(pinj.jumlah_pinjaman); // Diambil dari sisa jumlah_pinjaman di DB
                const tenor = parseInt(pinj.tenor);
                
                const angsuranPokokPerBulan = pokok / tenor;
                const bungaPerBulan = pokok * 0.02; 
                const totalTagihanPerBulan = angsuranPokokPerBulan + bungaPerBulan;

                document.getElementById('lbl_pokok').innerText = formatRupiah(angsuranPokokPerBulan);
                document.getElementById('lbl_bunga').innerText = formatRupiah(bungaPerBulan);
                document.getElementById('lbl_total_bulanan_view').innerText = formatRupiah(totalTagihanPerBulan);
                
                document.getElementById('auto_jumlah_bayar').value = totalTagihanPerBulan;
                
                infoBox.style.display = 'block';
                divMetode.style.display = 'block';
                btnKirim.style.display = 'block';
            } else {
                infoBox.style.display = 'none';
                divMetode.style.display = 'none';
                btnKirim.style.display = 'none';
            }
        }

        function ubahTujuanForm(metode) {
            const formCicilan = document.querySelector('form[method="POST"]');
            if (metode === 'qris') {
                formCicilan.setAttribute('action', 'dashboard_nasabah.php');
            } else {
                formCicilan.setAttribute('action', 'dashboard_nasabah.php');
            }
        }

        <?php if(isset($_GET['section']) && $_GET['section'] === 'cicilan'): ?>
            document.addEventListener("DOMContentLoaded", function() {
                showSection('cicilan');
            });
        <?php elseif(isset($_GET['section']) && $_GET['section'] === 'sisa-tagihan'): ?>
            document.addEventListener("DOMContentLoaded", function() {
                showSection('sisa-tagihan');
            });
        <?php endif; ?>
        
        <?php if(isset($_GET['qris']) && $_GET['qris'] === 'true'): ?>
            document.addEventListener("DOMContentLoaded", function() {
                showSection('cicilan');
                var myModal = new bootstrap.Modal(document.getElementById('qrisModal'));
                myModal.show();
            });
        <?php endif; ?>
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>