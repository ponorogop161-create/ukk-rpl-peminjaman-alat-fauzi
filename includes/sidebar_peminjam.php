
<?php
$halamanAktif = basename($_SERVER['PHP_SELF']);

$menuPeminjam = [
    ['dashboard.php', 'Dashboard', 'bi-speedometer2'],
    ['barang.php', 'Data Barang', 'bi-box-seam'],
    ['peminjaman.php', 'Ajukan Peminjaman', 'bi-clipboard-plus'],
    ['riwayat.php', 'Riwayat Peminjaman', 'bi-clock-history'],
    ['profil.php', 'Profil Saya', 'bi-person-circle']
];

$namaPengguna = $_SESSION['nama_lengkap'] ?? 'Peminjam';
?>

<style>
    .sidebar-peminjam {
        position: fixed;
        top: 0;
        left: 0;
        width: 250px;
        height: 100vh;
        background: #172b4d;
        color: #fff;
        padding: 24px 16px;
        z-index: 1000;
        display: flex;
        flex-direction: column;
    }

    .sidebar-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 5px 10px 28px;
        border-bottom: 1px solid rgba(255,255,255,.1);
    }

    .sidebar-brand-icon {
        width: 42px;
        height: 42px;
        background: #2870e8;
        border-radius: 12px;
        display: flex;
        justify-content: center;
        align-items: center;
        font-size: 21px;
    }

    .sidebar-brand h5 {
        font-size: 16px;
        font-weight: 800;
        margin: 0;
    }

    .sidebar-brand small {
        color: #aebbd0;
        font-size: 10px;
    }

    .sidebar-caption {
        color: #899bb6;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 1px;
        margin: 25px 10px 12px;
    }

    .sidebar-menu {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .sidebar-menu a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 13px;
        border-radius: 9px;
        color: #b9c6d9;
        text-decoration: none;
        font-size: 12px;
        font-weight: 600;
        transition: .2s;
    }

    .sidebar-menu a:hover,
    .sidebar-menu a.active {
        background: #2870e8;
        color: #fff;
    }

    .sidebar-menu a i {
        font-size: 17px;
    }

    .sidebar-bottom {
        margin-top: auto;
        border-top: 1px solid rgba(255,255,255,.1);
        padding-top: 18px;
    }

    .sidebar-user {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px;
        margin-bottom: 10px;
    }

    .sidebar-avatar {
        width: 37px;
        height: 37px;
        background: #334d72;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
    }

    .sidebar-user strong {
        display: block;
        font-size: 11px;
        color: #fff;
    }

    .sidebar-user small {
        font-size: 10px;
        color: #aebbd0;
    }

    .sidebar-logout {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 13px;
        border-radius: 9px;
        color: #ffaaaa;
        text-decoration: none;
        font-size: 12px;
        font-weight: 600;
    }

    .sidebar-logout:hover {
        background: rgba(255,80,80,.12);
        color: #fff;
    }

    @media(max-width:768px) {
        .sidebar-peminjam {
            position: relative;
            width: 100%;
            height: auto;
        }

        .sidebar-bottom {
            margin-top: 20px;
        }
    }
</style>

<aside class="sidebar-peminjam">

    <div class="sidebar-brand">
        <div class="sidebar-brand-icon">
            <i class="bi bi-box-seam"></i>
        </div>

        <div>
            <h5>SIPINJAM</h5>
            <small>Sistem Peminjaman Barang</small>
        </div>
    </div>

    <div class="sidebar-caption">MENU PEMINJAM</div>

    <nav class="sidebar-menu">
        <?php foreach ($menuPeminjam as $menu): ?>
            <a
                href="<?= BASE_URL ?>peminjam/<?= $menu[0] ?>"
                class="<?= $halamanAktif === $menu[0] ? 'active' : '' ?>"
            >
                <i class="bi <?= $menu[2] ?>"></i>
                <span><?= htmlspecialchars($menu[1]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">

        <div class="sidebar-user">
            <div class="sidebar-avatar">
                <i class="bi bi-person"></i>
            </div>

            <div>
                <strong><?= htmlspecialchars($namaPengguna) ?></strong>
                <small>Peminjam</small>
            </div>
        </div>

        <a href="<?= BASE_URL ?>logout.php" class="sidebar-logout">
            <i class="bi bi-box-arrow-right"></i>
            Keluar
        </a>

    </div>

</aside>
