<?php

require_once __DIR__ . '/../views/driver/_init.php';
require_once __DIR__ . '/../models/Driver.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Méthode HTTP non autorisée.');
}

if ($driverId < 1) {
    header('Location: ' . $base . '/views/auth/login.php', true, 303);
    exit;
}

try {
    $driverModel = new Driver();
    $driverVerified = $driverModel->isVerified($driverId);
    $stats = $driverModel->getDashboardStats($driverId);
    $upcomingRides = $driverModel->getUpcomingRides($driverId);
    $vehicles = $driverModel->getVehicles($driverId);
    $history = $driverModel->getRideHistory($driverId);
} catch (PDOException $exception) {
    error_log('Driver dashboard database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger le tableau de bord conducteur.');
} catch (RuntimeException $exception) {
    error_log('Driver dashboard error: ' . $exception->getMessage());
    http_response_code(404);
    exit('Impossible de charger le tableau de bord conducteur.');
}

require __DIR__ . '/../views/driver/dashboard.php';
