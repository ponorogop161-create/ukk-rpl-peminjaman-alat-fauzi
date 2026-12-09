
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];

$error = '';
$success = '';

$batasJenisBarang = 3;

// ==========================================
// PROSES PENGAJUAN PEMINJAMAN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (function_exists('csrf_verifikasi')) {
        csrf_verifikasi();
    }

    $idBarang = (int) ($_POST['id_barang'] ?? 0);
    $jumlah = (int) ($_POST['jumlah'] ?? 0);
    $tglPinjam = trim($_POST['tgl_pinjam'] ?? '');
    $tglKembali = trim($_POST['tgl_kembali_rencana'] ?? '');
    $catatan = trim($_POST['catatan'] ?? '');

    if ($idBarang <= 0 || $jumlah <= 0) {
        $error = 'Silakan pilih barang dan jumlah yang valid.';
    } elseif ($tglPinjam === '' || $tglKembali === '') {
        $error = 'Tanggal peminjaman dan pengembalian wajib diisi.';
    } elseif (strlen($catatan) > 255) {
        $error = 'Catatan maksimal 255 karakter.';
    } else {

        $tanggalPinjamValid = DateTime::createFromFormat('!Y-m-d', $tglPinjam);
        $tanggalKembaliValid = DateTime::createFromFormat('!Y-m-d', $tglKembali);

        if (
            !$tanggalPinjamValid ||
            !$tanggalKembaliValid ||
            $tanggalPinjamValid->format('Y-m-d') !== $tglPinjam ||
            $tanggalKembaliValid->format('Y-m-d') !== $tglKembali
        ) {
            $error = 'Format tanggal tidak valid.';

        } elseif ($tglKembali < $tglPinjam) {
            $error = 'Tanggal pengembalian tidak boleh sebelum tanggal peminjaman.';

        } elseif ($tglPinjam < date('Y-m-d')) {
            $error = 'Tanggal peminjaman tidak boleh di masa lalu.';

        } else {

            try {

                mysqli_begin_transaction($conn);

                // ==========================================
                // KUNCI DATA SISWA
                // MENCEGAH PENGAJUAN BERSAMAAN
                // ==========================================
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_user
                     FROM users
                     WHERE id_user = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmt, "i", $idUser);
                mysqli_stmt_execute($stmt);

                $userTerkunci = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmt)
                );

                mysqli_stmt_close($stmt);

                if (!$userTerkunci) {
                    throw new Exception('Data siswa tidak ditemukan.');
                }

                // ==========================================
                // HITUNG JENIS BARANG AKTIF
                // ==========================================
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT
                        COUNT(DISTINCT id_barang) AS total_jenis,
                        COUNT(
                            DISTINCT CASE
                                WHEN id_barang = ? THEN id_barang
                            END
                        ) AS barang_sudah_ada
                     FROM peminjaman
                     WHERE id_user = ?
                     AND status IN ('menunggu', 'disetujui')"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "ii",
                    $idBarang,
                    $idUser
                );

                mysqli_stmt_execute($stmt);

                $cekBatas = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmt)
                );

                mysqli_stmt_close($stmt);

                $totalJenis = (int) ($cekBatas['total_jenis'] ?? 0);
                $barangSudahAda = (int) ($cekBatas['barang_sudah_ada'] ?? 0);

                // ==========================================
                // VALIDASI MAKSIMAL 3 JENIS BARANG
                // ==========================================
                if (
                    $totalJenis >= $batasJenisBarang &&
                    $barangSudahAda === 0
                ) {
                    throw new Exception(
                        'Batas peminjaman tercapai. Anda hanya boleh meminjam maksimal 3 jenis barang berbeda. Barang baru tidak dapat diajukan sampai salah satu peminjaman aktif selesai.'
                    );
                }

                // ==========================================
                // KUNCI DATA BARANG DAN CEK STOK
                // ==========================================
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_barang, nama_barang, stok, kondisi
                     FROM barang
                     WHERE id_barang = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmt, "i", $idBarang);
                mysqli_stmt_execute($stmt);

                $barang = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmt)
                );

                mysqli_stmt_close($stmt);

                if (!$barang) {
                    throw new Exception('Barang tidak ditemukan.');
                }

                if ($barang['kondisi'] !== 'baik') {
                    throw new Exception('Barang tidak dalam kondisi baik.');
                }

                if ((int) $barang['stok'] < $jumlah) {
                    throw new Exception(
                        'Stok barang tidak mencukupi. Stok tersedia: ' .
                        $barang['stok']
                    );
                }

                // ==========================================
                // SIMPAN PENGAJUAN PEMINJAMAN
                // ==========================================
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO peminjaman
                    (
                        id_user,
                        id_barang,
                        jumlah,
                        tgl_pinjam,
                        tgl_kembali_rencana,
                        status,
                        catatan
                    )
                    VALUES (?, ?, ?, ?, ?, 'menunggu', ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "iiisss",
                    $idUser,
                    $idBarang,
                    $jumlah,
                    $tglPinjam,
                    $tglKembali,
                    $catatan
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(
                        'Gagal menyimpan pengajuan peminjaman.'
                    );
                }

                // Ambil ID pengajuan baru
                $idPeminjamanBaru = mysqli_insert_id($conn);

                mysqli_stmt_close($stmt);

                // Simpan transaksi
                mysqli_commit($conn);

                // Arahkan ke struk
                header(
                    'Location: struk.php?id=' . $idPeminjamanBaru
                );
                exit;

            } catch (Throwable $e) {

                mysqli_rollback($conn);

                $error = $e->getMessage();
            }
        }
    }
}

// ==========================================
// AMBIL DATA BARANG TERSEDIA
// ==========================================
$daftarBarang = [];

$queryBarang = mysqli_query(
    $conn,
    "SELECT
        id_barang,
        kode_barang,
        nama_barang,
        gambar,
        stok,
        kondisi
     FROM barang
     WHERE stok > 0
     AND kondisi = 'baik'
     ORDER BY nama_barang ASC"
);

while ($row = mysqli_fetch_assoc($queryBarang)) {
    $daftarBarang[] = $row;
}

// ==========================================
// BARANG YANG DIPILIH DARI URL
// ==========================================
$barangTerpilih = (int) (
    $_GET['id_barang'] ??
    $_POST['id_barang'] ??
    0
);

// ==========================================
// HITUNG STATISTIK PEMINJAMAN
// ==========================================
function hitungPeminjamanUser($conn, $idUser, $status = null)
{
    if ($status === null) {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM peminjaman
             WHERE id_user = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $idUser);

    } else {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM peminjaman
             WHERE id_user = ?
             AND status = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "is",
            $idUser,
            $status
        );
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    return (int) ($result['total'] ?? 0);
}

$totalPengajuan = hitungPeminjamanUser($conn, $idUser);

$totalMenunggu = hitungPeminjamanUser(
    $conn,
    $idUser,
    'menunggu'
);

$totalDisetujui = hitungPeminjamanUser(
    $conn,
    $idUser,
    'disetujui'
);

// ==========================================
// HITUNG JENIS BARANG AKTIF
// ==========================================
$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(DISTINCT id_barang) AS total
     FROM peminjaman
     WHERE id_user = ?
     AND status IN ('menunggu', 'disetujui')"
);

mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);

$dataJenisAktif = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

$totalJenisAktif = (int) ($dataJenisAktif['total'] ?? 0);

$sisaJenisBarang = max(
    0,
    $batasJenisBarang - $totalJenisAktif
);

// ==========================================
// HELPER GAMBAR
// ==========================================
function gambarFormBarang($gambar)
{
    $gambar = trim($gambar ?? '');

    if ($gambar === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $gambar)) {
        return $gambar;
    }

    return BASE_URL . 'uploads/barang/' .
        rawurlencode(basename($gambar));
}

$namaUser = $_SESSION['nama_lengkap'] ?? 'Peminjam';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajukan Peminjaman | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --sidebar-width: 250px;
            --bg: #f5f7fb;
            --text: #1e293b;
            --muted: #64748b;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 32px;
            min-height: 100vh;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h3 {
            font-weight: 750;
            margin: 0 0 6px;
            font-size: 25px;
        }

        .page-header p {
            color: var(--muted);
            margin: 0;
            font-size: 14px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 17px;
            border-radius: 10px;
            text-decoration: none;
            background: white;
            color: #334155;
            border: 1px solid #e2e8f0;
            font-size: 13px;
            font-weight: 600;
        }

        .back-btn:hover {
            background: #f1f5f9;
            color: var(--primary);
        }

        .welcome-banner {
            background: linear-gradient(120deg, #1d4ed8, #3b82f6);
            color: white;
            border-radius: 17px;
            padding: 25px 28px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            overflow: hidden;
        }

        .welcome-banner h4 {
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .welcome-banner p {
            margin: 0;
            font-size: 13px;
            opacity: .9;
        }

        .banner-icon {
            font-size: 54px;
            opacity: .2;
            padding-right: 15px;
        }

        .stat-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            padding: 19px;
            height: 100%;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .stat-card small {
            color: var(--muted);
            font-size: 12px;
        }

        .stat-card h4 {
            margin: 3px 0 0;
            font-size: 23px;
            font-weight: 750;
        }

        .form-card,
        .info-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 25px;
            height: 100%;
            box-shadow: 0 3px 15px rgba(15, 23, 42, .025);
        }

        .section-title {
            font-size: 17px;
            font-weight: 750;
            margin-bottom: 5px;
        }

        .section-subtitle {
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 22px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 650;
            margin-bottom: 8px;
            color: #334155;
        }

        .form-control,
        .form-select {
            border: 1px solid #dce3ed;
            border-radius: 10px;
            padding: 12px 13px;
            font-size: 13px;
            min-height: 45px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .selected-product {
            display: none;
            border: 1px solid #dbeafe;
            background: #eff6ff;
            padding: 13px;
            border-radius: 12px;
            margin-top: 12px;
            align-items: center;
            gap: 13px;
        }

        .selected-product img {
            width: 58px;
            height: 58px;
            object-fit: cover;
            border-radius: 9px;
            background: white;
        }

        .selected-product strong {
            font-size: 13px;
            display: block;
        }

        .selected-product small {
            font-size: 12px;
            color: #64748b;
        }

        .btn-submit {
            background: var(--primary);
            border: none;
            color: white;
            width: 100%;
            border-radius: 10px;
            padding: 13px;
            font-weight: 700;
            font-size: 14px;
            margin-top: 8px;
        }

        .btn-submit:hover {
            background: var(--primary-dark);
            color: white;
        }

        .info-item {
            display: flex;
            gap: 13px;
            margin-bottom: 20px;
        }

        .info-item:last-child {
            margin-bottom: 0;
        }

        .info-item i {
            color: var(--primary);
            font-size: 20px;
            margin-top: 1px;
        }

        .info-item strong {
            display: block;
            font-size: 13px;
            margin-bottom: 4px;
        }

        .info-item span {
            display: block;
            font-size: 12px;
            color: var(--muted);
            line-height: 1.6;
        }

        .alert {
            border-radius: 11px;
            font-size: 13px;
        }

        .note-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 12px;
            padding: 14px;
            font-size: 12px;
            color: #92400e;
            line-height: 1.7;
            margin-top: 23px;
        }

        .limit-box {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 22px;
        }

        .limit-box strong {
            color: #1d4ed8;
        }

        .limit-progress {
            height: 9px;
            background: #dbeafe;
            border-radius: 20px;
            overflow: hidden;
            margin-top: 10px;
        }

        .limit-progress-bar {
            height: 100%;
            background: #2563eb;
            border-radius: 20px;
            transition: width .3s;
        }

        @media(max-width: 900px) {
            .main-content {
                margin-left: 0;
                padding: 22px 16px;
            }
        }

        @media(max-width: 576px) {
            .welcome-banner {
                padding: 20px;
            }

            .banner-icon {
                display: none;
            }

            .form-card,
            .info-card {
                padding: 19px;
            }

            .page-header h3 {
                font-size: 21px;
            }
        }
    </style>

</head>

<body>

<?php include __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">

        <div>
            <h3>Ajukan Peminjaman</h3>
            <p>Isi formulir berikut untuk mengajukan peminjaman barang inventaris.</p>
        </div>

        <a href="barang.php" class="back-btn">
            <i class="bi bi-arrow-left"></i>
            Kembali ke Barang
        </a>

    </div>

    <div class="welcome-banner">

        <div>
            <h4>Halo, <?= htmlspecialchars($namaUser) ?>!</h4>
            <p>Silakan lengkapi data peminjaman dengan benar sebelum mengirim pengajuan.</p>
        </div>

        <div class="banner-icon">
            <i class="bi bi-clipboard-check"></i>
        </div>

    </div>

    <!-- STATISTIK -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="stat-card">

                <div class="stat-icon" style="background:#eff6ff;color:#2563eb;">
                    <i class="bi bi-journal-text"></i>
                </div>

                <div>
                    <small>Total Pengajuan</small>
                    <h4><?= $totalPengajuan ?></h4>
                </div>

            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">

                <div class="stat-icon" style="background:#fff7ed;color:#ea580c;">
                    <i class="bi bi-clock-history"></i>
                </div>

                <div>
                    <small>Menunggu Persetujuan</small>
                    <h4><?= $totalMenunggu ?></h4>
                </div>

            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">

                <div class="stat-icon" style="background:#ecfdf5;color:#059669;">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div>
                    <small>Peminjaman Disetujui</small>
                    <h4><?= $totalDisetujui ?></h4>
                </div>

            </div>
        </div>

    </div>

    <!-- INFORMASI BATAS JENIS BARANG -->
    <div class="limit-box">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <strong>
                    <i class="bi bi-box-seam me-1"></i>
                    Batas Peminjaman Barang
                </strong>

                <div class="small text-muted mt-1">
                    Maksimal 3 jenis barang berbeda dalam status menunggu atau disetujui.
                </div>
            </div>

            <div class="fw-bold text-primary">
                <?= $totalJenisAktif ?> / <?= $batasJenisBarang ?> jenis
            </div>

        </div>

        <div class="limit-progress">
            <div
                class="limit-progress-bar"
                style="width:<?= min(100, ($totalJenisAktif / $batasJenisBarang) * 100) ?>%;"
            ></div>
        </div>

        <div class="small text-muted mt-2">
            Sisa kuota:
            <strong><?= $sisaJenisBarang ?> jenis barang</strong>
        </div>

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

            <a href="riwayat.php" class="alert-link ms-1">Lihat riwayat</a>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- FORM PEMINJAMAN -->
        <div class="col-lg-8">

            <div class="form-card">

                <div class="section-title">
                    <i class="bi bi-pencil-square text-primary me-2"></i>
                    Formulir Peminjaman
                </div>

                <div class="section-subtitle">
                    Masukkan informasi barang dan jadwal peminjaman.
                </div>

                <form method="POST" action="" autocomplete="off">

                    <?php
                    if (function_exists('csrf_field')) {
                        echo csrf_field();
                    }
                    ?>

                    <div class="mb-3">

                        <label class="form-label">
                            Pilih Barang <span class="text-danger">*</span>
                        </label>

                        <select name="id_barang" id="id_barang" class="form-select" required>

                            <option value="">
                                -- Pilih barang yang akan dipinjam --
                            </option>

                            <?php foreach ($daftarBarang as $barang): ?>

                                <option
                                    value="<?= (int) $barang['id_barang'] ?>"
                                    data-nama="<?= htmlspecialchars($barang['nama_barang'], ENT_QUOTES) ?>"
                                    data-kode="<?= htmlspecialchars($barang['kode_barang'], ENT_QUOTES) ?>"
                                    data-stok="<?= (int) $barang['stok'] ?>"
                                    data-gambar="<?= htmlspecialchars(gambarFormBarang($barang['gambar']), ENT_QUOTES) ?>"
                                    <?= $barangTerpilih === (int) $barang['id_barang'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars($barang['nama_barang']) ?>

                                    (Stok: <?= (int) $barang['stok'] ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <?php if (empty($daftarBarang)): ?>

                            <small class="text-danger d-block mt-2">
                                Saat ini belum ada barang yang tersedia untuk dipinjam.
                            </small>

                        <?php endif; ?>

                        <div class="selected-product" id="selectedProduct">

                            <img src="" id="previewGambar" alt="Foto barang">

                            <div>
                                <strong id="previewNama"></strong>
                                <small id="previewKode"></small><br>
                                <small id="previewStok"></small>
                            </div>

                        </div>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Jumlah Barang <span class="text-danger">*</span>
                        </label>

                        <input
                            type="number"
                            name="jumlah"
                            id="jumlah"
                            class="form-control"
                            min="1"
                            value="<?= htmlspecialchars($_POST['jumlah'] ?? '1') ?>"
                            required
                        >

                        <small class="text-muted">
                            Jumlah tidak boleh melebihi stok yang tersedia.
                        </small>

                    </div>

                    <div class="row g-3 mb-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Tanggal Peminjaman <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="tgl_pinjam"
                                class="form-control"
                                min="<?= date('Y-m-d') ?>"
                                value="<?= htmlspecialchars($_POST['tgl_pinjam'] ?? date('Y-m-d')) ?>"
                                required
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Rencana Pengembalian <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="tgl_kembali_rencana"
                                class="form-control"
                                min="<?= date('Y-m-d') ?>"
                                value="<?= htmlspecialchars($_POST['tgl_kembali_rencana'] ?? '') ?>"
                                required
                            >

                        </div>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Catatan Peminjaman
                        </label>

                        <textarea
                            name="catatan"
                            class="form-control"
                            maxlength="255"
                            placeholder="Tuliskan keperluan atau keterangan tambahan (opsional)..."
                        ><?= htmlspecialchars($_POST['catatan'] ?? '') ?></textarea>

                        <small class="text-muted">
                            Maksimal 255 karakter.
                        </small>

                    </div>

                    <button
                        type="submit"
                        class="btn btn-submit"
                        <?= empty($daftarBarang) ? 'disabled' : '' ?>
                    >

                        <i class="bi bi-send me-2"></i>
                        Kirim Pengajuan Peminjaman

                    </button>

                </form>

            </div>

        </div>

        <!-- INFORMASI PEMINJAMAN -->
        <div class="col-lg-4">

            <div class="info-card">

                <div class="section-title mb-4">
                    <i class="bi bi-info-circle text-primary me-2"></i>
                    Informasi Peminjaman
                </div>

                <div class="info-item">

                    <i class="bi bi-box-seam"></i>

                    <div>
                        <strong>Pilih Barang</strong>
                        <span>Pilih barang dengan kondisi baik dan stok yang masih tersedia.</span>
                    </div>

                </div>

                <div class="info-item">

                    <i class="bi bi-calendar-check"></i>

                    <div>
                        <strong>Tentukan Tanggal</strong>
                        <span>Masukkan tanggal mulai peminjaman dan rencana pengembalian.</span>
                    </div>

                </div>

                <div class="info-item">

                    <i class="bi bi-hourglass-split"></i>

                    <div>
                        <strong>Menunggu Persetujuan</strong>
                        <span>Pengajuan akan diperiksa dan diproses oleh petugas.</span>
                    </div>

                </div>

                <div class="info-item">

                    <i class="bi bi-bell"></i>

                    <div>
                        <strong>Pantau Status</strong>
                        <span>Periksa halaman riwayat untuk melihat perkembangan pengajuan.</span>
                    </div>

                </div>

                <div class="note-box">

                    <i class="bi bi-exclamation-triangle-fill me-1"></i>

                    <strong>Perhatian:</strong>

                    Pengajuan belum berarti peminjaman disetujui.
                    Tunggu konfirmasi dari petugas sebelum mengambil barang.

                </div>

                <div class="note-box"
                    style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;">

                    <i class="bi bi-info-circle-fill me-1"></i>

                    <strong>Batas Peminjaman:</strong>

                    Setiap siswa hanya diperbolehkan meminjam maksimal
                    <strong>3 jenis barang berbeda</strong> dengan status
                    menunggu atau disetujui.

                </div>

            </div>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const pilihanBarang = document.getElementById('id_barang');
const jumlahInput = document.getElementById('jumlah');
const preview = document.getElementById('selectedProduct');

function tampilkanBarang() {

    const option = pilihanBarang.options[pilihanBarang.selectedIndex];

    if (!option || !option.value) {

        preview.style.display = 'none';
        jumlahInput.removeAttribute('max');

        return;
    }

    const stok = parseInt(option.dataset.stok || '0');

    document.getElementById('previewNama').textContent = option.dataset.nama;

    document.getElementById('previewKode').textContent =
        'Kode: ' + option.dataset.kode;

    document.getElementById('previewStok').textContent =
        'Stok tersedia: ' + stok;

    const gambar = option.dataset.gambar;

    const img = document.getElementById('previewGambar');

    if (gambar) {

        img.src = gambar;
        img.style.display = 'block';

        img.onerror = function () {
            this.style.display = 'none';
        };

    } else {

        img.style.display = 'none';

    }

    jumlahInput.max = stok;

    if (parseInt(jumlahInput.value || '0') > stok) {
        jumlahInput.value = stok;
    }

    preview.style.display = 'flex';
}

pilihanBarang.addEventListener('change', tampilkanBarang);

jumlahInput.addEventListener('input', function () {

    const stok = parseInt(jumlahInput.max || '0');

    if (stok > 0 && parseInt(this.value || '0') > stok) {
        this.value = stok;
    }

});

tampilkanBarang();
</script>

</body>
</html>
