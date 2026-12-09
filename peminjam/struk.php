
<?php
require_once __DIR__ . '/../config/config.php';

wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];
$idPeminjaman = (int) ($_GET['id'] ?? 0);

if ($idPeminjaman <= 0) {
    die('Nomor pengajuan tidak valid.');
}

$stmt = mysqli_prepare($conn, "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        u.username,
        b.kode_barang,
        b.nama_barang
    FROM peminjaman p
    INNER JOIN users u ON p.id_user = u.id_user
    INNER JOIN barang b ON p.id_barang = b.id_barang
    WHERE p.id_peminjaman = ?
      AND p.id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "ii", $idPeminjaman, $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$data) {
    http_response_code(404);
    die('Struk tidak ditemukan atau kamu tidak memiliki akses.');
}

function tanggalStruk($tanggal)
{
    if (!$tanggal) return '-';

    $timestamp = strtotime($tanggal);

    return $timestamp ? date('d/m/Y', $timestamp) : '-';
}

function tanggalWaktuStruk($tanggal)
{
    if (!$tanggal) return '-';

    $timestamp = strtotime($tanggal);

    return $timestamp ? date('d/m/Y H:i', $timestamp) : '-';
}

$status = strtolower($data['status']);

$statusLabel = [
    'menunggu' => 'MENUNGGU PERSETUJUAN',
    'disetujui' => 'DISETUJUI',
    'ditolak' => 'DITOLAK',
    'dikembalikan' => 'DIKEMBALIKAN'
];

$statusTampil = $statusLabel[$status] ?? strtoupper($status);

$nomorStruk = 'SPJ-' . str_pad(
    (string) $data['id_peminjaman'],
    6,
    '0',
    STR_PAD_LEFT
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Struk <?= htmlspecialchars($nomorStruk) ?> | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f1f3f5;
            color: #111;
            font-family: Arial, Helvetica, sans-serif;
        }

        .main-content {
            margin-left: 250px;
            min-height: 100vh;
        }

        .page-header {
            max-width: 420px;
            margin: 0 auto 18px;
        }

        .page-header h3 {
            margin: 0 0 5px;
            font-size: 21px;
            font-weight: 750;
        }

        .page-header p {
            margin: 0;
            color: #64748b;
            font-size: 13px;
        }

        .receipt {
            width: 100%;
            max-width: 380px;
            margin: 0 auto;
            padding: 24px 22px;
            background: #fff;
            color: #111;
            box-shadow: 0 5px 25px rgba(0,0,0,.10);
            font-family: "Courier New", monospace;
            font-size: 12px;
        }

        .center {
            text-align: center;
        }

        .brand {
            font-family: Arial, sans-serif;
            font-size: 27px;
            font-weight: 900;
            letter-spacing: 2px;
            margin-bottom: 3px;
        }

        .brand-subtitle {
            font-size: 10px;
            letter-spacing: 1px;
        }

        .store-info {
            margin-top: 10px;
            line-height: 1.6;
            font-size: 11px;
        }

        .line {
            border-top: 1px dashed #111;
            margin: 13px 0;
        }

        .line-solid {
            border-top: 1px solid #111;
            margin: 13px 0;
        }

        .receipt-title {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 1px;
            margin: 13px 0 5px;
        }

        .receipt-no {
            font-size: 16px;
            font-weight: bold;
            margin-top: 5px;
        }

        .row-data {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin: 7px 0;
            line-height: 1.4;
        }

        .row-data span:first-child {
            flex-shrink: 0;
        }

        .row-data strong {
            text-align: right;
            overflow-wrap: anywhere;
        }

        .section-title {
            font-weight: bold;
            font-size: 12px;
            margin: 13px 0 9px;
            text-transform: uppercase;
        }

        .item-name {
            font-weight: bold;
            font-size: 13px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .item-code {
            color: #333;
            font-size: 11px;
            margin-top: 3px;
        }

        .item-total {
            display: flex;
            justify-content: space-between;
            margin-top: 10px;
            font-weight: bold;
        }

        .status-box {
            border: 1px solid #111;
            padding: 10px 7px;
            text-align: center;
            margin: 14px 0;
        }

        .status-box small {
            display: block;
            font-size: 10px;
            margin-bottom: 5px;
        }

        .status-box strong {
            font-size: 13px;
            letter-spacing: .5px;
        }

        .note {
            font-size: 10px;
            line-height: 1.6;
            text-align: justify;
        }

        .footer {
            text-align: center;
            font-size: 10px;
            line-height: 1.7;
        }

        .barcode-text {
            font-family: "Courier New", monospace;
            font-size: 13px;
            letter-spacing: 2px;
            font-weight: bold;
            margin-top: 12px;
        }

        .action-buttons {
            max-width: 420px;
            margin: 20px auto 0;
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 9px;
        }

        .action-buttons a,
        .action-buttons button {
            padding: 11px 15px;
            border: 0;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-print {
            background: #2563eb;
            color: white;
        }

        .btn-back {
            background: white;
            color: #2563eb;
            border: 1px solid #2563eb !important;
        }

        .btn-list {
            background: #e5e7eb;
            color: #111;
        }

        @media(max-width: 768px) {
            body {
                padding: 18px 10px;
            }

            .main-content {
                margin-left: 0;
            }
        }

        @media print {
            @page {
                size: 80mm auto;
                margin: 3mm;
            }

            html, body {
                width: 74mm !important;
                margin: 0 !important;
                padding: 0 !important;
                background: white !important;
            }

            body * {
                visibility: hidden !important;
            }

            .receipt,
            .receipt * {
                visibility: visible !important;
            }

            .sidebar,
            .page-header,
            .action-buttons {
                display: none !important;
            }

            .main-content {
                display: block !important;
                width: 74mm !important;
                margin: 0 !important;
                padding: 0 !important;
                min-height: 0 !important;
            }

            .receipt {
                position: absolute !important;
                top: 0 !important;
                left: 0 !important;
                width: 74mm !important;
                max-width: 74mm !important;
                margin: 0 !important;
                padding: 3mm 2mm !important;
                box-shadow: none !important;
                border: none !important;
                font-size: 10px !important;
            }

            .status-box {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
        }


/* Membuat tulisan struk lebih tebal */
.receipt {
    font-weight: 700;
}

.receipt .brand {
    font-weight: 900;
}

.receipt .brand-subtitle,
.receipt .store-info {
    font-weight: 700;
}

.receipt .receipt-title,
.receipt .receipt-no,
.receipt .section-title,
.receipt .item-name,
.receipt .item-total,
.receipt .status-box strong,
.receipt .footer strong,
.receipt .barcode-text {
    font-weight: 900;
}

.receipt .row-data,
.receipt .row-data strong,
.receipt .item-code,
.receipt .note,
.receipt .footer {
    font-weight: 700;
}

@media print {
    .receipt {
        font-weight: 700 !important;
    }

    .receipt strong,
    .receipt b,
    .receipt .brand,
    .receipt .receipt-title,
    .receipt .receipt-no,
    .receipt .section-title,
    .receipt .item-name,
    .receipt .item-total,
    .receipt .status-box strong {
        font-weight: 900 !important;
    }
}

    </style>
</head>

<body>

<?php include __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">
        <h3>Bukti Pengajuan Peminjaman</h3>
        <p>Struk peminjaman barang SIPINJAM.</p>
    </div>

    <div class="receipt">

        <div class="center">
            <div class="brand">SIPINJAM</div>
            <div class="brand-subtitle">SISTEM INFORMASI PEMINJAMAN</div>

            <div class="store-info">
                LAYANAN PEMINJAMAN BARANG INVENTARIS<br>
                BUKTI TRANSAKSI PENGAJUAN
            </div>
        </div>

        <div class="line-solid"></div>

        <div class="center">
            <div class="receipt-title">BUKTI PENGAJUAN</div>
            <div class="receipt-no">
                <?= htmlspecialchars($nomorStruk) ?>
            </div>
        </div>

        <div class="line"></div>

        <div class="row-data">
            <span>Tanggal</span>
            <strong><?= htmlspecialchars(tanggalWaktuStruk($data['tgl_pengajuan'])) ?></strong>
        </div>

        <div class="row-data">
            <span>Nama</span>
            <strong><?= htmlspecialchars($data['nama_lengkap']) ?></strong>
        </div>

        <div class="row-data">
            <span>Username</span>
            <strong><?= htmlspecialchars($data['username']) ?></strong>
        </div>

        <div class="line"></div>

        <div class="section-title">Rincian Barang</div>

        <div class="item-name">
            <?= htmlspecialchars($data['nama_barang']) ?>
        </div>

        <div class="item-code">
            Kode: <?= htmlspecialchars($data['kode_barang']) ?>
        </div>

        <div class="item-total">
            <span>Jumlah barang</span>
            <span><?= (int) $data['jumlah'] ?> unit</span>
        </div>

        <div class="line"></div>

        <div class="section-title">Jadwal Peminjaman</div>

        <div class="row-data">
            <span>Tanggal pinjam</span>
            <strong><?= htmlspecialchars(tanggalStruk($data['tgl_pinjam'])) ?></strong>
        </div>

        <div class="row-data">
            <span>Rencana kembali</span>
            <strong><?= htmlspecialchars(tanggalStruk($data['tgl_kembali_rencana'])) ?></strong>
        </div>

        <div class="line"></div>

        <div class="status-box">
            <small>STATUS PENGAJUAN</small>
            <strong><?= htmlspecialchars($statusTampil) ?></strong>
        </div>

        <?php if (!empty($data['catatan'])): ?>
            <div class="section-title">Catatan</div>
            <div class="note">
                <?= nl2br(htmlspecialchars($data['catatan'])) ?>
            </div>
            <div class="line"></div>
        <?php endif; ?>

        <div class="note">
            PERHATIAN: Struk ini merupakan bukti pengajuan peminjaman,
            bukan bukti persetujuan. Siswa wajib menunggu persetujuan
            petugas sebelum mengambil barang.
        </div>

        <div class="line"></div>

        <div class="footer">
            <strong>TERIMA KASIH</strong><br>
            Telah menggunakan layanan SIPINJAM.<br>
            Simpan struk ini sebagai bukti pengajuan.
        </div>

        <div class="center barcode-text">
            *<?= htmlspecialchars($nomorStruk) ?>*
        </div>

        <div class="center" style="font-size:9px; margin-top:5px;">
            *** SIPINJAM ***
        </div>

    </div>

    <div class="action-buttons">
        <button type="button" onclick="window.print()" class="btn-print">
            <i class="bi bi-printer"></i> Cetak Struk
        </button>

        <a href="riwayat.php" class="btn-back">
            <i class="bi bi-clock-history"></i> Riwayat
        </a>

        <a href="barang.php" class="btn-list">
            <i class="bi bi-box-seam"></i> Daftar Barang
        </a>
    </div>

</main>

</body>
</html>
