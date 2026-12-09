
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];
$idPeminjaman = (int) ($_GET['id'] ?? 0);

if ($idPeminjaman <= 0) {
    header("Location: riwayat.php");
    exit;
}

// Ambil detail peminjaman milik pengguna yang sedang login
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        p.id_peminjaman,
        p.id_user,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        b.nama_barang,
        b.kode_barang,
        b.barcode,
        b.gambar,
        b.kondisi AS kondisi_barang,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        pg.catatan AS catatan_pengembalian,
        u.nama_lengkap AS nama_petugas
    FROM peminjaman p
    INNER JOIN barang b ON p.id_barang = b.id_barang
    LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman
    LEFT JOIN users u ON p.id_petugas = u.id_user
    WHERE p.id_peminjaman = ? AND p.id_user = ?
    LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "ii", $idPeminjaman, $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$data) {
    header("Location: riwayat.php");
    exit;
}

// Status
$statusData = [
    'menunggu' => ['Menunggu Persetujuan', 'warning', 'bi-clock-history'],
    'disetujui' => ['Disetujui', 'success', 'bi-check-circle'],
    'ditolak' => ['Ditolak', 'danger', 'bi-x-circle'],
    'dikembalikan' => ['Sudah Dikembalikan', 'secondary', 'bi-box-arrow-in-left']
];

$statusInfo = $statusData[$data['status']] ?? [
    'Tidak Diketahui',
    'secondary',
    'bi-question-circle'
];

// Format tanggal
function formatTanggalDetail($tanggal, $waktu = false)
{
    if (!$tanggal) return '-';

    try {
        return (new DateTime($tanggal))->format(
            $waktu ? 'd F Y, H:i' : 'd F Y'
        );
    } catch (Throwable $e) {
        return '-';
    }
}

// Format kondisi
function formatKondisiDetail($kondisi)
{
    $data = [
        'baik' => 'Baik',
        'rusak ringan' => 'Rusak Ringan',
        'rusak berat' => 'Rusak Berat'
    ];

    return $data[$kondisi] ?? '-';
}

// Gambar barang
$gambarBarang = '';

if (!empty($data['gambar'])) {
    if (preg_match('/^https?:\/\//i', $data['gambar'])) {
        $gambarBarang = $data['gambar'];
    } else {
        $gambarBarang = BASE_URL . 'uploads/barang/' .
            rawurlencode(basename($data['gambar']));
    }
}

$namaUser = $_SESSION['nama_lengkap'] ?? 'Peminjam';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Peminjaman | SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --sidebar-width: 250px;
            --bg: #f5f7fb;
            --muted: #64748b;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--bg);
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #1e293b;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 32px;
            min-height: 100vh;
        }

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h3 {
            font-size: 25px;
            font-weight: 750;
            margin: 0 0 6px;
        }

        .page-header p {
            font-size: 14px;
            color: var(--muted);
            margin: 0;
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 10px;
            background: white;
            border: 1px solid #e2e8f0;
            color: #334155;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
        }

        .btn-back:hover {
            color: var(--primary);
            background: #f8fafc;
        }

        .detail-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 24px;
            height: 100%;
            box-shadow: 0 3px 15px rgba(15, 23, 42, .025);
        }

        .status-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            background: linear-gradient(120deg, #1d4ed8, #3b82f6);
            border-radius: 16px;
            padding: 23px 25px;
            color: white;
            margin-bottom: 23px;
        }

        .status-banner h4 {
            font-size: 18px;
            font-weight: 750;
            margin-bottom: 6px;
        }

        .status-banner p {
            font-size: 13px;
            margin: 0;
            opacity: .9;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 13px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 750;
            background: white;
        }

        .badge-warning { color: #b45309; }
        .badge-success { color: #047857; }
        .badge-danger { color: #b91c1c; }
        .badge-secondary { color: #475569; }

        .section-heading {
            font-size: 16px;
            font-weight: 750;
            margin-bottom: 20px;
        }

        .product-image {
            width: 100%;
            height: 220px;
            object-fit: contain;
            border-radius: 12px;
            background: #f8fafc;
            padding: 10px;
        }

        .image-placeholder {
            height: 220px;
            border-radius: 12px;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 55px;
        }

        .product-name {
            font-size: 19px;
            font-weight: 750;
            margin-top: 17px;
            margin-bottom: 7px;
        }

        .product-code {
            font-size: 12px;
            color: var(--muted);
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding: 13px 0;
            border-bottom: 1px solid #f0f2f6;
            font-size: 13px;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: var(--muted);
        }

        .info-value {
            font-weight: 650;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .note-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 15px;
            border-radius: 11px;
            font-size: 13px;
            line-height: 1.7;
            color: #475569;
        }

        .note-box strong {
            display: block;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .timeline {
            position: relative;
            padding-left: 28px;
        }

        .timeline-item {
            position: relative;
            padding-bottom: 24px;
        }

        .timeline-item:last-child {
            padding-bottom: 0;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -22px;
            top: 17px;
            width: 2px;
            height: calc(100% - 8px);
            background: #e2e8f0;
        }

        .timeline-item:last-child::before {
            display: none;
        }

        .timeline-dot {
            position: absolute;
            left: -28px;
            top: 2px;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: #2563eb;
            border: 3px solid #dbeafe;
        }

        .timeline-item strong {
            display: block;
            font-size: 13px;
            margin-bottom: 4px;
        }

        .timeline-item small {
            color: var(--muted);
            font-size: 12px;
        }

        .fine-value {
            font-size: 21px;
            font-weight: 800;
            color: <?= (float)$data['denda'] > 0 ? "'#dc2626'" : "'#059669'" ?>;
        }

        @media(max-width: 900px) {
            .main-content {
                margin-left: 0;
                padding: 22px 16px;
            }
        }

        @media(max-width: 576px) {
            .page-header h3 {
                font-size: 21px;
            }

            .detail-card {
                padding: 18px;
            }

            .status-banner {
                padding: 19px;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    
<div class="page-header">
    <div>
        <h3>Detail Peminjaman</h3>
        <p>Informasi lengkap pengajuan peminjaman barang kamu.</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a
            href="struk.php?id=<?= (int) $data['id_peminjaman'] ?>"
            class="btn btn-primary"
            style="padding:11px 16px; border-radius:10px; font-size:13px; font-weight:650;"
        >
            <i class="bi bi-printer me-1"></i> Cetak Struk
        </a>

        <a href="riwayat.php" class="btn-back">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>


    <div class="status-banner">
        <div>
            <h4>Pengajuan #<?= (int) $data['id_peminjaman'] ?></h4>
            <p>Detail transaksi peminjaman atas nama <?= htmlspecialchars($namaUser) ?>.</p>
        </div>

        <span class="status-badge badge-<?= $statusInfo[1] ?>">
            <i class="bi <?= $statusInfo[2] ?>"></i>
            <?= htmlspecialchars($statusInfo[0]) ?>
        </span>
    </div>

    <div class="row g-4">

        <div class="col-lg-4">

            <div class="detail-card">

                <h5 class="section-heading">Informasi Barang</h5>

                <?php if ($gambarBarang): ?>

                    <img
                        src="<?= htmlspecialchars($gambarBarang) ?>"
                        class="product-image"
                        alt="Foto <?= htmlspecialchars($data['nama_barang']) ?>"
                        onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                    >

                    <div class="image-placeholder" style="display:none;">
                        <i class="bi bi-image"></i>
                    </div>

                <?php else: ?>

                    <div class="image-placeholder">
                        <i class="bi bi-image"></i>
                    </div>

                <?php endif; ?>

                <div class="product-name">
                    <?= htmlspecialchars($data['nama_barang']) ?>
                </div>

                <div class="product-code">
                    Kode Barang: <?= htmlspecialchars($data['kode_barang']) ?>
                </div>

                <hr class="my-4">

                <div class="info-row">
                    <span class="info-label">Barcode</span>
                    <span class="info-value"><?= htmlspecialchars($data['barcode'] ?: '-') ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Jumlah</span>
                    <span class="info-value"><?= (int) $data['jumlah'] ?> unit</span>
                </div>

                <div class="info-row">
                    <span class="info-label">Kondisi Barang</span>
                    <span class="info-value"><?= htmlspecialchars(formatKondisiDetail($data['kondisi_barang'])) ?></span>
                </div>

            </div>

        </div>

        <div class="col-lg-8">

            <div class="detail-card mb-4">

                <h5 class="section-heading">Informasi Peminjaman</h5>

                <div class="info-row">
                    <span class="info-label">Nomor Peminjaman</span>
                    <span class="info-value">#<?= (int) $data['id_peminjaman'] ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Tanggal Pengajuan</span>
                    <span class="info-value"><?= formatTanggalDetail($data['tgl_pengajuan'], true) ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Tanggal Peminjaman</span>
                    <span class="info-value"><?= formatTanggalDetail($data['tgl_pinjam']) ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Rencana Pengembalian</span>
                    <span class="info-value"><?= formatTanggalDetail($data['tgl_kembali_rencana']) ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Petugas Pemroses</span>
                    <span class="info-value"><?= htmlspecialchars($data['nama_petugas'] ?? '-') ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">Status</span>
                    <span class="info-value"><?= htmlspecialchars($statusInfo[0]) ?></span>
                </div>

                <div class="mt-4">
                    <div class="note-box">
                        <strong><i class="bi bi-chat-left-text me-1"></i> Catatan Peminjaman</strong>
                        <?= nl2br(htmlspecialchars($data['catatan'] ?: 'Tidak ada catatan tambahan.')) ?>
                    </div>
                </div>

            </div>

            <?php if ($data['status'] === 'dikembalikan' && $data['tgl_kembali']): ?>

                <div class="detail-card mb-4">

                    <h5 class="section-heading">
                        <i class="bi bi-box-arrow-in-left text-success me-2"></i>
                        Informasi Pengembalian
                    </h5>

                    <div class="info-row">
                        <span class="info-label">Tanggal Dikembalikan</span>
                        <span class="info-value"><?= formatTanggalDetail($data['tgl_kembali']) ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Kondisi Saat Dikembalikan</span>
                        <span class="info-value"><?= htmlspecialchars(formatKondisiDetail($data['kondisi_kembali'])) ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Keterlambatan</span>
                        <span class="info-value"><?= (int) $data['hari_terlambat'] ?> hari</span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Total Denda</span>
                        <span class="info-value fine-value">
                            Rp <?= number_format((float) $data['denda'], 0, ',', '.') ?>
                        </span>
                    </div>

                    <div class="mt-3 note-box">
                        <strong>Catatan Pengembalian</strong>
                        <?= nl2br(htmlspecialchars($data['catatan_pengembalian'] ?: 'Tidak ada catatan pengembalian.')) ?>
                    </div>

                </div>

            <?php endif; ?>

            <div class="detail-card">

                <h5 class="section-heading">Tahapan Peminjaman</h5>

                <div class="timeline">

                    <div class="timeline-item">
                        <span class="timeline-dot"></span>
                        <strong>Pengajuan Dibuat</strong>
                        <small><?= formatTanggalDetail($data['tgl_pengajuan'], true) ?></small>
                    </div>

                    <?php if ($data['status'] === 'menunggu'): ?>

                        <div class="timeline-item">
                            <span class="timeline-dot" style="background:#f59e0b;border-color:#fef3c7;"></span>
                            <strong>Menunggu Persetujuan Petugas</strong>
                            <small>Pengajuan sedang menunggu pemeriksaan.</small>
                        </div>

                    <?php elseif ($data['status'] === 'ditolak'): ?>

                        <div class="timeline-item">
                            <span class="timeline-dot" style="background:#dc2626;border-color:#fee2e2;"></span>
                            <strong>Pengajuan Ditolak</strong>
                            <small>Pengajuan tidak disetujui oleh petugas.</small>
                        </div>

                    <?php else: ?>

                        <div class="timeline-item">
                            <span class="timeline-dot"></span>
                            <strong>Pengajuan Disetujui</strong>
                            <small>Pengajuan telah disetujui petugas.</small>
                        </div>

                        <?php if ($data['status'] === 'dikembalikan'): ?>

                            <div class="timeline-item">
                                <span class="timeline-dot" style="background:#059669;border-color:#d1fae5;"></span>
                                <strong>Barang Telah Dikembalikan</strong>
                                <small><?= formatTanggalDetail($data['tgl_kembali']) ?></small>
                            </div>

                        <?php else: ?>

                            <div class="timeline-item">
                                <span class="timeline-dot" style="background:#f59e0b;border-color:#fef3c7;"></span>
                                <strong>Menunggu Pengembalian Barang</strong>
                                <small>Rencana pengembalian <?= formatTanggalDetail($data['tgl_kembali_rencana']) ?></small>
                            </div>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
