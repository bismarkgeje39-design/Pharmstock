<?php
require_once 'db.php';
require_once 'nav.php';

$user = require_login($conn);
require_admin($user);

// Build 14-day weighted trend demand forecasts directly from MySQL sales history
$sqlForecast = "
SELECT
  d.id, d.batch_code, d.drug_name, d.cost_price, d.stock_qty, d.reorder_level, d.supplier_id,
  DATEDIFF(d.expiry_date, CURDATE()) AS days_to_expiry,
  s.name AS supplier_name,
  COALESCE(SUM(CASE WHEN sa.sale_date >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN si.quantity ELSE 0 END), 0) AS recent_7d,
  COALESCE(SUM(CASE WHEN sa.sale_date < DATE_SUB(NOW(), INTERVAL 7 DAY) AND sa.sale_date >= DATE_SUB(NOW(), INTERVAL 14 DAY) THEN si.quantity ELSE 0 END), 0) AS prior_7d
FROM drugs d
JOIN suppliers s ON s.id = d.supplier_id
LEFT JOIN sale_items si ON si.drug_id = d.id
LEFT JOIN sales sa ON sa.id = si.sale_id
GROUP BY d.id, d.batch_code, d.drug_name, d.cost_price, d.stock_qty, d.reorder_level, d.supplier_id, d.expiry_date, s.name
";
$rows = $conn->query($sqlForecast)->fetch_all(MYSQLI_ASSOC);

$forecasts = [];
foreach ($rows as $r) {
    $recentDaily = ((float)$r['recent_7d']) / 7.0;
    $priorDaily = ((float)$r['prior_7d']) / 7.0;
    $trendSlope = ($recentDaily - $priorDaily) * 0.5;
    $predictedDaily = max(0.5, $recentDaily + $trendSlope);

    $need14d = (int)ceil($predictedDaily * 14);
    $stockQty = (int)$r['stock_qty'];
    $reorder = (int)$r['reorder_level'];
    $daysLeft = max(1, (int)floor($stockQty / $predictedDaily));
    $recommendedQty = max(0, $need14d + $reorder - $stockQty);
    $estCost = round($recommendedQty * (float)$r['cost_price'], 2);

    if ($daysLeft <= 5 || $stockQty <= $reorder) {
        $risk = "High - {$daysLeft} Days";
        $riskColor = 'bg-red-100 text-red-800';
    } elseif ($daysLeft <= 12) {
        $risk = "Medium - {$daysLeft} Days";
        $riskColor = 'bg-amber-100 text-amber-800';
    } else {
        $risk = "Low - {$daysLeft} Days";
        $riskColor = 'bg-emerald-100 text-emerald-800';
    }

    $forecasts[] = [
        'drug_id' => (int)$r['id'],
        'supplier_id' => (int)$r['supplier_id'],
        'supplier_name' => $r['supplier_name'],
        'drug_name' => $r['drug_name'],
        'stock_qty' => $stockQty,
        'days_to_expiry' => (int)$r['days_to_expiry'],
        'need_14d' => $need14d,
        'days_left' => $daysLeft,
        'risk' => $risk,
        'risk_color' => $riskColor,
        'recommended_qty' => $recommendedQty,
        'est_cost' => $estCost,
    ];
}
usort($forecasts, static fn($a, $b) => $a['days_left'] <=> $b['days_left']);

// Handle Purchase Order actions & Ask PharmStock AI queries
$aiQuestion = '';
$aiAnswer = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_po') {
        $drugId = (int)($_POST['drug_id'] ?? 0);
        $supId = (int)($_POST['supplier_id'] ?? 0);
        $qty = max(10, (int)($_POST['order_qty'] ?? 50));
        $cost = (float)($_POST['total_cost'] ?? 0);
        $poNo = 'PO-' . rand(910, 9999);

        $ins = $conn->prepare("INSERT INTO purchase_orders (po_number, drug_id, supplier_id, order_qty, total_cost, status) VALUES (?, ?, ?, ?, ?, 'Pending')");
        $ins->bind_param('siiid', $poNo, $drugId, $supId, $qty, $cost);
        $ins->execute();
        add_log($conn, 'PO CREATED', "Drafted $poNo (+$qty packs)", $user['full_name']);
        set_flash('success', "Purchase Order $poNo drafted.");
        header('Location: ai_forecast.php');
        exit;
    } elseif ($action === 'approve_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        $conn->query("UPDATE purchase_orders SET status = 'Approved' WHERE id = $poId");
        add_log($conn, 'PO APPROVED', "Approved Purchase Order #$poId", $user['full_name']);
        set_flash('success', 'Purchase order approved.');
        header('Location: ai_forecast.php');
        exit;
    } elseif ($action === 'deliver_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        $po = $conn->query("SELECT * FROM purchase_orders WHERE id = $poId AND status != 'Delivered' LIMIT 1")->fetch_assoc();
        if ($po) {
            $conn->begin_transaction();
            $conn->query("UPDATE purchase_orders SET status = 'Delivered' WHERE id = $poId");
            $addQty = (int)$po['order_qty'];
            $dId = (int)$po['drug_id'];
            $conn->query("UPDATE drugs SET stock_qty = stock_qty + $addQty WHERE id = $dId");
            add_log($conn, 'PO DELIVERED', "Received {$po['po_number']} (+$addQty packs added to inventory)", $user['full_name']);
            $conn->commit();
            set_flash('success', "{$po['po_number']} marked Delivered and +$addQty packs added to stock!");
        }
        header('Location: ai_forecast.php');
        exit;
    } elseif ($action === 'ask_ai') {
        $aiQuestion = trim($_POST['question'] ?? '');
        if ($aiQuestion !== '') {
            $qLower = strtolower($aiQuestion);
            $urgent = array_slice(array_filter($forecasts, static fn($f) => $f['recommended_qty'] > 0), 0, 3);
            $topBudget = array_sum(array_map(static fn($u) => $u['est_cost'], $urgent));
            $expiring = array_filter($forecasts, static fn($f) => $f['days_to_expiry'] <= 60);
            $revToday = $conn->query('SELECT COALESCE(SUM(total_amount),0) AS r FROM sales WHERE DATE(sale_date)=CURDATE()')->fetch_assoc()['r'];

            $apiKey = getenv('GEMINI_API_KEY');
            if ($apiKey && function_exists('curl_init')) {
                $contextJson = json_encode(['today_revenue_ghc' => $revToday, 'urgent_restocks' => $urgent, 'expiring_60d' => array_values($expiring)]);
                $payload = json_encode(['contents' => [['parts' => [['text' => "You are PharmStock AI pharmacy assistant. Answer concisely using GH₵ from this live MySQL data: $contextJson\nQuestion: $aiQuestion"]]]]]);
                $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey));
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 8]);
                $resp = curl_exec($ch);
                curl_close($ch);
                $decoded = $resp ? json_decode($resp, true) : null;
                $aiAnswer = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
            }

            if ($aiAnswer === '') {
                if (str_contains($qLower, 'expir') || str_contains($qLower, 'waste')) {
                    if (count($expiring) === 0) {
                        $aiAnswer = 'Great news: zero batches are expiring within the next 60 days.';
                    } else {
                        $lines = array_map(static fn($e) => "• {$e['drug_name']} (expires in {$e['days_to_expiry']} days — {$e['stock_qty']} packs left)", $expiring);
                        $aiAnswer = "Near-Expiry Alert (Next 60 Days):\n" . implode("\n", $lines) . "\nRecommendation: Prioritize dispensing these batches first (FEFO) or offer short-term clearance.";
                    }
                } elseif (str_contains($qLower, 'revenue') || str_contains($qLower, 'sales') || str_contains($qLower, 'money')) {
                    $aiAnswer = "Today's live POS revenue is " . ghc($revToday) . ". Top priority restock items currently require an estimated " . ghc($topBudget) . " budget.";
                } else {
                    $lines = [];
                    foreach ($urgent as $idx => $u) {
                        $num = $idx + 1;
                        $lines[] = "{$num}. {$u['drug_name']} — {$u['days_left']} days left ({$u['stock_qty']} in stock). Recommended: +{$u['recommended_qty']} packs (" . ghc($u['est_cost']) . ")";
                    }
                    $aiAnswer = "Based on 14-day sales velocity & safety stock levels, here are your top urgent restock priorities:\n"
                        . implode("\n", $lines)
                        . "\nTotal Estimated Restock Budget: " . ghc($topBudget);
                }
            }
        }
    }
}

$pos = $conn->query('SELECT po.*, d.drug_name, s.name AS supplier_name FROM purchase_orders po JOIN drugs d ON d.id = po.drug_id JOIN suppliers s ON s.id = po.supplier_id ORDER BY po.id DESC')->fetch_all(MYSQLI_ASSOC);

render_header('AI Restock Forecast | PharmStock', 'AI Restock Forecast & Decision Support', '14-Day Demand Trend Predictions, Smart Reorder Queue & Ask PharmStock AI', 'ai', $user);
?>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Left 2/3: Forecast Table + Purchase Orders -->
  <div class="lg:col-span-8 space-y-6">
    <section class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
          <h2 class="font-bold text-slate-900">AI 14-Day Demand &amp; Stockout Forecast</h2>
          <p class="text-xs text-slate-500">Weighted 7-day trend velocity computed directly over MySQL sales items</p>
        </div>
        <span class="px-2.5 py-1 rounded-full bg-tealbrand-50 text-tealbrand-600 text-xs font-semibold">DSS Engine Live</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
            <tr>
              <th class="px-4 py-3">Drug Name</th>
              <th class="px-4 py-3">In Stock</th>
              <th class="px-4 py-3">14d Forecast</th>
              <th class="px-4 py-3">Stockout Risk</th>
              <th class="px-4 py-3">Reorder</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($forecasts as $f): ?>
              <tr>
                <td class="px-4 py-3 font-semibold text-slate-900"><?= e($f['drug_name']) ?></td>
                <td class="px-4 py-3"><?= (int)$f['stock_qty'] ?></td>
                <td class="px-4 py-3"><?= (int)$f['need_14d'] ?> packs</td>
                <td class="px-4 py-3">
                  <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $f['risk_color'] ?>"><?= e($f['risk']) ?></span>
                </td>
                <td class="px-4 py-3">
                  <?php if ($f['recommended_qty'] > 0): ?>
                    <form method="POST" action="ai_forecast.php" class="inline-flex items-center gap-2">
                      <input type="hidden" name="action" value="create_po">
                      <input type="hidden" name="drug_id" value="<?= $f['drug_id'] ?>">
                      <input type="hidden" name="supplier_id" value="<?= $f['supplier_id'] ?>">
                      <input type="hidden" name="order_qty" value="<?= $f['recommended_qty'] ?>">
                      <input type="hidden" name="total_cost" value="<?= $f['est_cost'] ?>">
                      <span class="text-xs font-bold text-slate-800">+<?= $f['recommended_qty'] ?></span>
                      <button type="submit" class="px-2.5 py-1 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-xs font-semibold transition">Draft PO</button>
                    </form>
                  <?php else: ?>
                    <span class="text-xs text-slate-400">Stocked</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="font-bold text-slate-900">Purchase Orders Workflow</h2>
        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-semibold"><?= count($pos) ?> Order(s)</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
            <tr>
              <th class="px-4 py-3">PO #</th>
              <th class="px-4 py-3">Drug &amp; Supplier</th>
              <th class="px-4 py-3">Qty &amp; Cost</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($pos as $po):
                $stColor = $po['status'] === 'Delivered' ? 'bg-emerald-100 text-emerald-800' : ($po['status'] === 'Approved' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800');
            ?>
              <tr>
                <td class="px-4 py-3 font-mono text-xs font-bold"><?= e($po['po_number']) ?></td>
                <td class="px-4 py-3">
                  <div class="font-semibold text-slate-900"><?= e($po['drug_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= e($po['supplier_name']) ?></div>
                </td>
                <td class="px-4 py-3 text-xs"><strong>+<?= (int)$po['order_qty'] ?></strong> &bull; <?= ghc($po['total_cost']) ?></td>
                <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $stColor ?>"><?= e($po['status']) ?></span></td>
                <td class="px-4 py-3">
                  <?php if ($po['status'] === 'Pending'): ?>
                    <form method="POST" action="ai_forecast.php" class="inline">
                      <input type="hidden" name="action" value="approve_po">
                      <input type="hidden" name="po_id" value="<?= (int)$po['id'] ?>">
                      <button type="submit" class="px-3 py-1 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-xs font-semibold">Approve Order</button>
                    </form>
                  <?php elseif ($po['status'] === 'Approved'): ?>
                    <form method="POST" action="ai_forecast.php" class="inline">
                      <input type="hidden" name="action" value="deliver_po">
                      <input type="hidden" name="po_id" value="<?= (int)$po['id'] ?>">
                      <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Mark Delivered (+Restock)</button>
                    </form>
                  <?php else: ?>
                    <span class="text-xs text-slate-400">Stocked</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- Right 1/3: Ask PharmStock AI Decision Assistant -->
  <aside class="lg:col-span-4 bg-white border border-slate-200 rounded-xl shadow-sm flex flex-col overflow-hidden h-fit">
    <div class="px-5 py-4 border-b border-slate-200 bg-tealbrand-900 text-white">
      <h2 class="font-bold text-base">Ask PharmStock AI</h2>
      <p class="text-xs text-white/75">Natural-language decision support grounded in your MySQL database</p>
    </div>

    <div class="p-5 space-y-4">
      <div class="flex flex-wrap gap-1.5">
        <button type="button" onclick="setAiPrompt('Which drugs will run out next week and how much budget do I need?')"
                class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-emerald-50 border border-slate-200 text-[11px] font-medium text-slate-700">
          Next week stockouts?
        </button>
        <button type="button" onclick="setAiPrompt('Which drugs are expiring within 60 days?')"
                class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-emerald-50 border border-slate-200 text-[11px] font-medium text-slate-700">
          Expiring soon?
        </button>
        <button type="button" onclick="setAiPrompt('How much revenue did we make today?')"
                class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-emerald-50 border border-slate-200 text-[11px] font-medium text-slate-700">
          Today's revenue?
        </button>
      </div>

      <?php if ($aiAnswer !== ''): ?>
        <div class="space-y-3">
          <div class="p-3 rounded-xl bg-slate-100 text-xs font-semibold text-slate-800 ml-6">
            <?= e($aiQuestion) ?>
          </div>
          <div id="ai-answer-box" class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-slate-800 whitespace-pre-line leading-relaxed">
            <?= e($aiAnswer) ?>
          </div>
        </div>
      <?php else: ?>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-500">
          Ask about stockout risks, restock budgets, expiring drugs, or today's sales performance.
        </div>
      <?php endif; ?>

      <form method="POST" action="ai_forecast.php" class="space-y-2.5 pt-2 border-t border-slate-100">
        <input type="hidden" name="action" value="ask_ai">
        <input id="input-ai-question" name="question" type="text" required
               value="<?= e($aiQuestion) ?>"
               placeholder="Ask about stockouts, expiry, or budget..."
               class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 text-sm focus:outline-none focus:border-tealbrand-500">
        <button id="btn-ask-ai" type="submit" class="w-full py-2 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 text-white text-sm font-semibold transition">
          Ask PharmStock AI
        </button>
      </form>
    </div>
  </aside>
</div>

<script>
  function setAiPrompt(text) {
    document.getElementById('input-ai-question').value = text;
  }
</script>

<?php render_footer(); ?>
