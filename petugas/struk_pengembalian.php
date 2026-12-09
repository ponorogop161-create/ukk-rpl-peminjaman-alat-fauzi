
<?php
require_once __DIR__ . '/../config/config.php';
wajib_petugas();

$idPeminjaman = (int) ($_GET['id'] ?? 0);

if ($idPeminjaman <= 0) {
    header('Location: proses_pengembalian.php');
    exit;
}

// Ambil data pengembalian
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan AS catatan_pengembalian,
        b.kode_barang,
        b.nama_barang,
        u.nama_lengkap AS nama_peminjam,
        petugas.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN pengembalian pg
        ON p.id_peminjaman = pg.id_peminjaman
    INNER JOIN barang b
        ON p.id_barang = b.id_barang
    INNER JOIN users u
        ON p.id_user = u.id_user
    LEFT JOIN users petugas
        ON pg.id_petugas = petugas.id_user
    WHERE p.id_peminjaman = ?
    LIMIT 1"
);

if (!$stmt) {
    die('Gagal menyiapkan data struk: ' . e($conn->error));
}

mysqli_stmt_bind_param($stmt, "i", $idPeminjaman);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$data) {
    http_response_code(404);
    die('Data struk pengembalian tidak ditemukan.');
}

// Format tanggal
function tanggalStrukKembali($tanggal, $waktu = false)
{
    if (!$tanggal) {
        return '-';
    }

    try {
        return (new DateTime($tanggal))->format(
            $waktu ? 'd-m-Y H:i' : 'd-m-Y'
        );
    } catch (Throwable $e) {
        return '-';
    }
}

// Format kondisi
$kondisiLabel = [
    'baik' => 'Baik',
    'rusak ringan' => 'Rusak Ringan',
    'rusak berat' => 'Rusak Berat'
];

$kondisiTampil = $kondisiLabel[$data['kondisi_kembali']]
    ?? ucfirst($data['kondisi_kembali']);

$nomorStruk = 'SPK-' . str_pad(
    (string) $data['id_peminjaman'],
    5,
    '0',
    STR_PAD_LEFT
);

$denda = (float) $data['denda'];
$hariTerlambat = (int) $data['hari_terlambat'];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Struk Pengembalian | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
    font-weight: 700;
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
    font-weight: 900;
}

.page-header p {
    margin: 0;
    color: #333;
    font-size: 13px;
    font-weight: 700;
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
    font-weight: 700;
}

.center {
    text-align: center;
}

.brand {
    font-family: Arial, sans-serif;
    font-size: 27px;
    font-weight: 900;
    letter-spacing: 2px;
}

.receipt-header {
    text-align: center;
}

.receipt-logo {
    display: none;
}

.receipt-header h2 {
    font-size: 27px;
    font-weight: 900;
    color: #111;
    margin-bottom: 5px;
}

.receipt-header p {
    font-size: 11px;
    color: #111;
    margin: 3px 0;
    font-weight: 700;
}

.receipt-number {
    text-align: center;
    padding: 17px 0;
}

.receipt-number small {
    display: block;
    color: #111;
    font-size: 11px;
    font-weight: 900;
    margin-bottom: 5px;
}

.receipt-number strong {
    font-size: 19px;
    color: #111;
    font-weight: 900;
    letter-spacing: 1px;
}

.line {
    border-top: 1px dashed #111;
    margin: 13px 0;
}

.success-status {
    text-align: center;
    margin: 12px 0;
}

.success-status span {
    display: inline-block;
    padding: 8px 12px;
    border: 1px solid #111;
    border-radius: 0;
    color: #111;
    background: #fff;
    font-size: 12px;
    font-weight: 900;
}

.receipt-section {
    margin-top: 19px;
}

.receipt-section h5 {
    font-size: 12px;
    font-weight: 900;
    color: #111;
    padding-bottom: 8px;
    border-bottom: 1px dashed #111;
    margin-bottom: 10px;
}

.receipt-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 7px 0;
    font-size: 11px;
    border-bottom: 1px dotted #999;
    font-weight: 700;
}

.receipt-row span:first-child {
    color: #111;
    flex-shrink: 0;
}

.receipt-row strong {
    color: #111;
    text-align: right;
    font-weight: 900;
    overflow-wrap: anywhere;
}

.fine-value {
    color: #111 !important;
    font-size: 14px;
    font-weight: 900;
}

.note {
    margin-top: 20px;
    padding: 12px;
    background: #fff;
    border: 1px dashed #111;
    border-radius: 0;
    color: #111;
    font-size: 10px;
    font-weight: 700;
    line-height: 1.7;
}

.note strong {
    font-weight: 900;
}

.receipt-footer {
    text-align: center;
    border-top: 1px dashed #111;
    margin-top: 20px;
    padding-top: 15px;
    color: #111;
    font-size: 10px;
    font-weight: 700;
    line-height: 1.7;
}

.receipt-footer strong {
    font-weight: 900;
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
    border-radius: 7px;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
}

@media(max-width: 768px) {
    body {
        padding: 18px 10px;
    }

    .main-content {
        margin-left: 0;
    }
}

/* CETAK STRUK THERMAL */
@media print {
    @page {
        size: 80mm auto;
        margin: 3mm;
    }

    html,
    body {
        width: 74mm !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #000 !important;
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
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        background: #fff !important;
        color: #000 !important;
        font-size: 10px !important;
        font-weight: 900 !important;
    }

    .receipt * {
        color: #000 !important;
        font-weight: 900 !important;
    }

    .receipt-section,
    .receipt-header,
    .receipt-footer,
    .note {
        page-break-inside: avoid;
    }

    .success-status span {
        border: 1px solid #000 !important;
        background: #fff !important;
    }
}

    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_petugas.php'; ?>

<main class="main-content">

    <div class="page-header">
        <h3>Struk Pengembalian</h3>
        <p>Bukti bahwa proses pengembalian barang telah berhasil dicatat.</p>
    </div>

    <div class="receipt">

        <div class="receipt-header">
            <div class="receipt-logo">
                <i class="bi bi-box-seam"></i>
            </div>

            <h2>SIPINJAM</h2>
            <p>Sistem Informasi Peminjaman Barang</p>
            <p>Bukti Pengembalian Barang Inventaris</p>
        </div>

        <div class="receipt-number">
            <small>NOMOR STRUK PENGEMBALIAN</small>
            <strong><?= e($nomorStruk) ?></strong>
        </div>

        <div class="success-status">
            <span>
                <i class="bi bi-check-circle-fill me-1"></i>
                Pengembalian Berhasil
            </span>
        </div>

        <div class="receipt-section">
            <h5>
                <i class="bi bi-person me-2"></i>
                IDENTITAS PEMINJAM
            </h5>

            <div class="receipt-row">
                <span>Nama peminjam</span>
                <strong><?= e($data['nama_peminjam']) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Petugas pemroses</span>
                <strong><?= e($data['nama_petugas'] ?? '-') ?></strong>
            </div>

            <div class="receipt-row">
                <span>Nomor peminjaman</span>
                <strong>#<?= (int) $data['id_peminjaman'] ?></strong>
            </div>
        </div>

        <div class="receipt-section">
            <h5>
                <i class="bi bi-box-seam me-2"></i>
                DETAIL BARANG
            </h5>

            <div class="receipt-row">
                <span>Kode barang</span>
                <strong><?= e($data['kode_barang']) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Nama barang</span>
                <strong><?= e($data['nama_barang']) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Jumlah</span>
                <strong><?= (int) $data['jumlah'] ?> unit</strong>
            </div>
        </div>

        <div class="receipt-section">
            <h5>
                <i class="bi bi-calendar-event me-2"></i>
                INFORMASI PENGEMBALIAN
            </h5>

            <div class="receipt-row">
                <span>Tanggal peminjaman</span>
                <strong><?= e(tanggalStrukKembali($data['tgl_pinjam'])) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Rencana pengembalian</span>
                <strong><?= e(tanggalStrukKembali($data['tgl_kembali_rencana'])) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Tanggal dikembalikan</span>
                <strong><?= e(tanggalStrukKembali($data['tgl_kembali'])) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Kondisi barang</span>
                <strong><?= e($kondisiTampil) ?></strong>
            </div>

            <div class="receipt-row">
                <span>Keterlambatan</span>
                <strong><?= $hariTerlambat ?> hari</strong>
            </div>

            <div class="receipt-row">
                <span>Total denda</span>
                <strong class="fine-value">
                    Rp <?= number_format($denda, 0, ',', '.') ?>
                </strong>
            </div>
        </div>

        <div class="receipt-section">
            <h5>
                <i class="bi bi-chat-left-text me-2"></i>
                CATATAN PENGEMBALIAN
            </h5>

            <p style="font-size:13px; line-height:1.7; margin:0;">
                <?= nl2br(e($data['catatan_pengembalian'] ?: 'Tidak ada catatan pengembalian.')) ?>
            </p>
        </div>

        <div class="note">
            <strong>
                <i class="bi bi-check-circle-fill me-1"></i>
                INFORMASI
            </strong>
            <br>
            Pengembalian barang telah berhasil dicatat dalam sistem SIPINJAM.
            Simpan struk ini sebagai bukti transaksi pengembalian.
        </div>

        <div class="receipt-footer">
            <strong>SIPINJAM</strong><br>
            Sistem Informasi Peminjaman Barang<br>
            Terima kasih telah menggunakan layanan SIPINJAM.
        </div>

    </div>

    <div class="action-buttons">

        <button
            type="button"
            onclick="window.print()"
            class="btn btn-primary"
        >
            <i class="bi bi-printer me-2"></i>
            Cetak Struk
        </button>

        <a
            href="proses_pengembalian.php"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-arrow-left me-2"></i>
            Kembali ke Proses Pengembalian
        </a>

    </div>

</main>

</body>
</html>
