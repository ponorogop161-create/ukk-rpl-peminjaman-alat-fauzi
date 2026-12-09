
<?php
require_once __DIR__ . '/../config/config.php';
wajib_peminjam();

$namaPengguna = $_SESSION['nama_lengkap'] ?? 'Peminjam';

// =====================================
// PENCARIAN DAN FILTER
// =====================================
$cari = trim($_GET['cari'] ?? '');
$kondisi = trim($_GET['kondisi'] ?? '');

$kondisiValid = ['baik', 'rusak ringan', 'rusak berat'];

$sql = "
    SELECT
        id_barang,
        kode_barang,
        barcode_pabrik,
        barcode,
        nama_barang,
        gambar,
        stok,
        kondisi,
        keterangan
    FROM barang
    WHERE 1=1
";

$types = '';
$params = [];

if ($cari !== '') {
    $sql .= "
        AND (
            nama_barang LIKE ?
            OR kode_barang LIKE ?
            OR barcode LIKE ?
            OR barcode_pabrik LIKE ?
        )
    ";

    $keyword = "%{$cari}%";

    $types .= 'ssss';
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($kondisi, $kondisiValid, true)) {
    $sql .= " AND kondisi = ? ";
    $types .= 's';
    $params[] = $kondisi;
}

$sql .= " ORDER BY nama_barang ASC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Gagal menyiapkan pencarian barang.');
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$resultBarang = mysqli_stmt_get_result($stmt);

// =====================================
// STATISTIK BARANG
// =====================================
$queryStatistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_barang,
        SUM(CASE WHEN stok > 0 AND kondisi = 'baik' THEN 1 ELSE 0 END) AS tersedia,
        SUM(CASE WHEN stok <= 0 THEN 1 ELSE 0 END) AS habis
     FROM barang"
);

$statistik = [
    'total_barang' => 0,
    'tersedia' => 0,
    'habis' => 0
];

if ($queryStatistik) {
    $data = mysqli_fetch_assoc($queryStatistik);

    $statistik['total_barang'] = (int) $data['total_barang'];
    $statistik['tersedia'] = (int) $data['tersedia'];
    $statistik['habis'] = (int) $data['habis'];
}

// =====================================
// FUNGSI GAMBAR BARANG
// =====================================
function gambarBarangPeminjam($gambar)
{
    $gambar = trim($gambar ?? '');

    if ($gambar === '') {
        return '';
    }

    // Jika gambar berupa URL
    if (preg_match('/^https?:\/\//i', $gambar)) {
        return $gambar;
    }

    // Lokasi gambar mengikuti folder upload admin
    return BASE_URL . 'uploads/barang/' . rawurlencode(basename($gambar));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Barang | SIPINJAM</title>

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

        .stat-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 15px;
            padding: 20px;
            height: 100%;
            box-shadow: 0 3px 12px rgba(30,50,90,.035);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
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

        .icon-green {
            background: #e4f8ed;
            color: #20a464;
        }

        .icon-red {
            background: #ffeded;
            color: #e25353;
        }

        .stat-number {
            font-size: 26px;
            font-weight: 800;
            color: #172b4d;
            margin-top: 15px;
        }

        .stat-label {
            font-size: 12px;
            color: #8995a8;
        }

        .filter-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            padding: 19px;
            margin: 24px 0;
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

        .form-control,
        .form-select {
            min-height: 43px;
            border: 1px solid #e6eaf0;
            border-radius: 9px;
            font-size: 12px;
            box-shadow: none !important;
        }

        .btn-search {
            background: #2463d3;
            color: white;
            border: 0;
            border-radius: 9px;
            padding: 0 19px;
            font-size: 12px;
            font-weight: 650;
        }

        .btn-search:hover {
            background: #174fae;
            color: white;
        }

        .btn-reset {
            background: #f1f4f8;
            color: #61718a;
            border-radius: 9px;
            padding: 0 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 12px;
        }

        .section-heading {
            font-size: 16px;
            font-weight: 750;
            color: #172b4d;
            margin-bottom: 5px;
        }

        .section-description {
            font-size: 12px;
            color: #929daf;
            margin-bottom: 18px;
        }

        .product-card {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            overflow: hidden;
            height: 100%;
            transition: .2s;
            box-shadow: 0 3px 12px rgba(30,50,90,.035);
        }

        .product-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(30,50,90,.09);
        }

        .product-image {
            width: 100%;
            height: 185px;
            background: #f1f5fb;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-placeholder {
            color: #aab6c8;
            font-size: 52px;
        }

        .product-body {
            padding: 17px;
        }

        .product-code {
            font-size: 10px;
            color: #8995a8;
            margin-bottom: 7px;
        }

        .product-name {
            font-size: 14px;
            font-weight: 750;
            color: #263852;
            margin-bottom: 12px;
            min-height: 35px;
        }

        .product-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding: 9px 0;
            border-top: 1px solid #f0f2f6;
            font-size: 11px;
        }

        .info-label {
            color: #8995a8;
        }

        .info-value {
            font-weight: 700;
            color: #34445e;
            text-align: right;
        }

        .stock-available {
            color: #168b50;
        }

        .stock-empty {
            color: #d94d4d;
        }

        .condition-badge {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .condition-baik {
            background: #e4f8ed;
            color: #168b50;
        }

        .condition-ringan {
            background: #fff3df;
            color: #d58b14;
        }

        .condition-berat {
            background: #ffebeb;
            color: #d94d4d;
        }

        .btn-borrow {
            display: block;
            width: 100%;
            background: #2463d3;
            color: #fff;
            border: 0;
            border-radius: 8px;
            padding: 10px;
            text-align: center;
            text-decoration: none;
            font-size: 11px;
            font-weight: 700;
            margin-top: 14px;
        }

        .btn-borrow:hover {
            background: #174fae;
            color: #fff;
        }

        .btn-disabled {
            background: #e9edf3;
            color: #8995a8;
            cursor: not-allowed;
        }

        .btn-disabled:hover {
            background: #e9edf3;
            color: #8995a8;
        }

        .empty-state {
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 14px;
            text-align: center;
            padding: 60px 20px;
            color: #8995a8;
        }

        .empty-state i {
            font-size: 45px;
            display: block;
            margin-bottom: 12px;
        }

        .footer-note {
            color: #9aa6b8;
            font-size: 11px;
            margin-top: 25px;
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

            .filter-form {
                flex-direction: column;
            }

            .filter-form > * {
                width: 100%;
                min-height: 43px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_peminjam.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h3 class="page-title">Data Barang</h3>
            <p class="page-subtitle">
                Lihat daftar barang dan ketersediaan stok untuk dipinjam.
            </p>
        </div>

        <div class="header-label">
            <i class="bi bi-box-seam me-1"></i>
            KATALOG BARANG
        </div>
    </div>

    <!-- Statistik -->
    <div class="row g-3">

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Jenis Barang</span>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-boxes"></i>
                    </div>
                </div>

                <div class="stat-number">
                    <?= number_format($statistik['total_barang']) ?>
                </div>

                <div class="stat-label">Barang terdaftar dalam sistem</div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Barang Tersedia</span>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>

                <div class="stat-number">
                    <?= number_format($statistik['tersedia']) ?>
                </div>

                <div class="stat-label">Stok tersedia dan kondisi baik</div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Stok Habis</span>
                    <div class="stat-icon icon-red">
                        <i class="bi bi-exclamation-circle"></i>
                    </div>
                </div>

                <div class="stat-number">
                    <?= number_format($statistik['habis']) ?>
                </div>

                <div class="stat-label">Barang dengan stok kosong</div>
            </div>
        </div>

    </div>

    <!-- Pencarian -->
    <div class="filter-card">

        <form method="GET" class="d-flex gap-2 filter-form">

            <div class="search-box">
                <i class="bi bi-search"></i>

                <input
                    type="text"
                    name="cari"
                    class="form-control"
                    placeholder="Cari nama barang, kode, atau barcode..."
                    value="<?= htmlspecialchars($cari) ?>"
                >
            </div>

            <select name="kondisi" class="form-select" style="max-width:190px">
                <option value="">Semua Kondisi</option>

                <?php foreach ($kondisiValid as $item): ?>
                    <option
                        value="<?= htmlspecialchars($item) ?>"
                        <?= $kondisi === $item ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars(ucfirst($item)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-search">
                <i class="bi bi-search me-1"></i>
                Cari
            </button>

            <a href="barang.php" class="btn-reset">
                <i class="bi bi-arrow-counterclockwise me-1"></i>
                Reset
            </a>

        </form>

    </div>

    <!-- Daftar barang -->
    <div class="mb-3">
        <h5 class="section-heading">Katalog Barang</h5>
        <p class="section-description">
            Berikut daftar barang yang tercatat dalam sistem SIPINJAM.
        </p>
    </div>

    <div class="row g-3">

        <?php if (mysqli_num_rows($resultBarang) > 0): ?>

            <?php while ($row = mysqli_fetch_assoc($resultBarang)): ?>

                <?php
                    $gambar = gambarBarangPeminjam($row['gambar']);

                    $stokTersedia = (
                        (int) $row['stok'] > 0 &&
                        $row['kondisi'] === 'baik'
                    );

                    $kelasKondisi = [
                        'baik' => 'condition-baik',
                        'rusak ringan' => 'condition-ringan',
                        'rusak berat' => 'condition-berat'
                    ];

                    $badgeKondisi = $kelasKondisi[$row['kondisi']]
                        ?? 'condition-baik';
                ?>

                <div class="col-xl-3 col-lg-4 col-md-6">

                    <div class="product-card">

                        <div class="product-image">

                            <?php if ($gambar !== ''): ?>

    <img
        src="<?= htmlspecialchars($gambar, ENT_QUOTES, 'UTF-8') ?>"
        alt="<?= htmlspecialchars($row['nama_barang'], ENT_QUOTES, 'UTF-8') ?>"
        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
    >

    <div class="product-placeholder" style="display:none">
        <i class="bi bi-image"></i>
    </div>

<?php else: ?>

    <div class="product-placeholder">
        <i class="bi bi-image"></i>
    </div>

<?php endif; ?>

                        </div>

                        <div class="product-body">

                            <div class="product-code">
                                KODE: <?= htmlspecialchars($row['kode_barang']) ?>
                            </div>

                            <h6 class="product-name">
                                <?= htmlspecialchars($row['nama_barang']) ?>
                            </h6>

                            <div class="product-info">
                                <span class="info-label">Barcode</span>
                                <span class="info-value">
                                    <?= htmlspecialchars(
                                        $row['barcode'] ?: $row['barcode_pabrik'] ?: '-'
                                    ) ?>
                                </span>
                            </div>

                            <div class="product-info">
                                <span class="info-label">Stok</span>
                                <span class="info-value <?= (int) $row['stok'] > 0 ? 'stock-available' : 'stock-empty' ?>">
                                    <?= (int) $row['stok'] ?> unit
                                </span>
                            </div>

                            <div class="product-info">
                                <span class="info-label">Kondisi</span>
                                <span class="condition-badge <?= $badgeKondisi ?>">
                                    <?= htmlspecialchars(ucfirst($row['kondisi'])) ?>
                                </span>
                            </div>

                            <?php if (!empty($row['keterangan'])): ?>
                                <div class="product-info">
                                    <span class="info-label">Keterangan</span>
                                    <span class="info-value">
                                        <?= htmlspecialchars($row['keterangan']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <?php if ($stokTersedia): ?>

                                <a
                                    href="<?= BASE_URL ?>peminjam/peminjaman.php?id_barang=<?= (int) $row['id_barang'] ?>"
                                    class="btn-borrow"
                                >
                                    <i class="bi bi-clipboard-plus me-1"></i>
                                    Ajukan Peminjaman
                                </a>

                            <?php else: ?>

                                <span class="btn-borrow btn-disabled">
                                    <i class="bi bi-lock me-1"></i>
                                    Tidak Tersedia
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="col-12">
                <div class="empty-state">
                    <i class="bi bi-search"></i>

                    <h6 class="fw-bold text-dark">
                        Barang Tidak Ditemukan
                    </h6>

                    <p class="mb-0">
                        Coba gunakan kata kunci atau filter kondisi yang berbeda.
                    </p>
                </div>
            </div>

        <?php endif; ?>

    </div>

    <div class="footer-note">
        <i class="bi bi-shield-check me-1"></i>
        SIPINJAM — Sistem Informasi Peminjaman Barang
    </div>

</main>

</body>
</html>
