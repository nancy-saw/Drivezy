# DRIVEZY – Project Documentation

## 1. Overview
DRIVEZY is a Core PHP 8.1+ car rental and fleet management app using local MongoDB through the official `mongodb/mongodb` Composer library, HTML5, CSS3, Vanilla JavaScript, and Chart.js. XAMPP provides Apache/PHP; MySQL/PDO is not part of the application.

The database contains 19 collections. Documents retain integer `id` fields and refer to related records with integer IDs for compatibility with URLs, sessions, and forms. `database/demo_seed.json` carries the converted bundled demo fixture, and `database/seed.php` creates indexes and loads data non-destructively into empty collections.

## 2. Application Behavior
1. **Pricing (`includes/functions.php`)**: Calculates hourly, daily, or weekly rental units, applies car and coupon discounts, GST, additional charges, and security deposits.
2. **Availability**: MongoDB queries check overlapping confirmed/active bookings and scheduled/in-progress maintenance.
3. **Reservation protection**: Booking and payment paths acquire an atomic expiring lock on the car document, check availability while holding it, and release it at request shutdown. This works with a standalone local MongoDB server.
4. **Demo payments**: UPI, card, net banking, and cash-on-pickup are simulated. No real card or banking credentials are requested or stored. Payment state changes use conditional single-document writes; payment/history/invoice records are separate collections.
5. **Admin database overview**: Shows a fixed allowlist of collections, live document counts, current documents, and fields inferred from the collection.

## 3. MongoDB Consistency Notes
The app intentionally does not use MongoDB multi-document transactions, because standalone MongoDB servers do not support them. The car reservation lock serializes overlapping booking/payment operations for the same car. Unique indexes protect natural keys, and booking/payment status updates use atomic single-document writes. A process failure between writes to separate collections can leave auxiliary history, payment, or invoice documents incomplete; the booking document remains the canonical status record.

## 4. Security
- Passwords use PHP `password_hash`/`password_verify`.
- MongoDB queries use typed filters and official driver operations; the app does not translate SQL.
- Mutating forms and APIs use CSRF protection.
- Output is escaped via `e()`; role-specific authentication protects customer/admin pages.
- Uploads are MIME-checked, size-limited, and stored under randomized filenames.

## 5. Setup and Demo Accounts
See [setup_guide.md](setup_guide.md). In brief: run Apache, local MongoDB, install the PHP MongoDB extension and Composer dependencies, then run `php database/seed.php`.

Local development credentials:
- Admin: `admin@drivezy.in` / `password`
- Customer: `aarav.sharma@example.com` / `password`

These credentials must not be used in production. Production seeding deactivates bundled customer accounts and requires a unique `DRIVEZY_ADMIN_PASSWORD`; see [deployment.md](deployment.md).
