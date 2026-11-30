-- ============================================================
-- BAH - MAROUF : données de démonstration
-- Importé après database_schema.sql par l'installateur.
-- Toutes les données sont fictives.
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;

-- ------------------------------------------------------------
-- Administrateurs
-- ------------------------------------------------------------
UPDATE `tbladmin`
SET `MobileNumber` = 620000000,
    `Email` = 'demo@marouf.local',
    `AdminRegdate` = NOW()
WHERE `ID` = 1;

INSERT INTO `tbladmin`
(`ID`, `AdminName`, `UserName`, `MobileNumber`, `Email`, `Password`, `Status`) VALUES
(2, 'Demo', 'demo', 620000001, 'demo@marouf.local', '$2y$12$cpCHkEqcjn/CLU30h/WVyOCT7eDTQ5ab7s3dtJIp2aFIuGOYPhsHy', 1);

-- ------------------------------------------------------------
-- Catégories et sous-catégories
-- ------------------------------------------------------------
INSERT INTO `tblcategory` (`ID`, `CategoryName`, `Status`) VALUES
(1, 'Ciment et béton', 1),
(2, 'Fer et acier', 1),
(3, 'Plomberie', 1),
(4, 'Électricité', 1),
(5, 'Peinture', 1),
(6, 'Quincaillerie', 1),
(7, 'Toiture', 1),
(8, 'Carrelage', 1);

INSERT INTO `tblsubcategory` (`ID`, `CatID`, `SubCategoryname`, `Status`) VALUES
(1, 1, 'Ciment Portland', 1),
(2, 1, 'Mortier et béton', 1),
(3, 2, 'Fer à béton', 1),
(4, 2, 'Profilés métalliques', 1),
(5, 3, 'Tuyaux PVC', 1),
(6, 3, 'Robinetterie', 1),
(7, 4, 'Câbles électriques', 1),
(8, 4, 'Éclairage', 1),
(9, 5, 'Peinture intérieure', 1),
(10, 5, 'Peinture extérieure', 1),
(11, 6, 'Vis et boulons', 1),
(12, 6, 'Outillage', 1),
(13, 7, 'Tôles de toiture', 1),
(14, 7, 'Accessoires de toiture', 1),
(15, 8, 'Carreaux de sol', 1),
(16, 8, 'Carreaux muraux', 1);

-- ------------------------------------------------------------
-- Produits
-- ------------------------------------------------------------
INSERT INTO `tblproducts`
(`ID`, `ProductName`, `CatID`, `SubcatID`, `BrandName`, `ModelNumber`, `Stock`, `Price`, `Status`, `CostPrice`, `TargetMargin`, `LastCostUpdate`) VALUES
(1,  'Ciment CIM II 42,5 - 50 kg', 1, 1, 'CIMAF', 'CIM42-50', 180, 95000, 1, 78000.00, 21.79, NOW()),
(2,  'Ciment CEM II 32,5 - 50 kg', 1, 1, 'CIMAF', 'CIM32-50', 130, 82000, 1, 68000.00, 20.59, NOW()),
(3,  'Fer à béton 8 mm - barre 12 m', 2, 3, 'SOTRAMAT', 'FER08-12', 240, 65000, 1, 52000.00, 25.00, NOW()),
(4,  'Fer à béton 12 mm - barre 12 m', 2, 3, 'SOTRAMAT', 'FER12-12', 150, 95000, 1, 78000.00, 21.79, NOW()),
(5,  'Tôle bac acier 0,35 mm', 7, 13, 'TOLES-GUI', 'BAC035', 95, 145000, 1, 120000.00, 20.83, NOW()),
(6,  'Tôle ondulée 0,30 mm', 7, 13, 'TOLES-GUI', 'OND030', 80, 125000, 1, 100000.00, 25.00, NOW()),
(7,  'Tuyau PVC 100 mm - 3 m', 3, 5, 'PLASCO', 'PVC100-3', 60, 85000, 1, 65000.00, 30.77, NOW()),
(8,  'Coude PVC 100 mm', 3, 5, 'PLASCO', 'COU100', 4, 15000, 1, 10000.00, 50.00, NOW()),
(9,  'Câble électrique 2,5 mm² - 100 m', 4, 7, 'NEXANS', 'CAB25-100', 12, 220000, 1, 175000.00, 25.71, NOW()),
(10, 'Ampoule LED 12 W', 4, 8, 'PHILIPS', 'LED12', 150, 18000, 1, 12000.00, 50.00, NOW()),
(11, 'Peinture acrylique blanche 20 L', 5, 9, 'CROWN', 'ACR20-BL', 25, 350000, 1, 280000.00, 25.00, NOW()),
(12, 'Peinture à l''huile bleue 5 L', 5, 10, 'CROWN', 'HUI5-BL', 30, 160000, 1, 125000.00, 28.00, NOW()),
(13, 'Vis à bois 5 x 50 mm - boîte', 6, 11, 'FIXPRO', 'VIS550', 300, 5000, 1, 3000.00, 66.67, NOW()),
(14, 'Marteau de charpentier', 6, 12, 'STANLEY', 'MAR-CH', 20, 75000, 1, 55000.00, 36.36, NOW()),
(15, 'Carreau de sol 60 x 60 cm', 8, 15, 'CERAMICA', 'SOL6060', 400, 28000, 1, 21000.00, 33.33, NOW()),
(16, 'Carreau mural 30 x 60 cm', 8, 16, 'CERAMICA', 'MUR3060', 350, 20000, 1, 15000.00, 33.33, NOW()),
(17, 'Robinet mitigeur chromé', 3, 6, 'GROHE', 'MIT-CH', 35, 95000, 1, 72000.00, 31.94, NOW()),
(18, 'Brouette renforcée', 6, 12, 'TRUPER', 'BRO-200', 18, 180000, 1, 145000.00, 24.14, NOW()),
(19, 'Ciment colle 25 kg', 1, 2, 'WEBER', 'COL25', 80, 65000, 1, 50000.00, 30.00, NOW()),
(20, 'Tuyau PE 32 mm - 50 m', 3, 5, 'PLASCO', 'PE32-50', 100, 45000, 1, 33000.00, 36.36, NOW()),
(21, 'Pointes 80 mm - kg', 6, 11, 'FIXPRO', 'PT80', 3, 12000, 1, 8000.00, 50.00, NOW()),
(22, 'Grillage soudé 1 x 2 m', 2, 4, 'SOTRAMAT', 'GRIL12', 40, 110000, 1, 85000.00, 29.41, NOW()),
(23, 'Tôle galva 0,40 mm', 7, 13, 'TOLES-GUI', 'GAL040', 65, 175000, 1, 140000.00, 25.00, NOW()),
(24, 'Gants de protection', 6, 12, 'TRUPER', 'GAN-PRO', 70, 25000, 1, 15000.00, 66.67, NOW());

-- ------------------------------------------------------------
-- Clients
-- ------------------------------------------------------------
INSERT INTO `tblcustomer_master`
(`id`, `CustomerName`, `CustomerContact`, `CustomerEmail`, `CustomerAddress`, `Status`, `CreditLimit`, `AdvanceBalance`, `Notes`) VALUES
(1, 'Mamadou Diallo', '+224620112233', 'mamadou.diallo@example.com', 'Ratoma, Conakry', 'active', 2000000.00, 0.00, 'Client de démonstration'),
(2, 'Fatoumata Camara', '+224621223344', 'fatoumata.camara@example.com', 'Matoto, Conakry', 'active', 1500000.00, 0.00, 'Client de démonstration'),
(3, 'Alpha Barry', '+224622334455', 'alpha.barry@example.com', 'Sonfonia T7, Conakry', 'active', 3000000.00, 0.00, 'Client de démonstration'),
(4, 'Aïssatou Bah', '+224623445566', 'aissatou.bah@example.com', 'Kipé, Conakry', 'active', 2500000.00, 0.00, 'Client de démonstration'),
(5, 'Ibrahim Touré', '+224624556677', 'ibrahim.toure@example.com', 'Lambanyi, Conakry', 'active', 5000000.00, 500000.00, 'Client de démonstration'),
(6, 'Mariam Soumah', '+224625667788', 'mariam.soumah@example.com', 'Taouyah, Conakry', 'active', 1000000.00, 0.00, 'Client de démonstration'),
(7, 'Ousmane Sylla', '+224626778899', 'ousmane.sylla@example.com', 'Nongo, Conakry', 'active', 2000000.00, 0.00, 'Client de démonstration'),
(8, 'Kadiatou Keita', '+224627889900', 'kadiatou.keita@example.com', 'Hamdallaye, Conakry', 'active', 4000000.00, 250000.00, 'Client de démonstration'),
(9, 'Sékou Traoré', '+224628990011', 'sekou.traore@example.com', 'Bambéto, Conakry', 'active', 1500000.00, 0.00, 'Client de démonstration'),
(10, 'Entreprise Bâtir Plus', '+224629001122', 'contact@batirplus-demo.com', 'Kagbélen, Conakry', 'active', 10000000.00, 0.00, 'Entreprise de démonstration');

-- ------------------------------------------------------------
-- Fournisseurs
-- ------------------------------------------------------------
INSERT INTO `tblsupplier`
(`ID`, `SupplierName`, `Phone`, `Email`, `Address`, `Comments`) VALUES
(1, 'Quincaillerie du Niger', '+224620300001', 'contact@quincaillerie-niger.example', 'Madina, Conakry', 'Fournisseur de démonstration'),
(2, 'CIMAF Guinée', '+224620300002', 'ventes@cimaf-demo.example', 'Zone industrielle, Conakry', 'Fournisseur de démonstration'),
(3, 'SOTRAMAT Matériaux', '+224620300003', 'contact@sotramat-demo.example', 'Kagbélen, Conakry', 'Fournisseur de démonstration'),
(4, 'Électro Plus Guinée', '+224620300004', 'ventes@electroplus-demo.example', 'Kaloum, Conakry', 'Fournisseur de démonstration'),
(5, 'Peintures de l''Ouest', '+224620300005', 'contact@peintures-ouest.example', 'Matam, Conakry', 'Fournisseur de démonstration');

-- ------------------------------------------------------------
-- Comptes bancaires et employés
-- ------------------------------------------------------------
INSERT INTO `tblbankaccounts`
(`ID`, `BankName`, `AccountNumber`, `AccountHolder`, `Branch`, `CurrentBalance`, `Status`) VALUES
(1, 'Banque Populaire', 'BP-DEMO-001-2026', 'BAH MAROUF DEMO', 'Sonfonia', 25000000.00, 'active'),
(2, 'Ecobank Guinée', 'ECO-DEMO-002-2026', 'BAH MAROUF DEMO', 'Kaloum', 18500000.00, 'active'),
(3, 'Orange Money', 'OM-DEMO-003-2026', 'BAH MAROUF DEMO', 'Mobile', 6750000.00, 'active');

INSERT INTO `tblemployees`
(`ID`, `EmployeeCode`, `FullName`, `Position`, `Department`, `HireDate`, `BaseSalary`, `PaymentFrequency`, `BankAccount`, `Phone`, `Email`, `Status`) VALUES
(1, 'EMP-001', 'Mamadou Touré', 'Caissier', 'Ventes', DATE_SUB(CURDATE(), INTERVAL 900 DAY), 3500000.00, 'monthly', 'BP-DEMO-001-2026', '+224620400001', 'mamadou.toure@marouf-demo.local', 'active'),
(2, 'EMP-002', 'Aïssatou Diallo', 'Magasinière', 'Stock', DATE_SUB(CURDATE(), INTERVAL 700 DAY), 3000000.00, 'monthly', 'ECO-DEMO-002-2026', '+224620400002', 'aissatou.diallo@marouf-demo.local', 'active'),
(3, 'EMP-003', 'Sékou Camara', 'Livreur', 'Logistique', DATE_SUB(CURDATE(), INTERVAL 500 DAY), 2500000.00, 'monthly', NULL, '+224620400003', 'sekou.camara@marouf-demo.local', 'active'),
(4, 'EMP-004', 'Mariama Sylla', 'Comptable', 'Administration', DATE_SUB(CURDATE(), INTERVAL 1200 DAY), 4500000.00, 'monthly', 'ECO-DEMO-002-2026', '+224620400004', 'mariama.sylla@marouf-demo.local', 'active');

-- ------------------------------------------------------------
-- Arrivages fournisseurs
-- ------------------------------------------------------------
INSERT INTO `tblproductarrivals`
(`ID`, `ProductID`, `SupplierID`, `ArrivalDate`, `Quantity`, `Cost`, `Paid`, `Dues`, `Comments`, `DeliveryNote`, `DeliveryDate`, `LastModifiedBy`, `LastModifiedDate`) VALUES
(1, 1, 2, DATE_SUB(CURDATE(), INTERVAL 60 DAY), 200, 15600000, 10000000, 5600000, 'Approvisionnement en ciment', 'BL-DEMO-001', DATE_SUB(CURDATE(), INTERVAL 60 DAY), 1, NOW()),
(2, 3, 3, DATE_SUB(CURDATE(), INTERVAL 55 DAY), 300, 15600000, 15600000, 0, 'Fer à béton 8 mm', 'BL-DEMO-002', DATE_SUB(CURDATE(), INTERVAL 55 DAY), 1, NOW()),
(3, 5, 1, DATE_SUB(CURDATE(), INTERVAL 50 DAY), 100, 12000000, 8000000, 4000000, 'Tôles bac acier', 'BL-DEMO-003', DATE_SUB(CURDATE(), INTERVAL 50 DAY), 1, NOW()),
(4, 9, 4, DATE_SUB(CURDATE(), INTERVAL 45 DAY), 50, 8750000, 8750000, 0, 'Câbles électriques', 'BL-DEMO-004', DATE_SUB(CURDATE(), INTERVAL 45 DAY), 1, NOW()),
(5, 11, 5, DATE_SUB(CURDATE(), INTERVAL 40 DAY), 40, 11200000, 6200000, 5000000, 'Peinture acrylique', 'BL-DEMO-005', DATE_SUB(CURDATE(), INTERVAL 40 DAY), 1, NOW()),
(6, 15, 3, DATE_SUB(CURDATE(), INTERVAL 35 DAY), 500, 10500000, 10500000, 0, 'Carreaux de sol', 'BL-DEMO-006', DATE_SUB(CURDATE(), INTERVAL 35 DAY), 1, NOW()),
(7, 7, 1, DATE_SUB(CURDATE(), INTERVAL 30 DAY), 80, 5200000, 3000000, 2200000, 'Tuyaux PVC', 'BL-DEMO-007', DATE_SUB(CURDATE(), INTERVAL 30 DAY), 1, NOW()),
(8, 13, 1, DATE_SUB(CURDATE(), INTERVAL 25 DAY), 500, 1500000, 1500000, 0, 'Vis à bois', 'BL-DEMO-008', DATE_SUB(CURDATE(), INTERVAL 25 DAY), 1, NOW()),
(9, 2, 2, DATE_SUB(CURDATE(), INTERVAL 20 DAY), 150, 10200000, 6000000, 4200000, 'Ciment CEM II', 'BL-DEMO-009', DATE_SUB(CURDATE(), INTERVAL 20 DAY), 1, NOW()),
(10, 19, 3, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 120, 6000000, 3000000, 3000000, 'Ciment colle', 'BL-DEMO-010', DATE_SUB(CURDATE(), INTERVAL 10 DAY), 1, NOW());

INSERT INTO `tblsupplierpayments`
(`ID`, `SupplierID`, `PaymentDate`, `Amount`, `Comments`, `PaymentMode`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 15 DAY), 3000000.00, 'Règlement partiel de démonstration', 'espece'),
(2, 2, DATE_SUB(CURDATE(), INTERVAL 20 DAY), 10000000.00, 'Règlement de démonstration', 'virement'),
(3, 3, DATE_SUB(CURDATE(), INTERVAL 25 DAY), 15600000.00, 'Règlement de démonstration', 'virement'),
(4, 4, DATE_SUB(CURDATE(), INTERVAL 30 DAY), 8750000.00, 'Règlement de démonstration', 'cheque'),
(5, 5, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 6200000.00, 'Règlement de démonstration', 'espece');

-- ------------------------------------------------------------
-- Factures de vente (comptant et à crédit)
-- ------------------------------------------------------------
INSERT INTO `tblcustomer`
(`ID`, `BillingNumber`, `CustomerName`, `MobileNumber`, `ModeofPayment`, `BillingDate`, `FinalAmount`, `Discount`, `Paid`, `Dues`, `customer_master_id`) VALUES
(1,  '10001', 'Mamadou Diallo', '+224620112233', 'cash', NOW(), 340000, 0.00, 340000, 0, 1),
(2,  '10002', 'Fatoumata Camara', '+224621223344', 'cash', DATE_SUB(NOW(), INTERVAL 2 HOUR), 385000, 0.00, 200000, 185000, 2),
(3,  '10003', 'Alpha Barry', '+224622334455', 'mobile', DATE_SUB(NOW(), INTERVAL 1 DAY), 850000, 35000.00, 850000, 0, 3),
(4,  '10004', 'Aïssatou Bah', '+224623445566', 'virement', DATE_SUB(NOW(), INTERVAL 1 DAY), 670000, 0.00, 300000, 370000, 4),
(5,  '10005', 'Ibrahim Touré', '+224624556677', 'cash', DATE_SUB(NOW(), INTERVAL 3 DAY), 1075000, 0.00, 1075000, 0, 5),
(6,  '10006', 'Mariam Soumah', '+224625667788', 'mobile', DATE_SUB(NOW(), INTERVAL 4 DAY), 732000, 0.00, 732000, 0, 6),
(7,  '10007', 'Ousmane Sylla', '+224626778899', 'cash', DATE_SUB(NOW(), INTERVAL 6 DAY), 435000, 0.00, 435000, 0, 7),
(8,  '10008', 'Kadiatou Keita', '+224627889900', 'virement', DATE_SUB(NOW(), INTERVAL 9 DAY), 1195000, 0.00, 600000, 595000, 8),
(9,  '10009', 'Sékou Traoré', '+224628990011', 'cheque', DATE_SUB(NOW(), INTERVAL 14 DAY), 275000, 0.00, 275000, 0, 9),
(10, '10010', 'Entreprise Bâtir Plus', '+224629001122', 'cash', DATE_SUB(NOW(), INTERVAL 21 DAY), 1275000, 0.00, 1275000, 0, 10),
(11, '10011', 'Aïssatou Bah', '+224623445566', 'credit', DATE_SUB(NOW(), INTERVAL 5 DAY), 525000, 0.00, 0, 525000, 4),
(12, '10012', 'Kadiatou Keita', '+224627889900', 'credit', DATE_SUB(NOW(), INTERVAL 7 DAY), 820000, 0.00, 0, 820000, 8),
(13, '10013', 'Entreprise Bâtir Plus', '+224629001122', 'orange_money', DATE_SUB(NOW(), INTERVAL 1 HOUR), 1140000, 0.00, 1140000, 0, 10),
(14, '10014', 'Ibrahim Touré', '+224624556677', 'card', DATE_SUB(NOW(), INTERVAL 3 HOUR), 590000, 0.00, 590000, 0, 5);

INSERT INTO `tblcart`
(`ID`, `ProductId`, `BillingId`, `ProductQty`, `Price`, `IsCheckOut`, `CartDate`, `CartType`, `AdminID`) VALUES
(1,  1,  '10001', 2.00,  95000, 1, NOW(), 'regular', 1),
(2,  19, '10001', 2.00,  65000, 1, NOW(), 'regular', 1),
(3,  13, '10001', 4.00,   5000, 1, NOW(), 'regular', 1),
(4,  3,  '10002', 3.00,  65000, 1, DATE_SUB(NOW(), INTERVAL 2 HOUR), 'regular', 1),
(5,  4,  '10002', 2.00,  95000, 1, DATE_SUB(NOW(), INTERVAL 2 HOUR), 'regular', 1),
(6,  15, '10003', 20.00, 28000, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'regular', 1),
(7,  19, '10003', 5.00,  65000, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'regular', 1),
(8,  11, '10004', 1.00, 350000, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'regular', 1),
(9,  12, '10004', 2.00, 160000, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'regular', 1),
(10, 5,  '10005', 5.00, 145000, 1, DATE_SUB(NOW(), INTERVAL 3 DAY), 'regular', 1),
(11, 23, '10005', 2.00, 175000, 1, DATE_SUB(NOW(), INTERVAL 3 DAY), 'regular', 1),
(12, 9,  '10006', 3.00, 220000, 1, DATE_SUB(NOW(), INTERVAL 4 DAY), 'regular', 1),
(13, 10, '10006', 4.00,  18000, 1, DATE_SUB(NOW(), INTERVAL 4 DAY), 'regular', 1),
(14, 18, '10007', 2.00, 180000, 1, DATE_SUB(NOW(), INTERVAL 6 DAY), 'regular', 1),
(15, 14, '10007', 1.00,  75000, 1, DATE_SUB(NOW(), INTERVAL 6 DAY), 'regular', 1),
(16, 2,  '10008', 10.00, 82000, 1, DATE_SUB(NOW(), INTERVAL 9 DAY), 'regular', 1),
(17, 6,  '10008', 3.00, 125000, 1, DATE_SUB(NOW(), INTERVAL 9 DAY), 'regular', 1),
(18, 17, '10009', 2.00,  95000, 1, DATE_SUB(NOW(), INTERVAL 14 DAY), 'regular', 1),
(19, 7,  '10009', 1.00,  85000, 1, DATE_SUB(NOW(), INTERVAL 14 DAY), 'regular', 1),
(20, 1,  '10010', 10.00, 95000, 1, DATE_SUB(NOW(), INTERVAL 21 DAY), 'regular', 1),
(21, 3,  '10010', 5.00,  65000, 1, DATE_SUB(NOW(), INTERVAL 21 DAY), 'regular', 1),
(22, 5,  '10013', 3.00, 145000, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'regular', 1),
(23, 15, '10013', 10.00, 28000, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'regular', 1),
(24, 11, '10013', 1.00, 350000, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'regular', 1),
(25, 13, '10013', 15.00,  5000, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'regular', 1),
(26, 2,  '10014', 5.00,  82000, 1, DATE_SUB(NOW(), INTERVAL 3 HOUR), 'regular', 1),
(27, 10, '10014', 10.00, 18000, 1, DATE_SUB(NOW(), INTERVAL 3 HOUR), 'regular', 1);

INSERT INTO `tblcreditcart`
(`ID`, `ProductId`, `BillingId`, `ProductQty`, `Price`, `IsCheckOut`, `CartDate`, `AdminID`, `NombreJours`, `DateEcheance`, `TypeEcheance`, `StatutEcheance`) VALUES
(1, 5,  '10011', 3.00, 145000, 1, DATE_SUB(NOW(), INTERVAL 5 DAY), 1, 30, DATE_ADD(CURDATE(), INTERVAL 25 DAY), '30_jours', 'en_cours'),
(2, 20, '10011', 2.00,  45000, 1, DATE_SUB(NOW(), INTERVAL 5 DAY), 1, 30, DATE_ADD(CURDATE(), INTERVAL 25 DAY), '30_jours', 'en_cours'),
(3, 9,  '10012', 2.00, 220000, 1, DATE_SUB(NOW(), INTERVAL 7 DAY), 1, 30, DATE_ADD(CURDATE(), INTERVAL 23 DAY), '30_jours', 'en_cours'),
(4, 1,  '10012', 4.00,  95000, 1, DATE_SUB(NOW(), INTERVAL 7 DAY), 1, 30, DATE_ADD(CURDATE(), INTERVAL 23 DAY), '30_jours', 'en_cours');

-- ------------------------------------------------------------
-- Paiements et répartition
-- ------------------------------------------------------------
INSERT INTO `tblpayments`
(`ID`, `CustomerID`, `BillingNumber`, `PaymentAmount`, `PaymentDate`, `PaymentMethod`, `ReferenceNumber`, `BankAccountID`, `Comments`) VALUES
(1,  1,  '10001', 340000, NOW(), 'cash', 'PAY-DEMO-001', NULL, 'Paiement comptant de démonstration'),
(2,  2,  '10002', 200000, DATE_SUB(NOW(), INTERVAL 2 HOUR), 'cash', 'PAY-DEMO-002', NULL, 'Acompte de démonstration'),
(3,  3,  '10003', 850000, DATE_SUB(NOW(), INTERVAL 1 DAY), 'mobile', 'PAY-DEMO-003', 3, 'Paiement Orange Money de démonstration'),
(4,  4,  '10004', 300000, DATE_SUB(NOW(), INTERVAL 1 DAY), 'virement', 'PAY-DEMO-004', 1, 'Acompte par virement de démonstration'),
(5,  5,  '10005', 1075000, DATE_SUB(NOW(), INTERVAL 3 DAY), 'cash', 'PAY-DEMO-005', NULL, 'Paiement comptant de démonstration'),
(6,  6,  '10006', 732000, DATE_SUB(NOW(), INTERVAL 4 DAY), 'mobile', 'PAY-DEMO-006', 3, 'Paiement mobile de démonstration'),
(7,  7,  '10007', 435000, DATE_SUB(NOW(), INTERVAL 6 DAY), 'cash', 'PAY-DEMO-007', NULL, 'Paiement comptant de démonstration'),
(8,  8,  '10008', 600000, DATE_SUB(NOW(), INTERVAL 9 DAY), 'virement', 'PAY-DEMO-008', 2, 'Acompte par virement de démonstration'),
(9,  9,  '10009', 275000, DATE_SUB(NOW(), INTERVAL 14 DAY), 'cheque', 'PAY-DEMO-009', 1, 'Paiement par chèque de démonstration'),
(10, 10, '10010', 1275000, DATE_SUB(NOW(), INTERVAL 21 DAY), 'cash', 'PAY-DEMO-010', NULL, 'Paiement comptant de démonstration'),
(11, 13, '10013', 1140000, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'mobile', 'PAY-DEMO-011', 3, 'Paiement Orange Money de démonstration'),
(12, 14, '10014', 590000, DATE_SUB(NOW(), INTERVAL 3 HOUR), 'card', 'PAY-DEMO-012', 1, 'Paiement par carte de démonstration');

INSERT INTO `tblpayment_invoice_distribution`
(`ID`, `PaymentID`, `InvoiceID`, `BillingNumber`, `AmountApplied`, `IsAdvance`) VALUES
(1, 1, 1, '10001', 340000.00, 0),
(2, 2, 2, '10002', 200000.00, 0),
(3, 3, 3, '10003', 850000.00, 0),
(4, 4, 4, '10004', 300000.00, 0),
(5, 5, 5, '10005', 1075000.00, 0),
(6, 6, 6, '10006', 732000.00, 0),
(7, 7, 7, '10007', 435000.00, 0),
(8, 8, 8, '10008', 600000.00, 0),
(9, 9, 9, '10009', 275000.00, 0),
(10, 10, 10, '10010', 1275000.00, 0),
(11, 11, 13, '10013', 1140000.00, 0),
(12, 12, 14, '10014', 590000.00, 0);

-- ------------------------------------------------------------
-- Caisse, avances et paie
-- ------------------------------------------------------------
INSERT INTO `tblcashtransactions`
(`ID`, `TransDate`, `TransType`, `Amount`, `BalanceAfter`, `Comments`) VALUES
(1,  DATE_SUB(NOW(), INTERVAL 21 DAY), 'IN',  10000000, 10000000, 'Fonds de caisse initial de démonstration'),
(2,  DATE_SUB(NOW(), INTERVAL 14 DAY), 'IN',    275000, 10275000, 'Encaissement facture 10009'),
(3,  DATE_SUB(NOW(), INTERVAL 12 DAY), 'OUT',   150000, 10125000, 'Carburant livraison'),
(4,  DATE_SUB(NOW(), INTERVAL 6 DAY),  'IN',    435000, 10560000, 'Encaissement facture 10007'),
(5,  DATE_SUB(NOW(), INTERVAL 5 DAY),  'OUT',   250000, 10310000, 'Entretien véhicule'),
(6,  DATE_SUB(NOW(), INTERVAL 4 DAY),  'IN',    732000, 11042000, 'Encaissement facture 10006'),
(7,  DATE_SUB(NOW(), INTERVAL 3 DAY),  'OUT',    75000, 10967000, 'Fournitures de bureau'),
(8,  DATE_SUB(NOW(), INTERVAL 3 DAY),  'IN',   1075000, 12042000, 'Encaissement facture 10005'),
(9,  DATE_SUB(NOW(), INTERVAL 2 DAY),  'IN',    200000, 12242000, 'Acompte facture 10002'),
(10, DATE_SUB(NOW(), INTERVAL 1 DAY),  'IN',    850000, 13092000, 'Encaissement facture 10003'),
(11, DATE_SUB(NOW(), INTERVAL 3 HOUR), 'IN',    590000, 13682000, 'Encaissement facture 10014'),
(12, DATE_SUB(NOW(), INTERVAL 2 HOUR), 'OUT',    60000, 13622000, 'Dépenses diverses'),
(13, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'IN',   1140000, 14762000, 'Encaissement facture 10013'),
(14, NOW(), 'IN', 340000, 15102000, 'Encaissement facture 10001');

INSERT INTO `tbl_customer_advances`
(`ID`, `CustomerMasterID`, `AdvanceType`, `Amount`, `BalanceAfter`, `PaymentMethod`, `BankAccountID`, `ReferenceNumber`, `RelatedInvoice`, `Comments`, `ProcessedBy`, `ProcessedDate`, `Status`) VALUES
(1, 5, 'deposit', 500000, 500000.00, 'cash', NULL, 'AV-DEMO-001', NULL, 'Avance client de démonstration', 1, DATE_SUB(NOW(), INTERVAL 8 DAY), 'active'),
(2, 8, 'deposit', 250000, 250000.00, 'virement', 2, 'AV-DEMO-002', NULL, 'Avance client de démonstration', 1, DATE_SUB(NOW(), INTERVAL 4 DAY), 'active');

INSERT INTO `tblsalaryadvances`
(`ID`, `EmployeeID`, `AdvanceDate`, `Amount`, `Reason`, `DeductionStartDate`, `MonthlyDeduction`, `RemainingBalance`, `Status`, `ApprovedBy`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 30 DAY), 500000, 'Avance sur salaire de démonstration', DATE_SUB(CURDATE(), INTERVAL 15 DAY), 100000.00, 400000.00, 'active', 'Admin'),
(2, 3, DATE_SUB(CURDATE(), INTERVAL 20 DAY), 300000, 'Frais médicaux - démonstration', DATE_SUB(CURDATE(), INTERVAL 10 DAY), 75000.00, 225000.00, 'active', 'Admin');

INSERT INTO `tblsalarytransactions`
(`ID`, `EmployeeID`, `TransactionDate`, `TransactionType`, `Amount`, `PaymentMethod`, `PayrollPeriod`, `Description`, `ProcessedBy`, `Status`) VALUES
(1, 1, DATE_SUB(NOW(), INTERVAL 30 DAY), 'payment', 3500000, 'bank_transfer', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m'), 'Salaire mensuel de démonstration', 'Admin', 'completed'),
(2, 2, DATE_SUB(NOW(), INTERVAL 30 DAY), 'payment', 3000000, 'bank_transfer', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m'), 'Salaire mensuel de démonstration', 'Admin', 'completed'),
(3, 3, DATE_SUB(NOW(), INTERVAL 30 DAY), 'payment', 2500000, 'mobile_money', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m'), 'Salaire mensuel de démonstration', 'Admin', 'completed'),
(4, 1, DATE_SUB(NOW(), INTERVAL 5 DAY), 'bonus', 250000, 'cash', DATE_FORMAT(CURDATE(), '%Y-%m'), 'Prime de rendement de démonstration', 'Admin', 'completed');

-- ------------------------------------------------------------
-- Proformas
-- ------------------------------------------------------------
INSERT INTO `tbl_proformas`
(`id`, `proforma_number`, `customer_master_id`, `customer_name`, `customer_contact`, `proforma_date`, `validity_days`, `expiry_date`, `total_amount`, `discount`, `net_amount`, `notes`, `status`, `converted_to`, `created_by`) VALUES
(1, 'PF-DEMO-001', 1, 'Mamadou Diallo', '+224620112233', CURDATE(), 7, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 405000.00, 0.00, 405000.00, 'Proforma de démonstration', 'sent', NULL, 1),
(2, 'PF-DEMO-002', 3, 'Alpha Barry', '+224622334455', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 15, DATE_ADD(CURDATE(), INTERVAL 13 DAY), 2700000.00, 0.00, 2700000.00, 'Proforma de démonstration', 'accepted', NULL, 1),
(3, 'PF-DEMO-003', 10, 'Entreprise Bâtir Plus', '+224629001122', CURDATE(), 7, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 5400000.00, 0.00, 5400000.00, 'Proforma de démonstration', 'draft', NULL, 1),
(4, 'PF-DEMO-004', 6, 'Mariam Soumah', '+224625667788', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 7, DATE_ADD(CURDATE(), INTERVAL 3 DAY), 2550000.00, 0.00, 2550000.00, 'Proforma de démonstration', 'converted', '10006', 1);

INSERT INTO `tbl_proforma_items`
(`id`, `proforma_id`, `product_id`, `product_name`, `quantity`, `unit_price`, `total_price`, `type_echeance`, `nombre_jours`) VALUES
(1, 1, 1,  'Ciment CIM II 42,5 - 50 kg', 2.00, 95000.00, 190000.00, 'immediat', 0),
(2, 1, 19, 'Ciment colle 25 kg', 3.00, 65000.00, 195000.00, 'immediat', 0),
(3, 1, 13, 'Vis à bois 5 x 50 mm - boîte', 4.00, 5000.00, 20000.00, 'immediat', 0),
(4, 2, 15, 'Carreau de sol 60 x 60 cm', 50.00, 28000.00, 1400000.00, '15_jours', 15),
(5, 2, 19, 'Ciment colle 25 kg', 20.00, 65000.00, 1300000.00, '15_jours', 15),
(6, 3, 3,  'Fer à béton 8 mm - barre 12 m', 20.00, 65000.00, 1300000.00, '30_jours', 30),
(7, 3, 4,  'Fer à béton 12 mm - barre 12 m', 20.00, 95000.00, 1900000.00, '30_jours', 30),
(8, 3, 9,  'Câble électrique 2,5 mm² - 100 m', 10.00, 220000.00, 2200000.00, '30_jours', 30),
(9, 4, 11, 'Peinture acrylique blanche 20 L', 5.00, 350000.00, 1750000.00, 'immediat', 0),
(10, 4, 12, 'Peinture à l''huile bleue 5 L', 5.00, 160000.00, 800000.00, 'immediat', 0);

-- ------------------------------------------------------------
-- Mouvements de stock, alertes et prévisions
-- ------------------------------------------------------------
INSERT INTO `tblstock_movements`
(`ID`, `ProductID`, `MovementType`, `Quantity`, `Reason`, `MovementDate`, `CreatedBy`) VALUES
(1,  1,  'entree', 200.00, 'Arrivage BL-DEMO-001', DATE_SUB(NOW(), INTERVAL 60 DAY), 1),
(2,  3,  'entree', 300.00, 'Arrivage BL-DEMO-002', DATE_SUB(NOW(), INTERVAL 55 DAY), 1),
(3,  5,  'entree', 100.00, 'Arrivage BL-DEMO-003', DATE_SUB(NOW(), INTERVAL 50 DAY), 1),
(4,  9,  'entree', 50.00, 'Arrivage BL-DEMO-004', DATE_SUB(NOW(), INTERVAL 45 DAY), 1),
(5,  11, 'entree', 40.00, 'Arrivage BL-DEMO-005', DATE_SUB(NOW(), INTERVAL 40 DAY), 1),
(6,  15, 'entree', 500.00, 'Arrivage BL-DEMO-006', DATE_SUB(NOW(), INTERVAL 35 DAY), 1),
(7,  1,  'sortie', 2.00, 'Vente facture 10001', NOW(), 1),
(8,  19, 'sortie', 2.00, 'Vente facture 10001', NOW(), 1),
(9,  3,  'sortie', 3.00, 'Vente facture 10002', DATE_SUB(NOW(), INTERVAL 2 HOUR), 1),
(10, 15, 'sortie', 20.00, 'Vente facture 10003', DATE_SUB(NOW(), INTERVAL 1 DAY), 1),
(11, 5,  'sortie', 5.00, 'Vente facture 10005', DATE_SUB(NOW(), INTERVAL 3 DAY), 1),
(12, 9,  'sortie', 3.00, 'Vente facture 10006', DATE_SUB(NOW(), INTERVAL 4 DAY), 1),
(13, 1,  'inventaire', 180.00, 'Inventaire de démonstration', DATE_SUB(NOW(), INTERVAL 2 DAY), 1),
(14, 8,  'ajustement', 4.00, 'Stock faible constaté lors de l''inventaire', DATE_SUB(NOW(), INTERVAL 1 DAY), 1);

INSERT INTO `tblstock_alerts`
(`ID`, `ProductID`, `MinimumStock`, `ReorderLevel`, `MaximumStock`) VALUES
(1, 8, 10, 20, 100),
(2, 9, 15, 30, 100),
(3, 18, 10, 20, 80),
(4, 1, 80, 120, 500),
(5, 11, 15, 25, 100);

INSERT INTO `tblstock_forecasts`
(`ID`, `ProductID`, `ForecastDate`, `PredictedDemand`, `RecommendedOrder`) VALUES
(1, 1, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 35, 120),
(2, 3, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 22, 80),
(3, 9, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 8, 40),
(4, 15, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 90, 200),
(5, 19, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 15, 60);

-- ------------------------------------------------------------
-- Retours, signatures, SMS, ventes rapides
-- ------------------------------------------------------------
INSERT INTO `tblreturns`
(`ID`, `BillingNumber`, `ReturnDate`, `ProductID`, `Quantity`, `Reason`, `ReturnPrice`) VALUES
(1, '10003', DATE_SUB(NOW(), INTERVAL 20 HOUR), 15, 2.00, 'Carreaux endommagés - démonstration', 56000),
(2, '10008', DATE_SUB(NOW(), INTERVAL 8 DAY), 6, 1.00, 'Tôle déformée - démonstration', 125000);

INSERT INTO `tbl_invoice_signatures`
(`id`, `billing_number`, `token`, `signature_data`, `signed_at`, `ip_address`) VALUES
(1, '10003', 'demo-token-10003', '<svg xmlns="http://www.w3.org/2000/svg"><path d="M10 30 Q 30 5, 60 30 T 110 30" stroke="black" fill="none"/></svg>', DATE_SUB(NOW(), INTERVAL 1 DAY), '127.0.0.1');

INSERT INTO `tblsms_log`
(`ID`, `CustomerMasterID`, `OpKey`, `Phone`, `OperationType`, `Amount`, `Message`, `Success`, `HttpCode`) VALUES
(1, 1, 'SMS-DEMO-001', '+224620112233', 'invoice', 340000.00, 'Votre facture 10001 a été enregistrée. Merci de votre confiance.', 1, 200),
(2, 3, 'SMS-DEMO-002', '+224622334455', 'invoice', 850000.00, 'Votre facture 10003 a été enregistrée. Merci de votre confiance.', 1, 200),
(3, 10, 'SMS-DEMO-003', '+224629001122', 'invoice', 1140000.00, 'Votre facture 10013 a été enregistrée. Merci de votre confiance.', 1, 200);

INSERT INTO `tbl_quick_sales_log`
(`ID`, `AdminID`, `AdminName`, `ProductID`, `ProductName`, `BrandName`, `ModelNumber`, `Quantity`, `Price`, `BasePrice`, `CustomerNote`, `SaleReference`, `CreatedAt`, `BillingNumber`, `Status`, `IsFinalized`) VALUES
(1, 1, 'Admin', 13, 'Vis à bois 5 x 50 mm - boîte', 'FIXPRO', 'VIS550', 5, 5000.00, 3000.00, 'Client de passage - démonstration', 'QS-DEMO-001', NOW(), '10001', 'billed', 1),
(2, 1, 'Admin', 10, 'Ampoule LED 12 W', 'PHILIPS', 'LED12', 4, 18000.00, 12000.00, 'Client de passage - démonstration', 'QS-DEMO-002', DATE_SUB(NOW(), INTERVAL 4 DAY), '10006', 'billed', 1),
(3, 2, 'Demo', 13, 'Vis à bois 5 x 50 mm - boîte', 'FIXPRO', 'VIS550', 2, 5000.00, 3000.00, 'Vente comptoir - démonstration', 'QS-DEMO-003', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, 'pending', 0);

INSERT INTO `tbl_refund_transactions`
(`id`, `customer_master_id`, `transaction_date`, `amount`, `payment_method`, `reference`, `reason`, `processed_by`, `status`, `receipt_number`, `notes`) VALUES
(1, 6, DATE_SUB(NOW(), INTERVAL 2 DAY), 125000.00, 'cash', 'REF-DEMO-001', 'Remboursement retour tôle', 1, 'completed', 'REC-DEMO-001', 'Transaction de démonstration');

-- ------------------------------------------------------------
-- Résumé quotidien des ventes
-- ------------------------------------------------------------
INSERT INTO `tbl_daily_sales_summary`
(`ID`, `AdminID`, `AdminName`, `SaleDate`, `TotalSales`, `TotalItems`, `TotalAmount`) VALUES
(1,  1, 'Admin', CURDATE(), 4, 11, 2455000.00),
(2,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 2, 4, 1520000.00),
(3,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 1, 2, 1075000.00),
(4,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 1, 2, 732000.00),
(5,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 1, 2, 525000.00),
(6,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 1, 2, 435000.00),
(7,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1, 2, 820000.00),
(8,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 9 DAY), 1, 2, 1195000.00),
(9,  1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 14 DAY), 1, 2, 275000.00),
(10, 1, 'Admin', DATE_SUB(CURDATE(), INTERVAL 21 DAY), 1, 2, 1275000.00);

-- ------------------------------------------------------------
-- Recalcul final des soldes clients
-- ------------------------------------------------------------
UPDATE `tblcustomer_master` cm
LEFT JOIN (
    SELECT customer_master_id,
           SUM(FinalAmount) AS total_purchases,
           SUM(Dues) AS total_dues,
           MAX(BillingDate) AS last_purchase_date
    FROM `tblcustomer`
    WHERE customer_master_id IS NOT NULL
    GROUP BY customer_master_id
) t ON t.customer_master_id = cm.id
SET cm.TotalPurchases = COALESCE(t.total_purchases, 0),
    cm.TotalDues = COALESCE(t.total_dues, 0),
    cm.LastPurchaseDate = t.last_purchase_date,
    cm.CurrentBalance = COALESCE(t.total_dues, 0) - cm.AdvanceBalance,
    cm.LastBalanceUpdate = NOW();

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
