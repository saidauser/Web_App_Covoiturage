<div class="container">
    <nav class="eco-navbar d-flex align-items-center justify-content-between">
        
        <!-- Logo -->
        <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none text-dark fw-bold fs-5" href="/Web_App_Covoiturage/index.php">
            <span class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle" style="width: 36px; height: 36px;">
                <i class="bi bi-leaf-fill"></i>
            </span>
            <div class="lh-sm">
                <span class="d-block fw-bolder fs-5" style="letter-spacing: -0.03em;">InDrive</span>
                <span class="d-block text-secondary small" style="font-size: 0.7rem; font-weight: 600;">Covoiturage</span>
            </div>
        </a>

        <!-- Liens du centre -->
        <div class="d-none d-lg-flex align-items-center gap-1">
            <a href="/Web_App_Covoiturage/index.php" class="nav-pill-link active">Accueil</a>
            <a href="/Web_App_Covoiturage/views/passenger/search.php" class="nav-pill-link">Trajets</a>
            <a href="/Web_App_Covoiturage/views/driver/publish-ride.php" class="nav-pill-link">Offrir un trajet</a>
            <a href="#impact" class="nav-pill-link">Impact écologique</a>
            <a href="#about" class="nav-pill-link">À propos <i class="bi bi-chevron-down small"></i></a>
        </div>

        <!-- Profil & Indicateurs à droite -->
        <div class="d-flex align-items-center gap-3">
            <div class="badge-co2-navbar d-none d-md-inline-flex">
                <i class="bi bi-tree-fill text-success"></i> +12 kg CO₂ économisés
            </div>

            <!-- Cloche notifications -->
            <button class="btn btn-light position-relative rounded-circle p-2 border-0 bg-transparent">
                <i class="bi bi-bell fs-5 text-dark"></i>
                <span class="position-absolute top-1 start-100 translate-middle p-1 bg-danger border border-light rounded-circle"></span>
            </button>

            <!-- Avatar Profil -->
            <a href="/Web_App_Covoiturage/views/profile/index.php" class="text-decoration-none">
                <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=80&q=80" 
                     class="rounded-circle border border-2 border-white shadow-sm" 
                     style="width: 40px; height: 40px; object-fit: cover;" alt="Profil">
            </a>
        </div>

    </nav>
</div>