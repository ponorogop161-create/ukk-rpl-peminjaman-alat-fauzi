
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];
$namaPengguna = $_SESSION['nama_lengkap'] ?? 'Peminjam';

// =====================================
// STATISTIK PEMINJAMAN
// =====================================
$statistik = [
    'total' => 0,
    'menunggu' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'dikembalikan' => 0
];

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'menunggu') AS menunggu,
        SUM(status = 'disetujui') AS disetujui,
        SUM(status = 'ditolak') AS ditolak,
        SUM(status = 'dikembalikan') AS dikembalikan
     FROM peminjaman
     WHERE id_user = ?"
);

mysqli_stmt_bind_param($stmt, 'i', $idUser);
mysqli_stmt_execute($stmt);

$dataStatistik = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if ($dataStatistik) {
    foreach ($statistik as $key => $value) {
        $statistik[$key] = (int) ($dataStatistik[$key] ?? 0);
    }
}

// =====================================
// JUMLAH BARANG TERSEDIA
// =====================================
$queryBarang = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total
     FROM barang
     WHERE stok > 0"
);

$totalBarang = $queryBarang
    ? (int) mysqli_fetch_assoc($queryBarang)['total']
    : 0;

// =====================================
// PEMINJAMAN TERBARU
// =====================================
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        b.nama_barang,
        b.kode_barang
     FROM peminjaman p
     INNER JOIN barang b ON p.id_barang = b.id_barang
     WHERE p.id_user = ?
     ORDER BY p.id_peminjaman DESC
     LIMIT 5"
);

mysqli_stmt_bind_param($stmt, 'i', $idUser);
mysqli_stmt_execute($stmt);

$resultTerbaru = mysqli_stmt_get_result($stmt);

// =====================================
// DATA GRAFIK 6 BULAN TERAKHIR
// =====================================
$labelBulan = [];
$dataGrafik = [];

for ($i = 5; $i >= 0; $i--) {
    $tanggal = new DateTime("first day of -$i month");
    $labelBulan[] = $tanggal->format('M Y');
    $dataGrafik[] = 0;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        DATE_FORMAT(tgl_pengajuan, '%Y-%m') AS bulan,
        COUNT(*) AS total
     FROM peminjaman
     WHERE id_user = ?
       AND tgl_pengajuan >= DATE_FORMAT(
            DATE_SUB(CURDATE(), INTERVAL 5 MONTH),
            '%Y-%m-01'
       )
     GROUP BY DATE_FORMAT(tgl_pengajuan, '%Y-%m')
     ORDER BY bulan"
);

mysqli_stmt_bind_param($stmt, 'i', $idUser);
mysqli_stmt_execute($stmt);

$resultGrafik = mysqli_stmt_get_result($stmt);

$dataBulan = [];

while ($row = mysqli_fetch_assoc($resultGrafik)) {
    $dataBulan[$row['bulan']] = (int) $row['total'];
}

mysqli_stmt_close($stmt);

foreach ($labelBulan as $index => $label) {
    $tanggal = DateTime::createFromFormat('!M Y', $label);
    $key = $tanggal->format('Y-m');

    $dataGrafik[$index] = $dataBulan[$key] ?? 0;
}

// =====================================
// BADGE STATUS
// =====================================
function badgeStatusPeminjam($status)
{
    $statusClass = [
        'menunggu' => 'status-menunggu',
        'disetujui' => 'status-disetujui',
        'ditolak' => 'status-ditolak',
        'dikembalikan' => 'status-dikembalikan'
    ];

    $class = $statusClass[$status] ?? 'status-menunggu';

    return '<span class="status-badge ' . $class . '">' .
        htmlspecialchars(ucfirst($status)) .
        '</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Peminjam | SIPINJAM</title>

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

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 27px;
        }

        .page-title {
            font-size: 25px;
            font-weight: 800;
            color: #172b4d;
            margin-bottom: 7px;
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
        }

        .welcome-card {
            background: linear-gradient(120deg, #1d4f9c, #2877e5);
            border-radius: 16px;
            padding: 27px 30px;
            color: #fff;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }

        .welcome-card h4 {
            font-size: 21px;
            font-weight: 800;
            margin-bottom: 9px;
        }

        .welcome-card p {
            color: #dbe8ff;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .welcome-card .btn {
            background: #fff;
            color: #2463d3;
            font-size: 12px;
            font-weight: 700;
            border-radius: 8px;
            padding: 10px 15px;
            border: 0;
        }

        .welcome-decoration {
            position: absolute;
            right: 45px;
            top: 12px;
            font-size: 115px;
            opacity: .13;
        }

        .stat-card, .content-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 21px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(30,50,90,.035);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .icon-blue {
            background: #eaf2ff;
            color: #2870e8;
        }

        .icon-orange {
            background: #fff3df;
            color: #ed9b22;
        }

        .icon-green {
            background: #e4f8ed;
            color: #20a464;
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
        }

        .stat-label {
            font-size: 12px;
            color: #8995a8;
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

        .chart-container {
            height: 270px;
            position: relative;
            margin-top: 20px;
        }

        .table-responsive {
            border: 1px solid #edf0f5;
            border-radius: 11px;
        }

        .table {
            margin: 0;
            min-width: 700px;
        }

        .table thead th {
            background: #f8fafd;
            color: #7d899c;
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            padding: 15px 13px;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px 13px;
            font-size: 12px;
            color: #59677e;
            vertical-align: middle;
            border-color: #f0f2f6;
        }

        .borrower-item {
            font-weight: 700;
            color: #263852;
        }

        .item-code {
            font-size: 10px;
            color: #9aa6b8;
            margin-top: 4px;
        }

        .status-badge {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-menunggu {
            background: #fff3df;
            color: #d58b14;
        }

        .status-disetujui {
            background: #e4f8ed;
            color: #168b50;
        }

        .status-ditolak {
            background: #ffebeb;
            color: #d94d4d;
        }

        .status-dikembalikan {
            background: #eaf2ff;
            color: #2463d3;
        }

        .empty-state {
            padding: 40px 15px !important;
            text-align: center;
            color: #9aa6b8 !important;
        }

        .empty-state i {
            font-size: 35px;
            display: block;
            margin-bottom: 10px;
        }

        .quick-link {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 14px;
            border: 1px solid #edf0f5;
            border-radius: 11px;
            text-decoration: none;
            color: #26334d;
            margin-top: 12px;
            transition: .2s;
        }

        .quick-link:hover {
            border-color: #b9d1fa;
            background: #f8fbff;
        }

        .quick-icon {
            width: 40px;
            height: 40px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #eaf2ff;
            color: #2870e8;
            border-radius: 10px;
            font-size: 18px;
        }

        .quick-link strong {
            font-size: 12px;
            display: block;
        }

        .quick-link small {
            font-size: 10px;
            color: #929daf;
        }

        .footer-note {
            color: #9aa6b8;
            font-size: 11px;
            margin-top: 22px;
        }

        @media(max-width:768px) {
            .main-content {
                margin-left: 0;
                padding: 18px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-title {
                font-size: 22px;
            }

            .welcome-decoration {
                right: 10px;
                font-size: 85px;
            }

            .welcome-card {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h3 class="page-title">Dashboard Peminjam</h3>
            <p class="page-subtitle">
                Ringkasan aktivitas peminjaman barang Anda.
            </p>
        </div>

        <div class="header-label">
            <i class="bi bi-person-circle me-1"></i>
            PANEL PEMINJAM
        </div>
    </div>

    <!-- Sambutan -->
    <div class="welcome-card">
        <div class="welcome-decoration">
            <i class="bi bi-box-seam"></i>
        </div>

        <h4>Selamat datang, <?= htmlspecialchars($namaPengguna) ?>!</h4>

        <p>
            Selamat datang di SIPINJAM. Pantau pengajuan dan riwayat
            peminjaman barang Anda melalui dashboard ini.
        </p>

        <a href="<?= BASE_URL ?>peminjam/barang.php" class="btn">
            <i class="bi bi-search me-1"></i>
            Lihat Barang
        </a>
    </div>

    <!-- Statistik -->
    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Peminjaman</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['total']) ?>
                </div>
                <div class="stat-label">Seluruh pengajuan Anda</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Menunggu</span>
                    <div class="stat-icon icon-orange">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['menunggu']) ?>
                </div>
                <div class="stat-label">Menunggu persetujuan petugas</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Disetujui</span>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['disetujui']) ?>
                </div>
                <div class="stat-label">Peminjaman telah disetujui</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Dikembalikan</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['dikembalikan']) ?>
                </div>
                <div class="stat-label">Barang telah dikembalikan</div>
            </div>
        </div>

    </div>

    <div class="row g-4 mb-4">

        <!-- Grafik -->
        <div class="col-lg-8">
            <div class="content-card">
                <h5 class="section-title">Aktivitas Peminjaman</h5>
                <p class="section-description">
                    Jumlah pengajuan peminjaman selama enam bulan terakhir.
                </p>

                <div class="chart-container">
                    <canvas id="grafikPeminjaman"></canvas>
                </div>
            </div>
        </div>

        <!-- Akses cepat -->
        <div class="col-lg-4">
            <div class="content-card">
                <h5 class="section-title">Akses Cepat</h5>
                <p class="section-description">
                    Menu yang sering digunakan.
                </p>

                <a href="<?= BASE_URL ?>peminjam/barang.php" class="quick-link">
                    <div class="quick-icon">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <div>
                        <strong>Data Barang</strong>
                        <small>Lihat barang yang tersedia</small>
                    </div>
                    <i class="bi bi-chevron-right ms-auto"></i>
                </a>

                <a href="<?= BASE_URL ?>peminjam/peminjaman.php" class="quick-link">
                    <div class="quick-icon">
                        <i class="bi bi-clipboard-plus"></i>
                    </div>
                    <div>
                        <strong>Ajukan Peminjaman</strong>
                        <small>Buat pengajuan peminjaman baru</small>
                    </div>
                    <i class="bi bi-chevron-right ms-auto"></i>
                </a>

                <a href="<?= BASE_URL ?>peminjam/riwayat.php" class="quick-link">
                    <div class="quick-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <strong>Riwayat Peminjaman</strong>
                        <small>Pantau status pengajuan</small>
                    </div>
                    <i class="bi bi-chevron-right ms-auto"></i>
                </a>

                <a href="<?= BASE_URL ?>peminjam/profil.php" class="quick-link">
                    <div class="quick-icon">
                        <i class="bi bi-person-gear"></i>
                    </div>
                    <div>
                        <strong>Profil Saya</strong>
                        <small>Lihat informasi akun</small>
                    </div>
                    <i class="bi bi-chevron-right ms-auto"></i>
                </a>
            </div>
        </div>

    </div>

    <!-- Peminjaman terbaru -->
    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="section-title">Peminjaman Terbaru</h5>
                <p class="section-description">
                    Lima pengajuan peminjaman terakhir Anda.
                </p>
            </div>

            <a href="<?= BASE_URL ?>peminjam/riwayat.php"
               class="btn btn-sm btn-outline-primary"
               style="font-size:11px">
                Lihat Semua
            </a>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (mysqli_num_rows($resultTerbaru) > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($resultTerbaru)): ?>
                            <tr>
                                <td><?= $no++ ?></td>

                                <td>
                                    <div class="borrower-item">
                                        <?= htmlspecialchars($row['nama_barang']) ?>
                                    </div>
                                    <div class="item-code">
                                        <?= htmlspecialchars($row['kode_barang']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= (int) $row['jumlah'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['tgl_pengajuan']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['tgl_pinjam']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['tgl_kembali_rencana']) ?>
                                </td>

                                <td>
                                    <?= badgeStatusPeminjam($row['status']) ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-state">
                                <i class="bi bi-inbox"></i>
                                <strong class="d-block text-dark mb-1">
                                    Belum ada peminjaman
                                </strong>
                                Silakan ajukan peminjaman barang untuk memulai.
                            </td>
                        </tr>

                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="footer-note">
            <i class="bi bi-shield-check me-1"></i>
            SIPINJAM — Sistem Informasi Peminjaman Barang
        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const ctx = document.getElementById('grafikPeminjaman');

new Chart(ctx, {
    type: 'bar',

    data: {
        labels: <?= json_encode($labelBulan) ?>,

        datasets: [{
            label: 'Jumlah Peminjaman',
            data: <?= json_encode($dataGrafik) ?>,
            backgroundColor: '#2870e8',
            borderRadius: 7,
            maxBarThickness: 45
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0
                },
                grid: {
                    color: '#edf0f5'
                }
            },

            x: {
                grid: {
                    display: false
                }
            }
        }
    }
});
</script>

</body>
</html>
