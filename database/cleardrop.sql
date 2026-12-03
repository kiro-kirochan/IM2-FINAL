-- =====================================================================
--  ClearDrop Water Refilling Station Ordering & Delivery System
--  IT116 - Information Management 2  |  Final Project (Normalized 9-Table ERD)
--  Target: MySQL 8.0+ / MariaDB 10.4+ (bundled with XAMPP)
--
--  HOW TO IMPORT (XAMPP):
--    1. Start Apache + MySQL in the XAMPP Control Panel.
--    2. Open http://localhost/phpmyadmin  ->  "Import" tab.
--    3. Choose this file  ->  "Import".
--    (or in MySQL Workbench: File > Run SQL Script)
--
--  WARNING: this script DROPS and recreates the database cleardrop_db.
--           Re-importing resets local data to the sample dataset.
--
--  NORMALIZED 9-TABLE SCHEMA (1-to-1 with the Finalized 3NF ERD):
--    1. delivery_zones  (zone_id PK, barangay UQ, delivery_fee)
--    2. customers       (customer_id PK, full_name, contact_number, street, zone_id FK, is_registered)
--    3. services        (service_code PK, service_name, container_type, service_type, unit_price)
--    4. orders          (order_no PK, customer_id FK, order_type, order_status, order_date, delivery_fee_charged)
--    5. order_quantity  ((order_no, service_code) PK/FK, qty, unit_price_charged)
--    6. claim_stubs     (stub_no PK, order_no FK/UQ, issued_date)
--    7. payment         (payment_id PK, order_no FK, receipt_no UQ, payment_date, amount_paid)
--    8. riders          (rider_id PK, rider_name, vehicle, rider_contact_number)
--    9. delivery        (delivery_id PK, rider_id FK, order_no FK/UQ, delivery_status)
-- =====================================================================

DROP DATABASE IF EXISTS cleardrop_db;
CREATE DATABASE cleardrop_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cleardrop_db;

SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. TABLES (9 Normalized Entities)
-- ---------------------------------------------------------------------

CREATE TABLE delivery_zones (
  zone_id       INT AUTO_INCREMENT PRIMARY KEY,
  barangay      VARCHAR(100) NOT NULL,
  delivery_fee  DECIMAL(10,2) NOT NULL,
  CONSTRAINT uq_zone_barangay UNIQUE (barangay),
  CONSTRAINT ck_zone_fee CHECK (delivery_fee >= 0)
) ENGINE=InnoDB;

CREATE TABLE customers (
  customer_id     INT AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(100) NOT NULL,
  contact_number  VARCHAR(20)  NULL,
  street          VARCHAR(100) NULL,
  zone_id         INT NULL,
  is_registered   TINYINT(1) NOT NULL DEFAULT 1,   -- 1 = Registered directory customer, 0 = One-time (archive only)
  CONSTRAINT fk_customers_zone    FOREIGN KEY (zone_id) REFERENCES delivery_zones(zone_id),
  CONSTRAINT ck_customers_regflag CHECK (is_registered IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE services (
  service_code    VARCHAR(20)   PRIMARY KEY,
  service_name    VARCHAR(100)  NOT NULL,
  container_type  VARCHAR(30)   NOT NULL,
  service_type    VARCHAR(30)   NOT NULL,
  unit_price      DECIMAL(10,2) NOT NULL,
  CONSTRAINT ck_srv_container CHECK (container_type IN ('Slim','Round','Small Bottle')),
  CONSTRAINT ck_srv_service   CHECK (service_type IN ('Refill Only','Buy Container','Refill + New Container')),
  CONSTRAINT ck_srv_price     CHECK (unit_price >= 0)
) ENGINE=InnoDB;

CREATE TABLE orders (
  order_no              INT AUTO_INCREMENT PRIMARY KEY,
  customer_id           INT NOT NULL,
  order_type            VARCHAR(20) NOT NULL,
  order_status          VARCHAR(30) NOT NULL DEFAULT 'Received',
  order_date            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivery_fee_charged  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
  CONSTRAINT ck_orders_fee  CHECK (delivery_fee_charged >= 0),
  CONSTRAINT ck_orders_type CHECK (order_type IN ('Walk-in','Delivery')),
  CONSTRAINT ck_orders_status CHECK (
    (order_type = 'Walk-in'  AND order_status IN ('Received','Preparing','Ready for Pickup','Released','Cancelled'))
 OR (order_type = 'Delivery' AND order_status IN ('Received','Preparing','To be Delivered','Out for Delivery','Delivered','Delivery Unsuccessful','Cancelled'))
  )
) ENGINE=InnoDB AUTO_INCREMENT=1001;

CREATE TABLE order_quantity (
  service_code        VARCHAR(20) NOT NULL,
  order_no            INT NOT NULL,
  qty                 INT NOT NULL,
  unit_price_charged  DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (order_no, service_code),
  CONSTRAINT fk_oq_order   FOREIGN KEY (order_no)     REFERENCES orders(order_no),
  CONSTRAINT fk_oq_service FOREIGN KEY (service_code) REFERENCES services(service_code),
  CONSTRAINT ck_oq_qty     CHECK (qty > 0),
  CONSTRAINT ck_oq_price   CHECK (unit_price_charged >= 0)
) ENGINE=InnoDB;

CREATE TABLE claim_stubs (
  stub_no      INT AUTO_INCREMENT PRIMARY KEY,
  order_no     INT NOT NULL,
  issued_date  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_stub_order UNIQUE (order_no),
  CONSTRAINT fk_stub_order FOREIGN KEY (order_no) REFERENCES orders(order_no)
) ENGINE=InnoDB;

CREATE TABLE payment (
  payment_id    INT AUTO_INCREMENT PRIMARY KEY,
  order_no      INT NOT NULL,
  receipt_no    VARCHAR(30) NOT NULL,
  payment_date  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  amount_paid   DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_payment_order   FOREIGN KEY (order_no) REFERENCES orders(order_no),
  CONSTRAINT uq_payment_receipt UNIQUE (receipt_no),
  CONSTRAINT ck_payment_amount  CHECK (amount_paid > 0)
) ENGINE=InnoDB;

CREATE TABLE riders (
  rider_id              INT AUTO_INCREMENT PRIMARY KEY,
  rider_name            VARCHAR(100) NOT NULL,
  vehicle               VARCHAR(50)  NOT NULL,
  rider_contact_number  VARCHAR(20)  NOT NULL
) ENGINE=InnoDB;

CREATE TABLE delivery (
  delivery_id      INT AUTO_INCREMENT PRIMARY KEY,
  rider_id         INT NOT NULL,
  order_no         INT NOT NULL,
  delivery_status  VARCHAR(30) NOT NULL DEFAULT 'Dispatched',
  CONSTRAINT fk_delivery_rider  FOREIGN KEY (rider_id) REFERENCES riders(rider_id),
  CONSTRAINT uq_delivery_order  UNIQUE (order_no),
  CONSTRAINT fk_delivery_order  FOREIGN KEY (order_no) REFERENCES orders(order_no),
  CONSTRAINT ck_delivery_status CHECK (delivery_status IN ('Dispatched','Delivered','Failed'))
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 2. VIEWS
-- ---------------------------------------------------------------------

-- Computed per-order summary (totals, balances, payment status, daily queue #, and rider info)
CREATE ALGORITHM=TEMPTABLE VIEW v_order_summary AS
SELECT
  o.order_no,
  DATE(o.order_date) AS queue_date,
  ROW_NUMBER() OVER (PARTITION BY DATE(o.order_date) ORDER BY o.order_date, o.order_no) AS queue_no,
  o.order_date,
  o.order_type,
  o.order_status,
  o.customer_id,
  c.full_name AS customer_name,
  c.contact_number,
  c.street,
  c.is_registered,
  z.barangay,
  COALESCE(i.item_count, 0)  AS item_count,
  COALESCE(i.items_total, 0) AS items_total,
  o.delivery_fee_charged,
  COALESCE(i.items_total, 0) + o.delivery_fee_charged AS order_total,
  COALESCE(p.total_paid, 0)  AS total_paid,
  GREATEST(COALESCE(i.items_total, 0) + o.delivery_fee_charged - COALESCE(p.total_paid, 0), 0) AS balance,
  CASE
    WHEN COALESCE(p.total_paid, 0) = 0 THEN 'Unpaid'
    WHEN COALESCE(p.total_paid, 0) >= COALESCE(i.items_total, 0) + o.delivery_fee_charged THEN 'Paid'
    ELSE 'Partial'
  END AS payment_status,
  cs.stub_no,
  d.delivery_id,
  d.rider_id,
  r.rider_name,
  r.vehicle AS rider_vehicle,
  r.rider_contact_number,
  d.delivery_status
FROM orders o
JOIN customers c           ON c.customer_id = o.customer_id
LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id
LEFT JOIN (
  SELECT order_no, SUM(qty) AS item_count, SUM(qty * unit_price_charged) AS items_total
  FROM order_quantity
  GROUP BY order_no
) i ON i.order_no = o.order_no
LEFT JOIN (
  SELECT order_no, SUM(amount_paid) AS total_paid
  FROM payment
  GROUP BY order_no
) p ON p.order_no = o.order_no
LEFT JOIN claim_stubs cs   ON cs.order_no = o.order_no
LEFT JOIN delivery d       ON d.order_no = o.order_no
LEFT JOIN riders r         ON r.rider_id = d.rider_id;

-- Daily sales report (total payments collected per day)
CREATE VIEW v_daily_sales AS
SELECT DATE(payment_date) AS sales_date,
       COUNT(*)           AS payments_count,
       SUM(amount_paid)   AS total_collected
FROM payment
GROUP BY DATE(payment_date);

-- ---------------------------------------------------------------------
-- 3. TRIGGERS and STORED PROCEDURES
-- ---------------------------------------------------------------------
DELIMITER $$

-- 3.1 CUSTOMERS --------------------------------------------------------
-- Protect the built-in Walk-in Customer (customer_id = 9) from deletion/rename
CREATE TRIGGER trg_customers_bu BEFORE UPDATE ON customers
FOR EACH ROW
BEGIN
  IF OLD.customer_id = 9 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The built-in Walk-in Customer cannot be modified.';
  END IF;
END$$

CREATE TRIGGER trg_customers_bd BEFORE DELETE ON customers
FOR EACH ROW
BEGIN
  IF OLD.customer_id = 9 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The built-in Walk-in Customer cannot be deleted.';
  END IF;
END$$

-- 3.2 ORDERS -----------------------------------------------------------
-- Validates delivery customer address & snapshots barangay delivery fee
CREATE TRIGGER trg_orders_bi BEFORE INSERT ON orders
FOR EACH ROW
BEGIN
  DECLARE v_contact VARCHAR(20);
  DECLARE v_street  VARCHAR(100);
  DECLARE v_zone    INT;
  DECLARE v_fee     DECIMAL(10,2);

  SELECT contact_number, street, zone_id
    INTO v_contact, v_street, v_zone
    FROM customers WHERE customer_id = NEW.customer_id;

  IF NEW.order_type = 'Delivery' THEN
    IF v_contact IS NULL OR v_contact = '' OR v_street IS NULL OR v_street = '' OR v_zone IS NULL THEN
      SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Delivery orders need the customer''s contact number, street and barangay.';
    END IF;
    SELECT delivery_fee INTO v_fee FROM delivery_zones WHERE zone_id = v_zone;
    SET NEW.delivery_fee_charged = v_fee;
  ELSE
    SET NEW.delivery_fee_charged = 0.00;
  END IF;

  IF NEW.order_date IS NULL THEN
    SET NEW.order_date = NOW();
  END IF;
END$$

-- Every new order automatically gets its 1:1 claim stub
CREATE TRIGGER trg_orders_ai AFTER INSERT ON orders
FOR EACH ROW
BEGIN
  INSERT INTO claim_stubs (order_no, issued_date) VALUES (NEW.order_no, NEW.order_date);
END$$

CREATE TRIGGER trg_orders_bu BEFORE UPDATE ON orders
FOR EACH ROW
BEGIN
  DECLARE v_contact VARCHAR(20);
  DECLARE v_street  VARCHAR(100);
  DECLARE v_zone    INT;
  DECLARE v_fee     DECIMAL(10,2);

  IF NEW.order_type <> OLD.order_type THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order type cannot be changed. Create a new order instead.';
  END IF;

  IF NEW.customer_id <> OLD.customer_id THEN
    SELECT contact_number, street, zone_id INTO v_contact, v_street, v_zone
      FROM customers WHERE customer_id = NEW.customer_id;
    IF NEW.order_type = 'Delivery' THEN
      IF v_contact IS NULL OR v_contact = '' OR v_street IS NULL OR v_street = '' OR v_zone IS NULL THEN
        SIGNAL SQLSTATE '45000'
          SET MESSAGE_TEXT = 'Delivery orders need the customer''s contact number, street and barangay.';
      END IF;
      SELECT delivery_fee INTO v_fee FROM delivery_zones WHERE zone_id = v_zone;
      SET NEW.delivery_fee_charged = v_fee;
    END IF;
  END IF;
END$$

-- 3.3 ORDER_QUANTITY ---------------------------------------------------
-- Snapshots unit_price from SERVICES at the time of ordering (Business Rule 5)
CREATE TRIGGER trg_oq_bi BEFORE INSERT ON order_quantity
FOR EACH ROW
BEGIN
  DECLARE v_price  DECIMAL(10,2);
  DECLARE v_status VARCHAR(30);

  SELECT unit_price INTO v_price
    FROM services WHERE service_code = NEW.service_code;
  IF v_price IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Service code does not exist.';
  END IF;

  SELECT order_status INTO v_status FROM orders WHERE order_no = NEW.order_no;
  IF v_status NOT IN ('Received','Preparing') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Items can only be added while the order is Received or Preparing.';
  END IF;

  SET NEW.unit_price_charged = v_price;
END$$

CREATE TRIGGER trg_oq_bu BEFORE UPDATE ON order_quantity
FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(30);
  SELECT order_status INTO v_status FROM orders WHERE order_no = OLD.order_no;
  IF v_status NOT IN ('Received','Preparing') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Items can only be changed while the order is Received or Preparing.';
  END IF;
  SET NEW.unit_price_charged = OLD.unit_price_charged;
END$$

CREATE TRIGGER trg_oq_bd BEFORE DELETE ON order_quantity
FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(30);
  DECLARE v_left   INT;

  SELECT order_status INTO v_status FROM orders WHERE order_no = OLD.order_no;
  IF v_status NOT IN ('Received','Preparing') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Items can only be removed while the order is Received or Preparing.';
  END IF;

  -- Business Rule 3: an order must always keep at least one item
  SELECT COUNT(*) INTO v_left
    FROM order_quantity
   WHERE order_no = OLD.order_no AND service_code <> OLD.service_code;
  IF v_left = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An order must contain at least one item.';
  END IF;
END$$

-- 3.4 PAYMENT ----------------------------------------------------------
-- Rejects payments for missing/cancelled orders and overpayments
CREATE TRIGGER trg_payment_bi BEFORE INSERT ON payment
FOR EACH ROW
BEGIN
  DECLARE v_total  DECIMAL(10,2);
  DECLARE v_paid   DECIMAL(10,2);
  DECLARE v_status VARCHAR(30);

  SELECT order_total, total_paid, order_status
    INTO v_total, v_paid, v_status
    FROM v_order_summary WHERE order_no = NEW.order_no;

  IF v_total IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order does not exist.';
  END IF;
  IF v_status = 'Cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments cannot be recorded for a cancelled order.';
  END IF;
  IF NEW.amount_paid > (v_total - v_paid) + 0.001 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment is more than the remaining balance.';
  END IF;
END$$

-- Records a payment and generates a sequential receipt number (RCPT-YYYY-NNNN)
CREATE PROCEDURE sp_record_payment(
  IN  p_order_no   INT,
  IN  p_amount     DECIMAL(10,2),
  OUT p_receipt_no VARCHAR(30))
BEGIN
  DECLARE v_year INT;
  DECLARE v_seq  INT;

  IF p_amount IS NULL OR p_amount <= 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment amount must be greater than zero.';
  END IF;

  SET v_year = YEAR(NOW());
  SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(receipt_no, '-', -1) AS UNSIGNED)), 0) + 1
    INTO v_seq
    FROM payment
   WHERE receipt_no LIKE CONCAT('RCPT-', v_year, '-%')
     FOR UPDATE;

  SET p_receipt_no = CONCAT('RCPT-', v_year, '-', LPAD(v_seq, 4, '0'));

  INSERT INTO payment (order_no, receipt_no, amount_paid)
  VALUES (p_order_no, p_receipt_no, p_amount);
END$$

-- 3.5 DELIVERY ---------------------------------------------------------
CREATE TRIGGER trg_delivery_bi BEFORE INSERT ON delivery
FOR EACH ROW
BEGIN
  DECLARE v_type   VARCHAR(20);
  DECLARE v_status VARCHAR(30);

  SELECT order_type, order_status INTO v_type, v_status
    FROM orders WHERE order_no = NEW.order_no;

  IF v_type <> 'Delivery' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only Delivery orders can be dispatched.';
  END IF;
  IF v_status IN ('Cancelled','Delivered') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This order can no longer be dispatched.';
  END IF;
END$$

CREATE TRIGGER trg_delivery_ai AFTER INSERT ON delivery
FOR EACH ROW
BEGIN
  UPDATE orders SET order_status = CASE NEW.delivery_status
      WHEN 'Dispatched' THEN 'Out for Delivery'
      WHEN 'Delivered'  THEN 'Delivered'
      ELSE 'Delivery Unsuccessful' END
   WHERE order_no = NEW.order_no;
END$$

CREATE TRIGGER trg_delivery_bu BEFORE UPDATE ON delivery
FOR EACH ROW
BEGIN
  DECLARE v_ostatus VARCHAR(30);
  SELECT order_status INTO v_ostatus FROM orders WHERE order_no = OLD.order_no;

  IF OLD.delivery_status = 'Delivered' AND NEW.delivery_status <> 'Delivered' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A completed delivery cannot be changed.';
  END IF;
  IF v_ostatus = 'Cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A cancelled order cannot be dispatched.';
  END IF;
END$$

CREATE TRIGGER trg_delivery_au AFTER UPDATE ON delivery
FOR EACH ROW
BEGIN
  IF NEW.delivery_status <> OLD.delivery_status THEN
    UPDATE orders SET order_status = CASE NEW.delivery_status
        WHEN 'Dispatched' THEN 'Out for Delivery'
        WHEN 'Delivered'  THEN 'Delivered'
        ELSE 'Delivery Unsuccessful' END
     WHERE order_no = NEW.order_no;
  END IF;
END$$

-- 3.6 AUDIT PROTECTION FOR PERMANENT TRANSACTION RECORDS ---------------
CREATE TRIGGER trg_orders_bd   BEFORE DELETE ON orders      FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Orders are permanent records. Mark the order as Cancelled instead.'$$
CREATE TRIGGER trg_payment_bd  BEFORE DELETE ON payment     FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments are permanent records and cannot be deleted.'$$
CREATE TRIGGER trg_stubs_bd    BEFORE DELETE ON claim_stubs FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Claim stubs are permanent records and cannot be deleted.'$$
CREATE TRIGGER trg_delivery_bd BEFORE DELETE ON delivery    FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Delivery records are permanent and cannot be deleted.'$$

DELIMITER ;

-- ---------------------------------------------------------------------
-- 4. SAMPLE DATA
-- ---------------------------------------------------------------------

INSERT INTO delivery_zones (zone_id, barangay, delivery_fee) VALUES
 (1,'Rawis',20.00),(2,'Bitano',20.00),(3,'Imalnod',30.00),
 (4,'Taysan',30.00),(5,'Homapon',25.00),(6,'Bogtong',25.00);

INSERT INTO customers (customer_id, full_name, contact_number, street, zone_id, is_registered) VALUES
 (1,'Maria Teresa Belmonte','09171234501','Purok 3, Rizal St.',1,1),
 (2,'Jose Antonio Ramirez','09281234502','Purok 1, Mabini St.',2,1),
 (3,'Liza Marie Gonzales','09391234503','Purok 5, Magallanes St.',3,1),
 (4,'Ramon Aquino','09171234504','Purok 2, Aquino Subd.',4,1),
 (5,'Cristina Mendoza','09501234505','Purok 4, Homapon Rd.',5,1),
 (6,'Dennis Villanueva','09181234506','Purok 6, Bogtong Rd.',6,1),
 (7,'Rosalie Bernal','09981234507','Purok 2, Rizal St.',1,1),
 (8,'Angelo Fernandez','09451234508','Purok 3, Bitano Rd.',2,1),
 (9,'Walk-in Customer',NULL,NULL,NULL,1),
 (10,'Carlo Magno','09271234509',NULL,NULL,0);

INSERT INTO services (service_code, service_name, container_type, service_type, unit_price) VALUES
 ('SLM-RF','Slim Gallon Refill','Slim','Refill Only',25.00),
 ('RND-RF','Round Gallon Refill','Round','Refill Only',25.00),
 ('BTL-RF','Small Bottle Refill (1 L)','Small Bottle','Refill Only',5.00),
 ('SLM-CON','Empty Slim Gallon','Slim','Buy Container',180.00),
 ('SLM-NEW','Slim Gallon with Water (New Container)','Slim','Refill + New Container',225.00),
 ('RND-NEW','Round Gallon with Water (New Container)','Round','Refill + New Container',200.00);

INSERT INTO riders (rider_id, rider_name, vehicle, rider_contact_number) VALUES
 (1,'Marco Villanueva','Tricycle (Sidecar)','09171112201'),
 (2,'Jomar Bongalon','Kolong-Kolong 150cc','09281112202'),
 (3,'Noel Serrano','Multicab Van','09391112203'),
 (4,'Arnel Pineda','Motorcycle w/ Rack','09501112204');

-- Past orders (Nov 10-12) --------------------------------------------------
INSERT INTO orders (order_no, customer_id, order_type, order_date) VALUES
 (1001,1,'Delivery','2026-11-10 08:15:00'),
 (1002,2,'Walk-in', '2026-11-10 09:40:00'),
 (1003,3,'Delivery','2026-11-10 14:05:00'),
 (1004,4,'Walk-in', '2026-11-11 08:30:00'),
 (1005,5,'Delivery','2026-11-11 10:20:00'),
 (1006,6,'Delivery','2026-11-11 15:45:00'),
 (1007,7,'Walk-in', '2026-11-12 07:50:00'),
 (1008,8,'Delivery','2026-11-12 11:10:00');

-- Today's orders (1010 = one-time customer Carlo Magno; 1012 = anonymous Walk-in)
INSERT INTO orders (order_no, customer_id, order_type, order_date) VALUES
 (1009,3, 'Delivery', NOW() - INTERVAL 90 MINUTE),
 (1010,10,'Walk-in',  NOW() - INTERVAL 60 MINUTE),
 (1011,6, 'Delivery', NOW() - INTERVAL 25 MINUTE),
 (1012,9, 'Walk-in',  NOW() - INTERVAL 5 MINUTE);

INSERT INTO order_quantity (order_no, service_code, qty, unit_price_charged) VALUES
 (1001,'SLM-RF',4,0),
 (1002,'RND-RF',2,0),(1002,'BTL-RF',3,0),
 (1003,'SLM-NEW',1,0),(1003,'SLM-RF',2,0),
 (1004,'RND-NEW',1,0),
 (1005,'RND-RF',5,0),
 (1006,'SLM-RF',3,0),(1006,'BTL-RF',2,0),
 (1007,'SLM-RF',2,0),
 (1008,'SLM-RF',6,0),(1008,'RND-NEW',1,0),
 (1009,'SLM-RF',3,0),(1009,'RND-RF',1,0),
 (1010,'SLM-RF',2,0),
 (1011,'SLM-NEW',1,0),
 (1012,'BTL-RF',4,0),(1012,'RND-RF',1,0);

INSERT INTO payment (order_no, receipt_no, payment_date, amount_paid) VALUES
 (1001,'RCPT-2026-0001','2026-11-10 09:05:00',100.00),
 (1002,'RCPT-2026-0002','2026-11-10 09:50:00', 65.00),
 (1003,'RCPT-2026-0003','2026-11-10 14:10:00',275.00),
 (1004,'RCPT-2026-0004','2026-11-11 08:40:00',200.00),
 (1005,'RCPT-2026-0005','2026-11-11 11:00:00',125.00),
 (1006,'RCPT-2026-0006','2026-11-11 15:50:00', 95.00),
 (1007,'RCPT-2026-0007','2026-11-12 08:00:00', 50.00),
 (1008,'RCPT-2026-0008','2026-11-12 11:15:00',350.00),
 (1010,'RCPT-2026-0009', NOW() - INTERVAL 58 MINUTE, 50.00),
 (1012,'RCPT-2026-0010', NOW() - INTERVAL 4 MINUTE,  25.00);

-- Deliveries (triggers automatically synchronize orders.order_status) ------
INSERT INTO delivery (rider_id, order_no, delivery_status) VALUES
 (1,1001,'Delivered'),
 (2,1003,'Delivered'),
 (1,1005,'Delivered'),
 (3,1006,'Delivered'),
 (2,1008,'Delivered'),
 (1,1009,'Dispatched');

-- Final statuses -----------------------------------------------------------
UPDATE orders SET order_status='Released'        WHERE order_no IN (1002,1004,1007);
UPDATE orders SET order_status='Preparing'       WHERE order_no = 1010;
UPDATE orders SET order_status='To be Delivered' WHERE order_no = 1011;
-- 1009 is 'Out for Delivery' (set by delivery trigger), 1012 stays 'Received'

UPDATE claim_stubs cs JOIN orders o ON o.order_no = cs.order_no
   SET cs.issued_date = o.order_date + INTERVAL 5 MINUTE
 WHERE cs.order_no <= 1008;
