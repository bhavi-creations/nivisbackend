CREATE TABLE IF NOT EXISTS admin_recovery_codes (
    id TINYINT UNSIGNED NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;
