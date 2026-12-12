/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `audits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `event` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_id` bigint unsigned NOT NULL,
  `old_values` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `new_values` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(1023) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tags` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audits_auditable_type_auditable_id_index` (`auditable_type`,`auditable_id`),
  KEY `audits_user_id_user_type_index` (`user_id`,`user_type`),
  KEY `idx_auditable_event` (`auditable_type`,`auditable_id`,`event`),
  KEY `idx_audit_user_date` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `export_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `export_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `filename` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `export_type` enum('standard_users','rules_users','vehicle_inventory','custom') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'standard_users',
  `total_records` int NOT NULL DEFAULT '0',
  `filters` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `file_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` int DEFAULT NULL,
  `status` enum('pending','processing','success','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `duration_seconds` int DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `downloaded_at` timestamp NULL DEFAULT NULL,
  `download_count` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `export_logs_user_id_index` (`user_id`),
  KEY `export_logs_export_type_index` (`export_type`),
  KEY `export_logs_status_index` (`status`),
  KEY `export_logs_created_at_index` (`created_at`),
  KEY `export_logs_downloaded_at_index` (`downloaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `filename` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_path` varchar(255) DEFAULT NULL,
  `import_type` varchar(50) NOT NULL DEFAULT 'custom',
  `total_records` int NOT NULL DEFAULT '0',
  `processed_count` int unsigned NOT NULL DEFAULT '0',
  `imported_count` int NOT NULL DEFAULT '0',
  `skipped_count` int NOT NULL DEFAULT '0',
  `errors_count` int NOT NULL DEFAULT '0',
  `stats` json DEFAULT NULL,
  `errors` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `warnings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `error_message` text,
  `status` varchar(20) NOT NULL DEFAULT 'queued',
  `duration_seconds` int DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_logs_user_id_index` (`user_id`),
  KEY `import_logs_import_type_index` (`import_type`),
  KEY `import_logs_status_index` (`status`),
  KEY `import_logs_created_at_index` (`created_at`),
  KEY `import_logs_import_type_id_index` (`import_type`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_sheet_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_sheet_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sheet_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cut_off_date` date DEFAULT NULL,
  `consumption_frequency` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consumption_date` date DEFAULT NULL,
  `consumption_time` time DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `import_sheet_settings_source_sheet_key_unique` (`source`,`sheet_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `model_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  `uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `collection_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `disk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `conversions_disk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `size` bigint unsigned NOT NULL,
  `manipulations` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `custom_properties` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `generated_conversions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `responsive_images` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `order_column` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `media_uuid_unique` (`uuid`),
  KEY `media_model_type_model_id_index` (`model_type`,`model_id`),
  KEY `media_order_column_index` (`order_column`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Login handle. Immutable after creation.',
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash',
  `password_changed_at` timestamp NULL DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `user_type` enum('Emp','Cust','DSA','Insurer','Associate') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Emp',
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Soft ref → xlr8_admin_person.person_code',
  `emp_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Soft ref → xlr8_admin_employee.code. Null for non-Emp users.',
  `user_type_id` bigint unsigned DEFAULT NULL COMMENT 'Legacy ref to xlr8_iam_user_type. Keep until RBAC fully migrated.',
  `avatar` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `bypass_data_scoping` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'If true, user bypasses all data scoping filters',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_username_unique` (`username`),
  KEY `users_person_code_index` (`person_code`),
  KEY `users_employee_code_index` (`emp_code`),
  KEY `users_user_type_index` (`user_type`),
  KEY `users_is_active_index` (`is_active`),
  KEY `idx_user_person` (`person_code`),
  KEY `idx_user_emp` (`emp_code`),
  KEY `users_bypass_data_scoping_index` (`bypass_data_scoping`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_branch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_branch` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `branch_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Short code used across org tables',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `phone` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `city` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pincode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'India',
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `is_head_office` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branches_code_unique` (`code`),
  KEY `branches_code_index` (`code`),
  KEY `branches_is_active_index` (`is_active`),
  KEY `idx_branch_code` (`code`),
  KEY `idx_branch_active` (`is_active`),
  KEY `idx_branch_created_by` (`created_by`),
  KEY `idx_branch_updated_by` (`updated_by`),
  KEY `idx_xlr8_admin_branch_branch_code` (`branch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_department`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_department` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `parent_department_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `head_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_code_unique` (`code`),
  KEY `departments_code_index` (`code`),
  KEY `departments_parent_department_id_index` (`parent_department_code`),
  KEY `departments_branch_id_index` (`branch_code`),
  KEY `departments_is_active_index` (`is_active`),
  KEY `idx_dept_code` (`code`),
  KEY `idx_dept_parent` (`parent_department_code`),
  KEY `idx_dept_active` (`is_active`),
  KEY `idx_dept_created_by` (`created_by`),
  KEY `idx_dept_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_desig_dept_tree`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_desig_dept_tree` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tree_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'e.g. SLS-SHW-FSC or SLS-BM',
  `desig_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `dept_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `div_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reports_to_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Self-ref via tree_code — Eloquent only, no FK',
  `display_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `level` tinyint NOT NULL DEFAULT '1' COMMENT '1=entry, higher=senior',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_admin_desig_dept_tree_tree_code_unique` (`tree_code`),
  KEY `idx_ddt_tree_code` (`tree_code`),
  KEY `idx_ddt_desig_code` (`desig_code`),
  KEY `idx_ddt_dept_div` (`dept_code`,`div_code`),
  KEY `idx_ddt_reports_to` (`reports_to_code`),
  KEY `idx_ddt_level` (`level`),
  KEY `idx_ddt_active` (`is_active`),
  KEY `idx_ddt_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_designation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_designation` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'web',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `hierarchy_level` int NOT NULL DEFAULT '0',
  `rank` tinyint unsigned NOT NULL DEFAULT '0' COMMENT 'Rank within hierarchy_level for tie-breaking',
  `category` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'e.g. Sales, Service, Admin, Management',
  `is_top_mgmt` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True for DP, VP, CEO, GM, AGM — bypasses standard data-scope restrictions',
  `parent_desig_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `designations_code_unique` (`code`),
  KEY `designations_code_index` (`code`),
  KEY `designations_is_active_index` (`is_active`),
  KEY `idx_desig_hierarchy` (`hierarchy_level`),
  KEY `idx_desig_rank` (`rank`),
  KEY `idx_desig_active` (`is_active`),
  KEY `idx_desig_created_by` (`created_by`),
  KEY `idx_desig_top_mgmt` (`is_top_mgmt`),
  KEY `idx_desig_parent_code` (`parent_desig_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_division`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_division` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dept_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Code-based soft ref → xlr8_admin_department.code',
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `head_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `divisions_code_unique` (`code`),
  KEY `divisions_code_index` (`code`),
  KEY `divisions_is_active_index` (`is_active`),
  KEY `idx_div_code` (`code`),
  KEY `idx_div_active` (`is_active`),
  KEY `idx_div_created_by` (`created_by`),
  KEY `idx_division_dept_code` (`dept_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_employee`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_employee` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Employee code e.g. BMPL-0001. Used as FK everywhere.',
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Soft ref → xlr8_admin_person.person_code',
  `desig_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `designation_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_branch_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_dept_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Ref → xlr8_admin_department.code',
  `primary_div_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Ref → xlr8_admin_division.code',
  `primary_loc_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vertical_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_segment_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reporting_manager_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'FK → xlr8_admin_employee.code (default reporting manager)',
  `oem_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'OEM / manufacturer portal employee ID',
  `mile_id` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'OEM Mile platform employee ID. CNS (Consultant) designation only. NULL for all other designations.',
  `mile_training_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mile_training_expiry` date DEFAULT NULL,
  `actual_skill_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expense_rule_approval` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expense_authenticator` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cug_sim_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hrms_employee_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hrms_employee_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `office_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `employment_type` enum('permanent','probation','apprentice','contract','temporary') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'permanent',
  `employment_status` enum('active','inactive','separated','terminated','absconded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `joining_date` date DEFAULT NULL,
  `confirmation_date` date DEFAULT NULL,
  `separation_date` date DEFAULT NULL,
  `separation_reason` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `blood_group` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nationality` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Indian',
  `father_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mother_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passport_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_of_children` tinyint unsigned DEFAULT NULL,
  `marriage_date` date DEFAULT NULL,
  `biometric_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pf_eligible` tinyint(1) NOT NULL DEFAULT '0',
  `pf_reg_type` enum('new','existing') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pf_number` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uan_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pf_joining_date` date DEFAULT NULL,
  `eps_membership` tinyint(1) NOT NULL DEFAULT '0',
  `abry_eligible` tinyint(1) NOT NULL DEFAULT '0',
  `esi_eligible` tinyint(1) NOT NULL DEFAULT '0',
  `esi_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pt_establishment_id` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lwf_eligible` tinyint(1) NOT NULL DEFAULT '0',
  `salary_payment_mode` enum('bank','cash','cheque') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bank',
  `salary_structure_type` enum('statutory_limit','above_statutory_limit') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'statutory_limit',
  `shift_type` enum('flexible','fixed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'flexible',
  `shift_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'e.g. Open | 08:45 AM TO 07:00 PM',
  `late_arrival_window` smallint unsigned DEFAULT '30' COMMENT 'Allowed late arrival in minutes',
  `early_going_window` smallint unsigned DEFAULT '15' COMMENT 'Allowed early exit in minutes',
  `leave_rule` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `week_off` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Sunday',
  `wo_work_compensation` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Whether week-off working earns compensatory off',
  `comp_off_applicable` tinyint(1) NOT NULL DEFAULT '0',
  `reporting_emp_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Default reporting manager employee code',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_admin_employee_code_unique` (`code`),
  UNIQUE KEY `xlr8_admin_employee_uan_number_unique` (`uan_number`),
  UNIQUE KEY `xlr8_admin_employee_esi_number_unique` (`esi_number`),
  KEY `xlr8_admin_employee_person_code_index` (`person_code`),
  KEY `xlr8_admin_employee_primary_branch_code_index` (`primary_branch_code`),
  KEY `xlr8_admin_employee_primary_dept_code_index` (`primary_dept_code`),
  KEY `xlr8_admin_employee_primary_div_code_index` (`primary_div_code`),
  KEY `xlr8_admin_employee_desig_code_index` (`desig_code`),
  KEY `xlr8_admin_employee_employment_status_index` (`employment_status`),
  KEY `xlr8_admin_employee_employment_type_index` (`employment_type`),
  KEY `xlr8_admin_employee_reporting_emp_code_index` (`reporting_emp_code`),
  KEY `idx_emp_code` (`code`),
  KEY `idx_emp_person_code` (`person_code`),
  KEY `idx_emp_desig_code` (`desig_code`),
  KEY `idx_emp_branch` (`primary_branch_code`),
  KEY `idx_emp_dept` (`primary_dept_code`),
  KEY `idx_emp_loc` (`primary_loc_code`),
  KEY `idx_emp_status_type` (`employment_status`,`employment_type`),
  KEY `idx_emp_joining` (`joining_date`),
  KEY `idx_emp_mile_id` (`mile_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_employee_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_employee_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `emp_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `designation_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_branch_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_loc_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_dept_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_div_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vertical_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reporting_manager_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scopes` json DEFAULT NULL,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `change_reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `emp_history_emp_date` (`emp_code`,`effective_from`),
  KEY `emp_history_desig` (`designation_code`),
  KEY `emp_history_branch_loc` (`primary_branch_code`,`primary_loc_code`),
  KEY `xlr8_admin_employee_history_emp_code_index` (`emp_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_location` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `branch_code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `phone` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `city` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pincode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_sales_location` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True if this location handles new vehicle retail sales',
  `is_workshop` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True if this location has a vehicle service / repair workshop',
  `is_parts_location` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True if this location stocks and retails spare parts',
  `is_stock_location` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'True if vehicles are physically stocked / dispatched from here',
  `is_office_only` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Administrative / back-office only — no sales, workshop, or parts activity',
  `is_mwh` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Mother Warehouse — central hub for spare parts distribution to sub-locations',
  `is_lmmws` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'LMM Workshop — dedicated service point for Light & Medium Motor vehicle segment',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `locations_code_unique` (`code`),
  KEY `locations_code_index` (`code`),
  KEY `locations_branch_id_index` (`branch_code`),
  KEY `locations_is_active_index` (`is_active`),
  KEY `idx_loc_branch_active` (`branch_code`,`is_active`),
  KEY `idx_loc_created_by` (`created_by`),
  KEY `idx_loc_updated_by` (`updated_by`),
  KEY `idx_loc_type_flags` (`branch_code`,`is_sales_location`,`is_workshop`,`is_parts_location`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_person`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_person` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Immutable natural key. PAN/Aadhaar for individual; PAN/TAN for legal entity.',
  `entity_type` enum('individual','legal_entity') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'individual',
  `salutation` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `first_name` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `middle_name` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_name` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `display_name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` enum('Male','Female','Other','Prefer not to say') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `marital_status` enum('Single','Married','Divorced','Widowed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spouse_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `aadhaar_no` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `aadhaar_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pan_no` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `pan_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tan_no` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'For legal entities / deductors',
  `gst_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extra_data` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_admin_person_person_code_unique` (`person_code`),
  UNIQUE KEY `xlr8_admin_person_tan_no_unique` (`tan_no`),
  UNIQUE KEY `xlr8_admin_person_gst_no_unique` (`gst_no`),
  UNIQUE KEY `xlr8_admin_person_aadhaar_hash_unique` (`aadhaar_hash`),
  UNIQUE KEY `xlr8_admin_person_pan_hash_unique` (`pan_hash`),
  KEY `xlr8_admin_person_entity_type_index` (`entity_type`),
  KEY `xlr8_admin_person_first_name_index` (`first_name`),
  KEY `xlr8_admin_person_last_name_index` (`last_name`),
  KEY `idx_person_code` (`person_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_person_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_person_addresses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Soft ref → xlr8_admin_person.person_code',
  `address_type` enum('Primary','Office','Home','Alternate','Permanent') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Primary' COMMENT 'One Primary per person_code.',
  `address_line_1` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_line_2` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `landmark` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `taluka` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'India',
  `pincode` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person_address_type` (`person_code`,`address_type`),
  KEY `xlr8_admin_person_addresses_person_code_index` (`person_code`),
  KEY `xlr8_admin_person_addresses_pincode_index` (`pincode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_person_banking_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_person_banking_details` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Soft ref → xlr8_admin_person.person_code',
  `account_type` enum('Primary','Secondary','Joint','Trust') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Primary' COMMENT 'One Primary per person_code.',
  `bank_name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_number` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_holder_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ifsc_code` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `micr_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_nature` enum('Savings','Current','Salary','NRO','NRE') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Savings',
  `is_verified` tinyint(1) NOT NULL DEFAULT '0',
  `verified_at` timestamp NULL DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person_bank_account_type` (`person_code`,`account_type`),
  KEY `xlr8_admin_person_banking_details_person_code_index` (`person_code`),
  KEY `xlr8_admin_person_banking_details_ifsc_code_index` (`ifsc_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_person_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_person_contacts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Soft ref → xlr8_admin_person.person_code',
  `data_type` enum('Mobile','Email','Landline','Fax') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_type` enum('Primary','Alternate','Office','Home','Emergency') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Only ONE Primary allowed per (person_code, data_type).',
  `contact_detail` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Actual phone number or email address',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person_contact_data_type` (`person_code`,`data_type`,`contact_type`),
  KEY `xlr8_admin_person_contacts_person_code_index` (`person_code`),
  KEY `xlr8_admin_person_contacts_person_code_data_type_index` (`person_code`,`data_type`),
  KEY `xlr8_admin_person_contacts_contact_detail_index` (`contact_detail`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_person_user_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_person_user_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `user_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `meta` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person_user_type` (`person_code`,`user_type`,`deleted_at`),
  KEY `xlr8_admin_person_user_types_person_code_index` (`person_code`),
  KEY `xlr8_admin_person_user_types_user_id_index` (`user_id`),
  KEY `xlr8_admin_person_user_types_user_type_index` (`user_type`),
  KEY `xlr8_admin_person_user_types_is_primary_is_active_index` (`is_primary`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_user_reporting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_user_reporting` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `topic` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_levels` tinyint unsigned DEFAULT NULL COMMENT 'Maximum reporting depth allowed for this topic (null = use system default)',
  `extra_data` json DEFAULT NULL COMMENT 'Flexible data: bargain_power, insurance_od_limit, discount_limit, etc.',
  `reports_to_user_id` bigint unsigned NOT NULL,
  `scope_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scope_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `from_date` date DEFAULT NULL,
  `to_date` date DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_topic_scope` (`user_id`,`topic`,`scope_type`,`scope_code`),
  KEY `xlr8_admin_user_reporting_user_id_topic_is_active_index` (`user_id`,`topic`,`is_active`),
  KEY `xlr8_admin_user_reporting_reports_to_user_id_index` (`reports_to_user_id`),
  CONSTRAINT `xlr8_admin_user_reporting_reports_to_user_id_foreign` FOREIGN KEY (`reports_to_user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `xlr8_admin_user_reporting_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_user_scopes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_user_scopes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `scope_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'branch, location, department, division, vertical, segment, sub_segment, model, variant',
  `scope_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `from_date` date DEFAULT NULL,
  `to_date` date DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_scope` (`user_id`,`scope_type`,`scope_code`),
  KEY `idx_user_active_scopes` (`user_id`,`is_active`),
  KEY `idx_scope_lookup` (`scope_type`,`scope_code`,`is_active`),
  KEY `idx_user_scope_type` (`user_id`,`scope_type`),
  CONSTRAINT `xlr8_admin_user_scopes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_admin_vertical`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_admin_vertical` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `vert_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Short code used across org tables',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `verticals_code_unique` (`code`),
  KEY `verticals_code_index` (`code`),
  KEY `verticals_is_active_index` (`is_active`),
  KEY `idx_vert_code` (`code`),
  KEY `idx_vert_active` (`is_active`),
  KEY `idx_vert_created_by` (`created_by`),
  KEY `idx_xlr8_admin_vertical_vert_code` (`vert_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_counter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_counter` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `ask_revision` int unsigned NOT NULL,
  `level_no` smallint unsigned NOT NULL,
  `actor_id` bigint unsigned NOT NULL,
  `value` decimal(15,2) NOT NULL,
  `remark` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_approval_counter_request_id_ask_revision_index` (`request_id`,`ask_revision`),
  KEY `xlr8_approval_counter_request_id_index` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `ask_revision` int unsigned DEFAULT NULL,
  `level_no` smallint unsigned DEFAULT NULL,
  `value` decimal(15,2) DEFAULT NULL,
  `data` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_approval_event_type_created_at_index` (`type`,`created_at`),
  KEY `xlr8_approval_event_request_id_index` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_request` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` bigint unsigned NOT NULL,
  `topic_code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `topic_title` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_key` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mode` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `requester_id` bigint unsigned NOT NULL,
  `value_type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `asked` decimal(15,2) NOT NULL DEFAULT '0.00',
  `ask_revision` int unsigned NOT NULL DEFAULT '1',
  `scope` json DEFAULT NULL,
  `snapshot` json NOT NULL,
  `status` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'OPEN',
  `effective_level` smallint unsigned DEFAULT NULL,
  `effective_value` decimal(15,2) DEFAULT NULL,
  `effective_actor_id` bigint unsigned DEFAULT NULL,
  `current_level` smallint unsigned DEFAULT NULL,
  `auto_accepted` tinyint(1) NOT NULL DEFAULT '0',
  `branch_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fy` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `closed_by` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_approval_request_source_type_source_id_index` (`source_type`,`source_id`),
  KEY `xlr8_approval_request_topic_id_index` (`topic_id`),
  KEY `xlr8_approval_request_topic_code_index` (`topic_code`),
  KEY `xlr8_approval_request_item_key_index` (`item_key`),
  KEY `xlr8_approval_request_requester_id_index` (`requester_id`),
  KEY `xlr8_approval_request_status_index` (`status`),
  KEY `xlr8_approval_request_branch_code_index` (`branch_code`),
  KEY `xlr8_approval_request_fy_index` (`fy`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_rule` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` bigint unsigned NOT NULL,
  `company_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zone_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desk_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permit_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `channel_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `valid_from` date DEFAULT NULL,
  `valid_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `note` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_batch` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_approval_rule_topic_id_is_active_index` (`topic_id`,`is_active`),
  KEY `xlr8_approval_rule_topic_id_index` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_rule_level`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_rule_level` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `rule_id` bigint unsigned NOT NULL,
  `level_no` smallint unsigned NOT NULL,
  `designation_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_ids` json DEFAULT NULL,
  `value_type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'AMOUNT',
  `std_value` decimal(15,2) DEFAULT NULL,
  `min_value` decimal(15,2) DEFAULT NULL,
  `max_value` decimal(15,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_approval_rule_level` (`rule_id`,`level_no`),
  KEY `xlr8_approval_rule_level_rule_id_index` (`rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_approval_topic`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_approval_topic` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `title` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_key` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mode` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value_type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_mandatory` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_approval_topic_code_unique` (`code`),
  UNIQUE KEY `xlr8_approval_topic_item_key_unique` (`item_key`),
  KEY `xlr8_approval_topic_parent_id_index` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_amount`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_amount` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bid` bigint DEFAULT NULL,
  `enq_id` bigint DEFAULT NULL,
  `date` date NOT NULL,
  `type` int DEFAULT NULL,
  `type_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `jv_cat` int DEFAULT NULL,
  `account_of` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `amount` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trans_date` date DEFAULT NULL,
  `trans_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `instrument_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bank` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `hypo` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `chassis_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `vh_rgn_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `otf_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `location` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `care_of_type` int DEFAULT NULL,
  `care_of` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `address` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mobile` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `alternate_mobile` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `used_model` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `used_rgn_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `from_dept` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `to_dept` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `exist_receipt_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `party_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `remarks` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkamt_bid` (`bid`),
  KEY `idx_bkamt_type_date` (`type`,`date`),
  KEY `xlr8_booking_amount_type_number_index` (`type_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_delivered`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_delivered` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bid` int NOT NULL,
  `verification` int DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkdel_bid` (`bid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_dsa_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_dsa_master` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `pincode` int DEFAULT NULL,
  `dlocation` varchar(35) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `state` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `firm_name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `firm_gst` varchar(18) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `alt_mobile` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bank_name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `account_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ifsc` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_exchange`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_exchange` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bid` int NOT NULL,
  `vh_id` int NOT NULL,
  `purchase_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `verification_status` int NOT NULL,
  `case_status` int NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkexc_bid` (`bid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_finance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_finance` (
  `id` int NOT NULL AUTO_INCREMENT,
  `enq_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bid` int DEFAULT NULL,
  `vh_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `fin_mode` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `financier` int DEFAULT NULL,
  `loan_status` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `verification_status` int NOT NULL,
  `case_status` int NOT NULL,
  `case_lost_reason` int DEFAULT NULL,
  `instrument_type` int DEFAULT NULL,
  `instrument_ref_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `loan_amount` int DEFAULT NULL,
  `margin` int DEFAULT NULL,
  `file_charge` int DEFAULT NULL,
  `subvention_amount` decimal(15,2) DEFAULT NULL,
  `fin_loan_amount` int DEFAULT NULL,
  `payout_category` tinyint(1) DEFAULT '1',
  `nopayout_reason` int DEFAULT NULL,
  `expected_payout_pct` decimal(8,4) DEFAULT NULL,
  `gst_included` decimal(3,2) DEFAULT NULL,
  `inv1_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv1_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv1_prov_gst` decimal(15,2) DEFAULT NULL,
  `inv2_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv2_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv2_prov_gst` decimal(15,2) DEFAULT NULL,
  `consideration_no_gst` decimal(15,2) DEFAULT NULL,
  `difference` decimal(15,2) DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkfin_bid` (`bid`),
  KEY `idx_bkfin_enq_no` (`enq_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_financier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_financier` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `short_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_insurance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_insurance` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bid` int DEFAULT NULL,
  `source` int DEFAULT NULL,
  `insurer` int DEFAULT NULL,
  `insurer_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pol_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pol_date` date DEFAULT NULL,
  `pol_type` int DEFAULT NULL,
  `pol_tenure` int DEFAULT NULL,
  `policy_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `insured_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mob_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `rgn_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `yom` int DEFAULT NULL,
  `ncb` int DEFAULT NULL,
  `vh_class` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pol_effective_date` date DEFAULT NULL,
  `pol_expiry_date` date DEFAULT NULL,
  `product_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `model` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `vh_body_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `fuel` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `vin` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `engine_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_date` date DEFAULT NULL,
  `payment_generation` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `payment_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `od_discount` int DEFAULT NULL,
  `total_idv` bigint DEFAULT NULL,
  `addon_prem_a` int DEFAULT NULL,
  `netod_prem_a` int DEFAULT NULL,
  `net_prem` int DEFAULT NULL,
  `imt23` int DEFAULT NULL,
  `gross_prem` int DEFAULT NULL,
  `prev_pol_no` int DEFAULT NULL,
  `prev_insurance_company` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `own_dmg_cover_start` date DEFAULT NULL,
  `own_dmg_cover_end` date DEFAULT NULL,
  `liability_cover_start` date DEFAULT NULL,
  `liability_cover_end` date DEFAULT NULL,
  `cpa_cover_start` date DEFAULT NULL,
  `cpa_cover_end` date DEFAULT NULL,
  `64vb_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bundle_addon` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkins_bid` (`bid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_insurer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_insurer` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `short_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_master` (
  `id` int NOT NULL AUTO_INCREMENT,
  `enq_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `enquiry_id` bigint unsigned DEFAULT NULL,
  `quotation_id` int DEFAULT NULL,
  `b_type` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Active',
  `b_cat` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'Individual',
  `b_mode` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `col_type` int NOT NULL DEFAULT '1',
  `col_by` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `sap_no` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dms_no` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `b_source` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dsa_id` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `online_bk_ref_no` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `booking_date` date DEFAULT NULL,
  `receipt_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `booking_amount` int DEFAULT NULL,
  `payment_mode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pan_no` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `adhar_no` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `gstn` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dms_otf` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `order` int DEFAULT '0',
  `otf_date` date DEFAULT NULL,
  `dms_so` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cpd` date DEFAULT NULL,
  `mapped` int NOT NULL DEFAULT '0',
  `chassis_no` varchar(18) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '0',
  `del_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '1',
  `del_date` date DEFAULT NULL,
  `inv_no` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv_date` date DEFAULT NULL,
  `votf_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0=Not Started, 1=VOTF In Progress, 2=Ready to Invoice, 3=Completed',
  `dealer_inv_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dealer_inv_date` date DEFAULT NULL,
  `cancel_date` date DEFAULT NULL,
  `refund_request_date` date DEFAULT NULL,
  `refund_date` date DEFAULT NULL,
  `refund_rejection_date` date DEFAULT NULL,
  `dealer_status` int NOT NULL DEFAULT '0',
  `pending` int NOT NULL DEFAULT '0',
  `pending_remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `retail` int NOT NULL DEFAULT '0',
  `payout` int DEFAULT '0',
  `status` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  `sale_type` tinyint unsigned DEFAULT NULL,
  `body_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `final_data` json DEFAULT NULL,
  `votf_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `consultant` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `buyer_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `accessories` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `segment_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `sub_segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `location_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `branch_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id`),
  KEY `xlr8_booking_master_consultant_index` (`consultant`),
  KEY `xlr8_booking_master_segment_code_index` (`segment_code`),
  KEY `idx_booking_master_branch_code` (`branch_code`),
  KEY `idx_booking_master_location_code` (`location_code`),
  KEY `idx_booking_master_model_code` (`model_code`),
  KEY `idx_bkm_status_date` (`status`,`booking_date`),
  KEY `xlr8_booking_master_enquiry_id_index` (`enquiry_id`),
  KEY `xlr8_booking_master_votf_no_index` (`votf_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_refund`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_refund` (
  `id` int NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `entity_id` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `person_id` int DEFAULT NULL,
  `bank_name` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `branch_name` varchar(35) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `account_type` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `account_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `holder_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `ifsc_code` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `req_date` date NOT NULL,
  `req_by` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `ref_date` date DEFAULT NULL,
  `ref_by` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `transaction_details` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mode` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `amount` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `details` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkref_entity` (`entity_type`,`entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_rto`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_rto` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bid` int DEFAULT NULL,
  `trade_used` int DEFAULT NULL,
  `sale_type` int DEFAULT NULL,
  `permit` int DEFAULT NULL,
  `body_type` int DEFAULT NULL,
  `rgn_type` int DEFAULT NULL,
  `rgn_no_type` int DEFAULT NULL,
  `trc_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trc_payment_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trc_amount` bigint DEFAULT NULL,
  `trc_trans_date` date DEFAULT NULL,
  `app_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tax_amount` bigint DEFAULT NULL,
  `tax_trans_date` date DEFAULT NULL,
  `tax_payment_bank_ref_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dms_otf` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `customer_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `model_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `variant_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `chassis_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `hsrp_location` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `order_date` date DEFAULT NULL,
  `hsrp_front_lasercode` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `hsrp_rear_lasercode` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `prod_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `recieving_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dispatch_date` date DEFAULT NULL,
  `order_delivery_date` date DEFAULT NULL,
  `affixation_date` date DEFAULT NULL,
  `pendat_id` int DEFAULT NULL,
  `pending_at` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `purpose` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `vh_rgn_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bkrto_bid` (`bid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_rto_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_rto_rule` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sale_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `permit` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `body_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `reg_no_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trc_number` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trc_pay` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `trc_copy` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `app_no` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tax_pay` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `veh_reg` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tax_copy` enum('Yes','No') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pending_at` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `rgn_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `rto_status` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_booking_stock_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_booking_stock_master` (
  `id` int NOT NULL AUTO_INCREMENT,
  `vehicle_oem_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '0',
  `model_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `chassis_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `location_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '1',
  `oem_invoice_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `oem_invoice_date` date DEFAULT NULL,
  `so_number` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `net_price` decimal(11,2) NOT NULL,
  `v_status` varchar(30) COLLATE utf8mb4_general_ci NOT NULL,
  `age` int NOT NULL,
  `stock_type` varchar(30) COLLATE utf8mb4_general_ci NOT NULL,
  `alot_id` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `alot_date` datetime DEFAULT NULL,
  `inv_id` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv_date` date DEFAULT NULL,
  `pdi_ro_id` int DEFAULT NULL,
  `s_count` int DEFAULT NULL,
  `grn_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `grn_date` date DEFAULT NULL,
  `damage` tinyint(1) NOT NULL DEFAULT '0',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `dealer_location_name` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `emission` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `charge_amount` decimal(15,2) DEFAULT NULL,
  `vin` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `engine_no` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `key_no` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `demo_vehicle` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_call`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_call` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `direction` varchar(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'OUT',
  `from_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `agent_user_id` bigint unsigned DEFAULT NULL,
  `person_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DIALING',
  `started_at` timestamp NULL DEFAULT NULL,
  `answered_at` timestamp NULL DEFAULT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `duration_seconds` int unsigned DEFAULT NULL,
  `disposition` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `disposition_remark` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recording_doc_id` bigint unsigned DEFAULT NULL,
  `recording_missing` tinyint(1) NOT NULL DEFAULT '0',
  `vendor_call_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `driver` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `caller_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_campaign` tinyint(1) NOT NULL DEFAULT '0',
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_comm_call_vendor_call_id_unique` (`vendor_call_id`),
  KEY `xlr8_comm_call_ref_type_ref_id_index` (`ref_type`,`ref_id`),
  KEY `xlr8_comm_call_agent_user_id_index` (`agent_user_id`),
  KEY `xlr8_comm_call_person_code_index` (`person_code`),
  KEY `xlr8_comm_call_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_consent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_consent` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `granted` tinyint(1) NOT NULL,
  `source` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `changed_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_consent` (`person_code`,`channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_otp`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_otp` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `destination_masked` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `used_at` timestamp NULL DEFAULT NULL,
  `outbox_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_comm_otp_person_code_purpose_created_at_index` (`person_code`,`purpose`,`created_at`),
  KEY `xlr8_comm_otp_person_code_index` (`person_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_outbox`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_outbox` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'QUEUED',
  `driver` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_address` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_person_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `envelope` json DEFAULT NULL,
  `subject` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_preview` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `template_code` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `template_version` int unsigned DEFAULT NULL,
  `category` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_id` bigint unsigned DEFAULT NULL,
  `idempotency_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `provider_message_id` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attempts` smallint unsigned NOT NULL DEFAULT '0',
  `error` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `units` smallint unsigned DEFAULT NULL,
  `parent_outbox_id` bigint unsigned DEFAULT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_comm_outbox_idempotency_key_unique` (`idempotency_key`),
  KEY `xlr8_comm_outbox_ref_type_ref_id_index` (`ref_type`,`ref_id`),
  KEY `xlr8_comm_outbox_channel_index` (`channel`),
  KEY `xlr8_comm_outbox_status_index` (`status`),
  KEY `xlr8_comm_outbox_to_address_index` (`to_address`),
  KEY `xlr8_comm_outbox_to_person_code_index` (`to_person_code`),
  KEY `xlr8_comm_outbox_template_code_index` (`template_code`),
  KEY `xlr8_comm_outbox_provider_message_id_index` (`provider_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_sandbox`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_sandbox` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outbox_id` bigint unsigned DEFAULT NULL,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `driver` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_address` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_comm_sandbox_outbox_id_index` (`outbox_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_suppression`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_suppression` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_suppression` (`channel`,`address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_template`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_template` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `locale` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en-IN',
  `brand` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'BMPL',
  `category` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'TRANSACTIONAL',
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `deprecated_at` date DEFAULT NULL,
  `replaced_by` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_template` (`code`,`channel`,`locale`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_template_version`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_template_version` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `template_id` bigint unsigned NOT NULL,
  `version` int unsigned NOT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DRAFT',
  `subject` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_html` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `body_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `wa_components` json DEFAULT NULL,
  `variables` json DEFAULT NULL,
  `sample_vars` json DEFAULT NULL,
  `provider_template_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dlt_entity_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dlt_header` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `approval_request_id` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `activated_at` timestamp NULL DEFAULT NULL,
  `retired_at` timestamp NULL DEFAULT NULL,
  `usage_count` int unsigned NOT NULL DEFAULT '0',
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_template_version` (`template_id`,`version`),
  KEY `xlr8_comm_template_version_template_id_index` (`template_id`),
  KEY `xlr8_comm_template_version_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_comm_webhook_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_comm_webhook_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_id` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` json DEFAULT NULL,
  `result` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_webhook_event` (`channel`,`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_cre_enquiry_fup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_cre_enquiry_fup` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quick_enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_enq_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `enquiry_id` bigint unsigned DEFAULT NULL,
  `cre_fup_count` int DEFAULT NULL,
  `cre_planned_fup_date` datetime DEFAULT NULL,
  `cre_actual_fup_date` datetime DEFAULT NULL,
  `cre_fup_call_duration` time DEFAULT NULL,
  `cre_fup_deviation_stage` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_enq_stage` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_customer_stage` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_fup_remarks` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_next_fup_date` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_cre_enquiry_fup_enquiry_id_index` (`enquiry_id`),
  KEY `xlr8_cre_enquiry_fup_x8_enq_no_index` (`x8_enq_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_booking`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_booking` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `x8_booking_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_quotation_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_enq_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `booking_date` date NOT NULL,
  `sc_mile_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cancellation_date` date DEFAULT NULL,
  `oem_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_address` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_city` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_tehsil` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_district` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_pan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_tan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_aadhar` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evaluation_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `so_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `otf_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` int NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_otf_x8_enq_no` (`x8_enq_no`),
  KEY `idx_otf_x8_booking_no` (`x8_booking_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_campaigns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_campaigns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(110) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `segment_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `activity_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `forever` tinyint(1) DEFAULT NULL,
  `branch_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_enquiries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_enquiries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `origin` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `current_origin` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dms_enq_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_enq_assign_date` datetime DEFAULT NULL,
  `enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_date` datetime DEFAULT NULL,
  `enq_assign_date` datetime DEFAULT NULL,
  `quick_enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quick_enquiry_date` datetime DEFAULT NULL,
  `quick_enq_assign_date` datetime DEFAULT NULL,
  `quick_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_source` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `likely_purchase_date` date DEFAULT NULL,
  `likely_purchase_days` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_likely_purchase_date` date DEFAULT NULL,
  `cre_likely_purchase_days` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_quotation_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_quotation_date` datetime DEFAULT NULL,
  `oem_booking_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_booking_date` datetime DEFAULT NULL,
  `oem_otf_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_booking_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_booking_date` datetime DEFAULT NULL,
  `vh_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `usage_area` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `km_travelled_daily` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `application_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `application` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_ev` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `person_code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `care_of_type` int DEFAULT NULL,
  `care_of` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alternate_mobile` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation_type` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation_sub_type` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `company_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dob` datetime DEFAULT NULL,
  `marital_status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `marriage_date` datetime DEFAULT NULL,
  `age_group` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zipcode` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vpo` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tehsil` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `territory` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_type_crm` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `interested_in_exchange` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `brand_make` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `brand_model` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_no` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `make_year` bigint DEFAULT NULL,
  `odo_reading` bigint DEFAULT NULL,
  `expected_price` bigint DEFAULT NULL,
  `offered_price` bigint DEFAULT NULL,
  `exchange_bonus` bigint DEFAULT NULL,
  `fin_mode` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `financier` int DEFAULT NULL,
  `x8_sc_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_sc_mile_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_mile_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_cre_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_cre_at` datetime DEFAULT NULL,
  `assigned_crm_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_crm_at` datetime DEFAULT NULL,
  `consid_brand` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consid_model` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consid_variant` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consid_brand2` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consid_model2` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consid_variant2` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fup_count` int DEFAULT NULL,
  `followup_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `followup_remarks_type` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `first_planned_followup_date` datetime DEFAULT NULL,
  `first_actual_followup_date` datetime DEFAULT NULL,
  `recent_planned_followup_date` datetime DEFAULT NULL,
  `recent_actual_followup_date` datetime DEFAULT NULL,
  `next_planned_followup_date` datetime DEFAULT NULL,
  `first_fup_remarks` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `stage` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enq_stage_mismatch` int NOT NULL DEFAULT '0',
  `next_fup_mismatch` int NOT NULL DEFAULT '0',
  `latest_fup_remarks_mismatch` int NOT NULL DEFAULT '0',
  `test_drive_mismatch` int NOT NULL DEFAULT '0',
  `td_count` int unsigned DEFAULT '0',
  `test_drive_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `td_date` datetime DEFAULT NULL,
  `lost_reason` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_sub_reason` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_detail_reason` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_remarks` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_lost_reason` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_lost_sub_reason` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_fup_count` int DEFAULT NULL,
  `virtual_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `call_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `call_duration` time DEFAULT NULL,
  `virtual_call_date` datetime DEFAULT NULL,
  `call_nature` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lead_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lead_datetime` datetime DEFAULT NULL,
  `call_url` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `call_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lead_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `client_crm_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wapp_campaign_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wapp_campaign_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-271: id of the WhatsApp campaign the enquiry came from',
  `wapp_campaign_date` datetime DEFAULT NULL,
  `wapp_campaign_segment` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wapp_campaign_model` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_details` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referred_by` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referee_phone` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referee_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referee_model` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referee_variant` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referee_chassis` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `planned_campaign` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_branch` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `delayed` int DEFAULT NULL,
  `wrong_assign` int DEFAULT NULL,
  `booking_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `otf_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duplicate` json DEFAULT NULL,
  `is_active` int NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_crm_enquiries_enquiry_no_unique` (`enquiry_no`),
  KEY `origin` (`origin`),
  KEY `current_origin` (`current_origin`),
  KEY `lead_id` (`lead_id`),
  KEY `quick_enquiry_no` (`quick_enquiry_no`),
  KEY `idx_enq_stage_date` (`stage`,`enquiry_date`),
  KEY `idx_enq_scope_org` (`dealer_branch`,`dealer_location`),
  KEY `idx_enq_sc_mile` (`sc_mile_id`),
  KEY `idx_enq_next_fup` (`next_planned_followup_date`),
  KEY `idx_mobile` (`mobile`),
  KEY `idx_enq_scope_segment` (`segment_code`),
  KEY `idx_enq_scope_model` (`model_code`),
  KEY `idx_enq_scope_variant` (`variant_code`),
  KEY `idx_enq_oem_otf_no` (`oem_otf_no`),
  KEY `idx_enq_source_code` (`source_code`),
  KEY `xlr8_crm_enquiries_assigned_cre_code_index` (`assigned_cre_code`),
  KEY `xlr8_crm_enquiries_assigned_crm_code_index` (`assigned_crm_code`),
  KEY `xlr8_crm_enquiries_wapp_campaign_id_index` (`wapp_campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_enquiries_fup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_enquiries_fup` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_code` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_mile_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fup_role` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `followup_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remark_type` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `planned_followup_date` datetime DEFAULT NULL,
  `actual_followup_date` datetime DEFAULT NULL,
  `followup_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `call_duration` time DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `comments` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `enquiry_date` datetime DEFAULT NULL,
  `enquiry_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_source` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_sub_source` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deviation_stage` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_phone` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_crm_fup_enquiry_no_index` (`enquiry_no`),
  KEY `idx_fup_status_planned` (`followup_status`,`planned_followup_date`),
  KEY `idx_fup_sc_mile` (`sc_mile_id`),
  KEY `xlr8_crm_enquiries_fup_fup_role_index` (`fup_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_enquiry_filters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_enquiry_filters` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `filters` json NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_crm_enquiry_filters_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_feedback` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `survey` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ENQUIRY, TEST_DRIVE, BOOKING_CANCELLATION, POST_DELIVERY',
  `subject_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ENQUIRY, TEST_DRIVE, BOOKING',
  `subject_id` bigint unsigned NOT NULL,
  `subject_ref` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'enquiry / test-drive / booking number shown to users',
  `customer_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `call_outcome` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'CONNECTED, NOT_REACHABLE, CALL_BACK, DECLINED',
  `rating` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nps_score` tinyint unsigned DEFAULT NULL,
  `nps_category` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DETRACTOR, PASSIVE, PROMOTER',
  `satisfaction` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reasons` json DEFAULT NULL,
  `referral_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referral_mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referral_email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referral_model` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `concern` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'pre-sales concern (DEC-148)',
  `concern_status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `concern_closed_at` datetime DEFAULT NULL,
  `concern_closed_by` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned NOT NULL COMMENT 'the CRE who called',
  `answered_at` datetime NOT NULL,
  `survey_version` smallint unsigned NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `crm_feedback_subject_idx` (`survey`,`subject_type`,`subject_id`),
  KEY `crm_feedback_concern_idx` (`concern`,`concern_status`),
  KEY `xlr8_crm_feedback_branch_code_index` (`branch_code`),
  KEY `xlr8_crm_feedback_location_code_index` (`location_code`),
  KEY `xlr8_crm_feedback_concern_index` (`concern`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_import_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_import_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `file_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `total_rows` int unsigned NOT NULL DEFAULT '0',
  `processed_rows` int unsigned NOT NULL DEFAULT '0',
  `stats` json DEFAULT NULL,
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_lead_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_lead_sources` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_crm_lead_sources_code_unique` (`code`),
  KEY `xlr8_crm_lead_sources_is_active_sort_order_index` (`is_active`,`sort_order`),
  KEY `xlr8_crm_lead_sources_created_at_index` (`created_at`),
  KEY `xlr8_crm_lead_sources_is_active_index` (`is_active`),
  KEY `xlr8_crm_lead_sources_sort_order_index` (`sort_order`),
  KEY `xlr8_crm_lead_sources_created_by_index` (`created_by`),
  KEY `xlr8_crm_lead_sources_updated_by_index` (`updated_by`),
  KEY `xlr8_crm_lead_sources_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_leads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_leads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lead_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `capture_date` date NOT NULL,
  `source_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referral_details` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `first_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expected_delivery_date` date DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `priority` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `conversion_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `assigned_to` bigint unsigned DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_crm_leads_lead_no_unique` (`lead_no`),
  KEY `xlr8_crm_leads_mobile_index` (`mobile`),
  KEY `xlr8_crm_leads_status_assigned_to_index` (`status`,`assigned_to`),
  KEY `xlr8_crm_leads_status_capture_date_index` (`status`,`capture_date`),
  KEY `xlr8_crm_leads_model_code_variant_code_index` (`model_code`,`variant_code`),
  KEY `xlr8_crm_leads_created_at_index` (`created_at`),
  KEY `xlr8_crm_leads_capture_date_index` (`capture_date`),
  KEY `xlr8_crm_leads_model_code_index` (`model_code`),
  KEY `xlr8_crm_leads_variant_code_index` (`variant_code`),
  KEY `xlr8_crm_leads_color_code_index` (`color_code`),
  KEY `xlr8_crm_leads_status_index` (`status`),
  KEY `xlr8_crm_leads_priority_index` (`priority`),
  KEY `xlr8_crm_leads_verified_by_index` (`verified_by`),
  KEY `xlr8_crm_leads_assigned_to_index` (`assigned_to`),
  KEY `xlr8_crm_leads_created_by_index` (`created_by`),
  KEY `xlr8_crm_leads_updated_by_index` (`updated_by`),
  KEY `xlr8_crm_leads_deleted_by_index` (`deleted_by`),
  KEY `xlr8_crm_leads_source_code_index` (`source_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_live_booking`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_live_booking` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `x8_booking_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_quotation_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `x8_enq_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `booking_date` date NOT NULL,
  `sc_mile_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cancellation_date` date DEFAULT NULL,
  `oem_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_address` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_city` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_tehsil` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_district` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_pan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_tan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_aadhar` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evaluation_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `so_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `otf_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` int NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_live_otf_booking_number` (`booking_number`),
  KEY `idx_live_otf_x8_enq_no` (`x8_enq_no`),
  KEY `idx_live_otf_x8_booking_no` (`x8_booking_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_quotations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_quotations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revision` int unsigned NOT NULL DEFAULT '0',
  `standard_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `onroad_price` decimal(15,2) DEFAULT NULL,
  `invoice_price` decimal(15,2) DEFAULT NULL,
  `status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'raised',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_crm_quotations_enquiry_no_unique` (`enquiry_no`),
  KEY `xlr8_crm_quotations_status_assigned_to_index` (`status`),
  KEY `xlr8_crm_quotations_status_enquiry_id_index` (`status`),
  KEY `xlr8_crm_quotations_created_at_index` (`created_at`),
  KEY `xlr8_crm_quotations_status_index` (`status`),
  KEY `xlr8_crm_quotations_created_by_index` (`created_by`),
  KEY `xlr8_crm_quotations_updated_by_index` (`updated_by`),
  KEY `xlr8_crm_quotations_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_quote_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_quote_actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `quotation_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_by` bigint unsigned NOT NULL,
  `action` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `requested` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `onroad` decimal(15,2) DEFAULT NULL,
  `status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_crm_quote_actions_quotation_id_action_index` (`action`),
  KEY `xlr8_crm_quote_actions_created_at_index` (`created_at`),
  KEY `xlr8_crm_quote_actions_action_by_index` (`action_by`),
  KEY `xlr8_crm_quote_actions_action_index` (`action`),
  KEY `xlr8_crm_quote_actions_status_index` (`status`),
  KEY `xlr8_crm_quote_actions_created_by_index` (`created_by`),
  KEY `xlr8_crm_quote_actions_updated_by_index` (`updated_by`),
  KEY `xlr8_crm_quote_actions_deleted_by_index` (`deleted_by`),
  KEY `xlr8_crm_quote_actions_quotation_no_index` (`quotation_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_crm_testdrive`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_crm_testdrive` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `test_drive_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enquiry_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fleet_trip_id` bigint unsigned DEFAULT NULL COMMENT 'xlr8_flt_trips.id (DEC-142)',
  `td_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tehsil` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `feedback_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'PENDING, ANSWERED (DEC-142)',
  `enquiry_id` bigint unsigned DEFAULT NULL,
  `sc_code` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_mile_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `stage` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `td_created_date` date DEFAULT NULL,
  `scheduled_td_start_time` datetime DEFAULT NULL,
  `scheduled_td_end_time` datetime DEFAULT NULL,
  `actual_td_start_time` datetime DEFAULT NULL,
  `actual_td_end_time` datetime DEFAULT NULL,
  `model` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_phone` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_crm_testdrive_test_drive_no_index` (`test_drive_no`),
  KEY `idx_td_enquiry_no` (`enquiry_no`),
  KEY `idx_td_created` (`td_created_date`),
  KEY `xlr8_crm_testdrive_enquiry_id_index` (`enquiry_id`),
  KEY `xlr8_crm_testdrive_fleet_trip_id_index` (`fleet_trip_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_financer_statement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_financer_statement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `financier_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `trans_date` date NOT NULL,
  `trans_description` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `trans_type` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `do_no` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `debit_amount` decimal(15,2) DEFAULT NULL,
  `credit_amount` decimal(15,2) DEFAULT NULL,
  `running_balance` bigint DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_finexch_fup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_finexch_fup` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enq_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remark_type` int NOT NULL,
  `fup_count` int DEFAULT NULL,
  `remarks` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'TDC = test drive champion, MON = monitor, STF = staff user / custodian',
  `valid_from` date NOT NULL,
  `valid_to` date DEFAULT NULL,
  `starts_at` datetime DEFAULT NULL COMMENT 'exact custody start (DEC-144)',
  `ends_at` datetime DEFAULT NULL COMMENT 'exact custody end (DEC-144)',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_flt_assignments_vehicle_id_role_is_active_index` (`vehicle_id`,`role`,`is_active`),
  KEY `xlr8_flt_assignments_vehicle_id_index` (`vehicle_id`),
  KEY `xlr8_flt_assignments_user_id_index` (`user_id`),
  KEY `xlr8_flt_assignments_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint unsigned NOT NULL,
  `provider` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'GPS driver key (DEC-137 Q8)',
  `device_id` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'the provider''s device id',
  `imei` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sim_no` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fitted_on` date DEFAULT NULL,
  `fitment_odometer` int unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `last_lat` decimal(10,7) DEFAULT NULL,
  `last_lng` decimal(10,7) DEFAULT NULL,
  `last_speed_kmh` decimal(6,2) DEFAULT NULL,
  `last_moving` tinyint(1) DEFAULT NULL,
  `last_ignition` tinyint(1) DEFAULT NULL,
  `last_odometer_km` decimal(12,2) DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_flt_devices_vehicle_id_index` (`vehicle_id`),
  KEY `xlr8_flt_devices_device_id_index` (`device_id`),
  KEY `xlr8_flt_devices_removed_at_index` (`removed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_odometer_readings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_odometer_readings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint unsigned NOT NULL,
  `reading` int unsigned NOT NULL,
  `read_at` datetime NOT NULL,
  `source` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MANUAL' COMMENT 'MANUAL, FITMENT, HANDOVER, TRIP',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_flt_odometer_readings_vehicle_id_index` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_official_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_official_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `run_no` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `vehicle_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL COMMENT 'the custodian (staff user)',
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'OPEN' COMMENT 'OPEN, CLOSED',
  `start_location` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `destination` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_at` datetime NOT NULL,
  `start_lat` decimal(10,7) DEFAULT NULL,
  `start_lng` decimal(10,7) DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `end_lat` decimal(10,7) DEFAULT NULL,
  `end_lng` decimal(10,7) DEFAULT NULL,
  `distance_km` decimal(10,2) DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_flt_official_runs_run_no_unique` (`run_no`),
  KEY `xlr8_flt_official_runs_vehicle_id_status_index` (`vehicle_id`,`status`),
  KEY `xlr8_flt_official_runs_user_id_start_at_index` (`user_id`,`start_at`),
  KEY `xlr8_flt_official_runs_vehicle_id_index` (`vehicle_id`),
  KEY `xlr8_flt_official_runs_user_id_index` (`user_id`),
  KEY `xlr8_flt_official_runs_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_positions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_positions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_id` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_row_id` bigint unsigned NOT NULL COMMENT 'xlr8_flt_devices.id',
  `vehicle_id` bigint unsigned NOT NULL,
  `event_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'POSITION',
  `recorded_at` datetime NOT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `speed_kmh` decimal(6,2) DEFAULT NULL,
  `moving` tinyint(1) DEFAULT NULL,
  `ignition` tinyint(1) DEFAULT NULL,
  `odometer_km` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_flt_positions_provider_event_id_unique` (`provider`,`event_id`),
  KEY `xlr8_flt_positions_vehicle_id_recorded_at_index` (`vehicle_id`,`recorded_at`),
  KEY `xlr8_flt_positions_device_row_id_index` (`device_row_id`),
  KEY `xlr8_flt_positions_vehicle_id_index` (`vehicle_id`),
  KEY `xlr8_flt_positions_recorded_at_index` (`recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_trips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_trips` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `trip_no` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `vehicle_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL COMMENT 'the test drive champion',
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'OPEN' COMMENT 'OPEN, CLOSED',
  `start_tehsil` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_at` datetime NOT NULL,
  `start_odometer` int unsigned NOT NULL,
  `start_gps_odometer` decimal(12,2) DEFAULT NULL,
  `start_lat` decimal(10,7) DEFAULT NULL,
  `start_lng` decimal(10,7) DEFAULT NULL,
  `end_tehsil` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `end_odometer` int unsigned DEFAULT NULL,
  `end_gps_odometer` decimal(12,2) DEFAULT NULL,
  `end_lat` decimal(10,7) DEFAULT NULL,
  `end_lng` decimal(10,7) DEFAULT NULL,
  `td_distance_km` decimal(10,2) DEFAULT NULL,
  `free_distance_km` decimal(10,2) DEFAULT NULL,
  `total_distance_km` decimal(10,2) DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci COMMENT 'vehicle use when the trip had no test drive (FLT-TRP-09)',
  `damage_remarks_start` text COLLATE utf8mb4_unicode_ci,
  `damage_remarks_end` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_flt_trips_trip_no_unique` (`trip_no`),
  KEY `xlr8_flt_trips_vehicle_id_status_index` (`vehicle_id`,`status`),
  KEY `xlr8_flt_trips_user_id_status_index` (`user_id`,`status`),
  KEY `xlr8_flt_trips_vehicle_id_index` (`vehicle_id`),
  KEY `xlr8_flt_trips_user_id_index` (`user_id`),
  KEY `xlr8_flt_trips_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_flt_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_flt_vehicles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chassis_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `registration_no` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `make` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'optional link to the vehicle catalogue (DEC-137 Q2)',
  `colour` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fastag_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'TD = test drive, STAFF = staff vehicle',
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ACTIVE' COMMENT 'ACTIVE, WORKSHOP, RETIRED',
  `branch_code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_code` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fitment_odometer` int unsigned NOT NULL DEFAULT '0' COMMENT 'km at GPS fitment',
  `current_odometer` int unsigned NOT NULL DEFAULT '0',
  `current_odometer_at` datetime DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_flt_vehicles_chassis_no_unique` (`chassis_no`),
  KEY `xlr8_flt_vehicles_registration_no_index` (`registration_no`),
  KEY `xlr8_flt_vehicles_variant_code_index` (`variant_code`),
  KEY `xlr8_flt_vehicles_category_index` (`category`),
  KEY `xlr8_flt_vehicles_status_index` (`status`),
  KEY `xlr8_flt_vehicles_branch_code_index` (`branch_code`),
  KEY `xlr8_flt_vehicles_location_code_index` (`location_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_access_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_access_rule` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `route_name` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `permissions` json NOT NULL,
  `note` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_iam_access_rule_route_name_unique` (`route_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_account_lock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_account_lock` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `locked_until` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_acct_lock_user` (`user_id`),
  KEY `idx_acct_lock_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_device_session`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_device_session` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `device_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_active_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_sessions_user_id_device_id_unique` (`user_id`,`device_id`),
  KEY `idx_dev_sess_user` (`user_id`),
  KEY `idx_dev_sess_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_model_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_model_has_roles` (
  `role_id` bigint unsigned NOT NULL,
  `model_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_module`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_module` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `modules_code_unique` (`code`),
  KEY `idx_module_active` (`is_active`),
  KEY `idx_module_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_otp_attempt_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_otp_attempt_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `mobile` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_agent` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `otp_attempt_logs_created_by_foreign` (`created_by`),
  KEY `otp_attempt_logs_updated_by_foreign` (`updated_by`),
  KEY `otp_attempt_logs_deleted_by_foreign` (`deleted_by`),
  KEY `idx_mobile_created` (`mobile`,`created_at`),
  KEY `idx_user_action` (`user_id`,`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_otp_token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_otp_token` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `mobile` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `otp_hash` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `otp_tokens_user_id_index` (`user_id`),
  KEY `otp_tokens_mobile_index` (`mobile`),
  KEY `otp_tokens_expires_at_index` (`expires_at`),
  KEY `otp_tokens_used_at_index` (`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_password_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_password_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_iam_password_history_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `module_code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `process_code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`),
  KEY `idx_perm_guard` (`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_process`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_process` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `module_code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_iam_process_code_unique` (`code`),
  KEY `xlr8_iam_process_code_is_active_index` (`code`,`is_active`),
  KEY `xlr8_iam_process_module_code_index` (`module_code`),
  KEY `xlr8_iam_process_is_active_index` (`is_active`),
  KEY `xlr8_iam_process_created_by_index` (`created_by`),
  KEY `xlr8_iam_process_updated_by_index` (`updated_by`),
  KEY `xlr8_iam_process_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_role_has_permissions` (
  `permission_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_user_device_token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_user_device_token` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `device_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform_version` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fcm_token` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `token_expires_at` timestamp NULL DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `last_notification_sent_at` timestamp NULL DEFAULT NULL,
  `notification_count` int NOT NULL DEFAULT '0',
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `ip_address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_device_tokens_device_id_unique` (`device_id`),
  KEY `user_device_tokens_created_by_foreign` (`created_by`),
  KEY `user_device_tokens_updated_by_foreign` (`updated_by`),
  KEY `user_device_tokens_user_id_index` (`user_id`),
  KEY `user_device_tokens_device_id_index` (`device_id`),
  KEY `user_device_tokens_platform_index` (`platform`),
  KEY `user_device_tokens_is_active_index` (`is_active`),
  KEY `user_device_tokens_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_user_permission_denials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_user_permission_denials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_iam_user_permission_denials_user_id_permission_id_unique` (`user_id`,`permission_id`),
  KEY `xlr8_iam_user_permission_denials_user_id_index` (`user_id`),
  KEY `xlr8_iam_user_permission_denials_permission_id_index` (`permission_id`),
  CONSTRAINT `xlr8_iam_user_permission_denials_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `xlr8_iam_permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `xlr8_iam_user_permission_denials_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_user_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_user_type` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_types_code_unique` (`code`),
  KEY `user_types_code_index` (`code`),
  KEY `user_types_is_active_index` (`is_active`),
  KEY `idx_user_type_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_iam_web_session`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_iam_web_session` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `session_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_active_at` timestamp NULL DEFAULT NULL,
  `signed_out_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_iam_web_session_session_hash_unique` (`session_hash`),
  KEY `xlr8_iam_web_session_user_id_index` (`user_id`),
  KEY `xlr8_iam_web_session_last_active_at_index` (`last_active_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_date` date DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `relationship` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_scheme` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_share_amount` decimal(15,2) DEFAULT NULL,
  `scheme_amount` decimal(15,2) DEFAULT NULL,
  `oem_claim_amount` decimal(15,2) DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `total_claim_amount` decimal(15,2) DEFAULT NULL,
  `claim_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `credit_note_amount` decimal(15,2) DEFAULT NULL,
  `manual_credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_credit_note_date` date DEFAULT NULL,
  `manual_credit_note_amount` decimal(15,2) DEFAULT NULL,
  `debit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debit_note_date` date DEFAULT NULL,
  `debit_note_amount` decimal(15,2) DEFAULT NULL,
  `manual_debit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_debit_note_date` date DEFAULT NULL,
  `manual_debit_note_amount` decimal(15,2) DEFAULT NULL,
  `co_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zam_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_empowerment_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_empowerment_date` date DEFAULT NULL,
  `claim_empowerment_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trc_applicable` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trc_doc_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trc_doc_date` date DEFAULT NULL,
  `trc_doc_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deviation_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deviation_date` date DEFAULT NULL,
  `corporate_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `corporate_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_share_amount` decimal(15,2) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT NULL,
  `total_corporate_claim_amount` decimal(15,2) DEFAULT NULL,
  `ao_selected_scheme` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ao_approved_amount` decimal(15,2) DEFAULT NULL,
  `ao_approved_date` date DEFAULT NULL,
  `ao_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ao_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zo_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zo_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sskm_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sskm_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_vehicle_reg_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mm_invoice_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mm_invoice_date` date DEFAULT NULL,
  `orc_claim_amount` decimal(15,2) DEFAULT NULL,
  `cgst_rate` decimal(7,3) DEFAULT NULL,
  `cgst_amount` decimal(15,2) DEFAULT NULL,
  `sgst_rate` decimal(7,3) DEFAULT NULL,
  `sgst_amount` decimal(15,2) DEFAULT NULL,
  `igst_rate` decimal(7,3) DEFAULT NULL,
  `igst_amount` decimal(15,2) DEFAULT NULL,
  `total_tax_amount` decimal(15,2) DEFAULT NULL,
  `tds_amount` decimal(15,2) DEFAULT NULL,
  `regional_office` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fin_year` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scheme_month` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scheme_number` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount_per_vehicle` decimal(15,2) DEFAULT NULL,
  `approved_claim_amount` decimal(15,2) DEFAULT NULL,
  `dealer_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_approved_date` date DEFAULT NULL,
  `zam_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zam_approved_date` date DEFAULT NULL,
  `irn_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `digital_signature_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proposal_id` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dms_credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dms_credit_note_date` date DEFAULT NULL,
  `dms_credit_note_amount` decimal(15,2) DEFAULT NULL,
  `parent_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `csd_cpc_discount_amount` decimal(15,2) DEFAULT NULL,
  `dealer_amount` decimal(15,2) DEFAULT NULL,
  `co_approved_amount` decimal(15,2) DEFAULT NULL,
  `co_approver_id` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zam_approved_amount` decimal(15,2) DEFAULT NULL,
  `zam_approver_id` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejected_debit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejected_debit_note_date` date DEFAULT NULL,
  `rejected_debit_note_amount` decimal(15,2) DEFAULT NULL,
  `manual_rejected_date` date DEFAULT NULL,
  `manual_claim_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_claims_key_idx` (`source`,`claim_number`),
  KEY `xlr8_oem_claims_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_claims_chassis_number_index` (`chassis_number`),
  KEY `xlr8_oem_claims_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_concern_followups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_concern_followups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `concern_page` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `concern_id` bigint unsigned NOT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `next_followup_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_concern_followups_concern_index` (`concern_page`,`concern_id`),
  KEY `xlr8_oem_concern_followups_next_followup_at_index` (`next_followup_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_credit_segments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_credit_segments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `credit_segment` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_segment_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `finance_head` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_credit_segments_key_idx` (`credit_segment`),
  KEY `xlr8_oem_credit_segments_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_dealer_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_dealer_codes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_dealer_codes_key_idx` (`dealer_code`),
  KEY `xlr8_oem_dealer_codes_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_dealer_codes_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_funds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_funds` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_segment` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_segment_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ledger_balance` decimal(15,2) DEFAULT NULL,
  `credit_limit` decimal(15,2) DEFAULT NULL,
  `valid_to` date DEFAULT NULL,
  `temp_credit_limit` decimal(15,2) DEFAULT NULL,
  `temp_valid_to` date DEFAULT NULL,
  `resubmission_date` date DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_funds_key_idx` (`source`,`dealer_code`,`credit_segment`),
  KEY `xlr8_oem_funds_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_funds_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_live_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_live_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `material` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `so_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `material_group` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `material_description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_reference` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_reference_date` date DEFAULT NULL,
  `order_created_by` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mode` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_qty` int DEFAULT NULL,
  `latest_confirmation_date` date DEFAULT NULL,
  `latest_fund_date` date DEFAULT NULL,
  `plant` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_qty` int DEFAULT NULL,
  `balance_qty` int DEFAULT NULL,
  `latest_promise_date` date DEFAULT NULL,
  `order_date` date DEFAULT NULL,
  `sub_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `batch` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `som_order` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `som_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cca` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_live_orders_key_idx` (`source`,`so_number`),
  KEY `xlr8_oem_live_orders_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_live_orders_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_outstanding`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_outstanding` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value` decimal(15,2) DEFAULT NULL,
  `ageing_bucket` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_outstanding_key_idx` (`source`,`customer`,`ageing_bucket`),
  KEY `xlr8_oem_outstanding_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_outstanding_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_purchase_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_purchase_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `oem_invoice_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_invoice_date` date DEFAULT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_from` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `party_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `party_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plant_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plant_description` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_variant` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `seating` int DEFAULT NULL,
  `color` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_model_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `po_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `so_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `engine_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demo_vehicle` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `key_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logical_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `grn_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `grn_datetime` datetime DEFAULT NULL,
  `grn_received_date` datetime DEFAULT NULL,
  `net_dealer_price` decimal(15,2) DEFAULT NULL,
  `freight_charge` decimal(15,2) DEFAULT NULL,
  `cgst_amount` decimal(15,2) DEFAULT NULL,
  `cgst_rate` decimal(7,3) DEFAULT NULL,
  `igst_amount` decimal(15,2) DEFAULT NULL,
  `igst_rate` decimal(7,3) DEFAULT NULL,
  `sgst_amount` decimal(15,2) DEFAULT NULL,
  `sgst_rate` decimal(7,3) DEFAULT NULL,
  `cess_amount` decimal(15,2) DEFAULT NULL,
  `cess_rate` decimal(7,3) DEFAULT NULL,
  `igst28_amount` decimal(15,2) DEFAULT NULL,
  `total_invoice_amount` decimal(15,2) DEFAULT NULL,
  `sap_gst_invoice_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sap_gst_invoice_date` date DEFAULT NULL,
  `proposed_tds_amount` decimal(15,2) DEFAULT NULL,
  `bill_type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_purchase_invoices_key_idx` (`oem_invoice_no`),
  KEY `xlr8_oem_purchase_invoices_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_purchase_invoices_chassis_number_index` (`chassis_number`),
  KEY `xlr8_oem_purchase_invoices_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_retail_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_retail_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_datetime` datetime DEFAULT NULL,
  `cancel_credit_note_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cancel_credit_note_date` date DEFAULT NULL,
  `cancellation_datetime` datetime DEFAULT NULL,
  `irn_generated_date` datetime DEFAULT NULL,
  `irn_cancelled_date` datetime DEFAULT NULL,
  `invoice_amount` decimal(15,2) DEFAULT NULL,
  `dealer_parent_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_parent_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_employee_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `delivery_note_date` date DEFAULT NULL,
  `delivery_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_invoice_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_invoice_date` date DEFAULT NULL,
  `oem_model_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vin` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `engine_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_variant` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `seating` int DEFAULT NULL,
  `color` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demo_vehicle` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `corporate_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `corporate_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `corporate_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `corporate_scheme_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_corporate_discount` decimal(15,2) DEFAULT NULL,
  `customer_gstin` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_address` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_tehsil` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_district` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pan_number` text COLLATE utf8mb4_unicode_ci,
  `pan_number_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `financier` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `selling_price` decimal(15,2) DEFAULT NULL,
  `dealer_discount` decimal(15,2) DEFAULT NULL,
  `oem_scheme_discount` decimal(15,2) DEFAULT NULL,
  `cpc_csd_discount` decimal(15,2) DEFAULT NULL,
  `corporate_discount_amount` decimal(15,2) DEFAULT NULL,
  `tcs_amount` decimal(15,2) DEFAULT NULL,
  `cess_rate` decimal(7,3) DEFAULT NULL,
  `cess_amount` decimal(15,2) DEFAULT NULL,
  `gst_rate` decimal(7,3) DEFAULT NULL,
  `gst_amount` decimal(15,2) DEFAULT NULL,
  `cgst_rate` decimal(7,3) DEFAULT NULL,
  `cgst_amount` decimal(15,2) DEFAULT NULL,
  `sgst_rate` decimal(7,3) DEFAULT NULL,
  `sgst_amount` decimal(15,2) DEFAULT NULL,
  `igst_rate` decimal(7,3) DEFAULT NULL,
  `igst_amount` decimal(15,2) DEFAULT NULL,
  `ugst_rate` decimal(7,3) DEFAULT NULL,
  `ugst_amount` decimal(15,2) DEFAULT NULL,
  `epc_amount` decimal(15,2) DEFAULT NULL,
  `sale_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking_datetime` datetime DEFAULT NULL,
  `exchange_indicator` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_reg_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_scheme_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_make` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `exchange_discount_amount` decimal(15,2) DEFAULT NULL,
  `mitra_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mitra_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mitra_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `material_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `aadhaar` text COLLATE utf8mb4_unicode_ci,
  `aadhaar_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pin` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fame_incentive` decimal(15,2) DEFAULT NULL,
  `allotment_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `allotment_datetime` datetime DEFAULT NULL,
  `loyalty_discount_amount` decimal(15,2) DEFAULT NULL,
  `evaluation_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evaluation_date` date DEFAULT NULL,
  `mile_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `welcome_discount_amount` decimal(15,2) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `financier_id` bigint unsigned DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_retail_invoices_key_idx` (`invoice_number`),
  KEY `xlr8_oem_retail_invoices_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_retail_invoices_location_code_index` (`location_code`),
  KEY `xlr8_oem_retail_invoices_chassis_number_index` (`chassis_number`),
  KEY `xlr8_oem_retail_invoices_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_retail_invoices_pan_number_hash_index` (`pan_number_hash`),
  KEY `xlr8_oem_retail_invoices_aadhaar_hash_index` (`aadhaar_hash`),
  KEY `xlr8_oem_retail_invoices_sc_employee_code_index` (`sc_employee_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_sls_itc_interactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_sls_itc_interactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `interaction_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `log_date` date DEFAULT NULL,
  `interaction_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `interaction_purpose` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `interaction_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `interaction_purpose_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `root_cause` text COLLATE utf8mb4_unicode_ci,
  `action_taken` text COLLATE utf8mb4_unicode_ci,
  `dealer_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_dealer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer name',
  `lost_dealer_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer location',
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_sls_itc_interactions_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_sls_itc_interactions_location_code_index` (`location_code`),
  KEY `xlr8_oem_sls_itc_interactions_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_sls_itc_interactions_interaction_id_index` (`interaction_id`),
  KEY `xlr8_oem_sls_itc_interactions_log_date_index` (`log_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_sls_post_concerns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_sls_post_concerns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cccf_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_date` date DEFAULT NULL,
  `cccf_source` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_variant` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reopened` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reopen_remarks` text COLLATE utf8mb4_unicode_ci,
  `ccrm_remarks` text COLLATE utf8mb4_unicode_ci,
  `binning_category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `binning_attributes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voice_of_customer` text COLLATE utf8mb4_unicode_ci,
  `action_taken` text COLLATE utf8mb4_unicode_ci,
  `root_cause` text COLLATE utf8mb4_unicode_ci,
  `concern_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `closed_on` date DEFAULT NULL,
  `secondary_root_cause` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `followup_date` datetime DEFAULT NULL,
  `followup_mode` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `doc_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `sa_sc_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sa_sc_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_source_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reopened_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `followup_mode_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `doc_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `binning_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `binning_attributes_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `secondary_root_cause_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_time` time DEFAULT NULL,
  `reopen_date` date DEFAULT NULL,
  `reopen_time` time DEFAULT NULL,
  `mobile` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_type_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_sub_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_concern_detail_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_dealer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer name',
  `lost_dealer_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer location',
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_sls_post_concerns_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_sls_post_concerns_location_code_index` (`location_code`),
  KEY `xlr8_oem_sls_post_concerns_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_sls_post_concerns_cccf_number_index` (`cccf_number`),
  KEY `xlr8_oem_sls_post_concerns_cccf_date_index` (`cccf_date`),
  KEY `xlr8_oem_sls_post_concerns_chassis_number_index` (`chassis_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_sls_pre_concerns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_sls_pre_concerns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_date` date DEFAULT NULL,
  `model_group` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ccrm_remarks` text COLLATE utf8mb4_unicode_ci,
  `reopen_date` date DEFAULT NULL,
  `reopen_remarks` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_detail` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cause` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `binning_attribute` text COLLATE utf8mb4_unicode_ci,
  `concern_description` text COLLATE utf8mb4_unicode_ci,
  `action_taken` text COLLATE utf8mb4_unicode_ci,
  `action_recommended` text COLLATE utf8mb4_unicode_ci,
  `concern_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `closed_on` date DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `concern_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_detail_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cause_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_time` time DEFAULT NULL,
  `reopen_time` time DEFAULT NULL,
  `l1lc_date` date DEFAULT NULL,
  `l1lc_time` time DEFAULT NULL,
  `l1lc_tat_hours` decimal(10,2) DEFAULT NULL,
  `concern_type_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_sub_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_concern_detail_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `root_cause` text COLLATE utf8mb4_unicode_ci,
  `dealer_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_dealer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer name',
  `lost_dealer_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer location',
  `dealer_branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sc_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sm_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_sls_pre_concerns_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_sls_pre_concerns_location_code_index` (`location_code`),
  KEY `xlr8_oem_sls_pre_concerns_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_sls_pre_concerns_cccf_number_index` (`cccf_number`),
  KEY `xlr8_oem_sls_pre_concerns_cccf_date_index` (`cccf_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_bills`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_bills` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_date` datetime DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `sa_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sa_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_amount` decimal(15,2) DEFAULT NULL,
  `bill_created_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_cancelled_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cancelled_date` date DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `mfg_parts_total` decimal(15,2) DEFAULT NULL,
  `local_parts_total` decimal(15,2) DEFAULT NULL,
  `oil_consumables_total` decimal(15,2) DEFAULT NULL,
  `maxi_care_total` decimal(15,2) DEFAULT NULL,
  `mfg_accessories_total` decimal(15,2) DEFAULT NULL,
  `local_accessories_total` decimal(15,2) DEFAULT NULL,
  `maximile_total` decimal(15,2) DEFAULT NULL,
  `inhouse_labour_total` decimal(15,2) DEFAULT NULL,
  `out_labour_total` decimal(15,2) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT NULL,
  `invoice_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-348',
  `labour_total` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  `rsa_expiry_date` date DEFAULT NULL COMMENT 'DEC-348',
  `shield_expiry_date` date DEFAULT NULL COMMENT 'DEC-348',
  `total_tax_amount` decimal(15,2) DEFAULT NULL COMMENT 'DEC-351',
  `round_off_amount` decimal(15,2) DEFAULT NULL COMMENT 'DEC-351',
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_bills_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_bills_bill_no_index` (`bill_no`),
  KEY `xlr8_oem_svc_bills_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_bills_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_bills_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_bills_sa_code_index` (`sa_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_claim_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_claim_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dealer_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_date` date DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_closed_date` date DEFAULT NULL,
  `ro_bill_date` date DEFAULT NULL,
  `service_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sales_segment_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_advisor` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odometer_reading` int DEFAULT NULL,
  `ro_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_or_labour` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` decimal(15,3) DEFAULT NULL,
  `billable_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verbatim_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_action_attended` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_indicator` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_labour_amount` decimal(15,2) DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `claim_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_name` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_claim_lines_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_claim_lines_branch_code_location_code_index` (`branch_code`,`location_code`),
  KEY `xlr8_oem_svc_claim_lines_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_claim_lines_product_code_index` (`product_code`),
  KEY `xlr8_oem_svc_claim_lines_ro_date_index` (`ro_date`),
  KEY `xlr8_oem_svc_claim_lines_claim_name_index` (`claim_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_claim_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_claim_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `service_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `billable_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sb_combination` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sbc_combination` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `warranty_part` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `warranty_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pdi_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fs_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fs_consumable_part` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fs_consumable_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sd_part` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sd_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amc_part` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amc_labour` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ao_capitalize` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `compensation` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_claim_rules_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_claim_rules_branch_code_location_code_index` (`branch_code`,`location_code`),
  KEY `xlr8_oem_svc_claim_rules_service_category_index` (`service_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_claim_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_claim_statuses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `claim_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejection_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejection_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejection_code` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mfg_ack_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tds_amount` decimal(15,2) DEFAULT NULL,
  `approval_amount` decimal(15,2) DEFAULT NULL,
  `total_without_tax` decimal(15,2) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_claim_statuses_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_claim_statuses_branch_code_location_code_index` (`branch_code`,`location_code`),
  KEY `xlr8_oem_svc_claim_statuses_claim_number_index` (`claim_number`),
  KEY `xlr8_oem_svc_claim_statuses_ro_number_index` (`ro_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_compensation_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_compensation_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `serial_no` int unsigned DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `days` int DEFAULT NULL,
  `rtgs_utr_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rtgs_date` date DEFAULT NULL,
  `rtgs_amount` decimal(15,2) DEFAULT NULL,
  `gst` decimal(15,2) DEFAULT NULL,
  `ccm_approval_mail` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `neft_rtgs_copy` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `request_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_date` date DEFAULT NULL,
  `request_month` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ccm_date` date DEFAULT NULL,
  `rccm_date` date DEFAULT NULL,
  `zh_date` date DEFAULT NULL,
  `credit_note_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `credit_amount` decimal(15,2) DEFAULT NULL,
  `credit_month` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tds` decimal(15,2) DEFAULT NULL,
  `neft_rtgs_copy_attachment` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_compensation_claims_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_compensation_claims_ro_number_index` (`ro_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_concerns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_concerns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `case_record_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `binning_record_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dms_case_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cccf_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-349: Concerns "CCCF Code"',
  `ccrm_remark` text COLLATE utf8mb4_unicode_ci,
  `dealer_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_source` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `satisfaction_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opened_at` datetime DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `l1lc_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `assignment_tat_hours` decimal(15,3) DEFAULT NULL,
  `closure_tat_days` decimal(15,3) DEFAULT NULL,
  `l1lc_tat_hours` decimal(15,3) DEFAULT NULL,
  `repair_order` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concern_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voice_of_customer` text COLLATE utf8mb4_unicode_ci,
  `cause` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_action_taken` text COLLATE utf8mb4_unicode_ci,
  `product_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment_code` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `vehicle_user_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_service_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_invoice_no` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_invoice_date` datetime DEFAULT NULL,
  `customer_name_manual` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_no_manual` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_date_manual` date DEFAULT NULL,
  `sa_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sa_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opening_no_response_manual` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `closing_no_response_manual` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxm_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxm_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sm_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sm_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dgm_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dgm_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gm_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gm_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cre_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_taken` text COLLATE utf8mb4_unicode_ci,
  `learnings` text COLLATE utf8mb4_unicode_ci,
  `dealer_status_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lost_dealer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer name',
  `lost_dealer_location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-325: Lost to Another Dealer — dealer location',
  `psf_remarks` text COLLATE utf8mb4_unicode_ci,
  `ndc_remarks` text COLLATE utf8mb4_unicode_ci COMMENT 'DEC-324: NDC Remarks',
  `additional_remarks` text COLLATE utf8mb4_unicode_ci,
  `concern_source_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_sub_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `repair_order_owner` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-323: Concerns column "Repair Order Owner"',
  `ro_service_type_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_type_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_description_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxh_cause` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_concerns_dms_case_no_index` (`dms_case_no`),
  KEY `xlr8_oem_svc_concerns_repair_order_index` (`repair_order`),
  KEY `xlr8_oem_svc_concerns_opened_at_index` (`opened_at`),
  KEY `xlr8_oem_svc_concerns_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_concerns_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_concerns_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_concerns_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_concerns_cccf_code_index` (`cccf_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_fsc_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_fsc_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `claim_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_date` date DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_intake_date` date DEFAULT NULL,
  `ro_closed_date` date DEFAULT NULL,
  `sgst_rate` decimal(7,3) DEFAULT NULL,
  `sgst_amount` decimal(15,2) DEFAULT NULL,
  `cgst_rate` decimal(7,3) DEFAULT NULL,
  `cgst_amount` decimal(15,2) DEFAULT NULL,
  `igst_rate` decimal(7,3) DEFAULT NULL,
  `igst_amount` decimal(15,2) DEFAULT NULL,
  `tax_amount` decimal(15,2) DEFAULT NULL,
  `credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `credited_amount` decimal(15,2) DEFAULT NULL,
  `debit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debit_date` date DEFAULT NULL,
  `debited_amount` decimal(15,2) DEFAULT NULL,
  `mfg_ack_date` date DEFAULT NULL,
  `party_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_fsc_claims_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_fsc_claims_branch_code_location_code_index` (`branch_code`,`location_code`),
  KEY `xlr8_oem_svc_fsc_claims_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_fsc_claims_claim_number_index` (`claim_number`),
  KEY `xlr8_oem_svc_fsc_claims_claim_date_index` (`claim_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_fsc_matrix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_fsc_matrix` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'FSC AMT MATRIX "Model" (the RO Open model name)',
  `pdi_amount` decimal(15,2) DEFAULT NULL,
  `first_free_service` decimal(15,2) DEFAULT NULL,
  `second_free_service` decimal(15,2) DEFAULT NULL,
  `third_free_service` decimal(15,2) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_fsc_matrix_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_fsc_matrix_model_index` (`model`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_labour`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_labour` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bill_date` date DEFAULT NULL,
  `fqc_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fqc_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `labour_group` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `labour_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `labour_group_description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `labour_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verbatim_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-347: Labour "Verbatim Name"',
  `standard_hours` decimal(15,2) DEFAULT NULL COMMENT 'DEC-347: Labour "Standard Hours"',
  `billable_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `first_technician` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `first_technician_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_technician` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount_without_tax` decimal(15,2) DEFAULT NULL,
  `discount_amount` decimal(15,2) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `ro_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-351',
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_labour_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_labour_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_labour_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_labour_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_labour_bill_date_index` (`bill_date`),
  KEY `xlr8_oem_svc_labour_fqc_code_index` (`fqc_code`),
  KEY `xlr8_oem_svc_labour_first_technician_code_index` (`first_technician_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_part_issues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_part_issues` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pr_created_date` date DEFAULT NULL,
  `dealer_location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_type_name` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_product_division` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity_requested` decimal(15,3) DEFAULT NULL,
  `quantity_issued` decimal(15,3) DEFAULT NULL,
  `discount_amount` decimal(15,2) DEFAULT NULL,
  `total_price` decimal(15,2) DEFAULT NULL,
  `gndp_price` decimal(15,2) DEFAULT NULL,
  `landed_cost` decimal(15,2) DEFAULT NULL,
  `billable_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `quantity_returned` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  `mrp` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  `ndp` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  `ro_line_amount` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  `ro_line_tax` decimal(15,2) DEFAULT NULL COMMENT 'DEC-348',
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_part_issues_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_part_issues_part_number_index` (`part_number`),
  KEY `xlr8_oem_svc_part_issues_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_part_issues_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_part_issues_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_part_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_part_returns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `return_invoice_date` date DEFAULT NULL,
  `dealer_location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `order_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_return_quantity` decimal(15,3) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_part_returns_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_part_returns_part_number_index` (`part_number`),
  KEY `xlr8_oem_svc_part_returns_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_part_returns_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_part_returns_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_pending_ros`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_pending_ros` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `days` int DEFAULT NULL,
  `pendency_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pendency_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pendency_history` json DEFAULT NULL,
  `sap_no` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tar_no` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `so_date` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_invoice_date` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_pending_ros_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_pending_ros_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_pending_ros_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_pending_ros_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_ro_open`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_ro_open` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dealer_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dms_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_date` date DEFAULT NULL,
  `ro_closed_date` date DEFAULT NULL,
  `ro_source` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_advisor` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odometer_reading` int DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `warranty_start_date` date DEFAULT NULL,
  `wap_indicator` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_hold_reason` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `carryover_reason` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `carryover_remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `carryover_history` json DEFAULT NULL,
  `revisit` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `repeat_ro_indicator` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `repeat_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `service_advisor_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_category_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_type_code` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_ro_open_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_ro_open_chassis_number_index` (`chassis_number`),
  KEY `xlr8_oem_svc_ro_open_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_ro_open_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_ro_open_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_udo_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_udo_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `claim_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_date` date DEFAULT NULL,
  `claim_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `credit_amount` decimal(15,2) DEFAULT NULL,
  `part_base` decimal(15,2) DEFAULT NULL,
  `part_gst` decimal(15,2) DEFAULT NULL,
  `part_total` decimal(15,2) DEFAULT NULL,
  `labour_base` decimal(15,2) DEFAULT NULL,
  `labour_gst` decimal(15,2) DEFAULT NULL,
  `labour_total` decimal(15,2) DEFAULT NULL,
  `claim_amount` decimal(15,2) DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_udo_claims_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_udo_claims_claim_no_index` (`claim_no`),
  KEY `xlr8_oem_svc_udo_claims_ro_number_index` (`ro_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_wap_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_wap_feedback` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dealer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `employee_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opening_happy` int DEFAULT NULL,
  `opening_unhappy` int DEFAULT NULL,
  `opening_no_response` int DEFAULT NULL,
  `opening_no_response_2` int DEFAULT NULL,
  `assistance_unhappy` int DEFAULT NULL,
  `ros_closed` int DEFAULT NULL,
  `closing_satisfied` int DEFAULT NULL,
  `closing_dissatisfied` int DEFAULT NULL,
  `closing_no_response` int DEFAULT NULL,
  `assistance_dissatisfied` int DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `feedback_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_wap_feedback_source_index` (`source`),
  KEY `xlr8_oem_svc_wap_feedback_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_wap_feedback_chassis_number_index` (`chassis_number`),
  KEY `xlr8_oem_svc_wap_feedback_branch_code_index` (`branch_code`),
  KEY `xlr8_oem_svc_wap_feedback_location_code_index` (`location_code`),
  KEY `xlr8_oem_svc_wap_feedback_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_wap_feedback_feedback_date_index` (`feedback_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_oem_svc_warranty_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_oem_svc_warranty_claims` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dealer_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_date` date DEFAULT NULL,
  `preapproval_request_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `preapproval_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ack_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ack_date` date DEFAULT NULL,
  `status` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_type` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_sub_type` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_labour_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `part_description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` decimal(15,3) DEFAULT NULL,
  `rate` decimal(15,2) DEFAULT NULL,
  `part_tax_amount` decimal(15,2) DEFAULT NULL,
  `part_sgst_amount` decimal(15,2) DEFAULT NULL,
  `part_cgst_amount` decimal(15,2) DEFAULT NULL,
  `part_igst_amount` decimal(15,2) DEFAULT NULL,
  `part_amount` decimal(15,2) DEFAULT NULL,
  `labour_amount` decimal(15,2) DEFAULT NULL,
  `standard_hours` decimal(15,3) DEFAULT NULL,
  `labour_assessable_value` decimal(15,2) DEFAULT NULL,
  `labour_cgst_amount` decimal(15,2) DEFAULT NULL,
  `labour_sgst_amount` decimal(15,2) DEFAULT NULL,
  `labour_igst_amount` decimal(15,2) DEFAULT NULL,
  `tax_amount` decimal(15,2) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT NULL,
  `rejection_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_amount` decimal(15,2) DEFAULT NULL,
  `credit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_note_date` date DEFAULT NULL,
  `debit_note_amount` decimal(15,2) DEFAULT NULL,
  `debit_note_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debit_note_date` date DEFAULT NULL,
  `branch_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dealer_channel` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_code` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_oem_svc_warranty_claims_import_log_id_index` (`import_log_id`),
  KEY `xlr8_oem_svc_warranty_claims_branch_code_location_code_index` (`branch_code`,`location_code`),
  KEY `xlr8_oem_svc_warranty_claims_invoice_number_index` (`invoice_number`),
  KEY `xlr8_oem_svc_warranty_claims_part_labour_code_index` (`part_labour_code`),
  KEY `xlr8_oem_svc_warranty_claims_ro_number_index` (`ro_number`),
  KEY `xlr8_oem_svc_warranty_claims_claim_date_index` (`claim_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_pricing_master_imports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_pricing_master_imports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `master` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `file_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `wef_date` date DEFAULT NULL,
  `message` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_master_imports_master` (`master`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_privacy_kyc_mask_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_privacy_kyc_mask_backup` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source_table` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` bigint unsigned NOT NULL,
  `source_column` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_encrypted` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kyc_mask_backup_cell_unique` (`source_table`,`source_id`,`source_column`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_sales_chat_reads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_sales_chat_reads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `record_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ENQUIRY / OTF / QUOTE / BOOKING',
  `record_id` bigint unsigned NOT NULL,
  `tab` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'WA = WhatsApp, TEAM = team chat',
  `seen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sales_chat_reads_unique` (`user_id`,`record_type`,`record_id`,`tab`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_closure`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_closure` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ro_no` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `srv_brnch_id` int NOT NULL,
  `workshop_type_id` int NOT NULL,
  `gm` int NOT NULL,
  `srvm` int NOT NULL,
  `cxm` int NOT NULL,
  `srv_adv` int NOT NULL,
  `floor_ctrl` int NOT NULL,
  `qual_ctrl` int NOT NULL,
  `tech1` int NOT NULL,
  `tech2` int DEFAULT NULL,
  `tech3` int DEFAULT NULL,
  `remarks` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_consumption`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_consumption` (
  `id` int NOT NULL AUTO_INCREMENT,
  `part_id` int NOT NULL,
  `category_id` int DEFAULT NULL,
  `division_id` int DEFAULT NULL,
  `store_id` int NOT NULL,
  `party_type_id` int DEFAULT NULL,
  `doc_id` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `doc_date` date NOT NULL,
  `month` varchar(6) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `req_quan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `iss_quan` int NOT NULL,
  `return_quan` int NOT NULL DEFAULT '0',
  `price` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '0',
  `mrp` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_master` (
  `id` int NOT NULL AUTO_INCREMENT,
  `part_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `category_id` int DEFAULT NULL,
  `division_id` int DEFAULT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `description` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mrp` decimal(11,2) DEFAULT NULL,
  `order_price` decimal(11,2) DEFAULT NULL,
  `sale_price` decimal(11,2) DEFAULT NULL,
  `dsid` int NOT NULL DEFAULT '1',
  `order_qty` int NOT NULL DEFAULT '0',
  `req_qnty` int DEFAULT '0',
  `allot_qnty` int DEFAULT '0',
  `iss_qnty` int DEFAULT '0',
  `return_qnty` int DEFAULT '0',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_order` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sap_no` int NOT NULL,
  `part_id` int NOT NULL,
  `type_id` int NOT NULL,
  `bo_qty` int NOT NULL,
  `order_quan` int NOT NULL,
  `confirm_quan` int DEFAULT NULL,
  `deliver_quan` int DEFAULT NULL,
  `transporter` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `store_id` int NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_req_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_req_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `spare_req_id` int NOT NULL,
  `part_id` int DEFAULT NULL,
  `part_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `part_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `req_quan` int NOT NULL,
  `price` decimal(11,2) DEFAULT NULL,
  `order_type_id` int NOT NULL,
  `availability_id` int DEFAULT NULL,
  `alloted_quan` int DEFAULT NULL,
  `deallot_quan` int NOT NULL DEFAULT '0',
  `issued_quan` int DEFAULT NULL,
  `returned_quan` int DEFAULT NULL,
  `verified_return_quant` int DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_request` (
  `id` int NOT NULL AUTO_INCREMENT,
  `srv_brnch_id` int NOT NULL,
  `srv_vh_cat_id` int NOT NULL,
  `workshop_type_id` int NOT NULL,
  `model` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `variant` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `regn_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cust_mobile` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cust_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `person_id` int DEFAULT NULL,
  `ro_date` date NOT NULL,
  `ro_number` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `billed_ro` int DEFAULT NULL,
  `billed_ro_date` date DEFAULT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_spare_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_spare_stock` (
  `id` int NOT NULL AUTO_INCREMENT,
  `part_id` int NOT NULL,
  `store_id` int DEFAULT NULL,
  `bin_id` int DEFAULT NULL,
  `cls_qnty` int DEFAULT NULL,
  `opn_qnty` int NOT NULL DEFAULT '0',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_svc_maxicare_treatments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_svc_maxicare_treatments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `mobile` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vertical` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `working_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `treatment_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cxm_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_manager_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `treatment_service` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ro_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `svc_maxicare_chassis_ro_idx` (`chassis_number`,`ro_number`),
  KEY `xlr8_svc_maxicare_treatments_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_svc_shield_rsa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_svc_shield_rsa` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `chassis_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odometer_reading` int unsigned DEFAULT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scheme` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(15,2) DEFAULT NULL,
  `receipt_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `sold_by_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sold_by_designation` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_advisor` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_advisor_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ser_adv_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan_date` date DEFAULT NULL,
  `punched_by` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `source_row` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_svc_shield_rsa_product_plan_number_index` (`product`,`plan_number`),
  KEY `xlr8_svc_shield_rsa_chassis_number_index` (`chassis_number`),
  KEY `xlr8_svc_shield_rsa_import_log_id_index` (`import_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_system_failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_system_failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_system_job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_system_job_batches` (
  `id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_system_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_system_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_system_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_system_sessions` (
  `id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_chat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_chat` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `participants` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_comm_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_comm_master` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entityable_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entityable_id` bigint unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status_id` bigint unsigned DEFAULT NULL,
  `action_id` bigint unsigned DEFAULT NULL,
  `extra_data` json DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `comm_master_entity_idx` (`entityable_type`,`entityable_id`),
  KEY `xlr8_utils_comm_master_status_id_index` (`status_id`),
  KEY `xlr8_utils_comm_master_action_id_index` (`action_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_comm_subscription`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_comm_subscription` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `comm_master_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comm_subscription` (`comm_master_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_comm_thread`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_comm_thread` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `comm_master_id` bigint unsigned NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `actor_id` bigint unsigned NOT NULL,
  `kind` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'EVENT',
  `action_id` bigint unsigned DEFAULT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `extra_data` json DEFAULT NULL,
  `_lft` bigint unsigned NOT NULL DEFAULT '0',
  `_rgt` bigint unsigned NOT NULL DEFAULT '0',
  `depth` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `is_internal` tinyint(1) NOT NULL DEFAULT '0',
  `edited_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `comm_thread_nested_idx` (`comm_master_id`,`_lft`,`_rgt`),
  KEY `xlr8_utils_comm_thread_action_id_index` (`action_id`),
  KEY `xlr8_utils_comm_thread_actor_id_index` (`actor_id`),
  KEY `xlr8_utils_comm_thread_parent_id_index` (`parent_id`),
  KEY `xlr8_utils_comm_thread_kind_index` (`kind`),
  CONSTRAINT `xlr8_utils_comm_thread_comm_master_id_foreign` FOREIGN KEY (`comm_master_id`) REFERENCES `xlr8_utils_comm_master` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_access` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `access_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `access_combo` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `doc_access_document_id_foreign` (`document_id`),
  KEY `doc_access_user_id_foreign` (`user_id`),
  KEY `doc_access_created_by_foreign` (`created_by`),
  KEY `doc_access_updated_by_foreign` (`updated_by`),
  KEY `doc_access_deleted_by_foreign` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_document` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `documentable_type` varchar(255) DEFAULT NULL,
  `documentable_id` bigint unsigned DEFAULT NULL,
  `kind` varchar(20) NOT NULL DEFAULT 'DOCUMENT',
  `collection` varchar(50) NOT NULL DEFAULT 'docs',
  `folder_id` bigint unsigned DEFAULT NULL,
  `doc_type` varchar(100) DEFAULT NULL COMMENT 'free text, entered at upload (DEC-224 #8)',
  `reference_no` varchar(100) DEFAULT NULL,
  `issuer` varchar(150) DEFAULT NULL,
  `issue_date` date DEFAULT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `category_id` bigint unsigned DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `tags` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `path_entity` varchar(100) DEFAULT NULL,
  `path_location` varchar(100) DEFAULT NULL,
  `path_category` varchar(100) DEFAULT NULL,
  `path_sub` varchar(100) DEFAULT NULL,
  `path_item` varchar(150) DEFAULT NULL,
  `fy` varchar(9) DEFAULT NULL,
  `info_body` text,
  `owner_id` bigint unsigned DEFAULT NULL,
  `previous_version_id` bigint unsigned DEFAULT NULL COMMENT 'the copy this one renews (phase 3)',
  `renewed_at` datetime DEFAULT NULL COMMENT 'set when a newer version replaces this copy (phase 3)',
  PRIMARY KEY (`id`),
  KEY `documents_documentable_type_documentable_id_index` (`documentable_type`,`documentable_id`),
  KEY `documents_category_id_foreign` (`category_id`),
  KEY `documents_created_by_foreign` (`created_by`),
  KEY `documents_updated_by_foreign` (`updated_by`),
  KEY `documents_deleted_by_foreign` (`deleted_by`),
  KEY `xlr8_utils_docs_document_owner_id_index` (`owner_id`),
  KEY `xlr8_utils_docs_document_folder_id_index` (`folder_id`),
  KEY `xlr8_utils_docs_document_doc_type_index` (`doc_type`),
  KEY `xlr8_utils_docs_document_previous_version_id_index` (`previous_version_id`),
  KEY `xlr8_utils_docs_document_expiry_idx` (`expiry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_folder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_folder` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '/' COMMENT 'materialised ids, e.g. /1/7/23/ (own id last)',
  `depth` tinyint unsigned NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `colour` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Tabler colour name, e.g. blue',
  `kind` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PERSONAL' COMMENT 'COMPANY (utl.docs.fldr) or PERSONAL (owner only)',
  `owner_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_utils_docs_folder_scope_idx` (`kind`,`owner_id`,`parent_id`),
  KEY `xlr8_utils_docs_folder_parent_id_index` (`parent_id`),
  KEY `xlr8_utils_docs_folder_path_index` (`path`),
  KEY `xlr8_utils_docs_folder_owner_id_index` (`owner_id`),
  KEY `xlr8_utils_docs_folder_created_by_index` (`created_by`),
  KEY `xlr8_utils_docs_folder_updated_by_index` (`updated_by`),
  KEY `xlr8_utils_docs_folder_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_group` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `doc_groups_user_id_foreign` (`user_id`),
  KEY `doc_groups_created_by_foreign` (`created_by`),
  KEY `doc_groups_updated_by_foreign` (`updated_by`),
  KEY `doc_groups_deleted_by_foreign` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_group_pivot`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_group_pivot` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `doc_group_id` bigint unsigned NOT NULL,
  `document_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `doc_group_documents_doc_group_id_foreign` (`doc_group_id`),
  KEY `doc_group_documents_document_id_foreign` (`document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_docs_share`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_docs_share` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `target_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'DOCUMENT, FOLDER or GROUP (pack)',
  `target_id` bigint unsigned NOT NULL,
  `grantee_type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'USER, DESIGNATION, DEPARTMENT or SCOPE',
  `user_id` bigint unsigned DEFAULT NULL,
  `grantee_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'designation / department / scope code',
  `scope_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'SCOPE only: branch, location, department, division, vertical',
  `level` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'VIEW' COMMENT 'VIEW, DOWNLOAD, EDIT, MANAGE',
  `until` date DEFAULT NULL COMMENT 'the share lapses after this day',
  `message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shared_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_utils_docs_share_target_idx` (`target_type`,`target_id`),
  KEY `xlr8_utils_docs_share_grantee_idx` (`grantee_type`,`grantee_code`),
  KEY `xlr8_utils_docs_share_user_id_index` (`user_id`),
  KEY `xlr8_utils_docs_share_shared_by_index` (`shared_by`),
  KEY `xlr8_utils_docs_share_created_by_index` (`created_by`),
  KEY `xlr8_utils_docs_share_updated_by_index` (`updated_by`),
  KEY `xlr8_utils_docs_share_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_enum_columns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_enum_columns` (
  `id` int NOT NULL AUTO_INCREMENT,
  `keyword` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `tbl_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `col_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `details` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `recursive` int NOT NULL DEFAULT '0',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `keyword` (`keyword`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_help_usage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_help_usage` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `event` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ref` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_utils_help_usage_user_id_index` (`user_id`),
  KEY `xlr8_utils_help_usage_event_index` (`event`),
  KEY `xlr8_utils_help_usage_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_import_sheet_headers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_import_sheet_headers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workbook` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sheet_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `headers` json NOT NULL,
  `import_log_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_utils_import_sheet_headers_book_sheet_unique` (`workbook`,`sheet_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_keyvalue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_keyvalue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `keyword_code` varchar(50) DEFAULT NULL,
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(150) NOT NULL,
  `value` text NOT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `parent_id` varchar(255) DEFAULT NULL,
  `level` int NOT NULL DEFAULT '0',
  `path` text,
  `extra_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `status` int NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_utils_keyvalue_keyword_code_code_unique` (`keyword_code`,`code`),
  UNIQUE KEY `keyvalue_keyword_code_code_unique` (`keyword_code`,`code`),
  KEY `keyvalues_parent_id_foreign` (`parent_id`),
  KEY `keyvalues_status_index` (`status`),
  KEY `keyvalues_created_by_foreign` (`created_by`),
  KEY `keyvalues_updated_by_foreign` (`updated_by`),
  KEY `keyvalues_deleted_by_foreign` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_keyword_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_keyword_master` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) DEFAULT NULL,
  `keyword` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text,
  `is_recursive` tinyint(1) NOT NULL DEFAULT '0',
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `extra_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `status` int NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `keyword_masters_keyword_unique` (`keyword`),
  UNIQUE KEY `keyword_master_keyword_unique` (`keyword`),
  UNIQUE KEY `xlr8_utils_keyword_master_code_unique` (`code`),
  KEY `keyword_masters_keyword_index` (`keyword`),
  KEY `keyword_masters_status_index` (`status`),
  KEY `keyword_masters_created_by_foreign` (`created_by`),
  KEY `keyword_masters_updated_by_foreign` (`updated_by`),
  KEY `keyword_masters_deleted_by_foreign` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_label_overrides`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_label_overrides` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `locale` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en',
  `group` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'language file name, e.g. booking',
  `key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'dotted key in the file, e.g. fields.branch_code',
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_utils_label_overrides_key_unique` (`locale`,`group`,`key`),
  KEY `xlr8_utils_label_overrides_created_by_index` (`created_by`),
  KEY `xlr8_utils_label_overrides_updated_by_index` (`updated_by`),
  KEY `xlr8_utils_label_overrides_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_noty_alert`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_noty_alert` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `sender_id` bigint unsigned DEFAULT NULL,
  `severity` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_id` bigint unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `read_at` timestamp NULL DEFAULT NULL,
  `is_sent_via_fcm` tinyint(1) NOT NULL DEFAULT '0',
  `sent_at` timestamp NULL DEFAULT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `dispatch_id` bigint unsigned DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `alerts_sender_id_foreign` (`sender_id`),
  KEY `alerts_created_by_foreign` (`created_by`),
  KEY `alerts_updated_by_foreign` (`updated_by`),
  KEY `alerts_deleted_by_foreign` (`deleted_by`),
  KEY `alerts_user_id_index` (`user_id`),
  KEY `alerts_severity_index` (`severity`),
  KEY `alerts_is_read_index` (`is_read`),
  KEY `alerts_reference_type_reference_id_index` (`reference_type`,`reference_id`),
  KEY `alerts_created_at_index` (`created_at`),
  KEY `xlr8_utils_noty_alert_dispatch_id_index` (`dispatch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_noty_dispatch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_noty_dispatch` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` char(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_id` bigint unsigned DEFAULT NULL,
  `channels` json DEFAULT NULL,
  `data` json DEFAULT NULL,
  `template` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `idempotency_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sender_id` bigint unsigned DEFAULT NULL,
  `recipient_count` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_utils_noty_dispatch_idempotency_key_unique` (`idempotency_key`),
  KEY `xlr8_utils_noty_dispatch_ref_type_ref_id_index` (`ref_type`,`ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_noty_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_noty_master` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `total_count` int unsigned NOT NULL DEFAULT '0',
  `unread_count` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notifications_master_user_id_unique` (`user_id`),
  KEY `notifications_master_created_by_foreign` (`created_by`),
  KEY `notifications_master_updated_by_foreign` (`updated_by`),
  KEY `notifications_master_unread_count_index` (`unread_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_noty_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_noty_message` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sender_id` bigint unsigned NOT NULL,
  `receiver_id` bigint unsigned NOT NULL,
  `message_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text',
  `reply_to_id` bigint unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `read_at` timestamp NULL DEFAULT NULL,
  `is_sent_via_fcm` tinyint(1) NOT NULL DEFAULT '0',
  `sent_at` timestamp NULL DEFAULT NULL,
  `attachments` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `messages_created_by_foreign` (`created_by`),
  KEY `messages_updated_by_foreign` (`updated_by`),
  KEY `messages_deleted_by_foreign` (`deleted_by`),
  KEY `messages_sender_id_index` (`sender_id`),
  KEY `messages_receiver_id_index` (`receiver_id`),
  KEY `messages_is_read_index` (`is_read`),
  KEY `messages_sender_id_receiver_id_index` (`sender_id`,`receiver_id`),
  KEY `messages_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_noty_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_noty_notification` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `sender_id` bigint unsigned DEFAULT NULL,
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` char(1) NOT NULL DEFAULT 'N',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_id` bigint unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `read_at` timestamp NULL DEFAULT NULL,
  `is_sent_via_fcm` tinyint(1) NOT NULL DEFAULT '0',
  `sent_at` timestamp NULL DEFAULT NULL,
  `priority` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `category` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `dispatch_id` bigint unsigned DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_created_by_foreign` (`created_by`),
  KEY `notifications_updated_by_foreign` (`updated_by`),
  KEY `notifications_deleted_by_foreign` (`deleted_by`),
  KEY `notifications_user_id_index` (`user_id`),
  KEY `notifications_sender_id_index` (`sender_id`),
  KEY `notifications_type_index` (`type`),
  KEY `notifications_is_read_index` (`is_read`),
  KEY `notifications_priority_index` (`priority`),
  KEY `notifications_reference_type_reference_id_index` (`reference_type`,`reference_id`),
  KEY `notifications_created_at_index` (`created_at`),
  KEY `xlr8_utils_noty_notification_kind_index` (`kind`),
  KEY `xlr8_utils_noty_notification_dispatch_id_index` (`dispatch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_setting_scope`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_setting_scope` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_setting_scope` (`setting_key`,`scope_type`,`scope_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_support_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_support_request` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned DEFAULT NULL,
  `requester_id` bigint unsigned NOT NULL,
  `category` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `route` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bundle_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bundle_bytes` int unsigned DEFAULT NULL,
  `purged_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_utils_support_request_ticket_id_index` (`ticket_id`),
  KEY `xlr8_utils_support_request_requester_id_index` (`requester_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_synonyms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_synonyms` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Branch, Fuel, Segment, Permit, City, ...',
  `canonical` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Stable code / master value',
  `synonym` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Alternate spelling',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_entity_synonym` (`entity_type`,`synonym`),
  KEY `idx_entity_canonical` (`entity_type`,`canonical`),
  KEY `idx_entity_active` (`entity_type`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_system_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_system_setting` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Human-readable label for admin interface',
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `default_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'Default value if not set',
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'string',
  `input_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text' COMMENT 'text, textarea, json, file, image, select, toggle, color, number, email',
  `validation_rules` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'Laravel validation rules',
  `options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin COMMENT 'JSON array of options for select/radio inputs',
  `help_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'Helper text shown in admin UI',
  `topic` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Setting topic/category: site, dealership, pricing',
  `group` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Group name within topic for UI organization',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT 'Order within group',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `iseditable` tinyint(1) NOT NULL DEFAULT '1',
  `is_visible` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Show in admin UI',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Soft delete flag',
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `system_settings_key_unique` (`key`),
  KEY `system_settings_key_index` (`key`),
  KEY `system_settings_created_by_foreign` (`created_by`),
  KEY `system_settings_updated_by_foreign` (`updated_by`),
  KEY `system_settings_topic_index` (`topic`),
  KEY `system_settings_group_index` (`group`),
  KEY `system_settings_topic_group_index` (`topic`,`group`),
  KEY `system_settings_iseditable_index` (`iseditable`),
  KEY `system_settings_is_visible_index` (`is_visible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_system_setting_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_system_setting_audit` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `setting_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'created, updated, deleted',
  `old_value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `new_value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `system_setting_audits_setting_id_created_at_index` (`setting_id`,`created_at`),
  KEY `system_setting_audits_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `system_setting_audits_action_index` (`action`),
  KEY `system_setting_audits_created_by_foreign` (`created_by`),
  KEY `system_setting_audits_updated_by_foreign` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_task`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_task` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'FRESH',
  `owner_id` bigint unsigned NOT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `deadline` datetime DEFAULT NULL,
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_id` bigint unsigned DEFAULT NULL,
  `is_group` tinyint(1) NOT NULL DEFAULT '0',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_utils_task_ref_type_ref_id_index` (`ref_type`,`ref_id`),
  KEY `xlr8_utils_task_status_index` (`status`),
  KEY `xlr8_utils_task_owner_id_index` (`owner_id`),
  KEY `xlr8_utils_task_deadline_index` (`deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_task_person`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_task_person` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_person_role` (`task_id`,`user_id`,`role`),
  KEY `xlr8_utils_task_person_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_ticket`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_ticket` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `branch_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `fy` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `seq` int unsigned NOT NULL,
  `category` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'NEW',
  `title` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `requester_id` bigint unsigned NOT NULL,
  `owner_id` bigint unsigned DEFAULT NULL,
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ref_id` bigint unsigned DEFAULT NULL,
  `due_at` datetime DEFAULT NULL,
  `sla_paused_at` datetime DEFAULT NULL,
  `sla_paused_minutes` int unsigned NOT NULL DEFAULT '0',
  `breached_at` datetime DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `close_reason` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_utils_ticket_number_unique` (`number`),
  KEY `xlr8_utils_ticket_ref_type_ref_id_index` (`ref_type`,`ref_id`),
  KEY `xlr8_utils_ticket_status_index` (`status`),
  KEY `xlr8_utils_ticket_requester_id_index` (`requester_id`),
  KEY `xlr8_utils_ticket_owner_id_index` (`owner_id`),
  KEY `xlr8_utils_ticket_due_at_index` (`due_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_ticket_counter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_ticket_counter` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `branch_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `fy` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_seq` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_counter` (`branch_code`,`fy`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_utils_ticket_person`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_utils_ticket_person` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_person_role` (`ticket_id`,`user_id`,`role`),
  KEY `xlr8_utils_ticket_person_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_accessories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_accessories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `part_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'OEM / internal part number (unique)',
  `type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Accessory' COMMENT 'Accessory|Ceramic|PPF|Maxicare|GPS_VLTD|RTO_Tape|Kazam',
  `display_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `item` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Item / product name',
  `ndp` decimal(12,2) DEFAULT NULL COMMENT 'Net dealer price',
  `mrp` decimal(12,2) DEFAULT NULL COMMENT 'MRP rounded',
  `set_qty` int unsigned NOT NULL DEFAULT '1',
  `discount` decimal(8,4) DEFAULT NULL COMMENT 'Retail margin % (Retn %)',
  `details` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bundle` tinyint(1) NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1=active, 0=inactive',
  `wef_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_accessories_part_no_unique` (`part_no`),
  KEY `idx_acc_type_status` (`type`,`status`),
  KEY `idx_acc_status_part` (`status`,`part_no`),
  KEY `idx_acc_created_by` (`created_by`),
  KEY `idx_acc_updated_by` (`updated_by`),
  KEY `idx_acc_deleted_by` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_accessory_scopes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_accessory_scopes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `part_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Soft ref → xlr8_vehicle_accessories.part_no',
  `segment_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Soft ref → xlr8_vehicle_segment.code | NULL=ANY',
  `model_code` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Soft ref → xlr8_vehicle_model.code | NULL=ANY',
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Soft ref → xlr8_vehicle_variant.code | NULL=ANY',
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Passenger|Goods|… | NULL/empty=ANY',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1=active, 0=inactive',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_acc_scope` (`part_no`,`segment_code`,`model_code`,`variant_code`,`permit`),
  KEY `idx_acc_scope_match` (`segment_code`,`model_code`,`variant_code`,`permit`),
  KEY `idx_acc_scope_part_status` (`part_no`,`status`),
  KEY `idx_acc_scope_created_by` (`created_by`),
  KEY `idx_acc_scope_updated_by` (`updated_by`),
  KEY `idx_acc_scope_deleted_by` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_color`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_color` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `segment_code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sub_segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hex_code` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_color_model_variant_code_unique` (`model_code`,`variant_code`,`code`),
  KEY `xlr8_vehicle_color_is_active_index` (`is_active`),
  KEY `xlr8_vehicle_color_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_color_sub_segment_code_index` (`sub_segment_code`),
  KEY `xlr8_vehicle_color_model_code_index` (`model_code`),
  KEY `xlr8_vehicle_color_created_by_index` (`created_by`),
  KEY `xlr8_vehicle_color_updated_by_index` (`updated_by`),
  KEY `xlr8_vehicle_color_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_feature_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_feature_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `feature_group` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_feature_item_code_unique` (`code`),
  KEY `xlr8_vehicle_feature_item_feature_group_index` (`feature_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_model` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `segment_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sub_segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `oem_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_model_code_unique` (`code`),
  KEY `xlr8_vehicle_model_brand_code_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_model_is_active_index` (`is_active`),
  KEY `xlr8_vehicle_model_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_model_sub_segment_code_index` (`sub_segment_code`),
  KEY `xlr8_vehicle_model_oem_code_index` (`oem_name`),
  KEY `xlr8_vehicle_model_created_by_index` (`created_by`),
  KEY `xlr8_vehicle_model_updated_by_index` (`updated_by`),
  KEY `xlr8_vehicle_model_deleted_by_index` (`deleted_by`),
  KEY `idx_veh_mdl_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_model_spec`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_model_spec` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `spec_item_code` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veh_model_spec_model_item_unique` (`model_code`,`spec_item_code`),
  KEY `xlr8_vehicle_model_spec_model_code_index` (`model_code`),
  KEY `xlr8_vehicle_model_spec_spec_item_code_index` (`spec_item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `colours` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'price group colours CC:NAME,CC:NAME (DEC-228)',
  `channel` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `price_list` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wef_date` date NOT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `ex_showroom_price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `assessable_value_with_freight` decimal(14,2) NOT NULL DEFAULT '0.00',
  `gst_percent` decimal(5,2) NOT NULL DEFAULT '0.00',
  `gst_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `mm_invoice_amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `dealer_margin` decimal(14,2) NOT NULL DEFAULT '0.00',
  `curr_oem_scheme` decimal(14,2) NOT NULL DEFAULT '0.00',
  `curr_dealer_cont` decimal(14,2) NOT NULL DEFAULT '0.00',
  `curr_cash_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `curr_acc_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `curr_shield_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_oem_scheme` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_dealer_cont` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_cash_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_acc_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_shield_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `old_shield_elg` decimal(6,4) NOT NULL DEFAULT '0.0000',
  `old_acc_elg` decimal(6,4) NOT NULL DEFAULT '0.0000',
  `curr_shield_elg` decimal(6,4) NOT NULL DEFAULT '0.0000',
  `curr_acc_elg` decimal(6,4) NOT NULL DEFAULT '0.0000',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pricing_model_ch_wef` (`model_code`,`channel`,`wef_date`),
  KEY `idx_pricing_model_active` (`model_code`,`is_active`),
  KEY `idx_23b474fd_sess` (`import_session_id`),
  KEY `idx_pricing_price_list` (`price_list`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_accessory_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_accessory_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `accessory_id` bigint unsigned DEFAULT NULL,
  `part_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `wef_date` date DEFAULT NULL,
  `action` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `acc_hist_part_wef_idx` (`part_no`,`wef_date`),
  KEY `xlr8_vehicle_pricing_accessory_history_accessory_id_index` (`accessory_id`),
  KEY `xlr8_vehicle_pricing_accessory_history_part_no_index` (`part_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_addon_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_addon_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `addon_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `addon_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `action` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_addons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `addon_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scheme_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shield_pack` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transmission` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fuel` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tenure_years` tinyint unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `oem_share` decimal(14,2) NOT NULL DEFAULT '0.00',
  `dealer_share` decimal(14,2) NOT NULL DEFAULT '0.00',
  `default_allocation` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'B',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_addon_model_type` (`model_code`,`addon_type`,`is_active`),
  KEY `idx_d96ab97e_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_calc_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_calc_results` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned NOT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_list` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `snapshots` smallint unsigned NOT NULL DEFAULT '0',
  `message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_calc_session_code` (`import_session_id`,`model_code`),
  KEY `idx_calc_session_status` (`import_session_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_change_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_change_flags` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned NOT NULL,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `change_type` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `field_name` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `new_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_processed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cf_session_processed` (`import_session_id`,`is_processed`),
  KEY `idx_cf_type` (`change_type`),
  KEY `idx_cf_model` (`model_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_dealer_charges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_dealer_charges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `charge_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `charge_name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL,
  `incidental` decimal(12,2) NOT NULL DEFAULT '0.00',
  `fastag` decimal(12,2) NOT NULL DEFAULT '0.00',
  `trc` decimal(12,2) NOT NULL DEFAULT '0.00',
  `rto_tape` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cod` decimal(12,2) NOT NULL DEFAULT '0.00',
  `kazam` decimal(12,2) NOT NULL DEFAULT '0.00',
  `extra_json` json DEFAULT NULL,
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_dc_seg_active` (`segment`,`is_active`),
  KEY `idx_bd43c880_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_discount_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_discount_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `discount_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `action` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_discounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_discounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_type` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scheme_name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_category` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `oem_share` decimal(14,2) NOT NULL DEFAULT '0.00',
  `dealer_share` decimal(14,2) NOT NULL DEFAULT '0.00',
  `amount` decimal(14,2) DEFAULT NULL,
  `total_discount` decimal(14,2) NOT NULL DEFAULT '0.00',
  `allocation_type` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'B',
  `is_conditional` tinyint(1) NOT NULL DEFAULT '0',
  `linked_to` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extra_json` json DEFAULT NULL,
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_disc_model_type` (`model_code`,`discount_type`,`is_active`),
  KEY `idx_disc_alloc` (`allocation_type`),
  KEY `idx_9faf03e2_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pricing_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `wef_date` date DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `action` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_phist_model` (`model_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_holds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_holds` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `is_held` tinyint(1) NOT NULL DEFAULT '0',
  `held_at` timestamp NULL DEFAULT NULL,
  `held_by` bigint unsigned DEFAULT NULL,
  `hold_reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reopened_at` timestamp NULL DEFAULT NULL,
  `reopened_by` bigint unsigned DEFAULT NULL,
  `reopen_reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hold_scope` (`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_import_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_import_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `wef_date` date DEFAULT NULL,
  `hold_scopes` json DEFAULT NULL,
  `hold_lists` json DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'idle',
  `current_stage` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'idle' COMMENT 'idle|detecting|awaiting_vehicle|importing_prices|awaiting_addons|importing_addons|awaiting_rules|calculating|summary|completed|cancelled',
  `selected_sheets` json DEFAULT NULL,
  `selected_segments` json DEFAULT NULL,
  `stats` json DEFAULT NULL,
  `progress` json DEFAULT NULL,
  `source_filename` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `upload_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancelled_by` bigint unsigned DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `completed_by` bigint unsigned DEFAULT NULL,
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_impsess_status` (`status`),
  KEY `idx_impsess_wef` (`wef_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_addon_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_addon_rates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `base_rule_id` bigint unsigned DEFAULT NULL,
  `insurance_company` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Private',
  `addon_slug` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `addon_name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rate_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'fixed',
  `rate_value` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `rate_text` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `applies_on` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'od',
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_insaddon_co_permit` (`insurance_company`,`permit`,`is_active`),
  KEY `idx_cd8fb22f_sess` (`import_session_id`),
  KEY `idx_ins_addon_base_rule` (`base_rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_addons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_pricing_ins_addons_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_base_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_base_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `company` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `od_years` tinyint unsigned DEFAULT NULL,
  `tp_years` tinyint unsigned DEFAULT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-254: blank = every model',
  `fuel_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wheels` tinyint unsigned DEFAULT NULL,
  `seating` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cc_range` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gvw_range` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `od_factor` decimal(10,6) NOT NULL DEFAULT '0.000000',
  `od_surcharge` decimal(8,4) NOT NULL DEFAULT '0.0000',
  `od_discount_rate` decimal(8,2) DEFAULT NULL COMMENT 'DEC-254: OD discount %, blank = the setting',
  `tp_basic` decimal(12,2) NOT NULL DEFAULT '0.00',
  `tp_per_passenger` decimal(12,2) NOT NULL DEFAULT '0.00',
  `tp_legal_driver` decimal(12,2) NOT NULL DEFAULT '0.00',
  `tp_non_fare_passenger` decimal(12,2) NOT NULL DEFAULT '0.00',
  `tp_bi_fuel_kit` decimal(12,2) NOT NULL DEFAULT '0.00',
  `tp_pa_owner` decimal(15,2) NOT NULL DEFAULT '0.00',
  `heads` json DEFAULT NULL,
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_insbase_permit` (`permit`,`is_active`),
  KEY `idx_bd859fcf_sess` (`import_session_id`),
  KEY `xlr8_vehicle_pricing_ins_base_rules_model_code_index` (`model_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_companies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_companies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_name` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_pricing_ins_companies_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_defaults`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_defaults` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Private',
  `insurance_company` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` smallint unsigned NOT NULL DEFAULT '1',
  `sequence` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-255: blank = first company, ROUND_ROBIN = per user',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_insdef_model_permit` (`model_code`,`permit`),
  KEY `idx_873a45eb_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_idv_slots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_idv_slots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `base_rule_id` bigint unsigned NOT NULL,
  `year_no` tinyint unsigned NOT NULL,
  `idv_basis` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `idv_pct` decimal(6,3) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ins_idv_base_rule` (`base_rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_ins_rotation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_ins_rotation` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `model_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permit` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'insurance permit',
  `last_company` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'the default company the user was last given',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vp_ins_rotation_user_scope_uq` (`user_id`,`model_code`,`permit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_pending_changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_pending_changes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `table_name` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'the rule table, or "settings"',
  `row_key` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'the row id, or the setting key',
  `action` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'insert / update / delete / hard_delete / setting',
  `label` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'what changed, in words',
  `before` json DEFAULT NULL COMMENT 'the values before the first pending change',
  `after` json DEFAULT NULL COMMENT 'the values now',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_vp_pending_row_idx` (`table_name`,`row_key`),
  KEY `xlr8_vehicle_pricing_pending_changes_created_by_index` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_permit_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_permit_map` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_permit` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `wheels` tinyint unsigned DEFAULT NULL,
  `rto_permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `insu_permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ppm_permit_wheels` (`vehicle_permit`,`wheels`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_profile` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `segment` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `taxi_price` tinyint(1) NOT NULL DEFAULT '0',
  `fuel_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wheels` tinyint unsigned DEFAULT NULL,
  `seating` smallint unsigned DEFAULT NULL,
  `cc_or_power` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gvw` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transmission` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_vehicle_master_complete` tinyint(1) NOT NULL DEFAULT '0',
  `is_pricing_template_complete` tinyint(1) NOT NULL DEFAULT '0',
  `is_rule_profile_complete` tinyint(1) NOT NULL DEFAULT '0',
  `is_publishable` tinyint(1) NOT NULL DEFAULT '0',
  `is_disabled` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_profile_model` (`model_code`),
  KEY `idx_profile_segment` (`segment`),
  KEY `idx_profile_publishable` (`is_publishable`),
  KEY `idx_e70cd5a6_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_recalc_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_recalc_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'running',
  `reasons` json DEFAULT NULL,
  `vehicles` int unsigned NOT NULL DEFAULT '0',
  `published` int unsigned NOT NULL DEFAULT '0',
  `failed` int unsigned NOT NULL DEFAULT '0',
  `skipped` int unsigned NOT NULL DEFAULT '0',
  `snapshots` int unsigned NOT NULL DEFAULT '0',
  `failures` json DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `finished_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_recalc_runs_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_rto_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_rto_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `wheels` tinyint unsigned DEFAULT NULL,
  `reg_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gvw_range` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `seater` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fuel_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cc_range` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assessable_range` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tax_factor` decimal(10,6) NOT NULL DEFAULT '0.000000',
  `tax_basis` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tax_slab` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `surcharge` decimal(12,2) NOT NULL DEFAULT '0.00',
  `surcharge_formula` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hypothecation` decimal(12,2) NOT NULL DEFAULT '0.00',
  `green_tax` decimal(12,2) NOT NULL DEFAULT '0.00',
  `registration_fee` decimal(12,2) NOT NULL DEFAULT '0.00',
  `duplicate_tax_card` decimal(12,2) NOT NULL DEFAULT '0.00',
  `fitness` decimal(12,2) NOT NULL DEFAULT '0.00',
  `penalty` decimal(12,2) NOT NULL DEFAULT '0.00',
  `rto_tape` decimal(12,2) NOT NULL DEFAULT '0.00',
  `wef_date` date DEFAULT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `extra_json` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rto_permit` (`permit`,`is_active`),
  KEY `idx_a44d992f_sess` (`import_session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_session_changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_session_changes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned NOT NULL,
  `step` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `table_name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `row_id` bigint unsigned NOT NULL,
  `action` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `before` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_psc_session` (`import_session_id`,`id`),
  KEY `xlr8_vps_changes_session_step_index` (`import_session_id`,`step`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_sheet_headers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_sheet_headers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sheet_code` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'PRICE_LIST_PV, VEHICLE_INFO, RSA, SHIELD, ...',
  `field_code` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Stable code used in application logic',
  `label` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Current Excel header text',
  `aliases` json DEFAULT NULL COMMENT 'Alternate labels that still map to field_code',
  `data_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'string' COMMENT 'string|decimal|int|date|bool',
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sheet_field` (`sheet_code`,`field_code`),
  KEY `idx_sheet_active` (`sheet_code`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_snapshots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `model_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'OEM Code = variant.code',
  `colours` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'price group colours CC:NAME,CC:NAME (DEC-228)',
  `variant_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `channel` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `vin_type` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'nv' COMMENT 'nv|ov',
  `permit` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `price_list` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vehicle_permit` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rto_permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `insu_permit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wef_date` date NOT NULL,
  `payload` json NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `expired_on` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_snap_code_ch_vin_permit_wef` (`model_code`,`channel`,`vin_type`,`permit`,`wef_date`),
  KEY `idx_snap_sess` (`import_session_id`),
  KEY `idx_snap_active_wef` (`is_active`,`wef_date`),
  KEY `idx_snapshots_list` (`price_list`,`channel`,`vin_type`,`is_active`),
  KEY `idx_snap_list_query` (`channel`,`vin_type`,`wef_date`),
  KEY `idx_snap_wef_expired` (`wef_date`,`expired_on`),
  KEY `idx_snap_updated_at` (`updated_at`),
  KEY `idx_snap_variant_code` (`variant_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_pricing_tcs_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_pricing_tcs_config` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `limit_amount` decimal(14,2) NOT NULL DEFAULT '1000000.00',
  `rate_pct` decimal(5,2) NOT NULL DEFAULT '1.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_segment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_segment` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sales_waba_id` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-270: WhatsApp phone number id of the Sales CRM team (SLS)',
  `service_waba_id` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-270: WhatsApp phone number id of the Service CRM team (SRV)',
  `insurance_waba_id` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'DEC-270: WhatsApp phone number id of the Insurance CRM team (INS)',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_segment_brand_code_code_unique` (`code`),
  KEY `xlr8_vehicle_segment_is_active_index` (`is_active`),
  KEY `xlr8_vehicle_segment_created_by_index` (`created_by`),
  KEY `xlr8_vehicle_segment_updated_by_index` (`updated_by`),
  KEY `xlr8_vehicle_segment_deleted_by_index` (`deleted_by`),
  KEY `xlr8_vehicle_segment_sales_waba_id_index` (`sales_waba_id`),
  KEY `xlr8_vehicle_segment_service_waba_id_index` (`service_waba_id`),
  KEY `xlr8_vehicle_segment_insurance_waba_id_index` (`insurance_waba_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_spec_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_spec_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_spec_item_code_unique` (`code`),
  KEY `xlr8_vehicle_spec_item_category_index` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_subsegment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_subsegment` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `segment_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_subsegment_segment_code_code_unique` (`segment_code`,`code`),
  KEY `xlr8_vehicle_subsegment_is_active_index` (`is_active`),
  KEY `xlr8_vehicle_subsegment_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_subsegment_created_by_index` (`created_by`),
  KEY `xlr8_vehicle_subsegment_updated_by_index` (`updated_by`),
  KEY `xlr8_vehicle_subsegment_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_trim`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_trim` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_trim_variant_code_unique` (`variant_code`),
  KEY `xlr8_vehicle_trim_model_code_index` (`model_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_trim_feature`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_trim_feature` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `variant_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `feature_item_code` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veh_trim_feature_variant_item_unique` (`variant_code`,`feature_item_code`),
  KEY `xlr8_vehicle_trim_feature_variant_code_index` (`variant_code`),
  KEY `xlr8_vehicle_trim_feature_feature_item_code_index` (`feature_item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_variant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_variant` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `segment_code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sub_segment_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stem_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `oem_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `custom_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `display_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color_hex` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `colours` varchar(2000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_codes` text COLLATE utf8mb4_unicode_ci COMMENT 'DEC-276: every full OEM code with colour, space-separated — search only',
  `merged_into` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permit_id` bigint unsigned DEFAULT NULL,
  `taxi_price` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fuel_type_id` bigint unsigned DEFAULT NULL,
  `seating_capacity` int unsigned DEFAULT NULL,
  `wheels` tinyint unsigned DEFAULT NULL,
  `gvw` int unsigned DEFAULT NULL,
  `gst_percent` decimal(5,2) DEFAULT NULL,
  `cc_capacity` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `motor` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transmission` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `drivetrain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body_type_id` bigint unsigned DEFAULT NULL,
  `body_make_id` bigint unsigned DEFAULT NULL,
  `is_csd` tinyint(1) NOT NULL DEFAULT '0',
  `csd_index` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shield_pack` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accessories_pack` decimal(15,2) DEFAULT NULL COMMENT 'DEC-277: accessories pack value — the accessories discount needs pack × Acc Dsc Elg chosen',
  `status_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `xlr8_vehicle_variant_model_code_brand_code_index` (`model_code`),
  KEY `xlr8_vehicle_variant_brand_code_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_variant_segment_code_index` (`segment_code`),
  KEY `xlr8_vehicle_variant_sub_segment_code_index` (`sub_segment_code`),
  KEY `xlr8_vehicle_variant_model_code_index` (`model_code`),
  KEY `xlr8_vehicle_variant_permit_id_index` (`permit_id`),
  KEY `xlr8_vehicle_variant_fuel_type_id_index` (`fuel_type_id`),
  KEY `xlr8_vehicle_variant_body_type_id_index` (`body_type_id`),
  KEY `xlr8_vehicle_variant_body_make_id_index` (`body_make_id`),
  KEY `xlr8_vehicle_variant_status_id_index` (`status_id`),
  KEY `xlr8_vehicle_variant_created_by_index` (`created_by`),
  KEY `xlr8_vehicle_variant_updated_by_index` (`updated_by`),
  KEY `xlr8_vehicle_variant_deleted_by_index` (`deleted_by`),
  KEY `idx_veh_var_code` (`code`),
  KEY `idx_veh_var_model` (`model_code`),
  KEY `xlr8_vehicle_variant_stem_code_index` (`stem_code`),
  KEY `xlr8_vehicle_variant_merged_into_index` (`merged_into`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_vehicle_vin_year_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_vehicle_vin_year_codes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `financial_year` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` tinyint unsigned NOT NULL DEFAULT '1',
  `year_char` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_vehicle_vin_year_codes_financial_year_unique` (`financial_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'business key, e.g. WA0001',
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `provider` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'JSCORETECH' COMMENT 'META (Cloud API) / JSCORETECH (wa.jscoretech.com)',
  `display_phone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'the business number customers see',
  `phone_number_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Meta phone number ID',
  `waba_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'WhatsApp Business Account ID',
  `access_token` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'API key / system-user token, encrypted',
  `app_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Meta app ID (sample media for media-header templates)',
  `app_secret` text COLLATE utf8mb4_unicode_ci COMMENT 'encrypted; checks the webhook signature when set',
  `api_version` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'v23.0',
  `webhook_verify_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verified_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quality_rating` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_verified_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_accounts_code_unique` (`code`),
  KEY `xlr8_waba_accounts_phone_number_id_index` (`phone_number_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_campaign_recipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_campaign_recipients` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `campaign_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'digits with country code, no +',
  `name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data` json DEFAULT NULL,
  `enquiry_ref` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'the enquiry reference XENQ-{id} the contact came from or opened',
  `status` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING / SENDING / SENT / DELIVERED / READ / FAILED / SKIPPED',
  `claim_token` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'the worker run that claimed the row',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `wa_message_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `replied_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_campaign_recipients_campaign_code_phone_unique` (`campaign_code`,`phone`),
  KEY `xlr8_waba_campaign_recipients_campaign_code_status_index` (`campaign_code`,`status`),
  KEY `xlr8_waba_campaign_recipients_wa_message_id_index` (`wa_message_id`),
  KEY `xlr8_waba_campaign_recipients_claim_token_index` (`claim_token`),
  KEY `xlr8_waba_campaign_recipients_enquiry_ref_index` (`enquiry_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_campaigns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_campaigns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'business key, e.g. WC2026000001',
  `account_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `event_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DRAFT' COMMENT 'DRAFT / SCHEDULED / RUNNING / COMPLETED / CANCELLED / FAILED',
  `contact_source` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'EXCEL / PASTE / ENQUIRY (a saved enquiry filter)',
  `enquiry_filter_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'xlr8_crm_enquiry_filters.name when contact_source = ENQUIRY',
  `columns` json DEFAULT NULL,
  `variable_map` json DEFAULT NULL,
  `header_media_url` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `header_media_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `header_media_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `total_count` int unsigned NOT NULL DEFAULT '0',
  `sent_count` int unsigned NOT NULL DEFAULT '0',
  `delivered_count` int unsigned NOT NULL DEFAULT '0',
  `read_count` int unsigned NOT NULL DEFAULT '0',
  `replied_count` int unsigned NOT NULL DEFAULT '0',
  `failed_count` int unsigned NOT NULL DEFAULT '0',
  `skipped_count` int unsigned NOT NULL DEFAULT '0',
  `invalid_count` int unsigned NOT NULL DEFAULT '0',
  `last_error` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_campaigns_code_unique` (`code`),
  KEY `xlr8_waba_campaigns_status_scheduled_at_index` (`status`,`scheduled_at`),
  KEY `xlr8_waba_campaigns_purpose_code_index` (`purpose_code`),
  KEY `xlr8_waba_campaigns_event_account_index` (`event_code`,`account_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_conversations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'business key, e.g. WV00000001',
  `account_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'customer number: digits with country code, no +',
  `name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'WhatsApp profile name',
  `enquiry_ref` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'the enquiry reference XENQ-{id} this chat belongs to',
  `campaign_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'the campaign the customer answered',
  `link_status` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'LINKED / UNMATCHED / ERROR',
  `link_kind` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'MOM 4: FRESH (enquiry opened from the reply) / EXISTING (the number already had one)',
  `link_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_message_preview` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_direction` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'IN / OUT',
  `last_message_at` timestamp NULL DEFAULT NULL,
  `last_inbound_at` timestamp NULL DEFAULT NULL COMMENT 'opens the 24-hour customer-service window',
  `unread_count` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_conversations_account_code_phone_unique` (`account_code`,`phone`),
  UNIQUE KEY `xlr8_waba_conversations_code_unique` (`code`),
  KEY `xlr8_waba_conversations_last_message_at_index` (`last_message_at`),
  KEY `xlr8_waba_conversations_enquiry_ref_index` (`enquiry_ref`),
  KEY `xlr8_waba_conversations_phone_index` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_code` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(3) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'IN / OUT',
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'text, image, video, audio, document, sticker, location, button, interactive, reaction, template …',
  `body` text COLLATE utf8mb4_unicode_ci,
  `media_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `media_mime` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `media_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wa_message_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'RECEIVED / SENT / DELIVERED / READ / FAILED',
  `error_message` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `campaign_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `template_name` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sent_by` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'users.username of the user who replied',
  `payload` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_messages_account_dir_wamid_unique` (`account_code`,`direction`,`wa_message_id`),
  KEY `xlr8_waba_messages_conversation_code_id_index` (`conversation_code`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xlr8_waba_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xlr8_waba_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'business key, e.g. WT000001',
  `account_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'xlr8_waba_accounts.code',
  `name` varchar(512) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'template name: lower case, digits, underscores',
  `language` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'MARKETING / UTILITY / AUTHENTICATION',
  `parameter_format` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'POSITIONAL' COMMENT 'POSITIONAL {{1}} or NAMED {{name}}',
  `header_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'NONE' COMMENT 'NONE / TEXT / IMAGE / VIDEO / DOCUMENT',
  `header_text` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `header_example` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `header_media_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'sample media on the public disk',
  `header_handle` text COLLATE utf8mb4_unicode_ci COMMENT 'Meta upload handle of the sample media',
  `body_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `body_examples` json DEFAULT NULL,
  `footer_text` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `buttons` json DEFAULT NULL COMMENT '[{type, text, url?, phone_number?, example?}]',
  `meta_template_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DRAFT' COMMENT 'DRAFT / PENDING / APPROVED / REJECTED / PAUSED / DISABLED',
  `rejection_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_components` json DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xlr8_waba_templates_code_unique` (`code`),
  KEY `xlr8_waba_templates_account_code_name_language_index` (`account_code`,`name`,`language`),
  KEY `xlr8_waba_templates_meta_template_id_index` (`meta_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2025_12_07_193821_create_audits_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2025_12_07_193821_create_permission_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2025_12_07_193822_create_media_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2025_12_09_071442_create_system_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2025_12_09_074220_create_graph_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2025_12_09_082999_create_user_system_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2025_12_09_102407_create_keyword_masters_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2025_12_09_102432_create_keyvalues_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2025_12_09_102904_create_vehicle_system_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2025_12_09_103251_add_all_foreign_keys',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2025_12_09_124715_create_reporting_hierarchies_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2025_12_09_124854_create_approval_hierarchies_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2025_12_09_134326_add_soft_deletes_to_graph_nodes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2025_12_09_163050_create_modules_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2025_12_09_163106_create_processes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2025_12_09_163111_update_permission_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2025_12_09_181427_create_user_data_scope_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2025_12_09_194429_add_deleted_at_to_user_data_scopes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2025_12_09_201221_create_device_sessions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2025_12_09_201250_create_otp_attempt_logs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2025_12_09_201312_create_account_locks_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2025_12_10_192253_fix_colors_unique_and_variant_color_audit',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2025_12_12_192255_create_export_logs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2025_12_12_192255_create_import_logs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2025_12_16_190956_create_system_settings_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2025_12_18_193255_fix_device_sessions_unique_constraint',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2025_12_20_130000_vdms_foundation_fixes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2025_12_25_000001_create_notifications_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2025_12_25_000002_create_alerts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2025_12_25_000003_create_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2025_12_25_000004_create_user_device_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2025_12_25_000005_create_notifications_master_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2025_12_25_201155_create_otp_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2025_12_26_000001_create_comm_masters_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2025_12_26_000001_create_documents_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2025_12_26_000002_create_comm_threads_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2025_12_26_000002_create_doc_groups_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (44,'2025_12_26_000003_create_chat_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (45,'2025_12_26_000003_create_doc_access_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (46,'2025_12_26_000004_create_doc_group_documents_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (52,'2026_04_28_100001_create_iam_person_system',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (53,'2026_04_28_100002_create_iam_employee_system',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (55,'2026_04_29_000001_drop_recreate_vehicle_system_tables',4);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (56,'2026_04_29_000005_create_employee_pivot_tables',4);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (57,'2026_04_30_141856_remove_contact_from_employee',5);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (58,'2026_04_30_142328_remove_fk_from_tables',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (59,'2026_04_30_142442_create_index_on_keys',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (60,'2026_04_30_143240_remove_legacy_tables',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (62,'2026_05_01_130535_sprint1_extend_iam_roles_for_post',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (63,'2026_05_01_130650_sprint1_add_rank_2_designation',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (64,'2026_05_01_130735_sprint1_create_desig_dept_tree',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (65,'2026_05_01_130904_sprint1_create_post_scopes',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (66,'2026_05_01_131043_sprint1_create_emp_post_assignments',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (67,'2026_05_01_132227_sprint1_create_post_reporting',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (68,'2026_05_01_134737_sprint1_data_migrate_and_drop_legacy',10);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (69,'2026_05_02_100000_master_db_fix_pre_sprint2',11);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (70,'2026_05_02_110000_sprint2_seed_org_short_codes',12);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (71,'2026_05_02_135312_vehicle_accessories_system',13);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (72,'2026_05_06_000001_rbac_schema_additions',14);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (73,'2026_05_07_000001_cleanup_dept_and_division_columns',15);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (74,'2026_05_09_102211_add_missing_tree_columns_to_keyvalue',16);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (75,'2026_05_10_164240_add_audit_columns',17);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (76,'2026_05_10_165034_add_date_fields_to_emp_pivots',18);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (77,'2026_05_10_170630_create_emp_division_pivot_table',19);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (78,'2026_05_10_191643_add_description_to_keyword_master',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (79,'2026_05_10_191758_add_is_recursive_to_keyword_master',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (80,'2026_05_10_192352_ensure_unique_keyword_in_keyword_master',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (81,'2026_05_10_193740_fix_keyvalue_unique_index',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (82,'2026_05_10_193858_fix_keyvalue_unique_index',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (83,'2026_05_10_194758_increase_keyvalue_code_length',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (84,'2026_05_10_195341_increase_keyvalue_value_length',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (85,'2026_05_12_000001_create_xlr8_utils_comm_tables',21);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (86,'2026_05_12_000002_backfill_and_cleanup_old_comm_tables',21);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (87,'2026_05_23_103220_create_xlr8_admin_user_scopes_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (88,'2026_05_23_103813_add_guard_name_to_xlr8_admin_designation_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (89,'2026_05_23_105431_add_designation_code_to_xlr8_admin_employee_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (90,'2026_05_23_133314_drop_unused_post_related_tables',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (91,'2026_05_23_141308_create_xlr8_admin_user_reporting_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (92,'2026_05_23_142747_alter_xlr8_admin_user_reporting_add_extra_columns',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (93,'2026_05_23_144710_add_bypass_data_scoping_to_users_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (94,'2026_05_26_150637_add_reporting_manager_code_to_xlr8_admin_employee',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (95,'2026_05_26_152145_create_xlr8_admin_employee_history_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (96,'2026_06_04_141755_update_department',23);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (97,'2026_06_05_070249_rename_head_id_to_head_code_in_division_table',23);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (98,'2026_06_05_095326_alter_parent_desig_code_length_in_designation_table',23);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (99,'2026_06_13_061729_create_process_table',23);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (100,'2026_06_18_153727_update_code_columns',24);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (101,'2026_06_18_200719_clear_waste_tables',24);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (102,'2026_06_26_063408_crm_tables',25);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (103,'2026_06_26_072052_lead_id_to_code',26);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (104,'2026_06_26_073354_lead_id_to_code_extended',27);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (105,'add_segment_code',28);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (107,'2026_07_25_120000_create_xlr8_admin_person_user_types_table',29);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (108,'2026_07_30_150247_add_finance_and_exchange_fields_to_xlr8_crm_enquiries_table',30);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (109,'2026_08_12_044239_make_enq_no_nullable_in_booking_master',31);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (110,'2026_08_13_140816_add_subvention_amount_to_xlr8_booking_finance_table',31);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (111,'2026_07_31_000001_recreate_vehicle_accessories_tables',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (112,'2026_08_01_000001_vehicle_pricing_tables',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (113,'2026_08_05_000001_vehicle_pricing_tables',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (114,'2026_08_22_150100_pricing_workflow_foundation',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (115,'2026_08_26_120000_vehicle_stub_completeness',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (116,'2026_08_26_140000_pricing_snapshots',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (117,'2026_08_26_160000_addon_discount_headers',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (118,'2026_08_26_200000_import_session_notes',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (119,'2026_08_27_160000_addon_discount_scope_columns',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (120,'2026_08_27_180000_rto_tax_basis_columns',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (121,'2026_09_21_031630_create_xlr8_iam_user_permission_denials_table',33);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (122,'2026_09_24_090000_alter_xlr8_vehicle_pricing_ins_base_rules_add_company_plan',34);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (123,'2026_09_24_090001_create_xlr8_vehicle_pricing_ins_idv_slots_table',34);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (124,'2026_09_24_090002_drop_xlr8_vehicle_pricing_snapshot_singular_table',34);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (125,'2026_09_24_090003_alter_xlr8_vehicle_pricing_ins_base_rules_seating_to_range',35);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (126,'2026_09_26_120000_add_missing_columns_to_xlr8_booking_master',36);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (127,'2026_09_23_101136_add_sale_type_to_xlr8_booking_master_table',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (128,'2026_09_23_110441_add_final_data_and_votf_no_to_booking_master_table',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (129,'2026_09_24_125033_update_xlr8_crm_enquiries_table',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (130,'2026_09_26_054850_add_referee_vehicle_details_to_xlr8_crm_enquiries_table',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (131,'2026_09_26_063437_change_type_number_to_string_in_xlr8_booking_amount_table',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (132,'2026_09_26_231152_align_sale_type_on_xlr8_booking_master',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (134,'2026_09_27_121000_seed_it_department',38);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (136,'2026_09_27_130000_add_missing_keyword_masters',39);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (137,'2026_09_28_100000_platform_permissions',40);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (138,'2026_09_28_100100_platform_core_tables',40);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (139,'2026_09_28_110000_platform_task_ticket_tables',41);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (140,'2026_09_28_110100_platform_task_ticket_keywords',41);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (141,'2026_09_28_120000_approval_engine_tables',42);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (142,'2026_09_28_120100_approval_topic_seed',42);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (143,'2026_09_28_130000_comms_plane_tables',43);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (144,'2026_09_28_130100_comms_seed',43);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (145,'2026_09_28_140000_platform_entity_actions_keyword',44);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (146,'2026_09_27_151932_add_body_type_to_xlr8_booking_master_table',45);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (148,'2026_09_28_150000_move_booking_proofs_to_docs',46);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (150,'2026_09_28_160000_add_scope_codes_to_xlr8_booking_master_table',47);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (152,'2026_09_28_200421_add_dashboard_indexes',48);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (154,'2026_09_28_210413_pricing_redesign_foundations',49);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (156,'2026_09_28_210553_relax_variant_stub_defaults',50);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (158,'2026_09_28_211919_pricing_sheet_headers_tzu_and_status',51);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (159,'2026_09_28_223347_pricing_price_list_columns_dec076',52);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (160,'2026_09_28_232022_pricing_addon_sheet_aliases_dec077',53);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (161,'2026_09_28_234119_pricing_rules_workbooks_dec078',54);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (162,'2026_09_29_001155_pricing_price_list_source_dec079',55);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (163,'2026_09_29_004433_create_pricing_calc_results_dec080',56);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (165,'2026_09_29_014111_add_list_columns_to_pricing_snapshots',57);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (166,'2026_09_29_025300_create_pricing_recalc_runs_dec083',58);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (167,'2026_09_29_192219_create_pricing_master_imports_dec083',59);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (168,'2026_09_29_192409_pricing_loyalty_sheet_headers_dec083',60);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (169,'2026_09_29_192847_pricing_master_permissions_dec083',61);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (170,'2026_09_29_193500_pricing_insurance_masters_dec083',62);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (171,'2026_09_30_013707_align_crm_enquiries_with_booking_team_schema',63);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (172,'2026_09_30_023856_add_awd_to_drivetrain_keyword',64);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (173,'2026_09_30_024855_create_missing_same_code_org_children',65);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (174,'2026_09_30_221447_create_vehicle_content_tables_dec092',66);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (175,'2026_10_02_005006_fix_otp_token_expires_at_auto_update_bug227',67);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (176,'2026_10_02_011924_add_booking_order_approve_permission_dec095',68);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (177,'2026_10_02_230836_create_kyc_mask_backup_table_d26',69);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (178,'2026_10_02_235247_add_password_expiry_and_history_n4',70);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (179,'2026_10_03_004646_create_support_requests_dec094',71);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (180,'2026_10_03_022308_create_help_usage_table_w16f',72);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (181,'2026_10_03_225718_add_import_view_permission_dec099',73);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (182,'2026_10_04_012536_add_scope_lookup_indexes_o10',74);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (183,'2026_10_04_221053_expire_open_api_tokens_dec100',75);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (184,'2026_10_04_234050_remove_demo_iam_modules_da6',76);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (185,'2026_10_05_003428_rebuild_permissions_dec104',77);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (186,'2026_10_05_012806_add_description_to_iam_permissions_dec104',78);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (187,'2026_10_05_175348_add_api_docs_permission_dec106',79);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (188,'2026_10_05_180119_add_sales_cashier_permission_dec106',80);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (189,'2026_10_05_194823_add_must_change_password_to_users_s5',81);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (190,'2026_10_06_122535_create_web_session_table_s9',82);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (191,'2026_10_06_130826_add_audit_log_permission_dec108',83);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (192,'2026_10_06_143207_grant_new_permissions_dec109',84);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (193,'2026_10_07_200440_add_dsa_customer_roles_dec119',85);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (194,'2026_09_30_143613_add_votf_status_to_xlr8_booking_master_table',86);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (196,'2026_10_10_180000_add_booking_team_lookup_values_dec131',87);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (197,'2026_10_09_000824_create_xlr8_crm_enquiry_filters_table',88);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (198,'2026_10_09_001648_add_whatsapp_campaign_permissions_dec123',88);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (199,'2026_10_09_003900_add_assignment_and_followup_role_to_enquiries_dec125',88);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (200,'2026_10_10_152336_add_whatsapp_campaign_segment_model_to_enquiries_dec128',88);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (201,'2026_10_12_140000_create_crm_feedback_dec148',89);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (202,'2026_10_13_190000_dec151_permissions',90);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (204,'2026_10_13_220000_dec153_import_synonyms',91);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (205,'2026_10_13_230000_dec154_merge_xuv3xo_synonyms',92);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (206,'2026_10_14_120000_add_enquiry_id_to_booking_master',93);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (207,'2026_10_14_150000_drop_legacy_tables_dec161',94);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (208,'2026_10_15_100000_dec163_crm_concerns',95);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (209,'2026_10_15_220001_rename_chassis_and_emp_code_dec167',96);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (210,'2026_10_15_230000_add_care_of_owned_by_dec168',97);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (211,'2026_10_15_233228_add_remarks_to_booking_master_dec168',98);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (212,'2026_10_16_204846_rename_legacy_module_models_dec170',99);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (213,'2026_10_16_221242_rename_enquiry_quotation_link_dec171',100);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (214,'2026_10_17_000951_booking_finance_bid_nullable_dec172',101);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (215,'2026_10_18_100000_create_access_rules_dec179',102);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (216,'2026_10_18_120000_map_test_drive_stages_dec181',103);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (217,'2026_10_19_200000_cod_rebate_sheet_headers_dec194',104);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (218,'2026_10_20_090000_drop_pincodes_and_variant_colors_dec201',105);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (219,'2026_10_20_120000_add_color_hex_to_variants_dec205',106);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (220,'2026_10_20_150000_dealer_charges_kazam_header_bug304',107);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (221,'2026_10_21_100000_synonyms_taxi_permit_dec204',108);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (222,'2026_10_21_100100_permit_map_base_rows_dec203_dec204',109);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (223,'2026_10_21_120000_votf_no_backfill_and_index_dec207',110);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (224,'2026_10_21_130000_cre_followup_enquiry_id_dec207',111);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (225,'2026_10_21_140000_booking_amount_type_number_index_dec207',112);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (226,'2026_10_21_200000_menu_map_permissions_dec210',113);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (227,'2026_10_22_100000_create_label_overrides_dec212',114);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (228,'2026_10_24_100000_remove_unchecked_system_permissions_dec216',115);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (230,'2026_10_24_110000_retire_colour_master_permissions_dec216',116);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (231,'2026_10_24_120000_accessory_wef_and_history_dec217',117);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (232,'2026_10_24_130000_testdrive_enquiry_id_dec216',118);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (233,'2026_10_24_140000_drop_unused_legacy_tables_dec216',119);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (234,'2026_10_24_150000_enquiry_fields_to_codes_dec216',120);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (235,'2026_10_24_160000_encrypt_aadhaar_pan_dec216',121);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (236,'2026_10_24_170000_reset_designation_permissions_dec218',122);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (237,'2026_10_27_100000_rto_sheet_import_dec221',123);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (238,'2026_10_30_100000_docs_folders_dec224',124);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (239,'2026_10_30_120000_docs_shares_dec225',125);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (240,'2026_11_03_100000_price_groups_dec228',126);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (241,'2026_10_29_100000_latest_menu_permissions_dec222',127);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (242,'2026_11_02_000000_create_import_sheet_settings_table',127);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (243,'2026_11_04_100000_import_logs_single_table_dec234',127);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (244,'2026_11_05_100000_variant_price_point_dec236',128);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (245,'2026_11_05_120000_session_change_step_dec236',129);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (246,'2026_11_14_100000_grant_pricing_run_to_ceo_dec250',130);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (247,'2026_11_14_110000_fuel_ev_to_electric_dec251',131);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (248,'2026_11_14_120000_insurance_rules_model_od_discount_dec254',132);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (249,'2026_11_14_130000_insurance_round_robin_dec255',133);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (250,'2026_11_14_140000_pricing_pending_changes_dec257',133);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (251,'2026_11_12_100000_oem_report_tables_dec250',134);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (252,'2026_11_12_100100_stock_master_oem_columns_dec250',134);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (253,'2026_11_12_100200_oem_report_permissions_dec250',134);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (254,'2026_11_13_100000_oem_service_tables_dec252',134);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (255,'2026_11_13_100100_retail_phone_and_service_permissions_dec252',134);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (257,'2026_11_16_100000_segment_waba_ids_dec270',135);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (259,'2026_11_16_110000_enquiry_wapp_campaign_id_dec271',136);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (260,'2026_11_19_100000_variant_full_codes_dec276',137);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (261,'2026_11_19_100000_variant_full_codes_dec276',137);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (262,'2026_11_19_110000_variant_accessories_pack_dec277',137);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (263,'2026_11_20_100000_variant_status_only_dec278',138);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (264,'2026_11_20_110000_merge_duplicate_keyvalues_dec279',139);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (266,'2026_11_21_100000_snapshot_list_indexes_bug327',140);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (267,'2026_11_22_100000_employee_capture_columns_dec289',141);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (270,'2026_11_24_100000_create_waba_tables_dec291',142);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (272,'2026_11_25_003801_drop_old_whatsapp_tables_and_permission_dec293',143);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (273,'2026_11_17_100000_oem_service_update_dec272',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (274,'2026_11_17_100100_oem_service_keys_dec272',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (275,'2026_11_17_110000_service_addon_sheets_dec273',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (276,'2026_11_17_110100_service_addon_sheet_permissions_dec273',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (277,'2026_11_20_100000_import_regroup_tables_dec274',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (278,'2026_11_20_100100_import_regroup_permissions_dec274',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (279,'2026_11_20_120000_create_import_sheet_headers_table_dec275',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (280,'2026_11_20_140000_oem_concern_screen_columns_dec276',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (281,'2026_11_20_140100_concern_keywords_dec276',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (282,'2026_11_20_140200_oem_concern_permissions_dec276',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (283,'2026_11_21_100000_service_concern_screen_dec278',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (284,'2026_11_21_100100_service_concern_permissions_dec278',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (285,'2026_11_23_100000_time_format_am_pm_dec279',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (286,'2026_11_24_100000_create_concern_followups_table_dec280',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (287,'2026_11_24_110000_service_concern_rules_columns_dec281',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (288,'2026_11_24_110100_service_concern_keywords_dec281',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (289,'2026_11_24_120000_service_concern_tree_from_concerns_dec282',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (290,'2026_11_24_120100_service_concern_ro_and_service_codes_dec282',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (291,'2026_11_24_130000_service_concern_description_tree_dec283',144);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (292,'2026_11_25_100000_cxh_designation_dec288',145);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (293,'2026_11_27_100000_concern_dealer_status_ro_owner_ndc_dec319',146);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (294,'2026_11_27_110000_cxh_user_rights_dec323',146);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (295,'2026_11_28_100000_cxh_whatsapp_user_rights_dec332',146);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (297,'2026_11_28_110000_manager_team_branches_dec338',147);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (298,'2026_11_28_120000_oem_staff_codes_dec341',148);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (300,'2026_11_28_130000_vin_year_codes_dec342',149);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (301,'2026_11_29_100000_production_rights_and_data_dec343',150);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (302,'2026_11_30_100000_create_fleet_foundation_tables_dec139',151);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (303,'2026_11_30_100100_add_fleet_module_permissions_dec139',151);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (304,'2026_11_30_100200_add_fleet_gps_ingest_dec140',151);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (305,'2026_11_30_100300_create_fleet_trips_dec142',151);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (306,'2026_11_30_100400_create_fleet_official_runs_dec144',151);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (307,'2026_12_04_100000_svc_labour_verbatim_standard_hours_dec347',152);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (308,'2026_12_04_110000_svc_bills_parts_28_11_headers_dec348',152);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (309,'2026_12_04_120000_svc_fsc_matrix_udo_compensation_dec349',152);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (310,'2026_12_04_130000_service_ro_detail_permission_dec350',152);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (311,'2026_12_04_140000_svc_labour_bill_extra_columns_dec351',152);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (312,'2026_12_06_100000_create_sales_chat_reads_dec360',153);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (313,'2026_12_07_100000_waba_campaign_purpose_dec368',154);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (314,'2026_12_07_110000_waba_campaign_event_code_dec370',155);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (315,'2026_12_08_100000_svc_claim_tables_dec364',156);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (316,'2026_12_08_110000_service_claim_data_rights_dec364',156);
