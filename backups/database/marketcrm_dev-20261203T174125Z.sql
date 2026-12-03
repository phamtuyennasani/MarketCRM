-- MySQL dump 10.13  Distrib 9.6.0, for Win64 (x86_64)
--
-- Host: localhost    Database: marketcrm_dev
-- ------------------------------------------------------
-- Server version	9.6.0

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `attachments`
--

DROP TABLE IF EXISTS `attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `attachments` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `purpose` varchar(32) NOT NULL DEFAULT 'PRODUCT_IMAGE',
  `disk` varchar(40) NOT NULL DEFAULT 'local',
  `path` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `size` bigint unsigned NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `bound_source_type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `bound_source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `attachments_site_id_foreign` (`site_id`),
  KEY `attachments_owner_user_id_created_at_index` (`owner_user_id`,`created_at`),
  KEY `attachments_bound_source_index` (`bound_source_type`,`bound_source_id`),
  CONSTRAINT `attachments_owner_user_id_foreign` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `attachments_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `attachments_bound_source_check` CHECK ((((`bound_source_type` is null) and (`bound_source_id` is null)) or ((`bound_source_type` is not null) and (`bound_source_id` is not null) and (`bound_source_type` in (_utf8mb4'WASTE_DOCUMENT',_utf8mb4'STOCK_COUNT',_utf8mb4'STOCK_CONDITION_CHANGE',_utf8mb4'SALE_RETURN')))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attachments`
--

LOCK TABLES `attachments` WRITE;
/*!40000 ALTER TABLE `attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `operation` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_key` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `action` varchar(100) NOT NULL,
  `document_id` varchar(191) DEFAULT NULL,
  `before_data` json NOT NULL,
  `after_data` json NOT NULL,
  `recorded_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_operation_request_key_index` (`operation`,`request_key`),
  KEY `audit_logs_site_id_recorded_at_index` (`site_id`,`recorded_at`),
  KEY `audit_logs_actor_user_id_foreign` (`actor_user_id`),
  CONSTRAINT `audit_logs_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `audit_logs_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES ('01a23579-c401-787e-a7f0-f1b0e754ca46','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.save','demo-opening-save-D01','inventory.opening.draft_saved','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.209422'),('01a23579-c404-7eb4-813a-368822fb5879','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.save','demo-opening-save-D01','command.completed','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.212859'),('01a23579-c42d-7cac-be28-aded3d27c825','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.post','demo-opening-post-D01','inventory.opening.posted','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.253694Z\", \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\", \"stock_event_id\": \"01a23579-c429-77f7-8efb-347a41bf8a74\", \"business_period_id\": null}','2026-12-02 06:38:22.253729'),('01a23579-c42f-7ebc-b40a-041365a96a28','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.post','demo-opening-post-D01','command.completed','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.255865'),('01a23579-c436-7e93-8c3c-06b80f5f3765','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.save','demo-opening-save-D02','inventory.opening.draft_saved','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.262839'),('01a23579-c439-739d-89e4-977bd4f0a586','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.save','demo-opening-save-D02','command.completed','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.265167'),('01a23579-c44e-750a-9d55-8abe24312650','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.post','demo-opening-post-D02','inventory.opening.posted','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.286222Z\", \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\", \"stock_event_id\": \"01a23579-c44c-7083-9210-700e39463c47\", \"business_period_id\": null}','2026-12-02 06:38:22.286254'),('01a23579-c450-7916-922a-c3c790f3a3b3','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.post','demo-opening-post-D02','command.completed','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.288508'),('01a23579-c456-70c8-8306-708bfb454722','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.save','demo-opening-save-D03','inventory.opening.draft_saved','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.293992'),('01a23579-c458-718d-afd8-7df19a12d7cd','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.save','demo-opening-save-D03','command.completed','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.296034'),('01a23579-c468-773b-a744-322b3f2db0f2','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.post','demo-opening-post-D03','inventory.opening.posted','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.312330Z\", \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\", \"stock_event_id\": \"01a23579-c467-74f5-a861-49d70eaf8b24\", \"business_period_id\": null}','2026-12-02 06:38:22.312368'),('01a23579-c46f-7399-8451-92e45789d1da','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.post','demo-opening-post-D03','command.completed','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.319152'),('01a23579-c476-7578-a0b8-cb29e2837759','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.save','demo-opening-save-D04','inventory.opening.draft_saved','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.326280'),('01a23579-c478-7420-aca3-44bc888fcb4e','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.save','demo-opening-save-D04','command.completed','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.328203'),('01a23579-c487-70c4-a40b-e2cf791a199a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.post','demo-opening-post-D04','inventory.opening.posted','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.342950Z\", \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\", \"stock_event_id\": \"01a23579-c485-7897-8896-9c9dbfc11e46\", \"business_period_id\": null}','2026-12-02 06:38:22.342986'),('01a23579-c489-7122-9cc7-d3d7b5008f08','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.post','demo-opening-post-D04','command.completed','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.345017');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_devices`
--

DROP TABLE IF EXISTS `auth_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_devices` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_id` bigint unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `platform` varchar(20) NOT NULL,
  `last_seen_at` datetime(6) DEFAULT NULL,
  `revoked_at` datetime(6) DEFAULT NULL,
  `expires_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `auth_devices_token_id_unique` (`token_id`),
  KEY `auth_devices_user_id_revoked_at_index` (`user_id`,`revoked_at`),
  CONSTRAINT `auth_devices_token_id_foreign` FOREIGN KEY (`token_id`) REFERENCES `personal_access_tokens` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `auth_devices_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_devices`
--

LOCK TABLES `auth_devices` WRITE;
/*!40000 ALTER TABLE `auth_devices` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_devices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `business_period_sites`
--

DROP TABLE IF EXISTS `business_period_sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_period_sites` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `participation_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PARTICIPATING',
  `skip_reason` varchar(500) DEFAULT NULL,
  `skipped_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `skipped_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `business_period_sites_period_site_unique` (`business_period_id`,`site_id`),
  KEY `business_period_sites_site_id_foreign` (`site_id`),
  KEY `business_period_sites_skipped_by_foreign` (`skipped_by`),
  CONSTRAINT `business_period_sites_business_period_id_foreign` FOREIGN KEY (`business_period_id`) REFERENCES `business_periods` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_period_sites_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_period_sites_skipped_by_foreign` FOREIGN KEY (`skipped_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_period_sites_skip_check` CHECK ((((`participation_status` = _utf8mb4'SKIPPED') and (`skip_reason` is not null) and (char_length(trim(`skip_reason`)) > 0) and (`skipped_by` is not null) and (`skipped_at` is not null)) or ((`participation_status` <> _utf8mb4'SKIPPED') and (`skip_reason` is null) and (`skipped_by` is null) and (`skipped_at` is null)))),
  CONSTRAINT `business_period_sites_status_check` CHECK ((`participation_status` in (_utf8mb4'NOT_OPERATING',_utf8mb4'PARTICIPATING',_utf8mb4'SKIPPED')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `business_period_sites`
--

LOCK TABLES `business_period_sites` WRITE;
/*!40000 ALTER TABLE `business_period_sites` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_period_sites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `business_periods`
--

DROP TABLE IF EXISTS `business_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_periods` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `label` varchar(100) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `timezone` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `activated_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activated_at` datetime(6) DEFAULT NULL,
  `closed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `active_slot` tinyint unsigned GENERATED ALWAYS AS ((case when (`status` = _ascii'ACTIVE') then 1 else NULL end)) STORED,
  `live_start_date` date GENERATED ALWAYS AS ((case when (`status` <> _ascii'CANCELLED') then `start_date` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `business_periods_code_unique` (`code`),
  UNIQUE KEY `business_periods_active_slot_unique` (`active_slot`),
  UNIQUE KEY `business_periods_live_start_date_unique` (`live_start_date`),
  KEY `business_periods_created_by_foreign` (`created_by`),
  KEY `business_periods_activated_by_foreign` (`activated_by`),
  KEY `business_periods_closed_by_foreign` (`closed_by`),
  CONSTRAINT `business_periods_activated_by_foreign` FOREIGN KEY (`activated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_periods_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_periods_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `business_periods_dates_check` CHECK ((`end_date` = (`start_date` + interval 1 day))),
  CONSTRAINT `business_periods_status_check` CHECK ((`status` in (_utf8mb4'DRAFT',_utf8mb4'ACTIVE',_utf8mb4'CLOSING',_utf8mb4'CLOSED',_utf8mb4'CANCELLED'))),
  CONSTRAINT `business_periods_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `business_periods`
--

LOCK TABLES `business_periods` WRITE;
/*!40000 ALTER TABLE `business_periods` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache`
--

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
INSERT INTO `cache` VALUES ('marketcrm-cache-1814671246055907985c96f899c9d89d','i:1;',1796230037),('marketcrm-cache-1814671246055907985c96f899c9d89d:timer','i:1796230037;',1796230037);
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache_locks`
--

LOCK TABLES `cache_locks` WRITE;
/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `calendar_locks`
--

DROP TABLE IF EXISTS `calendar_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_locks` (
  `id` tinyint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `calendar_locks_singleton_check` CHECK ((`id` = 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `calendar_locks`
--

LOCK TABLES `calendar_locks` WRITE;
/*!40000 ALTER TABLE `calendar_locks` DISABLE KEYS */;
INSERT INTO `calendar_locks` VALUES (1);
/*!40000 ALTER TABLE `calendar_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_counts`
--

DROP TABLE IF EXISTS `cash_counts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_counts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `cutoff_sequence` bigint unsigned NOT NULL,
  `cutoff_cash_version` int unsigned NOT NULL,
  `expected_amount` decimal(20,0) NOT NULL,
  `source_manifest` json NOT NULL,
  `receivable_manifest` json NOT NULL,
  `cutoff_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `counted_amount` decimal(20,0) DEFAULT NULL,
  `difference_amount` decimal(20,0) DEFAULT NULL,
  `denominations` json DEFAULT NULL,
  `reason` text,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `counted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `counted_at` datetime(6) DEFAULT NULL,
  `submitted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `submitted_at` datetime(6) DEFAULT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `returned_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `returned_at` datetime(6) DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `started_at` datetime(6) NOT NULL,
  `cutoff_at` datetime(6) NOT NULL,
  `approved_version` int unsigned DEFAULT NULL,
  `approved_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approval_manifest` json DEFAULT NULL,
  `return_reason` text,
  `cancel_reason` text,
  `shift_close_snapshot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `begin_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approve_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `close_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `current_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `current_manifest` json NOT NULL,
  `live_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`status` <> _ascii'CANCELLED') then `cash_session_id` else NULL end)) STORED,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_cash_counts_code` (`site_id`,`code`),
  UNIQUE KEY `m11_count_stock_once` (`stock_count_id`),
  UNIQUE KEY `m11_count_session_once` (`live_cash_session_id`),
  UNIQUE KEY `m11_u002` (`id`,`site_id`,`cash_session_id`,`shift_id`,`business_period_id`,`counted_amount`,`status`),
  KEY `m11_fk002` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m11_fk003` (`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m11_fk004` (`created_by`),
  KEY `m11_fk005` (`counted_by`),
  KEY `m11_fk006` (`submitted_by`),
  KEY `m11_fk007` (`approved_by`),
  KEY `m11_fk008` (`returned_by`),
  KEY `m11_fk009` (`cancelled_by`),
  KEY `m11_fk010` (`posted_by`),
  KEY `m11_fk011` (`shift_close_snapshot_id`,`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m11_fk012` (`begin_request_result_id`),
  KEY `m11_fk013` (`approve_request_result_id`),
  KEY `m11_fk014` (`close_request_result_id`),
  KEY `m11_fk015` (`current_request_result_id`),
  KEY `cash_counts_site_id_cutoff_at_id_index` (`site_id`,`cutoff_at`,`id`),
  CONSTRAINT `m11_fk001` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk002` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk003` FOREIGN KEY (`stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `stock_counts` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk004` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk005` FOREIGN KEY (`counted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk006` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk007` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk008` FOREIGN KEY (`returned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk009` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk010` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk011` FOREIGN KEY (`shift_close_snapshot_id`, `stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `shift_close_snapshots` (`id`, `stock_count_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk012` FOREIGN KEY (`begin_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk013` FOREIGN KEY (`approve_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk014` FOREIGN KEY (`close_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk015` FOREIGN KEY (`current_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_cash_counts_code_check` CHECK ((char_length(trim(`code`)) > 0)),
  CONSTRAINT `m11_count_approval` CHECK ((((`status` in (_ascii'DRAFT',_ascii'SUBMITTED',_ascii'CANCELLED')) and (`approved_by` is null) and (`approved_at` is null) and (`approved_version` is null) and (`approved_fingerprint` is null) and (`approval_manifest` is null) and (`approve_request_result_id` is null)) or ((`status` in (_ascii'APPROVED',_ascii'POSTING',_ascii'POSTED')) and (`counted_amount` is not null) and (`approved_by` is not null) and (`approved_at` is not null) and (`approved_version` is not null) and (`approved_version` >= 1) and (`approved_fingerprint` is not null) and regexp_like(`approved_fingerprint`,_ascii'^[0-9a-f]{64}$') and (`approval_manifest` is not null) and (json_type(`approval_manifest`) = _utf8mb4'OBJECT') and (`approve_request_result_id` is not null) and (((`status` in (_ascii'APPROVED',_ascii'POSTING')) and (`version` = `approved_version`)) or ((`status` = _ascii'POSTED') and (`version` = (`approved_version` + 1)))) and ((`difference_amount` = 0) or ((`reason` is not null) and (char_length(trim(`reason`)) > 0)))))),
  CONSTRAINT `m11_count_cancel` CHECK ((((`status` = _ascii'CANCELLED') and (`cancelled_by` is not null) and (`cancelled_at` is not null) and (`cancel_reason` is not null) and (char_length(trim(`cancel_reason`)) > 0)) or ((`status` <> _ascii'CANCELLED') and (`cancelled_by` is null) and (`cancelled_at` is null) and (`cancel_reason` is null)))),
  CONSTRAINT `m11_count_close` CHECK ((((`status` not in (_ascii'POSTING',_ascii'POSTED')) and (`close_request_result_id` is null) and (`posted_by` is null) and (`posted_at` is null) and (`shift_close_snapshot_id` is null)) or ((`status` = _ascii'POSTING') and (`close_request_result_id` is not null) and (`posted_by` is null) and (`posted_at` is null) and (`shift_close_snapshot_id` is null)) or ((`status` = _ascii'POSTED') and (`close_request_result_id` is not null) and (`posted_by` is not null) and (`posted_at` is not null) and (`shift_close_snapshot_id` is not null)))),
  CONSTRAINT `m11_count_input` CHECK ((((`counted_amount` is null) and (`difference_amount` is null) and (`counted_by` is null) and (`counted_at` is null)) or ((`counted_amount` is not null) and (`difference_amount` is not null) and (`counted_by` is not null) and (`counted_at` is not null) and (`counted_amount` >= 0) and (`difference_amount` = (`counted_amount` - `expected_amount`))))),
  CONSTRAINT `m11_count_returned_pair` CHECK ((((`returned_by` is null) and (`returned_at` is null)) or ((`returned_by` is not null) and (`returned_at` is not null)))),
  CONSTRAINT `m11_count_submit` CHECK (((`status` <> _ascii'SUBMITTED') or ((`counted_amount` is not null) and (`submitted_by` is not null) and (`submitted_at` is not null) and ((`difference_amount` = 0) or ((`reason` is not null) and (char_length(trim(`reason`)) > 0)))))),
  CONSTRAINT `m11_count_submitted_pair` CHECK ((((`submitted_by` is null) and (`submitted_at` is null)) or ((`submitted_by` is not null) and (`submitted_at` is not null)))),
  CONSTRAINT `m11_count_values` CHECK (((`version` >= 1) and (`cutoff_cash_version` >= 1) and (`cutoff_sequence` >= 1) and (`expected_amount` >= 0) and regexp_like(`cutoff_fingerprint`,_ascii'^[0-9a-f]{64}$') and (json_type(`source_manifest`) = _utf8mb4'OBJECT') and (json_type(`receivable_manifest`) = _utf8mb4'ARRAY') and (json_type(`current_manifest`) = _utf8mb4'OBJECT') and (`status` in (_ascii'DRAFT',_ascii'SUBMITTED',_ascii'APPROVED',_ascii'POSTING',_ascii'POSTED',_ascii'CANCELLED')) and ((`denominations` is null) or (json_type(`denominations`) = _utf8mb4'ARRAY'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_counts`
--

LOCK TABLES `cash_counts` WRITE;
/*!40000 ALTER TABLE `cash_counts` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_counts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_events`
--

DROP TABLE IF EXISTS `cash_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_events` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sequence` bigint unsigned NOT NULL,
  `event_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `signed_amount` decimal(20,0) NOT NULL,
  `source_type` varchar(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_source_use_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_at` datetime(6) NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  `payment_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `refund_payout_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cash_fund_movement_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_events_sequence_unique` (`cash_session_id`,`sequence`),
  UNIQUE KEY `cash_events_source_unique` (`source_type`,`source_id`,`event_type`),
  UNIQUE KEY `cash_events_scope_unique` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `cash_events_type_scope_unique` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`event_type`),
  UNIQUE KEY `cash_events_receipt_backref_unique` (`id`,`payment_receipt_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`event_type`),
  UNIQUE KEY `m10_u21` (`id`,`refund_payout_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`,`event_type`),
  UNIQUE KEY `m11_u010` (`id`,`cash_fund_movement_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`,`event_type`),
  KEY `cash_events_actor_id_fk` (`actor_id`),
  KEY `cash_events_session_fk` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `cash_events_funding_use_fk` (`cash_source_use_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `cash_events_receipt_source_index` (`payment_receipt_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m10_i34` (`refund_payout_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`),
  KEY `m11_fk059` (`cash_fund_movement_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`),
  CONSTRAINT `cash_events_actor_id_fk` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_events_funding_use_fk` FOREIGN KEY (`cash_source_use_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_source_uses` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_events_receipt_source_fk` FOREIGN KEY (`payment_receipt_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `payment_receipts` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_events_session_fk` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk34` FOREIGN KEY (`refund_payout_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`) REFERENCES `refund_payouts` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `cash_signed_amount`, `cashier_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk059` FOREIGN KEY (`cash_fund_movement_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`) REFERENCES `cash_fund_movements` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `cash_signed_amount`, `confirmed_by`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_events_values_check` CHECK ((((((`sequence` >= 1) and (((`event_type` = _utf8mb4'OPENING') and (`signed_amount` >= 0) and (`source_type` = _utf8mb4'CASH_SESSION') and (`source_id` = `cash_session_id`) and (`cash_source_use_id` is null) and (`payment_receipt_id` is null)) or ((`event_type` = _utf8mb4'FUNDING') and (`signed_amount` > 0) and (`source_type` = _utf8mb4'CASH_SOURCE_USE') and (`cash_source_use_id` is not null) and (`source_id` = `cash_source_use_id`) and (`payment_receipt_id` is null)) or ((`event_type` = _utf8mb4'CUSTOMER_RECEIPT') and (`signed_amount` > 0) and (`source_type` = _utf8mb4'PAYMENT_RECEIPT') and (`payment_receipt_id` is not null) and (`source_id` = `payment_receipt_id`) and (`cash_source_use_id` is null))) and (`refund_payout_id` is null)) or ((`sequence` >= 1) and (`event_type` = _utf8mb4'REFUND_PAYOUT') and (`signed_amount` < 0) and (`source_type` = _utf8mb4'REFUND_PAYOUT') and (`refund_payout_id` is not null) and (`source_id` = `refund_payout_id`) and (`cash_source_use_id` is null) and (`payment_receipt_id` is null))) and (`cash_fund_movement_id` is null)) or ((`sequence` >= 1) and (`event_type` = _utf8mb4'MID_SHIFT_REMITTANCE') and (`signed_amount` < 0) and (`source_type` = _utf8mb4'CASH_FUND_MOVEMENT') and (`cash_fund_movement_id` is not null) and (`source_id` = `cash_fund_movement_id`) and (`cash_source_use_id` is null) and (`payment_receipt_id` is null) and (`refund_payout_id` is null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_events`
--

LOCK TABLES `cash_events` WRITE;
/*!40000 ALTER TABLE `cash_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_fund_movements`
--

DROP TABLE IF EXISTS `cash_fund_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_fund_movements` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `movement_kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'MID_SHIFT_REMITTANCE',
  `destination_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'MANAGER',
  `giver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recipient_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `reason` text NOT NULL,
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `create_manifest` json NOT NULL,
  `status` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_CONFIRMATION',
  `version` int unsigned NOT NULL DEFAULT '1',
  `finalized_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `confirmed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `finalized_at` datetime(6) DEFAULT NULL,
  `confirmed_at` datetime(6) DEFAULT NULL,
  `finalize_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `finalization_manifest` json DEFAULT NULL,
  `finalization_reason` text,
  `confirmed_not_delivered` tinyint(1) DEFAULT NULL,
  `remainder_not_delivered` tinyint(1) DEFAULT NULL,
  `actual_amount` decimal(20,0) DEFAULT NULL,
  `cash_signed_amount` decimal(20,0) DEFAULT NULL,
  `cash_event_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'MID_SHIFT_REMITTANCE',
  `cash_event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cash_balance_before` decimal(20,0) DEFAULT NULL,
  `cash_balance_after` decimal(20,0) DEFAULT NULL,
  `cash_version_before` int unsigned DEFAULT NULL,
  `cash_version_after` int unsigned DEFAULT NULL,
  `cash_sequence_before` bigint unsigned DEFAULT NULL,
  `cash_sequence_after` bigint unsigned DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_cash_fund_movements_code` (`site_id`,`code`),
  UNIQUE KEY `m11_movement_create_once` (`create_request_result_id`),
  UNIQUE KEY `m11_movement_finalize_once` (`finalize_request_result_id`),
  UNIQUE KEY `m11_movement_event_once` (`cash_event_id`),
  UNIQUE KEY `m11_u008` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`cash_signed_amount`,`confirmed_by`),
  KEY `m11_fk048` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m11_fk049` (`giver_id`),
  KEY `m11_fk050` (`recipient_id`),
  KEY `m11_fk051` (`created_by`),
  KEY `m11_fk053` (`finalized_by`),
  KEY `m11_fk054` (`confirmed_by`),
  KEY `m11_fk055` (`cancelled_by`),
  KEY `cash_fund_movements_cash_session_id_status_id_index` (`cash_session_id`,`status`,`id`),
  KEY `m11_fk060` (`cash_event_id`,`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`cash_signed_amount`,`confirmed_by`,`cash_event_type`),
  CONSTRAINT `m11_fk047` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk048` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk049` FOREIGN KEY (`giver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk050` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk051` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk052` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk053` FOREIGN KEY (`finalized_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk054` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk055` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk056` FOREIGN KEY (`finalize_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk060` FOREIGN KEY (`cash_event_id`, `id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `cash_signed_amount`, `confirmed_by`, `cash_event_type`) REFERENCES `cash_events` (`id`, `cash_fund_movement_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`, `event_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_cash_fund_movements_code_check` CHECK ((char_length(trim(`code`)) > 0)),
  CONSTRAINT `m11_movement_phase` CHECK ((((`status` = _ascii'PENDING_CONFIRMATION') and (`version` = 1) and (`actual_amount` is null) and (`cash_signed_amount` is null) and (`confirmed_by` is null) and (`confirmed_at` is null) and (`remainder_not_delivered` is null) and (`cash_event_id` is null) and (`cash_balance_before` is null) and (`cash_balance_after` is null) and (`cash_version_before` is null) and (`cash_version_after` is null) and (`cash_sequence_before` is null) and (`cash_sequence_after` is null) and (`finalized_by` is null) and (`finalized_at` is null) and (`finalize_request_result_id` is null) and (`finalization_manifest` is null) and (`finalization_reason` is null) and (`cancelled_by` is null) and (`confirmed_not_delivered` is null)) or ((`status` = _ascii'CANCELLED') and (`version` = 2) and (`actual_amount` is null) and (`cash_signed_amount` is null) and (`confirmed_by` is null) and (`confirmed_at` is null) and (`remainder_not_delivered` is null) and (`cash_event_id` is null) and (`cash_balance_before` is null) and (`cash_balance_after` is null) and (`cash_version_before` is null) and (`cash_version_after` is null) and (`cash_sequence_before` is null) and (`cash_sequence_after` is null) and (`finalized_by` is not null) and (`finalized_at` is not null) and (`finalize_request_result_id` is not null) and (`finalization_manifest` is not null) and (json_type(`finalization_manifest`) = _utf8mb4'OBJECT') and (`cancelled_by` is not null) and (`cancelled_by` = `finalized_by`) and (`confirmed_not_delivered` is not null) and (`confirmed_not_delivered` = 1) and (`finalization_reason` is not null) and (char_length(trim(`finalization_reason`)) > 0)) or ((`status` in (_ascii'POSTING',_ascii'POSTED')) and (`finalized_by` is not null) and (`finalized_at` is not null) and (`finalize_request_result_id` is not null) and (`finalization_manifest` is not null) and (json_type(`finalization_manifest`) = _utf8mb4'OBJECT') and (`actual_amount` is not null) and (`actual_amount` > 0) and (`actual_amount` <= `amount`) and (`cash_signed_amount` is not null) and (`cash_signed_amount` = -(`actual_amount`)) and (`confirmed_by` is not null) and (`confirmed_by` = `recipient_id`) and (`finalized_by` = `confirmed_by`) and (`confirmed_at` is not null) and (`cancelled_by` is null) and (`confirmed_not_delivered` is null) and (`remainder_not_delivered` is not null) and (`remainder_not_delivered` in (0,1)) and (`cash_balance_before` is not null) and (`cash_balance_after` is not null) and (`cash_balance_before` >= 0) and (`cash_balance_after` >= 0) and (`cash_balance_after` = (`cash_balance_before` - `actual_amount`)) and (`cash_version_before` is not null) and (`cash_version_before` >= 1) and (`cash_version_after` is not null) and (`cash_version_after` = (`cash_version_before` + 1)) and (`cash_sequence_before` is not null) and (`cash_sequence_before` >= 1) and (`cash_sequence_after` is not null) and (`cash_sequence_after` = (`cash_sequence_before` + 1)) and (((`actual_amount` = `amount`) and (`remainder_not_delivered` = 0)) or ((`actual_amount` < `amount`) and (`remainder_not_delivered` = 1) and (`finalization_reason` is not null) and (char_length(trim(`finalization_reason`)) > 0))) and (((`status` = _ascii'POSTING') and (`version` = 1) and (`cash_event_id` is null)) or ((`status` = _ascii'POSTED') and (`version` = 2) and (`cash_event_id` is not null)))))),
  CONSTRAINT `m11_movement_values` CHECK (((`movement_kind` = _ascii'MID_SHIFT_REMITTANCE') and (`destination_type` = _ascii'MANAGER') and (`giver_id` <> `recipient_id`) and (`created_by` = `giver_id`) and (`amount` > 0) and (char_length(trim(`reason`)) > 0) and (json_type(`create_manifest`) = _utf8mb4'OBJECT') and (`cash_event_type` = _ascii'MID_SHIFT_REMITTANCE')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_fund_movements`
--

LOCK TABLES `cash_fund_movements` WRITE;
/*!40000 ALTER TABLE `cash_fund_movements` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_fund_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_handover_lines`
--

DROP TABLE IF EXISTS `cash_handover_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_handover_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handover_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `line_depth` tinyint unsigned NOT NULL DEFAULT '0',
  `parent_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `parent_line_depth` tinyint unsigned DEFAULT NULL,
  `parent_destination_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `destination_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `giver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recipient_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `custody_holder_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount_sent` decimal(20,0) NOT NULL DEFAULT '0',
  `accepted_amount` decimal(20,0) NOT NULL DEFAULT '0',
  `documented_amount` decimal(20,0) NOT NULL DEFAULT '0',
  `outstanding_amount` decimal(20,0) NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SENT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `current_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `current_manifest` json NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_line_number` (`handover_id`,`line_no`),
  UNIQUE KEY `m11_u004` (`id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`,`line_depth`,`destination_type`),
  UNIQUE KEY `m11_u005` (`id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`,`destination_type`,`giver_id`,`recipient_id`),
  UNIQUE KEY `m11_u006` (`id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk024` (`site_id`),
  KEY `m11_fk025` (`source_cash_session_id`,`site_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk026` (`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk027` (`giver_id`),
  KEY `m11_fk028` (`recipient_id`),
  KEY `m11_fk029` (`custody_holder_id`),
  KEY `m11_fk030` (`created_by`),
  KEY `m11_fk031` (`create_request_result_id`),
  KEY `m11_fk032` (`current_request_result_id`),
  KEY `m11_fk033` (`parent_line_id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`,`parent_line_depth`,`parent_destination_type`),
  CONSTRAINT `m11_fk024` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk025` FOREIGN KEY (`source_cash_session_id`, `site_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk026` FOREIGN KEY (`handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_handovers` (`id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk027` FOREIGN KEY (`giver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk028` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk029` FOREIGN KEY (`custody_holder_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk030` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk031` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk032` FOREIGN KEY (`current_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk033` FOREIGN KEY (`parent_line_id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`, `parent_line_depth`, `parent_destination_type`) REFERENCES `cash_handover_lines` (`id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`, `line_depth`, `destination_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_line_parent` CHECK ((((`line_depth` = 0) and (`parent_line_id` is null) and (`parent_line_depth` is null) and (`parent_destination_type` is null)) or ((`line_depth` = 1) and (`parent_line_id` is not null) and (`parent_line_id` <> `id`) and (`parent_line_depth` is not null) and (`parent_line_depth` = 0) and (`parent_destination_type` is not null) and (`parent_destination_type` = _ascii'RETAINED') and (`destination_type` in (_ascii'NEXT_SHIFT',_ascii'MANAGER'))))),
  CONSTRAINT `m11_line_status` CHECK ((((`status` = _utf8mb4'SENT') and (`accepted_amount` = 0) and (`documented_amount` = 0)) or ((`status` = _utf8mb4'PARTIALLY_ACCEPTED') and (`accepted_amount` > 0) and (`outstanding_amount` > 0)) or ((`status` = _utf8mb4'ACCEPTED') and (`accepted_amount` = `amount_sent`) and (`documented_amount` = 0) and (`outstanding_amount` = 0)) or ((`status` = _utf8mb4'DISPUTED') and (`outstanding_amount` > 0)) or ((`status` = _utf8mb4'RESOLVED_WITH_DISCREPANCY') and (`documented_amount` > 0) and (`outstanding_amount` = 0)) or ((`status` = _utf8mb4'RETAINED') and (`destination_type` = _utf8mb4'RETAINED') and (`outstanding_amount` > 0)))),
  CONSTRAINT `m11_line_values` CHECK (((`line_no` >= 1) and (`version` >= 1) and (`amount_sent` > 0) and (`accepted_amount` >= 0) and (`documented_amount` >= 0) and (`outstanding_amount` >= 0) and (`amount_sent` = ((`accepted_amount` + `documented_amount`) + `outstanding_amount`)) and (json_type(`current_manifest`) = _utf8mb4'OBJECT') and (`destination_type` in (_ascii'NEXT_SHIFT',_ascii'MANAGER',_ascii'RETAINED')) and (`custody_holder_id` = `giver_id`) and ((`destination_type` <> _ascii'MANAGER') or (`giver_id` <> `recipient_id`)) and ((`destination_type` <> _ascii'RETAINED') or (`recipient_id` = `giver_id`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_handover_lines`
--

LOCK TABLES `cash_handover_lines` WRITE;
/*!40000 ALTER TABLE `cash_handover_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_handover_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_handover_receipts`
--

DROP TABLE IF EXISTS `cash_handover_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_handover_receipts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handover_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handover_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `destination_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `giver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receiver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `accepted_amount` decimal(20,0) NOT NULL,
  `confirmed_at` datetime(6) NOT NULL,
  `evidence_note` text NOT NULL,
  `same_keeper_recount` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `cash_source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_manifest` json NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_cash_handover_receipts_code` (`site_id`,`code`),
  UNIQUE KEY `m11_receipt_claim_once` (`request_result_id`),
  UNIQUE KEY `m11_u007` (`id`,`site_id`,`accepted_amount`,`giver_id`,`receiver_id`,`request_result_id`,`destination_type`),
  UNIQUE KEY `m11_receipt_source_once` (`cash_source_id`),
  KEY `m11_fk035` (`source_cash_session_id`,`site_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk036` (`giver_id`),
  KEY `m11_fk037` (`receiver_id`),
  KEY `m11_fk038` (`confirmed_by`),
  KEY `m11_fk040` (`handover_line_id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`,`destination_type`,`giver_id`,`receiver_id`),
  KEY `m11_fk058` (`cash_source_id`,`site_id`,`id`,`accepted_amount`,`giver_id`,`receiver_id`,`request_result_id`),
  CONSTRAINT `m11_fk034` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk035` FOREIGN KEY (`source_cash_session_id`, `site_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk036` FOREIGN KEY (`giver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk037` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk038` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk039` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk040` FOREIGN KEY (`handover_line_id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`, `destination_type`, `giver_id`, `receiver_id`) REFERENCES `cash_handover_lines` (`id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`, `destination_type`, `giver_id`, `recipient_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk058` FOREIGN KEY (`cash_source_id`, `site_id`, `id`, `accepted_amount`, `giver_id`, `receiver_id`, `request_result_id`) REFERENCES `cash_sources` (`id`, `site_id`, `handover_receipt_id`, `confirmed_amount`, `giver_id`, `receiver_id`, `request_result_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_cash_handover_receipts_code_check` CHECK ((char_length(trim(`code`)) > 0)),
  CONSTRAINT `m11_receipt_values` CHECK (((`accepted_amount` > 0) and (`version` = 1) and (`confirmed_by` = `receiver_id`) and (char_length(trim(`evidence_note`)) > 0) and (json_type(`receipt_manifest`) = _utf8mb4'OBJECT') and (`same_keeper_recount` in (0,1)) and (((`giver_id` <> `receiver_id`) and (`same_keeper_recount` = 0)) or ((`giver_id` = `receiver_id`) and (`destination_type` = _ascii'NEXT_SHIFT') and (`same_keeper_recount` = 1))) and (((`destination_type` = _ascii'MANAGER') and (`cash_source_id` is null) and (`status` in (_ascii'POSTING',_ascii'POSTED'))) or ((`destination_type` = _ascii'NEXT_SHIFT') and (((`status` = _ascii'POSTING') and (`cash_source_id` is null)) or ((`status` = _ascii'POSTED') and (`cash_source_id` is not null)))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_handover_receipts`
--

LOCK TABLES `cash_handover_receipts` WRITE;
/*!40000 ALTER TABLE `cash_handover_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_handover_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_handover_resolutions`
--

DROP TABLE IF EXISTS `cash_handover_resolutions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_handover_resolutions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handover_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handover_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resolution_kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `responsible_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` text NOT NULL,
  `evidence_note` text NOT NULL,
  `decided_at` datetime(6) NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `resolution_manifest` json NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_cash_handover_resolutions_code` (`site_id`,`code`),
  UNIQUE KEY `m11_resolution_claim_once` (`request_result_id`),
  KEY `m11_fk042` (`source_cash_session_id`,`site_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk043` (`responsible_user_id`),
  KEY `m11_fk044` (`actor_id`),
  KEY `m11_fk046` (`handover_line_id`,`handover_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`),
  CONSTRAINT `m11_fk041` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk042` FOREIGN KEY (`source_cash_session_id`, `site_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk043` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk044` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk045` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk046` FOREIGN KEY (`handover_line_id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_handover_lines` (`id`, `handover_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_cash_handover_resolutions_code_check` CHECK ((char_length(trim(`code`)) > 0)),
  CONSTRAINT `m11_resolution_values` CHECK (((`version` = 1) and (char_length(trim(`reason`)) > 0) and (char_length(trim(`evidence_note`)) > 0) and (json_type(`resolution_manifest`) = _utf8mb4'OBJECT') and (((`resolution_kind` = _ascii'DISPUTE_ACK') and (`amount` >= 0)) or ((`resolution_kind` = _ascii'RESPONSIBILITY_DECISION') and (`amount` > 0)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_handover_resolutions`
--

LOCK TABLES `cash_handover_resolutions` WRITE;
/*!40000 ALTER TABLE `cash_handover_resolutions` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_handover_resolutions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_handovers`
--

DROP TABLE IF EXISTS `cash_handovers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_handovers` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_cash_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_count_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `counted_amount` decimal(20,0) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sent_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `sent_at` datetime(6) DEFAULT NULL,
  `sent_manifest` json DEFAULT NULL,
  `sent_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `send_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `current_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `current_manifest` json NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m11_cash_handovers_code` (`site_id`,`code`),
  UNIQUE KEY `m11_handover_count_once` (`source_cash_count_id`),
  UNIQUE KEY `m11_u003` (`id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk017` (`source_cash_session_id`,`site_id`,`source_shift_id`,`source_period_id`),
  KEY `m11_fk018` (`source_cash_count_id`,`site_id`,`source_cash_session_id`,`source_shift_id`,`source_period_id`,`counted_amount`,`source_count_status`),
  KEY `m11_fk019` (`created_by`),
  KEY `m11_fk020` (`sent_by`),
  KEY `m11_fk021` (`create_request_result_id`),
  KEY `m11_fk022` (`send_request_result_id`),
  KEY `m11_fk023` (`current_request_result_id`),
  CONSTRAINT `m11_fk016` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk017` FOREIGN KEY (`source_cash_session_id`, `site_id`, `source_shift_id`, `source_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk018` FOREIGN KEY (`source_cash_count_id`, `site_id`, `source_cash_session_id`, `source_shift_id`, `source_period_id`, `counted_amount`, `source_count_status`) REFERENCES `cash_counts` (`id`, `site_id`, `cash_session_id`, `shift_id`, `business_period_id`, `counted_amount`, `status`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk019` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk020` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk021` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk022` FOREIGN KEY (`send_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk023` FOREIGN KEY (`current_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_cash_handovers_code_check` CHECK ((char_length(trim(`code`)) > 0)),
  CONSTRAINT `m11_handover_values` CHECK (((`source_count_status` = _ascii'POSTED') and (`counted_amount` >= 0) and (`version` >= 1) and (json_type(`current_manifest`) = _utf8mb4'OBJECT') and (((`status` = _ascii'DRAFT') and (`sent_by` is null) and (`sent_at` is null) and (`sent_manifest` is null) and (`sent_fingerprint` is null) and (`send_request_result_id` is null)) or ((`status` = _ascii'SENT') and (`sent_by` is not null) and (`sent_at` is not null) and (`sent_manifest` is not null) and (json_type(`sent_manifest`) = _utf8mb4'OBJECT') and (`sent_fingerprint` is not null) and regexp_like(`sent_fingerprint`,_ascii'^[0-9a-f]{64}$') and (`send_request_result_id` is not null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_handovers`
--

LOCK TABLES `cash_handovers` WRITE;
/*!40000 ALTER TABLE `cash_handovers` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_handovers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_sessions`
--

DROP TABLE IF EXISTS `cash_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_sessions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expected_operating_mode` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'STOCK_AND_CASH',
  `responsible_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `state` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `opening_amount` decimal(20,0) NOT NULL,
  `posted_balance` decimal(20,0) NOT NULL DEFAULT '0',
  `last_sequence` bigint unsigned NOT NULL DEFAULT '0',
  `version` int unsigned NOT NULL DEFAULT '1',
  `opening_event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `opening_event_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'OPENING',
  `opened_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opened_at` datetime(6) NOT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `closed_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_sessions_shift_unique` (`shift_id`),
  UNIQUE KEY `cash_sessions_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `cash_sessions_shift_mode_fk` (`site_id`,`shift_id`,`business_period_id`,`expected_operating_mode`),
  KEY `cash_sessions_responsible_user_id_fk` (`responsible_user_id`),
  KEY `cash_sessions_opened_by_fk` (`opened_by`),
  KEY `cash_sessions_closed_by_fk` (`closed_by`),
  KEY `cash_sessions_opening_event_fk` (`opening_event_id`,`id`,`site_id`,`shift_id`,`business_period_id`,`opening_event_type`),
  CONSTRAINT `cash_sessions_closed_by_fk` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_opened_by_fk` FOREIGN KEY (`opened_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_opening_event_fk` FOREIGN KEY (`opening_event_id`, `id`, `site_id`, `shift_id`, `business_period_id`, `opening_event_type`) REFERENCES `cash_events` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `event_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_responsible_user_id_fk` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_shift_fk` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_shift_mode_fk` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`, `expected_operating_mode`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`, `operating_mode`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sessions_closed_check` CHECK ((((`state` = _ascii'CLOSED') and (`closed_by` is not null) and (`closed_at` is not null) and (`closed_at` >= `opened_at`)) or ((`state` <> _ascii'CLOSED') and (`closed_by` is null) and (`closed_at` is null)))),
  CONSTRAINT `cash_sessions_values_check` CHECK (((`expected_operating_mode` = _ascii'STOCK_AND_CASH') and (`opening_event_type` = _ascii'OPENING') and (`opening_amount` >= 0) and (`posted_balance` >= 0) and (`version` >= 1) and (((`state` = _ascii'POSTING') and (`opening_event_id` is null)) or ((`state` in (_ascii'OPEN',_ascii'COUNTING',_ascii'CLOSED')) and (`opening_event_id` is not null) and (`last_sequence` >= 1)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_sessions`
--

LOCK TABLES `cash_sessions` WRITE;
/*!40000 ALTER TABLE `cash_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_source_uses`
--

DROP TABLE IF EXISTS `cash_source_uses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_source_uses` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purpose` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `cash_event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_source_uses_once_unique` (`cash_source_id`),
  UNIQUE KEY `cash_source_uses_scope_unique` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `cash_source_uses_actor_id_fk` (`actor_id`),
  KEY `cash_source_uses_source_fk` (`cash_source_id`,`site_id`),
  KEY `cash_source_uses_session_fk` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `cash_source_uses_event_fk` (`cash_event_id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`purpose`),
  CONSTRAINT `cash_source_uses_actor_id_fk` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_source_uses_event_fk` FOREIGN KEY (`cash_event_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `purpose`) REFERENCES `cash_events` (`id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `event_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_source_uses_session_fk` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_source_uses_source_fk` FOREIGN KEY (`cash_source_id`, `site_id`) REFERENCES `cash_sources` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_source_uses_values_check` CHECK (((((`purpose` = _ascii'OPENING') and (`amount` >= 0)) or ((`purpose` = _ascii'FUNDING') and (`amount` > 0))) and (((`status` = _ascii'POSTING') and (`cash_event_id` is null)) or ((`status` = _ascii'POSTED') and (`cash_event_id` is not null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_source_uses`
--

LOCK TABLES `cash_source_uses` WRITE;
/*!40000 ALTER TABLE `cash_source_uses` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_source_uses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_sources`
--

DROP TABLE IF EXISTS `cash_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_sources` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_kind` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_amount` decimal(20,0) NOT NULL,
  `giver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receiver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_at` datetime(6) NOT NULL,
  `evidence_note` text NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'CONFIRMED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `intended_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `intended_business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  `handover_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `handover_destination_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_sources_site_code_unique` (`site_id`,`code`),
  UNIQUE KEY `cash_sources_scope_unique` (`id`,`site_id`),
  UNIQUE KEY `m11_source_receipt_once` (`handover_receipt_id`),
  UNIQUE KEY `m11_u009` (`id`,`site_id`,`handover_receipt_id`,`confirmed_amount`,`giver_id`,`receiver_id`,`request_result_id`),
  KEY `cash_sources_giver_id_fk` (`giver_id`),
  KEY `cash_sources_receiver_id_fk` (`receiver_id`),
  KEY `cash_sources_confirmed_by_fk` (`confirmed_by`),
  KEY `cash_sources_intended_shift_fk` (`site_id`,`intended_shift_id`,`intended_business_period_id`),
  KEY `cash_sources_request_result_id_fk` (`request_result_id`),
  KEY `m11_fk057` (`handover_receipt_id`,`site_id`,`confirmed_amount`,`giver_id`,`receiver_id`,`request_result_id`,`handover_destination_type`),
  CONSTRAINT `cash_sources_confirmed_by_fk` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_giver_id_fk` FOREIGN KEY (`giver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_intended_shift_fk` FOREIGN KEY (`site_id`, `intended_shift_id`, `intended_business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_receiver_id_fk` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_request_result_id_fk` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m11_fk057` FOREIGN KEY (`handover_receipt_id`, `site_id`, `confirmed_amount`, `giver_id`, `receiver_id`, `request_result_id`, `handover_destination_type`) REFERENCES `cash_handover_receipts` (`id`, `site_id`, `accepted_amount`, `giver_id`, `receiver_id`, `request_result_id`, `destination_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cash_sources_values_check` CHECK ((((`status` = _utf8mb4'CONFIRMED') and (`version` = 1) and (`confirmed_by` = `receiver_id`) and (char_length(trim(`code`)) > 0) and (char_length(trim(`evidence_note`)) > 0) and (((`source_kind` = _utf8mb4'MANAGER_FUNDING_RECEIPT') and (`confirmed_amount` > 0) and (`giver_id` is not null) and (`intended_shift_id` is null) and (`intended_business_period_id` is null)) or ((`source_kind` = _utf8mb4'ZERO_OPENING_COUNT') and (`confirmed_amount` = 0) and (`giver_id` is null) and (`intended_shift_id` is not null) and (`intended_business_period_id` is not null))) and (`handover_receipt_id` is null) and (`handover_destination_type` is null)) or ((`status` = _utf8mb4'CONFIRMED') and (`version` = 1) and (`source_kind` = _utf8mb4'HANDOVER_RECEIPT') and (`confirmed_amount` > 0) and (`giver_id` is not null) and (`confirmed_by` = `receiver_id`) and (`request_result_id` is not null) and (char_length(trim(`code`)) > 0) and (char_length(trim(`evidence_note`)) > 0) and (`intended_shift_id` is null) and (`intended_business_period_id` is null) and (`handover_receipt_id` is not null) and (`handover_destination_type` is not null) and (`handover_destination_type` = _utf8mb4'NEXT_SHIFT'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_sources`
--

LOCK TABLES `cash_sources` WRITE;
/*!40000 ALTER TABLE `cash_sources` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_sources` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `correction_refund_sources`
--

DROP TABLE IF EXISTS `correction_refund_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `correction_refund_sources` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `root_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `segment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `segment_kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'REFUND_PAYABLE',
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `amount` decimal(20,0) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crfs_correction_unique` (`correction_id`),
  UNIQUE KEY `crfs_segment_unique` (`segment_id`),
  UNIQUE KEY `crfs_segment_scope_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`amount`),
  UNIQUE KEY `crfs_obligation_scope_unique` (`id`,`correction_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`amount`),
  KEY `crfs_header_fk` (`correction_id`,`root_id`,`receipt_id`,`site_id`),
  KEY `crfs_segment_fk` (`segment_id`,`correction_id`,`root_id`,`receipt_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`amount`,`segment_kind`),
  KEY `crfs_customer_fk` (`customer_id`),
  CONSTRAINT `crfs_customer_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `crfs_header_fk` FOREIGN KEY (`correction_id`, `root_id`, `receipt_id`, `site_id`) REFERENCES `settlement_corrections` (`id`, `root_id`, `receipt_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `crfs_segment_fk` FOREIGN KEY (`segment_id`, `correction_id`, `root_id`, `receipt_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `amount`, `segment_kind`) REFERENCES `settlement_correction_segments` (`id`, `correction_id`, `root_id`, `receipt_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `amount`, `kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `crfs_values_check` CHECK (((`amount` > 0) and (`segment_kind` = _utf8mb4'REFUND_PAYABLE') and (((`beneficiary_kind` = _utf8mb4'CUSTOMER') and (`customer_id` is not null) and (`recipient_reference` is null) and (`beneficiary_key` = `customer_id`)) or ((`beneficiary_kind` = _utf8mb4'REFERENCE') and (`customer_id` is null) and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `correction_refund_sources`
--

LOCK TABLES `correction_refund_sources` WRITE;
/*!40000 ALTER TABLE `correction_refund_sources` DISABLE KEYS */;
/*!40000 ALTER TABLE `correction_refund_sources` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_financial_provenance`
--

DROP TABLE IF EXISTS `customer_financial_provenance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_financial_provenance` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `origin` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `observed_financial_state` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cutover_batch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activation_epoch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `creation_command_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `observed_at` datetime(6) NOT NULL,
  `legacy_history_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_note` text NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `financial_provenance_customer_site_unique` (`customer_id`,`site_id`),
  UNIQUE KEY `financial_provenance_scope_unique` (`id`,`customer_id`,`site_id`),
  UNIQUE KEY `financial_provenance_batch_unique` (`id`,`customer_id`,`site_id`,`cutover_batch_id`),
  UNIQUE KEY `financial_provenance_native_unique` (`id`,`customer_id`,`site_id`,`cutover_batch_id`,`activation_epoch_id`,`origin`),
  KEY `customer_financial_provenance_site_id_fk` (`site_id`),
  KEY `customer_financial_provenance_creation_command_id_fk` (`creation_command_id`),
  KEY `customer_financial_provenance_created_by_fk` (`created_by`),
  KEY `financial_provenance_epoch_fk` (`cutover_batch_id`,`site_id`,`activation_epoch_id`),
  CONSTRAINT `customer_financial_provenance_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_financial_provenance_creation_command_id_fk` FOREIGN KEY (`creation_command_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_financial_provenance_customer_id_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_financial_provenance_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `financial_provenance_batch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `financial_provenance_epoch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`, `activation_epoch_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`, `activation_epoch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `financial_provenance_epoch_check` CHECK ((((`observed_financial_state` = _utf8mb4'NONE') and (`cutover_batch_id` is null) and (`activation_epoch_id` is null)) or ((`observed_financial_state` in (_utf8mb4'PREPARING',_utf8mb4'LEGACY_FROZEN')) and (`cutover_batch_id` is not null) and (`activation_epoch_id` is null)) or ((`observed_financial_state` = _utf8mb4'ACTIVE') and (`cutover_batch_id` is not null) and (`activation_epoch_id` is not null)))),
  CONSTRAINT `financial_provenance_values_check` CHECK (((`origin` in (_ascii'NATIVE_NEW',_ascii'LEGACY_IMPORT',_ascii'PRE_CUTOVER_UNKNOWN')) and (`observed_financial_state` in (_ascii'NONE',_ascii'PREPARING',_ascii'LEGACY_FROZEN',_ascii'ACTIVE')) and regexp_like(`legacy_history_fingerprint`,_ascii'^[0-9a-f]{64}$') and (char_length(trim(`source_note`)) > 0) and ((`origin` <> _ascii'NATIVE_NEW') or (`creation_command_id` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_financial_provenance`
--

LOCK TABLES `customer_financial_provenance` WRITE;
/*!40000 ALTER TABLE `customer_financial_provenance` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_financial_provenance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_site_accounts`
--

DROP TABLE IF EXISTS `customer_site_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_site_accounts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `balance` decimal(20,0) NOT NULL DEFAULT '0',
  `version` int unsigned NOT NULL DEFAULT '1',
  `last_sequence` bigint unsigned NOT NULL DEFAULT '0',
  `initialization_status` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'NOT_INITIALIZED',
  `initialization_origin` varchar(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `initialized_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `initialized_at` datetime(6) DEFAULT NULL,
  `cutover_batch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `opening_receivable_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `native_provenance_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `native_activation_epoch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `native_provenance_origin` varchar(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_accounts_customer_site_unique` (`customer_id`,`site_id`),
  UNIQUE KEY `customer_accounts_scope_unique` (`id`,`customer_id`,`site_id`),
  KEY `customer_site_accounts_site_id_fk` (`site_id`),
  KEY `customer_site_accounts_initialized_by_fk` (`initialized_by`),
  KEY `customer_accounts_batch_fk` (`cutover_batch_id`,`site_id`),
  KEY `customer_accounts_native_proof_fk` (`native_provenance_id`,`customer_id`,`site_id`,`cutover_batch_id`,`native_activation_epoch_id`,`native_provenance_origin`),
  KEY `customer_accounts_opening_fk` (`opening_receivable_id`,`id`,`customer_id`,`site_id`,`cutover_batch_id`),
  CONSTRAINT `customer_accounts_batch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_accounts_native_proof_fk` FOREIGN KEY (`native_provenance_id`, `customer_id`, `site_id`, `cutover_batch_id`, `native_activation_epoch_id`, `native_provenance_origin`) REFERENCES `customer_financial_provenance` (`id`, `customer_id`, `site_id`, `cutover_batch_id`, `activation_epoch_id`, `origin`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_accounts_opening_fk` FOREIGN KEY (`opening_receivable_id`, `id`, `customer_id`, `site_id`, `cutover_batch_id`) REFERENCES `opening_receivables` (`id`, `account_id`, `customer_id`, `site_id`, `cutover_batch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_site_accounts_customer_id_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_site_accounts_initialized_by_fk` FOREIGN KEY (`initialized_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_site_accounts_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `customer_accounts_state_check` CHECK (((`balance` >= 0) and (`version` >= 1) and (((`initialization_status` = _ascii'NOT_INITIALIZED') and (`balance` = 0) and (`last_sequence` = 0) and (`initialization_origin` is null) and (`initialized_by` is null) and (`initialized_at` is null) and (`cutover_batch_id` is null) and (`opening_receivable_id` is null) and (`native_provenance_id` is null) and (`native_activation_epoch_id` is null) and (`native_provenance_origin` is null)) or ((`initialization_status` = _ascii'READY') and (`initialization_origin` is not null) and (`initialized_by` is not null) and (`initialized_at` is not null) and (`cutover_batch_id` is not null) and (((`initialization_origin` = _ascii'LEGACY_OPENING') and (`opening_receivable_id` is not null) and (`native_provenance_id` is null) and (`native_activation_epoch_id` is null) and (`native_provenance_origin` is null)) or ((`initialization_origin` = _ascii'NEW_CUSTOMER_ZERO') and (`native_provenance_id` is not null) and (`native_activation_epoch_id` is not null) and (`native_provenance_origin` is not null) and (`native_provenance_origin` = _ascii'NATIVE_NEW') and (`opening_receivable_id` is null)))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_site_accounts`
--

LOCK TABLES `customer_site_accounts` WRITE;
/*!40000 ALTER TABLE `customer_site_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_site_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customers`
--

DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customers` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(200) NOT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `notes` text,
  `phone_normalized` varchar(20) DEFAULT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'WHOLESALE',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customers_code_unique` (`code`),
  KEY `customers_is_active_name_index` (`is_active`,`name`),
  KEY `customers_phone_normalized_index` (`phone_normalized`),
  CONSTRAINT `customers_type_valid` CHECK ((`type` in (_utf8mb4'WHOLESALE',_utf8mb4'RETAIL'))),
  CONSTRAINT `customers_version_positive` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customers`
--

LOCK TABLES `customers` WRITE;
/*!40000 ALTER TABLE `customers` DISABLE KEYS */;
INSERT INTO `customers` VALUES ('01a2354c-e105-78bc-b76b-f9f834bd1637','DEMO_KHACH','Khách hàng thử','0900000002',NULL,'Dữ liệu mẫu để kiểm tra CRM.','0900000002','WHOLESALE',1,1,'2026-12-02 05:49:20.517600','2026-12-02 05:49:20.517600');
/*!40000 ALTER TABLE `customers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` varchar(255) NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `failed_jobs`
--

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `goods_receipt_attachments`
--

DROP TABLE IF EXISTS `goods_receipt_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `goods_receipt_attachments` (
  `goods_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attachment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`goods_receipt_id`,`attachment_id`),
  UNIQUE KEY `goods_receipt_attachments_attachment_id_unique` (`attachment_id`),
  CONSTRAINT `goods_receipt_attachments_attachment_id_foreign` FOREIGN KEY (`attachment_id`) REFERENCES `attachments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipt_attachments_goods_receipt_id_foreign` FOREIGN KEY (`goods_receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `goods_receipt_attachments`
--

LOCK TABLES `goods_receipt_attachments` WRITE;
/*!40000 ALTER TABLE `goods_receipt_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipt_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `goods_receipt_lines`
--

DROP TABLE IF EXISTS `goods_receipt_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `goods_receipt_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `goods_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_plan_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_plan_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `condition` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SELLABLE',
  `accepted_qty` decimal(18,3) NOT NULL,
  `remaining_before_qty` decimal(18,3) NOT NULL,
  `over_received_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `discrepancy_note` varchar(1000) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `goods_receipt_lines_plan_line_unique` (`goods_receipt_id`,`purchase_plan_line_id`),
  UNIQUE KEY `goods_receipt_lines_number_unique` (`goods_receipt_id`,`line_no`),
  UNIQUE KEY `goods_receipt_lines_id_product_unique` (`id`,`product_id`),
  KEY `goods_receipt_lines_receipt_plan_foreign` (`goods_receipt_id`,`purchase_plan_id`),
  KEY `goods_receipt_lines_plan_product_foreign` (`purchase_plan_id`,`purchase_plan_line_id`,`product_id`),
  CONSTRAINT `goods_receipt_lines_plan_product_foreign` FOREIGN KEY (`purchase_plan_id`, `purchase_plan_line_id`, `product_id`) REFERENCES `purchase_plan_lines` (`purchase_plan_id`, `id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipt_lines_receipt_plan_foreign` FOREIGN KEY (`goods_receipt_id`, `purchase_plan_id`) REFERENCES `goods_receipts` (`id`, `purchase_plan_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipt_lines_condition_check` CHECK ((`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))),
  CONSTRAINT `goods_receipt_lines_overage_check` CHECK (((`over_received_qty` = 0) or ((`discrepancy_note` is not null) and (char_length(trim(`discrepancy_note`)) > 0)))),
  CONSTRAINT `goods_receipt_lines_qty_check` CHECK (((`line_no` >= 1) and (`accepted_qty` > 0) and (`remaining_before_qty` >= 0) and (`over_received_qty` >= 0) and (`over_received_qty` = greatest((`accepted_qty` - `remaining_before_qty`),0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `goods_receipt_lines`
--

LOCK TABLES `goods_receipt_lines` WRITE;
/*!40000 ALTER TABLE `goods_receipt_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipt_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `goods_receipts`
--

DROP TABLE IF EXISTS `goods_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `goods_receipts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_plan_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `received_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `received_at` datetime(6) NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `plan_version_before` int unsigned NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `total_qty` decimal(18,3) NOT NULL,
  `has_discrepancy` tinyint(1) NOT NULL DEFAULT '0',
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `goods_receipts_id_plan_unique` (`id`,`purchase_plan_id`),
  UNIQUE KEY `goods_receipts_code_unique` (`code`),
  KEY `goods_receipts_received_by_foreign` (`received_by`),
  KEY `goods_receipts_plan_site_foreign` (`purchase_plan_id`,`site_id`),
  KEY `goods_receipts_site_shift_period_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `goods_receipts_plan_posted_index` (`purchase_plan_id`,`posted_at`,`id`),
  KEY `goods_receipts_site_id_shift_id_posted_at_index` (`site_id`,`shift_id`,`posted_at`),
  CONSTRAINT `goods_receipts_plan_site_foreign` FOREIGN KEY (`purchase_plan_id`, `site_id`) REFERENCES `purchase_plans` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipts_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipts_site_shift_period_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `goods_receipts_qty_check` CHECK (((`total_qty` > 0) and (`plan_version_before` >= 1) and (`version` >= 1))),
  CONSTRAINT `goods_receipts_status_check` CHECK ((`status` = _utf8mb4'POSTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `goods_receipts`
--

LOCK TABLES `goods_receipts` WRITE;
/*!40000 ALTER TABLE `goods_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_adjustment_lines`
--

DROP TABLE IF EXISTS `inventory_adjustment_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_adjustment_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `inventory_adjustment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `before_qty` decimal(18,3) NOT NULL,
  `qty_delta` decimal(18,3) NOT NULL,
  `after_qty` decimal(18,3) NOT NULL,
  `reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `verification_note` varchar(2000) DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `adjustment_lines_line_number_unique` (`inventory_adjustment_id`,`line_no`),
  UNIQUE KEY `adjustment_lines_lot_condition_unique` (`inventory_adjustment_id`,`lot_id`,`condition`),
  UNIQUE KEY `adjustment_lines_compensation_scope_unique` (`id`,`site_id`,`lot_id`,`product_id`,`condition`),
  KEY `adjustment_lines_parent_site_foreign` (`inventory_adjustment_id`,`site_id`),
  KEY `adjustment_lines_location_foreign` (`site_id`,`location_id`),
  KEY `adjustment_lines_lot_product_foreign` (`lot_id`,`product_id`),
  KEY `inventory_adjustment_lines_stock_count_line_id_foreign` (`stock_count_line_id`),
  KEY `inventory_adjustment_lines_reason_id_foreign` (`reason_id`),
  CONSTRAINT `adjustment_lines_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `adjustment_lines_lot_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `adjustment_lines_parent_site_foreign` FOREIGN KEY (`inventory_adjustment_id`, `site_id`) REFERENCES `inventory_adjustments` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `inventory_adjustment_lines_reason_id_foreign` FOREIGN KEY (`reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `inventory_adjustment_lines_stock_count_line_id_foreign` FOREIGN KEY (`stock_count_line_id`) REFERENCES `stock_count_lines` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `adjustment_lines_positive_check` CHECK (((`qty_delta` < 0) or ((`verification_note` is not null) and (char_length(trim(`verification_note`)) > 0)))),
  CONSTRAINT `adjustment_lines_qty_check` CHECK (((`qty_delta` <> 0) and (`before_qty` >= 0) and (`after_qty` >= 0) and (`after_qty` = (`before_qty` + `qty_delta`)))),
  CONSTRAINT `inventory_adjustment_lines_identity_check` CHECK (((`line_no` >= 1) and (`condition` in (_ascii'SELLABLE',_ascii'HOLD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_adjustment_lines`
--

LOCK TABLES `inventory_adjustment_lines` WRITE;
/*!40000 ALTER TABLE `inventory_adjustment_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_adjustment_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_adjustments`
--

DROP TABLE IF EXISTS `inventory_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_adjustments` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_version` int unsigned NOT NULL,
  `total_qty_delta` decimal(18,3) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_adjustments_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `inventory_adjustments_code_unique` (`code`),
  UNIQUE KEY `inventory_adjustments_stock_count_id_unique` (`stock_count_id`),
  KEY `inventory_adjustments_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `inventory_adjustments_created_by_foreign` (`created_by`),
  KEY `inventory_adjustments_posted_by_foreign` (`posted_by`),
  KEY `inventory_adjustments_site_id_posted_at_id_index` (`site_id`,`posted_at`,`id`),
  KEY `adjustments_count_scope_foreign` (`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `adjustments_count_scope_foreign` FOREIGN KEY (`stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `stock_counts` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `inventory_adjustments_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `inventory_adjustments_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `inventory_adjustments_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `adjustments_count_version_check` CHECK ((`stock_count_version` >= 1)),
  CONSTRAINT `inventory_adjustments_posted_check` CHECK (((`status` = _utf8mb4'POSTED') and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_adjustments`
--

LOCK TABLES `inventory_adjustments` WRITE;
/*!40000 ALTER TABLE `inventory_adjustments` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_adjustments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `job_batches`
--

DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `job_batches`
--

LOCK TABLES `job_batches` WRITE;
/*!40000 ALTER TABLE `job_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `job_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jobs`
--

DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jobs`
--

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lot_cost_versions`
--

DROP TABLE IF EXISTS `lot_cost_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lot_cost_versions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `unit_cost` decimal(18,4) NOT NULL,
  `version` int unsigned NOT NULL,
  `recorded_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_at` datetime(6) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lot_cost_versions_lot_version_unique` (`lot_id`,`version`),
  UNIQUE KEY `lot_cost_versions_lot_id_unique` (`lot_id`,`id`),
  UNIQUE KEY `lot_cost_versions_valuation_snapshot_unique` (`lot_id`,`id`,`version`,`unit_cost`,`recorded_at`),
  KEY `lot_cost_versions_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `lot_cost_versions_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_cost_versions_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_cost_versions_value_check` CHECK (((`unit_cost` >= 0) and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lot_cost_versions`
--

LOCK TABLES `lot_cost_versions` WRITE;
/*!40000 ALTER TABLE `lot_cost_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_cost_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lot_sale_price_suggestions`
--

DROP TABLE IF EXISTS `lot_sale_price_suggestions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lot_sale_price_suggestions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `suggested_price` decimal(18,4) NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `effective_at` datetime(6) NOT NULL,
  `changed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lot_sale_price_suggestions_version_unique` (`lot_id`,`site_id`,`version`),
  KEY `lot_sale_price_suggestions_site_id_foreign` (`site_id`),
  KEY `lot_sale_price_suggestions_changed_by_foreign` (`changed_by`),
  KEY `lot_sale_price_suggestions_effective_index` (`lot_id`,`site_id`,`effective_at`),
  CONSTRAINT `lot_sale_price_suggestions_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_sale_price_suggestions_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_sale_price_suggestions_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_sale_price_suggestions_value_check` CHECK (((`suggested_price` >= 0) and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lot_sale_price_suggestions`
--

LOCK TABLES `lot_sale_price_suggestions` WRITE;
/*!40000 ALTER TABLE `lot_sale_price_suggestions` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_sale_price_suggestions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lot_valuation_requests`
--

DROP TABLE IF EXISTS `lot_valuation_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lot_valuation_requests` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cost_version_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `requested_at` datetime(6) NOT NULL,
  `next_attempt_at` datetime(6) DEFAULT NULL,
  `lease_token` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `lease_until` datetime(6) DEFAULT NULL,
  `last_error_code` varchar(100) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `valuation_requests_cost_unique` (`lot_id`,`cost_version_id`),
  UNIQUE KEY `valuation_requests_scope_unique` (`id`,`lot_id`,`cost_version_id`),
  KEY `valuation_requests_recovery_index` (`status`,`next_attempt_at`,`lease_until`),
  CONSTRAINT `valuation_requests_cost_foreign` FOREIGN KEY (`lot_id`, `cost_version_id`) REFERENCES `lot_cost_versions` (`lot_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_requests_state_check` CHECK (((`status` in (_utf8mb4'PENDING',_utf8mb4'RUNNING',_utf8mb4'COMPLETED',_utf8mb4'FAILED')) and (((`status` = _utf8mb4'RUNNING') and (`lease_token` is not null) and (`lease_until` is not null) and (`completed_at` is null)) or ((`status` <> _utf8mb4'RUNNING') and (`lease_token` is null) and (`lease_until` is null))) and (((`status` = _utf8mb4'COMPLETED') and (`completed_at` is not null)) or ((`status` <> _utf8mb4'COMPLETED') and (`completed_at` is null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lot_valuation_requests`
--

LOCK TABLES `lot_valuation_requests` WRITE;
/*!40000 ALTER TABLE `lot_valuation_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_valuation_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lot_valuation_rows`
--

DROP TABLE IF EXISTS `lot_valuation_rows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lot_valuation_rows` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `run_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `movement_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_type` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `condition` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `qty_delta` decimal(18,3) NOT NULL,
  `exact_amount7` decimal(38,7) NOT NULL,
  `unit_cost_snapshot` decimal(18,4) NOT NULL,
  `event_type` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_document_type` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_document_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `classification` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `valuation_rows_source_unique` (`run_id`,`movement_id`),
  KEY `valuation_rows_movement_foreign` (`movement_id`,`lot_id`),
  KEY `lot_valuation_rows_event_id_foreign` (`event_id`),
  KEY `lot_valuation_rows_location_id_foreign` (`location_id`),
  KEY `valuation_rows_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `valuation_rows_price_foreign` (`run_id`,`lot_id`,`unit_cost_snapshot`),
  CONSTRAINT `lot_valuation_rows_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `stock_events` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_valuation_rows_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_valuation_rows_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_rows_movement_foreign` FOREIGN KEY (`movement_id`, `lot_id`) REFERENCES `stock_movements` (`id`, `lot_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_rows_price_foreign` FOREIGN KEY (`run_id`, `lot_id`, `unit_cost_snapshot`) REFERENCES `lot_valuation_runs` (`id`, `lot_id`, `unit_cost_snapshot`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_rows_run_foreign` FOREIGN KEY (`run_id`, `lot_id`) REFERENCES `lot_valuation_runs` (`id`, `lot_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_rows_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_rows_values_check` CHECK (((`qty_delta` <> 0) and (`unit_cost_snapshot` >= 0) and (`exact_amount7` = (`qty_delta` * `unit_cost_snapshot`)) and (`location_type` in (_utf8mb4'SITE',_utf8mb4'TRANSIT')) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD')) and (char_length(`classification`) > 0) and (((`event_type` = _utf8mb4'OPENING') and (`shift_id` is null) and (`business_period_id` is null)) or ((`event_type` <> _utf8mb4'OPENING') and (`shift_id` is not null) and (`business_period_id` is not null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lot_valuation_rows`
--

LOCK TABLES `lot_valuation_rows` WRITE;
/*!40000 ALTER TABLE `lot_valuation_rows` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_valuation_rows` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lot_valuation_runs`
--

DROP TABLE IF EXISTS `lot_valuation_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lot_valuation_runs` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cost_version_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cost_version_number` int unsigned NOT NULL,
  `unit_cost_snapshot` decimal(18,4) NOT NULL,
  `cost_recorded_at` datetime(6) NOT NULL,
  `data_as_of` datetime(6) NOT NULL,
  `source_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `totals` json NOT NULL,
  `completed_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `valuation_runs_publication_unique` (`lot_id`,`cost_version_id`,`id`),
  UNIQUE KEY `valuation_runs_lot_unique` (`id`,`lot_id`),
  UNIQUE KEY `valuation_runs_price_unique` (`id`,`lot_id`,`unit_cost_snapshot`),
  UNIQUE KEY `lot_valuation_runs_request_id_unique` (`request_id`),
  KEY `valuation_runs_request_foreign` (`request_id`,`lot_id`,`cost_version_id`),
  KEY `valuation_runs_cost_snapshot_foreign` (`lot_id`,`cost_version_id`,`cost_version_number`,`unit_cost_snapshot`,`cost_recorded_at`),
  CONSTRAINT `valuation_runs_cost_snapshot_foreign` FOREIGN KEY (`lot_id`, `cost_version_id`, `cost_version_number`, `unit_cost_snapshot`, `cost_recorded_at`) REFERENCES `lot_cost_versions` (`lot_id`, `id`, `version`, `unit_cost`, `recorded_at`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_runs_request_foreign` FOREIGN KEY (`request_id`, `lot_id`, `cost_version_id`) REFERENCES `lot_valuation_requests` (`id`, `lot_id`, `cost_version_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `valuation_runs_values_check` CHECK (((`cost_version_number` >= 1) and (`unit_cost_snapshot` >= 0) and (json_type(`totals`) = _utf8mb4'OBJECT') and regexp_like(`source_fingerprint`,_utf8mb4'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lot_valuation_runs`
--

LOCK TABLES `lot_valuation_runs` WRITE;
/*!40000 ALTER TABLE `lot_valuation_runs` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_valuation_runs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lots`
--

DROP TABLE IF EXISTS `lots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_code` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `origin_type` varchar(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opening_balance_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `origin_receipt_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `supplier_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `opening_source_ref` varchar(191) DEFAULT NULL,
  `origin_received_at` datetime(6) DEFAULT NULL,
  `fifo_at` datetime(6) NOT NULL,
  `fifo_date_estimated` tinyint(1) NOT NULL DEFAULT '0',
  `fifo_estimation_reason` varchar(500) DEFAULT NULL,
  `original_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `received_local_date` date DEFAULT NULL,
  `cost_due_timezone` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'Asia/Ho_Chi_Minh',
  `cost_due_days_applied` int unsigned DEFAULT NULL,
  `cost_due_date` date DEFAULT NULL,
  `cost_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING',
  `current_cost_version_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `current_valuation_run_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lots_lot_code_unique` (`lot_code`),
  UNIQUE KEY `lots_id_product_unique` (`id`,`product_id`),
  UNIQUE KEY `lots_transfer_product_unique` (`id`,`product_id`),
  UNIQUE KEY `lots_receipt_line_unique` (`origin_receipt_line_id`),
  KEY `lots_opening_balance_id_foreign` (`opening_balance_id`),
  KEY `lots_supplier_id_foreign` (`supplier_id`),
  KEY `lots_product_fifo_index` (`product_id`,`fifo_at`,`id`),
  KEY `lots_cost_status_cost_due_date_index` (`cost_status`,`cost_due_date`),
  KEY `lots_current_cost_version_foreign` (`id`,`current_cost_version_id`),
  KEY `lots_receipt_line_product_foreign` (`origin_receipt_line_id`,`product_id`),
  KEY `lots_current_valuation_foreign` (`id`,`current_cost_version_id`,`current_valuation_run_id`),
  CONSTRAINT `lots_current_cost_version_foreign` FOREIGN KEY (`id`, `current_cost_version_id`) REFERENCES `lot_cost_versions` (`lot_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_current_valuation_foreign` FOREIGN KEY (`id`, `current_cost_version_id`, `current_valuation_run_id`) REFERENCES `lot_valuation_runs` (`lot_id`, `cost_version_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_opening_balance_id_foreign` FOREIGN KEY (`opening_balance_id`) REFERENCES `opening_balances` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_receipt_line_product_foreign` FOREIGN KEY (`origin_receipt_line_id`, `product_id`) REFERENCES `goods_receipt_lines` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_cost_status_check` CHECK ((((`cost_status` = _ascii'PENDING') and (`current_cost_version_id` is null)) or ((`cost_status` = _ascii'KNOWN') and (`current_cost_version_id` is not null)))),
  CONSTRAINT `lots_fifo_estimate_check` CHECK (((`fifo_date_estimated` = 0) or ((`fifo_estimation_reason` is not null) and (char_length(trim(`fifo_estimation_reason`)) > 0)))),
  CONSTRAINT `lots_origin_check` CHECK ((((`origin_type` = _ascii'OPENING') and (`opening_balance_id` is not null) and (`origin_receipt_line_id` is null)) or ((`origin_type` = _ascii'SUPPLIER_RECEIPT') and (`opening_balance_id` is null) and (`origin_receipt_line_id` is not null)))),
  CONSTRAINT `lots_qty_check` CHECK ((`original_qty` >= 0)),
  CONSTRAINT `lots_valuation_status_check` CHECK (((`current_valuation_run_id` is null) or (`cost_status` = _utf8mb4'KNOWN'))),
  CONSTRAINT `lots_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lots`
--

LOCK TABLES `lots` WRITE;
/*!40000 ALTER TABLE `lots` DISABLE KEYS */;
INSERT INTO `lots` VALUES ('01a23579-c418-7b53-8d1c-d1e213d01a5f','DEMO-LOT-CA-CHUA','01a2354c-e100-7fc6-be7f-9545f007add4','OPENING','01a23579-c3ff-75a1-9857-e4dac31a8ce5',NULL,NULL,'DEMO-OPENING-D01',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',17.000,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,2,'2026-12-02 06:38:22.232737','2026-12-02 06:38:22.273780',NULL),('01a23579-c442-7c8f-8569-8766363048bd','DEMO-LOT-CAI-D02','01a2354c-e102-711e-ada5-62a51ac1a7da','OPENING','01a23579-c435-7f2f-be25-91d52ba7959a',NULL,NULL,'DEMO-OPENING-D02',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',2.250,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,1,'2026-12-02 06:38:22.274802','2026-12-02 06:38:22.275230',NULL),('01a23579-c47e-7f3f-adb1-5c70a71d3953','DEMO-LOT-CAI-D04','01a2354c-e102-711e-ada5-62a51ac1a7da','OPENING','01a23579-c475-76c4-a936-c6b6ce39be77',NULL,NULL,'DEMO-OPENING-D04',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',5.000,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,1,'2026-12-02 06:38:22.334970','2026-12-02 06:38:22.335365',NULL);
/*!40000 ALTER TABLE `lots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2024_01_01_000000_create_passkeys_table',1),(5,'2025_08_14_170933_add_two_factor_columns_to_users_table',1),(6,'2026_12_02_045216_create_personal_access_tokens_table',1),(7,'2026_12_02_060000_create_request_results_table',2),(8,'2026_12_02_060001_create_audit_logs_table',2),(9,'2026_12_02_080000_create_identity_tables',2),(10,'2026_12_02_090000_create_catalog_tables',2),(11,'2026_12_02_100000_create_notification_tables',2),(12,'2026_12_02_110000_create_shifts_tables',3),(13,'2026_12_02_120000_create_inventory_tables',3),(14,'2026_12_02_130000_create_purchasing_tables',4),(15,'2026_12_02_140000_create_sales_tables',5),(16,'2026_12_02_150000_create_stock_count_tables',6),(17,'2026_12_02_160000_create_sale_return_tables',7),(18,'2026_12_02_170000_create_transfer_tables',8),(19,'2026_12_02_180000_create_transfer_return_tables',9),(20,'2026_12_02_190000_create_transfer_compensation_tables',10),(21,'2026_12_02_200000_create_lot_valuation_tables',11),(22,'2026_12_02_210000_create_report_exports_table',11),(23,'2026_12_03_100000_add_usernames_to_users_table',12),(24,'2026_12_03_000000_create_payments_foundation_tables',13),(25,'2026_12_03_010000_create_checkout_payment_tables',13),(26,'2026_12_03_020000_create_settlement_corrections_tables',13),(27,'2026_12_03_030000_create_return_refund_tables',13),(28,'2026_12_03_040000_create_cash_close_tables',13),(29,'2026_12_03_050000_extend_financial_report_exports',13);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_cursors`
--

DROP TABLE IF EXISTS `notification_cursors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_cursors` (
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_sequence` bigint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`user_id`),
  CONSTRAINT `notification_cursors_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_cursors`
--

LOCK TABLES `notification_cursors` WRITE;
/*!40000 ALTER TABLE `notification_cursors` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_cursors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_deliveries`
--

DROP TABLE IF EXISTS `notification_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_deliveries` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `inbox_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `installation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `binding_version` bigint unsigned NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'PENDING',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `next_attempt_at` datetime(6) NOT NULL,
  `lease_token` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `lease_until` datetime(6) DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `error_code` varchar(80) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_deliveries_binding_unique` (`inbox_id`,`installation_id`,`binding_version`),
  KEY `notification_deliveries_installation_id_foreign` (`installation_id`),
  KEY `notification_deliveries_status_next_attempt_at_lease_until_index` (`status`,`next_attempt_at`,`lease_until`),
  CONSTRAINT `notification_deliveries_inbox_id_foreign` FOREIGN KEY (`inbox_id`) REFERENCES `notification_inbox` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `notification_deliveries_installation_id_foreign` FOREIGN KEY (`installation_id`) REFERENCES `push_installations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_deliveries`
--

LOCK TABLES `notification_deliveries` WRITE;
/*!40000 ALTER TABLE `notification_deliveries` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_deliveries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_events`
--

DROP TABLE IF EXISTS `notification_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_events` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(100) NOT NULL,
  `category` varchar(40) NOT NULL,
  `source_ref` json NOT NULL,
  `site_ids` json NOT NULL,
  `recipient_ids` json NOT NULL,
  `content_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `available_at` datetime(6) NOT NULL,
  `expires_at` datetime(6) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'PENDING',
  `lease_token` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `lease_until` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_events_event_key_unique` (`event_key`),
  KEY `notification_events_status_available_at_lease_until_index` (`status`,`available_at`,`lease_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_events`
--

LOCK TABLES `notification_events` WRITE;
/*!40000 ALTER TABLE `notification_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_inbox`
--

DROP TABLE IF EXISTS `notification_inbox`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_inbox` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recipient_sequence` bigint unsigned NOT NULL,
  `category` varchar(40) NOT NULL,
  `source_ref` json NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `read_at` datetime(6) DEFAULT NULL,
  `resolved_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_inbox_event_id_user_id_unique` (`event_id`,`user_id`),
  UNIQUE KEY `notification_inbox_user_id_recipient_sequence_unique` (`user_id`,`recipient_sequence`),
  KEY `notification_inbox_user_id_read_at_recipient_sequence_index` (`user_id`,`read_at`,`recipient_sequence`),
  CONSTRAINT `notification_inbox_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `notification_events` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `notification_inbox_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_inbox`
--

LOCK TABLES `notification_inbox` WRITE;
/*!40000 ALTER TABLE `notification_inbox` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_inbox` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_preferences`
--

DROP TABLE IF EXISTS `notification_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_preferences` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category` varchar(40) NOT NULL,
  `push_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_preferences_user_id_category_unique` (`user_id`,`category`),
  CONSTRAINT `notification_preferences_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_preferences`
--

LOCK TABLES `notification_preferences` WRITE;
/*!40000 ALTER TABLE `notification_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_preferences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `opening_balance_lines`
--

DROP TABLE IF EXISTS `opening_balance_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opening_balance_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opening_balance_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `condition` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `unit_cost` decimal(18,4) DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `opening_balance_lines_lot_condition_unique` (`opening_balance_id`,`lot_id`,`condition`),
  UNIQUE KEY `opening_balance_lines_line_no_unique` (`opening_balance_id`,`line_no`),
  KEY `opening_balance_lines_lot_id_foreign` (`lot_id`),
  CONSTRAINT `opening_balance_lines_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_balance_lines_opening_balance_id_foreign` FOREIGN KEY (`opening_balance_id`) REFERENCES `opening_balances` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_balance_lines_condition_check` CHECK ((`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))),
  CONSTRAINT `opening_balance_lines_qty_check` CHECK (((`qty` > 0) and (`line_no` >= 1) and ((`unit_cost` is null) or (`unit_cost` >= 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `opening_balance_lines`
--

LOCK TABLES `opening_balance_lines` WRITE;
/*!40000 ALTER TABLE `opening_balance_lines` DISABLE KEYS */;
INSERT INTO `opening_balance_lines` VALUES ('01a23579-c41c-7cb0-b9a4-a7a3857152e9','01a23579-c3ff-75a1-9857-e4dac31a8ce5',1,'01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,NULL,NULL,'2026-12-02 06:38:22.236829','2026-12-02 06:38:22.236829'),('01a23579-c41e-7926-8ef9-21c7a2f29f8e','01a23579-c3ff-75a1-9857-e4dac31a8ce5',2,'01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,NULL,NULL,'2026-12-02 06:38:22.238592','2026-12-02 06:38:22.238592'),('01a23579-c442-7526-8569-876635ecfc4a','01a23579-c435-7f2f-be25-91d52ba7959a',1,'01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,NULL,NULL,'2026-12-02 06:38:22.274342','2026-12-02 06:38:22.274342'),('01a23579-c443-7bd2-9d0c-63e4a2e8af69','01a23579-c435-7f2f-be25-91d52ba7959a',2,'01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,NULL,NULL,'2026-12-02 06:38:22.275762','2026-12-02 06:38:22.275762'),('01a23579-c47f-7db6-9372-2d72986e56f3','01a23579-c475-76c4-a936-c6b6ce39be77',1,'01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,NULL,NULL,'2026-12-02 06:38:22.335873','2026-12-02 06:38:22.335873');
/*!40000 ALTER TABLE `opening_balance_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `opening_balances`
--

DROP TABLE IF EXISTS `opening_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opening_balances` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opening_at` datetime(6) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `total_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `counted_total_qty` decimal(18,3) DEFAULT NULL,
  `count_confirmed` tinyint(1) NOT NULL DEFAULT '0',
  `draft_lines` json DEFAULT NULL,
  `notes` text,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `posted_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`status` = _ascii'POSTED') then `site_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `opening_balances_site_id_unique` (`site_id`,`id`),
  UNIQUE KEY `opening_balances_code_unique` (`code`),
  UNIQUE KEY `opening_balances_posted_site_id_unique` (`posted_site_id`),
  KEY `opening_balances_created_by_foreign` (`created_by`),
  KEY `opening_balances_posted_by_foreign` (`posted_by`),
  CONSTRAINT `opening_balances_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_balances_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_balances_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_balances_posted_check` CHECK ((((`status` = _utf8mb4'POSTED') and (`posted_by` is not null) and (`posted_at` is not null) and (`count_confirmed` = 1) and (`counted_total_qty` is not null) and (`counted_total_qty` = `total_qty`)) or ((`status` <> _utf8mb4'POSTED') and (`posted_by` is null) and (`posted_at` is null)))),
  CONSTRAINT `opening_balances_qty_check` CHECK (((`total_qty` >= 0) and ((`counted_total_qty` is null) or (`counted_total_qty` >= 0)))),
  CONSTRAINT `opening_balances_status_check` CHECK ((`status` in (_utf8mb4'DRAFT',_utf8mb4'POSTED',_utf8mb4'CANCELLED'))),
  CONSTRAINT `opening_balances_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `opening_balances`
--

LOCK TABLES `opening_balances` WRITE;
/*!40000 ALTER TABLE `opening_balances` DISABLE KEYS */;
INSERT INTO `opening_balances` (`id`, `code`, `site_id`, `opening_at`, `status`, `total_qty`, `counted_total_qty`, `count_confirmed`, `draft_lines`, `notes`, `created_by`, `posted_by`, `posted_at`, `version`, `created_at`, `updated_at`) VALUES ('01a23579-c3ff-75a1-9857-e4dac31a8ce5','DEMO-OPENING-D01','01a2354c-d5a7-72ac-8514-650d94379ff9','2026-12-01 06:38:22.166522','POSTED',13.000,13.000,1,'[{\"qty\": \"12.500\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CA-CHUA\", \"condition\": \"SELLABLE\", \"unit_cost\": null, \"product_id\": \"01a2354c-e100-7fc6-be7f-9545f007add4\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}, {\"qty\": \"0.500\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CA-CHUA\", \"condition\": \"HOLD\", \"unit_cost\": null, \"product_id\": \"01a2354c-e100-7fc6-be7f-9545f007add4\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.231827',2,'2026-12-02 06:38:22.207380','2026-12-02 06:38:22.231959'),('01a23579-c435-7f2f-be25-91d52ba7959a','DEMO-OPENING-D02','01a2354c-d5a8-73c2-a1cd-01663e33eda7','2026-12-01 06:38:22.166522','POSTED',6.250,6.250,1,'[{\"qty\": \"4.000\", \"notes\": null, \"lot_id\": \"01a23579-c418-7b53-8d1c-d1e213d01a5f\", \"condition\": \"SELLABLE\"}, {\"qty\": \"2.250\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CAI-D02\", \"condition\": \"SELLABLE\", \"unit_cost\": null, \"product_id\": \"01a2354c-e102-711e-ada5-62a51ac1a7da\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.271729',2,'2026-12-02 06:38:22.261971','2026-12-02 06:38:22.271816'),('01a23579-c455-72a7-bbba-b75e7aee259a','DEMO-OPENING-D03','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','2026-12-01 06:38:22.166522','POSTED',0.000,0.000,1,'[]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.301973',2,'2026-12-02 06:38:22.293184','2026-12-02 06:38:22.302088'),('01a23579-c475-76c4-a936-c6b6ce39be77','DEMO-OPENING-D04','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2026-12-01 06:38:22.166522','POSTED',5.000,5.000,1,'[{\"qty\": \"5.000\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CAI-D04\", \"condition\": \"HOLD\", \"unit_cost\": null, \"product_id\": \"01a2354c-e102-711e-ada5-62a51ac1a7da\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.334300',2,'2026-12-02 06:38:22.325447','2026-12-02 06:38:22.334390');
/*!40000 ALTER TABLE `opening_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `opening_receivables`
--

DROP TABLE IF EXISTS `opening_receivables`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opening_receivables` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cutover_batch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cutoff_at` datetime(6) NOT NULL,
  `legacy_basis_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opening_amount` decimal(20,0) NOT NULL,
  `source_note` text NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `opening_receivables_account_unique` (`account_id`),
  UNIQUE KEY `opening_receivables_site_code_unique` (`site_id`,`code`),
  UNIQUE KEY `opening_receivables_scope_unique` (`id`,`account_id`,`customer_id`,`site_id`),
  UNIQUE KEY `opening_receivables_batch_scope_unique` (`id`,`account_id`,`customer_id`,`site_id`,`cutover_batch_id`),
  KEY `opening_receivables_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `opening_receivables_batch_fk` (`cutover_batch_id`,`site_id`),
  KEY `opening_receivables_posted_by_fk` (`posted_by`),
  KEY `opening_receivables_request_result_id_fk` (`request_result_id`),
  CONSTRAINT `opening_receivables_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_receivables_batch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_receivables_posted_by_fk` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_receivables_request_result_id_fk` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `opening_receivables_values_check` CHECK (((`opening_amount` >= 0) and (`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (char_length(trim(`code`)) > 0) and (char_length(trim(`source_note`)) > 0) and regexp_like(`legacy_basis_fingerprint`,_utf8mb4'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `opening_receivables`
--

LOCK TABLES `opening_receivables` WRITE;
/*!40000 ALTER TABLE `opening_receivables` DISABLE KEYS */;
/*!40000 ALTER TABLE `opening_receivables` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `passkeys`
--

DROP TABLE IF EXISTS `passkeys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `passkeys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(255) NOT NULL,
  `credential_id` varchar(255) NOT NULL,
  `credential` json NOT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `passkeys_credential_id_unique` (`credential_id`),
  KEY `passkeys_user_id_index` (`user_id`),
  CONSTRAINT `passkeys_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `passkeys`
--

LOCK TABLES `passkeys` WRITE;
/*!40000 ALTER TABLE `passkeys` DISABLE KEYS */;
/*!40000 ALTER TABLE `passkeys` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_receipts`
--

DROP TABLE IF EXISTS `payment_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_receipts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `method` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'CASH',
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_kind_context` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cash_event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `debt_entry_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `amount_tendered` decimal(20,0) NOT NULL,
  `change_amount` decimal(20,0) NOT NULL,
  `retained_amount` decimal(20,0) NOT NULL,
  `debt_before` decimal(20,0) NOT NULL,
  `debt_after` decimal(20,0) NOT NULL,
  `account_version_before` int unsigned DEFAULT NULL,
  `account_version_after` int unsigned DEFAULT NULL,
  `received_at` datetime(6) NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `cash_event_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'CUSTOMER_RECEIPT',
  `notes` text,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipts_request_unique` (`request_result_id`),
  UNIQUE KEY `receipts_site_unique` (`id`,`site_id`),
  UNIQUE KEY `receipts_component_context_unique` (`id`,`kind`,`sale_kind_context`),
  UNIQUE KEY `receipts_session_unique` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `payment_receipts_code_unique` (`code`),
  UNIQUE KEY `receipts_correction_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`,`cash_session_id`,`kind`),
  UNIQUE KEY `receipts_original_sale_unique` (`sale_id`),
  UNIQUE KEY `receipts_cash_event_unique` (`cash_event_id`),
  UNIQUE KEY `receipts_debt_entry_unique` (`debt_entry_id`),
  UNIQUE KEY `receipts_account_unique` (`id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `receipts_checkout_scope_unique` (`id`,`sale_id`,`site_id`,`shift_id`,`business_period_id`,`cash_session_id`,`kind`,`sale_kind_context`),
  UNIQUE KEY `receipts_customer_unique` (`id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `receipts_correction_sale_unique` (`sale_id`,`id`,`site_id`),
  KEY `receipts_session_fk` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `posted_by_payment_receipts_fk` (`posted_by`),
  KEY `receipts_sale_scope_fk` (`sale_id`,`site_id`,`shift_id`,`business_period_id`,`sale_kind_context`),
  KEY `receipts_sale_customer_fk` (`sale_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `receipts_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `receipts_customer_fk` (`customer_id`),
  KEY `receipts_cash_event_backref_fk` (`cash_event_id`,`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`cash_event_type`),
  KEY `receipts_debt_entry_backref_fk` (`debt_entry_id`,`id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `payment_receipts_request_fk` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `posted_by_payment_receipts_fk` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_cash_event_backref_fk` FOREIGN KEY (`cash_event_id`, `id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `cash_event_type`) REFERENCES `cash_events` (`id`, `payment_receipt_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `event_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_customer_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_debt_entry_backref_fk` FOREIGN KEY (`debt_entry_id`, `id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `receivable_entries` (`id`, `payment_receipt_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_sale_customer_fk` FOREIGN KEY (`sale_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `sales` (`id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_sale_scope_fk` FOREIGN KEY (`sale_id`, `site_id`, `shift_id`, `business_period_id`, `sale_kind_context`) REFERENCES `sales` (`id`, `site_id`, `shift_id`, `business_period_id`, `sale_kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_session_fk` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipts_account_check` CHECK ((((`sale_kind_context` = _ascii'RETAIL') and (`account_id` is null) and (`account_version_before` is null) and (`account_version_after` is null) and (`debt_before` = 0) and (`debt_after` = 0) and (`debt_entry_id` is null)) or ((`sale_kind_context` in (_ascii'WHOLESALE',_ascii'NONE')) and (`customer_id` is not null) and (`account_id` is not null) and (`account_version_before` is not null) and (`account_version_before` >= 1) and (`account_version_after` is not null) and (`account_version_after` >= `account_version_before`)))),
  CONSTRAINT `receipts_kind_check` CHECK ((((`kind` = _ascii'CHECKOUT') and (`sale_id` is not null) and (`sale_kind_context` in (_ascii'RETAIL',_ascii'WHOLESALE'))) or ((`kind` = _ascii'DEBT_COLLECTION') and (`sale_id` is null) and (`sale_kind_context` = _ascii'NONE') and (`customer_id` is not null) and (`account_id` is not null)))),
  CONSTRAINT `receipts_posting_check` CHECK ((((`status` = _ascii'POSTING') and (`cash_event_id` is null) and (`debt_entry_id` is null)) or ((`status` = _ascii'POSTED') and (`cash_event_id` is not null) and ((`kind` <> _ascii'DEBT_COLLECTION') or (`debt_entry_id` is not null))))),
  CONSTRAINT `receipts_values_check` CHECK (((`version` = 1) and (`method` = _ascii'CASH') and (`cash_event_type` = _ascii'CUSTOMER_RECEIPT') and (char_length(trim(`code`)) > 0) and (`retained_amount` > 0) and (`amount_tendered` >= 0) and (`change_amount` >= 0) and (`amount_tendered` = (`change_amount` + `retained_amount`)) and (`debt_before` >= 0) and (`debt_after` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_receipts`
--

LOCK TABLES `payment_receipts` WRITE;
/*!40000 ALTER TABLE `payment_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(160) NOT NULL,
  `is_site_scoped` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES ('01a2354c-d55f-7ed0-8d62-1f21d879bfb5','catalog.manage','Quản lý danh mục',0,'2026-12-02 05:49:17.536635','2026-12-02 05:49:17.536635'),('01a2354c-d564-731e-8e85-ded7f5a2d819','suppliers.manage','Quản lý nhà cung cấp',0,'2026-12-02 05:49:17.540260','2026-12-02 05:49:17.540260'),('01a2354c-d565-70f1-b5c4-d10216c09f0b','customers.manage','Quản lý khách hàng',0,'2026-12-02 05:49:17.541084','2026-12-02 05:49:17.541084'),('01a2354c-d567-7497-95c3-bd52015b6f58','identity.manage','Quản lý tài khoản, vai trò và điểm',0,'2026-12-02 05:49:17.543353','2026-12-02 05:49:17.543353'),('01a2354c-d568-7370-8b0a-635a7d627e61','stock.market.view','Tra cứu tồn toàn chợ',0,'2026-12-02 05:49:17.544242','2026-12-02 05:49:17.544242'),('01a2354c-d568-7e3d-8b0a-635a7dd1c540','periods.manage','Quản lý kỳ ca toàn chợ',0,'2026-12-02 05:49:17.544929','2026-12-02 05:49:17.544929'),('01a2354c-d569-7887-814b-e6cb7a4a7131','catalog.view','Xem danh mục',1,'2026-12-02 05:49:17.545552','2026-12-02 05:49:17.545552'),('01a2354c-d56a-71c2-846b-99333b1b5ef4','suppliers.view','Xem nhà cung cấp',1,'2026-12-02 05:49:17.546130','2026-12-02 05:49:17.546130'),('01a2354c-d56a-79b2-846b-99333bf713f5','customers.view','Xem khách hàng',1,'2026-12-02 05:49:17.546620','2026-12-02 05:49:17.546620'),('01a2354c-d56b-719d-97d9-f3661e16c6a6','customers.create','Tạo khách hàng',1,'2026-12-02 05:49:17.547118','2026-12-02 05:49:17.547118'),('01a2354c-d56b-7f4f-97d9-f3661f0c740d','costs.view','Xem giá vốn và lãi gộp',1,'2026-12-02 05:49:17.547986','2026-12-02 05:49:17.547986'),('01a2354c-d56c-78a7-b308-a1ef6322dd8c','costs.manage','Nhập và sửa giá vốn',1,'2026-12-02 05:49:17.548567','2026-12-02 05:49:17.548567'),('01a2354c-d56d-78b4-ad86-528f5bdf0c05','notifications.view','Xem thông báo',1,'2026-12-02 05:49:17.549665','2026-12-02 05:49:17.549665'),('01a2354c-d56e-7bef-8042-d7ffcac9fd96','stock.view','Xem tồn tại điểm',1,'2026-12-02 05:49:17.550774','2026-12-02 05:49:17.550774'),('01a2354c-d56f-77ef-b4ea-14ee68318cca','purchase-plans.view','Xem phiếu nhập dự kiến',1,'2026-12-02 05:49:17.551517','2026-12-02 05:49:17.551517'),('01a2354c-d570-7164-bfda-f53e2dd74105','purchase-plans.manage','Lập và sửa phiếu nhập dự kiến',1,'2026-12-02 05:49:17.552104','2026-12-02 05:49:17.552104'),('01a2354c-d570-7aa7-bfda-f53e2e9f4501','goods-receipts.view','Xem phiếu thực nhận',1,'2026-12-02 05:49:17.552683','2026-12-02 05:49:17.552683'),('01a2354c-d571-7297-bf9d-6df201f63c0f','goods-receipts.create','Xác nhận thực nhận hàng',1,'2026-12-02 05:49:17.553177','2026-12-02 05:49:17.553177'),('01a2354c-d571-7a72-bf9d-6df202f19188','sales.view','Xem đơn bán',1,'2026-12-02 05:49:17.553665','2026-12-02 05:49:17.553665'),('01a2354c-d572-727e-9c69-26b054c7ea45','sales.create','Bán hàng',1,'2026-12-02 05:49:17.554171','2026-12-02 05:49:17.554171'),('01a2354c-d572-7a87-9c69-26b05546b06a','sales.reverse','Đảo đơn bán nhập sai',1,'2026-12-02 05:49:17.554671','2026-12-02 05:49:17.554671'),('01a2354c-d573-72a3-90fe-3a2036f322f4','sales.return','Lập phiếu trả hàng',1,'2026-12-02 05:49:17.555186','2026-12-02 05:49:17.555186'),('01a2354c-d573-7ea3-90fe-3a2037376f0e','hold.create','Tạm giữ hàng',1,'2026-12-02 05:49:17.555941','2026-12-02 05:49:17.555941'),('01a2354c-d574-7e10-95c0-e470cf30a0a8','hold.release','Giải tỏa hàng tạm giữ',1,'2026-12-02 05:49:17.556917','2026-12-02 05:49:17.556917'),('01a2354c-d577-7d02-a91f-f57863205bad','wastage.create','Ghi nhận hao hụt',1,'2026-12-02 05:49:17.559880','2026-12-02 05:49:17.559880'),('01a2354c-d57a-75a1-b3b1-265479929fc8','transfers.view','Xem điều chuyển',1,'2026-12-02 05:49:17.562447','2026-12-02 05:49:17.562447'),('01a2354c-d57b-7608-b55e-dafdc247d5b4','transfers.create','Lập và xuất điều chuyển',1,'2026-12-02 05:49:17.563401','2026-12-02 05:49:17.563401'),('01a2354c-d57b-7e20-b55e-dafdc2e10fd3','transfers.receive','Nhận điều chuyển',1,'2026-12-02 05:49:17.563897','2026-12-02 05:49:17.563897'),('01a2354c-d57c-76a3-828d-cb046da3902e','transfers.reconcile','Đối soát chênh lệch điều chuyển',1,'2026-12-02 05:49:17.564432','2026-12-02 05:49:17.564432'),('01a2354c-d57c-7f68-828d-cb046e7654f0','inventory.count','Lập kiểm kê',1,'2026-12-02 05:49:17.564977','2026-12-02 05:49:17.564977'),('01a2354c-d57d-7be7-b723-de47a2c0e3ab','inventory.adjust','Điều chỉnh kho',1,'2026-12-02 05:49:17.565782','2026-12-02 05:49:17.565782'),('01a2354c-d57f-7466-9573-cb06b1899132','shifts.view','Xem ca làm',1,'2026-12-02 05:49:17.567322','2026-12-02 05:49:17.567322'),('01a2354c-d57f-7f4f-9573-cb06b24b4421','shifts.open','Mở ca',1,'2026-12-02 05:49:17.567977','2026-12-02 05:49:17.567977'),('01a2354c-d580-7b3f-b3c6-fa711be08d6b','shifts.close.request','Đề nghị chốt ca',1,'2026-12-02 05:49:17.568727','2026-12-02 05:49:17.568727'),('01a2354c-d581-7439-96b5-466055730a00','shifts.close','Xác nhận và chốt ca',1,'2026-12-02 05:49:17.569279','2026-12-02 05:49:17.569279'),('01a2354c-d581-7d3b-96b5-46605661e4e0','opening-balances.manage','Nhập và ghi sổ tồn đầu',1,'2026-12-02 05:49:17.569843','2026-12-02 05:49:17.569843'),('01a2354c-d582-759d-a5a3-eaa93e11e2cb','reports.view','Xem báo cáo tại điểm',1,'2026-12-02 05:49:17.570369','2026-12-02 05:49:17.570369'),('01a2354c-d582-7f2f-a5a3-eaa93e2ef121','payments.view','Xem tiền và công nợ',1,'2026-12-02 05:49:17.570965','2026-12-02 05:49:17.570965'),('01a2354c-d583-7916-9282-88bcb0394f37','payments.receive','Ghi nhận thu tiền',1,'2026-12-02 05:49:17.571585','2026-12-02 05:49:17.571585'),('01a2354c-d584-7312-83e2-5324a932d571','payments.correct','Sửa phiếu thu theo quy trình',1,'2026-12-02 05:49:17.572210','2026-12-02 05:49:17.572210'),('01a2354c-d584-7c41-83e2-5324a94bb2e2','refund.approve','Duyệt hồ sơ hoàn tiền',1,'2026-12-02 05:49:17.572783','2026-12-02 05:49:17.572783'),('01a2354c-d585-74ed-92ee-3fa11c7bade6','refund.pay','Chi hoàn tiền',1,'2026-12-02 05:49:17.573325','2026-12-02 05:49:17.573325'),('01a2354c-d585-7d58-92ee-3fa11d3c6f1a','cash.handover','Bàn giao quỹ',1,'2026-12-02 05:49:17.573851','2026-12-02 05:49:17.573851'),('01a23cd7-a890-78f1-822f-8a113619365c','payments.cutover.manage','Chuẩn bị chuyển sổ tiền và công nợ',1,'2026-12-03 16:58:16.082184','2026-12-03 16:58:16.082184'),('01a23cd7-a897-746a-a509-b5a309a4e6c9','receivables.initialize','Đối chiếu và nhập công nợ đầu',1,'2026-12-03 16:58:16.087331','2026-12-03 16:58:16.087331'),('01a23cd7-a898-7bbe-b755-ba817a3eb90b','receivables.adjust','Điều chỉnh công nợ có chứng từ',1,'2026-12-03 16:58:16.088783','2026-12-03 16:58:16.088783'),('01a23cd7-a89a-708f-b0af-648352a19b70','cash.view','Xem quỹ tiền mặt',1,'2026-12-03 16:58:16.090074','2026-12-03 16:58:16.090074'),('01a23cd7-a89b-7400-9189-0731a0a23d06','cash.sources.confirm','Xác nhận thực nhận nguồn quỹ',1,'2026-12-03 16:58:16.091289','2026-12-03 16:58:16.091289'),('01a23cd7-a89c-7506-96a3-5d7f2120f9d6','cash.sessions.open','Xác nhận tiền đầu ca',1,'2026-12-03 16:58:16.092351','2026-12-03 16:58:16.092351'),('01a23cd7-a89d-74ac-af8e-880325209cf4','cash.sessions.fund','Nhận cấp thêm quỹ trong ca',1,'2026-12-03 16:58:16.093334','2026-12-03 16:58:16.093334'),('01a23cd7-a89e-74d9-b06c-6464327db928','cash.count','Nhập và trình kiểm đếm quỹ',1,'2026-12-03 16:58:16.094341','2026-12-03 16:58:16.094341'),('01a23cd7-a89f-73b2-88c5-9b1f237c533e','cash.count.approve','Duyệt kiểm đếm và chênh lệch quỹ',1,'2026-12-03 16:58:16.095266','2026-12-03 16:58:16.095266'),('01a23cd7-a8a0-73db-a753-1dd64deba0b6','cash.remit','Giao nhận nộp tiền giữa ca',1,'2026-12-03 16:58:16.096285','2026-12-03 16:58:16.096285'),('01a23cd7-a8a1-76f5-b73b-1f0138c8da76','cash.handover.resolve','Xử lý trách nhiệm bàn giao thiếu',1,'2026-12-03 16:58:16.097481','2026-12-03 16:58:16.097481');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personal_access_tokens`
--

DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personal_access_tokens`
--

LOCK TABLES `personal_access_tokens` WRITE;
/*!40000 ALTER TABLE `personal_access_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `personal_access_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(200) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `image_attachment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `unit` varchar(10) NOT NULL DEFAULT 'kg',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `products_code_unique` (`code`),
  KEY `products_image_attachment_id_foreign` (`image_attachment_id`),
  KEY `products_is_active_name_index` (`is_active`,`name`),
  CONSTRAINT `products_image_attachment_id_foreign` FOREIGN KEY (`image_attachment_id`) REFERENCES `attachments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `products_unit_kg` CHECK ((`unit` = _utf8mb4'kg')),
  CONSTRAINT `products_version_positive` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES ('01a2354c-e100-7fc6-be7f-9545f007add4','DEMO_CA_CHUA','Cà chua (dữ liệu thử)','Rau củ',NULL,'kg',1,1,'2026-12-02 05:49:20.513049','2026-12-02 05:49:20.513049'),('01a2354c-e102-711e-ada5-62a51ac1a7da','DEMO_CAI_XANH','Cải xanh (dữ liệu thử)','Rau củ',NULL,'kg',1,1,'2026-12-02 05:49:20.514092','2026-12-02 05:49:20.514092');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_plan_lines`
--

DROP TABLE IF EXISTS `purchase_plan_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_plan_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `purchase_plan_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `expected_date` date NOT NULL,
  `planned_qty` decimal(18,3) NOT NULL,
  `received_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `optional_expected_cost` decimal(18,4) DEFAULT NULL,
  `proposed_sale_price` decimal(18,4) DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchase_plan_lines_product_unique` (`purchase_plan_id`,`product_id`),
  UNIQUE KEY `purchase_plan_lines_number_unique` (`purchase_plan_id`,`line_no`),
  UNIQUE KEY `purchase_plan_lines_source_unique` (`purchase_plan_id`,`id`,`product_id`),
  KEY `purchase_plan_lines_product_id_foreign` (`product_id`),
  CONSTRAINT `purchase_plan_lines_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plan_lines_purchase_plan_id_foreign` FOREIGN KEY (`purchase_plan_id`) REFERENCES `purchase_plans` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plan_lines_price_check` CHECK ((((`optional_expected_cost` is null) or (`optional_expected_cost` >= 0)) and ((`proposed_sale_price` is null) or (`proposed_sale_price` >= 0)))),
  CONSTRAINT `purchase_plan_lines_qty_check` CHECK (((`line_no` >= 1) and (`planned_qty` > 0) and (`received_qty` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_plan_lines`
--

LOCK TABLES `purchase_plan_lines` WRITE;
/*!40000 ALTER TABLE `purchase_plan_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_plan_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_plans`
--

DROP TABLE IF EXISTS `purchase_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_plans` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `supplier_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expected_date` date NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `notes` text,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sent_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `sent_at` datetime(6) DEFAULT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `closed_at` datetime(6) DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `close_reason` varchar(1000) DEFAULT NULL,
  `cancel_reason` varchar(1000) DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchase_plans_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `purchase_plans_code_unique` (`code`),
  KEY `purchase_plans_created_by_foreign` (`created_by`),
  KEY `purchase_plans_sent_by_foreign` (`sent_by`),
  KEY `purchase_plans_closed_by_foreign` (`closed_by`),
  KEY `purchase_plans_cancelled_by_foreign` (`cancelled_by`),
  KEY `purchase_plans_site_status_date_index` (`site_id`,`status`,`expected_date`,`id`),
  KEY `purchase_plans_supplier_id_expected_date_index` (`supplier_id`,`expected_date`),
  CONSTRAINT `purchase_plans_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_sent_by_foreign` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `purchase_plans_cancelled_check` CHECK ((((`status` = _utf8mb4'CANCELLED') and (`cancelled_by` is not null) and (`cancelled_at` is not null) and (`cancel_reason` is not null) and (char_length(trim(`cancel_reason`)) > 0)) or ((`status` <> _utf8mb4'CANCELLED') and (`cancelled_by` is null) and (`cancelled_at` is null) and (`cancel_reason` is null)))),
  CONSTRAINT `purchase_plans_closed_check` CHECK ((((`status` = _utf8mb4'CLOSED_SHORT') and (`closed_by` is not null) and (`closed_at` is not null) and (`close_reason` is not null) and (char_length(trim(`close_reason`)) > 0)) or ((`status` <> _utf8mb4'CLOSED_SHORT') and (`closed_by` is null) and (`closed_at` is null) and (`close_reason` is null)))),
  CONSTRAINT `purchase_plans_completed_check` CHECK ((((`status` = _utf8mb4'RECEIVED') and (`completed_at` is not null)) or ((`status` <> _utf8mb4'RECEIVED') and (`completed_at` is null)))),
  CONSTRAINT `purchase_plans_sent_check` CHECK ((((`sent_by` is null) and (`sent_at` is null) and (`status` in (_utf8mb4'DRAFT',_utf8mb4'CANCELLED'))) or ((`sent_by` is not null) and (`sent_at` is not null) and (`status` <> _utf8mb4'DRAFT')))),
  CONSTRAINT `purchase_plans_status_check` CHECK ((`status` in (_utf8mb4'DRAFT',_utf8mb4'SENT',_utf8mb4'PARTIAL',_utf8mb4'RECEIVED',_utf8mb4'CLOSED_SHORT',_utf8mb4'CANCELLED'))),
  CONSTRAINT `purchase_plans_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_plans`
--

LOCK TABLES `purchase_plans` WRITE;
/*!40000 ALTER TABLE `purchase_plans` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_installations`
--

DROP TABLE IF EXISTS `push_installations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_installations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `auth_device_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `platform` varchar(20) NOT NULL,
  `project` varchar(100) NOT NULL,
  `environment` varchar(30) NOT NULL,
  `fid` text NOT NULL,
  `fid_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `binding_version` bigint unsigned NOT NULL DEFAULT '1',
  `ownership_secret_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `permission_status` varchar(20) NOT NULL,
  `last_seen_at` datetime(6) NOT NULL,
  `revoked_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `push_installations_project_fid_hash_unique` (`project`,`fid_hash`),
  KEY `push_installations_auth_device_id_foreign` (`auth_device_id`),
  KEY `push_installations_user_id_revoked_at_index` (`user_id`,`revoked_at`),
  CONSTRAINT `push_installations_auth_device_id_foreign` FOREIGN KEY (`auth_device_id`) REFERENCES `auth_devices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `push_installations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_installations`
--

LOCK TABLES `push_installations` WRITE;
/*!40000 ALTER TABLE `push_installations` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_installations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reasons`
--

DROP TABLE IF EXISTS `reasons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reasons` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(200) NOT NULL,
  `type` varchar(20) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reasons_code_unique` (`code`),
  KEY `reasons_is_active_name_index` (`is_active`,`name`),
  CONSTRAINT `reasons_type_valid` CHECK ((`type` in (_utf8mb4'WASTE',_utf8mb4'ADJUSTMENT'))),
  CONSTRAINT `reasons_version_positive` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reasons`
--

LOCK TABLES `reasons` WRITE;
/*!40000 ALTER TABLE `reasons` DISABLE KEYS */;
INSERT INTO `reasons` VALUES ('01a2354c-e107-7087-9b70-ecf82748662e','DEMO_HU_HONG','Hư hỏng (dữ liệu thử)','WASTE',1,1,'2026-12-02 05:49:20.519070','2026-12-02 05:49:20.519070'),('01a2354c-e107-7a72-9b70-ecf827e9ddb9','DEMO_DIEU_CHINH','Điều chỉnh (dữ liệu thử)','ADJUSTMENT',1,1,'2026-12-02 05:49:20.519672','2026-12-02 05:49:20.519672');
/*!40000 ALTER TABLE `reasons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receipt_components`
--

DROP TABLE IF EXISTS `receipt_components`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receipt_components` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_kind_context` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipt_components_kind_unique` (`receipt_id`,`kind`),
  UNIQUE KEY `components_correction_scope_unique` (`id`,`receipt_id`,`kind`),
  KEY `receipt_components_header_fk` (`receipt_id`,`receipt_kind`,`sale_kind_context`),
  CONSTRAINT `receipt_components_header_fk` FOREIGN KEY (`receipt_id`, `receipt_kind`, `sale_kind_context`) REFERENCES `payment_receipts` (`id`, `kind`, `sale_kind_context`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receipt_components_kind_check` CHECK (((`amount` > 0) and (((`kind` = _ascii'CURRENT_SALE') and (`receipt_kind` = _ascii'CHECKOUT') and (`sale_kind_context` in (_ascii'RETAIL',_ascii'WHOLESALE'))) or ((`kind` = _ascii'DEBT_COLLECTION') and (((`receipt_kind` = _ascii'CHECKOUT') and (`sale_kind_context` = _ascii'WHOLESALE')) or ((`receipt_kind` = _ascii'DEBT_COLLECTION') and (`sale_kind_context` = _ascii'NONE')))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receipt_components`
--

LOCK TABLES `receipt_components` WRITE;
/*!40000 ALTER TABLE `receipt_components` DISABLE KEYS */;
/*!40000 ALTER TABLE `receipt_components` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receivable_adjustments`
--

DROP TABLE IF EXISTS `receivable_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receivable_adjustments` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `signed_amount` decimal(20,0) NOT NULL,
  `reason` text NOT NULL,
  `source_reference` text NOT NULL,
  `approver_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_at` datetime(6) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receivable_adjustments_site_code_unique` (`site_id`,`code`),
  UNIQUE KEY `receivable_adjustments_scope_unique` (`id`,`account_id`,`customer_id`,`site_id`),
  KEY `receivable_adjustments_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `receivable_adjustments_shift_fk` (`site_id`,`shift_id`,`business_period_id`),
  KEY `receivable_adjustments_approver_id_fk` (`approver_id`),
  KEY `receivable_adjustments_posted_by_fk` (`posted_by`),
  KEY `receivable_adjustments_request_result_id_fk` (`request_result_id`),
  CONSTRAINT `receivable_adjustments_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_adjustments_approver_id_fk` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_adjustments_posted_by_fk` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_adjustments_request_result_id_fk` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_adjustments_shift_fk` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_adjustments_values_check` CHECK (((`signed_amount` <> 0) and (`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (char_length(trim(`code`)) > 0) and (char_length(trim(`reason`)) > 0) and (char_length(trim(`source_reference`)) > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receivable_adjustments`
--

LOCK TABLES `receivable_adjustments` WRITE;
/*!40000 ALTER TABLE `receivable_adjustments` DISABLE KEYS */;
/*!40000 ALTER TABLE `receivable_adjustments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receivable_cutover_batches`
--

DROP TABLE IF EXISTS `receivable_cutover_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receivable_cutover_batches` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `state` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PREPARING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `proposed_cutoff_at` datetime(6) DEFAULT NULL,
  `final_cutoff_at` datetime(6) DEFAULT NULL,
  `frozen_at` datetime(6) DEFAULT NULL,
  `activated_at` datetime(6) DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `legacy_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `legacy_business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `legacy_close_snapshot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activation_epoch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `legacy_basis_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `source_note` text NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `frozen_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activated_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `effective_business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancellation_reason` text,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cutover_site_code_unique` (`site_id`,`code`),
  UNIQUE KEY `cutover_site_scope_unique` (`id`,`site_id`),
  UNIQUE KEY `cutover_epoch_scope_unique` (`id`,`site_id`,`activation_epoch_id`),
  KEY `receivable_cutover_batches_created_by_fk` (`created_by`),
  KEY `receivable_cutover_batches_frozen_by_fk` (`frozen_by`),
  KEY `receivable_cutover_batches_activated_by_fk` (`activated_by`),
  KEY `receivable_cutover_batches_cancelled_by_fk` (`cancelled_by`),
  KEY `receivable_cutover_batches_effective_business_period_id_fk` (`effective_business_period_id`),
  KEY `cutover_legacy_shift_fk` (`site_id`,`legacy_shift_id`,`legacy_business_period_id`),
  KEY `cutover_legacy_snapshot_fk` (`legacy_close_snapshot_id`,`site_id`,`legacy_shift_id`,`legacy_business_period_id`),
  CONSTRAINT `cutover_legacy_shift_fk` FOREIGN KEY (`site_id`, `legacy_shift_id`, `legacy_business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cutover_legacy_snapshot_fk` FOREIGN KEY (`legacy_close_snapshot_id`, `site_id`, `legacy_shift_id`, `legacy_business_period_id`) REFERENCES `shift_close_snapshots` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_activated_by_fk` FOREIGN KEY (`activated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_cancelled_by_fk` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_effective_business_period_id_fk` FOREIGN KEY (`effective_business_period_id`) REFERENCES `business_periods` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_frozen_by_fk` FOREIGN KEY (`frozen_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_cutover_batches_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `cutover_activation_check` CHECK ((((`state` = _ascii'ACTIVE') and (`activation_epoch_id` is not null) and (`activated_by` is not null) and (`activated_at` is not null) and (`effective_business_period_id` is not null)) or ((`state` <> _ascii'ACTIVE') and (`activation_epoch_id` is null) and (`activated_by` is null) and (`activated_at` is null) and (`effective_business_period_id` is null)))),
  CONSTRAINT `cutover_cancel_check` CHECK ((((`state` = _utf8mb4'CANCELLED') and (`cancelled_by` is not null) and (`cancelled_at` is not null) and (`cancellation_reason` is not null) and (char_length(trim(`cancellation_reason`)) > 0)) or ((`state` <> _utf8mb4'CANCELLED') and (`cancelled_by` is null) and (`cancelled_at` is null) and (`cancellation_reason` is null)))),
  CONSTRAINT `cutover_freeze_check` CHECK ((((`state` in (_ascii'PREPARING',_ascii'CANCELLED')) and (`final_cutoff_at` is null) and (`legacy_shift_id` is null) and (`legacy_business_period_id` is null) and (`legacy_close_snapshot_id` is null) and (`legacy_basis_fingerprint` is null) and (`frozen_by` is null) and (`frozen_at` is null)) or ((`state` in (_ascii'LEGACY_FROZEN',_ascii'ACTIVE')) and (`final_cutoff_at` is not null) and (`legacy_shift_id` is not null) and (`legacy_business_period_id` is not null) and (`legacy_close_snapshot_id` is not null) and (`legacy_basis_fingerprint` is not null) and regexp_like(`legacy_basis_fingerprint`,_ascii'^[0-9a-f]{64}$') and (`frozen_by` is not null) and (`frozen_at` is not null)))),
  CONSTRAINT `cutover_values_check` CHECK (((`version` >= 1) and (char_length(trim(`code`)) > 0) and (char_length(trim(`source_note`)) > 0) and (`state` in (_ascii'PREPARING',_ascii'LEGACY_FROZEN',_ascii'ACTIVE',_ascii'CANCELLED'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receivable_cutover_batches`
--

LOCK TABLES `receivable_cutover_batches` WRITE;
/*!40000 ALTER TABLE `receivable_cutover_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `receivable_cutover_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receivable_entries`
--

DROP TABLE IF EXISTS `receivable_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receivable_entries` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sequence` bigint unsigned NOT NULL,
  `entry_type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `signed_amount` decimal(20,0) NOT NULL,
  `balance_before` decimal(20,0) NOT NULL,
  `balance_after` decimal(20,0) NOT NULL,
  `source_type` varchar(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_leg` varchar(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opening_receivable_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receivable_adjustment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posted_at` datetime(6) NOT NULL,
  `reversal_of_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  `sale_settlement_snapshot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `payment_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `settlement_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `settlement_correction_effect_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `correction_effect_no` int unsigned DEFAULT NULL,
  `return_financial_resolution_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receivable_entries_sequence_unique` (`account_id`,`sequence`),
  UNIQUE KEY `receivable_entries_source_leg_unique` (`source_type`,`source_id`,`source_leg`),
  UNIQUE KEY `receivable_entries_scope_unique` (`id`,`account_id`,`customer_id`,`site_id`),
  UNIQUE KEY `entries_settlement_backref_unique` (`id`,`sale_settlement_snapshot_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `entries_receipt_backref_unique` (`id`,`payment_receipt_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `entries_correction_backref_unique` (`id`,`settlement_correction_effect_id`,`settlement_correction_id`,`correction_effect_no`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `entries_correction_effect_unique` (`settlement_correction_effect_id`),
  UNIQUE KEY `m10_u20` (`id`,`return_financial_resolution_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`),
  KEY `receivable_entries_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `receivable_entries_actor_id_fk` (`actor_id`),
  KEY `receivable_entries_shift_fk` (`site_id`,`shift_id`,`business_period_id`),
  KEY `receivable_entries_opening_fk` (`opening_receivable_id`,`account_id`,`customer_id`,`site_id`),
  KEY `receivable_entries_adjustment_fk` (`receivable_adjustment_id`,`account_id`,`customer_id`,`site_id`),
  KEY `receivable_entries_reversal_fk` (`reversal_of_id`,`account_id`,`customer_id`,`site_id`),
  KEY `entries_settlement_source_index` (`sale_settlement_snapshot_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `entries_receipt_source_index` (`payment_receipt_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `entries_correction_effect_index` (`settlement_correction_effect_id`,`settlement_correction_id`,`correction_effect_no`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m10_i33` (`return_financial_resolution_id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`,`signed_amount`,`actor_id`),
  CONSTRAINT `entries_correction_effect_fk` FOREIGN KEY (`settlement_correction_effect_id`, `settlement_correction_id`, `correction_effect_no`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `settlement_correction_account_effects` (`id`, `correction_id`, `line_no`, `account_id`, `customer_id`, `site_id`, `posting_shift_id`, `posting_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `entries_receipt_source_fk` FOREIGN KEY (`payment_receipt_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `payment_receipts` (`id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `entries_settlement_source_fk` FOREIGN KEY (`sale_settlement_snapshot_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `sale_settlement_snapshots` (`id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk33` FOREIGN KEY (`return_financial_resolution_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`) REFERENCES `return_financial_resolutions` (`id`, `account_id`, `customer_id`, `site_id`, `posting_shift_id`, `posting_period_id`, `debt_signed_amount`, `approved_by`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_actor_id_fk` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_adjustment_fk` FOREIGN KEY (`receivable_adjustment_id`, `account_id`, `customer_id`, `site_id`) REFERENCES `receivable_adjustments` (`id`, `account_id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_opening_fk` FOREIGN KEY (`opening_receivable_id`, `account_id`, `customer_id`, `site_id`) REFERENCES `opening_receivables` (`id`, `account_id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_reversal_fk` FOREIGN KEY (`reversal_of_id`, `account_id`, `customer_id`, `site_id`) REFERENCES `receivable_entries` (`id`, `account_id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_shift_fk` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `receivable_entries_reversal_check` CHECK (((`reversal_of_id` is null) or (`reversal_of_id` <> `id`))),
  CONSTRAINT `receivable_entries_source_check` CHECK ((((((((`source_type` = _utf8mb4'OPENING_RECEIVABLE') and (`source_leg` = _utf8mb4'OPENING') and (`entry_type` = _utf8mb4'OPENING') and (`opening_receivable_id` is not null) and (`opening_receivable_id` = `source_id`) and (`receivable_adjustment_id` is null) and (`sale_settlement_snapshot_id` is null) and (`payment_receipt_id` is null)) or ((`source_type` = _utf8mb4'RECEIVABLE_ADJUSTMENT') and (`source_leg` = _utf8mb4'ADJUSTMENT') and (`entry_type` = _utf8mb4'ADJUSTMENT') and (`receivable_adjustment_id` is not null) and (`receivable_adjustment_id` = `source_id`) and (`opening_receivable_id` is null) and (`sale_settlement_snapshot_id` is null) and (`payment_receipt_id` is null)) or ((`source_type` = _utf8mb4'SALE_SETTLEMENT_SNAPSHOT') and (`source_leg` = _utf8mb4'SALE_CREDIT') and (`entry_type` = _utf8mb4'SALE_CREDIT') and (`sale_settlement_snapshot_id` is not null) and (`sale_settlement_snapshot_id` = `source_id`) and (`opening_receivable_id` is null) and (`receivable_adjustment_id` is null) and (`payment_receipt_id` is null) and (`reversal_of_id` is null)) or ((`source_type` = _utf8mb4'PAYMENT_RECEIPT') and (`source_leg` = _utf8mb4'DEBT_COLLECTION') and (`entry_type` = _utf8mb4'DEBT_COLLECTION') and (`payment_receipt_id` is not null) and (`payment_receipt_id` = `source_id`) and (`opening_receivable_id` is null) and (`receivable_adjustment_id` is null) and (`sale_settlement_snapshot_id` is null) and (`reversal_of_id` is null))) and (`settlement_correction_id` is null) and (`settlement_correction_effect_id` is null) and (`correction_effect_no` is null)) or ((`source_type` = _utf8mb4'SETTLEMENT_CORRECTION') and (`entry_type` = _utf8mb4'CORRECTION') and (`settlement_correction_id` is not null) and (`settlement_correction_effect_id` is not null) and (`correction_effect_no` is not null) and (`correction_effect_no` >= 1) and (`source_id` = `settlement_correction_id`) and (`source_leg` = concat(_utf8mb4'ACCOUNT_EFFECT:',`correction_effect_no`)) and (`signed_amount` <> 0) and (`opening_receivable_id` is null) and (`receivable_adjustment_id` is null) and (`sale_settlement_snapshot_id` is null) and (`payment_receipt_id` is null) and (`reversal_of_id` is null))) and (`return_financial_resolution_id` is null)) or ((`source_type` = _utf8mb4'RETURN_FINANCIAL_RESOLUTION') and (`source_leg` = _utf8mb4'RETURN_DEBT_CANCEL') and (`entry_type` = _utf8mb4'RETURN_DEBT_CANCEL') and (`return_financial_resolution_id` is not null) and (`source_id` = `return_financial_resolution_id`) and (`signed_amount` < 0) and (`opening_receivable_id` is null) and (`receivable_adjustment_id` is null) and (`sale_settlement_snapshot_id` is null) and (`payment_receipt_id` is null) and (`settlement_correction_id` is null) and (`settlement_correction_effect_id` is null) and (`correction_effect_no` is null) and (`reversal_of_id` is null)))),
  CONSTRAINT `receivable_entries_values_check` CHECK (((`sequence` >= 1) and (`balance_before` >= 0) and (`balance_after` >= 0) and (`balance_after` = (`balance_before` + `signed_amount`)) and (((`entry_type` = _ascii'OPENING') and (`signed_amount` >= 0) and (`shift_id` is null) and (`business_period_id` is null)) or ((`entry_type` = _ascii'ADJUSTMENT') and (`signed_amount` <> 0) and (`shift_id` is not null) and (`business_period_id` is not null)) or ((`entry_type` = _ascii'SALE_CREDIT') and (`signed_amount` > 0) and (`shift_id` is not null) and (`business_period_id` is not null)) or ((`entry_type` = _ascii'DEBT_COLLECTION') and (`signed_amount` < 0) and (`shift_id` is not null) and (`business_period_id` is not null)) or ((`entry_type` = _ascii'CORRECTION') and (`signed_amount` <> 0) and (`shift_id` is not null) and (`business_period_id` is not null)) or ((`entry_type` = _ascii'RETURN_DEBT_CANCEL') and (`signed_amount` < 0) and (`shift_id` is not null) and (`business_period_id` is not null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receivable_entries`
--

LOCK TABLES `receivable_entries` WRITE;
/*!40000 ALTER TABLE `receivable_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `receivable_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `refund_obligations`
--

DROP TABLE IF EXISTS `refund_obligations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_obligations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'CORRECTION',
  `receipt_kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_refund_source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `approved_amount` decimal(20,0) NOT NULL,
  `paid_amount` decimal(20,0) NOT NULL DEFAULT '0',
  `remaining_amount` decimal(20,0) NOT NULL,
  `reserved_amount` decimal(20,0) NOT NULL DEFAULT '0',
  `version` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'APPROVED_PENDING_PAYOUT',
  `approved_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  `settlement_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `return_financial_resolution_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `robl_source_unique` (`source_type`,`source_id`),
  UNIQUE KEY `m10_u18` (`id`,`site_id`,`beneficiary_kind`,`beneficiary_key`),
  UNIQUE KEY `robl_refund_source_unique` (`correction_refund_source_id`),
  UNIQUE KEY `m10_u17` (`return_financial_resolution_id`),
  UNIQUE KEY `m10_u19` (`id`,`return_financial_resolution_id`,`sale_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`approved_amount`),
  KEY `robl_customer_fk` (`customer_id`),
  KEY `m10_i27` (`correction_refund_source_id`,`settlement_correction_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`approved_amount`),
  KEY `m10_i28` (`settlement_correction_id`,`site_id`,`receipt_kind`),
  KEY `m10_i29` (`settlement_correction_id`,`sale_id`,`site_id`),
  KEY `m10_i30` (`settlement_correction_id`,`site_id`,`approved_by`,`request_result_id`),
  KEY `m10_i31` (`return_financial_resolution_id`,`sale_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`approved_amount`),
  KEY `m10_i32` (`return_financial_resolution_id`,`site_id`,`approved_by`,`request_result_id`),
  CONSTRAINT `m10_fk27` FOREIGN KEY (`correction_refund_source_id`, `settlement_correction_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `approved_amount`) REFERENCES `correction_refund_sources` (`id`, `correction_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `amount`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk28` FOREIGN KEY (`settlement_correction_id`, `site_id`, `receipt_kind`) REFERENCES `settlement_corrections` (`id`, `site_id`, `receipt_kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk29` FOREIGN KEY (`settlement_correction_id`, `sale_id`, `site_id`) REFERENCES `settlement_corrections` (`id`, `sale_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk30` FOREIGN KEY (`settlement_correction_id`, `site_id`, `approved_by`, `request_result_id`) REFERENCES `settlement_corrections` (`id`, `site_id`, `approved_by`, `approve_request_result_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk31` FOREIGN KEY (`return_financial_resolution_id`, `sale_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `approved_amount`) REFERENCES `return_financial_resolutions` (`id`, `sale_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `refund_amount`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk32` FOREIGN KEY (`return_financial_resolution_id`, `site_id`, `approved_by`, `request_result_id`) REFERENCES `return_financial_resolutions` (`id`, `site_id`, `approved_by`, `approve_request_result_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `robl_customer_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `robl_values_check` CHECK (((`approved_amount` > 0) and (`paid_amount` >= 0) and (`remaining_amount` >= 0) and (`approved_amount` = (`paid_amount` + `remaining_amount`)) and (`reserved_amount` >= 0) and (`reserved_amount` <= `remaining_amount`) and (`version` >= 1) and (((`status` = _utf8mb4'APPROVED_PENDING_PAYOUT') and (`paid_amount` = 0) and (`remaining_amount` > 0)) or ((`status` = _utf8mb4'PARTIALLY_PAID') and (`paid_amount` > 0) and (`paid_amount` < `approved_amount`) and (`remaining_amount` > 0)) or ((`status` = _utf8mb4'SETTLED') and (`paid_amount` = `approved_amount`) and (`remaining_amount` = 0) and (`reserved_amount` = 0))) and (((`beneficiary_kind` = _utf8mb4'CUSTOMER') and (`customer_id` is not null) and (`beneficiary_key` = `customer_id`) and (`recipient_reference` is null)) or ((`beneficiary_kind` = _utf8mb4'REFERENCE') and (`customer_id` is null) and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`))) and (((`source_type` = _utf8mb4'CORRECTION') and (`settlement_correction_id` is not null) and (`settlement_correction_id` = `source_id`) and (`correction_refund_source_id` is not null) and (`return_financial_resolution_id` is null) and (`receipt_kind` is not null) and (((`receipt_kind` = _utf8mb4'CHECKOUT') and (`sale_id` is not null)) or ((`receipt_kind` = _utf8mb4'DEBT_COLLECTION') and (`sale_id` is null)))) or ((`source_type` = _utf8mb4'RETURN') and (`return_financial_resolution_id` is not null) and (`return_financial_resolution_id` = `source_id`) and (`sale_id` is not null) and (`settlement_correction_id` is null) and (`correction_refund_source_id` is null) and (`receipt_kind` is null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `refund_obligations`
--

LOCK TABLES `refund_obligations` WRITE;
/*!40000 ALTER TABLE `refund_obligations` DISABLE KEYS */;
/*!40000 ALTER TABLE `refund_obligations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `refund_payout_intents`
--

DROP TABLE IF EXISTS `refund_payout_intents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_payout_intents` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `obligation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cashier_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `finalized_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `finalize_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `payout_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_CONFIRMATION',
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `delivery_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `created_reserved_before` decimal(20,0) NOT NULL,
  `created_reserved_after` decimal(20,0) NOT NULL,
  `finalized_reserved_before` decimal(20,0) DEFAULT NULL,
  `finalized_reserved_after` decimal(20,0) DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_obligation_version_before` int unsigned NOT NULL,
  `created_obligation_version_after` int unsigned NOT NULL,
  `finalized_obligation_version_before` int unsigned DEFAULT NULL,
  `finalized_obligation_version_after` int unsigned DEFAULT NULL,
  `confirmed_not_delivered` tinyint(1) DEFAULT NULL,
  `finalization_reason` text,
  `finalized_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m10_u09` (`code`),
  UNIQUE KEY `m10_u11` (`create_request_result_id`),
  UNIQUE KEY `m10_u26` (`id`,`obligation_id`,`site_id`,`cash_session_id`,`shift_id`,`business_period_id`,`amount`,`beneficiary_kind`,`beneficiary_key`,`cashier_id`,`delivery_reference`),
  UNIQUE KEY `m10_u10` (`payout_id`),
  UNIQUE KEY `m10_u12` (`finalize_request_result_id`),
  KEY `m10_i14` (`obligation_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`),
  KEY `m10_i15` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `m10_i16` (`payout_id`,`id`,`obligation_id`,`site_id`,`cash_session_id`,`shift_id`,`business_period_id`,`amount`,`beneficiary_kind`,`beneficiary_key`,`cashier_id`,`delivery_reference`),
  KEY `m10_i17` (`cashier_id`),
  KEY `m10_i18` (`created_by`),
  KEY `m10_i19` (`create_request_result_id`),
  KEY `m10_i20` (`cancelled_by`),
  KEY `m10_i21` (`finalized_by`),
  KEY `m10_i22` (`finalize_request_result_id`),
  CONSTRAINT `m10_fk14` FOREIGN KEY (`obligation_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`) REFERENCES `refund_obligations` (`id`, `site_id`, `beneficiary_kind`, `beneficiary_key`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk15` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk16` FOREIGN KEY (`payout_id`, `id`, `obligation_id`, `site_id`, `cash_session_id`, `shift_id`, `business_period_id`, `amount`, `beneficiary_kind`, `beneficiary_key`, `cashier_id`, `delivery_reference`) REFERENCES `refund_payouts` (`id`, `payout_intent_id`, `obligation_id`, `site_id`, `cash_session_id`, `shift_id`, `business_period_id`, `intent_amount`, `beneficiary_kind`, `beneficiary_key`, `cashier_id`, `delivery_reference`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk17` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk18` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk19` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk20` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk21` FOREIGN KEY (`finalized_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk22` FOREIGN KEY (`finalize_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `rpi_phase_check` CHECK ((((`status` = _utf8mb4'PENDING_CONFIRMATION') and (`version` = 1) and (`finalized_by` is null) and (`finalize_request_result_id` is null) and (`finalized_at` is null) and (`finalized_obligation_version_before` is null) and (`finalized_obligation_version_after` is null) and (`finalized_reserved_before` is null) and (`finalized_reserved_after` is null) and (`payout_id` is null) and (`cancelled_by` is null) and (`confirmed_not_delivered` is null) and (`finalization_reason` is null)) or ((`status` in (_utf8mb4'POSTED',_utf8mb4'CANCELLED')) and (`version` = 2) and (`finalized_by` is not null) and (`finalize_request_result_id` is not null) and (`finalized_at` is not null) and (`finalized_obligation_version_before` is not null) and (`finalized_obligation_version_after` is not null) and (`finalized_reserved_before` is not null) and (`finalized_reserved_after` is not null) and (`finalized_obligation_version_before` >= 1) and (`finalized_obligation_version_before` < 4294967295) and (`finalized_obligation_version_after` = (`finalized_obligation_version_before` + 1)) and (`finalized_reserved_before` >= `amount`) and (`finalized_reserved_after` = (`finalized_reserved_before` - `amount`)) and (((`status` = _utf8mb4'POSTED') and (`payout_id` is not null) and (`finalized_by` = `cashier_id`) and (`cancelled_by` is null) and (`confirmed_not_delivered` is null) and (`finalization_reason` is null)) or ((`status` = _utf8mb4'CANCELLED') and (`payout_id` is null) and (`cancelled_by` is not null) and (`cancelled_by` = `finalized_by`) and (`confirmed_not_delivered` is not null) and (`confirmed_not_delivered` = 1) and (`finalization_reason` is not null) and (char_length(trim(`finalization_reason`)) > 0)))))),
  CONSTRAINT `rpi_values_check` CHECK (((char_length(trim(`code`)) > 0) and (char_length(trim(`delivery_reference`)) > 0) and (`amount` > 0) and (`created_by` = `cashier_id`) and (`created_obligation_version_before` >= 1) and (`created_obligation_version_before` < 4294967295) and (`created_obligation_version_after` = (`created_obligation_version_before` + 1)) and (`created_reserved_before` >= 0) and (`created_reserved_after` = (`created_reserved_before` + `amount`)) and (`beneficiary_kind` in (_ascii'CUSTOMER',_ascii'REFERENCE')) and (((`beneficiary_kind` = _ascii'CUSTOMER') and (`recipient_reference` is null)) or ((`beneficiary_kind` = _ascii'REFERENCE') and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `refund_payout_intents`
--

LOCK TABLES `refund_payout_intents` WRITE;
/*!40000 ALTER TABLE `refund_payout_intents` DISABLE KEYS */;
/*!40000 ALTER TABLE `refund_payout_intents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `refund_payouts`
--

DROP TABLE IF EXISTS `refund_payouts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_payouts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `obligation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payout_intent_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cashier_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `method` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_event_type` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `delivery_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `intent_amount` decimal(20,0) NOT NULL,
  `amount` decimal(20,0) NOT NULL,
  `cash_signed_amount` decimal(20,0) NOT NULL,
  `paid_before` decimal(20,0) NOT NULL,
  `paid_after` decimal(20,0) NOT NULL,
  `remaining_before` decimal(20,0) NOT NULL,
  `remaining_after` decimal(20,0) NOT NULL,
  `reserved_before` decimal(20,0) NOT NULL,
  `reserved_after` decimal(20,0) NOT NULL,
  `cash_balance_before` decimal(20,0) NOT NULL,
  `cash_balance_after` decimal(20,0) NOT NULL,
  `obligation_version_before` int unsigned NOT NULL,
  `obligation_version_after` int unsigned NOT NULL,
  `cash_version_before` int unsigned NOT NULL,
  `cash_version_after` int unsigned NOT NULL,
  `cash_sequence_before` bigint unsigned NOT NULL,
  `cash_sequence_after` bigint unsigned NOT NULL,
  `remainder_not_delivered` tinyint(1) NOT NULL,
  `remainder_reason` text,
  `paid_at` datetime(6) NOT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m10_u13` (`code`),
  UNIQUE KEY `m10_u14` (`payout_intent_id`),
  UNIQUE KEY `m10_u16` (`request_result_id`),
  UNIQUE KEY `m10_u25` (`id`,`payout_intent_id`,`obligation_id`,`site_id`,`cash_session_id`,`shift_id`,`business_period_id`,`intent_amount`,`beneficiary_kind`,`beneficiary_key`,`cashier_id`,`delivery_reference`),
  UNIQUE KEY `m10_u30` (`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`cash_signed_amount`,`cashier_id`),
  UNIQUE KEY `m10_u15` (`cash_event_id`),
  KEY `m10_i23` (`payout_intent_id`,`obligation_id`,`site_id`,`cash_session_id`,`shift_id`,`business_period_id`,`intent_amount`,`beneficiary_kind`,`beneficiary_key`,`cashier_id`,`delivery_reference`),
  KEY `m10_i24` (`cash_event_id`,`id`,`cash_session_id`,`site_id`,`shift_id`,`business_period_id`,`cash_signed_amount`,`cashier_id`,`cash_event_type`),
  KEY `m10_i25` (`cashier_id`),
  KEY `m10_i26` (`request_result_id`),
  CONSTRAINT `m10_fk23` FOREIGN KEY (`payout_intent_id`, `obligation_id`, `site_id`, `cash_session_id`, `shift_id`, `business_period_id`, `intent_amount`, `beneficiary_kind`, `beneficiary_key`, `cashier_id`, `delivery_reference`) REFERENCES `refund_payout_intents` (`id`, `obligation_id`, `site_id`, `cash_session_id`, `shift_id`, `business_period_id`, `amount`, `beneficiary_kind`, `beneficiary_key`, `cashier_id`, `delivery_reference`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk24` FOREIGN KEY (`cash_event_id`, `id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `cash_signed_amount`, `cashier_id`, `cash_event_type`) REFERENCES `cash_events` (`id`, `refund_payout_id`, `cash_session_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`, `event_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk25` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk26` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `rpay_phase_check` CHECK ((((`status` = _utf8mb4'POSTING') and (`cash_event_id` is null) and (`posted_at` is null)) or ((`status` = _utf8mb4'POSTED') and (`cash_event_id` is not null) and (`posted_at` is not null)))),
  CONSTRAINT `rpay_values_check` CHECK (((char_length(trim(`code`)) > 0) and (char_length(trim(`delivery_reference`)) > 0) and (`method` = _ascii'CASH') and (`cash_event_type` = _ascii'REFUND_PAYOUT') and (`amount` > 0) and (`amount` <= `intent_amount`) and (`cash_signed_amount` = -(`amount`)) and (`paid_before` >= 0) and (`paid_after` = (`paid_before` + `amount`)) and (`remaining_before` >= `amount`) and (`remaining_after` = (`remaining_before` - `amount`)) and (`reserved_before` >= `intent_amount`) and (`reserved_after` = (`reserved_before` - `intent_amount`)) and (`cash_balance_before` >= `amount`) and (`cash_balance_after` = (`cash_balance_before` - `amount`)) and (`obligation_version_before` >= 1) and (`obligation_version_before` < 4294967295) and (`obligation_version_after` = (`obligation_version_before` + 1)) and (`cash_version_before` >= 1) and (`cash_version_before` < 4294967295) and (`cash_version_after` = (`cash_version_before` + 1)) and (`cash_sequence_before` < 18446744073709551615) and (`cash_sequence_after` > `cash_sequence_before`) and ((`cash_sequence_after` - `cash_sequence_before`) = 1) and (((`amount` = `intent_amount`) and (`remainder_not_delivered` = 0) and (`remainder_reason` is null)) or ((`amount` < `intent_amount`) and (`remainder_not_delivered` = 1) and (`remainder_reason` is not null) and (char_length(trim(`remainder_reason`)) > 0))) and (`beneficiary_kind` in (_ascii'CUSTOMER',_ascii'REFERENCE')) and (((`beneficiary_kind` = _ascii'CUSTOMER') and (`recipient_reference` is null)) or ((`beneficiary_kind` = _ascii'REFERENCE') and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `refund_payouts`
--

LOCK TABLES `refund_payouts` WRITE;
/*!40000 ALTER TABLE `refund_payouts` DISABLE KEYS */;
/*!40000 ALTER TABLE `refund_payouts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_exports`
--

DROP TABLE IF EXISTS `report_exports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_exports` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'READY',
  `version` int unsigned NOT NULL DEFAULT '1',
  `costs_included` tinyint(1) NOT NULL,
  `scope_site_ids` json NOT NULL,
  `permission_requirements` json NOT NULL,
  `filters` json NOT NULL,
  `cost_versions` json NOT NULL,
  `source_manifest` json NOT NULL,
  `result_snapshot` json NOT NULL,
  `as_of` datetime(6) NOT NULL,
  `cost_as_of` datetime(6) NOT NULL,
  `data_as_of` datetime(6) NOT NULL,
  `disk` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `storage_path` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `filename` varchar(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `mime_type` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `size` bigint unsigned NOT NULL,
  `sha256` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `csv_content` longtext NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_exports_storage_path_unique` (`storage_path`),
  KEY `report_exports_site_id_foreign` (`site_id`),
  KEY `report_exports_created_by_created_at_id_index` (`created_by`,`created_at`,`id`),
  CONSTRAINT `report_exports_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `report_exports_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `report_exports_file_check` CHECK (((`disk` = _ascii'local') and (`mime_type` = _ascii'text/csv; charset=UTF-8') and (`storage_path` = concat(_ascii'reports/',`id`,_ascii'.csv')))),
  CONSTRAINT `report_exports_values_check` CHECK (((`kind` in (_utf8mb4'dashboard',_utf8mb4'sales',_utf8mb4'stock',_utf8mb4'costs',_utf8mb4'waste',_utf8mb4'transfers',_utf8mb4'pay_revenue',_utf8mb4'pay_collections',_utf8mb4'pay_receivables',_utf8mb4'pay_refunds',_utf8mb4'pay_cash',_utf8mb4'pay_handovers')) and (`status` = _utf8mb4'READY') and (`version` = 1) and (`size` > 0) and (`size` = length(`csv_content`)) and regexp_like(`sha256`,_utf8mb4'^[a-f0-9]{64}$') and (json_type(`scope_site_ids`) = _utf8mb4'ARRAY') and (json_length(`scope_site_ids`) > 0) and (json_type(`permission_requirements`) = _utf8mb4'ARRAY') and (json_type(`filters`) = _utf8mb4'OBJECT') and (json_type(`cost_versions`) = _utf8mb4'ARRAY') and (json_type(`source_manifest`) = _utf8mb4'OBJECT') and (json_type(`result_snapshot`) = _utf8mb4'OBJECT')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_exports`
--

LOCK TABLES `report_exports` WRITE;
/*!40000 ALTER TABLE `report_exports` DISABLE KEYS */;
/*!40000 ALTER TABLE `report_exports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `request_results`
--

DROP TABLE IF EXISTS `request_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `request_results` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `operation` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_key` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `result_reference` varchar(191) DEFAULT NULL,
  `result_payload` json DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_results_operation_key_unique` (`operation`,`request_key`),
  KEY `request_results_actor_user_id_created_at_index` (`actor_user_id`,`created_at`),
  KEY `request_results_site_id_foreign` (`site_id`),
  CONSTRAINT `request_results_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `request_results_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `request_results`
--

LOCK TABLES `request_results` WRITE;
/*!40000 ALTER TABLE `request_results` DISABLE KEYS */;
INSERT INTO `request_results` VALUES ('01a23579-c3f3-7231-b33e-bae9df292011','inventory.opening.save','demo-opening-save-D01','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','0ee883fd2b025af91707c0cdb5bbbd163f2d793e991666b4986c38ea9b7ab28f','01a23579-c3ff-75a1-9857-e4dac31a8ce5','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.212411','2026-12-02 06:38:22.195669','2026-12-02 06:38:22.212497'),('01a23579-c40f-75ca-82c0-0b48aa8bab14','inventory.opening.post','demo-opening-post-D01','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','8e5e8eed09715d14ea29463f44844021dc7e569ca3bce013e3c971d27624ab3c','01a23579-c3ff-75a1-9857-e4dac31a8ce5','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.253694Z\", \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\", \"stock_event_id\": \"01a23579-c429-77f7-8efb-347a41bf8a74\", \"business_period_id\": null}','2026-12-02 06:38:22.255480','2026-12-02 06:38:22.223393','2026-12-02 06:38:22.255546'),('01a23579-c433-788f-a9fd-c0441748a788','inventory.opening.save','demo-opening-save-D02','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','0850b0f03da23828bcaf93704e0881a2e07f3040f89e28a689088ea5b11838de','01a23579-c435-7f2f-be25-91d52ba7959a','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.264737','2026-12-02 06:38:22.259570','2026-12-02 06:38:22.264811'),('01a23579-c43a-7ba9-8dd2-df5e83d97e6f','inventory.opening.post','demo-opening-post-D02','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','e7b93b3dc36429105c3960301f1bbc536193e6cbdf65a37a48a42f12545ab99f','01a23579-c435-7f2f-be25-91d52ba7959a','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.286222Z\", \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\", \"stock_event_id\": \"01a23579-c44c-7083-9210-700e39463c47\", \"business_period_id\": null}','2026-12-02 06:38:22.288096','2026-12-02 06:38:22.266751','2026-12-02 06:38:22.288165'),('01a23579-c452-7c7a-bdc0-4808cf5f2d35','inventory.opening.save','demo-opening-save-D03','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','5a40b1d7f64a3114c5d2dd881600fe27d16007766877aa53eaee1cfe8e6ef059','01a23579-c455-72a7-bbba-b75e7aee259a','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.295599','2026-12-02 06:38:22.290806','2026-12-02 06:38:22.295666'),('01a23579-c459-7abc-8daa-4a7a5b501b9b','inventory.opening.post','demo-opening-post-D03','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','ccade024ffbe8e7a16d30490a30e586a146cd6468155f2944c460f11b62849ed','01a23579-c455-72a7-bbba-b75e7aee259a','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.312330Z\", \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\", \"stock_event_id\": \"01a23579-c467-74f5-a861-49d70eaf8b24\", \"business_period_id\": null}','2026-12-02 06:38:22.318678','2026-12-02 06:38:22.297693','2026-12-02 06:38:22.318757'),('01a23579-c472-7c7e-9d10-eec308e377d4','inventory.opening.save','demo-opening-save-D04','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2c1cf2fec827e473e635aad0da0189a86f96db3f5bf56c7feb4fe9baf9dcaa92','01a23579-c475-76c4-a936-c6b6ce39be77','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.327845','2026-12-02 06:38:22.322812','2026-12-02 06:38:22.327909'),('01a23579-c479-7acc-8f75-036a70f85baa','inventory.opening.post','demo-opening-post-D04','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','80aaf312180cb9ef91ac7428f87c8872f620cfa7879b152decc540cc273f719a','01a23579-c475-76c4-a936-c6b6ce39be77','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.342950Z\", \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\", \"stock_event_id\": \"01a23579-c485-7897-8896-9c9dbfc11e46\", \"business_period_id\": null}','2026-12-02 06:38:22.344637','2026-12-02 06:38:22.329698','2026-12-02 06:38:22.344703');
/*!40000 ALTER TABLE `request_results` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_financial_resolutions`
--

DROP TABLE IF EXISTS `return_financial_resolutions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_financial_resolutions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_return_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `sale_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `source_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_settlement_snapshot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `payment_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `opening_receivable_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approve_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `debt_entry_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `refund_obligation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_kind` varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_type` varchar(5) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `basis_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_REVIEW',
  `source_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `source_version` int unsigned NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `account_version_before` int unsigned DEFAULT NULL,
  `account_version_after` int unsigned DEFAULT NULL,
  `effective_source_version` int unsigned DEFAULT NULL,
  `account_sequence_before` bigint unsigned DEFAULT NULL,
  `account_sequence_after` bigint unsigned DEFAULT NULL,
  `return_value` decimal(20,0) NOT NULL,
  `confirmed_remaining_paid_amount` decimal(20,0) DEFAULT NULL,
  `confirmed_remaining_unpaid_amount` decimal(20,0) DEFAULT NULL,
  `confirmed_paid_amount` decimal(20,0) DEFAULT NULL,
  `confirmed_unpaid_amount` decimal(20,0) DEFAULT NULL,
  `refund_amount` decimal(20,0) DEFAULT NULL,
  `debt_cancel_amount` decimal(20,0) DEFAULT NULL,
  `debt_signed_amount` decimal(20,0) DEFAULT NULL,
  `effective_sale_total` decimal(20,0) DEFAULT NULL,
  `effective_paid_amount` decimal(20,0) DEFAULT NULL,
  `effective_credit_amount` decimal(20,0) DEFAULT NULL,
  `prior_refund_amount` decimal(20,0) DEFAULT NULL,
  `prior_debt_cancel_amount` decimal(20,0) DEFAULT NULL,
  `account_balance_before` decimal(20,0) DEFAULT NULL,
  `account_balance_after` decimal(20,0) DEFAULT NULL,
  `legacy_opening_amount` decimal(20,0) DEFAULT NULL,
  `legacy_sale_unpaid_cap` decimal(20,0) DEFAULT NULL,
  `legacy_prior_sale_debt_cancel` decimal(20,0) DEFAULT NULL,
  `legacy_prior_opening_debt_cancel` decimal(20,0) DEFAULT NULL,
  `source_manifest` json NOT NULL,
  `approval_manifest` json DEFAULT NULL,
  `normalized_approval` json DEFAULT NULL,
  `evidence_refs` json DEFAULT NULL,
  `reason` text NOT NULL,
  `evidence_note` text,
  `legacy_evidence_note` text,
  `approved_at` datetime(6) DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `m10_u01` (`code`),
  UNIQUE KEY `m10_u02` (`source_kind`,`source_id`),
  UNIQUE KEY `m10_u07` (`create_request_result_id`),
  UNIQUE KEY `m10_u03` (`sale_return_id`),
  UNIQUE KEY `m10_u04` (`sale_correction_id`),
  UNIQUE KEY `m10_u05` (`debt_entry_id`),
  UNIQUE KEY `m10_u06` (`refund_obligation_id`),
  UNIQUE KEY `m10_u08` (`approve_request_result_id`),
  UNIQUE KEY `m10_u27` (`id`,`sale_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`refund_amount`),
  UNIQUE KEY `m10_u28` (`id`,`site_id`,`approved_by`,`approve_request_result_id`),
  UNIQUE KEY `m10_u29` (`id`,`account_id`,`customer_id`,`site_id`,`posting_shift_id`,`posting_period_id`,`debt_signed_amount`,`approved_by`),
  KEY `m10_i01` (`sale_return_id`,`sale_id`,`site_id`,`source_shift_id`,`source_period_id`,`source_version`),
  KEY `m10_i02` (`sale_correction_id`,`sale_id`,`site_id`,`source_shift_id`,`source_period_id`,`source_version`,`correction_type`),
  KEY `m10_i03` (`account_id`,`customer_id`,`site_id`),
  KEY `m10_i04` (`opening_receivable_id`,`account_id`,`customer_id`,`site_id`),
  KEY `m10_i05` (`posting_cash_session_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  KEY `m10_i06` (`sale_settlement_snapshot_id`,`sale_id`,`site_id`),
  KEY `m10_i07` (`sale_id`,`payment_receipt_id`,`site_id`),
  KEY `m10_i08` (`debt_entry_id`,`id`,`account_id`,`customer_id`,`site_id`,`posting_shift_id`,`posting_period_id`,`debt_signed_amount`,`approved_by`),
  KEY `m10_i09` (`refund_obligation_id`,`id`,`sale_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`refund_amount`),
  KEY `m10_i10` (`created_by`),
  KEY `m10_i11` (`create_request_result_id`),
  KEY `m10_i12` (`approved_by`),
  KEY `m10_i13` (`approve_request_result_id`),
  CONSTRAINT `m10_fk01` FOREIGN KEY (`sale_return_id`, `sale_id`, `site_id`, `source_shift_id`, `source_period_id`, `source_version`) REFERENCES `sale_returns` (`id`, `sale_id`, `site_id`, `shift_id`, `business_period_id`, `version`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk02` FOREIGN KEY (`sale_correction_id`, `sale_id`, `site_id`, `source_shift_id`, `source_period_id`, `source_version`, `correction_type`) REFERENCES `sale_corrections` (`id`, `sale_id`, `site_id`, `shift_id`, `business_period_id`, `version`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk03` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk04` FOREIGN KEY (`opening_receivable_id`, `account_id`, `customer_id`, `site_id`) REFERENCES `opening_receivables` (`id`, `account_id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk05` FOREIGN KEY (`posting_cash_session_id`, `site_id`, `posting_shift_id`, `posting_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk06` FOREIGN KEY (`sale_settlement_snapshot_id`, `sale_id`, `site_id`) REFERENCES `sale_settlement_snapshots` (`id`, `sale_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk07` FOREIGN KEY (`sale_id`, `payment_receipt_id`, `site_id`) REFERENCES `payment_receipts` (`sale_id`, `id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk08` FOREIGN KEY (`debt_entry_id`, `id`, `account_id`, `customer_id`, `site_id`, `posting_shift_id`, `posting_period_id`, `debt_signed_amount`, `approved_by`) REFERENCES `receivable_entries` (`id`, `return_financial_resolution_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`, `signed_amount`, `actor_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk09` FOREIGN KEY (`refund_obligation_id`, `id`, `sale_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `refund_amount`) REFERENCES `refund_obligations` (`id`, `return_financial_resolution_id`, `sale_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `approved_amount`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk10` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk11` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk12` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `m10_fk13` FOREIGN KEY (`approve_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `rfr_account_check` CHECK (((`status` = _ascii'PENDING_REVIEW') or ((`debt_cancel_amount` = 0) and (`debt_entry_id` is null) and (`account_balance_before` is null) and (`account_balance_after` is null) and (`account_version_before` is null) and (`account_version_after` is null) and (`account_sequence_before` is null) and (`account_sequence_after` is null) and (`debt_signed_amount` is null)) or ((`debt_cancel_amount` > 0) and (`account_id` is not null) and (`customer_id` is not null) and (`account_balance_before` is not null) and (`account_balance_after` is not null) and (`account_version_before` is not null) and (`account_version_after` is not null) and (`account_sequence_before` is not null) and (`account_sequence_after` is not null) and (`debt_signed_amount` is not null) and (`debt_signed_amount` = -(`debt_cancel_amount`)) and (`account_balance_before` >= `debt_cancel_amount`) and (`account_balance_after` = (`account_balance_before` - `debt_cancel_amount`)) and (`account_balance_after` >= 0) and (`account_version_before` >= 1) and (`account_version_before` < 4294967295) and (`account_version_after` = (`account_version_before` + 1)) and (`account_sequence_before` < 18446744073709551615) and (`account_sequence_after` > `account_sequence_before`) and ((`account_sequence_after` - `account_sequence_before`) = 1)))),
  CONSTRAINT `rfr_beneficiary_check` CHECK (((`status` = _utf8mb4'PENDING_REVIEW') or ((`refund_amount` > 0) and (`beneficiary_kind` is not null) and (`beneficiary_key` is not null) and (((`beneficiary_kind` = _utf8mb4'CUSTOMER') and (`customer_id` is not null) and (`beneficiary_key` = `customer_id`) and (`recipient_reference` is null)) or ((`beneficiary_kind` = _utf8mb4'REFERENCE') and (`customer_id` is null) and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`)))) or ((`refund_amount` = 0) and (`beneficiary_kind` is null) and (`beneficiary_key` is null) and (`recipient_reference` is null) and (`refund_obligation_id` is null)))),
  CONSTRAINT `rfr_identity_check` CHECK (((char_length(trim(`code`)) > 0) and (char_length(trim(`reason`)) > 0) and (`source_version` >= 1) and regexp_like(`source_fingerprint`,_ascii'^[0-9a-f]{64}$') and (json_type(`source_manifest`) = _utf8mb4'OBJECT') and (`return_value` >= 0) and (((`source_kind` = _ascii'RETURN') and (`sale_return_id` is not null) and (`source_id` = `sale_return_id`) and (`sale_correction_id` is null) and (`correction_type` is null)) or ((`source_kind` = _ascii'VOID') and (`sale_correction_id` is not null) and (`source_id` = `sale_correction_id`) and (`sale_return_id` is null) and (`correction_type` is not null) and (`correction_type` = _ascii'VOID'))) and (((`basis_kind` = _ascii'CHECKOUT') and (`sale_settlement_snapshot_id` is not null)) or ((`basis_kind` = _ascii'LEGACY') and (`sale_settlement_snapshot_id` is null) and (`payment_receipt_id` is null))))),
  CONSTRAINT `rfr_legacy_check` CHECK (((`status` = _ascii'PENDING_REVIEW') or ((`basis_kind` = _ascii'LEGACY') and (`debt_cancel_amount` > 0) and (`opening_receivable_id` is not null) and (`legacy_opening_amount` is not null) and (`legacy_sale_unpaid_cap` is not null) and (`legacy_prior_sale_debt_cancel` is not null) and (`legacy_prior_opening_debt_cancel` is not null) and (`legacy_evidence_note` is not null) and (char_length(trim(`legacy_evidence_note`)) > 0) and (`legacy_opening_amount` >= 0) and (`legacy_sale_unpaid_cap` >= 0) and (`legacy_prior_sale_debt_cancel` >= 0) and (`legacy_prior_opening_debt_cancel` >= 0) and ((`legacy_prior_sale_debt_cancel` + `debt_cancel_amount`) <= `legacy_sale_unpaid_cap`) and ((`legacy_prior_opening_debt_cancel` + `debt_cancel_amount`) <= `legacy_opening_amount`)) or (((`basis_kind` <> _ascii'LEGACY') or (`debt_cancel_amount` = 0)) and (`opening_receivable_id` is null) and (`legacy_opening_amount` is null) and (`legacy_sale_unpaid_cap` is null) and (`legacy_prior_sale_debt_cancel` is null) and (`legacy_prior_opening_debt_cancel` is null) and (`legacy_evidence_note` is null)))),
  CONSTRAINT `rfr_money_check` CHECK (((`status` = _ascii'PENDING_REVIEW') or ((`confirmed_remaining_paid_amount` >= 0) and (`confirmed_remaining_unpaid_amount` >= 0) and (`confirmed_paid_amount` >= 0) and (`confirmed_unpaid_amount` >= 0) and (`refund_amount` = `confirmed_paid_amount`) and (`debt_cancel_amount` = `confirmed_unpaid_amount`) and ((`refund_amount` + `debt_cancel_amount`) = `return_value`) and (`effective_sale_total` >= 0) and (`prior_refund_amount` >= 0) and (`prior_debt_cancel_amount` >= 0) and ((`confirmed_remaining_paid_amount` + `confirmed_remaining_unpaid_amount`) = ((`effective_sale_total` - `prior_refund_amount`) - `prior_debt_cancel_amount`)) and (`refund_amount` <= `confirmed_remaining_paid_amount`) and (`debt_cancel_amount` <= `confirmed_remaining_unpaid_amount`) and (((`basis_kind` = _ascii'CHECKOUT') and (`effective_paid_amount` is not null) and (`effective_credit_amount` is not null) and (`effective_paid_amount` >= 0) and (`effective_credit_amount` >= 0) and ((`effective_paid_amount` + `effective_credit_amount`) = `effective_sale_total`) and ((`prior_debt_cancel_amount` + `debt_cancel_amount`) <= `effective_credit_amount`) and (`confirmed_remaining_unpaid_amount` <= (`effective_credit_amount` - `prior_debt_cancel_amount`)) and (`confirmed_remaining_paid_amount` >= greatest(0,(`effective_paid_amount` - `prior_refund_amount`)))) or ((`basis_kind` = _ascii'LEGACY') and (`effective_paid_amount` is null) and (`effective_credit_amount` is null)))))),
  CONSTRAINT `rfr_phase_check` CHECK ((((`status` = _ascii'PENDING_REVIEW') and (`version` = 1) and (`posting_shift_id` is null) and (`posting_period_id` is null) and (`posting_cash_session_id` is null) and (`approved_by` is null) and (`approve_request_result_id` is null) and (`approved_at` is null) and (`approval_manifest` is null) and (`normalized_approval` is null) and (`evidence_refs` is null) and (`evidence_note` is null) and (`confirmed_remaining_paid_amount` is null) and (`confirmed_remaining_unpaid_amount` is null) and (`confirmed_paid_amount` is null) and (`confirmed_unpaid_amount` is null) and (`refund_amount` is null) and (`debt_cancel_amount` is null) and (`effective_sale_total` is null) and (`prior_refund_amount` is null) and (`prior_debt_cancel_amount` is null) and (`posted_at` is null) and (`debt_entry_id` is null) and (`refund_obligation_id` is null) and (`debt_signed_amount` is null) and (`effective_paid_amount` is null) and (`effective_credit_amount` is null) and (`account_balance_before` is null) and (`account_balance_after` is null) and (`account_version_before` is null) and (`account_version_after` is null) and (`account_sequence_before` is null) and (`account_sequence_after` is null) and (`effective_source_version` is null) and (`legacy_opening_amount` is null) and (`legacy_sale_unpaid_cap` is null) and (`legacy_prior_sale_debt_cancel` is null) and (`legacy_prior_opening_debt_cancel` is null) and (`opening_receivable_id` is null) and (`legacy_evidence_note` is null) and (`beneficiary_kind` is null) and (`beneficiary_key` is null) and (`recipient_reference` is null)) or ((`status` in (_ascii'POSTING',_ascii'APPROVED_PENDING_PAYOUT',_ascii'SETTLED')) and (`posting_shift_id` is not null) and (`posting_period_id` is not null) and (`posting_cash_session_id` is not null) and (`approved_by` is not null) and (`approve_request_result_id` is not null) and (`approved_at` is not null) and (`approval_manifest` is not null) and (`normalized_approval` is not null) and (`evidence_refs` is not null) and (`evidence_note` is not null) and (`confirmed_remaining_paid_amount` is not null) and (`confirmed_remaining_unpaid_amount` is not null) and (`confirmed_paid_amount` is not null) and (`confirmed_unpaid_amount` is not null) and (`refund_amount` is not null) and (`debt_cancel_amount` is not null) and (`effective_sale_total` is not null) and (`prior_refund_amount` is not null) and (`prior_debt_cancel_amount` is not null) and (json_type(`approval_manifest`) = _utf8mb4'OBJECT') and (json_type(`normalized_approval`) = _utf8mb4'OBJECT') and (json_type(`evidence_refs`) = _utf8mb4'ARRAY') and (char_length(trim(`evidence_note`)) > 0) and (((`status` = _ascii'POSTING') and (`version` = 1) and (`posted_at` is null)) or ((`version` = 2) and (`posted_at` is not null) and (((`refund_amount` > 0) and (`status` = _ascii'APPROVED_PENDING_PAYOUT') and (`refund_obligation_id` is not null)) or ((`refund_amount` = 0) and (`status` = _ascii'SETTLED') and (`refund_obligation_id` is null))) and (((`debt_cancel_amount` > 0) and (`debt_entry_id` is not null)) or ((`debt_cancel_amount` = 0) and (`debt_entry_id` is null))))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_financial_resolutions`
--

LOCK TABLES `return_financial_resolutions` WRITE;
/*!40000 ALTER TABLE `return_financial_resolutions` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_financial_resolutions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permission`
--

DROP TABLE IF EXISTS `role_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permission` (
  `role_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `permission_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `role_permission_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_permission_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `role_permission_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permission`
--

LOCK TABLES `role_permission` WRITE;
/*!40000 ALTER TABLE `role_permission` DISABLE KEYS */;
INSERT INTO `role_permission` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d55f-7ed0-8d62-1f21d879bfb5'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d564-731e-8e85-ded7f5a2d819'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d565-70f1-b5c4-d10216c09f0b'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d567-7497-95c3-bd52015b6f58'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d568-7e3d-8b0a-635a7dd1c540'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56a-71c2-846b-99333b1b5ef4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56a-71c2-846b-99333b1b5ef4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56b-7f4f-97d9-f3661f0c740d'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56c-78a7-b308-a1ef6322dd8c'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56f-77ef-b4ea-14ee68318cca'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56f-77ef-b4ea-14ee68318cca'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d570-7164-bfda-f53e2dd74105'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d570-7164-bfda-f53e2dd74105'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d572-7a87-9c69-26b05546b06a'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d574-7e10-95c0-e470cf30a0a8'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57b-7608-b55e-dafdc247d5b4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57b-7608-b55e-dafdc247d5b4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57c-76a3-828d-cb046da3902e'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57d-7be7-b723-de47a2c0e3ab'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57f-7f4f-9573-cb06b24b4421'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d580-7b3f-b3c6-fa711be08d6b'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d580-7b3f-b3c6-fa711be08d6b'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d580-7b3f-b3c6-fa711be08d6b'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d581-7439-96b5-466055730a00'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d581-7d3b-96b5-46605661e4e0'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d582-759d-a5a3-eaa93e11e2cb'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d582-759d-a5a3-eaa93e11e2cb'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d582-7f2f-a5a3-eaa93e2ef121'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d583-7916-9282-88bcb0394f37'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d584-7312-83e2-5324a932d571'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d584-7c41-83e2-5324a94bb2e2'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d585-74ed-92ee-3fa11c7bade6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d585-7d58-92ee-3fa11d3c6f1a'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a890-78f1-822f-8a113619365c'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a897-746a-a509-b5a309a4e6c9'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a898-7bbe-b755-ba817a3eb90b'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89a-708f-b0af-648352a19b70'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89b-7400-9189-0731a0a23d06'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89c-7506-96a3-5d7f2120f9d6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89d-74ac-af8e-880325209cf4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89e-74d9-b06c-6464327db928'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a89f-73b2-88c5-9b1f237c533e'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a8a0-73db-a753-1dd64deba0b6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a23cd7-a8a1-76f5-b73b-1f0138c8da76');
/*!40000 ALTER TABLE `role_permission` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_user`
--

DROP TABLE IF EXISTS `role_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_user` (
  `role_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`role_id`,`user_id`),
  KEY `role_user_user_id_foreign` (`user_id`),
  CONSTRAINT `role_user_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `role_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_user`
--

LOCK TABLES `role_user` WRITE;
/*!40000 ALTER TABLE `role_user` DISABLE KEYS */;
INSERT INTO `role_user` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d6f2-70f5-9edc-56764ee6c3e9'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d833-7347-addb-f659d5dc7e36'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d969-7445-b18e-1133141145f8'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-da9b-7122-9ffb-79d04129501a'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-dbe3-7d70-98cf-589f4127bbdb'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-de57-7b0a-92f0-5585fdf0645c'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-dfb5-7804-90bb-edb24079176f'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-e0f7-7cc8-b09a-010c92d41a84');
/*!40000 ALTER TABLE `role_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(160) NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','manager','Quản lý',1,'2026-12-02 05:49:17.577771','2026-12-02 05:49:17.577771'),('01a2354c-d58a-7b60-83f2-33062343b25a','leader','Trưởng điểm',1,'2026-12-02 05:49:17.578732','2026-12-02 05:49:17.578732'),('01a2354c-d58b-7439-9133-58fababf23a3','staff','Nhân viên',1,'2026-12-02 05:49:17.579279','2026-12-02 05:49:17.579279');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_correction_lines`
--

DROP TABLE IF EXISTS `sale_correction_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_correction_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_group_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_item_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_type` varchar(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `basis_version` int unsigned DEFAULT NULL,
  `previous_basis_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `returned_qty_at_basis` decimal(18,3) DEFAULT NULL,
  `eligible_qty` decimal(18,3) DEFAULT NULL,
  `qty` decimal(18,3) DEFAULT NULL,
  `original_returned_amount_at_basis` decimal(20,0) DEFAULT NULL,
  `effective_remaining_before` decimal(20,0) DEFAULT NULL,
  `target_remaining_amount` decimal(20,0) DEFAULT NULL,
  `amount_delta` decimal(20,0) DEFAULT NULL,
  `rounding_allocation` decimal(20,0) DEFAULT NULL,
  `allocated_original_amount` decimal(20,0) DEFAULT NULL,
  `effective_void_amount` decimal(20,0) DEFAULT NULL,
  `linked_void_delta` decimal(20,0) DEFAULT NULL,
  `new_unit_price` decimal(18,4) DEFAULT NULL,
  `exact_amount` decimal(38,7) DEFAULT NULL,
  `price_basis_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `price_basis_type` varchar(5) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`price_basis_id` is not null) then _utf8mb4'PRICE' else NULL end)) STORED,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `correction_lines_number_unique` (`sale_correction_id`,`line_no`),
  UNIQUE KEY `correction_lines_item_unique` (`sale_correction_id`,`sale_item_id`),
  UNIQUE KEY `correction_lines_basis_identity_unique` (`id`,`sale_item_id`,`correction_type`),
  UNIQUE KEY `correction_lines_basis_version_unique` (`sale_item_id`,`basis_version`),
  KEY `correction_lines_parent_type_foreign` (`sale_correction_id`,`sale_id`,`correction_type`),
  KEY `correction_lines_item_identity_foreign` (`sale_item_id`,`sale_id`,`sale_group_id`,`lot_id`,`product_id`),
  KEY `correction_lines_previous_basis_foreign` (`previous_basis_id`,`sale_item_id`,`correction_type`),
  KEY `correction_lines_void_basis_foreign` (`price_basis_id`,`sale_item_id`,`price_basis_type`),
  CONSTRAINT `correction_lines_item_identity_foreign` FOREIGN KEY (`sale_item_id`, `sale_id`, `sale_group_id`, `lot_id`, `product_id`) REFERENCES `sale_items` (`id`, `sale_id`, `sale_group_id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `correction_lines_parent_type_foreign` FOREIGN KEY (`sale_correction_id`, `sale_id`, `correction_type`) REFERENCES `sale_corrections` (`id`, `sale_id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `correction_lines_previous_basis_foreign` FOREIGN KEY (`previous_basis_id`, `sale_item_id`, `correction_type`) REFERENCES `sale_correction_lines` (`id`, `sale_item_id`, `correction_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `correction_lines_void_basis_foreign` FOREIGN KEY (`price_basis_id`, `sale_item_id`, `price_basis_type`) REFERENCES `sale_correction_lines` (`id`, `sale_item_id`, `correction_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `correction_lines_values_check` CHECK (((`line_no` >= 1) and (((`correction_type` = _utf8mb4'PRICE') and (`basis_version` is not null) and (`basis_version` >= 1) and (`returned_qty_at_basis` is not null) and (`returned_qty_at_basis` >= 0) and (`eligible_qty` is not null) and (`eligible_qty` > 0) and (`original_returned_amount_at_basis` is not null) and (`original_returned_amount_at_basis` >= 0) and (`effective_remaining_before` is not null) and (`effective_remaining_before` >= 0) and (`target_remaining_amount` is not null) and (`target_remaining_amount` >= 0) and (`amount_delta` is not null) and (`amount_delta` = (`target_remaining_amount` - `effective_remaining_before`)) and (`new_unit_price` is not null) and (`new_unit_price` >= 0) and (`exact_amount` is not null) and (`exact_amount` = (`eligible_qty` * `new_unit_price`)) and (`rounding_allocation` is not null) and (`rounding_allocation` in (0,1)) and (`target_remaining_amount` = (floor(`exact_amount`) + `rounding_allocation`)) and (`qty` is null) and (`allocated_original_amount` is null) and (`effective_void_amount` is null) and (`linked_void_delta` is null) and (`price_basis_id` is null)) or ((`correction_type` = _utf8mb4'VOID') and (`basis_version` is null) and (`previous_basis_id` is null) and (`returned_qty_at_basis` is null) and (`eligible_qty` is null) and (`original_returned_amount_at_basis` is null) and (`effective_remaining_before` is null) and (`target_remaining_amount` is null) and (`amount_delta` is null) and (`new_unit_price` is null) and (`exact_amount` is null) and (`rounding_allocation` is null) and (`qty` is not null) and (`qty` > 0) and (`allocated_original_amount` is not null) and (`allocated_original_amount` >= 0) and (`effective_void_amount` is not null) and (`effective_void_amount` >= 0) and (`linked_void_delta` is not null) and (`linked_void_delta` = (`allocated_original_amount` - `effective_void_amount`))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_correction_lines`
--

LOCK TABLES `sale_correction_lines` WRITE;
/*!40000 ALTER TABLE `sale_correction_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_correction_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_corrections`
--

DROP TABLE IF EXISTS `sale_corrections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_corrections` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `posted_at` datetime(6) NOT NULL,
  `reason` varchar(2000) NOT NULL,
  `notes` text,
  `source_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `type` varchar(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `groups_snapshot` json NOT NULL,
  `confirmed_not_delivered` tinyint(1) DEFAULT NULL,
  `affected_qty` decimal(18,3) NOT NULL,
  `total_revenue_delta` decimal(20,0) NOT NULL,
  `base_void_amount` decimal(20,0) DEFAULT NULL,
  `effective_void_amount` decimal(20,0) DEFAULT NULL,
  `linked_void_delta` decimal(20,0) DEFAULT NULL,
  `void_sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`type` = _ascii'VOID') then `sale_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `corrections_sale_type_unique` (`id`,`sale_id`,`type`),
  UNIQUE KEY `sale_corrections_code_unique` (`code`),
  UNIQUE KEY `m10_u23` (`id`,`sale_id`,`site_id`,`shift_id`,`business_period_id`,`version`,`type`),
  UNIQUE KEY `corrections_one_void_per_sale_unique` (`void_sale_id`),
  KEY `corrections_sale_site_foreign` (`sale_id`,`site_id`),
  KEY `corrections_shift_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `sale_corrections_created_by_foreign` (`created_by`),
  KEY `sale_corrections_posted_by_foreign` (`posted_by`),
  KEY `corrections_site_posted_index` (`site_id`,`posted_at`,`id`),
  KEY `corrections_sale_posted_index` (`sale_id`,`posted_at`,`id`),
  KEY `sale_corrections_approved_by_foreign` (`approved_by`),
  CONSTRAINT `corrections_sale_site_foreign` FOREIGN KEY (`sale_id`, `site_id`) REFERENCES `sales` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `corrections_shift_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_corrections_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_corrections_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_corrections_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `corrections_status_check` CHECK (((`status` = _ascii'POSTED') and (`version` = 1))),
  CONSTRAINT `corrections_values_check` CHECK (((`affected_qty` > 0) and (((`type` = _ascii'PRICE') and (`approved_by` is not null) and (`approved_at` is not null) and (`confirmed_not_delivered` is null) and (`base_void_amount` is null) and (`effective_void_amount` is null) and (`linked_void_delta` is null)) or ((`type` = _ascii'VOID') and (`approved_by` is null) and (`approved_at` is null) and (`confirmed_not_delivered` = 1) and (`confirmed_not_delivered` is not null) and (`base_void_amount` is not null) and (`effective_void_amount` is not null) and (`linked_void_delta` is not null) and (`base_void_amount` >= 0) and (`effective_void_amount` >= 0) and (`linked_void_delta` = (`base_void_amount` - `effective_void_amount`)) and (`total_revenue_delta` = -(`effective_void_amount`)))))),
  CONSTRAINT `sale_corrections_source_check` CHECK (((char_length(trim(`reason`)) > 0) and regexp_like(`source_fingerprint`,_ascii'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_corrections`
--

LOCK TABLES `sale_corrections` WRITE;
/*!40000 ALTER TABLE `sale_corrections` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_corrections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_groups`
--

DROP TABLE IF EXISTS `sale_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_groups` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `group_no` int unsigned NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `total_qty` decimal(18,3) NOT NULL,
  `unit_price` decimal(18,4) NOT NULL,
  `confirmed_amount` decimal(20,0) NOT NULL,
  `rounding_rule` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'LARGEST_REMAINDER_FIFO',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sale_groups_number_unique` (`sale_id`,`group_no`),
  UNIQUE KEY `sale_groups_sale_product_unique` (`sale_id`,`id`,`product_id`),
  KEY `sale_groups_product_id_foreign` (`product_id`),
  CONSTRAINT `sale_groups_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_groups_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_groups_rounding_check` CHECK ((`rounding_rule` = _utf8mb4'LARGEST_REMAINDER_FIFO')),
  CONSTRAINT `sale_groups_values_check` CHECK (((`group_no` >= 1) and (`total_qty` > 0) and (`unit_price` >= 0) and (`confirmed_amount` >= 0) and (`confirmed_amount` = round((`total_qty` * `unit_price`),0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_groups`
--

LOCK TABLES `sale_groups` WRITE;
/*!40000 ALTER TABLE `sale_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_groups` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_items`
--

DROP TABLE IF EXISTS `sale_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_items` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_group_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `unit_price` decimal(18,4) NOT NULL,
  `exact_amount` decimal(38,7) NOT NULL,
  `line_amount` decimal(20,0) NOT NULL,
  `rounding_allocation` decimal(20,0) NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sale_items_number_unique` (`sale_id`,`line_no`),
  UNIQUE KEY `sale_items_group_lot_unique` (`sale_group_id`,`lot_id`),
  UNIQUE KEY `sale_items_return_identity_unique` (`id`,`sale_id`,`lot_id`,`product_id`),
  UNIQUE KEY `sale_items_correction_identity_unique` (`id`,`sale_id`,`sale_group_id`,`lot_id`,`product_id`),
  KEY `sale_items_group_product_foreign` (`sale_id`,`sale_group_id`,`product_id`),
  KEY `sale_items_lot_product_foreign` (`lot_id`,`product_id`),
  KEY `sale_items_lot_sale_index` (`lot_id`,`sale_id`),
  CONSTRAINT `sale_items_group_product_foreign` FOREIGN KEY (`sale_id`, `sale_group_id`, `product_id`) REFERENCES `sale_groups` (`sale_id`, `id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_items_lot_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_items_rounding_check` CHECK (((`rounding_allocation` in (0,1)) and (`line_amount` = (floor(`exact_amount`) + `rounding_allocation`)))),
  CONSTRAINT `sale_items_values_check` CHECK (((`line_no` >= 1) and (`qty` > 0) and (`unit_price` >= 0) and (`exact_amount` >= 0) and (`exact_amount` = (`qty` * `unit_price`)) and (`line_amount` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_items`
--

LOCK TABLES `sale_items` WRITE;
/*!40000 ALTER TABLE `sale_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_return_lines`
--

DROP TABLE IF EXISTS `sale_return_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_return_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_return_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_item_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `disposition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `original_returned_qty_before` decimal(18,3) NOT NULL,
  `original_returned_qty_after` decimal(18,3) NOT NULL,
  `basis_consumed_before` decimal(18,3) NOT NULL,
  `basis_consumed_after` decimal(18,3) NOT NULL,
  `price_basis_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `price_basis_type` varchar(5) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`price_basis_id` is not null) then _utf8mb4'PRICE' else NULL end)) STORED,
  `allocated_return_amount` decimal(20,0) NOT NULL,
  `effective_return_amount` decimal(20,0) NOT NULL,
  `linked_revenue_delta` decimal(20,0) NOT NULL,
  `waste_reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `return_lines_number_unique` (`sale_return_id`,`line_no`),
  UNIQUE KEY `return_lines_item_disposition_unique` (`sale_return_id`,`sale_item_id`,`disposition`),
  UNIQUE KEY `return_lines_waste_identity_unique` (`id`,`lot_id`,`product_id`),
  KEY `sale_return_lines_waste_reason_id_foreign` (`waste_reason_id`),
  KEY `return_lines_parent_scope_foreign` (`sale_return_id`,`sale_id`,`site_id`),
  KEY `return_lines_location_foreign` (`site_id`,`location_id`),
  KEY `return_lines_item_identity_foreign` (`sale_item_id`,`sale_id`,`lot_id`,`product_id`),
  KEY `return_lines_price_basis_foreign` (`price_basis_id`,`sale_item_id`,`price_basis_type`),
  CONSTRAINT `return_lines_item_identity_foreign` FOREIGN KEY (`sale_item_id`, `sale_id`, `lot_id`, `product_id`) REFERENCES `sale_items` (`id`, `sale_id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `return_lines_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `return_lines_parent_scope_foreign` FOREIGN KEY (`sale_return_id`, `sale_id`, `site_id`) REFERENCES `sale_returns` (`id`, `sale_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `return_lines_price_basis_foreign` FOREIGN KEY (`price_basis_id`, `sale_item_id`, `price_basis_type`) REFERENCES `sale_correction_lines` (`id`, `sale_item_id`, `correction_type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_return_lines_waste_reason_id_foreign` FOREIGN KEY (`waste_reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `return_lines_disposition_check` CHECK ((((`disposition` = _utf8mb4'SELLABLE') and (`condition` = _utf8mb4'SELLABLE') and (`waste_reason_id` is null)) or ((`disposition` = _utf8mb4'HOLD') and (`condition` = _utf8mb4'HOLD') and (`waste_reason_id` is null)) or ((`disposition` = _utf8mb4'DESTROY') and (`condition` = _utf8mb4'HOLD') and (`waste_reason_id` is not null)))),
  CONSTRAINT `return_lines_values_check` CHECK (((`line_no` >= 1) and (`qty` > 0) and (`original_returned_qty_before` >= 0) and (`original_returned_qty_after` = (`original_returned_qty_before` + `qty`)) and (`basis_consumed_before` >= 0) and (`basis_consumed_after` = (`basis_consumed_before` + `qty`)) and (`allocated_return_amount` >= 0) and (`effective_return_amount` >= 0) and (`linked_revenue_delta` = (`allocated_return_amount` - `effective_return_amount`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_return_lines`
--

LOCK TABLES `sale_return_lines` WRITE;
/*!40000 ALTER TABLE `sale_return_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_return_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_returns`
--

DROP TABLE IF EXISTS `sale_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_returns` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `posted_at` datetime(6) NOT NULL,
  `reason` varchar(2000) NOT NULL,
  `notes` text,
  `source_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `attachment_ids` json NOT NULL,
  `total_qty` decimal(18,3) NOT NULL,
  `total_original_amount` decimal(20,0) NOT NULL,
  `total_effective_amount` decimal(20,0) NOT NULL,
  `price_reversal_delta` decimal(20,0) NOT NULL,
  `financial_status` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_REVIEW',
  PRIMARY KEY (`id`),
  UNIQUE KEY `returns_parent_scope_unique` (`id`,`sale_id`,`site_id`),
  UNIQUE KEY `returns_waste_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`,`version`),
  UNIQUE KEY `sale_returns_code_unique` (`code`),
  UNIQUE KEY `m10_u22` (`id`,`sale_id`,`site_id`,`shift_id`,`business_period_id`,`version`),
  KEY `returns_sale_site_foreign` (`sale_id`,`site_id`),
  KEY `returns_shift_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `sale_returns_created_by_foreign` (`created_by`),
  KEY `sale_returns_posted_by_foreign` (`posted_by`),
  KEY `returns_site_posted_index` (`site_id`,`posted_at`,`id`),
  KEY `returns_sale_posted_index` (`sale_id`,`posted_at`,`id`),
  CONSTRAINT `returns_sale_site_foreign` FOREIGN KEY (`sale_id`, `site_id`) REFERENCES `sales` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `returns_shift_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_returns_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_returns_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `returns_values_check` CHECK (((`status` in (_ascii'POSTING',_ascii'POSTED')) and (`version` = 1) and (`total_qty` > 0) and (`total_original_amount` >= 0) and (`total_effective_amount` >= 0) and (`price_reversal_delta` = (`total_original_amount` - `total_effective_amount`)) and (`financial_status` = _ascii'PENDING_REVIEW'))),
  CONSTRAINT `sale_returns_source_check` CHECK (((char_length(trim(`reason`)) > 0) and regexp_like(`source_fingerprint`,_ascii'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_returns`
--

LOCK TABLES `sale_returns` WRITE;
/*!40000 ALTER TABLE `sale_returns` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_returns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_settlement_snapshots`
--

DROP TABLE IF EXISTS `sale_settlement_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sale_settlement_snapshots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_kind` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `credit_entry_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receipt_kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'CHECKOUT',
  `total_at_checkout` decimal(20,0) NOT NULL,
  `amount_tendered` decimal(20,0) NOT NULL,
  `change_amount` decimal(20,0) NOT NULL,
  `retained_amount` decimal(20,0) NOT NULL,
  `paid_at_checkout` decimal(20,0) NOT NULL,
  `debt_added_at_checkout` decimal(20,0) NOT NULL,
  `debt_collection_amount` decimal(20,0) NOT NULL,
  `debt_before` decimal(20,0) NOT NULL,
  `debt_after` decimal(20,0) NOT NULL,
  `account_version_before` int unsigned DEFAULT NULL,
  `account_version_after` int unsigned DEFAULT NULL,
  `cash_session_version_before` int unsigned NOT NULL,
  `cash_session_version_after` int unsigned NOT NULL,
  `preview_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `settlements_original_sale_unique` (`sale_id`),
  UNIQUE KEY `settlements_request_unique` (`request_result_id`),
  UNIQUE KEY `m10_u24` (`id`,`sale_id`,`site_id`),
  UNIQUE KEY `settlements_receipt_unique` (`receipt_id`),
  UNIQUE KEY `settlements_credit_entry_unique` (`credit_entry_id`),
  UNIQUE KEY `settlements_account_unique` (`id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `settlements_session_fk` (`cash_session_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `actor_id_sale_settlement_snap_fk` (`actor_id`),
  KEY `settlements_sale_scope_fk` (`sale_id`,`site_id`,`shift_id`,`business_period_id`,`sale_kind`),
  KEY `settlements_sale_customer_fk` (`sale_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `settlements_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `settlements_customer_fk` (`customer_id`),
  KEY `settlements_receipt_scope_fk` (`receipt_id`,`sale_id`,`site_id`,`shift_id`,`business_period_id`,`cash_session_id`,`receipt_kind`,`sale_kind`),
  KEY `settlements_receipt_customer_fk` (`receipt_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `settlements_credit_entry_backref_fk` (`credit_entry_id`,`id`,`account_id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `actor_id_sale_settlement_snap_fk` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sale_settlement_snapshot_request_fk` FOREIGN KEY (`request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_credit_entry_backref_fk` FOREIGN KEY (`credit_entry_id`, `id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `receivable_entries` (`id`, `sale_settlement_snapshot_id`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_customer_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_receipt_customer_fk` FOREIGN KEY (`receipt_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `payment_receipts` (`id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_receipt_scope_fk` FOREIGN KEY (`receipt_id`, `sale_id`, `site_id`, `shift_id`, `business_period_id`, `cash_session_id`, `receipt_kind`, `sale_kind`) REFERENCES `payment_receipts` (`id`, `sale_id`, `site_id`, `shift_id`, `business_period_id`, `cash_session_id`, `kind`, `sale_kind_context`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_sale_customer_fk` FOREIGN KEY (`sale_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `sales` (`id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_sale_scope_fk` FOREIGN KEY (`sale_id`, `site_id`, `shift_id`, `business_period_id`, `sale_kind`) REFERENCES `sales` (`id`, `site_id`, `shift_id`, `business_period_id`, `sale_kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_session_fk` FOREIGN KEY (`cash_session_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `settlements_amount_check` CHECK (((`total_at_checkout` >= 0) and (`amount_tendered` >= 0) and (`change_amount` >= 0) and (`retained_amount` >= 0) and (`paid_at_checkout` >= 0) and (`debt_added_at_checkout` >= 0) and (`debt_collection_amount` >= 0) and (`debt_before` >= 0) and (`debt_after` >= 0) and (`total_at_checkout` = (`paid_at_checkout` + `debt_added_at_checkout`)) and (`retained_amount` = (`paid_at_checkout` + `debt_collection_amount`)) and (`amount_tendered` = (`change_amount` + `retained_amount`)) and (`debt_after` = ((`debt_before` + `debt_added_at_checkout`) - `debt_collection_amount`)) and ((`debt_added_at_checkout` = 0) or (`debt_collection_amount` = 0)))),
  CONSTRAINT `settlements_posting_check` CHECK (((`cash_session_version_before` >= 1) and (`cash_session_version_after` = (`cash_session_version_before` + (`retained_amount` > 0))) and (char_length(`preview_fingerprint`) = 64) and regexp_like(`preview_fingerprint`,_ascii'^[0-9a-f]{64}$') and (((`status` = _ascii'POSTING') and (`credit_entry_id` is null)) or ((`status` = _ascii'POSTED') and (((`debt_added_at_checkout` = 0) and (`credit_entry_id` is null)) or ((`debt_added_at_checkout` > 0) and (`credit_entry_id` is not null))))))),
  CONSTRAINT `settlements_scope_check` CHECK (((`version` = 1) and (`receipt_kind` = _ascii'CHECKOUT') and (((`retained_amount` = 0) and (`receipt_id` is null)) or ((`retained_amount` > 0) and (`receipt_id` is not null))) and (((`sale_kind` = _ascii'RETAIL') and (`account_id` is null) and (`account_version_before` is null) and (`account_version_after` is null) and (`debt_before` = 0) and (`debt_after` = 0) and (`debt_added_at_checkout` = 0) and (`debt_collection_amount` = 0) and (`paid_at_checkout` = `total_at_checkout`)) or ((`sale_kind` = _ascii'WHOLESALE') and (`customer_id` is not null) and (`account_id` is not null) and (`account_version_before` is not null) and (`account_version_before` >= 1) and (`account_version_after` is not null) and (`account_version_after` = (`account_version_before` + ((`debt_added_at_checkout` > 0) or (`debt_collection_amount` > 0))))))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_settlement_snapshots`
--

LOCK TABLES `sale_settlement_snapshots` WRITE;
/*!40000 ALTER TABLE `sale_settlement_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_settlement_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sales`
--

DROP TABLE IF EXISTS `sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sales` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_kind` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `seller_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `posted_at` datetime(6) NOT NULL,
  `total_qty` decimal(18,3) NOT NULL,
  `total_amount` decimal(20,0) NOT NULL,
  `preview_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sales_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `sales_code_unique` (`code`),
  UNIQUE KEY `sales_payment_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`,`sale_kind`),
  UNIQUE KEY `sales_payment_customer_unique` (`id`,`customer_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `sales_site_shift_period_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `sales_site_posted_index` (`site_id`,`posted_at`,`id`),
  KEY `sales_period_site_index` (`business_period_id`,`site_id`,`id`),
  KEY `sales_customer_site_posted_index` (`customer_id`,`site_id`,`posted_at`),
  KEY `sales_seller_id_posted_at_index` (`seller_id`,`posted_at`),
  CONSTRAINT `sales_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_seller_id_foreign` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_site_shift_period_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_kind_check` CHECK (((`sale_kind` in (_ascii'RETAIL',_ascii'WHOLESALE')) and ((`sale_kind` <> _ascii'WHOLESALE') or (`customer_id` is not null)))),
  CONSTRAINT `sales_preview_check` CHECK (((char_length(`preview_fingerprint`) = 64) and regexp_like(`preview_fingerprint`,_ascii'^[0-9a-f]{64}$'))),
  CONSTRAINT `sales_status_check` CHECK ((`status` = _ascii'POSTED')),
  CONSTRAINT `sales_values_check` CHECK (((`version` >= 1) and (`total_qty` > 0) and (`total_amount` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sales`
--

LOCK TABLES `sales` WRITE;
/*!40000 ALTER TABLE `sales` DISABLE KEYS */;
/*!40000 ALTER TABLE `sales` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessions`
--

DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `payload` longtext NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`),
  CONSTRAINT `sessions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sessions`
--

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
INSERT INTO `sessions` VALUES ('0C4bAAbNJVl2tDIP9g0UYJQ6plKVDu3qHhslttWq',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbmxTYW5GeFJVbFhSa2hGUW5SclJWcGpVVkEzVUhjOVBTSXNJblpoYkhWbElqb2lNRzFJTW5SeVdGZDVPUzl0TkdoTllsRnRlVlppU0dscWVEQkhhbkJqUWpWbGNqbGFWRU5xYVZWbk9XWkxialJZWWtKemIxZDNVVFZMWTAxRGRuSXhVVTFLVldWV01GbDNaVVZMSzNCalVFRkdSRm9yVFhRMVNUWkpjREZwZHpZME9XUnJkakJQVTJWdlpHVjZkVnBtWm10d05XSm1TVmxSZFdWVE4weGtTeXR0VEVKeWFXNWFkSEZ4YkVwWVZVOXdOa3hET1ZkRFNUa3ZaV2wzUVc0dlJFRkZUa1ZDT0hsdE9HY3ZOMFoyVG05b2J6QndSMjlyUkZKaFVWQjZlaTlTUVZWS1FqUlZVbk16ZFVaRVQxQk1NMGgwV1ZaWmRIRkRhakJuTVZobE1HWjVMelpyZERkVlREWjNkejBpTENKdFlXTWlPaUptTURSak9UVmpObVJsTmpZMFpETTFOREkwTldJNE9HVTRNR0ZpTXpWbE0ySm1ZVGt3Wm1Zek16RmhZMk0yWXpBelpqUm1OVGxpWkRGa01ESTRPVGMwSWl3aWRHRm5Jam9pSW4wPQ==',1796286185),('0jFsGv8MLYLx1oBplW5hk5b7Bxl30SWZK0UoGW1P',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbmxvTWt4cVNGTXhORGQwY2pkS1RFdGtTM0pEUjNjOVBTSXNJblpoYkhWbElqb2llR1ozWVZkNmNIQXdTSFJPVUVVNE0yVlZTV0ZNTXpCNmNHcEVkSE5ZTDNOSWIzTnZTR1ZJVUd0NVVWZGpXRkoxZW5sSmJHMWhOek5KVTNkNVYzZElhWHBhUVdwRlYweEJhVU5DYUhsUldsazBPV1pPVHpSUmVHazFhaTlpWVdNNU1qZG5TbGM1SzJaeE4yOUNVM0JTTVRkRlZUVTFWVk5KUVdnMVVHeHRkRkpvT0U5dlRWZGpUSFJqWVZKSVdXNWxkMjh5WWtaalIxZEhOeXN2Y2xjMlNrSXZiRlIzUVRCWVZuSTFSWGxxZVROWWF6WTFWbTkyTWxkUU1rVkVjV3h3UVd0aGNIcE9PREIyTjFwWWVESnFlblV3VlZsbE5rSlVXREZ5TjJKclVUQktTRWN6YjBKWlJIcEZZbWM1TURCdVlsUnNOR0l2WkdGYVozTnBlVEpGZVhVemVsTnFkMHB4Wml0cGVVOUxaM05VTlZkMloxSk9TbFJJUzNZM1JXYzNlbEJDY1hWUmFURkVRWEpSVDJ0VU1DdFJlbUZLVnpOM2JubHhOblZCUzNFaUxDSnRZV01pT2lKa1lUWmlZMlkyWW1ReU9UZGpOMlkyWkRFeU5XRmhObU5qTURFeVltSTJORFUzWWpRd09EWTVZbUl4TURNME9UTmxaak5rTURZNE16YzJNREZrWkRnMUlpd2lkR0ZuSWpvaUluMD0=',1796286053),('1QL04czuHcaBSeUIZS3xfE2wSHDuOOhyMV5KQKzp',NULL,'127.0.0.1','curl/8.7.1','ZXlKcGRpSTZJbG94Tm5GWmJHZzBOalV6TlcxME1UWmhlV2hrUjJjOVBTSXNJblpoYkhWbElqb2lhM0ZLVUZaQ2QyWlZjMUJaVjFBNGVGVTJlbWRZVEc1cVdUZFlWVTR5TkRKaVpFdDFkWFo1TVV4MldtZG5WRUZwYXl0YU4zbzNVWGh5Y3psWU9UTkVWMWxyUlUwcmVXRk9NVEJHVVRKU01EZDFNeTlFY204d2RWWlFWVGhoUXpCcWJ6TldiV3hoY0VVeVVVeFBiMkY0ZDBFclVTOUhVREJ2U2tGc1FWZHpNMnN3WldwQmF6Wm5TSFV5UVdObVRVZFdWU3R5VjIwMFVrODFkak5rZGpkeVluVXJlbkEzWTNNNFptaFZWazlMWldkTVYxWktkVTlPUWt0aFdXVkNkazlVVkZwRlZuSlRUMUo0S3pOMmRWaHdiRWQ2ZERSdFFXRnViWGxzYm1zMFVWcDNhMUYzT1d3clF6VnVVVDBpTENKdFlXTWlPaUkyTmpReE16WXdPR1F3TnpVMlpUSTVaak5pTmpZNE5UY3lORGt3TUdKa09EVTFaVE13T1RZeE1qQTRaR0prWVRJeE9ERmpNVGc1WWpNMlltUmlNRFV5SWl3aWRHRm5Jam9pSW4wPQ==',1796286082),('1YqNKPjYFFfGA1BqrsVPiLS3RVbbKMJ4rnnLahko',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa1ZvZUU5NFRrRnZWMU5sTkN0clkwcGFkak5aV1ZFOVBTSXNJblpoYkhWbElqb2liWEpaVG00ck5XbHNaRkl6VFRCdVdYVTFVekJ1ZFZkRUszWkJSa3BzVkdad1oybDZaMVJKZGxwc1pqaG9OMU5uTmpWNVZuQlRTRU5TZG1wU1QxTlpVWFkxUlRkV1NteDNkbVIzU0hBelozVnNUVkpuVTJOblEzUk5ja2RqVWxFNWRsRmlVbk5NWlM4eVpITmxXVmhUVUZkTk1GSjVUSFZWYUZaUlVHbG5SWEJNVmpSQ1MzRkNhelZYYUVKM1VXVkJhVVE1YjFNMVExUkNXVmxRU1d3M1ExcHJLMlZ5V0RaMWVFdFJTRUZJZWtSeFdqRnJiVGRSUzBSQ1RuSjFTMDlPWW5KV1YwbFJObWwxT0hScVYwTkVUVzFhT1hsUmVqbHJjelp4VTFkdVJteENhVms1UzFCQmNFcDZUVDBpTENKdFlXTWlPaUppTURsaU5qUXhPR1ZoT0dWaVpEZzJZek5qWXpsbE1USmlZMlJsWXpoalpHRXlZVEV4WVdVeFpXRTJNamRpWkRNMU5XSXdabVUxTURWbFpEYzBNV1UySWl3aWRHRm5Jam9pSW4wPQ==',1796286053),('3O8zFgNMZ0JVvxnpaGZt5dCalM2TP4gLNCDd39Tx',NULL,'::1','Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.8010.52 Safari/537.36','ZXlKcGRpSTZJakZGYzFkeVVWSlpkU3RMVlZFeFpETkRTRU5JUldjOVBTSXNJblpoYkhWbElqb2lhVEowYVZReGRWb3hWRmhUTkZSMFQzTXZNbGR5V2tkMFltRmtZMWxrTWxwV05EbElZVFkxWjFKaVowNW9RMXBpTms1Q1FtaDVXa1Y0ZVVkd04zUlRXWE5rVUU5aVRrbzBka0pPVW14RFdHa3ZlSFJLY205VlMwOHdlaTgxUkVveVNtdFJaMWwyUXpWRUwya3dRM2hxZG5oYWRFMVdZbTVvYlZoSGRtbGxURUpvUWpaWE9UUkxMMGgwTlM5Q1RYTnFTVmN2Wnl0NmFXVlBWRTB2TDNoUVVGQjRTbTVWWTBnclMwNVVWa2hqU1dSbmF5dFhNa1pIWldwaFJWbDVhQ3RWZFdWaFNubHdiMGt3T1ZGWlJrWldVSFo2U21od1psTXdOamRTWW5OVVlrdG9jVU1yV1VsNlQyWnBRVDBpTENKdFlXTWlPaUl6WXpZNU16Y3habU01TkdFNE56RTFOakEyTW1VME1qYzNZVFJqWkRFMVpqQmhORGRsTldSaFltTmhOMlV3TURJM01tUXdNVEU1TXpjMlpUUXhaVFkxSWl3aWRHRm5Jam9pSW4wPQ==',1796286356),('4LHU6mpEtdmxCIYpbHFJga2N2nurxlhdtUMGAKoP',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJakZHUjB4U1RYTlZTR2gxYW05aFMxSkJWbFpxSzFFOVBTSXNJblpoYkhWbElqb2lPU3RVZVVjMFZubERWeXR0WVhwNVptbFBlamRTTW1ZMWJsaEthbGxPU0c5cFR5OVVSWHBRU0c5Q1dXczJPWGxGUmpCbFNYVkZabXBaYzFSMlluSjRRalk0VkdKQmJXOWlhMDAxTkdOaWVtWlBkbmR0U1M5VVFYTkJSVWQ1U1VGT1ZqUm9RV1J3YUZOR00wWmlVbmMzUkdSTmNUUm1NbVZPZUhGUmREZFVXREZsVVZwMk1WYzNXRFpwUW5oNU1pdDVSVWRRWkRScWEyUktTMGtyUjNGWFRrbFlRazExWjJvNU4wdEdVME5XWTBkU1JsTk9RazFUY1dOeWVWaHFSbU5ZVGpsTllrbE1NVnBzVFcxdFJrZGFhbXRPTTFScVRETlZNVEZKYW5SM2NIVkViWEJxYUZkbWVteE1PRDBpTENKdFlXTWlPaUpsT0dFMFlUUmhZVGMxTldOaFlXTmtabU0zWVdRM05UWm1NamMyT0RnMU5HUTNORGxoTnprMlpqZGhNamc0Tm1Wa09XRm1Zemt5WTJVMk9ETXdNamd5SWl3aWRHRm5Jam9pSW4wPQ==',1796286186),('7Jdp660TVTBfXlxsRGW4Bluu3XzOK9MwkyovRMTu',NULL,'::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36','ZXlKcGRpSTZJazk2TjNvcmRXOTVjR3AxTUZCdlFVRkljaXRvY2tFOVBTSXNJblpoYkhWbElqb2lhbkJzUmtnMmVHaDZaVVl6VXpZME0zUmhibU14VlZkbVkyVm5NRXBZYVU1S1ZEQXdTbkJ4ZFRBdlZYTlZNRzlvWkN0d01FbHRWVWgxTkRGc2RTOUhTSFIwYW0xblJFUjZSMEpIWmtOWFVFc3ZiVTR2TlV3M1pVTlZXRE5MSzBoeGFYcDVXVlJTY2tsdGVVSTVRV1k1WkdaQ2NVVTJValZIYmxWSWIyRlRZa1ZYVEdWc0sxZGhjVEJCYUhkdVMzaHZTR293V0ZrNEswTlJRVEZJZEVOblRUaHBUMG9yVVVzck15ODFSR3hTVEVWNVdVOHZkSEJWYkdvcmRISjZPRTVvVW5reWMwNUNVQzlRVEZWSU4wZ3ZkbVJXVFhSaVUxQm1iMk5yVFdGVFJsbERkSFJyUWxwMlNsUlpWMGwwYVVWalNWVlNRMjA0Y2pKeFNrc3lWMEl4T1dwcEwzQTJLMkUxUkU1V2IxSjNSVU5TZFRCc1prbHlUblkzV1M5dU5XZFFaVTFWY21ZeFUwRnphRFkxV1V4elJtTnRVRWt6UkdsVWFFRlJNblpKTVhvaUxDSnRZV01pT2lKbVlqQXlPRFEwTnpKa1kySmtOVFV5WVRSbFpERXhOekUzTlRWbU1HTmlORGhtTXpZMk56QTFOV014TURWak1XRXhOVGcwTWpRMlpURTRZekUyTURReUlpd2lkR0ZuSWpvaUluMD0=',1796318049),('9PA4jIKPjdVKKa3ZUFXRLV3l8IE0WOAow6Uiktuq',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa2RSZERGUVVFZEdWVUpXWVhWVVJWUmtNMk5OTm1jOVBTSXNJblpoYkhWbElqb2lOekJMYzBkVGFGazFibk5FYVRBeVFUSjRVbXh4ZG1vNFFWWk9iVFkyTjBndmNuQTVNR1JTT1VGYVdqRkJSVGxGUzBaUmJIZHpZbmhNTVZVNFRYaElhMnc0VVZoa1QwWTFVRTlzWkhGWldWbFdOVFZtYldvMGJYQkZNMHhLWkRaSlMyTkJNbTV0VkhZMU9HcFJSVEZDTmpVd1QxVkZMelJKUVZBcmIwdEdWMk0xV0VFeWRqZERTek5JYVZsUFNFRndRMmxLTkZOTGIxRTJLelJtV1V0elNuSkdLMFZJTWtkVVJUUkRibTU0U0RVMFluQk9kRWN2YUVoWldGcHRUV1E0VTBGdU0zWllia1puTW5WaFF6UlJlWGxqZUc4NU5tbGhZMEZIVjI5MGFWaHJjVlEyTldsSWIwSjVZejBpTENKdFlXTWlPaUkyTldFNE16azFNR1V6TldObVpqQTVaalF4WmpGaFlXUTVNakE1T1RBME5HTXdZakZtTWpKak5URmpaV00wTURsaVpqSXdOR1kwT0dRM01UTmpOV1F6SWl3aWRHRm5Jam9pSW4wPQ==',1796286053),('c05VfzmtwLUQKrnFGDgyJLPG8aBd1JHehwthW154',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbEp5ZHpFM1IzbGFPVU4yZEU0cldFSndjRGhLWjNjOVBTSXNJblpoYkhWbElqb2lkemhYYTNNeWFGTktOR0ZKYUdGbVkwZGFSRGxNVVZaeGJUUTVRalV4T1cxTU9YRkVSVU55V1RSTU5XSmlSRWhPUmsxRlowMTRVbkZUUVhKNmJWWldSMHBWU0M5QlVsWTJUVVZMZGpFMlEyUTVLemMzUldkQ1NpdDBiVFZhVlRsMGR6azNUQzgxZG5aTFRXNUlMMXBhTlRGb2FFSmxOaXRqVVRkM05XSkVaMGxJSzFGNWR6QldjelprYWpCblVXRXlWbEE1VTBFdlVESk1SbGxaUzA5dVdFZFdRVWh0U1hwME9WZHlURWxhVEhjNWVTdDFkbUZ5VFhKbVVGRkRNa0o1ZG1oQ2VWQlNRVTlaVW5CV1RrUjNRblowT0RKb01VUXlWRmx1V0ZwR01VZFZRMlJ4Y25kQ1RrMUthblJ0YnpadVlWVnRiRWwzUW5SVmRrRTRZM0U1YlRGbU5FUnBhemt6VUc1MWVGUlBPRFI1Vm1rNE9VNDFRV3RRZW1zdlRsZDRXV2xRVjI1RmIwcGlPVUphTkd3ekt6ZExXRmRDZFhSSU5reEllVWR5ZVVVaUxDSnRZV01pT2lJNE1HVmpZVFkxTldKaU5EZzNOemxsWm1Sa1ltVm1NRFUwTW1ObVpHTXlaVEpoTkRGalpESTBNREZqTXpOaFlqQmhOekpsTkRkaVpHRXhObU13WldObElpd2lkR0ZuSWpvaUluMD0=',1796286053),('dvf6Zz2By0uuEDaGanAwTlygATHcmitOdaX3Dqxs',NULL,'127.0.0.1','curl/8.7.1','ZXlKcGRpSTZJbkZNVUVGa1Z6aEdlRm8yWTJSMVZFOTBSWEpWU1ZFOVBTSXNJblpoYkhWbElqb2labVJCVW5oWlVuTnNja2RRUjJablRrdG1VMjlVVkhKTmR6ZGlielptUnpJNFIxQnlRVXhRZVdONGVrUnlVV1l5Y1hkQldHTnZWSFpaZDJOd2NWTm5la1JhYjBkRGNrMVpSMUJvZURKek5rVnliWHBUUzJJMFZDOVpSMHA0WjI5Q1kxWkRjbkJoUlVSdE1EbFhkM2RQVUhkNlNXSkVUVzFNUVhJdlJXRlBiSFF5UkdWRlltbDJSekF6SzJZdk4zWlRXV2t4T0ZWQ1dIWjVkRkU1YVVORVRrSmpVREYxVDFGdGJ5OVZSU3RRU2tWTFRWQnNWU3M1U0c1d2RURjJReXRuUzBkVFpGUTVjemhtV1VOeFFXMWFVMnhRU0VRcmNucFhUalJhTVdsWE5EaDVTMHRZVDJjd2RGSlZiejBpTENKdFlXTWlPaUl6WkRjMVpEazRaR0UxT0RVME1UTXlZVFExTWpGbE5EWmhZbUU1TmpReE9XWTNOR016WmpNd05UbGtZV0kyTnpJMllUZGhNbU0xTURoa01EQm1NbU0ySWl3aWRHRm5Jam9pSW4wPQ==',1796286105),('GjGSOoe1pp6PyPaNF61dyGSvAslA8tIHvENo6rdg',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbFo2WWl0Q1VHTnBNamsxY3poRVJqVkVlRXAxYzFFOVBTSXNJblpoYkhWbElqb2lTSGhWVkZRdmFESm9XRXBUTlZJdlVGVmljbGRZV0ZKMk5HbzVURlJVV0dsM1dWWmtjeXMwUmpOUFJtTlJTbVpTVWtKRGNHZG5kblpXU0VsMVpYVTRZMGwwVFdWaFdUUmFSVUV6YkdkSmJsaENNRk5tU2xSblRXSktibnBHV0ZSTFYzZFhUbm94VTFoSmVtdG1hVU5NTWxrNU5TOHJhWFJDVGpOT2MwVk1VVXBKVlVKbmVGbG1OR1psYXpkcVJFaHRUMXB3ZWtwWVVsaDNkRVJNVW5GVlYwbFdkVzFGUVZadFVFSkhhRVpuTkZKNVEzSkVOVEZXWVRWc1lUbG9WbXhLZHpacFpEVm1aekl5VVd0UlIzbHpWbE5sZVhwTFYyMTZSVEV5UWxKVk1sWlNSSEI1ZUdkVU1uaFdORDBpTENKdFlXTWlPaUk1TmpVMU5HWTBZamhoTkRRd01UTXlNekEwT0RCaE1XUTJPV0ZpTUdVeE5XTXlZVEExTmprMU5URXlOamczTkdVNE9EUXlNRGM1WXpZek9ETTJZVFUwSWl3aWRHRm5Jam9pSW4wPQ==',1796286053),('gVlMbag1H2DTZOxbTobhyrvdVFfby82kXdRwSEhV',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJalJITURRd1ZqbHBRalpyVVVWUU4yOHpUVzl1WlVFOVBTSXNJblpoYkhWbElqb2liMlZQV0hORmRFNHZNMU5oZDB4aldYZG5UakJtTDNwd0szSmhWaXRJVW05bVJITnpVbUZwV25oRE0yWlhRVXh0UWl0cVJsSXZTMmhFTUVzdlVsbzRlVlJIUjIxa09FcHljREJOUkUxeVdGcDVXRWM0VjJwdlEyeHlkemRVWjFjclIzRjRTRkpvY1hSQkwydG9jV3AyTVU1S2RVWkdiamhTWjI0M05HSnpRblE1YVRsMVR6UjJlQzlNVjJWNWVXcEdkMGswVkZWWE9HMUZOV3BzVlhsRlRtOHhWMk5YT0dzdlowRlRNVUl6VFVscVNVNVFSV0ZRTVdaNUwzaGliSEZ0VjNkU0sxa3pSSEZTYWxwWFFtODVLM2hWZFVSbU9XNVdZVGhGVUdsRlNWTjVOVmRJYnpBMVVUUmxjejBpTENKdFlXTWlPaUk1WVRWalpUZzBNRE5pTkRjMU56Sm1OekEzTW1RNU1HSmpPVEl4TTJWbU5UZzVNVFJtT0RBNE5XRmlNakl3WkRGbVlURmlPREUzWkRnNE5EQTFOV0k1SWl3aWRHRm5Jam9pSW4wPQ==',1796286186),('hbHmJF9KxcZYiQr1jma0PMqFgSQ35fXGs6WSO0Lp',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJak5zU0Vvdk1VaDBSbUZNZVZFMFEzSTVZMVZvVVVFOVBTSXNJblpoYkhWbElqb2lRVGhhV0c5Uk5WazRNek16ZWpSdFFYbHNhMWNyUjJ4TVEwRTVabk5uV0hkc05WTkZUMlUwUzJZeVltNU1kRlJHYkRsVlduZE1NMVpIVkhSMFJUbEhUVEJpWTBoRlZ5dFNaRFJVTWxGa1lrTjZNR3BXTVhSSlJqbFhhRFl3VEhjd09HTTRPV05KVjA1Uk1Ib3ZaVloyT1M4Mk9WcHVUVXN4TDFaMU0wbExjMHh5UVhkQ1pXcHFUbFJOY1U5M2JIWkdkbVl6UmpaT1NqVm9SRWxKZWsxRldXeDNNRFIzYVdodUswSnNhVXBwVlhRNGRWbEVhblZhVldSVVNsUXdlakZDYlZSamIybHhOWEYwTm14cVoyOVJZVWh2VHk5VlprTmllUzh4YldOUU0wVlZZWGhFU0hVd2ExWndUVDBpTENKdFlXTWlPaUl6WldNMk9HTmlPVGRpWVdSaVl6QTFZbVV4TWpCbFl6WXdNMkptWVdNMk9URmlObUV4TnpVMU5UZGxOVFZpWmpaaE56WTBPREF3WWpRelltWTJNbUkwSWl3aWRHRm5Jam9pSW4wPQ==',1796286597),('HqQqaZbh7G6qu2KLg43QBkPmo6YHs9ArYAaoYyKJ',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJblZMWWtGa1ZrSTNRMnAwTmpsSWRWRTBZMU16TVZFOVBTSXNJblpoYkhWbElqb2lSemhZU1RoWVRubHdMelkyY1VaNWRHaFljRkZTVmtSaWNYbDJlRlZKT0ZWSVYwODNjVVpHVFhnM00zZHdVRkIwZVRkRVNWcFZlRGxNWTNGdlJ5OXpNRFpoT0RBNFNEUXlaR3MwUkU1aFdWSTJWMVJMVUhZME5pdE5PR0UxYzNwSFJuTkxSMUpQUnk5NFZVVlhTemxUVlZreFYzVnNORkJvTWxOU0wybDRha1pFTnpWbVRHNTBNWE4xY0hSTVpGaFRiRk5xVVhKMmVTdHdUakJuTm1SbU1XTmFVbTVxT0ZoRlQwMUROa1F3VldOTVJFVk1Xa2hLTlhGU1NIcENRbk0yVmtwa1ZsQkRWVFpQZVVkWk5XeG5ORVZUUkhGdlZIazRkM0I0Vm5CRmVWZEZaV0Z4U1c0eFVHZ3paejBpTENKdFlXTWlPaUl3WlRjMllUSmxOVFppWWpZM1pHWTBPVFZsTldReE5qTTBOR05qTVdJM01tWm1ZbVpsWVdJNVpqTm1PV0V6WldFNU9UTmlOR1UwWlRNMU9USTBOMkV3SWl3aWRHRm5Jam9pSW4wPQ==',1796286053),('JP6bAkwyD7SVrrwWNR583XWzT4gffhJGzdQBsSxK',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbGhRVkRsSGQxaG9ka0k0TjB4bFdVcEVNelJDUTJjOVBTSXNJblpoYkhWbElqb2lhMmtyYTJJd2NqVnNXazU2WkRGblVtaEZjM3BOZFVWTlNsUXhlbWxzVGtWRVYxZzJjelp3TW5Wd1NIVjRTa0ZyVnl0WGR6QldZVGhGY0dKR2NHSllWMG8wV1hKelVHc3dRak5qUVc1a2VqUXlZVGR5U0c1TlVGYzViVFUxZWpSamNtOUllV28yYmtGUmEwOU1UVFJSUzB4SFRVVjJXbU5hUVRsaGNrNW5URnBMWkhoV1pWZzNTMWxEZEU1WWNEUTNjRGg0YVRGRGJURnhNVWxGYzA1blpFb3pOakJPWkhBcldWVnhSMDF4TDJ0U05HeElSbHBvUkZoR1ltTmhTVEJwYkRrNVlrTnFRbVIzV1VwT2VuTjNVRXhYV0c4dk5GUnliUzlKT0VkeGNHMHJhbGxxTUNzeVRIRllORDBpTENKdFlXTWlPaUk1Tm1KbVpETmxZVEF4TURkbFpqSXlPRE01TkdReFpHUXlaVFUzTTJRNU1tWXlNVFpsWm1FeE9EUXdaRGt5TldOa1ptWmpOalUwTnpRNVlUZzNZalF5SWl3aWRHRm5Jam9pSW4wPQ==',1796286064),('k7uz9toUJLmVjQopwsNYdMQQxikUhldvM9RSaGys',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJalZGYjFOYU0yeDFMMXBWZUVwNllsZENaVGRtT0djOVBTSXNJblpoYkhWbElqb2llalJqYm1kYVlYUnlXVVZGVVM5Mk1qTnJXVTRyZUc1cGVVRklRMGR3T0dKVFJVMWtUa295Ym5oTU5IVjBTUzh2TWt4T1RsQnJTMVZVTlRaWWRURkdTVFJWU0hWSWVFVnBkVVp0UkhsS2RVaEZPVkEzTVVod2RsRklSeTlOYW5wWVJreHhTREZDWnpsdGQwbE9XVmxxWXpKamVsbDZWbUZKV1VsRFRraGFWbkpEYTNoTFVVaHZPRzQwZDJSQ1pFd3JPVGRHTjBsTFYxUkpjVXBSZFZneVJtSkdXSHBPUm5oSVptUk9jRGhxVEdwblpGbHdVVXhzU1RJMFMyTjFXSGsyZG5jdmEzUm1Xa1I1UkRkV1JUVlBLekUyZUd0dlJYWlJibTF1WlhsbUx6aHpjMmt2Y1d4d09ITkNPWGx3VFZNMk5XWkNXVXRYYjFjNFpuRXZSMWxWTkdSdVNrWkRSbXcwTkZVMWVUSnZjV2xtTnpWR2JVUmhaek5aSzNCMmVrVXhhbkZ3VVhrNFRFTktVbEpFY0hGWldFOURjbEE0T1U1bk56WnRWVUZQYjFnaUxDSnRZV01pT2lJeVptTXlNR1V6TVRVME1XTTFOelkzWkRKaU0yWTBObVZpTURjMU56QXdORFl4WkRNM05XVTNNVFV6WmpZeU1UTmpaalEwWWpZeU9XUXdNRFl4WWpVeklpd2lkR0ZuSWpvaUluMD0=',1796286053),('Mrwb8qMJ855rpvtgC8NYopeukRc5axezEyMNi2xn',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbWhYV1VWRlIyTk5halJ3VFc1blNITm1aMEZFWldjOVBTSXNJblpoYkhWbElqb2lRVWRyYkV0M1pWQmhRVWxGWTFKMVR5OVJMMjR5ZW1keGNrWjFWR2RzYjBGU2NtTXhSMmhNV1dwVFFrMW1XbWx5YlZBeGFUZ3JhWE12TW5sclJsRlFaaTlKTTFscVFtMXphV0ZOWlRkM2VEZDRUV1JIVEZwT2NXaFlRMHQzTVZoVmRHazNTVlEwTlhrelZ6SnVWbHBZYVhSdVdVZExTMjlDVDI1VVlWVjNSVkZIT0VOV1VscGxWMkpCTDBKTldFZDNZVXAxVGxoclIxcDNTMUZpVFdOSVFsVnBWbWxMUlVkeWExcExWVTQxTVdab2FHSnNRMGRqYWtsM09XbEpNVmxZY0ZaTGVUTXJaRmxaTlRkNkswZExTVkUzYVhKelIwSk5hMHRxVmtzMGNUUkVOakoxYlhaTmFuTk1kV0YyUkV0MWJWRTRiRkZ4UjNoR05tRktXSE5QWWtKeFNHTmhNVUV2WVUxdlZsaG5OV1JIZUdkMVZHUkthRFJzTDBGamQxRmFiVVIwYjFVelZVRkVZVlV3TlVKSWQwdzBLMjF6YlRGaFEzVTNWVmRPUVdjaUxDSnRZV01pT2lKaFpqQTFPV0ZrWWpNd01ETmtNbVl3TkRJek5tUmxNekF3WkRrM01XUXlNamhoWldSbE56Qm1Nek5sWm1Ka1l6WXlNV001T0dVMk56Y3lZekEwTXpjeklpd2lkR0ZuSWpvaUluMD0=',1796286053),('ndFZcBvLmbVhEfLjtj6hJuw0N7U7Y2MRajW83aHO',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbGhZY21KQlJrUkRObEJDYjFCdWNGSjBUbGxWTTJjOVBTSXNJblpoYkhWbElqb2lWVFJhT0ROemFWQm5UVzFTVGxGTVJIaEtjRFJrUkRCcVdWUjJhVmRwTkRkd1REWXZNV2h0ZFVGbU9FOUJiblZTYUdnMllVTjBaSEJOU2t0SEsxUnhka3N6YTBKRmFpdG9OREpHY25aTFJXaHNVekpqZUVWYVJtc3ZTWEpCSzJSWWMwTjZiVGxxYldobVZuVTNlbVIyWTNKVWNsZDZiVzFDUlZwU1kyNUthSGx6U0ZGTVFtNWFZMnR2WjNkQ1JrZHJjRGxEZW5wRkwyOUdOamRNV1V4NFpVeHRkMlpGY0ZCTlRGUm5LMnRvUzJKd2FYaE5aRGxPZHpSTVptTlBjVXhGVUhRNFRsWmxRM1pSTVhCb1pTdENibkJ4TVZaQlpWcDNhRXhKTjNCSFFubGxaRFpvVm5sbllWbGpiejBpTENKdFlXTWlPaUk0TTJWaFlXTTJNMlkyTURNNE4ySXdZemd3T1RZeE5tWTNPREpsWkdNek1XVm1PVEV5Tm1VM05HRXpaV1ptTlRObE56QmxNR0l6TVRSa09HRmhaVEl3SWl3aWRHRm5Jam9pSW4wPQ==',1796286186),('O11VlP1C1Odq9fmKObqHQ0BVjS7PrmQM50szl2mH',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa1J1VG5ORmFWSldUbVJyTlRWUlRrRkNPV1ZtZDJjOVBTSXNJblpoYkhWbElqb2lWek5HWkhKNFIwRTRhV1JuYmt0aVZVdGhXbmxET0UxWk1FOW1LMG8xY0hCQk1uazRPREJSUkcxRk5XTllXVWw0Tlc5TmRVaEJZbTUwU0UxTFowWnVlak52Um05eE5taEdVMEZKVjNGTlVHSnZZVzVIYzFkallrUkRia2xpTjNSVU5uVmxiRUZUVUdRMVduVlFUek5sYkdjelNsZE5NbkZDTUdWSldGRjJVRFJzTVhab1kxQkxaMXBEZW5VdkwxVnRjVUZ4ZWtaaGQzbG5hV05JYVZGa04wOW5ObEJQZG1SR1lVUXhaREJ0ZEhkU1JWbE1NR1ZoVW1GUmFYbFRNRXRaTXpWSE1GWk5NazVXVmtkS1RWQjZlbkYxUVZoRGVEWTFWRmxEVW10QmFYTk9XblJFUW14dUswUldZejBpTENKdFlXTWlPaUl3TVRZNE5HSXdabVk0WlRNM09HUTBOamc0Tm1Jek5EaGxZelZoTVRreE56RXhObUUyWTJKaFpESmxNRE15TTJNeE1UVXdORFl4TXpGa01HUm1aVFE1SWl3aWRHRm5Jam9pSW4wPQ==',1796287210),('oVRBS9tCu52mpfRcYZcxorzoWYgQjyF9zuSpUalw',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbkZ0Ynpoc1RXOTFRaTl4VTJFelRucDFOV293VGxFOVBTSXNJblpoYkhWbElqb2lkVmR6U0hoWE4wNTRjM1J0Vm5WalpHSTVPVUp2Y21wUE16QlNlVzlHSzBsYVdVdEdaaXR4VWtoeWFXUklVVU5KWTBSTlpGTTRMemd5WTNWQlozVTVlbEZTWm1GS1VHVlljV1pCTVdnMkwxWkZlRzA0U25kWGVFTXhjMjVzTkVSaWRYSkRXV0puTm1aUldtNXJhM2RhVjFsSFltaEllbUZhYVdaT1QzcFNObUZuY2xWWFduWnpSbm8yZDA0elpVcFFaWGt5VmpGRFQweFdlV014UTJkSFMyMUxVVVpZVGtFclVrUmtjVVoyWWt4RE5YaHJTblpSZDBjd1ZXaDNVWEp6TVU1WFpESk5WVTFvUWpkRWRFcElUVXA0TkRCdU5rSmtWelphV1dsblUyc3JUVFJ5Y2psVVdHRklkejBpTENKdFlXTWlPaUkxTURsa04yWmtNalEyWlRNMVpUa3haV001TTJWak1tTTNNMlF3WmpobE56Z3pObVF5WkdaaFpqQmlNR1JtTnpKaE1HSTNPREk1WXpBd05XTTNNR1UxSWl3aWRHRm5Jam9pSW4wPQ==',1796286185),('sB09b5Il4VdBqsS6PHfunqNPINobIhjGHscu7XjJ',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa050Y0VwNFdrSmtWMUJYT1RGWk1scGtOM1JqVVdjOVBTSXNJblpoYkhWbElqb2lUVUZNVjJSa1FXRlNSVkZhWlVRNVVIVjNVbnBZVW1OVlVXRjVSWEJWSzAxelMyeEhjV3BsYW1OUGRWbFBOMHB3WjBwbk1FaGtVeTlRTkhFd1JsVjNUMUZDTUdONlkyOWhhV05WYzNrNFUxcFBMM0pEYzB4SlJXNUtiWGt4SzNWNGVEZHpkR3RXVHpKU056aHhTVE0xY1RWc1NWQnNXV054ZVRVMU5tcG5VMnc0VFVoTU1YSXJia2xhYUhoelQwRkNRMmhaTUhWMEsyaEhlbTgxVTFGcU9VYzVVakJTYlROeFlVaDBaVVJTVm1vM2MwTkdhaTluTlhkc1ltbDRUQzlFWnpKQmNsSlphMVJLVURJeFMyeERVVUZOZDA5ME1EaG1NRWRTV0hGUmVHTkhaRFpOSzBkUmN5OVlhWFpXV1dWcWNtbDFMMFVyVms1cVRIWktXRWMyV2xSNlpsazBaM2RYVERCb2VISnRWWFpSTTJwUGJ6azFZbUpQYzJaV2VEWTFSMUZDZDJKelFrcFVlRTh3YVZaaFJHZGhjR3BVWW1sV1EwbFFlR1YxVlhVaUxDSnRZV01pT2lJNVpXSXdPVEpqWW1GaU9ESmpZV05pWWpZd1pXTmtOMlZpTVRrNU9USmxNbVpoTkdZM1pUTmxOVGs0TmpVNE5USTRPRGRrTmpVMU9XUTFZamhrTnpKa0lpd2lkR0ZuSWpvaUluMD0=',1796286053),('SbcFSa600Hme3aQXCmHnpv4T1ZjvC4E4bUxQ8c13',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa2RJY2psR1dVeElhSE00WTNwMmFqaE5LMmMxV0ZFOVBTSXNJblpoYkhWbElqb2lURVpzUlhsclVFWlFhVWx4VGxad1RFSklkV3A1ZVVkd1RYcHdRbkk1Tm1kSGRUSXJaMnRHYjFBME5GQk1WMGRWZVRnM0wxUkRiV056ZHpGVlJuZDJTV1JyVFZKT2NsTk1RVmRXVkhKMWJIWlVWRTltYlZGVk9FWkhWbFp0YmxwUlRYUjVNR3QzWnl0bmVIRktaelJwYlVzMGJHaGlRMHQ2T0U1TGNrNXRPREpMYzBsalMxaFhTMlkwZWtGSk4xcFNZVTlHVUROYU5FRndhMmw0VTFoSmRqaE5XR3hrVUZWTFNISnRlbUZ6VG5VM2FtOWxiMlI2V1dkSE0zTlNhbnBRZEdkWlJrZFlSVXhSZEcwd1FrUkZNMDRyTjNnNGVIRk9aVlYzYlRGeVZUTjFNVFp6T0ZKMk5Vd3ljejBpTENKdFlXTWlPaUkwTmpjNE56STNZMlV6TVdKbE9XSXlOVEkzWVdWaE5tUmxZakUzT1dZelltSXdOR1kwTVRjeVlqSXhZamM1TVRkbFpUYzNZekV3TWpaa01HSTNNR1ZoSWl3aWRHRm5Jam9pSW4wPQ==',1796286053),('to2gmti2ycIHOyCkSyT1zyZOHfBFr9sG7G9EOSNL',NULL,'127.0.0.1','curl/8.7.1','ZXlKcGRpSTZJbkpvZVRWdFpIQlBjRWg0WTBGWlJVRkRhR1E0Y21jOVBTSXNJblpoYkhWbElqb2ljMmw1VUdGWWRVazNVVEpPY0d0c1IyY3lTbEY1TVVrdmExUjZNbEpWVkZSaWJVaFpXa2cyYWpKT0syVkpTRWh2ZUV0RlJsTTFhVXRHZFdKMlJucENiRlkyTldsTUwzbDBheXRsTkd3dlREVTFhM0pWTW5wclNIVXZTMGhVY1RKU2FIcFZlR2xVU25Gc2VEZFdXVTl6TTNVMk5HaFVNWFZoTjJ0dk1sUlpORkpGYVdwWmRIVjJVVXQyVW1jclVtUnZMMkU1UjJaeVFqVnhRbUkyYVc5SGNIWmFUVUZMTDNCbk4wdzVhWHBqV2tsMFFYTmhaamRhVkV4MFduQnlhV2cyUTA4M2F6RmxLMWRJUjJkb09USXJOM0p2UzFJdk1tWjZXazVpUW5welZFeFZVRzVvY2tkaE0wVnlPRDBpTENKdFlXTWlPaUpsT1RReU9HSXlNVGMwTVdZNE5ERmhaalZqTUdJek5EUTFOemhpTm1ReFpXSTFZbVUxTmpka09UWTVPRE01T0dFM1l6TmhNbVE0WldKallqTXpZbVkwSWl3aWRHRm5Jam9pSW4wPQ==',1796286082),('Vcxd1D6FLmbUK9p2skf33gLtE7yPnHw1Jx67eUI4',NULL,'127.0.0.1','curl/8.7.1','ZXlKcGRpSTZJamhVZGpCWlFXMTFLMUUxT1Vwb2NIRkZWV2R6UmtFOVBTSXNJblpoYkhWbElqb2lSMVpqVURBMFNsSXlkWEpwYnpKUlVHVnpZelJuWjJoTlF5ODFNR1JRTlc5Vk5qRjJiMEpaV1c5Qk5HNXNTMGhYS3paWmIwTnhOMUpHTjBkb09VY3dVVGxMUzBkWGVGcHdkbkJwVGtVMVJIbFFRa1pzY25nMWRVNDJlVVZZTW05SllXOXNhRloyYlU1dlpEUlNZMkoyV1hFdlVHazFXbVJ3VkhaMEszaFVhV0oxYzNrNUsyNHdWMmxxYTJwVWFuQm1RWFYzUmxWU1YxTlpjVEV5UkhodFVIaFJWMVpQYzNCeWMwVlBablZtVTBzelFXZ3JLMjlZUlZaalFuTjJTV2g2VTBwdGFYcDBRazVwUWt0WFRrbDJaVVJRYmt0R1JWRjJUV05XVVVoUVprWnNWM0ZMZGs1cmMwOHdNRDBpTENKdFlXTWlPaUpsT0RabE5ESTBNRFkyTUdRd05tWXlOV0l3T1dJNVpqWm1ZbUppWlRkbFltVXpaalkxTURRM01tSmxZVFEwT1RNeFl6aGpNalUzWXpjME1UZzBOMkU0SWl3aWRHRm5Jam9pSW4wPQ==',1796286082),('VlJGbEj3amb40Ws2ZrksxbOrXG3JtTrOsmpOGqBW',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJa2MyWTJsYVNVTkNUbkJ1UlhkTWFHUk1VVVZuZFdjOVBTSXNJblpoYkhWbElqb2lUVzlSUkRBM04xQlBiR1p2VjBwS1ZXdFFZM0JIV2tSMVVrVlhWamgwUkVaU2NHVXJVV1JxTVV0WVIyd3ZUR3RUU0cxeGJGSTNTSE5sT0dSR1dWTjJNbmRxT0cxeGNqbE9aMnh4WjJKVlkzSXhiMUk0WlhFMU4xaHVkaTkwWlhoSlZDOTBVMVI2UVdWd1ltRnZVelZoUjI1ck4ybEpNbk5zTVZsMk9TOTRUV3RGVEZWMlF6WkpSRlJyZDI1b1pHaFFVMUp5Y1U5dE4yRnhkV3RhTm1KTWRXVXlUazkzUjI0NVpqSndiVGxhYkdRNU1WUnJlamwyWWxKWWJ6RmtNMDF3T1V4dVdURlZiMmMxTVRoUlVHOU9VREEyVW5sVWJrZHhVVTAzUm1wM1duTkhXWFJUVkZaaVNGUjFNRDBpTENKdFlXTWlPaUk0Wm1ZNU9HSTBPV1JsTlRZNVltUTRNVGszT1RZM1pqbGhOVEprT0dZeVltVmpNMlE1T0RFME56azVPRFE0WXpaa01EZGxaREppTjJSaE5UUTFNakZrSWl3aWRHRm5Jam9pSW4wPQ==',1796286490),('xFns1LAXvnPEJq3GCKJhWiSHt3610iZ9xzLGDBzA',NULL,'::1','curl/8.7.1','ZXlKcGRpSTZJbmxxTUd4VFR6RkVkRmhTUzBoemVFcG9XbmxGUWtFOVBTSXNJblpoYkhWbElqb2lZVkYxVmpOSGQyVXpSR0l3VkVGTFEydGlRbHAwYzJ0NmNtZGlVRk5wYldkMFEwZEdjMVpPTDJKb1lWaHRaVGxHTmpkQlFqRnpiblpvYm04dlVtVm1hWEZoVEM5VlUydHhabFZ3V1hWMEsweE5TRmxaY3k5UlJ6VnpaV0pvZGpoNFoxbFdhVFZ3TldKbGIwMXVOMmhpWWpseFEzVmxWR1pVZUZsTFpUZGtObmwyYm1GcGRtSkVZMkZDYzI1Q2RFTlROelZQVWxGbmREWnpjbFJ4YW1sWk1WQmlRVFJGWlN0cmQyNHZXbkZCT0ROVmVDOHlaa3dyV25wdVZXVkRWbTVaYzI5eE9WRnNTMlJWTUdjdlVVbGhRa2RMY25nekt6RmpVazB4ZWs5S0wxaFhLMjlDU25sRlIyaE5ORDBpTENKdFlXTWlPaUk0WW1JMFpESm1NVFV6WldJMk1UZGpOREZqTVdNME56UmlNbVZtWVRNNFpUYzBPRFEzWm1aa09HRXpOelk0TkdVMVlUWXlZekU1WXpobU5ETTRPVGhoSWl3aWRHRm5Jam9pSW4wPQ==',1796286185);
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_correction_account_effects`
--

DROP TABLE IF EXISTS `settlement_correction_account_effects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settlement_correction_account_effects` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `root_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posting_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posting_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `entry_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `line_no` int unsigned NOT NULL,
  `kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `signed_amount` decimal(20,0) NOT NULL,
  `balance_before` decimal(20,0) NOT NULL,
  `balance_after` decimal(20,0) NOT NULL,
  `version_before` int unsigned NOT NULL,
  `version_after` int unsigned NOT NULL,
  `sequence_before` bigint unsigned NOT NULL,
  `sequence_after` bigint unsigned NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sceff_account_unique` (`correction_id`,`account_id`),
  UNIQUE KEY `sceff_line_unique` (`correction_id`,`line_no`),
  UNIQUE KEY `sceff_entry_scope_unique` (`id`,`correction_id`,`line_no`,`account_id`,`customer_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  UNIQUE KEY `sceff_entry_unique` (`entry_id`),
  KEY `sceff_header_fk` (`correction_id`,`root_id`,`receipt_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  KEY `sceff_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `sceff_entry_backref_fk` (`entry_id`,`id`,`correction_id`,`line_no`,`account_id`,`customer_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  CONSTRAINT `sceff_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sceff_entry_backref_fk` FOREIGN KEY (`entry_id`, `id`, `correction_id`, `line_no`, `account_id`, `customer_id`, `site_id`, `posting_shift_id`, `posting_period_id`) REFERENCES `receivable_entries` (`id`, `settlement_correction_effect_id`, `settlement_correction_id`, `correction_effect_no`, `account_id`, `customer_id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sceff_header_fk` FOREIGN KEY (`correction_id`, `root_id`, `receipt_id`, `site_id`, `posting_shift_id`, `posting_period_id`) REFERENCES `settlement_corrections` (`id`, `root_id`, `receipt_id`, `site_id`, `posting_shift_id`, `posting_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sceff_values_check` CHECK (((`line_no` >= 1) and (`signed_amount` <> 0) and (`balance_before` >= 0) and (`balance_after` >= 0) and (`balance_after` = (`balance_before` + `signed_amount`)) and (`version_before` >= 1) and (`version_before` < 4294967295) and (`version_after` = (`version_before` + 1)) and (`sequence_before` < 18446744073709551615) and (`sequence_after` > `sequence_before`) and ((`sequence_after` - `sequence_before`) = 1) and (((`kind` = _ascii'CUSTOMER_RESTORE') and (`signed_amount` > 0)) or ((`kind` = _ascii'CUSTOMER_APPLY') and (`signed_amount` < 0)) or (`kind` = _ascii'AMOUNT_NET'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_correction_account_effects`
--

LOCK TABLES `settlement_correction_account_effects` WRITE;
/*!40000 ALTER TABLE `settlement_correction_account_effects` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_correction_account_effects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_correction_postings`
--

DROP TABLE IF EXISTS `settlement_correction_postings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settlement_correction_postings` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `root_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_version` int unsigned NOT NULL,
  `result_source_version` int unsigned NOT NULL,
  `correction_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `posted_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `spost_correction_unique` (`correction_id`),
  UNIQUE KEY `spost_successor_unique` (`root_id`,`source_version`),
  UNIQUE KEY `spost_tip_unique` (`correction_id`,`root_id`,`result_source_version`,`correction_status`),
  KEY `spost_header_fk` (`correction_id`,`root_id`,`receipt_id`,`site_id`,`source_version`,`result_source_version`,`correction_status`),
  CONSTRAINT `spost_header_fk` FOREIGN KEY (`correction_id`, `root_id`, `receipt_id`, `site_id`, `source_version`, `result_source_version`, `correction_status`) REFERENCES `settlement_corrections` (`id`, `root_id`, `receipt_id`, `site_id`, `source_version`, `result_source_version`, `status`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `spost_values_check` CHECK (((`source_version` >= 1) and (`source_version` < 4294967295) and (`result_source_version` = (`source_version` + 1)) and (`correction_status` = _utf8mb4'POSTED')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_correction_postings`
--

LOCK TABLES `settlement_correction_postings` WRITE;
/*!40000 ALTER TABLE `settlement_correction_postings` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_correction_postings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_correction_roots`
--

DROP TABLE IF EXISTS `settlement_correction_roots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settlement_correction_roots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_version` int unsigned NOT NULL DEFAULT '1',
  `latest_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `tip_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `manifest_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sroot_scope_unique` (`id`,`receipt_id`,`site_id`),
  UNIQUE KEY `sroot_receipt_unique` (`receipt_id`),
  KEY `sroot_receipt_fk` (`receipt_id`,`site_id`),
  KEY `sroot_tip_fk` (`latest_correction_id`,`id`,`source_version`,`tip_status`),
  CONSTRAINT `sroot_receipt_fk` FOREIGN KEY (`receipt_id`, `site_id`) REFERENCES `payment_receipts` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sroot_tip_fk` FOREIGN KEY (`latest_correction_id`, `id`, `source_version`, `tip_status`) REFERENCES `settlement_correction_postings` (`correction_id`, `root_id`, `result_source_version`, `correction_status`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sroot_values_check` CHECK (((`id` = `receipt_id`) and (`source_version` >= 1) and (`tip_status` = _ascii'POSTED') and (((`source_version` = 1) and (`latest_correction_id` is null)) or ((`source_version` > 1) and (`latest_correction_id` is not null))) and regexp_like(`manifest_fingerprint`,_ascii'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_correction_roots`
--

LOCK TABLES `settlement_correction_roots` WRITE;
/*!40000 ALTER TABLE `settlement_correction_roots` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_correction_roots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_correction_segments`
--

DROP TABLE IF EXISTS `settlement_correction_segments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settlement_correction_segments` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `root_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `origin_segment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `parent_segment_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receipt_component_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `customer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `account_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `correction_refund_source_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `revision` int unsigned NOT NULL,
  `line_no` int unsigned NOT NULL,
  `parent_revision` int unsigned DEFAULT NULL,
  `origin_revision` int unsigned NOT NULL DEFAULT '1',
  `kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `amount` decimal(20,0) NOT NULL,
  `beneficiary_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `beneficiary_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `recipient_reference` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sseg_revision_line_unique` (`root_id`,`revision`,`line_no`),
  UNIQUE KEY `sseg_origin_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`revision`),
  UNIQUE KEY `sseg_parent_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`revision`,`origin_segment_id`),
  UNIQUE KEY `sseg_refund_scope_unique` (`id`,`correction_id`,`root_id`,`receipt_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`amount`,`kind`),
  KEY `sseg_root_fk` (`root_id`,`receipt_id`,`site_id`),
  KEY `sseg_header_fk` (`correction_id`,`root_id`,`receipt_id`,`site_id`,`revision`),
  KEY `sseg_component_fk` (`receipt_component_id`,`receipt_id`,`kind`),
  KEY `sseg_origin_fk` (`origin_segment_id`,`root_id`,`receipt_id`,`site_id`,`origin_revision`),
  KEY `sseg_parent_fk` (`parent_segment_id`,`root_id`,`receipt_id`,`site_id`,`parent_revision`,`origin_segment_id`),
  KEY `sseg_account_fk` (`account_id`,`customer_id`,`site_id`),
  KEY `sseg_customer_fk` (`customer_id`),
  KEY `sseg_refund_backref_fk` (`correction_refund_source_id`,`root_id`,`receipt_id`,`site_id`,`beneficiary_kind`,`beneficiary_key`,`amount`),
  CONSTRAINT `sseg_account_fk` FOREIGN KEY (`account_id`, `customer_id`, `site_id`) REFERENCES `customer_site_accounts` (`id`, `customer_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_component_fk` FOREIGN KEY (`receipt_component_id`, `receipt_id`, `kind`) REFERENCES `receipt_components` (`id`, `receipt_id`, `kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_customer_fk` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_header_fk` FOREIGN KEY (`correction_id`, `root_id`, `receipt_id`, `site_id`, `revision`) REFERENCES `settlement_corrections` (`id`, `root_id`, `receipt_id`, `site_id`, `result_source_version`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_origin_fk` FOREIGN KEY (`origin_segment_id`, `root_id`, `receipt_id`, `site_id`, `origin_revision`) REFERENCES `settlement_correction_segments` (`id`, `root_id`, `receipt_id`, `site_id`, `revision`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_parent_fk` FOREIGN KEY (`parent_segment_id`, `root_id`, `receipt_id`, `site_id`, `parent_revision`, `origin_segment_id`) REFERENCES `settlement_correction_segments` (`id`, `root_id`, `receipt_id`, `site_id`, `revision`, `origin_segment_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_refund_backref_fk` FOREIGN KEY (`correction_refund_source_id`, `root_id`, `receipt_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `amount`) REFERENCES `correction_refund_sources` (`id`, `root_id`, `receipt_id`, `site_id`, `beneficiary_kind`, `beneficiary_key`, `amount`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_root_fk` FOREIGN KEY (`root_id`, `receipt_id`, `site_id`) REFERENCES `settlement_correction_roots` (`id`, `receipt_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sseg_beneficiary_check` CHECK ((((`beneficiary_kind` = _ascii'CUSTOMER') and (`customer_id` is not null) and (`recipient_reference` is null) and (`beneficiary_key` = `customer_id`)) or ((`beneficiary_kind` = _ascii'REFERENCE') and (`customer_id` is null) and (`recipient_reference` is not null) and (char_length(trim(`recipient_reference`)) > 0) and (`beneficiary_key` = `recipient_reference`)) or ((`beneficiary_kind` = _ascii'ANONYMOUS') and (`kind` = _ascii'CURRENT_SALE') and (`customer_id` is null) and (`recipient_reference` is null) and (`beneficiary_key` = _utf8mb4'ANONYMOUS')))),
  CONSTRAINT `sseg_kind_check` CHECK ((((`kind` = _ascii'DEBT_COLLECTION') and (`customer_id` is not null) and (`account_id` is not null) and (`beneficiary_kind` = _ascii'CUSTOMER') and (`correction_refund_source_id` is null)) or ((`kind` = _ascii'CURRENT_SALE') and (`account_id` is null) and (`correction_refund_source_id` is null)) or ((`kind` = _ascii'REFUND_PAYABLE') and (`revision` > 1) and (`account_id` is null) and (`beneficiary_kind` in (_ascii'CUSTOMER',_ascii'REFERENCE')) and ((`status` = _ascii'POSTING') or (`correction_refund_source_id` is not null))))),
  CONSTRAINT `sseg_values_check` CHECK (((`amount` > 0) and (`revision` >= 1) and (`line_no` >= 1) and (`origin_revision` = 1) and (`status` in (_ascii'POSTING',_ascii'POSTED')) and (((`revision` = 1) and (`correction_id` is null) and (`receipt_component_id` is not null) and (`id` = `receipt_component_id`) and (`parent_segment_id` is null) and (`parent_revision` is null) and (`origin_segment_id` = `id`) and (`kind` in (_ascii'CURRENT_SALE',_ascii'DEBT_COLLECTION')) and (`status` = _ascii'POSTED')) or ((`revision` > 1) and (`correction_id` is not null) and (`receipt_component_id` is null) and (`parent_segment_id` is not null) and (`parent_revision` is not null) and (`parent_revision` >= 1) and (`parent_revision` < `revision`) and (`parent_segment_id` <> `id`)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_correction_segments`
--

LOCK TABLES `settlement_correction_segments` WRITE;
/*!40000 ALTER TABLE `settlement_correction_segments` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_correction_segments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_corrections`
--

DROP TABLE IF EXISTS `settlement_corrections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settlement_corrections` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `root_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `original_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `origin_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `original_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expected_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `requested_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `create_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sale_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `previous_correction_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_cash_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `rejected_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approve_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `reject_request_result_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cash_effect_session_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `kind` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_kind` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_APPROVAL',
  `source_version` int unsigned NOT NULL,
  `result_source_version` int unsigned DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `normalized_requested_changes` json NOT NULL,
  `before_manifest` json NOT NULL,
  `evidence_refs` json NOT NULL,
  `posting_manifest` json DEFAULT NULL,
  `after_manifest` json DEFAULT NULL,
  `before_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `preview_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `requested_at` datetime(6) NOT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `rejected_at` datetime(6) DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `request_reason` text NOT NULL,
  `rejection_reason` text,
  `amount_tendered_before` decimal(20,0) DEFAULT NULL,
  `amount_tendered_after` decimal(20,0) DEFAULT NULL,
  `change_before` decimal(20,0) DEFAULT NULL,
  `change_after` decimal(20,0) DEFAULT NULL,
  `retained_before` decimal(20,0) DEFAULT NULL,
  `retained_after` decimal(20,0) DEFAULT NULL,
  `current_sale_before` decimal(20,0) DEFAULT NULL,
  `current_sale_after` decimal(20,0) DEFAULT NULL,
  `debt_collection_before` decimal(20,0) DEFAULT NULL,
  `debt_collection_after` decimal(20,0) DEFAULT NULL,
  `refund_before` decimal(20,0) DEFAULT NULL,
  `refund_after` decimal(20,0) DEFAULT NULL,
  `paid_before` decimal(20,0) DEFAULT NULL,
  `paid_after` decimal(20,0) DEFAULT NULL,
  `credit_before` decimal(20,0) DEFAULT NULL,
  `credit_after` decimal(20,0) DEFAULT NULL,
  `retained_delta` decimal(20,0) DEFAULT NULL,
  `current_sale_delta` decimal(20,0) DEFAULT NULL,
  `debt_collection_delta` decimal(20,0) DEFAULT NULL,
  `refund_delta` decimal(20,0) DEFAULT NULL,
  `cash_delta` decimal(20,0) DEFAULT NULL,
  `sale_total` decimal(20,0) DEFAULT NULL,
  `projection_before` decimal(20,0) DEFAULT NULL,
  `projection_after` decimal(20,0) DEFAULT NULL,
  `cash_projection_applied` tinyint(1) NOT NULL DEFAULT '0',
  `cash_version_before` int unsigned DEFAULT NULL,
  `cash_version_after` int unsigned DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  `previous_status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  PRIMARY KEY (`id`),
  UNIQUE KEY `scorr_create_claim_unique` (`create_request_result_id`),
  UNIQUE KEY `scorr_scope_unique` (`id`,`root_id`,`receipt_id`,`site_id`),
  UNIQUE KEY `scorr_kind_scope_unique` (`id`,`site_id`,`receipt_kind`),
  UNIQUE KEY `scorr_code_unique` (`code`),
  UNIQUE KEY `scorr_approve_claim_unique` (`approve_request_result_id`),
  UNIQUE KEY `scorr_reject_claim_unique` (`reject_request_result_id`),
  UNIQUE KEY `scorr_result_scope_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`result_source_version`),
  UNIQUE KEY `scorr_posting_scope_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  UNIQUE KEY `scorr_marker_scope_unique` (`id`,`root_id`,`receipt_id`,`site_id`,`source_version`,`result_source_version`,`status`),
  UNIQUE KEY `scorr_sale_scope_unique` (`id`,`sale_id`,`site_id`),
  UNIQUE KEY `scorr_approval_scope_unique` (`id`,`site_id`,`approved_by`,`approve_request_result_id`),
  KEY `scorr_root_fk` (`root_id`,`receipt_id`,`site_id`),
  KEY `scorr_receipt_scope_fk` (`receipt_id`,`site_id`,`original_shift_id`,`origin_period_id`,`original_cash_session_id`,`receipt_kind`),
  KEY `scorr_sale_fk` (`sale_id`,`receipt_id`,`site_id`),
  KEY `scorr_expected_shift_fk` (`site_id`,`expected_shift_id`),
  KEY `scorr_posting_session_fk` (`posting_cash_session_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  KEY `scorr_effect_session_fk` (`cash_effect_session_id`,`site_id`,`posting_shift_id`,`posting_period_id`),
  KEY `scorr_requested_by_fk` (`requested_by`),
  KEY `scorr_approved_by_fk` (`approved_by`),
  KEY `scorr_rejected_by_fk` (`rejected_by`),
  KEY `scorr_previous_fk` (`previous_correction_id`,`root_id`,`source_version`,`previous_status`),
  CONSTRAINT `scorr_approved_by_fk` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_claim_0_fk` FOREIGN KEY (`create_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_claim_1_fk` FOREIGN KEY (`approve_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_claim_2_fk` FOREIGN KEY (`reject_request_result_id`) REFERENCES `request_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_effect_session_fk` FOREIGN KEY (`cash_effect_session_id`, `site_id`, `posting_shift_id`, `posting_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_expected_shift_fk` FOREIGN KEY (`site_id`, `expected_shift_id`) REFERENCES `shifts` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_posting_session_fk` FOREIGN KEY (`posting_cash_session_id`, `site_id`, `posting_shift_id`, `posting_period_id`) REFERENCES `cash_sessions` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_previous_fk` FOREIGN KEY (`previous_correction_id`, `root_id`, `source_version`, `previous_status`) REFERENCES `settlement_correction_postings` (`correction_id`, `root_id`, `result_source_version`, `correction_status`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_receipt_scope_fk` FOREIGN KEY (`receipt_id`, `site_id`, `original_shift_id`, `origin_period_id`, `original_cash_session_id`, `receipt_kind`) REFERENCES `payment_receipts` (`id`, `site_id`, `shift_id`, `business_period_id`, `cash_session_id`, `kind`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_rejected_by_fk` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_requested_by_fk` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_root_fk` FOREIGN KEY (`root_id`, `receipt_id`, `site_id`) REFERENCES `settlement_correction_roots` (`id`, `receipt_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_sale_fk` FOREIGN KEY (`sale_id`, `receipt_id`, `site_id`) REFERENCES `payment_receipts` (`sale_id`, `id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `scorr_cash_check` CHECK (((`status` not in (_ascii'POSTING',_ascii'POSTED')) or ((`cash_projection_applied` = 0) and (`cash_effect_session_id` is null) and (`cash_version_before` is null) and (`cash_version_after` is null) and (`projection_before` is null) and (`projection_after` is null)) or ((`cash_projection_applied` = 1) and (`cash_delta` <> 0) and (`cash_effect_session_id` is not null) and (`cash_effect_session_id` = `original_cash_session_id`) and (`cash_effect_session_id` = `posting_cash_session_id`) and (`original_shift_id` = `posting_shift_id`) and (`origin_period_id` = `posting_period_id`) and (`cash_version_before` is not null) and (`cash_version_before` >= 1) and (`cash_version_before` < 4294967295) and (`cash_version_after` is not null) and (`cash_version_after` = (`cash_version_before` + 1)) and (`projection_before` is not null) and (`projection_before` >= 0) and (`projection_after` is not null) and (`projection_after` >= 0) and (`projection_after` = (`projection_before` + `cash_delta`))))),
  CONSTRAINT `scorr_identity_check` CHECK (((char_length(trim(`code`)) > 0) and (char_length(trim(`request_reason`)) > 0) and (`kind` in (_ascii'AMOUNT',_ascii'CUSTOMER')) and (`receipt_kind` in (_ascii'CHECKOUT',_ascii'DEBT_COLLECTION')) and ((`kind` <> _ascii'CUSTOMER') or (`receipt_kind` = _ascii'DEBT_COLLECTION')) and (((`receipt_kind` = _ascii'CHECKOUT') and (`sale_id` is not null)) or ((`receipt_kind` = _ascii'DEBT_COLLECTION') and (`sale_id` is null))) and (`source_version` >= 1) and (`version` >= 1) and (`previous_status` = _ascii'POSTED') and (((`source_version` = 1) and (`previous_correction_id` is null)) or ((`source_version` > 1) and (`previous_correction_id` is not null))) and regexp_like(`before_fingerprint`,_ascii'^[0-9a-f]{64}$') and (json_type(`normalized_requested_changes`) = _utf8mb4'OBJECT') and (json_type(`before_manifest`) = _utf8mb4'OBJECT') and (json_type(`evidence_refs`) = _utf8mb4'ARRAY'))),
  CONSTRAINT `scorr_money_check` CHECK (((`status` not in (_ascii'POSTING',_ascii'POSTED')) or ((`amount_tendered_before` = (`change_before` + `retained_before`)) and (`amount_tendered_after` = (`change_after` + `retained_after`)) and (`retained_before` = ((`current_sale_before` + `debt_collection_before`) + `refund_before`)) and (`retained_after` = ((`current_sale_after` + `debt_collection_after`) + `refund_after`)) and (`retained_delta` = (`retained_after` - `retained_before`)) and (`current_sale_delta` = (`current_sale_after` - `current_sale_before`)) and (`debt_collection_delta` = (`debt_collection_after` - `debt_collection_before`)) and (`refund_delta` = (`refund_after` - `refund_before`)) and (`retained_delta` = ((`current_sale_delta` + `debt_collection_delta`) + `refund_delta`)) and (`cash_delta` = `retained_delta`) and (`paid_before` = `current_sale_before`) and (`paid_after` = `current_sale_after`) and (((`receipt_kind` = _ascii'CHECKOUT') and (`sale_total` is not null) and (`sale_total` >= 0) and (`sale_total` = (`paid_before` + `credit_before`)) and (`sale_total` = (`paid_after` + `credit_after`))) or ((`receipt_kind` = _ascii'DEBT_COLLECTION') and (`sale_total` is null) and (`current_sale_before` = 0) and (`current_sale_after` = 0) and (`credit_before` = 0) and (`credit_after` = 0))) and ((`kind` <> _ascii'CUSTOMER') or ((`retained_delta` = 0) and (`amount_tendered_before` = `amount_tendered_after`) and (`change_before` = `change_after`)))))),
  CONSTRAINT `scorr_phase_check` CHECK ((((`status` = _ascii'PENDING_APPROVAL') and (`approved_by` is null) and (`approved_at` is null) and (`approve_request_result_id` is null) and (`result_source_version` is null) and (`posting_shift_id` is null) and (`posting_period_id` is null) and (`posting_cash_session_id` is null) and (`posting_manifest` is null) and (`after_manifest` is null) and (`preview_fingerprint` is null) and (`posted_at` is null) and (`amount_tendered_before` is null) and (`amount_tendered_after` is null) and (`change_before` is null) and (`change_after` is null) and (`retained_before` is null) and (`retained_after` is null) and (`current_sale_before` is null) and (`current_sale_after` is null) and (`debt_collection_before` is null) and (`debt_collection_after` is null) and (`refund_before` is null) and (`refund_after` is null) and (`paid_before` is null) and (`paid_after` is null) and (`credit_before` is null) and (`credit_after` is null) and (`retained_delta` is null) and (`current_sale_delta` is null) and (`debt_collection_delta` is null) and (`refund_delta` is null) and (`cash_delta` is null) and (`sale_total` is null) and (`cash_projection_applied` = 0) and (`cash_effect_session_id` is null) and (`cash_version_before` is null) and (`cash_version_after` is null) and (`projection_before` is null) and (`projection_after` is null) and (`rejected_by` is null) and (`rejected_at` is null) and (`reject_request_result_id` is null) and (`rejection_reason` is null)) or ((`status` = _ascii'REJECTED') and (`approved_by` is null) and (`approved_at` is null) and (`approve_request_result_id` is null) and (`result_source_version` is null) and (`posting_shift_id` is null) and (`posting_period_id` is null) and (`posting_cash_session_id` is null) and (`posting_manifest` is null) and (`after_manifest` is null) and (`preview_fingerprint` is null) and (`posted_at` is null) and (`amount_tendered_before` is null) and (`amount_tendered_after` is null) and (`change_before` is null) and (`change_after` is null) and (`retained_before` is null) and (`retained_after` is null) and (`current_sale_before` is null) and (`current_sale_after` is null) and (`debt_collection_before` is null) and (`debt_collection_after` is null) and (`refund_before` is null) and (`refund_after` is null) and (`paid_before` is null) and (`paid_after` is null) and (`credit_before` is null) and (`credit_after` is null) and (`retained_delta` is null) and (`current_sale_delta` is null) and (`debt_collection_delta` is null) and (`refund_delta` is null) and (`cash_delta` is null) and (`sale_total` is null) and (`cash_projection_applied` = 0) and (`cash_effect_session_id` is null) and (`cash_version_before` is null) and (`cash_version_after` is null) and (`projection_before` is null) and (`projection_after` is null) and (`rejected_by` is not null) and (`rejected_at` is not null) and (`reject_request_result_id` is not null) and (`rejection_reason` is not null) and (char_length(trim(`rejection_reason`)) > 0)) or ((`status` = _ascii'POSTING') and (`approved_by` is not null) and (`approved_at` is not null) and (`approve_request_result_id` is not null) and (`source_version` < 4294967295) and (`result_source_version` is not null) and (`result_source_version` = (`source_version` + 1)) and (`posting_shift_id` is not null) and (`posting_period_id` is not null) and (`posting_cash_session_id` is not null) and (`posting_manifest` is not null) and (`after_manifest` is not null) and (json_type(`posting_manifest`) = _utf8mb4'OBJECT') and (json_type(`after_manifest`) = _utf8mb4'OBJECT') and (`preview_fingerprint` is not null) and regexp_like(`preview_fingerprint`,_ascii'^[0-9a-f]{64}$') and (`amount_tendered_before` is not null) and (`amount_tendered_before` >= 0) and (`amount_tendered_after` is not null) and (`amount_tendered_after` >= 0) and (`change_before` is not null) and (`change_before` >= 0) and (`change_after` is not null) and (`change_after` >= 0) and (`retained_before` is not null) and (`retained_before` >= 0) and (`retained_after` is not null) and (`retained_after` >= 0) and (`current_sale_before` is not null) and (`current_sale_before` >= 0) and (`current_sale_after` is not null) and (`current_sale_after` >= 0) and (`debt_collection_before` is not null) and (`debt_collection_before` >= 0) and (`debt_collection_after` is not null) and (`debt_collection_after` >= 0) and (`refund_before` is not null) and (`refund_before` >= 0) and (`refund_after` is not null) and (`refund_after` >= 0) and (`paid_before` is not null) and (`paid_before` >= 0) and (`paid_after` is not null) and (`paid_after` >= 0) and (`credit_before` is not null) and (`credit_before` >= 0) and (`credit_after` is not null) and (`credit_after` >= 0) and (`retained_delta` is not null) and (`current_sale_delta` is not null) and (`debt_collection_delta` is not null) and (`refund_delta` is not null) and (`cash_delta` is not null) and (`rejected_by` is null) and (`rejected_at` is null) and (`reject_request_result_id` is null) and (`rejection_reason` is null) and (`posted_at` is null)) or ((`status` = _ascii'POSTED') and (`approved_by` is not null) and (`approved_at` is not null) and (`approve_request_result_id` is not null) and (`source_version` < 4294967295) and (`result_source_version` is not null) and (`result_source_version` = (`source_version` + 1)) and (`posting_shift_id` is not null) and (`posting_period_id` is not null) and (`posting_cash_session_id` is not null) and (`posting_manifest` is not null) and (`after_manifest` is not null) and (json_type(`posting_manifest`) = _utf8mb4'OBJECT') and (json_type(`after_manifest`) = _utf8mb4'OBJECT') and (`preview_fingerprint` is not null) and regexp_like(`preview_fingerprint`,_ascii'^[0-9a-f]{64}$') and (`amount_tendered_before` is not null) and (`amount_tendered_before` >= 0) and (`amount_tendered_after` is not null) and (`amount_tendered_after` >= 0) and (`change_before` is not null) and (`change_before` >= 0) and (`change_after` is not null) and (`change_after` >= 0) and (`retained_before` is not null) and (`retained_before` >= 0) and (`retained_after` is not null) and (`retained_after` >= 0) and (`current_sale_before` is not null) and (`current_sale_before` >= 0) and (`current_sale_after` is not null) and (`current_sale_after` >= 0) and (`debt_collection_before` is not null) and (`debt_collection_before` >= 0) and (`debt_collection_after` is not null) and (`debt_collection_after` >= 0) and (`refund_before` is not null) and (`refund_before` >= 0) and (`refund_after` is not null) and (`refund_after` >= 0) and (`paid_before` is not null) and (`paid_before` >= 0) and (`paid_after` is not null) and (`paid_after` >= 0) and (`credit_before` is not null) and (`credit_before` >= 0) and (`credit_after` is not null) and (`credit_after` >= 0) and (`retained_delta` is not null) and (`current_sale_delta` is not null) and (`debt_collection_delta` is not null) and (`refund_delta` is not null) and (`cash_delta` is not null) and (`rejected_by` is null) and (`rejected_at` is null) and (`reject_request_result_id` is null) and (`rejection_reason` is null) and (`posted_at` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_corrections`
--

LOCK TABLES `settlement_corrections` WRITE;
/*!40000 ALTER TABLE `settlement_corrections` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_corrections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shift_close_cost_lots`
--

DROP TABLE IF EXISTS `shift_close_cost_lots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shift_close_cost_lots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_close_snapshot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cost_status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cost_version_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cost_version_number` int unsigned DEFAULT NULL,
  `cost_recorded_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `close_cost_lots_snapshot_lot_unique` (`shift_close_snapshot_id`,`lot_id`),
  KEY `close_cost_lots_version_foreign` (`lot_id`,`cost_version_id`),
  CONSTRAINT `close_cost_lots_version_foreign` FOREIGN KEY (`lot_id`, `cost_version_id`) REFERENCES `lot_cost_versions` (`lot_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shift_close_cost_lots_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shift_close_cost_lots_shift_close_snapshot_id_foreign` FOREIGN KEY (`shift_close_snapshot_id`) REFERENCES `shift_close_snapshots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `close_cost_lots_status_check` CHECK ((((`cost_status` = _utf8mb4'PENDING') and (`cost_version_id` is null) and (`cost_version_number` is null) and (`cost_recorded_at` is null)) or ((`cost_status` = _utf8mb4'KNOWN') and (`cost_version_id` is not null) and (`cost_version_number` is not null) and (`cost_version_number` >= 1) and (`cost_recorded_at` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shift_close_cost_lots`
--

LOCK TABLES `shift_close_cost_lots` WRITE;
/*!40000 ALTER TABLE `shift_close_cost_lots` DISABLE KEYS */;
/*!40000 ALTER TABLE `shift_close_cost_lots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shift_close_snapshots`
--

DROP TABLE IF EXISTS `shift_close_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shift_close_snapshots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_version` int unsigned NOT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `closed_at` datetime(6) NOT NULL,
  `cutoff_at` datetime(6) NOT NULL,
  `cost_snapshot_at` datetime(6) NOT NULL,
  `cutoff_total_qty` decimal(18,3) NOT NULL,
  `cutoff_sales_qty` decimal(18,3) NOT NULL,
  `actual_total_qty` decimal(18,3) NOT NULL,
  `new_waste_total_qty` decimal(18,3) NOT NULL,
  `adjustment_total_qty` decimal(18,3) NOT NULL,
  `cutoff_sales_amount` decimal(20,0) NOT NULL,
  `book_rows` json NOT NULL,
  `actual_rows` json NOT NULL,
  `cutoff_totals` json NOT NULL,
  `source_manifest` json NOT NULL,
  `close_event_ids` json NOT NULL,
  `snapshot_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `physical_lots` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `close_snapshots_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `shift_close_snapshots_shift_id_unique` (`shift_id`),
  UNIQUE KEY `shift_close_snapshots_stock_count_id_unique` (`stock_count_id`),
  UNIQUE KEY `close_snapshots_financial_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `m11_u001` (`id`,`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `close_snapshots_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `shift_close_snapshots_closed_by_foreign` (`closed_by`),
  KEY `close_snapshots_count_scope_foreign` (`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `close_snapshots_count_scope_foreign` FOREIGN KEY (`stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `stock_counts` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `close_snapshots_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shift_close_snapshots_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `close_snapshots_fingerprint_check` CHECK (regexp_like(`snapshot_fingerprint`,_ascii'^[0-9a-f]{64}$')),
  CONSTRAINT `close_snapshots_values_check` CHECK (((`version` = 1) and (`stock_count_version` >= 1) and (`cutoff_total_qty` >= 0) and (`cutoff_sales_qty` >= 0) and (`cutoff_sales_amount` >= 0) and (`actual_total_qty` >= 0) and (`new_waste_total_qty` >= 0) and (`actual_total_qty` = ((`cutoff_total_qty` - `new_waste_total_qty`) + `adjustment_total_qty`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shift_close_snapshots`
--

LOCK TABLES `shift_close_snapshots` WRITE;
/*!40000 ALTER TABLE `shift_close_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `shift_close_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shifts`
--

DROP TABLE IF EXISTS `shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shifts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `operating_mode` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'STOCK_ONLY',
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'OPEN',
  `responsible_user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opened_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `opened_at` datetime(6) NOT NULL,
  `closed_at` datetime(6) DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `active_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`status` in (_ascii'OPEN',_ascii'COUNTING')) then `site_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `shifts_site_period_unique` (`site_id`,`business_period_id`),
  UNIQUE KEY `shifts_site_id_unique` (`site_id`,`id`),
  UNIQUE KEY `shifts_site_id_period_unique` (`site_id`,`id`,`business_period_id`),
  UNIQUE KEY `shifts_cash_mode_scope_unique` (`site_id`,`id`,`business_period_id`,`operating_mode`),
  UNIQUE KEY `shifts_active_site_id_unique` (`active_site_id`),
  KEY `shifts_responsible_user_id_foreign` (`responsible_user_id`),
  KEY `shifts_opened_by_foreign` (`opened_by`),
  KEY `shifts_closed_by_foreign` (`closed_by`),
  KEY `shifts_period_site_foreign` (`business_period_id`,`site_id`),
  CONSTRAINT `shifts_business_period_id_foreign` FOREIGN KEY (`business_period_id`) REFERENCES `business_periods` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_opened_by_foreign` FOREIGN KEY (`opened_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_period_site_foreign` FOREIGN KEY (`business_period_id`, `site_id`) REFERENCES `business_period_sites` (`business_period_id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_responsible_user_id_foreign` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shifts_closed_check` CHECK ((((`status` = _ascii'CLOSED') and (`closed_at` is not null) and (`closed_by` is not null) and (`closed_at` >= `opened_at`)) or ((`status` <> _ascii'CLOSED') and (`closed_at` is null) and (`closed_by` is null)))),
  CONSTRAINT `shifts_mode_check` CHECK ((`operating_mode` in (_ascii'STOCK_ONLY',_ascii'STOCK_AND_CASH'))),
  CONSTRAINT `shifts_status_check` CHECK ((`status` in (_ascii'OPEN',_ascii'COUNTING',_ascii'CLOSED'))),
  CONSTRAINT `shifts_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shifts`
--

LOCK TABLES `shifts` WRITE;
/*!40000 ALTER TABLE `shifts` DISABLE KEYS */;
/*!40000 ALTER TABLE `shifts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_payment_settings`
--

DROP TABLE IF EXISTS `site_payment_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `site_payment_settings` (
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT '0',
  `cutover_batch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activation_epoch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `activated_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `activated_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`site_id`),
  KEY `site_payment_settings_activated_by_fk` (`activated_by`),
  KEY `payment_settings_epoch_fk` (`cutover_batch_id`,`site_id`,`activation_epoch_id`),
  CONSTRAINT `payment_settings_batch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `payment_settings_epoch_fk` FOREIGN KEY (`cutover_batch_id`, `site_id`, `activation_epoch_id`) REFERENCES `receivable_cutover_batches` (`id`, `site_id`, `activation_epoch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `site_payment_settings_activated_by_fk` FOREIGN KEY (`activated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `site_payment_settings_site_id_fk` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `payment_settings_state_check` CHECK (((`version` >= 1) and (`enabled` in (0,1)) and (((`enabled` = 1) and (`cutover_batch_id` is not null) and (`activation_epoch_id` is not null) and (`activated_by` is not null) and (`activated_at` is not null)) or ((`enabled` = 0) and (`activation_epoch_id` is null) and (`activated_by` is null) and (`activated_at` is null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_payment_settings`
--

LOCK TABLES `site_payment_settings` WRITE;
/*!40000 ALTER TABLE `site_payment_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `site_payment_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sites`
--

DROP TABLE IF EXISTS `sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sites` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(160) NOT NULL,
  `location_note` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `opening_status` enum('NOT_READY','OPENING_IN_PROGRESS','READY_TO_OPERATE') NOT NULL DEFAULT 'NOT_READY',
  `ready_at` datetime(6) DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sites_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sites`
--

LOCK TABLES `sites` WRITE;
/*!40000 ALTER TABLE `sites` DISABLE KEYS */;
INSERT INTO `sites` VALUES ('01a2354c-d5a7-72ac-8514-650d94379ff9','D01','Điểm 1',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.253136',3,'2026-12-02 05:49:17.607215','2026-12-02 06:38:22.253227'),('01a2354c-d5a8-73c2-a1cd-01663e33eda7','D02','Điểm 2',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.285697',3,'2026-12-02 05:49:17.608319','2026-12-02 06:38:22.285796'),('01a2354c-d5ab-7497-ad0b-808eeae5c2e2','D03','Điểm 3',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.311677',3,'2026-12-02 05:49:17.611339','2026-12-02 06:38:22.311769'),('01a2354c-d5ac-70e1-b4e4-93691cae6a16','D04','Điểm 4',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.342481',3,'2026-12-02 05:49:17.612074','2026-12-02 06:38:22.342556');
/*!40000 ALTER TABLE `sites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_balances`
--

DROP TABLE IF EXISTS `stock_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_balances` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `condition` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_balances_location_lot_condition_unique` (`location_id`,`lot_id`,`condition`),
  UNIQUE KEY `stock_balances_count_identity_unique` (`id`,`location_id`,`lot_id`,`condition`),
  KEY `stock_balances_lot_id_foreign` (`lot_id`),
  CONSTRAINT `stock_balances_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `stock_locations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_balances_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_balances_condition_check` CHECK ((`condition` in (_ascii'SELLABLE',_ascii'HOLD'))),
  CONSTRAINT `stock_balances_qty_check` CHECK (((`qty` >= 0) and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_balances`
--

LOCK TABLES `stock_balances` WRITE;
/*!40000 ALTER TABLE `stock_balances` DISABLE KEYS */;
INSERT INTO `stock_balances` VALUES ('01a23579-c42c-77ef-b8c2-44977c81a592','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,1,'2026-12-02 06:38:22.252521','2026-12-02 06:38:22.252521'),('01a23579-c42c-7e62-b8c2-44977cf6e0c1','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,1,'2026-12-02 06:38:22.252912','2026-12-02 06:38:22.252912'),('01a23579-c44d-7235-b45d-ca8005c3e744','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,1,'2026-12-02 06:38:22.285156','2026-12-02 06:38:22.285156'),('01a23579-c44d-76ed-b45d-ca80067bcaa7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,1,'2026-12-02 06:38:22.285445','2026-12-02 06:38:22.285445'),('01a23579-c486-73d7-ad44-9f140e80e361','01a23579-c47d-790a-9e12-a8dd6d927317','01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,1,'2026-12-02 06:38:22.342258','2026-12-02 06:38:22.342258');
/*!40000 ALTER TABLE `stock_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_condition_change_lines`
--

DROP TABLE IF EXISTS `stock_condition_change_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_condition_change_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_condition_change_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `from_before_qty` decimal(18,3) NOT NULL,
  `from_after_qty` decimal(18,3) NOT NULL,
  `to_before_qty` decimal(18,3) NOT NULL,
  `to_after_qty` decimal(18,3) NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `condition_lines_line_number_unique` (`stock_condition_change_id`,`line_no`),
  UNIQUE KEY `condition_lines_lot_condition_unique` (`stock_condition_change_id`,`lot_id`),
  KEY `condition_lines_parent_site_foreign` (`stock_condition_change_id`,`site_id`),
  KEY `condition_lines_location_foreign` (`site_id`,`location_id`),
  KEY `condition_lines_lot_product_foreign` (`lot_id`,`product_id`),
  CONSTRAINT `condition_lines_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `condition_lines_lot_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `condition_lines_parent_site_foreign` FOREIGN KEY (`stock_condition_change_id`, `site_id`) REFERENCES `stock_condition_changes` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `condition_lines_number_check` CHECK ((`line_no` >= 1)),
  CONSTRAINT `condition_lines_qty_check` CHECK (((`qty` > 0) and (`from_before_qty` >= 0) and (`from_after_qty` >= 0) and (`to_before_qty` >= 0) and (`to_after_qty` >= 0) and (`from_after_qty` = (`from_before_qty` - `qty`)) and (`to_after_qty` = (`to_before_qty` + `qty`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_condition_change_lines`
--

LOCK TABLES `stock_condition_change_lines` WRITE;
/*!40000 ALTER TABLE `stock_condition_change_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_condition_change_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_condition_changes`
--

DROP TABLE IF EXISTS `stock_condition_changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_condition_changes` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `from_condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `to_condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `total_qty` decimal(18,3) NOT NULL,
  `attachment_ids` json NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_condition_changes_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `stock_condition_changes_code_unique` (`code`),
  KEY `stock_condition_changes_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `stock_condition_changes_created_by_foreign` (`created_by`),
  KEY `stock_condition_changes_posted_by_foreign` (`posted_by`),
  KEY `stock_condition_changes_site_id_posted_at_id_index` (`site_id`,`posted_at`,`id`),
  CONSTRAINT `stock_condition_changes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_condition_changes_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_condition_changes_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `condition_changes_values_check` CHECK (((`from_condition` in (_ascii'SELLABLE',_ascii'HOLD')) and (`to_condition` in (_ascii'SELLABLE',_ascii'HOLD')) and (`from_condition` <> `to_condition`) and (`total_qty` > 0) and (char_length(trim(`reason`)) > 0))),
  CONSTRAINT `stock_condition_changes_posted_check` CHECK (((`status` = _utf8mb4'POSTED') and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_condition_changes`
--

LOCK TABLES `stock_condition_changes` WRITE;
/*!40000 ALTER TABLE `stock_condition_changes` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_condition_changes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_count_lines`
--

DROP TABLE IF EXISTS `stock_count_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_count_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `book_qty` decimal(18,3) NOT NULL,
  `book_balance_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `book_balance_version` int unsigned DEFAULT NULL,
  `actual_qty` decimal(18,3) DEFAULT NULL,
  `new_waste_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `expected_qty` decimal(18,3) GENERATED ALWAYS AS ((`book_qty` - `new_waste_qty`)) STORED,
  `adjustment_qty` decimal(18,3) GENERATED ALWAYS AS ((case when (`actual_qty` is null) then NULL else (`actual_qty` - (`book_qty` - `new_waste_qty`)) end)) STORED,
  `waste_reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `adjustment_reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `verification_note` varchar(2000) DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `count_lines_line_number_unique` (`stock_count_id`,`line_no`),
  UNIQUE KEY `count_lines_lot_condition_unique` (`stock_count_id`,`lot_id`,`condition`),
  UNIQUE KEY `count_lines_source_identity_unique` (`id`,`stock_count_id`,`site_id`,`location_id`,`lot_id`,`condition`),
  KEY `count_lines_parent_site_foreign` (`stock_count_id`,`site_id`),
  KEY `count_lines_location_foreign` (`site_id`,`location_id`),
  KEY `count_lines_lot_product_foreign` (`lot_id`,`product_id`),
  KEY `stock_count_lines_waste_reason_id_foreign` (`waste_reason_id`),
  KEY `stock_count_lines_adjustment_reason_id_foreign` (`adjustment_reason_id`),
  KEY `count_lines_book_balance_foreign` (`book_balance_id`,`location_id`,`lot_id`,`condition`),
  CONSTRAINT `count_lines_book_balance_foreign` FOREIGN KEY (`book_balance_id`, `location_id`, `lot_id`, `condition`) REFERENCES `stock_balances` (`id`, `location_id`, `lot_id`, `condition`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `count_lines_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `count_lines_lot_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `count_lines_parent_site_foreign` FOREIGN KEY (`stock_count_id`, `site_id`) REFERENCES `stock_counts` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_count_lines_adjustment_reason_id_foreign` FOREIGN KEY (`adjustment_reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_count_lines_waste_reason_id_foreign` FOREIGN KEY (`waste_reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `count_lines_balance_check` CHECK ((((`book_balance_id` is null) and (`book_balance_version` is null) and (`book_qty` = 0)) or ((`book_balance_id` is not null) and (`book_balance_version` is not null) and (`book_balance_version` >= 1)))),
  CONSTRAINT `count_lines_positive_check` CHECK (((`adjustment_qty` is null) or (`adjustment_qty` <= 0) or ((`verification_note` is not null) and (char_length(trim(`verification_note`)) > 0)))),
  CONSTRAINT `count_lines_reason_check` CHECK ((((`new_waste_qty` = 0) or (`waste_reason_id` is not null)) and ((`adjustment_qty` is null) or (`adjustment_qty` = 0) or (`adjustment_reason_id` is not null)))),
  CONSTRAINT `count_lines_values_check` CHECK (((`book_qty` >= 0) and ((`actual_qty` is null) or (`actual_qty` >= 0)) and (`new_waste_qty` >= 0) and (`new_waste_qty` <= `book_qty`))),
  CONSTRAINT `stock_count_lines_identity_check` CHECK (((`line_no` >= 1) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_count_lines`
--

LOCK TABLES `stock_count_lines` WRITE;
/*!40000 ALTER TABLE `stock_count_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_count_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_count_physical_lots`
--

DROP TABLE IF EXISTS `stock_count_physical_lots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_count_physical_lots` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `excluded_qty` decimal(18,3) NOT NULL,
  `observation_manifest` json NOT NULL,
  `physical_qty` decimal(18,3) DEFAULT NULL,
  `separation_confirmed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_count_physical_lots_count_lot_unique` (`stock_count_id`,`lot_id`),
  KEY `stock_count_physical_lots_lot_id_foreign` (`lot_id`),
  KEY `stock_count_physical_lots_scope_foreign` (`stock_count_id`,`site_id`),
  CONSTRAINT `stock_count_physical_lots_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_count_physical_lots_scope_foreign` FOREIGN KEY (`stock_count_id`, `site_id`) REFERENCES `stock_counts` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_count_physical_lots_qty_check` CHECK (((`excluded_qty` > 0) and ((`physical_qty` is null) or (`physical_qty` >= `excluded_qty`)) and ((`separation_confirmed` = 0) or (`physical_qty` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_count_physical_lots`
--

LOCK TABLES `stock_count_physical_lots` WRITE;
/*!40000 ALTER TABLE `stock_count_physical_lots` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_count_physical_lots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_counts`
--

DROP TABLE IF EXISTS `stock_counts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_counts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `started_at` datetime(6) NOT NULL,
  `cutoff_at` datetime(6) NOT NULL,
  `source_manifest` json NOT NULL,
  `cutoff_totals` json NOT NULL,
  `cutoff_total_qty` decimal(18,3) NOT NULL,
  `cutoff_sales_qty` decimal(18,3) NOT NULL,
  `cutoff_sales_amount` decimal(20,0) NOT NULL,
  `cutoff_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attachment_ids` json NOT NULL,
  `submitted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `submitted_at` datetime(6) DEFAULT NULL,
  `approved_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `posting_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posting_at` datetime(6) DEFAULT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `posted_at` datetime(6) DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `returned_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `returned_at` datetime(6) DEFAULT NULL,
  `approved_version` int unsigned DEFAULT NULL,
  `approved_fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancel_reason` varchar(2000) DEFAULT NULL,
  `return_reason` varchar(2000) DEFAULT NULL,
  `notes` text,
  `active_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`status` in (_ascii'DRAFT',_ascii'SUBMITTED',_ascii'APPROVED',_ascii'POSTING')) then `shift_id` else NULL end)) STORED,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_counts_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `stock_counts_full_scope_unique` (`id`,`site_id`,`shift_id`,`business_period_id`),
  UNIQUE KEY `stock_counts_code_unique` (`code`),
  UNIQUE KEY `stock_counts_physical_scope_unique` (`id`,`site_id`),
  UNIQUE KEY `stock_counts_active_shift_id_unique` (`active_shift_id`),
  KEY `stock_counts_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `stock_counts_created_by_foreign` (`created_by`),
  KEY `stock_counts_submitted_by_foreign` (`submitted_by`),
  KEY `stock_counts_approved_by_foreign` (`approved_by`),
  KEY `stock_counts_posting_by_foreign` (`posting_by`),
  KEY `stock_counts_posted_by_foreign` (`posted_by`),
  KEY `stock_counts_cancelled_by_foreign` (`cancelled_by`),
  KEY `stock_counts_returned_by_foreign` (`returned_by`),
  KEY `stock_counts_site_id_started_at_id_index` (`site_id`,`started_at`,`id`),
  CONSTRAINT `stock_counts_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_posting_by_foreign` FOREIGN KEY (`posting_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_returned_by_foreign` FOREIGN KEY (`returned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_counts_approved_check` CHECK ((((`approved_version` is null) and (`approved_by` is null) and (`approved_at` is null) and (`approved_fingerprint` is null)) or ((`approved_version` is not null) and (`approved_version` >= 1) and (`approved_by` is not null) and (`approved_at` is not null) and (`approved_fingerprint` is not null)))),
  CONSTRAINT `stock_counts_cancelled_pair_check` CHECK ((((`cancelled_by` is null) and (`cancelled_at` is null)) or ((`cancelled_by` is not null) and (`cancelled_at` is not null)))),
  CONSTRAINT `stock_counts_fingerprint_check` CHECK ((regexp_like(`cutoff_fingerprint`,_ascii'^[0-9a-f]{64}$') and ((`approved_fingerprint` is null) or regexp_like(`approved_fingerprint`,_ascii'^[0-9a-f]{64}$')))),
  CONSTRAINT `stock_counts_posted_pair_check` CHECK ((((`posted_by` is null) and (`posted_at` is null)) or ((`posted_by` is not null) and (`posted_at` is not null)))),
  CONSTRAINT `stock_counts_posting_pair_check` CHECK ((((`posting_by` is null) and (`posting_at` is null)) or ((`posting_by` is not null) and (`posting_at` is not null)))),
  CONSTRAINT `stock_counts_returned_pair_check` CHECK ((((`returned_by` is null) and (`returned_at` is null)) or ((`returned_by` is not null) and (`returned_at` is not null)))),
  CONSTRAINT `stock_counts_status_check` CHECK ((`status` in (_ascii'DRAFT',_ascii'SUBMITTED',_ascii'APPROVED',_ascii'POSTING',_ascii'POSTED',_ascii'CANCELLED'))),
  CONSTRAINT `stock_counts_submitted_pair_check` CHECK ((((`submitted_by` is null) and (`submitted_at` is null)) or ((`submitted_by` is not null) and (`submitted_at` is not null)))),
  CONSTRAINT `stock_counts_values_check` CHECK (((`version` >= 1) and (`cutoff_total_qty` >= 0) and (`cutoff_sales_qty` >= 0) and (`cutoff_sales_amount` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_counts`
--

LOCK TABLES `stock_counts` WRITE;
/*!40000 ALTER TABLE `stock_counts` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_counts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_events`
--

DROP TABLE IF EXISTS `stock_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_events` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_document_type` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_document_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `idempotency_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_events_source_unique` (`type`,`source_document_type`,`source_document_id`),
  UNIQUE KEY `stock_events_id_type_unique` (`id`,`type`),
  UNIQUE KEY `stock_events_idempotency_key_unique` (`idempotency_key`),
  KEY `stock_events_actor_id_foreign` (`actor_id`),
  KEY `stock_events_posted_at_id_index` (`posted_at`,`id`),
  CONSTRAINT `stock_events_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_events_type_check` CHECK (((char_length(`type`) > 0) and (char_length(`source_document_type`) > 0) and (char_length(`idempotency_key`) = 64)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_events`
--

LOCK TABLES `stock_events` WRITE;
/*!40000 ALTER TABLE `stock_events` DISABLE KEYS */;
INSERT INTO `stock_events` VALUES ('01a23579-c429-77f7-8efb-347a41bf8a74','OPENING','OPENING','01a23579-c3ff-75a1-9857-e4dac31a8ce5','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.249360','f9d2900468e4d933a06f63c69674ca3fba57055c73c951419026fe175b04fd0d','2026-12-02 06:38:22.249526','2026-12-02 06:38:22.249526'),('01a23579-c44c-7083-9210-700e39463c47','OPENING','OPENING','01a23579-c435-7f2f-be25-91d52ba7959a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.283933','bc93ab4146307bb359792635e7e77652d0026a3313dbcab6554a33c613def02e','2026-12-02 06:38:22.284056','2026-12-02 06:38:22.284056'),('01a23579-c467-74f5-a861-49d70eaf8b24','OPENING','OPENING','01a23579-c455-72a7-bbba-b75e7aee259a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.311112','fbc1f3699281024628e5a445bfbac0fa94d2819c367f7eedff23a1589d8d4a84','2026-12-02 06:38:22.311353','2026-12-02 06:38:22.311353'),('01a23579-c485-7897-8896-9c9dbfc11e46','OPENING','OPENING','01a23579-c475-76c4-a936-c6b6ce39be77','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.341443','8642001e49d066655acb4a41914cc0d5cdcc66767763d6d03f9cebed88c9e9dc','2026-12-02 06:38:22.341559','2026-12-02 06:38:22.341559');
/*!40000 ALTER TABLE `stock_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_locations`
--

DROP TABLE IF EXISTS `stock_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_locations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SITE',
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_locations_id_type_unique` (`id`,`type`),
  UNIQUE KEY `stock_locations_site_unique` (`site_id`),
  UNIQUE KEY `stock_locations_site_id_unique` (`site_id`,`id`),
  UNIQUE KEY `stock_locations_transfer_unique` (`transfer_id`),
  CONSTRAINT `stock_locations_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_locations_transfer_foreign` FOREIGN KEY (`transfer_id`) REFERENCES `transfers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_locations_type_check` CHECK ((((`type` = _utf8mb4'SITE') and (`site_id` is not null) and (`transfer_id` is null)) or ((`type` = _utf8mb4'TRANSIT') and (`site_id` is null) and (`transfer_id` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_locations`
--

LOCK TABLES `stock_locations` WRITE;
/*!40000 ALTER TABLE `stock_locations` DISABLE KEYS */;
INSERT INTO `stock_locations` VALUES ('01a23579-c415-7a8b-82b2-0f30126f6ce2','SITE','01a2354c-d5a7-72ac-8514-650d94379ff9','2026-12-02 06:38:22.229704','2026-12-02 06:38:22.229704',NULL),('01a23579-c43e-7f02-bbce-f02daf41552b','SITE','01a2354c-d5a8-73c2-a1cd-01663e33eda7','2026-12-02 06:38:22.270962','2026-12-02 06:38:22.270962',NULL),('01a23579-c45d-7039-9f6c-7cb74dae6bec','SITE','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','2026-12-02 06:38:22.301045','2026-12-02 06:38:22.301045',NULL),('01a23579-c47d-790a-9e12-a8dd6d927317','SITE','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2026-12-02 06:38:22.333594','2026-12-02 06:38:22.333594',NULL);
/*!40000 ALTER TABLE `stock_locations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_movements`
--

DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_type` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `condition` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty_delta` decimal(18,3) NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `location_type` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SITE',
  `site_location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`location_type` = _ascii'SITE') then `location_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_movements_event_line_unique` (`event_id`,`line_no`),
  UNIQUE KEY `stock_movements_valuation_lot_unique` (`id`,`lot_id`),
  KEY `stock_movements_lot_id_foreign` (`lot_id`),
  KEY `stock_movements_event_foreign` (`event_id`,`event_type`),
  KEY `stock_movements_site_shift_period_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `stock_movements_ledger_index` (`location_id`,`lot_id`,`condition`,`id`),
  KEY `stock_movements_location_type_foreign` (`location_id`,`location_type`),
  KEY `stock_movements_site_location_foreign` (`site_id`,`site_location_id`),
  CONSTRAINT `stock_movements_event_foreign` FOREIGN KEY (`event_id`, `event_type`) REFERENCES `stock_events` (`id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_location_type_foreign` FOREIGN KEY (`location_id`, `location_type`) REFERENCES `stock_locations` (`id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_location_foreign` FOREIGN KEY (`site_id`, `site_location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_shift_period_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_condition_check` CHECK ((`condition` in (_ascii'SELLABLE',_ascii'HOLD'))),
  CONSTRAINT `stock_movements_qty_check` CHECK (((`qty_delta` <> 0) and (`line_no` >= 1))),
  CONSTRAINT `stock_movements_shift_check` CHECK ((((`event_type` = _ascii'OPENING') and (`shift_id` is null) and (`business_period_id` is null)) or ((`event_type` <> _ascii'OPENING') and (`shift_id` is not null) and (`business_period_id` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_movements`
--

LOCK TABLES `stock_movements` WRITE;
/*!40000 ALTER TABLE `stock_movements` DISABLE KEYS */;
INSERT INTO `stock_movements` (`id`, `event_id`, `event_type`, `line_no`, `site_id`, `location_id`, `lot_id`, `condition`, `qty_delta`, `shift_id`, `business_period_id`, `created_at`, `updated_at`, `location_type`) VALUES ('01a23579-c42a-7b0a-8c2a-17d7da2e31d2','01a23579-c429-77f7-8efb-347a41bf8a74','OPENING',1,'01a2354c-d5a7-72ac-8514-650d94379ff9','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,NULL,NULL,'2026-12-02 06:38:22.250718','2026-12-02 06:38:22.250718','SITE'),('01a23579-c42c-71ca-b8c2-44977c5e2d5f','01a23579-c429-77f7-8efb-347a41bf8a74','OPENING',2,'01a2354c-d5a7-72ac-8514-650d94379ff9','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,NULL,NULL,'2026-12-02 06:38:22.252140','2026-12-02 06:38:22.252140','SITE'),('01a23579-c44c-767a-9210-700e3970665c','01a23579-c44c-7083-9210-700e39463c47','OPENING',1,'01a2354c-d5a8-73c2-a1cd-01663e33eda7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,NULL,NULL,'2026-12-02 06:38:22.284420','2026-12-02 06:38:22.284420','SITE'),('01a23579-c44c-7cd9-9210-700e397c2a81','01a23579-c44c-7083-9210-700e39463c47','OPENING',2,'01a2354c-d5a8-73c2-a1cd-01663e33eda7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,NULL,NULL,'2026-12-02 06:38:22.284819','2026-12-02 06:38:22.284819','SITE'),('01a23579-c485-7e35-8896-9c9dc02e3fc2','01a23579-c485-7897-8896-9c9dbfc11e46','OPENING',1,'01a2354c-d5ac-70e1-b4e4-93691cae6a16','01a23579-c47d-790a-9e12-a8dd6d927317','01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,NULL,NULL,'2026-12-02 06:38:22.341902','2026-12-02 06:38:22.341902','SITE');
/*!40000 ALTER TABLE `stock_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppliers` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(200) NOT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `notes` text,
  `contact` varchar(200) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `suppliers_code_unique` (`code`),
  KEY `suppliers_is_active_name_index` (`is_active`,`name`),
  CONSTRAINT `suppliers_version_positive` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suppliers`
--

LOCK TABLES `suppliers` WRITE;
/*!40000 ALTER TABLE `suppliers` DISABLE KEYS */;
INSERT INTO `suppliers` VALUES ('01a2354c-e103-7bef-a870-f68a8e1e99d1','DEMO_NCC','Nhà cung cấp thử','0900000001',NULL,'Dữ liệu mẫu để kiểm tra CRM.',NULL,1,1,'2026-12-02 05:49:20.515774','2026-12-02 05:49:20.515774');
/*!40000 ALTER TABLE `suppliers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_compensation_confirmations`
--

DROP TABLE IF EXISTS `transfer_compensation_confirmations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_compensation_confirmations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `compensation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `endpoint` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `plan_version` int unsigned NOT NULL,
  `sequence` int unsigned NOT NULL,
  `basis_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmed_at` datetime(6) NOT NULL,
  `proof_note` text NOT NULL,
  `source_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`endpoint` = _ascii'SOURCE') then `site_id` else NULL end)) STORED,
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`endpoint` = _ascii'DESTINATION') then `site_id` else NULL end)) STORED,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_confirmations_sequence_unique` (`compensation_id`,`endpoint`,`sequence`),
  UNIQUE KEY `comp_confirmations_endpoint_unique` (`id`,`compensation_id`,`endpoint`),
  UNIQUE KEY `comp_confirmations_actor_unique` (`id`,`compensation_id`,`endpoint`,`confirmed_by`),
  KEY `transfer_compensation_confirmations_confirmed_by_foreign` (`confirmed_by`),
  KEY `comp_confirmations_source_foreign` (`compensation_id`,`source_site_id`),
  KEY `comp_confirmations_destination_foreign` (`compensation_id`,`destination_site_id`),
  CONSTRAINT `comp_confirmations_destination_foreign` FOREIGN KEY (`compensation_id`, `destination_site_id`) REFERENCES `transfer_compensations` (`id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_confirmations_header_foreign` FOREIGN KEY (`compensation_id`) REFERENCES `transfer_compensations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_confirmations_source_foreign` FOREIGN KEY (`compensation_id`, `source_site_id`) REFERENCES `transfer_compensations` (`id`, `source_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensation_confirmations_confirmed_by_foreign` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_confirmations_values_check` CHECK (((`endpoint` in (_utf8mb4'SOURCE',_utf8mb4'DESTINATION')) and (`plan_version` >= 1) and (`sequence` >= 1) and regexp_like(`basis_fingerprint`,_utf8mb4'^[a-f0-9]{64}$') and (char_length(trim(`proof_note`)) > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_compensation_confirmations`
--

LOCK TABLES `transfer_compensation_confirmations` WRITE;
/*!40000 ALTER TABLE `transfer_compensation_confirmations` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_compensation_confirmations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_compensation_postings`
--

DROP TABLE IF EXISTS `transfer_compensation_postings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_compensation_postings` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `compensation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stage` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `source_confirmation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `destination_confirmation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `source_endpoint` varchar(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'SOURCE') STORED,
  `destination_endpoint` varchar(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'DESTINATION') STORED,
  `source_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` in (_ascii'COUNT_CORRECTION',_ascii'SUPPLEMENT_DISPATCH')) then `site_id` else NULL end)) STORED,
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` = _ascii'SUPPLEMENT_RECEIPT') then `site_id` else NULL end)) STORED,
  `receipt_condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` = _ascii'SUPPLEMENT_RECEIPT') then `condition` else NULL end)) STORED,
  `required_mode` varchar(24) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` = _ascii'COUNT_CORRECTION') then _utf8mb4'COUNT_CORRECTION' else NULL end)) STORED,
  `posting_confirmation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` = _ascii'SUPPLEMENT_RECEIPT') then `destination_confirmation_id` else `source_confirmation_id` end)) STORED,
  `posting_endpoint` varchar(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`stage` = _ascii'SUPPLEMENT_RECEIPT') then _utf8mb4'DESTINATION' else _utf8mb4'SOURCE' end)) STORED,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_postings_stage_unique` (`compensation_id`,`stage`),
  UNIQUE KEY `comp_postings_code_unique` (`code`),
  KEY `transfer_compensation_postings_created_by_foreign` (`created_by`),
  KEY `transfer_compensation_postings_posted_by_foreign` (`posted_by`),
  KEY `comp_postings_source_foreign` (`compensation_id`,`transfer_id`,`source_site_id`),
  KEY `comp_postings_destination_foreign` (`compensation_id`,`transfer_id`,`destination_site_id`),
  KEY `comp_postings_quantity_foreign` (`compensation_id`,`qty`),
  KEY `comp_postings_condition_foreign` (`compensation_id`,`receipt_condition`),
  KEY `comp_postings_mode_foreign` (`compensation_id`,`required_mode`),
  KEY `comp_postings_source_confirmation_foreign` (`source_confirmation_id`,`compensation_id`,`source_endpoint`),
  KEY `comp_postings_destination_confirmation_foreign` (`destination_confirmation_id`,`compensation_id`,`destination_endpoint`),
  KEY `comp_postings_actor_foreign` (`posting_confirmation_id`,`compensation_id`,`posting_endpoint`,`posted_by`),
  KEY `comp_postings_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `comp_postings_actor_foreign` FOREIGN KEY (`posting_confirmation_id`, `compensation_id`, `posting_endpoint`, `posted_by`) REFERENCES `transfer_compensation_confirmations` (`id`, `compensation_id`, `endpoint`, `confirmed_by`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_condition_foreign` FOREIGN KEY (`compensation_id`, `receipt_condition`) REFERENCES `transfer_compensations` (`id`, `receipt_condition`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_destination_confirmation_foreign` FOREIGN KEY (`destination_confirmation_id`, `compensation_id`, `destination_endpoint`) REFERENCES `transfer_compensation_confirmations` (`id`, `compensation_id`, `endpoint`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_destination_foreign` FOREIGN KEY (`compensation_id`, `transfer_id`, `destination_site_id`) REFERENCES `transfer_compensations` (`id`, `transfer_id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_mode_foreign` FOREIGN KEY (`compensation_id`, `required_mode`) REFERENCES `transfer_compensations` (`id`, `mode`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_quantity_foreign` FOREIGN KEY (`compensation_id`, `qty`) REFERENCES `transfer_compensations` (`id`, `qty`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_source_confirmation_foreign` FOREIGN KEY (`source_confirmation_id`, `compensation_id`, `source_endpoint`) REFERENCES `transfer_compensation_confirmations` (`id`, `compensation_id`, `endpoint`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_source_foreign` FOREIGN KEY (`compensation_id`, `transfer_id`, `source_site_id`) REFERENCES `transfer_compensations` (`id`, `transfer_id`, `source_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_transfer_foreign` FOREIGN KEY (`compensation_id`, `transfer_id`) REFERENCES `transfer_compensations` (`id`, `transfer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensation_postings_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensation_postings_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `comp_postings_condition_check` CHECK (((`stage` = _utf8mb4'SUPPLEMENT_RECEIPT') or (`condition` = _utf8mb4'SELLABLE'))),
  CONSTRAINT `comp_postings_values_check` CHECK (((`qty` > 0) and (`stage` in (_utf8mb4'COUNT_CORRECTION',_utf8mb4'SUPPLEMENT_DISPATCH',_utf8mb4'SUPPLEMENT_RECEIPT')) and (`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (`version` = 1) and (char_length(trim(`code`)) > 0) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_compensation_postings`
--

LOCK TABLES `transfer_compensation_postings` WRITE;
/*!40000 ALTER TABLE `transfer_compensation_postings` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_compensation_postings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_compensations`
--

DROP TABLE IF EXISTS `transfer_compensations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_compensations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `mode` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `discrepancy_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `correction_of_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `qty` decimal(18,3) NOT NULL,
  `receipt_condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `plan_version` int unsigned NOT NULL DEFAULT '1',
  `version` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'WAITING',
  `wait_reasons` json NOT NULL DEFAULT (json_array()),
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` text NOT NULL,
  `applied_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `applied_at` datetime(6) DEFAULT NULL,
  `posting_snapshot` json DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `cancellation_reason` text,
  `discrepancy_type` varchar(8) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'EXCESS') STORED,
  `correction_condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'SELLABLE') STORED,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `compensations_code_unique` (`transfer_line_id`,`code`),
  UNIQUE KEY `compensations_transfer_unique` (`id`,`transfer_id`),
  UNIQUE KEY `compensations_source_unique` (`id`,`source_site_id`),
  UNIQUE KEY `compensations_destination_unique` (`id`,`destination_site_id`),
  UNIQUE KEY `compensations_dispatch_scope_unique` (`id`,`transfer_id`,`source_site_id`),
  UNIQUE KEY `compensations_receipt_scope_unique` (`id`,`transfer_id`,`destination_site_id`),
  UNIQUE KEY `compensations_quantity_unique` (`id`,`qty`),
  UNIQUE KEY `compensations_condition_unique` (`id`,`receipt_condition`),
  UNIQUE KEY `compensations_mode_unique` (`id`,`mode`),
  KEY `transfer_compensations_created_by_foreign` (`created_by`),
  KEY `transfer_compensations_applied_by_foreign` (`applied_by`),
  KEY `transfer_compensations_cancelled_by_foreign` (`cancelled_by`),
  KEY `compensations_endpoints_foreign` (`transfer_id`,`source_site_id`,`destination_site_id`),
  KEY `compensations_line_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `compensations_discrepancy_foreign` (`discrepancy_id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`,`discrepancy_type`),
  KEY `compensations_correction_foreign` (`correction_of_line_id`,`source_site_id`,`lot_id`,`product_id`,`correction_condition`),
  KEY `compensations_source_status_index` (`source_site_id`,`status`,`id`),
  KEY `compensations_destination_status_index` (`destination_site_id`,`status`,`id`),
  CONSTRAINT `compensations_correction_foreign` FOREIGN KEY (`correction_of_line_id`, `source_site_id`, `lot_id`, `product_id`, `correction_condition`) REFERENCES `inventory_adjustment_lines` (`id`, `site_id`, `lot_id`, `product_id`, `condition`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `compensations_discrepancy_foreign` FOREIGN KEY (`discrepancy_id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `discrepancy_type`) REFERENCES `transfer_discrepancies` (`id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `compensations_endpoints_foreign` FOREIGN KEY (`transfer_id`, `source_site_id`, `destination_site_id`) REFERENCES `transfers` (`id`, `source_site_id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `compensations_line_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensations_applied_by_foreign` FOREIGN KEY (`applied_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensations_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_compensations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `compensations_cancellation_check` CHECK ((((`status` = _utf8mb4'CANCELLED') and (`cancelled_by` is not null) and (`cancelled_at` is not null) and (`cancellation_reason` is not null) and (char_length(trim(`cancellation_reason`)) > 0)) or ((`status` <> _utf8mb4'CANCELLED') and (`cancelled_by` is null) and (`cancelled_at` is null) and (`cancellation_reason` is null)))),
  CONSTRAINT `compensations_mode_check` CHECK ((((`mode` = _ascii'AVAILABLE_STOCK') and (`correction_of_line_id` is null)) or ((`mode` = _ascii'COUNT_CORRECTION') and (`correction_of_line_id` is not null)))),
  CONSTRAINT `compensations_posting_check` CHECK ((((`status` in (_ascii'WAITING',_ascii'CANCELLED')) and (`applied_by` is null) and (`applied_at` is null) and (`posting_snapshot` is null)) or ((`status` in (_ascii'POSTING',_ascii'POSTED')) and (`applied_by` is not null) and (`applied_at` is not null) and (`posting_snapshot` is not null) and (json_type(`posting_snapshot`) = _utf8mb4'OBJECT')))),
  CONSTRAINT `compensations_scope_check` CHECK (((`source_site_id` <> `destination_site_id`) and (`site_id` in (`source_site_id`,`destination_site_id`)) and (char_length(trim(`code`)) > 0) and (char_length(trim(`reason`)) > 0))),
  CONSTRAINT `compensations_values_check` CHECK (((`qty` > 0) and (`receipt_condition` in (_ascii'SELLABLE',_ascii'HOLD')) and (`plan_version` >= 1) and (`version` >= 1) and (json_type(`wait_reasons`) = _utf8mb4'ARRAY')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_compensations`
--

LOCK TABLES `transfer_compensations` WRITE;
/*!40000 ALTER TABLE `transfer_compensations` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_compensations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_discrepancies`
--

DROP TABLE IF EXISTS `transfer_discrepancies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_discrepancies` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL DEFAULT '1',
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_receipt_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `transfer_inspection_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `declared_qty` decimal(18,3) NOT NULL,
  `unresolved_qty` decimal(18,3) NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'OPEN',
  `observed_location` varchar(500) DEFAULT NULL,
  `reason` varchar(2000) NOT NULL,
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_discrepancies_waste_identity_unique` (`id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`,`type`),
  UNIQUE KEY `transfer_discrepancies_receipt_unique` (`transfer_receipt_line_id`),
  UNIQUE KEY `transfer_discrepancies_inspection_unique` (`transfer_inspection_line_id`),
  KEY `transfer_discrepancies_origin_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_discrepancies_created_by_foreign` (`created_by`),
  KEY `transfer_discrepancies_destination_foreign` (`transfer_id`,`destination_site_id`),
  KEY `transfer_discrepancies_shift_foreign` (`destination_site_id`,`shift_id`,`business_period_id`),
  KEY `transfer_discrepancies_receipt_foreign` (`transfer_receipt_line_id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_discrepancies_inspection_foreign` (`transfer_inspection_line_id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_discrepancies_observations_index` (`destination_site_id`,`type`,`status`,`lot_id`),
  CONSTRAINT `transfer_discrepancies_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_destination_foreign` FOREIGN KEY (`transfer_id`, `destination_site_id`) REFERENCES `transfers` (`id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_inspection_foreign` FOREIGN KEY (`transfer_inspection_line_id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_inspection_lines` (`id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_origin_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_receipt_foreign` FOREIGN KEY (`transfer_receipt_line_id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_receipt_lines` (`id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_shift_foreign` FOREIGN KEY (`destination_site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_discrepancies_number_check` CHECK ((`line_no` >= 1)),
  CONSTRAINT `transfer_discrepancies_values_check` CHECK (((`declared_qty` > 0) and (`unresolved_qty` >= 0) and (`unresolved_qty` <= `declared_qty`) and (`version` >= 1) and (char_length(trim(`reason`)) > 0) and (((`status` = _ascii'OPEN') and (`unresolved_qty` > 0)) or ((`status` = _ascii'RESOLVED') and (`unresolved_qty` = 0))) and (((`type` = _ascii'EXCESS') and (`transfer_receipt_line_id` is not null) and (`transfer_inspection_line_id` is null) and (`observed_location` is not null) and (char_length(trim(`observed_location`)) > 0)) or ((`type` = _ascii'SHORT') and (`transfer_receipt_line_id` is null) and (`transfer_inspection_line_id` is not null)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_discrepancies`
--

LOCK TABLES `transfer_discrepancies` WRITE;
/*!40000 ALTER TABLE `transfer_discrepancies` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_discrepancies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_discrepancy_links`
--

DROP TABLE IF EXISTS `transfer_discrepancy_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_discrepancy_links` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_discrepancy_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_document_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_links_source_unique` (`transfer_discrepancy_id`,`type`,`source_document_id`,`source_line_id`),
  CONSTRAINT `transfer_discrepancy_links_transfer_discrepancy_id_foreign` FOREIGN KEY (`transfer_discrepancy_id`) REFERENCES `transfer_discrepancies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_links_values_check` CHECK (((`type` in (_utf8mb4'RECEIVE_ADDITIONAL',_utf8mb4'TRANSIT_WASTE',_utf8mb4'RETURN_TO_SOURCE',_utf8mb4'COMPENSATION_RECEIPT')) and (`qty` > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_discrepancy_links`
--

LOCK TABLES `transfer_discrepancy_links` WRITE;
/*!40000 ALTER TABLE `transfer_discrepancy_links` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_discrepancy_links` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_inspection_lines`
--

DROP TABLE IF EXISTS `transfer_inspection_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_inspection_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL DEFAULT '1',
  `transfer_inspection_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transit_qty` decimal(18,3) NOT NULL,
  `free_qty` decimal(18,3) NOT NULL,
  `accepted_qty` decimal(18,3) NOT NULL,
  `represented_short_qty` decimal(18,3) NOT NULL,
  `short_qty` decimal(18,3) NOT NULL,
  `source_manifest` json NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_inspection_lines_number_unique` (`transfer_inspection_id`,`line_no`),
  UNIQUE KEY `transfer_inspection_lines_origin_unique` (`transfer_inspection_id`,`transfer_line_id`),
  UNIQUE KEY `transfer_inspection_lines_identity_unique` (`id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_inspection_lines_origin_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_inspection_lines_parent_foreign` (`transfer_inspection_id`,`transfer_id`),
  CONSTRAINT `transfer_inspection_lines_origin_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspection_lines_parent_foreign` FOREIGN KEY (`transfer_inspection_id`, `transfer_id`) REFERENCES `transfer_inspections` (`id`, `transfer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspection_lines_number_check` CHECK ((`line_no` >= 1)),
  CONSTRAINT `transfer_inspection_lines_qty_check` CHECK (((`transit_qty` >= 0) and (`free_qty` >= 0) and (`free_qty` <= `transit_qty`) and (`accepted_qty` >= 0) and (`represented_short_qty` >= 0) and (`short_qty` >= 0) and ((`represented_short_qty` + `short_qty`) <= `transit_qty`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_inspection_lines`
--

LOCK TABLES `transfer_inspection_lines` WRITE;
/*!40000 ALTER TABLE `transfer_inspection_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_inspection_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_inspections`
--

DROP TABLE IF EXISTS `transfer_inspections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_inspections` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `source_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `source_manifest` json NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_inspection_parent_unique` (`id`,`transfer_id`),
  UNIQUE KEY `transfer_inspections_code_unique` (`code`),
  KEY `transfer_inspections_created_by_foreign` (`created_by`),
  KEY `transfer_inspections_posted_by_foreign` (`posted_by`),
  KEY `transfer_inspection_destination_foreign` (`transfer_id`,`site_id`),
  KEY `transfer_inspection_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_inspection_destination_foreign` FOREIGN KEY (`transfer_id`, `site_id`) REFERENCES `transfers` (`id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspection_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspections_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspections_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_inspections_posted_check` CHECK (((`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (`version` = 1) and regexp_like(`source_fingerprint`,_utf8mb4'^[a-f0-9]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_inspections`
--

LOCK TABLES `transfer_inspections` WRITE;
/*!40000 ALTER TABLE `transfer_inspections` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_inspections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_lines`
--

DROP TABLE IF EXISTS `transfer_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `planned_qty` decimal(18,3) NOT NULL,
  `dispatched_qty` decimal(18,3) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_lines_number_unique` (`transfer_id`,`line_no`),
  UNIQUE KEY `transfer_lines_lot_unique` (`transfer_id`,`lot_id`),
  UNIQUE KEY `transfer_lines_identity_unique` (`transfer_id`,`id`,`lot_id`,`product_id`),
  KEY `transfer_lines_product_foreign` (`lot_id`,`product_id`),
  CONSTRAINT `transfer_lines_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_lines_transfer_id_foreign` FOREIGN KEY (`transfer_id`) REFERENCES `transfers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_lines_qty_check` CHECK (((`line_no` >= 1) and (`planned_qty` > 0) and ((`dispatched_qty` is null) or (`dispatched_qty` > 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_lines`
--

LOCK TABLES `transfer_lines` WRITE;
/*!40000 ALTER TABLE `transfer_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_receipt_allocations`
--

DROP TABLE IF EXISTS `transfer_receipt_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_receipt_allocations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_receipt_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_allocations_number_unique` (`transfer_receipt_line_id`,`line_no`),
  UNIQUE KEY `transfer_allocations_condition_unique` (`transfer_receipt_line_id`,`condition`),
  CONSTRAINT `transfer_receipt_allocations_transfer_receipt_line_id_foreign` FOREIGN KEY (`transfer_receipt_line_id`) REFERENCES `transfer_receipt_lines` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_allocations_values_check` CHECK (((`line_no` >= 1) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD')) and (`qty` > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_receipt_allocations`
--

LOCK TABLES `transfer_receipt_allocations` WRITE;
/*!40000 ALTER TABLE `transfer_receipt_allocations` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_receipt_allocations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_receipt_lines`
--

DROP TABLE IF EXISTS `transfer_receipt_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_receipt_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL DEFAULT '1',
  `transfer_receipt_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `declared_qty` decimal(18,3) NOT NULL,
  `accepted_qty` decimal(18,3) NOT NULL,
  `excess_qty` decimal(18,3) NOT NULL,
  `observed_location` varchar(500) DEFAULT NULL,
  `reason` varchar(2000) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_receipt_lines_number_unique` (`transfer_receipt_id`,`line_no`),
  UNIQUE KEY `transfer_receipt_lines_origin_unique` (`transfer_receipt_id`,`transfer_line_id`),
  UNIQUE KEY `transfer_receipt_lines_identity_unique` (`id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_receipt_lines_origin_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_receipt_lines_parent_foreign` (`transfer_receipt_id`,`transfer_id`),
  CONSTRAINT `transfer_receipt_lines_origin_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipt_lines_parent_foreign` FOREIGN KEY (`transfer_receipt_id`, `transfer_id`) REFERENCES `transfer_receipts` (`id`, `transfer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipt_lines_number_check` CHECK ((`line_no` >= 1)),
  CONSTRAINT `transfer_receipt_lines_qty_check` CHECK (((`declared_qty` > 0) and (`accepted_qty` >= 0) and (`excess_qty` >= 0) and (`declared_qty` = (`accepted_qty` + `excess_qty`)) and ((`excess_qty` = 0) or ((`observed_location` is not null) and (char_length(trim(`observed_location`)) > 0) and (`reason` is not null) and (char_length(trim(`reason`)) > 0)))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_receipt_lines`
--

LOCK TABLES `transfer_receipt_lines` WRITE;
/*!40000 ALTER TABLE `transfer_receipt_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_receipt_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_receipts`
--

DROP TABLE IF EXISTS `transfer_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_receipts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `source_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `receipt_ref` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `inspection_completed` tinyint(1) NOT NULL DEFAULT '0',
  `total_declared_qty` decimal(18,3) NOT NULL,
  `total_accepted_qty` decimal(18,3) NOT NULL,
  `total_excess_qty` decimal(18,3) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_receipt_parent_unique` (`id`,`transfer_id`),
  UNIQUE KEY `transfer_receipts_ref_unique` (`transfer_id`,`receipt_ref`),
  UNIQUE KEY `transfer_receipts_code_unique` (`code`),
  KEY `transfer_receipts_created_by_foreign` (`created_by`),
  KEY `transfer_receipts_posted_by_foreign` (`posted_by`),
  KEY `transfer_receipt_destination_foreign` (`transfer_id`,`site_id`),
  KEY `transfer_receipt_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_receipt_destination_foreign` FOREIGN KEY (`transfer_id`, `site_id`) REFERENCES `transfers` (`id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipt_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipts_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_receipts_posted_check` CHECK (((`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (`version` = 1) and regexp_like(`source_fingerprint`,_utf8mb4'^[a-f0-9]{64}$'))),
  CONSTRAINT `transfer_receipts_qty_check` CHECK (((`total_declared_qty` > 0) and (`total_accepted_qty` >= 0) and (`total_excess_qty` >= 0) and (`total_declared_qty` = (`total_accepted_qty` + `total_excess_qty`)) and (char_length(`receipt_ref`) > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_receipts`
--

LOCK TABLES `transfer_receipts` WRITE;
/*!40000 ALTER TABLE `transfer_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_resolutions`
--

DROP TABLE IF EXISTS `transfer_resolutions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_resolutions` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'RETURN_TO_SOURCE',
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `discrepancy_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `received_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `reserved_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `released_qty` decimal(18,3) NOT NULL DEFAULT '0.000',
  `status` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'PENDING_RECEIPT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `handed_over_by` varchar(255) NOT NULL,
  `reason` text NOT NULL,
  `discrepancy_type` varchar(8) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'SHORT') STORED,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_resolutions_code_unique` (`transfer_line_id`,`code`),
  UNIQUE KEY `transfer_resolutions_receipt_scope_unique` (`id`,`transfer_id`,`source_site_id`),
  UNIQUE KEY `transfer_resolutions_source_unique` (`id`,`source_site_id`),
  UNIQUE KEY `transfer_resolutions_destination_unique` (`id`,`destination_site_id`),
  KEY `transfer_resolutions_created_by_foreign` (`created_by`),
  KEY `transfer_resolutions_endpoints_foreign` (`transfer_id`,`source_site_id`,`destination_site_id`),
  KEY `transfer_resolutions_line_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_resolutions_discrepancy_foreign` (`discrepancy_id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`,`discrepancy_type`),
  KEY `transfer_resolutions_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `transfer_resolutions_source_status_index` (`source_site_id`,`status`,`id`),
  KEY `transfer_resolutions_destination_status_index` (`destination_site_id`,`status`,`id`),
  CONSTRAINT `transfer_resolutions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_resolutions_discrepancy_foreign` FOREIGN KEY (`discrepancy_id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `discrepancy_type`) REFERENCES `transfer_discrepancies` (`id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_resolutions_endpoints_foreign` FOREIGN KEY (`transfer_id`, `source_site_id`, `destination_site_id`) REFERENCES `transfers` (`id`, `source_site_id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_resolutions_line_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_resolutions_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_resolutions_quantity_check` CHECK (((`qty` > 0) and (`received_qty` >= 0) and (`reserved_qty` >= 0) and (`released_qty` >= 0) and (`qty` = ((`received_qty` + `reserved_qty`) + `released_qty`)))),
  CONSTRAINT `transfer_resolutions_scope_check` CHECK (((`type` = _utf8mb4'RETURN_TO_SOURCE') and (`source_site_id` <> `destination_site_id`) and (`site_id` = `destination_site_id`) and (`version` >= 1) and (char_length(trim(`code`)) > 0) and (char_length(trim(`handed_over_by`)) > 0) and (char_length(trim(`reason`)) > 0))),
  CONSTRAINT `transfer_resolutions_status_check` CHECK ((((`status` = _utf8mb4'PENDING_RECEIPT') and (`received_qty` = 0) and (`reserved_qty` = `qty`) and (`released_qty` = 0)) or ((`status` = _utf8mb4'PARTIALLY_RECEIVED') and (`received_qty` > 0) and (`reserved_qty` > 0) and (`released_qty` = 0)) or ((`status` = _utf8mb4'RECEIVED') and (`received_qty` = `qty`) and (`reserved_qty` = 0) and (`released_qty` = 0)) or ((`status` = _utf8mb4'CANCELLED') and (`received_qty` = 0) and (`reserved_qty` = 0) and (`released_qty` = `qty`)) or ((`status` = _utf8mb4'CLOSED_WITH_REMAINDER') and (`received_qty` > 0) and (`reserved_qty` = 0) and (`released_qty` > 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_resolutions`
--

LOCK TABLES `transfer_resolutions` WRITE;
/*!40000 ALTER TABLE `transfer_resolutions` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_resolutions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_return_closures`
--

DROP TABLE IF EXISTS `transfer_return_closures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_return_closures` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resolution_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `confirmation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `reason` text NOT NULL,
  `closed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `closed_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_return_closures_resolution_unique` (`resolution_id`),
  UNIQUE KEY `transfer_return_closures_confirmation_unique` (`confirmation_id`),
  KEY `transfer_return_closures_closed_by_foreign` (`closed_by`),
  KEY `transfer_return_closures_confirmation_foreign` (`confirmation_id`,`resolution_id`),
  KEY `transfer_return_closures_destination_foreign` (`resolution_id`,`site_id`),
  KEY `transfer_return_closures_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_return_closures_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_closures_confirmation_foreign` FOREIGN KEY (`confirmation_id`, `resolution_id`) REFERENCES `transfer_return_confirmations` (`id`, `resolution_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_closures_destination_foreign` FOREIGN KEY (`resolution_id`, `site_id`) REFERENCES `transfer_resolutions` (`id`, `destination_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_closures_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_closures_values_check` CHECK (((`qty` > 0) and (char_length(trim(`reason`)) > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_return_closures`
--

LOCK TABLES `transfer_return_closures` WRITE;
/*!40000 ALTER TABLE `transfer_return_closures` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_return_closures` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_return_confirmations`
--

DROP TABLE IF EXISTS `transfer_return_confirmations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_return_confirmations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resolution_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resolution_version` int unsigned NOT NULL,
  `shift_version` int unsigned NOT NULL,
  `received_qty` decimal(18,3) NOT NULL,
  `reserved_qty` decimal(18,3) NOT NULL,
  `confirmed_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `proof_note` text NOT NULL,
  `confirmed_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_return_confirmations_identity_unique` (`id`,`resolution_id`),
  KEY `transfer_return_confirmations_confirmed_by_foreign` (`confirmed_by`),
  KEY `transfer_return_confirmations_source_foreign` (`resolution_id`,`site_id`),
  KEY `transfer_return_confirmations_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_return_confirmations_confirmed_by_foreign` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_confirmations_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_confirmations_source_foreign` FOREIGN KEY (`resolution_id`, `site_id`) REFERENCES `transfer_resolutions` (`id`, `source_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_confirmations_values_check` CHECK (((`resolution_version` >= 1) and (`shift_version` >= 1) and (`received_qty` >= 0) and (`reserved_qty` > 0) and regexp_like(`source_fingerprint`,_utf8mb4'^[a-f0-9]{64}$') and (char_length(trim(`proof_note`)) > 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_return_confirmations`
--

LOCK TABLES `transfer_return_confirmations` WRITE;
/*!40000 ALTER TABLE `transfer_return_confirmations` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_return_confirmations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_return_receipts`
--

DROP TABLE IF EXISTS `transfer_return_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_return_receipts` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resolution_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_ref` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTING',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `notes` text,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_return_receipts_ref_unique` (`resolution_id`,`receipt_ref`),
  UNIQUE KEY `transfer_return_receipts_code_unique` (`code`),
  KEY `transfer_return_receipts_created_by_foreign` (`created_by`),
  KEY `transfer_return_receipts_posted_by_foreign` (`posted_by`),
  KEY `transfer_return_receipts_resolution_foreign` (`resolution_id`,`transfer_id`,`site_id`),
  KEY `transfer_return_receipts_shift_foreign` (`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_return_receipts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_receipts_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_receipts_resolution_foreign` FOREIGN KEY (`resolution_id`, `transfer_id`, `site_id`) REFERENCES `transfer_resolutions` (`id`, `transfer_id`, `source_site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_receipts_shift_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_return_receipts_values_check` CHECK (((`qty` > 0) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD')) and (`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (`version` = 1) and (char_length(trim(`code`)) > 0) and (char_length(`receipt_ref`) > 0) and regexp_like(`source_fingerprint`,_utf8mb4'^[a-f0-9]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_return_receipts`
--

LOCK TABLES `transfer_return_receipts` WRITE;
/*!40000 ALTER TABLE `transfer_return_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_return_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_transit_wastes`
--

DROP TABLE IF EXISTS `transfer_transit_wastes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_transit_wastes` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `transfer_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `discrepancy_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `responsibility_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_fingerprint` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text,
  `discrepancy_type` varchar(8) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (_utf8mb4'SHORT') STORED,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfer_transit_wastes_code_unique` (`code`),
  KEY `transfer_transit_wastes_created_by_foreign` (`created_by`),
  KEY `transfer_transit_wastes_posted_by_foreign` (`posted_by`),
  KEY `transfer_transit_wastes_reason_id_foreign` (`reason_id`),
  KEY `transfer_wastes_origin_foreign` (`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`),
  KEY `transfer_wastes_discrepancy_foreign` (`discrepancy_id`,`transfer_id`,`transfer_line_id`,`lot_id`,`product_id`,`discrepancy_type`),
  KEY `transfer_wastes_shift_foreign` (`responsibility_site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `transfer_transit_wastes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_transit_wastes_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_transit_wastes_reason_id_foreign` FOREIGN KEY (`reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_transit_wastes_responsibility_site_id_foreign` FOREIGN KEY (`responsibility_site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_wastes_discrepancy_foreign` FOREIGN KEY (`discrepancy_id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `discrepancy_type`) REFERENCES `transfer_discrepancies` (`id`, `transfer_id`, `transfer_line_id`, `lot_id`, `product_id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_wastes_origin_foreign` FOREIGN KEY (`transfer_id`, `transfer_line_id`, `lot_id`, `product_id`) REFERENCES `transfer_lines` (`transfer_id`, `id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_wastes_shift_foreign` FOREIGN KEY (`responsibility_site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfer_wastes_values_check` CHECK (((`status` in (_utf8mb4'POSTING',_utf8mb4'POSTED')) and (`version` = 1) and (`qty` > 0) and regexp_like(`source_fingerprint`,_utf8mb4'^[a-f0-9]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_transit_wastes`
--

LOCK TABLES `transfer_transit_wastes` WRITE;
/*!40000 ALTER TABLE `transfer_transit_wastes` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfer_transit_wastes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfers`
--

DROP TABLE IF EXISTS `transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfers` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `destination_site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'DRAFT',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text,
  `dispatch_shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `dispatch_business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `dispatched_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `dispatched_at` datetime(6) DEFAULT NULL,
  `dispatched_version` int unsigned DEFAULT NULL,
  `cancelled_by` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `cancellation_reason` varchar(2000) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transfers_endpoints_unique` (`id`,`source_site_id`,`destination_site_id`),
  UNIQUE KEY `transfers_destination_unique` (`id`,`destination_site_id`),
  UNIQUE KEY `transfers_code_unique` (`code`),
  KEY `transfers_created_by_foreign` (`created_by`),
  KEY `transfers_dispatched_by_foreign` (`dispatched_by`),
  KEY `transfers_cancelled_by_foreign` (`cancelled_by`),
  KEY `transfers_dispatch_shift_foreign` (`source_site_id`,`dispatch_shift_id`,`dispatch_business_period_id`),
  KEY `transfers_source_status_index` (`source_site_id`,`status`,`id`),
  KEY `transfers_destination_status_index` (`destination_site_id`,`status`,`id`),
  CONSTRAINT `transfers_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_destination_site_id_foreign` FOREIGN KEY (`destination_site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_dispatch_shift_foreign` FOREIGN KEY (`source_site_id`, `dispatch_shift_id`, `dispatch_business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_dispatched_by_foreign` FOREIGN KEY (`dispatched_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_source_site_id_foreign` FOREIGN KEY (`source_site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `transfers_cancel_check` CHECK ((((`status` = _utf8mb4'CANCELLED') and (`cancelled_by` is not null) and (`cancelled_at` is not null) and (`cancellation_reason` is not null) and (char_length(trim(`cancellation_reason`)) > 0)) or ((`status` <> _utf8mb4'CANCELLED') and (`cancelled_by` is null) and (`cancelled_at` is null) and (`cancellation_reason` is null)))),
  CONSTRAINT `transfers_scope_check` CHECK (((`source_site_id` <> `destination_site_id`) and (`version` >= 1))),
  CONSTRAINT `transfers_status_check` CHECK ((((`status` in (_utf8mb4'DRAFT',_utf8mb4'CANCELLED')) and (`dispatch_shift_id` is null) and (`dispatch_business_period_id` is null) and (`dispatched_by` is null) and (`dispatched_at` is null) and (`dispatched_version` is null)) or ((`status` in (_utf8mb4'POSTING',_utf8mb4'IN_TRANSIT',_utf8mb4'PARTIALLY_RECEIVED',_utf8mb4'DISCREPANCY',_utf8mb4'COMPLETED')) and (`dispatch_shift_id` is not null) and (`dispatch_business_period_id` is not null) and (`dispatched_by` is not null) and (`dispatched_at` is not null) and (`dispatched_version` is not null) and (`dispatched_version` >= 1) and (`dispatched_version` <= `version`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfers`
--

LOCK TABLES `transfers` WRITE;
/*!40000 ALTER TABLE `transfers` DISABLE KEYS */;
/*!40000 ALTER TABLE `transfers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_sites`
--

DROP TABLE IF EXISTS `user_sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_sites` (
  `user_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`user_id`,`site_id`),
  KEY `user_sites_site_id_foreign` (`site_id`),
  CONSTRAINT `user_sites_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `user_sites_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_sites`
--

LOCK TABLES `user_sites` WRITE;
/*!40000 ALTER TABLE `user_sites` DISABLE KEYS */;
INSERT INTO `user_sites` VALUES ('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-d833-7347-addb-f659d5dc7e36','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-d969-7445-b18e-1133141145f8','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-da9b-7122-9ffb-79d04129501a','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-dbe3-7d70-98cf-589f4127bbdb','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-de57-7b0a-92f0-5585fdf0645c','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16'),('01a2354c-dfb5-7804-90bb-edb24079176f','01a2354c-d5ac-70e1-b4e4-93691cae6a16'),('01a2354c-e0f7-7cc8-b09a-010c92d41a84','01a2354c-d5ac-70e1-b4e4-93691cae6a16');
/*!40000 ALTER TABLE `user_sites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` datetime(6) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `two_factor_secret` text,
  `two_factor_recovery_codes` text,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `username` varchar(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_username_unique` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES ('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','Quản lý','manager@marketcrm.test',NULL,'$2y$12$SyyNo0A8MBkqFAbaqTSQZO2YHhIHZuONXt7j6aZiUL2X0Xjs5fMdu',NULL,NULL,NULL,1,'gQp40RMIVnlJynVLQHRuLwcUUWZF3vP1nn8uzWEx4sKYJvGI7YAneNYrK4y0','2026-12-02 05:49:17.938157','2026-12-02 16:34:13.876951',1,'manager'),('01a2354c-d833-7347-addb-f659d5dc7e36','Trưởng điểm 1','leader.1@marketcrm.test',NULL,'$2y$12$3lz5zHo7BtkDUhaZVBiQO.ChGLjEU.q2YXWDYZXwr41yNsdmvCJni',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.259386','2026-12-02 05:49:18.259386',1,'leader.1'),('01a2354c-d969-7445-b18e-1133141145f8','Nhân viên 1','staff.1@marketcrm.test',NULL,'$2y$12$Pv9wZVhziWG79UpX3f9lQ.onBswb1XG0sv3jHKc4v51Vr/aLUC7zu',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.569330','2026-12-02 05:49:18.569330',1,'staff.1'),('01a2354c-da9b-7122-9ffb-79d04129501a','Trưởng điểm 2','leader.2@marketcrm.test',NULL,'$2y$12$VyPAJ9ECh3gtiSkz.8GR/eDEZO7wfrLP2V0oEDQIDiIxcROP57STy',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.875283','2026-12-02 05:49:18.875283',1,'leader.2'),('01a2354c-dbe3-7d70-98cf-589f4127bbdb','Nhân viên 2','staff.2@marketcrm.test',NULL,'$2y$12$QGPcGo0sMBjvGC/OvTRESu7Uz7HRMdDXf4Lceu8db70aGe6wu63rG',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.203935','2026-12-02 05:49:19.203935',1,'staff.2'),('01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5','Trưởng điểm 3','leader.3@marketcrm.test',NULL,'$2y$12$NeoxQuDrag2es0g4wRviYudziF9867pT8IsJY8D.wHyqP4NuTlyBm',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.530766','2026-12-02 05:49:19.530766',1,'leader.3'),('01a2354c-de57-7b0a-92f0-5585fdf0645c','Nhân viên 3','staff.3@marketcrm.test',NULL,'$2y$12$bYdzdnVILQxJtsG60ZvRgOG8qYQ2SqqQUQa6fbXHZEOYm94hCr1H6',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.831761','2026-12-02 05:49:19.831761',1,'staff.3'),('01a2354c-dfb5-7804-90bb-edb24079176f','Trưởng điểm 4','leader.4@marketcrm.test',NULL,'$2y$12$KiCt2mpjbYRnMNXMA9JS.ecRHVG.VFKG2uNjw.rryvDJTOHPGOVDW',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:20.181609','2026-12-02 05:49:20.181609',1,'leader.4'),('01a2354c-e0f7-7cc8-b09a-010c92d41a84','Nhân viên 4','staff.4@marketcrm.test',NULL,'$2y$12$ze0WAjmiC1jbB3KNi4yUSu4s9A/.En9Jpm.IPkFrV3Le.wibd6Cuq',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:20.503868','2026-12-02 05:49:20.503868',1,'staff.4');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `waste_document_lines`
--

DROP TABLE IF EXISTS `waste_document_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `waste_document_lines` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `waste_document_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `location_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `product_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `line_no` int unsigned NOT NULL,
  `condition` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qty` decimal(18,3) NOT NULL,
  `before_qty` decimal(18,3) NOT NULL,
  `after_qty` decimal(18,3) NOT NULL,
  `reason_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stock_count_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `sale_return_line_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `normal_lot_id` char(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS ((case when (`sale_return_line_id` is null) then `lot_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `waste_lines_line_number_unique` (`waste_document_id`,`line_no`),
  UNIQUE KEY `waste_lines_normal_bucket_unique` (`waste_document_id`,`normal_lot_id`,`condition`),
  UNIQUE KEY `waste_document_lines_sale_return_line_id_unique` (`sale_return_line_id`),
  KEY `waste_lines_parent_site_foreign` (`waste_document_id`,`site_id`),
  KEY `waste_lines_location_foreign` (`site_id`,`location_id`),
  KEY `waste_lines_lot_product_foreign` (`lot_id`,`product_id`),
  KEY `waste_document_lines_reason_id_foreign` (`reason_id`),
  KEY `waste_document_lines_stock_count_line_id_foreign` (`stock_count_line_id`),
  KEY `waste_lines_return_identity_foreign` (`sale_return_line_id`,`lot_id`,`product_id`),
  CONSTRAINT `waste_document_lines_reason_id_foreign` FOREIGN KEY (`reason_id`) REFERENCES `reasons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_document_lines_stock_count_line_id_foreign` FOREIGN KEY (`stock_count_line_id`) REFERENCES `stock_count_lines` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_lines_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_lines_lot_product_foreign` FOREIGN KEY (`lot_id`, `product_id`) REFERENCES `lots` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_lines_parent_site_foreign` FOREIGN KEY (`waste_document_id`, `site_id`) REFERENCES `waste_documents` (`id`, `site_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_lines_return_identity_foreign` FOREIGN KEY (`sale_return_line_id`, `lot_id`, `product_id`) REFERENCES `sale_return_lines` (`id`, `lot_id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_document_lines_identity_check` CHECK (((`line_no` >= 1) and (`condition` in (_ascii'SELLABLE',_ascii'HOLD')))),
  CONSTRAINT `waste_lines_qty_check` CHECK (((`qty` > 0) and (`before_qty` >= 0) and (`after_qty` >= 0) and (`after_qty` = (`before_qty` - `qty`)))),
  CONSTRAINT `waste_lines_return_check` CHECK (((`sale_return_line_id` is null) or ((`stock_count_line_id` is null) and (`condition` = _utf8mb4'HOLD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `waste_document_lines`
--

LOCK TABLES `waste_document_lines` WRITE;
/*!40000 ALTER TABLE `waste_document_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `waste_document_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `waste_documents`
--

DROP TABLE IF EXISTS `waste_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `waste_documents` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shift_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `business_period_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'POSTED',
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_by` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `posted_at` datetime(6) NOT NULL,
  `notes` text,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  `total_qty` decimal(18,3) NOT NULL,
  `stock_count_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `stock_count_version` int unsigned DEFAULT NULL,
  `attachment_ids` json NOT NULL,
  `sale_return_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `sale_return_version` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `waste_documents_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `waste_documents_code_unique` (`code`),
  UNIQUE KEY `waste_documents_stock_count_id_unique` (`stock_count_id`),
  UNIQUE KEY `waste_documents_sale_return_id_unique` (`sale_return_id`),
  KEY `waste_documents_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `waste_documents_created_by_foreign` (`created_by`),
  KEY `waste_documents_posted_by_foreign` (`posted_by`),
  KEY `waste_documents_site_id_posted_at_id_index` (`site_id`,`posted_at`,`id`),
  KEY `waste_documents_count_scope_foreign` (`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  KEY `waste_documents_return_scope_foreign` (`sale_return_id`,`site_id`,`shift_id`,`business_period_id`,`sale_return_version`),
  CONSTRAINT `waste_documents_count_scope_foreign` FOREIGN KEY (`stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `stock_counts` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_documents_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_documents_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_documents_return_scope_foreign` FOREIGN KEY (`sale_return_id`, `site_id`, `shift_id`, `business_period_id`, `sale_return_version`) REFERENCES `sale_returns` (`id`, `site_id`, `shift_id`, `business_period_id`, `version`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_documents_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `waste_documents_count_check` CHECK ((((`stock_count_id` is null) and (`stock_count_version` is null)) or ((`stock_count_id` is not null) and (`stock_count_version` is not null) and (`stock_count_version` >= 1)))),
  CONSTRAINT `waste_documents_posted_check` CHECK (((`status` = _ascii'POSTED') and (`version` >= 1))),
  CONSTRAINT `waste_documents_qty_check` CHECK ((`total_qty` > 0)),
  CONSTRAINT `waste_documents_return_check` CHECK (((((`sale_return_id` is null) and (`sale_return_version` is null)) or ((`sale_return_id` is not null) and (`sale_return_version` = 1) and (`sale_return_version` is not null))) and ((`sale_return_id` is null) or (`stock_count_id` is null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `waste_documents`
--

LOCK TABLES `waste_documents` WRITE;
/*!40000 ALTER TABLE `waste_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `waste_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'marketcrm_dev'
--

--
-- Dumping routines for database 'marketcrm_dev'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-04  0:41:28
