<?php
/*
|--------------------------------------------------------------------------
| KONEKSI DATABASE
|--------------------------------------------------------------------------
*/

require_once "../config/koneksi.php";


/*
|--------------------------------------------------------------------------
| PROSES KIRIM PESANAN (MEMBUAT ORDER BARU TERIKAT SESI MEJA)
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["aksi"]) &&
    $_POST["aksi"] === "kirim_pesanan"
) {

    header("Content-Type: application/json; charset=UTF-8");

    $nomor_meja = trim($_POST["nomor_meja"] ?? "");
    $pesanan_json = $_POST["pesanan"] ?? "";

    if ($nomor_meja === "" || $nomor_meja === "—") {
        echo json_encode([
            "success" => false,
            "message" => "Nomor meja tidak ditemukan."
        ]);
        exit;
    }

    if ($pesanan_json === "") {
        echo json_encode([
            "success" => false,
            "message" => "Pesanan masih kosong."
        ]);
        exit;
    }

    $pesanan = json_decode($pesanan_json, true);

    if (!is_array($pesanan) || count($pesanan) === 0) {
        echo json_encode([
            "success" => false,
            "message" => "Data pesanan tidak valid."
        ]);
        exit;
    }

    $order_code =
        "ORD-" .
        date("Ymd-His") .
        "-" .
        strtoupper(
            substr(
                bin2hex(random_bytes(2)),
                0,
                4
            )
        );

    mysqli_begin_transaction($koneksi);

    try {
        $sql_session = "
            SELECT
                id
            FROM table_sessions
            WHERE
                table_number = ?
                AND status = 'open'
            ORDER BY
                id DESC
            LIMIT 1
        ";

        $stmt_session =
            mysqli_prepare(
                $koneksi,
                $sql_session
            );

        if (!$stmt_session) {
            throw new Exception("Gagal mencari session meja.");
        }

        mysqli_stmt_bind_param(
            $stmt_session,
            "s",
            $nomor_meja
        );

        if (
            !mysqli_stmt_execute(
                $stmt_session
            )
        ) {
            throw new Exception("Gagal memeriksa session meja.");
        }

        $result_session =
            mysqli_stmt_get_result(
                $stmt_session
            );

        $session_data =
            mysqli_fetch_assoc(
                $result_session
            );

        mysqli_stmt_close(
            $stmt_session
        );

        if ($session_data) {
            $session_id =
                (int) $session_data["id"];
        } else {
            $session_code =
                "SES-" .
                date("Ymd-His") .
                "-" .
                strtoupper(
                    substr(
                        bin2hex(
                            random_bytes(2)
                        ),
                        0,
                        4
                    )
                );

            $sql_new_session = "
                INSERT INTO table_sessions
                (
                    session_code,
                    table_number,
                    opened_at,
                    status
                )
                VALUES
                (
                    ?,
                    ?,
                    NOW(),
                    'open'
                )
            ";

            $stmt_new_session =
                mysqli_prepare(
                    $koneksi,
                    $sql_new_session
                );

            if (!$stmt_new_session) {
                throw new Exception("Gagal menyiapkan session meja.");
            }

            mysqli_stmt_bind_param(
                $stmt_new_session,
                "ss",
                $session_code,
                $nomor_meja
            );

            if (
                !mysqli_stmt_execute(
                    $stmt_new_session
                )
            ) {
                throw new Exception("Gagal membuat session meja.");
            }

            $session_id =
                mysqli_insert_id(
                    $koneksi
                );

            mysqli_stmt_close(
                $stmt_new_session
            );
        }

        $sql_order = "
            INSERT INTO orders
            (
                session_id,
                order_code,
                table_number,
                order_date,
                status,
                payment_status,
                notes
            )
            VALUES
            (
                ?,
                ?,
                ?,
                NOW(),
                'pending',
                'unpaid',
                NULL
            )
        ";

        $stmt_order =
            mysqli_prepare(
                $koneksi,
                $sql_order
            );

        if (!$stmt_order) {
            throw new Exception("Gagal menyiapkan data pesanan.");
        }

        mysqli_stmt_bind_param(
            $stmt_order,
            "iss",
            $session_id,
            $order_code,
            $nomor_meja
        );

        if (
            !mysqli_stmt_execute(
                $stmt_order
            )
        ) {
            throw new Exception("Gagal menyimpan pesanan.");
        }

        $order_id =
            mysqli_insert_id(
                $koneksi
            );

        mysqli_stmt_close(
            $stmt_order
        );

        $sql_detail = "
            INSERT INTO order_details
            (
                order_id,
                menu_name,
                quantity,
                price,
                subtotal,
                notes
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                NULL
            )
        ";

        $stmt_detail =
            mysqli_prepare(
                $koneksi,
                $sql_detail
            );

        if (!$stmt_detail) {
            throw new Exception("Gagal menyiapkan detail pesanan.");
        }

        $jumlah_item_valid = 0;

        foreach ($pesanan as $item) {
            $nama =
                trim(
                    $item["nama"] ?? ""
                );

            $harga =
                (float) (
                    $item["harga"] ?? 0
                );

            $jumlah =
                (int) (
                    $item["jumlah"] ?? 0
                );

            if (
                $nama === "" ||
                $harga <= 0 ||
                $jumlah <= 0
            ) {
                continue;
            }

            $subtotal = $harga * $jumlah;

            mysqli_stmt_bind_param(
                $stmt_detail,
                "isidd",
                $order_id,
                $nama,
                $jumlah,
                $harga,
                $subtotal
            );

            if (
                !mysqli_stmt_execute(
                    $stmt_detail
                )
            ) {
                throw new Exception("Gagal menyimpan detail pesanan.");
            }

            $jumlah_item_valid++;
        }

        mysqli_stmt_close(
            $stmt_detail
        );

        if ($jumlah_item_valid === 0) {
            throw new Exception("Tidak ada item pesanan yang valid.");
        }

        mysqli_commit(
            $koneksi
        );

        echo json_encode([
            "success" => true,
            "message" => "Pesanan berhasil dikirim.",
            "order_code" => $order_code,
            "session_id" => $session_id
        ]);

    } catch (Exception $e) {
        mysqli_rollback(
            $koneksi
        );

        echo json_encode([
            "success" => false,
            "message" => "Pesanan gagal dikirim: " . $e->getMessage()
        ]);
    }

    exit;
}



/*
|--------------------------------------------------------------------------
| IDENTITAS MEJA DARI QR CODE
|--------------------------------------------------------------------------
*/

$nomor_meja = $_GET['meja'] ?? null;

if (
    $nomor_meja !== null &&
    trim($nomor_meja) !== '' &&
    ctype_digit(trim($nomor_meja))
) {
    $nomor_meja = (string) (int) trim($nomor_meja);
} else {
    $nomor_meja = '—';
}



/*
|--------------------------------------------------------------------------
| CEK SESI MEJA & PESANAN AKTIF TERAKHIR PADA MEJA INI
|--------------------------------------------------------------------------
| Hanya mengambil pesanan aktif jika sesi meja masih terbuka ('open')
| dan status pesanan belum selesai/dibatalkan. Jika meja sudah ditutup/selesai,
| kode pesanan aktif dikosongkan agar tamu baru tidak melihat order lama.
|--------------------------------------------------------------------------
*/

$sesi_meja_aktif_id = 0;
$pesanan_aktif_meja = "";

if ($nomor_meja !== '—') {
    $stmt_cek_sesi = mysqli_prepare(
        $koneksi,
        "SELECT id
         FROM table_sessions
         WHERE table_number = ?
           AND status = 'open'
         ORDER BY id DESC
         LIMIT 1"
    );

    if ($stmt_cek_sesi) {
        mysqli_stmt_bind_param($stmt_cek_sesi, "s", $nomor_meja);
        if (mysqli_stmt_execute($stmt_cek_sesi)) {
            $res_cek_sesi = mysqli_stmt_get_result($stmt_cek_sesi);
            $row_sesi = mysqli_fetch_assoc($res_cek_sesi);
            if ($row_sesi) {
                $sesi_meja_aktif_id = (int) $row_sesi["id"];
            }
        }
        mysqli_stmt_close($stmt_cek_sesi);
    }

    if ($sesi_meja_aktif_id > 0) {
        $stmt_cek_order = mysqli_prepare(
            $koneksi,
            "SELECT order_code
             FROM orders
             WHERE session_id = ?
               AND table_number = ?
               AND LOWER(COALESCE(status, '')) NOT IN ('completed', 'paid', 'cancelled', 'canceled', 'selesai', 'batal')
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($stmt_cek_order) {
            mysqli_stmt_bind_param($stmt_cek_order, "is", $sesi_meja_aktif_id, $nomor_meja);
            if (mysqli_stmt_execute($stmt_cek_order)) {
                $res_cek_order = mysqli_stmt_get_result($stmt_cek_order);
                $row_order = mysqli_fetch_assoc($res_cek_order);
                if ($row_order && !empty($row_order["order_code"])) {
                    $pesanan_aktif_meja = (string) $row_order["order_code"];
                }
            }
            mysqli_stmt_close($stmt_cek_order);
        }
    }
}



/*
|--------------------------------------------------------------------------
| AMBIL KATEGORI AKTIF (GROUP BY NAMA KATEGORI AGAR TIDAK DUPLIKAT)
|--------------------------------------------------------------------------
*/

$query_kategori = "
    SELECT
        MIN(id) as id,
        nama_kategori
    FROM categories
    WHERE status = 'aktif'
    GROUP BY nama_kategori
    ORDER BY 
        CASE 
            WHEN nama_kategori LIKE '%Promo%' OR nama_kategori LIKE '%Prasmanan%' THEN 0 
            ELSE 1 
        END ASC,
        id ASC
";

$result_kategori =
    mysqli_query(
        $koneksi,
        $query_kategori
    );

if (!$result_kategori) {
    die(
        "Data kategori gagal diambil: " .
        mysqli_error($koneksi)
    );
}



/*
|--------------------------------------------------------------------------
| AMBIL MENU AKTIF + KATEGORINYA
|--------------------------------------------------------------------------
*/

$query_menu = "
    SELECT
        m.id,
        m.category_id,
        m.nama_menu,
        m.harga,
        m.foto,
        m.status,
        c.nama_kategori
    FROM menus m
    INNER JOIN categories c
        ON c.id = m.category_id
    WHERE
        m.status = 'aktif'
        AND c.status = 'aktif'
    ORDER BY
        c.id ASC,
        m.id ASC
";

$result_menu =
    mysqli_query(
        $koneksi,
        $query_menu
    );

if (!$result_menu) {
    die(
        "Data menu gagal diambil: " .
        mysqli_error($koneksi)
    );
}



/*
|--------------------------------------------------------------------------
| SIMPAN MENU BERDASARKAN KATEGORI
|--------------------------------------------------------------------------
*/

$menu_per_kategori = [];

while (
    $menu =
        mysqli_fetch_assoc(
            $result_menu
        )
) {
    $category_id =
        $menu['category_id'];

    if (
        !isset(
            $menu_per_kategori[
                $category_id
            ]
        )
    ) {
        $menu_per_kategori[
            $category_id
        ] = [];
    }

    $menu_per_kategori[
        $category_id
    ][] = $menu;
}



/*
|--------------------------------------------------------------------------
| HELPER HTML
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}



/*
|--------------------------------------------------------------------------
| HELPER FORMAT HARGA
|--------------------------------------------------------------------------
*/

function formatRupiahPHP($harga)
{
    return 'Rp' .
        number_format(
            (float) $harga,
            0,
            ',',
            '.'
        );
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Menu - Sousrica</title>


        <link rel="stylesheet" href="../assets/css/pelanggan_menu.css">

</head>


<body
    data-nomor-meja="<?= $nomor_meja !== '—' ? htmlspecialchars($nomor_meja, ENT_QUOTES, 'UTF-8') : '—' ?>"
    data-session-aktif="<?= $sesi_meja_aktif_id > 0 ? '1' : '0' ?>"
    data-order-aktif="<?= htmlspecialchars($pesanan_aktif_meja, ENT_QUOTES, 'UTF-8') ?>"
>


<!-- ==================================================
    KUMPULAN IKON (DIPAKAI ULANG DI HEADER & PITA)
================================================== -->

<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="ik-api" viewBox="0 0 24 24">
        <path d="M12 3c1 3 4 4.5 4 8.5a4 4 0 0 1-8 0c0-1.5.6-2.6 1.5-3.5.2 1.2.9 1.8 1.5 2 0-2.5-.5-4.5 1-7z"/>
    </symbol>
    <symbol id="ik-kilau" viewBox="0 0 24 24">
        <path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/>
        <path d="M19 16l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>
    </symbol>
    <symbol id="ik-gelas" viewBox="0 0 24 24">
        <path d="M6 5h12l-1.4 14.2a1 1 0 0 1-1 .8H8.4a1 1 0 0 1-1-.8z"/>
        <path d="M7.2 10h9.6"/>
        <path d="M13 5l1.6-2.8"/>
    </symbol>
    <symbol id="ik-sendok" viewBox="0 0 24 24">
        <path d="M7 3v7"/>
        <path d="M5 3v4a2 2 0 0 0 4 0V3"/>
        <path d="M7 10v11"/>
        <path d="M17 3v18"/>
        <path d="M17 3c-2.2 1.3-3.5 3.2-3.5 5.4 0 1.6 1.1 2.8 3.5 2.8"/>
    </symbol>
    <symbol id="ik-belah" viewBox="0 0 24 24">
        <path d="M12 2l10 10-10 10L2 12z"/>
    </symbol>
    <symbol id="ik-meja" viewBox="0 0 24 24">
        <path d="M3 9h18"/>
        <path d="M5 9l1 11"/>
        <path d="M19 9l-1 11"/>
        <path d="M4 9a8 8 0 0 1 16 0"/>
    </symbol>
    <symbol id="ik-petir" viewBox="0 0 24 24">
        <path d="M13 2L4 14h7l-1 8 9-12h-7z"/>
    </symbol>
</svg>


<!-- ==================================================
    HEADER
================================================== -->

<header class="header">

    <span class="bubble b1"></span>
    <span class="bubble b2"></span>
    <span class="bubble b3"></span>

    <div class="header-inner">

        <div class="welcome-area">
            <p class="small-text">Selamat datang di Sousrica</p>
            <h1>Pilih Menu Favorit Anda</h1>
            <p>Nikmati pilihan makanan dan minuman khas Sousrica.</p>

            <div class="chip-row">
                <span class="chip">
                    <svg aria-hidden="true"><use href="#ik-meja"/></svg>
                    Pesan langsung dari meja
                </span>
                <span class="chip">
                    <svg aria-hidden="true"><use href="#ik-petir"/></svg>
                    Cepat & praktis
                </span>
                <span class="chip">
                    <svg aria-hidden="true"><use href="#ik-api"/></svg>
                    Cita rasa Manado
                </span>
            </div>

            <a href="status_pesanan.php" id="headerLastOrderLink" class="last-order-link">
                <span>Cek Pesanan Terakhir: <strong id="headerLastOrderCode"></strong></span>
            </a>
        </div>

        <div class="logo-area">
            <img class="logo" src="../assets/images/Logo%20Sousrica.png" alt="Logo Sous Rica">
        </div>

        <div class="header-right">
            <div class="table-box">
                <span>Nomor Meja</span>
                <strong><?= $nomor_meja !== '—' ? 'MEJA ' . $nomor_meja : '—' ?></strong>
            </div>
        </div>

    </div>

</header>


<!-- ==================================================
    PITA TEKS BERJALAN (HANYA HIASAN)
    Isi kedua kelompok HARUS sama persis.
================================================== -->

<div class="ticker" aria-hidden="true">
    <div class="ticker-viewport">
        <div class="ticker-track">

            <!-- Kelompok 1 -->
            <div class="ticker-group">
                <span class="ticker-item">
                    <svg><use href="#ik-api"/></svg>
                    Promo AYCE <strong>Rp45.000 / Pax</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-kilau"/></svg>
                    <em>"Ngoni kanyang, Torang sanang!"</em>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-gelas"/></svg>
                    Free refill <strong>Es Teh & Air Mineral</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-sendok"/></svg>
                    Masakan khas <strong>Manado</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>
            </div>

            <!-- Kelompok 2 (salinan, supaya gerakan menyambung mulus) -->
            <div class="ticker-group">
                <span class="ticker-item">
                    <svg><use href="#ik-api"/></svg>
                    Promo AYCE <strong>Rp45.000 / Pax</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-kilau"/></svg>
                    <em>"Ngoni kanyang, Torang sanang!"</em>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-gelas"/></svg>
                    Free refill <strong>Es Teh & Air Mineral</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>

                <span class="ticker-item">
                    <svg><use href="#ik-sendok"/></svg>
                    Masakan khas <strong>Manado</strong>
                </span>
                <svg class="ticker-sep"><use href="#ik-belah"/></svg>
            </div>

        </div>
    </div>
</div>



<!-- ==================================================
    MAIN
================================================== -->

<main class="container">


    <!-- ==================================================
         DUA POSTER PROMO ELEGAN (PROMO UTAMA AYCE & EVENT)
    ================================================== -->

    <div class="promo-posters-wrapper">

        <!-- POSTER 1: PROMO UTAMA AYCE -->
        <div class="promo-poster-card poster-45k">
            <div>
                <span class="poster-badge badge-gold"> PROMO UTAMA AYCE</span>
                <h3 class="poster-title">Prasmanan Ambil Sepuasnya</h3>
                <div class="poster-price">Rp 45.000 <span style="font-size:14px; font-weight:normal; color:#fff;">/ pax</span></div>
                <p class="poster-desc">
                    Bebas pilih lauk prasmanan favorit sepuasnya + <strong>Free Refill Es Teh / Air Mineral</strong>.<br>
                    <span style="color: #ffe082; font-style: italic; font-weight: 600;">"Ngoni kanyang, Torang sanang!"</span>
                </p>
            </div>
            <button class="btn-poster-action btn-poster-gold" onclick="tambahItemOtomatis('Paket AYCE Prasmanan 45K (Makan Sepuasnya + Free Refill)', 45000)">
                 Pesan Paket 45K Sekarang
            </button>
        </div>

        <!-- POSTER 2: PROMO DADAKAN / EVENT HARI BESAR (DINAMIS DARI ADMIN) -->
        <?php
        /*
        |--------------------------------------------------------------------------
        | POSTER EVENT DINAMIS
        |--------------------------------------------------------------------------
        | Mengambil event utama (id = 1) yang dikelola melalui kelola_event.php.
        | Poster ditampilkan jika status aktif oleh admin. Jika kolom
        | tanggal_mulai / tanggal_selesai tersedia & terisi, dicek ke hari ini.
        |--------------------------------------------------------------------------
        */

        $kondisi_tanggal = "";
        $kolom_tersedia = [];
        $cek_kolom_event = mysqli_query($koneksi, "SHOW COLUMNS FROM event_promos");
        if ($cek_kolom_event) {
            while ($kol = mysqli_fetch_assoc($cek_kolom_event)) {
                $kolom_tersedia[$kol['Field']] = true;
            }
            if (!empty($kolom_tersedia['tanggal_mulai'])) {
                $kondisi_tanggal .= " AND (tanggal_mulai IS NULL OR CURDATE() >= tanggal_mulai)";
            }
            if (!empty($kolom_tersedia['tanggal_selesai'])) {
                $kondisi_tanggal .= " AND (tanggal_selesai IS NULL OR CURDATE() <= tanggal_selesai)";
            }
        }

        $query_event = mysqli_query(
            $koneksi,
            "
                SELECT *
                FROM event_promos
                WHERE id = 1
                    AND status = 'aktif'
                    $kondisi_tanggal
                LIMIT 1
            "
        );

        $event_aktif = $query_event
            ? mysqli_fetch_assoc($query_event)
            : null;

        $poster_event_file = (!empty($kolom_tersedia['poster_image']) && !empty($event_aktif['poster_image']))
            ? trim((string) $event_aktif['poster_image'])
            : '';
        $url_poster_event = $poster_event_file !== ''
            ? '../assets/images/promos/' . rawurlencode(basename($poster_event_file))
            : '';

        $menu_promo_terpilih = [];
        if (!empty($kolom_tersedia['menu_ids']) && !empty($event_aktif['menu_ids'])) {
            $id_list = [];
            foreach (explode(',', (string) $event_aktif['menu_ids']) as $raw_id) {
                $id_int = (int) trim($raw_id);
                if ($id_int > 0 && !in_array($id_int, $id_list, true)) {
                    $id_list[] = $id_int;
                }
            }
            if (count($id_list) > 0) {
                $in_clause = implode(',', $id_list);
                $q_menu_promo = mysqli_query(
                    $koneksi,
                    "SELECT id, nama_menu, harga, foto
                     FROM menus
                     WHERE id IN ($in_clause) AND status = 'aktif'
                     ORDER BY FIELD(id, $in_clause)"
                );
                if ($q_menu_promo) {
                    while ($mp = mysqli_fetch_assoc($q_menu_promo)) {
                        $menu_promo_terpilih[] = $mp;
                    }
                }
            }
        }
        ?>

        <?php if ($event_aktif): ?>
            <div class="promo-poster-card poster-event">
                <div>
                    <span class="poster-badge badge-festive">
                        <?= e($event_aktif['badge_text'] ?? 'EVENT SPESIAL') ?>
                    </span>

                    <h3 class="poster-title">
                        <?= e($event_aktif['judul_event'] ?? 'Promo Special') ?>
                    </h3>

                    <p class="poster-desc">
                        <?= e($event_aktif['deskripsi_event'] ?? '') ?>
                    </p>
                </div>

                <button
                    type="button"
                    class="btn-poster-action btn-poster-white"
                    onclick="bukaModalPromo()"
                >
                     Lihat Menu Promo
                </button>
            </div>
        <?php endif; ?>

    </div>



    <!-- ==================================================
         CATEGORY NAVIGATION
    ================================================== -->

    <nav class="category-nav">

        <div class="category-nav-inner">

            <button
                type="button"
                class="category-button active"
                data-category="semua"
                onclick="tampilkanKategori('semua', this)"
            >
                Semua
            </button>

            <?php while ($kategori = mysqli_fetch_assoc($result_kategori)): ?>
                <?php $kategori_id = (int) $kategori['id']; ?>
                <button
                    type="button"
                    class="category-button"
                    data-category="<?= $kategori_id ?>"
                    onclick="tampilkanKategori('<?= $kategori_id ?>', this)"
                >
                    <?= e($kategori['nama_kategori']) ?>
                </button>
            <?php endwhile; ?>

        </div>

    </nav>



    <!-- ==================================================
         INFO
    ================================================== -->

    <div class="info-bar">

        <div class="info-title">
            <h2>Daftar Menu</h2>
            <p>Pilih menu yang ingin Anda pesan.</p>
        </div>

        <div class="search-box">
            <input
                type="text"
                id="searchMenu"
                placeholder="Cari menu..."
                onkeyup="cariMenu()"
            >
        </div>

    </div>



    <!-- ==================================================
         SEMUA KATEGORI DARI DATABASE
    ================================================== -->

    <?php
    mysqli_data_seek($result_kategori, 0);
    ?>


    <?php while ($kategori = mysqli_fetch_assoc($result_kategori)): ?>

        <?php
        $kategori_id = (int) $kategori['id'];
        $nama_kategori = $kategori['nama_kategori'];
        $daftar_menu = $menu_per_kategori[$kategori_id] ?? [];

        $is_event_promo = (
            stripos($nama_kategori, 'hari besar') !== false ||
            stripos($nama_kategori, 'event') !== false ||
            stripos($nama_kategori, 'poster') !== false
        );
        ?>

        <section
            class="menu-section"
            data-category-section="<?= $kategori_id ?>"
        >

            <div class="section-header">

                <div class="section-title-area">

                    <div class="section-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M7 3v7"></path>
                            <path d="M5 3v4a2 2 0 0 0 4 0V3"></path>
                            <path d="M7 10v11"></path>
                            <path d="M17 3v18"></path>
                            <path d="M17 3c-2.2 1.3-3.5 3.2-3.5 5.4 0 1.6 1.1 2.8 3.5 2.8"></path>
                        </svg>
                    </div>

                    <div class="section-title">
                        <h2><?= e($nama_kategori) ?></h2>
                        <p>Pilihan <?= e($nama_kategori) ?> yang tersedia.</p>
                    </div>

                </div>

                <div class="section-count">
                    <?= count($daftar_menu) ?> Menu
                </div>

            </div>



            <?php if (count($daftar_menu) > 0): ?>

                <?php if ($is_event_promo && !empty($daftar_menu[0]['foto'])): ?>
                    <div class="promo-poster-banner">
                        <img
                            src="../assets/images/menu/<?= e($daftar_menu[0]['foto']) ?>"
                            alt="Poster Promo"
                        >
                    </div>
                <?php endif; ?>


                <div class="menu-grid">

                    <?php foreach ($daftar_menu as $menu): ?>

                        <?php
                        $menu_id = (int) $menu['id'];
                        $nama_menu = $menu['nama_menu'];
                        $harga = (float) $menu['harga'];
                        $foto = trim($menu['foto'] ?? '');

                        $is_prasmanan = (
                            stripos($nama_menu, 'prasmanan') !== false ||
                            $harga == 45000
                        );

                        $is_flash_sale = (
                            stripos($nama_menu, 'promo') !== false &&
                            !$is_prasmanan
                        ) || stripos($nama_kategori, 'promo') !== false;

                        $is_promo = $is_prasmanan || $is_flash_sale;
                        ?>

                        <div
                            class="menu-card <?= $is_promo ? 'is-promo' : '' ?>"
                            data-id="<?= $menu_id ?>"
                            data-name="<?= e(strtolower($nama_menu)) ?>"
                            data-price="<?= $harga ?>"
                        >

                            <?php if ($is_prasmanan): ?>
                                <span class="badge-promo-tag">🔥 PROMO 45K</span>
                            <?php elseif ($is_flash_sale): ?>
                                <span class="badge-flash-tag">⚡ FLASH SALE</span>
                            <?php endif; ?>

                            <div class="menu-image">
                                <?php if ($foto !== ''): ?>
                                    <img
                                        src="../assets/images/menu/<?= e($foto) ?>"
                                        alt="<?= e($nama_menu) ?>"
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                    >
                                    <span style="display:none;">Foto tidak tersedia</span>
                                <?php else: ?>
                                    <span>Foto tidak tersedia</span>
                                <?php endif; ?>
                            </div>

                            <div class="menu-info">

                                <h3 class="menu-name">
                                    <?= e($nama_menu) ?>
                                </h3>

                                <p class="menu-description">
                                    <?php if ($is_prasmanan): ?>
                                        Ambil sepuasnya + Free Refill Es Teh / Air Mineral. "Ngoni kanyang, Torang sanang!"
                                    <?php else: ?>
                                        Menu <?= e($nama_kategori) ?> dari Sousrica.
                                    <?php endif; ?>
                                </p>

                                <div class="menu-bottom">

                                    <span class="menu-price">
                                        <?= formatRupiahPHP($harga) ?>
                                    </span>

                                    <button
                                        type="button"
                                        class="btn-pilih"
                                        onclick="tambahKeKeranjang(this)"
                                    >
                                        Pilih
                                    </button>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-menu">
                    Belum ada menu aktif pada kategori ini.
                </div>

            <?php endif; ?>

        </section>

    <?php endwhile; ?>



    <!-- ==================================================
         FOOTER
    ================================================== -->

    <div class="footer">
        Sistem Informasi Manajemen Operasional Restoran Sousrica
    </div>

</main>



<!-- ==================================================
    POP-UP POSTER & MENU PROMO
================================================== -->

<?php if ($event_aktif): ?>
<div
    class="promo-modal-overlay"
    id="promoModalOverlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="promoModalTitle"
    onclick="if(event.target === this) tutupModalPromo()"
>
    <div class="promo-modal-card">
        <div class="promo-modal-head">
            <div>
                <h3 id="promoModalTitle"><?= e($event_aktif['judul_event'] ?? 'Promo Special') ?></h3>
                <p><?= e($event_aktif['badge_text'] ?? 'EVENT SPESIAL') ?></p>
            </div>
            <button
                type="button"
                class="cart-close"
                onclick="tutupModalPromo()"
                aria-label="Tutup poster promo"
            >
                ×
            </button>
        </div>

        <div class="promo-modal-body">
            <?php if ($url_poster_event !== ''): ?>
                <div class="promo-poster-preview-box">
                    <img
                        src="<?= e($url_poster_event) ?>"
                        alt="<?= e($event_aktif['judul_event'] ?? 'Poster Promo') ?>"
                    >
                </div>
            <?php endif; ?>

            <?php if (!empty($event_aktif['deskripsi_event'])): ?>
                <p class="promo-modal-desc"><?= e($event_aktif['deskripsi_event']) ?></p>
            <?php endif; ?>

            <div class="promo-menu-heading">Menu Promo</div>

            <?php if (count($menu_promo_terpilih) > 0): ?>
                <div class="promo-menu-list">
                    <?php foreach ($menu_promo_terpilih as $mp): ?>
                        <?php
                        $mp_id = (int) $mp['id'];
                        $mp_nama = $mp['nama_menu'];
                        $mp_harga = (float) $mp['harga'];
                        $mp_foto = trim($mp['foto'] ?? '');
                        ?>
                        <div class="promo-menu-item">
                            <div class="promo-menu-item-left">
                                <?php if ($mp_foto !== ''): ?>
                                    <img
                                        class="promo-menu-thumb"
                                        src="../assets/images/menu/<?= e($mp_foto) ?>"
                                        alt="<?= e($mp_nama) ?>"
                                    >
                                <?php endif; ?>
                                <div>
                                    <div class="promo-menu-name"><?= e($mp_nama) ?></div>
                                    <div class="promo-menu-price"><?= formatRupiahPHP($mp_harga) ?></div>
                                </div>
                            </div>

                            <button
                                type="button"
                                class="btn-promo-pesan"
                                onclick='pesanMenuPromo(<?= json_encode((string) $mp_id) ?>, <?= json_encode($mp_nama, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($mp_harga) ?>, this)'
                            >
                                + Pesan
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-menu">
                    Belum ada menu spesifik dipilih untuk promo ini.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>



<!-- ==================================================
    TOMBOL KE ATAS
================================================== -->

<button
    type="button"
    class="top-button"
    id="topButton"
    aria-label="Kembali ke atas"
    onclick="window.scrollTo({ top: 0, behavior: 'smooth' })"
>
    <svg viewBox="0 0 24 24">
        <path d="M12 19V5"></path>
        <path d="M5 12l7-7 7 7"></path>
    </svg>
</button>



<!-- ==================================================
    CART BUTTON
================================================== -->

<button
    type="button"
    class="cart-button"
    id="cartButton"
    onclick="bukaKeranjang()"
    aria-label="Buka pesanan"
>

    <svg
        viewBox="0 0 24 24"
        aria-hidden="true"
        style="width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round;"
    >
        <path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 1.9-1.4L21 8H6"></path>
        <circle cx="10" cy="20" r="1"></circle>
        <circle cx="18" cy="20" r="1"></circle>
    </svg>

    <span>Pesanan</span>

    <span class="cart-count" id="cartCount">0</span>

</button>



<!-- ==================================================
    CART OVERLAY
================================================== -->

<div
    class="cart-overlay"
    id="cartOverlay"
    onclick="tutupKeranjang()"
></div>



<!-- ==================================================
    CART PANEL
================================================== -->

<aside
    class="cart-panel"
    id="cartPanel"
    aria-label="Pesanan Anda"
>

    <div class="cart-header">
        <div>
            <h2>Pesanan Anda</h2>
            <p>Meja <?= $nomor_meja !== '—' ? e($nomor_meja) : '—' ?></p>
        </div>

        <button
            type="button"
            class="cart-close"
            onclick="tutupKeranjang()"
            aria-label="Tutup pesanan"
        >
            ×
        </button>
    </div>

    <div class="cart-items" id="cartItems"></div>

    <div class="cart-footer">

        <div class="cart-breakdown">
            <div class="cart-row">
                <span>Subtotal menu</span>
                <strong id="cartSubtotal">Rp0</strong>
            </div>
            <div class="cart-row">
                <span>Service charge (3%)</span>
                <strong id="cartServiceCharge">Rp0</strong>
            </div>
            <div class="cart-summary">
                <span>Total estimasi</span>
                <strong id="cartTotal">Rp0</strong>
            </div>
        </div>

        <button
            type="button"
            class="btn-kirim-pesanan"
            id="btnKirimPesanan"
            onclick="bukaKonfirmasiPesanan()"
            disabled
        >
            Pesan
        </button>

        <div class="cart-last-order" id="cartLastOrderBox">
            <a href="status_pesanan.php" id="cartLastOrderLink">Lihat Status Pesanan Terakhir</a>
        </div>

    </div>

</aside>



<!-- ==================================================
    POP-UP KONFIRMASI PESANAN (BATAL / PESAN)
================================================== -->

<div
    class="confirm-overlay"
    id="confirmOverlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="confirmTitle"
>
    <div class="confirm-modal">
        <div class="confirm-header">
            <h3 id="confirmTitle">Konfirmasi Pesanan</h3>
            <p>Pastikan pesanan dan nomor meja sudah sesuai</p>
        </div>

        <div class="confirm-body">
            <div class="confirm-summary-box">
                <div class="confirm-line">
                    <span>Nomor Meja</span>
                    <strong id="confirmMeja">-</strong>
                </div>
                <div class="confirm-line">
                    <span>Jumlah Item</span>
                    <strong id="confirmJumlahItem">0 item</strong>
                </div>
                <div class="confirm-line total">
                    <span>Total Estimasi</span>
                    <strong id="confirmTotal">Rp0</strong>
                </div>
            </div>

            <p class="confirm-note">
                Klik <strong>Pesan</strong> untuk mengirim pesanan ke dapur, atau klik <strong>Batal</strong> untuk memeriksa kembali keranjang.
            </p>
        </div>

        <div class="confirm-actions">
            <button
                type="button"
                class="btn-confirm-batal"
                id="btnBatalKonfirmasi"
                onclick="tutupKonfirmasiPesanan()"
            >
                Batal
            </button>
            <button
                type="button"
                class="btn-confirm-pesan"
                id="btnKonfirmasiPesan"
                onclick="kirimPesanan()"
            >
                Pesan
            </button>
        </div>
    </div>
</div>



<div class="toast" id="toast"></div>



<!-- ==================================================
    JAVASCRIPT
================================================== -->

<script src="../assets/js/pelanggan_menu.js"></script>

</body>
</html>