
<?php
$halamanAktif = basename($_SERVER['PHP_SELF']);

$menuAdmin = [
    ['dashboard.php', 'Dashboard', 'bi-speedometer2'],
    ['barang.php', 'Data Barang', 'bi-box'],
    ['kategori.php', 'Kategori', 'bi-tags'],
    ['pengguna.php', 'Data Pengguna', 'bi-people'],
    ['peminjaman.php', 'Data Peminjaman', 'bi-clipboard-check'],
    ['pengembalian.php', 'Pengembalian', 'bi-arrow-return-left'],
    ['laporan.php', 'Laporan', 'bi-file-earmark-bar-graph'],
    ['aktivitas.php', 'Log Aktivitas', 'bi-clock-history'],
    ['backup_restore.php', 'Backup & Restore', 'bi-database-gear']
];
?>

<style>

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #172b4d;
    color: white;
    padding: 25px 15px;
    z-index: 1000;
    overflow-y: auto;
}

.sidebar h4 {
    font-size: 24px;
    font-weight: bold;
    margin-bottom: 35px;
    color: white;
}

.sidebar .menu-title {
    color: #7185a3;
    font-size: 14px;
    margin-bottom: 5px;
}

.sidebar a {
    display: block;
    color: #d5deed;
    text-decoration: none;
    font-size: 16px;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 7px;
}

.sidebar a i {
    font-size: 17px;
    margin-right: 5px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #0d6efd;
    color: white;
}

.sidebar .logout {
    color: #ff263b;
}

.sidebar .logout:hover {
    background: rgba(255, 38, 59, .12);
}

.sidebar hr {
    border-color: #344968;
    margin-top: 22px;
    margin-bottom: 22px;
}

@media (max-width: 768px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }
}

</style>

<aside class="sidebar">
    <h4>
        <i class="bi bi-box-seam me-2"></i>SIPINJAM
    </h4>

    <div class="menu-title">MENU ADMIN</div>

    <?php foreach ($menuAdmin as $menu): ?>
        <a href="<?= BASE_URL ?>admin/<?= e($menu[0]) ?>"
           class="<?= $halamanAktif === $menu[0] ? 'active' : '' ?>">
            <i class="bi <?= e($menu[2]) ?>"></i>
            <span><?= e($menu[1]) ?></span>
        </a>
    <?php endforeach; ?>

    <hr>

    <a href="<?= BASE_URL ?>logout.php" class="logout">
        <i class="bi bi-box-arrow-right"></i>
        <span>Logout</span>
    </a>
</aside>
