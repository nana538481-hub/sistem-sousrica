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

require_once "../config/koneksi.php";

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function kirimRespons($success, $message, $tambahan = [], $httpCode = 200)
{
    http_response_code($httpCode);
    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $tambahan),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

// ======================================================
// 1. VALIDASI LOGIN KASIR & SESSION TIMEOUT 30 MENIT
// ======================================================

if (
    !isset($_SESSION['id']) ||
    empty($_SESSION['id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
) {
    $_SESSION = [];
    session_destroy();
    kirimRespons(
        false,
        'Sesi login kasir tidak valid. Silakan login kembali.',
        ['redirect' => '../login.php'],
        401
    );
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
    kirimRespons(
        false,
        'Sesi telah berakhir karena tidak ada aktivitas selama 30 menit.',
        ['redirect' => '../login.php?timeout=1'],
        401
    );
}

$_SESSION['last_activity'] = $waktuSekarang;

// ======================================================
// 2. VALIDASI DATA PEMBAYARAN
// ======================================================

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    kirimRespons(false, 'Data pembayaran tidak valid.', [], 400);
}

$customerName = trim((string)($data['customer_name'] ?? ''));
$orderType = $data['order_type'] ?? '';
$tableNumber = trim((string)($data['table_number'] ?? ''));
$paymentMethod = strtolower(trim((string)($data['payment_method'] ?? '')));
$paymentAmount = $data['payment_amount'] ?? null;

$rawSessionId = $data['session_id'] ?? null;
if ($rawSessionId === null || $rawSessionId === '') {
    $sessionId = 0;
} else {
    $sessionId = filter_var($rawSessionId, FILTER_VALIDATE_INT);
    if ($sessionId === false || $sessionId < 0) {
        kirimRespons(false, 'ID sesi meja tidak valid.', [], 400);
    }
}

$items = $data['items'] ?? [];

if (!in_array($orderType, ['dine_in', 'takeaway'], true)) {
    kirimRespons(false, 'Jenis pesanan tidak valid.', [], 400);
}

if (!in_array($paymentMethod, ['cash', 'qris', 'transfer', 'tunai'], true)) {
    kirimRespons(false, 'Metode pembayaran tidak valid.', [], 400);
}

if ($paymentMethod === 'tunai') {
    $paymentMethod = 'cash';
}

if ($paymentMethod === 'cash') {
    if (
        !is_numeric($paymentAmount) ||
        !is_finite((float)$paymentAmount) ||
        (float)$paymentAmount <= 0
    ) {
        kirimRespons(false, 'Jumlah uang tunai tidak valid.', [], 400);
    }

    $paymentAmount = (float)$paymentAmount;
} else {
    $paymentAmount = 0.0;
}

if (!is_array($items)) {
    kirimRespons(false, 'Data keranjang pesanan tidak valid.', [], 400);
}

// ======================================================
// 3. PERSIAPAN TRANSAKSI
// ======================================================

$detailItems = [];
$subtotal = 0.0;
$sessionIdDb = null;

try {
    mysqli_begin_transaction($koneksi);

    // ==================================================
    // 4. JIKA ADA SESSION_ID AKTIF DARI MEJA
    // ==================================================

    if ($orderType === 'dine_in' && $sessionId > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id, table_number, status
             FROM table_sessions
             WHERE id = ?
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($stmt, "i", $sessionId);
        mysqli_stmt_execute($stmt);
        $session = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$session || $session['status'] !== 'open') {
            throw new Exception('Sesi meja tidak ditemukan atau sudah ditutup.');
        }

        $sessionIdDb = (int)$session['id'];
        $tableNumber = (string)$session['table_number'];

        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id
             FROM transactions
             WHERE session_id = ?
               AND status = 'pending'
             LIMIT 1
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($stmt, "i", $sessionIdDb);
        mysqli_stmt_execute($stmt);
        $pendingTransaction = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($pendingTransaction) {
            throw new Exception(
                'Masih ada transaksi pembayaran yang berstatus pending. ' .
                'Selesaikan transaksi tersebut terlebih dahulu.'
            );
        }

        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT id, status, payment_status
             FROM orders
             WHERE session_id = ?
               AND status <> 'cancelled'
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($stmt, "i", $sessionIdDb);
        mysqli_stmt_execute($stmt);
        $resultOrders = mysqli_stmt_get_result($stmt);
        $orderIds = [];

        while ($order = mysqli_fetch_assoc($resultOrders)) {
            if (!in_array($order['status'], ['ready', 'served'], true)) {
                throw new Exception('Masih ada pesanan yang belum siap.');
            }
            if ($order['payment_status'] === 'paid') {
                throw new Exception('Terdapat pesanan yang sudah lunas pada sesi ini.');
            }
            $orderIds[] = (int)$order['id'];
        }
        mysqli_stmt_close($stmt);

        if (!$orderIds) {
            throw new Exception('Tidak ada pesanan aktif pada sesi meja ini.');
        }

        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $types = str_repeat('i', count($orderIds));

        $sql = "
            SELECT
                menu_name,
                price,
                SUM(quantity) AS quantity,
                MIN(id) AS first_id
            FROM order_details
            WHERE order_id IN ($placeholders)
            GROUP BY menu_name, price
            ORDER BY first_id ASC
        ";

        $stmt = mysqli_prepare($koneksi, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$orderIds);
        mysqli_stmt_execute($stmt);
        $resultDetails = mysqli_stmt_get_result($stmt);

        while ($detail = mysqli_fetch_assoc($resultDetails)) {
            $quantity = (int)$detail['quantity'];
            $price = (float)$detail['price'];
            $lineSubtotal = $quantity * $price;

            $detailItems[] = [
                'nama' => $detail['menu_name'],
                'jumlah' => $quantity,
                'harga' => $price,
                'subtotal' => $lineSubtotal,
                'notes' => ''
            ];

            $subtotal += $lineSubtotal;
        }
        mysqli_stmt_close($stmt);

    // ==================================================
    // 5. DINE-IN LANGSUNG DARI KERANJANG ATAU TAKEAWAY
    // ==================================================

    } else {
        if ($orderType === 'dine_in') {
            if ($tableNumber === '') {
                throw new Exception('Nomor meja diperlukan untuk dine-in.');
            }
            $sessionIdDb = null;
        } else {
            $sessionIdDb = null;
            $tableNumber = 'TAKE AWAY';
        }

        if (empty($items)) {
            throw new Exception('Keranjang pesanan masih kosong.');
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new Exception('Data menu tidak valid.');
            }

            $quantity = filter_var(
                $item['jumlah'] ?? $item['quantity'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($quantity === false || $quantity <= 0) {
                throw new Exception('Jumlah pesanan tidak valid.');
            }

            $itemNotes = trim((string)($item['notes'] ?? $item['catatan'] ?? ''));

            $menuId = filter_var(
                $item['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($menuId !== false && $menuId > 0) {
                $stmt = mysqli_prepare(
                    $koneksi,
                    "SELECT id, nama_menu, harga
                     FROM menus
                     WHERE id = ?
                       AND status = 'aktif'
                     LIMIT 1
                     FOR UPDATE"
                );
                mysqli_stmt_bind_param($stmt, "i", $menuId);
                mysqli_stmt_execute($stmt);
                $menu = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$menu) {
                    throw new Exception('Menu tidak ditemukan atau sudah tidak aktif.');
                }

                $namaMenu = (string)$menu['nama_menu'];
                $price = (float)$menu['harga'];
            } else {
                $namaMenu = trim((string)($item['nama'] ?? $item['menu_name'] ?? ''));
                $priceRaw = $item['harga'] ?? $item['price'] ?? null;

                if (
                    $namaMenu === '' ||
                    !is_numeric($priceRaw) ||
                    !is_finite((float)$priceRaw) ||
                    (float)$priceRaw < 0
                ) {
                    throw new Exception('Data menu tidak valid.');
                }

                $price = (float)$priceRaw;
            }

            $lineSubtotal = $quantity * $price;

            $detailItems[] = [
                'nama' => $namaMenu,
                'jumlah' => $quantity,
                'harga' => $price,
                'subtotal' => $lineSubtotal,
                'notes' => $itemNotes
            ];

            $subtotal += $lineSubtotal;
        }
    }

    // ==================================================
    // 6. PERHITUNGAN TRANSAKSI
    // ==================================================

    if (empty($detailItems) || $subtotal <= 0) {
        throw new Exception('Detail pesanan kosong atau total pesanan tidak valid.');
    }

    $serviceCharge = round($subtotal * 0.03);
    $tax = 0.0;
    $discount = 0.0;
    $total = $subtotal + $serviceCharge + $tax - $discount;

    if ($paymentMethod === 'cash') {
        if ($paymentAmount < $total) {
            throw new Exception('Uang pembayaran masih kurang.');
        }

        $changeAmount = $paymentAmount - $total;
        $transactionStatus = 'paid';
    } else {
        $paymentAmount = $total;
        $changeAmount = 0.0;
        $transactionStatus = 'paid';
    }

    // ==================================================
    // 7. SIMPAN TRANSAKSI & DETAIL TRANSAKSI
    // ==================================================

    $transactionCode = 'TRX-' .
        date('Ymd-His') . '-' .
        strtoupper(bin2hex(random_bytes(3)));

    $sqlTransaction = "
        INSERT INTO transactions (
            session_id,
            transaction_code,
            transaction_date,
            customer_name,
            order_type,
            table_number,
            payment_method,
            subtotal,
            service_charge,
            tax,
            discount,
            total,
            payment_amount,
            change_amount,
            status
        )
        VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";

    $stmt = mysqli_prepare($koneksi, $sqlTransaction);
    mysqli_stmt_bind_param(
        $stmt,
        "isssssddddddds",
        $sessionIdDb,
        $transactionCode,
        $customerName,
        $orderType,
        $tableNumber,
        $paymentMethod,
        $subtotal,
        $serviceCharge,
        $tax,
        $discount,
        $total,
        $paymentAmount,
        $changeAmount,
        $transactionStatus
    );
    mysqli_stmt_execute($stmt);
    $transactionId = mysqli_insert_id($koneksi);
    mysqli_stmt_close($stmt);

    $stmtDetail = mysqli_prepare(
        $koneksi,
        "INSERT INTO transaction_details (
            transaction_id,
            menu_name,
            quantity,
            price,
            subtotal
        )
        VALUES (?, ?, ?, ?, ?)"
    );

    foreach ($detailItems as $detail) {
        mysqli_stmt_bind_param(
            $stmtDetail,
            "isidd",
            $transactionId,
            $detail['nama'],
            $detail['jumlah'],
            $detail['harga'],
            $detail['subtotal']
        );
        mysqli_stmt_execute($stmtDetail);
    }
    mysqli_stmt_close($stmtDetail);

    // ==================================================
    // 7B. KIRIM PESANAN BARU DARI KASIR (DINE-IN / TAKEAWAY) KE DAPUR
    // ==================================================

    $kitchenOrderCode = null;
    if ($sessionIdDb === null && in_array($orderType, ['dine_in', 'takeaway'], true)) {
        $isTakeaway = ($orderType === 'takeaway');
        $prefixKode = $isTakeaway ? 'ORD-TA-' : 'ORD-DI-';
        $kitchenOrderCode = $prefixKode .
            date('Ymd-His') . '-' .
            strtoupper(bin2hex(random_bytes(2)));

        $kitchenTableLabel = $isTakeaway ? 'TAKE AWAY' : $tableNumber;
        $kitchenStatus = 'confirmed';
        $kitchenPaymentStatus = 'paid';

        if ($isTakeaway) {
            $kitchenNotes = 'TAKE AWAY - Pesanan perlu dibungkus';
            if ($customerName !== '') {
                $kitchenNotes .= ' | Pelanggan: ' . $customerName;
            }
        } else {
            $kitchenNotes = 'DINE IN - ' . $tableNumber;
            if ($customerName !== '') {
                $kitchenNotes .= ' | Pelanggan: ' . $customerName;
            }
        }

        $sqlKitchenOrder = "
            INSERT INTO orders (
                session_id,
                order_code,
                table_number,
                order_date,
                status,
                payment_status,
                notes
            )
            VALUES (NULL, ?, ?, NOW(), ?, ?, ?)"
        ;

        $stmtKitchenOrder = mysqli_prepare($koneksi, $sqlKitchenOrder);
        mysqli_stmt_bind_param(
            $stmtKitchenOrder,
            "sssss",
            $kitchenOrderCode,
            $kitchenTableLabel,
            $kitchenStatus,
            $kitchenPaymentStatus,
            $kitchenNotes
        );
        mysqli_stmt_execute($stmtKitchenOrder);
        $kitchenOrderId = mysqli_insert_id($koneksi);
        mysqli_stmt_close($stmtKitchenOrder);

        $stmtKitchenDetail = mysqli_prepare(
            $koneksi,
            "INSERT INTO order_details (
                order_id,
                menu_name,
                quantity,
                price,
                subtotal,
                notes
            )
            VALUES (?, ?, ?, ?, ?, ?)"
        );

        foreach ($detailItems as $detail) {
            if ($detail['notes'] !== '') {
                $itemNoteText = $detail['notes'];
            } else {
                $itemNoteText = $isTakeaway ? 'TAKE AWAY - Bungkus' : '';
            }

            mysqli_stmt_bind_param(
                $stmtKitchenDetail,
                "isidds",
                $kitchenOrderId,
                $detail['nama'],
                $detail['jumlah'],
                $detail['harga'],
                $detail['subtotal'],
                $itemNoteText
            );
            mysqli_stmt_execute($stmtKitchenDetail);
        }
        mysqli_stmt_close($stmtKitchenDetail);
    }

    // ==================================================
    // 8. SELESAIKAN PESANAN JIKA BERASAL DARI SESSION_ID
    // ==================================================

    if ($sessionIdDb !== null && $sessionIdDb > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE orders
             SET status = 'served',
                 payment_status = 'paid'
             WHERE session_id = ?
               AND status <> 'cancelled'
               AND payment_status = 'unpaid'"
        );
        mysqli_stmt_bind_param($stmt, "i", $sessionIdDb);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE table_sessions
             SET status = 'closed',
                 closed_at = NOW()
             WHERE id = ?
               AND status = 'open'"
        );
        mysqli_stmt_bind_param($stmt, "i", $sessionIdDb);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    mysqli_commit($koneksi);

    $responTambahan = [
        'transaction_id' => $transactionId,
        'transaction_code' => $transactionCode,
        'status' => $transactionStatus,
        'total' => $total,
        'change_amount' => $changeAmount
    ];

    if ($kitchenOrderCode !== null) {
        $responTambahan['kitchen_order_code'] = $kitchenOrderCode;
        $responTambahan['kitchen_status'] = 'confirmed';
    }

    kirimRespons(
        true,
        'Transaksi berhasil disimpan.',
        $responTambahan
    );

} catch (Throwable $e) {
    try {
        mysqli_rollback($koneksi);
    } catch (Throwable $rollbackError) {
        // Abaikan error rollback
    }

    if ($e instanceof Exception && !($e instanceof mysqli_sql_exception)) {
        kirimRespons(false, $e->getMessage(), [], 400);
    }

    error_log('Error proses_pembayaran.php: ' . $e->getMessage());

    kirimRespons(
        false,
        'Terjadi kesalahan saat memproses pembayaran. Silakan coba kembali.',
        [],
        500
    );
}
?>
