
<?php
require_once __DIR__ . '/../config/config.php';
wajib_admin_petugas();

$cari = trim($_GET['cari'] ?? '');
$status = trim($_GET['status'] ?? '');

$statusValid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap AS nama_peminjam,
        b.kode_barang,
        b.nama_barang,
        pet.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    LEFT JOIN users pet ON p.id_petugas = pet.id_user
    WHERE 1=1
";

$types = '';
$params = [];

if ($cari !== '') {
    $sql .= " AND (
        u.nama_lengkap LIKE ?
        OR b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
    )";

    $keyword = "%{$cari}%";
    $types .= 'sss';
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($status, $statusValid, true)) {
    $sql .= " AND p.status = ?";
    $types .= 's';
    $params[] = $status;
}

$sql .= " ORDER BY p.id_peminjaman DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Gagal menyiapkan query: ' . e(mysqli_error($conn)));
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$jumlahStatus = [
    'menunggu' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'dikembalikan' => 0
];

$totalPeminjaman = 0;

$queryJumlah = mysqli_query($conn, "
    SELECT status, COUNT(*) AS total
    FROM peminjaman
    GROUP BY status
");

if ($queryJumlah) {
    while ($row = mysqli_fetch_assoc($queryJumlah)) {
        if (isset($jumlahStatus[$row['status']])) {
            $jumlahStatus[$row['status']] = (int) $row['total'];
        }

        $totalPeminjaman += (int) $row['total'];
    }
}

function badgeStatus($status)
{
    $kelas = [
        'menunggu' => 'waiting',
        'disetujui' => 'approved',
        'ditolak' => 'rejected',
        'dikembalikan' => 'returned'
    ];

    $label = ucfirst($status);
    $class = $kelas[$status] ?? 'waiting';

    return '<span class="status-badge ' . $class . '">
        <span class="status-dot"></span>' .
        htmlspecialchars($label, ENT_QUOTES, 'UTF-8') .
    '</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Peminjaman | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #315efb;
            --background: #f5f7fb;
            --text: #25324b;
            --muted: #8993a7;
            --border: #edf0f5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 13px;
        }

        /* KONTEN UTAMA */
        .main-content {
            margin-left: 250px;
            padding: 30px 35px;
            min-height: 100vh;
        }

        .page-title {
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -.7px;
        }

        .page-subtitle {
            color: var(--muted);
            font-size: 13px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            padding: 9px 14px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(20,40,80,.04);
        }

        .profile-icon {
            width: 36px;
            height: 36px;
            display: grid;
            place-items: center;
            background: #eaf0ff;
            color: var(--primary);
            border-radius: 10px;
            font-size: 17px;
        }

        /* KARTU STATISTIK */
        .stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 19px;
            height: 100%;
            transition: .2s;
            box-shadow: 0 3px 15px rgba(20,40,80,.025);
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(20,40,80,.07);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-size: 19px;
        }

        .icon-blue {
            background: #eaf0ff;
            color: #315efb;
        }

        .icon-orange {
            background: #fff4df;
            color: #e99a20;
        }

        .icon-green {
            background: #e4f8ed;
            color: #16a36a;
        }

        .icon-red {
            background: #ffeded;
            color: #e05252;
        }

        .icon-purple {
            background: #f0eaff;
            color: #8758db;
        }

        .stat-label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 500;
        }

        .stat-number {
            font-size: 27px;
            font-weight: 800;
            margin-top: 12px;
            margin-bottom: 0;
            letter-spacing: -.8px;
        }

        /* KARTU KONTEN */
        .content-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            box-shadow: 0 3px 15px rgba(20,40,80,.025);
        }

        .content-header {
            padding: 22px 23px;
            border-bottom: 1px solid var(--border);
        }

        .content-body {
            padding: 22px 23px;
        }

        .section-title {
            font-size: 16px;
            font-weight: 700;
        }

        /* FORM PENCARIAN */
        .form-control,
        .form-select {
            min-height: 42px;
            border: 1px solid #e5e9f0;
            border-radius: 9px;
            font-size: 12px;
            box-shadow: none !important;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary);
        }

        .search-box {
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 13px;
            top: 13px;
            color: #9aa4b5;
        }

        .search-box input {
            padding-left: 38px;
        }

        .btn-search {
            background: var(--primary);
            color: white;
            border-radius: 9px;
            padding: 10px 17px;
            font-size: 12px;
            font-weight: 600;
        }

        .btn-search:hover {
            background: #244bd4;
            color: white;
        }

        .btn-reset {
            border: 1px solid #e5e9f0;
            background: white;
            color: #64748b;
            border-radius: 9px;
            padding: 10px 15px;
            font-size: 12px;
        }

        /* TABEL */
        .table {
            margin-bottom: 0;
            white-space: nowrap;
        }

        .table thead th {
            background: #f8faff;
            color: #778399;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 15px 13px;
            border-bottom: 1px solid var(--border);
        }

        .table tbody td {
            padding: 15px 13px;
            border-bottom: 1px solid #f0f2f6;
            vertical-align: middle;
            font-size: 12px;
        }

        .table tbody tr:hover {
            background: #fafbff;
        }

        .number-cell {
            color: #9aa4b5;
            font-weight: 600;
        }

        .user-name {
            font-weight: 700;
            color: #263653;
        }

        .item-name {
            font-weight: 600;
            color: #34425d;
        }

        .sub-text {
            display: block;
            color: #9aa4b5;
            font-size: 10px;
            margin-top: 4px;
        }

        /* STATUS */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .waiting {
            background: #fff5df;
            color: #c88a17;
        }

        .approved {
            background: #e6f8ee;
            color: #16965c;
        }

        .rejected {
            background: #ffeded;
            color: #d94c4c;
        }

        .returned {
            background: #eaf0ff;
            color: #315efb;
        }

        /* DATA KOSONG */
        .empty-state {
            padding: 55px 20px !important;
            text-align: center;
            color: var(--muted);
        }

        .empty-state i {
            font-size: 35px;
            display: block;
            margin-bottom: 10px;
            color: #c3ccda;
        }

        .footer-note {
            color: #9aa4b5;
            font-size: 11px;
            margin-top: 20px;
            text-align: center;
        }

        /* RESPONSIVE */
        @media(max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 18px;
            }

            .page-title {
                font-size: 21px;
            }

            .admin-profile {
                display: none;
            }

            .content-body,
            .content-header {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<?php
if ($_SESSION['role'] === 'petugas') {
    require_once __DIR__ . '/../includes/sidebar_petugas.php';
} else {
    require_once __DIR__ . '/../includes/sidebar_admin.php';
}
?>

<main class="main-content">

    <!-- HEADER -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <div class="text-primary fw-semibold mb-2">
                <i class="bi bi-grid me-1"></i>
                Dashboard / Peminjaman
            </div>

            <h2 class="page-title mb-1">Data Peminjaman</h2>

            <p class="page-subtitle mb-0">
                Pantau dan kelola seluruh aktivitas peminjaman barang.
            </p>
        </div>

        <div class="admin-profile">
            <div class="profile-icon">
                <i class="bi bi-person-fill"></i>
            </div>

            <div>
                <div class="fw-bold">Administrator</div>
                <small class="text-muted">Sistem SIPINJAM</small>
            </div>
        </div>
    </div>

    <!-- STATISTIK -->
    <div class="row g-3 mb-4">

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Peminjaman</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= $totalPeminjaman; ?>
                </h3>

                <small class="text-muted">Seluruh pengajuan</small>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Menunggu</span>
                    <div class="stat-icon icon-orange">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= $jumlahStatus['menunggu']; ?>
                </h3>

                <small class="text-muted">Menunggu persetujuan</small>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Disetujui</span>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= $jumlahStatus['disetujui']; ?>
                </h3>

                <small class="text-muted">Peminjaman aktif</small>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Ditolak</span>
                    <div class="stat-icon icon-red">
                        <i class="bi bi-x-circle"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= $jumlahStatus['ditolak']; ?>
                </h3>

                <small class="text-muted">Pengajuan ditolak</small>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Dikembalikan</span>
                    <div class="stat-icon icon-purple">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= $jumlahStatus['dikembalikan']; ?>
                </h3>

                <small class="text-muted">Selesai dipinjam</small>
            </div>
        </div>

    </div>

    <!-- DAFTAR PEMINJAMAN -->
    <div class="content-card">

        <div class="content-header d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <h5 class="section-title mb-1">
                    Daftar Peminjaman
                </h5>

                <small class="text-muted">
                    Informasi lengkap transaksi peminjaman barang
                </small>
            </div>

            <span class="badge text-primary bg-primary-subtle px-3 py-2">
                <i class="bi bi-database me-1"></i>
                <?= mysqli_num_rows($result); ?> Data
            </span>

        </div>

        <div class="content-body">

            <!-- PENCARIAN DAN FILTER -->
            <form method="GET" class="row g-2 mb-4">

                <div class="col-lg-6">
                    <div class="search-box">
                        <i class="bi bi-search"></i>

                        <input
                            type="text"
                            name="cari"
                            class="form-control"
                            placeholder="Cari nama peminjam, kode barang, atau nama barang..."
                            value="<?= e($cari); ?>"
                        >
                    </div>
                </div>

                <div class="col-lg-3 col-md-5">
                    <select name="status" class="form-select">
                        <option value="">Semua Status</option>

                        <?php foreach ($statusValid as $item): ?>
                            <option
                                value="<?= e($item); ?>"
                                <?= $status === $item ? 'selected' : ''; ?>
                            >
                                <?= e(ucfirst($item)); ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-lg-3 col-md-7 d-flex gap-2">

                    <button type="submit" class="btn btn-search">
                        <i class="bi bi-search me-1"></i>
                        Cari
                    </button>

                    <a href="peminjaman.php" class="btn btn-reset">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Reset
                    </a>

                </div>

            </form>

            <!-- TABEL PEMINJAMAN -->
            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Peminjam</th>
                            <th>Barang</th>
                            <th>Jumlah</th>
                            <th>Pengajuan</th>
                            <th>Tgl Pinjam</th>
                            <th>Rencana Kembali</th>
                            <th>Petugas</th>
                            <th>Status</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($result)): ?>

                            <tr>

                                <td class="number-cell">
                                    <?= $no++; ?>
                                </td>

                                <td>
                                    <span class="user-name">
                                        <?= e($row['nama_peminjam']); ?>
                                    </span>

                                    <span class="sub-text">
                                        ID #<?= (int) $row['id_peminjaman']; ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="item-name">
                                        <?= e($row['nama_barang']); ?>
                                    </span>

                                    <span class="sub-text">
                                        <?= e($row['kode_barang']); ?>
                                    </span>
                                </td>

                                <td class="fw-semibold">
                                    <?= (int) $row['jumlah']; ?> Unit
                                </td>

                                <td>
                                    <?= $row['tgl_pengajuan']
                                        ? date('d M Y', strtotime($row['tgl_pengajuan']))
                                        : '-'; ?>
                                </td>

                                <td>
                                    <?= $row['tgl_pinjam']
                                        ? date('d M Y', strtotime($row['tgl_pinjam']))
                                        : '-'; ?>
                                </td>

                                <td>
                                    <?= $row['tgl_kembali_rencana']
                                        ? date('d M Y', strtotime($row['tgl_kembali_rencana']))
                                        : '-'; ?>
                                </td>

                                <td>
                                    <?= e($row['nama_petugas'] ?? '-'); ?>
                                </td>

                                <td>
                                    <?= badgeStatus($row['status']); ?>
                                </td>

                                <td>
                                    <?= e($row['catatan'] ?: '-'); ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10" class="empty-state">
                                <i class="bi bi-inbox"></i>

                                <strong class="d-block mb-1">
                                    Data tidak ditemukan
                                </strong>

                                <span>
                                    Belum ada data peminjaman atau pencarian tidak cocok.
                                </span>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

    <!-- FOOTER -->
    <div class="footer-note">
        SIPINJAM &copy; <?= date('Y'); ?> —
        Sistem Informasi Peminjaman Barang
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
