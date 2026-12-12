function tambahMenu() {
    const tbody = document.getElementById("orderItems");
    if (!tbody) {
        return;
    }

    const row = document.createElement("tr");
    row.className = "order-row";

    row.innerHTML = `
        <td>
            <input
                type="text"
                name="menu_name[]"
                placeholder="Nama menu"
            >
        </td>

        <td>
            <input
                type="number"
                name="quantity[]"
                value="1"
                min="1"
            >
        </td>

        <td>
            <input
                type="number"
                name="price[]"
                placeholder="0"
                min="0"
            >
        </td>

        <td>
            Rp0
        </td>

        <td>
            <button
                type="button"
                class="btn-remove"
                onclick="hapusBaris(this)"
            >
                Hapus
            </button>
        </td>
    `;

    tbody.appendChild(row);
}

function hapusBaris(button) {
    const tbody = document.getElementById("orderItems");
    if (!tbody) {
        return;
    }

    if (tbody.rows.length > 1) {
        const row = button.closest("tr");
        if (row) {
            row.remove();
        }
    }
}
