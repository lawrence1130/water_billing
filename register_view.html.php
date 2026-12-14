<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Staff Accounts - Admin Only</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 min-h-screen p-6">
    <div class="max-w-5xl mx-auto">

        <!-- Header -->
        <div class="flex justify-between items-center bg-white p-4 rounded-lg shadow-sm mb-6">
            <div>
                <h1 class="text-xl font-bold text-slate-800">User Account Management</h1>
                <p class="text-sm text-slate-500">Admin Panel: Create and remove system users</p>
            </div>
            <a href="index.php" class="bg-slate-200 text-slate-700 px-4 py-2 rounded text-sm font-medium hover:bg-slate-300">
                &larr; Back to Dashboard
            </a>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error)): ?>
            <div class="bg-red-100 text-red-800 p-3 rounded mb-6 text-sm font-medium">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="bg-emerald-100 text-emerald-800 p-3 rounded mb-6 text-sm font-medium">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Left Column: Create User Form -->
            <div class="bg-white p-6 rounded-lg shadow-sm border-t-4 border-indigo-600 h-fit">
                <h2 class="text-md font-bold text-slate-800 mb-1">Create Staff Account</h2>
                <p class="text-xs text-slate-500 mb-4">Register a new Cashier, Meter Reader, or Admin</p>

                <form method="POST" action="register.php">
                    <input type="hidden" name="action" value="create_user">

                    <label class="block text-xs font-medium text-slate-700 mb-1">Full Name</label>
                    <input type="text" name="full_name" placeholder="e.g. Juan Dela Cruz" required class="w-full border border-slate-300 rounded px-3 py-1.5 mb-3 text-sm">

                    <label class="block text-xs font-medium text-slate-700 mb-1">Username</label>
                    <input type="text" name="username" placeholder="e.g. jdelacruz" required class="w-full border border-slate-300 rounded px-3 py-1.5 mb-3 text-sm">

                    <label class="block text-xs font-medium text-slate-700 mb-1">Assign Role</label>
                    <select name="role" required class="w-full border border-slate-300 rounded px-3 py-1.5 mb-3 text-sm bg-white">
                        <option value="Cashier">Cashier (Record Payments)</option>
                        <option value="Meter Reader">Meter Reader (Record Readings)</option>
                        <option value="Admin">Admin (Full System Access)</option>
                    </select>

                    <label class="block text-xs font-medium text-slate-700 mb-1">Initial Password</label>
                    <input type="password" name="password" minlength="6" placeholder="Min. 6 characters" required class="w-full border border-slate-300 rounded px-3 py-1.5 mb-5 text-sm">

                    <button type="submit" class="w-full bg-indigo-600 text-white py-2 rounded font-medium hover:bg-indigo-700 text-sm">
                        Create User Account
                    </button>
                </form>
            </div>

            <!-- Right Column: Existing Users Table with Delete Action -->
            <div class="lg:col-span-2 bg-white rounded-lg shadow-sm overflow-hidden h-fit">
                <div class="bg-slate-100 px-4 py-3 border-b">
                    <h2 class="text-sm font-bold text-slate-700">Registered System Users</h2>
                </div>
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="bg-slate-800 text-white">
                        <tr>
                            <th class="p-3">ID</th>
                            <th class="p-3">Username</th>
                            <th class="p-3">Full Name</th>
                            <th class="p-3">Role</th>
                            <th class="p-3 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($users_list as $u): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="p-3 text-slate-500">#<?= (int)$u['user_id'] ?></td>
                            <td class="p-3 font-semibold text-slate-800"><?= htmlspecialchars($u['username']) ?></td>
                            <td class="p-3"><?= htmlspecialchars($u['full_name']) ?></td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold 
                                    <?= $u['role'] === 'Admin' ? 'bg-indigo-100 text-indigo-800' : ($u['role'] === 'Cashier' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800') ?>">
                                    <?= htmlspecialchars($u['role']) ?>
                                </span>
                            </td>
                            <td class="p-3 text-center">
                                <?php if ((int)$u['user_id'] === (int)$_SESSION['user_id']): ?>
                                    <span class="text-xs text-slate-400 italic">Active (You)</span>
                                <?php else: ?>
                                    <form method="POST" action="register.php" onsubmit="return confirm('Delete user account <?= htmlspecialchars($u['username']) ?>?');" class="inline">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                        <button type="submit" class="bg-red-100 text-red-700 hover:bg-red-600 hover:text-white px-2.5 py-1 rounded text-xs font-semibold transition">
                                            Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</body>
</html>