(function () {
    const timeoutMs = 30 * 60 * 1000; // 30 menit
    const heartbeatIntervalMs = 60 * 1000; // minimal 1 menit sekali
    let idleTimer = null;
    let lastHeartbeat = 0;

    function triggerAutoLogout() {
        window.location.href = "../logout.php?timeout=1";
    }

    function sendActivityHeartbeat(force) {
        const now = Date.now();
        if (!force && now - lastHeartbeat < heartbeatIntervalMs) {
            return;
        }
        lastHeartbeat = now;

        fetch(window.location.href, {
            method: "POST",
            headers: {
                "X-Session-Activity": "1"
            },
            credentials: "same-origin",
            cache: "no-store",
            keepalive: true
        })
            .then(function (response) {
                if (response.redirected && response.url.indexOf("login.php") !== -1) {
                    window.location.href = response.url;
                }
            })
            .catch(function () { });
    }

    function resetIdleTimer() {
        if (idleTimer) {
            clearTimeout(idleTimer);
        }
        idleTimer = setTimeout(triggerAutoLogout, timeoutMs);
        sendActivityHeartbeat(false);
    }

    [
        "mousemove",
        "mousedown",
        "keydown",
        "scroll",
        "touchstart",
        "click"
    ].forEach(function (eventName) {
        document.addEventListener(eventName, resetIdleTimer, { passive: true });
    });

    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) {
            sendActivityHeartbeat(true);
        }
    });

    resetIdleTimer();
})();