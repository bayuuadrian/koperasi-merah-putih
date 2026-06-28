<?php
include 'koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// KEAMANAN: Validasi login khusus nasabah
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'nasabah') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil data nasabah
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Ambil daftar pinjaman yang disetujui untuk ditampilkan di dropdown
$stmt_p = $conn->prepare("SELECT id, jumlah_pinjaman, tenor FROM pinjaman WHERE id_nasabah = ? AND status = 'Disetujui'");
$stmt_p->bind_param("i", $user_id);
$stmt_p->execute();
$js_pinjaman_data = $stmt_p->get_result()->fetch_all(MYSQLI_ASSOC);

$pesan_sukses = isset($_SESSION['pesan_sukses']) ? $_SESSION['pesan_sukses'] : "";
if ($pesan_sukses) unset($_SESSION['pesan_sukses']);

$pesan_error = isset($_SESSION['pesan_error']) ? $_SESSION['pesan_error'] : "";
if ($pesan_error) unset($_SESSION['pesan_error']);

// 1. KETIKA TOMBOL GENERATE QRIS DIKLIK DARI FORM
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pinjaman'])) {
    $id_pinjaman = $_POST['id_pinjaman'];
    $nominal = $_POST['auto_jumlah_bayar'];

    // Simpan data tagihan sementara ke session penampung QRIS
    $_SESSION['qris_pending'] = [
        'id_pinjaman'  => $id_pinjaman,
        'jumlah_setor' => $nominal,
        'nama_nasabah' => $user['nama'] ?? $user['username']
    ];
    $_SESSION['qris_dibayar'] = 0; // Status awal belum dibayar

    header("Location: dashboard_isi_saldo.php?scan_qris=true");
    exit;
}

// 2. ENDPOINT CHECKER: Pengecekan otomatis status QRIS oleh JavaScript (Polling)
if (isset($_GET['check_qris_status'])) {
    // Jika session qris_dibayar berubah menjadi 1 (karena terscan/berhasil), kembalikan respons 'paid'
    $status = (isset($_SESSION['qris_dibayar']) && $_SESSION['qris_dibayar'] == 1) ? 'paid' : 'pending';
    echo json_encode(['status' => $status]);
    exit;
}

// 3. TRIGGER SIMULASI: Mengubah status QRIS menjadi berhasil (Kejadian saat di-scan)
if (isset($_GET['trigger_scan'])) {
    $_SESSION['qris_dibayar'] = 1;
    echo json_encode(['success' => true]);
    exit;
}

// 4. PROSES KE DATABASE: Eksekusi pembayaran jika auto-detect sukses tertangkap JavaScript
if (isset($_GET['qris_success']) && isset($_SESSION['qris_pending'])) {
    $qp = $_SESSION['qris_pending'];

    $conn->begin_transaction();
    try {
        // Catat pembayaran angsuran ke database
        $stmt_ins = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor) VALUES (?, ?)");
        $stmt_ins->bind_param("id", $qp['id_pinjaman'], $qp['jumlah_setor']);
        $stmt_ins->execute();

        // Catat ke log aktivitas operasional
        $aktivitas = "Nasabah " . $qp['nama_nasabah'] . " membayar cicilan ID Kredit #PNJ-" . $qp['id_pinjaman'] . " via Scan QRIS sebesar Rp " . number_format($qp['jumlah_setor'], 0, ',', '.');
        $role_log = "nasabah";
        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
        $stmt_log->bind_param("sss", $qp['nama_nasabah'], $role_log, $aktivitas);
        $stmt_log->execute();

        $conn->commit();
        unset($_SESSION['qris_pending']);
        unset($_SESSION['qris_dibayar']);

        $_SESSION['pesan_sukses'] = "Pembayaran cicilan via QRIS berhasil dipindai & dikonfirmasi otomatis. Saldo pinjaman terpotong!";
        header("Location: dashboard_nasabah.php");
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['pesan_error'] = "Terjadi kesalahan sistem saat memotong pinjaman.";
        header("Location: dashboard_nasabah.php");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terminal Scan QRIS - Koperasi Modern</title>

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
        }

        body { background-color: var(--bg-main); color: var(--text-white); font-family: 'Inter', sans-serif; }
        h1, h2, h3, h4, h5, h6, .card-title, .modal-title, .fw-bold, strong { font-family: 'Plus Jakarta Sans', sans-serif !important; }

        .card-custom { background-color: var(--card-bg); border: 1px solid var(--border-glow); border-radius: 12px; padding: 30px; margin-top: 50px; }
        .form-control, .form-select { background-color: #0b112c; border: 1px solid var(--border-glow); color: #fff; }
        .form-control:focus, .form-select:focus { background-color: #0b112c; color: #fff; border-color: var(--accent-mint); box-shadow: none; }
        .btn-mint { background-color: var(--accent-mint); color: #0b112c; font-weight: 700; border: none; }
        .btn-mint:hover { background-color: #059669; color: #fff; }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            
            <div class="d-flex justify-content-between align-items-center mt-5">
                <a href="dashboard_nasabah.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                <h4 class="fw-bold text-success m-0"><i class="bi bi-qr-code-scan me-2"></i> Terminal Scan QRIS</h4>
            </div>

            <div class="card-custom shadow-lg">
                <h5 class="fw-bold text-white mb-3">Form Generate QRIS Angsuran</h5>
                <p class="text-muted small mb-4">Pilih ID pinjaman Anda. Sistem akan mengkalkulasi rincian pokok dan bunga secara otomatis untuk dijadikan tagihan QRIS.</p>
                
                <form action="dashboard_isi_saldo.php" method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small text-uppercase fw-bold">Pilih ID Pinjaman / Kredit Aktif</label>
                        <select name="id_pinjaman" id="select_pinjaman" class="form-select" onchange="tampilkanOtomatisTagihan()" required>
                            <option value="" selected disabled>-- Pilih Pinjaman --</option>
                            <?php foreach($js_pinjaman_data as $pinj): ?>
                                <option value="<?= $pinj['id']; ?>" data-pokok="<?= $pinj['jumlah_pinjaman'] / $pinj['tenor']; ?>" data-bunga="<?= $pinj['jumlah_pinjaman'] * 0.02; ?>">
                                    ID #PNJ-<?= $pinj['id']; ?> - Plafon: Rp <?= number_format($pinj['jumlah_pinjaman'], 0, ',', '.'); ?> (Tenor: <?= $pinj['tenor']; ?> bulan)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="alert alert-info border border-primary mb-4 py-3" id="info_kalkulasi" style="display: none;">
                        <h6 class="fw-bold text-primary"><i class="bi bi-info-circle-fill me-1"></i> Rincian Angsuran Per Bulan</h6>
                        <hr class="my-2 border-primary">
                        <div class="d-flex justify-content-between mb-1">
                            <span>Pokok Pinjaman:</span>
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

                    <button type="submit" class="btn btn-mint w-100 py-3 mt-3" id="btn_bayar" style="display: none;">
                        <i class="bi bi-qr-code me-2"></i> Generate QRIS & Tampilkan Scanner
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="qrisModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background-color: #131b43; border: 1px solid #314088; color: #fff;">
            <div class="modal-header border-secondary justify-content-center position-relative">
                <h5 class="modal-title text-success fw-bold"><i class="bi bi-qr-code-scan me-2"></i> Selesaikan Pembayaran QRIS</h5>
                <a href="dashboard_isi_saldo.php" class="btn btn-sm btn-outline-danger position-absolute end-0 me-3"><i class="bi bi-x-lg"></i></a>
            </div>
            <div class="modal-body text-center py-4">
                <p class="text-muted small">Silakan scan QR Code di bawah ini menggunakan M-Banking atau E-Wallet Anda.</p>
                
                <div class="bg-white p-3 rounded d-inline-block my-3">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=Bayar_Cicilan_Otomatis_Rp_<?= $_SESSION['qris_pending']['jumlah_setor'] ?? 0; ?>" alt="QRIS Koperasi" class="img-fluid">
                </div>
                
                <div class="fs-4 fw-bold text-warning mt-2">
                    Nominal Tagihan: Rp <?= number_format($_SESSION['qris_pending']['jumlah_setor'] ?? 0, 0, ',', '.'); ?>
                </div>
                <div class="text-info fst-italic mt-1 small">Penerima: Koperasi Modern Indonesia</div>

                <div class="mt-4 alert alert-warning py-2 px-3 d-inline-block small fw-bold" id="qris_status_box">
                    <span class="spinner-border spinner-border-sm text-warning me-2" role="status"></span> 
                    Menunggu scan QRIS... (Terdeteksi otomatis oleh sistem)
                </div>

                <div class="mt-3">
                    <button type="button" class="btn btn-sm btn-outline-info" onclick="simulasikanScanBerhasil()">
                        <i class="bi bi-phone-vibrate me-1"></i> [Simulasikan Scan Berhasil]
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function tampilkanOtomatisTagihan() {
        const selectElement = document.getElementById('select_pinjaman');
        const selectedOption = selectElement.options[selectElement.selectedIndex];
        const infoBox = document.getElementById('info_kalkulasi');
        const btnBayar = document.getElementById('btn_bayar');

        if (!selectedOption.value) {
            infoBox.style.display = 'none';
            btnBayar.style.display = 'none';
            return;
        }

        const pokok = parseFloat(selectedOption.getAttribute('data-pokok'));
        const bunga = parseFloat(selectedOption.getAttribute('data-bunga'));
        const total = pokok + bunga;

        const formatRupiah = (angka) => {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(angka);
        };

        document.getElementById('lbl_pokok').innerText = formatRupiah(pokok);
        document.getElementById('lbl_bunga').innerText = formatRupiah(bunga);
        document.getElementById('lbl_total_bulanan_view').innerText = formatRupiah(total);
        document.getElementById('auto_jumlah_bayar').value = total;
        
        infoBox.style.display = 'block';
        btnBayar.style.display = 'block';
    }

    let pollingStatus;

    // OTOMATIS BUKA MODAL DAN JALANKAN BACKGROUND CHECKER KETIKA DI-REDIRECT
    <?php if(isset($_GET['scan_qris']) && $_GET['scan_qris'] === 'true'): ?>
        document.addEventListener("DOMContentLoaded", function() {
            var myModal = new bootstrap.Modal(document.getElementById('qrisModal'));
            myModal.show();

            // Pengecekan otomatis ke server (Polling) setiap 2 detik di balik layar
            pollingStatus = setInterval(function() {
                fetch('dashboard_isi_saldo.php?check_qris_status=true')
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'paid') {
                            clearInterval(pollingStatus); // Hentikan polling

                            const statusBox = document.getElementById('qris_status_box');
                            statusBox.className = "mt-4 alert alert-success py-2 px-3 d-inline-block small fw-bold";
                            statusBox.innerHTML = `<span class="spinner-border spinner-border-sm text-white me-2" role="status"></span> Berhasil Discan! Memotong Pinjaman...`;

                            // Direct otomatis setelah 1.5 detik agar notifikasi terbaca
                            setTimeout(function() {
                                window.location.href = 'dashboard_isi_saldo.php?qris_success=true';
                            }, 1500);
                        }
                    })
                    .catch(err => console.error(err));
            }, 2000);
        });
    <?php endif; ?>

    // Fungsi simulasi seolah-olah QRIS berhasil di-scan lewat HP Nasabah
    function simulasikanScanBerhasil() {
        fetch('dashboard_isi_saldo.php?trigger_scan=true')
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    console.log("Simulasi QRIS Berhasil Diterima Server.");
                }
            });
    }
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>