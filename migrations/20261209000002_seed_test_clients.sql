-- Clients de démonstration pour tester la liste et sa pagination.
-- Les e-mails uniques évitent de réinsérer ces clients si le fichier est rejoué.
INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Diallo', 'Amina', 'amina.diallo@example.test', '0600000001', '12 rue des Lilas'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'amina.diallo@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Martin', 'Noah', 'noah.martin@example.test', '0600000002', '8 avenue Victor Hugo'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'noah.martin@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Bernard', 'Lina', 'lina.bernard@example.test', '0600000003', '3 place du Marché'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'lina.bernard@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Moreau', 'Adam', 'adam.moreau@example.test', '0600000004', '25 rue des Écoles'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'adam.moreau@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Petit', 'Inès', 'ines.petit@example.test', '0600000005', '6 boulevard du Parc'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'ines.petit@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Robert', 'Malo', 'malo.robert@example.test', '0600000006', '19 rue Pasteur'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'malo.robert@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Richard', 'Sara', 'sara.richard@example.test', '0600000007', '4 impasse des Fleurs'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'sara.richard@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Durand', 'Yanis', 'yanis.durand@example.test', '0600000008', '31 rue de la Gare'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'yanis.durand@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Leroy', 'Jade', 'jade.leroy@example.test', '0600000009', '10 allée des Acacias'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'jade.leroy@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Roux', 'Eliott', 'eliott.roux@example.test', '0600000010', '2 rue du Moulin'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'eliott.roux@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Vincent', 'Mia', 'mia.vincent@example.test', '0600000011', '17 avenue des Tilleuls'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'mia.vincent@example.test');

INSERT INTO client (nom, prenom, email, telephone, adresse)
SELECT 'Fournier', 'Léo', 'leo.fournier@example.test', '0600000012', '9 rue du Stade'
WHERE NOT EXISTS (SELECT 1 FROM client WHERE email = 'leo.fournier@example.test');
