# Normalized 9-Table ERD Alignment Notes

## Summary of Schema Normalization (3NF)
1. **`services` (`service_code` PK, `service_name`, `container_type`, `service_type`, `unit_price`)**
   - Extracted from `order_quantity` so `container_type`, `service_type`, `service_name`, and current `unit_price` depend solely on `service_code` (eliminating partial dependencies in 2NF).
2. **`order_quantity` (`(order_no, service_code)` composite PK/FK, `qty`, `unit_price_charged`)**
   - Associative entity resolving the M:N relationship between `orders` and `services`.
   - Stores only attributes dependent on the full composite key `(order_no, service_code)`: `qty` and historical `unit_price_charged` (copied from `services.unit_price` by `trg_oq_bi`).
3. **`orders` (`order_no` PK, `customer_id` FK, `order_type`, `order_status`, `order_date`, `delivery_fee_charged`)**
   - Snapshots `delivery_fee_charged` from `delivery_zones.delivery_fee` at checkout via `trg_orders_bi` so future barangay fee edits never alter historical order totals.
   - Daily queue numbers (`#1, #2, ...`) are derived dynamically in `v_order_summary` via `ROW_NUMBER() OVER (PARTITION BY DATE(order_date) ORDER BY order_date, order_no)` rather than stored redundantly.
4. **`claim_stubs` & `delivery` (`1 : 0..1` with `orders`)**
   - Both enforce `UNIQUE (order_no)` alongside `FOREIGN KEY (order_no) REFERENCES orders(order_no)`.
5. **`riders` (`rider_id` PK, `rider_name`, `vehicle`, `rider_contact_number`) & `delivery.rider_id` (`1 : 0..*`)**
   - Rider attributes (`rider_name`, `vehicle`, `rider_contact_number`) depend solely on `rider_id` (3NF), while `delivery` references `rider_id` (`FK NOT NULL`), ensuring every dispatched delivery has an assigned rider.
6. **`payment` (`1 : 0..*` with `orders`)**
   - Supports partial and full payments (`sp_record_payment`), enforcing unique `receipt_no` (`RCPT-YYYY-NNNN`) and blocking overpayments (`trg_payment_bi`).
7. **`customers.is_registered` (`TINYINT(1) NOT NULL DEFAULT 1`)**
   - Distinguishes **Registered directory customers** (`1`) from **One-time / Archive-only customers** (`0`) without adding a separate table or nullable-FK anomalies, while keeping `orders.customer_id` strictly `NOT NULL`.
