<?php
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.gc_maxlifetime", (string) $batasWaktuSesi);

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => (
            isset($_SERVER["HTTPS"]) &&
            $_SERVER["HTTPS"] !== "off"
        ),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once '../config/koneksi.php';

if (
    !isset($_SESSION['id']) ||
    empty($_SESSION['id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

$waktuSekarang = time();

if (
    isset($_SESSION['last_activity']) &&
    ($waktuSekarang - (int) $_SESSION['last_activity']) >= $batasWaktuSesi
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

$_SESSION['last_activity'] = $waktuSekarang;

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

$mejaAktif = [];
$menuKategori = [];
$errorMenu = '';
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

/*
|--------------------------------------------------------------------------
| MEJA AKTIF
|--------------------------------------------------------------------------
| Menampilkan sesi meja yang masih open dan memiliki pesanan belum lunas.
*/
$sqlMeja = "
    SELECT
        ts.id,
        ts.session_code,
        ts.table_number,
        ts.opened_at,
        oa.order_count,
        oa.not_ready_count,
        COALESCE(sa.subtotal, 0) AS subtotal
    FROM table_sessions ts
    INNER JOIN (
        SELECT
            session_id,
            COUNT(*) AS order_count,
            SUM(
                CASE
                    WHEN status NOT IN ('ready', 'served') THEN 1
                    ELSE 0
                END
            ) AS not_ready_count
        FROM orders
        WHERE status <> 'cancelled'
          AND payment_status = 'unpaid'
          AND session_id IS NOT NULL
        GROUP BY session_id
    ) oa ON oa.session_id = ts.id
    LEFT JOIN (
        SELECT
            o.session_id,
            SUM(od.quantity * od.price) AS subtotal
        FROM orders o
        INNER JOIN order_details od ON od.order_id = o.id
        WHERE o.status <> 'cancelled'
          AND o.payment_status = 'unpaid'
          AND o.session_id IS NOT NULL
        GROUP BY o.session_id
    ) sa ON sa.session_id = ts.id
    WHERE ts.status = 'open'
    ORDER BY ts.opened_at ASC
";

$resultMeja = mysqli_query($koneksi, $sqlMeja);

if ($resultMeja) {
    while ($row = mysqli_fetch_assoc($resultMeja)) {
        $mejaAktif[] = $row;
    }
}

/*
|--------------------------------------------------------------------------
| MENU AKTIF
|--------------------------------------------------------------------------
*/
$sqlMenu = "
    SELECT m.*, c.nama_kategori
    FROM menus m
    LEFT JOIN categories c ON m.category_id = c.id
    WHERE m.status = 'aktif'
    ORDER BY c.nama_kategori ASC, m.nama_menu ASC
";

$resultMenu = mysqli_query($koneksi, $sqlMenu);

if ($resultMenu) {
    while ($menu = mysqli_fetch_assoc($resultMenu)) {
        $kategori = trim((string)($menu['nama_kategori'] ?? ''));
        if ($kategori === '') {
            $kategori = 'Lainnya';
        }

        $kolomGambar = [
            'gambar',
            'foto',
            'foto_menu',
            'gambar_menu',
            'image',
            'image_url',
            'menu_image'
        ];

        $gambar = '';

        foreach ($kolomGambar as $kolom) {
            if (!empty($menu[$kolom])) {
                $gambar = trim((string)$menu[$kolom]);
                break;
            }
        }

        if ($gambar !== '') {
            $gambar = str_replace('\\', '/', $gambar);

            if (!preg_match('~^(https?://|/)~i', $gambar)) {
                $gambar = '../assets/images/menu/' . basename($gambar);
            }
        }

        $menu['_gambar_tampilan'] = $gambar;
        $menuKategori[$kategori][] = $menu;
    }
} else {
    $errorMenu = 'Menu gagal dimuat. Periksa koneksi database dan struktur tabel menus.';
}

$totalMenu = 0;
foreach ($menuKategori as $daftar) {
    $totalMenu += count($daftar);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Transaksi | Sous Rica</title>

<link rel="stylesheet" href="../assets/css/kasir_transaksi.css">
</head>

<body>
<div class="app">

<header class="topbar">
    <!-- Tombol Kembali ke Dashboard di Kiri Atas -->
    <a href="dashboard.php" class="btn btn-outline">
        ← Kembali ke Dashboard
    </a>

    <div class="brand">
        <div class="brand-mark">▤</div>
        <div class="brand-text">
            <h1>Manajemen Transaksi</h1>
            <p>Sistem Informasi Manajemen Operasional Restoran Sousrica</p>
        </div>
    </div>
</header>

    <section class="page-intro">
         <div class="date-label" id="tanggalHariIni"></div>
    </section>

    <!-- MEJA AKTIF -->
    <section class="section">
        <div class="section-heading">
            <div>
                <h2>Meja Aktif</h2>
                <p>Periksa status pesanan sebelum membuka tagihan meja.</p>
            </div>
            <span class="section-count">
                <?= count($mejaAktif) ?> sesi
            </span>
        </div>

        <?php if (empty($mejaAktif)): ?>
            <div class="empty">
                <div style="font-size:28px;margin-bottom:8px;">🪑</div>
                <strong>Belum ada meja aktif</strong><br>
                Pesanan dine-in yang berlangsung akan muncul di sini.
            </div>
        <?php else: ?>
            <div class="meja-grid">
                <?php foreach ($mejaAktif as $meja): ?>
                    <?php
                    $siapBayar = (int)$meja['not_ready_count'] === 0;
                    $subtotalMeja = (float)$meja['subtotal'];
                    $serviceMeja = round($subtotalMeja * 0.03);
                    $totalMeja = $subtotalMeja + $serviceMeja;
                    ?>
                    <article class="meja-card">
                        <div class="meja-top">
                            <h3>Meja <?= e($meja['table_number']) ?></h3>

                            <?php if ($siapBayar): ?>
                                <span class="badge badge-ready">
                                    ● Siap dibayar
                                </span>
                            <?php else: ?>
                                <span class="badge badge-waiting">
                                    ● Menunggu
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="meja-code">
                            Kode sesi:
                            <strong><?= e($meja['session_code']) ?></strong>
                        </div>

                        <div class="meja-info">
                            <div>
                                <span>Mulai</span>
                                <span><?= e($meja['opened_at']) ?></span>
                            </div>
                            <div>
                                <span>Jumlah pesanan</span>
                                <span><?= (int)$meja['order_count'] ?></span>
                            </div>
                            <div>
                                <span>Subtotal</span>
                                <span><?= rupiah($subtotalMeja) ?></span>
                            </div>
                            <div>
                                <span>Service charge (3%)</span>
                                <span><?= rupiah($serviceMeja) ?></span>
                            </div>
                        </div>

                        <div class="meja-total">
                            <span>Perkiraan total</span>
                            <strong><?= rupiah($totalMeja) ?></strong>
                        </div>

                        <?php if ($siapBayar): ?>
                            <a class="btn btn-block" href="pembayaran.php?session_id=<?= (int)$meja['id'] ?>">
                                Lihat Tagihan →
                            </a>
                        <?php else: ?>
                            <p class="meja-note">
                                Tunggu sampai semua pesanan siap sebelum pembayaran.
                            </p>
                            <button class="btn btn-outline btn-block" type="button" disabled>
                                Belum Bisa Dibayar
                            </button>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- PESANAN BARU -->
    <section class="section">
        <div class="section-heading">
            <div>
                <h2>Buat Pesanan Baru</h2>
                <p>Pilih menu yang dipesan pelanggan, lalu periksa keranjang.</p>
            </div>
        </div>

        <div class="pos-layout">
            <main class="menu-area">
                <div class="menu-toolbar">
                    <div class="search-wrap">
                        <span class="search-icon">⌕</span>
                        <input
                            type="search"
                            class="search-input"
                            id="searchMenu"
                            placeholder="Cari nama menu..."
                            autocomplete="off"
                            aria-label="Cari menu">
                    </div>

                    <select
                        class="category-select"
                        id="filterKategori"
                        aria-label="Filter kategori">
                        <option value="">Semua kategori</option>
                        <?php foreach (array_keys($menuKategori) as $kategori): ?>
                            <option value="<?= e($kategori) ?>">
                                <?= e($kategori) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="menu-summary">
                    <span id="hasilPencarian">
                        <?= (int)$totalMenu ?> menu tersedia
                    </span>
                    <span>Harga dalam rupiah</span>
                </div>

                <?php if ($errorMenu !== ''): ?>
                    <div class="empty">
                        <?= e($errorMenu) ?>
                    </div>
                <?php elseif (empty($menuKategori)): ?>
                    <div class="empty">
                        Belum ada menu aktif. Tambahkan menu melalui halaman Admin.
                    </div>
                <?php else: ?>

                    <div id="daftarMenu">
                        <?php foreach ($menuKategori as $kategori => $daftarMenu): ?>
                            <section
                                class="category-block"
                                data-category="<?= e($kategori) ?>">

                                <h3 class="category-title">
                                    <?= e($kategori) ?>
                                    <span><?= count($daftarMenu) ?> menu</span>
                                </h3>

                                <div class="menu-grid">
                                    <?php foreach ($daftarMenu as $menu): ?>
                                        <?php
                                        $menuId = (int)$menu['id'];
                                        $namaMenu = (string)($menu['nama_menu'] ?? '');
                                        $hargaMenu = (float)($menu['harga'] ?? 0);
                                        $gambarMenu = (string)($menu['_gambar_tampilan'] ?? '');
                                        ?>
                                        <article
                                            class="menu-card"
                                            data-menu-card
                                            data-id="<?= $menuId ?>"
                                            data-name="<?= e($namaMenu) ?>"
                                            data-category="<?= e($kategori) ?>"
                                            data-price="<?= e($hargaMenu) ?>">

                                            <div class="menu-image-wrap">
                                                <?php if ($gambarMenu !== ''): ?>
                                                    <img
                                                        class="menu-image"
                                                        src="<?= e($gambarMenu) ?>"
                                                        alt="<?= e($namaMenu) ?>"
                                                        loading="lazy"
                                                        onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">

                                                    <div class="image-placeholder" style="display:none;">
                                                        🍽️
                                                        <small>Foto belum tersedia</small>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="image-placeholder">
                                                        🍽️
                                                        <small>Foto belum tersedia</small>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="menu-card-body">
                                                <div class="menu-category">
                                                    <?= e($kategori) ?>
                                                </div>

                                                <h4 class="menu-name">
                                                    <?= e($namaMenu) ?>
                                                </h4>

                                                <div class="menu-price">
                                                    <?= rupiah($hargaMenu) ?>
                                                </div>

                                                <button
                                                    type="button"
                                                    class="add-menu"
                                                    data-add-menu
                                                    <?= $hargaMenu < 0 ? 'disabled' : '' ?>>
                                                    + Tambah
                                                </button>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endforeach; ?>
                    </div>

                    <div class="no-results" id="noResults" hidden>
                        Menu tidak ditemukan. Coba kata kunci atau kategori lain.
                    </div>
                <?php endif; ?>
            </main>

            <!-- KERANJANG -->
            <aside class="cart-area">
                <div class="cart-header">
                    <div>
                        <h2>Keranjang Pesanan</h2>
                        <p>Periksa kembali menu pelanggan.</p>
                    </div>
                    <span class="cart-count" id="cartCount">0</span>
                </div>

                <div class="cart-items" id="cartItems">
                    <div class="cart-empty">
                        <div class="cart-empty-icon">🛒</div>
                        <strong>Keranjang masih kosong</strong><br>
                        Tekan tombol “Tambah” pada menu.
                    </div>
                </div>

                <div class="cart-summary">
                    <div class="summary-line">
                        <span>Subtotal</span>
                        <span id="cartTotal">Rp0</span>
                    </div>

                    <div class="summary-line">
                        <span>Service charge (3%)</span>
                        <span id="cartServiceCharge">Rp0</span>
                    </div>

                    <div class="summary-line summary-total">
                        <span>Total sementara</span>
                        <span id="cartGrandTotal">Rp0</span>
                    </div>

                    <button
                        type="button"
                        class="btn btn-block"
                        id="btnLanjutPembayaran"
                        disabled>
                        Lanjut ke Pembayaran →
                    </button>

                    <button
                        type="button"
                        class="clear-cart"
                        id="btnKosongkan"
                        style="width:100%;margin-top:14px;"
                        disabled>
                        Kosongkan keranjang
                    </button>

                    <p class="cart-hint">
                        Biaya layanan 3% mengikuti perhitungan pada sistem saat ini.
                        Periksa total sebelum melanjutkan.
                    </p>
                </div>
            </aside>
        </div>
    </section>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="../assets/js/kasir_transaksi.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>