# DRIVEZY – Setup & Testing Guide

## Requirements
- Windows with XAMPP Apache/PHP (PHP 8.1+).
- Local MongoDB Community Server running at `127.0.0.1:27017` by default.
- PHP `mongodb` extension enabled for the PHP binary used by Apache and CLI.
- Composer 2 available on `PATH`.

The local MongoDB server can run as a standalone server; the app does not depend on multi-document transactions or a replica set.

## Setup on XAMPP
1. Copy the project to `C:\xampp\htdocs\Drivzey-CarRental`.
2. Start Apache in the XAMPP Control Panel. Start the local MongoDB server separately (for a standalone server, run `mongod --dbpath <existing-data-directory>` in another terminal).
3. In a terminal, change to the project folder and run:
   ```powershell
   composer install
   php database/seed.php
   ```
   The setup script creates the MongoDB indexes and imports the bundled demo documents into empty collections. It is non-destructive and will not clear or overwrite populated collections.
4. Open `http://localhost/Drivzey-CarRental/` or `http://localhost/Drivzey-CarRental/admin/`.

The default connection is `mongodb://127.0.0.1:27017`, database `drivezy_db`. Configure `DRIVEZY_MONGODB_URI` and `DRIVEZY_DB_NAME` in the Apache/PHP environment to change them.

## PHP Built-in Development Server
```powershell
cd Drivzey-CarRental
composer install
php database/seed.php
php -S localhost:8000
```

## Demo Credentials
- Admin: `admin@drivezy.in` (or `superadmin`) / `password`
- Customer: `aarav.sharma@example.com` / `password`

These credentials are for local development only. Production seeding disables the bundled customer accounts and requires a unique `DRIVEZY_ADMIN_PASSWORD`. See [deployment.md](deployment.md) for the Render and MongoDB Atlas public demo setup.

## Functional Testing Checklist
1. Register a customer and sign in.
2. Filter vehicles by collection, fuel, transmission, price, and availability.
3. Open a vehicle and use the hourly/daily/weekly pricing calculator.
4. Create a booking using coupon `DRIVEZY10`; test two overlapping reservations for the same car (the later reservation should be rejected).
5. Test failed and successful DEMO MODE payments, then view/print the invoice.
6. In the admin console, test vehicle CRUD, booking status transitions, licence verification, maintenance status sync, CSV exports, reports, and **Database Overview**.

Booking overlap prevention uses an atomic, expiring lock on each car document and checks existing active/confirmed bookings before creation and payment confirmation. Payment status is guarded by the same car lock and single-document MongoDB updates; document writes across bookings, payments, history, and invoices are separate because standalone MongoDB does not support multi-document transactions.
