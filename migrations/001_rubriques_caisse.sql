-- Rubriques de caisse (dépôts / retraits) + lien avec les paiements fournisseurs.
-- Idempotent : peut être rejoué sans risque.

CREATE TABLE IF NOT EXISTS `tblcashcategories` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `CategoryName` varchar(100) NOT NULL,
  `CategoryType` enum('IN','OUT') NOT NULL,
  `IsSupplierPayment` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = la rubrique règle aussi le compte d''un fournisseur',
  `Status` tinyint(1) NOT NULL DEFAULT 1,
  `SortOrder` int(11) NOT NULL DEFAULT 50,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uniq_name_type` (`CategoryName`,`CategoryType`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `tblcashtransactions`
  ADD COLUMN IF NOT EXISTS `CategoryID` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `SupplierPaymentID` int(11) DEFAULT NULL;

INSERT IGNORE INTO `tblcashcategories` (`CategoryName`,`CategoryType`,`IsSupplierPayment`,`Status`,`SortOrder`) VALUES
  ('Paiement fournisseur','OUT',1,1,1),
  ('Frais de transport','OUT',0,1,10),
  ('Salaires / avances employés','OUT',0,1,11),
  ('Loyer / électricité / eau','OUT',0,1,12),
  ('Dépôt à la banque','OUT',0,1,13),
  ('Retrait personnel du patron','OUT',0,1,14),
  ('Autres dépenses','OUT',0,1,90),
  ('Ventes du jour','IN',0,1,1),
  ('Paiements clients','IN',0,1,2),
  ('Apport du patron','IN',0,1,10),
  ('Dépôt divers','IN',0,1,90);
