-- Ajout 3 : départ à partir d'un comptage physique + reprise des mouvements faits depuis le comptage
CREATE TABLE IF NOT EXISTS mg_stock_compte (
  produit_id INT NOT NULL PRIMARY KEY,
  quantite   DECIMAL(10,2) NOT NULL COMMENT 'quantité comptée physiquement (facultatif : remplace le stock reconstitué)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mg_reprise_docs (
  type   ENUM('vente','arrivage') NOT NULL,
  numero VARCHAR(100) NOT NULL,
  PRIMARY KEY (type, numero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='documents déjà pris en compte par la reprise : le magasin ne les rouvre pas';
