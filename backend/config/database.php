<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$host = 'localhost';
$dbname = 'ccs_sitin_monitoring';
$username = 'root';
$password = '';

try {
    // Connect without selecting a database first so we can create it if missing
    $pdoInit = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password);
    $pdoInit->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdoInit->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    unset($pdoInit);

    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // ── users table (core table — must exist before all others) ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'users'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_number VARCHAR(20) NOT NULL UNIQUE,
            last_name VARCHAR(80) NOT NULL,
            first_name VARCHAR(80) NOT NULL,
            middle_name VARCHAR(80) DEFAULT '',
            course VARCHAR(20) NOT NULL,
            year_level TINYINT NOT NULL DEFAULT 1,
            email VARCHAR(150) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            remaining_sessions INT NOT NULL DEFAULT 30,
            reward_points INT NOT NULL DEFAULT 0,
            address VARCHAR(255) DEFAULT '',
            role ENUM('student','admin') NOT NULL DEFAULT 'student',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── sitin_sessions table (critical — was completely missing) ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'sitin_sessions'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE sitin_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            lab_room VARCHAR(50) NOT NULL,
            purpose VARCHAR(255) NOT NULL,
            status ENUM('active','completed') NOT NULL DEFAULT 'active',
            time_in TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            time_out TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_status (status),
            INDEX idx_user_id (user_id),
            INDEX idx_time_in (time_in)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── Add remaining_sessions column if missing (upgrade path) ──
    $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = :schema AND table_name = 'users' AND column_name = 'remaining_sessions'");
    $columnCheck->execute([':schema' => $dbname]);
    if ((int)$columnCheck->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE users ADD COLUMN remaining_sessions INT NOT NULL DEFAULT 30 AFTER password_hash");
    }

    // ── Add reward_points column if missing (upgrade path) ──
    $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = :schema AND table_name = 'users' AND column_name = 'reward_points'");
    $columnCheck->execute([':schema' => $dbname]);
    if ((int)$columnCheck->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE users ADD COLUMN reward_points INT NOT NULL DEFAULT 0 AFTER remaining_sessions");
    }

    // ── reservations table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'reservations'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE reservations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            lab_room VARCHAR(50) NOT NULL,
            purpose VARCHAR(255) NOT NULL,
            preferred_date DATE DEFAULT NULL,
            preferred_time TIME DEFAULT NULL,
            status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_id (user_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── reward_events table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'reward_events'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE reward_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            source_type VARCHAR(20) NOT NULL DEFAULT 'sitin',
            source_id INT DEFAULT NULL,
            points INT NOT NULL,
            description VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── Fix: was incorrectly running ALTER every request (> 0 instead of === 0) ──
    $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = :schema AND table_name = 'reward_events' AND column_name = 'source_type'");
    $columnCheck->execute([':schema' => $dbname]);
    if ((int)$columnCheck->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE reward_events ADD COLUMN source_type VARCHAR(20) NOT NULL DEFAULT 'sitin'");
    }

    // ── announcements table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'announcements'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE announcements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            body TEXT NOT NULL,
            audience ENUM('student', 'admin', 'all') NOT NULL DEFAULT 'student',
            posted_by VARCHAR(100) NOT NULL DEFAULT 'CCS Admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_audience (audience)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── feedback_entries table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'feedback_entries'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE feedback_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            subject VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            status ENUM('new', 'reviewed') NOT NULL DEFAULT 'new',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_id (user_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── system_settings table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'system_settings'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE system_settings (
            setting_key VARCHAR(50) PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("INSERT INTO system_settings (setting_key, setting_value) VALUES ('reservations_enabled', '1')");
    }

    // ── pc_statuses table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'pc_statuses'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE pc_statuses (
            pc_id VARCHAR(10) PRIMARY KEY,
            status ENUM('available','maintenance','out_of_order') NOT NULL DEFAULT 'available',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Pre-populate all 50 PCs as available
        $insertPcs = $pdo->prepare("INSERT IGNORE INTO pc_statuses (pc_id, status) VALUES (:pc_id, 'available')");
        for ($i = 1; $i <= 50; $i++) {
            $insertPcs->execute([':pc_id' => 'S' . $i]);
        }
    } else {
        // Ensure all 50 PCs exist in the table (for upgrades)
        $insertPcs = $pdo->prepare("INSERT IGNORE INTO pc_statuses (pc_id, status) VALUES (:pc_id, 'available')");
        for ($i = 1; $i <= 50; $i++) {
            $insertPcs->execute([':pc_id' => 'S' . $i]);
        }
    }

    // ── lab_software table ──
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = 'lab_software'");
    $tableCheck->execute([':schema' => $dbname]);
    if ((int)$tableCheck->fetchColumn() === 0) {
        $pdo->exec("CREATE TABLE lab_software (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lab_room VARCHAR(50) NOT NULL,
            software_name VARCHAR(150) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_lab_room (lab_room)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database setup failed: ' . $e->getMessage()]);
    exit();
}
