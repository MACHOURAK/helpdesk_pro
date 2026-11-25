USE helpdesk_pro;

ALTER TABLE tickets
    ADD COLUMN deleted_at DATETIME NULL AFTER updated_at;

ALTER TABLE users
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role;
