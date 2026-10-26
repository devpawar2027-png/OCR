-- Universal Dynamic Document Text Extractor Database Schema
-- Database: land_record_generator / document_extractor

CREATE DATABASE IF NOT EXISTS `land_record_generator` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `land_record_generator`;

CREATE TABLE IF NOT EXISTS `extracted_documents` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `filename` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `file_type` VARCHAR(100) NOT NULL,
    `document_type` VARCHAR(150) NULL DEFAULT 'unknown',
    `language` VARCHAR(100) NULL DEFAULT 'English',
    `pages_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `extracted_json` LONGTEXT NOT NULL,
    `edited_json` LONGTEXT NULL DEFAULT NULL,
    `raw_text` LONGTEXT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_document_type` (`document_type`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
