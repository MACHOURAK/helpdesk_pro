USE helpdesk_pro;

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    category ENUM(
        'ordinateur_fixe',
        'ordinateur_portable',
        'ecran',
        'imprimante',
        'telephone',
        'serveur',
        'equipement_reseau',
        'peripherique',
        'autre'
    ) NOT NULL,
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
