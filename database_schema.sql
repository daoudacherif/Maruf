-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1:3306
-- Généré le : jeu. 31 juil. 2025 à 14:08
-- Version du serveur : 10.11.10-MariaDB-log
-- Version de PHP : 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `NOM_DE_LA_BDD`
--

DELIMITER $$
--
-- Procédures
--
CREATE PROCEDURE `UpdateProductCostPrice` (IN `productId` INT)   BEGIN
    DECLARE avgCost DECIMAL(10,2);
    DECLARE lastUpdate DATE;
    
    -- Calculer le prix d'achat moyen pondéré des 5 derniers arrivages
    SELECT 
        AVG(Cost / Quantity),
        MAX(ArrivalDate)
    INTO avgCost, lastUpdate
    FROM (
        SELECT Cost, Quantity, ArrivalDate
        FROM tblproductarrivals 
        WHERE ProductID = productId 
        AND Quantity > 0 
        AND Cost > 0
        ORDER BY ArrivalDate DESC 
        LIMIT 5
    ) recent_arrivals;
    
    -- Mettre à jour le produit
    UPDATE tblproducts 
    SET 
        CostPrice = IFNULL(avgCost, 0),
        LastCostUpdate = lastUpdate
    WHERE ID = productId;
    
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `tbladmin`
--

CREATE TABLE `tbladmin` (
  `ID` int(10) NOT NULL,
  `AdminName` varchar(200) DEFAULT NULL,
  `UserName` varchar(200) DEFAULT NULL,
  `MobileNumber` bigint(10) DEFAULT NULL,
  `Email` varchar(200) DEFAULT NULL,
  `Password` varchar(200) DEFAULT NULL,
  `AdminRegdate` timestamp NULL DEFAULT current_timestamp(),
  `login_attempts` int(11) DEFAULT 0,
  `account_locked_until` datetime DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `token_expires` datetime DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `Status` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcart`
--

CREATE TABLE `tblcart` (
  `ID` int(10) NOT NULL,
  `ProductId` int(5) DEFAULT NULL,
  `BillingId` int(11) DEFAULT NULL,
  `ProductQty` int(11) DEFAULT NULL,
  `Price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `IsCheckOut` int(5) DEFAULT NULL,
  `CartDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `CartType` varchar(20) DEFAULT 'regular',
  `AdminID` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcashtransactions`
--

CREATE TABLE `tblcashtransactions` (
  `ID` int(11) NOT NULL,
  `TransDate` datetime NOT NULL,
  `TransType` enum('IN','OUT') NOT NULL,
  `Amount` decimal(10,2) NOT NULL,
  `BalanceAfter` decimal(10,2) NOT NULL,
  `Comments` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcategory`
--

CREATE TABLE `tblcategory` (
  `ID` int(10) NOT NULL,
  `CategoryName` varchar(200) DEFAULT NULL,
  `Status` int(2) DEFAULT NULL,
  `CreationDate` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcreditcart`
--

CREATE TABLE `tblcreditcart` (
  `ID` int(10) NOT NULL,
  `ProductId` int(5) DEFAULT NULL,
  `BillingId` int(11) DEFAULT NULL,
  `ProductQty` int(11) DEFAULT NULL,
  `Price` decimal(10,2) DEFAULT NULL,
  `IsCheckOut` int(5) DEFAULT 0,
  `CartDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `AdminID` int(11) DEFAULT 1,
  `NombreJours` int(11) DEFAULT 0 COMMENT 'Nombre de jours pour l''échéance',
  `DateEcheance` date DEFAULT NULL COMMENT 'Date d''échéance calculée',
  `TypeEcheance` enum('immediat','7_jours','15_jours','30_jours','60_jours','90_jours','personnalise') DEFAULT 'immediat' COMMENT 'Type d''échéance prédéfini',
  `StatutEcheance` enum('en_cours','echu','regle','en_retard') DEFAULT 'en_cours' COMMENT 'Statut de l''échéance',
  `DateCreationEcheance` timestamp NULL DEFAULT current_timestamp() COMMENT 'Date de création de l''échéance'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcustomer`
--

CREATE TABLE `tblcustomer` (
  `ID` int(10) NOT NULL,
  `BillingNumber` varchar(120) DEFAULT NULL,
  `CustomerName` varchar(120) DEFAULT NULL,
  `MobileNumber` varchar(15) DEFAULT NULL,
  `ModeofPayment` varchar(50) DEFAULT NULL,
  `BillingDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `FinalAmount` int(12) NOT NULL DEFAULT 0,
  `Paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Dues` decimal(10,2) NOT NULL DEFAULT 0.00,
  `customer_master_id` int(11) DEFAULT NULL COMMENT 'Link to customer master'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcustomer_master`
--

CREATE TABLE `tblcustomer_master` (
  `id` int(11) NOT NULL,
  `CustomerName` varchar(255) NOT NULL,
  `CustomerContact` varchar(20) NOT NULL COMMENT 'Phone number (Guinean format)',
  `CustomerEmail` varchar(255) DEFAULT NULL,
  `CustomerAddress` text DEFAULT NULL,
  `CustomerRegdate` timestamp NULL DEFAULT current_timestamp(),
  `Status` enum('active','inactive') DEFAULT 'active',
  `TotalPurchases` decimal(12,2) DEFAULT 0.00 COMMENT 'Total lifetime purchases',
  `TotalDues` decimal(12,2) DEFAULT 0.00 COMMENT 'Current outstanding amount',
  `CreditLimit` decimal(12,2) DEFAULT 0.00 COMMENT 'Credit limit for customer',
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `Notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Master customer table for customer management';

-- --------------------------------------------------------

--
-- Structure de la table `tblemployees`
--

CREATE TABLE `tblemployees` (
  `ID` int(11) NOT NULL,
  `EmployeeCode` varchar(50) NOT NULL,
  `FullName` varchar(100) NOT NULL,
  `Position` varchar(100) NOT NULL,
  `Department` varchar(100) DEFAULT NULL,
  `HireDate` date NOT NULL,
  `BaseSalary` decimal(10,2) NOT NULL,
  `PaymentFrequency` enum('weekly','biweekly','monthly') DEFAULT 'monthly',
  `BankAccount` varchar(50) DEFAULT NULL,
  `Phone` varchar(20) DEFAULT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `Status` enum('active','inactive','terminated') DEFAULT 'active',
  `CreatedDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `UpdatedDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblpayments`
--

CREATE TABLE `tblpayments` (
  `ID` int(11) NOT NULL,
  `CustomerID` int(11) NOT NULL,
  `BillingNumber` varchar(100) NOT NULL,
  `PaymentAmount` int(14) NOT NULL,
  `PaymentDate` datetime NOT NULL DEFAULT current_timestamp(),
  `PaymentMethod` varchar(50) DEFAULT 'Cash',
  `ReferenceNumber` varchar(100) DEFAULT NULL,
  `Comments` text DEFAULT NULL,
  `EcheanceId` int(11) DEFAULT NULL COMMENT 'ID de l''échéance payée (référence vers tblcreditcart.ID)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblproductarrivals`
--

CREATE TABLE `tblproductarrivals` (
  `ID` int(11) NOT NULL,
  `ProductID` int(11) NOT NULL,
  `SupplierID` int(11) NOT NULL,
  `ArrivalDate` date NOT NULL,
  `Quantity` int(11) NOT NULL,
  `Cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Dues` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Comments` varchar(255) DEFAULT NULL,
  `DeliveryNote` varchar(100) DEFAULT NULL COMMENT 'Numéro du bon de livraison',
  `DeliveryDate` date DEFAULT NULL COMMENT 'Date de livraison'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblproducts`
--

CREATE TABLE `tblproducts` (
  `ID` int(10) NOT NULL,
  `ProductName` varchar(200) DEFAULT NULL,
  `CatID` int(5) DEFAULT NULL,
  `SubcatID` int(5) DEFAULT NULL,
  `BrandName` varchar(200) DEFAULT NULL,
  `ModelNumber` varchar(200) DEFAULT NULL,
  `Stock` int(10) DEFAULT NULL,
  `Price` decimal(10,0) DEFAULT NULL,
  `Status` int(2) DEFAULT NULL,
  `CreationDate` timestamp NULL DEFAULT current_timestamp(),
  `CostPrice` decimal(10,2) DEFAULT 0.00 COMMENT 'Prix d''achat unitaire moyen',
  `TargetMargin` decimal(5,2) DEFAULT 0.00 COMMENT 'Marge cible en pourcentage',
  `LastCostUpdate` timestamp NULL DEFAULT NULL COMMENT 'Dernière mise à jour du prix d''achat'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déclencheurs `tblproducts`
--
DELIMITER $$
CREATE TRIGGER `after_product_stock_update` AFTER UPDATE ON `tblproducts` FOR EACH ROW BEGIN
    IF OLD.Stock != NEW.Stock THEN
        INSERT INTO tblstock_movements (
            ProductID, 
            MovementType, 
            Quantity, 
            Reason, 
            CreatedBy
        ) VALUES (
            NEW.ID,
            IF(NEW.Stock > OLD.Stock, 'entree', 'sortie'),
            ABS(NEW.Stock - OLD.Stock),
            'Mise à jour directe du stock',
            1
        );
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `tblreturns`
--

CREATE TABLE `tblreturns` (
  `ID` int(11) NOT NULL,
  `BillingNumber` varchar(50) NOT NULL,
  `ReturnDate` date NOT NULL,
  `ProductID` int(11) NOT NULL,
  `Quantity` int(11) NOT NULL,
  `Reason` varchar(255) DEFAULT NULL,
  `ReturnPrice` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsalaryadvances`
--

CREATE TABLE `tblsalaryadvances` (
  `ID` int(11) NOT NULL,
  `EmployeeID` int(11) NOT NULL,
  `AdvanceDate` date NOT NULL,
  `Amount` decimal(10,2) NOT NULL,
  `Reason` text DEFAULT NULL,
  `DeductionStartDate` date DEFAULT NULL,
  `MonthlyDeduction` decimal(10,2) DEFAULT NULL,
  `RemainingBalance` decimal(10,2) NOT NULL,
  `Status` enum('active','completed','cancelled') DEFAULT 'active',
  `ApprovedBy` varchar(100) DEFAULT NULL,
  `CreatedDate` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsalarytransactions`
--

CREATE TABLE `tblsalarytransactions` (
  `ID` int(11) NOT NULL,
  `EmployeeID` int(11) NOT NULL,
  `TransactionDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `TransactionType` enum('payment','bonus','deduction','adjustment') NOT NULL,
  `Amount` decimal(10,2) NOT NULL,
  `PaymentMethod` enum('cash','bank_transfer','check','mobile_money') DEFAULT 'bank_transfer',
  `PayrollPeriod` varchar(50) DEFAULT NULL,
  `Description` text DEFAULT NULL,
  `ProcessedBy` varchar(100) DEFAULT NULL,
  `Status` enum('pending','completed','cancelled') DEFAULT 'completed',
  `CreatedDate` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblstock_alerts`
--

CREATE TABLE `tblstock_alerts` (
  `ID` int(11) NOT NULL,
  `ProductID` int(11) NOT NULL,
  `MinimumStock` int(11) DEFAULT 5,
  `ReorderLevel` int(11) DEFAULT 10,
  `MaximumStock` int(11) DEFAULT 100,
  `CreatedDate` datetime DEFAULT current_timestamp(),
  `UpdatedDate` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblstock_forecasts`
--

CREATE TABLE `tblstock_forecasts` (
  `ID` int(11) NOT NULL,
  `ProductID` int(11) NOT NULL,
  `ForecastDate` date NOT NULL,
  `PredictedDemand` int(11) DEFAULT 0,
  `RecommendedOrder` int(11) DEFAULT 0,
  `CreatedDate` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblstock_movements`
--

CREATE TABLE `tblstock_movements` (
  `ID` int(11) NOT NULL,
  `ProductID` int(11) NOT NULL,
  `MovementType` enum('entree','sortie','inventaire','ajustement') NOT NULL,
  `Quantity` int(11) NOT NULL,
  `Reason` text DEFAULT NULL,
  `MovementDate` datetime DEFAULT current_timestamp(),
  `CreatedBy` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsubcategory`
--

CREATE TABLE `tblsubcategory` (
  `ID` int(10) NOT NULL,
  `CatID` int(5) DEFAULT NULL,
  `SubCategoryname` varchar(200) DEFAULT NULL,
  `Status` int(2) DEFAULT NULL,
  `CreationDate` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsupplier`
--

CREATE TABLE `tblsupplier` (
  `ID` int(11) NOT NULL,
  `SupplierName` varchar(200) NOT NULL,
  `Phone` varchar(50) DEFAULT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `Address` text DEFAULT NULL,
  `Comments` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsupplierpayments`
--

CREATE TABLE `tblsupplierpayments` (
  `ID` int(11) NOT NULL,
  `SupplierID` int(11) NOT NULL,
  `PaymentDate` date NOT NULL,
  `Amount` decimal(10,2) NOT NULL,
  `Comments` varchar(255) DEFAULT NULL,
  `PaymentMode` varchar(20) DEFAULT 'espece'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_daily_sales_summary`
--

CREATE TABLE `tbl_daily_sales_summary` (
  `ID` int(11) NOT NULL,
  `AdminID` int(11) NOT NULL,
  `AdminName` varchar(100) NOT NULL,
  `SaleDate` date NOT NULL,
  `TotalSales` int(11) DEFAULT 0 COMMENT 'Nombre total de ventes',
  `TotalItems` int(11) DEFAULT 0 COMMENT 'Nombre total d''articles vendus',
  `TotalAmount` decimal(12,2) DEFAULT 0.00 COMMENT 'Montant total des ventes',
  `CreatedAt` timestamp NULL DEFAULT current_timestamp(),
  `UpdatedAt` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Résumé quotidien des ventes par administrateur';

-- --------------------------------------------------------

--
-- Structure de la table `tbl_quick_sales_log`
--

CREATE TABLE `tbl_quick_sales_log` (
  `ID` int(11) NOT NULL,
  `AdminID` int(11) NOT NULL COMMENT 'ID de l''administrateur qui fait la vente',
  `AdminName` varchar(100) NOT NULL COMMENT 'Nom de l''administrateur',
  `ProductID` int(11) NOT NULL COMMENT 'ID du produit vendu',
  `ProductName` varchar(255) NOT NULL COMMENT 'Nom du produit au moment de la vente',
  `BrandName` varchar(100) DEFAULT NULL COMMENT 'Marque du produit',
  `ModelNumber` varchar(100) DEFAULT NULL COMMENT 'Numéro de modèle',
  `Quantity` int(11) NOT NULL DEFAULT 1 COMMENT 'Quantité vendue',
  `Price` decimal(10,2) NOT NULL COMMENT 'Prix de vente appliqué',
  `BasePrice` decimal(10,2) NOT NULL COMMENT 'Prix de base du produit',
  `CustomerNote` varchar(255) DEFAULT NULL COMMENT 'Note sur le client ou la vente',
  `SaleReference` varchar(100) NOT NULL COMMENT 'Référence unique de la vente',
  `CreatedAt` timestamp NULL DEFAULT current_timestamp() COMMENT 'Date et heure de création',
  `UpdatedAt` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Dernière modification',
  `BillingNumber` varchar(50) DEFAULT NULL COMMENT 'Numéro de facture (quand finalisé)',
  `Status` enum('pending','billed','cancelled') DEFAULT 'pending' COMMENT 'Statut de la vente',
  `LineTotal` decimal(10,2) GENERATED ALWAYS AS (`Quantity` * `Price`) STORED COMMENT 'Total de la ligne (calculé automatiquement)',
  `IsFinalized` tinyint(4) DEFAULT 0 COMMENT '0 = en attente, 1 = finalisé'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table pour stocker les ventes rapides';

--
-- Déclencheurs `tbl_quick_sales_log`
--
DELIMITER $$
CREATE TRIGGER `tr_update_daily_summary` AFTER UPDATE ON `tbl_quick_sales_log` FOR EACH ROW BEGIN
    IF NEW.Status = 'billed' AND OLD.Status = 'pending' THEN
        INSERT INTO tbl_daily_sales_summary 
            (AdminID, AdminName, SaleDate, TotalSales, TotalItems, TotalAmount)
        VALUES 
            (NEW.AdminID, NEW.AdminName, DATE(NEW.UpdatedAt), 1, NEW.Quantity, NEW.LineTotal)
        ON DUPLICATE KEY UPDATE
            TotalSales = TotalSales + 1,
            TotalItems = TotalItems + NEW.Quantity,
            TotalAmount = TotalAmount + NEW.LineTotal,
            UpdatedAt = NOW();
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_sms_logs`
--

CREATE TABLE `tbl_sms_logs` (
  `id` int(11) NOT NULL,
  `recipient` varchar(20) NOT NULL,
  `message` text NOT NULL,
  `status` tinyint(1) DEFAULT 0,
  `send_date` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `vw_product_margins`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `vw_product_margins` (
`ID` int(10)
,`ProductName` varchar(200)
,`SalePrice` decimal(10,0)
,`CostPrice` decimal(10,2)
,`TargetMargin` decimal(5,2)
,`Stock` int(10)
,`LastCostUpdate` timestamp
,`CategoryName` varchar(200)
,`BrandName` varchar(200)
,`ActualMarginPercent` decimal(17,2)
,`ProfitPerUnit` decimal(13,2)
,`TotalStockValue` decimal(23,2)
,`MarkupPercent` decimal(19,2)
,`RecommendedSalePrice` decimal(17,2)
,`MarginStatus` varchar(23)
);

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `v_customer_overview`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `v_customer_overview` (
`id` int(11)
,`CustomerName` varchar(255)
,`CustomerContact` varchar(20)
,`CustomerEmail` varchar(255)
,`CustomerAddress` text
,`CustomerRegdate` timestamp
,`Status` enum('active','inactive')
,`TotalInvoices` bigint(21)
,`TotalPurchases` decimal(33,0)
,`TotalPaid` decimal(32,2)
,`TotalDues` decimal(32,2)
,`LastPurchaseDate` timestamp
);

--
-- Compte administrateur initial (changez le mot de passe à la première connexion)
--
INSERT INTO `tbladmin` (`ID`, `AdminName`, `UserName`, `MobileNumber`, `Email`, `Password`, `Status`) VALUES
(1, 'Admin', 'admin', 622495525, NULL, '$2y$12$hDsVIUCh.ZEV83yPwqk4VeM1184UVTSEcIBWDtb/u5C4XTwzXaMky', 1);

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `tbladmin`
--
ALTER TABLE `tbladmin`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblcart`
--
ALTER TABLE `tblcart`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblcashtransactions`
--
ALTER TABLE `tblcashtransactions`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblcategory`
--
ALTER TABLE `tblcategory`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblcreditcart`
--
ALTER TABLE `tblcreditcart`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_date_echeance` (`DateEcheance`),
  ADD KEY `idx_statut_echeance` (`StatutEcheance`),
  ADD KEY `idx_type_echeance` (`TypeEcheance`);

--
-- Index pour la table `tblcustomer`
--
ALTER TABLE `tblcustomer`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_customer_master_id` (`customer_master_id`);

--
-- Index pour la table `tblcustomer_master`
--
ALTER TABLE `tblcustomer_master`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_contact` (`CustomerContact`),
  ADD KEY `idx_customer_email` (`CustomerEmail`),
  ADD KEY `idx_customer_name` (`CustomerName`),
  ADD KEY `idx_status` (`Status`);

--
-- Index pour la table `tblemployees`
--
ALTER TABLE `tblemployees`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `EmployeeCode` (`EmployeeCode`),
  ADD KEY `idx_employee_code` (`EmployeeCode`),
  ADD KEY `idx_status` (`Status`);

--
-- Index pour la table `tblpayments`
--
ALTER TABLE `tblpayments`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_echeance_id` (`EcheanceId`),
  ADD KEY `idx_billing_number` (`BillingNumber`),
  ADD KEY `idx_customer_id` (`CustomerID`);

--
-- Index pour la table `tblproductarrivals`
--
ALTER TABLE `tblproductarrivals`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_productarrivals_productid_date` (`ProductID`,`ArrivalDate`);

--
-- Index pour la table `tblproducts`
--
ALTER TABLE `tblproducts`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_products_costprice` (`CostPrice`),
  ADD KEY `idx_products_margin` (`TargetMargin`);

--
-- Index pour la table `tblsalaryadvances`
--
ALTER TABLE `tblsalaryadvances`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_employee_status` (`EmployeeID`,`Status`);

--
-- Index pour la table `tblsalarytransactions`
--
ALTER TABLE `tblsalarytransactions`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_employee_date` (`EmployeeID`,`TransactionDate`),
  ADD KEY `idx_transaction_type` (`TransactionType`),
  ADD KEY `idx_payroll_period` (`PayrollPeriod`);

--
-- Index pour la table `tblsupplier`
--
ALTER TABLE `tblsupplier`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblsupplierpayments`
--
ALTER TABLE `tblsupplierpayments`
  ADD PRIMARY KEY (`ID`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `tbladmin`
--
ALTER TABLE `tbladmin`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcart`
--
ALTER TABLE `tblcart`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcashtransactions`
--
ALTER TABLE `tblcashtransactions`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcategory`
--
ALTER TABLE `tblcategory`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcreditcart`
--
ALTER TABLE `tblcreditcart`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcustomer`
--
ALTER TABLE `tblcustomer`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblcustomer_master`
--
ALTER TABLE `tblcustomer_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblemployees`
--
ALTER TABLE `tblemployees`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblpayments`
--
ALTER TABLE `tblpayments`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblproductarrivals`
--
ALTER TABLE `tblproductarrivals`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblproducts`
--
ALTER TABLE `tblproducts`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblsalaryadvances`
--
ALTER TABLE `tblsalaryadvances`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblsalarytransactions`
--
ALTER TABLE `tblsalarytransactions`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblsupplier`
--
ALTER TABLE `tblsupplier`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblsupplierpayments`
--
ALTER TABLE `tblsupplierpayments`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Structure de la vue `vw_product_margins`
--
DROP TABLE IF EXISTS `vw_product_margins`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `vw_product_margins`  AS SELECT `p`.`ID` AS `ID`, `p`.`ProductName` AS `ProductName`, `p`.`Price` AS `SalePrice`, `p`.`CostPrice` AS `CostPrice`, `p`.`TargetMargin` AS `TargetMargin`, `p`.`Stock` AS `Stock`, `p`.`LastCostUpdate` AS `LastCostUpdate`, `c`.`CategoryName` AS `CategoryName`, `b`.`BrandName` AS `BrandName`, CASE WHEN `p`.`CostPrice` > 0 THEN round((`p`.`Price` - `p`.`CostPrice`) / `p`.`Price` * 100,2) ELSE 0 END AS `ActualMarginPercent`, CASE WHEN `p`.`CostPrice` > 0 THEN round(`p`.`Price` - `p`.`CostPrice`,2) ELSE 0 END AS `ProfitPerUnit`, CASE WHEN `p`.`CostPrice` > 0 THEN round((`p`.`Price` - `p`.`CostPrice`) * `p`.`Stock`,2) ELSE 0 END AS `TotalStockValue`, CASE WHEN `p`.`CostPrice` > 0 THEN round((`p`.`Price` - `p`.`CostPrice`) / `p`.`CostPrice` * 100,2) ELSE 0 END AS `MarkupPercent`, CASE `RecommendedSalePrice` ELSE `p`.`Price` AS `end` END FROM ((`tblproducts` `p` left join `tblcategory` `c` on(`c`.`ID` = `p`.`CatID`)) left join (select distinct `tblproducts`.`BrandName` AS `BrandName` from `tblproducts` where `tblproducts`.`BrandName` is not null) `b` on(`b`.`BrandName` = `p`.`BrandName`)) WHERE `p`.`Status` = 1 ;

-- --------------------------------------------------------

--
-- Structure de la vue `v_customer_overview`
--
DROP TABLE IF EXISTS `v_customer_overview`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_customer_overview`  AS SELECT `cm`.`id` AS `id`, `cm`.`CustomerName` AS `CustomerName`, `cm`.`CustomerContact` AS `CustomerContact`, `cm`.`CustomerEmail` AS `CustomerEmail`, `cm`.`CustomerAddress` AS `CustomerAddress`, `cm`.`CustomerRegdate` AS `CustomerRegdate`, `cm`.`Status` AS `Status`, count(`tb`.`ID`) AS `TotalInvoices`, coalesce(sum(`tb`.`FinalAmount`),0) AS `TotalPurchases`, coalesce(sum(`tb`.`Paid`),0) AS `TotalPaid`, coalesce(sum(`tb`.`Dues`),0) AS `TotalDues`, max(`tb`.`BillingDate`) AS `LastPurchaseDate` FROM (`tblcustomer_master` `cm` left join `tblcustomer` `tb` on(`tb`.`customer_master_id` = `cm`.`id`)) GROUP BY `cm`.`id`, `cm`.`CustomerName`, `cm`.`CustomerContact`, `cm`.`CustomerEmail`, `cm`.`CustomerAddress`, `cm`.`CustomerRegdate`, `cm`.`Status` ;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `tblsalaryadvances`
--
ALTER TABLE `tblsalaryadvances`
  ADD CONSTRAINT `tblsalaryadvances_ibfk_1` FOREIGN KEY (`EmployeeID`) REFERENCES `tblemployees` (`ID`) ON DELETE CASCADE;

--
-- Contraintes pour la table `tblsalarytransactions`
--
ALTER TABLE `tblsalarytransactions`
  ADD CONSTRAINT `tblsalarytransactions_ibfk_1` FOREIGN KEY (`EmployeeID`) REFERENCES `tblemployees` (`ID`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
