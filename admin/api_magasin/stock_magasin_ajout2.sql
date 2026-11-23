SET NAMES utf8mb4;
-- A importer UNE FOIS dans phpMyAdmin (base magasin), apres ajout1.
-- Les retours rattaches a une ligne de bordereau (retour client apres cloture) diminuent la quantite servie de la ligne.
DROP VIEW IF EXISTS v_mg_lignes_avancement;
CREATE VIEW v_mg_lignes_avancement AS
SELECT l.id AS ligne_id, l.bordereau_id, l.produit_id, l.produit_nom, l.quantite_prevue,
       IFNULL(SUM(CASE WHEN m.type IN ('sortie','arrivage','correction') OR (m.type = 'retour' AND m.ligne_id IS NOT NULL)
                       THEN m.quantite_signee * IF(b.type='vente',-1,1) END),0) AS quantite_traitee
FROM mg_bordereau_lignes l
JOIN mg_bordereaux b ON b.id = l.bordereau_id
LEFT JOIN mg_mouvements m ON m.ligne_id = l.id AND m.bordereau_id = l.bordereau_id
GROUP BY l.id, l.bordereau_id, l.produit_id, l.produit_nom, l.quantite_prevue;
