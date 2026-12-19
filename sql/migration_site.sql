-- Retire « Cotonou » comme site par défaut des salles : le site reste vide tant qu'il n'est pas renseigné.
ALTER TABLE salles MODIFY site VARCHAR(100) NOT NULL DEFAULT '';
UPDATE salles SET site = '' WHERE site = 'Cotonou';
