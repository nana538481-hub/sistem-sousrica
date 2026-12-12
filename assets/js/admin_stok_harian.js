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
var addItemForm = document.getElementById('addItemForm'); if (addItemForm) addItemForm.addEventListener('submit', function(e) {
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
            const tanggalAktif = (document.body.dataset.tanggal || "");
            const statusEl = document.getElementById('autosave-status');

            document.querySelectorAll('.stock-input-pagi, .stock-input-malam').forEach(function(input) {
                input.addEventListener('change', function() {
                    const row = this.closest('tr');
                    const id = this.getAttribute('data-id');
                    const pagi = row.querySelector('.stock-input-pagi').value;
                    const malam = row.querySelector('.stock-input-malam').value;

                    const formData = new FormData();
                    formData.append('action', 'ajax_update_single');
                    formData.append('id', id);
                    formData.append('pagi', pagi);
                    formData.append('malam', malam);

                    fetch('stok_harian.php?tanggal=' + encodeURIComponent(tanggalAktif), {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'ok' && statusEl) {
                            statusEl.classList.add('show');
                            setTimeout(() => statusEl.classList.remove('show'), 2000);
                        }
                    });
                });
            });
        });
