-- Paiement des réservations de salles (GCF) — migration du 28/12/2026
-- À appliquer une seule fois. Sauvegarde préalable obligatoire.
-- Aucune donnée existante n'est modifiée : colonnes ajoutées avec valeurs par défaut.

ALTER TABLE reservations
  ADD COLUMN pays VARCHAR(80) NULL AFTER demandeur_telephone,
  ADD COLUMN montant_total INT UNSIGNED NULL AFTER nb_personnes,
  ADD COLUMN duree_facturee DECIMAL(5,2) NULL AFTER montant_total,
  ADD COLUMN paiement_mode ENUM('FEDAPAY','MANUEL') NULL AFTER duree_facturee,
  ADD COLUMN paiement_statut ENUM('NON_REQUIS','A_PAYER','EN_VERIFICATION','PAYE') NOT NULL DEFAULT 'NON_REQUIS' AFTER paiement_mode,
  ADD COLUMN paiement_methode ENUM('FEDAPAY','ESPECES','DEPOT') NULL AFTER paiement_statut,
  ADD COLUMN fedapay_id VARCHAR(40) NULL AFTER paiement_methode,
  ADD COLUMN paiement_valide_par INT NULL AFTER fedapay_id,
  ADD COLUMN paiement_valide_le DATETIME NULL AFTER paiement_valide_par,
  ADD COLUMN paiement_note VARCHAR(255) NULL AFTER paiement_valide_le,
  ADD COLUMN jeton_suivi CHAR(64) NULL AFTER paiement_note,
  ADD UNIQUE KEY uq_resa_jeton (jeton_suivi),
  ADD CONSTRAINT fk_resa_paiement_valide FOREIGN KEY (paiement_valide_par) REFERENCES users (id);

CREATE TABLE reservation_preuves (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  fichier VARCHAR(120) NOT NULL,
  nom_origine VARCHAR(190) NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_preuve_resa (reservation_id),
  CONSTRAINT fk_preuve_resa FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parametres (
  cle VARCHAR(60) PRIMARY KEY,
  valeur TEXT NULL,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO parametres (cle, valeur) VALUES ('paiement_numero_depot', ''), ('paiement_operateur_depot', '');
