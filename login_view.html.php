<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Municipal Water District</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 flex items-center justify-center min-h-screen p-4">
    <div class="bg-white p-8 rounded-lg shadow-md w-96">
        <h1 class="text-xl font-bold text-slate-800 mb-1">Municipal Water District</h1>
        <p class="text-sm text-slate-500 mb-6">Billing & Payment Management System</p>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <label class="block text-sm font-medium text-slate-700 mb-1">Username</label>
            <input type="text" name="username" required class="w-full border border-slate-300 rounded px-3 py-2 mb-4 text-sm">

            <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
            <input type="password" name="password" required class="w-full border border-slate-300 rounded px-3 py-2 mb-6 text-sm">

            <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded font-medium hover:bg-blue-700 text-sm">
                Sign In
            </button>
        </form>

        <div class="mt-6 text-center border-t pt-4">
            <p class="text-xs text-slate-400">
                Contact the System Administrator for new staff accounts.<br>
                Demo: <b>admin</b> / <b>reader1</b> / <b>cashier1</b> (Pass: <b>password</b>)
            </p>
        </div>
    </div>
</body>
</html>