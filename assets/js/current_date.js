document.addEventListener("DOMContentLoaded", function () {
    const currentDateEl = document.getElementById("current-date");
    if (currentDateEl) {
        const today = new Date();
        const options = {
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric"
        };
        currentDateEl.textContent = today.toLocaleDateString("id-ID", options);
    }
});
