
<?php
require_once __DIR__ . '/../config/config.php';

wajib_petugas();

// ========================================
// PENCARIAN
// ========================================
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

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Gagal menyiapkan query pengembalian.');
}

// Tambahkan pencarian
if ($cari !== '') {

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
        WHERE
            u.nama_lengkap LIKE ?
            OR b.nama_barang LIKE ?
            OR b.kode_barang LIKE ?
        ORDER BY pg.id_pengembalian DESC
    ";

    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        die('Gagal menyiapkan pencarian pengembalian.');
    }

    $keyword = "%{$cari}%";

    mysqli_stmt_bind_param(
        $stmt,
        "sss",
        $keyword,
        $keyword,
        $keyword
    );

} else {

    $sql .= " ORDER BY pg.id_pengembalian DESC";

    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        die('Gagal menyiapkan query pengembalian.');
    }
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// ========================================
// STATISTIK PENGEMBALIAN
// ========================================
$statistik = [
    'total' => 0,
    'terlambat' => 0,
    'tepat_waktu' => 0,
    'total_denda' => 0
];

$queryStatistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(
            CASE
                WHEN hari_terlambat > 0 THEN 1
                ELSE 0
            END
        ) AS terlambat,
        SUM(
            CASE
                WHEN hari_terlambat = 0 THEN 1
                ELSE 0
            END
        ) AS tepat_waktu,
        COALESCE(SUM(denda), 0) AS total_denda
     FROM pengembalian"
);

if ($queryStatistik) {

    $dataStatistik = mysqli_fetch_assoc($queryStatistik);

    $statistik['total'] =
        (int) $dataStatistik['total'];

    $statistik['terlambat'] =
        (int) $dataStatistik['terlambat'];

    $statistik['tepat_waktu'] =
        (int) $dataStatistik['tepat_waktu'];

    $statistik['total_denda'] =
        (float) $dataStatistik['total_denda'];
}

// ========================================
// FUNGSI FORMAT DATA
// ========================================
function ePengembalian($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatTanggalPengembalian($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime($tanggal);

    if ($timestamp === false) {
        return '-';
    }

    return date('d-m-Y', $timestamp);
}

// ========================================
// BADGE KONDISI BARANG
// ========================================
function badgeKondisiPetugas($kondisi)
{
    $class = [
        'baik' => 'kondisi-baik',
        'rusak ringan' => 'kondisi-ringan',
        'rusak berat' => 'kondisi-berat'
    ];

    $ikon = [
        'baik' => 'bi-check-circle',
        'rusak ringan' => 'bi-exclamation-circle',
        'rusak berat' => 'bi-x-circle'
    ];

    $kondisi = strtolower((string) $kondisi);

    $warna = $class[$kondisi] ?? 'kondisi-default';
    $icon = $ikon[$kondisi] ?? 'bi-info-circle';

    return '
        <span class="condition-badge ' . $warna . '">
            <i class="bi ' . $icon . '"></i>
            ' . ePengembalian(ucfirst($kondisi)) . '
        </span>
    ';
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

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f5f7fb;
            font-family: 'Inter', sans-serif;
            color: #26334d;
        }

        .main-content {
            margin-left: 250px;
            padding: 32px;
            min-height: 100vh;
        }

        /* HEADER */

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 28px;
        }

        .page-title {
            font-size: 25px;
            font-weight: 800;
            color: #172b4d;
            margin-bottom: 7px;
            letter-spacing: -.6px;
        }

        .page-subtitle {
            color: #8995a8;
            font-size: 13px;
            margin: 0;
        }

        .header-label {
            background: #eaf2ff;
            color: #2463d3;
            padding: 10px 15px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        /* STATISTIK */

        .stat-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 21px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(30, 50, 90, .035);
            transition: .2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(30, 50, 90, .08);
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
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .icon-blue {
            background: #eaf2ff;
            color: #2870e8;
        }

        .icon-green {
            background: #e4f8ed;
            color: #20a464;
        }

        .icon-orange {
            background: #fff3df;
            color: #ed9b22;
        }

        .icon-red {
            background: #ffeded;
            color: #e25353;
        }

        .stat-number {
            font-size: 27px;
            font-weight: 800;
            color: #172b4d;
            margin-top: 17px;
            line-height: 1.2;
        }

        .stat-label {
            font-size: 12px;
            color: #8995a8;
            margin-top: 9px;
            font-weight: 500;
        }

        /* KONTEN */

        .content-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 3px 12px rgba(30, 50, 90, .035);
        }

        .section-title {
            font-size: 16px;
            font-weight: 750;
            color: #172b4d;
            margin: 0;
        }

        .section-description {
            font-size: 12px;
            color: #929daf;
            margin-top: 5px;
        }

        .total-label {
            font-size: 12px;
            color: #8995a8;
            background: #f4f6fa;
            padding: 8px 12px;
            border-radius: 8px;
            white-space: nowrap;
        }

        /* PENCARIAN */

        .filter-area {
            display: flex;
            gap: 10px;
            margin: 23px 0;
        }

        .search-box {
            position: relative;
            flex: 1;
        }

        .search-box i {
            position: absolute;
            top: 50%;
            left: 14px;
            transform: translateY(-50%);
            color: #9aa6b8;
        }

        .search-box input {
            padding-left: 42px;
        }

        .form-control {
            min-height: 43px;
            border: 1px solid #e6eaf0;
            border-radius: 9px;
            font-size: 13px;
            color: #34445e;
            box-shadow: none !important;
        }

        .form-control:focus {
            border-color: #6b9df0;
        }

        .btn-search {
            background: #2463d3;
            color: white;
            border: none;
            border-radius: 9px;
            padding: 0 19px;
            font-size: 13px;
            font-weight: 600;
        }

        .btn-search:hover {
            background: #174fae;
            color: white;
        }

        .btn-reset {
            background: #f1f4f8;
            color: #61718a;
            border: none;
            border-radius: 9px;
            padding: 0 15px;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            text-decoration: none;
        }

        .btn-reset:hover {
            background: #e5eaf1;
            color: #34445e;
        }

        /* TABEL */

        .table-responsive {
            width: 100%;
            overflow-x: hidden;
            border: 1px solid #edf0f5;
            border-radius: 11px;
        }

        .table {
            width: 100%;
            min-width: 0;
            table-layout: fixed;
            margin: 0;
            border-collapse: collapse;
        }

        .table thead th {
            background: #f8fafd;
            color: #7d899c;
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .3px;
            padding: 14px 6px;
            border-bottom: 1px solid #edf0f5;
            white-space: normal;
            overflow-wrap: break-word;
            vertical-align: middle;
        }

        .table tbody td {
            padding: 14px 6px;
            font-size: 11px;
            color: #59677e;
            vertical-align: middle;
            border-color: #f0f2f6;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .table tbody tr:hover {
            background: #f9fbff;
        }

        .table th:first-child,
        .table td:first-child,
        .table th:nth-child(4),
        .table td:nth-child(4) {
            text-align: center;
        }

        /* NAMA PEMINJAM DAN BARANG */

        .borrower-name {
            font-size: 11px;
            font-weight: 700;
            color: #263852;
            overflow-wrap: anywhere;
        }

        .item-name {
            font-size: 11px;
            font-weight: 700;
            color: #34445e;
            overflow-wrap: anywhere;
        }

        .item-code {
            font-size: 10px;
            color: #9aa6b8;
            margin-top: 4px;
        }

        /* KONDISI */

        .condition-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            border-radius: 20px;
            padding: 6px 7px;
            font-size: 9px;
            font-weight: 700;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .kondisi-baik {
            background: #e6f8ee;
            color: #19965a;
        }

        .kondisi-ringan {
            background: #fff5df;
            color: #d58b14;
        }

        .kondisi-berat {
            background: #ffebeb;
            color: #d94d4d;
        }

        .kondisi-default {
            background: #edf0f5;
            color: #68768a;
        }

        /* KETERLAMBATAN DAN DENDA */

        .fine-value {
            color: #d94d4d;
            font-size: 10px;
            font-weight: 750;
        }

        .late-label {
            color: #d58b14;
            font-size: 10px;
            font-weight: 700;
        }

        .on-time-label {
            color: #19965a;
            font-size: 10px;
            font-weight: 700;
        }

        /* KOSONG */

        .empty-state {
            padding: 55px 15px !important;
            text-align: center;
            color: #9aa6b8 !important;
        }

        .empty-state i {
            font-size: 38px;
            display: block;
            margin-bottom: 12px;
        }

        .footer-note {
            color: #9aa6b8;
            font-size: 11px;
            margin-top: 17px;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {

            .main-content {
                padding: 22px;
            }

            .content-card {
                padding: 18px;
            }

            .table thead th {
                font-size: 9px;
                padding: 10px 4px;
            }

            .table tbody td {
                font-size: 10px;
                padding: 10px 4px;
            }

            .condition-badge {
                font-size: 8px;
                padding: 5px;
            }

        }

        @media(max-width: 768px) {

            .main-content {
                margin-left: 0;
                padding: 18px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .filter-area {
                flex-direction: column;
            }

            .filter-area > * {
                width: 100%;
                min-height: 43px;
            }

            .content-card {
                padding: 14px;
            }

            .page-title {
                font-size: 22px;
            }

            .table thead th {
                font-size: 8px;
                padding: 8px 3px;
            }

            .table tbody td {
                font-size: 9px;
                padding: 8px 3px;
            }

            .condition-badge {
                font-size: 7px;
                padding: 4px;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_petugas.php'; ?>

<main class="main-content">

    <!-- HEADER -->

    <div class="page-header">

        <div>
            <h3 class="page-title">Data Pengembalian</h3>

            <p class="page-subtitle">
                Pantau riwayat pengembalian dan kondisi barang.
            </p>
        </div>

        <div class="header-label">
            <i class="bi bi-arrow-return-left me-1"></i>
            PANEL PETUGAS
        </div>

    </div>

    <!-- STATISTIK -->

    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">

            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label mt-0">
                        Total Pengembalian
                    </span>

                    <div class="stat-icon icon-blue">
                        <i class="bi bi-box-seam"></i>
                    </div>

                </div>

                <div class="stat-number">
                    <?= number_format($statistik['total']) ?>
                </div>

                <div class="stat-label">
                    Seluruh pengembalian barang
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label mt-0">
                        Tepat Waktu
                    </span>

                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>

                </div>

                <div class="stat-number">
                    <?= number_format($statistik['tepat_waktu']) ?>
                </div>

                <div class="stat-label">
                    Pengembalian tepat waktu
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label mt-0">
                        Terlambat
                    </span>

                    <div class="stat-icon icon-orange">
                        <i class="bi bi-clock-history"></i>
                    </div>

                </div>

                <div class="stat-number">
                    <?= number_format($statistik['terlambat']) ?>
                </div>

                <div class="stat-label">
                    Pengembalian terlambat
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label mt-0">
                        Total Denda
                    </span>

                    <div class="stat-icon icon-red">
                        <i class="bi bi-cash-stack"></i>
                    </div>

                </div>

                <div class="stat-number" style="font-size:22px">
                    Rp <?= number_format($statistik['total_denda'], 0, ',', '.') ?>
                </div>

                <div class="stat-label">
                    Akumulasi denda keterlambatan
                </div>

            </div>

        </div>

    </div>

    <!-- DAFTAR PENGEMBALIAN -->

    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>

                <h5 class="section-title">
                    Riwayat Pengembalian
                </h5>

                <p class="section-description mb-0">
                    Daftar barang yang telah dikembalikan oleh peminjam.
                </p>

            </div>

            <div class="total-label">

                <i class="bi bi-database me-1"></i>

                <?= mysqli_num_rows($result) ?> data ditemukan

            </div>

        </div>

        <!-- PENCARIAN -->

        <form method="GET" class="filter-area">

            <div class="search-box">

                <i class="bi bi-search"></i>

                <input
                    type="text"
                    name="cari"
                    class="form-control"
                    placeholder="Cari nama peminjam, barang, atau kode..."
                    value="<?= ePengembalian($cari) ?>"
                >

            </div>

            <button type="submit" class="btn btn-search">

                <i class="bi bi-search me-1"></i>
                Cari

            </button>

            <a href="pengembalian.php" class="btn-reset">

                <i class="bi bi-arrow-counterclockwise me-1"></i>
                Reset

            </a>

        </form>

        
<!-- TABEL -->
<div class="table-responsive">

    <table class="table">

        <colgroup>
            <col style="width:4%">
            <col style="width:10%">
            <col style="width:12%">
            <col style="width:5%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:10%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:10%">
            <col style="width:13%">
        </colgroup>

        <thead>
            <tr>
                <th>No</th>
                <th>Peminjam</th>
                <th>Barang</th>
                <th>Jumlah</th>
                <th>Tanggal Kembali</th>
                <th>Kondisi</th>
                <th>Keterlambatan</th>
                <th>Denda</th>
                <th>Petugas</th>
                <th>Catatan</th>
                <th>Aksi</th>
            </tr>
        </thead>

        <tbody>

            <?php if (mysqli_num_rows($result) > 0): ?>

                <?php $no = 1; ?>

                <?php while ($row = mysqli_fetch_assoc($result)): ?>

                    <tr>

                        <!-- NOMOR -->
                        <td class="text-secondary fw-bold">
                            <?= $no++ ?>
                        </td>

                        <!-- PEMINJAM -->
                        <td>
                            <div class="borrower-name">
                                <?= ePengembalian($row['nama_peminjam']) ?>
                            </div>
                        </td>

                        <!-- BARANG -->
                        <td>
                            <div class="item-name">
                                <?= ePengembalian($row['nama_barang']) ?>
                            </div>

                            <div class="item-code">
                                <?= ePengembalian($row['kode_barang']) ?>
                            </div>
                        </td>

                        <!-- JUMLAH -->
                        <td>
                            <strong>
                                <?= (int) $row['jumlah'] ?>
                            </strong>
                        </td>

                        <!-- TANGGAL KEMBALI -->
                        <td>
                            <?= formatTanggalPengembalian($row['tgl_kembali']) ?>
                        </td>

                        <!-- KONDISI -->
                        <td>
                            <?= badgeKondisiPetugas($row['kondisi_kembali']) ?>
                        </td>

                        <!-- KETERLAMBATAN -->
                        <td>
                            <?php if ((int) $row['hari_terlambat'] > 0): ?>

                                <span class="late-label">
                                    <?= (int) $row['hari_terlambat'] ?> hari
                                </span>

                            <?php else: ?>

                                <span class="on-time-label">
                                    <i class="bi bi-check-circle me-1"></i>
                                    Tepat waktu
                                </span>

                            <?php endif; ?>
                        </td>

                        <!-- DENDA -->
                        <td>
                            <?php if ((float) $row['denda'] > 0): ?>

                                <span class="fine-value">
                                    Rp <?= number_format((float) $row['denda'], 0, ',', '.') ?>
                                </span>

                            <?php else: ?>

                                <span class="text-success fw-semibold">
                                    Rp 0
                                </span>

                            <?php endif; ?>
                        </td>

                        <!-- PETUGAS -->
                        <td>
                            <?= ePengembalian($row['nama_petugas'] ?? '-') ?>
                        </td>

                        <!-- CATATAN -->
                        <td>
                            <?= ePengembalian($row['catatan'] ?: '-') ?>
                        </td>

                        <!-- AKSI -->
                        <td class="text-center">
                            <a
                                href="struk_pengembalian.php?id=<?= (int) $row['id_peminjaman'] ?>"
                                class="btn btn-sm btn-primary"
                                target="_blank"
                                title="Cetak Struk Pengembalian"
                                style="font-size:10px; padding:6px 8px; border-radius:7px;"
                            >
                                <i class="bi bi-printer"></i>
                                Cetak
                            </a>
                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="11" class="empty-state">
                        <i class="bi bi-inbox"></i>

                        <strong class="d-block text-dark mb-1">
                            Data tidak ditemukan
                        </strong>

                        Belum ada data pengembalian yang sesuai.
                    </td>
                </tr>

            <?php endif; ?>

        </tbody>

    </table>

</div>


        <!-- FOOTER -->

        <div class="footer-note">

            <i class="bi bi-shield-check me-1"></i>

            SIPINJAM — Sistem Informasi Peminjaman Barang

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
