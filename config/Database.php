<?php
/**
 * Classe Database - Design Pattern Singleton PDO
 * Assure une instance unique de connexion sécurisée à la base de données.
 */
class Database {
    private static ?PDO $instance = null;
    
    private const DB_HOST = 'localhost';
    private const DB_NAME = 'covoiturage_db';
    private const DB_USER = 'root';
    private const DB_PASS = ''; // Vide par défaut sous XAMPP

    // Empêcher l'instanciation directe
    private function __construct() {}
    // Empêcher le clonage
    private function __clone() {}

    /**
     * Récupère l'instance unique PDO
     * @return PDO
     */
    public static function getInstance(): PDO {
        if (self::$instance === null) {
            try {
                $dsn = "mysql:host=" . self::DB_HOST . ";dbname=" . self::DB_NAME . ";charset=utf8mb4";
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false, // Sécurité anti-injections SQL
                ];
                self::$instance = new PDO($dsn, self::DB_USER, self::DB_PASS, $options);
            } catch (PDOException $e) {
                die("Erreur critique de connexion BDD : " . $e->getMessage());
            }
        }
        return self::$instance;
    }
}