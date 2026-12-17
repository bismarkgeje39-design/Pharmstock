<?php
require_once 'db.php';
require_once 'nav.php';

if (isset($_GET['logout'])) {
    if (!empty($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
        $uStmt = $conn->prepare('SELECT username, full_name FROM users WHERE id = ? LIMIT 1');
        $uStmt->bind_param('i', $uid);
        $uStmt->execute();
        if ($u = $uStmt->get_result()->fetch_assoc()) {
            add_log($conn, 'SIGN OUT', '@' . $u['username'] . ' ended shift session', $u['full_name']);
        }
    }
    $_SESSION = [];
    session_destroy();
    header('Location: login.php?logged_out=1');
    exit;
}

if (!has_admin($conn)) {
    header('Location: setup_admin.php');
    exit;
}

if (!empty($_SESSION['user_id'])) {
    $activeUser = require_login($conn);
    header('Location: ' . ($activeUser['role'] === 'admin' ? 'dashboard.php' : 'pos.php'));
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$error = '';
$info = '';

if (isset($_GET['revoked'])) {
    $error = 'Access Denied: Your account has been deactivated by the Administrator.';
} elseif (isset($_GET['logged_out'])) {
    $info = 'You have signed out safely.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        http_response_code(400);
        $error = 'Please enter both your Username and Password.';
    } else {
        $stmt = $conn->prepare('SELECT id, username, full_name, password_hash, role, is_active FROM users WHERE LOWER(username) = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && (int)$user['is_active'] !== 1) {
            add_log($conn, 'BLOCKED LOGIN', 'Deactivated employee @' . $user['username'] . ' attempted login — denied', $user['full_name']);
            http_response_code(403);
            $error = 'Access Denied: Your account has been deactivated by the Administrator.';
        } elseif (!$user || !password_verify($password, $user['password_hash'])) {
            http_response_code(401);
            $error = 'Invalid username or password. Please try again.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            add_log($conn, 'SIGN IN', ucfirst($user['role']) . ' (@' . $user['username'] . ') signed in', $user['full_name']);
            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            header('Location: ' . ($user['role'] === 'admin' ? 'dashboard.php' : 'pos.php'));
            exit;
        }
    }
}

render_tailwind_head('Staff Sign In | PharmStock', 'Sign in to PharmStock Pharmacy Information & AI Decision Support System.');
?>
<body class="bg-slate-50 text-slate-900 antialiased">
  <main class="min-h-screen grid lg:grid-cols-12">
    <!-- Left Dark Teal Brand Panel -->
    <section class="lg:col-span-5 bg-tealbrand-900 text-white p-8 lg:p-12 flex flex-col justify-between">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-tealbrand-400/20 border border-tealbrand-400/40 flex items-center justify-center text-tealbrand-400 font-bold text-xl">+</div>
        <div>
          <div class="font-bold text-lg tracking-tight">Pharm<span class="text-tealbrand-400">Stock</span></div>
          <div class="text-xs text-white/65">Pharmacy IS &amp; AI DSS</div>
        </div>
      </div>

      <div class="my-10 space-y-6 max-w-md">
        <h1 class="text-3xl lg:text-4xl font-bold tracking-tight leading-tight">Secure Pharmacy Information &amp; AI Decision Support System</h1>
        <p class="text-white/80 text-sm leading-relaxed">
          Role-protected access for Pharmacists and Cashiers—combining Point of Sale (TPS), Operations Reporting (MIS), and AI Demand Forecasting (DSS).
        </p>

        <div class="space-y-3 text-xs text-white/80">
          <div class="p-3.5 rounded-xl bg-white/5 border border-white/10">
            <strong class="block text-sm text-white mb-0.5">Role-Based Access Control</strong>
            Administrators issue staff usernames/passwords and can revoke sacked employees instantly.
          </div>
          <div class="p-3.5 rounded-xl bg-white/5 border border-white/10">
            <strong class="block text-sm text-white mb-0.5">FEFO Batch &amp; Expiry Safety</strong>
            Tracks every drug batch expiry date and deducts stock automatically on every POS sale.
          </div>
        </div>
      </div>

      <div class="text-xs text-white/55 border-t border-white/10 pt-4">
        Accra Central Pharmacy &bull; Protected Internal Portal
      </div>
    </section>

    <!-- Right Sign-In Form -->
    <section class="lg:col-span-7 flex items-center justify-center p-6 sm:p-10">
      <div class="w-full max-w-md space-y-4">
        <?php if ($flash): ?>
          <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm font-medium" role="alert"><?= e($flash['msg']) ?></div>
        <?php endif; ?>
        <?php if ($info !== ''): ?>
          <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-sm font-medium" role="alert"><?= e($info) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
          <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-900 text-sm font-medium" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
          <div class="text-center mb-6">
            <span class="inline-block px-3 py-1 rounded-full bg-emerald-50 text-tealbrand-600 text-[11px] font-bold uppercase tracking-wider mb-2">PharmStock System Access</span>
            <h2 class="text-2xl font-bold text-slate-900">Staff Portal Sign In</h2>
            <p class="text-sm text-slate-500 mt-1">Enter your Administrator or Employee credentials</p>
          </div>

          <form method="POST" action="login.php" class="space-y-4">
            <div>
              <label for="input-username" class="block text-sm font-semibold text-slate-700 mb-1.5">Username</label>
              <input id="input-username" name="username" type="text" required autocomplete="username" placeholder="Enter your username"
                     value="<?= e($_POST['username'] ?? '') ?>"
                     class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
            </div>

            <div>
              <label for="input-password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
              <input id="input-password" name="password" type="password" required autocomplete="current-password" placeholder="Enter your password"
                     class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
            </div>

            <button id="btn-login" type="submit"
                    class="w-full py-2.5 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white font-semibold text-sm transition shadow-sm">
              Sign In to PharmStock &rarr;
            </button>
          </form>

          <div class="mt-5 p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-600">
            Employee usernames and passwords are created by the Pharmacy Administrator. Deactivated accounts are blocked automatically.
          </div>
        </div>
      </div>
    </section>
  </main>
</body>
</html>
