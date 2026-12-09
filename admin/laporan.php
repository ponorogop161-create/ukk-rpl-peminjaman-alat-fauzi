
<?php
require_once __DIR__ . '/../config/config.php';
wajib_admin();

// ========================================
// FILTER LAPORAN
// ========================================
$tanggalAwal  = trim($_GET['tanggal_awal'] ?? '');
$tanggalAkhir = trim($_GET['tanggal_akhir'] ?? '');
$status       = trim($_GET['status'] ?? '');

$statusValid = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dikembalikan'
];

function tanggalValidAdmin($tanggal)
{
    if ($tanggal === '') {
        return true;
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);

    return $date && $date->format('Y-m-d') === $tanggal;
}

if (!tanggalValidAdmin($tanggalAwal)) {
    $tanggalAwal = '';
}

if (!tanggalValidAdmin($tanggalAkhir)) {
    $tanggalAkhir = '';
}

if (
    $tanggalAwal !== '' &&
    $tanggalAkhir !== '' &&
    $tanggalAwal > $tanggalAkhir
) {
    $tanggalAwal = '';
    $tanggalAkhir = '';
}

if (!in_array($status, $statusValid, true)) {
    $status = '';
}

// ========================================
// FILTER SQL
// ========================================
$filterTanggal = '';
$filterStatus = '';
$types = '';
$params = [];

if ($tanggalAwal !== '' && $tanggalAkhir !== '') {
    $filterTanggal .= " AND DATE(p.tgl_pengajuan) BETWEEN ? AND ?";
    $types .= 'ss';
    $params[] = $tanggalAwal;
    $params[] = $tanggalAkhir;
} elseif ($tanggalAwal !== '') {
    $filterTanggal .= " AND DATE(p.tgl_pengajuan) >= ?";
    $types .= 's';
    $params[] = $tanggalAwal;
} elseif ($tanggalAkhir !== '') {
    $filterTanggal .= " AND DATE(p.tgl_pengajuan) <= ?";
    $types .= 's';
    $params[] = $tanggalAkhir;
}

if ($status !== '') {
    $filterStatus = " AND p.status = ?";
    $types .= 's';
    $params[] = $status;
}

$where = $filterTanggal . $filterStatus;

// ========================================
// QUERY DATA LAPORAN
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

        u.nama_lengkap AS nama_peminjam,

        b.nama_barang,
        b.kode_barang,

        pet.nama_lengkap AS nama_petugas,

        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda

    FROM peminjaman p

    INNER JOIN users u
        ON p.id_user = u.id_user

    INNER JOIN barang b
        ON p.id_barang = b.id_barang

    LEFT JOIN users pet
        ON p.id_petugas = pet.id_user

    LEFT JOIN pengembalian pg
        ON p.id_peminjaman = pg.id_peminjaman

    WHERE 1=1 $where

    ORDER BY p.id_peminjaman DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Gagal menyiapkan laporan: ' . e(mysqli_error($conn)));
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// ========================================
// QUERY STATISTIK
// Menghindari hitungan transaksi ganda
// ========================================
$sqlStatistik = "
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            CASE WHEN p.status = 'menunggu'
            THEN 1 ELSE 0 END
        ), 0) AS menunggu,

        COALESCE(SUM(
            CASE WHEN p.status = 'disetujui'
            THEN 1 ELSE 0 END
        ), 0) AS disetujui,

        COALESCE(SUM(
            CASE WHEN p.status = 'ditolak'
            THEN 1 ELSE 0 END
        ), 0) AS ditolak,

        COALESCE(SUM(
            CASE WHEN p.status = 'dikembalikan'
            THEN 1 ELSE 0 END
        ), 0) AS dikembalikan,

        COALESCE((
            SELECT SUM(pg.denda)
            FROM pengembalian pg
            INNER JOIN peminjaman px
                ON px.id_peminjaman = pg.id_peminjaman
            WHERE 1=1
            $filterTanggal
            " . ($status !== '' ? " AND px.status = ?" : "") . "
        ), 0) AS total_denda

    FROM peminjaman p

    WHERE 1=1 $where
";

$stmtStatistik = mysqli_prepare($conn, $sqlStatistik);

if (!$stmtStatistik) {
    die('Gagal mengambil statistik: ' . e(mysqli_error($conn)));
}

// Parameter subquery muncul lebih dahulu,
// kemudian parameter query utama.
$typesStatistik = '';
$paramsStatistik = [];

if ($tanggalAwal !== '' && $tanggalAkhir !== '') {
    $typesStatistik .= 'ss';
    $paramsStatistik[] = $tanggalAwal;
    $paramsStatistik[] = $tanggalAkhir;
} elseif ($tanggalAwal !== '') {
    $typesStatistik .= 's';
    $paramsStatistik[] = $tanggalAwal;
} elseif ($tanggalAkhir !== '') {
    $typesStatistik .= 's';
    $paramsStatistik[] = $tanggalAkhir;
}

if ($status !== '') {
    $typesStatistik .= 's';
    $paramsStatistik[] = $status;
}

$typesStatistik .= $types;
$paramsStatistik = array_merge($paramsStatistik, $params);

if ($typesStatistik !== '') {
    mysqli_stmt_bind_param(
        $stmtStatistik,
        $typesStatistik,
        ...$paramsStatistik
    );
}

mysqli_stmt_execute($stmtStatistik);
$statistik = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtStatistik)
);

// ========================================
// HELPER STATUS
// ========================================
function statusLaporan($status)
{
    $kelas = [
        'menunggu' => 'waiting',
        'disetujui' => 'approved',
        'ditolak' => 'rejected',
        'dikembalikan' => 'returned'
    ];

    $class = $kelas[$status] ?? 'waiting';

    return '<span class="status-badge ' . $class . '">' .
        htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') .
    '</span>';
}

// ========================================
// DATA ADMIN
// ========================================
$namaAdmin = $_SESSION['nama_lengkap']
    ?? $_SESSION['nama']
    ?? 'Administrator';

// ========================================
// NOMOR LAPORAN
// ========================================
$nomorLaporan = 'LP/SIPINJAM/' . date('m/Y') . '/001';

// ========================================
// PERIODE LAPORAN
// ========================================
if ($tanggalAwal !== '' && $tanggalAkhir !== '') {
    $periodeLaporan =
        date('d-m-Y', strtotime($tanggalAwal)) .
        ' s.d. ' .
        date('d-m-Y', strtotime($tanggalAkhir));
} elseif ($tanggalAwal !== '') {
    $periodeLaporan = 'Mulai ' .
        date('d-m-Y', strtotime($tanggalAwal));
} elseif ($tanggalAkhir !== '') {
    $periodeLaporan = 'Sampai ' .
        date('d-m-Y', strtotime($tanggalAkhir));
} else {
    $periodeLaporan = 'Seluruh Periode';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Peminjaman | SIPINJAM</title>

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

        .icon-blue { background: #eaf0ff; color: #315efb; }
        .icon-orange { background: #fff4df; color: #e99a20; }
        .icon-green { background: #e4f8ed; color: #16a36a; }
        .icon-red { background: #ffeded; color: #e05252; }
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

        .form-control,
        .form-select {
            min-height: 42px;
            border: 1px solid #e5e9f0;
            border-radius: 9px;
            font-size: 12px;
            box-shadow: none !important;
        }

        .form-label {
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            margin-bottom: 7px;
        }

        .btn-primary-custom {
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 9px;
            padding: 11px 17px;
            font-size: 12px;
            font-weight: 600;
        }

        .btn-primary-custom:hover {
            background: #244bd4;
            color: white;
        }

        .btn-light-custom {
            background: white;
            color: #64748b;
            border: 1px solid #e5e9f0;
            border-radius: 9px;
            padding: 10px 15px;
            font-size: 12px;
        }

        .btn-print {
            background: #172b4d;
            color: white;
            border-radius: 9px;
            padding: 10px 15px;
            font-size: 12px;
            font-weight: 600;
        }

        .btn-print:hover {
            background: #29456f;
            color: white;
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
            padding: 14px 13px;
            border-bottom: 1px solid #f0f2f6;
            vertical-align: middle;
            font-size: 12px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .waiting { background: #fff5df; color: #c88a17; }
        .approved { background: #e6f8ee; color: #16965c; }
        .rejected { background: #ffeded; color: #d94c4c; }
        .returned { background: #eaf0ff; color: #315efb; }

        .user-name {
            font-weight: 700;
            color: #263653;
        }

        .sub-text {
            display: block;
            color: #9aa4b5;
            font-size: 10px;
            margin-top: 4px;
        }

        .empty-state {
            padding: 50px 20px !important;
            text-align: center;
            color: var(--muted);
        }

        .footer-note {
            color: #9aa4b5;
            font-size: 11px;
            margin-top: 20px;
            text-align: center;
        }

        /* =================================
           KOP DAN DOKUMEN RESMI
        ================================= */

        .dokumen-resmi {
            background: #fff;
            padding: 25px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
        }

        .kop-laporan {
            text-align: center;
            border-bottom: 3px double #000;
            padding-bottom: 13px;
            margin-bottom: 20px;
        }

        .kop-laporan h3 {
            font-size: 19px;
            font-weight: 800;
            margin: 0 0 4px;
            text-transform: uppercase;
        }

        .kop-laporan h4 {
            font-size: 15px;
            font-weight: 700;
            margin: 3px 0;
        }

        .kop-laporan p {
            font-size: 11px;
            margin: 2px 0;
        }

        .judul-laporan {
            text-align: center;
            margin: 22px 0;
        }

        .judul-laporan h4 {
            font-size: 16px;
            font-weight: 800;
            text-decoration: underline;
            text-transform: uppercase;
            margin-bottom: 5px;
        }

        .judul-laporan p {
            font-size: 11px;
            margin: 0;
        }

        .info-laporan {
            width: 100%;
            font-size: 11px;
            margin-bottom: 20px;
        }

        .info-laporan td {
            padding: 4px;
        }

        .subjudul-laporan {
            font-size: 12px;
            font-weight: 800;
            margin: 18px 0 10px;
        }

        .ringkasan-tabel {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .ringkasan-tabel th,
        .ringkasan-tabel td {
            border: 1px solid #cbd5e1;
            padding: 8px;
            font-size: 11px;
        }

        .ringkasan-tabel th {
            background: #f1f5f9;
            text-align: left;
        }

        .tanda-tangan {
            width: 100%;
            margin-top: 45px;
            font-size: 11px;
            page-break-inside: avoid;
        }

        .tanda-tangan td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 8px;
        }

        .ruang-tanda-tangan {
            height: 75px;
        }

        .keterangan-laporan {
            font-size: 11px;
            line-height: 1.7;
        }

        .print-header {
            display: none;
        }

        @media(max-width: 768px) {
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

            .dokumen-resmi {
                padding: 12px;
            }
        }

        /* =================================
           CETAK RESMI
        ================================= */

        @media print {
            @page {
                size: A4 landscape;
                margin: 12mm;
            }

            body {
                background: #fff !important;
                color: #000 !important;
                font-family: Arial, sans-serif;
                font-size: 10px;
            }

            .sidebar,
            .no-print,
            .admin-profile,
            .footer-note {
                display: none !important;
            }

            .main-content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
            }

            .dokumen-resmi {
                border: none !important;
                border-radius: 0 !important;
                padding: 0 !important;
            }

            .kop-laporan {
                border-bottom: 3px double #000 !important;
            }

            .table-responsive {
                overflow: visible !important;
            }

            .table {
                width: 100% !important;
                white-space: normal !important;
                border-collapse: collapse !important;
            }

            .table thead th,
            .table tbody td {
                border: 1px solid #000 !important;
                color: #000 !important;
                font-size: 8px !important;
                padding: 5px !important;
            }

            .table thead th,
            .ringkasan-tabel th {
                background: #eaeaea !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .ringkasan-tabel th,
            .ringkasan-tabel td {
                border: 1px solid #000 !important;
                color: #000 !important;
            }

            .status-badge {
                background: #eee !important;
                color: #000 !important;
                border: 1px solid #999;
            }

            .content-card {
                box-shadow: none !important;
                border: none !important;
            }

            .tanda-tangan {
                page-break-inside: avoid;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<main class="main-content">

    <!-- HEADER HALAMAN -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <div class="text-primary fw-semibold mb-2">
                <i class="bi bi-grid me-1"></i>
                Dashboard / Laporan
            </div>

            <h2 class="page-title mb-1">Laporan Peminjaman</h2>

            <p class="page-subtitle mb-0">
                Rekapitulasi aktivitas peminjaman barang inventaris.
            </p>
        </div>

        <div class="admin-profile">
            <div class="profile-icon">
                <i class="bi bi-person-fill"></i>
            </div>

            <div>
                <div class="fw-bold"><?= e($namaAdmin); ?></div>
                <small class="text-muted">Administrator</small>
            </div>
        </div>
    </div>

    <!-- FILTER -->
    <div class="content-card mb-4 no-print">

        <div class="content-header">
            <h5 class="section-title mb-1">
                <i class="bi bi-funnel text-primary me-2"></i>
                Filter Laporan
            </h5>

            <small class="text-muted">
                Pilih periode dan status untuk melihat laporan.
            </small>
        </div>

        <div class="content-body">

            <form method="GET" class="row g-3 align-items-end">

                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Tanggal Awal</label>

                    <input
                        type="date"
                        name="tanggal_awal"
                        class="form-control"
                        value="<?= e($tanggalAwal); ?>"
                    >
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Tanggal Akhir</label>

                    <input
                        type="date"
                        name="tanggal_akhir"
                        class="form-control"
                        value="<?= e($tanggalAkhir); ?>"
                    >
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Status Peminjaman</label>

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

                <div class="col-lg-3 col-md-6 d-flex gap-2">

                    <button type="submit" class="btn btn-primary-custom">
                        <i class="bi bi-search me-1"></i>
                        Tampilkan
                    </button>

                    <a href="laporan.php" class="btn btn-light-custom">
                        Reset
                    </a>

                </div>

            </form>

        </div>
    </div>

    <!-- STATISTIK -->
    <div class="row g-3 mb-4 no-print">

        <div class="col-xl col-md-4 col-6">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Peminjaman</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-clipboard-data"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= (int) $statistik['total']; ?>
                </h3>

                <small class="text-muted">Sesuai filter laporan</small>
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
                    <?= (int) $statistik['menunggu']; ?>
                </h3>

                <small class="text-muted">Belum disetujui</small>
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
                    <?= (int) $statistik['disetujui']; ?>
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
                    <?= (int) $statistik['ditolak']; ?>
                </h3>

                <small class="text-muted">Tidak disetujui</small>
            </div>
        </div>

        <div class="col-xl col-md-4 col-12">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Dikembalikan</span>
                    <div class="stat-icon icon-purple">
                        <i class="bi bi-arrow-return-left"></i>
                    </div>
                </div>

                <h3 class="stat-number">
                    <?= (int) $statistik['dikembalikan']; ?>
                </h3>

                <small class="text-muted">Transaksi selesai</small>
            </div>
        </div>

    </div>

    <!-- DOKUMEN RESMI -->
    <div class="dokumen-resmi">

        <!-- KOP -->
        <div class="kop-laporan">
            <h3>SMK PGRI 2 PONOROGO</h3>
            <h4>SISTEM INFORMASI PEMINJAMAN BARANG</h4>
            <p>Alamat Sekolah / Instansi</p>
            <p>Telepon: .................... | Email: ....................</p>
        </div>

        <!-- JUDUL -->
        <div class="judul-laporan">
            <h4>LAPORAN PEMINJAMAN BARANG</h4>
            <p>ADMINISTRASI INVENTARIS BARANG</p>
        </div>

        <!-- IDENTITAS -->
        <table class="info-laporan">

            <tr>
                <td width="145">Nomor Laporan</td>
                <td width="15">:</td>
                <td><?= e($nomorLaporan); ?></td>
            </tr>

            <tr>
                <td>Periode Laporan</td>
                <td>:</td>
                <td><?= e($periodeLaporan); ?></td>
            </tr>

            <tr>
                <td>Tanggal Pembuatan</td>
                <td>:</td>
                <td><?= date('d-m-Y'); ?></td>
            </tr>

            <tr>
                <td>Administrator</td>
                <td>:</td>
                <td><?= e($namaAdmin); ?></td>
            </tr>

            <tr>
                <td>Jenis Laporan</td>
                <td>:</td>
                <td>Laporan Peminjaman Barang Inventaris</td>
            </tr>

        </table>

        <!-- RINGKASAN CETAK -->
        <div class="subjudul-laporan">
            I. RINGKASAN LAPORAN
        </div>

        <table class="ringkasan-tabel">

            <thead>
                <tr>
                    <th width="7%">No.</th>
                    <th>Uraian</th>
                    <th width="25%">Jumlah</th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td>1</td>
                    <td>Total Transaksi Peminjaman</td>
                    <td><?= number_format((int) $statistik['total']); ?> transaksi</td>
                </tr>

                <tr>
                    <td>2</td>
                    <td>Peminjaman Menunggu Persetujuan</td>
                    <td><?= number_format((int) $statistik['menunggu']); ?> transaksi</td>
                </tr>

                <tr>
                    <td>3</td>
                    <td>Peminjaman Disetujui</td>
                    <td><?= number_format((int) $statistik['disetujui']); ?> transaksi</td>
                </tr>

                <tr>
                    <td>4</td>
                    <td>Peminjaman Ditolak</td>
                    <td><?= number_format((int) $statistik['ditolak']); ?> transaksi</td>
                </tr>

                <tr>
                    <td>5</td>
                    <td>Peminjaman Telah Dikembalikan</td>
                    <td><?= number_format((int) $statistik['dikembalikan']); ?> transaksi</td>
                </tr>

                <tr>
                    <td>6</td>
                    <td>Total Denda</td>
                    <td><?= rupiah($statistik['total_denda']); ?></td>
                </tr>
            </tbody>

        </table>

        <!-- DETAIL -->
        <div class="subjudul-laporan">
            II. RINCIAN DATA PEMINJAMAN
        </div>

        <div class="content-card">

            <div class="content-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="section-title mb-1">Detail Laporan</h5>
                    <small class="text-muted">
                        Rincian transaksi sesuai periode dan status yang dipilih.
                    </small>
                </div>

                <button onclick="window.print()" class="btn btn-print no-print">
                    <i class="bi bi-printer me-1"></i>
                    Cetak Laporan
                </button>
            </div>

            <div class="content-body">
                <div class="table-responsive">

                    <table class="table align-middle">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Peminjam</th>
                                <th>Barang</th>
                                <th>Jumlah</th>
                                <th>Tgl Pengajuan</th>
                                <th>Tgl Pinjam</th>
                                <th>Rencana Kembali</th>
                                <th>Tgl Kembali</th>
                                <th>Kondisi</th>
                                <th>Status</th>
                                <th>Hari Terlambat</th>
                                <th>Denda</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (mysqli_num_rows($result) > 0): ?>

                            <?php $no = 1; ?>

                            <?php while ($row = mysqli_fetch_assoc($result)): ?>

                                <tr>
                                    <td><?= $no++; ?></td>

                                    <td>
                                        <span class="user-name">
                                            <?= e($row['nama_peminjam']); ?>
                                        </span>

                                        <span class="sub-text">
                                            ID #<?= (int) $row['id_peminjaman']; ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="fw-semibold">
                                            <?= e($row['nama_barang']); ?>
                                        </span>

                                        <span class="sub-text">
                                            <?= e($row['kode_barang']); ?>
                                        </span>
                                    </td>

                                    <td><?= (int) $row['jumlah']; ?></td>

                                    <td>
                                        <?= $row['tgl_pengajuan']
                                            ? date('d-m-Y', strtotime($row['tgl_pengajuan']))
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <?= $row['tgl_pinjam']
                                            ? date('d-m-Y', strtotime($row['tgl_pinjam']))
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <?= $row['tgl_kembali_rencana']
                                            ? date('d-m-Y', strtotime($row['tgl_kembali_rencana']))
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <?= $row['tgl_kembali']
                                            ? date('d-m-Y', strtotime($row['tgl_kembali']))
                                            : '-'; ?>
                                    </td>

                                    <td>
                                        <?= e($row['kondisi_kembali'] ?? '-'); ?>
                                    </td>

                                    <td>
                                        <?= statusLaporan($row['status']); ?>
                                    </td>

                                    <td>
                                        <?= $row['hari_terlambat'] !== null
                                            ? (int) $row['hari_terlambat'] . ' Hari'
                                            : '-'; ?>
                                    </td>

                                    <td class="fw-bold">
                                        <?= $row['denda'] !== null
                                            ? rupiah($row['denda'])
                                            : '-'; ?>
                                    </td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="12" class="empty-state">
                                    Tidak ada data laporan ditemukan.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>
            </div>

        </div>

        <!-- KETERANGAN -->
        <div class="subjudul-laporan">
            III. KETERANGAN
        </div>

        <div class="keterangan-laporan">
            <p>
                Laporan ini disusun berdasarkan data transaksi peminjaman
                barang yang tercatat dalam sistem SIPINJAM.
            </p>

            <p>
                Laporan digunakan sebagai dokumen administrasi, bahan
                pengawasan, serta evaluasi pengelolaan inventaris barang.
            </p>

            <p>
                Demikian laporan ini dibuat agar dapat dipergunakan
                sebagaimana mestinya.
            </p>
        </div>

        <!-- TANDA TANGAN -->
        <table class="tanda-tangan">

            <tr>
                <td>
                    Mengetahui,<br>
                    Kepala Sekolah / Pimpinan

                    <div class="ruang-tanda-tangan"></div>

                    <strong>(........................................)</strong>

                    <br>
                    NIP. ................................
                </td>

                <td>
                    <?= date('d F Y'); ?><br>
                    Administrator

                    <div class="ruang-tanda-tangan"></div>

                    <strong>(<?= e($namaAdmin); ?>)</strong>

                    <br>
                    NIP. ................................
                </td>
            </tr>

        </table>

    </div>

    <div class="footer-note no-print">
        SIPINJAM &copy; <?= date('Y'); ?> — Sistem Informasi Peminjaman Barang
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
