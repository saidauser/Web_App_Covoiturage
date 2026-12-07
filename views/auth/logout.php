<?php

require_once __DIR__ . '/../../controllers/AuthController.php';

$authController = new AuthController();
$authController->logout('/Web_App_Covoiturage/views/auth/login.php');