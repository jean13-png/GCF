-- Photos des salles : jusqu'à 5 par salle (gérées dans l'espace administrateur).
CREATE TABLE IF NOT EXISTS salle_photos (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    salle_id  INT          NOT NULL,
    fichier   VARCHAR(80)  NOT NULL,
    ordre     TINYINT UNSIGNED NOT NULL DEFAULT 1,
    cree_le   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_salle_photos_salle (salle_id),
    CONSTRAINT fk_salle_photos_salle FOREIGN KEY (salle_id) REFERENCES salles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
