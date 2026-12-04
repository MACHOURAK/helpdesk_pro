USE helpdesk_pro;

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
    ADD COLUMN approval_request_id INT UNSIGNED NULL AFTER ticket_id,
    ADD INDEX idx_notifications_approval_request (approval_request_id);

ALTER TABLE notifications
    ADD CONSTRAINT fk_notification_approval_request
    FOREIGN KEY (approval_request_id) REFERENCES approval_requests(id) ON DELETE SET NULL;
