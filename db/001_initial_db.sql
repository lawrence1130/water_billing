-- =====================================================================
--  WATER UTILITY DB : PROCEDURAL SQL (MySQL 8.0.16+ / InnoDB)
--  Run top to bottom on a fresh database, one step at a time.
-- =====================================================================


-- =====================================================================
-- STEP 1: CREATE THE TABLES
-- (same schema as 001_initial_db.sql, plus one new table: audit_log,
--  which the triggers in Step 7 write to)
-- =====================================================================
CREATE DATABASE IF NOT EXISTS water_utility_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE water_utility_db;

CREATE TABLE IF NOT EXISTS users (
    user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    role          ENUM('Admin', 'Meter Reader', 'Cashier') NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
    account_no    VARCHAR(20)  NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (account_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_connections (
    meter_no        VARCHAR(20)  NOT NULL,
    account_no      VARCHAR(20)  NOT NULL,
    service_address VARCHAR(150) NOT NULL,
    PRIMARY KEY (meter_no),
    KEY idx_sc_account (account_no),
    CONSTRAINT fk_sc_customer
        FOREIGN KEY (account_no) REFERENCES customers (account_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS meter_readings (
    reading_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_no         VARCHAR(20)  NOT NULL,
    billing_month    CHAR(7)      NOT NULL,
    previous_reading INT          NOT NULL DEFAULT 0,
    current_reading  INT          NOT NULL,
    PRIMARY KEY (reading_id),
    UNIQUE KEY uq_reading_meter_month (meter_no, billing_month),
    CONSTRAINT fk_reading_meter
        FOREIGN KEY (meter_no) REFERENCES service_connections (meter_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bills (
    bill_no     VARCHAR(30)   NOT NULL,
    reading_id  INT UNSIGNED  NOT NULL,
    rate_per_m3 DECIMAL(10,2) NOT NULL,
    amount_due  DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (bill_no),
    UNIQUE KEY uq_bill_reading (reading_id),
    CONSTRAINT fk_bill_reading
        FOREIGN KEY (reading_id) REFERENCES meter_readings (reading_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
    payment_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    receipt_no     VARCHAR(20)   NOT NULL,
    bill_no        VARCHAR(30)   NOT NULL,
    payment_amount DECIMAL(12,2) NOT NULL,
    paid_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uq_payment_receipt (receipt_no),
    KEY idx_payment_bill (bill_no),
    CONSTRAINT fk_payment_bill
        FOREIGN KEY (bill_no) REFERENCES bills (bill_no),
    CONSTRAINT chk_payment_positive CHECK (payment_amount > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS meter_exceptions (
    exception_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_no         VARCHAR(20)  NOT NULL,
    billing_month    CHAR(7)      NOT NULL,
    previous_reading INT          NOT NULL,
    current_reading  INT          NOT NULL,
    anomaly_type     VARCHAR(50)  NOT NULL,
    resolved_status  VARCHAR(50)  NOT NULL DEFAULT 'Pending',
    flagged_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (exception_id),
    KEY idx_exc_meter (meter_no)
) ENGINE=InnoDB;

-- NEW: written to automatically by the triggers (Step 7)
CREATE TABLE IF NOT EXISTS audit_log (
    audit_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    table_name VARCHAR(50)  NOT NULL,
    action     VARCHAR(20)  NOT NULL,
    record_ref VARCHAR(50)  NOT NULL,
    details    VARCHAR(255) NULL,
    logged_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id)
) ENGINE=InnoDB;


-- =====================================================================
-- STEP 2: KNOW THE STARTING VALUES
-- Seed data so every later step has something to work on.
-- Rate used throughout: 22.50 per m3.
-- =====================================================================

-- Demo staff accounts (password for all: "password")
INSERT IGNORE INTO users (username, password_hash, full_name, role) VALUES
('admin',    '$2y$10$xTHRxbLSVqK6HnGiVlLJ2u98.iwdXTiZzhb2L5K/cL8chNdk8qNaq', 'System Administrator', 'Admin'),
('reader1',  '$2y$10$xTHRxbLSVqK6HnGiVlLJ2u98.iwdXTiZzhb2L5K/cL8chNdk8qNaq', 'Meter Reader One',    'Meter Reader'),
('cashier1', '$2y$10$xTHRxbLSVqK6HnGiVlLJ2u98.iwdXTiZzhb2L5K/cL8chNdk8qNaq', 'Cashier One',         'Cashier');

INSERT IGNORE INTO customers (account_no, customer_name) VALUES
('ACC-001', 'Maria Santos'),
('ACC-002', 'Juan Dela Cruz'),
('ACC-003', 'Ana Reyes');

-- ACC-002 has two meters (BR2)
INSERT IGNORE INTO service_connections (meter_no, account_no, service_address) VALUES
('M-1001', 'ACC-001', '12 Mabini St, Quezon City'),
('M-1002', 'ACC-002', '45 Rizal Ave, Quezon City'),
('M-1003', 'ACC-002', '45-B Rizal Ave, Quezon City'),
('M-1004', 'ACC-003', '8 Bonifacio Rd, Quezon City');

INSERT IGNORE INTO meter_readings (meter_no, billing_month, previous_reading, current_reading) VALUES
('M-1001', '2026-09',  0, 12),
('M-1001', '2026-10', 12, 25),
('M-1001', '2026-11', 25, 38),
('M-1002', '2026-11',  0, 20),
('M-1003', '2026-11',  0, 15),
('M-1004', '2026-11',  0,  9);

-- Bill only M-1001's Sep and Oct readings now.
-- The rest are left unbilled on purpose, for Steps 3 and 5 to handle.
INSERT IGNORE INTO bills (bill_no, reading_id, rate_per_m3, amount_due)
SELECT CONCAT('B-', REPLACE(billing_month, '-', ''), '-', REPLACE(meter_no, '-', '')),
       reading_id,
       22.50,
       (current_reading - previous_reading) * 22.50
FROM meter_readings
WHERE meter_no = 'M-1001' AND billing_month IN ('2026-09', '2026-10');

-- Sep bill (270.00): partial payment. Oct bill (292.50): paid in full.
INSERT IGNORE INTO payments (receipt_no, bill_no, payment_amount) VALUES
('OR-2026-0001', 'B-202609-M1001', 100.00),
('OR-2026-0002', 'B-202610-M1001', 292.50);

-- Check the starting values
SELECT * FROM customers;
SELECT * FROM service_connections;
SELECT * FROM meter_readings ORDER BY meter_no, billing_month;
SELECT * FROM bills;
SELECT * FROM payments;


-- =====================================================================
-- STEP 3: STORED PROCEDURE
-- A named block of SQL you CALL with parameters.
-- =====================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_generate_bill$$
CREATE PROCEDURE sp_generate_bill(
    IN p_reading_id INT UNSIGNED,
    IN p_rate       DECIMAL(10,2)
)
BEGIN
    DECLARE v_meter  VARCHAR(20);
    DECLARE v_month  CHAR(7);
    DECLARE v_usage  INT;
    DECLARE v_bill   VARCHAR(30);

    SELECT meter_no, billing_month, current_reading - previous_reading
      INTO v_meter, v_month, v_usage
      FROM meter_readings
     WHERE reading_id = p_reading_id;

    SET v_bill = CONCAT('B-', REPLACE(v_month, '-', ''), '-', REPLACE(v_meter, '-', ''));

    INSERT INTO bills (bill_no, reading_id, rate_per_m3, amount_due)
    VALUES (v_bill, p_reading_id, p_rate, v_usage * p_rate);

    SELECT v_bill AS bill_no, v_usage AS cubic_meters, v_usage * p_rate AS amount_due;
END$$

DROP PROCEDURE IF EXISTS sp_account_statement$$
CREATE PROCEDURE sp_account_statement(IN p_account_no VARCHAR(20))
BEGIN
    SELECT c.customer_name,
           sc.meter_no,
           r.billing_month,
           b.bill_no,
           b.amount_due,
           COALESCE(SUM(p.payment_amount), 0) AS total_paid
      FROM customers c
      JOIN service_connections sc ON sc.account_no = c.account_no
      JOIN meter_readings r       ON r.meter_no    = sc.meter_no
      JOIN bills b                ON b.reading_id  = r.reading_id
      LEFT JOIN payments p        ON p.bill_no     = b.bill_no
     WHERE c.account_no = p_account_no
     GROUP BY c.customer_name, sc.meter_no, r.billing_month, b.bill_no, b.amount_due
     ORDER BY r.billing_month, sc.meter_no;
END$$

DELIMITER ;

-- Demo: bill M-1001's November reading, then view the account
CALL sp_generate_bill(
    (SELECT reading_id FROM meter_readings
      WHERE meter_no = 'M-1001' AND billing_month = '2026-11'),
    22.50);

CALL sp_account_statement('ACC-001');


-- =====================================================================
-- STEP 4: PROCEDURAL IF (make a decision)
-- sp_record_reading decides what to do with a new reading:
--   * reading lower than previous      -> flag as exception
--   * usage > 3x the meter's average   -> flag as possible leak
--   * otherwise                        -> accept into meter_readings
-- =====================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_record_reading$$
CREATE PROCEDURE sp_record_reading(
    IN p_meter_no VARCHAR(20),
    IN p_month    CHAR(7),
    IN p_current  INT
)
BEGIN
    DECLARE v_prev  INT DEFAULT 0;
    DECLARE v_usage INT;
    DECLARE v_avg   DECIMAL(10,2);

    -- guard clauses
    IF NOT EXISTS (SELECT 1 FROM service_connections WHERE meter_no = p_meter_no) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown meter number';
    END IF;

    IF EXISTS (SELECT 1 FROM meter_readings
                WHERE meter_no = p_meter_no AND billing_month = p_month) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A reading for this meter and month already exists (BR3)';
    END IF;

    -- previous reading = latest earlier reading, or 0 for a new meter
    SET v_prev = COALESCE((SELECT current_reading
                             FROM meter_readings
                            WHERE meter_no = p_meter_no AND billing_month < p_month
                            ORDER BY billing_month DESC
                            LIMIT 1), 0);
    SET v_usage = p_current - v_prev;

    SET v_avg = (SELECT AVG(current_reading - previous_reading)
                   FROM meter_readings
                  WHERE meter_no = p_meter_no);

    -- the decision
    IF p_current < v_prev THEN
        INSERT INTO meter_exceptions
            (meter_no, billing_month, previous_reading, current_reading, anomaly_type)
        VALUES (p_meter_no, p_month, v_prev, p_current, 'Lower than previous reading');
        SELECT 'FLAGGED: reading is lower than previous' AS result;

    ELSEIF v_avg IS NOT NULL AND v_avg > 0 AND v_usage > v_avg * 3 THEN
        INSERT INTO meter_exceptions
            (meter_no, billing_month, previous_reading, current_reading, anomaly_type)
        VALUES (p_meter_no, p_month, v_prev, p_current, 'Possible leak (high usage)');
        SELECT 'FLAGGED: usage is over 3x the meter average' AS result;

    ELSE
        INSERT INTO meter_readings (meter_no, billing_month, previous_reading, current_reading)
        VALUES (p_meter_no, p_month, v_prev, p_current);
        SELECT 'ACCEPTED' AS result, v_usage AS cubic_meters;
    END IF;
END$$

DELIMITER ;

-- Demo: one reading per branch
CALL sp_record_reading('M-1002', '2026-12', 38);    -- normal   -> ACCEPTED
CALL sp_record_reading('M-1003', '2026-12', 10);    -- lower    -> FLAGGED
CALL sp_record_reading('M-1004', '2026-12', 200);   -- huge     -> FLAGGED (leak)

SELECT * FROM meter_exceptions;


-- =====================================================================
-- STEP 5: PROCEDURAL WHILE (repeat an action)
-- sp_bill_all_unbilled finds the next reading with no bill and bills it,
-- repeating until none are left.
-- =====================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_bill_all_unbilled$$
CREATE PROCEDURE sp_bill_all_unbilled(IN p_rate DECIMAL(10,2))
BEGIN
    DECLARE v_id    INT UNSIGNED DEFAULT 0;
    DECLARE v_count INT DEFAULT 0;

    -- first unbilled reading
    SET v_id = (SELECT MIN(r.reading_id)
                  FROM meter_readings r
                  LEFT JOIN bills b ON b.reading_id = r.reading_id
                 WHERE b.bill_no IS NULL);

    WHILE v_id IS NOT NULL DO
        CALL sp_generate_bill(v_id, p_rate);
        SET v_count = v_count + 1;

        -- next unbilled reading after this one (NULL ends the loop)
        SET v_id = (SELECT MIN(r.reading_id)
                      FROM meter_readings r
                      LEFT JOIN bills b ON b.reading_id = r.reading_id
                     WHERE b.bill_no IS NULL
                       AND r.reading_id > v_id);
    END WHILE;

    SELECT v_count AS bills_generated;
END$$

DELIMITER ;

-- Demo: bills M-1002 (Nov + Dec), M-1003 (Nov), M-1004 (Nov)
CALL sp_bill_all_unbilled(22.50);

SELECT * FROM bills ORDER BY bill_no;


-- =====================================================================
-- STEP 6: DEMO 2 - STATUS FUNCTION
-- The "stock-status" idea, adapted to this database: instead of stock
-- level, we derive a bill's payment status (Unpaid / Partially Paid / Paid).
-- A function RETURNS a value, so it can be used inside a SELECT.
-- =====================================================================
DELIMITER $$

DROP FUNCTION IF EXISTS fn_bill_balance$$
CREATE FUNCTION fn_bill_balance(p_bill_no VARCHAR(30))
RETURNS DECIMAL(12,2)
READS SQL DATA
BEGIN
    DECLARE v_due  DECIMAL(12,2);
    DECLARE v_paid DECIMAL(12,2);

    SET v_due = (SELECT amount_due FROM bills WHERE bill_no = p_bill_no);
    IF v_due IS NULL THEN
        RETURN NULL;                      -- bill does not exist
    END IF;

    SET v_paid = (SELECT COALESCE(SUM(payment_amount), 0)
                    FROM payments WHERE bill_no = p_bill_no);
    RETURN v_due - v_paid;
END$$

DROP FUNCTION IF EXISTS fn_bill_status$$
CREATE FUNCTION fn_bill_status(p_bill_no VARCHAR(30))
RETURNS VARCHAR(20)
READS SQL DATA
BEGIN
    DECLARE v_due DECIMAL(12,2);
    DECLARE v_bal DECIMAL(12,2);

    SET v_due = (SELECT amount_due FROM bills WHERE bill_no = p_bill_no);
    SET v_bal = fn_bill_balance(p_bill_no);

    IF v_bal IS NULL THEN
        RETURN 'Unknown bill';
    ELSEIF v_bal <= 0 THEN
        RETURN 'Paid';
    ELSEIF v_bal < v_due THEN
        RETURN 'Partially Paid';
    ELSE
        RETURN 'Unpaid';
    END IF;
END$$

DELIMITER ;

-- Demo: use the functions like built-in ones
SELECT bill_no,
       amount_due,
       fn_bill_balance(bill_no) AS balance,
       fn_bill_status(bill_no)  AS status
FROM bills
ORDER BY bill_no;

SELECT fn_bill_status('NO-SUCH-BILL') AS status;   -- Unknown bill


-- =====================================================================
-- STEP 7: TRIGGERS (SQL that runs automatically)
--   1. trg_readings_bi    BEFORE INSERT readings  -> auto-fill previous reading
--   2. trg_payments_bi    BEFORE INSERT payments  -> block overpayment
--   3. trg_payments_ai    AFTER  INSERT payments  -> write to audit_log
--   4. trg_bills_ai       AFTER  INSERT bills     -> write to audit_log
--   5. trg_exceptions_au  AFTER  UPDATE exceptions-> log status changes
-- =====================================================================
DELIMITER $$

DROP TRIGGER IF EXISTS trg_readings_bi$$
CREATE TRIGGER trg_readings_bi
BEFORE INSERT ON meter_readings
FOR EACH ROW
BEGIN
    -- if the caller left previous_reading at 0, look up the real one
    IF NEW.previous_reading = 0 THEN
        SET NEW.previous_reading = COALESCE(
            (SELECT current_reading
               FROM meter_readings
              WHERE meter_no = NEW.meter_no
                AND billing_month < NEW.billing_month
              ORDER BY billing_month DESC
              LIMIT 1), 0);
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_payments_bi$$
CREATE TRIGGER trg_payments_bi
BEFORE INSERT ON payments
FOR EACH ROW
BEGIN
    IF NEW.payment_amount > fn_bill_balance(NEW.bill_no) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Payment exceeds the outstanding balance of the bill';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_payments_ai$$
CREATE TRIGGER trg_payments_ai
AFTER INSERT ON payments
FOR EACH ROW
BEGIN
    INSERT INTO audit_log (table_name, action, record_ref, details)
    VALUES ('payments', 'INSERT', NEW.receipt_no,
            CONCAT('Paid ', NEW.payment_amount, ' on ', NEW.bill_no,
                   '. Balance now ', fn_bill_balance(NEW.bill_no)));
END$$

DROP TRIGGER IF EXISTS trg_bills_ai$$
CREATE TRIGGER trg_bills_ai
AFTER INSERT ON bills
FOR EACH ROW
BEGIN
    INSERT INTO audit_log (table_name, action, record_ref, details)
    VALUES ('bills', 'INSERT', NEW.bill_no,
            CONCAT('Bill created for ', NEW.amount_due, ' at rate ', NEW.rate_per_m3));
END$$

DROP TRIGGER IF EXISTS trg_exceptions_au$$
CREATE TRIGGER trg_exceptions_au
AFTER UPDATE ON meter_exceptions
FOR EACH ROW
BEGIN
    IF NEW.resolved_status <> OLD.resolved_status THEN
        INSERT INTO audit_log (table_name, action, record_ref, details)
        VALUES ('meter_exceptions', 'UPDATE', NEW.exception_id,
                CONCAT(NEW.meter_no, ': ', OLD.resolved_status, ' -> ', NEW.resolved_status));
    END IF;
END$$

DELIMITER ;

-- ---- Trigger samples ----

-- Sample 1: previous_reading is left as 0, trigger fills in 38 (the Nov reading)
INSERT INTO meter_readings (meter_no, billing_month, previous_reading, current_reading)
VALUES ('M-1001', '2026-12', 0, 52);
SELECT meter_no, billing_month, previous_reading, current_reading
  FROM meter_readings WHERE meter_no = 'M-1001' AND billing_month = '2026-12';

-- Sample 2: a valid partial payment -> allowed, and audit_log gets a row
INSERT INTO payments (receipt_no, bill_no, payment_amount)
VALUES ('OR-2026-0003', 'B-202609-M1001', 50.00);

-- Sample 3: bill creation is logged automatically
CALL sp_generate_bill(
    (SELECT reading_id FROM meter_readings
      WHERE meter_no = 'M-1001' AND billing_month = '2026-12'),
    22.50);

-- Sample 4: resolving an exception is logged automatically
UPDATE meter_exceptions
   SET resolved_status = 'Resolved'
 WHERE exception_id = 1;

SELECT * FROM audit_log ORDER BY audit_id;

-- Sample 5: overpayment is BLOCKED. This raises an error on purpose,
-- so run it by itself after everything above (it would stop a full script run).
-- INSERT INTO payments (receipt_no, bill_no, payment_amount)
-- VALUES ('OR-2026-0004', 'B-202609-M1001', 9999.00);
-- Expected: ERROR 1644 (45000): Payment exceeds the outstanding balance of the bill