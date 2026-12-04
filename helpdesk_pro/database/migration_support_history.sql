USE helpdesk_pro;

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
