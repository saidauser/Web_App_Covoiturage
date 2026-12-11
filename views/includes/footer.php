</main>

<!-- FOOTER OFFICIEL MINIMALISTE -->
<footer class="mt-auto py-4 border-top" style="border-color: rgba(18, 18, 18, 0.08) !important; background: transparent;">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center align-items-start gap-3">
            
            <!-- GAUCHE : Logo & Copyright -->
            <div class="d-flex align-items-center gap-3">
                <div class="d-inline-flex align-items-center justify-content-center text-white shadow-sm" 
                     style="width: 42px; height: 42px; background-color: #10723a; border-radius: 12px;">
                    <svg width="20" height="20" viewBox="0 0 16 16" fill="#ffffff" xmlns="http://www.w3.org/2000/svg">
                        <path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/>
                    </svg>
                </div>
                <div class="d-flex flex-column">
                    <span class="fw-bolder text-dark fs-6 lh-1" style="letter-spacing: -0.02em;">InDrive</span>
                    <span class="text-secondary fw-semibold" style="font-size: 0.75rem;">Covoiturage</span>
                    <span class="text-muted mt-1" style="font-size: 0.75rem;">&copy; <?= date('Y') ?> inDrive. Tous droits réservés.</span>
                </div>
            </div>

            <!-- DROITE : Liens vers les pages d'information -->
            <div class="d-flex align-items-center gap-4" style="font-size: 0.85rem;">
                <a href="/Web_App_Covoiturage/views/pages/terms.php" class="text-secondary text-decoration-none footer-link">Conditions d'utilisation</a>
                <a href="/Web_App_Covoiturage/views/pages/privacy.php" class="text-secondary text-decoration-none footer-link">Politique de confidentialité</a>
                <a href="/Web_App_Covoiturage/views/pages/security.php" class="text-secondary text-decoration-none footer-link">Sécurité &amp; PIN</a>
                <a href="/Web_App_Covoiturage/views/pages/help.php" class="text-secondary text-decoration-none footer-link">Aide &amp; FAQ</a>
            </div>

        </div>
    </div>
</footer>

<style>
.footer-link {
    transition: color 0.2s;
}
.footer-link:hover {
    color: #121212 !important;
}
/* Supprime la boîte noire de sélection moche du navigateur */
.footer-link:focus, .footer-link:active {
    outline: none !important;
    box-shadow: none !important;
}
</style>

<!-- SCRIPTS GLOBAUX -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</body>
</html>