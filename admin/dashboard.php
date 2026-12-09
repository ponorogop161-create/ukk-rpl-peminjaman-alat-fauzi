
<?php
require_once __DIR__ . '/../config/config.php';

wajib_admin();

// =====================================
// FUNGSI MENGHITUNG DATA
// =====================================
function hitung_data($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $data = mysqli_fetch_assoc($result);
    return (int) ($data['total'] ?? 0);
}

// =====================================
// DATA RINGKASAN
// =====================================
$totalBarang = hitung_data(
    $conn,
    "SELECT COUNT(*) AS total FROM barang"
);

$totalPengguna = hitung_data(
    $conn,
    "SELECT COUNT(*) AS total FROM users"
);

$totalPeminjaman = hitung_data(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman"
);

$totalMenunggu = hitung_data(
    $conn,
    "SELECT COUNT(*) AS total
     FROM peminjaman
     WHERE status = 'menunggu'"
);

// =====================================
// GRAFIK 1: PEMINJAMAN PER BULAN
// =====================================
$labelBulan = [];
$dataPeminjamanBulan = [];

$namaBulan = [
    1 => 'Jan',
    2 => 'Feb',
    3 => 'Mar',
    4 => 'Apr',
    5 => 'Mei',
    6 => 'Jun',
    7 => 'Jul',
    8 => 'Agu',
    9 => 'Sep',
    10 => 'Okt',
    11 => 'Nov',
    12 => 'Des'
];

$awalPeriode = date('Y-m-01', strtotime('-5 months'));

for ($i = 5; $i >= 0; $i--) {
    $tanggal = strtotime("-$i months");
    $key = date('Y-m', $tanggal);

    $labelBulan[] =
        $namaBulan[(int) date('n', $tanggal)] .
        ' ' .
        date('Y', $tanggal);

    $dataPeminjamanBulan[$key] = 0;
}

$sqlGrafikBulan = "
    SELECT
        DATE_FORMAT(tgl_pinjam, '%Y-%m') AS bulan,
        COUNT(*) AS total
    FROM peminjaman
    WHERE tgl_pinjam >= '$awalPeriode'
    GROUP BY DATE_FORMAT(tgl_pinjam, '%Y-%m')
    ORDER BY bulan ASC
";

$resultGrafikBulan = mysqli_query($conn, $sqlGrafikBulan);

if ($resultGrafikBulan) {
    while ($row = mysqli_fetch_assoc($resultGrafikBulan)) {
        if (isset($dataPeminjamanBulan[$row['bulan']])) {
            $dataPeminjamanBulan[$row['bulan']] =
                (int) $row['total'];
        }
    }
}

$dataPeminjamanBulan = array_values($dataPeminjamanBulan);

// =====================================
// GRAFIK 2: KONDISI BARANG
// =====================================
$kondisiBarang = [
    'baik' => 0,
    'rusak ringan' => 0,
    'rusak berat' => 0
];

$resultKondisi = mysqli_query(
    $conn,
    "SELECT kondisi, COUNT(*) AS total
     FROM barang
     GROUP BY kondisi"
);

if ($resultKondisi) {
    while ($row = mysqli_fetch_assoc($resultKondisi)) {
        $kondisi = strtolower($row['kondisi']);

        if (isset($kondisiBarang[$kondisi])) {
            $kondisiBarang[$kondisi] = (int) $row['total'];
        }
    }
}

// =====================================
// GRAFIK 3: STATUS PEMINJAMAN
// =====================================
$statusPeminjaman = [
    'menunggu' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'dikembalikan' => 0
];

$resultStatus = mysqli_query(
    $conn,
    "SELECT status, COUNT(*) AS total
     FROM peminjaman
     GROUP BY status"
);

if ($resultStatus) {
    while ($row = mysqli_fetch_assoc($resultStatus)) {
        $status = strtolower($row['status']);

        if (isset($statusPeminjaman[$status])) {
            $statusPeminjaman[$status] = (int) $row['total'];
        }
    }
}

// =====================================
// PEMINJAMAN TERBARU
// =====================================
$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap,
        b.nama_barang
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN barang b ON p.id_barang = b.id_barang
    ORDER BY p.id_peminjaman DESC
    LIMIT 5
";

$resultPeminjaman = mysqli_query($conn, $sql);

// =====================================
// FUNGSI WARNA STATUS
// =====================================
function warna_status($status)
{
    switch (strtolower($status)) {
        case 'menunggu':
            return 'warning';

        case 'disetujui':
            return 'success';

        case 'ditolak':
            return 'danger';

        case 'dikembalikan':
            return 'primary';

        default:
            return 'secondary';
    }
}

// =====================================
// DATA CHART.JS
// =====================================
$jsonOptions =
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP;

$chartBulan = json_encode(
    $dataPeminjamanBulan,
    $jsonOptions
);

$chartLabelBulan = json_encode(
    $labelBulan,
    $jsonOptions
);

$chartKondisi = json_encode(
    array_values($kondisiBarang),
    $jsonOptions
);

$chartStatus = json_encode(
    array_values($statusPeminjaman),
    $jsonOptions
);

$namaAdmin = $_SESSION['nama_lengkap'] ?? 'Administrator';
$tanggalHariIni = date('d-m-Y');
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Admin - SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --navy: #172b4d;
            --background: #f4f7fc;
            --white: #ffffff;
            --text: #1e293b;
            --muted: #64748b;
            --border: #e8edf5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: 'Inter', sans-serif;
        }

        .main-content {
            margin-left: 250px;
            min-height: 100vh;
            padding: 30px;
        }

        /* HEADER */
        .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .page-title {
            font-size: 25px;
            font-weight: 800;
            margin: 0 0 7px;
            letter-spacing: -0.7px;
        }

        .page-description {
            color: var(--muted);
            font-size: 13px;
            margin: 0;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .date-box {
            display: flex;
            align-items: center;
            gap: 9px;
            background: white;
            padding: 11px 15px;
            border: 1px solid var(--border);
            border-radius: 11px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 600;
        }

        .date-box i {
            color: var(--primary);
            font-size: 17px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 11px;
            background: white;
            padding: 8px 13px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .profile-icon {
            width: 40px;
            height: 40px;
            background: #eaf1ff;
            color: var(--primary);
            border-radius: 11px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .profile-name {
            font-size: 12px;
            font-weight: 750;
            color: var(--text);
            margin-bottom: 3px;
        }

        .profile-role {
            color: var(--muted);
            font-size: 11px;
        }

        /* WELCOME */
        .welcome-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(120deg, #1e40af, #2563eb, #3b82f6);
            color: white;
            border-radius: 17px;
            padding: 27px 30px;
            margin-bottom: 28px;
            box-shadow: 0 8px 25px rgba(37, 99, 235, .15);
        }

        .welcome-card::after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            right: -50px;
            top: -110px;
            border: 35px solid rgba(255,255,255,.09);
            border-radius: 50%;
        }

        .welcome-card::before {
            content: "";
            position: absolute;
            width: 150px;
            height: 150px;
            right: 100px;
            bottom: -110px;
            background: rgba(255,255,255,.08);
            border-radius: 50%;
        }

        .welcome-content {
            position: relative;
            z-index: 1;
        }

        .welcome-title {
            font-size: 21px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .welcome-description {
            font-size: 12px;
            color: rgba(255,255,255,.85);
            margin: 0;
        }

        /* SECTION */
        .section-heading {
            margin-bottom: 15px;
        }

        .section-title {
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 5px;
        }

        .section-subtitle {
            font-size: 12px;
            color: var(--muted);
            margin: 0;
        }

        /* STAT CARD */
        .stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 20px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .025);
            transition: .25s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(15, 23, 42, .07);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .stat-label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 650;
        }

        .stat-icon {
            width: 45px;
            height: 45px;
            border-radius: 13px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 21px;
        }

        .icon-blue {
            color: #2563eb;
            background: #eaf1ff;
        }

        .icon-green {
            color: #059669;
            background: #e5f8f0;
        }

        .icon-purple {
            color: #7c3aed;
            background: #f1eaff;
        }

        .icon-orange {
            color: #d97706;
            background: #fff4df;
        }

        .stat-number {
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -1px;
            margin: 14px 0 3px;
        }

        .stat-caption {
            color: #94a3b8;
            font-size: 11px;
        }

        /* QUICK ACCESS */
        .quick-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 20px;
            height: 100%;
            transition: .2s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 14px;
            color: var(--text);
        }

        .quick-card:hover {
            border-color: #bfdbfe;
            transform: translateY(-3px);
            box-shadow: 0 7px 20px rgba(15, 23, 42, .05);
            color: var(--primary);
        }

        .quick-icon {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: #edf3ff;
            color: var(--primary);
            font-size: 20px;
            flex-shrink: 0;
        }

        .quick-title {
            font-size: 12px;
            font-weight: 750;
            margin-bottom: 4px;
        }

        .quick-description {
            color: var(--muted);
            font-size: 10px;
            margin: 0;
        }

        /* CHART */
        .chart-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 22px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .025);
        }

        .chart-header {
            margin-bottom: 20px;
        }

        .chart-title {
            font-size: 15px;
            font-weight: 800;
            margin: 0 0 5px;
        }

        .chart-description {
            font-size: 11px;
            color: var(--muted);
            margin: 0;
        }

        .chart-container {
            position: relative;
            height: 280px;
            width: 100%;
        }

        .chart-container.small {
            height: 260px;
        }

        /* TABLE */
        .table-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .025);
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .table-title {
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 5px;
        }

        .table-description {
            color: var(--muted);
            font-size: 11px;
            margin: 0;
        }

        .btn-view {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: #edf3ff;
            color: var(--primary);
            text-decoration: none;
            padding: 10px 14px;
            border-radius: 9px;
            font-size: 11px;
            font-weight: 700;
            transition: .2s;
            white-space: nowrap;
        }

        .btn-view:hover {
            background: var(--primary);
            color: white;
        }

        .table {
            margin: 0;
            min-width: 750px;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 14px 12px;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        .table tbody td {
            font-size: 12px;
            padding: 15px 12px;
            border-color: #f0f2f6;
            color: #475569;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background: #fafcff;
        }

        .borrower-name {
            font-weight: 750;
            color: #1e293b;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 7px;
            font-size: 10px;
            font-weight: 750;
            text-transform: capitalize;
        }

        .status-warning {
            color: #a16207;
            background: #fef3c7;
        }

        .status-success {
            color: #047857;
            background: #d1fae5;
        }

        .status-danger {
            color: #b91c1c;
            background: #fee2e2;
        }

        .status-primary {
            color: #1d4ed8;
            background: #dbeafe;
        }

        .status-secondary {
            color: #475569;
            background: #e2e8f0;
        }

        /* FOOTER */
        .dashboard-footer {
            text-align: center;
            color: #94a3b8;
            font-size: 11px;
            padding: 25px 0 5px;
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .main-content {
                padding: 22px;
            }

            .page-title {
                font-size: 22px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 18px 14px;
            }

            .top-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .header-right {
                width: 100%;
                flex-wrap: wrap;
            }

            .admin-profile {
                flex: 1;
            }

            .welcome-card {
                padding: 22px;
            }

            .welcome-title {
                font-size: 18px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-number {
                font-size: 25px;
            }

            .chart-card,
            .table-card {
                padding: 16px;
            }

            .chart-container {
                height: 250px;
            }

            .chart-container.small {
                height: 230px;
            }
        }

        @media (max-width: 400px) {
            .table-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .date-box {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<main class="main-content">

    <!-- HEADER -->
    <header class="top-header">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-description">
                Ringkasan informasi dan aktivitas sistem SIPINJAM.
            </p>
        </div>

        <div class="header-right">

            <div class="date-box">
                <i class="bi bi-calendar3"></i>
                <?= date('d F Y') ?>
            </div>

            <div class="admin-profile">
                <div class="profile-icon">
                    <i class="bi bi-person-fill"></i>
                </div>

                <div>
                    <div class="profile-name">
                        <?= e($namaAdmin) ?>
                    </div>
                    <div class="profile-role">
                        Administrator
                    </div>
                </div>
            </div>

        </div>
    </header>

    <!-- WELCOME -->
    <section class="welcome-card">
        <div class="welcome-content">
            <h2 class="welcome-title">
                Selamat datang, <?= e($namaAdmin) ?>!
            </h2>

            <p class="welcome-description">
                Kelola data inventaris, peminjaman, dan pengembalian
                barang dengan mudah melalui SIPINJAM.
            </p>
        </div>
    </section>

    <!-- STATISTIK -->
    <section class="mb-4">

        <div class="section-heading">
            <h2 class="section-title">Ringkasan Data</h2>
            <p class="section-subtitle">
                Informasi keseluruhan data dalam sistem.
            </p>
        </div>

        <div class="row g-3">

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <span class="stat-label">Total Barang</span>
                        <div class="stat-icon icon-blue">
                            <i class="bi bi-box-seam"></i>
                        </div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalBarang) ?>
                    </div>

                    <div class="stat-caption">
                        Barang inventaris terdaftar
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <span class="stat-label">Total Pengguna</span>
                        <div class="stat-icon icon-green">
                            <i class="bi bi-people"></i>
                        </div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalPengguna) ?>
                    </div>

                    <div class="stat-caption">
                        Akun pengguna sistem
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <span class="stat-label">Total Peminjaman</span>
                        <div class="stat-icon icon-purple">
                            <i class="bi bi-clipboard-check"></i>
                        </div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalPeminjaman) ?>
                    </div>

                    <div class="stat-caption">
                        Seluruh transaksi peminjaman
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <span class="stat-label">Menunggu Persetujuan</span>
                        <div class="stat-icon icon-orange">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalMenunggu) ?>
                    </div>

                    <div class="stat-caption">
                        Peminjaman perlu diperiksa
                    </div>
                </div>
            </div>

        </div>
    </section>

    <!-- AKSES CEPAT -->
    <section class="mb-4">

        <div class="section-heading">
            <h2 class="section-title">Akses Cepat</h2>
            <p class="section-subtitle">
                Akses menu pengelolaan sistem dengan cepat.
            </p>
        </div>

        <div class="row g-3">

            <div class="col-12 col-md-6 col-xl-3">
                <a href="barang.php" class="quick-card">
                    <div class="quick-icon">
                        <i class="bi bi-box-seam"></i>
                    </div>

                    <div>
                        <div class="quick-title">Data Barang</div>
                        <p class="quick-description">
                            Kelola inventaris barang
                        </p>
                    </div>
                </a>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <a href="peminjaman.php" class="quick-card">
                    <div class="quick-icon">
                        <i class="bi bi-clipboard-check"></i>
                    </div>

                    <div>
                        <div class="quick-title">Peminjaman</div>
                        <p class="quick-description">
                            Kelola transaksi peminjaman
                        </p>
                    </div>
                </a>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <a href="pengembalian.php" class="quick-card">
                    <div class="quick-icon">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>

                    <div>
                        <div class="quick-title">Pengembalian</div>
                        <p class="quick-description">
                            Kelola pengembalian barang
                        </p>
                    </div>
                </a>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <a href="laporan.php" class="quick-card">
                    <div class="quick-icon">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                    </div>

                    <div>
                        <div class="quick-title">Laporan</div>
                        <p class="quick-description">
                            Lihat laporan sistem
                        </p>
                    </div>
                </a>
            </div>

        </div>
    </section>

    <!-- GRAFIK -->
    <section class="mb-4">

        <div class="section-heading">
            <h2 class="section-title">Grafik Statistik</h2>
            <p class="section-subtitle">
                Visualisasi data inventaris dan aktivitas peminjaman.
            </p>
        </div>

        <!-- GRAFIK PEMINJAMAN BULANAN -->
        <div class="row g-3 mb-3">

            <div class="col-12">
                <div class="chart-card">

                    <div class="chart-header">
                        <h3 class="chart-title">
                            <i class="bi bi-bar-chart-line text-primary me-2"></i>
                            Peminjaman per Bulan
                        </h3>

                        <p class="chart-description">
                            Jumlah transaksi peminjaman selama enam bulan terakhir.
                        </p>
                    </div>

                    <div class="chart-container">
                        <canvas id="grafikPeminjaman"></canvas>
                    </div>

                </div>
            </div>

        </div>

        <!-- GRAFIK KONDISI DAN STATUS -->
        <div class="row g-3">

            <div class="col-12 col-lg-6">
                <div class="chart-card">

                    <div class="chart-header">
                        <h3 class="chart-title">
                            <i class="bi bi-pie-chart text-success me-2"></i>
                            Kondisi Barang
                        </h3>

                        <p class="chart-description">
                            Perbandingan kondisi seluruh barang inventaris.
                        </p>
                    </div>

                    <div class="chart-container small">
                        <canvas id="grafikKondisi"></canvas>
                    </div>

                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="chart-card">

                    <div class="chart-header">
                        <h3 class="chart-title">
                            <i class="bi bi-pie-chart-fill text-primary me-2"></i>
                            Status Peminjaman
                        </h3>

                        <p class="chart-description">
                            Jumlah transaksi berdasarkan status peminjaman.
                        </p>
                    </div>

                    <div class="chart-container small">
                        <canvas id="grafikStatus"></canvas>
                    </div>

                </div>
            </div>

        </div>

    </section>

    <!-- PEMINJAMAN TERBARU -->
    <section class="table-card">

        <div class="table-header">
            <div>
                <h2 class="table-title">Peminjaman Terbaru</h2>

                <p class="table-description">
                    Lima transaksi peminjaman terakhir yang tercatat.
                </p>
            </div>

            <a href="peminjaman.php" class="btn-view">
                Lihat Semua
                <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <div class="table-responsive">

            <table class="table align-middle">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($resultPeminjaman && mysqli_num_rows($resultPeminjaman) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($resultPeminjaman)): ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td>
                                <div class="borrower-name">
                                    <?= e($row['nama_lengkap']) ?>
                                </div>
                            </td>

                            <td>
                                <?= e($row['nama_barang']) ?>
                            </td>

                            <td>
                                <strong><?= (int) $row['jumlah'] ?></strong>
                            </td>

                            <td>
                                <?= e($row['tgl_pinjam']) ?>
                            </td>

                            <td>
                                <?= e($row['tgl_kembali_rencana']) ?>
                            </td>

                            <td>
                                <?php $warna = warna_status($row['status']); ?>

                                <span class="status-badge status-<?= e($warna) ?>">
                                    <?= e(ucfirst($row['status'])) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="text-center py-5">

                            <div class="text-secondary mb-2">
                                <i class="bi bi-inbox fs-2"></i>
                            </div>

                            <div class="fw-semibold text-secondary">
                                Belum ada data peminjaman.
                            </div>

                            <small class="text-secondary">
                                Transaksi peminjaman akan ditampilkan di sini.
                            </small>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- FOOTER -->
    <footer class="dashboard-footer">
        &copy; <?= date('Y') ?> SIPINJAM
        <span class="mx-1">|</span>
        Sistem Informasi Peminjaman Alat dan Barang
    </footer>

</main>

<!-- CHART.JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    // DATA DARI DATABASE
    const labelBulan = <?= $chartLabelBulan ?>;
    const dataBulan = <?= $chartBulan ?>;
    const dataKondisi = <?= $chartKondisi ?>;
    const dataStatus = <?= $chartStatus ?>;

    // PENGATURAN UMUM
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.color = '#64748b';

    // TOOLTIP
    const tooltipStyle = {
        backgroundColor: '#172b4d',
        padding: 12,
        cornerRadius: 8,
        titleFont: {
            weight: 'bold'
        },
        displayColors: false
    };

    // =====================================
    // GRAFIK PEMINJAMAN PER BULAN
    // =====================================
    new Chart(document.getElementById('grafikPeminjaman'), {
        type: 'bar',

        data: {
            labels: labelBulan,

            datasets: [{
                label: 'Jumlah Peminjaman',
                data: dataBulan,

                backgroundColor: [
                    '#bfdbfe',
                    '#93c5fd',
                    '#60a5fa',
                    '#3b82f6',
                    '#2563eb',
                    '#1d4ed8'
                ],

                hoverBackgroundColor: '#1e40af',
                borderRadius: 8,
                borderSkipped: false,
                maxBarThickness: 55
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            animation: {
                duration: 1000
            },

            plugins: {
                legend: {
                    display: false
                },

                tooltip: tooltipStyle
            },

            scales: {
                x: {
                    grid: {
                        display: false
                    },

                    border: {
                        display: false
                    }
                },

                y: {
                    beginAtZero: true,

                    ticks: {
                        precision: 0,
                        stepSize: 1
                    },

                    grid: {
                        color: '#eef2f7'
                    },

                    border: {
                        display: false,
                        dash: [4, 4]
                    }
                }
            }
        }
    });

    // =====================================
    // GRAFIK KONDISI BARANG
    // =====================================
    new Chart(document.getElementById('grafikKondisi'), {
        type: 'doughnut',

        data: {
            labels: [
                'Baik',
                'Rusak Ringan',
                'Rusak Berat'
            ],

            datasets: [{
                data: dataKondisi,

                backgroundColor: [
                    '#10b981',
                    '#f59e0b',
                    '#ef4444'
                ],

                borderColor: '#ffffff',
                borderWidth: 4,
                hoverOffset: 9
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',

            plugins: {
                tooltip: tooltipStyle,

                legend: {
                    position: 'bottom',

                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 18,

                        font: {
                            size: 11
                        }
                    }
                }
            }
        }
    });

    // =====================================
    // GRAFIK STATUS PEMINJAMAN
    // =====================================
    new Chart(document.getElementById('grafikStatus'), {
        type: 'doughnut',

        data: {
            labels: [
                'Menunggu',
                'Disetujui',
                'Ditolak',
                'Dikembalikan'
            ],

            datasets: [{
                data: dataStatus,

                backgroundColor: [
                    '#f59e0b',
                    '#10b981',
                    '#ef4444',
                    '#3b82f6'
                ],

                borderColor: '#ffffff',
                borderWidth: 4,
                hoverOffset: 9
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',

            plugins: {
                tooltip: tooltipStyle,

                legend: {
                    position: 'bottom',

                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 15,

                        font: {
                            size: 11
                        }
                    }
                }
            }
        }
    });
</script>

</body>
</html>
