
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =====================================================
   CSRF TOKEN
===================================================== */

/**
 * Membuat CSRF Token jika belum tersedia.
 */
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Membuat input hidden untuk form.
 */
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') .
        '">';
}

/**
 * Memeriksa CSRF Token pada setiap request POST.
 */
function csrf_verifikasi()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $tokenForm = $_POST['csrf_token'] ?? '';
    $tokenSesi = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($tokenForm) ||
        !is_string($tokenSesi) ||
        $tokenForm === '' ||
        $tokenSesi === '' ||
        !hash_equals($tokenSesi, $tokenForm)
    ) {
        http_response_code(403);
        exit('Permintaan ditolak. Token keamanan tidak valid. Silakan muat ulang halaman.');
    }
}

/* =====================================================
   AUTENTIKASI
===================================================== */

/**
 * Memeriksa apakah pengguna sudah login.
 */
function wajib_login()
{
    if (!isset($_SESSION['id_user'])) {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }
}

/**
 * Memeriksa role pengguna.
 */
function wajib_role($role)
{
    wajib_login();

    if (!isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }
}

/* =====================================================
   PEMBATASAN AKSES ROLE
===================================================== */

/**
 * Khusus Admin.
 */
function wajib_admin()
{
    wajib_role('admin');
}

/**
 * Admin dan Petugas.
 */
function wajib_admin_petugas()
{
    wajib_login();

    if (!in_array($_SESSION['role'] ?? '', ['admin', 'petugas'], true)) {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }
}

/**
 * Khusus Petugas.
 */
function wajib_petugas()
{
    wajib_role('petugas');
}

/**
 * Khusus Peminjam.
 */
function wajib_peminjam()
{
    wajib_role('peminjam');
}

/* =====================================================
   PENGALIHAN DASHBOARD
===================================================== */

/**
 * Mengarahkan pengguna ke dashboard sesuai role.
 */
function arahkan_dashboard()
{
    if (!isset($_SESSION['role'])) {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }

    switch ($_SESSION['role']) {

        case 'admin':
            header("Location: " . BASE_URL . "admin/dashboard.php");
            break;

        case 'petugas':
            header("Location: " . BASE_URL . "petugas/dashboard.php");
            break;

        case 'peminjam':
            header("Location: " . BASE_URL . "peminjam/dashboard.php");
            break;

        default:
            session_destroy();
            header("Location: " . BASE_URL . "index.php");
            break;
    }

    exit;
}
