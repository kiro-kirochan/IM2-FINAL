# ClearDrop – Water Refilling Station Ordering & Delivery System

IT116 Information Management 2 · Final Project · PHP + MySQL (XAMPP)

Built on a strictly normalized **9-table 3NF schema** (`delivery_zones`, `customers`, `services`, `orders`, `order_quantity`, `claim_stubs`, `payment`, `riders`, `delivery`) with Pico.css v2 UI:
walk-in and delivery orders, computed daily queue numbers, thermal-style receipts and **unpaid claim stubs**, partial payments, barangay delivery fees, rider dispatch tracking, and live database reports.

## 1. Run it on your PC (XAMPP)

1. Install **XAMPP** (PHP 8.1+, MySQL 8.0+ / MariaDB 10.4+). Start **Apache** and **MySQL**.
2. Place this folder in `C:\xampp\htdocs\IM2-FINAL` (or `/opt/lampp/htdocs/IM2-FINAL` on Linux).
3. Open <http://localhost/phpmyadmin> → **Import** → choose `database/cleardrop.sql` → **Import**.
4. Open <http://localhost/IM2-FINAL/>.

## 2. Pages & Modules

| Module | Pages |
|---|---|
| Dashboard | `index.php` – daily KPIs, active queue (`Now serving`), operations overview, latest payments |
| Orders | `orders/index.php` · `add.php` (live customer lookup, inline details update & one-time vs. registered toggle) · `edit.php` · `view.php` · `pay.php` · `status.php` |
| Deliveries | `deliveries/index.php` · `dispatch.php` · `update.php` – assign rider & dispatch orders, mark delivered/failed, COD collection |
| Customers | `customers/index.php` (`Registered` directory + `One-time / Archive` tabs) · `add.php` · `edit.php` · `view.php` |
| Services & Prices | `services/index.php` · `add.php` · `edit.php` |
| Barangay Fees | `zones/index.php` · `add.php` · `edit.php` |
| Delivery Riders | `riders/index.php` · `add.php` · `edit.php` |
| Reports | `reports/index.php` – daily collections, service sales, unpaid balances, deliveries by barangay & by rider |

## 3. Database Architecture (1-to-1 with Finalized 9-Table 3NF ERD)

* **9 Tables:** `delivery_zones`, `customers`, `services`, `orders`, `order_quantity`, `claim_stubs`, `payment`, `riders`, `delivery`
* **Views:** `v_order_summary` (computed totals, paid amounts, balances, payment status, rider assignment, and `ROW_NUMBER()` daily queue numbers), `v_daily_sales`
* **Stored Procedure:** `sp_record_payment` (validates amount, generates sequential `RCPT-YYYY-NNNN` receipt number, inserts payment)
* **Triggers:** `unit_price` snapshot from `services` into `order_quantity`, `delivery_fee` snapshot from `delivery_zones` into `orders`, automatic 1:1 `claim_stubs` generation, `delivery` $\leftrightarrow$ `orders` status synchronization, overpayment prevention, delivery address validation, and permanent audit protection on `orders`, `payment`, `claim_stubs`, and `delivery`.
