-- Corrige le libellé dans les bases où le seed initial a déjà été appliqué.
UPDATE role
SET libelle = 'Administrateur'
WHERE libelle = 'Admninistrateur'
  AND NOT EXISTS (SELECT 1 FROM role WHERE libelle = 'Administrateur');
