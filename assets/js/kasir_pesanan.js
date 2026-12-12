// --- SCRIPT TOGGLE SIDEBAR (BUKA / TUTUP) & PENYIMPANAN LOCALSTORAGE ---
    const body = document.body;
    let currentFilter = 'all';
    let isSubmittingAction = false;
    let isPolling = false;
    let lastRenderedOrdersHtml = '';

    // --- MODAL KONFIRMASI BATALKAN PESANAN ---
    function bukaModalBatal(orderId, orderCode, tableNumber, totalText) {
        const backdrop = document.getElementById('cancelModalBackdrop');
        const inputId = document.getElementById('cancelModalOrderId');
        const codeEl = document.getElementById('cancelModalCode');
        const tableEl = document.getElementById('cancelModalTable');
        const totalEl = document.getElementById('cancelModalTotal');
        const btnSubmit = document.getElementById('btnKonfirmasiBatalSubmit');
        const btnKeep = document.getElementById('btnTutupModalBatal');

        if (!backdrop || !inputId) return;

        inputId.value = String(orderId);
        codeEl.textContent = orderCode || '-';
        tableEl.textContent = tableNumber ? ('Meja ' + tableNumber) : '-';
        totalEl.textContent = totalText || 'Rp 0';

        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Ya, Batalkan';
        }
        if (btnKeep) {
            btnKeep.disabled = false;
        }

        isSubmittingAction = true;
        backdrop.classList.add('show');
    }

    function tutupModalBatal() {
        const backdrop = document.getElementById('cancelModalBackdrop');
        const inputId = document.getElementById('cancelModalOrderId');
        if (backdrop) {
            backdrop.classList.remove('show');
        }
        if (inputId) {
            inputId.value = '';
        }
        isSubmittingAction = false;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const backdrop = document.getElementById('cancelModalBackdrop');
        const cancelForm = document.getElementById('cancelOrderForm');

        if (backdrop) {
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) {
                    tutupModalBatal();
                }
            });
        }

        if (cancelForm) {
            cancelForm.addEventListener('submit', function () {
                isSubmittingAction = true;
                const btnSubmit = document.getElementById('btnKonfirmasiBatalSubmit');
                const btnKeep = document.getElementById('btnTutupModalBatal');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.textContent = 'Membatalkan...';
                }
                if (btnKeep) {
                    btnKeep.disabled = true;
                }
            });
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const backdrop = document.getElementById('cancelModalBackdrop');
            if (backdrop && backdrop.classList.contains('show')) {
                tutupModalBatal();
            }
        }
    });

    // --- FILTER CEPAT KARTU PESANAN BERDASARKAN STATUS ---
    function filterOrders(statusFilter) {
        currentFilter = statusFilter || 'all';
        const cards = document.querySelectorAll('.order-card');
        const tabs = document.querySelectorAll('.filter-tab');
        const summaryCards = document.querySelectorAll('.summary-card');

        tabs.forEach(tab => {
            tab.classList.toggle('active', tab.getAttribute('data-filter') === currentFilter);
        });

        summaryCards.forEach(sc => {
            sc.classList.toggle('active-filter', sc.getAttribute('data-status-card') === currentFilter);
        });

        cards.forEach(card => {
            if (currentFilter === 'all' || card.getAttribute('data-status') === currentFilter) {
                card.style.display = 'flex';
                card.style.flexDirection = 'column';
            } else {
                card.style.display = 'none';
            }
        });
    }

    // --- PERBARUI ANGKA SUMMARY & TAB FILTER ---
    function updateSummaryAndTabs(counts) {
        if (!counts) return;

        const mapIds = {
            pending: 'countPending',
            confirmed: 'countConfirmed',
            processing: 'countProcessing',
            ready: 'countReady',
            served: 'countServed',
            cancelled: 'countCancelled'
        };

        Object.keys(mapIds).forEach(key => {
            const el = document.getElementById(mapIds[key]);
            if (el && typeof counts[key] !== 'undefined') {
                el.textContent = String(counts[key]);
            }
        });

        const totalBadge = document.getElementById('totalPesananBadge');
        if (totalBadge && typeof counts.all !== 'undefined') {
            totalBadge.textContent = String(counts.all);
        }

        const labelMap = {
            all: 'Semua',
            pending: 'Menunggu',
            confirmed: 'Dikonfirmasi',
            processing: 'Diproses',
            ready: 'Siap',
            served: 'Selesai',
            cancelled: 'Dibatalkan'
        };

        document.querySelectorAll('#filterTabs .filter-tab').forEach(tab => {
            const filterKey = tab.getAttribute('data-filter');
            if (filterKey && labelMap[filterKey] && typeof counts[filterKey] !== 'undefined') {
                tab.textContent = `${labelMap[filterKey]} (${counts[filterKey]})`;
            }
        });
    }

    // --- CEK APAKAH KASIR SEDANG MELAKUKAN AKSI / INTERAKSI AKTIF ---
    function hasOpenMenuOrDropdown() {
        const cancelBackdrop = document.getElementById('cancelModalBackdrop');
        if (cancelBackdrop && cancelBackdrop.classList.contains('show')) {
            return true;
        }

        const activeEl = document.activeElement;
        if (!activeEl) return false;
        const tag = activeEl.tagName.toLowerCase();
        if (tag === 'select' || tag === 'input' || tag === 'textarea') {
            return true;
        }
        if (activeEl.getAttribute('aria-expanded') === 'true') {
            return true;
        }
        return false;
    }

    // Tandai ketika kasir sedang menekan / submit tombol aksi
    document.addEventListener('pointerdown', function (e) {
        if (e.target.closest('.order-action button, .order-action form, .filter-tab, .summary-card, .cancel-modal-card')) {
            isSubmittingAction = true;
        }
    });

    document.addEventListener('pointerup', function () {
        const cancelBackdrop = document.getElementById('cancelModalBackdrop');
        if (cancelBackdrop && cancelBackdrop.classList.contains('show')) {
            return;
        }
        setTimeout(function () {
            isSubmittingAction = false;
        }, 400);
    });

    document.addEventListener('submit', function () {
        isSubmittingAction = true;
    });

    // --- POLLING SETIAP 5 DETIK ---
    function pollOrdersState() {
        if (isPolling || isSubmittingAction || hasOpenMenuOrDropdown()) {
            return;
        }

        isPolling = true;
        const pollUrl = new URL(window.location.href);
        pollUrl.searchParams.set('ajax', '1');
        pollUrl.searchParams.set('_t', String(Date.now()));

        fetch(pollUrl.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json'
            }
        })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('Gagal memuat data terbaru');
            }
            return response.json();
        })
        .then(function (data) {
            if (!data || !data.success) {
                return;
            }
            if (isSubmittingAction || hasOpenMenuOrDropdown()) {
                return;
            }

            updateSummaryAndTabs(data.counts);

            const orderListEl = document.getElementById('orderList');
            if (orderListEl && typeof data.html === 'string' && data.html !== lastRenderedOrdersHtml) {
                orderListEl.innerHTML = data.html;
                lastRenderedOrdersHtml = data.html;
            }

            filterOrders(currentFilter);
        })
        .catch(function () {
            // Abaikan error jaringan sementara agar tidak mengganggu tampilan kasir
        })
        .finally(function () {
            isPolling = false;
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const orderListEl = document.getElementById('orderList');
        if (orderListEl) {
            lastRenderedOrdersHtml = orderListEl.innerHTML;
        }
        filterOrders('all');
        setInterval(pollOrdersState, 5000);
    });
