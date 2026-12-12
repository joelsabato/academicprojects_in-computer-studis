# JOEL ICT LEARNING PLATFORM

A PHP 8.2+/MySQL LMS foundation for local XAMPP installation and compatible PHP hosting.

## Quick start
1. Copy the `learning` folder to `C:\xampp\htdocs\learning\`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin or MySQL Workbench and import `database/joel_ict_learning.sql`.
4. Configure database environment variables or edit `config/database.php` for local development.
5. Create the first administrator using the SQL procedure in `docs/INSTALLATION.md`.
6. Visit `http://localhost/learning/`.

**Important:** This package is an initial functional foundation, not a fully audited commercial LMS. Payment gateways, email delivery, full assessment authoring/marking, certificates, installer wizard and complete instructor content authoring require further implementation and provider credentials. No payment is marked successful by this starter.
