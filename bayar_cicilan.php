<?php
include 'koneksi.php';
session_start();

// Validasi login nasabah
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'nasabah') {
    header("Location: login.php");
    exit;
}

$id_nasabah = $_SESSION['user_id'];
$nama_nasabah = $_SESSION['nama'];

$pesan_sukses = "";
$pesan_error = "";

// Ambil daftar pinjaman yang berstatus 'Disetujui' milik nasabah
$stmt_pinjaman = $conn->prepare("SELECT * FROM pinjaman WHERE id_nasabah = ? AND status = 'Disetujui'");
$stmt_pinjaman->bind_param("i", $id_nasabah);
$stmt_pinjaman->execute();
$list_pinjaman = $stmt_pinjaman->get_result();

// Proses Aksi Bayar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_pinjaman = $_POST['id_pinjaman'];
    $metode_bayar = $_POST['metode_bayar']; // 'saldo' atau 'qris'

    // Ambil detail pinjaman untuk kalkulasi cicilan
    $stmt_p = $conn->prepare("SELECT * FROM pinjaman WHERE id = ?");
    $stmt_p->bind_param("i", $id_pinjaman);
    $stmt_p->execute();
    $p = $stmt_p->get_result()->fetch_assoc();

    if ($p) {
        // Formula cicilan per bulan: (Plafon / Tenor) + (Plafon * 2%)
        $angsuran_pokok = $p['jumlah_pinjaman'] / $p['tenor'];
        $bunga = $p['jumlah_pinjaman'] * 0.02;
        $total_tagihan = $angsuran_pokok + $bunga;

        if ($metode_bayar === 'saldo') {
            // Cek saldo nasabah
            $stmt_s = $conn->prepare("SELECT jumlah_saldo FROM saldo_nasabah WHERE id_nasabah = ?");
            $stmt_s->bind_param("i", $id_nasabah);
            $stmt_s->execute();
            $saldo_data = $stmt_s->get_result()->fetch_assoc();
            $saldo_sekarang = $saldo_data['jumlah_saldo'] ?? 0;

            if ($saldo_sekarang >= $total_tagihan) {
                // Mulai transaksi database
                $conn->begin_transaction();
                try {
                    // 1. Kurangi saldo nasabah
                    $stmt_up_saldo = $conn->prepare("UPDATE saldo_nasabah SET jumlah_saldo = jumlah_saldo - ? WHERE id_nasabah = ?");
                    $stmt_up_saldo->bind_param("di", $total_tagihan, $id_nasabah);
                    $stmt_up_saldo->execute();

                    // 2. Masukkan ke tabel angsuran
                    $stmt_ins_ang = $conn->prepare("INSERT INTO angsuran (id_pinjaman, jumlah_setor) VALUES (?, ?)");
                    $stmt_ins_ang->bind_param("id", $id_pinjaman, $total_tagihan);
                    $stmt_ins_ang->execute();

                    // 3. Catat log aktivitas
                    $aktivitas = "Nasabah $nama_nasabah membayar cicilan untuk ID Kredit #PNJ-$id_pinjaman via Saldo sebesar Rp " . number_format($total_tagihan, 0, ',', '.');
                    $role_log = "nasabah";
                    $stmt_log = $conn->prepare("INSERT INTO log_aktivitas (operator, role_akses, aktivitas_operasional) VALUES (?, ?, ?)");
                    $stmt_log->bind_param("sss", $nama_nasabah, $role_log, $aktivitas);
                    $stmt_log->execute();

                    $conn->commit();
                    $pesan_sukses = "Pembayaran cicilan via Saldo Nasabah berhasil dilakukan.";
                } catch (Exception $e) {
                    $conn->rollback();
                    $pesan_error = "Terjadi kesalahan saat memproses pembayaran.";
                }
            } else {
                $pesan_error = "Jumlah saldo Anda tidak mencukupi untuk melakukan pembayaran cicilan ini.";
            }

        } elseif ($metode_bayar === 'qris') {
            // Integrasi QRIS (Simulasi/Direct Gateway)
            // Di sini Anda dapat mengalihkan halaman (Redirect) ke gateway pembayaran atau menampilkan barcode statis.
            $_SESSION['qris_bayar'] = [
                'id_pinjaman'   => $id_pinjaman,
                'nama_nasabah'  => $nama_nasabah,
                'total_tagihan' => $total_tagihan,
            ];
            header("Location: proses_qris.php");
            exit;
        }
    } else {
        $pesan_error = "Data pinjaman tidak ditemukan.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran Cicilan - Koperasi Modern</title>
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
                <div class="card-custom">
                    <h4 class="fw-bold mb-4"><i class="bi bi-wallet2 me-2"></i> Form Pembayaran Cicilan Kredit</h4>
                    
                    <?php if($pesan_sukses): ?>
                        <div class="alert alert-success"><?= $pesan_sukses; ?></div>
                    <?php endif; ?>
                    <?php if($pesan_error): ?>
                        <div class="alert alert-danger"><?= $pesan_error; ?></div>
                    <?php endif; ?>

                    <form action="" method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Pilih ID Pinjaman / Kredit Anda</label>
                            <select name="id_pinjaman" class="form-select bg-dark text-white border-secondary" required>
                                <option value="" selected disabled>-- Pilih Transaksi Kredit --</option>
                                <?php while($pj = $list_pinjaman->fetch_assoc()): 
                                    $pokok = $pj['jumlah_pinjaman'];
                                    $tenor = $pj['tenor'];
                                    $angsuran_pokok = $pokok / $tenor;
                                    $bunga = $pokok * 0.02;
                                    $total_tagihan = $angsuran_pokok + $bunga;
                                ?>
                                    <option value="<?= $pj['id']; ?>">#PNJ-<?= $pj['id']; ?> - Plafon: Rp <?= number_format($pokok, 0, ',', '.'); ?> (Cicilan/Bln: Rp <?= number_format($total_tagihan, 0, ',', '.'); ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">Pilih Metode Pembayaran</label>
                            <div class="d-flex gap-3 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_bayar" id="metode_saldo" value="saldo" required>
                                    <label class="form-check-label" for="metode_saldo">
                                        <i class="bi bi-credit-card-2-front me-1"></i> Potong Saldo Nasabah
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_bayar" id="metode_qris" value="qris" required>
                                    <label class="form-check-label" for="metode_qris">
                                        <i class="bi bi-qr-code-scan me-1"></i> Scan QRIS (Semua Bank)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success w-100 py-2 fw-bold text-dark"><i class="bi bi-arrow-right-circle me-1"></i> Lanjutkan Pembayaran</button>
                        <a href="dashboard_nasabah.php" class="btn btn-outline-secondary w-100 py-2 mt-2"><i class="bi bi-house-door me-1"></i> Kembali ke Dashboard</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>