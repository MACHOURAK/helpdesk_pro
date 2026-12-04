CREATE DATABASE IF NOT EXISTS helpdesk_pro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE helpdesk_pro;
CREATE TABLE users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password VARCHAR(255) NOT NULL,role ENUM('employe','technician','admin') NOT NULL DEFAULT 'employe',is_active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL UNIQUE,description TEXT NULL) ENGINE=InnoDB;
CREATE TABLE tickets (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,title VARCHAR(180) NOT NULL,description TEXT NOT NULL,priority ENUM('faible','normale','élevée','urgente') NOT NULL DEFAULT 'normale',status ENUM('ouvert','en_cours','en_attente','resolu','annule') NOT NULL DEFAULT 'ouvert',user_id INT UNSIGNED NOT NULL,technician_id INT UNSIGNED NULL,category_id INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,deleted_at DATETIME NULL,CONSTRAINT fk_ticket_user FOREIGN KEY(user_id) REFERENCES users(id),CONSTRAINT fk_ticket_tech FOREIGN KEY(technician_id) REFERENCES users(id) ON DELETE SET NULL,CONSTRAINT fk_ticket_category FOREIGN KEY(category_id) REFERENCES categories(id)) ENGINE=InnoDB;
CREATE TABLE comments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,content TEXT NOT NULL,is_internal TINYINT(1) NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE ticket_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,old_status VARCHAR(30),new_status VARCHAR(30),action VARCHAR(100) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB;
INSERT INTO users (name,email,password,role) VALUES ('Administrateur','admin@helpdesk.local','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC6W8j9R1GJ6QhJ9bT2','admin'),('Technicien Démo','tech@helpdesk.local','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC6W8j9R1GJ6QhJ9bT2','technician'),('Employé Démo','employee@helpdesk.local','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC6W8j9R1GJ6QhJ9bT2','employe');
INSERT INTO categories (name,description) VALUES ('Matériel','Ordinateurs et périphériques'),('Logiciel','Applications et systèmes'),('Réseau','Connexion et accès');
INSERT INTO tickets (title,description,priority,user_id,technician_id,category_id) VALUES ('Ordinateur lent','Le démarrage prend plusieurs minutes.','normale',3,2,1),('Accès VPN impossible','La connexion VPN échoue depuis ce matin.','urgente',3,NULL,3);

CREATE TABLE IF NOT EXISTS attachments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,original_name VARCHAR(255) NOT NULL,stored_name VARCHAR(255) NOT NULL,mime_type VARCHAR(100) NOT NULL,file_size INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notifications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,ticket_id INT UNSIGNED NULL,approval_request_id INT UNSIGNED NULL,type VARCHAR(50) NOT NULL,message VARCHAR(255) NOT NULL,is_read TINYINT(1) NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_notifications_approval_request (approval_request_id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS activity_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,action VARCHAR(100) NOT NULL,details TEXT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ticket_ratings (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,employee_id INT UNSIGNED NOT NULL,technician_id INT UNSIGNED NOT NULL,rating TINYINT UNSIGNED NOT NULL,comment TEXT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_ticket_rating(ticket_id),CONSTRAINT fk_rating_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,CONSTRAINT fk_rating_employee FOREIGN KEY(employee_id) REFERENCES users(id),CONSTRAINT fk_rating_technician FOREIGN KEY(technician_id) REFERENCES users(id),CONSTRAINT chk_rating CHECK(rating BETWEEN 1 AND 5)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS ticket_work_sessions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id INT UNSIGNED NOT NULL,technician_id INT UNSIGNED NOT NULL,started_at DATETIME NOT NULL,ended_at DATETIME NULL,status ENUM('running','paused','finished') NOT NULL DEFAULT 'running',elapsed_seconds INT UNSIGNED NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_running_work(ticket_id,technician_id,status),CONSTRAINT fk_work_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,CONSTRAINT fk_work_technician FOREIGN KEY(technician_id) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS sla_settings (priority ENUM('faible','normale','élevée','urgente') PRIMARY KEY,first_response_minutes INT UNSIGNED NOT NULL,resolution_minutes INT UNSIGNED NOT NULL) ENGINE=InnoDB;
INSERT IGNORE INTO sla_settings (priority,first_response_minutes,resolution_minutes) VALUES ('faible',1440,10080),('normale',480,2880),('élevée',120,1440),('urgente',30,480);
CREATE TABLE IF NOT EXISTS knowledge_articles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,category_id INT UNSIGNED NULL,title VARCHAR(180) NOT NULL,content TEXT NOT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,CONSTRAINT fk_article_category FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL,CONSTRAINT fk_article_author FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ticket_interventions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    occurred_at DATETIME NOT NULL,
    duration_minutes INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    diagnosis TEXT NOT NULL,
    solution TEXT NOT NULL,
    result TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_intervention_ticket_date (ticket_id, occurred_at),
    INDEX idx_intervention_technician_date (technician_id, occurred_at),
    CONSTRAINT fk_intervention_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_intervention_technician FOREIGN KEY(technician_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS phone_calls (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caller_name VARCHAR(150) NOT NULL,
    phone_number VARCHAR(40) NULL,
    direction ENUM('entrant','sortant') NOT NULL,
    called_at DATETIME NOT NULL,
    duration_minutes INT UNSIGNED NULL,
    reason VARCHAR(255) NOT NULL,
    summary TEXT NOT NULL,
    outcome TEXT NOT NULL,
    ticket_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone_call_date_direction (called_at, direction),
    INDEX idx_phone_call_ticket_date (ticket_id, called_at),
    INDEX idx_phone_call_creator_date (created_by, called_at),
    CONSTRAINT fk_phone_call_ticket FOREIGN KEY(ticket_id) REFERENCES tickets(id) ON DELETE SET NULL,
    CONSTRAINT fk_phone_call_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    category ENUM('ordinateur_fixe','ordinateur_portable','ecran','imprimante','telephone','serveur','equipement_reseau','peripherique','autre') NOT NULL,
    brand VARCHAR(100) NULL,
    model VARCHAR(100) NULL,
    serial_number VARCHAR(150) NULL,
    inventory_number VARCHAR(100) NULL,
    purchased_on DATE NULL,
    purchase_price DECIMAL(10,2) NULL,
    warranty_until DATE NULL,
    status ENUM('available','assigned','repair','out_of_service','archived') NOT NULL DEFAULT 'available',
    location VARCHAR(150) NULL,
    assigned_user_id INT UNSIGNED NULL,
    description TEXT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assets_serial_number (serial_number),
    UNIQUE KEY uq_assets_inventory_number (inventory_number),
    INDEX idx_assets_status_category (status,category),
    INDEX idx_assets_assigned_user (assigned_user_id),
    CONSTRAINT fk_assets_assigned_user FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_assets_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    old_status VARCHAR(40) NULL,
    new_status VARCHAR(40) NULL,
    old_user_id INT UNSIGNED NULL,
    new_user_id INT UNSIGNED NULL,
    details VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_asset_history_asset_date (asset_id,created_at),
    INDEX idx_asset_history_actor_date (actor_id,created_at),
    CONSTRAINT fk_asset_history_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_asset_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_asset_history_old_user FOREIGN KEY (old_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_asset_history_new_user FOREIGN KEY (new_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ticket_assets (
    ticket_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    linked_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id,asset_id),
    INDEX idx_ticket_assets_asset_ticket (asset_id,ticket_id),
    CONSTRAINT fk_ticket_assets_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ticket_assets_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ticket_assets_actor FOREIGN KEY (linked_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approval_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('faible','normale','élevée','urgente') NOT NULL DEFAULT 'normale',
    category_id INT UNSIGNED NOT NULL,
    status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    ticket_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_approval_requests_ticket (ticket_id),
    INDEX idx_approval_requests_requester_status (requester_id,status,created_at),
    INDEX idx_approval_requests_status_created (status,created_at),
    CONSTRAINT fk_approval_request_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_approval_request_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_approval_request_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approval_request_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    approval_request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    event_type ENUM('submitted','approved','rejected','cancelled','ticket_created') NOT NULL,
    comment TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_approval_history_request_date (approval_request_id,created_at),
    CONSTRAINT fk_approval_history_request FOREIGN KEY (approval_request_id) REFERENCES approval_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_approval_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    event_type ENUM('login_success','login_failed','logout') NOT NULL,
    severity ENUM('info','warning','critical') NOT NULL DEFAULT 'info',
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_security_events_type_date (event_type,created_at),
    INDEX idx_security_events_ip_date (ip_address,created_at),
    INDEX idx_security_events_user_date (user_id,created_at),
    CONSTRAINT fk_security_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE notifications
    ADD CONSTRAINT fk_notification_approval_request
    FOREIGN KEY (approval_request_id) REFERENCES approval_requests(id) ON DELETE SET NULL;
