-- Existing installations: back up and test first. Run once, with writes stopped,
-- using a MySQL client that understands DELIMITER; do not import schema.sql again.
-- Requires ALTER, CREATE, TRIGGER and REFERENCES privileges. DDL auto-commits.
-- If an earlier attempt partially failed, inspect the schema before retrying.
-- This trigger is essential: it revokes sessions even if a disabled account is
-- subsequently re-enabled, and when a password is changed outside auth.php.
ALTER TABLE users ADD COLUMN auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1;

CREATE TABLE auth_challenges (
  id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  user_version BIGINT UNSIGNED NOT NULL,
  code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ready TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY auth_challenges_user (user_id),
  KEY auth_challenges_expiry (expires_at),
  CONSTRAINT auth_challenges_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE auth_resets (
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  user_version BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  ready TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (token_hash),
  KEY auth_resets_user (user_id),
  KEY auth_resets_expiry (expires_at),
  CONSTRAINT auth_resets_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE auth_rate_limits (
  bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  hits INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (bucket),
  KEY auth_rate_limits_expiry (expires_at)
) ENGINE=InnoDB;

-- A worker processes every eligible request, including nonexistent accounts,
-- outside the HTTP response so SMTP timing does not disclose account existence.
CREATE TABLE auth_recovery_queue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY auth_recovery_queue_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELIMITER //
CREATE TRIGGER auth_users_revoke_before_update BEFORE UPDATE ON users
FOR EACH ROW
BEGIN
  IF NOT (OLD.password_hash <=> NEW.password_hash)
     OR (OLD.is_active <> 0 AND NEW.is_active = 0) THEN
    SET NEW.auth_version = OLD.auth_version + 1;
  END IF;
END//
DELIMITER ;

-- Schedule periodic cleanup in UTC, e.g. daily, via a trusted maintenance job:
-- DELETE FROM auth_challenges WHERE expires_at < UTC_TIMESTAMP();
-- DELETE FROM auth_resets WHERE expires_at < UTC_TIMESTAMP();
-- DELETE FROM auth_rate_limits WHERE expires_at < UTC_TIMESTAMP();
-- DELETE FROM auth_recovery_queue WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE);
