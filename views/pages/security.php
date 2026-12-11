<?php include_once __DIR__ . '/../includes/header.php'; ?>
<div class="container py-5" style="max-width: 800px;">
    <div class="app-card p-5">
        <h2 class="fw-bold mb-4">Sécurité &amp; Code PIN d'embarquement</h2>
        <p class="text-secondary">Pour garantir une sécurité maximale à nos utilisateurs, chaque réservation génère un protocole strict de validation.</p>
        
        <div class="p-4 rounded-4 bg-light my-4 border">
            <h5 class="fw-bold text-success mb-2"><i class="bi bi-shield-lock-fill me-2"></i> Comment fonctionne le Code PIN ?</h5>
            <ol class="text-secondary mb-0 small ps-3">
                <li class="mb-2">Dès que votre réservation est confirmée, un code secret à 4 chiffres est généré sur votre billet.</li>
                <li class="mb-2">Vous montez dans le véhicule du conducteur et lui communiquez ce code <strong>verbalement</strong>.</li>
                <li>Le conducteur saisit le code sur son application : la course est validée et les fonds bloqués sont versés instantanément.</li>
            </ol>
        </div>
    </div>
</div>
<?php include_once __DIR__ . '/../includes/footer.php'; ?>