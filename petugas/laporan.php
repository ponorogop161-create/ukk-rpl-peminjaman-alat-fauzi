
<?php
require_once __DIR__ . '/../config/config.php';
wajib_petugas();

// ========================================
// HELPER
// ========================================
function eLaporan($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiahLaporan($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function tanggalLaporan($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

// ========================================
// VALIDASI FILTER
// ========================================
$tanggalMulai = trim($_GET['tanggal_mulai'] ?? '');
$tanggalSelesai = trim($_GET['tanggal_selesai'] ?? '');
$status = trim($_GET['status'] ?? '');

function tanggalValidLaporan($tanggal)
{
    if ($tanggal === '') {
        return true;
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);

    return $date && $date->format('Y-m-d') === $tanggal;
}

if (!tanggalValidLaporan($tanggalMulai)) {
    $tanggalMulai = '';
}

if (!tanggalValidLaporan($tanggalSelesai)) {
    $tanggalSelesai = '';
}

if (
    $tanggalMulai !== '' &&
    $tanggalSelesai !== '' &&
    $tanggalMulai > $tanggalSelesai
) {
    $tanggalMulai = '';
    $tanggalSelesai = '';
}

$statusValid = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dikembalikan'
];

if (!in_array($status, $statusValid, true)) {
    $status = '';
}

// ========================================
// FILTER QUERY
// ========================================
$where = [];

if ($tanggalMulai !== '') {
    $tanggalMulaiSQL = mysqli_real_escape_string($conn, $tanggalMulai);
    $where[] = "DATE(p.tgl_pengajuan) >= '$tanggalMulaiSQL'";
}

if ($tanggalSelesai !== '') {
    $tanggalSelesaiSQL = mysqli_real_escape_string($conn, $tanggalSelesai);
    $where[] = "DATE(p.tgl_pengajuan) <= '$tanggalSelesaiSQL'";
}

if ($status !== '') {
    $statusSQL = mysqli_real_escape_string($conn, $status);
    $where[] = "p.status = '$statusSQL'";
}

$whereSQL = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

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
        pg.denda,
        pg.catatan AS catatan_pengembalian

    FROM peminjaman p

    INNER JOIN users u
        ON u.id_user = p.id_user

    INNER JOIN barang b
        ON b.id_barang = p.id_barang

    LEFT JOIN users pet
        ON pet.id_user = p.id_petugas

    LEFT JOIN pengembalian pg
        ON pg.id_peminjaman = p.id_peminjaman

    $whereSQL

    ORDER BY p.id_peminjaman DESC
";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die('Gagal mengambil laporan: ' . eLaporan(mysqli_error($conn)));
}

// ========================================
// HITUNG RINGKASAN
// ========================================
$dataLaporan = [];

$totalPeminjaman = 0;
$totalBarang = 0;
$totalMenunggu = 0;
$totalDisetujui = 0;
$totalDitolak = 0;
$totalDikembalikan = 0;
$totalDenda = 0;
$totalTerlambat = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $dataLaporan[] = $row;

    $totalPeminjaman++;
    $totalBarang += (int) $row['jumlah'];
    $totalDenda += (float) ($row['denda'] ?? 0);

    if ((int) ($row['hari_terlambat'] ?? 0) > 0) {
        $totalTerlambat++;
    }

    switch ($row['status']) {
        case 'menunggu':
            $totalMenunggu++;
            break;

        case 'disetujui':
            $totalDisetujui++;
            break;

        case 'ditolak':
            $totalDitolak++;
            break;

        case 'dikembalikan':
            $totalDikembalikan++;
            break;
    }
}

// ========================================
// IDENTITAS PETUGAS
// ========================================
$namaPetugas = $_SESSION['nama_lengkap']
    ?? $_SESSION['nama']
    ?? 'Petugas Inventaris';

// ========================================
// NOMOR LAPORAN
// ========================================
$nomorLaporan = 'LP/SIPINJAM/' . date('m/Y') . '/001';

// ========================================
// PERIODE LAPORAN
// ========================================
if ($tanggalMulai !== '' && $tanggalSelesai !== '') {
    $periodeLaporan = tanggalLaporan($tanggalMulai)
        . ' s.d. '
        . tanggalLaporan($tanggalSelesai);
} elseif ($tanggalMulai !== '') {
    $periodeLaporan = 'Mulai ' . tanggalLaporan($tanggalMulai);
} elseif ($tanggalSelesai !== '') {
    $periodeLaporan = 'Sampai ' . tanggalLaporan($tanggalSelesai);
} else {
    $periodeLaporan = 'Seluruh Periode';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Petugas - SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f6fb;
            font-family: Arial, sans-serif;
            color: #263247;
        }

        .main-content {
            margin-left: 250px;
            padding: 28px;
            min-height: 100vh;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h3 {
            font-size: 23px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .page-header p {
            color: #788397;
            margin: 0;
            font-size: 13px;
        }

        .card-custom {
            background: #fff;
            border: 1px solid #e8edf4;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .03);
        }

        .filter-title {
            font-weight: 700;
            font-size: 15px;
            margin-bottom: 18px;
        }

        .form-label {
            font-size: 12px;
            font-weight: 600;
            color: #596579;
        }

        .form-control,
        .form-select {
            font-size: 13px;
            min-height: 40px;
            border-color: #dce3ed;
        }

        .summary-card {
            background: #fff;
            border: 1px solid #e8edf4;
            border-radius: 12px;
            padding: 18px;
            height: 100%;
        }

        .summary-card .icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-bottom: 13px;
        }

        .summary-card small {
            display: block;
            color: #7c8798;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .summary-card h4 {
            font-size: 23px;
            font-weight: 700;
            margin: 0;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
        }

        .table thead th {
            background: #f5f7fb;
            color: #536075;
            font-size: 11px;
            white-space: nowrap;
            padding: 13px 10px;
            border-bottom: 1px solid #e5eaf1;
        }

        .table tbody td {
            font-size: 12px;
            padding: 12px 10px;
            vertical-align: middle;
            color: #465267;
        }

        .table tbody tr:hover {
            background: #fafcff;
        }

        .badge-status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .menunggu {
            background: #fff3cd;
            color: #946c00;
        }

        .disetujui {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .ditolak {
            background: #fee2e2;
            color: #b91c1c;
        }

        .dikembalikan {
            background: #dcfce7;
            color: #15803d;
        }

        .empty-state {
            padding: 45px 15px !important;
            text-align: center;
            color: #8b95a5 !important;
        }

        .btn {
            font-size: 12px;
            font-weight: 600;
            border-radius: 7px;
            padding: 9px 13px;
        }

        /* =================================
           FORMAT LAPORAN RESMI
        ================================= */

        .dokumen-resmi {
            background: #fff;
            padding: 25px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
        }

        .kop-laporan {
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            border-bottom: 3px double #000;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }

        .kop-laporan .kop-teks {
            width: 100%;
        }

        .kop-laporan h3 {
            font-size: 19px;
            font-weight: bold;
            margin: 0 0 5px;
            text-transform: uppercase;
        }

        .kop-laporan h4 {
            font-size: 15px;
            font-weight: bold;
            margin: 3px 0;
        }

        .kop-laporan p {
            font-size: 11px;
            margin: 2px 0;
        }

        .judul-laporan {
            text-align: center;
            margin: 25px 0 20px;
        }

        .judul-laporan h4 {
            font-size: 17px;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            margin-bottom: 5px;
        }

        .judul-laporan p {
            font-size: 11px;
            margin: 0;
        }

        .info-laporan {
            width: 100%;
            font-size: 12px;
            margin-bottom: 20px;
        }

        .info-laporan td {
            padding: 4px;
        }

        .subjudul {
            font-size: 13px;
            font-weight: bold;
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
        }

        .tanda-tangan {
            width: 100%;
            margin-top: 45px;
            font-size: 12px;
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

        .catatan-laporan {
            font-size: 11px;
            margin-top: 18px;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 18px 12px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .dokumen-resmi {
                padding: 12px;
            }
        }

        /* =================================
           CETAK DOKUMEN
        ================================= */

        @media print {
            body {
                background: #fff !important;
                color: #000 !important;
            }

            .sidebar,
            .filter-card,
            .no-print,
            .page-header {
                display: none !important;
            }

            .main-content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
            }

            .dokumen-resmi {
                border: none !important;
                padding: 0 !important;
                border-radius: 0 !important;
            }

            .card-custom,
            .summary-card {
                box-shadow: none !important;
                border: 1px solid #999 !important;
            }

            .table-responsive {
                overflow: visible !important;
            }

            .table {
                width: 100% !important;
                border-collapse: collapse !important;
            }

            .table th,
            .table td {
                border: 1px solid #000 !important;
                color: #000 !important;
                font-size: 8px !important;
                padding: 5px !important;
            }

            .table thead th {
                background: #eaeaea !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .ringkasan-tabel th,
            .ringkasan-tabel td {
                border: 1px solid #000 !important;
                color: #000 !important;
            }

            .ringkasan-tabel th {
                background: #eaeaea !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .judul-laporan,
            .kop-laporan,
            .tanda-tangan {
                color: #000 !important;
            }

            .tanda-tangan {
                page-break-inside: avoid;
            }

            @page {
                size: A4 landscape;
                margin: 12mm;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_petugas.php'; ?>

<div class="main-content">

    <!-- HEADER HALAMAN -->
    <div class="page-header no-print">
        <div>
            <h3>
                <i class="bi bi-file-earmark-bar-graph me-2"></i>
                Laporan Petugas
            </h3>

            <p>
                Laporan administrasi peminjaman dan pengembalian barang inventaris.
            </p>
        </div>

        <button type="button" onclick="window.print()" class="btn btn-primary">
            <i class="bi bi-printer me-1"></i>
            Cetak Laporan
        </button>
    </div>

    <!-- FILTER -->
    <div class="card-custom filter-card no-print">

        <div class="filter-title">
            <i class="bi bi-funnel me-2"></i>
            Filter Laporan
        </div>

        <form method="GET">
            <div class="row g-3 align-items-end">

                <div class="col-md-3">
                    <label class="form-label">Tanggal Mulai</label>

                    <input
                        type="date"
                        name="tanggal_mulai"
                        class="form-control"
                        value="<?= eLaporan($tanggalMulai) ?>"
                    >
                </div>

                <div class="col-md-3">
                    <label class="form-label">Tanggal Selesai</label>

                    <input
                        type="date"
                        name="tanggal_selesai"
                        class="form-control"
                        value="<?= eLaporan($tanggalSelesai) ?>"
                    >
                </div>

                <div class="col-md-3">
                    <label class="form-label">Status Peminjaman</label>

                    <select name="status" class="form-select">
                        <option value="">Semua Status</option>

                        <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : '' ?>>
                            Menunggu
                        </option>

                        <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : '' ?>>
                            Disetujui
                        </option>

                        <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>
                            Ditolak
                        </option>

                        <option value="dikembalikan" <?= $status === 'dikembalikan' ? 'selected' : '' ?>>
                            Dikembalikan
                        </option>
                    </select>
                </div>

                <div class="col-md-3 d-flex gap-2">

                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="bi bi-search me-1"></i>
                        Tampilkan
                    </button>

                    <a href="laporan.php" class="btn btn-light border">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>

                </div>

            </div>
        </form>

    </div>

    <!-- DOKUMEN LAPORAN RESMI -->
    <div class="dokumen-resmi">

        <!-- KOP SURAT -->
        <div class="kop-laporan">
            <div class="kop-teks">
                <h3>SMK PGRI 2 PONOROGO</h3>

                <h4>SISTEM INFORMASI PEMINJAMAN BARANG</h4>

                <p>
                    Alamat Sekolah / Instansi
                </p>

                <p>
                    Telepon: .................... | Email: ....................
                </p>
            </div>
        </div>

        <!-- JUDUL -->
        <div class="judul-laporan">
            <h4>
                Laporan Data Peminjaman dan Pengembalian Barang
            </h4>

            <p>
                ADMINISTRASI INVENTARIS BARANG
            </p>
        </div>

        <!-- IDENTITAS LAPORAN -->
        <table class="info-laporan">

            <tr>
                <td width="150">Nomor Laporan</td>
                <td width="15">:</td>
                <td><?= eLaporan($nomorLaporan) ?></td>
            </tr>

            <tr>
                <td>Periode Laporan</td>
                <td>:</td>
                <td><?= eLaporan($periodeLaporan) ?></td>
            </tr>

            <tr>
                <td>Tanggal Pembuatan</td>
                <td>:</td>
                <td><?= date('d-m-Y') ?></td>
            </tr>

            <tr>
                <td>Petugas Pembuat</td>
                <td>:</td>
                <td><?= eLaporan($namaPetugas) ?></td>
            </tr>

            <tr>
                <td>Jenis Laporan</td>
                <td>:</td>
                <td>Laporan Peminjaman dan Pengembalian Barang</td>
            </tr>

        </table>

        <!-- RINGKASAN -->
        <div class="subjudul">
            I. RINGKASAN LAPORAN
        </div>

        <table class="ringkasan-tabel">

            <thead>
                <tr>
                    <th>No.</th>
                    <th>Uraian</th>
                    <th>Jumlah</th>
                </tr>
            </thead>

            <tbody>

                <tr>
                    <td>1</td>
                    <td>Total Transaksi Peminjaman</td>
                    <td><?= number_format($totalPeminjaman) ?> transaksi</td>
                </tr>

                <tr>
                    <td>2</td>
                    <td>Total Barang yang Dipinjam</td>
                    <td><?= number_format($totalBarang) ?> barang</td>
                </tr>

                <tr>
                    <td>3</td>
                    <td>Peminjaman Menunggu Persetujuan</td>
                    <td><?= number_format($totalMenunggu) ?> transaksi</td>
                </tr>

                <tr>
                    <td>4</td>
                    <td>Peminjaman Disetujui</td>
                    <td><?= number_format($totalDisetujui) ?> transaksi</td>
                </tr>

                <tr>
                    <td>5</td>
                    <td>Peminjaman Ditolak</td>
                    <td><?= number_format($totalDitolak) ?> transaksi</td>
                </tr>

                <tr>
                    <td>6</td>
                    <td>Barang Telah Dikembalikan</td>
                    <td><?= number_format($totalDikembalikan) ?> transaksi</td>
                </tr>

                <tr>
                    <td>7</td>
                    <td>Transaksi Terlambat</td>
                    <td><?= number_format($totalTerlambat) ?> transaksi</td>
                </tr>

                <tr>
                    <td>8</td>
                    <td>Total Denda</td>
                    <td><?= rupiahLaporan($totalDenda) ?></td>
                </tr>

            </tbody>

        </table>

        <!-- TABEL DETAIL -->
        <div class="subjudul">
            II. RINCIAN DATA PEMINJAMAN DAN PENGEMBALIAN
        </div>

        <div class="table-responsive">

            <table class="table table-bordered">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID</th>
                        <th>Nama Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Kode Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Tanggal Kembali</th>
                        <th>Kondisi</th>
                        <th>Petugas</th>
                        <th>Denda</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($dataLaporan)): ?>

                    <?php $no = 1; ?>

                    <?php foreach ($dataLaporan as $row): ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td>
                                #<?= (int) $row['id_peminjaman'] ?>
                            </td>

                            <td>
                                <?= eLaporan($row['nama_peminjam']) ?>
                            </td>

                            <td>
                                <?= eLaporan($row['nama_barang']) ?>
                            </td>

                            <td>
                                <?= eLaporan($row['kode_barang']) ?>
                            </td>

                            <td class="text-center">
                                <?= (int) $row['jumlah'] ?>
                            </td>

                            <td>
                                <?= tanggalLaporan($row['tgl_pengajuan']) ?>
                            </td>

                            <td>
                                <?= tanggalLaporan($row['tgl_pinjam']) ?>
                            </td>

                            <td>
                                <?= tanggalLaporan($row['tgl_kembali_rencana']) ?>
                            </td>

                            <td>
                                <?= tanggalLaporan($row['tgl_kembali']) ?>
                            </td>

                            <td>
                                <?= eLaporan($row['kondisi_kembali'] ?: '-') ?>
                            </td>

                            <td>
                                <?= eLaporan($row['nama_petugas'] ?: '-') ?>
                            </td>

                            <td>
                                <?= rupiahLaporan($row['denda'] ?? 0) ?>
                            </td>

                            <td>
                                <?= ucfirst(eLaporan($row['status'])) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="14" class="empty-state">
                            Tidak terdapat data peminjaman pada periode ini.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- KETERANGAN -->
        <div class="subjudul">
            III. KETERANGAN
        </div>

        <div class="catatan-laporan">
            <p>
                Laporan ini dibuat berdasarkan data transaksi peminjaman
                dan pengembalian barang yang tercatat pada sistem SIPINJAM.
            </p>

            <p>
                Data dalam laporan digunakan sebagai bahan administrasi,
                pengawasan, dan evaluasi pengelolaan inventaris barang.
            </p>
        </div>

        <!-- TANDA TANGAN -->
        <table class="tanda-tangan">

            <tr>

                <td>
                    Mengetahui,<br>
                    Kepala Sekolah / Pimpinan

                    <div class="ruang-tanda-tangan"></div>

                    <strong>
                        (........................................)
                    </strong>

                    <br>

                    NIP. ................................
                </td>

                <td>
                    <?= date('d F Y') ?><br>
                    Petugas Inventaris

                    <div class="ruang-tanda-tangan"></div>

                    <strong>
                        (<?= eLaporan($namaPetugas) ?>)
                    </strong>

                    <br>

                    NIP. ................................
                </td>

            </tr>

        </table>

    </div>

</div>

</body>
</html>
