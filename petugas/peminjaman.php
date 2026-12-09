
<?php
require_once __DIR__ . '/../config/config.php';
wajib_petugas();

$idPetugas = (int) $_SESSION['id_user'];

$error = '';
$success = '';

// ========================================
// PROSES PERSETUJUAN / PENOLAKAN
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        csrf_verifikasi();

        $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
        $aksi = $_POST['aksi'] ?? '';

        if ($idPeminjaman <= 0 || !in_array($aksi, ['setujui', 'tolak'], true)) {
            throw new Exception('Permintaan tidak valid.');
        }

        mysqli_begin_transaction($conn);

        // Ambil dan kunci data peminjaman
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_barang, jumlah, status
             FROM peminjaman
             WHERE id_peminjaman = ?
             FOR UPDATE"
        );

        if (!$stmt) {
            throw new Exception('Gagal menyiapkan query peminjaman: ' . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "i", $idPeminjaman);

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal mengambil data peminjaman: ' . mysqli_stmt_error($stmt));
        }

        $dataPinjam = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$dataPinjam) {
            throw new Exception('Data peminjaman tidak ditemukan.');
        }

        if ($dataPinjam['status'] !== 'menunggu') {
            throw new Exception('Pengajuan sudah diproses sebelumnya.');
        }

        // ========================================
        // PROSES SETUJUI
        // ========================================
        if ($aksi === 'setujui') {

            $idBarang = (int) $dataPinjam['id_barang'];
            $jumlah = (int) $dataPinjam['jumlah'];

            if ($jumlah <= 0) {
                throw new Exception('Jumlah peminjaman tidak valid.');
            }

            // Kunci dan periksa stok barang
            $stmt = mysqli_prepare(
                $conn,
                "SELECT stok, kondisi
                 FROM barang
                 WHERE id_barang = ?
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new Exception('Gagal menyiapkan query barang: ' . mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmt, "i", $idBarang);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Gagal mengambil data barang: ' . mysqli_stmt_error($stmt));
            }

            $barang = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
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
                    (int) $barang['stok']
                );
            }

            // Kurangi stok barang
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE barang
                 SET stok = stok - ?
                 WHERE id_barang = ? AND stok >= ?"
            );

            if (!$stmt) {
                throw new Exception('Gagal menyiapkan pengurangan stok: ' . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iii",
                $jumlah,
                $idBarang,
                $jumlah
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Gagal mengurangi stok: ' . mysqli_stmt_error($stmt));
            }

            if (mysqli_stmt_affected_rows($stmt) !== 1) {
                mysqli_stmt_close($stmt);
                throw new Exception('Gagal memperbarui stok barang.');
            }

            mysqli_stmt_close($stmt);

            $statusBaru = 'disetujui';

        } else {

            // ========================================
            // PROSES TOLAK
            // ========================================
            $statusBaru = 'ditolak';
        }

        // ========================================
        // PERBARUI STATUS PEMINJAMAN
        // ========================================
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE peminjaman
             SET status = ?, id_petugas = ?
             WHERE id_peminjaman = ? AND status = 'menunggu'"
        );

        if (!$stmt) {
            throw new Exception('Gagal menyiapkan pembaruan status: ' . mysqli_error($conn));
        }

        mysqli_stmt_bind_param(
            $stmt,
            "sii",
            $statusBaru,
            $idPetugas,
            $idPeminjaman
        );

        if (!mysqli_stmt_execute($stmt)) {
            $pesanSQL = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);

            throw new Exception('Gagal memperbarui status: ' . $pesanSQL);
        }

        mysqli_stmt_close($stmt);

        // Verifikasi hasil pembaruan
        $stmt = mysqli_prepare(
            $conn,
            "SELECT status, id_petugas
             FROM peminjaman
             WHERE id_peminjaman = ?"
        );

        if (!$stmt) {
            throw new Exception('Gagal memverifikasi status: ' . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "i", $idPeminjaman);
        mysqli_stmt_execute($stmt);

        $hasilStatus = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (
            !$hasilStatus ||
            $hasilStatus['status'] !== $statusBaru ||
            (int) $hasilStatus['id_petugas'] !== $idPetugas
        ) {
            throw new Exception('Status peminjaman belum berhasil diperbarui.');
        }

        // Simpan seluruh perubahan
        mysqli_commit($conn);

        $success = $aksi === 'setujui'
            ? 'Pengajuan peminjaman berhasil disetujui.'
            : 'Pengajuan peminjaman berhasil ditolak.';

    } catch (Throwable $e) {

        // Batalkan perubahan jika proses gagal
        try {
            mysqli_rollback($conn);
        } catch (Throwable $rollbackError) {
            // Abaikan kegagalan rollback tambahan
        }

        $error = $e->getMessage();
    }
}

// ========================================
// PENCARIAN DAN FILTER
// ========================================
$cari = trim($_GET['cari'] ?? '');
$filterStatus = $_GET['status'] ?? '';

$statusValid = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dikembalikan'
];

$where = [];
$params = [];
$types = '';

if ($cari !== '') {

    $where[] = "(
        u.nama_lengkap LIKE ?
        OR b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
    )";

    $keyword = "%$cari%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= 'sss';
}

if (in_array($filterStatus, $statusValid, true)) {

    $where[] = "p.status = ?";

    $params[] = $filterStatus;
    $types .= 's';
}

$whereSQL = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// ========================================
// AMBIL DATA PEMINJAMAN
// ========================================
$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        b.nama_barang,
        b.kode_barang,
        b.gambar,
        b.stok
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    $whereSQL
    ORDER BY
        CASE WHEN p.status = 'menunggu' THEN 0 ELSE 1 END,
        p.tgl_pengajuan DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Gagal mengambil data peminjaman: ' . htmlspecialchars(mysqli_error($conn)));
}

if ($params) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

if (!mysqli_stmt_execute($stmt)) {
    die('Gagal menjalankan query: ' . htmlspecialchars(mysqli_stmt_error($stmt)));
}

$result = mysqli_stmt_get_result($stmt);

// ========================================
// STATISTIK
// ========================================
function hitungStatusPeminjaman($conn, $status = null)
{
    if ($status === null) {
        $sql = "SELECT COUNT(*) AS total FROM peminjaman";
        $stmt = mysqli_prepare($conn, $sql);
    } else {
        $sql = "SELECT COUNT(*) AS total
                FROM peminjaman
                WHERE status = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "s", $status);
    }

    mysqli_stmt_execute($stmt);

    $data = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    return (int) ($data['total'] ?? 0);
}

$totalPengajuan = hitungStatusPeminjaman($conn);
$totalMenunggu = hitungStatusPeminjaman($conn, 'menunggu');
$totalDisetujui = hitungStatusPeminjaman($conn, 'disetujui');
$totalDitolak = hitungStatusPeminjaman($conn, 'ditolak');
$totalDikembalikan = hitungStatusPeminjaman($conn, 'dikembalikan');

// ========================================
// FUNGSI TAMBAHAN
// ========================================
function ePeminjaman($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function gambarPeminjaman($gambar)
{
    $gambar = trim($gambar ?? '');

    if ($gambar === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $gambar)) {
        return $gambar;
    }

    return BASE_URL . 'uploads/barang/' . rawurlencode(basename($gambar));
}

function tanggalPeminjaman($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

function badgeStatusPeminjaman($status)
{
    $kelas = [
        'menunggu' => 'warning',
        'disetujui' => 'success',
        'ditolak' => 'danger',
        'dikembalikan' => 'secondary'
    ];

    return $kelas[strtolower($status)] ?? 'secondary';
}

include __DIR__ . '/../includes/sidebar_petugas.php';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Data Peminjaman - SIPINJAM</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
:root {
    --primary: #2563eb;
    --dark: #172554;
    --bg: #f4f7fb;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--bg);
    font-family: 'Segoe UI', sans-serif;
    color: #1e293b;
}

.main-content {
    margin-left: 250px;
    padding: 30px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    flex-wrap: wrap;
    gap: 15px;
}

.page-header h2 {
    font-size: 25px;
    font-weight: 750;
    margin: 0;
}

.page-header p {
    color: #64748b;
    margin: 6px 0 0;
}

.stat-card {
    background: white;
    border: 1px solid #e8edf5;
    border-radius: 15px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 4px 15px rgba(15, 23, 42, .035);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 21px;
}

.stat-card h3 {
    font-size: 27px;
    font-weight: 750;
    margin: 15px 0 3px;
}

.stat-card p {
    color: #64748b;
    font-size: 13px;
    margin: 0;
}

.panel {
    background: white;
    border: 1px solid #e8edf5;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(15, 23, 42, .035);
}

.filter-area {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.filter-area input,
.filter-area select {
    min-height: 43px;
    border-radius: 9px;
}

.table-responsive {
    width: 100%;
    overflow-x: hidden;
}

.table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    margin-bottom: 0;
    vertical-align: middle;
}

.table thead th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    text-transform: uppercase;
    padding: 14px 8px;
    border-bottom: 1px solid #e2e8f0;
    white-space: normal;
    vertical-align: middle;
}

.table tbody td {
    padding: 16px 8px;
    font-size: 13px;
    vertical-align: middle;
    overflow-wrap: break-word;
}

.table th:nth-child(1),
.table td:nth-child(1),
.table th:nth-child(4),
.table td:nth-child(4) {
    text-align: center;
}

.item-info {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
}

.item-info img,
.item-placeholder {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    object-fit: cover;
    border-radius: 8px;
    background: #f1f5f9;
}

.item-placeholder {
    display: grid;
    place-items: center;
    color: #94a3b8;
    font-size: 20px;
}

.item-name {
    font-size: 12px;
    font-weight: 700;
    color: #1e293b;
    white-space: normal;
}

.item-code {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 3px;
}

.status-badge {
    display: inline-block;
    white-space: nowrap;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.status-warning {
    background: #fef3c7;
    color: #92400e;
}

.status-success {
    background: #dcfce7;
    color: #166534;
}

.status-danger {
    background: #fee2e2;
    color: #991b1b;
}

.status-secondary {
    background: #e2e8f0;
    color: #475569;
}

.btn-action {
    border-radius: 8px;
    font-size: 11px;
    padding: 7px 9px;
    font-weight: 600;
    white-space: nowrap;
}

.table td:last-child .d-flex {
    flex-wrap: wrap;
    gap: 5px !important;
}

.empty-state {
    padding: 55px 15px;
    text-align: center;
    color: #94a3b8;
}

.empty-state i {
    font-size: 45px;
    display: block;
    margin-bottom: 12px;
}

@media(max-width: 1100px) {
    .main-content {
        margin-left: 250px;
        padding: 20px 15px;
    }

    .table {
        font-size: 11px;
    }

    .table thead th,
    .table tbody td {
        padding: 10px 5px;
    }
}

@media(max-width: 768px) {
    .main-content {
        margin-left: 0;
        padding: 20px 14px;
    }

    .table-responsive {
        overflow-x: auto;
    }

    .table {
        min-width: 850px;
    }
}
</style>
</head>

<body>

<main class="main-content">

    <div class="page-header">
        <div>
            <h2>Data Peminjaman</h2>
            <p>Kelola dan proses pengajuan peminjaman barang.</p>
        </div>

        <div class="text-muted small">
            <i class="bi bi-calendar3 me-1"></i>
            <?= date('d F Y') ?>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?= ePeminjaman($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle-fill me-2"></i>
            <?= ePeminjaman($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-lg">
            <div class="stat-card">
                <div class="stat-top">
                    <p>Total Pengajuan</p>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>
                <h3><?= $totalPengajuan ?></h3>
                <p>Semua pengajuan</p>
            </div>
        </div>

        <div class="col-6 col-lg">
            <div class="stat-card">
                <div class="stat-top">
                    <p>Menunggu</p>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <h3><?= $totalMenunggu ?></h3>
                <p>Perlu diproses</p>
            </div>
        </div>

        <div class="col-6 col-lg">
            <div class="stat-card">
                <div class="stat-top">
                    <p>Disetujui</p>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <h3><?= $totalDisetujui ?></h3>
                <p>Sudah disetujui</p>
            </div>
        </div>

        <div class="col-6 col-lg">
            <div class="stat-card">
                <div class="stat-top">
                    <p>Ditolak</p>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-x-circle"></i>
                    </div>
                </div>
                <h3><?= $totalDitolak ?></h3>
                <p>Pengajuan ditolak</p>
            </div>
        </div>

        <div class="col-6 col-lg">
            <div class="stat-card">
                <div class="stat-top">
                    <p>Dikembalikan</p>
                    <div class="stat-icon bg-secondary-subtle text-secondary">
                        <i class="bi bi-box-arrow-in-left"></i>
                    </div>
                </div>
                <h3><?= $totalDikembalikan ?></h3>
                <p>Sudah dikembalikan</p>
            </div>
        </div>

    </div>

    <!-- DAFTAR PENGAJUAN -->
    <div class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1">Daftar Pengajuan</h5>
                <small class="text-muted">
                    Daftar seluruh pengajuan peminjaman barang.
                </small>
            </div>
        </div>

        <form method="GET" class="filter-area">

            <input
                type="text"
                name="cari"
                class="form-control"
                style="max-width:300px"
                placeholder="Cari nama atau barang..."
                value="<?= ePeminjaman($cari) ?>"
            >

            <select name="status" class="form-select" style="max-width:190px">
                <option value="">Semua Status</option>

                <?php foreach ($statusValid as $status): ?>
                    <option value="<?= ePeminjaman($status) ?>"
                        <?= $filterStatus === $status ? 'selected' : '' ?>>
                        <?= ucfirst($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button class="btn btn-primary px-3">
                <i class="bi bi-search me-1"></i> Cari
            </button>

            <a href="peminjaman.php" class="btn btn-light border px-3">
                Reset
            </a>

        </form>

        <div class="table-responsive">

            <table class="table table-hover">

                <colgroup>
                    <col style="width:4%">
                    <col style="width:14%">
                    <col style="width:19%">
                    <col style="width:7%">
                    <col style="width:12%">
                    <col style="width:12%">
                    <col style="width:12%">
                    <col style="width:20%">
                </colgroup>

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($result) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td>
                                <div class="fw-semibold">
                                    <?= ePeminjaman($row['nama_lengkap']) ?>
                                </div>

                                <small class="text-muted">
                                    <?= tanggalPeminjaman($row['tgl_pengajuan']) ?>
                                </small>
                            </td>

                            <td>
                                <div class="item-info">

                                    <?php if (!empty($row['gambar'])): ?>
                                        <img
                                            src="<?= ePeminjaman(gambarPeminjaman($row['gambar'])) ?>"
                                            alt="Barang"
                                            onerror="this.style.display='none'"
                                        >
                                    <?php else: ?>
                                        <div class="item-placeholder">
                                            <i class="bi bi-box-seam"></i>
                                        </div>
                                    <?php endif; ?>

                                    <div>
                                        <div class="item-name">
                                            <?= ePeminjaman($row['nama_barang']) ?>
                                        </div>

                                        <div class="item-code">
                                            <?= ePeminjaman($row['kode_barang']) ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td><?= (int) $row['jumlah'] ?></td>

                            <td>
                                <?= tanggalPeminjaman($row['tgl_pinjam']) ?>
                            </td>

                            <td>
                                <?= tanggalPeminjaman($row['tgl_kembali_rencana']) ?>
                            </td>

                            <td>
                                <span class="status-badge status-<?= badgeStatusPeminjaman($row['status']) ?>">
                                    <?= ucfirst(ePeminjaman($row['status'])) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($row['status'] === 'menunggu'): ?>

                                    <div class="d-flex gap-1">

                                        <form method="POST"
                                            onsubmit="return confirm('Setujui pengajuan ini?')">

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_peminjaman"
                                                value="<?= (int) $row['id_peminjaman'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi"
                                                value="setujui"
                                            >

                                            <button type="submit" class="btn btn-success btn-action">
                                                <i class="bi bi-check-lg"></i>
                                                Setujui
                                            </button>

                                        </form>

                                        <form method="POST"
                                            onsubmit="return confirm('Tolak pengajuan ini?')">

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_peminjaman"
                                                value="<?= (int) $row['id_peminjaman'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi"
                                                value="tolak"
                                            >

                                            <button type="submit" class="btn btn-danger btn-action">
                                                <i class="bi bi-x-lg"></i>
                                                Tolak
                                            </button>

                                        </form>

                                    </div>

                                <?php else: ?>

                                    <span class="text-muted small">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Sudah diproses
                                    </span>

                                <?php endif; ?>

                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <i class="bi bi-inbox"></i>
                                <p class="mb-0">
                                    Data peminjaman tidak ditemukan.
                                </p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
