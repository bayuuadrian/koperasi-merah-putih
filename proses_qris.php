<?php
include 'koneksi.php';
session_start();

if (!isset($_SESSION['qris_bayar'])) {
    header("Location: bayar_cicilan.php");
    exit;
}

$data_bayar = $_SESSION['qris_bayar'];
$id_pinjaman = $data_bayar['id_pinjaman'];
$total_tagihan = $data_bayar['total_tagihan'];
$nama_nasabah = $data_bayar['nama_nasabah'];

// Simulasi Simpan Transaksi Saat Tombol Konfirmasi Selesai Ditekan
if(isset($_POST['konfirmasi_bayar'])) {
    $conn->begin_transaction();
    try {
        // 1. Masukkan ke tabel angsuran
        $stmt_ins_ang = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor) VALUES (?, ?)");
        $stmt_ins_ang->bind_param("id", $id_pinjaman, $total_tagihan);
        $stmt_ins_ang->execute();

        // 2. Catat log aktivitas
        $aktivitas = "Nasabah $nama_nasabah membayar cicilan untuk ID Kredit #PNJ-$id_pinjaman via QRIS sebesar Rp " . number_format($total_tagihan, 0, ',', '.');
        $role_log = "nasabah";
        $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
        $stmt_log->bind_param("sss", $nama_nasabah, $role_log, $aktivitas);
        $stmt_log->execute();

        $conn->commit();
        unset($_SESSION['qris_bayar']); // Hapus sesi
        echo "<script>alert('Pembayaran cicilan via QRIS berhasil diverifikasi sistem!'); window.location.href='dashboard_nasabah.php';</script>";
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        $error_msg = "Gagal memverifikasi pembayaran.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selesai Pembayaran QRIS - Koperasi Modern</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background-color: #0b112c; color: #fff; font-family: 'Inter', sans-serif; }
        .card-custom { background-color: #131b43; border: 1px solid #314088; border-radius: 12px; padding: 30px; margin-top: 50px; }
    </style>
</head>
<body class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card-custom text-center">
                    <h4 class="fw-bold mb-3"><i class="bi bi-qr-code me-2"></i> Scan QRIS Pembayaran Cicilan</h4>
                    <p class="text-muted">Silakan scan kode QRIS di bawah ini menggunakan Mobile Banking / Dompet Digital (OVO, Gopay, Dana, dll) yang ada di Indonesia.</p>
                    
                    <?php if(isset($error_msg)): ?>
                        <div class="alert alert-danger"><?= $error_msg; ?></div>
                    <?php endif; ?>

                    <div class="my-4 p-3 bg-white rounded d-inline-block">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=Pembayaran_Cicilan_Koperasi_sebesar_<?= $total_tagihan; ?>" alt="QRIS Koperasi" class="img-fluid">
                    </div>

                    <div class="fs-5 fw-bold mb-3 text-warning">
                        Total Tagihan: Rp <?= number_format($total_tagihan, 0, ',', '.'); ?>
                    </div>

                    <form action="" method="POST">
                        <button type="submit" name="konfirmasi_bayar" class="btn btn-success w-100 py-2 fw-bold text-dark"><i class="bi bi-check-circle me-1"></i> Saya Sudah Scan & Bayar (Simulasi Selesai)</button>
                    </form>
                    <a href="bayar_cicilan.php" class="btn btn-outline-secondary w-100 py-2 mt-2">Batalkan / Ganti Metode</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>