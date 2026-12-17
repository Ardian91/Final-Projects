# Library Management System

A PHP and MySQL web application for managing a library's daily operations, including book inventory, staff and members, borrowing and returning, reservations, overdue fines, and member self-service accounts.

## Team Members

| Name | NRP | Responsibility |
| --- | --- | --- |
| Ardian Saptaguna Yudistira | 5025241079 | Book, author, and category management |
| Ahmad Farras Favian Al Efasi | 5025251005 | Member management and borrowing/returning |
| Maulana Anugra Putra | 5025251159 | Reservations, fines, and dashboard |

## Main Features

| Module | Features |
| --- | --- |
| Authentication | Login and logout with role-based access |
| Dashboard | View library summaries, popular books, active loans, and overdue loans |
| Book Management | Add, view, edit, and delete books; manage individual physical copies |
| Category and Author Management | Organize books and associate books with authors |
| Member Management | Register, view, edit, and manage library members |
| Staff Management | Create, view, and edit staff accounts |
| Borrowing and Returning | Record loans, process returns, and renew eligible loans |
| Loan History | Review completed loan transactions |
| Reservation Management | Reserve unavailable book titles and manage the reservation queue |
| Fine Management | View overdue fines, record payments, and waive eligible fines |
| Member Account | View personal loans, reservations, and fines; request loan renewals |

## Project Structure

```text
Final-Projects-main/
│
├── account/                          # Member self-service pages
│   ├── fines.php                     # View personal fines
│   ├── index.php                     # Member account home
│   ├── loans.php                     # View personal loans and renewals
│   └── reservations.php              # View personal reservations
│
├── assets/
│   ├── css/
│   │   └── style.css                 # Application styles
│   ├── images/                       # Book cover images
│   └── js/                           # JavaScript assets
│
├── auth/
│   ├── login.php                     # Login page
│   └── logout.php                    # Logout handler
│
├── books/
│   ├── _bootstrap.php                # Shared book-module setup
│   ├── api_books.php                 # Book-related API endpoint
│   ├── api_copies.php                # Copy-related API endpoint
│   ├── api_search.php                # Book search endpoint
│   ├── copies.php                    # List/manage physical copies
│   ├── copy_delete.php               # Delete a physical copy
│   ├── copy_form.php                 # Add/edit a physical copy
│   ├── create.php                    # Add a book
│   ├── delete.php                    # Delete a book
│   ├── edit.php                      # Edit a book
│   └── index.php                     # Book list and management
│
├── config/
│   ├── config.php                    # Application settings and BASE_URL
│   └── database.php                  # Local PDO database connection
│
├── dashboard/
│   └── index.php                     # Staff dashboard
│
├── db/
│   ├── schema.sql                    # Creates the database and tables
│   └── seed.sql                      # Inserts development/sample data
│
├── fines/
│   ├── index.php                     # Fine records
│   ├── pay.php                       # Record fine payment
│   └── waive.php                     # Waive an unpaid fine
│
├── includes/
│   ├── auth_check.php                # Staff authentication and role checks
│   ├── book_cover.php                # Book cover helper
│   ├── csrf.php                      # CSRF protection helpers
│   ├── fine_functions.php            # Fine calculation and payment helpers
│   ├── flash.php                     # Flash messages
│   ├── footer.php                    # Staff page footer
│   ├── header.php                    # Staff page header
│   ├── member_auth.php               # Member authentication checks
│   ├── member_footer.php              # Member page footer
│   ├── member_header.php              # Member page header
│   ├── navbar.php                    # Navigation bar
│   ├── renewal_functions.php          # Member loan renewal helpers
│   ├── reservation_functions.php      # Reservation and queue helpers
│   ├── roles.php                     # Role helper functions
│   ├── security.php                  # Security helpers
│   └── sidebar.php                   # Staff sidebar navigation
│
├── loans/
│   ├── borrow.php                    # Create a borrowing transaction
│   ├── history.php                   # Completed loan history
│   ├── index.php                     # Loan list and summary
│   └── return.php                    # Return or renew a loan
│
├── members/
│   ├── create.php                    # Register a member
│   ├── detail.php                    # View member details
│   ├── edit.php                      # Edit member information
│   └── index.php                     # Member list and management
│
├── reservations/
│   ├── cancel.php                    # Cancel a reservation
│   ├── create.php                    # Create a reservation
│   └── index.php                     # Reservation management
│
├── staff/
│   ├── create.php                    # Create a staff account
│   ├── edit.php                      # Edit a staff account
│   └── index.php                     # Staff list and management
│
├── .gitignore
├── index.php                         # Redirects to the dashboard
└── README.md
```
### Database Structure

| Table | Purpose |
| --- | --- |
| users | Login credentials and user roles |
| members | Library member information |
| books | Book information |
| authors | Author information |
| categories | Book categories |
| book_authors | Many-to-many relationships between books and authors |
| book_copies | Individual physical copies of books |
| loans | Borrowing and returning transactions |
| reservations | Book reservation records |
| fines | Overdue fine records |

### Database overview

The database will support five main operations:

1. Managing books and their physical copies.
2. Managing library members.
3. Managing borrowing and returning transactions.
4. Managing book reservations.
5. Managing overdue fines.

### Database Relationship

Here is how the tables connect to each other:

<img width="2097" height="1161" alt="image" src="https://github.com/user-attachments/assets/823788f4-ba0a-4224-9467-a3c68f45209e" />

| Relationship | Type | Explanation |
| --- | --- | --- |
| users → members | 1:0..1 | A user account can have one member profile |
| categories → books | 1:N | One category contains many books |
| books → book_copies | 1:N | One book can have many physical copies |
| books → authors | M:N | Books and authors are connected through book_authors |
| members → loans | 1:N | One member can have many loan records |
| book_copies → loans | 1:N | One physical copy can appear in multiple historical loan records |
| loans → fines | 1:0..1 | A loan can have zero or one fine |
| members → reservations | 1:N | One member can make multiple reservations |
| books → reservations | 1:N | One book can have multiple reservations |

## Technologies and Requirements

- PHP (with PDO MySQL extension)
- MySQL 8 or a compatible MySQL/MariaDB server
- Apache web server
- XAMPP or an equivalent local PHP/MySQL environment
- Web browser

The SQL schema is written for MySQL 8.

## How to Run the Project (XAMPP)

### 1. Place the project in `htdocs`

Extract the project into your XAMPP `htdocs` directory. The expected folder name is `library-management`. Immediately rename the folder if the name is still: `Final-Projects` or `Final-Projects-Main` after the extraction.

Example:

```text
C:\xampp\htdocs\library-management\
```

The application currently uses this URL setting in `config/config.php`:

```php
define('BASE_URL', '/library-management');
```

If you use a different project folder name or URL path, update `BASE_URL` to match.

### 2. Start Apache and MySQL

Open the XAMPP Control Panel and start:

- Apache
- MySQL

### 3. Configure the database connection

Open:

```text
config/database.php
```

Set the connection values for your local MySQL installation. The default XAMPP configuration is commonly:

```php
$dbHost = '127.0.0.1';
$dbName = 'library';
$dbUser = 'root';
$dbPass = '';
```

If your MySQL installation uses a different username, password, host, or database name, update these values.

**Important:** `config/database.php` is listed in `.gitignore` because it contains local database credentials. It may be present in a downloaded project ZIP, but it is not intended to be committed to Git. If the file is missing after cloning the repository, create your own `config/database.php` with the PDO connection settings above.

### 4. Create the database

1. Open `http://localhost/phpmyadmin`.
2. Select the **Import** tab.
3. Choose `db/schema.sql`.
4. Click **Import** or **Go**.
5. Wait for the import to finish.

**Warning:** `schema.sql` begins with `DROP DATABASE IF EXISTS library`. Importing it again will delete and recreate the existing `library` database, including its data. Back up any data you need before importing it again.

### 5. Insert the sample data

After importing `schema.sql`, import `db/seed.sql` through phpMyAdmin.

Run `seed.sql` only after `schema.sql` has successfully created the database and tables. The seed file inserts sample users, members, books, copies, loans, reservations, and fines.

### 6. Open the application

Open this URL in your browser:

```text
http://localhost/library-management/
```

The root `index.php` redirects to the staff dashboard. If you are not logged in, the authentication check redirects you to the login page.

You can also open the login page directly:

```text
http://localhost/library-management/auth/login.php
```

## Sample Login Accounts

The development accounts in `db/seed.sql` use the password:

```text
password123
```

| Role | Username | Password |
| --- | --- | --- |
| Admin | `admin` | `password123` |
| Librarian | `librarian1` | `password123` |
| Member | `budi` | `password123` |
| Member | `siti` | `password123` |
| Member | `andi` | `password123` |

Admin and librarian accounts access staff pages. Member accounts access the member self-service area.

These credentials are for local development and demonstration only. Do not use them on a public or production deployment.

## Borrowing, Returning, and Reservation Rules

The current staff borrowing and return pages implement these rules:

- A member may have a maximum of **3 outstanding loans**.
- The standard loan period is **14 days**.
- Staff-side loan processing allows a maximum of **1 renewal** per loan.
- An overdue loan cannot be renewed; it must be returned.
- A fine of **Rp5,000 per overdue day** is generated when an overdue book is returned.
- Members with unpaid fines or inactive membership cannot borrow.
- A member may have up to **3 active reservations**.
- When a reserved copy becomes ready for pickup, the member has **3 days** to collect it.

### Renewal consistency note

The current code has a difference between the two renewal paths: `loans/return.php` allows one renewal, while `includes/renewal_functions.php` (used by the member account renewal page) currently defines a limit of two renewals. These should be made consistent before the project is considered finalized.

## Database Structure

| Table | Purpose |
| --- | --- |
| `users` | Login credentials, roles, and account status |
| `members` | Library member information and membership status |
| `books` | Book title and publication information |
| `authors` | Author information |
| `categories` | Book categories |
| `book_authors` | Many-to-many relationship between books and authors |
| `book_copies` | Individual physical copies and their availability status |
| `loans` | Borrowing, returning, renewal, and historical transaction records |
| `reservations` | Reservation queue and pickup status |
| `fines` | Overdue fine records and payment status |

### Main Database Relationships

| Relationship | Type | Explanation |
| --- | --- | --- |
| `users` → `members` | 1 : 0..1 | A user account may be linked to one member profile |
| `categories` → `books` | 1 : N | One category can contain multiple books |
| `books` → `book_copies` | 1 : N | One book title can have multiple physical copies |
| `books` ↔ `authors` | M : N | Books and authors are linked through `book_authors` |
| `members` → `loans` | 1 : N | A member can have multiple loan records over time |
| `book_copies` → `loans` | 1 : N | A physical copy can appear in multiple loan records over time |
| `loans` → `fines` | 1 : 0..1 | A loan can have zero or one fine |
| `members` → `reservations` | 1 : N | A member can have multiple reservation records |
| `books` → `reservations` | 1 : N | A book title can have multiple reservation records |

## Additional Notes

- Loan history is stored in the `loans` table. `loans/history.php` displays completed transactions; a separate history table is not required.
- `book_copies` represents individual physical copies, while `books` represents book titles.
- `db/seed.sql` contains sample development data. Its sample ISBN values are placeholders, not real ISBNs.
- The `AUTH_REQUIRED` setting in `config/config.php` controls the staff authentication requirement. Keep it set to `true` for normal use.
