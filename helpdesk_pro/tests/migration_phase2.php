<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',DB_USER,DB_PASSWORD,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);

$pdo->exec("CREATE TABLE IF NOT EXISTS ticket_ratings (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,employee_id INT UNSIGNED NOT NULL,technician_id INT UNSIGNED NOT NULL,rating TINYINT UNSIGNED NOT NULL,comment TEXT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_ticket_rating(ticket_id),CONSTRAINT fk_rating_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,CONSTRAINT fk_rating_employee FOREIGN KEY(employee_id) REFERENCES users(id),CONSTRAINT fk_rating_technician FOREIGN KEY(technician_id) REFERENCES users(id),CONSTRAINT chk_rating CHECK(rating BETWEEN 1 AND 5)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS ticket_work_sessions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,technician_id INT UNSIGNED NOT NULL,started_at DATETIME NOT NULL,ended_at DATETIME NULL,status ENUM('running','paused','finished') NOT NULL DEFAULT 'running',elapsed_seconds INT UNSIGNED NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_running_work(ticket_id,technician_id,status),CONSTRAINT fk_work_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,CONSTRAINT fk_work_technician FOREIGN KEY(technician_id) REFERENCES users(id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS sla_settings (priority ENUM('faible','normale','élevée','urgente') PRIMARY KEY,first_response_minutes INT UNSIGNED NOT NULL,resolution_minutes INT UNSIGNED NOT NULL) ENGINE=InnoDB");
$pdo->exec("INSERT IGNORE INTO sla_settings (priority,first_response_minutes,resolution_minutes) VALUES ('faible',1440,10080),('normale',480,2880),('élevée',120,1440),('urgente',30,480)");
$pdo->exec("CREATE TABLE IF NOT EXISTS knowledge_articles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,category_id INT UNSIGNED NULL,title VARCHAR(180) NOT NULL,content TEXT NOT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,CONSTRAINT fk_article_category FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL,CONSTRAINT fk_article_author FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");

foreach ([
    'ALTER TABLE tickets ADD INDEX IF NOT EXISTS idx_tickets_deleted_status(deleted_at,status)' ,
    'ALTER TABLE tickets ADD INDEX IF NOT EXISTS idx_tickets_priority(priority)',
    'ALTER TABLE notifications ADD INDEX IF NOT EXISTS idx_notifications_user_read(user_id,is_read)',
] as $sql) {
    try { $pdo->exec($sql); } catch (PDOException $e) {}
}
echo "Migration phase 2 terminée.\n";
