<?php
include 'koneksi.php';

// Pastikan sesi aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';

if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    if (!empty($username) && !empty($password)) {
        // Ambil data user berdasarkan username atau email
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            
            // Bersihkan dan standarisasi role dari database menjadi huruf kecil semua
            $role_db = strtolower(trim($user['role']));
            
            // Verifikasi password (menggunakan password_verify jika di-hash, atau perbandingan string biasa)
            if (password_verify($password, $user['password']) || $password === $user['password']) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $role_db;
                $_SESSION['username'] = $user['username'];

                // Arahkan otomatis berdasarkan role/jabatan masing-masing
                if ($role_db === 'manager') {
                    header("Location: dashboard.php");
                    exit;
                } elseif ($role_db === 'staff') {
                    header("Location: dashboard_staff.php");
                    exit;
                } elseif ($role_db === 'nasabah') {
                    header("Location: dashboard_nasabah.php");
                    exit;
                } else {
                    $error = "Akses ditolak. Role akun tidak dikenali sistem (Role terdeteksi: '$role_db').";
                }
            } else {
                $error = 'Kombinasi username dan password salah.';
            }
        } else {
            $error = 'Akun pengguna tidak ditemukan.';
        }
    } else {
        $error = 'Harap isi semua kolom terlebih dahulu.';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Akses Sistem - Koperasi</title>
    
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
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
        }

        h1, h2, h3, h4, h5, h6, .btn, .form-label, .card-title {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
        }

        .login-card {
            background-color: var(--card-deep-indigo);
            border: 1px solid var(--border-indigo);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.5);
            padding: 40px;
            width: 100%;
            max-width: 460px;
        }

        .login-header .icon-box {
            width: 70px;
            height: 70px;
            background-color: #0e1131;
            border: 2px solid var(--text-sea-mint);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: var(--text-sea-mint);
            margin: 0 auto 20px;
        }

        .login-header h3 {
            color: var(--text-sea-mint);
            font-weight: 800;
        }

        .form-control {
            background-color: #0e1131;
            color: white;
            border-color: var(--border-indigo);
            border-radius: 10px;
            padding: 14px;
            font-size: 0.95rem;
        }

        .form-control:focus {
            background-color: #0e1131;
            color: white;
            box-shadow: 0 0 0 0.25rem rgba(69, 243, 195, 0.25);
            border-color: var(--text-sea-mint);
        }

        .input-group-text {
            background-color: #0e1131;
            border-color: var(--border-indigo);
            color: var(--text-soft);
            border-radius: 10px 0 0 10px;
        }

        .form-control:focus ~ .input-group-text {
            border-color: var(--text-sea-mint);
        }

        .btn-sea-mint {
            background-color: var(--text-sea-mint);
            color: var(--bg-deep-indigo);
            font-weight: 700;
            border-radius: 10px;
            border: none;
            padding: 15px;
            width: 100%;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(69, 243, 195, 0.2);
        }

        .btn-sea-mint:hover {
            background-color: #34d399;
            transform: translateY(-2px);
        }

        .text-sea-mint {
            color: var(--text-sea-mint) !important;
        }
        
        .copyright-text {
            color: #64748b; 
            font-size: 0.825rem;
            text-align: center;
            margin-top: 25px;
            font-family: 'Inter', sans-serif;
        }
    </style>
</head>
<body>

    <div class="login-card">
        <div class="login-header text-center mb-4">
            <div class="icon-box">
                <i class="bi bi-person-lock"></i>
            </div>
            <h3>Login Sistem Koperasi</h3>
            <p class="text-secondary small">Silakan masuk menggunakan kredensial akun yang valid.</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3 border-0 bg-danger bg-opacity-25 text-light" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label text-light small text-uppercase fw-bold">Username / Email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person-fill"></i></span>
                    <input type="text" class="form-control shadow-none" name="username" placeholder="Masukkan username atau email" required autocomplete="off">
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label text-light small text-uppercase fw-bold">Kata Sandi</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
                    <input type="password" class="form-control shadow-none" name="password" placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" name="login" class="btn-sea-mint mb-2">MASUK SISTEM</button>
            
            <div class="copyright-text">
                &copy; <?= date('Y'); ?> Koperasi. All Rights Reserved.
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>