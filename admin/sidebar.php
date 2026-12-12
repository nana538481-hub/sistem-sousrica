<?php
// =============================================
// SIDEBAR ADMIN SOUSRICA + PROTEKSI & TIMEOUT 30 MENIT
// =============================================

$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) $batasWaktuSesi);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (
            isset($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Proteksi akses langsung tanpa login / bukan admin
if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$waktuSekarang = time();

// Cek sesi aktif 30 menit berdasarkan aktivitas terakhir
if (
    isset($_SESSION["last_activity"]) &&
    ($waktuSekarang - (int) $_SESSION["last_activity"]) >= $batasWaktuSesi
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            $waktuSekarang - 42000,
            $params["path"],
            $params["domain"] ?? "",
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit;
}

$_SESSION["last_activity"] = $waktuSekarang;

// Endpoint heartbeat untuk memperbarui aktivitas session dari klien
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";
$roleAdmin = $_SESSION["role"] ?? "admin";
$halamanAktif = basename($_SERVER["PHP_SELF"]);

if (!function_exists("menuAktif")) {
    function menuAktif($halaman, $daftarHalaman)
    {
        return in_array($halaman, $daftarHalaman, true) ? "active" : "";
    }
}
?>

<link rel="stylesheet" href="../assets/css/sidebar.css">


<aside class="sidebar" id="sidebarAdmin">

    <!-- LOGO -->

    <div class="sidebar-logo">

        <img
            src="../assets/images/Logo Sousrica.png"
            alt="Logo Sousrica"
        >

        <div class="sidebar-title">
            Sistem Informasi Manajemen
            <br>
            Operasional Restoran
        </div>

    </div>


    <!-- TOGGLE SIDEBAR -->

    <button
        type="button"
        class="sidebar-toggle"
        id="sidebarToggle"
        title="Perbesar / perkecil sidebar"
        aria-label="Perbesar atau perkecil sidebar"
    >
        <svg viewBox="0 0 24 24">
            <path d="M15 18l-6-6 6-6"/>
            <path d="M20 4v16"/>
        </svg>
    </button>


    <!-- MENU -->

    <nav class="menu">

        <div class="menu-title">
            Menu Utama
        </div>


        <!-- DASHBOARD -->

        <a
            href="dashboard.php"
            class="menu-item <?= menuAktif($halamanAktif, ['dashboard.php']) ?>"
            title="Dashboard"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M3 10.5L12 3l9 7.5"/>
                    <path d="M5 9.5V21h14V9.5"/>
                    <path d="M9 21v-7h6v7"/>
                </svg>
            </span>
            <span>Dashboard</span>
        </a>


        <!-- MENU RESTORAN -->

        <a
            href="menu.php"
            class="menu-item <?= menuAktif($halamanAktif, ['menu.php', 'edit_menu.php']) ?>"
            title="Menu Restoran"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M4 3v7a3 3 0 0 0 6 0V3"/>
                    <path d="M7 3v18"/>
                    <path d="M16 3v18"/>
                    <path d="M16 3c3 2 4 5 4 8h-4"/>
                </svg>
            </span>
            <span>Menu Restoran</span>
        </a>


        <!-- TRANSAKSI -->

        <a
            href="transaksi.php"
            class="menu-item <?= menuAktif($halamanAktif, ['transaksi.php', 'detail_transaksi.php']) ?>"
            title="Transaksi"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="5" y="3" width="14" height="18" rx="2"/>
                    <path d="M8 7h8"/>
                    <path d="M8 11h8"/>
                    <path d="M8 15h5"/>
                </svg>
            </span>
            <span>Transaksi</span>
        </a>


        <!-- MANAJEMEN STOK -->

        <a
            href="manajemen_stok.php"
            class="menu-item <?= menuAktif($halamanAktif, [
                'manajemen_stok.php',
                'stok_harian.php',
                'stok_mingguan.php',
                'stok_mingguan_excel.php',
                'rekap_stok.php',
                'ekspor_stok.php'
            ]) ?>"
            title="Manajemen Stok"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M3 7l9-4 9 4-9 4-9-4z"/>
                    <path d="M3 7v10l9 4 9-4V7"/>
                    <path d="M12 11v10"/>
                </svg>
            </span>
            <span>Manajemen Stok</span>
        </a>


        <!-- EVENT PROMO -->

        <a
            href="kelola_event.php"
            class="menu-item <?= menuAktif($halamanAktif, ['kelola_event.php']) ?>"
            title="Kelola Event Promo"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                </svg>
            </span>
            <span>Kelola Event Promo</span>
        </a>


        <!-- KEUANGAN -->

        <a
            href="rekap_keuangan.php"
            class="menu-item <?= menuAktif($halamanAktif, [
                'rekap_keuangan.php',
                'rekap_pengeluaran.php'
            ]) ?>"
            title="Keuangan"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="6" width="18" height="14" rx="2"/>
                    <path d="M3 10h18"/>
                    <path d="M16 15h2"/>
                </svg>
            </span>
            <span>Keuangan</span>
        </a>


        <!-- PEMBAYARAN -->

        <a
            href="pengaturan_pembayaran.php"
            class="menu-item <?= menuAktif($halamanAktif, ['pengaturan_pembayaran.php']) ?>"
            title="Pengaturan Pembayaran"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                    <path d="M3 10h18"/>
                    <path d="M7 15h4"/>
                    <circle cx="17" cy="15" r="1"/>
                </svg>
            </span>
            <span>Pengaturan Pembayaran</span>
        </a>


        <!-- MANAJEMEN AKUN -->

        <a
            href="manajemen_user.php"
            class="menu-item <?= menuAktif($halamanAktif, ['manajemen_user.php']) ?>"
            title="Manajemen Akun"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
            </span>
            <span>Manajemen Akun</span>
        </a>


        <!-- GANTI PASSWORD -->

        <a
            href="ganti_password.php"
            class="menu-item <?= menuAktif($halamanAktif, ['ganti_password.php']) ?>"
            title="Ganti Password"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="11" width="18" height="11" rx="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </span>
            <span>Ganti Password</span>
        </a>


        <!-- LAPORAN -->

        <a
            href="laporan.php"
            class="menu-item <?= menuAktif($halamanAktif, ['laporan.php']) ?>"
            title="Laporan"
        >
            <span class="menu-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M4 19V5"/>
                    <path d="M4 19h17"/>
                    <rect x="7" y="12" width="3" height="5"/>
                    <rect x="12" y="9" width="3" height="8"/>
                    <rect x="17" y="6" width="3" height="11"/>
                </svg>
            </span>
            <span>Laporan</span>
        </a>

    </nav>


    <!-- ADMIN & KELUAR -->

    <div class="sidebar-bottom">

        <div class="sidebar-user">

            <div class="user-avatar">
                <?= htmlspecialchars(
                    strtoupper(substr($namaAdmin, 0, 1)),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>

            <div class="user-info">
                <strong>
                    <?= htmlspecialchars($namaAdmin, ENT_QUOTES, 'UTF-8') ?>
                </strong>

                <span>
                    <?= htmlspecialchars(ucfirst($roleAdmin), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>

        </div>

        <a href="../logout.php" class="logout-button" title="Keluar">
            Keluar
        </a>

    </div>

</aside>


<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
