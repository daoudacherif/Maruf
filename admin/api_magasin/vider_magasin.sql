-- =====================================================================
-- VIDER LA BASE DU MAGASIN
-- Garde : les magasiniers (mg_users), le catalogue (mg_produits), les sessions.
-- Efface : mouvements, bordereaux, substitutions, envois Drive, départ.
-- ÉTAPE 0 : avoir exécuté stock_magasin_ajout3.sql avant ce script.
-- Une sauvegarde des données effacées est créée (tables bak_20261021_*).
-- À exécuter dans phpMyAdmin, onglet SQL de la base du MAGASIN (pas la base de vente).
-- =====================================================================

-- 1) Sauvegarde
CREATE TABLE bak_20261021_mg_mouvements       AS SELECT * FROM mg_mouvements;
CREATE TABLE bak_20261021_mg_bordereaux       AS SELECT * FROM mg_bordereaux;
CREATE TABLE bak_20261021_mg_bordereau_lignes AS SELECT * FROM mg_bordereau_lignes;
CREATE TABLE bak_20261021_mg_substitutions    AS SELECT * FROM mg_substitutions;
CREATE TABLE bak_20261021_mg_depart           AS SELECT * FROM mg_depart;

-- 2) Vidage (TRUNCATE ne déclenche pas l'interdiction de suppression des mouvements)
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE mg_drive_envois;
TRUNCATE TABLE mg_substitutions;
TRUNCATE TABLE mg_mouvements;
TRUNCATE TABLE mg_bordereau_lignes;
TRUNCATE TABLE mg_bordereaux;
TRUNCATE TABLE mg_depart;
TRUNCATE TABLE mg_reprise_docs;
TRUNCATE TABLE mg_stock_compte;
SET FOREIGN_KEY_CHECKS = 1;

-- 3) Compte technique de départ et paramètres remis à zéro
DELETE FROM mg_users WHERE nom IN ('DEPART', 'REPRISE');
DELETE FROM mg_parametres WHERE cle IN ('depart_fait', 'reprise_jusqua_facture', 'depart_comptage');
UPDATE mg_parametres SET valeur = '0'          WHERE cle = 'depart_numero_facture';
UPDATE mg_parametres SET valeur = '2026-01-01' WHERE cle = 'depart_date';

-- Nouvelle « époque » : les téléphones qui la voient effacent leurs données locales (bordereaux, gestes en attente, brouillons)
INSERT INTO mg_parametres (cle, valeur) VALUES ('epoque', MD5(CONCAT(NOW(), RAND())))
  ON DUPLICATE KEY UPDATE valeur = VALUES(valeur);

-- 4) Contrôle : tout doit afficher 0
SELECT (SELECT COUNT(*) FROM mg_mouvements) AS mouvements, (SELECT COUNT(*) FROM mg_bordereaux) AS bordereaux,
       (SELECT COUNT(*) FROM mg_substitutions) AS substitutions, (SELECT COUNT(*) FROM mg_users) AS magasiniers_gardes;
