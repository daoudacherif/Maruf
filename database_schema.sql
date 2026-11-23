-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1:3306
-- Généré le : lun. 23 nov. 2026 à 18:00
-- Version du serveur : 11.8.9-MariaDB-log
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

-- --------------------------------------------------------

--
-- Structure de la table `backup_cartdate_before_fix`
--

CREATE TABLE `backup_cartdate_before_fix` (
  `ID` int(10) NOT NULL DEFAULT 0,
  `BillingId` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `CartDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_customer_master_before_recalc`
--

CREATE TABLE `backup_customer_master_before_recalc` (
  `id` int(11) NOT NULL DEFAULT 0,
  `CustomerName` varchar(255) NOT NULL,
  `CustomerContact` varchar(20) NOT NULL COMMENT 'Phone number (Guinean format)',
  `CustomerEmail` varchar(255) DEFAULT NULL,
  `CustomerAddress` text DEFAULT NULL,
  `CustomerRegdate` timestamp NULL DEFAULT current_timestamp(),
  `Status` enum('active','inactive') DEFAULT 'active',
  `TotalPurchases` decimal(12,2) DEFAULT 0.00 COMMENT 'Total lifetime purchases',
  `TotalDues` decimal(12,2) DEFAULT 0.00 COMMENT 'Current outstanding amount',
  `AdvanceBalance` decimal(12,2) DEFAULT 0.00 COMMENT 'Solde d''avance disponible',
  `CreditLimit` decimal(12,2) DEFAULT 0.00 COMMENT 'Credit limit for customer',
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `Notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_customer_master_correction`
--

CREATE TABLE `backup_customer_master_correction` (
  `id` int(11) NOT NULL DEFAULT 0,
  `CustomerName` varchar(255) NOT NULL,
  `CustomerContact` varchar(20) NOT NULL COMMENT 'Phone number (Guinean format)',
  `CustomerEmail` varchar(255) DEFAULT NULL,
  `CustomerAddress` text DEFAULT NULL,
  `CustomerRegdate` timestamp NULL DEFAULT current_timestamp(),
  `Status` enum('active','inactive') DEFAULT 'active',
  `TotalPurchases` decimal(12,2) DEFAULT 0.00 COMMENT 'Total lifetime purchases',
  `TotalDues` decimal(12,2) DEFAULT 0.00 COMMENT 'Current outstanding amount',
  `AdvanceBalance` decimal(12,2) DEFAULT 0.00 COMMENT 'Solde d''avance disponible',
  `CreditLimit` decimal(12,2) DEFAULT 0.00 COMMENT 'Credit limit for customer',
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `Notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_customer_master_pre_advance`
--

CREATE TABLE `backup_customer_master_pre_advance` (
  `id` int(11) NOT NULL,
  `CustomerName` varchar(255) NOT NULL,
  `CustomerContact` varchar(20) NOT NULL COMMENT 'Phone number (Guinean format)',
  `CustomerEmail` varchar(255) DEFAULT NULL,
  `CustomerAddress` text DEFAULT NULL,
  `CustomerRegdate` timestamp NULL DEFAULT current_timestamp(),
  `Status` enum('active','inactive') DEFAULT 'active',
  `TotalPurchases` decimal(12,2) DEFAULT 0.00 COMMENT 'Total lifetime purchases',
  `TotalDues` decimal(12,2) DEFAULT 0.00 COMMENT 'Current outstanding amount',
  `AdvanceBalance` decimal(12,2) DEFAULT 0.00 COMMENT 'Solde d''avance disponible',
  `CreditLimit` decimal(12,2) DEFAULT 0.00 COMMENT 'Credit limit for customer',
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `Notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Master customer table for customer management';

-- --------------------------------------------------------

--
-- Structure de la table `backup_distribution_pre_migration`
--

CREATE TABLE `backup_distribution_pre_migration` (
  `ID` int(11) NOT NULL DEFAULT 0,
  `PaymentID` int(11) NOT NULL COMMENT 'ID du paiement dans tblpayments',
  `InvoiceID` int(11) NOT NULL COMMENT 'ID de la facture dans tblcustomer',
  `BillingNumber` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT 'Numéro de facture pour affichage',
  `AmountApplied` decimal(16,2) NOT NULL COMMENT 'Montant appliqué à cette facture',
  `IsAdvance` tinyint(1) DEFAULT 0 COMMENT '1 si c''est une avance, 0 sinon',
  `CreatedAt` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_rectif_date_10251`
--

CREATE TABLE `backup_rectif_date_10251` (
  `tbl` varchar(40) DEFAULT NULL,
  `id` bigint(20) DEFAULT NULL,
  `ancienne_date` datetime DEFAULT NULL,
  `nouvelle_date` datetime DEFAULT NULL,
  `detail` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_rectif_date_10256`
--

CREATE TABLE `backup_rectif_date_10256` (
  `tbl` varchar(40) DEFAULT NULL,
  `id` bigint(20) DEFAULT NULL,
  `ancienne_date` datetime DEFAULT NULL,
  `nouvelle_date` datetime DEFAULT NULL,
  `detail` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_stock_avant_correction_ecarts_20261017`
--

CREATE TABLE `backup_stock_avant_correction_ecarts_20261017` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `stock_avant` float DEFAULT NULL,
  `sauvegarde_le` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_stock_avant_correction_proformas_20261016`
--

CREATE TABLE `backup_stock_avant_correction_proformas_20261016` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `stock_avant` float DEFAULT NULL,
  `sauvegarde_le` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_stock_avant_inventaire_20261013`
--

CREATE TABLE `backup_stock_avant_inventaire_20261013` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `stock_avant` float DEFAULT NULL,
  `sauvegarde_le` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_stock_avant_inventaire_20261018`
--

CREATE TABLE `backup_stock_avant_inventaire_20261018` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `stock_avant` float DEFAULT NULL,
  `sauvegarde_le` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_stock_avant_retrait_doublons_20261016`
--

CREATE TABLE `backup_stock_avant_retrait_doublons_20261016` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `stock_avant` float DEFAULT NULL,
  `sauvegarde_le` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_suppr_signatures_20261013`
--

CREATE TABLE `backup_suppr_signatures_20261013` (
  `id` int(11) NOT NULL,
  `billing_number` varchar(20) NOT NULL,
  `token` varchar(64) NOT NULL,
  `signature_data` longtext DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_suppr_tblcart_20261013`
--

CREATE TABLE `backup_suppr_tblcart_20261013` (
  `ID` int(10) NOT NULL,
  `ProductId` int(5) DEFAULT NULL,
  `BillingId` varchar(10) DEFAULT NULL,
  `ProductQty` decimal(10,2) DEFAULT NULL,
  `Price` decimal(16,0) NOT NULL DEFAULT 0,
  `IsCheckOut` int(5) DEFAULT NULL,
  `CartDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `CartType` varchar(20) DEFAULT 'regular',
  `AdminID` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_suppr_tblcreditcart_20261013`
--

CREATE TABLE `backup_suppr_tblcreditcart_20261013` (
  `ID` int(10) NOT NULL,
  `ProductId` int(5) DEFAULT NULL,
  `BillingId` varchar(10) DEFAULT NULL,
  `ProductQty` decimal(10,2) DEFAULT NULL,
  `Price` decimal(16,0) DEFAULT NULL,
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
-- Structure de la table `backup_suppr_tblcustomer_20261013`
--

CREATE TABLE `backup_suppr_tblcustomer_20261013` (
  `ID` int(10) NOT NULL,
  `BillingNumber` varchar(120) DEFAULT NULL,
  `CustomerName` varchar(120) DEFAULT NULL,
  `MobileNumber` varchar(15) DEFAULT NULL,
  `ModeofPayment` varchar(50) DEFAULT NULL,
  `BillingDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `FinalAmount` int(14) NOT NULL DEFAULT 0,
  `Discount` decimal(10,2) DEFAULT 0.00,
  `Paid` decimal(16,0) NOT NULL DEFAULT 0,
  `Dues` decimal(16,0) NOT NULL DEFAULT 0,
  `customer_master_id` int(11) DEFAULT NULL COMMENT 'Link to customer master'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_tblcustomer_20260220`
--

CREATE TABLE `backup_tblcustomer_20260220` (
  `ID` int(10) NOT NULL,
  `BillingNumber` varchar(120) DEFAULT NULL,
  `CustomerName` varchar(120) DEFAULT NULL,
  `MobileNumber` varchar(15) DEFAULT NULL,
  `ModeofPayment` varchar(50) DEFAULT NULL,
  `BillingDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `FinalAmount` int(14) NOT NULL DEFAULT 0,
  `Discount` decimal(10,2) DEFAULT 0.00,
  `Paid` decimal(16,0) NOT NULL DEFAULT 0,
  `Dues` decimal(16,0) NOT NULL DEFAULT 0,
  `customer_master_id` int(11) DEFAULT NULL COMMENT 'Link to customer master'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_tblcustomer_before_paid_fix_3899`
--

CREATE TABLE `backup_tblcustomer_before_paid_fix_3899` (
  `ID` int(10) NOT NULL DEFAULT 0,
  `BillingNumber` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `CustomerName` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `MobileNumber` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ModeofPayment` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `BillingDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `FinalAmount` int(14) NOT NULL DEFAULT 0,
  `Discount` decimal(10,2) DEFAULT 0.00,
  `Paid` decimal(16,0) NOT NULL DEFAULT 0,
  `Dues` decimal(16,0) NOT NULL DEFAULT 0,
  `customer_master_id` int(11) DEFAULT NULL COMMENT 'Link to customer master'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_tblpayments_pre_migration`
--

CREATE TABLE `backup_tblpayments_pre_migration` (
  `ID` int(11) NOT NULL DEFAULT 0,
  `CustomerID` int(11) NOT NULL,
  `BillingNumber` varchar(100) NOT NULL,
  `PaymentAmount` int(16) NOT NULL,
  `PaymentDate` datetime NOT NULL DEFAULT current_timestamp(),
  `PaymentMethod` varchar(50) DEFAULT 'Cash',
  `ReferenceNumber` varchar(100) DEFAULT NULL,
  `BankAccountID` int(11) DEFAULT NULL COMMENT 'Reference to tblbankaccounts.ID',
  `Comments` text DEFAULT NULL,
  `EcheanceId` int(11) DEFAULT NULL COMMENT 'ID de l''échéance payée (référence vers tblcreditcart.ID)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `backup_triggers`
--

CREATE TABLE `backup_triggers` (
  `trigger_name` varchar(64) DEFAULT NULL,
  `action_timing` varchar(10) DEFAULT NULL,
  `event_manipulation` varchar(6) DEFAULT NULL,
  `definition` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `bak_restauration_master`
--

CREATE TABLE `bak_restauration_master` (
  `id` int(11) NOT NULL,
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `TotalPurchases` decimal(12,2) DEFAULT NULL,
  `TotalDues` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Structure de la table `ecarts_cible`
--

CREATE TABLE `ecarts_cible` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `compte` float DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `inventaire_18oct`
--

CREATE TABLE `inventaire_18oct` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) DEFAULT NULL,
  `compte` float DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
-- Structure de la table `tblarrival_modification_history`
--

CREATE TABLE `tblarrival_modification_history` (
  `ID` int(11) NOT NULL,
  `ArrivalItemID` int(11) NOT NULL COMMENT 'ID de l''article dans tblproductarrivals',
  `DeliveryNote` varchar(100) NOT NULL COMMENT 'Numéro d''arrivage',
  `ModifiedBy` int(11) NOT NULL COMMENT 'ID de l''admin qui a modifié',
  `ModificationDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `OldProductID` int(10) DEFAULT NULL,
  `OldQuantity` decimal(10,2) DEFAULT NULL,
  `OldCost` decimal(16,2) DEFAULT NULL,
  `NewProductID` int(10) DEFAULT NULL,
  `NewQuantity` decimal(10,2) DEFAULT NULL,
  `NewCost` decimal(16,2) DEFAULT NULL,
  `ChangesSummary` text NOT NULL COMMENT 'Résumé des modifications',
  `Reason` text NOT NULL COMMENT 'Raison de la modification'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Historique des modifications et suppressions d''arrivages';

-- --------------------------------------------------------

--
-- Structure de la table `tblbankaccounts`
--

CREATE TABLE `tblbankaccounts` (
  `ID` int(11) NOT NULL,
  `BankName` varchar(255) NOT NULL,
  `AccountNumber` varchar(255) NOT NULL,
  `AccountHolder` varchar(255) NOT NULL,
  `Branch` varchar(255) DEFAULT NULL,
  `CurrentBalance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `CreatedDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `Status` enum('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblcart`
--

CREATE TABLE `tblcart` (
  `ID` int(10) NOT NULL,
  `ProductId` int(5) DEFAULT NULL,
  `BillingId` varchar(10) DEFAULT NULL,
  `ProductQty` decimal(10,2) DEFAULT NULL,
  `Price` decimal(16,0) NOT NULL DEFAULT 0,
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
  `Amount` decimal(16,0) NOT NULL,
  `BalanceAfter` decimal(16,0) NOT NULL,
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
  `BillingId` varchar(10) DEFAULT NULL,
  `ProductQty` decimal(10,2) DEFAULT NULL,
  `Price` decimal(16,0) DEFAULT NULL,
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
  `FinalAmount` int(14) NOT NULL DEFAULT 0,
  `Discount` decimal(10,2) DEFAULT 0.00,
  `Paid` decimal(16,0) NOT NULL DEFAULT 0,
  `Dues` decimal(16,0) NOT NULL DEFAULT 0,
  `customer_master_id` int(11) DEFAULT NULL COMMENT 'Link to customer master'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déclencheurs `tblcustomer`
--
DELIMITER $$
CREATE TRIGGER `sync_master_after_invoice_delete` AFTER DELETE ON `tblcustomer` FOR EACH ROW BEGIN
    -- Vérifier que la facture était liée à un master
    IF OLD.customer_master_id IS NOT NULL AND OLD.customer_master_id > 0 THEN
        
        -- Mettre à jour le compte global
        UPDATE tblcustomer_master
        SET 
            TotalPurchases = TotalPurchases - OLD.FinalAmount,
            TotalDues = TotalDues - OLD.Dues
        WHERE id = OLD.customer_master_id;
        
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `sync_master_after_invoice_insert` AFTER INSERT ON `tblcustomer` FOR EACH ROW BEGIN
    -- Vérifier que la facture est liée à un master
    IF NEW.customer_master_id IS NOT NULL AND NEW.customer_master_id > 0 THEN
        
        -- Mettre à jour le compte global
        UPDATE tblcustomer_master
        SET 
            TotalPurchases = TotalPurchases + NEW.FinalAmount,
            TotalDues = TotalDues + NEW.Dues,
            LastPurchaseDate = NEW.BillingDate
        WHERE id = NEW.customer_master_id;
        
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `sync_master_after_invoice_update` AFTER UPDATE ON `tblcustomer` FOR EACH ROW BEGIN
    -- Vérifier que la facture est liée à un master
    IF NEW.customer_master_id IS NOT NULL AND NEW.customer_master_id > 0 THEN
        
        -- Calculer les différences
        SET @diffFinalAmount = NEW.FinalAmount - OLD.FinalAmount;
        SET @diffDues = NEW.Dues - OLD.Dues;
        
        -- Mettre à jour le compte global
        UPDATE tblcustomer_master
        SET 
            TotalPurchases = TotalPurchases + @diffFinalAmount,
            TotalDues = TotalDues + @diffDues
        WHERE id = NEW.customer_master_id;
        
        -- Si le master a changé, mettre à jour les deux
        IF OLD.customer_master_id != NEW.customer_master_id AND OLD.customer_master_id > 0 THEN
            -- Retirer de l'ancien master
            UPDATE tblcustomer_master
            SET 
                TotalPurchases = TotalPurchases - OLD.FinalAmount,
                TotalDues = TotalDues - OLD.Dues
            WHERE id = OLD.customer_master_id;
        END IF;
        
    END IF;
END
$$
DELIMITER ;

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
  `AdvanceBalance` decimal(12,2) DEFAULT 0.00 COMMENT 'Solde d''avance disponible',
  `CreditLimit` decimal(12,2) DEFAULT 0.00 COMMENT 'Credit limit for customer',
  `LastPurchaseDate` timestamp NULL DEFAULT NULL,
  `Notes` text DEFAULT NULL,
  `CurrentBalance` decimal(12,2) DEFAULT 0.00 COMMENT 'Solde actuel (positif=dette, négatif=avance)',
  `LastBalanceUpdate` timestamp NULL DEFAULT NULL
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
  `PaymentAmount` int(16) NOT NULL,
  `PaymentDate` datetime NOT NULL DEFAULT current_timestamp(),
  `PaymentMethod` varchar(50) DEFAULT 'Cash',
  `ReferenceNumber` varchar(100) DEFAULT NULL,
  `BankAccountID` int(11) DEFAULT NULL COMMENT 'Reference to tblbankaccounts.ID',
  `Comments` text DEFAULT NULL,
  `EcheanceId` int(11) DEFAULT NULL COMMENT 'ID de l''échéance payée (référence vers tblcreditcart.ID)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblpayment_invoice_distribution`
--

CREATE TABLE `tblpayment_invoice_distribution` (
  `ID` int(11) NOT NULL,
  `PaymentID` int(11) NOT NULL COMMENT 'ID du paiement dans tblpayments',
  `InvoiceID` int(11) NOT NULL COMMENT 'ID de la facture dans tblcustomer',
  `BillingNumber` varchar(120) NOT NULL COMMENT 'Numéro de facture pour affichage',
  `AmountApplied` decimal(16,2) NOT NULL COMMENT 'Montant appliqué à cette facture',
  `IsAdvance` tinyint(1) DEFAULT 0 COMMENT '1 si c''est une avance, 0 sinon',
  `CreatedAt` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Traçabilité de la répartition des paiements sur les factures';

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
  `Cost` decimal(16,0) NOT NULL DEFAULT 0,
  `Paid` decimal(16,0) NOT NULL DEFAULT 0,
  `Dues` decimal(16,0) NOT NULL DEFAULT 0,
  `Comments` varchar(255) DEFAULT NULL,
  `DeliveryNote` varchar(100) DEFAULT NULL COMMENT 'Numéro du bon de livraison',
  `DeliveryDate` date DEFAULT NULL COMMENT 'Date de livraison',
  `LastModifiedBy` int(11) DEFAULT NULL COMMENT 'Dernier admin ayant modifié',
  `LastModifiedDate` timestamp NULL DEFAULT NULL COMMENT 'Date de dernière modification'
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
  `Stock` float DEFAULT NULL,
  `Price` decimal(10,0) DEFAULT NULL,
  `Status` int(2) DEFAULT NULL,
  `CreationDate` timestamp NULL DEFAULT current_timestamp(),
  `CostPrice` decimal(10,2) NOT NULL DEFAULT 0.00,
  `TargetMargin` decimal(5,2) NOT NULL DEFAULT 0.00,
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
  `ReturnDate` datetime NOT NULL COMMENT 'Date et heure du retour',
  `ProductID` int(11) NOT NULL,
  `Quantity` decimal(10,2) NOT NULL,
  `Reason` varchar(255) DEFAULT NULL,
  `ReturnPrice` decimal(16,0) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsalaryadvances`
--

CREATE TABLE `tblsalaryadvances` (
  `ID` int(11) NOT NULL,
  `EmployeeID` int(11) NOT NULL,
  `AdvanceDate` date NOT NULL,
  `Amount` decimal(16,0) NOT NULL,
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
  `Amount` decimal(16,0) NOT NULL,
  `PaymentMethod` enum('cash','bank_transfer','check','mobile_money') DEFAULT 'bank_transfer',
  `PayrollPeriod` varchar(50) DEFAULT NULL,
  `Description` text DEFAULT NULL,
  `ProcessedBy` varchar(100) DEFAULT NULL,
  `Status` enum('pending','completed','cancelled') DEFAULT 'completed',
  `CreatedDate` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tblsms_log`
--

CREATE TABLE `tblsms_log` (
  `ID` int(11) NOT NULL,
  `CustomerMasterID` int(11) DEFAULT NULL,
  `OpKey` varchar(255) NOT NULL DEFAULT '',
  `Phone` varchar(20) DEFAULT NULL,
  `OperationType` varchar(30) NOT NULL,
  `Amount` decimal(15,2) DEFAULT NULL,
  `Message` varchar(700) NOT NULL,
  `Success` tinyint(1) NOT NULL DEFAULT 0,
  `HttpCode` int(11) DEFAULT NULL,
  `ErrorText` varchar(255) DEFAULT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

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
  `Quantity` decimal(10,2) NOT NULL,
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
  `Comments` text DEFAULT NULL,
  `LastUpdated` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp() COMMENT 'Date de dernière mise à jour du solde'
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
-- Structure de la table `tbl_customer_advances`
--

CREATE TABLE `tbl_customer_advances` (
  `ID` int(11) NOT NULL,
  `CustomerMasterID` int(11) NOT NULL COMMENT 'Référence vers tblcustomer_master.id',
  `AdvanceType` enum('deposit','refund','usage','adjustment') NOT NULL DEFAULT 'deposit' COMMENT 'Type: dépôt, remboursement, utilisation, ajustement',
  `Amount` decimal(16,0) NOT NULL COMMENT 'Montant positif pour dépôt, négatif pour utilisation/remboursement',
  `BalanceAfter` decimal(12,2) NOT NULL COMMENT 'Solde après cette transaction',
  `PaymentMethod` varchar(50) DEFAULT 'cash' COMMENT 'Mode de paiement: cash, virement, etc.',
  `BankAccountID` int(11) DEFAULT NULL COMMENT 'Compte bancaire si virement/chèque',
  `ReferenceNumber` varchar(100) DEFAULT NULL COMMENT 'Référence chèque/virement',
  `RelatedInvoice` varchar(50) DEFAULT NULL COMMENT 'Facture liée si utilisation d''avance',
  `Comments` text DEFAULT NULL COMMENT 'Commentaires',
  `ProcessedBy` int(11) NOT NULL COMMENT 'Admin qui a traité l''opération',
  `ProcessedDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `Status` enum('active','cancelled') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Gestion des avances clients';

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
-- Structure de la table `tbl_invoice_signatures`
--

CREATE TABLE `tbl_invoice_signatures` (
  `id` int(11) NOT NULL,
  `billing_number` varchar(20) NOT NULL,
  `token` varchar(64) NOT NULL,
  `signature_data` longtext DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_pages`
--

CREATE TABLE `tbl_pages` (
  `id` int(11) NOT NULL,
  `file` varchar(100) NOT NULL,
  `label` varchar(100) NOT NULL,
  `section` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_proformas`
--

CREATE TABLE `tbl_proformas` (
  `id` int(11) NOT NULL,
  `proforma_number` varchar(20) NOT NULL,
  `customer_master_id` int(11) DEFAULT NULL,
  `customer_name` varchar(255) NOT NULL,
  `customer_contact` varchar(20) DEFAULT NULL,
  `proforma_date` date NOT NULL,
  `validity_days` int(11) DEFAULT 7,
  `expiry_date` date DEFAULT NULL,
  `total_amount` decimal(16,2) DEFAULT 0.00,
  `discount` decimal(16,2) DEFAULT 0.00,
  `net_amount` decimal(16,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `status` enum('draft','sent','accepted','rejected','expired','converted') DEFAULT 'draft',
  `converted_to` varchar(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_proforma_items`
--

CREATE TABLE `tbl_proforma_items` (
  `id` int(11) NOT NULL,
  `proforma_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(16,2) NOT NULL DEFAULT 0.00,
  `total_price` decimal(16,2) NOT NULL DEFAULT 0.00,
  `type_echeance` varchar(20) DEFAULT 'immediat',
  `nombre_jours` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tbl_proforma_signatures`
--

CREATE TABLE `tbl_proforma_signatures` (
  `id` int(11) NOT NULL,
  `proforma_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `signature_data` longtext DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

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
-- Structure de la table `tbl_refund_transactions`
--

CREATE TABLE `tbl_refund_transactions` (
  `id` int(11) NOT NULL,
  `customer_master_id` int(11) NOT NULL,
  `transaction_date` datetime DEFAULT current_timestamp(),
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('cash','bank_transfer','check','mobile') DEFAULT 'cash',
  `reference` varchar(100) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `processed_by` int(11) DEFAULT NULL,
  `status` enum('pending','completed','cancelled') DEFAULT 'completed',
  `receipt_number` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
-- Structure de la table `tbl_user_page_access`
--

CREATE TABLE `tbl_user_page_access` (
  `user_id` int(11) NOT NULL,
  `page_id` int(11) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `v_arrival_statistics`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `v_arrival_statistics` (
`DeliveryNote` varchar(100)
,`ArrivalDate` date
,`SupplierName` varchar(200)
,`ProductCount` bigint(21)
,`TotalQuantity` decimal(32,0)
,`TotalCost` decimal(38,0)
,`ModificationCount` bigint(21)
,`LastModification` timestamp
);

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `v_customer_advance_summary`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `v_customer_advance_summary` (
`CustomerID` int(11)
,`CustomerName` varchar(255)
,`CustomerContact` varchar(20)
,`AdvanceBalance` decimal(12,2)
,`TotalTransactions` bigint(21)
,`TotalDeposits` decimal(38,0)
,`TotalUsage` decimal(38,0)
,`TotalRefunds` decimal(38,0)
,`LastAdvanceDate` timestamp
);

-- --------------------------------------------------------

--
-- Structure de la table `v_customer_overview`
--

CREATE TABLE `v_customer_overview` (
  `id` int(11) DEFAULT NULL,
  `CustomerName` varchar(255) DEFAULT NULL,
  `CustomerContact` varchar(20) DEFAULT NULL,
  `CustomerEmail` varchar(255) DEFAULT NULL,
  `CustomerAddress` text DEFAULT NULL,
  `CustomerRegdate` timestamp NULL DEFAULT NULL,
  `Status` enum('active','inactive') DEFAULT NULL,
  `TotalInvoices` bigint(21) DEFAULT NULL,
  `TotalPurchases` decimal(35,0) DEFAULT NULL,
  `TotalPaid` decimal(36,2) DEFAULT NULL,
  `TotalDues` decimal(36,2) DEFAULT NULL,
  `LastPurchaseDate` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `v_proforma_details`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `v_proforma_details` (
`id` int(11)
,`proforma_number` varchar(20)
,`customer_master_id` int(11)
,`customer_name` varchar(255)
,`customer_contact` varchar(20)
,`proforma_date` date
,`validity_days` int(11)
,`expiry_date` date
,`total_amount` decimal(16,2)
,`discount` decimal(16,2)
,`net_amount` decimal(16,2)
,`notes` text
,`status` enum('draft','sent','accepted','rejected','expired','converted')
,`converted_to` varchar(20)
,`created_by` int(11)
,`created_at` timestamp
,`creator_name` varchar(200)
,`creator_email` varchar(200)
,`master_customer_name` varchar(255)
,`master_customer_contact` varchar(20)
,`customer_total_dues` decimal(12,2)
,`items_count` bigint(21)
,`total_quantity` decimal(32,2)
);

-- --------------------------------------------------------

--
-- Doublure de structure pour la vue `v_proforma_summary`
-- (Voir ci-dessous la vue réelle)
--
CREATE TABLE `v_proforma_summary` (
`customer_master_id` int(11)
,`CustomerName` varchar(255)
,`CustomerContact` varchar(20)
,`total_proformas` bigint(21)
,`draft_count` bigint(21)
,`sent_count` bigint(21)
,`accepted_count` bigint(21)
,`converted_count` bigint(21)
,`total_value` decimal(38,2)
,`last_proforma_date` timestamp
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
-- Index pour la table `backup_customer_master_pre_advance`
--
ALTER TABLE `backup_customer_master_pre_advance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_contact` (`CustomerContact`),
  ADD KEY `idx_customer_email` (`CustomerEmail`),
  ADD KEY `idx_customer_name` (`CustomerName`),
  ADD KEY `idx_status` (`Status`);

--
-- Index pour la table `backup_stock_avant_correction_ecarts_20261017`
--
ALTER TABLE `backup_stock_avant_correction_ecarts_20261017`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `backup_stock_avant_correction_proformas_20261016`
--
ALTER TABLE `backup_stock_avant_correction_proformas_20261016`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `backup_stock_avant_inventaire_20261013`
--
ALTER TABLE `backup_stock_avant_inventaire_20261013`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `backup_stock_avant_inventaire_20261018`
--
ALTER TABLE `backup_stock_avant_inventaire_20261018`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `backup_stock_avant_retrait_doublons_20261016`
--
ALTER TABLE `backup_stock_avant_retrait_doublons_20261016`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `backup_suppr_signatures_20261013`
--
ALTER TABLE `backup_suppr_signatures_20261013`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `billing_number` (`billing_number`);

--
-- Index pour la table `backup_suppr_tblcart_20261013`
--
ALTER TABLE `backup_suppr_tblcart_20261013`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `wdbi_productid_ischeckout_cartdate_813df777cef7` (`ProductId`,`IsCheckOut`,`CartDate`),
  ADD KEY `wdbi_adminid_ischeckout_billingid_cartdate_c1c32fb048f7` (`AdminID`,`IsCheckOut`,`BillingId`,`CartDate`),
  ADD KEY `wdbi_adminid_ischeckout_productid_productqty_3bd8d6f0a4c4` (`AdminID`,`IsCheckOut`,`ProductId`,`ProductQty`),
  ADD KEY `wdbi_adminid_ischeckout_id_72ff1ca6905f` (`AdminID`,`IsCheckOut`,`ID`);

--
-- Index pour la table `backup_suppr_tblcreditcart_20261013`
--
ALTER TABLE `backup_suppr_tblcreditcart_20261013`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_date_echeance` (`DateEcheance`),
  ADD KEY `idx_statut_echeance` (`StatutEcheance`),
  ADD KEY `idx_type_echeance` (`TypeEcheance`),
  ADD KEY `wdbi_productid_ischeckout_cartdate_813df777cef7` (`ProductId`,`IsCheckOut`,`CartDate`);

--
-- Index pour la table `backup_suppr_tblcustomer_20261013`
--
ALTER TABLE `backup_suppr_tblcustomer_20261013`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `unique_billing` (`BillingNumber`),
  ADD KEY `idx_customer_master_id` (`customer_master_id`);

--
-- Index pour la table `backup_tblcustomer_20260220`
--
ALTER TABLE `backup_tblcustomer_20260220`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `unique_billing` (`BillingNumber`),
  ADD KEY `idx_customer_master_id` (`customer_master_id`);

--
-- Index pour la table `bak_restauration_master`
--
ALTER TABLE `bak_restauration_master`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `ecarts_cible`
--
ALTER TABLE `ecarts_cible`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `inventaire_18oct`
--
ALTER TABLE `inventaire_18oct`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `tbladmin`
--
ALTER TABLE `tbladmin`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblarrival_modification_history`
--
ALTER TABLE `tblarrival_modification_history`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_delivery_note` (`DeliveryNote`),
  ADD KEY `idx_arrival_item` (`ArrivalItemID`),
  ADD KEY `idx_modified_by` (`ModifiedBy`),
  ADD KEY `idx_modification_date` (`ModificationDate`);

--
-- Index pour la table `tblbankaccounts`
--
ALTER TABLE `tblbankaccounts`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblcart`
--
ALTER TABLE `tblcart`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `wdbi_productid_ischeckout_cartdate_813df777cef7` (`ProductId`,`IsCheckOut`,`CartDate`),
  ADD KEY `wdbi_adminid_ischeckout_billingid_cartdate_c1c32fb048f7` (`AdminID`,`IsCheckOut`,`BillingId`,`CartDate`),
  ADD KEY `wdbi_adminid_ischeckout_productid_productqty_3bd8d6f0a4c4` (`AdminID`,`IsCheckOut`,`ProductId`,`ProductQty`),
  ADD KEY `wdbi_adminid_ischeckout_id_72ff1ca6905f` (`AdminID`,`IsCheckOut`,`ID`),
  ADD KEY `wdbi_billingid_ischeckout_adminid_2a2cccce6ad0` (`BillingId`,`IsCheckOut`,`AdminID`),
  ADD KEY `wdbi_billingid_productid_id_58940bf19112` (`BillingId`,`ProductId`,`ID`);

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
  ADD KEY `idx_type_echeance` (`TypeEcheance`),
  ADD KEY `wdbi_productid_ischeckout_cartdate_813df777cef7` (`ProductId`,`IsCheckOut`,`CartDate`),
  ADD KEY `wdbi_billingid_adminid_62b07fb532d2` (`BillingId`,`AdminID`);

--
-- Index pour la table `tblcustomer`
--
ALTER TABLE `tblcustomer`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `unique_billing` (`BillingNumber`),
  ADD KEY `idx_customer_master_id` (`customer_master_id`);

--
-- Index pour la table `tblcustomer_master`
--
ALTER TABLE `tblcustomer_master`
  ADD PRIMARY KEY (`id`),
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
  ADD KEY `idx_customer_id` (`CustomerID`),
  ADD KEY `idx_bank_account_id` (`BankAccountID`);

--
-- Index pour la table `tblpayment_invoice_distribution`
--
ALTER TABLE `tblpayment_invoice_distribution`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_payment` (`PaymentID`),
  ADD KEY `idx_invoice` (`InvoiceID`),
  ADD KEY `idx_billing` (`BillingNumber`);

--
-- Index pour la table `tblproductarrivals`
--
ALTER TABLE `tblproductarrivals`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_productarrivals_productid_date` (`ProductID`,`ArrivalDate`),
  ADD KEY `idx_delivery_note` (`DeliveryNote`),
  ADD KEY `idx_product_arrival` (`ProductID`,`ArrivalDate`);

--
-- Index pour la table `tblproducts`
--
ALTER TABLE `tblproducts`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_products_costprice` (`CostPrice`),
  ADD KEY `idx_products_margin` (`TargetMargin`);

--
-- Index pour la table `tblreturns`
--
ALTER TABLE `tblreturns`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `wdbi_productid_returndate_656631eaa0a9` (`ProductID`,`ReturnDate`);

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
-- Index pour la table `tblsms_log`
--
ALTER TABLE `tblsms_log`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_client` (`CustomerMasterID`,`CreatedAt`);

--
-- Index pour la table `tblstock_alerts`
--
ALTER TABLE `tblstock_alerts`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblstock_forecasts`
--
ALTER TABLE `tblstock_forecasts`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblstock_movements`
--
ALTER TABLE `tblstock_movements`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tblsubcategory`
--
ALTER TABLE `tblsubcategory`
  ADD PRIMARY KEY (`ID`);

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
-- Index pour la table `tbl_customer_advances`
--
ALTER TABLE `tbl_customer_advances`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_customer_date` (`CustomerMasterID`,`ProcessedDate`),
  ADD KEY `idx_advance_type` (`AdvanceType`),
  ADD KEY `idx_status` (`Status`),
  ADD KEY `BankAccountID` (`BankAccountID`),
  ADD KEY `ProcessedBy` (`ProcessedBy`),
  ADD KEY `idx_customer_advances_invoice` (`RelatedInvoice`),
  ADD KEY `idx_customer_advances_payment_method` (`PaymentMethod`);

--
-- Index pour la table `tbl_daily_sales_summary`
--
ALTER TABLE `tbl_daily_sales_summary`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tbl_invoice_signatures`
--
ALTER TABLE `tbl_invoice_signatures`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `billing_number` (`billing_number`);

--
-- Index pour la table `tbl_pages`
--
ALTER TABLE `tbl_pages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `file` (`file`);

--
-- Index pour la table `tbl_proformas`
--
ALTER TABLE `tbl_proformas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_proforma_customer` (`customer_name`,`proforma_date`);

--
-- Index pour la table `tbl_proforma_items`
--
ALTER TABLE `tbl_proforma_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_proforma_id` (`proforma_id`),
  ADD KEY `idx_items_product` (`product_id`,`proforma_id`);

--
-- Index pour la table `tbl_proforma_signatures`
--
ALTER TABLE `tbl_proforma_signatures`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `proforma_id` (`proforma_id`);

--
-- Index pour la table `tbl_quick_sales_log`
--
ALTER TABLE `tbl_quick_sales_log`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `tbl_refund_transactions`
--
ALTER TABLE `tbl_refund_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `customer_master_id` (`customer_master_id`);

--
-- Index pour la table `tbl_sms_logs`
--
ALTER TABLE `tbl_sms_logs`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `tbl_user_page_access`
--
ALTER TABLE `tbl_user_page_access`
  ADD PRIMARY KEY (`user_id`,`page_id`),
  ADD KEY `fk_p` (`page_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `backup_customer_master_pre_advance`
--
ALTER TABLE `backup_customer_master_pre_advance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `backup_suppr_signatures_20261013`
--
ALTER TABLE `backup_suppr_signatures_20261013`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `backup_suppr_tblcart_20261013`
--
ALTER TABLE `backup_suppr_tblcart_20261013`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `backup_suppr_tblcreditcart_20261013`
--
ALTER TABLE `backup_suppr_tblcreditcart_20261013`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `backup_suppr_tblcustomer_20261013`
--
ALTER TABLE `backup_suppr_tblcustomer_20261013`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `backup_tblcustomer_20260220`
--
ALTER TABLE `backup_tblcustomer_20260220`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbladmin`
--
ALTER TABLE `tbladmin`
  MODIFY `ID` int(10) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblarrival_modification_history`
--
ALTER TABLE `tblarrival_modification_history`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblbankaccounts`
--
ALTER TABLE `tblbankaccounts`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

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
-- AUTO_INCREMENT pour la table `tblpayment_invoice_distribution`
--
ALTER TABLE `tblpayment_invoice_distribution`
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
-- AUTO_INCREMENT pour la table `tblreturns`
--
ALTER TABLE `tblreturns`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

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
-- AUTO_INCREMENT pour la table `tblsms_log`
--
ALTER TABLE `tblsms_log`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblstock_alerts`
--
ALTER TABLE `tblstock_alerts`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblstock_forecasts`
--
ALTER TABLE `tblstock_forecasts`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tblstock_movements`
--
ALTER TABLE `tblstock_movements`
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

--
-- AUTO_INCREMENT pour la table `tbl_customer_advances`
--
ALTER TABLE `tbl_customer_advances`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_daily_sales_summary`
--
ALTER TABLE `tbl_daily_sales_summary`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_invoice_signatures`
--
ALTER TABLE `tbl_invoice_signatures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_pages`
--
ALTER TABLE `tbl_pages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_proformas`
--
ALTER TABLE `tbl_proformas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_proforma_items`
--
ALTER TABLE `tbl_proforma_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_proforma_signatures`
--
ALTER TABLE `tbl_proforma_signatures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_quick_sales_log`
--
ALTER TABLE `tbl_quick_sales_log`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_refund_transactions`
--
ALTER TABLE `tbl_refund_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tbl_sms_logs`
--
ALTER TABLE `tbl_sms_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Structure de la vue `v_arrival_statistics`
--
DROP TABLE IF EXISTS `v_arrival_statistics`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_arrival_statistics`  AS SELECT `a`.`DeliveryNote` AS `DeliveryNote`, min(`a`.`ArrivalDate`) AS `ArrivalDate`, `s`.`SupplierName` AS `SupplierName`, count(distinct `a`.`ProductID`) AS `ProductCount`, sum(`a`.`Quantity`) AS `TotalQuantity`, sum(`a`.`Cost`) AS `TotalCost`, count(`h`.`ID`) AS `ModificationCount`, max(`h`.`ModificationDate`) AS `LastModification` FROM ((`tblproductarrivals` `a` left join `tblsupplier` `s` on(`a`.`SupplierID` = `s`.`ID`)) left join `tblarrival_modification_history` `h` on(`a`.`DeliveryNote` = `h`.`DeliveryNote`)) WHERE `a`.`DeliveryNote` is not null AND `a`.`DeliveryNote` <> '' GROUP BY `a`.`DeliveryNote`, `s`.`SupplierName` ;

-- --------------------------------------------------------

--
-- Structure de la vue `v_customer_advance_summary`
--
DROP TABLE IF EXISTS `v_customer_advance_summary`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_customer_advance_summary`  AS SELECT `cm`.`id` AS `CustomerID`, `cm`.`CustomerName` AS `CustomerName`, `cm`.`CustomerContact` AS `CustomerContact`, `cm`.`AdvanceBalance` AS `AdvanceBalance`, count(`ca`.`ID`) AS `TotalTransactions`, coalesce(sum(case when `ca`.`AdvanceType` = 'deposit' then `ca`.`Amount` else 0 end),0) AS `TotalDeposits`, coalesce(sum(case when `ca`.`AdvanceType` = 'usage' then abs(`ca`.`Amount`) else 0 end),0) AS `TotalUsage`, coalesce(sum(case when `ca`.`AdvanceType` = 'refund' then abs(`ca`.`Amount`) else 0 end),0) AS `TotalRefunds`, max(`ca`.`ProcessedDate`) AS `LastAdvanceDate` FROM (`tblcustomer_master` `cm` left join `tbl_customer_advances` `ca` on(`cm`.`id` = `ca`.`CustomerMasterID` and `ca`.`Status` = 'active')) GROUP BY `cm`.`id`, `cm`.`CustomerName`, `cm`.`CustomerContact`, `cm`.`AdvanceBalance` ;

-- --------------------------------------------------------

--
-- Structure de la vue `v_proforma_details`
--
DROP TABLE IF EXISTS `v_proforma_details`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_proforma_details`  AS SELECT `p`.`id` AS `id`, `p`.`proforma_number` AS `proforma_number`, `p`.`customer_master_id` AS `customer_master_id`, `p`.`customer_name` AS `customer_name`, `p`.`customer_contact` AS `customer_contact`, `p`.`proforma_date` AS `proforma_date`, `p`.`validity_days` AS `validity_days`, `p`.`expiry_date` AS `expiry_date`, `p`.`total_amount` AS `total_amount`, `p`.`discount` AS `discount`, `p`.`net_amount` AS `net_amount`, `p`.`notes` AS `notes`, `p`.`status` AS `status`, `p`.`converted_to` AS `converted_to`, `p`.`created_by` AS `created_by`, `p`.`created_at` AS `created_at`, `a`.`AdminName` AS `creator_name`, `a`.`Email` AS `creator_email`, `cm`.`CustomerName` AS `master_customer_name`, `cm`.`CustomerContact` AS `master_customer_contact`, `cm`.`TotalDues` AS `customer_total_dues`, count(`pi`.`id`) AS `items_count`, sum(`pi`.`quantity`) AS `total_quantity` FROM (((`tbl_proformas` `p` left join `tbladmin` `a` on(`a`.`ID` = `p`.`created_by`)) left join `tblcustomer_master` `cm` on(`cm`.`id` = `p`.`customer_master_id`)) left join `tbl_proforma_items` `pi` on(`pi`.`proforma_id` = `p`.`id`)) GROUP BY `p`.`id` ;

-- --------------------------------------------------------

--
-- Structure de la vue `v_proforma_summary`
--
DROP TABLE IF EXISTS `v_proforma_summary`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v_proforma_summary`  AS SELECT `cm`.`id` AS `customer_master_id`, `cm`.`CustomerName` AS `CustomerName`, `cm`.`CustomerContact` AS `CustomerContact`, count(`p`.`id`) AS `total_proformas`, count(case when `p`.`status` = 'draft' then 1 end) AS `draft_count`, count(case when `p`.`status` = 'sent' then 1 end) AS `sent_count`, count(case when `p`.`status` = 'accepted' then 1 end) AS `accepted_count`, count(case when `p`.`status` = 'converted' then 1 end) AS `converted_count`, sum(`p`.`net_amount`) AS `total_value`, max(`p`.`created_at`) AS `last_proforma_date` FROM (`tblcustomer_master` `cm` left join `tbl_proformas` `p` on(`p`.`customer_master_id` = `cm`.`id`)) GROUP BY `cm`.`id`, `cm`.`CustomerName`, `cm`.`CustomerContact` ;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `tbl_customer_advances`
--
ALTER TABLE `tbl_customer_advances`
  ADD CONSTRAINT `tbl_customer_advances_ibfk_1` FOREIGN KEY (`CustomerMasterID`) REFERENCES `tblcustomer_master` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tbl_customer_advances_ibfk_2` FOREIGN KEY (`BankAccountID`) REFERENCES `tblbankaccounts` (`ID`) ON DELETE SET NULL,
  ADD CONSTRAINT `tbl_customer_advances_ibfk_3` FOREIGN KEY (`ProcessedBy`) REFERENCES `tbladmin` (`ID`);

--
-- Contraintes pour la table `tbl_refund_transactions`
--
ALTER TABLE `tbl_refund_transactions`
  ADD CONSTRAINT `tbl_refund_transactions_ibfk_1` FOREIGN KEY (`customer_master_id`) REFERENCES `tblcustomer_master` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
