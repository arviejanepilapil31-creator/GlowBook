# GlowBook

Spa appointment booking system (PHP + MySQL). Customers book services, therapists accept or decline,
and the admin approves staff and monitors everything.

## Roles
- **Customer**: browse services, book (date, time, therapist, payment), track status, get in-app notifications
- **Staff / Therapist**: accept or decline requests, mark done, mark no-show
- **Admin**: approve staff, monitor therapists, manage all appointments

## How to run (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\glowbook`.
2. Start **Apache** and **MySQL** in XAMPP.
3. Open `http://localhost/phpmyadmin`, create a database named `glowbook`, then import `schema.sql`.
4. Open `http://localhost/glowbook/` in your browser.

## Notes
- Database settings are in `database.php` (default XAMPP: user `root`, empty password).
- Extra tables and columns (notifications, no-show, reminders) are created automatically.
- Email sending (`mailer.php`) is optional and off by default; the system uses in-app notifications.

## Author
Arvie Jane R. Pilapil, BSIT-3A
