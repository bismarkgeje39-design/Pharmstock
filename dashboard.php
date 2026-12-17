<?php
require_once 'db.php';
require_once 'nav.php';

$user = require_login($conn);
require_admin($user);

// CSV Management Report Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pharmstock_mis_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Batch Code', 'Drug Name', 'Category', 'Stock Qty', 'Reorder Level', 'Selling Price (GHC)', 'Expiry Date', 'Supplier']);
    $rows = $conn->query('SELECT d.*, s.name AS supplier_name FROM drugs d JOIN suppliers s ON s.id = d.supplier_id ORDER BY d.expiry_date ASC');
    while ($r = $rows->fetch_assoc()) {
        fputcsv($out, [$r['batch_code'], $r['drug_name'], $r['category'], $r['stock_qty'], $r['reorder_level'], $r['selling_price'], $r['expiry_date'], $r['supplier_name']]);
    }
    fclose($out);
    exit;
}

$todayStats = $conn->query('SELECT COALESCE(SUM(total_amount), 0) AS rev, COUNT(*) AS cnt FROM sales WHERE DATE(sale_date) = CURDATE()')->fetch_assoc();
$allDrugs = $conn->query('SELECT d.*, s.name AS supplier_name, DATEDIFF(d.expiry_date, CURDATE()) AS days_left FROM drugs d JOIN suppliers s ON s.id = d.supplier_id ORDER BY d.expiry_date ASC')->fetch_all(MYSQLI_ASSOC);

$lowStock = array_filter($allDrugs, static fn($d) => (int)$d['stock_qty'] <= (int)$d['reorder_level']);
$nearExpiry = array_filter($allDrugs, static fn($d) => (int)$d['days_left'] <= 60);
$alerts = array_filter($allDrugs, static fn($d) => (int)$d['stock_qty'] <= (int)$d['reorder_level'] || (int)$d['days_left'] <= 60);

// 7-day daily revenue chart data
$dailySales = $conn->query('SELECT DATE(sale_date) AS day, SUM(total_amount) AS total FROM sales WHERE sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(sale_date) ORDER BY day ASC')->fetch_all(MYSQLI_ASSOC);
$maxDayRev = 1.0;
foreach ($dailySales as $ds) {
    if ((float)$ds['total'] > $maxDayRev) $maxDayRev = (float)$ds['total'];
}

// Category stock breakdown
$catRows = $conn->query('SELECT category, SUM(stock_qty) AS units, SUM(stock_qty * cost_price) AS asset_val FROM drugs GROUP BY category ORDER BY asset_val DESC')->fetch_all(MYSQLI_ASSOC);
$totalAssetVal = array_sum(array_map(static fn($c) => (float)$c['asset_val'], $catRows)) ?: 1.0;

$logs = $conn->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 6')->fetch_all(MYSQLI_ASSOC);

render_header('MIS Dashboard | PharmStock', 'Pharmacy Operations Dashboard', 'Management Information System (MIS) • Live MySQL Analytics', 'dashboard', $user);
?>

<div class="flex flex-wrap items-center justify-between gap-3 bg-white border border-slate-200 border-l-4 border-l-tealbrand-500 rounded-xl p-4 shadow-sm">
  <div>
    <h2 class="text-sm font-bold text-slate-900">Executive MIS Overview</h2>
    <p class="text-xs text-slate-600">Real-time operational revenue, therapeutic inventory distribution, and expiry risk alerts from MySQL.</p>
  </div>
  <div class="flex items-center gap-2">
    <a href="dashboard.php?export=csv" class="px-3.5 py-2 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-xs font-semibold transition">Export MIS Report (CSV)</a>
    <a href="ai_forecast.php" class="px-3.5 py-2 rounded-lg border border-slate-200 hover:border-tealbrand-500 bg-white text-slate-700 text-xs font-semibold transition">AI Forecast &rarr;</a>
  </div>
</div>

<!-- 4 KPI Cards -->
<section class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4" aria-label="Key Performance Indicators">
  <article class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <p class="text-xs font-semibold text-slate-500">Today's Revenue</p>
    <p class="text-2xl font-bold text-slate-900 mt-1"><?= ghc($todayStats['rev']) ?></p>
    <span class="inline-block mt-2 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold"><?= (int)$todayStats['cnt'] ?> sale(s) today</span>
  </article>

  <article class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <p class="text-xs font-semibold text-slate-500">Active Drug Batches</p>
    <p class="text-2xl font-bold text-slate-900 mt-1"><?= count($allDrugs) ?> Batches</p>
    <p class="text-xs text-slate-500 mt-2"><?= array_sum(array_column($allDrugs, 'stock_qty')) ?> total packs in stock</p>
  </article>

  <article class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <p class="text-xs font-semibold text-slate-500">Low-Stock Alerts</p>
    <p class="text-2xl font-bold text-slate-900 mt-1"><?= count($lowStock) ?> Items</p>
    <span class="inline-block mt-2 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">Needs restock</span>
  </article>

  <article class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <p class="text-xs font-semibold text-slate-500">Near-Expiry Batches</p>
    <p class="text-2xl font-bold text-slate-900 mt-1"><?= count($nearExpiry) ?> Batches</p>
    <span class="inline-block mt-2 px-2.5 py-0.5 rounded-full bg-red-100 text-red-800 text-xs font-semibold">Expiring &le; 60 days</span>
  </article>
</section>

<!-- Charts Row -->
<div class="grid lg:grid-cols-12 gap-6">
  <section class="lg:col-span-7 bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <div class="flex items-center justify-between mb-4">
      <h2 class="font-bold text-slate-900">7-Day Pharmacy Sales Revenue</h2>
      <span class="text-xs text-slate-500">Live TPS Totals (GH₵)</span>
    </div>
    <div class="grid grid-cols-7 gap-3 items-end h-44 pt-4 border-b border-slate-200">
      <?php foreach ($dailySales as $ds):
          $pct = max(12, (int)round(((float)$ds['total'] / $maxDayRev) * 100));
      ?>
        <div class="flex flex-col items-center justify-end h-full gap-1.5">
          <span class="text-[10px] font-semibold text-slate-600"><?= number_format((float)$ds['total'], 0) ?></span>
          <div class="w-full max-w-[36px] rounded-t-md bg-tealbrand-500 hover:bg-tealbrand-600 transition" style="height: <?= $pct ?>%" title="<?= ghc($ds['total']) ?>"></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="grid grid-cols-7 gap-3 mt-2 text-center">
      <?php foreach ($dailySales as $ds): ?>
        <span class="text-[11px] font-medium text-slate-500"><?= e(date('D', strtotime($ds['day']))) ?></span>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="lg:col-span-5 bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
    <div class="flex items-center justify-between mb-4">
      <h2 class="font-bold text-slate-900">Inventory Asset by Category</h2>
      <span class="text-xs font-semibold text-tealbrand-600"><?= ghc($totalAssetVal) ?></span>
    </div>
    <div class="space-y-3.5">
      <?php foreach ($catRows as $cr):
          $share = round(((float)$cr['asset_val'] / $totalAssetVal) * 100);
      ?>
        <div>
          <div class="flex justify-between text-xs font-semibold text-slate-700 mb-1">
            <span><?= e($cr['category']) ?> (<?= (int)$cr['units'] ?> units)</span>
            <span><?= $share ?>%</span>
          </div>
          <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full bg-tealbrand-500" style="width: <?= $share ?>%"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<!-- Alerts + Recent Audit Log -->
<div class="grid lg:grid-cols-12 gap-6">
  <section class="lg:col-span-8 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Critical Low-Stock &amp; Expiry Alerts</h2>
      <a href="inventory.php" class="text-xs font-semibold text-tealbrand-600 hover:underline">Manage Inventory &rarr;</a>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
          <tr>
            <th class="px-5 py-3">Drug Name</th>
            <th class="px-5 py-3">Batch</th>
            <th class="px-5 py-3">Expiry</th>
            <th class="px-5 py-3">Qty Left</th>
            <th class="px-5 py-3">Alert</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($alerts as $al): ?>
            <tr>
              <td class="px-5 py-3 font-semibold text-slate-900"><?= e($al['drug_name']) ?></td>
              <td class="px-5 py-3 font-mono text-xs"><?= e($al['batch_code']) ?></td>
              <td class="px-5 py-3 text-xs"><?= e(date('d M Y', strtotime($al['expiry_date']))) ?></td>
              <td class="px-5 py-3"><?= (int)$al['stock_qty'] ?></td>
              <td class="px-5 py-3">
                <?php if ((int)$al['days_left'] <= 60): ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-red-100 text-red-800 text-xs font-semibold">Expiring in <?= (int)$al['days_left'] ?>d</span>
                <?php else: ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">Low Stock</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="lg:col-span-4 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Recent Audit Activity</h2>
      <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">Live</span>
    </div>
    <div class="p-5 space-y-3">
      <?php foreach ($logs as $log): ?>
        <div class="pb-3 border-b border-slate-100 last:border-none last:pb-0">
          <div class="flex justify-between text-[11px]">
            <span class="font-bold text-slate-700"><?= e($log['action_type']) ?></span>
            <span class="font-mono text-slate-400"><?= e(date('H:i', strtotime($log['created_at']))) ?></span>
          </div>
          <p class="text-xs text-slate-700 mt-0.5"><?= e($log['details']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<?php render_footer(); ?>
