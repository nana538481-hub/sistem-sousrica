document.addEventListener('DOMContentLoaded', function() {
const filterButtons = document.querySelectorAll("#statusFilterGroup .filter-btn");
    const searchInput = document.getElementById("searchInput");
    const tableRows = document.querySelectorAll("#transaksiTable tbody tr[data-status]");
    const noMatchRow = document.getElementById("noMatchRow");

    let activeStatus = "all";

    function applyTableFilters() {
        const keyword = searchInput ? searchInput.value.toLowerCase().trim() : "";
        let visibleCount = 0;

        tableRows.forEach(function (row) {
            const rowStatus = row.getAttribute("data-status") || "";
            const rowText = row.textContent.toLowerCase();

            const matchStatus = (activeStatus === "all" || rowStatus === activeStatus);
            const matchSearch = (keyword === "" || rowText.includes(keyword));

            if (matchStatus && matchSearch) {
                row.style.display = "";
                visibleCount++;
            } else {
                row.style.display = "none";
            }
        });

        if (noMatchRow) {
            noMatchRow.style.display = (visibleCount === 0 && tableRows.length > 0) ? "" : "none";
        }
    }

    filterButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            filterButtons.forEach(function (b) { b.classList.remove("active"); });
            btn.classList.add("active");
            activeStatus = btn.getAttribute("data-filter") || "all";
            applyTableFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener("input", applyTableFilters);
    }

    /* =========================
       MODAL AJAX DETAIL TRANSAKSI
    ========================= */

    const detailOverlay = document.getElementById("detailModalOverlay");
    const detailContent = document.getElementById("detailModalContent");

    function closeDetailModal() {
        if (!detailOverlay) return;
        detailOverlay.classList.remove("is-open");
        detailOverlay.setAttribute("aria-hidden", "true");
        if (detailContent) {
            detailContent.innerHTML = "";
        }
    }

    document.querySelectorAll(".detail-link[data-id]").forEach(function (link) {
        link.addEventListener("click", function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
                return;
            }
            const id = link.getAttribute("data-id");
            if (!id || !detailOverlay || !detailContent) return;

            e.preventDefault();
            detailOverlay.classList.add("is-open");
            detailOverlay.setAttribute("aria-hidden", "false");
            detailContent.innerHTML = '<div class="sr-modal-card"><div class="sr-modal-body"><p>Memuat detail transaksi...</p></div></div>';

            fetch("detail_transaksi.php?id=" + encodeURIComponent(id) + "&modal=1")
                .then(function (res) {
                    if (!res.ok) throw new Error("Gagal memuat");
                    return res.text();
                })
                .then(function (html) {
                    detailContent.innerHTML = html;
                    detailContent.querySelectorAll("[data-close-modal]").forEach(function (btn) {
                        btn.addEventListener("click", closeDetailModal);
                    });
                })
                .catch(function () {
                    window.location.href = link.getAttribute("href");
                });
        });
    });

    if (detailOverlay) {
        detailOverlay.addEventListener("click", function (e) {
            if (e.target === detailOverlay) {
                closeDetailModal();
            }
        });
    }

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && detailOverlay && detailOverlay.classList.contains("is-open")) {
            closeDetailModal();
        }
    });
});
