document.addEventListener('DOMContentLoaded', () => {
    const dashboardData = window.ADMIN_DASHBOARD_DATA || {};

    if (typeof Chart === 'undefined') {
        return;
    }

    Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
    Chart.defaults.color = '#718078';

    const ridesCtx = document.getElementById('ridesChart');
    if (ridesCtx) {
        new Chart(ridesCtx, {
            type: 'line',
            data: {
                labels: Array.isArray(dashboardData.ridesLabels) ? dashboardData.ridesLabels : [],
                datasets: [{
                    label: 'Trajets publiés',
                    data: Array.isArray(dashboardData.ridesCounts) ? dashboardData.ridesCounts : [],
                    borderColor: '#087443',
                    backgroundColor: 'rgba(8, 116, 67, 0.14)',
                    pointBackgroundColor: '#087443',
                    tension: 0.35,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
    }

    const vehiclesCtx = document.getElementById('vehiclesChart');
    if (vehiclesCtx) {
        new Chart(vehiclesCtx, {
            type: 'doughnut',
            data: {
                labels: ['Voitures', 'Motos'],
                datasets: [{
                    data: [
                        Number(dashboardData.voiture ?? 0),
                        Number(dashboardData.moto ?? 0)
                    ],
                    backgroundColor: ['#087443', '#9bdd38'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true
            }
        });
    }

    const paymentsCtx = document.getElementById('paymentsChart');
    if (paymentsCtx) {
        new Chart(paymentsCtx, {
            type: 'bar',
            data: {
                labels: ['Bloqué', 'Versé au conducteur', 'Remboursé'],
                datasets: [{
                    label: 'Montant (DH)',
                    data: [
                        Number(dashboardData.paymentBlocked ?? 0),
                        Number(dashboardData.paymentReleased ?? 0),
                        Number(dashboardData.paymentRefunded ?? 0)
                    ],
                    backgroundColor: ['#9bdd38', '#087443', '#15251d'],
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
});