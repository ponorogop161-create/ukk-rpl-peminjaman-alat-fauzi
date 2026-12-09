
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$idUser = (int) $_SESSION['id_user'];

$cari = trim($_GET['cari'] ?? '');
$status = trim($_GET['status'] ?? '');

$statusValid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

$where = ["p.id_user = ?"];
$params = [$idUser];
$types = "i";

if ($cari !== '') {
    $where[] = "(b.nama_barang LIKE ? OR b.kode_barang LIKE ?)";
    $keyword = "%{$cari}%";
    $params[] = $keyword;
    $params[] = $keyword;
    $types .= "ss";
}

if (in_array($status, $statusValid, true)) {
    $where[] = "p.status = ?";
    $params[] = $status;
    $types .= "s";
}

$whereSql = implode(' AND ', $where);

$sql = "
    SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        b.nama_barang,
        b.kode_barang,
        b.gambar,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda
    FROM peminjaman p
    INNER JOIN barang b ON p.id_barang = b.id_barang
    LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman
    WHERE {$whereSql}
    ORDER BY p.tgl_pengajuan DESC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$daftarPeminjaman = [];

while ($row = mysqli_fetch_assoc($result)) {
    $daftarPeminjaman[] = $row;
}

mysqli_stmt_close($stmt);

// Statistik
function statistikRiwayat($conn, $idUser, $status = null)
{
    if ($status === null) {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total FROM peminjaman WHERE id_user = ?"
        );
        mysqli_stmt_bind_param($stmt, "i", $idUser);
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total FROM peminjaman WHERE id_user = ? AND status = ?"
        );
        mysqli_stmt_bind_param($stmt, "is", $idUser, $status);
    }

    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (int) ($data['total'] ?? 0);
}

$total = statistikRiwayat($conn, $idUser);
$menunggu = statistikRiwayat($conn, $idUser, 'menunggu');
$disetujui = statistikRiwayat($conn, $idUser, 'disetujui');
$dikembalikan = statistikRiwayat($conn, $idUser, 'dikembalikan');

function statusRiwayat($status)
{
    $data = [
        'menunggu' => ['Menunggu', 'warning', 'bi-clock-history'],
        'disetujui' => ['Disetujui', 'success', 'bi-check-circle'],
        'ditolak' => ['Ditolak', 'danger', 'bi-x-circle'],
        'dikembalikan' => ['Dikembalikan', 'secondary', 'bi-box-arrow-in-left']
    ];

    return $data[$status] ?? ['Tidak diketahui', 'secondary', 'bi-question-circle'];
}

function tanggalRiwayat($tanggal, $denganWaktu = false)
{
    if (!$tanggal) return '-';

    try {
        $date = new DateTime($tanggal);
        return $date->format($denganWaktu ? 'd/m/Y H:i' : 'd/m/Y');
    } catch (Throwable $e) {
        return '-';
    }
}

function gambarRiwayat($gambar)
{
    $gambar = trim($gambar ?? '');

    if ($gambar === '') return '';

    if (preg_match('/^https?:\/\//i', $gambar)) {
        return $gambar;
    }

    return BASE_URL . 'uploads/barang/' . rawurlencode(basename($gambar));
}

$namaUser = $_SESSION['nama_lengkap'] ?? 'Peminjam';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Peminjaman | SIPINJAM</title>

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
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .page-header h3 {
            font-size: 25px;
            font-weight: 750;
            margin: 0 0 6px;
        }

        .page-header p {
            color: var(--muted);
            font-size: 14px;
            margin: 0;
        }

        .btn-primary-custom {
            background: var(--primary);
            color: white;
            border: none;
            padding: 11px 17px;
            border-radius: 10px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
        }

        .btn-primary-custom:hover {
            background: #1d4ed8;
            color: white;
        }

        .stat-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            padding: 19px;
            height: 100%;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .stat-card small {
            color: var(--muted);
            font-size: 12px;
        }

        .stat-card h4 {
            font-size: 23px;
            font-weight: 750;
            margin: 3px 0 0;
        }

        .content-card {
            background: white;
            border: 1px solid #edf0f5;
            border-radius: 16px;
            padding: 23px;
            box-shadow: 0 3px 15px rgba(15, 23, 42, .025);
        }

        .filter-area {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .filter-area .form-control,
        .filter-area .form-select {
            border: 1px solid #dce3ed;
            border-radius: 10px;
            min-height: 43px;
            font-size: 13px;
        }

        .filter-area .form-control {
            min-width: 220px;
        }

        .filter-area .form-select {
            width: 180px;
        }

        .table {
            vertical-align: middle;
            margin-bottom: 0;
            min-width: 850px;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 11px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 14px 12px;
            border-bottom: 1px solid #e9eef5;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 14px 12px;
            font-size: 12px;
            border-bottom: 1px solid #f0f2f6;
        }

        .product-info {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 190px;
        }

        .product-info img,
        .product-placeholder {
            width: 43px;
            height: 43px;
            border-radius: 9px;
            object-fit: cover;
            background: #eff6ff;
            flex-shrink: 0;
        }

        .product-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 18px;
        }

        .product-info strong {
            display: block;
            font-size: 12px;
            margin-bottom: 3px;
        }

        .product-info small {
            color: var(--muted);
            font-size: 11px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 9px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 750;
            white-space: nowrap;
        }

        .status-warning {
            color: #b45309;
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

        .status-secondary {
            color: #475569;
            background: #e2e8f0;
        }

        .btn-detail {
            width: 33px;
            height: 33px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #eff6ff;
            color: #2563eb;
            border-radius: 8px;
            text-decoration: none;
        }

        .btn-detail:hover {
            background: #2563eb;
            color: white;
        }

        .empty-state {
            text-align: center;
            padding: 55px 15px;
        }

        .empty-state i {
            font-size: 52px;
            color: #cbd5e1;
        }

        .empty-state h5 {
            font-size: 16px;
            font-weight: 750;
            margin-top: 14px;
        }

        .empty-state p {
            font-size: 13px;
            color: var(--muted);
        }

        .result-info {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 14px;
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

            .content-card {
                padding: 15px;
            }

            .filter-area > * {
                width: 100% !important;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h3>Riwayat Peminjaman</h3>
            <p>Pantau seluruh pengajuan dan status peminjaman barang kamu.</p>
        </div>

        <a href="peminjaman.php" class="btn-primary-custom">
            <i class="bi bi-plus-circle me-1"></i> Ajukan Peminjaman
        </a>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">
            <div class="stat-card">
                <div class="stat-icon" style="background:#eff6ff;color:#2563eb;">
                    <i class="bi bi-journal-text"></i>
                </div>
                <div>
                    <small>Total Pengajuan</small>
                    <h4><?= $total ?></h4>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="stat-card">
                <div class="stat-icon" style="background:#fff7ed;color:#ea580c;">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <small>Menunggu</small>
                    <h4><?= $menunggu ?></h4>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="stat-card">
                <div class="stat-icon" style="background:#ecfdf5;color:#059669;">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <small>Disetujui</small>
                    <h4><?= $disetujui ?></h4>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="stat-card">
                <div class="stat-icon" style="background:#f1f5f9;color:#475569;">
                    <i class="bi bi-box-arrow-in-left"></i>
                </div>
                <div>
                    <small>Dikembalikan</small>
                    <h4><?= $dikembalikan ?></h4>
                </div>
            </div>
        </div>

    </div>

    <div class="content-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1" style="font-size:16px;">Daftar Peminjaman</h5>
                <small class="text-muted" style="font-size:12px;">Data peminjaman berdasarkan akun yang sedang login.</small>
            </div>
        </div>

        <form method="GET" class="filter-area">

            <input
                type="text"
                name="cari"
                class="form-control"
                placeholder="Cari nama atau kode barang..."
                value="<?= htmlspecialchars($cari) ?>"
            >

            <select name="status" class="form-select">
                <option value="">Semua Status</option>
                <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                <option value="dikembalikan" <?= $status === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
            </select>

            <button type="submit" class="btn-primary-custom">
                <i class="bi bi-search me-1"></i> Cari
            </button>

            <a href="riwayat.php" class="btn btn-light border" style="border-radius:10px;font-size:13px;padding:10px 15px;">
                Reset
            </a>

        </form>

        <div class="result-info">
            Menampilkan <?= count($daftarPeminjaman) ?> data peminjaman.
        </div>

        <?php if (empty($daftarPeminjaman)): ?>

            <div class="empty-state">
                <i class="bi bi-inbox"></i>
                <h5>Belum Ada Data Peminjaman</h5>
                <p>Belum ada pengajuan yang sesuai dengan pencarian kamu.</p>
                <a href="peminjaman.php" class="btn-primary-custom d-inline-block mt-2">
                    <i class="bi bi-plus-circle me-1"></i> Ajukan Sekarang
                </a>
            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Barang</th>
                            <th>Jumlah</th>
                            <th>Tanggal Pinjam</th>
                            <th>Rencana Kembali</th>
                            <th>Status</th>
                            <th>Detail</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($daftarPeminjaman as $index => $row): ?>

                            <?php
                            [$labelStatus, $warnaStatus, $iconStatus] = statusRiwayat($row['status']);
                            $gambar = gambarRiwayat($row['gambar']);
                            ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td>
                                    <div class="product-info">

                                        <?php if ($gambar): ?>
                                            <img
                                                src="<?= htmlspecialchars($gambar) ?>"
                                                alt="Foto barang"
                                                onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                                            >
                                            <div class="product-placeholder" style="display:none;">
                                                <i class="bi bi-image"></i>
                                            </div>
                                        <?php else: ?>
                                            <div class="product-placeholder">
                                                <i class="bi bi-image"></i>
                                            </div>
                                        <?php endif; ?>

                                        <div>
                                            <strong><?= htmlspecialchars($row['nama_barang']) ?></strong>
                                            <small><?= htmlspecialchars($row['kode_barang']) ?></small>
                                        </div>

                                    </div>
                                </td>

                                <td><?= (int) $row['jumlah'] ?> unit</td>

                                <td><?= tanggalRiwayat($row['tgl_pinjam']) ?></td>

                                <td><?= tanggalRiwayat($row['tgl_kembali_rencana']) ?></td>

                                <td>
                                    <span class="status-badge status-<?= $warnaStatus ?>">
                                        <i class="bi <?= $iconStatus ?>"></i>
                                        <?= $labelStatus ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="detail_peminjaman.php?id=<?= (int) $row['id_peminjaman'] ?>"
                                        class="btn-detail"
                                        title="Lihat detail"
                                    >
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
