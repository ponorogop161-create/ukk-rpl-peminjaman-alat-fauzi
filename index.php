
<?php
require_once __DIR__ . '/config/config.php';

// Jika sudah login, arahkan ke dashboard sesuai role
if (isset($_SESSION['id_user'])) {
    arahkan_dashboard();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $query = mysqli_prepare(
            $conn,
            "SELECT id_user, nama_lengkap, username, password, role, status
             FROM users
             WHERE username = ?
             LIMIT 1"
        );

        if (!$query) {
            $error = 'Terjadi kesalahan pada sistem login.';
        } else {
            mysqli_stmt_bind_param($query, "s", $username);
            mysqli_stmt_execute($query);

            $result = mysqli_stmt_get_result($query);
            $user = mysqli_fetch_assoc($result);

            if (
                $user &&
                $user['status'] === 'aktif' &&
                (
                    password_verify($password, $user['password']) ||
                    hash_equals(
                        strtolower($user['password']),
                        hash('sha256', $password)
                    )
                )
            ) {
                session_regenerate_id(true);

                $_SESSION['id_user'] = $user['id_user'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                mysqli_stmt_close($query);

                arahkan_dashboard();
                exit;
            } else {
                $error = 'Username atau password salah, atau akun tidak aktif.';
            }

            mysqli_stmt_close($query);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Login | SIPINJAM</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
      rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f4f7fc;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 30px;
}

/* =====================================
   LOGIN CONTAINER
===================================== */

.login-container {
    width: 100%;
    max-width: 1050px;
    min-height: 590px;
    background: #fff;
    display: grid;
    grid-template-columns: 1fr 1fr;
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 15px 50px rgba(25, 55, 100, .10);
}

/* =====================================
   LEFT PANEL
===================================== */

.left-panel {
    background: linear-gradient(145deg, #0d47a1, #1769d2);
    padding: 55px 48px;
    color: #fff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
    overflow: hidden;
}

.left-panel::before {
    content: "";
    position: absolute;
    width: 330px;
    height: 330px;
    border-radius: 50%;
    background: rgba(255,255,255,.055);
    top: -130px;
    right: -120px;
}

.left-panel::after {
    content: "";
    position: absolute;
    width: 260px;
    height: 260px;
    border-radius: 50%;
    background: rgba(255,255,255,.045);
    bottom: -120px;
    left: -100px;
}

.brand {
    position: relative;
    z-index: 1;
}

.brand-logo {
    width: 58px;
    height: 58px;
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    margin-bottom: 18px;
}

.brand-name {
    font-size: 31px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 7px;
}

.brand-subtitle {
    font-size: 13px;
    color: rgba(255,255,255,.78);
    line-height: 1.7;
}

.left-content {
    position: relative;
    z-index: 1;
    margin-top: 45px;
    margin-bottom: 45px;
}

.left-content h2 {
    font-size: 29px;
    font-weight: 750;
    line-height: 1.4;
    margin-bottom: 18px;
}

.left-content p {
    font-size: 14px;
    line-height: 1.9;
    color: rgba(255,255,255,.82);
    margin-bottom: 25px;
}

.feature-list {
    display: flex;
    flex-direction: column;
    gap: 17px;
}

.feature-item {
    display: flex;
    align-items: center;
    gap: 13px;
    font-size: 13px;
    color: rgba(255,255,255,.95);
}

.feature-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: rgba(255,255,255,.15);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.left-footer {
    position: relative;
    z-index: 1;
    font-size: 11px;
    color: rgba(255,255,255,.65);
}

/* =====================================
   RIGHT PANEL
===================================== */

.right-panel {
    padding: 55px 55px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.login-heading {
    margin-bottom: 35px;
}

.login-heading h3 {
    font-size: 27px;
    font-weight: 800;
    color: #172b4d;
    margin-bottom: 9px;
}

.login-heading p {
    color: #8995a8;
    font-size: 13px;
    margin: 0;
    line-height: 1.7;
}

/* =====================================
   FORM
===================================== */

.form-label {
    color: #34445e;
    font-size: 13px;
    font-weight: 650;
    margin-bottom: 9px;
}

.input-group-text {
    background: #f7f9fc;
    border-color: #e3e9f2;
    color: #8190a6;
    padding: 0 15px;
    border-radius: 10px 0 0 10px;
}

.form-control {
    min-height: 48px;
    border-color: #e3e9f2;
    font-size: 13px;
    border-radius: 0 10px 10px 0;
}

.form-control:focus {
    border-color: #2463d3;
    box-shadow: 0 0 0 3px rgba(36,99,211,.09);
}

.input-group .btn {
    border-color: #e3e9f2;
    color: #8190a6;
    border-radius: 0 10px 10px 0;
}

.input-group .password-field {
    border-radius: 0;
}

.btn-login {
    min-height: 49px;
    border-radius: 10px;
    background: #1769d2;
    border: none;
    font-size: 14px;
    font-weight: 700;
    transition: .2s;
}

.btn-login:hover {
    background: #0d47a1;
    transform: translateY(-1px);
}

.login-note {
    background: #f1f6ff;
    border: 1px solid #e0ebff;
    border-radius: 10px;
    padding: 13px;
    font-size: 11px;
    line-height: 1.7;
    color: #61728e;
}

.login-bottom {
    margin-top: 35px;
    text-align: center;
    color: #a0aabb;
    font-size: 11px;
}

/* =====================================
   RESPONSIVE
===================================== */

@media (max-width: 850px) {
    body {
        padding: 20px;
    }

    .login-container {
        max-width: 520px;
        grid-template-columns: 1fr;
    }

    .left-panel {
        padding: 35px;
    }

    .left-content {
        margin-top: 30px;
        margin-bottom: 25px;
    }

    .left-content h2 {
        font-size: 24px;
    }

    .right-panel {
        padding: 40px 35px;
    }
}

@media (max-width: 480px) {
    body {
        padding: 12px;
    }

    .login-container {
        border-radius: 16px;
    }

    .left-panel {
        padding: 28px 24px;
    }

    .brand-name {
        font-size: 26px;
    }

    .left-content h2 {
        font-size: 21px;
    }

    .right-panel {
        padding: 35px 24px;
    }

    .login-heading h3 {
        font-size: 24px;
    }
}
</style>
</head>

<body>

<div class="login-container">

    <!-- =================================
         BAGIAN KIRI
    ================================== -->

    <div class="left-panel">

        <div class="brand">

            <div class="brand-logo">
                <i class="bi bi-box-seam"></i>
            </div>

            <div class="brand-name">
                SIPINJAM
            </div>

            <div class="brand-subtitle">
                Sistem Informasi Peminjaman<br>
                Alat dan Barang
            </div>

        </div>

        <div class="left-content">

            <h2>
                Kelola Peminjaman Barang dengan Lebih Mudah
            </h2>

            <p>
                Sistem informasi untuk membantu pengelolaan data barang,
                peminjaman, pengembalian, serta pemantauan inventaris
                secara terstruktur dan efisien.
            </p>

            <div class="feature-list">

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <span>Manajemen data inventaris barang</span>
                </div>

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-clipboard-check"></i>
                    </div>
                    <span>Pengelolaan peminjaman dan pengembalian</span>
                </div>

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                    </div>
                    <span>Laporan dan riwayat transaksi</span>
                </div>

            </div>

        </div>

        <div class="left-footer">
            Sistem Informasi Peminjaman Alat dan Barang
        </div>

    </div>

    <!-- =================================
         BAGIAN KANAN
    ================================== -->

    <div class="right-panel">

        <div class="login-heading">

            <h3>Selamat Datang</h3>

            <p>
                Silakan masuk menggunakan akun Anda
                untuk melanjutkan ke sistem SIPINJAM.
            </p>

        </div>

        <?php if ($error !== ''): ?>

            <div class="alert alert-danger py-3 small">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <!-- USERNAME -->
            <div class="mb-4">

                <label class="form-label">
                    Username
                </label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="bi bi-person"></i>
                    </span>

                    <input
                        type="text"
                        name="username"
                        class="form-control"
                        placeholder="Masukkan username"
                        autocomplete="username"
                        required
                    >

                </div>

            </div>

            <!-- PASSWORD -->
            <div class="mb-4">

                <label class="form-label">
                    Password
                </label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="bi bi-lock"></i>
                    </span>

                    <input
                        type="password"
                        name="password"
                        id="password"
                        class="form-control password-field"
                        placeholder="Masukkan password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        class="btn btn-outline-secondary"
                        type="button"
                        id="togglePassword"
                    >
                        <i class="bi bi-eye" id="eyeIcon"></i>
                    </button>

                </div>

            </div>

            <!-- LOGIN BUTTON -->
            <button
                type="submit"
                class="btn btn-primary btn-login w-100"
            >
                <i class="bi bi-box-arrow-in-right me-2"></i>
                Masuk ke Sistem
            </button>

        </form>

        <div class="login-note mt-4">

            <i class="bi bi-shield-lock me-1"></i>

            Pastikan Anda menggunakan akun yang telah terdaftar
            dan menjaga kerahasiaan password.

        </div>

        <div class="login-bottom">

            &copy; <?= date('Y') ?> SIPINJAM

            <br>

            Sistem Informasi Peminjaman Alat dan Barang

        </div>

    </div>

</div>

<script>
document.getElementById('togglePassword').addEventListener('click', function () {

    const password = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');

    if (password.type === 'password') {

        password.type = 'text';

        icon.classList.replace('bi-eye', 'bi-eye-slash');

    } else {

        password.type = 'password';

        icon.classList.replace('bi-eye-slash', 'bi-eye');

    }

});
</script>

</body>
</html>
