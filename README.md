# DRIVEZY – Smart Car Rental & Fleet Management System

A Core PHP 8.1+ car rental application using **MongoDB** (official `mongodb/mongodb` PHP library), HTML5, CSS3, Vanilla JavaScript, and Chart.js. XAMPP is used for Apache/PHP.

## Features
- Customer portal with a 21-car Indian and premium demo fleet, vehicle search, live hourly/daily/weekly pricing, coupons, bookings, simulated payments, invoices, and account management.
- Admin tools for vehicles/pricing, bookings, customers/licences, payments/refunds, locations, coupons, maintenance, reports, analytics, and live MongoDB collection/document overview.
- Stable integer document IDs, unique indexes, and per-vehicle reservation locking to guard overlapping bookings with standalone local MongoDB.

## Quick Start (Windows/XAMPP)
1. Install/start **Apache** in XAMPP. Ensure a local MongoDB server, the PHP `mongodb` extension, and Composer are available.
2. From the project folder run `composer install`, then `php database/seed.php`.
3. Open `http://localhost/Drivzey-CarRental/` or `http://localhost/Drivzey-CarRental/admin/`.

The local MongoDB URI defaults to `mongodb://127.0.0.1:27017` and the database to `drivezy_db`. Override with `DRIVEZY_MONGODB_URI` and `DRIVEZY_DB_NAME`. The setup script creates indexes and loads the bundled demo seed into empty collections only; it does not clear or overwrite existing documents.

## Demo Credentials
- Admin: `admin@drivezy.in` / `password`
- Customer: `aarav.sharma@example.com` / `password`

See [docs/setup_guide.md](docs/setup_guide.md), [docs/project_documentation.md](docs/project_documentation.md), and [docs/ER_diagram.md](docs/ER_diagram.md).

These credentials are for local development only. Production seeding disables the bundled customer accounts and requires a unique `DRIVEZY_ADMIN_PASSWORD`. See [docs/deployment.md](docs/deployment.md) for the public demo deployment steps.
