# DRIVEZY – MongoDB Document Model

DRIVEZY stores 19 application collections in the `drivezy_db` database. Related documents keep stable integer `id` values and reference related documents by those integer fields (for example `bookings.user_id` and `bookings.car_id`). MongoDB does not enforce foreign keys; the setup script creates unique and query indexes.

```mermaid
erDiagram
    users ||--o| customer_profiles : user_id
    users ||--o{ bookings : user_id
    users ||--o{ payments : user_id
    car_brands ||--o{ cars : brand_id
    car_categories ||--o{ cars : category_id
    rental_locations ||--o{ cars : location_id
    cars ||--o{ car_images : car_id
    cars ||--|| rental_pricing : car_id
    cars ||--o{ bookings : car_id
    bookings ||--o{ booking_status_history : booking_id
    bookings ||--o{ payments : booking_id
    bookings ||--o| invoices : booking_id
    coupons ||--o{ coupon_usage : coupon_id
    bookings ||--o| coupon_usage : booking_id
    cars ||--o{ reviews : car_id
    cars ||--o{ maintenance_records : car_id
    admins ||--o{ maintenance_records : admin_id
    admins ||--o{ customer_profiles : verified_by_admin_id
    users ||--o{ notifications : recipient_id
```

Collections: `users`, `admins`, `customer_profiles`, `car_brands`, `car_categories`, `rental_locations`, `cars`, `car_images`, `rental_pricing`, `coupons`, `bookings`, `booking_status_history`, `payments`, `coupon_usage`, `reviews`, `maintenance_records`, `invoices`, `notifications`, and `settings`.

`database/demo_seed.json` is the bundled, converted demo fixture. `database/seed.php` creates the collections' unique/query indexes and imports demo records only into empty collections. It also initializes integer ID counters. It does not truncate or overwrite existing documents.

Important unique indexes include customer email, admin username/email, car registration number, coupon code, booking reference, payment transaction ID, invoice number, and one profile/pricing document per referenced user/car. Booking overlap queries are indexed by car, booking status, pickup, and return values.
