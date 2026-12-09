-- Assure la création du compte même si la migration initiale du seed admin
-- a été appliquée avant la correction du libellé du rôle.
INSERT INTO utilisateur (nom, prenom, email, telephone, hash_password, id_role, id_fonction, actif)
SELECT
    'Admin',
    'Test',
    'admin@example.test',
    NULL,
    '$2y$10$07eLVv0vTmEjKBSu0AvfDO638TO0LMl/xR3fK./gObsKXWjDBIKzi',
    role.id,
    NULL,
    1
FROM role
WHERE role.libelle = 'Administrateur'
  AND NOT EXISTS (
      SELECT 1 FROM utilisateur WHERE email = 'admin@example.test'
  );
