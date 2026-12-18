CREATE TABLE faq_entries (
  id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  question    VARCHAR(255) NOT NULL,
  answer      TEXT         NOT NULL,
  sort_order  INT UNSIGNED NOT NULL DEFAULT 0,
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_faq_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE legal_pages (
  slug        VARCHAR(60)  NOT NULL,
  title       VARCHAR(160) NOT NULL,
  body_md     MEDIUMTEXT   NOT NULL,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
  id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  name        VARCHAR(100) NOT NULL,
  email       VARCHAR(190) NOT NULL,
  subject     VARCHAR(160) NOT NULL,
  body        TEXT         NOT NULL,
  handled     TINYINT(1)   NOT NULL DEFAULT 0,
  handled_at  DATETIME     NULL,
  handled_by  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_contact_subject CHECK (subject IN ('question', 'technical', 'report', 'partnership', 'other')),
  KEY idx_contact_user (user_id),
  KEY idx_contact_handler (handled_by),
  KEY idx_contact_handled (handled),
  CONSTRAINT fk_contact_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_contact_handler
    FOREIGN KEY (handled_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limitation de debit : une ligne par requete comptee ; key_hash = HMAC de la cle client (aucune IP en clair).
CREATE TABLE rate_limit_hits (
  id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  bucket    VARCHAR(40) NOT NULL,
  key_hash  CHAR(64)    NOT NULL,
  hit_at    DATETIME    NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rate_limit_hits (bucket, key_hash, hit_at),
  KEY idx_rate_limit_hits_at (hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
