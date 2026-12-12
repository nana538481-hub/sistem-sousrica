function toggleCategoryInput(selectObj) {
            var customCatInput = document.getElementById('custom_category_wrapper');
            if (selectObj.value === 'NEW') {
                customCatInput.style.display = 'block';
                document.getElementById('custom_category').required = true;
            } else {
                customCatInput.style.display = 'none';
                document.getElementById('custom_category').required = false;
            }
        }

document.addEventListener('DOMContentLoaded', function() {
var addWeeklyForm = document.getElementById('addWeeklyForm'); if (addWeeklyForm) addWeeklyForm.addEventListener('submit', function(e) {
                    var select = document.getElementById('category_select');
                    var finalCategoryInput = document.getElementById('final_category');
                    if (select.value === 'NEW') {
                        var customVal = document.getElementById('custom_category').value.trim();
                        if (customVal === '') {
                            alert('Silakan isi nama kategori baru!');
                            e.preventDefault();
                            return;
                        }
                        finalCategoryInput.value = customVal.toUpperCase();
                    } else {
                        finalCategoryInput.value = select.value;
                    }
                });
});

document.addEventListener('DOMContentLoaded', function() {
            const weekStart = document.body.dataset.weekStart || '';
            const statusEl = document.getElementById('autosave-status');

            function formatNum(val) {
                const rounded = Math.round(val * 100) / 100;
                return rounded === 0 ? '' : rounded;
            }

            function saveRow(row) {
                const cells = [];
                for (let d = 1; d <= 7; d++) {
                    const inEl    = row.querySelector('.wk-in[data-day="' + d + '"]');
                    const outEl   = row.querySelector('.wk-out[data-day="' + d + '"]');
                    const totalEl = row.querySelector('.wk-total[data-day="' + d + '"]');
                    if (inEl && outEl && totalEl) {
                        cells.push({
                            id: totalEl.getAttribute('data-id'),
                            in_qty: parseFloat(inEl.value || '0') || 0,
                            out_qty: parseFloat(outEl.value || '0') || 0,
                            total_qty: parseFloat(totalEl.value || '0') || 0
                        });
                    }
                }

                const formData = new FormData();
                formData.append('action', 'ajax_update_row');
                formData.append('cells', JSON.stringify(cells));

                fetch('stok_mingguan.php?week_start=' + encodeURIComponent(weekStart), {
                    method: 'POST',
                    body: formData
                })
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    if (data.status === 'ok' && statusEl) {
                        statusEl.classList.add('show');
                        setTimeout(function() { statusEl.classList.remove('show'); }, 2000);
                    }
                })
                .catch(function(err) {
                    console.error('Gagal menyimpan otomatis:', err);
                });
            }

            function recalculateFromDay(row, startDay) {
                for (let d = startDay; d <= 7; d++) {
                    const inInput    = row.querySelector('.wk-in[data-day="' + d + '"]');
                    const outInput   = row.querySelector('.wk-out[data-day="' + d + '"]');
                    const totalInput = row.querySelector('.wk-total[data-day="' + d + '"]');

                    if (!inInput || !outInput || !totalInput) {
                        continue;
                    }

                    let inVal  = parseFloat(inInput.value || '0') || 0;
                    const outVal = parseFloat(outInput.value || '0') || 0;

                    if (d > 1 && inVal === 0) {
                        const prevTotalInput = row.querySelector('.wk-total[data-day="' + (d - 1) + '"]');
                        const prevTotal = prevTotalInput ? (parseFloat(prevTotalInput.value || '0') || 0) : 0;
                        inVal = prevTotal;
                        if (inVal > 0) {
                            inInput.value = formatNum(inVal);
                        }
                    }

                    const calcTotal = Math.max(0, inVal - outVal);
                    totalInput.value = formatNum(calcTotal);
                }
            }

            document.querySelectorAll('.wk-input').forEach(function(input) {
                input.addEventListener('change', function() {
                    const row = this.closest('tr');
                    const day = parseInt(this.getAttribute('data-day'), 10);

                    if (!row) {
                        return;
                    }

                    recalculateFromDay(row, day);
                    saveRow(row);
                });
            });
        });
