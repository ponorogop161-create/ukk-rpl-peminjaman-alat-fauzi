
<?php
require_once __DIR__ . '/../config/config.php';
wajib_admin_petugas();

// Pencarian
$cari = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        pg.id_pengembalian,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan,
        p.id_peminjaman,
        p.jumlah,
        u.nama_lengkap AS nama_peminjam,
        b.nama_barang,
        b.kode_barang,
        pet.nama_lengkap AS nama_petugas
    FROM pengembalian pg
    INNER JOIN peminjaman p
        ON pg.id_peminjaman = p.id_peminjaman
    INNER JOIN users u
        ON p.id_user = u.id_user
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    LEFT JOIN users pet
        ON pg.id_petugas = pet.id_user
    WHERE 1=1
";

$types = '';
$params = [];

if ($cari !== '') {
    $sql .= "
        AND (
            u.nama_lengkap LIKE ?
            OR b.nama_barang LIKE ?
            OR b.kode_barang LIKE ?
        )
    ";

    $keyword = "%{$cari}%";
    $types .= 'sss';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

$sql .= " ORDER BY pg.id_pengembalian DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Statistik pengembalian
$statistik = [
    'total' => 0,
    'terlambat' => 0,
    'tepat_waktu' => 0,
    'total_denda' => 0
];

$queryStatistik = mysqli_query($conn, "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN hari_terlambat > 0 THEN 1 ELSE 0 END) AS terlambat,
        SUM(CASE WHEN hari_terlambat <= 0 THEN 1 ELSE 0 END) AS tepat_waktu,
        COALESCE(SUM(denda), 0) AS total_denda
    FROM pengembalian
");

if ($queryStatistik) {
    $dataStatistik = mysqli_fetch_assoc($queryStatistik);
    $statistik = array_merge($statistik, $dataStatistik);
}

function kondisiBadge($kondisi)
{
    $kondisi = strtolower(trim((string) $kondisi));

    if ($kondisi === 'baik') {
        return '<span class="condition-badge good">Baik</span>';
    }

    if ($kondisi === 'rusak ringan') {
        return '<span class="condition-badge warning">Rusak Ringan</span>';
    }

    if ($kondisi === 'rusak berat') {
        return '<span class="condition-badge danger">Rusak Berat</span>';
    }

    return '<span class="condition-badge neutral">' .
        htmlspecialchars($kondisi ?: '-', ENT_QUOTES, 'UTF-8') .
    '</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Pengembalian | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #315efb;
            --dark: #172b4d;
            --background: #f5f7fb;
            --muted: #8993a7;
            --border: #edf0f5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: #25324b;
            font-family: 'Inter', sans-serif;
            font-size: 13px;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            height: 100vh;
            padding: 25px 18px;
            background: var(--dark);
            color: white;
            overflow-y: auto;
            z-index: 100;
        }

        .sidebar a {
            display: block;
            padding: 12px 14px;
            margin-bottom: 5px;
            color: #cbd5e1;
            text-decoration: none;
            border-radius: 9px;
            transition: .2s;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #29456f;
            color: white;
        }

        .main-content {
            margin-left: 250px;
            padding: 30px 35px;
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

        .stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 19px;
            height: 100%;
            box-shadow: 0 3px 15px rgba(20,40,80,.025);
            transition: .2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(20,40,80,.07);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-size: 19px;
        }

        .icon-blue { background: #eaf0ff; color: #315efb; }
        .icon-green { background: #e4f8ed; color: #16a36a; }
        .icon-orange { background: #fff4df; color: #e99a20; }
        .icon-purple { background: #f0eaff; color: #8758db; }

        .stat-label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 500;
        }

        .stat-number {
            font-size: 25px;
            font-weight: 800;
            margin-top: 12px;
            margin-bottom: 0;
            letter-spacing: -.8px;
        }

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

        .form-control {
            min-height: 42px;
            border: 1px solid #e5e9f0;
            border-radius: 9px;
            font-size: 12px;
            box-shadow: none !important;
        }

        .form-control:focus {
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

        .condition-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .good { background: #e6f8ee; color: #16965c; }
        .warning { background: #fff5df; color: #c88a17; }
        .danger { background: #ffeded; color: #d94c4c; }
        .neutral { background: #f0f2f6; color: #64748b; }

        .fine {
            font-weight: 700;
            color: #25324b;
        }

        .late {
            color: #d94c4c;
            font-weight: 700;
        }

        .ontime {
            color: #16965c;
            font-weight: 700;
        }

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

        @media(max-width: 768px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main-content {
                margin-left: 0;
                padding: 20px 14px;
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

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <div class="text-primary fw-semibold mb-2">
                <i class="bi bi-grid me-1"></i> Dashboard / Pengembalian
            </div>

            <h2 class="page-title mb-1">Data Pengembalian</h2>

            <p class="page-subtitle mb-0">
                Pantau riwayat pengembalian dan kondisi barang.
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

    <!-- Statistik -->
    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Pengembalian</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>
                </div>
                <h3 class="stat-number">
                    <?= (int) $statistik['total']; ?>
                </h3>
                <small class="text-muted">Seluruh transaksi</small>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Tepat Waktu</span>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <h3 class="stat-number">
                    <?= (int) $statistik['tepat_waktu']; ?>
                </h3>
                <small class="text-muted">Tanpa keterlambatan</small>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Terlambat</span>
                    <div class="stat-icon icon-orange">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <h3 class="stat-number">
                    <?= (int) $statistik['terlambat']; ?>
                </h3>
                <small class="text-muted">Melewati tanggal rencana</small>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-12">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Denda</span>
                    <div class="stat-icon icon-purple">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>
                <h3 class="stat-number" style="font-size:21px">
                    <?= rupiah($statistik['total_denda']); ?>
                </h3>
                <small class="text-muted">Akumulasi seluruh denda</small>
            </div>
        </div>

    </div>

    <!-- Tabel Pengembalian -->
    <div class="content-card">

        <div class="content-header d-flex justify-content-between align-items-center">
            <div>
                <h5 class="section-title mb-1">Riwayat Pengembalian</h5>
                <small class="text-muted">
                    Daftar barang yang telah dikembalikan
                </small>
            </div>

            <span class="badge text-primary bg-primary-subtle px-3 py-2">
                <i class="bi bi-database me-1"></i>
                <?= mysqli_num_rows($result); ?> Data
            </span>
        </div>

        <div class="content-body">

            <!-- Pencarian -->
            <form method="GET" class="row g-2 mb-4">

                <div class="col-lg-8">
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

                <div class="col-lg-4 d-flex gap-2">
                    <button type="submit" class="btn btn-search">
                        <i class="bi bi-search me-1"></i> Cari
                    </button>

                    <a href="pengembalian.php" class="btn btn-reset">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </a>
                </div>

            </form>

            <!-- Tabel -->
            <div class="table-responsive">
                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Peminjam</th>
                            <th>Barang</th>
                            <th>Jumlah</th>
                            <th>Tanggal Kembali</th>
                            <th>Kondisi Barang</th>
                            <th>Keterlambatan</th>
                            <th>Denda</th>
                            <th>Petugas</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($result)): ?>

                            <tr>
                                <td class="text-muted fw-semibold">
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
                                    <?= $row['tgl_kembali']
                                        ? date('d M Y', strtotime($row['tgl_kembali']))
                                        : '-'; ?>
                                </td>

                                <td>
                                    <?= kondisiBadge($row['kondisi_kembali']); ?>
                                </td>

                                <td>
                                    <?php if ((int) $row['hari_terlambat'] > 0): ?>
                                        <span class="late">
                                            <?= (int) $row['hari_terlambat']; ?> Hari
                                        </span>
                                    <?php else: ?>
                                        <span class="ontime">
                                            <i class="bi bi-check-circle me-1"></i>
                                            Tepat Waktu
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="fine">
                                    <?= rupiah($row['denda']); ?>
                                </td>

                                <td>
                                    <?= e($row['nama_petugas'] ?? '-'); ?>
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
                                    Belum Ada Data Pengembalian
                                </strong>
                                <span>
                                    Data pengembalian akan muncul setelah petugas memproses pengembalian barang.
                                </span>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>
            </div>

        </div>
    </div>

    <div class="footer-note">
        SIPINJAM &copy; <?= date('Y'); ?> — Sistem Informasi Peminjaman Barang
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
