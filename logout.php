<?php
// Batas waktu sesi: 30 menit tanpa aktivitas.
$batas_waktu_inaktif = 30 * 60;

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.gc_maxlifetime", (string)$batas_waktu_inaktif);

    $parameter_cookie = session_get_cookie_params();

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => $parameter_cookie["path"] ?: "/",
        "domain" => $parameter_cookie["domain"],
        "secure" => (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

// Hapus seluruh data sesi.
$_SESSION = [];

// Hapus cookie sesi jika menggunakan cookie.
if (ini_get("session.use_cookies")) {
    $parameter_cookie = session_get_cookie_params();
    $waktu_kedaluwarsa = time() - 42000;

    setcookie(session_name(), "", [
        "expires" => $waktu_kedaluwarsa,
        "path" => $parameter_cookie["path"] ?: "/",
        "domain" => $parameter_cookie["domain"],
        "secure" => (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    // Fallback kompatibilitas cookie untuk beberapa versi/lingkungan PHP.
    setcookie(
        session_name(),
        "",
        $waktu_kedaluwarsa,
        $parameter_cookie["path"] ?: "/",
        $parameter_cookie["domain"],
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        true
    );
}

session_destroy();

$redirect = "login.php";
if (isset($_GET["timeout"]) && $_GET["timeout"] === "1") {
    $redirect .= "?timeout=1";
}

header("Location: " . $redirect);
exit;
?>