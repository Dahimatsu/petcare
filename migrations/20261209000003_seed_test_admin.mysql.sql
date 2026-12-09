-- Compte administrateur réservé au développement et aux tests.
-- Identifiants : admin@example.test / PetcareAdmin2026!
-- Le mot de passe est stocké uniquement sous forme de hash bcrypt.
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
