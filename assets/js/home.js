document.addEventListener('DOMContentLoaded', () => {
    const themeButton = document.getElementById('themeButton');
    
    if (themeButton) {
        // Vérifier si le mode sombre était déjà activé dans le navigateur
        if (localStorage.getItem('theme') === 'dark') {
            document.body.classList.add('dark-mode');
            themeButton.innerHTML = '<i class="bi bi-sun-fill"></i>';
        }

        themeButton.addEventListener('click', () => {
            document.body.classList.toggle('dark-mode');
            
            const isDarkMode = document.body.classList.contains('dark-mode');
            if (isDarkMode) {
                localStorage.setItem('theme', 'dark');
                themeButton.innerHTML = '<i class="bi bi-sun-fill"></i>';
            } else {
                localStorage.setItem('theme', 'light');
                themeButton.innerHTML = '<i class="bi bi-moon-stars"></i>';
            }
        });
    }
});