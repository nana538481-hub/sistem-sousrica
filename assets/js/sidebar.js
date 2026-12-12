document.addEventListener("DOMContentLoaded", function () {
    const sidebarToggle = document.getElementById("sidebarToggle");
    const body = document.body;

    try {
        const collapsed =
            localStorage.getItem("sidebar_collapsed") === "true" ||
            localStorage.getItem("owner_sidebar_collapsed") === "true" ||
            localStorage.getItem("sidebarCollapsed") === "1";
        if (collapsed) {
            body.classList.add("sidebar-collapsed");
        }
    } catch (e) {
        // Abaikan jika localStorage tidak tersedia.
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener("click", function () {
            body.classList.toggle("sidebar-collapsed");
            const isCollapsed = body.classList.contains("sidebar-collapsed");
            try {
                localStorage.setItem("sidebar_collapsed", isCollapsed ? "true" : "false");
                localStorage.setItem("owner_sidebar_collapsed", isCollapsed ? "true" : "false");
                localStorage.setItem("sidebarCollapsed", isCollapsed ? "1" : "0");
            } catch (e) {
                // Abaikan jika localStorage tidak tersedia.
            }
        });
    }
});
