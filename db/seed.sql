-- ============================================================
-- Library Management System - seed.sql (sample data)
-- Run AFTER schema.sql.
-- All loan dates are relative to today's date, so the dashboard
-- always has fresh active and overdue loans whenever you re-seed.
-- ============================================================

USE library;

-- ------------------------------------------------------------
-- users (password_hash values are FAKE placeholders - not for real logins)
-- ------------------------------------------------------------
INSERT INTO users (id, username, password_hash, role) VALUES
  (1, 'admin',      'FAKE_HASH_replace_in_backend', 'admin'),
  (2, 'librarian1', 'FAKE_HASH_replace_in_backend', 'librarian'),
  (3, 'budi',       'FAKE_HASH_replace_in_backend', 'member'),
  (4, 'siti',       'FAKE_HASH_replace_in_backend', 'member'),
  (5, 'andi',       'FAKE_HASH_replace_in_backend', 'member');

-- ------------------------------------------------------------
-- members (first 3 have login accounts, the rest don't)
-- ------------------------------------------------------------
INSERT INTO members (id, user_id, member_code, full_name, email, phone, address, joined_date, status) VALUES
  (1, 3,    'M-0001', 'Budi Santoso',   'budi@example.com',   '081234560001', 'Surabaya', DATE_SUB(CURRENT_DATE, INTERVAL 200 DAY), 'active'),
  (2, 4,    'M-0002', 'Siti Rahmawati', 'siti@example.com',   '081234560002', 'Surabaya', DATE_SUB(CURRENT_DATE, INTERVAL 180 DAY), 'active'),
  (3, 5,    'M-0003', 'Andi Pratama',   'andi@example.com',   '081234560003', 'Sidoarjo', DATE_SUB(CURRENT_DATE, INTERVAL 150 DAY), 'active'),
  (4, NULL, 'M-0004', 'Dewi Lestari',   'dewi@example.com',   '081234560004', 'Gresik',   DATE_SUB(CURRENT_DATE, INTERVAL 120 DAY), 'active'),
  (5, NULL, 'M-0005', 'Rizky Hidayat',  'rizky@example.com',  '081234560005', 'Surabaya', DATE_SUB(CURRENT_DATE, INTERVAL 90 DAY),  'active'),
  (6, NULL, 'M-0006', 'Nadia Putri',    'nadia@example.com',  '081234560006', 'Surabaya', DATE_SUB(CURRENT_DATE, INTERVAL 60 DAY),  'active');

-- ------------------------------------------------------------
-- categories
-- ------------------------------------------------------------
INSERT INTO categories (id, name, description) VALUES
  (1, 'Computer Science', 'Programming, algorithms, and software engineering'),
  (2, 'Novel',          'A long, complex work of prose fiction'),
  (3, 'History',          'Nonfiction works documenting and analyzing past events, people, and civilizations'),
  (4, 'Science',          'Exploration of the natural world, universe, and scientific discovery'),
  (5, 'Self-Development', 'Tools and inspiration for lifelong learning with habits, productivity, and personal growth'),
  (6, 'Comic',            'A set of stories told in pictures');

-- ------------------------------------------------------------
-- authors
-- ------------------------------------------------------------
INSERT INTO authors (id, name) VALUES
  (1,  'Robert C. Martin'),
  (2,  'Andrew Hunt'),
  (3,  'David Thomas'),
  (4,  'Thomas H. Cormen'),
  (5,  'Charles E. Leiserson'),
  (6,  'Pramoedya Ananta Toer'),
  (7,  'Andrea Hirata'),
  (8,  'Yuval Noah Harari'),
  (9,  'Stephen Hawking'),
  (10, 'James Clear'),
  (11, 'Tatsuki Fujimoto'),
  (12, 'Grant Morrison');

-- ------------------------------------------------------------
-- books (ISBNs are placeholders, not real)
-- ------------------------------------------------------------
INSERT INTO books (id, isbn, title, category_id, publisher, publication_year) VALUES
  (1, '000-0-00-000001-1', 'Clean Code',                     1, 'Prentice Hall',    2008),
  (2, '000-0-00-000002-2', 'The Pragmatic Programmer',       1, 'Addison-Wesley',   1999),
  (3, '000-0-00-000003-3', 'Introduction to Algorithms',     1, 'MIT Press',        2009),
  (4, '000-0-00-000004-4', 'Bumi Manusia',                   2, 'Hasta Mitra',      1980),
  (5, '000-0-00-000005-5', 'Laskar Pelangi',                 2, 'Bentang Pustaka',  2005),
  (6, '000-0-00-000006-6', 'Sapiens',                        3, 'Harper',           2015),
  (7, '000-0-00-000007-7', 'A Brief History of Time',        4, 'Bantam Books',     1988),
  (8, '000-0-00-000008-8', 'Atomic Habits',                  5, 'Avery',            2018),
  (9, '978-623-03-1488-9',    'Look Back',                   6, 'm&c!',             2024),
  (10, '978-623-03-1516-9', 'Goodbye, Eri',                 6, 'm&c!',             2024),
  (11, '978-1-77952-725-7', 'All-Star Superman: DC Compact Comics Edition', 6, 'DC Comics', 2024),
  (12, '978-1-77952-733-2', 'Wonder Woman: Earth One: DC Compact Comics Edition', 6, 'DC Comics', 2024);

INSERT INTO book_authors (book_id, author_id) VALUES
  (1, 1),
  (2, 2), (2, 3),
  (3, 4), (3, 5),
  (4, 6),
  (5, 7),
  (6, 8),
  (7, 9),
  (8, 10),
  (10, 11), (11, 11),
  (11, 12), (11, 13);

-- ------------------------------------------------------------
-- book_copies (statuses match the active/overdue loans below)
-- Book 1: copies 1-2 | Book 2: 3-4 | Book 3: 5-6 | Book 4: 7-8
-- Book 5: 9 | Book 6: 10-11 | Book 7: 12 | Book 8: 13-14
-- ------------------------------------------------------------
INSERT INTO book_copies (id, book_id, barcode, status) VALUES
  (1,  1, 'BC-0001', 'available'),
  (2,  1, 'BC-0002', 'borrowed'),
  (3,  2, 'BC-0003', 'available'),
  (4,  2, 'BC-0004', 'borrowed'),
  (5,  3, 'BC-0005', 'borrowed'),
  (6,  3, 'BC-0006', 'reserved'),   -- held for reservation #1
  (7,  4, 'BC-0007', 'available'),
  (8,  4, 'BC-0008', 'borrowed'),
  (9,  5, 'BC-0009', 'borrowed'),
  (10, 6, 'BC-0010', 'available'),
  (11, 6, 'BC-0011', 'available'),
  (12, 7, 'BC-0012', 'borrowed'),
  (13, 8, 'BC-0013', 'available'),
  (14, 8, 'BC-0014', 'available');

-- ------------------------------------------------------------
-- loans
-- Loans 1-12: returned (history, used for "popular books")
-- Loans 13-15: active, not yet due
-- Loans 16-18: active and overdue
-- ------------------------------------------------------------
INSERT INTO loans (id, member_id, copy_id, loan_date, due_date, return_date, status) VALUES
  -- returned history
  (1,  1, 1,  DATE_SUB(CURRENT_DATE, INTERVAL 60 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 46 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 50 DAY), 'returned'),
  (2,  2, 1,  DATE_SUB(CURRENT_DATE, INTERVAL 49 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 35 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 32 DAY), 'returned'),  -- 3 days late
  (3,  3, 2,  DATE_SUB(CURRENT_DATE, INTERVAL 55 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 41 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 44 DAY), 'returned'),
  (4,  5, 2,  DATE_SUB(CURRENT_DATE, INTERVAL 43 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 29 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 35 DAY), 'returned'),
  (5,  1, 3,  DATE_SUB(CURRENT_DATE, INTERVAL 42 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 28 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 25 DAY), 'returned'),  -- 3 days late
  (6,  4, 7,  DATE_SUB(CURRENT_DATE, INTERVAL 40 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 26 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 29 DAY), 'returned'),
  (7,  5, 9,  DATE_SUB(CURRENT_DATE, INTERVAL 38 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 24 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 26 DAY), 'returned'),
  (8,  2, 13, DATE_SUB(CURRENT_DATE, INTERVAL 35 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 21 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 25 DAY), 'returned'),
  (9,  6, 14, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 16 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 20 DAY), 'returned'),
  (10, 1, 13, DATE_SUB(CURRENT_DATE, INTERVAL 19 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 5 DAY),  DATE_SUB(CURRENT_DATE, INTERVAL 9 DAY),  'returned'),
  (11, 3, 10, DATE_SUB(CURRENT_DATE, INTERVAL 25 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 11 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 15 DAY), 'returned'),
  (12, 4, 5,  DATE_SUB(CURRENT_DATE, INTERVAL 40 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 26 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 21 DAY), 'returned'),  -- 5 days late

  -- active, not yet due
  (13, 4, 2,  DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY),  DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY),  NULL, 'active'),
  (14, 5, 4,  DATE_SUB(CURRENT_DATE, INTERVAL 11 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY),  NULL, 'active'),
  (15, 6, 8,  DATE_SUB(CURRENT_DATE, INTERVAL 4 DAY),  DATE_ADD(CURRENT_DATE, INTERVAL 10 DAY), NULL, 'active'),

  -- active and overdue
  (16, 1, 5,  DATE_SUB(CURRENT_DATE, INTERVAL 20 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 6 DAY),  NULL, 'overdue'),
  (17, 2, 12, DATE_SUB(CURRENT_DATE, INTERVAL 29 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 15 DAY), NULL, 'overdue'),
  (18, 3, 9,  DATE_SUB(CURRENT_DATE, INTERVAL 16 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY),  NULL, 'overdue');

-- ------------------------------------------------------------
-- reservations
-- ------------------------------------------------------------
INSERT INTO reservations (id, member_id, book_id, reserved_at, expires_at, status) VALUES
  (1, 5, 3, DATE_SUB(NOW(), INTERVAL 3 DAY),  DATE_ADD(NOW(), INTERVAL 2 DAY), 'ready'),      -- copy 6 is held for this
  (2, 3, 7, DATE_SUB(NOW(), INTERVAL 5 DAY),  NULL,                            'pending'),    -- waiting for copy 12
  (3, 6, 5, DATE_SUB(NOW(), INTERVAL 3 DAY),  NULL,                            'pending'),    -- waiting for copy 9
  (4, 2, 8, DATE_SUB(NOW(), INTERVAL 40 DAY), NULL,                            'fulfilled'),
  (5, 1, 6, DATE_SUB(NOW(), INTERVAL 20 DAY), NULL,                            'cancelled');

-- ------------------------------------------------------------
-- fines (only for loans that were returned late)
-- Rate used here: Rp 1.000 per day.
-- Overdue loans 16-18 have no fine yet on purpose: the fines
-- module should create it (e.g. when the book is returned).
-- ------------------------------------------------------------
INSERT INTO fines (id, loan_id, days_overdue, amount, status, issued_at, paid_at) VALUES
  (1, 2,  3, 3000.00, 'waived', DATE_SUB(NOW(), INTERVAL 32 DAY), NULL),
  (2, 5,  3, 3000.00, 'unpaid', DATE_SUB(NOW(), INTERVAL 25 DAY), NULL),
  (3, 12, 5, 5000.00, 'paid',   DATE_SUB(NOW(), INTERVAL 21 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY));
