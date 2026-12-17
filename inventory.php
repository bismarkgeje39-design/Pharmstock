<?php
require_once 'db.php';
require_once 'nav.php';

$user = require_login($conn);
require_admin($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_drug') {
        $batch = strtoupper(trim($_POST['batch_code'] ?? ''));
        $name = trim($_POST['drug_name'] ?? '');
        $cat = trim($_POST['category'] ?? 'Antimalarial');
        $cost = (float)($_POST['cost_price'] ?? 0);
        $price = (float)($_POST['selling_price'] ?? 0);
        $qty = (int)($_POST['stock_qty'] ?? 0);
        $reorder = (int)($_POST['reorder_level'] ?? 20);
        $expiry = trim($_POST['expiry_date'] ?? '');
        $supId = (int)($_POST['supplier_id'] ?? 0);

        if ($batch === '' || $name === '' || $price <= 0 || $expiry === '' || $supId <= 0) {
            set_flash('error', 'Please fill in all required drug batch details.');
        } else {
            $chk = $conn->prepare('SELECT id FROM drugs WHERE UPPER(batch_code) = ? LIMIT 1');
            $chk->bind_param('s', $batch);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('error', "Batch ID '$batch' already exists.");
            } else {
                $stmt = $conn->prepare('INSERT INTO drugs (batch_code, drug_name, category, cost_price, selling_price, stock_qty, reorder_level, expiry_date, supplier_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('sssddiisi', $batch, $name, $cat, $cost, $price, $qty, $reorder, $expiry, $supId);
                $stmt->execute();
                add_log($conn, 'BATCH ADDED', "Added $batch ($name, $qty packs @ " . ghc($price) . ')', $user['full_name']);
                set_flash('success', "Added batch $batch ($name) to MySQL database.");
            }
        }
    } elseif ($action === 'update_drug') {
        $drugId = (int)($_POST['drug_id'] ?? 0);
        $qty = max(0, (int)($_POST['stock_qty'] ?? 0));
        $price = (float)($_POST['selling_price'] ?? 0);

        if ($price <= 0) {
            set_flash('error', 'Selling price must be greater than zero.');
        } else {
            $stmt = $conn->prepare('UPDATE drugs SET stock_qty = ?, selling_price = ? WHERE id = ?');
            $stmt->bind_param('idi', $qty, $price, $drugId);
            $stmt->execute();
            add_log($conn, 'STOCK UPDATED', "Updated Drug #$drugId: qty=$qty, price=" . ghc($price), $user['full_name']);
            set_flash('success', 'Drug stock and price updated.');
        }
    } elseif ($action === 'delete_drug') {
        $drugId = (int)($_POST['drug_id'] ?? 0);
        $used1 = $conn->query("SELECT COUNT(*) AS c FROM sale_items WHERE drug_id = $drugId")->fetch_assoc()['c'];
        $used2 = $conn->query("SELECT COUNT(*) AS c FROM purchase_orders WHERE drug_id = $drugId")->fetch_assoc()['c'];

        if ((int)$used1 > 0 || (int)$used2 > 0) {
            $conn->query("UPDATE drugs SET stock_qty = 0 WHERE id = $drugId");
            add_log($conn, 'STOCK ZEROED', "Zeroed stock on Drug #$drugId (linked to historical receipts/POs)", $user['full_name']);
            set_flash('warning', 'Item has linked sales or purchase orders, so stock was set to 0 to keep audit history intact.');
        } else {
            $conn->query("DELETE FROM drugs WHERE id = $drugId");
            add_log($conn, 'BATCH REMOVED', "Deleted unused Drug #$drugId", $user['full_name']);
            set_flash('info', 'Drug batch deleted from database.');
        }
    } elseif ($action === 'add_supplier') {
        $name = trim($_POST['name'] ?? '');
        $contact = trim($_POST['contact_person'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $lead = max(1, (int)($_POST['lead_time_days'] ?? 3));

        if ($name === '' || $contact === '' || $phone === '') {
            set_flash('error', 'Please complete all supplier fields.');
        } else {
            $chk = $conn->prepare('SELECT id FROM suppliers WHERE LOWER(name) = LOWER(?) LIMIT 1');
            $chk->bind_param('s', $name);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('error', "Supplier '$name' is already registered.");
            } else {
                $stmt = $conn->prepare('INSERT INTO suppliers (name, contact_person, phone, lead_time_days) VALUES (?, ?, ?, ?)');
                $stmt->bind_param('sssi', $name, $contact, $phone, $lead);
                $stmt->execute();
                add_log($conn, 'SUPPLIER ADDED', "Registered supplier: $name", $user['full_name']);
                set_flash('success', "Supplier '$name' added.");
            }
        }
    }

    header('Location: inventory.php');
    exit;
}

$drugs = $conn->query('SELECT d.*, s.name AS supplier_name, DATEDIFF(d.expiry_date, CURDATE()) AS days_left FROM drugs d JOIN suppliers s ON s.id = d.supplier_id ORDER BY d.expiry_date ASC')->fetch_all(MYSQLI_ASSOC);
$suppliers = $conn->query('SELECT * FROM suppliers ORDER BY name ASC')->fetch_all(MYSQLI_ASSOC);
$logs = $conn->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 8')->fetch_all(MYSQLI_ASSOC);

render_header('Inventory & Database | PharmStock', 'Inventory & Database Records', 'Full Administrator control over drug batches, suppliers & audit logs', 'inventory', $user);
?>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Add Drug Batch Form -->
  <section class="lg:col-span-7 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Add New Drug Batch</h2>
      <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">MySQL Insert</span>
    </div>
    <form method="POST" action="inventory.php" class="p-5 space-y-3.5">
      <input type="hidden" name="action" value="add_drug">
      <div class="grid sm:grid-cols-3 gap-3">
        <div>
          <label for="input-batch" class="block text-xs font-semibold text-slate-700 mb-1">Batch ID</label>
          <input id="input-batch" name="batch_code" type="text" required placeholder="BT-2105" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div class="sm:col-span-2">
          <label for="input-drug-name" class="block text-xs font-semibold text-slate-700 mb-1">Drug Name</label>
          <input id="input-drug-name" name="drug_name" type="text" required placeholder="e.g., Ciprofloxacin 500mg Tabs" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
      </div>

      <div class="grid sm:grid-cols-4 gap-3">
        <div>
          <label for="input-category" class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
          <select id="input-category" name="category" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
            <option>Antimalarial</option>
            <option>Antibiotic</option>
            <option>Analgesic</option>
            <option>Vitamin</option>
            <option>Antidiabetic</option>
          </select>
        </div>
        <div>
          <label for="input-cost" class="block text-xs font-semibold text-slate-700 mb-1">Cost (GH₵)</label>
          <input id="input-cost" name="cost_price" type="number" step="0.01" min="0" required placeholder="12.00" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div>
          <label for="input-price" class="block text-xs font-semibold text-slate-700 mb-1">Selling (GH₵)</label>
          <input id="input-price" name="selling_price" type="number" step="0.01" min="0.1" required placeholder="18.00" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div>
          <label for="input-qty" class="block text-xs font-semibold text-slate-700 mb-1">Stock Qty</label>
          <input id="input-qty" name="stock_qty" type="number" min="0" required placeholder="100" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
      </div>

      <div class="grid sm:grid-cols-3 gap-3">
        <div>
          <label for="input-reorder" class="block text-xs font-semibold text-slate-700 mb-1">Reorder Level</label>
          <input id="input-reorder" name="reorder_level" type="number" min="1" value="25" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div>
          <label for="input-expiry" class="block text-xs font-semibold text-slate-700 mb-1">Expiry Date</label>
          <input id="input-expiry" name="expiry_date" type="date" required class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div>
          <label for="input-supplier" class="block text-xs font-semibold text-slate-700 mb-1">Supplier</label>
          <select id="input-supplier" name="supplier_id" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
            <?php foreach ($suppliers as $sup): ?>
              <option value="<?= (int)$sup['id'] ?>"><?= e($sup['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <button id="btn-add-drug" type="submit" class="w-full py-2.5 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-sm font-semibold transition">
        + Add Drug Batch to MySQL
      </button>
    </form>
  </section>

  <!-- Register Supplier Form -->
  <section class="lg:col-span-5 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Register Supplier</h2>
      <span class="px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-semibold"><?= count($suppliers) ?> Suppliers</span>
    </div>
    <form method="POST" action="inventory.php" class="p-5 space-y-3.5">
      <input type="hidden" name="action" value="add_supplier">
      <div>
        <label for="input-sup-name" class="block text-xs font-semibold text-slate-700 mb-1">Supplier Name</label>
        <input id="input-sup-name" name="name" type="text" required placeholder="e.g., Danadams Pharmaceuticals" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label for="input-sup-contact" class="block text-xs font-semibold text-slate-700 mb-1">Contact Person</label>
          <input id="input-sup-contact" name="contact_person" type="text" required placeholder="Kofi Appiah" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
        <div>
          <label for="input-sup-phone" class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
          <input id="input-sup-phone" name="phone" type="text" required placeholder="+233 30 000 0000" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
        </div>
      </div>
      <div>
        <label for="input-sup-lead" class="block text-xs font-semibold text-slate-700 mb-1">Delivery Lead Time (Days)</label>
        <input id="input-sup-lead" name="lead_time_days" type="number" min="1" value="3" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm">
      </div>
      <button id="btn-add-supplier" type="submit" class="w-full py-2 px-4 rounded-lg border border-slate-200 hover:border-tealbrand-500 bg-white text-slate-800 text-sm font-semibold transition">
        + Save Supplier
      </button>
    </form>
  </section>
</div>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Inventory Table -->
  <section class="lg:col-span-8 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Drug Batches Inventory (FEFO Sorted)</h2>
      <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold"><?= count($drugs) ?> Batches</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Batch</th>
            <th class="px-4 py-3">Drug &amp; Supplier</th>
            <th class="px-4 py-3">Expiry</th>
            <th class="px-4 py-3">Qty &amp; Price (GH₵)</th>
            <th class="px-4 py-3">Remove</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($drugs as $d):
              $nearExp = ((int)$d['days_left'] <= 60);
              $low = ((int)$d['stock_qty'] <= (int)$d['reorder_level']);
          ?>
            <tr>
              <td class="px-4 py-3 font-mono text-xs font-semibold"><?= e($d['batch_code']) ?></td>
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-900"><?= e($d['drug_name']) ?></div>
                <div class="text-xs text-slate-500"><?= e($d['category']) ?> &bull; <?= e($d['supplier_name']) ?></div>
                <?php if ($low): ?>
                  <span class="inline-block mt-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-semibold">Low Stock</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?php if ($nearExp): ?>
                  <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-800 text-xs font-semibold"><?= e(date('d M Y', strtotime($d['expiry_date']))) ?></span>
                <?php else: ?>
                  <span class="text-xs text-slate-700"><?= e(date('d M Y', strtotime($d['expiry_date']))) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <form method="POST" action="inventory.php" class="flex items-center gap-1.5">
                  <input type="hidden" name="action" value="update_drug">
                  <input type="hidden" name="drug_id" value="<?= (int)$d['id'] ?>">
                  <input type="number" name="stock_qty" min="0" value="<?= (int)$d['stock_qty'] ?>" class="w-16 px-2 py-1 rounded border border-slate-200 text-xs">
                  <input type="number" step="0.01" min="0.1" name="selling_price" value="<?= number_format((float)$d['selling_price'], 2, '.', '') ?>" class="w-20 px-2 py-1 rounded border border-slate-200 text-xs">
                  <button type="submit" class="px-2.5 py-1 rounded border border-slate-200 hover:border-tealbrand-500 text-xs font-semibold">Save</button>
                </form>
              </td>
              <td class="px-4 py-3">
                <form method="POST" action="inventory.php">
                  <input type="hidden" name="action" value="delete_drug">
                  <input type="hidden" name="drug_id" value="<?= (int)$d['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded bg-red-50 hover:bg-red-100 border border-red-200 text-red-700 text-xs font-semibold">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Live Database Audit Log -->
  <section class="lg:col-span-4 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Database Audit Log</h2>
      <span class="px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-semibold">Live</span>
    </div>
    <div class="p-5 space-y-3">
      <?php foreach ($logs as $log): ?>
        <div class="pb-3 border-b border-slate-100 last:border-none last:pb-0">
          <div class="flex items-center justify-between gap-2">
            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold"><?= e($log['action_type']) ?></span>
            <span class="text-[11px] font-mono text-slate-400"><?= e(date('H:i', strtotime($log['created_at']))) ?></span>
          </div>
          <p class="text-xs font-medium text-slate-800 mt-1"><?= e($log['details']) ?></p>
          <p class="text-[11px] text-slate-500"><?= e($log['actor_name']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<?php render_footer(); ?>
