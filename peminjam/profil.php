
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];

$error = '';
$success = '';

// ==========================================
// AMBIL DATA PENGGUNA
// ==========================================
function ambilProfil($conn, $idUser)
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_user, nama_lengkap, username, password, role, status
         FROM users
         WHERE id_user = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);

    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    mysqli_stmt_close($stmt);

    return $data;
}

$user = ambilProfil($conn, $idUser);

if (!$user) {
    session_destroy();
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// ==========================================
// VERIFIKASI PASSWORD LAMA
// Mendukung password_hash dan SHA-256 lama
// ==========================================
function verifikasiPasswordProfil($password, $hash)
{
    $info = password_get_info($hash);

    if (($info['algoName'] ?? 'unknown') !== 'unknown') {
        return password_verify($password, $hash);
    }

    return hash_equals($hash, hash('sha256', $password));
}

// ==========================================
// PROSES FORM
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (function_exists('csrf_verifikasi')) {
        csrf_verifikasi();
    }

    $aksi = $_POST['aksi'] ?? '';

    // ======================================
    // UPDATE PROFIL
    // ======================================
    if ($aksi === 'update_profil') {

        $nama = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');

        if ($nama === '' || $username === '') {
            $error = 'Nama lengkap dan username wajib diisi.';
        } elseif (mb_strlen($nama) > 100) {
            $error = 'Nama lengkap maksimal 100 karakter.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
            $error = 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
        } else {

            // Periksa username duplikat
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_user FROM users
                 WHERE username = ? AND id_user != ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "si", $username, $idUser);
            mysqli_stmt_execute($stmt);

            $duplikat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            mysqli_stmt_close($stmt);

            if ($duplikat) {
                $error = 'Username sudah digunakan oleh akun lain.';
            } else {

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE users
                     SET nama_lengkap = ?, username = ?
                     WHERE id_user = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "ssi",
                    $nama,
                    $username,
                    $idUser
                );

                if (mysqli_stmt_execute($stmt)) {
                    $_SESSION['nama_lengkap'] = $nama;
                    $_SESSION['username'] = $username;

                    $success = 'Profil berhasil diperbarui.';
                } else {
                    $error = 'Gagal memperbarui profil.';
                }

                mysqli_stmt_close($stmt);
            }
        }
    }

    // ======================================
    // GANTI PASSWORD
    // ======================================
    elseif ($aksi === 'ganti_password') {

        $passwordLama = $_POST['password_lama'] ?? '';
        $passwordBaru = $_POST['password_baru'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        if ($passwordLama === '' || $passwordBaru === '' || $konfirmasi === '') {
            $error = 'Semua kolom password wajib diisi.';
        } elseif (!verifikasiPasswordProfil($passwordLama, $user['password'])) {
            $error = 'Password lama yang kamu masukkan salah.';
        } elseif (strlen($passwordBaru) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($passwordBaru !== $konfirmasi) {
            $error = 'Konfirmasi password baru tidak cocok.';
        } elseif ($passwordLama === $passwordBaru) {
            $error = 'Password baru harus berbeda dari password lama.';
        } else {

            $hashPassword = password_hash($passwordBaru, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users SET password = ? WHERE id_user = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "si",
                $hashPassword,
                $idUser
            );

            if (mysqli_stmt_execute($stmt)) {
                $success = 'Password berhasil diganti.';
            } else {
                $error = 'Gagal mengganti password.';
            }

            mysqli_stmt_close($stmt);
        }
    }

    else {
        $error = 'Permintaan tidak valid.';
    }

    // Ambil ulang data setelah proses
    $user = ambilProfil($conn, $idUser);
}

$namaUser = $user['nama_lengkap'] ?? 'Peminjam';

$inisial = strtoupper(
    mb_substr($namaUser, 0, 1)
);

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil Saya | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --sidebar-width: 250px;
            --bg: #f5f7fb;
            --muted: #64748b;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--bg);
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #1e293b;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 32px;
            min-height: 100vh;
        }

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h3 {
            font-size: 25px;
            font-weight: 750;
            margin: 0 0 6px;
        }

        .page-header p {
            font-size: 14px;
            color: var(--muted);
            margin: 0;
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 10px;
            background: white;
            border: 1px solid #e2e8f0;
            color: #334155;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
        }

        .btn-back:hover {
            color: var(--primary);
            background: #f8fafc;
        }

        .profile-card,
        .form-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 3px 15px rgba(15, 23, 42, .025);
        }

        .profile-banner {
            background: linear-gradient(120deg, #1d4ed8, #3b82f6);
            border-radius: 15px;
            padding: 27px 20px;
            text-align: center;
            color: white;
            margin-bottom: 22px;
        }

        .avatar {
            width: 85px;
            height: 85px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            margin: 0 auto 13px;
            background: rgba(255,255,255,.2);
            border: 3px solid rgba(255,255,255,.7);
            font-size: 34px;
            font-weight: 800;
        }

        .profile-banner h4 {
            font-size: 19px;
            font-weight: 750;
            margin-bottom: 5px;
        }

        .profile-banner p {
            font-size: 13px;
            margin: 0;
            opacity: .9;
        }

        .account-badge {
            display: inline-block;
            margin-top: 12px;
            background: rgba(255,255,255,.18);
            padding: 6px 13px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 700;
        }

        .section-title {
            font-size: 16px;
            font-weight: 750;
            margin-bottom: 5px;
        }

        .section-subtitle {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 22px;
        }

        .profile-info {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 0;
            border-bottom: 1px solid #f0f2f6;
            font-size: 13px;
        }

        .profile-info:last-child {
            border-bottom: none;
        }

        .profile-info span:first-child {
            color: var(--muted);
        }

        .profile-info strong {
            text-align: right;
            overflow-wrap: anywhere;
        }

        .form-label {
            font-size: 13px;
            font-weight: 650;
            margin-bottom: 8px;
        }

        .form-control {
            border: 1px solid #dce3ed;
            border-radius: 10px;
            min-height: 45px;
            padding: 11px 13px;
            font-size: 13px;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37,99,235,.1);
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper .form-control {
            padding-right: 45px;
        }

        .toggle-password {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #64748b;
        }

        .btn-save {
            background: var(--primary);
            border: none;
            color: white;
            border-radius: 10px;
            padding: 12px 18px;
            font-size: 13px;
            font-weight: 700;
        }

        .btn-save:hover {
            background: #1d4ed8;
            color: white;
        }

        .security-note {
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 11px;
            padding: 14px;
            font-size: 12px;
            line-height: 1.7;
            color: #1e40af;
            margin-top: 20px;
        }

        .alert {
            border-radius: 11px;
            font-size: 13px;
        }

        @media(max-width: 900px) {
            .main-content {
                margin-left: 0;
                padding: 22px 16px;
            }
        }

        @media(max-width: 576px) {
            .page-header h3 {
                font-size: 21px;
            }

            .profile-card,
            .form-card {
                padding: 19px;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h3>Profil Saya</h3>
            <p>Kelola informasi akun dan keamanan password kamu.</p>
        </div>

        <a href="dashboard.php" class="btn-back">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i>
            <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- PROFIL PENGGUNA -->
        <div class="col-lg-4">

            <div class="profile-card">

                <div class="profile-banner">

                    <div class="avatar">
                        <?= htmlspecialchars($inisial) ?>
                    </div>

                    <h4><?= htmlspecialchars($user['nama_lengkap']) ?></h4>

                    <p>@<?= htmlspecialchars($user['username']) ?></p>

                    <span class="account-badge">
                        <i class="bi bi-person-check me-1"></i>
                        <?= htmlspecialchars(ucfirst($user['role'])) ?>
                    </span>

                </div>

                <h5 class="section-title">Informasi Akun</h5>
                <p class="section-subtitle">Informasi akun yang terdaftar pada sistem.</p>

                <div class="profile-info">
                    <span>ID Pengguna</span>
                    <strong>#<?= (int) $user['id_user'] ?></strong>
                </div>

                <div class="profile-info">
                    <span>Nama Lengkap</span>
                    <strong><?= htmlspecialchars($user['nama_lengkap']) ?></strong>
                </div>

                <div class="profile-info">
                    <span>Username</span>
                    <strong><?= htmlspecialchars($user['username']) ?></strong>
                </div>

                <div class="profile-info">
                    <span>Role</span>
                    <strong><?= htmlspecialchars(ucfirst($user['role'])) ?></strong>
                </div>

                <div class="profile-info">
                    <span>Status Akun</span>

                    <strong class="<?= $user['status'] === 'aktif' ? 'text-success' : 'text-danger' ?>">
                        <i class="bi bi-circle-fill" style="font-size:8px;"></i>
                        <?= htmlspecialchars(ucfirst($user['status'])) ?>
                    </strong>
                </div>

            </div>

        </div>

        <!-- FORM EDIT PROFIL -->
        <div class="col-lg-8">

            <div class="form-card mb-4">

                <h5 class="section-title">
                    <i class="bi bi-person-gear text-primary me-2"></i>
                    Ubah Informasi Profil
                </h5>

                <p class="section-subtitle">
                    Perbarui nama lengkap dan username akun kamu.
                </p>

                <form method="POST">

                    <?php
                    if (function_exists('csrf_field')) {
                        echo csrf_field();
                    }
                    ?>

                    <input type="hidden" name="aksi" value="update_profil">

                    <div class="mb-3">
                        <label class="form-label">Nama Lengkap</label>

                        <input
                            type="text"
                            name="nama_lengkap"
                            class="form-control"
                            value="<?= htmlspecialchars($user['nama_lengkap']) ?>"
                            maxlength="100"
                            required
                        >
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Username</label>

                        <input
                            type="text"
                            name="username"
                            class="form-control"
                            value="<?= htmlspecialchars($user['username']) ?>"
                            minlength="3"
                            maxlength="30"
                            pattern="[a-zA-Z0-9_.-]+"
                            required
                        >

                        <small class="text-muted">
                            3-30 karakter, gunakan huruf, angka, titik, garis bawah, atau tanda hubung.
                        </small>
                    </div>

                    <button type="submit" class="btn-save">
                        <i class="bi bi-save me-1"></i>
                        Simpan Perubahan
                    </button>

                </form>

            </div>

            <!-- FORM GANTI PASSWORD -->
            <div class="form-card">

                <h5 class="section-title">
                    <i class="bi bi-shield-lock text-primary me-2"></i>
                    Keamanan Password
                </h5>

                <p class="section-subtitle">
                    Ganti password secara berkala untuk menjaga keamanan akun.
                </p>

                <form method="POST" autocomplete="off">

                    <?php
                    if (function_exists('csrf_field')) {
                        echo csrf_field();
                    }
                    ?>

                    <input type="hidden" name="aksi" value="ganti_password">

                    <div class="mb-3">
                        <label class="form-label">Password Lama</label>

                        <div class="password-wrapper">
                            <input
                                type="password"
                                name="password_lama"
                                class="form-control"
                                id="passwordLama"
                                required
                            >

                            <i class="bi bi-eye toggle-password"
                               onclick="togglePassword('passwordLama', this)"></i>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password Baru</label>

                        <div class="password-wrapper">
                            <input
                                type="password"
                                name="password_baru"
                                class="form-control"
                                id="passwordBaru"
                                minlength="8"
                                required
                            >

                            <i class="bi bi-eye toggle-password"
                               onclick="togglePassword('passwordBaru', this)"></i>
                        </div>

                        <small class="text-muted">Minimal 8 karakter.</small>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Konfirmasi Password Baru</label>

                        <div class="password-wrapper">
                            <input
                                type="password"
                                name="konfirmasi_password"
                                class="form-control"
                                id="konfirmasiPassword"
                                minlength="8"
                                required
                            >

                            <i class="bi bi-eye toggle-password"
                               onclick="togglePassword('konfirmasiPassword', this)"></i>
                        </div>
                    </div>

                    <button type="submit" class="btn-save">
                        <i class="bi bi-key me-1"></i>
                        Ganti Password
                    </button>

                </form>

                <div class="security-note">
                    <i class="bi bi-info-circle me-1"></i>
                    Jangan berikan password kepada orang lain. Gunakan password yang kuat dan berbeda dari akun lainnya.
                </div>

            </div>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function togglePassword(id, icon) {
    const input = document.getElementById(id);

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    }
}
</script>

</body>
</html>
