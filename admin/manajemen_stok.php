<?php
session_start();

// ============================================================
// PROTEKSI AKSES LANGSUNG, VALIDASI LOGIN ADMIN & SESI 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

// Cegah akses langsung tanpa login atau role bukan admin
if (!isset($_SESSION["id"]) || empty($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

// Periksa masa aktif sesi berdasarkan aktivitas terakhir
if (isset($_SESSION["last_activity"]) && (time() - (int)$_SESSION["last_activity"]) > $batasWaktuSesi) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit;
}

// Perbarui waktu aktivitas terakhir
$_SESSION["last_activity"] = time();
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Stok - Restoran Sousrica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_manajemen_stok.css">
</head>

<body>

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="topbar">
            <div class="topbar-left">
                <h1>Manajemen Stok</h1>
                <p>Kelola persediaan bahan baku dan kebutuhan operasional restoran Sousrica.</p>
            </div>

            <div class="topbar-date">
                <span class="date-label">Hari ini</span>
                <span id="current-date">-</span>
            </div>
        </div>

        <!-- RESTAURANT BANNER -->
        <div class="restaurant-banner">
            <div class="restaurant-banner-content">
                <h2>Persediaan Terorganisir, Operasional Lebih Efisien</h2>
                <p>Pantau dan catat persediaan bahan baku restoran melalui pencatatan stok harian, rekap stok mingguan, serta pengelolaan stok berdasarkan lokasi penyimpanan.</p>
            </div>
        </div>

        <!-- SECTION HEADING -->
        <div class="section-heading">
            <div>
                <h3>Modul Pengelolaan Stok</h3>
                <p>Pilih modul yang ingin Anda kelola di bawah ini.</p>
            </div>
            <div class="section-tag">03 Modul Stok</div>
        </div>

        <!-- STOCK CARDS GRID -->
        <div class="stock-grid">

            <!-- KARTU 1: STOK HARIAN -->
            <a href="stok_harian.php" class="stock-card">
                <div class="stock-card-top">
                    <div class="stock-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"></rect><path d="M8 2v4"></path><path d="M16 2v4"></path><path d="M3 10h18"></path></svg>
                    </div>
                    <span class="stock-number">01</span>
                </div>
                <h4>Stok Harian</h4>
                <p>Catat dan pantau persediaan bahan baku harian, termasuk pencatatan stok pagi dan stok malam untuk setiap bahan.</p>
                <div class="stock-features">
                    <span class="pill">Stok Pagi</span>
                    <span class="pill">Stok Malam</span>
                    <span class="pill">Export Excel</span>
                </div>
                <div class="stock-card-footer">
                    <span>Buka Stok Harian</span>
                    <span>→</span>
                </div>
            </a>

            <!-- KARTU 2: REKAP STOK MINGGUAN -->
            <a href="stok_mingguan.php" class="stock-card">
                <div class="stock-card-top">
                    <div class="stock-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"></rect><path d="M8 7v4"></path><path d="M16 7v4"></path><path d="M7 15h10"></path></svg>
                    </div>
                    <span class="stock-number">02</span>
                </div>
                <h4>Rekap Stok Mingguan</h4>
                <p>Kelola rekap persediaan mingguan melalui pencatatan barang masuk, barang keluar, dan total stok setiap bahan.</p>
                <div class="stock-features">
                    <span class="pill">Barang Masuk</span>
                    <span class="pill">Barang Keluar</span>
                    <span class="pill">Total Stok</span>
                </div>
                <div class="stock-card-footer">
                    <span>Buka Rekap Mingguan</span>
                    <span>→</span>
                </div>
            </a>

            <!-- KARTU 3: STOK MINGGUAN EXCEL -->
            <a href="rekap_stok.php" class="stock-card">
                <div class="stock-card-top">
                    <div class="stock-icon">
                        <svg viewBox="0 0 24 24"><path d="M4 3h11l5 5v13H4z"></path><path d="M15 3v5h5"></path><path d="M8 12h8"></path><path d="M8 16h8"></path><path d="M8 19h5"></path></svg>
                    </div>
                    <span class="stock-number">03</span>
                </div>
                <h4>Stok Mingguan Excel</h4>
                <p>Kelola persediaan mingguan berdasarkan lokasi penyimpanan seperti dapur, freezer, bumbu, packingan, dan showcase.</p>
                <div class="stock-features">
                    <span class="pill">Per Lokasi</span>
                    <span class="pill">Input & Edit</span>
                    <span class="pill">Export Excel</span>
                </div>
                <div class="stock-card-footer">
                    <span>Buka Stok Excel</span>
                    <span>→</span>
                </div>
            </a>

        </div>

        <!-- INFO BOX -->
        <div class="info-box">
            <div class="info-icon">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M12 8v4"></path><path d="M12 16h.01"></path></svg>
            </div>
            <div class="info-text">
                <p><strong>Informasi Sistem:</strong> Setiap modul memiliki fungsi pencatatan tersendiri. Gunakan stok harian untuk pencatatan pagi dan malam, rekap mingguan untuk barang masuk dan keluar, serta stok mingguan Excel untuk pencatatan berdasarkan lokasi penyimpanan.</p>
            </div>
        </div>

    </main>

        <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/current_date.js"></script>

</body>
</html>