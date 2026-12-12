# Library Management System
This project is an application that manages the library's daily operations, from book inventory to borrowing and returning books.

### Members

| Name           | NRP        | Responsibility |
| ---            | ---        |---   |
| Ardian Saptaguna Yudistira | 5025241079 | Book, author, and category management |
| Ahmad Farras Favian Al Efasi | 5025251005 | Member management and borrowing/returning |
| Maulana Anugra Putra | 5025251159 | Reservations, fines, and dashboard |

### Main features
| Module | Features |
| --- | --- |
| Book Management | Add, view, edit, delete books |
| Category Management | Organize books by genre, subject, or category |
| Member Management | Register and manage library members |
| Borrowing Management | Borrow, return, and renew books |
| Reservation Management | Reserve books that are currently unavailable |
| Fine Management | Calculate overdue fines|
| Dashboard | Display popular books, active loans, and overdue books |
### Project Structure

```
library-management/
│
├── db/
│   └── schema.sql
│
├── templates/
│   └── dashboard.html
│
├── config/
│   └── database.php
│
├── includes/
│   ├── header.php
│   ├── navbar.php
│   ├── sidebar.php
│   ├── footer.php
│   └── auth_check.php
│
├── auth/
│   ├── login.php
│   └── logout.php
│
├── members/
│   ├── index.php
│   ├── create.php
│   ├── edit.php
│   └── detail.php
│
├── loans/
│   ├── index.php
│   ├── borrow.php
│   ├── return.php
│   └── history.php
│
├── books/              (Ardian)
├── reservations/       (Maulana)
├── fines/              (Maulana)
│
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│
└── index.php

```


### Database structure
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

### Database relationship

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
