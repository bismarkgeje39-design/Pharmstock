<?php
require_once 'db.php';
require_once 'nav.php';

if (has_admin($conn)) {
    header('Location: login.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($full_name === '' || strlen($username) < 3 || str_contains($username, ' ')) {
        $error = 'Enter your Full Name and a Username (at least 3 characters, no spaces).';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match. Please confirm your password.';
    } else {
        $conn->begin_transaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)");
            $stmt->bind_param('sss', $username, $full_name, $hash);
            $stmt->execute();
            $adminId = (int)$conn->insert_id;

            // Seed initial pharmacy catalog & 14-day historical sales if suppliers table is empty
            $supCheck = $conn->query('SELECT COUNT(*) AS c FROM suppliers')->fetch_assoc();
            if ((int)$supCheck['c'] === 0) {
                $conn->query("INSERT INTO suppliers (name, contact_person, phone, lead_time_days) VALUES
                    ('Ernest Chemists Ltd', 'Ama Boateng', '+233 30 222 8810', 2),
                    ('Tobinco Pharmaceuticals', 'Samuel Adjei', '+233 30 278 4412', 3),
                    ('Kinapharma Ghana', 'Nana Yaw Osei', '+233 30 250 1190', 4)");

                $ernestId = (int)$conn->query("SELECT id FROM suppliers WHERE name='Ernest Chemists Ltd'")->fetch_assoc()['id'];
                $tobincoId = (int)$conn->query("SELECT id FROM suppliers WHERE name='Tobinco Pharmaceuticals'")->fetch_assoc()['id'];
                $kinaId = (int)$conn->query("SELECT id FROM suppliers WHERE name='Kinapharma Ghana'")->fetch_assoc()['id'];

                $conn->query("INSERT INTO drugs (batch_code, drug_name, category, cost_price, selling_price, stock_qty, reorder_level, expiry_date, supplier_id) VALUES
                    ('BT-2041', 'Artemether-Lumefantrine 20/120mg', 'Antimalarial', 24.00, 35.00, 16, 25, DATE_ADD(CURDATE(), INTERVAL 365 DAY), $ernestId),
                    ('BT-1988', 'Amoxicillin 500mg Caps', 'Antibiotic', 14.50, 22.00, 18, 30, DATE_ADD(CURDATE(), INTERVAL 21 DAY), $tobincoId),
                    ('BT-1842', 'Paracetamol 500mg Tabs', 'Analgesic', 4.50, 8.00, 450, 80, DATE_ADD(CURDATE(), INTERVAL 540 DAY), $kinaId),
                    ('BT-1803', 'Paracetamol Syrup 125mg/5ml', 'Analgesic', 9.00, 15.00, 14, 20, DATE_ADD(CURDATE(), INTERVAL 28 DAY), $kinaId),
                    ('BT-1793', 'Azithromycin 500mg Tabs', 'Antibiotic', 30.00, 45.00, 8, 20, DATE_ADD(CURDATE(), INTERVAL 240 DAY), $ernestId),
                    ('BT-1760', 'Vitamin C 1000mg Effervescent', 'Vitamin', 9.50, 15.00, 88, 25, DATE_ADD(CURDATE(), INTERVAL 420 DAY), $tobincoId),
                    ('BT-1710', 'Ibuprofen 400mg Tabs', 'Analgesic', 7.00, 12.00, 115, 30, DATE_ADD(CURDATE(), INTERVAL 310 DAY), $kinaId),
                    ('BT-1655', 'Metformin 500mg Tabs', 'Antidiabetic', 12.00, 18.00, 350, 50, DATE_ADD(CURDATE(), INTERVAL 270 DAY), $ernestId)");

                $drug1 = (int)$conn->query("SELECT id FROM drugs WHERE batch_code='BT-2041'")->fetch_assoc()['id'];
                $drug2 = (int)$conn->query("SELECT id FROM drugs WHERE batch_code='BT-1988'")->fetch_assoc()['id'];
                $drug3 = (int)$conn->query("SELECT id FROM drugs WHERE batch_code='BT-1842'")->fetch_assoc()['id'];
                $drug5 = (int)$conn->query("SELECT id FROM drugs WHERE batch_code='BT-1793'")->fetch_assoc()['id'];

                // Seed 14 days of historical sales so MIS charts and AI forecasts have real SQL data
                $inv = 2030;
                $methods = ['Mobile Money', 'Cash', 'Mobile Money', 'Card'];
                for ($d = 13; $d >= 1; $d--) {
                    $q1 = ($d <= 6) ? 5 : 3; // Rising antimalarial trend
                    $q2 = ($d <= 5) ? 4 : 2;
                    $q3 = 4 + ($d % 3);
                    $tot = round(($q1 * 35.00) + ($q2 * 22.00) + ($q3 * 8.00), 2);
                    $invNo = 'INV-' . $inv++;
                    $pm = $methods[$d % 4];

                    $conn->query("INSERT INTO sales (invoice_no, user_id, payment_method, total_amount, sale_date)
                        VALUES ('$invNo', $adminId, '$pm', $tot, DATE_SUB(NOW(), INTERVAL $d DAY))");
                    $sid = (int)$conn->insert_id;

                    $s1 = $q1 * 35.00;
                    $s2 = $q2 * 22.00;
                    $s3 = $q3 * 8.00;
                    $conn->query("INSERT INTO sale_items (sale_id, drug_id, quantity, unit_price, subtotal) VALUES
                        ($sid, $drug1, $q1, 35.00, $s1),
                        ($sid, $drug2, $q2, 22.00, $s2),
                        ($sid, $drug3, $q3, 8.00, $s3)");
                }

                // Today's initial sample invoice (#INV-2048)
                $conn->query("INSERT INTO sales (invoice_no, user_id, payment_method, total_amount, sale_date)
                    VALUES ('INV-2048', $adminId, 'Mobile Money', 115.00, NOW())");
                $todaySid = (int)$conn->insert_id;
                $conn->query("INSERT INTO sale_items (sale_id, drug_id, quantity, unit_price, subtotal) VALUES
                    ($todaySid, $drug1, 2, 35.00, 70.00),
                    ($todaySid, $drug2, 1, 22.00, 22.00),
                    ($todaySid, $drug3, 2, 8.00, 16.00)");

                // Initial AI Purchase Order drafts
                $conn->query("INSERT INTO purchase_orders (po_number, drug_id, supplier_id, order_qty, total_cost, status) VALUES
                    ('PO-901', $drug1, $ernestId, 120, 2880.00, 'Pending'),
                    ('PO-902', $drug2, $tobincoId, 80, 1160.00, 'Pending'),
                    ('PO-903', $drug5, $ernestId, 60, 1800.00, 'Pending')");
            }

            add_log($conn, 'ADMIN SETUP', "Administrator @$username registered and MySQL database initialized", $full_name);
            $conn->commit();

            // Ensure no stale cookie bypasses manual login
            unset($_SESSION['user_id']);
            set_flash('success', "Administrator account '@$username' created! Please log in with your username and password.");
            header('Location: login.php');
            exit;
        } catch (Throwable $ex) {
            $conn->rollback();
            $error = 'Setup error: ' . $ex->getMessage();
        }
    }
}

render_tailwind_head('First-Time Admin Setup | PharmStock', 'Register the Pharmacist Administrator account for PharmStock.');
?>
<body class="bg-slate-50 text-slate-900 antialiased">
  <main class="min-h-screen grid lg:grid-cols-12">
    <!-- Left Dark Teal Security & Setup Panel -->
    <section class="lg:col-span-5 bg-tealbrand-900 text-white p-8 lg:p-12 flex flex-col justify-between">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-tealbrand-400/20 border border-tealbrand-400/40 flex items-center justify-center text-tealbrand-400 font-bold text-xl">+</div>
        <div>
          <div class="font-bold text-lg tracking-tight">Pharm<span class="text-tealbrand-400">Stock</span></div>
          <div class="text-xs text-white/65">Pharmacy IS &amp; AI DSS</div>
        </div>
      </div>

      <div class="my-10 space-y-6 max-w-md">
        <h1 class="text-3xl lg:text-4xl font-bold tracking-tight leading-tight">First-Time Pharmacy Setup</h1>
        <p class="text-white/80 text-sm leading-relaxed">
          Create your Administrator account to unlock your pharmacy database. Once registered, you can sign in to manage inventory, hire employees, and revoke access anytime.
        </p>

        <div class="space-y-3">
          <div class="p-4 rounded-xl bg-white/5 border border-white/10">
            <h2 class="text-sm font-semibold">1. Create Owner Credentials</h2>
            <p class="text-xs text-white/70 mt-1">Only one initial Admin setup is allowed; after creation this page locks automatically.</p>
          </div>
          <div class="p-4 rounded-xl bg-white/5 border border-white/10">
            <h2 class="text-sm font-semibold">2. Hire &amp; Sack Staff Control</h2>
            <p class="text-xs text-white/70 mt-1">Issue usernames/passwords to employees and block deactivated logins immediately.</p>
          </div>
          <div class="p-4 rounded-xl bg-white/5 border border-white/10">
            <h2 class="text-sm font-semibold">3. Live MySQL / phpMyAdmin Storage</h2>
            <p class="text-xs text-white/70 mt-1">Initializes your suppliers, drug batches, and 14-day sales history for AI forecasting.</p>
          </div>
        </div>
      </div>

      <div class="text-xs text-white/55 border-t border-white/10 pt-4">
        Accra Central Pharmacy &bull; PHP + Tailwind CSS + MySQL
      </div>
    </section>

    <!-- Right Registration Form -->
    <section class="lg:col-span-7 flex items-center justify-center p-6 sm:p-10">
      <div class="w-full max-w-md space-y-5">
        <?php if ($error !== ''): ?>
          <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-medium" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
          <div class="text-center mb-6">
            <span class="inline-block px-3 py-1 rounded-full bg-emerald-50 text-tealbrand-600 text-[11px] font-bold uppercase tracking-wider mb-2">Initial System Setup</span>
            <h2 class="text-2xl font-bold text-slate-900">Create Admin Account</h2>
            <p class="text-sm text-slate-500 mt-1">Set up your username &amp; password, then log in</p>
          </div>

          <form method="POST" action="setup_admin.php" class="space-y-4">
            <div>
              <label for="input-fullname" class="block text-sm font-semibold text-slate-700 mb-1.5">Full Name</label>
              <input id="input-fullname" name="full_name" type="text" required placeholder="e.g., Dr. K. Mensah"
                     value="<?= e($_POST['full_name'] ?? '') ?>"
                     class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
            </div>

            <div>
              <label for="input-username" class="block text-sm font-semibold text-slate-700 mb-1.5">Admin Username</label>
              <input id="input-username" name="username" type="text" required minlength="3" placeholder="e.g., admin"
                     value="<?= e($_POST['username'] ?? '') ?>"
                     class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
            </div>

            <div class="grid sm:grid-cols-2 gap-3.5">
              <div>
                <label for="input-password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
                <input id="input-password" name="password" type="password" required minlength="6" placeholder="Min. 6 chars"
                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
              </div>
              <div>
                <label for="input-confirm" class="block text-sm font-semibold text-slate-700 mb-1.5">Confirm Password</label>
                <input id="input-confirm" name="confirm_password" type="password" required minlength="6" placeholder="Repeat password"
                       class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 focus:outline-none focus:border-tealbrand-500 focus:ring-2 focus:ring-tealbrand-500/20 text-sm">
              </div>
            </div>

            <button id="btn-setup-admin" type="submit"
                    class="w-full py-2.5 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white font-semibold text-sm transition shadow-sm">
              Create Admin Account &amp; Continue &rarr;
            </button>
          </form>
        </div>

        <p class="text-center text-xs text-slate-500">
          After saving, you will be redirected to the Staff Sign-In page to log in.
        </p>
      </div>
    </section>
  </main>
</body>
</html>
