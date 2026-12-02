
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

/*!40000 ALTER TABLE `attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `attachments` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES ('01a23579-c401-787e-a7f0-f1b0e754ca46','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.save','demo-opening-save-D01','inventory.opening.draft_saved','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.209422'),('01a23579-c404-7eb4-813a-368822fb5879','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.save','demo-opening-save-D01','command.completed','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.212859'),('01a23579-c42d-7cac-be28-aded3d27c825','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.post','demo-opening-post-D01','inventory.opening.posted','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.253694Z\", \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\", \"stock_event_id\": \"01a23579-c429-77f7-8efb-347a41bf8a74\", \"business_period_id\": null}','2026-12-02 06:38:22.253729'),('01a23579-c42f-7ebc-b40a-041365a96a28','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','inventory.opening.post','demo-opening-post-D01','command.completed','01a23579-c3ff-75a1-9857-e4dac31a8ce5','[]','{\"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.255865'),('01a23579-c436-7e93-8c3c-06b80f5f3765','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.save','demo-opening-save-D02','inventory.opening.draft_saved','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.262839'),('01a23579-c439-739d-89e4-977bd4f0a586','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.save','demo-opening-save-D02','command.completed','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.265167'),('01a23579-c44e-750a-9d55-8abe24312650','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.post','demo-opening-post-D02','inventory.opening.posted','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.286222Z\", \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\", \"stock_event_id\": \"01a23579-c44c-7083-9210-700e39463c47\", \"business_period_id\": null}','2026-12-02 06:38:22.286254'),('01a23579-c450-7916-922a-c3c790f3a3b3','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','inventory.opening.post','demo-opening-post-D02','command.completed','01a23579-c435-7f2f-be25-91d52ba7959a','[]','{\"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.288508'),('01a23579-c456-70c8-8306-708bfb454722','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.save','demo-opening-save-D03','inventory.opening.draft_saved','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.293992'),('01a23579-c458-718d-afd8-7df19a12d7cd','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.save','demo-opening-save-D03','command.completed','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.296034'),('01a23579-c468-773b-a744-322b3f2db0f2','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.post','demo-opening-post-D03','inventory.opening.posted','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.312330Z\", \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\", \"stock_event_id\": \"01a23579-c467-74f5-a861-49d70eaf8b24\", \"business_period_id\": null}','2026-12-02 06:38:22.312368'),('01a23579-c46f-7399-8451-92e45789d1da','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','inventory.opening.post','demo-opening-post-D03','command.completed','01a23579-c455-72a7-bbba-b75e7aee259a','[]','{\"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.319152'),('01a23579-c476-7578-a0b8-cb29e2837759','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.save','demo-opening-save-D04','inventory.opening.draft_saved','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.326280'),('01a23579-c478-7420-aca3-44bc888fcb4e','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.save','demo-opening-save-D04','command.completed','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.328203'),('01a23579-c487-70c4-a40b-e2cf791a199a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.post','demo-opening-post-D04','inventory.opening.posted','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.342950Z\", \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\", \"stock_event_id\": \"01a23579-c485-7897-8896-9c9dbfc11e46\", \"business_period_id\": null}','2026-12-02 06:38:22.342986'),('01a23579-c489-7122-9cc7-d3d7b5008f08','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','inventory.opening.post','demo-opening-post-D04','command.completed','01a23579-c475-76c4-a936-c6b6ce39be77','[]','{\"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.345017');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `auth_devices` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_devices` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `business_period_sites` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_period_sites` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `business_periods` DISABLE KEYS */;
/*!40000 ALTER TABLE `business_periods` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
DROP TABLE IF EXISTS `calendar_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_locks` (
  `id` tinyint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `calendar_locks_singleton_check` CHECK ((`id` = 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `calendar_locks` DISABLE KEYS */;
INSERT INTO `calendar_locks` VALUES (1);
/*!40000 ALTER TABLE `calendar_locks` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `customers` DISABLE KEYS */;
INSERT INTO `customers` VALUES ('01a2354c-e105-78bc-b76b-f9f834bd1637','DEMO_KHACH','Khách hàng thử','0900000002',NULL,'Dữ liệu mẫu để kiểm tra CRM.','0900000002','WHOLESALE',1,1,'2026-12-02 05:49:20.517600','2026-12-02 05:49:20.517600');
/*!40000 ALTER TABLE `customers` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `goods_receipt_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipt_attachments` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `goods_receipt_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipt_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `goods_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods_receipts` ENABLE KEYS */;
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
  CONSTRAINT `inventory_adjustment_lines_identity_check` CHECK (((`line_no` >= 1) and (`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `inventory_adjustment_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_adjustment_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `inventory_adjustments` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_adjustments` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `job_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `job_batches` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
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
  KEY `lot_cost_versions_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `lot_cost_versions_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_cost_versions_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lot_cost_versions_value_check` CHECK (((`unit_cost` >= 0) and (`version` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `lot_cost_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_cost_versions` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `lot_sale_price_suggestions` DISABLE KEYS */;
/*!40000 ALTER TABLE `lot_sale_price_suggestions` ENABLE KEYS */;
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `lots_lot_code_unique` (`lot_code`),
  UNIQUE KEY `lots_id_product_unique` (`id`,`product_id`),
  UNIQUE KEY `lots_receipt_line_unique` (`origin_receipt_line_id`),
  KEY `lots_opening_balance_id_foreign` (`opening_balance_id`),
  KEY `lots_supplier_id_foreign` (`supplier_id`),
  KEY `lots_product_fifo_index` (`product_id`,`fifo_at`,`id`),
  KEY `lots_cost_status_cost_due_date_index` (`cost_status`,`cost_due_date`),
  KEY `lots_current_cost_version_foreign` (`id`,`current_cost_version_id`),
  KEY `lots_receipt_line_product_foreign` (`origin_receipt_line_id`,`product_id`),
  CONSTRAINT `lots_current_cost_version_foreign` FOREIGN KEY (`id`, `current_cost_version_id`) REFERENCES `lot_cost_versions` (`lot_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_opening_balance_id_foreign` FOREIGN KEY (`opening_balance_id`) REFERENCES `opening_balances` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_receipt_line_product_foreign` FOREIGN KEY (`origin_receipt_line_id`, `product_id`) REFERENCES `goods_receipt_lines` (`id`, `product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `lots_cost_status_check` CHECK ((((`cost_status` = _ascii'PENDING') and (`current_cost_version_id` is null)) or ((`cost_status` = _ascii'KNOWN') and (`current_cost_version_id` is not null)))),
  CONSTRAINT `lots_fifo_estimate_check` CHECK (((`fifo_date_estimated` = 0) or ((`fifo_estimation_reason` is not null) and (char_length(trim(`fifo_estimation_reason`)) > 0)))),
  CONSTRAINT `lots_origin_check` CHECK ((((`origin_type` = _ascii'OPENING') and (`opening_balance_id` is not null) and (`origin_receipt_line_id` is null)) or ((`origin_type` = _ascii'SUPPLIER_RECEIPT') and (`opening_balance_id` is null) and (`origin_receipt_line_id` is not null)))),
  CONSTRAINT `lots_qty_check` CHECK ((`original_qty` >= 0)),
  CONSTRAINT `lots_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `lots` DISABLE KEYS */;
INSERT INTO `lots` VALUES ('01a23579-c418-7b53-8d1c-d1e213d01a5f','DEMO-LOT-CA-CHUA','01a2354c-e100-7fc6-be7f-9545f007add4','OPENING','01a23579-c3ff-75a1-9857-e4dac31a8ce5',NULL,NULL,'DEMO-OPENING-D01',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',17.000,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,2,'2026-12-02 06:38:22.232737','2026-12-02 06:38:22.273780'),('01a23579-c442-7c8f-8569-8766363048bd','DEMO-LOT-CAI-D02','01a2354c-e102-711e-ada5-62a51ac1a7da','OPENING','01a23579-c435-7f2f-be25-91d52ba7959a',NULL,NULL,'DEMO-OPENING-D02',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',2.250,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,1,'2026-12-02 06:38:22.274802','2026-12-02 06:38:22.275230'),('01a23579-c47e-7f3f-adb1-5c70a71d3953','DEMO-LOT-CAI-D04','01a2354c-e102-711e-ada5-62a51ac1a7da','OPENING','01a23579-c475-76c4-a936-c6b6ce39be77',NULL,NULL,'DEMO-OPENING-D04',NULL,'2026-12-01 06:38:22.166522',1,'Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.',5.000,NULL,'Asia/Ho_Chi_Minh',NULL,NULL,'PENDING',NULL,1,'2026-12-02 06:38:22.334970','2026-12-02 06:38:22.335365');
/*!40000 ALTER TABLE `lots` ENABLE KEYS */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2024_01_01_000000_create_passkeys_table',1),(5,'2025_08_14_170933_add_two_factor_columns_to_users_table',1),(6,'2026_12_02_045216_create_personal_access_tokens_table',1),(7,'2026_12_02_060000_create_request_results_table',2),(8,'2026_12_02_060001_create_audit_logs_table',2),(9,'2026_12_02_080000_create_identity_tables',2),(10,'2026_12_02_090000_create_catalog_tables',2),(11,'2026_12_02_100000_create_notification_tables',2),(12,'2026_12_02_110000_create_shifts_tables',3),(13,'2026_12_02_120000_create_inventory_tables',3),(14,'2026_12_02_130000_create_purchasing_tables',4),(15,'2026_12_02_140000_create_sales_tables',5),(16,'2026_12_02_150000_create_stock_count_tables',6),(17,'2026_12_02_160000_create_sale_return_tables',7);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `notification_cursors` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_cursors` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `notification_deliveries` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_deliveries` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `notification_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_events` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `notification_inbox` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_inbox` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `notification_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_preferences` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `opening_balance_lines` DISABLE KEYS */;
INSERT INTO `opening_balance_lines` VALUES ('01a23579-c41c-7cb0-b9a4-a7a3857152e9','01a23579-c3ff-75a1-9857-e4dac31a8ce5',1,'01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,NULL,NULL,'2026-12-02 06:38:22.236829','2026-12-02 06:38:22.236829'),('01a23579-c41e-7926-8ef9-21c7a2f29f8e','01a23579-c3ff-75a1-9857-e4dac31a8ce5',2,'01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,NULL,NULL,'2026-12-02 06:38:22.238592','2026-12-02 06:38:22.238592'),('01a23579-c442-7526-8569-876635ecfc4a','01a23579-c435-7f2f-be25-91d52ba7959a',1,'01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,NULL,NULL,'2026-12-02 06:38:22.274342','2026-12-02 06:38:22.274342'),('01a23579-c443-7bd2-9d0c-63e4a2e8af69','01a23579-c435-7f2f-be25-91d52ba7959a',2,'01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,NULL,NULL,'2026-12-02 06:38:22.275762','2026-12-02 06:38:22.275762'),('01a23579-c47f-7db6-9372-2d72986e56f3','01a23579-c475-76c4-a936-c6b6ce39be77',1,'01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,NULL,NULL,'2026-12-02 06:38:22.335873','2026-12-02 06:38:22.335873');
/*!40000 ALTER TABLE `opening_balance_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `opening_balances` DISABLE KEYS */;
INSERT INTO `opening_balances` (`id`, `code`, `site_id`, `opening_at`, `status`, `total_qty`, `counted_total_qty`, `count_confirmed`, `draft_lines`, `notes`, `created_by`, `posted_by`, `posted_at`, `version`, `created_at`, `updated_at`) VALUES ('01a23579-c3ff-75a1-9857-e4dac31a8ce5','DEMO-OPENING-D01','01a2354c-d5a7-72ac-8514-650d94379ff9','2026-12-01 06:38:22.166522','POSTED',13.000,13.000,1,'[{\"qty\": \"12.500\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CA-CHUA\", \"condition\": \"SELLABLE\", \"unit_cost\": null, \"product_id\": \"01a2354c-e100-7fc6-be7f-9545f007add4\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}, {\"qty\": \"0.500\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CA-CHUA\", \"condition\": \"HOLD\", \"unit_cost\": null, \"product_id\": \"01a2354c-e100-7fc6-be7f-9545f007add4\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.231827',2,'2026-12-02 06:38:22.207380','2026-12-02 06:38:22.231959'),('01a23579-c435-7f2f-be25-91d52ba7959a','DEMO-OPENING-D02','01a2354c-d5a8-73c2-a1cd-01663e33eda7','2026-12-01 06:38:22.166522','POSTED',6.250,6.250,1,'[{\"qty\": \"4.000\", \"notes\": null, \"lot_id\": \"01a23579-c418-7b53-8d1c-d1e213d01a5f\", \"condition\": \"SELLABLE\"}, {\"qty\": \"2.250\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CAI-D02\", \"condition\": \"SELLABLE\", \"unit_cost\": null, \"product_id\": \"01a2354c-e102-711e-ada5-62a51ac1a7da\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.271729',2,'2026-12-02 06:38:22.261971','2026-12-02 06:38:22.271816'),('01a23579-c455-72a7-bbba-b75e7aee259a','DEMO-OPENING-D03','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','2026-12-01 06:38:22.166522','POSTED',0.000,0.000,1,'[]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.301973',2,'2026-12-02 06:38:22.293184','2026-12-02 06:38:22.302088'),('01a23579-c475-76c4-a936-c6b6ce39be77','DEMO-OPENING-D04','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2026-12-01 06:38:22.166522','POSTED',5.000,5.000,1,'[{\"qty\": \"5.000\", \"notes\": null, \"lot_id\": null, \"fifo_at\": \"2026-12-01T06:38:22.166522Z\", \"lot_code\": \"DEMO-LOT-CAI-D04\", \"condition\": \"HOLD\", \"unit_cost\": null, \"product_id\": \"01a2354c-e102-711e-ada5-62a51ac1a7da\", \"supplier_id\": null, \"cost_due_date\": null, \"origin_received_at\": null, \"fifo_date_estimated\": true, \"fifo_estimation_reason\": \"Dữ liệu DEMO: dùng mốc kiểm đếm vì chưa có ngày nhận gốc.\"}]','Dữ liệu DEMO cho phát triển và kiểm tra CRM, không phải số dư thật.','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.334300',2,'2026-12-02 06:38:22.325447','2026-12-02 06:38:22.334390');
/*!40000 ALTER TABLE `opening_balances` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `passkeys` DISABLE KEYS */;
/*!40000 ALTER TABLE `passkeys` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES ('01a2354c-d55f-7ed0-8d62-1f21d879bfb5','catalog.manage','Quản lý danh mục',0,'2026-12-02 05:49:17.536635','2026-12-02 05:49:17.536635'),('01a2354c-d564-731e-8e85-ded7f5a2d819','suppliers.manage','Quản lý nhà cung cấp',0,'2026-12-02 05:49:17.540260','2026-12-02 05:49:17.540260'),('01a2354c-d565-70f1-b5c4-d10216c09f0b','customers.manage','Quản lý khách hàng',0,'2026-12-02 05:49:17.541084','2026-12-02 05:49:17.541084'),('01a2354c-d567-7497-95c3-bd52015b6f58','identity.manage','Quản lý tài khoản, vai trò và điểm',0,'2026-12-02 05:49:17.543353','2026-12-02 05:49:17.543353'),('01a2354c-d568-7370-8b0a-635a7d627e61','stock.market.view','Tra cứu tồn toàn chợ',0,'2026-12-02 05:49:17.544242','2026-12-02 05:49:17.544242'),('01a2354c-d568-7e3d-8b0a-635a7dd1c540','periods.manage','Quản lý kỳ ca toàn chợ',0,'2026-12-02 05:49:17.544929','2026-12-02 05:49:17.544929'),('01a2354c-d569-7887-814b-e6cb7a4a7131','catalog.view','Xem danh mục',1,'2026-12-02 05:49:17.545552','2026-12-02 05:49:17.545552'),('01a2354c-d56a-71c2-846b-99333b1b5ef4','suppliers.view','Xem nhà cung cấp',1,'2026-12-02 05:49:17.546130','2026-12-02 05:49:17.546130'),('01a2354c-d56a-79b2-846b-99333bf713f5','customers.view','Xem khách hàng',1,'2026-12-02 05:49:17.546620','2026-12-02 05:49:17.546620'),('01a2354c-d56b-719d-97d9-f3661e16c6a6','customers.create','Tạo khách hàng',1,'2026-12-02 05:49:17.547118','2026-12-02 05:49:17.547118'),('01a2354c-d56b-7f4f-97d9-f3661f0c740d','costs.view','Xem giá vốn và lãi gộp',1,'2026-12-02 05:49:17.547986','2026-12-02 05:49:17.547986'),('01a2354c-d56c-78a7-b308-a1ef6322dd8c','costs.manage','Nhập và sửa giá vốn',1,'2026-12-02 05:49:17.548567','2026-12-02 05:49:17.548567'),('01a2354c-d56d-78b4-ad86-528f5bdf0c05','notifications.view','Xem thông báo',1,'2026-12-02 05:49:17.549665','2026-12-02 05:49:17.549665'),('01a2354c-d56e-7bef-8042-d7ffcac9fd96','stock.view','Xem tồn tại điểm',1,'2026-12-02 05:49:17.550774','2026-12-02 05:49:17.550774'),('01a2354c-d56f-77ef-b4ea-14ee68318cca','purchase-plans.view','Xem phiếu nhập dự kiến',1,'2026-12-02 05:49:17.551517','2026-12-02 05:49:17.551517'),('01a2354c-d570-7164-bfda-f53e2dd74105','purchase-plans.manage','Lập và sửa phiếu nhập dự kiến',1,'2026-12-02 05:49:17.552104','2026-12-02 05:49:17.552104'),('01a2354c-d570-7aa7-bfda-f53e2e9f4501','goods-receipts.view','Xem phiếu thực nhận',1,'2026-12-02 05:49:17.552683','2026-12-02 05:49:17.552683'),('01a2354c-d571-7297-bf9d-6df201f63c0f','goods-receipts.create','Xác nhận thực nhận hàng',1,'2026-12-02 05:49:17.553177','2026-12-02 05:49:17.553177'),('01a2354c-d571-7a72-bf9d-6df202f19188','sales.view','Xem đơn bán',1,'2026-12-02 05:49:17.553665','2026-12-02 05:49:17.553665'),('01a2354c-d572-727e-9c69-26b054c7ea45','sales.create','Bán hàng',1,'2026-12-02 05:49:17.554171','2026-12-02 05:49:17.554171'),('01a2354c-d572-7a87-9c69-26b05546b06a','sales.reverse','Đảo đơn bán nhập sai',1,'2026-12-02 05:49:17.554671','2026-12-02 05:49:17.554671'),('01a2354c-d573-72a3-90fe-3a2036f322f4','sales.return','Lập phiếu trả hàng',1,'2026-12-02 05:49:17.555186','2026-12-02 05:49:17.555186'),('01a2354c-d573-7ea3-90fe-3a2037376f0e','hold.create','Tạm giữ hàng',1,'2026-12-02 05:49:17.555941','2026-12-02 05:49:17.555941'),('01a2354c-d574-7e10-95c0-e470cf30a0a8','hold.release','Giải tỏa hàng tạm giữ',1,'2026-12-02 05:49:17.556917','2026-12-02 05:49:17.556917'),('01a2354c-d577-7d02-a91f-f57863205bad','wastage.create','Ghi nhận hao hụt',1,'2026-12-02 05:49:17.559880','2026-12-02 05:49:17.559880'),('01a2354c-d57a-75a1-b3b1-265479929fc8','transfers.view','Xem điều chuyển',1,'2026-12-02 05:49:17.562447','2026-12-02 05:49:17.562447'),('01a2354c-d57b-7608-b55e-dafdc247d5b4','transfers.create','Lập và xuất điều chuyển',1,'2026-12-02 05:49:17.563401','2026-12-02 05:49:17.563401'),('01a2354c-d57b-7e20-b55e-dafdc2e10fd3','transfers.receive','Nhận điều chuyển',1,'2026-12-02 05:49:17.563897','2026-12-02 05:49:17.563897'),('01a2354c-d57c-76a3-828d-cb046da3902e','transfers.reconcile','Đối soát chênh lệch điều chuyển',1,'2026-12-02 05:49:17.564432','2026-12-02 05:49:17.564432'),('01a2354c-d57c-7f68-828d-cb046e7654f0','inventory.count','Lập kiểm kê',1,'2026-12-02 05:49:17.564977','2026-12-02 05:49:17.564977'),('01a2354c-d57d-7be7-b723-de47a2c0e3ab','inventory.adjust','Điều chỉnh kho',1,'2026-12-02 05:49:17.565782','2026-12-02 05:49:17.565782'),('01a2354c-d57f-7466-9573-cb06b1899132','shifts.view','Xem ca làm',1,'2026-12-02 05:49:17.567322','2026-12-02 05:49:17.567322'),('01a2354c-d57f-7f4f-9573-cb06b24b4421','shifts.open','Mở ca',1,'2026-12-02 05:49:17.567977','2026-12-02 05:49:17.567977'),('01a2354c-d580-7b3f-b3c6-fa711be08d6b','shifts.close.request','Đề nghị chốt ca',1,'2026-12-02 05:49:17.568727','2026-12-02 05:49:17.568727'),('01a2354c-d581-7439-96b5-466055730a00','shifts.close','Xác nhận và chốt ca',1,'2026-12-02 05:49:17.569279','2026-12-02 05:49:17.569279'),('01a2354c-d581-7d3b-96b5-46605661e4e0','opening-balances.manage','Nhập và ghi sổ tồn đầu',1,'2026-12-02 05:49:17.569843','2026-12-02 05:49:17.569843'),('01a2354c-d582-759d-a5a3-eaa93e11e2cb','reports.view','Xem báo cáo tại điểm',1,'2026-12-02 05:49:17.570369','2026-12-02 05:49:17.570369'),('01a2354c-d582-7f2f-a5a3-eaa93e2ef121','payments.view','Xem tiền và công nợ',1,'2026-12-02 05:49:17.570965','2026-12-02 05:49:17.570965'),('01a2354c-d583-7916-9282-88bcb0394f37','payments.receive','Ghi nhận thu tiền',1,'2026-12-02 05:49:17.571585','2026-12-02 05:49:17.571585'),('01a2354c-d584-7312-83e2-5324a932d571','payments.correct','Sửa phiếu thu theo quy trình',1,'2026-12-02 05:49:17.572210','2026-12-02 05:49:17.572210'),('01a2354c-d584-7c41-83e2-5324a94bb2e2','refund.approve','Duyệt hồ sơ hoàn tiền',1,'2026-12-02 05:49:17.572783','2026-12-02 05:49:17.572783'),('01a2354c-d585-74ed-92ee-3fa11c7bade6','refund.pay','Chi hoàn tiền',1,'2026-12-02 05:49:17.573325','2026-12-02 05:49:17.573325'),('01a2354c-d585-7d58-92ee-3fa11d3c6f1a','cash.handover','Bàn giao quỹ',1,'2026-12-02 05:49:17.573851','2026-12-02 05:49:17.573851');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `personal_access_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `personal_access_tokens` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES ('01a2354c-e100-7fc6-be7f-9545f007add4','DEMO_CA_CHUA','Cà chua (dữ liệu thử)','Rau củ',NULL,'kg',1,1,'2026-12-02 05:49:20.513049','2026-12-02 05:49:20.513049'),('01a2354c-e102-711e-ada5-62a51ac1a7da','DEMO_CAI_XANH','Cải xanh (dữ liệu thử)','Rau củ',NULL,'kg',1,1,'2026-12-02 05:49:20.514092','2026-12-02 05:49:20.514092');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `purchase_plan_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_plan_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `purchase_plans` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_plans` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `push_installations` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_installations` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `reasons` DISABLE KEYS */;
INSERT INTO `reasons` VALUES ('01a2354c-e107-7087-9b70-ecf82748662e','DEMO_HU_HONG','Hư hỏng (dữ liệu thử)','WASTE',1,1,'2026-12-02 05:49:20.519070','2026-12-02 05:49:20.519070'),('01a2354c-e107-7a72-9b70-ecf827e9ddb9','DEMO_DIEU_CHINH','Điều chỉnh (dữ liệu thử)','ADJUSTMENT',1,1,'2026-12-02 05:49:20.519672','2026-12-02 05:49:20.519672');
/*!40000 ALTER TABLE `reasons` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `request_results` DISABLE KEYS */;
INSERT INTO `request_results` VALUES ('01a23579-c3f3-7231-b33e-bae9df292011','inventory.opening.save','demo-opening-save-D01','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','0ee883fd2b025af91707c0cdb5bbbd163f2d793e991666b4986c38ea9b7ab28f','01a23579-c3ff-75a1-9857-e4dac31a8ce5','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\"}','2026-12-02 06:38:22.212411','2026-12-02 06:38:22.195669','2026-12-02 06:38:22.212497'),('01a23579-c40f-75ca-82c0-0b48aa8bab14','inventory.opening.post','demo-opening-post-D01','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9','8e5e8eed09715d14ea29463f44844021dc7e569ca3bce013e3c971d27624ab3c','01a23579-c3ff-75a1-9857-e4dac31a8ce5','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.253694Z\", \"total_qty\": \"13.000\", \"document_id\": \"01a23579-c3ff-75a1-9857-e4dac31a8ce5\", \"stock_event_id\": \"01a23579-c429-77f7-8efb-347a41bf8a74\", \"business_period_id\": null}','2026-12-02 06:38:22.255480','2026-12-02 06:38:22.223393','2026-12-02 06:38:22.255546'),('01a23579-c433-788f-a9fd-c0441748a788','inventory.opening.save','demo-opening-save-D02','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','0850b0f03da23828bcaf93704e0881a2e07f3040f89e28a689088ea5b11838de','01a23579-c435-7f2f-be25-91d52ba7959a','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\"}','2026-12-02 06:38:22.264737','2026-12-02 06:38:22.259570','2026-12-02 06:38:22.264811'),('01a23579-c43a-7ba9-8dd2-df5e83d97e6f','inventory.opening.post','demo-opening-post-D02','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7','e7b93b3dc36429105c3960301f1bbc536193e6cbdf65a37a48a42f12545ab99f','01a23579-c435-7f2f-be25-91d52ba7959a','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.286222Z\", \"total_qty\": \"6.250\", \"document_id\": \"01a23579-c435-7f2f-be25-91d52ba7959a\", \"stock_event_id\": \"01a23579-c44c-7083-9210-700e39463c47\", \"business_period_id\": null}','2026-12-02 06:38:22.288096','2026-12-02 06:38:22.266751','2026-12-02 06:38:22.288165'),('01a23579-c452-7c7a-bdc0-4808cf5f2d35','inventory.opening.save','demo-opening-save-D03','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','5a40b1d7f64a3114c5d2dd881600fe27d16007766877aa53eaee1cfe8e6ef059','01a23579-c455-72a7-bbba-b75e7aee259a','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\"}','2026-12-02 06:38:22.295599','2026-12-02 06:38:22.290806','2026-12-02 06:38:22.295666'),('01a23579-c459-7abc-8daa-4a7a5b501b9b','inventory.opening.post','demo-opening-post-D03','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','ccade024ffbe8e7a16d30490a30e586a146cd6468155f2944c460f11b62849ed','01a23579-c455-72a7-bbba-b75e7aee259a','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.312330Z\", \"total_qty\": \"0.000\", \"document_id\": \"01a23579-c455-72a7-bbba-b75e7aee259a\", \"stock_event_id\": \"01a23579-c467-74f5-a861-49d70eaf8b24\", \"business_period_id\": null}','2026-12-02 06:38:22.318678','2026-12-02 06:38:22.297693','2026-12-02 06:38:22.318757'),('01a23579-c472-7c7e-9d10-eec308e377d4','inventory.opening.save','demo-opening-save-D04','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2c1cf2fec827e473e635aad0da0189a86f96db3f5bf56c7feb4fe9baf9dcaa92','01a23579-c475-76c4-a936-c6b6ce39be77','{\"status\": \"DRAFT\", \"version\": 1, \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\"}','2026-12-02 06:38:22.327845','2026-12-02 06:38:22.322812','2026-12-02 06:38:22.327909'),('01a23579-c479-7acc-8f75-036a70f85baa','inventory.opening.post','demo-opening-post-D04','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16','80aaf312180cb9ef91ac7428f87c8872f620cfa7879b152decc540cc273f719a','01a23579-c475-76c4-a936-c6b6ce39be77','{\"status\": \"POSTED\", \"version\": 2, \"shift_id\": null, \"posted_at\": \"2026-12-02T06:38:22.342950Z\", \"total_qty\": \"5.000\", \"document_id\": \"01a23579-c475-76c4-a936-c6b6ce39be77\", \"stock_event_id\": \"01a23579-c485-7897-8896-9c9dbfc11e46\", \"business_period_id\": null}','2026-12-02 06:38:22.344637','2026-12-02 06:38:22.329698','2026-12-02 06:38:22.344703');
/*!40000 ALTER TABLE `request_results` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `role_permission` DISABLE KEYS */;
INSERT INTO `role_permission` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d55f-7ed0-8d62-1f21d879bfb5'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d564-731e-8e85-ded7f5a2d819'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d565-70f1-b5c4-d10216c09f0b'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d567-7497-95c3-bd52015b6f58'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d568-7e3d-8b0a-635a7dd1c540'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56a-71c2-846b-99333b1b5ef4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56b-7f4f-97d9-f3661f0c740d'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56c-78a7-b308-a1ef6322dd8c'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d56f-77ef-b4ea-14ee68318cca'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d570-7164-bfda-f53e2dd74105'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d572-7a87-9c69-26b05546b06a'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d574-7e10-95c0-e470cf30a0a8'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57b-7608-b55e-dafdc247d5b4'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57c-76a3-828d-cb046da3902e'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57d-7be7-b723-de47a2c0e3ab'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d57f-7f4f-9573-cb06b24b4421'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d580-7b3f-b3c6-fa711be08d6b'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d581-7439-96b5-466055730a00'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d581-7d3b-96b5-46605661e4e0'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d582-759d-a5a3-eaa93e11e2cb'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d582-7f2f-a5a3-eaa93e2ef121'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d583-7916-9282-88bcb0394f37'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d584-7312-83e2-5324a932d571'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d584-7c41-83e2-5324a94bb2e2'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d585-74ed-92ee-3fa11c7bade6'),('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d585-7d58-92ee-3fa11d3c6f1a'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56a-71c2-846b-99333b1b5ef4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d56f-77ef-b4ea-14ee68318cca'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d570-7164-bfda-f53e2dd74105'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57b-7608-b55e-dafdc247d5b4'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d580-7b3f-b3c6-fa711be08d6b'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d582-759d-a5a3-eaa93e11e2cb'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d568-7370-8b0a-635a7d627e61'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d569-7887-814b-e6cb7a4a7131'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56a-79b2-846b-99333bf713f5'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56b-719d-97d9-f3661e16c6a6'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56d-78b4-ad86-528f5bdf0c05'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d56e-7bef-8042-d7ffcac9fd96'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d570-7aa7-bfda-f53e2e9f4501'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d571-7297-bf9d-6df201f63c0f'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d571-7a72-bf9d-6df202f19188'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d572-727e-9c69-26b054c7ea45'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d573-72a3-90fe-3a2036f322f4'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d573-7ea3-90fe-3a2037376f0e'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d577-7d02-a91f-f57863205bad'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57a-75a1-b3b1-265479929fc8'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57b-7e20-b55e-dafdc2e10fd3'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57c-7f68-828d-cb046e7654f0'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d57f-7466-9573-cb06b1899132'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d580-7b3f-b3c6-fa711be08d6b');
/*!40000 ALTER TABLE `role_permission` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `role_user` DISABLE KEYS */;
INSERT INTO `role_user` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','01a2354c-d6f2-70f5-9edc-56764ee6c3e9'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-d833-7347-addb-f659d5dc7e36'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-da9b-7122-9ffb-79d04129501a'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5'),('01a2354c-d58a-7b60-83f2-33062343b25a','01a2354c-dfb5-7804-90bb-edb24079176f'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-d969-7445-b18e-1133141145f8'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-dbe3-7d70-98cf-589f4127bbdb'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-de57-7b0a-92f0-5585fdf0645c'),('01a2354c-d58b-7439-9133-58fababf23a3','01a2354c-e0f7-7cc8-b09a-010c92d41a84');
/*!40000 ALTER TABLE `role_user` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES ('01a2354c-d589-7a45-a8ec-6bdb86229f49','manager','Quản lý',1,'2026-12-02 05:49:17.577771','2026-12-02 05:49:17.577771'),('01a2354c-d58a-7b60-83f2-33062343b25a','leader','Trưởng điểm',1,'2026-12-02 05:49:17.578732','2026-12-02 05:49:17.578732'),('01a2354c-d58b-7439-9133-58fababf23a3','staff','Nhân viên',1,'2026-12-02 05:49:17.579279','2026-12-02 05:49:17.579279');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sale_correction_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_correction_lines` ENABLE KEYS */;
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
  CONSTRAINT `sale_corrections_source_check` CHECK (((char_length(trim(`reason`)) > 0) and regexp_like(`source_fingerprint`,_utf8mb4'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `sale_corrections` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_corrections` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sale_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_groups` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sale_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_items` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sale_return_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_return_lines` ENABLE KEYS */;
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
  CONSTRAINT `sale_returns_source_check` CHECK (((char_length(trim(`reason`)) > 0) and regexp_like(`source_fingerprint`,_utf8mb4'^[0-9a-f]{64}$')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `sale_returns` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_returns` ENABLE KEYS */;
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
  KEY `sales_site_shift_period_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `sales_site_posted_index` (`site_id`,`posted_at`,`id`),
  KEY `sales_period_site_index` (`business_period_id`,`site_id`,`id`),
  KEY `sales_customer_site_posted_index` (`customer_id`,`site_id`,`posted_at`),
  KEY `sales_seller_id_posted_at_index` (`seller_id`,`posted_at`),
  CONSTRAINT `sales_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_seller_id_foreign` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_site_shift_period_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `sales_kind_check` CHECK (((`sale_kind` in (_utf8mb4'RETAIL',_utf8mb4'WHOLESALE')) and ((`sale_kind` <> _utf8mb4'WHOLESALE') or (`customer_id` is not null)))),
  CONSTRAINT `sales_preview_check` CHECK (((char_length(`preview_fingerprint`) = 64) and regexp_like(`preview_fingerprint`,_utf8mb4'^[0-9a-f]{64}$'))),
  CONSTRAINT `sales_status_check` CHECK ((`status` = _utf8mb4'POSTED')),
  CONSTRAINT `sales_values_check` CHECK (((`version` >= 1) and (`total_qty` > 0) and (`total_amount` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `sales` DISABLE KEYS */;
/*!40000 ALTER TABLE `sales` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `shift_close_cost_lots` DISABLE KEYS */;
/*!40000 ALTER TABLE `shift_close_cost_lots` ENABLE KEYS */;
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `close_snapshots_id_site_unique` (`id`,`site_id`),
  UNIQUE KEY `shift_close_snapshots_shift_id_unique` (`shift_id`),
  UNIQUE KEY `shift_close_snapshots_stock_count_id_unique` (`stock_count_id`),
  KEY `close_snapshots_scope_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `shift_close_snapshots_closed_by_foreign` (`closed_by`),
  KEY `close_snapshots_count_scope_foreign` (`stock_count_id`,`site_id`,`shift_id`,`business_period_id`),
  CONSTRAINT `close_snapshots_count_scope_foreign` FOREIGN KEY (`stock_count_id`, `site_id`, `shift_id`, `business_period_id`) REFERENCES `stock_counts` (`id`, `site_id`, `shift_id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `close_snapshots_scope_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `shift_close_snapshots_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `close_snapshots_fingerprint_check` CHECK (regexp_like(`snapshot_fingerprint`,_utf8mb4'^[0-9a-f]{64}$')),
  CONSTRAINT `close_snapshots_values_check` CHECK (((`version` = 1) and (`stock_count_version` >= 1) and (`cutoff_total_qty` >= 0) and (`cutoff_sales_qty` >= 0) and (`cutoff_sales_amount` >= 0) and (`actual_total_qty` >= 0) and (`new_waste_total_qty` >= 0) and (`actual_total_qty` = ((`cutoff_total_qty` - `new_waste_total_qty`) + `adjustment_total_qty`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `shift_close_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `shift_close_snapshots` ENABLE KEYS */;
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
  CONSTRAINT `shifts_closed_check` CHECK ((((`status` = _utf8mb4'CLOSED') and (`closed_at` is not null) and (`closed_by` is not null) and (`closed_at` >= `opened_at`)) or ((`status` <> _utf8mb4'CLOSED') and (`closed_at` is null) and (`closed_by` is null)))),
  CONSTRAINT `shifts_mode_check` CHECK ((`operating_mode` in (_utf8mb4'STOCK_ONLY',_utf8mb4'STOCK_AND_CASH'))),
  CONSTRAINT `shifts_status_check` CHECK ((`status` in (_utf8mb4'OPEN',_utf8mb4'COUNTING',_utf8mb4'CLOSED'))),
  CONSTRAINT `shifts_version_check` CHECK ((`version` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `shifts` DISABLE KEYS */;
/*!40000 ALTER TABLE `shifts` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `sites` DISABLE KEYS */;
INSERT INTO `sites` VALUES ('01a2354c-d5a7-72ac-8514-650d94379ff9','D01','Điểm 1',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.253136',3,'2026-12-02 05:49:17.607215','2026-12-02 06:38:22.253227'),('01a2354c-d5a8-73c2-a1cd-01663e33eda7','D02','Điểm 2',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.285697',3,'2026-12-02 05:49:17.608319','2026-12-02 06:38:22.285796'),('01a2354c-d5ab-7497-ad0b-808eeae5c2e2','D03','Điểm 3',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.311677',3,'2026-12-02 05:49:17.611339','2026-12-02 06:38:22.311769'),('01a2354c-d5ac-70e1-b4e4-93691cae6a16','D04','Điểm 4',NULL,1,'READY_TO_OPERATE','2026-12-02 06:38:22.342481',3,'2026-12-02 05:49:17.612074','2026-12-02 06:38:22.342556');
/*!40000 ALTER TABLE `sites` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_balances` DISABLE KEYS */;
INSERT INTO `stock_balances` VALUES ('01a23579-c42c-77ef-b8c2-44977c81a592','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,1,'2026-12-02 06:38:22.252521','2026-12-02 06:38:22.252521'),('01a23579-c42c-7e62-b8c2-44977cf6e0c1','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,1,'2026-12-02 06:38:22.252912','2026-12-02 06:38:22.252912'),('01a23579-c44d-7235-b45d-ca8005c3e744','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,1,'2026-12-02 06:38:22.285156','2026-12-02 06:38:22.285156'),('01a23579-c44d-76ed-b45d-ca80067bcaa7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,1,'2026-12-02 06:38:22.285445','2026-12-02 06:38:22.285445'),('01a23579-c486-73d7-ad44-9f140e80e361','01a23579-c47d-790a-9e12-a8dd6d927317','01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,1,'2026-12-02 06:38:22.342258','2026-12-02 06:38:22.342258');
/*!40000 ALTER TABLE `stock_balances` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_condition_change_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_condition_change_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_condition_changes` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_condition_changes` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_count_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_count_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_counts` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_counts` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `stock_events` DISABLE KEYS */;
INSERT INTO `stock_events` VALUES ('01a23579-c429-77f7-8efb-347a41bf8a74','OPENING','OPENING','01a23579-c3ff-75a1-9857-e4dac31a8ce5','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.249360','f9d2900468e4d933a06f63c69674ca3fba57055c73c951419026fe175b04fd0d','2026-12-02 06:38:22.249526','2026-12-02 06:38:22.249526'),('01a23579-c44c-7083-9210-700e39463c47','OPENING','OPENING','01a23579-c435-7f2f-be25-91d52ba7959a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.283933','bc93ab4146307bb359792635e7e77652d0026a3313dbcab6554a33c613def02e','2026-12-02 06:38:22.284056','2026-12-02 06:38:22.284056'),('01a23579-c467-74f5-a861-49d70eaf8b24','OPENING','OPENING','01a23579-c455-72a7-bbba-b75e7aee259a','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.311112','fbc1f3699281024628e5a445bfbac0fa94d2819c367f7eedff23a1589d8d4a84','2026-12-02 06:38:22.311353','2026-12-02 06:38:22.311353'),('01a23579-c485-7897-8896-9c9dbfc11e46','OPENING','OPENING','01a23579-c475-76c4-a936-c6b6ce39be77','01a2354c-d6f2-70f5-9edc-56764ee6c3e9','2026-12-02 06:38:22.341443','8642001e49d066655acb4a41914cc0d5cdcc66767763d6d03f9cebed88c9e9dc','2026-12-02 06:38:22.341559','2026-12-02 06:38:22.341559');
/*!40000 ALTER TABLE `stock_events` ENABLE KEYS */;
DROP TABLE IF EXISTS `stock_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_locations` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `type` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SITE',
  `site_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  `updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_locations_site_unique` (`site_id`),
  UNIQUE KEY `stock_locations_site_id_unique` (`site_id`,`id`),
  CONSTRAINT `stock_locations_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_locations_type_check` CHECK ((`type` = _utf8mb4'SITE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `stock_locations` DISABLE KEYS */;
INSERT INTO `stock_locations` VALUES ('01a23579-c415-7a8b-82b2-0f30126f6ce2','SITE','01a2354c-d5a7-72ac-8514-650d94379ff9','2026-12-02 06:38:22.229704','2026-12-02 06:38:22.229704'),('01a23579-c43e-7f02-bbce-f02daf41552b','SITE','01a2354c-d5a8-73c2-a1cd-01663e33eda7','2026-12-02 06:38:22.270962','2026-12-02 06:38:22.270962'),('01a23579-c45d-7039-9f6c-7cb74dae6bec','SITE','01a2354c-d5ab-7497-ad0b-808eeae5c2e2','2026-12-02 06:38:22.301045','2026-12-02 06:38:22.301045'),('01a23579-c47d-790a-9e12-a8dd6d927317','SITE','01a2354c-d5ac-70e1-b4e4-93691cae6a16','2026-12-02 06:38:22.333594','2026-12-02 06:38:22.333594');
/*!40000 ALTER TABLE `stock_locations` ENABLE KEYS */;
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_movements_event_line_unique` (`event_id`,`line_no`),
  KEY `stock_movements_lot_id_foreign` (`lot_id`),
  KEY `stock_movements_event_foreign` (`event_id`,`event_type`),
  KEY `stock_movements_site_location_foreign` (`site_id`,`location_id`),
  KEY `stock_movements_site_shift_period_foreign` (`site_id`,`shift_id`,`business_period_id`),
  KEY `stock_movements_ledger_index` (`location_id`,`lot_id`,`condition`,`id`),
  CONSTRAINT `stock_movements_event_foreign` FOREIGN KEY (`event_id`, `event_type`) REFERENCES `stock_events` (`id`, `type`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_lot_id_foreign` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_id_foreign` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_location_foreign` FOREIGN KEY (`site_id`, `location_id`) REFERENCES `stock_locations` (`site_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_site_shift_period_foreign` FOREIGN KEY (`site_id`, `shift_id`, `business_period_id`) REFERENCES `shifts` (`site_id`, `id`, `business_period_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `stock_movements_condition_check` CHECK ((`condition` in (_utf8mb4'SELLABLE',_utf8mb4'HOLD'))),
  CONSTRAINT `stock_movements_qty_check` CHECK (((`qty_delta` <> 0) and (`line_no` >= 1))),
  CONSTRAINT `stock_movements_shift_check` CHECK ((((`event_type` = _utf8mb4'OPENING') and (`shift_id` is null) and (`business_period_id` is null)) or ((`event_type` <> _utf8mb4'OPENING') and (`shift_id` is not null) and (`business_period_id` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `stock_movements` DISABLE KEYS */;
INSERT INTO `stock_movements` VALUES ('01a23579-c42a-7b0a-8c2a-17d7da2e31d2','01a23579-c429-77f7-8efb-347a41bf8a74','OPENING',1,'01a2354c-d5a7-72ac-8514-650d94379ff9','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',12.500,NULL,NULL,'2026-12-02 06:38:22.250718','2026-12-02 06:38:22.250718'),('01a23579-c42c-71ca-b8c2-44977c5e2d5f','01a23579-c429-77f7-8efb-347a41bf8a74','OPENING',2,'01a2354c-d5a7-72ac-8514-650d94379ff9','01a23579-c415-7a8b-82b2-0f30126f6ce2','01a23579-c418-7b53-8d1c-d1e213d01a5f','HOLD',0.500,NULL,NULL,'2026-12-02 06:38:22.252140','2026-12-02 06:38:22.252140'),('01a23579-c44c-767a-9210-700e3970665c','01a23579-c44c-7083-9210-700e39463c47','OPENING',1,'01a2354c-d5a8-73c2-a1cd-01663e33eda7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c418-7b53-8d1c-d1e213d01a5f','SELLABLE',4.000,NULL,NULL,'2026-12-02 06:38:22.284420','2026-12-02 06:38:22.284420'),('01a23579-c44c-7cd9-9210-700e397c2a81','01a23579-c44c-7083-9210-700e39463c47','OPENING',2,'01a2354c-d5a8-73c2-a1cd-01663e33eda7','01a23579-c43e-7f02-bbce-f02daf41552b','01a23579-c442-7c8f-8569-8766363048bd','SELLABLE',2.250,NULL,NULL,'2026-12-02 06:38:22.284819','2026-12-02 06:38:22.284819'),('01a23579-c485-7e35-8896-9c9dc02e3fc2','01a23579-c485-7897-8896-9c9dbfc11e46','OPENING',1,'01a2354c-d5ac-70e1-b4e4-93691cae6a16','01a23579-c47d-790a-9e12-a8dd6d927317','01a23579-c47e-7f3f-adb1-5c70a71d3953','HOLD',5.000,NULL,NULL,'2026-12-02 06:38:22.341902','2026-12-02 06:38:22.341902');
/*!40000 ALTER TABLE `stock_movements` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `suppliers` DISABLE KEYS */;
INSERT INTO `suppliers` VALUES ('01a2354c-e103-7bef-a870-f68a8e1e99d1','DEMO_NCC','Nhà cung cấp thử','0900000001',NULL,'Dữ liệu mẫu để kiểm tra CRM.',NULL,1,1,'2026-12-02 05:49:20.515774','2026-12-02 05:49:20.515774');
/*!40000 ALTER TABLE `suppliers` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `user_sites` DISABLE KEYS */;
INSERT INTO `user_sites` VALUES ('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','01a2354c-d5ac-70e1-b4e4-93691cae6a16'),('01a2354c-d833-7347-addb-f659d5dc7e36','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-d969-7445-b18e-1133141145f8','01a2354c-d5a7-72ac-8514-650d94379ff9'),('01a2354c-da9b-7122-9ffb-79d04129501a','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-dbe3-7d70-98cf-589f4127bbdb','01a2354c-d5a8-73c2-a1cd-01663e33eda7'),('01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-de57-7b0a-92f0-5585fdf0645c','01a2354c-d5ab-7497-ad0b-808eeae5c2e2'),('01a2354c-dfb5-7804-90bb-edb24079176f','01a2354c-d5ac-70e1-b4e4-93691cae6a16'),('01a2354c-e0f7-7cc8-b09a-010c92d41a84','01a2354c-d5ac-70e1-b4e4-93691cae6a16');
/*!40000 ALTER TABLE `user_sites` ENABLE KEYS */;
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES ('01a2354c-d6f2-70f5-9edc-56764ee6c3e9','Quản lý','manager@marketcrm.test',NULL,'$2y$12$zVRH1XvbGUm10z3BB6uK4.gfbm1ZHom5FmbCqiVEOROVOd4LMgOHO',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:17.938157','2026-12-02 05:49:17.938157',1),('01a2354c-d833-7347-addb-f659d5dc7e36','Trưởng điểm 1','leader.1@marketcrm.test',NULL,'$2y$12$3lz5zHo7BtkDUhaZVBiQO.ChGLjEU.q2YXWDYZXwr41yNsdmvCJni',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.259386','2026-12-02 05:49:18.259386',1),('01a2354c-d969-7445-b18e-1133141145f8','Nhân viên 1','staff.1@marketcrm.test',NULL,'$2y$12$Pv9wZVhziWG79UpX3f9lQ.onBswb1XG0sv3jHKc4v51Vr/aLUC7zu',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.569330','2026-12-02 05:49:18.569330',1),('01a2354c-da9b-7122-9ffb-79d04129501a','Trưởng điểm 2','leader.2@marketcrm.test',NULL,'$2y$12$VyPAJ9ECh3gtiSkz.8GR/eDEZO7wfrLP2V0oEDQIDiIxcROP57STy',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:18.875283','2026-12-02 05:49:18.875283',1),('01a2354c-dbe3-7d70-98cf-589f4127bbdb','Nhân viên 2','staff.2@marketcrm.test',NULL,'$2y$12$QGPcGo0sMBjvGC/OvTRESu7Uz7HRMdDXf4Lceu8db70aGe6wu63rG',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.203935','2026-12-02 05:49:19.203935',1),('01a2354c-dd2a-7ab8-8c0b-761fb1f7bef5','Trưởng điểm 3','leader.3@marketcrm.test',NULL,'$2y$12$NeoxQuDrag2es0g4wRviYudziF9867pT8IsJY8D.wHyqP4NuTlyBm',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.530766','2026-12-02 05:49:19.530766',1),('01a2354c-de57-7b0a-92f0-5585fdf0645c','Nhân viên 3','staff.3@marketcrm.test',NULL,'$2y$12$bYdzdnVILQxJtsG60ZvRgOG8qYQ2SqqQUQa6fbXHZEOYm94hCr1H6',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:19.831761','2026-12-02 05:49:19.831761',1),('01a2354c-dfb5-7804-90bb-edb24079176f','Trưởng điểm 4','leader.4@marketcrm.test',NULL,'$2y$12$KiCt2mpjbYRnMNXMA9JS.ecRHVG.VFKG2uNjw.rryvDJTOHPGOVDW',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:20.181609','2026-12-02 05:49:20.181609',1),('01a2354c-e0f7-7cc8-b09a-010c92d41a84','Nhân viên 4','staff.4@marketcrm.test',NULL,'$2y$12$ze0WAjmiC1jbB3KNi4yUSu4s9A/.En9Jpm.IPkFrV3Le.wibd6Cuq',NULL,NULL,NULL,1,NULL,'2026-12-02 05:49:20.503868','2026-12-02 05:49:20.503868',1);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `waste_document_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `waste_document_lines` ENABLE KEYS */;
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

/*!40000 ALTER TABLE `waste_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `waste_documents` ENABLE KEYS */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

