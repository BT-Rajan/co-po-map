-- Outcome-Based Education (OBE) mapper schema
-- Works on MariaDB 10.4+ and MySQL 5.7+. Run through: php scripts/install.php

CREATE DATABASE IF NOT EXISTS obe_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE obe_app;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'faculty') NOT NULL DEFAULT 'faculty',
    department    VARCHAR(120) NULL,
    active        TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS courses (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20)  NOT NULL UNIQUE,
    title         VARCHAR(200) NOT NULL,
    department    VARCHAR(120) NULL,
    semester      VARCHAR(30)  NULL,
    academic_year VARCHAR(20)  NULL,
    faculty_id    INT UNSIGNED NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_courses_faculty FOREIGN KEY (faculty_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS course_outcomes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id   INT UNSIGNED NOT NULL,
    co_code     VARCHAR(10)  NOT NULL,
    description TEXT         NOT NULL,
    bloom_level VARCHAR(20)  NULL,
    UNIQUE KEY uq_co_code (course_id, co_code),
    CONSTRAINT fk_co_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS program_outcomes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    po_code     VARCHAR(10) NOT NULL UNIQUE,
    description TEXT        NOT NULL
) ENGINE=InnoDB;

-- A row exists only when the CO contributes to the PO. Level 1 = low, 2 = medium, 3 = high.
CREATE TABLE IF NOT EXISTS co_po_mappings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    co_id      INT UNSIGNED NOT NULL,
    po_id      INT UNSIGNED NOT NULL,
    level      TINYINT UNSIGNED NOT NULL,
    source     ENUM('ai', 'manual') NOT NULL DEFAULT 'manual',
    reason     VARCHAR(500) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_co_po (co_id, po_id),
    CONSTRAINT fk_map_co FOREIGN KEY (co_id) REFERENCES course_outcomes (id) ON DELETE CASCADE,
    CONSTRAINT fk_map_po FOREIGN KEY (po_id) REFERENCES program_outcomes (id) ON DELETE CASCADE,
    CONSTRAINT chk_map_level CHECK (level BETWEEN 1 AND 3)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS todos (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    course_id  INT UNSIGNED NULL,
    title      VARCHAR(200) NOT NULL,
    due_date   DATE NULL,
    is_done    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_todo_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_todo_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- PDFs uploaded for a course. Files live in storage/course_files under random names.
CREATE TABLE IF NOT EXISTS course_files (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id     INT UNSIGNED NOT NULL,
    uploaded_by   INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name   VARCHAR(64)  NOT NULL UNIQUE,
    size_bytes    INT UNSIGNED NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_file_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE,
    CONSTRAINT fk_file_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Key/value settings, e.g. the encrypted AI key and chosen model.
CREATE TABLE IF NOT EXISTS app_settings (
    name       VARCHAR(64) NOT NULL PRIMARY KEY,
    value      TEXT        NOT NULL,
    updated_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Syllabus as entered by faculty: one row per unit, topics one per line.
CREATE TABLE IF NOT EXISTS syllabus_units (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id  INT UNSIGNED NOT NULL,
    unit_no    TINYINT UNSIGNED NOT NULL,
    title      VARCHAR(200) NOT NULL DEFAULT '',
    topics     TEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_unit (course_id, unit_no),
    CONSTRAINT fk_unit_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Question bank items. source 'ai' rows are replaced on each generation; 'manual' rows are kept.
CREATE TABLE IF NOT EXISTS question_items (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id  INT UNSIGNED NOT NULL,
    unit_no    TINYINT UNSIGNED NOT NULL,
    topic      VARCHAR(200) NOT NULL DEFAULT '',
    qtype      ENUM('mcq', 'short', 'long') NOT NULL,
    question   TEXT NOT NULL,
    opt_a      TEXT NULL,
    opt_b      TEXT NULL,
    opt_c      TEXT NULL,
    opt_d      TEXT NULL,
    correct    CHAR(1) NULL,
    answer     TEXT NULL,
    source     ENUM('ai', 'manual') NOT NULL DEFAULT 'manual',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_qb_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE
) ENGINE=InnoDB;
