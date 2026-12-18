-- =====================================================================
--  Planora AI – Intelligent Schedule Planning and Task Management System
--  Database schema (MySQL 8 / MariaDB 10.4+)
--  Import with phpMyAdmin (Import tab) or:
--     mysql -u root < database/planora_ai.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `planora_ai`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `planora_ai`;

DROP TABLE IF EXISTS `ai_requests`;
DROP TABLE IF EXISTS `ai_messages`;
DROP TABLE IF EXISTS `ai_conversations`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `schedule_items`;
DROP TABLE IF EXISTS `schedules`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `tasks`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `users`;

-- ---------------------------------------------------------------------
-- users: registered accounts and their planning preferences
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(100) NOT NULL,
  `email`         VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `timezone`      VARCHAR(64)  NOT NULL DEFAULT 'Europe/Tirane',
  `work_start`    TIME         NOT NULL DEFAULT '09:00:00',
  `work_end`      TIME         NOT NULL DEFAULT '17:00:00',
  `theme`         ENUM('light','dark','system') NOT NULL DEFAULT 'system',
  `bio`           VARCHAR(255) NULL,
  `last_login_at` DATETIME     NULL,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- login_attempts: brute-force protection for the login form
-- ---------------------------------------------------------------------
CREATE TABLE `login_attempts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(190) NOT NULL,
  `ip_address` VARCHAR(45)  NOT NULL,
  `success`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_email_time` (`email`, `created_at`),
  KEY `idx_login_ip_time` (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- categories: user-defined task categories
-- ---------------------------------------------------------------------
CREATE TABLE `categories` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `name`       VARCHAR(60)  NOT NULL,
  `color`      CHAR(7)      NOT NULL DEFAULT '#6366F1',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_user_name` (`user_id`, `name`),
  CONSTRAINT `fk_categories_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- tasks: the user's to-dos
-- ---------------------------------------------------------------------
CREATE TABLE `tasks` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL,
  `category_id`       INT UNSIGNED NULL,
  `title`             VARCHAR(160) NOT NULL,
  `description`       TEXT         NULL,
  `priority`          ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status`            ENUM('todo','in_progress','completed') NOT NULL DEFAULT 'todo',
  `start_date`        DATETIME     NULL,
  `due_date`          DATETIME     NULL,
  `estimated_minutes` SMALLINT UNSIGNED NULL,
  `completed_at`      DATETIME     NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_user_status` (`user_id`, `status`),
  KEY `idx_tasks_user_due` (`user_id`, `due_date`),
  KEY `idx_tasks_user_priority` (`user_id`, `priority`),
  KEY `idx_tasks_category` (`category_id`),
  CONSTRAINT `fk_tasks_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_category` FOREIGN KEY (`category_id`)
    REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- events: calendar entries; an event may block time for a task
-- ---------------------------------------------------------------------
CREATE TABLE `events` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `task_id`     INT UNSIGNED NULL,
  `title`       VARCHAR(160) NOT NULL,
  `description` TEXT         NULL,
  `location`    VARCHAR(160) NULL,
  `start_at`    DATETIME     NOT NULL,
  `end_at`      DATETIME     NOT NULL,
  `all_day`     TINYINT(1)   NOT NULL DEFAULT 0,
  `color`       CHAR(7)      NOT NULL DEFAULT '#6366F1',
  `source`      ENUM('manual','ai') NOT NULL DEFAULT 'manual',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_events_user_start` (`user_id`, `start_at`),
  KEY `idx_events_user_end` (`user_id`, `end_at`),
  KEY `idx_events_task` (`task_id`),
  CONSTRAINT `fk_events_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_events_task` FOREIGN KEY (`task_id`)
    REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_events_time` CHECK (`end_at` > `start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- schedules: AI-generated daily / weekly plans
-- ---------------------------------------------------------------------
CREATE TABLE `schedules` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `type`       ENUM('daily','weekly') NOT NULL,
  `start_date` DATE         NOT NULL,
  `end_date`   DATE         NOT NULL,
  `title`      VARCHAR(160) NOT NULL,
  `summary`    TEXT         NULL,
  `tips`       TEXT         NULL,
  `model`      VARCHAR(80)  NULL,
  `status`     ENUM('draft','applied') NOT NULL DEFAULT 'draft',
  `applied_at` DATETIME     NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_schedules_user_date` (`user_id`, `start_date`),
  CONSTRAINT `fk_schedules_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- schedule_items: time blocks inside a schedule
-- ---------------------------------------------------------------------
CREATE TABLE `schedule_items` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schedule_id` INT UNSIGNED NOT NULL,
  `task_id`     INT UNSIGNED NULL,
  `event_id`    INT UNSIGNED NULL,
  `title`       VARCHAR(160) NOT NULL,
  `start_at`    DATETIME     NOT NULL,
  `end_at`      DATETIME     NOT NULL,
  `notes`       VARCHAR(255) NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_items_schedule` (`schedule_id`, `start_at`),
  KEY `idx_items_task` (`task_id`),
  KEY `idx_items_event` (`event_id`),
  CONSTRAINT `fk_items_schedule` FOREIGN KEY (`schedule_id`)
    REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_items_task` FOREIGN KEY (`task_id`)
    REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_items_event` FOREIGN KEY (`event_id`)
    REFERENCES `events` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- notifications: in-app reminders (overdue, due soon, upcoming events)
-- ---------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `type`       ENUM('overdue','due_soon','event_soon','ai','system') NOT NULL,
  `title`      VARCHAR(160) NOT NULL,
  `message`    VARCHAR(255) NOT NULL,
  `link`       VARCHAR(255) NULL,
  `dedupe_key` VARCHAR(80)  NULL,
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `read_at`    DATETIME     NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notifications_dedupe` (`user_id`, `dedupe_key`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ai_conversations / ai_messages: Grok chatbot history
-- ---------------------------------------------------------------------
CREATE TABLE `ai_conversations` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `title`      VARCHAR(160) NOT NULL DEFAULT 'New conversation',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conversations_user` (`user_id`, `updated_at`),
  CONSTRAINT `fk_conversations_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_messages` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id`   INT UNSIGNED NOT NULL,
  `role`              ENUM('user','assistant') NOT NULL,
  `content`           MEDIUMTEXT   NOT NULL,
  `model`             VARCHAR(80)  NULL,
  `prompt_tokens`     INT UNSIGNED NULL,
  `completion_tokens` INT UNSIGNED NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_messages_conversation` (`conversation_id`, `id`),
  CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`)
    REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ai_requests: audit log of every Grok API call (usage + rate limiting)
-- ---------------------------------------------------------------------
CREATE TABLE `ai_requests` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `feature`     VARCHAR(40)  NOT NULL,
  `model`       VARCHAR(80)  NULL,
  `success`     TINYINT(1)   NOT NULL DEFAULT 0,
  `http_status` SMALLINT     NULL,
  `duration_ms` INT UNSIGNED NULL,
  `total_tokens` INT UNSIGNED NULL,
  `error`       VARCHAR(255) NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ai_requests_user_time` (`user_id`, `created_at`),
  CONSTRAINT `fk_ai_requests_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- No demo users are inserted: create your account on the Register page.
-- New accounts receive five default categories automatically
-- (Work, Study, Personal, Health, Other).
