-- add_user_sessions
-- Ne plus modifier une fois mergee : ecrire une nouvelle migration.

-- Sessions de connexion (SCRUM-42). Le navigateur garde le jeton dans un cookie httpOnly ; seul son SHA-256 est
-- stocke (comme email_verifications) : une fuite de la table ne permet pas de se connecter. csrf_token : renvoye
-- au front, exige en X-CSRF-Token sur les ecritures. Supprimer un compte supprime ses sessions.
CREATE TABLE user_sessions (
  id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  token_hash  CHAR(64)     NOT NULL,
  csrf_token  CHAR(64)     NOT NULL,
  expires_at  DATETIME     NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_user_sessions_token (token_hash),
  KEY idx_user_sessions_user (user_id),
  KEY idx_user_sessions_expires (expires_at),
  CONSTRAINT fk_user_sessions_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
