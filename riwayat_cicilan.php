<?php
include 'koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role']) !== 'nasabah') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pembayaran - Koperasi Modern</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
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
        .card-custom { background-color: var(--card-bg); border: 1px solid var(--border-glow); border-radius: 12px; padding: 30px; margin-top: 30px;}
        .btn-secondary-custom { background-color: var(--border-glow); color: #fff; text-decoration: none; padding: 8px 16px; border-radius: 6px; display: inline-block; }
        .btn-secondary-custom:hover { background-color: #3f53b1; color: #fff; }
    </style>
</head>
<body class="py-5">
    <div class="container" style="max-width: 700px;">
        <a href="dashboard_nasabah.php" class="btn-secondary-custom mb-3"><i class="bi bi-arrow-left me-2"></i> Kembali ke Dashboard</a>
        
        <div class="card-custom">
            <h4 class="fw-bold mb-4 text-white"><i class="bi bi-clock-history me-2"></i> Riwayat Pembayaran Cicilan Mandiri</h4>
            <div class="table-responsive">
                <table class="table table-dark table-striped table-bordered align-middle text-center m-0">
                    <thead>
                        <tr class="table-active text-success">
                            <th>ID Kredit</th>
                            <th>Nominal</th>
                            <th>Tanggal Bayar</th>
                            <th>Status Verifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $stmt_riwayat = $conn->prepare("SELECT * FROM pembayaran_cicilan WHERE id_nasabah = ? ORDER BY tanggal_bayar DESC");
                        $stmt_riwayat->bind_param("i", $user_id);
                        $stmt_riwayat->execute();
                        $res_riwayat = $stmt_riwayat->get_result();
                        
                        if($res_riwayat->num_rows > 0):
                            while($rw = $res_riwayat->fetch_assoc()):
                        ?>
                        <tr>
                            <td>#PNJ-<?= $rw['id_pinjaman']; ?></td>
                            <td>Rp <?= number_format($rw['jumlah_bayar'], 0, ',', '.'); ?></td>
                            <td><?= date('d M Y H:i', strtotime($rw['tanggal_bayar'])); ?></td>
                            <td>
                                <?php if($rw['status_verifikasi'] == 'Dikonfirmasi'): ?>
                                    <span class="badge bg-success text-dark px-2 py-1 fw-bold">Terverifikasi</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark px-2 py-1 fw-bold">Menunggu ACC</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <tr>
                            <td colspan="4" class="text-muted fst-italic py-3">Belum ada riwayat cicilan mandiri.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>