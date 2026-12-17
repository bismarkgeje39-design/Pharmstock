<?php
require_once 'db.php';
require_once 'nav.php';

$user = require_login($conn);
require_admin($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'hire') {
        $full_name = trim($_POST['full_name'] ?? '');
        $username = strtolower(trim($_POST['username'] ?? ''));
        $password = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? 'employee') === 'admin' ? 'admin' : 'employee';

        if ($full_name === '' || strlen($username) < 3 || str_contains($username, ' ')) {
            set_flash('error', 'Enter a valid Full Name and Username (min 3 chars, no spaces).');
        } elseif (strlen($password) < 6) {
            set_flash('error', 'Initial password must be at least 6 characters.');
        } else {
            $chk = $conn->prepare('SELECT id FROM users WHERE LOWER(username) = ? LIMIT 1');
            $chk->bind_param('s', $username);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('error', "Username '@$username' is already taken.");
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $conn->prepare('INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)');
                $ins->bind_param('ssss', $username, $full_name, $hash, $role);
                $ins->execute();
                add_log($conn, 'STAFF HIRED', "Hired $full_name (@$username) as $role", $user['full_name']);
                set_flash('success', "Hired $full_name! Share login credentials — Username: $username | Password: $password");
            }
        }
    } elseif ($action === 'revoke') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === (int)$user['id']) {
            set_flash('error', 'You cannot revoke your own active Administrator account.');
        } else {
            $uStmt = $conn->prepare('SELECT username, full_name FROM users WHERE id = ? LIMIT 1');
            $uStmt->bind_param('i', $targetId);
            $uStmt->execute();
            if ($target = $uStmt->get_result()->fetch_assoc()) {
                $upd = $conn->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
                $upd->bind_param('i', $targetId);
                $upd->execute();
                add_log($conn, 'ACCESS REVOKED', "Sacked / revoked login for @{$target['username']} ({$target['full_name']})", $user['full_name']);
                set_flash('warning', "Access revoked for @{$target['username']}. They can no longer log in.");
            }
        }
    } elseif ($action === 'restore') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $uStmt = $conn->prepare('SELECT username, full_name FROM users WHERE id = ? LIMIT 1');
        $uStmt->bind_param('i', $targetId);
        $uStmt->execute();
        if ($target = $uStmt->get_result()->fetch_assoc()) {
            $upd = $conn->prepare('UPDATE users SET is_active = 1 WHERE id = ?');
            $upd->bind_param('i', $targetId);
            $upd->execute();
            add_log($conn, 'ACCESS RESTORED', "Restored login access for @{$target['username']}", $user['full_name']);
            set_flash('success', "Login access restored for @{$target['username']}.");
        }
    } elseif ($action === 'reset_password') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $newPass = $_POST['new_password'] ?? '';
        if (strlen($newPass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } else {
            $uStmt = $conn->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
            $uStmt->bind_param('i', $targetId);
            $uStmt->execute();
            if ($target = $uStmt->get_result()->fetch_assoc()) {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->bind_param('si', $hash, $targetId);
                $upd->execute();
                add_log($conn, 'PASSWORD RESET', "Reset password for @{$target['username']}", $user['full_name']);
                set_flash('success', "Password updated for @{$target['username']} (New password: $newPass).");
            }
        }
    }

    header('Location: staff.php');
    exit;
}

$staff = $conn->query('SELECT id, username, full_name, role, is_active, created_at FROM users ORDER BY is_active DESC, role ASC, id ASC')->fetch_all(MYSQLI_ASSOC);
$logs = $conn->query("SELECT * FROM audit_logs WHERE action_type IN ('ADMIN SETUP','STAFF HIRED','ACCESS REVOKED','ACCESS RESTORED','PASSWORD RESET','BLOCKED LOGIN','SIGN IN','SIGN OUT') ORDER BY id DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);

$activeCount = count(array_filter($staff, static fn($s) => (int)$s['is_active'] === 1));
$revokedCount = count($staff) - $activeCount;

render_header('Staff & Access Control | PharmStock', 'Staff & Access Control', 'Hire employees, issue credentials & block sacked accounts immediately', 'staff', $user);
?>

<section class="bg-white border border-slate-200 border-l-4 border-l-tealbrand-500 rounded-xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
  <div>
    <h2 class="text-sm font-bold text-slate-900">Administrator RBAC Governance &mdash; <?= $activeCount ?> Active &bull; <?= $revokedCount ?> Revoked</h2>
    <p class="text-xs text-slate-600 mt-0.5">Clicking <strong>Sack / Revoke Access</strong> sets <code class="font-mono bg-slate-100 px-1 rounded">is_active = 0</code> in MySQL, terminating any active session and blocking future logins.</p>
  </div>
</section>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Hire Employee Card -->
  <section class="lg:col-span-7 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Hire Employee (Create Username &amp; Password)</h2>
      <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">Admin Only</span>
    </div>
    <form method="POST" action="staff.php" class="p-5 space-y-4">
      <input type="hidden" name="action" value="hire">
      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label for="input-hire-fullname" class="block text-xs font-semibold text-slate-700 mb-1">Employee Full Name</label>
          <input id="input-hire-fullname" name="full_name" type="text" required placeholder="e.g., Kwame Osei"
                 class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:border-tealbrand-500">
        </div>
        <div>
          <label for="input-hire-username" class="block text-xs font-semibold text-slate-700 mb-1">Login Username</label>
          <input id="input-hire-username" name="username" type="text" required minlength="3" placeholder="e.g., kwame"
                 class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:border-tealbrand-500">
        </div>
      </div>

      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label for="input-hire-password" class="block text-xs font-semibold text-slate-700 mb-1">Initial Password</label>
          <input id="input-hire-password" name="password" type="text" required minlength="6" placeholder="Min. 6 characters"
                 class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:border-tealbrand-500">
        </div>
        <div>
          <label for="input-hire-role" class="block text-xs font-semibold text-slate-700 mb-1">Role</label>
          <select id="input-hire-role" name="role" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white focus:outline-none focus:border-tealbrand-500">
            <option value="employee" selected>Employee / POS Cashier</option>
            <option value="admin">Co-Administrator</option>
          </select>
        </div>
      </div>

      <button id="btn-hire-submit" type="submit" class="w-full py-2.5 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-sm font-semibold transition">
        Create Employee Account &amp; Issue Credentials
      </button>
    </form>
  </section>

  <!-- Security Audit Log -->
  <section class="lg:col-span-5 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Access Security Log</h2>
      <span class="px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-semibold">Live Audit</span>
    </div>
    <div class="p-5 space-y-3 max-h-80 overflow-y-auto">
      <?php foreach ($logs as $log):
          $badge = str_contains($log['action_type'], 'REVOKED') || str_contains($log['action_type'], 'BLOCKED')
              ? 'bg-red-100 text-red-800'
              : (str_contains($log['action_type'], 'HIRED') || str_contains($log['action_type'], 'RESTORED') || str_contains($log['action_type'], 'SETUP')
                  ? 'bg-emerald-100 text-emerald-800'
                  : 'bg-blue-100 text-blue-800');
      ?>
        <div class="pb-3 border-b border-slate-100 last:border-none last:pb-0">
          <div class="flex items-center justify-between gap-2">
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold <?= $badge ?>"><?= e($log['action_type']) ?></span>
            <span class="text-[11px] font-mono text-slate-400"><?= e(date('d M H:i', strtotime($log['created_at']))) ?></span>
          </div>
          <p class="text-xs font-medium text-slate-800 mt-1"><?= e($log['details']) ?></p>
          <p class="text-[11px] text-slate-500">By <?= e($log['actor_name']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<!-- Employee Accounts Table -->
<section class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
  <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
    <h2 class="font-bold text-slate-900">Staff Directory &amp; Login Control</h2>
    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-semibold"><?= count($staff) ?> Account(s)</span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
        <tr>
          <th class="px-5 py-3">Full Name</th>
          <th class="px-5 py-3">Username</th>
          <th class="px-5 py-3">Role</th>
          <th class="px-5 py-3">Status</th>
          <th class="px-5 py-3">Password Reset &amp; Access Action</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($staff as $emp):
            $isActive = ((int)$emp['is_active'] === 1);
            $isSelf = ((int)$emp['id'] === (int)$user['id']);
        ?>
          <tr class="<?= $isActive ? '' : 'bg-slate-50/80 text-slate-400' ?>">
            <td class="px-5 py-3.5 font-semibold text-slate-900"><?= e($emp['full_name']) ?></td>
            <td class="px-5 py-3.5 font-mono text-xs">@<?= e($emp['username']) ?></td>
            <td class="px-5 py-3.5"><?= $emp['role'] === 'admin' ? 'Administrator' : 'Employee / POS Cashier' ?></td>
            <td class="px-5 py-3.5">
              <?php if ($isActive): ?>
                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">Active</span>
              <?php else: ?>
                <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-800 text-xs font-semibold">Access Revoked</span>
              <?php endif; ?>
            </td>
            <td class="px-5 py-3.5">
              <?php if ($isSelf): ?>
                <span class="px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-semibold">Current Admin Session</span>
              <?php elseif ($isActive): ?>
                <div class="flex flex-wrap items-center gap-2">
                  <form method="POST" action="staff.php" class="inline-flex items-center gap-1.5">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" value="<?= (int)$emp['id'] ?>">
                    <input type="text" name="new_password" required minlength="6" placeholder="New pass" class="w-28 px-2.5 py-1 rounded-lg border border-slate-200 text-xs text-slate-800">
                    <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-200 hover:border-tealbrand-500 text-xs font-semibold text-slate-700">Reset</button>
                  </form>
                  <form method="POST" action="staff.php" class="inline">
                    <input type="hidden" name="action" value="revoke">
                    <input type="hidden" name="user_id" value="<?= (int)$emp['id'] ?>">
                    <button id="btn-revoke-<?= e($emp['username']) ?>" type="submit" class="px-3 py-1 rounded-lg bg-red-50 hover:bg-red-100 border border-red-200 text-red-700 text-xs font-semibold transition">
                      Sack / Revoke Access
                    </button>
                  </form>
                </div>
              <?php else: ?>
                <div class="flex items-center gap-3">
                  <span class="text-xs text-slate-500">Blocked from login</span>
                  <form method="POST" action="staff.php" class="inline">
                    <input type="hidden" name="action" value="restore">
                    <input type="hidden" name="user_id" value="<?= (int)$emp['id'] ?>">
                    <button id="btn-restore-<?= e($emp['username']) ?>" type="submit" class="px-3 py-1 rounded-lg border border-slate-200 hover:border-tealbrand-500 bg-white text-slate-700 text-xs font-semibold transition">
                      Restore Access
                    </button>
                  </form>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php render_footer(); ?>
