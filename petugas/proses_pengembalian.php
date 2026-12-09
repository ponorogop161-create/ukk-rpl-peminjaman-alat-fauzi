
<?php
require_once __DIR__ . '/../config/config.php';
wajib_petugas();

$idPetugas = (int) $_SESSION['id_user'];

$error = '';
$success = '';

// Tarif denda per hari
define('DENDA_PER_HARI', 5000);

function eProsesKembali($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatTanggalKembali($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

function hitungKeterlambatan($tanggalRencana, $tanggalAktual)
{
    $rencana = new DateTime($tanggalRencana);
    $aktual = new DateTime($tanggalAktual);

    if ($aktual <= $rencana) {
        return 0;
    }

    return (int) $rencana->diff($aktual)->days;
}

// ========================================
// PROSES PENGEMBALIAN
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_verifikasi();

    $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
    $tglKembali = trim($_POST['tgl_kembali'] ?? '');
    $kondisi = $_POST['kondisi_kembali'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    $kondisiValid = [
        'baik',
        'rusak ringan',
        'rusak berat'
    ];

    // VALIDASI INPUT
    if ($idPeminjaman <= 0) {

        $error = 'Data peminjaman tidak valid.';

    } elseif (
        !$tglKembali ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali) ||
        !checkdate(
            (int) substr($tglKembali, 5, 2),
            (int) substr($tglKembali, 8, 2),
            (int) substr($tglKembali, 0, 4)
        )
    ) {

        $error = 'Tanggal pengembalian tidak valid.';

    } elseif (!in_array($kondisi, $kondisiValid, true)) {

        $error = 'Kondisi barang tidak valid.';

    } elseif (strlen($catatan) > 255) {

        $error = 'Catatan maksimal 255 karakter.';

    } elseif ($tglKembali > date('Y-m-d')) {

        $error = 'Tanggal pengembalian tidak boleh melebihi tanggal hari ini.';

    } else {

        mysqli_begin_transaction($conn);

        try {

            // ========================================
            // AMBIL DATA PEMINJAMAN
            // ========================================
            $stmt = mysqli_prepare(
                $conn,
                "SELECT
                    id_peminjaman,
                    id_barang,
                    jumlah,
                    tgl_pinjam,
                    tgl_kembali_rencana,
                    status
                 FROM peminjaman
                 WHERE id_peminjaman = ?
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmt, "i", $idPeminjaman);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            $resultPinjam = mysqli_stmt_get_result($stmt);
            $pinjam = mysqli_fetch_assoc($resultPinjam);

            mysqli_stmt_close($stmt);

            if (!$pinjam) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            // ========================================
            // VALIDASI STATUS
            // ========================================
            $statusPeminjaman = strtolower(
                trim((string) $pinjam['status'])
            );

            if ($statusPeminjaman !== 'disetujui') {
                throw new Exception(
                    'Pengembalian gagal. Peminjaman tidak berstatus disetujui.'
                );
            }

            // ========================================
            // VALIDASI TANGGAL
            // ========================================
            if ($tglKembali < $pinjam['tgl_pinjam']) {
                throw new Exception(
                    'Tanggal pengembalian tidak boleh sebelum tanggal peminjaman.'
                );
            }

            // ========================================
            // HITUNG DENDA OTOMATIS
            // ========================================
            $hariTerlambat = hitungKeterlambatan(
                $pinjam['tgl_kembali_rencana'],
                $tglKembali
            );

            $denda = $hariTerlambat * DENDA_PER_HARI;

            // ========================================
            // SIMPAN PETUGAS YANG MEMPROSES
            // ========================================
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE peminjaman
                 SET id_petugas = ?
                 WHERE id_peminjaman = ?
                 AND TRIM(LOWER(status)) = 'disetujui'"
            );

            if (!$stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "ii",
                $idPetugas,
                $idPeminjaman
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);

            // ========================================
            // SIMPAN DATA PENGEMBALIAN
            // DENDA DIAMBIL DARI PERHITUNGAN PHP
            // ========================================
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO pengembalian (
                    id_peminjaman,
                    id_petugas,
                    tgl_kembali,
                    kondisi_kembali,
                    hari_terlambat,
                    denda,
                    catatan
                ) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            if (!$stmt) {
                throw new Exception(mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iissids",
                $idPeminjaman,
                $idPetugas,
                $tglKembali,
                $kondisi,
                $hariTerlambat,
                $denda,
                $catatan
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);

            /*
             * Status peminjaman dan stok barang
             * tetap ditangani trigger trg_pengembalian_ai.
             */

            mysqli_commit($conn);

            // Langsung tampilkan struk pengembalian
            header(
                'Location: struk_pengembalian.php?id=' . $idPeminjaman
            );
            exit;

        } catch (Throwable $e) {

            mysqli_rollback($conn);

            $error = $e->getMessage();
        }
    }
}

// ========================================
// AMBIL DATA PEMINJAMAN AKTIF
// ========================================
$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap AS nama_peminjam,
        b.nama_barang,
        b.kode_barang,
        b.gambar
    FROM peminjaman p
    INNER JOIN users u
        ON p.id_user = u.id_user
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    WHERE TRIM(LOWER(p.status)) = 'disetujui'
    ORDER BY p.tgl_kembali_rencana ASC
";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die('Gagal mengambil data: ' . mysqli_error($conn));
}

// ========================================
// STATISTIK PEMINJAMAN AKTIF
// ========================================
$queryStatistik = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM peminjaman
     WHERE TRIM(LOWER(status)) = 'disetujui'"
);

if (!$queryStatistik) {
    die('Gagal menghitung statistik: ' . mysqli_error($conn));
}

$statistik = mysqli_fetch_assoc($queryStatistik);
$totalPeminjaman = (int) ($statistik['total'] ?? 0);
?>

<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Proses Pengembalian | SIPINJAM</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f5f7fb;
    font-family: 'Segoe UI', sans-serif;
    color: #26334d;
}

.main-content {
    margin-left: 250px;
    padding: 30px;
    min-height: 100vh;
    width: calc(100% - 250px);
}

.page-header {
    margin-bottom: 25px;
}

.page-title {
    font-size: 27px;
    font-weight: 800;
    color: #172b4d;
    letter-spacing: -.5px;
    margin-bottom: 7px;
}

.page-subtitle {
    font-size: 14px;
    color: #8995a8;
    margin-bottom: 0;
}

.alert {
    border: none;
    border-radius: 11px;
    padding: 15px 18px;
    font-size: 14px;
    margin-bottom: 22px;
}

.stat-card {
    background: #fff;
    border: 1px solid #edf0f5;
    border-radius: 16px;
    padding: 23px;
    box-shadow: 0 4px 15px rgba(30, 50, 90, .035);
    transition: .2s ease;
    max-width: 390px;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(30, 50, 90, .07);
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.stat-label {
    font-size: 13px;
    color: #8995a8;
    font-weight: 500;
}

.stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #edf4ff;
    color: #2463d3;
    font-size: 20px;
}

.stat-number {
    font-size: 34px;
    font-weight: 800;
    color: #2463d3;
    margin: 9px 0 2px;
}

.stat-description {
    font-size: 12px;
    color: #929daf;
}

.content-card {
    background: #fff;
    border: 1px solid #edf0f5;
    border-radius: 16px;
    padding: 25px;
    margin-top: 25px;
    box-shadow: 0 4px 15px rgba(30, 50, 90, .035);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.section-title {
    font-size: 19px;
    font-weight: 750;
    color: #172b4d;
    margin-bottom: 5px;
}

.section-description {
    color: #929daf;
    font-size: 13px;
    margin: 0;
}

.total-badge {
    background: #edf4ff;
    color: #2463d3;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 12px;
    font-weight: 700;
}

.table-responsive {
    width: 100%;
    overflow-x: auto;
    border-radius: 10px;
}

.table {
    width: 100%;
    min-width: 850px;
    vertical-align: middle;
    margin-bottom: 0;
}

.table thead th {
    background: #f7f9fc;
    color: #718096;
    font-size: 12px;
    font-weight: 700;
    padding: 16px 14px;
    white-space: nowrap;
    border-bottom: 1px solid #e8edf4;
}

.table tbody td {
    padding: 16px 14px;
    font-size: 13px;
    color: #34445e;
    border-bottom: 1px solid #edf0f5;
}

.table tbody tr:last-child td {
    border-bottom: none;
}

.table tbody tr:hover {
    background: #f9fbff;
}

.number-cell {
    color: #8995a8 !important;
    font-weight: 600;
}

.borrower-name {
    font-weight: 700;
    color: #263957;
    white-space: nowrap;
}

.item-info {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 190px;
}

.item-info img,
.item-placeholder {
    width: 48px;
    height: 48px;
    object-fit: cover;
    border-radius: 10px;
    background: #f1f5f9;
    flex-shrink: 0;
    border: 1px solid #edf0f5;
}

.item-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 21px;
}

.item-name {
    font-weight: 700;
    color: #34445e;
    font-size: 13px;
}

.item-code {
    color: #94a3b8;
    font-size: 11px;
    margin-top: 4px;
}

.date-text {
    white-space: nowrap;
    color: #526078;
    font-weight: 500;
}

.btn-process {
    background: #2463d3;
    color: #fff;
    border: none;
    border-radius: 9px;
    padding: 10px 15px;
    font-size: 12px;
    font-weight: 650;
    white-space: nowrap;
    transition: .2s ease;
}

.btn-process:hover {
    background: #174fae;
    color: #fff;
    transform: translateY(-1px);
}

.empty-state {
    padding: 55px 15px;
    text-align: center;
    color: #94a3b8;
}

.empty-state i {
    font-size: 48px;
    display: block;
    margin-bottom: 13px;
    color: #cbd5e1;
}

.empty-state strong {
    font-size: 15px;
    color: #475569;
}

.empty-state small {
    display: block;
    margin-top: 6px;
    font-size: 12px;
}

.modal-content {
    border: none;
    border-radius: 16px;
    overflow: hidden;
}

.modal-header {
    padding: 20px 23px;
    border-bottom: 1px solid #edf0f5;
}

.modal-title {
    font-size: 17px;
    color: #172b4d;
}

.modal-body {
    padding: 23px;
}

.modal-footer {
    padding: 16px 23px;
    border-top: 1px solid #edf0f5;
}

.form-label {
    color: #34445e;
    font-size: 13px;
    margin-bottom: 7px;
}

.form-control,
.form-select {
    border-radius: 9px;
    min-height: 42px;
    font-size: 13px;
    border-color: #e1e7ef;
}

.form-control:focus,
.form-select:focus {
    border-color: #2463d3;
    box-shadow: 0 0 0 3px rgba(36, 99, 211, .10);
}

textarea.form-control {
    min-height: 90px;
}

.modal-info {
    border-radius: 9px;
    font-size: 12px;
    padding: 12px;
}

.denda-info {
    background: #edf4ff;
    border: 1px solid #d8e7ff;
    color: #2456a6;
    border-radius: 9px;
    padding: 13px;
    font-size: 12px;
    line-height: 1.7;
}

@media (max-width: 992px) {
    .main-content {
        padding: 24px;
    }

    .content-card {
        padding: 20px;
    }
}

@media (max-width: 768px) {
    .main-content {
        margin-left: 0;
        width: 100%;
        padding: 18px;
    }

    .page-title {
        font-size: 23px;
    }

    .page-subtitle {
        font-size: 12px;
    }

    .stat-card {
        max-width: 100%;
    }

    .content-card {
        padding: 16px;
    }

    .section-title {
        font-size: 17px;
    }

    .section-header {
        align-items: flex-start;
    }
}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_petugas.php'; ?>

<main class="main-content">

    <div class="page-header">
        <h3 class="page-title">Proses Pengembalian</h3>

        <p class="page-subtitle">
            Catat pengembalian barang dan periksa kondisi barang.
        </p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-circle-fill me-2"></i>
            <?= eProsesKembali($error) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-md-5 col-lg-4">

            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-label">Peminjaman Aktif</div>

                    <div class="stat-icon">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>

                <div class="stat-number">
                    <?= $totalPeminjaman ?>
                </div>

                <div class="stat-description">
                    Menunggu barang dikembalikan
                </div>

            </div>

        </div>
    </div>

    <div class="content-card">

        <div class="section-header">

            <div>
                <h5 class="section-title">
                    Daftar Barang yang Dipinjam
                </h5>

                <p class="section-description">
                    Pilih peminjaman untuk mencatat pengembaliannya.
                </p>
            </div>

            <div class="total-badge">
                <i class="bi bi-list-check me-1"></i>
                <?= $totalPeminjaman ?> Peminjaman
            </div>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th width="55">No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th width="90">Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th width="150">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($result) > 0): ?>

                    <?php
                    $no = 1;

                    while ($row = mysqli_fetch_assoc($result)):
                        $idBaris = (int) $row['id_peminjaman'];
                    ?>

                        <tr>

                            <td class="number-cell">
                                <?= $no++ ?>
                            </td>

                            <td>
                                <div class="borrower-name">
                                    <?= eProsesKembali($row['nama_peminjam']) ?>
                                </div>
                            </td>

                            <td>
                                <div class="item-info">

                                    <?php if (!empty($row['gambar'])): ?>

                                        <img
                                            src="<?= BASE_URL ?>uploads/barang/<?= rawurlencode(basename($row['gambar'])) ?>"
                                            alt="Foto Barang"
                                            onerror="this.outerHTML='<div class=&quot;item-placeholder&quot;><i class=&quot;bi bi-box-seam&quot;></i></div>'"
                                        >

                                    <?php else: ?>

                                        <div class="item-placeholder">
                                            <i class="bi bi-box-seam"></i>
                                        </div>

                                    <?php endif; ?>

                                    <div>
                                        <div class="item-name">
                                            <?= eProsesKembali($row['nama_barang']) ?>
                                        </div>

                                        <div class="item-code">
                                            <?= eProsesKembali($row['kode_barang']) ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <strong><?= (int) $row['jumlah'] ?></strong>
                            </td>

                            <td>
                                <span class="date-text">
                                    <?= formatTanggalKembali($row['tgl_pinjam']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="date-text">
                                    <?= formatTanggalKembali($row['tgl_kembali_rencana']) ?>
                                </span>
                            </td>

                            <td>
                                <button
                                    type="button"
                                    class="btn btn-process"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalKembali<?= $idBaris ?>"
                                >
                                    <i class="bi bi-arrow-return-left me-1"></i>
                                    Kembalikan
                                </button>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-inbox"></i>

                                <strong>
                                    Tidak Ada Peminjaman Aktif
                                </strong>

                                <small>
                                    Belum ada barang yang menunggu pengembalian.
                                </small>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<!-- ========================================
     MODAL PENGEMBALIAN
======================================== -->

<?php
mysqli_data_seek($result, 0);

while ($row = mysqli_fetch_assoc($result)):

    $idBaris = (int) $row['id_peminjaman'];
    $hariEstimasi = hitungKeterlambatan(
        $row['tgl_kembali_rencana'],
        date('Y-m-d')
    );
    $estimasiDenda = $hariEstimasi * DENDA_PER_HARI;
?>

<div
    class="modal fade"
    id="modalKembali<?= $idBaris ?>"
    tabindex="-1"
    aria-hidden="true"
>

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <?= csrf_field() ?>

                <div class="modal-header">

                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-arrow-return-left me-2 text-primary"></i>
                        Form Pengembalian
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="id_peminjaman"
                        value="<?= $idBaris ?>"
                    >

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Nama Peminjam
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= eProsesKembali($row['nama_peminjam']) ?>"
                            readonly
                        >

                    </div>

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Nama Barang
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= eProsesKembali($row['nama_barang']) ?> (<?= (int) $row['jumlah'] ?> unit)"
                            readonly
                        >

                    </div>

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Tanggal Rencana Kembali
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= formatTanggalKembali($row['tgl_kembali_rencana']) ?>"
                            readonly
                        >

                    </div>

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Tanggal Pengembalian
                        </label>

                        <input
                            type="date"
                            name="tgl_kembali"
                            class="form-control"
                            value="<?= date('Y-m-d') ?>"
                            min="<?= eProsesKembali($row['tgl_pinjam']) ?>"
                            max="<?= date('Y-m-d') ?>"
                            required
                        >

                    </div>

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Kondisi Barang
                        </label>

                        <select
                            name="kondisi_kembali"
                            class="form-select"
                            required
                        >

                            <option value="baik">Baik</option>
                            <option value="rusak ringan">Rusak Ringan</option>
                            <option value="rusak berat">Rusak Berat</option>

                        </select>

                    </div>

                    <!-- INFORMASI DENDA OTOMATIS -->
                    <div class="denda-info mb-3">

                        <div class="fw-bold mb-1">
                            <i class="bi bi-calculator me-1"></i>
                            Perhitungan Denda Otomatis
                        </div>

                        Tarif denda:
                        <strong>Rp<?= number_format(DENDA_PER_HARI, 0, ',', '.') ?></strong>
                        per hari.

                        <br>

                        Perkiraan keterlambatan saat ini:
                        <strong><?= $hariEstimasi ?> hari</strong>.

                        <br>

                        Perkiraan denda saat ini:
                        <strong>Rp<?= number_format($estimasiDenda, 0, ',', '.') ?></strong>.

                        <div class="mt-1">
                            Nominal akhir dihitung ulang berdasarkan tanggal pengembalian yang disimpan.
                        </div>

                    </div>

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Catatan
                        </label>

                        <textarea
                            name="catatan"
                            class="form-control"
                            rows="3"
                            maxlength="255"
                            placeholder="Catatan kondisi barang (opsional)"
                        ></textarea>

                    </div>

                    <div class="alert alert-info modal-info mb-0">

                        <i class="bi bi-info-circle-fill me-1"></i>

                        Pastikan kondisi barang sudah diperiksa sebelum menyimpan pengembalian.

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        onclick="return confirm('Simpan data pengembalian barang ini? Denda akan dihitung otomatis.')"
                    >
                        <i class="bi bi-check-circle me-1"></i>
                        Simpan Pengembalian
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php endwhile; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
