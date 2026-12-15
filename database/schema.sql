-- ============================================================================
-- Events Platform — Database Schema
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP local environment)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Notes:
--   - No seed/test data is included (handled separately in database/seed.sql).
--   - Payments are 100% simulated in PEN (S/); no real card/bank fields exist.
--   - Event covers and user avatars store only filenames from preset galleries (no file uploads or URLs).
--   - Tables are ordered strictly by foreign key dependencies.
-- ============================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS events_platform
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE events_platform;

-- ============================================================================
-- V1 — Core Tables (Authentication, Events, Registrations, Simulated Payments)
-- ============================================================================

-- [V1] Platform accounts (single account acts as attendee and event organizer; admin role used in V3)
CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(191) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user', 'admin') NOT NULL DEFAULT 'user', -- [V3] admin role
  status ENUM('active', 'suspended') NOT NULL DEFAULT 'active', -- [V3] RN-08: suspended blocks login, hides events, keeps registrations/payments without auto-refund
  suspension_reason VARCHAR(255) NULL, -- [V3]
  suspended_at DATETIME NULL, -- [V3]
  bio VARCHAR(500) NULL,
  phone VARCHAR(30) NULL,
  avatar VARCHAR(120) NULL, -- Filename from public/assets/img/avatars/ (NULL = initials default)
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V1] Predefined event categories managed in database
CREATE TABLE categories (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_name (name),
  UNIQUE KEY uq_categories_slug (slug),
  KEY idx_categories_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V1] Events created by organizers (coordinates and moderation fields used in V3)
CREATE TABLE events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  organizer_id BIGINT UNSIGNED NOT NULL,
  category_id SMALLINT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  modality ENUM('in_person', 'online', 'hybrid') NOT NULL DEFAULT 'in_person',
  location_address VARCHAR(255) NULL,
  city VARCHAR(100) NULL,
  latitude DECIMAL(10, 7) NULL, -- [V3] map marker latitude
  longitude DECIMAL(10, 7) NULL, -- [V3] map marker longitude
  online_url VARCHAR(500) NULL, -- Visible only to confirmed attendees and event owner
  start_datetime DATETIME NOT NULL,
  end_datetime DATETIME NOT NULL,
  capacity INT UNSIGNED NOT NULL,
  price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  currency CHAR(3) NOT NULL DEFAULT 'PEN',
  cover_image VARCHAR(120) NULL, -- Filename from public/assets/img/events/ (NULL = default image)
  status ENUM('draft', 'published', 'cancelled', 'suspended') NOT NULL DEFAULT 'published', -- V1: draft|published|cancelled; [V3] suspended (admin moderation)
  cancellation_reason VARCHAR(255) NULL,
  cancelled_at DATETIME NULL,
  moderation_reason VARCHAR(255) NULL, -- [V3] admin suspension reason
  moderated_by BIGINT UNSIGNED NULL, -- [V3]
  moderated_at DATETIME NULL, -- [V3]
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_events_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
  CONSTRAINT fk_events_moderated_by FOREIGN KEY (moderated_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_events_capacity CHECK (capacity >= 1),
  CONSTRAINT chk_events_price CHECK (price >= 0.00),
  CONSTRAINT chk_events_dates CHECK (end_datetime > start_datetime),
  KEY idx_events_catalog (status, start_datetime),
  KEY idx_events_category_status_start (category_id, status, start_datetime),
  KEY idx_events_modality_status_start (modality, status, start_datetime),
  KEY idx_events_price_status_start (price, status, start_datetime),
  KEY idx_events_organizer_status (organizer_id, status, start_datetime),
  KEY idx_events_city (city, status, start_datetime), -- Supports city filter and LIKE search on title/description/city
  KEY idx_events_coordinates (status, latitude, longitude)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V1] User registrations per event (1 row per user/event; reactivated on re-registration; QR fields used in V2)
CREATE TABLE registrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('confirmed', 'checked_in', 'cancelled_by_user', 'cancelled_by_organizer') NOT NULL DEFAULT 'confirmed',
  amount_paid DECIMAL(10, 2) NOT NULL DEFAULT 0.00, -- Frozen event price at confirmation
  qr_token VARCHAR(64) NULL, -- [V2] cryptographic token for QR and manual backup validation
  checked_in_at DATETIME NULL, -- [V2]
  checked_in_by BIGINT UNSIGNED NULL, -- [V2]
  cancelled_at DATETIME NULL,
  registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_registrations_event_user (event_id, user_id),
  UNIQUE KEY uq_registrations_qr_token (qr_token),
  CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE RESTRICT,
  CONSTRAINT fk_registrations_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_registrations_checked_in_by FOREIGN KEY (checked_in_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_registrations_amount_paid CHECK (amount_paid >= 0.00),
  KEY idx_registrations_event_status (event_id, status),
  KEY idx_registrations_user_status (user_id, status, registered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V1] 100% SIMULATED payments ledger (no real financial/card data; 1:N to registrations to preserve refund/retry history)
CREATE TABLE payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id BIGINT UNSIGNED NULL, -- Nullable for failed simulated attempts without registration
  event_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(10, 2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PEN',
  simulated_method ENUM('simulated_card', 'simulated_wallet', 'simulated_transfer') NOT NULL,
  status ENUM('completed', 'failed', 'refunded') NOT NULL,
  reference_code VARCHAR(40) NOT NULL,
  paid_at DATETIME NULL,
  refunded_at DATETIME NULL,
  refund_reason VARCHAR(100) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_reference_code (reference_code),
  CONSTRAINT fk_payments_registration FOREIGN KEY (registration_id) REFERENCES registrations (id) ON DELETE SET NULL,
  CONSTRAINT fk_payments_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT chk_payments_amount CHECK (amount > 0.00),
  KEY idx_payments_event_status (event_id, status),
  KEY idx_payments_registration_status (registration_id, status),
  KEY idx_payments_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V1] User saved favorite events
CREATE TABLE favorites (
  user_id BIGINT UNSIGNED NOT NULL,
  event_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, event_id),
  CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_favorites_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
  KEY idx_favorites_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- V2 — Social Interaction (Reviews, Chat Rooms & Short Polling Messages)
-- ============================================================================

-- [V2] Attendee ratings (1-5) and comments per event (moderation status used in V3)
CREATE TABLE reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment VARCHAR(1000) NULL, -- Optional text comment (not required by SRS)
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible', -- [V3] RF-34: admin review moderation
  moderated_by BIGINT UNSIGNED NULL, -- [V3] RF-34
  moderated_at DATETIME NULL, -- [V3] RF-34
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reviews_event_user (event_id, user_id),
  CONSTRAINT fk_reviews_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_moderated_by FOREIGN KEY (moderated_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
  KEY idx_reviews_event_status_created (event_id, status, created_at),
  KEY idx_reviews_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V2] Chat rooms: general (seeded with slug='general'), public rooms, and private rooms
CREATE TABLE chat_rooms (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NULL, -- Used for well-known rooms such as 'general'
  description VARCHAR(500) NULL,
  room_type ENUM('general', 'public', 'private') NOT NULL DEFAULT 'public',
  event_id BIGINT UNSIGNED NULL, -- [V3] RF-33: automatic public room linked to a published event
  created_by BIGINT UNSIGNED NULL,
  invite_code VARCHAR(32) NULL, -- Unique access code (exclusive entry for private rooms)
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_chat_rooms_slug (slug),
  UNIQUE KEY uq_chat_rooms_invite_code (invite_code),
  UNIQUE KEY uq_chat_rooms_event (event_id), -- [V3] RF-33: at most one auto room per event (NULL allowed multiple times)
  CONSTRAINT fk_chat_rooms_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_rooms_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_chat_rooms_private_invite CHECK (room_type <> 'private' OR invite_code IS NOT NULL),
  KEY idx_chat_rooms_type_active (room_type, is_active),
  KEY idx_chat_rooms_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V2] Authorized memberships for chat rooms (private rooms grant access exclusively via invite_code, RN-05)
CREATE TABLE chat_room_members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner', 'member') NOT NULL DEFAULT 'member',
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_chat_room_members_room_user (room_id, user_id),
  CONSTRAINT fk_chat_room_members_room FOREIGN KEY (room_id) REFERENCES chat_rooms (id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_room_members_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  KEY idx_chat_room_members_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [V2] Chat messages queried incrementally by (room_id, id) for short polling
CREATE TABLE chat_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_chat_messages_room FOREIGN KEY (room_id) REFERENCES chat_rooms (id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_messages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  KEY idx_chat_messages_room_id (room_id, id),
  KEY idx_chat_messages_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- V3 — Optional V3 table (lightweight, zero impact on V1/V2)
-- ============================================================================

-- [V3] Optional V3 table: in-app notifications (calendar, map, moderation and CSV export reuse V1/V2 tables)
CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('registration_confirmed', 'event_cancelled', 'event_updated', 'new_attendee', 'event_moderated') NOT NULL,
  title VARCHAR(140) NOT NULL,
  body VARCHAR(500) NOT NULL,
  reference_type ENUM('event', 'registration', 'chat_room') NULL,
  reference_id BIGINT UNSIGNED NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  KEY idx_notifications_user_read_created (user_id, is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
