
document.addEventListener('DOMContentLoaded', function () {

    // Empêcher les dates passées
    const dateInput = document.getElementById('date');
    document.getElementById('px-filter-reset')?.addEventListener('click', () => {
    document.querySelectorAll('.px-filter-menu input[type="checkbox"]').forEach(c => c.checked = false);
    document.getElementById('f-bagage').value = '';
});
    if (dateInput) {
        const now = new Date();
        const today = new Date(
            now.getTime() - now.getTimezoneOffset() * 60000
        ).toISOString().split('T')[0];

        dateInput.min = today;
    }

    // Mode sombre
    const themeButton = document.getElementById('themeButton');

    if (themeButton) {
        themeButton.addEventListener('click', function () {

            document.body.classList.toggle('dark-mode');

            const dark = document.body.classList.contains('dark-mode');

            themeButton.innerHTML = dark
                ? '<i class="bi bi-sun"></i>'
                : '<i class="bi bi-moon-stars"></i>';

            themeButton.setAttribute(
                'aria-label',
                dark ? 'Activer le thème clair' : 'Activer le thème sombre'
            );
        });
    }

});
