-- =====================================================================
--  ClearDrop - SQL queries, view, stored procedure, trigger demos and
--  test cases for Week 3 screenshots and the Week 4 defense.
--  Run AFTER importing cleardrop.sql.
-- =====================================================================
USE cleardrop_db;

-- ---------------------------------------------------------------------
-- A. FIVE REQUIRED QUERIES
-- ---------------------------------------------------------------------

-- Q1. All registered directory customers in alphabetical order with barangay and delivery fee
SELECT c.customer_id, c.full_name, c.contact_number, c.street, z.barangay, z.delivery_fee
FROM customers c
LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id
WHERE c.is_registered = 1
ORDER BY c.full_name;

-- Q2. Orders not yet finished, with computed daily queue #, customer name, and status
SELECT o.order_no, o.queue_no, o.customer_name, o.order_type, o.order_status
FROM v_order_summary o
WHERE o.order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled')
ORDER BY o.order_date;

-- Q3. Total payments collected per day (aggregate + GROUP BY)
SELECT DATE(payment_date) AS sales_date,
       COUNT(*)           AS no_of_payments,
       SUM(amount_paid)   AS total_collected
FROM payment
GROUP BY DATE(payment_date)
ORDER BY sales_date DESC;

-- Q4. Unpaid or partially paid orders with their remaining balance
SELECT order_no, customer_name, order_total, total_paid, balance, payment_status
FROM v_order_summary
WHERE balance > 0 AND order_status <> 'Cancelled'
ORDER BY balance DESC;

-- Q5. Units sold and sales amount per service (uses snapshotted unit_price_charged)
SELECT s.service_code, s.service_name, s.container_type, s.service_type,
       SUM(oq.qty)                         AS units_sold,
       SUM(oq.qty * oq.unit_price_charged) AS sales_amount
FROM order_quantity oq
JOIN services s ON s.service_code = oq.service_code
JOIN orders o   ON o.order_no = oq.order_no
WHERE o.order_status <> 'Cancelled'
GROUP BY s.service_code, s.service_name, s.container_type, s.service_type
ORDER BY sales_amount DESC;

-- Q6. Delivery assignments per rider (including riders with zero deliveries)
SELECT r.rider_id, r.rider_name, r.vehicle, r.rider_contact_number,
       COUNT(d.delivery_id)                        AS total_dispatches,
       COALESCE(SUM(d.delivery_status = 'Delivered'), 0)  AS completed,
       COALESCE(SUM(d.delivery_status = 'Dispatched'), 0) AS out_now
FROM riders r
LEFT JOIN delivery d ON d.rider_id = r.rider_id
GROUP BY r.rider_id, r.rider_name, r.vehicle, r.rider_contact_number
ORDER BY total_dispatches DESC, r.rider_name;

-- ---------------------------------------------------------------------
-- B. VIEWS  (v_order_summary, v_daily_sales)
-- ---------------------------------------------------------------------
SELECT * FROM v_order_summary ORDER BY order_no;
SELECT * FROM v_daily_sales   ORDER BY sales_date DESC;

-- ---------------------------------------------------------------------
-- C. STORED PROCEDURE  (sp_record_payment)
--    Order 1009 owes 130.00. Pay 100 -> balance becomes 30.00.
-- ---------------------------------------------------------------------
SELECT order_no, order_total, total_paid, balance FROM v_order_summary WHERE order_no = 1009;
CALL sp_record_payment(1009, 100.00, @receipt);
SELECT @receipt AS new_receipt_no;
SELECT order_no, order_total, total_paid, balance FROM v_order_summary WHERE order_no = 1009;

-- ---------------------------------------------------------------------
-- D. TRIGGER DEMOS  (D1..D3 should FAIL with a clear business rule error)
-- ---------------------------------------------------------------------

-- D1. trg_payment_bi : overpayment is rejected
CALL sp_record_payment(1009, 999.00, @r);

-- D2. trg_orders_bi : delivery order for a customer with no address (Walk-in Customer = id 9)
INSERT INTO orders (customer_id, order_type) VALUES (9, 'Delivery');

-- D3. trg_orders_bd : deleting permanent order records is blocked
DELETE FROM orders WHERE order_no = 1001;

-- D4. trg_orders_ai : 1:1 claim stub is generated automatically on new order
INSERT INTO orders (customer_id, order_type) VALUES (9, 'Walk-in');
SELECT o.order_no, o.delivery_fee_charged, cs.stub_no, cs.issued_date
FROM orders o JOIN claim_stubs cs ON cs.order_no = o.order_no
ORDER BY o.order_no DESC LIMIT 1;

-- D5. trg_oq_bi : unit_price is snapshotted from SERVICES (we send 0, DB stores 25.00)
INSERT INTO order_quantity (order_no, service_code, qty, unit_price_charged)
VALUES (LAST_INSERT_ID(), 'SLM-RF', 2, 0);
SELECT * FROM order_quantity ORDER BY order_no DESC LIMIT 1;
