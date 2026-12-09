
<?php
require_once __DIR__ . '/../config/config.php';

wajib_petugas();

// Statistik peminjaman
$statistik = [
    'total_peminjaman' => 0,
    'menunggu' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'dikembalikan' => 0,
    'total_barang' => 0
];

$queryStatistik = mysqli_query($conn, "
    SELECT
        COUNT(*) AS total_peminjaman,
        SUM(status = 'menunggu') AS menunggu,
        SUM(status = 'disetujui') AS disetujui,
        SUM(status = 'ditolak') AS ditolak,
        SUM(status = 'dikembalikan') AS dikembalikan
    FROM peminjaman
");

if ($queryStatistik) {
    $data = mysqli_fetch_assoc($queryStatistik);

    foreach ($data as $key => $value) {
        $statistik[$key] = (int) ($value ?? 0);
    }
}

// Total barang
$queryBarang = mysqli_query($conn, "
    SELECT COUNT(*) AS total FROM barang
");

if ($queryBarang) {
    $statistik['total_barang'] = (int) mysqli_fetch_assoc($queryBarang)['total'];
}

// Grafik peminjaman 6 bulan terakhir
$labels = [];
$dataGrafik = [];

for ($i = 5; $i >= 0; $i--) {
    $bulan = date('Y-m', strtotime("-$i months"));

    $labels[] = date('M Y', strtotime($bulan . '-01'));
    $dataGrafik[$bulan] = 0;
}

$queryGrafik = mysqli_query($conn, "
    SELECT
        DATE_FORMAT(tgl_pengajuan, '%Y-%m') AS bulan,
        COUNT(*) AS jumlah
    FROM peminjaman
    WHERE tgl_pengajuan >= DATE_FORMAT(
        DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01'
    )
    GROUP BY DATE_FORMAT(tgl_pengajuan, '%Y-%m')
    ORDER BY bulan ASC
");

if ($queryGrafik) {
    while ($row = mysqli_fetch_assoc($queryGrafik)) {
        if (isset($dataGrafik[$row['bulan']])) {
            $dataGrafik[$row['bulan']] = (int) $row['jumlah'];
        }
    }
}

$dataGrafik = array_values($dataGrafik);

// Peminjaman terbaru
$queryTerbaru = mysqli_query($conn, "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.status,
        u.nama_lengkap AS nama_peminjam,
        b.nama_barang,
        b.kode_barang
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    ORDER BY p.id_peminjaman DESC
    LIMIT 7
");

function badgeDashboardPetugas($status)
{
    $class = [
        'menunggu' => 'status-menunggu',
        'disetujui' => 'status-disetujui',
        'ditolak' => 'status-ditolak',
        'dikembalikan' => 'status-dikembalikan'
    ];

    $warna = $class[$status] ?? 'status-default';

    return '<span class="status-badge ' . $warna . '">' .
        htmlspecialchars(ucfirst($status)) .
        '</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Petugas | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
            margin-bottom: 28px;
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

        /* Statistik */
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

        .icon-purple {
            background: #f0eaff;
            color: #805ad5;
        }

        .stat-number {
            font-size: 29px;
            font-weight: 800;
            color: #172b4d;
            margin-top: 17px;
            line-height: 1;
        }

        .stat-label {
            font-size: 12px;
            color: #8995a8;
            margin-top: 9px;
            font-weight: 500;
        }

        /* Card konten */
        .content-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 23px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(30, 50, 90, .035);
        }

        .section-title {
            font-size: 15px;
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
            position: relative;
            height: 290px;
            margin-top: 20px;
        }

        /* Tabel */
        .table-responsive {
            border: 1px solid #edf0f5;
            border-radius: 10px;
            margin-top: 20px;
        }

        .table {
            min-width: 650px;
            margin: 0;
        }

        .table thead th {
            background: #f8fafd;
            color: #7d899c;
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 14px;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px;
            font-size: 12px;
            color: #59677e;
            vertical-align: middle;
        }

        .borrower-name {
            color: #263852;
            font-weight: 700;
        }

        .item-code {
            font-size: 10px;
            color: #9aa6b8;
            margin-top: 4px;
        }

        .status-badge {
            display: inline-block;
            border-radius: 20px;
            padding: 7px 10px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-menunggu {
            background: #fff5df;
            color: #d58b14;
        }

        .status-disetujui {
            background: #e6f8ee;
            color: #19965a;
        }

        .status-ditolak {
            background: #ffebeb;
            color: #d94d4d;
        }

        .status-dikembalikan {
            background: #edf0f5;
            color: #68768a;
        }

        .status-default {
            background: #edf0f5;
            color: #68768a;
        }

        .btn-view {
            color: #2463d3;
            background: #eaf2ff;
            padding: 9px 13px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
        }

        .btn-view:hover {
            background: #dbe9ff;
            color: #174fae;
        }

        .empty-state {
            text-align: center;
            padding: 35px !important;
            color: #9aa6b8 !important;
        }

        .footer-note {
            font-size: 11px;
            color: #9aa6b8;
            margin-top: 22px;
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

            .page-title {
                font-size: 22px;
            }

            .content-card {
                padding: 16px;
            }

            .chart-container {
                height: 250px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_petugas.php'; ?>

<main class="main-content">

    <!-- Header -->
    <div class="page-header">
        <div>
            <h3 class="page-title">Dashboard Petugas</h3>
            <p class="page-subtitle">
                Ringkasan informasi dan aktivitas peminjaman barang.
            </p>
        </div>

        <div class="header-label">
            <i class="bi bi-person-badge me-1"></i>
            PANEL PETUGAS
        </div>
    </div>

    <!-- Statistik -->
    <div class="row g-3 mb-4">

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label mt-0">Total Barang</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['total_barang']) ?>
                </div>
                <div class="stat-label">Data barang tersedia</div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label mt-0">Peminjaman</span>
                    <div class="stat-icon icon-purple">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['total_peminjaman']) ?>
                </div>
                <div class="stat-label">Total pengajuan</div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label mt-0">Menunggu</span>
                    <div class="stat-icon icon-orange">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['menunggu']) ?>
                </div>
                <div class="stat-label">Menunggu persetujuan</div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label mt-0">Disetujui</span>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['disetujui']) ?>
                </div>
                <div class="stat-label">Peminjaman disetujui</div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label mt-0">Dikembalikan</span>
                    <div class="stat-icon icon-red">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($statistik['dikembalikan']) ?>
                </div>
                <div class="stat-label">Barang telah kembali</div>
            </div>
        </div>

    </div>

    <!-- Grafik -->
    <div class="row g-3 mb-4">

        <div class="col-lg-8">
            <div class="content-card">

                <h5 class="section-title">Grafik Peminjaman</h5>
                <p class="section-description">
                    Jumlah pengajuan peminjaman selama 6 bulan terakhir.
                </p>

                <div class="chart-container">
                    <canvas id="grafikPeminjaman"></canvas>
                </div>

            </div>
        </div>

        <div class="col-lg-4">
            <div class="content-card">

                <h5 class="section-title">Status Peminjaman</h5>
                <p class="section-description">
                    Perbandingan status seluruh pengajuan.
                </p>

                <div class="chart-container">
                    <canvas id="grafikStatus"></canvas>
                </div>

                <div class="text-center mt-3">
                    <small class="text-secondary">
                        Total <?= number_format($statistik['total_peminjaman']) ?> peminjaman
                    </small>
                </div>

            </div>
        </div>

    </div>

    <!-- Peminjaman terbaru -->
    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <h5 class="section-title">Peminjaman Terbaru</h5>
                <p class="section-description mb-0">
                    Informasi pengajuan peminjaman terakhir.
                </p>
            </div>

            <a href="peminjaman.php" class="btn-view">
                Lihat Semua <i class="bi bi-arrow-right ms-1"></i>
            </a>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($queryTerbaru && mysqli_num_rows($queryTerbaru) > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($queryTerbaru)): ?>

                            <tr>
                                <td><?= $no++ ?></td>

                                <td>
                                    <div class="borrower-name">
                                        <?= htmlspecialchars($row['nama_peminjam']) ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="fw-semibold">
                                        <?= htmlspecialchars($row['nama_barang']) ?>
                                    </div>
                                    <div class="item-code">
                                        <?= htmlspecialchars($row['kode_barang']) ?>
                                    </div>
                                </td>

                                <td>
                                    <strong><?= (int) $row['jumlah'] ?></strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['tgl_pengajuan']) ?>
                                </td>

                                <td>
                                    <?= badgeDashboardPetugas($row['status']) ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                Belum ada data peminjaman.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="footer-note">
        <i class="bi bi-shield-check me-1"></i>
        SIPINJAM — Sistem Informasi Peminjaman Barang
    </div>

</main>

<script>
const labelsBulan = <?= json_encode($labels) ?>;
const dataPeminjaman = <?= json_encode($dataGrafik) ?>;

const ctxPeminjaman = document
    .getElementById('grafikPeminjaman')
    .getContext('2d');

new Chart(ctxPeminjaman, {
    type: 'line',
    data: {
        labels: labelsBulan,
        datasets: [{
            label: 'Jumlah Peminjaman',
            data: dataPeminjaman,
            borderColor: '#2870e8',
            backgroundColor: 'rgba(40,112,232,0.10)',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBackgroundColor: '#2870e8'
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
                    color: '#f0f2f6'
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

const ctxStatus = document
    .getElementById('grafikStatus')
    .getContext('2d');

new Chart(ctxStatus, {
    type: 'doughnut',
    data: {
        labels: [
            'Menunggu',
            'Disetujui',
            'Ditolak',
            'Dikembalikan'
        ],
        datasets: [{
            data: [
                <?= $statistik['menunggu'] ?>,
                <?= $statistik['disetujui'] ?>,
                <?= $statistik['ditolak'] ?>,
                <?= $statistik['dikembalikan'] ?>
            ],
            backgroundColor: [
                '#edaa35',
                '#20a464',
                '#e25353',
                '#8995a8'
            ],
            borderWidth: 0,
            hoverOffset: 5
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '70%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    padding: 17,
                    font: {
                        size: 10
                    }
                }
            }
        }
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
