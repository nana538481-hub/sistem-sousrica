<?php
$sidebarRole = $sidebarRole ?? basename(dirname($_SERVER["SCRIPT_FILENAME"] ?? ""));
if (!in_array($sidebarRole, ["admin", "kasir", "dapur", "owner"], true)) {
    $sidebarRole = (string)($_SESSION["role"] ?? "admin");
}

$halamanSaatIni = $sidebarActive ?? basename($_SERVER["PHP_SELF"] ?? "");

$sidebarMapAktif = [
    "admin" => [
        "tambah_menu.php" => "menu.php",
        "tambah_kategori.php" => "menu.php",
        "edit_menu.php" => "menu.php",
        "detail_transaksi.php" => "transaksi.php",
        "tambah_transaksi.php" => "transaksi.php",
        "stok_harian.php" => "manajemen_stok.php",
        "stok_mingguan.php" => "manajemen_stok.php",
        "rekap_stok.php" => "manajemen_stok.php",
    ],
    "kasir" => [
        "meja_aktif.php" => "transaksi.php",
        "detail_meja.php" => "transaksi.php",
    ],
    "dapur" => [],
    "owner" => [
        "detail_transaksi.php" => "transaksi.php",
    ],
];

$halamanAktifSidebar = $sidebarMapAktif[$sidebarRole][$halamanSaatIni] ?? $halamanSaatIni;

$namaAdminTampil = !empty($namaAdmin)
    ? $namaAdmin
    : ($_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator");

$namaKasirTampil = !empty($nama_kasir)
    ? $nama_kasir
    : ($_SESSION["nama"] ?? $_SESSION["username"] ?? "Kasir");

$namaDapurTampil = !empty($nama_dapur)
    ? $nama_dapur
    : ($_SESSION["nama"] ?? $_SESSION["username"] ?? "Petugas Dapur");

$namaOwnerTampil = !empty($nama_owner)
    ? $nama_owner
    : ($_SESSION["nama"] ?? $_SESSION["username"] ?? "Owner");

$sidebarMenus = [
    "admin" => [
        "title" => "Menu Utama",
        "role_label" => "Administrator",
        "user_name" => $namaAdminTampil,
        "items" => [
            [
                "href" => "dashboard.php",
                "label" => "Dashboard",
                "svg" => '<path d="M3 10.5L12 3l9 7.5"></path><path d="M5 9.5V21h14V9.5"></path><path d="M9 21v-6h6v6"></path>',
            ],
            [
                "href" => "menu.php",
                "label" => "Menu Restoran",
                "svg" => '<path d="M4 3v7a3 3 0 0 0 6 0V3"></path><path d="M7 3v18"></path><path d="M16 3v18"></path><path d="M16 3c3 2 4 5 4 8h-4"></path>',
            ],
            [
                "href" => "transaksi.php",
                "label" => "Transaksi",
                "svg" => '<rect x="5" y="3" width="14" height="18" rx="2"></rect><path d="M8 7h8"></path><path d="M8 11h8"></path><path d="M8 15h5"></path>',
            ],
            [
                "href" => "manajemen_stok.php",
                "label" => "Manajemen Stok",
                "svg" => '<path d="M3 7l9-4 9 4-9 4-9-4z"></path><path d="M3 7v10l9 4 9-4V7"></path><path d="M12 11v10"></path>',
            ],
            [
                "href" => "kelola_event.php",
                "label" => "Kelola Event Promo",
                "svg" => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path>',
            ],
            [
                "href" => "rekap_keuangan.php",
                "label" => "Keuangan",
                "svg" => '<rect x="3" y="6" width="18" height="14" rx="2"></rect><path d="M3 10h18"></path><path d="M16 15h2"></path>',
            ],
            [
                "href" => "pengaturan_pembayaran.php",
                "label" => "Pengaturan Pembayaran",
                "svg" => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 10h18"></path><path d="M7 15h4"></path><circle cx="17" cy="15" r="1"></circle>',
            ],
            [
                "href" => "manajemen_user.php",
                "label" => "Manajemen Akun",
                "svg" => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
            ],
            [
                "href" => "ganti_password.php",
                "label" => "Ganti Password",
                "svg" => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>',
            ],
            [
                "href" => "pusat_laporan.php",
                "label" => "Pusat Laporan",
                "svg" => '<path d="M4 19V5"></path><path d="M4 19h17"></path><rect x="7" y="12" width="3" height="5"></rect><rect x="12" y="9" width="3" height="8"></rect><rect x="17" y="6" width="3" height="11"></rect>',
            ],
        ],
    ],
    "kasir" => [
        "title" => "Menu Kasir",
        "role_label" => "Kasir",
        "user_name" => $namaKasirTampil,
        "items" => [
            [
                "href" => "dashboard.php",
                "label" => "Dashboard",
                "svg" => '<path d="M3 10.5L12 3l9 7.5"></path><path d="M5 9.5V21h14V9.5"></path><path d="M9 21v-6h6v6"></path>',
            ],
            [
                "href" => "pesanan.php",
                "label" => "Pengelolaan Pesanan",
                "svg" => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path><rect x="9" y="3" width="6" height="4" rx="1"></rect><path d="M9 12h6"></path><path d="M9 16h4"></path>',
            ],
            [
                "href" => "transaksi.php",
                "label" => "Transaksi & Pembayaran",
                "svg" => '<rect x="2" y="5" width="20" height="14" rx="2"></rect><path d="M2 10h20"></path><path d="M6 15h4"></path>',
            ],
            [
                "href" => "riwayat.php",
                "label" => "Riwayat Transaksi",
                "svg" => '<circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 15"></polyline>',
            ],
        ],
    ],
    "dapur" => [
        "title" => "Menu Dapur",
        "role_label" => "Petugas Dapur",
        "user_name" => $namaDapurTampil,
        "items" => [
            [
                "href" => "dashboard.php",
                "label" => "Dashboard",
                "svg" => '<path d="M3 10.5L12 3l9 7.5"></path><path d="M5 9.5V21h14V9.5"></path><path d="M9 21v-6h6v6"></path>',
            ],
            [
                "href" => "pesanan.php",
                "label" => "Proses Pesanan",
                "svg" => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path><rect x="9" y="3" width="6" height="4" rx="1"></rect><path d="M9 12h6"></path><path d="M9 16h4"></path>',
            ],
        ],
    ],
    "owner" => [
        "title" => "Menu Owner",
        "role_label" => "Owner",
        "user_name" => $namaOwnerTampil,
        "items" => [
            [
                "href" => "dashboard.php",
                "label" => "Dashboard",
                "svg" => '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect>',
            ],
            [
                "href" => "transaksi.php",
                "label" => "Transaksi",
                "svg" => '<path d="M6 2h9l4 4v16H6z"></path><path d="M15 2v5h5"></path><path d="M9 13h6"></path><path d="M9 17h6"></path>',
            ],
            [
                "href" => "pendapatan_pengeluaran.php",
                "label" => "Pendapatan & Pengeluaran",
                "svg" => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 10h18"></path><path d="M8 15h3"></path>',
            ],
            [
                "href" => "persediaan.php",
                "label" => "Persediaan",
                "svg" => '<path d="M4 7l8-4 8 4-8 4-8-4z"></path><path d="M4 7v10l8 4 8-4V7"></path><path d="M12 11v10"></path>',
            ],
            [
                "href" => "laporan_keuangan.php",
                "label" => "Pusat Laporan",
                "svg" => '<path d="M4 19V5"></path><path d="M4 19h17"></path><rect x="7" y="12" width="3" height="4"></rect><rect x="12" y="9" width="3" height="7"></rect><rect x="17" y="6" width="3" height="10"></rect>',
            ],
            [
                "href" => "pusat_laporan.php",
                "label" => "Pusat Laporan",
                "svg" => '<path d="M3 3v18h18"></path><path d="M7 14l4-4 3 3 5-7"></path>',
            ],
        ],
    ],
];

$sidebarConfig = $sidebarMenus[$sidebarRole] ?? $sidebarMenus["admin"];
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-logo-wrap">
            <div class="sidebar-logo">
                <img src="../assets/images/Logo%20Sousrica.png" alt="Logo Sousrica">
            </div>
            <div class="sidebar-title">
                Sistem Informasi Manajemen<br>Operasional Restoran
            </div>
        </div>

        <button type="button" class="sidebar-toggle-btn" id="sidebarToggle" title="Buka/Tutup Menu" aria-label="Buka atau tutup menu">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="20" y2="18"></line>
            </svg>
        </button>
    </div>

    <nav class="menu">
        <div class="menu-title"><?= htmlspecialchars($sidebarConfig["title"], ENT_QUOTES, "UTF-8") ?></div>

        <?php foreach ($sidebarConfig["items"] as $item): ?>
            <?php $isActive = ($halamanAktifSidebar === $item["href"]); ?>
            <a href="<?= htmlspecialchars($item["href"], ENT_QUOTES, "UTF-8") ?>"<?= $isActive ? ' class="active"' : '' ?> title="<?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?>">
                <span class="menu-icon">
                    <svg viewBox="0 0 24 24"><?= $item["svg"] ?></svg>
                </span>
                <span class="menu-text"><?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <div class="user-info">
            <div class="user-name">
                <?= htmlspecialchars((string)$sidebarConfig["user_name"], ENT_QUOTES, "UTF-8") ?>
            </div>
            <div class="user-role">
                <?= htmlspecialchars($sidebarConfig["role_label"], ENT_QUOTES, "UTF-8") ?>
            </div>
        </div>

        <a href="../logout.php" class="logout-button" title="Keluar">
            <span>Keluar</span>
        </a>
    </div>
</aside>