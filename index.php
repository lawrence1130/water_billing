<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require 'db.php';

$role      = $_SESSION['role'];
$full_name = $_SESSION['full_name'];
$message   = '';
$error     = '';

// Default Municipal Water District standard rate per cubic meter
$default_rate = 25.00;

// Unified Admin Permission Code (matches frontend prompt)
$admin_secret_code = "Admin123";

// Helper Function: Automatically compute the next Official Receipt No. (e.g., OR-17)
function getNextReceiptNo(PDO $pdo): string {
    $stmt = $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(receipt_no, 4) AS UNSIGNED)), 10) + 1 FROM payments WHERE receipt_no LIKE 'OR-%'");
    $next_num = (int)$stmt->fetchColumn();
    return 'OR-' . $next_num;
}

// =========================================================================
// POST ACTION HANDLERS (Executed before SELECT queries so UI stays fresh)
// =========================================================================

// 1. Handle New Customer & Meter Service Connection Form (BR1 & BR2 - Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_connection') {
    if ($role === 'Admin') {
        $account_no      = trim($_POST['account_no'] ?? '');
        $customer_name   = trim($_POST['customer_name'] ?? '');
        $meter_no        = trim($_POST['meter_no'] ?? '');
        $service_address = trim($_POST['service_address'] ?? '');

        if (empty($account_no) || empty($customer_name) || empty($meter_no) || empty($service_address)) {
            $error = "All fields are required to add a meter connection.";
        } else {
            try {
                $pdo->beginTransaction();

                $stmtCheck = $pdo->prepare("SELECT account_no FROM customers WHERE account_no = ?");
                $stmtCheck->execute([$account_no]);
                if (!$stmtCheck->fetch()) {
                    $stmtCust = $pdo->prepare("INSERT INTO customers (account_no, customer_name) VALUES (?, ?)");
                    $stmtCust->execute([$account_no, $customer_name]);
                }

                $stmtConn = $pdo->prepare("INSERT INTO service_connections (meter_no, account_no, service_address) VALUES (?, ?, ?)");
                $stmtConn->execute([$meter_no, $account_no, $service_address]);

                $pdo->commit();
                $message = "New meter connection ($meter_no) at $service_address registered under Account $account_no ($customer_name).";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database Error (BR1/BR2): Meter No '$meter_no' is already registered to an existing connection.";
            }
        }
    } else {
        $error = "Unauthorized: Only Admins can register customers and meter connections.";
    }
}

// 2. Handle Meter Reading Submission with Automated Anomaly Detection & Rollover Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_reading') {
    if ($role === 'Meter Reader' || $role === 'Admin') {
        $meter_no      = trim($_POST['meter_no'] ?? '');
        $billing_month = trim($_POST['billing_month'] ?? '');
        $curr_reading  = (int)($_POST['current_reading'] ?? 0);
        $admin_code    = trim($_POST['admin_code'] ?? '');
        $override_type = trim($_POST['override_type'] ?? 'Automatic'); // e.g., Rollover, Replacement, or Manual

        // Fetch the latest reading from the database as the Previous Reading
        $stmtPrev = $pdo->prepare("SELECT COALESCE(MAX(current_reading), 0) FROM meter_readings WHERE meter_no = ?");
        $stmtPrev->execute([$meter_no]);
        $prev_reading = (int)$stmtPrev->fetchColumn();

        $consumption = $curr_reading - $prev_reading;
        $anomaly_detected = false;
        $anomaly_type = '';

        // AUTOMATED BACKEND EXCEPTION DETECTION LOGIC
        if ($consumption < 0) {
            $anomaly_detected = true;

            // Mathematical Heuristics for Anomaly Classification:
            // 1. Dial Rollover check: If a 4-digit dial rolls over from 9999 to 0015 (Diff is close to 10,000 or 100,000)
            // Assuming standard 5-digit counter (100,000 max) or 4-digit (10,000 max)
            $max_dial_limit = 10000; // Can be adjusted based on meter specs
            $adjusted_rollover_consumption = ($max_dial_limit - $prev_reading) + $curr_reading;

            if ($curr_reading < 500 && $adjusted_rollover_consumption < 2000) {
                $anomaly_type = 'Dial Rollover';
                $consumption = $adjusted_rollover_consumption; // Automatically apply rollover formula
            } 
            // 2. Meter Replacement check: If current reading drops very close to 0 (new meter baseline installed)
            elseif ($curr_reading <= 50) {
                $anomaly_type = 'Meter Replacement';
                $consumption = $curr_reading; // Isolate new meter baseline (starts counting from 0)
            } 
            // 3. Transcription Error / Unresolved Jam requiring Admin Audit
            else {
                $anomaly_type = 'Transcription Error';
            }
        }

        // If it's a severe transcription error, require Admin Code or route to audit queue
        if ($anomaly_detected && $anomaly_type === 'Transcription Error' && $admin_code !== $admin_secret_code) {
            try {
                // Automatically log to exception table for Admin Dashboard Audit
                $stmtEx = $pdo->prepare("INSERT INTO meter_exceptions (meter_no, billing_month, previous_reading, current_reading, anomaly_type) VALUES (?, ?, ?, ?, ?)");
                $stmtEx->execute([$meter_no, $billing_month, $prev_reading, $curr_reading, $anomaly_type]);
                
                $error = "Negative consumption exception flagged as 'Transcription Error'. Routed to Administrative Dashboard for audit.";
            } catch (PDOException $e) {
                $error = "Negative consumption exception flagged as 'Transcription Error', and could not be logged to audit queue.";
            }
        } else {
            try {
                $pdo->beginTransaction();

                // Insert Official Meter Reading
                $stmt1 = $pdo->prepare("INSERT INTO meter_readings (meter_no, billing_month, previous_reading, current_reading) VALUES (?, ?, ?, ?)");
                $stmt1->execute([$meter_no, $billing_month, $prev_reading, $curr_reading]);
                $reading_id = $pdo->lastInsertId();

                // Compute Bill Amount Due based on resolved consumption (clamped to >= 0 if manually overridden)
                $safe_consumption = max(0, $consumption);
                $amount_due = $safe_consumption * $default_rate;
                $bill_no    = 'B-' . str_replace('-', '', $billing_month) . '-' . $reading_id;

                $stmt2 = $pdo->prepare("INSERT INTO bills (bill_no, reading_id, rate_per_m3, amount_due) VALUES (?, ?, ?, ?)");
                $stmt2->execute([$bill_no, $reading_id, $default_rate, $amount_due]);

                $pdo->commit();
                $message = "Reading recorded for Meter $meter_no ($billing_month). Consumption: {$safe_consumption} m³" . ($anomaly_detected ? " [Adjusted via $anomaly_type logic]" : "");
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database Error: Meter $meter_no already has an official reading for $billing_month.";
            }
        }
    } else {
        $error = "Unauthorized role for recording meter readings.";
    }
}

// 3. Handle Partial or Full Payment Form (BR5 - Cashier & Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_payment') {
    if ($role === 'Cashier' || $role === 'Admin') {
        $bill_no = trim($_POST['bill_no'] ?? '');
        $amount  = (float)($_POST['payment_amount'] ?? 0);

        if ($amount <= 0) {
            $error = "Payment amount must be greater than zero.";
        } else {
            try {
                $receipt_no = getNextReceiptNo($pdo);

                $stmt = $pdo->prepare("INSERT INTO payments (receipt_no, bill_no, payment_amount) VALUES (?, ?, ?)");
                $stmt->execute([$receipt_no, $bill_no, $amount]);
                $message = "Official Receipt $receipt_no (₱" . number_format($amount, 2) . ") automatically generated and recorded for Bill $bill_no.";
            } catch (PDOException $e) {
                $error = "Database Error (BR5): Could not record payment for Bill $bill_no.";
            }
        }
    } else {
        $error = "Unauthorized role for recording payments.";
    }
}

// 4. Admin: Edit Official Meter Reading
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_reading') {
    if ($role === 'Admin') {
        $reading_id = (int)($_POST['reading_id'] ?? 0);
        $new_curr   = (int)($_POST['current_reading'] ?? 0);
        $admin_code = trim($_POST['admin_code'] ?? '');

        if ($admin_code !== $admin_secret_code) {
            $error = "Action Denied: Invalid Admin Permission Code.";
        } else {
            try {
                $pdo->beginTransaction();

                // Fetch existing reading details
                $stmtR = $pdo->prepare("SELECT meter_no, previous_reading FROM meter_readings WHERE reading_id = ?");
                $stmtR->execute([$reading_id]);
                $reading = $stmtR->fetch();

                if ($reading) {
                    $prev_reading = (int)$reading['previous_reading'];
                    $consumption  = max(0, $new_curr - $prev_reading);
                    $amount_due   = $consumption * $default_rate;

                    // Update Meter Reading current value
                    $stmtUpd = $pdo->prepare("UPDATE meter_readings SET current_reading = ? WHERE reading_id = ?");
                    $stmtUpd->execute([$new_curr, $reading_id]);

                    // Update Associated Bill Amount Due
                    $stmtUpdBill = $pdo->prepare("UPDATE bills SET amount_due = ? WHERE reading_id = ?");
                    $stmtUpdBill->execute([$amount_due, $reading_id]);

                    $pdo->commit();
                    $message = "Meter reading #$reading_id updated successfully (New Current: $new_curr m³, New Due: ₱" . number_format($amount_due, 2) . ").";
                } else {
                    $pdo->rollBack();
                    $error = "Reading record not found.";
                }
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database Error: Could not update meter reading.";
            }
        }
    } else {
        $error = "Unauthorized role for editing meter readings.";
    }
}

// 5. Admin: Delete Official Meter Reading
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_reading') {
    if ($role === 'Admin') {
        $reading_id = (int)($_POST['reading_id'] ?? 0);
        $admin_code = trim($_POST['admin_code'] ?? '');

        if ($admin_code !== $admin_secret_code) {
            $error = "Action Denied: Invalid Admin Permission Code.";
        } else {
            try {
                $pdo->beginTransaction();

                // Find associated bill_no
                $stmtB = $pdo->prepare("SELECT bill_no FROM bills WHERE reading_id = ?");
                $stmtB->execute([$reading_id]);
                $bill = $stmtB->fetch();

                if ($bill) {
                    $bill_no = $bill['bill_no'];
                    // Delete related payments first
                    $stmtDelP = $pdo->prepare("DELETE FROM payments WHERE bill_no = ?");
                    $stmtDelP->execute([$bill_no]);

                    // Delete bill
                    $stmtDelB = $pdo->prepare("DELETE FROM bills WHERE bill_no = ?");
                    $stmtDelB->execute([$bill_no]);
                }

                // Delete reading
                $stmtDelR = $pdo->prepare("DELETE FROM meter_readings WHERE reading_id = ?");
                $stmtDelR->execute([$reading_id]);

                $pdo->commit();
                $message = "Meter reading #$reading_id and its associated bill were deleted successfully.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database Error: Could not delete reading.";
            }
        }
    } else {
        $error = "Unauthorized role for deleting meter readings.";
    }
}

// 6. Admin: Delete Meter Service Connection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_connection') {
    if ($role === 'Admin') {
        $meter_no   = trim($_POST['meter_no'] ?? '');
        $admin_code = trim($_POST['admin_code'] ?? '');

        if ($admin_code !== $admin_secret_code) {
            $error = "Action Denied: Invalid Admin Permission Code.";
        } else {
            try {
                $pdo->beginTransaction();

                // Fetch all readings for this meter to clean up child bills and payments
                $stmtR = $pdo->prepare("SELECT reading_id FROM meter_readings WHERE meter_no = ?");
                $stmtR->execute([$meter_no]);
                $readings = $stmtR->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($readings)) {
                    $inQuery = implode(',', array_fill(0, count($readings), '?'));

                    // Find bills linked to these readings
                    $stmtB = $pdo->prepare("SELECT bill_no FROM bills WHERE reading_id IN ($inQuery)");
                    $stmtB->execute($readings);
                    $billsToDelete = $stmtB->fetchAll(PDO::FETCH_COLUMN);

                    if (!empty($billsToDelete)) {
                        $inBills = implode(',', array_fill(0, count($billsToDelete), '?'));
                        $stmtDelP = $pdo->prepare("DELETE FROM payments WHERE bill_no IN ($inBills)");
                        $stmtDelP->execute($billsToDelete);

                        $stmtDelB = $pdo->prepare("DELETE FROM bills WHERE bill_no IN ($inBills)");
                        $stmtDelB->execute($billsToDelete);
                    }

                    $stmtDelR = $pdo->prepare("DELETE FROM meter_readings WHERE meter_no = ?");
                    $stmtDelR->execute([$meter_no]);
                }

                // Clean up any logged exceptions for this meter connection if the table exists
                try {
                    $stmtDelEx = $pdo->prepare("DELETE FROM meter_exceptions WHERE meter_no = ?");
                    $stmtDelEx->execute([$meter_no]);
                } catch (PDOException $e) {
                    // Ignore if meter_exceptions table is not yet created
                }

                $stmtDelConn = $pdo->prepare("DELETE FROM service_connections WHERE meter_no = ?");
                $stmtDelConn->execute([$meter_no]);

                $pdo->commit();
                $message = "Meter connection $meter_no and all associated records were deleted successfully.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database Error: Could not delete meter connection $meter_no.";
            }
        }
    } else {
        $error = "Unauthorized role for deleting meter connections.";
    }
}

// 7. Handle Admin Resolution of Flagged Exceptions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resolve_exception') {
    if ($role === 'Admin') {
        $exception_id = (int)($_POST['exception_id'] ?? 0);
        $action_type  = $_POST['resolution_action'] ?? ''; // 'Approve Adjustment' or 'Delete'
        $admin_code   = trim($_POST['admin_code'] ?? '');

        if ($admin_code !== $admin_secret_code) {
            $error = "Invalid Admin Permission Code for auditing exception.";
        } else {
            try {
                if ($action_type === 'Delete') {
                    $stmtDel = $pdo->prepare("DELETE FROM meter_exceptions WHERE exception_id = ?");
                    $stmtDel->execute([$exception_id]);
                    $message = "Flagged exception cleared/rejected.";
                } else {
                    $stmtUpd = $pdo->prepare("UPDATE meter_exceptions SET resolved_status = 'Adjusted & Approved' WHERE exception_id = ?");
                    $stmtUpd->execute([$exception_id]);
                    $message = "Exception marked as audited and approved.";
                }
            } catch (PDOException $e) {
                $error = "Database Error: Could not update exception status.";
            }
        }
    } else {
        $error = "Unauthorized role for resolving exceptions.";
    }
}

// =========================================================================
// DATA FETCHING FOR DASHBOARD VIEW
// =========================================================================

// 8. Fetch Service Connections with Latest Reading
$connections = $pdo->query("
    SELECT sc.meter_no, sc.service_address, c.account_no, c.customer_name,
           COALESCE((SELECT MAX(current_reading) FROM meter_readings mr WHERE mr.meter_no = sc.meter_no), 0) AS last_reading
    FROM service_connections sc
    JOIN customers c ON sc.account_no = c.account_no
    ORDER BY sc.meter_no ASC
")->fetchAll();

// 9. Fetch Meter Readings Log ONLY (Safe for Meter Reader)
$readings_log = $pdo->query("
    SELECT 
        mr.reading_id,
        mr.billing_month,
        mr.meter_no,
        sc.service_address,
        c.account_no,
        c.customer_name,
        mr.previous_reading,
        mr.current_reading,
        (mr.current_reading - mr.previous_reading) AS consumption_m3
    FROM meter_readings mr
    JOIN service_connections sc ON mr.meter_no = sc.meter_no
    JOIN customers c ON sc.account_no = c.account_no
    ORDER BY mr.billing_month DESC, mr.meter_no ASC
")->fetchAll();

// 10. Fetch Financial, Cashier & Admin Exception Data
$customers       = [];
$bills           = [];
$exceptions_list = [];
$next_receipt_no = '';

if ($role === 'Admin') {
    $customers = $pdo->query("SELECT account_no, customer_name FROM customers ORDER BY account_no ASC")->fetchAll();

    // Fetch pending exceptions for Admin Audit Dashboard
    try {
        $exceptions_list = $pdo->query("
            SELECT me.*, sc.service_address, c.customer_name 
            FROM meter_exceptions me
            JOIN service_connections sc ON me.meter_no = sc.meter_no
            JOIN customers c ON sc.account_no = c.account_no
            ORDER BY me.flagged_at DESC
        ")->fetchAll();
    } catch (PDOException $e) {
        $exceptions_list = [];
    }
}

if ($role === 'Cashier' || $role === 'Admin') {
    $next_receipt_no = getNextReceiptNo($pdo);

    $bills = $pdo->query("
        SELECT 
            b.bill_no,
            mr.billing_month,
            c.account_no,
            c.customer_name,
            sc.meter_no,
            sc.service_address,
            mr.previous_reading,
            mr.current_reading,
            (mr.current_reading - mr.previous_reading) AS consumption_m3,
            b.rate_per_m3,
            b.amount_due,
            COALESCE(SUM(p.payment_amount), 0) AS total_paid,
            (b.amount_due - COALESCE(SUM(p.payment_amount), 0)) AS balance,
            GROUP_CONCAT(CONCAT(p.receipt_no, ' (₱', p.payment_amount, ')') SEPARATOR ', ') AS receipts_list
        FROM bills b
        JOIN meter_readings mr ON b.reading_id = mr.reading_id
        JOIN service_connections sc ON mr.meter_no = sc.meter_no
        JOIN customers c ON sc.account_no = c.account_no
        LEFT JOIN payments p ON b.bill_no = p.bill_no
        GROUP BY b.bill_no
        ORDER BY mr.billing_month DESC, b.bill_no ASC
    ")->fetchAll();
}

// Load the separated HTML view
require 'dashboard_view.html.php';  