
<?php
require_once __DIR__ . '/../config/config.php';
wajib_admin();

$error = '';
$success = '';
$editBarang = null;
$editUnit = null;

$folderGambar = __DIR__ . '/../uploads/barang/';
$urlGambar = BASE_URL . 'uploads/barang/';
$folderFotoUnit = __DIR__ . '/../uploads/unit_barang/';
$urlFotoUnit = BASE_URL . 'uploads/unit_barang/';

if (!is_dir($folderGambar)) {
    mkdir($folderGambar, 0755, true);
}
if (!is_dir($folderFotoUnit)) {
    mkdir($folderFotoUnit, 0755, true);
}

$kondisiValid = ['baik', 'rusak ringan', 'rusak berat'];
$statusValid = ['tersedia', 'dipinjam', 'rusak', 'hilang', 'dihapus'];

/* =====================================================
   FUNGSI BARANG
===================================================== */

function ambil_barang($conn, $id)
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM barang WHERE id_barang = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $data;
}

function upload_gambar_barang($file, $folder)
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['nama' => null, 'error' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['nama' => null, 'error' => 'Gagal mengunggah gambar.'];
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        return ['nama' => null, 'error' => 'Ukuran gambar maksimal 3 MB.'];
    }

    $info = @getimagesize($file['tmp_name']);
    $format = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!$info || !isset($format[$info['mime']])) {
        return ['nama' => null, 'error' => 'Format gambar harus JPG, PNG, atau WEBP.'];
    }

    $nama = bin2hex(random_bytes(16)) . '.' . $format[$info['mime']];

    if (!move_uploaded_file($file['tmp_name'], $folder . $nama)) {
        return ['nama' => null, 'error' => 'Gambar gagal disimpan.'];
    }

    return ['nama' => $nama, 'error' => null];
}

function hapus_gambar_barang($nama, $folder)
{
    if ($nama) {
        $path = $folder . basename($nama);

        if (is_file($path)) {
            unlink($path);
        }
    }
}

/* =====================================================
   FUNGSI UNIT
===================================================== */

function buat_kode_aset($conn, $kodeBarang)
{
    $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($kodeBarang)));

    if ($prefix === '') {
        throw new Exception('Kode barang tidak valid untuk membuat kode aset.');
    }

    $pola = $prefix . '-%';

    $stmt = mysqli_prepare(
        $conn,
        "SELECT kode_aset FROM unit_barang WHERE kode_aset LIKE ?"
    );

    mysqli_stmt_bind_param($stmt, 's', $pola);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $terbesar = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/i', $row['kode_aset'], $m)) {
            $terbesar = max($terbesar, (int) $m[1]);
        }
    }

    mysqli_stmt_close($stmt);

    return $prefix . '-' . str_pad($terbesar + 1, 4, '0', STR_PAD_LEFT);
}

function buat_barcode_unit($kodeAset)
{
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', $kodeAset));
}

function upload_foto_unit($file, $folder)
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['nama' => null, 'error' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['nama' => null, 'error' => 'Gagal mengunggah foto unit.'];
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        return ['nama' => null, 'error' => 'Ukuran foto unit maksimal 3 MB.'];
    }

    $info = @getimagesize($file['tmp_name']);
    $format = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!$info || !isset($format[$info['mime']])) {
        return ['nama' => null, 'error' => 'Format foto harus JPG, PNG, atau WEBP.'];
    }

    $nama = 'unit_' . bin2hex(random_bytes(12)) . '.' . $format[$info['mime']];

    if (!move_uploaded_file($file['tmp_name'], $folder . $nama)) {
        return ['nama' => null, 'error' => 'Foto unit gagal disimpan.'];
    }

    return ['nama' => $nama, 'error' => null];
}

function hitung_unit_barang($conn, $idBarang)
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'tersedia') AS tersedia,
            SUM(status = 'dipinjam') AS dipinjam,
            SUM(status = 'rusak') AS rusak,
            SUM(status = 'hilang') AS hilang
         FROM unit_barang
         WHERE id_barang = ? AND status <> 'dihapus'"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idBarang);
    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $data ?: [
        'total' => 0,
        'tersedia' => 0,
        'dipinjam' => 0,
        'rusak' => 0,
        'hilang' => 0
    ];
}

/* =====================================================
   BARCODE OTOMATIS UNIT LAMA
===================================================== */

$hasilBarcodeLama = mysqli_query(
    $conn,
    "UPDATE unit_barang
     SET barcode = UPPER(REPLACE(kode_aset, '-', ''))
     WHERE barcode IS NULL OR barcode = ''"
);

if (!$hasilBarcodeLama) {
    $error = 'Gagal memperbarui barcode unit lama. Pastikan kolom barcode sudah tersedia.';
}

/* =====================================================
   TAMBAH BARANG + UNIT INVENTARIS OTOMATIS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_barang'])) {
    $idKategori = (int) ($_POST['id_kategori'] ?? 0);
    $kode = trim($_POST['kode_barang'] ?? '');
    $barcodePabrik = trim($_POST['barcode_pabrik'] ?? '');
    $nama = trim($_POST['nama_barang'] ?? '');
    $stok = (int) ($_POST['stok'] ?? 0);
    $kondisi = $_POST['kondisi'] ?? 'baik';
    $keterangan = trim($_POST['keterangan'] ?? '');

    if (
        $idKategori <= 0 || $kode === '' || $nama === '' ||
        $stok < 1 || !in_array($kondisi, $kondisiValid, true)
    ) {
        $error = 'Lengkapi data barang dengan benar. Stok awal minimal 1 agar unit inventaris dapat dibuat otomatis.';
    } else {
        $upload = upload_gambar_barang(
            $_FILES['gambar'] ?? null,
            $folderGambar
        );

        if ($upload['error']) {
            $error = $upload['error'];
        } else {
            $gambar = $upload['nama'];
            $barcodeDatabase = $barcodePabrik !== '' ? $barcodePabrik : null;
            $stmtBarang = null;
            $stmtUnit = null;

            try {
                mysqli_begin_transaction($conn);

                // Simpan data induk barang.
                $stmtBarang = mysqli_prepare(
                    $conn,
                    "INSERT INTO barang
                    (
                        id_kategori,
                        kode_barang,
                        barcode,
                        barcode_pabrik,
                        nama_barang,
                        stok,
                        kondisi,
                        keterangan,
                        gambar
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmtBarang,
                    'issssisss',
                    $idKategori,
                    $kode,
                    $barcodeDatabase,
                    $barcodeDatabase,
                    $nama,
                    $stok,
                    $kondisi,
                    $keterangan,
                    $gambar
                );
                mysqli_stmt_execute($stmtBarang);
                mysqli_stmt_close($stmtBarang);
                $stmtBarang = null;

                $idBarangBaru = (int) mysqli_insert_id($conn);

                // Siapkan query unit; setiap unit mendapat kode aset dan barcode sendiri.
                $stmtUnit = mysqli_prepare(
                    $conn,
                    "INSERT INTO unit_barang
                    (
                        id_barang,
                        kode_aset,
                        barcode,
                        nomor_seri,
                        lokasi,
                        tahun_perolehan,
                        kondisi,
                        status,
                        foto,
                        keterangan
                    )
                    VALUES (?, ?, ?, NULL, NULL, NULL, ?, 'tersedia', NULL, NULL)"
                );

                for ($i = 0; $i < $stok; $i++) {
                    $kodeAset = buat_kode_aset($conn, $kode);
                    $barcodeUnit = buat_barcode_unit($kodeAset);

                    mysqli_stmt_bind_param(
                        $stmtUnit,
                        'isss',
                        $idBarangBaru,
                        $kodeAset,
                        $barcodeUnit,
                        $kondisi
                    );
                    mysqli_stmt_execute($stmtUnit);
                }

                mysqli_stmt_close($stmtUnit);
                $stmtUnit = null;

                mysqli_commit($conn);
                header('Location: barang.php?pesan=tambah');
                exit;

            } catch (Throwable $e) {
                mysqli_rollback($conn);

                if ($stmtBarang instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmtBarang);
                }
                if ($stmtUnit instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmtUnit);
                }

                hapus_gambar_barang($gambar, $folderGambar);

                if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) {
                    $error = 'Kode barang, barcode pabrik, atau barcode unit sudah digunakan. Periksa kode barang lalu coba lagi.';
                } else {
                    $error = 'Gagal menambahkan barang dan unit inventaris otomatis. Periksa struktur tabel barang dan unit_barang.';
                }
            }
        }
    }
}

/* =====================================================
   EDIT BARANG
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_barang'])) {
    $id = (int) ($_POST['id_barang'] ?? 0);
    $idKategori = (int) ($_POST['id_kategori'] ?? 0);
    $kode = trim($_POST['kode_barang'] ?? '');
    $barcodePabrik = trim($_POST['barcode_pabrik'] ?? '');
    $nama = trim($_POST['nama_barang'] ?? '');
    $stok = (int) ($_POST['stok'] ?? 0);
    $kondisi = $_POST['kondisi'] ?? 'baik';
    $keterangan = trim($_POST['keterangan'] ?? '');

    $barangLama = $id > 0 ? ambil_barang($conn, $id) : null;

    if (
        !$barangLama || $idKategori <= 0 || $kode === '' ||
        $nama === '' || $stok < 0 ||
        !in_array($kondisi, $kondisiValid, true)
    ) {
        $error = 'Data barang tidak valid.';
    } else {
        $upload = upload_gambar_barang($_FILES['gambar'] ?? null, $folderGambar);

        if ($upload['error']) {
            $error = $upload['error'];
        } else {
            $gambar = $upload['nama'] ?: $barangLama['gambar'];
            $barcodeDatabase = $barcodePabrik !== '' ? $barcodePabrik : null;

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE barang SET
                    id_kategori = ?,
                    kode_barang = ?,
                    barcode = ?,
                    barcode_pabrik = ?,
                    nama_barang = ?,
                    stok = ?,
                    kondisi = ?,
                    keterangan = ?,
                    gambar = ?
                 WHERE id_barang = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'issssisssi',
                $idKategori,
                $kode,
                $barcodeDatabase,
                $barcodeDatabase,
                $nama,
                $stok,
                $kondisi,
                $keterangan,
                $gambar,
                $id
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                if ($upload['nama'] && $barangLama['gambar']) {
                    hapus_gambar_barang($barangLama['gambar'], $folderGambar);
                }

                header('Location: barang.php?pesan=edit');
                exit;
            }

            $kodeError = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);

            if ($upload['nama']) {
                hapus_gambar_barang($upload['nama'], $folderGambar);
            }

            $error = $kodeError === 1062
                ? 'Kode barang atau barcode sudah digunakan.'
                : 'Gagal memperbarui barang.';
        }
    }
}

/* =====================================================
   HAPUS BARANG PERMANEN
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_barang'])) {
    $id = (int) ($_POST['id_barang'] ?? 0);

    if ($id <= 0) {
        $error = 'ID barang tidak valid.';
    } else {
        $barangLama = ambil_barang($conn, $id);

        if (!$barangLama) {
            $error = 'Data barang tidak ditemukan.';
        } else {

            // Cek seluruh unit, termasuk unit yang sudah dinonaktifkan
            $stmtUnit = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM unit_barang
                 WHERE id_barang = ?"
            );

            mysqli_stmt_bind_param($stmtUnit, 'i', $id);
            mysqli_stmt_execute($stmtUnit);

            $totalUnit = (int) mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmtUnit)
            )['total'];

            mysqli_stmt_close($stmtUnit);

            // Cek riwayat peminjaman
            $stmtPinjam = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM peminjaman
                 WHERE id_barang = ?"
            );

            mysqli_stmt_bind_param($stmtPinjam, 'i', $id);
            mysqli_stmt_execute($stmtPinjam);

            $totalPeminjaman = (int) mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmtPinjam)
            )['total'];

            mysqli_stmt_close($stmtPinjam);

            if ($totalUnit > 0) {
                $error = 'Barang tidak dapat dihapus karena masih memiliki data unit inventaris.';

            } elseif ($totalPeminjaman > 0) {
                $error = 'Barang tidak dapat dihapus karena memiliki riwayat peminjaman.';

            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM barang WHERE id_barang = ?"
                );

                mysqli_stmt_bind_param($stmt, 'i', $id);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);

                    hapus_gambar_barang(
                        $barangLama['gambar'],
                        $folderGambar
                    );

                    header('Location: barang.php?pesan=hapus');
                    exit;
                }

                mysqli_stmt_close($stmt);
                $error = 'Barang gagal dihapus. Periksa relasi data pada database.';
            }
        }
    }
}

/* =====================================================
   TAMBAH UNIT BARANG
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_unit'])) {
    $idBarang = (int) ($_POST['id_barang'] ?? 0);
    $nomorSeri = trim($_POST['nomor_seri'] ?? '');
    $lokasi = trim($_POST['lokasi'] ?? '');
    $tahun = trim($_POST['tahun_perolehan'] ?? '');
    $kondisi = $_POST['kondisi'] ?? 'baik';
    $keterangan = trim($_POST['keterangan_unit'] ?? '');

    try {
        $barangInduk = ambil_barang($conn, $idBarang);

        if (!$barangInduk) {
            throw new Exception('Barang induk tidak ditemukan.');
        }

        if (!in_array($kondisi, $kondisiValid, true)) {
            throw new Exception('Kondisi unit tidak valid.');
        }

        if ($tahun !== '' && (!ctype_digit($tahun) || (int) $tahun < 1901 || (int) $tahun > 2155)) {
            throw new Exception('Tahun perolehan tidak valid.');
        }

        $fotoUpload = upload_foto_unit($_FILES['foto_unit'] ?? null, $folderFotoUnit);

        if ($fotoUpload['error']) {
            throw new Exception($fotoUpload['error']);
        }

        $kodeAset = buat_kode_aset($conn, $barangInduk['kode_barang']);
        $barcode = buat_barcode_unit($kodeAset);

        $nomorSeri = $nomorSeri !== '' ? $nomorSeri : null;
        $lokasi = $lokasi !== '' ? $lokasi : null;
        $tahunDatabase = $tahun !== '' ? (int) $tahun : null;
        $keterangan = $keterangan !== '' ? $keterangan : null;
        $foto = $fotoUpload['nama'];

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO unit_barang
            (id_barang, kode_aset, barcode, nomor_seri, lokasi,
             tahun_perolehan, kondisi, status, foto, keterangan)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'tersedia', ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'issssisss',
            $idBarang,
            $kodeAset,
            $barcode,
            $nomorSeri,
            $lokasi,
            $tahunDatabase,
            $kondisi,
            $foto,
            $keterangan
        );

        if (!mysqli_stmt_execute($stmt)) {
            $pesanError = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);

            if ($foto) {
                hapus_gambar_barang($foto, $folderFotoUnit);
            }

            throw new Exception('Gagal menyimpan unit: ' . $pesanError);
        }

        mysqli_stmt_close($stmt);

        header('Location: barang.php?unit=' . $idBarang . '&pesan=unit_tambah');
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

/* =====================================================
   EDIT UNIT
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_unit'])) {
    $idUnit = (int) ($_POST['id_unit'] ?? 0);
    $idBarang = (int) ($_POST['id_barang'] ?? 0);
    $barcode = strtoupper(trim($_POST['barcode'] ?? ''));
    $nomorSeri = trim($_POST['nomor_seri'] ?? '');
    $lokasi = trim($_POST['lokasi'] ?? '');
    $tahun = trim($_POST['tahun_perolehan'] ?? '');
    $kondisi = $_POST['kondisi'] ?? 'baik';
    $status = $_POST['status'] ?? 'tersedia';
    $keterangan = trim($_POST['keterangan_unit'] ?? '');

    try {
        if ($barcode === '' || !preg_match('/^[A-Z0-9]{1,40}$/', $barcode)) {
            throw new Exception('Barcode harus berisi 1–40 karakter huruf atau angka.');
        }

        if (!in_array($kondisi, $kondisiValid, true)) {
            throw new Exception('Kondisi unit tidak valid.');
        }

        if (!in_array($status, $statusValid, true)) {
            throw new Exception('Status unit tidak valid.');
        }

        if ($tahun !== '' && (!ctype_digit($tahun) || (int) $tahun < 1901 || (int) $tahun > 2155)) {
            throw new Exception('Tahun perolehan tidak valid.');
        }

        $stmtLama = mysqli_prepare(
            $conn,
            "SELECT * FROM unit_barang WHERE id_unit = ?"
        );

        mysqli_stmt_bind_param($stmtLama, 'i', $idUnit);
        mysqli_stmt_execute($stmtLama);
        $unitLama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLama));
        mysqli_stmt_close($stmtLama);

        if (!$unitLama) {
            throw new Exception('Unit tidak ditemukan.');
        }

        if ((int) $unitLama['id_barang'] !== $idBarang) {
            throw new Exception('Data barang unit tidak sesuai.');
        }

        if ($unitLama['status'] === 'dipinjam' && $status !== 'dipinjam') {
            throw new Exception('Status unit yang sedang dipinjam harus diubah melalui proses pengembalian.');
        }

        if ($unitLama['status'] !== 'dipinjam' && $status === 'dipinjam') {
            throw new Exception('Status dipinjam harus melalui proses peminjaman.');
        }

        $upload = upload_foto_unit($_FILES['foto_unit'] ?? null, $folderFotoUnit);

        if ($upload['error']) {
            throw new Exception($upload['error']);
        }

        $foto = $upload['nama'] ?: $unitLama['foto'];
        $nomorSeri = $nomorSeri !== '' ? $nomorSeri : null;
        $lokasi = $lokasi !== '' ? $lokasi : null;
        $tahunDatabase = $tahun !== '' ? (int) $tahun : null;
        $keterangan = $keterangan !== '' ? $keterangan : null;

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE unit_barang SET
                barcode = ?,
                nomor_seri = ?,
                lokasi = ?,
                tahun_perolehan = ?,
                kondisi = ?,
                status = ?,
                foto = ?,
                keterangan = ?
             WHERE id_unit = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'sssissssi',
            $barcode,
            $nomorSeri,
            $lokasi,
            $tahunDatabase,
            $kondisi,
            $status,
            $foto,
            $keterangan,
            $idUnit
        );

        if (!mysqli_stmt_execute($stmt)) {
            $kodeError = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);

            if ($upload['nama']) {
                hapus_gambar_barang($upload['nama'], $folderFotoUnit);
            }

            if ($kodeError === 1062) {
                throw new Exception('Barcode sudah digunakan oleh unit lain.');
            }

            throw new Exception('Gagal memperbarui unit.');
        }

        mysqli_stmt_close($stmt);

        if ($upload['nama'] && $unitLama['foto']) {
            hapus_gambar_barang($unitLama['foto'], $folderFotoUnit);
        }

        header('Location: barang.php?unit=' . $idBarang . '&pesan=unit_edit');
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

/* =====================================================
   NONAKTIFKAN UNIT
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_unit'])) {
    $idUnit = (int) ($_POST['id_unit'] ?? 0);
    $idBarang = (int) ($_POST['id_barang'] ?? 0);

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE unit_barang SET status = 'dihapus'
         WHERE id_unit = ? AND id_barang = ? AND status <> 'dipinjam'
         AND status <> 'dihapus'"
    );

    mysqli_stmt_bind_param($stmt, 'ii', $idUnit, $idBarang);
    mysqli_stmt_execute($stmt);

    $berhasil = mysqli_stmt_affected_rows($stmt) > 0;
    mysqli_stmt_close($stmt);

    if ($berhasil) {
        header('Location: barang.php?unit=' . $idBarang . '&pesan=unit_hapus');
        exit;
    }

    $error = 'Unit tidak dapat dinonaktifkan karena sedang dipinjam atau tidak ditemukan.';
}

/* =====================================================
   NOTIFIKASI
===================================================== */

$pesan = [
    'tambah' => 'Barang berhasil ditambahkan beserta unit inventaris otomatis.',
    'edit' => 'Data barang berhasil diperbarui.',
    'hapus' => 'Barang berhasil dihapus.',
    'unit_tambah' => 'Unit inventaris berhasil ditambahkan beserta barcode.',
    'unit_edit' => 'Data unit dan barcode berhasil diperbarui.',
    'unit_hapus' => 'Unit berhasil dinonaktifkan.'
];

if (isset($_GET['pesan'])) {
    $success = $pesan[$_GET['pesan']] ?? '';
}

/* =====================================================
   DATA EDIT BARANG DAN UNIT
===================================================== */

if (isset($_GET['edit'])) {
    $editBarang = ambil_barang($conn, (int) $_GET['edit']);
}

if (isset($_GET['edit_unit'])) {
    $idEditUnit = (int) $_GET['edit_unit'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM unit_barang WHERE id_unit = ?");
    mysqli_stmt_bind_param($stmt, 'i', $idEditUnit);
    mysqli_stmt_execute($stmt);
    $editUnit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

/* =====================================================
   KATEGORI
===================================================== */

$kategoriList = [];

$queryKategori = mysqli_query(
    $conn,
    "SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori"
);

while ($k = mysqli_fetch_assoc($queryKategori)) {
    $kategoriList[] = $k;
}

/* =====================================================
   DATA BARANG
===================================================== */

$barangList = [];

$queryBarang = mysqli_query(
    $conn,
    "SELECT b.*, k.nama_kategori,
        (SELECT COUNT(*) FROM unit_barang u
         WHERE u.id_barang = b.id_barang AND u.status <> 'dihapus') AS total_unit,
        (SELECT COUNT(*) FROM unit_barang u
         WHERE u.id_barang = b.id_barang AND u.status = 'tersedia') AS unit_tersedia,
        (SELECT COUNT(*) FROM unit_barang u
         WHERE u.id_barang = b.id_barang AND u.status = 'dipinjam') AS unit_dipinjam
     FROM barang b
     LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
     ORDER BY b.id_barang DESC"
);

while ($row = mysqli_fetch_assoc($queryBarang)) {
    $barangList[] = $row;
}

/* =====================================================
   DETAIL UNIT BARANG
===================================================== */

$idBarangTerpilih = (int) ($_GET['unit'] ?? 0);

$barangTerpilih = $idBarangTerpilih > 0
    ? ambil_barang($conn, $idBarangTerpilih)
    : null;

$unitList = [];

if ($barangTerpilih) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM unit_barang
         WHERE id_barang = ?
         ORDER BY id_unit DESC"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idBarangTerpilih);
    mysqli_stmt_execute($stmt);
    $resultUnit = mysqli_stmt_get_result($stmt);

    while ($u = mysqli_fetch_assoc($resultUnit)) {
        $unitList[] = $u;
    }

    mysqli_stmt_close($stmt);
}

$totalBarang = count($barangList);
$totalStok = 0;

foreach ($barangList as $b) {
    $totalStok += (int) $b['total_unit'] > 0
        ? (int) $b['total_unit']
        : (int) $b['stok'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Data Barang - <?= e(APP_NAME) ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root {
    --primary:#2563eb;
    --background:#f5f7fb;
    --border:#e8edf4;
    --muted:#64748b;
    --dark:#172b4d;
}

body {
    background:var(--background);
    font-family:Inter,"Segoe UI",Arial,sans-serif;
    color:#1e293b;
}

.main-content {
    margin-left:250px;
    padding:28px 32px;
    min-height:100vh;
}

.page-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:16px;
    margin-bottom:25px;
}

.page-title {
    font-size:25px;
    font-weight:750;
    color:var(--dark);
    margin-bottom:5px;
}

.page-subtitle {
    color:var(--muted);
    font-size:14px;
    margin:0;
}

.summary-card,.content-card {
    background:#fff;
    border:1px solid var(--border);
    border-radius:13px;
}

.summary-card {
    padding:18px;
    display:flex;
    align-items:center;
    gap:14px;
    height:100%;
}

.summary-icon {
    width:45px;
    height:45px;
    border-radius:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
}

.icon-blue {background:#eff6ff;color:#2563eb}
.icon-green {background:#ecfdf5;color:#059669}
.icon-orange {background:#fff7ed;color:#ea580c}

.summary-label {color:var(--muted);font-size:12px}
.summary-value {font-size:23px;font-weight:750;color:var(--dark)}

.content-card {
    overflow:hidden;
    box-shadow:0 3px 12px #0f172a08;
}

.card-heading {
    padding:19px 22px;
    border-bottom:1px solid var(--border);
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:10px;
}

.card-heading h5 {
    font-size:15px;
    font-weight:700;
    margin:0;
    color:var(--dark);
}

.card-heading p {
    font-size:12px;
    color:var(--muted);
    margin:4px 0 0;
}

.table {margin:0;font-size:13px}

.table thead th {
    background:#f8fafc;
    color:#64748b;
    font-size:11px;
    text-transform:uppercase;
    padding:14px 15px;
    white-space:nowrap;
}

.table tbody td {
    padding:13px 15px;
    vertical-align:middle;
}

.barang-image,.unit-image {
    width:45px;
    height:45px;
    object-fit:cover;
    border-radius:9px;
    border:1px solid var(--border);
}

.image-placeholder {
    width:45px;
    height:45px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:9px;
    background:#eff6ff;
    color:#94a3b8;
}

.barang-name {font-weight:650;color:#243b60}

.kode-badge {
    background:#f1f5f9;
    color:#475569;
    border-radius:6px;
    padding:5px 8px;
    font-size:11px;
    font-weight:700;
}

.barcode-badge {
    display:inline-block;
    background:#eff6ff;
    color:#1d4ed8;
    border:1px solid #dbeafe;
    border-radius:6px;
    padding:6px 9px;
    font-family:monospace;
    font-size:12px;
    font-weight:700;
    letter-spacing:.5px;
    white-space:nowrap;
}

.small-muted {
    font-size:11px;
    color:#64748b;
    margin-top:5px;
}

.status-badge {
    display:inline-block;
    padding:5px 8px;
    border-radius:7px;
    font-size:11px;
    font-weight:700;
    white-space:nowrap;
}

.status-tersedia {background:#ecfdf5;color:#059669}
.status-dipinjam {background:#fff7ed;color:#c2410c}
.status-rusak {background:#fef2f2;color:#dc2626}
.status-hilang {background:#f1f5f9;color:#475569}
.status-dihapus {background:#e2e8f0;color:#64748b}

.action-btn {
    width:32px;
    height:32px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:8px;
    border:1px solid transparent;
}

.edit-btn {background:#fff7ed;color:#ea580c;border-color:#ffedd5}
.delete-btn {background:#fef2f2;color:#dc2626;border-color:#fee2e2}
.detail-btn {background:#eff6ff;color:#2563eb;border-color:#dbeafe}

.btn-primary {
    background:var(--primary);
    border-color:var(--primary);
}

.form-label {
    font-size:13px;
    font-weight:650;
}

.form-control,.form-select {
    font-size:13px;
    padding:10px 12px;
    border-radius:8px;
}

.modal-content {
    border:0;
    border-radius:14px;
    overflow:hidden;
}

.empty-state {
    text-align:center;
    padding:45px 20px!important;
}

@media(max-width:768px) {
    .main-content {
        margin-left:0;
        padding:20px 15px;
    }

    .page-title {font-size:22px}
}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h4 class="page-title">Data Barang</h4>
            <p class="page-subtitle">Kelola barang, unit inventaris, barcode, dan stok dalam satu halaman.</p>
        </div>

        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambah">
            <i class="bi bi-plus-lg me-1"></i> Tambah Barang
        </button>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="summary-card">
                <div class="summary-icon icon-blue"><i class="bi bi-box-seam"></i></div>
                <div>
                    <div class="summary-label">Jenis Barang</div>
                    <div class="summary-value"><?= number_format($totalBarang) ?></div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="summary-card">
                <div class="summary-icon icon-green"><i class="bi bi-boxes"></i></div>
                <div>
                    <div class="summary-label">Total Unit Inventaris</div>
                    <div class="summary-value"><?= number_format($totalStok) ?></div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="summary-card">
                <div class="summary-icon icon-orange"><i class="bi bi-upc-scan"></i></div>
                <div>
                    <div class="summary-label">Sistem Identifikasi</div>
                    <div class="summary-value" style="font-size:17px">Barcode & QR</div>
                </div>
            </div>
        </div>
    </div>

    <!-- DAFTAR BARANG -->
    <div class="content-card mb-4">
        <div class="card-heading">
            <div>
                <h5>Daftar Inventaris Barang</h5>
                <p>Setiap jenis barang dapat memiliki beberapa unit inventaris.</p>
            </div>
            <span class="badge text-bg-light border"><?= $totalBarang ?> Barang</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Gambar</th>
                        <th>Kode / Barcode Pabrik</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Total Unit</th>
                        <th>Tersedia</th>
                        <th>Kondisi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($barangList): ?>
                    <?php $no = 1; foreach ($barangList as $row): ?>
                    <tr>
                        <td><?= $no++ ?></td>

                        <td>
                            <?php if ($row['gambar']): ?>
                                <img class="barang-image"
                                     src="<?= e($urlGambar . rawurlencode($row['gambar'])) ?>"
                                     alt="Gambar barang">
                            <?php else: ?>
                                <span class="image-placeholder"><i class="bi bi-image"></i></span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="kode-badge"><?= e($row['kode_barang']) ?></span>
                            <div class="small-muted">
                                <i class="bi bi-upc-scan"></i>
                                <?= e($row['barcode_pabrik'] ?: ($row['barcode'] ?: '-')) ?>
                            </div>
                        </td>

                        <td>
                            <span class="barang-name"><?= e($row['nama_barang']) ?></span>
                        </td>

                        <td><?= e($row['nama_kategori'] ?? '-') ?></td>

                        <td>
                            <strong>
                                <?= (int) $row['total_unit'] > 0
                                    ? (int) $row['total_unit']
                                    : (int) $row['stok'] ?>
                            </strong>
                        </td>

                        <td>
                            <span class="text-success fw-bold"><?= (int) $row['unit_tersedia'] ?></span>
                        </td>

                        <td><?= e(ucwords($row['kondisi'])) ?></td>

                        <td>
                            <div class="d-flex gap-1">

    <!-- KELOLA UNIT -->
    <a class="action-btn detail-btn"
       href="barang.php?unit=<?= (int) $row['id_barang'] ?>"
       title="Kelola unit">
        <i class="bi bi-boxes"></i>
    </a>

    <!-- KUMPULAN BARCODE UNIT -->
    <a class="action-btn"
       style="background:#f0fdf4;color:#16a34a;border:1px solid #dcfce7"
       href="barcode_unit.php?id=<?= (int) $row['id_barang'] ?>"
       title="Lihat kumpulan barcode unit">
        <i class="bi bi-upc-scan"></i>
    </a>

    <!-- EDIT BARANG -->
    <a class="action-btn edit-btn"
       href="barang.php?edit=<?= (int) $row['id_barang'] ?>"
       title="Edit barang">
        <i class="bi bi-pencil"></i>
    </a>

    <!-- HAPUS BARANG -->
<form method="POST"
      onsubmit="return confirm('Yakin ingin menghapus barang <?= e($row['nama_barang']) ?> secara permanen? Data yang memiliki unit inventaris atau riwayat peminjaman tidak dapat dihapus.');">

    <input type="hidden"
           name="id_barang"
           value="<?= (int) $row['id_barang'] ?>">

    <button type="submit"
            name="hapus_barang"
            class="action-btn delete-btn"
            title="Hapus barang">

        <i class="bi bi-trash"></i>

    </button>
</form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty-state">Belum ada data barang.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- DETAIL UNIT -->
    <?php if ($barangTerpilih): ?>
    <div class="content-card mb-4" id="detail-unit">

        <div class="card-heading">
            <div>
                <h5>Unit Inventaris: <?= e($barangTerpilih['nama_barang']) ?></h5>
                <p>Kode barang: <?= e($barangTerpilih['kode_barang']) ?> · Kelola setiap unit fisik barang.</p>
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#modalTambahUnit">
                    <i class="bi bi-plus-lg"></i> Tambah Unit
                </button>

                <a href="barang.php" class="btn btn-light border btn-sm">Tutup</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Kode Aset</th>
                        <th>Barcode Unit</th>
                        <th>Nomor Seri</th>
                        <th>Lokasi</th>
                        <th>Tahun</th>
                        <th>Kondisi</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($unitList): ?>
                    <?php $noUnit = 1; foreach ($unitList as $u): ?>
                    <tr>
                        <td><?= $noUnit++ ?></td>

                        <td>
                            <strong class="text-primary"><?= e($u['kode_aset']) ?></strong>
                        </td>

                        <td>
                            <span class="barcode-badge"><?= e($u['barcode'] ?: '-') ?></span>
                            <div class="small-muted">
                                <i class="bi bi-upc-scan"></i> Barcode unit
                            </div>
                        </td>

                        <td><?= e($u['nomor_seri'] ?: '-') ?></td>
                        <td><?= e($u['lokasi'] ?: '-') ?></td>
                        <td><?= e($u['tahun_perolehan'] ?: '-') ?></td>
                        <td><?= e(ucwords($u['kondisi'])) ?></td>

                        <td>
                            <span class="status-badge status-<?= e($u['status']) ?>">
                                <?= e(ucfirst($u['status'])) ?>
                            </span>
                        </td>

                        <td>
                            <div class="d-flex gap-1">
                                <a class="action-btn detail-btn"
                                   href="cetak_qr.php?id=<?= (int) $u['id_unit'] ?>"
                                   target="_blank"
                                   title="Cetak QR">
                                    <i class="bi bi-qr-code"></i>
                                </a>

                                <a class="action-btn edit-btn"
                                   href="barang.php?unit=<?= (int) $idBarangTerpilih ?>&edit_unit=<?= (int) $u['id_unit'] ?>"
                                   title="Edit unit">
                                    <i class="bi bi-pencil"></i>
                                </a>

                                <?php if ($u['status'] !== 'dihapus'): ?>
                                <form method="POST" onsubmit="return confirm('Nonaktifkan unit ini?')">
                                    <input type="hidden" name="id_unit" value="<?= (int) $u['id_unit'] ?>">
                                    <input type="hidden" name="id_barang" value="<?= (int) $idBarangTerpilih ?>">

                                    <button class="action-btn delete-btn"
                                            name="hapus_unit"
                                            title="Nonaktifkan unit">
                                        <i class="bi bi-archive"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty-state">
                            Belum ada unit inventaris. Klik Tambah Unit untuk mendaftarkan unit pertama.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</main>

<!-- MODAL TAMBAH BARANG -->
<div class="modal fade" id="modalTambah" tabindex="-1">
<div class="modal-dialog modal-lg modal-dialog-centered">
<div class="modal-content">

<form method="POST" enctype="multipart/form-data">

    <div class="modal-header">
        <h5 class="modal-title">Tambah Barang</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>

    <div class="modal-body">
        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Kategori *</label>
                <select name="id_kategori" class="form-select" required>
                    <option value="">Pilih kategori</option>
                    <?php foreach ($kategoriList as $k): ?>
                    <option value="<?= (int) $k['id_kategori'] ?>">
                        <?= e($k['nama_kategori']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Kode Barang *</label>
                <input name="kode_barang" class="form-control" maxlength="20"
                       placeholder="Contoh: PC" required>
                <small class="text-secondary">Kode ini menjadi awalan kode aset, misalnya PC-0001.</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Barcode Pabrik</label>
                <input name="barcode_pabrik" class="form-control" maxlength="40"
                       placeholder="Scan barcode pabrik">
                <small class="text-secondary">Contoh: 8996001600269</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Nama Barang *</label>
                <input name="nama_barang" class="form-control" maxlength="100" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Stok Awal</label>
                <input type="number" name="stok" class="form-control" min="1" value="1" required>
                <small class="text-secondary">Jumlah stok awal akan dibuat otomatis menjadi unit inventaris lengkap dengan kode aset dan barcode masing-masing.</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Kondisi Umum</label>
                <select name="kondisi" class="form-select">
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak Ringan</option>
                    <option value="rusak berat">Rusak Berat</option>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label">Gambar Barang</label>
                <input type="file" name="gambar" class="form-control"
                       accept="image/jpeg,image/png,image/webp">
            </div>

            <div class="col-12">
                <label class="form-label">Keterangan</label>
                <textarea name="keterangan" class="form-control" rows="3" maxlength="255"></textarea>
            </div>

        </div>
    </div>

    <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
        <button type="submit" name="tambah_barang" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> Simpan Barang
        </button>
    </div>

</form>
</div>
</div>
</div>

<!-- MODAL EDIT BARANG -->
<?php if ($editBarang): ?>
<div class="modal fade" id="modalEdit" tabindex="-1">
<div class="modal-dialog modal-lg modal-dialog-centered">
<div class="modal-content">

<form method="POST" enctype="multipart/form-data">

    <input type="hidden" name="id_barang" value="<?= (int) $editBarang['id_barang'] ?>">

    <div class="modal-header">
        <h5 class="modal-title">Edit Barang</h5>
        <a href="barang.php" class="btn-close"></a>
    </div>

    <div class="modal-body">
        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Kategori</label>
                <select name="id_kategori" class="form-select" required>
                    <?php foreach ($kategoriList as $k): ?>
                    <option value="<?= (int) $k['id_kategori'] ?>"
                        <?= (int) $editBarang['id_kategori'] === (int) $k['id_kategori'] ? 'selected' : '' ?>>
                        <?= e($k['nama_kategori']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Kode Barang</label>
                <input name="kode_barang" class="form-control" maxlength="20"
                       value="<?= e($editBarang['kode_barang']) ?>" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Barcode Pabrik</label>
                <input name="barcode_pabrik" class="form-control" maxlength="40"
                       value="<?= e($editBarang['barcode_pabrik'] ?: $editBarang['barcode']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Nama Barang</label>
                <input name="nama_barang" class="form-control" maxlength="100"
                       value="<?= e($editBarang['nama_barang']) ?>" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Stok</label>
                <input type="number" name="stok" class="form-control" min="0"
                       value="<?= (int) $editBarang['stok'] ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Kondisi Umum</label>
                <select name="kondisi" class="form-select">
                    <?php foreach ($kondisiValid as $k): ?>
                    <option value="<?= e($k) ?>"
                        <?= $editBarang['kondisi'] === $k ? 'selected' : '' ?>>
                        <?= e(ucwords($k)) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label">Gambar Baru</label>
                <input type="file" name="gambar" class="form-control"
                       accept="image/jpeg,image/png,image/webp">

                <?php if ($editBarang['gambar']): ?>
                    <img src="<?= e($urlGambar . rawurlencode($editBarang['gambar'])) ?>"
                         style="width:100px;margin-top:10px;border-radius:8px"
                         alt="Gambar barang">
                <?php endif; ?>
            </div>

            <div class="col-12">
                <label class="form-label">Keterangan</label>
                <textarea name="keterangan" class="form-control" rows="3"><?= e($editBarang['keterangan']) ?></textarea>
            </div>

        </div>
    </div>

    <div class="modal-footer">
        <a href="barang.php" class="btn btn-light border">Batal</a>
        <button name="edit_barang" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> Simpan Perubahan
        </button>
    </div>

</form>
</div>
</div>
</div>
<?php endif; ?>

<!-- MODAL TAMBAH UNIT -->
<?php if ($barangTerpilih): ?>
<div class="modal fade" id="modalTambahUnit" tabindex="-1">
<div class="modal-dialog modal-lg modal-dialog-centered">
<div class="modal-content">

<form method="POST" enctype="multipart/form-data">

    <input type="hidden" name="id_barang" value="<?= (int) $barangTerpilih['id_barang'] ?>">

    <div class="modal-header">
        <h5 class="modal-title">Tambah Unit - <?= e($barangTerpilih['nama_barang']) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>

    <div class="modal-body">

        <div class="alert alert-info small">
            Kode aset dan barcode dibuat otomatis.
            Contoh kode aset:
            <strong><?= e($barangTerpilih['kode_barang']) ?>-0001</strong>.
            <br>
            Barcode akan dibuat dari kode aset, misalnya:
            <strong><?= e(buat_barcode_unit($barangTerpilih['kode_barang'] . '-0001')) ?></strong>.
        </div>

        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Nomor Seri</label>
                <input name="nomor_seri" class="form-control"
                       placeholder="Contoh: SN-4F29K1">
            </div>

            <div class="col-md-6">
                <label class="form-label">Lokasi</label>
                <input name="lokasi" class="form-control"
                       placeholder="Contoh: Lab RPL 1">
            </div>

            <div class="col-md-6">
                <label class="form-label">Tahun Perolehan</label>
                <input type="number" name="tahun_perolehan"
                       class="form-control" min="1901" max="2155">
            </div>

            <div class="col-md-6">
                <label class="form-label">Kondisi</label>
                <select name="kondisi" class="form-select">
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak Ringan</option>
                    <option value="rusak berat">Rusak Berat</option>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label">Foto Unit</label>
                <input type="file" name="foto_unit" class="form-control"
                       accept="image/jpeg,image/png,image/webp">
            </div>

            <div class="col-12">
                <label class="form-label">Keterangan</label>
                <textarea name="keterangan_unit" class="form-control" rows="3"></textarea>
            </div>

        </div>
    </div>

    <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
        <button name="tambah_unit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> Simpan Unit
        </button>
    </div>

</form>
</div>
</div>
</div>
<?php endif; ?>

<!-- MODAL EDIT UNIT -->
<?php if ($editUnit): ?>
<div class="modal fade" id="modalEditUnit" tabindex="-1">
<div class="modal-dialog modal-lg modal-dialog-centered">
<div class="modal-content">

<form method="POST" enctype="multipart/form-data">

    <input type="hidden" name="id_unit" value="<?= (int) $editUnit['id_unit'] ?>">
    <input type="hidden" name="id_barang" value="<?= (int) $editUnit['id_barang'] ?>">

    <div class="modal-header">
        <h5 class="modal-title">Edit Unit <?= e($editUnit['kode_aset']) ?></h5>
        <a href="barang.php?unit=<?= (int) $editUnit['id_barang'] ?>" class="btn-close"></a>
    </div>

    <div class="modal-body">

        <div class="alert alert-primary small">
            Kode aset:
            <strong><?= e($editUnit['kode_aset']) ?></strong>.
            Kode aset tidak dapat diubah.
        </div>

        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Barcode Unit *</label>
                <input type="text"
                       name="barcode"
                       class="form-control"
                       maxlength="40"
                       value="<?= e($editUnit['barcode'] ?? '') ?>"
                       required>
                <small class="text-secondary">
                    Barcode dapat diisi dengan scanner USB atau diubah manual.
                </small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Nomor Seri</label>
                <input name="nomor_seri" class="form-control"
                       value="<?= e($editUnit['nomor_seri']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Lokasi</label>
                <input name="lokasi" class="form-control"
                       value="<?= e($editUnit['lokasi']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Tahun Perolehan</label>
                <input type="number" name="tahun_perolehan"
                       class="form-control" min="1901" max="2155"
                       value="<?= e($editUnit['tahun_perolehan']) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Kondisi</label>
                <select name="kondisi" class="form-select">
                    <?php foreach ($kondisiValid as $k): ?>
                    <option value="<?= e($k) ?>"
                        <?= $editUnit['kondisi'] === $k ? 'selected' : '' ?>>
                        <?= e(ucwords($k)) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <?php foreach ($statusValid as $s): ?>
                    <option value="<?= e($s) ?>"
                        <?= $editUnit['status'] === $s ? 'selected' : '' ?>>
                        <?= e(ucfirst($s)) ?>
                    </option>
                    <?php endforeach; ?>

                    <?php if ($editUnit['status'] === 'dipinjam'): ?>
                    <option value="dipinjam" selected>Dipinjam</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Foto Unit</label>
                <input type="file" name="foto_unit" class="form-control"
                       accept="image/jpeg,image/png,image/webp">

                <?php if ($editUnit['foto']): ?>
                    <img src="<?= e($urlFotoUnit . rawurlencode($editUnit['foto'])) ?>"
                         style="width:100px;margin-top:10px;border-radius:8px"
                         alt="Foto unit">
                <?php endif; ?>
            </div>

            <div class="col-12">
                <label class="form-label">Keterangan</label>
                <textarea name="keterangan_unit" class="form-control" rows="3"><?= e($editUnit['keterangan']) ?></textarea>
            </div>

        </div>
    </div>

    <div class="modal-footer">
        <a href="barang.php?unit=<?= (int) $editUnit['id_barang'] ?>"
           class="btn btn-light border">Batal</a>

        <button name="edit_unit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> Simpan Perubahan
        </button>
    </div>

</form>
</div>
</div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
<?php if ($editBarang): ?>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('modalEdit')).show();
});
<?php endif; ?>

<?php if ($editUnit): ?>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('modalEditUnit')).show();
});
<?php endif; ?>
</script>

</body>
</html>
