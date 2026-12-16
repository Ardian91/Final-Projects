-- ============================================================
-- Library Management System - schema.sql (MySQL 8)
-- Re-running this script DROPS and recreates the whole database.
-- ============================================================

DROP DATABASE IF EXISTS library;
CREATE DATABASE library
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE library;

-- ------------------------------------------------------------
-- users: login credentials and roles
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,          -- store a hash, never the plain password
  role          ENUM('admin', 'librarian', 'member') NOT NULL DEFAULT 'member',
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- members: library member information
-- ------------------------------------------------------------
CREATE TABLE members (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,                -- optional login account
  member_code VARCHAR(20)  NOT NULL,            -- e.g. card number
  full_name   VARCHAR(100) NOT NULL,
  email       VARCHAR(100) NULL,
  phone       VARCHAR(20)  NULL,
  address     VARCHAR(255) NULL,
  joined_date DATE         NOT NULL DEFAULT (CURRENT_DATE),
  status      ENUM('active', 'suspended', 'deactivated', 'expired') NOT NULL DEFAULT 'active',
  -- suspended   = temporary (1 week) after a missed reservation pickup; lifts by itself
  -- deactivated = set by staff on the members pages; account is deleted after 30 days
  suspended_until DATETIME NULL,                -- end of the temporary suspension
  deactivated_at  DATETIME NULL,                -- when the member was deactivated (start of the 30-day countdown)
  PRIMARY KEY (id),
  UNIQUE KEY uq_members_code (member_code),
  UNIQUE KEY uq_members_user (user_id),
  UNIQUE KEY uq_members_email (email),
  CONSTRAINT fk_members_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- authors
-- ------------------------------------------------------------
CREATE TABLE authors (
  id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  bio  TEXT NULL,
  PRIMARY KEY (id),
  KEY idx_authors_name (name)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- categories: genre / subject
-- ------------------------------------------------------------
CREATE TABLE categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- books: book information (a title, not a physical copy)
-- ------------------------------------------------------------
CREATE TABLE books (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  isbn             VARCHAR(20)  NULL,
  title            VARCHAR(255) NOT NULL,
  category_id      INT UNSIGNED NULL,
  publisher        VARCHAR(100) NULL,
  publication_year SMALLINT     NULL,
  description      TEXT NULL,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_books_isbn (isbn),
  KEY idx_books_title (title),
  KEY idx_books_category (category_id),
  CONSTRAINT fk_books_category
    FOREIGN KEY (category_id) REFERENCES categories (id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- book_authors: many-to-many between books and authors
-- ------------------------------------------------------------
CREATE TABLE book_authors (
  book_id   INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (book_id, author_id),
  KEY idx_book_authors_author (author_id),
  CONSTRAINT fk_ba_book
    FOREIGN KEY (book_id) REFERENCES books (id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ba_author
    FOREIGN KEY (author_id) REFERENCES authors (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- book_copies: individual physical copies of a book
-- ------------------------------------------------------------
CREATE TABLE book_copies (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  book_id    INT UNSIGNED NOT NULL,
  barcode    VARCHAR(50)  NOT NULL,
  status     ENUM('available', 'borrowed', 'reserved', 'lost', 'damaged')
             NOT NULL DEFAULT 'available',
  acquired_at DATE NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_copies_barcode (barcode),
  KEY idx_copies_book_status (book_id, status),
  CONSTRAINT fk_copies_book
    FOREIGN KEY (book_id) REFERENCES books (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- loans: borrowing and returning transactions
-- return_date IS NULL means the book is still out (active loan)
-- ------------------------------------------------------------
CREATE TABLE loans (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  member_id     INT UNSIGNED NOT NULL,
  copy_id       INT UNSIGNED NOT NULL,
  loan_date     DATE NOT NULL DEFAULT (CURRENT_DATE),
  due_date      DATE NOT NULL,
  return_date   DATE NULL,
  renewal_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status        ENUM('active', 'returned', 'overdue', 'lost') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  KEY idx_loans_member (member_id),
  KEY idx_loans_copy (copy_id),
  KEY idx_loans_due (return_date, due_date),    -- speeds up active/overdue dashboard queries
  CONSTRAINT fk_loans_member
    FOREIGN KEY (member_id) REFERENCES members (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_loans_copy
    FOREIGN KEY (copy_id) REFERENCES book_copies (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_loans_dates CHECK (due_date >= loan_date)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- reservations: reserve a book title that is currently unavailable
-- ------------------------------------------------------------
CREATE TABLE reservations (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  member_id   INT UNSIGNED NOT NULL,
  book_id     INT UNSIGNED NOT NULL,
  reserved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME NULL,                    -- pickup deadline once a copy is ready
  status      ENUM('pending', 'ready', 'fulfilled', 'cancelled', 'expired')
              NOT NULL DEFAULT 'pending',
  PRIMARY KEY (id),
  KEY idx_res_member (member_id),
  KEY idx_res_book_status (book_id, status, reserved_at),  -- queue order per book
  CONSTRAINT fk_res_member
    FOREIGN KEY (member_id) REFERENCES members (id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_res_book
    FOREIGN KEY (book_id) REFERENCES books (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- fines: overdue fine records (a loan has zero or one fine)
-- ------------------------------------------------------------
CREATE TABLE fines (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  loan_id      INT UNSIGNED NOT NULL,
  days_overdue INT UNSIGNED NOT NULL DEFAULT 0,
  amount       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status       ENUM('unpaid', 'paid', 'waived') NOT NULL DEFAULT 'unpaid',
  issued_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fines_loan (loan_id),
  KEY idx_fines_status (status),
  CONSTRAINT fk_fines_loan
    FOREIGN KEY (loan_id) REFERENCES loans (id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_fines_amount CHECK (amount >= 0)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Helper view for the dashboard and fines: loans still out and past due
-- ------------------------------------------------------------
CREATE OR REPLACE VIEW v_overdue_loans AS
SELECT
  l.id AS loan_id,
  l.member_id,
  m.full_name AS member_name,
  bc.book_id,
  b.title,
  l.loan_date,
  l.due_date,
  DATEDIFF(CURRENT_DATE, l.due_date) AS days_overdue
FROM loans l
JOIN members m      ON m.id  = l.member_id
JOIN book_copies bc ON bc.id = l.copy_id
JOIN books b        ON b.id  = bc.book_id
WHERE l.return_date IS NULL
  AND l.due_date < CURRENT_DATE;
