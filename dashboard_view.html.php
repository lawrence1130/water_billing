<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Municipal Water District</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 min-h-screen p-6">
    <div class="max-w-7xl mx-auto">

        <!-- Top Navigation Bar -->
        <div class="flex justify-between items-center bg-white p-4 rounded-lg shadow-sm mb-6">
            <div>
                <h1 class="text-xl font-bold text-slate-800">Water Utility Billing & Payment Management</h1>
                <p class="text-sm text-slate-500">
                    User: <b><?= htmlspecialchars($full_name) ?></b> | 
                    Role: <span class="text-blue-600 font-semibold"><?= htmlspecialchars($role) ?></span>
                </p>
            </div>
            <div class="flex gap-3 items-center">
                <?php if ($role === 'Admin'): ?>
                    <a href="register.php" class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-medium hover:bg-indigo-700">
                        + Create User Account
                    </a>
                <?php endif; ?>
                <a href="logout.php" class="bg-slate-200 text-slate-700 px-4 py-2 rounded text-sm hover:bg-slate-300">Logout</a>
            </div>
        </div>

        <!-- Feedback Messages -->
        <?php if (!empty($message)): ?>
            <div class="bg-emerald-100 text-emerald-800 p-3 rounded mb-6 text-sm font-medium">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 text-red-800 p-3 rounded mb-6 text-sm font-medium">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Role-Based Action Forms -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">

            <!-- Form 1: Add New Customer & Meter Connection (Admin Only - BR1, BR2) -->
            <?php if ($role === 'Admin'): ?>
            <div class="bg-white p-4 rounded-lg shadow-sm border-t-4 border-indigo-600">
                <h2 class="text-md font-bold text-slate-700 mb-1">Add Customer & Meter Connection (BR1, BR2)</h2>
                <p class="text-xs text-slate-500 mb-3">Admin Only: Register a new customer or add a secondary meter to an existing account.</p>
                <form method="POST" action="index.php" class="grid grid-cols-2 gap-3 text-sm">
                    <input type="hidden" name="action" value="add_connection">

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Account No. (BR1)</label>
                        <input type="text" name="account_no" list="customer_accounts" placeholder="e.g. A-104" required class="w-full border rounded px-3 py-1.5">
                        <datalist id="customer_accounts">
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= htmlspecialchars($c['account_no']) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Customer Name</label>
                        <input type="text" name="customer_name" placeholder="e.g. Rosa Santos" required class="w-full border rounded px-3 py-1.5">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Meter No. (BR2)</label>
                        <input type="text" name="meter_no" placeholder="e.g. WM-04" required class="w-full border rounded px-3 py-1.5">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Service Address</label>
                        <input type="text" name="service_address" placeholder="e.g. Zone 3" required class="w-full border rounded px-3 py-1.5">
                    </div>

                    <div class="col-span-2">
                        <button type="submit" class="w-full bg-indigo-600 text-white px-4 py-1.5 rounded hover:bg-indigo-700">
                            Register Meter Connection
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Form 2: Submit Official Meter Reading (Meter Reader & Admin Only) -->
            <?php if ($role === 'Meter Reader' || $role === 'Admin'): ?>
            <div class="bg-white p-4 rounded-lg shadow-sm border-t-4 border-blue-600">
                <h2 class="text-md font-bold text-slate-700 mb-1">Record Monthly Meter Reading</h2>
                <p class="text-xs text-slate-500 mb-3">Lower values require Admin Code permission.</p>
                <form method="POST" action="index.php" class="grid grid-cols-2 gap-3 text-sm">
                    <input type="hidden" name="action" value="add_reading">

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-600 mb-1">Select Meter Connection</label>
                        <select id="meter_select" name="meter_no" required class="w-full border rounded px-3 py-1.5" onchange="updatePreviousReading()">
                            <?php foreach ($connections as $conn): ?>
                                <option value="<?= htmlspecialchars($conn['meter_no']) ?>" data-prev="<?= (int)$conn['last_reading'] ?>">
                                    <?= htmlspecialchars($conn['meter_no']) ?> - <?= htmlspecialchars($conn['customer_name']) ?> (<?= htmlspecialchars($conn['service_address']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-600 mb-1">Billing Month (YYYY-MM)</label>
                        <input type="text" name="billing_month" placeholder="2026-11" pattern="\d{4}-\d{2}" required class="w-full border rounded px-3 py-1.5">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Previous Reading (Auto)</label>
                        <input type="number" id="prev_reading_display" readonly class="w-full border rounded px-3 py-1.5 bg-slate-100 text-slate-600 font-semibold cursor-not-allowed">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Current Reading (m³)</label>
                        <input type="number" id="curr_reading_input" name="current_reading" min="0" required class="w-full border rounded px-3 py-1.5" oninput="checkLowerReading()">
                    </div>

                    <!-- Hidden Admin Code Container (Appears automatically if Current < Previous) -->
                    <div id="admin_code_container" class="col-span-2 hidden bg-amber-50 border border-amber-300 p-3 rounded">
                        <label class="block text-xs font-bold text-amber-800 mb-1">⚠️ Lower Reading Detected: Enter Admin Permission Code</label>
                        <input type="password" id="admin_code_input" name="admin_code" placeholder="Enter admin code" class="w-full border border-amber-300 rounded px-3 py-1.5 bg-white text-sm">
                    </div>

                    <div class="col-span-2">
                        <button type="submit" class="w-full bg-blue-600 text-white px-4 py-1.5 rounded hover:bg-blue-700">
                            Submit Meter Reading
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Form 3: Record Partial or Full Payment (Cashier & Admin Only - BR5) -->
            <?php if ($role === 'Cashier' || $role === 'Admin'): ?>
            <div class="bg-white p-4 rounded-lg shadow-sm border-t-4 border-emerald-600">
                <h2 class="text-md font-bold text-slate-700 mb-1">Record Partial or Full Payment (BR5)</h2>
                <p class="text-xs text-slate-500 mb-3">Official Receipt (OR) number is automatically generated.</p>
                <form method="POST" action="index.php" class="grid grid-cols-2 gap-3 text-sm">
                    <input type="hidden" name="action" value="add_payment">

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-600 mb-1">Select Unpaid / Partial Bill</label>
                        <select name="bill_no" required class="w-full border rounded px-3 py-1.5">
                            <?php foreach ($bills as $b): ?>
                                <?php if ($b['balance'] > 0): ?>
                                    <option value="<?= htmlspecialchars($b['bill_no']) ?>">
                                        <?= htmlspecialchars($b['bill_no']) ?> - <?= htmlspecialchars($b['customer_name']) ?> (<?= htmlspecialchars($b['billing_month']) ?>) | Bal: ₱<?= number_format($b['balance'], 2) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Official Receipt No. (Auto)</label>
                        <input type="text" value="<?= htmlspecialchars($next_receipt_no) ?>" readonly class="w-full border rounded px-3 py-1.5 bg-slate-100 text-emerald-700 font-bold cursor-not-allowed">
                    </div>

                    <div>
                        <label class="block text-xs text-slate-600 mb-1">Payment Amount (₱)</label>
                        <input type="number" step="0.01" min="1" name="payment_amount" required class="w-full border rounded px-3 py-1.5">
                    </div>

                    <div class="col-span-2">
                        <button type="submit" class="w-full bg-emerald-600 text-white px-4 py-1.5 rounded hover:bg-emerald-700">
                            Post Official Receipt
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

        </div>

        <!-- ========================================================================= -->
        <!-- ADMIN EXCEPTION AUDIT DASHBOARD (Meter Rollovers & Anomalies)             -->
        <!-- ========================================================================= -->
        <?php if ($role === 'Admin' && !empty($exceptions_list)): ?>
        <div class="bg-white rounded-lg shadow-sm overflow-hidden mb-6 border-t-4 border-amber-500">
            <div class="bg-amber-50 px-4 py-3 border-b flex justify-between items-center">
                <div>
                    <h3 class="text-sm font-bold text-amber-900">⚠️ Administrative Exception Audit Dashboard</h3>
                    <p class="text-xs text-amber-700">Flagged unidirectional meter anomalies requiring field audit or manual re-entry.</p>
                </div>
                <span class="bg-amber-200 text-amber-900 px-2 py-0.5 rounded text-xs font-bold"><?= count($exceptions_list) ?> Pending</span>
            </div>
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-800 text-white">
                    <tr>
                        <th class="p-3">ID</th>
                        <th class="p-3">Month</th>
                        <th class="p-3">Meter & Customer</th>
                        <th class="p-3">Readings (Prev → Curr)</th>
                        <th class="p-3">Anomaly Type</th>
                        <th class="p-3">Status</th>
                        <th class="p-3 text-center">Audit Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php foreach ($exceptions_list as $ex): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 text-slate-500">#<?= (int)$ex['exception_id'] ?></td>
                        <td class="p-3 font-medium"><?= htmlspecialchars($ex['billing_month']) ?></td>
                        <td class="p-3">
                            <span class="font-semibold text-indigo-700"><?= htmlspecialchars($ex['meter_no']) ?></span><br>
                            <span class="text-xs text-slate-500"><?= htmlspecialchars($ex['customer_name']) ?> (<?= htmlspecialchars($ex['service_address']) ?>)</span>
                        </td>
                        <td class="p-3 text-red-600 font-semibold">
                            <?= (int)$ex['previous_reading'] ?> → <?= (int)$ex['current_reading'] ?> 
                            <span class="text-xs font-normal text-slate-500">(Diff: <?= (int)$ex['current_reading'] - (int)$ex['previous_reading'] ?>)</span>
                        </td>
                        <td class="p-3">
                            <span class="bg-red-100 text-red-800 px-2 py-0.5 rounded text-xs font-bold"><?= htmlspecialchars($ex['anomaly_type']) ?></span>
                        </td>
                        <td class="p-3">
                            <span class="bg-amber-100 text-amber-800 px-2 py-0.5 rounded text-xs font-semibold"><?= htmlspecialchars($ex['resolved_status'] ?? 'Pending') ?></span>
                        </td>
                        <td class="p-3 text-center">
                            <form method="POST" action="index.php" onsubmit="return confirmAdminAudit(this);" class="inline-flex gap-1">
                                <input type="hidden" name="action" value="resolve_exception">
                                <input type="hidden" name="exception_id" value="<?= (int)$ex['exception_id'] ?>">
                                <input type="hidden" name="admin_code" class="modal_admin_code_input">
                                
                                <button type="submit" name="resolution_action" value="Approve Adjustment" class="bg-emerald-100 text-emerald-800 hover:bg-emerald-600 hover:text-white px-2 py-1 rounded text-xs font-semibold">
                                    Approve
                                </button>
                                <button type="submit" name="resolution_action" value="Delete" class="bg-red-100 text-red-700 hover:bg-red-600 hover:text-white px-2 py-1 rounded text-xs font-semibold">
                                    Dismiss
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- ========================================================================= -->
        <!-- METER READER VIEW ONLY: Non-Financial Reading History                     -->
        <!-- ========================================================================= -->
        <?php if ($role === 'Meter Reader'): ?>
        <div class="bg-white rounded-lg shadow-sm overflow-hidden mb-6">
            <div class="bg-blue-50 px-4 py-2 border-b">
                <h3 class="text-sm font-bold text-blue-900">Official Meter Reading History (BR2 & BR3)</h3>
            </div>
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-800 text-white">
                    <tr>
                        <th class="p-3">Billing Month</th>
                        <th class="p-3">Meter No</th>
                        <th class="p-3">Service Address</th>
                        <th class="p-3">Customer Name</th>
                        <th class="p-3">Previous Reading</th>
                        <th class="p-3">Current Reading</th>
                        <th class="p-3">Consumption (m³)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php foreach ($readings_log as $r): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 font-medium"><?= htmlspecialchars($r['billing_month']) ?></td>
                        <td class="p-3 font-semibold text-blue-700"><?= htmlspecialchars($r['meter_no']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($r['service_address']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($r['customer_name']) ?></td>
                        <td class="p-3"><?= (int)$r['previous_reading'] ?> m³</td>
                        <td class="p-3 font-semibold"><?= (int)$r['current_reading'] ?> m³</td>
                        <td class="p-3 font-bold text-slate-700"><?= (int)$r['consumption_m3'] ?> m³</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- ========================================================================= -->
        <!-- CASHIER & ADMIN VIEW: Monthly Billing & Payment Ledger                    -->
        <!-- ========================================================================= -->
        <?php if ($role === 'Cashier' || $role === 'Admin'): ?>
        <div class="bg-white rounded-lg shadow-sm overflow-hidden mb-6">
            <div class="bg-slate-100 px-4 py-2 border-b">
                <h3 class="text-sm font-bold text-slate-700">Monthly Billing & Payment Ledger (Cashier & Admin Only)</h3>
            </div>
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-800 text-white">
                    <tr>
                        <th class="p-3">Bill No</th>
                        <th class="p-3">Month</th>
                        <th class="p-3">Account & Customer</th>
                        <th class="p-3">Meter & Zone</th>
                        <th class="p-3">Readings (Prev → Curr)</th>
                        <th class="p-3">Used</th>
                        <th class="p-3">Amount Due</th>
                        <th class="p-3">Receipts</th>
                        <th class="p-3">Balance</th>
                        <th class="p-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php foreach ($bills as $row): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 font-medium"><?= htmlspecialchars($row['bill_no']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($row['billing_month']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($row['account_no']) ?> - <?= htmlspecialchars($row['customer_name']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($row['meter_no']) ?> (<?= htmlspecialchars($row['service_address']) ?>)</td>
                        <td class="p-3"><?= (int)$row['previous_reading'] ?> → <?= (int)$row['current_reading'] ?></td>
                        <td class="p-3"><?= (int)$row['consumption_m3'] ?> m³</td>
                        <td class="p-3 font-semibold">₱<?= number_format($row['amount_due'], 2) ?></td>
                        <td class="p-3 text-xs text-slate-600"><?= htmlspecialchars($row['receipts_list'] ?? 'None') ?></td>
                        <td class="p-3 font-bold <?= $row['balance'] > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
                            ₱<?= number_format($row['balance'], 2) ?>
                        </td>
                        <td class="p-3">
                            <?php if ($row['balance'] <= 0): ?>
                                <span class="bg-emerald-100 text-emerald-800 px-2 py-1 rounded text-xs font-semibold">PAID</span>
                            <?php elseif ($row['total_paid'] > 0): ?>
                                <span class="bg-amber-100 text-amber-800 px-2 py-1 rounded text-xs font-semibold">PARTIAL</span>
                            <?php else: ?>
                                <span class="bg-red-100 text-red-800 px-2 py-1 rounded text-xs font-semibold">UNPAID</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- ========================================================================= -->
        <!-- MASTER ADMIN VIEW: Unified Customer & Meter Reading Master Management     -->
        <!-- ========================================================================= -->
        <?php if ($role === 'Admin'): ?>
        <div class="bg-white rounded-lg shadow-sm overflow-hidden mb-6 border-t-4 border-slate-700">
            <div class="bg-slate-100 px-4 py-3 border-b flex justify-between items-center">
                <div>
                    <h3 class="text-sm font-bold text-slate-800">Master Admin Record Management (Customer & Meter Reading Unified Audit)</h3>
                    <p class="text-xs text-slate-500">Secure master table: All edits and deletions require global admin verification code.</p>
                </div>
                <!-- Master Unlock Trigger Button -->
                <button type="button" id="master_unlock_btn" onclick="requestMasterUnlock()" class="bg-slate-800 text-white hover:bg-slate-900 px-3 py-1.5 rounded text-xs font-semibold transition">
                    🔒 Unlock Master Actions
                </button>
            </div>
            
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-700 text-white">
                    <tr>
                        <th class="p-3">Account & Customer</th>
                        <th class="p-3">Service Address</th>
                        <th class="p-3">Meter No</th>
                        <th class="p-3">Reading ID & Month</th>
                        <th class="p-3">Readings (Prev → Curr)</th>
                        <th class="p-3 text-center">Master Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php 
                        $master_records = $pdo->query("
                            SELECT c.account_no, c.customer_name, sc.service_address, sc.meter_no,
                                   mr.reading_id, mr.billing_month, mr.previous_reading, mr.current_reading
                            FROM customers c
                            JOIN service_connections sc ON c.account_no = sc.account_no
                            LEFT JOIN meter_readings mr ON sc.meter_no = mr.meter_no
                            ORDER BY c.account_no ASC, mr.billing_month DESC
                        ")->fetchAll();
                    ?>
                    <?php foreach ($master_records as $rec): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 font-medium">
                            <span class="text-indigo-700 font-semibold"><?= htmlspecialchars($rec['account_no']) ?></span> - <?= htmlspecialchars($rec['customer_name']) ?>
                        </td>
                        <td class="p-3 text-slate-600"><?= htmlspecialchars($rec['service_address']) ?></td>
                        <td class="p-3 font-semibold text-slate-700"><?= htmlspecialchars($rec['meter_no']) ?></td>
                        <td class="p-3 text-slate-600">
                            <?php if (!empty($rec['reading_id'])): ?>
                                #<?= (int)$rec['reading_id'] ?> (<?= htmlspecialchars($rec['billing_month']) ?>)
                            <?php else: ?>
                                <span class="text-slate-400 italic">No Reading</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3">
                            <?php if (!empty($rec['reading_id'])): ?>
                                <!-- Inline Quick Edit Form for Reading -->
                                <form method="POST" action="index.php" class="inline-flex gap-2 items-center master-action-form" onsubmit="return verifyMasterAction(this, 'update reading #<?= (int)$rec['reading_id'] ?>');">
                                    <input type="hidden" name="action" value="edit_reading">
                                    <input type="hidden" name="reading_id" value="<?= (int)$rec['reading_id'] ?>">
                                    <input type="hidden" name="admin_code" class="master_code_input">
                                    <span class="text-xs text-slate-500"><?= (int)$rec['previous_reading'] ?> →</span>
                                    <input type="number" name="current_reading" value="<?= (int)$rec['current_reading'] ?>" min="0" class="w-16 border rounded px-1.5 py-1 text-sm bg-white" required>
                                    <button type="submit" class="master-action-btn bg-slate-200 text-slate-400 px-2 py-1 rounded text-xs font-semibold cursor-not-allowed" disabled>
                                        Save
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-slate-400">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3 text-center">
                            <div class="inline-flex gap-1 justify-center">
                                <?php if (!empty($rec['reading_id'])): ?>
                                    <!-- Delete Reading Form -->
                                    <form method="POST" action="index.php" class="master-action-form" onsubmit="return verifyMasterAction(this, 'delete reading #<?= (int)$rec['reading_id'] ?>');">
                                        <input type="hidden" name="action" value="delete_reading">
                                        <input type="hidden" name="reading_id" value="<?= (int)$rec['reading_id'] ?>">
                                        <input type="hidden" name="admin_code" class="master_code_input">
                                        <button type="submit" class="master-action-btn bg-slate-200 text-slate-400 hover:bg-slate-200 px-2.5 py-1 rounded text-xs font-semibold cursor-not-allowed" disabled>
                                            Delete Reading
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <!-- Delete Connection Form -->
                                <form method="POST" action="index.php" class="master-action-form" onsubmit="return verifyMasterAction(this, 'delete meter connection <?= htmlspecialchars($rec['meter_no']) ?>');">
                                    <input type="hidden" name="action" value="delete_connection">
                                    <input type="hidden" name="meter_no" value="<?= htmlspecialchars($rec['meter_no']) ?>">
                                    <input type="hidden" name="admin_code" class="master_code_input">
                                    <button type="submit" class="master-action-btn bg-slate-200 text-slate-400 hover:bg-slate-200 px-2.5 py-1 rounded text-xs font-semibold cursor-not-allowed" disabled>
                                        Delete Connection
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

    </div>

    <!-- JavaScript for Auto Previous Reading, Dynamic Admin Code, and Master Unlock -->
    <script>
        function updatePreviousReading() {
            const select = document.getElementById('meter_select');
            const prevDisplay = document.getElementById('prev_reading_display');
            if (select && prevDisplay && select.options.length > 0 && select.selectedIndex >= 0) {
                const selectedOption = select.options[select.selectedIndex];
                const prevValue = selectedOption.getAttribute('data-prev') || 0;
                prevDisplay.value = prevValue;
                checkLowerReading();
            }
        }

        function checkLowerReading() {
            const prevDisplay = document.getElementById('prev_reading_display');
            const currInput = document.getElementById('curr_reading_input');
            const adminContainer = document.getElementById('admin_code_container');
            const adminInput = document.getElementById('admin_code_input');

            if (prevDisplay && currInput && adminContainer) {
                const prevVal = parseInt(prevDisplay.value, 10) || 0;
                const currVal = parseInt(currInput.value, 10);

                if (!isNaN(currVal) && currVal < prevVal) {
                    adminContainer.classList.remove('hidden');
                    if (adminInput) adminInput.required = true;
                } else {
                    adminContainer.classList.add('hidden');
                    if (adminInput) {
                        adminInput.required = false;
                        adminInput.value = '';
                    }
                }
            }
        }

        function confirmAdminAudit(formElement) {
            const code = prompt("Security Audit: Enter Admin Permission Code (WATERADMIN2026):");
            if (code === null) return false;
            if (code.trim() === "") {
                alert("Admin code is required.");
                return false;
            }
            formElement.querySelector('.modal_admin_code_input').value = code;
            return true;
        }

        // Master Unlock and Global Verification Code Injection
        let globalMasterCode = "";

        function requestMasterUnlock() {
            const code = prompt("Security Master Verification: Enter Admin Permission Code to unlock edit and delete actions:");
            if (code === null) return;
            if (code.trim() === "") {
                alert("Admin code is required to unlock actions.");
                return;
            }

            // Simple validation check against demo admin code
            if (code.trim() !== "Admin123") {
                alert("Invalid Admin Permission Code.");
                return;
            }

            globalMasterCode = code.trim();

            // Unlock UI elements
            const unlockBtn = document.getElementById('master_unlock_btn');
            if (unlockBtn) {
                unlockBtn.textContent = "🔓 Master Actions Unlocked";
                unlockBtn.className = "bg-emerald-600 text-white px-3 py-1.5 rounded text-xs font-semibold cursor-default";
                unlockBtn.disabled = true;
            }

            // Enable all master table buttons and populate hidden inputs
            const forms = document.querySelectorAll('.master-action-form');
            forms.forEach(form => {
                const codeInput = form.querySelector('.master_code_input');
                if (codeInput) codeInput.value = globalMasterCode;

                const btn = form.querySelector('.master-action-btn');
                if (btn) {
                    btn.disabled = false;
                    // Apply appropriate active button styles based on action type
                    if (btn.type === 'submit' && btn.textContent.includes('Save')) {
                        btn.className = "master-action-btn bg-amber-100 text-amber-800 hover:bg-amber-600 hover:text-white px-2 py-1 rounded text-xs font-semibold transition cursor-pointer";
                    } else if (btn.textContent.includes('Delete')) {
                        btn.className = "master-action-btn bg-red-100 text-red-700 hover:bg-red-600 hover:text-white px-2.5 py-1 rounded text-xs font-semibold transition cursor-pointer";
                    }
                }
            });
        }

        function verifyMasterAction(formElement, actionDescription) {
            if (!globalMasterCode) {
                const code = prompt("Security Verification: Enter Admin Permission Code to " + actionDescription + ":\n(Demo Code: WATERADMIN2026)");
                if (code === null) return false;
                if (code.trim() === "") {
                    alert("Admin code is required.");
                    return false;
                }
                globalMasterCode = code.trim();
            }

            formElement.querySelector('.master_code_input').value = globalMasterCode;
            return confirm("Are you sure you want to " + actionDescription + "?");
        }

        window.addEventListener('DOMContentLoaded', updatePreviousReading);
    </script>
</body>
</html>