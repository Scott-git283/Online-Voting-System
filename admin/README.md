# Online Voting System

A secure and robust online voting platform built with PHP and MySQL.

## Features

- **Admin Panel**: Manage elections, candidates, voters, and view real-time results.
- **Voter Portal**: Secure registration, profile management, and voting interface.
- **Security**: Role-based access control, CSRF protection, and secure password hashing.
- **Reporting**: Export results, voter turnout, and audit logs to CSV.
- **Candidate Management**: Add candidates with manifestos, photos, and party logos.

## Installation

1.  Clone the repository.
2.  Import the database schema (ensure you have the SQL structure available).
3.  Configure the database connection:
    - Create a file named `config/db.php`.
    - Set up your PDO connection inside it (host, dbname, user, password).
4.  Configure your web server (Apache/Nginx) to point to the project directory.

## Usage

- **Admin Login**: Access `/admin/login.php` to manage the system.
- **Voter Registration**: Users can register at `/register.php`.