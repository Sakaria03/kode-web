<?php


define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'gkkd_absensi');
define('DB_CHARSET', 'utf8mb4');

define('MQTT_BROKER',      'localhost');   
define('MQTT_PORT',        1883);         


define('MQTT_WS_PORT',     9001);          
define('MQTT_TOPIC_RFID',   'gkkd/rfid/scan');
define('MQTT_TOPIC_STATUS', 'gkkd/rfid/status');
define('MQTT_TOPIC_SYNC',   'gkkd/rfid/sync');
define('MQTT_CLIENT_ID',    'gkkd_web_' . uniqid());

function getMQTTBrokerForBrowser(): string {
    
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = explode(':', $host)[0]; 
    return $host; 
}

define('APP_NAME',        'GKKD Timika - Sistem Absensi');
define('APP_VERSION',     '1.0.0');
define('SESSION_TIMEOUT', 3600); 
date_default_timezone_set('Asia/Jayapura');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die(json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $e->getMessage()]));
        }
    }
    return $pdo;
}

function requireLogin(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!isset($_SESSION['admin_id'])) {
        header('Location: index.php');
        exit;
    }
}

function jsonResponse(array $data): void {
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function clean(string $str): string {
    return htmlspecialchars(strip_tags(trim($str)), ENT_QUOTES, 'UTF-8');
}
?>