-- Mémo_PME : script de création de la base MariaDB (11.7 ou plus, type VECTOR).
-- Généré à partir des migrations Laravel avec EMBED_DIM=768 (nomic-embed-text) ;
-- la procédure de régénération est décrite dans docs/database.md.

CREATE DATABASE IF NOT EXISTS `memo_pme` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `memo_pme`;
/*M!999999\- enable the sandbox mode */ 

SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT;
SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS;
SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION;
SET NAMES utf8mb4;
SET @OLD_TIME_ZONE=@@TIME_ZONE;
SET TIME_ZONE='+00:00';
SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `activity_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `subject_type` enum('user','document','invoice','conversation','ai_pricing') DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `subject_label` varchar(255) DEFAULT NULL,
  `channel` enum('web','api') DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `activity_logs_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `activity_logs_created_at_index` (`created_at`),
  KEY `activity_logs_action_created_at_index` (`action`,`created_at`),
  KEY `activity_logs_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  CONSTRAINT `activity_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `ai_pricing` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `model` varchar(255) NOT NULL,
  `input_price_micros` int(10) unsigned NOT NULL,
  `output_price_micros` int(10) unsigned NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `effective_from` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_pricing_model_effective_from_index` (`model`,`effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `ai_queue_tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `heartbeat_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `started_at` timestamp NULL DEFAULT NULL,
  `streaming_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_queue_tickets_user_id_foreign` (`user_id`),
  KEY `ai_queue_tickets_heartbeat_at_index` (`heartbeat_at`),
  CONSTRAINT `ai_queue_tickets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `ai_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `message_id` bigint(20) unsigned DEFAULT NULL,
  `model` varchar(255) NOT NULL,
  `input_tokens` int(10) unsigned DEFAULT NULL,
  `output_tokens` int(10) unsigned DEFAULT NULL,
  `estimated_cost_micros` bigint(20) unsigned DEFAULT NULL,
  `cost_status` varchar(16) DEFAULT NULL,
  `ai_pricing_id` bigint(20) unsigned DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `status` varchar(32) DEFAULT NULL,
  `duration_ms` int(10) unsigned DEFAULT NULL,
  `first_token_ms` int(10) unsigned DEFAULT NULL,
  `invalid_citations` smallint(5) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_requests_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `ai_requests_created_at_index` (`created_at`),
  KEY `ai_requests_message_id_foreign` (`message_id`),
  KEY `ai_requests_ai_pricing_id_foreign` (`ai_pricing_id`),
  CONSTRAINT `ai_requests_ai_pricing_id_foreign` FOREIGN KEY (`ai_pricing_id`) REFERENCES `ai_pricing` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ai_requests_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ai_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `conversations_user_id_updated_at_index` (`user_id`,`updated_at`),
  CONSTRAINT `conversations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `credit_reservations` (
  `id` uuid NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `source` enum('free','subscription','credits') NOT NULL,
  `status` enum('reserved','confirmed','refunded') NOT NULL DEFAULT 'reserved',
  `alive_until` timestamp NULL DEFAULT NULL,
  `abandon_after` timestamp NULL DEFAULT NULL,
  `settled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `credit_reservations_user_id_status_created_at_index` (`user_id`,`status`,`created_at`),
  KEY `credit_reservations_status_created_at_index` (`status`,`created_at`),
  KEY `credit_reservations_user_id_status_alive_until_index` (`user_id`,`status`,`alive_until`),
  KEY `credit_reservations_status_abandon_after_index` (`status`,`abandon_after`),
  CONSTRAINT `credit_reservations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `document_chunk_drafts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `run_id` uuid NOT NULL,
  `position` int(10) unsigned NOT NULL,
  `content` text NOT NULL,
  `start_offset` int(10) unsigned NOT NULL,
  `end_offset` int(10) unsigned NOT NULL,
  `section` varchar(255) DEFAULT NULL,
  `table_header` text DEFAULT NULL,
  `embedding` vector(768) DEFAULT NULL,
  `embedding_model` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_chunk_drafts_run_id_position_unique` (`run_id`,`position`),
  KEY `document_chunk_drafts_user_id_foreign` (`user_id`),
  KEY `document_chunk_drafts_document_id_user_id_foreign` (`document_id`,`user_id`),
  CONSTRAINT `document_chunk_drafts_document_id_user_id_foreign` FOREIGN KEY (`document_id`, `user_id`) REFERENCES `documents` (`id`, `user_id`) ON DELETE CASCADE,
  CONSTRAINT `document_chunk_drafts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `document_chunks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `position` int(10) unsigned NOT NULL,
  `content` text NOT NULL,
  `start_offset` int(10) unsigned NOT NULL,
  `end_offset` int(10) unsigned NOT NULL,
  `section` varchar(255) DEFAULT NULL,
  `table_header` text DEFAULT NULL,
  `embedding_model` varchar(100) NOT NULL,
  `embedding` vector(768) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_chunks_document_id_position_unique` (`document_id`,`position`),
  KEY `document_chunks_user_id_foreign` (`user_id`),
  KEY `document_chunks_document_id_user_id_foreign` (`document_id`,`user_id`),
  KEY `document_chunks_embedding_model_index` (`embedding_model`),
  FULLTEXT KEY `document_chunks_content_fulltext` (`content`),
  VECTOR KEY `document_chunks_embedding_vectorindex` (`embedding`) `M`='6' `DISTANCE`='cosine',
  CONSTRAINT `document_chunks_document_id_user_id_foreign` FOREIGN KEY (`document_id`, `user_id`) REFERENCES `documents` (`id`, `user_id`) ON DELETE CASCADE,
  CONSTRAINT `document_chunks_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `type` enum('txt','pdf','docx') NOT NULL,
  `size_bytes` bigint(20) unsigned DEFAULT NULL,
  `extracted_text` longtext DEFAULT NULL,
  `extraction_status` enum('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
  `extraction_failure` varchar(32) DEFAULT NULL,
  `word_count` int(10) unsigned DEFAULT NULL,
  `extracted_at` timestamp NULL DEFAULT NULL,
  `detected_date` date DEFAULT NULL,
  `user_date` date DEFAULT NULL,
  `indexing_status` enum('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
  `indexing_failure` varchar(32) DEFAULT NULL,
  `indexing_processed` int(10) unsigned NOT NULL DEFAULT 0,
  `indexing_total` int(10) unsigned DEFAULT NULL,
  `indexing_run` uuid DEFAULT NULL,
  `indexed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `documents_id_user_id_unique` (`id`,`user_id`),
  KEY `documents_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `documents_extraction_status_index` (`extraction_status`),
  KEY `documents_indexing_status_index` (`indexing_status`),
  CONSTRAINT `documents_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` varchar(255) NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `invoice_sequences` (
  `year` smallint(5) unsigned NOT NULL,
  `last_number` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` bigint(20) unsigned NOT NULL,
  `number` varchar(255) NOT NULL,
  `issued_at` timestamp NOT NULL,
  `subtotal_cents` int(10) unsigned NOT NULL,
  `vat_cents` int(10) unsigned NOT NULL,
  `total_cents` int(10) unsigned NOT NULL,
  `vat_rate_bp` smallint(5) unsigned NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `pdf_path` varchar(255) DEFAULT NULL,
  `xml_path` varchar(255) DEFAULT NULL,
  `xml_failed_at` timestamp NULL DEFAULT NULL,
  `xml_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `emailed_at` timestamp NULL DEFAULT NULL,
  `email_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_purchase_id_unique` (`purchase_id`),
  UNIQUE KEY `invoices_number_unique` (`number`),
  KEY `invoices_issued_at_index` (`issued_at`),
  CONSTRAINT `invoices_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` smallint(5) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `message_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint(20) unsigned NOT NULL,
  `document_chunk_id` bigint(20) unsigned DEFAULT NULL,
  `document_id` bigint(20) unsigned DEFAULT NULL,
  `document_title` varchar(255) NOT NULL,
  `citation_number` smallint(5) unsigned NOT NULL,
  `cited` tinyint(1) NOT NULL DEFAULT 0,
  `start_offset` int(10) unsigned NOT NULL,
  `end_offset` int(10) unsigned NOT NULL,
  `score` double DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `message_sources_message_id_citation_number_unique` (`message_id`,`citation_number`),
  KEY `message_sources_document_chunk_id_foreign` (`document_chunk_id`),
  KEY `message_sources_document_id_foreign` (`document_id`),
  CONSTRAINT `message_sources_document_chunk_id_foreign` FOREIGN KEY (`document_chunk_id`) REFERENCES `document_chunks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `message_sources_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `message_sources_message_id_foreign` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `role` enum('user','assistant') NOT NULL,
  `content` text NOT NULL,
  `status` enum('completed','interrupted','failed','stopped','not_found') DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `credit_reservation_id` uuid DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `messages_conversation_id_foreign` (`conversation_id`),
  KEY `messages_credit_reservation_id_foreign` (`credit_reservation_id`),
  CONSTRAINT `messages_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `messages_credit_reservation_id_foreign` FOREIGN KEY (`credit_reservation_id`) REFERENCES `credit_reservations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `purchases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `type` enum('credit_pack','subscription') NOT NULL,
  `label` varchar(255) NOT NULL,
  `credits` int(10) unsigned NOT NULL DEFAULT 0,
  `amount_cents` int(10) unsigned NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `payment_reference` varchar(255) DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `billing_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`billing_snapshot`)),
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchases_payment_reference_unique` (`payment_reference`),
  KEY `purchases_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `purchases_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `purchases_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `subscriptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `purchase_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('active','cancelled','expired') NOT NULL DEFAULT 'active',
  `requests_per_period` int(10) unsigned NOT NULL,
  `requests_left` int(10) unsigned NOT NULL DEFAULT 0,
  `started_at` timestamp NOT NULL,
  `current_period_ends_at` timestamp NOT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `subscriptions_purchase_id_foreign` (`purchase_id`),
  KEY `subscriptions_user_id_status_index` (`user_id`,`status`),
  KEY `subscriptions_status_current_period_ends_at_index` (`status`,`current_period_ends_at`),
  CONSTRAINT `subscriptions_purchase_id_foreign` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE SET NULL,
  CONSTRAINT `subscriptions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `credits_balance` int(10) unsigned NOT NULL DEFAULT 0,
  `free_requests_left` int(10) unsigned NOT NULL DEFAULT 10,
  `theme` enum('light','dark','system') NOT NULL DEFAULT 'system',
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `billing_street` varchar(255) DEFAULT NULL,
  `billing_postal_code` varchar(10) DEFAULT NULL,
  `billing_city` varchar(100) DEFAULT NULL,
  `billing_country` char(2) DEFAULT NULL,
  `billing_company_name` varchar(255) DEFAULT NULL,
  `billing_siren` char(9) DEFAULT NULL,
  `billing_vat_number` varchar(15) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;
SET TIME_ZONE=@OLD_TIME_ZONE;

SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT;
SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS;
SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

/*M!999999\- enable the sandbox mode */ 
SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
-- Grille tarifaire initiale (migration 2026_12_28_002819, tâche 22.1) : micro-euros pour un million de tokens.
-- Estimation, pas une facture : voir docs/ai.md § 26. La date d'effet est lue dans le fuseau de la session, comme dans la migration.
INSERT INTO `ai_pricing` (`model`, `input_price_micros`, `output_price_micros`, `currency`, `effective_from`, `created_at`, `updated_at`) VALUES
('llama3.2',430000,1540000,'EUR','2026-01-01 00:00:00',NOW(),NOW()),
('qwen2.5:1.5b',215000,770000,'EUR','2026-01-01 00:00:00',NOW(),NOW());
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

/*M!999999\- enable the sandbox mode */ 
SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
-- Migrations déjà appliquées : 'php artisan migrate' n'a rien à rejouer après ce script.

INSERT INTO `migrations` VALUES
(1,'0001_01_01_000000_create_users_table',1),
(2,'0001_01_01_000001_create_cache_table',1),
(3,'0001_01_01_000002_create_jobs_table',1),
(4,'2026_12_21_102145_create_personal_access_tokens_table',1),
(5,'2026_12_21_102151_create_documents_table',1),
(6,'2026_12_21_102152_create_document_chunks_table',1),
(7,'2026_12_21_102153_create_conversations_table',1),
(8,'2026_12_21_102154_create_messages_table',1),
(9,'2026_12_21_102155_create_ai_requests_table',1),
(10,'2026_12_21_102156_create_ai_pricing_table',1),
(11,'2026_12_21_102157_create_purchases_table',1),
(12,'2026_12_21_102158_create_invoices_table',1),
(13,'2026_12_21_102159_create_activity_logs_table',1),
(14,'2026_12_21_102200_add_account_columns_to_users_table',1),
(15,'2026_12_21_102201_create_message_sources_table',1),
(16,'2026_12_22_090733_add_extraction_columns_to_documents_table',1),
(17,'2026_12_22_114553_add_theme_to_users_table',1),
(18,'2026_12_22_225445_add_subject_columns_to_activity_logs_table',1),
(19,'2026_12_22_225446_add_size_bytes_to_documents_table',1),
(20,'2026_12_22_235820_create_subscriptions_table',1),
(21,'2026_12_23_004436_add_snapshot_and_sequence_to_invoices',1),
(22,'2026_12_23_005147_allow_invoice_subjects_in_activity_logs',1),
(23,'2026_12_23_015345_add_channel_to_activity_logs_table',1),
(24,'2026_12_23_152524_add_subject_label_to_activity_logs_table',1),
(25,'2026_12_24_005002_create_ai_queue_tickets_table',1),
(26,'2026_12_24_020729_add_indexing_columns_to_rag_tables',1),
(27,'2026_12_24_180255_create_credit_reservations_table',1),
(28,'2026_12_24_184803_add_liveness_to_credit_reservations_table',1),
(29,'2026_12_24_184804_add_streaming_at_to_ai_queue_tickets_table',1),
(30,'2026_12_25_010651_add_content_fulltext_index_to_document_chunks_table',1),
(31,'2026_12_25_061233_add_document_dates_to_documents_table',1),
(32,'2026_12_25_073441_add_answer_fields_to_messages_table',1),
(33,'2026_12_25_073442_rebuild_message_sources_table_for_citations',1),
(34,'2026_12_25_073443_add_tracking_to_ai_requests_table',1),
(35,'2026_12_25_120000_add_not_found_status_to_messages_table',1),
(36,'2026_12_27_164559_allow_conversation_subjects_in_activity_logs',1),
(37,'2026_12_28_002819_rebuild_ai_pricing_table',1),
(38,'2026_12_28_002820_add_cost_to_ai_requests_table',1),
(39,'2026_12_29_150000_allow_ai_pricing_subjects_in_activity_logs',1),
(40,'2026_12_29_160000_drop_estimated_cost_from_ai_requests_table',1),
(41,'2026_12_29_180000_add_billing_details_to_users_and_purchases',1),
(42,'2026_12_29_220000_add_xml_retry_to_invoices_table',1);
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;
