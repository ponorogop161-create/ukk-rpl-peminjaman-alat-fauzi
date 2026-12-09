
<?php
require_once __DIR__ . '/../config/config.php';
wajib_admin();

// ========================================
// KONFIGURASI DATABASE
// ========================================
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'db_peminjaman_barang';

$pesan = '';
$jenisPesan = '';

// ========================================
// BACKUP DATABASE
// ========================================
if (isset($_POST['backup'])) {

    $namaFile = 'backup_sipinjam_' . date('Y-m-d_H-i-s') . '.sql';

    $koneksiBackup = new mysqli(
        $host,
        $username,
        $password,
        $database
    );

    if ($koneksiBackup->connect_error) {
        $pesan = 'Koneksi database gagal: ' . $koneksiBackup->connect_error;
        $jenisPesan = 'danger';
    } else {

        $koneksiBackup->set_charset('utf8mb4');

        $sql = "-- Backup Database SIPINJAM\n";
        $sql .= "-- Database: {$database}\n";
        $sql .= "-- Tanggal: " . date('d-m-Y H:i:s') . "\n\n";

        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        // Ambil seluruh tabel
        $hasilTabel = $koneksiBackup->query("SHOW TABLES");

        if (!$hasilTabel) {
            $pesan = 'Gagal membaca tabel database.';
            $jenisPesan = 'danger';
        } else {

            while ($barisTabel = $hasilTabel->fetch_array()) {

                $tabel = $barisTabel[0];

                // Struktur tabel
                $hasilCreate = $koneksiBackup->query(
                    "SHOW CREATE TABLE `$tabel`"
                );

                if (!$hasilCreate) {
                    continue;
                }

                $dataCreate = $hasilCreate->fetch_assoc();

                $sql .= "\n-- Struktur tabel: {$tabel}\n";
                $sql .= "DROP TABLE IF EXISTS `$tabel`;\n";
                $sql .= $dataCreate['Create Table'] . ";\n\n";

                // Isi tabel
                $hasilData = $koneksiBackup->query(
                    "SELECT * FROM `$tabel`"
                );

                if ($hasilData && $hasilData->num_rows > 0) {

                    $namaKolom = [];

                    while ($field = $hasilData->fetch_field()) {
                        $namaKolom[] = "`" . $field->name . "`";
                    }

                    while ($data = $hasilData->fetch_assoc()) {

                        $nilai = [];

                        foreach ($data as $value) {
                            if ($value === null) {
                                $nilai[] = "NULL";
                            } else {
                                $nilai[] = "'" .
                                    $koneksiBackup->real_escape_string($value) .
                                    "'";
                            }
                        }

                        $sql .= "INSERT INTO `$tabel` (" .
                            implode(', ', $namaKolom) .
                            ") VALUES (" .
                            implode(', ', $nilai) .
                            ");\n";
                    }

                    $sql .= "\n";
                }
            }

            // Backup trigger
            $hasilTrigger = $koneksiBackup->query("SHOW TRIGGERS");

            if ($hasilTrigger) {

                while ($trigger = $hasilTrigger->fetch_assoc()) {

                    $namaTrigger = $trigger['Trigger'];

                    $hasilCreateTrigger = $koneksiBackup->query(
                        "SHOW CREATE TRIGGER `$namaTrigger`"
                    );

                    if ($hasilCreateTrigger) {

                        $dataTrigger = $hasilCreateTrigger->fetch_assoc();

                        $sql .= "\n-- Trigger: {$namaTrigger}\n";
                        $sql .= "DELIMITER //\n";
                        $sql .= $dataTrigger['SQL Original Statement'] . "//\n";
                        $sql .= "DELIMITER ;\n\n";
                    }
                }
            }

            $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

            $koneksiBackup->close();

            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $namaFile . '"');
            header('Content-Length: ' . strlen($sql));

            echo $sql;
            exit;
        }

        $koneksiBackup->close();
    }
}

// ========================================
// RESTORE DATABASE
// ========================================
if (isset($_POST['restore'])) {

    if (
        !isset($_FILES['file_sql']) ||
        $_FILES['file_sql']['error'] !== UPLOAD_ERR_OK
    ) {
        $pesan = 'Silakan pilih file SQL yang valid.';
        $jenisPesan = 'danger';
    } else {

        $file = $_FILES['file_sql'];

        $ekstensi = strtolower(
            pathinfo($file['name'], PATHINFO_EXTENSION)
        );

        if ($ekstensi !== 'sql') {

            $pesan = 'File harus berformat .sql';
            $jenisPesan = 'danger';

        } elseif ($file['size'] <= 0) {

            $pesan = 'File SQL kosong.';
            $jenisPesan = 'danger';

        } else {

            $isiSQL = file_get_contents($file['tmp_name']);

            if ($isiSQL === false) {

                $pesan = 'Gagal membaca file SQL.';
                $jenisPesan = 'danger';

            } else {

                $koneksiRestore = new mysqli(
                    $host,
                    $username,
                    $password,
                    $database
                );

                if ($koneksiRestore->connect_error) {

                    $pesan = 'Koneksi database gagal.';
                    $jenisPesan = 'danger';

                } else {

                    $koneksiRestore->set_charset('utf8mb4');

                    // Membaca perintah SQL termasuk DELIMITER untuk trigger
                    $barisSQL = preg_split('/\R/', $isiSQL);

                    $perintah = '';
                    $delimiter = ';';
                    $berhasil = true;
                    $errorSQL = '';

                    foreach ($barisSQL as $baris) {

                        $barisTrim = trim($baris);

                        if ($barisTrim === '') {
                            continue;
                        }

                        // Abaikan komentar SQL
                        if (str_starts_with($barisTrim, '--')) {
                            continue;
                        }

                        // Atur delimiter
                        if (preg_match('/^DELIMITER\s+(.+)$/i', $barisTrim, $cocok)) {
                            $delimiter = $cocok[1];
                            continue;
                        }

                        $perintah .= $baris . "\n";

                        if (
                            strlen($perintah) >= strlen($delimiter) &&
                            substr(rtrim($perintah), -strlen($delimiter)) === $delimiter
                        ) {

                            $querySQL = trim(
                                substr(
                                    rtrim($perintah),
                                    0,
                                    -strlen($delimiter)
                                )
                            );

                            if ($querySQL !== '') {

                                if (!$koneksiRestore->query($querySQL)) {
                                    $berhasil = false;
                                    $errorSQL = $koneksiRestore->error;
                                    break;
                                }
                            }

                            $perintah = '';
                        }
                    }

                    // Jalankan sisa perintah jika ada
                    if ($berhasil && trim($perintah) !== '') {

                        if (!$koneksiRestore->query(trim($perintah))) {
                            $berhasil = false;
                            $errorSQL = $koneksiRestore->error;
                        }
                    }

                    $koneksiRestore->close();

                    if ($berhasil) {
                        $pesan = 'Database berhasil dipulihkan.';
                        $jenisPesan = 'success';
                    } else {
                        $pesan = 'Restore gagal: ' . $errorSQL;
                        $jenisPesan = 'danger';
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup & Restore - SIPINJAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        body {
            background: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .main-content {
            margin-left: 250px;
            padding: 30px;
        }

        .page-title {
            font-weight: 700;
            color: #243247;
        }

        .backup-card {
            background: #fff;
            border: none;
            border-radius: 12px;
            padding: 25px;
            height: 100%;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
        }

        .icon-box {
            width: 55px;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 25px;
            margin-bottom: 18px;
        }

        .backup-icon {
            background: #e7f1ff;
            color: #0d6efd;
        }

        .restore-icon {
            background: #fff0df;
            color: #e58a18;
        }

        .btn-action {
            padding: 11px 20px;
            font-weight: 600;
            border-radius: 8px;
        }

        @media(max-width:768px) {
            .main-content {
                margin-left: 0;
                padding: 20px 15px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<div class="main-content">

    <div class="mb-4">
        <h3 class="page-title">
            <i class="bi bi-database-gear me-2"></i>
            Backup & Restore
        </h3>
        <p class="text-muted mb-0">
            Kelola pencadangan dan pemulihan database SIPINJAM.
        </p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= e($jenisPesan) ?> alert-dismissible fade show">
            <?= e($pesan) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>
        Backup dan restore hanya mencakup database
        <strong>db_peminjaman_barang</strong>. Foto dan gambar tidak disertakan.
    </div>

    <div class="row g-4">

        <!-- BACKUP -->
        <div class="col-lg-6">
            <div class="backup-card">

                <div class="icon-box backup-icon">
                    <i class="bi bi-download"></i>
                </div>

                <h5 class="fw-bold">Backup Database</h5>

                <p class="text-muted">
                    Unduh salinan database SIPINJAM dalam format SQL
                    untuk disimpan sebagai cadangan.
                </p>

                <form method="POST">
                    <button type="submit" name="backup"
                        class="btn btn-primary btn-action">
                        <i class="bi bi-download me-2"></i>
                        Download Backup SQL
                    </button>
                </form>

            </div>
        </div>

        <!-- RESTORE -->
        <div class="col-lg-6">
            <div class="backup-card">

                <div class="icon-box restore-icon">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </div>

                <h5 class="fw-bold">Restore Database</h5>

                <p class="text-muted">
                    Pulihkan database menggunakan file backup
                    berekstensi .sql.
                </p>

                <form method="POST" enctype="multipart/form-data"
                    onsubmit="return confirm('PERINGATAN! Restore dapat menghapus atau mengganti data yang ada. Lanjutkan?')">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            Pilih File Backup SQL
                        </label>

                        <input type="file" name="file_sql"
                            class="form-control"
                            accept=".sql"
                            required>
                    </div>

                    <button type="submit" name="restore"
                        class="btn btn-warning btn-action">
                        <i class="bi bi-arrow-counterclockwise me-2"></i>
                        Restore Database
                    </button>

                </form>

            </div>
        </div>

    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <h6 class="fw-bold">
                <i class="bi bi-exclamation-triangle text-warning me-2"></i>
                Perhatian
            </h6>

            <ul class="text-muted mb-0">
                <li>Simpan file backup SQL di tempat yang aman.</li>
                <li>Restore dapat mengganti struktur dan isi tabel database.</li>
                <li>Lakukan backup sebelum menjalankan restore.</li>
                <li>Jangan menutup halaman selama proses restore berlangsung.</li>
            </ul>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
