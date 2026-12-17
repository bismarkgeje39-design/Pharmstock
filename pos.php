<?php
require_once 'db.php';
require_once 'nav.php';

$user = require_login($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'complete_sale') {
    $cartItems = json_decode($_POST['cart_json'] ?? '[]', true);
    $method = $_POST['payment_method'] ?? 'Mobile Money';
    if (!in_array($method, ['Cash', 'Mobile Money', 'Card'], true)) {
        $method = 'Cash';
    }

    if (!is_array($cartItems) || count($cartItems) === 0) {
        set_flash('error', 'Cart is empty. Add at least one medication before completing a sale.');
        header('Location: pos.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        $verified = [];
        $subtotal = 0.0;

        foreach ($cartItems as $item) {
            $drugId = (int)($item['id'] ?? 0);
            $qty = (int)($item['qty'] ?? 0);
            if ($drugId <= 0 || $qty <= 0) {
                throw new RuntimeException('Invalid item quantity.');
            }

            $q = $conn->prepare('SELECT id, drug_name, selling_price, stock_qty FROM drugs WHERE id = ? FOR UPDATE');
            $q->bind_param('i', $drugId);
            $q->execute();
            $drug = $q->get_result()->fetch_assoc();

            if (!$drug || (int)$drug['stock_qty'] < $qty) {
                $avail = $drug ? (int)$drug['stock_qty'] : 0;
                $dName = $drug ? $drug['drug_name'] : 'Selected item';
                throw new RuntimeException("Insufficient stock for $dName (only $avail left).");
            }

            $lineTotal = round((float)$drug['selling_price'] * $qty, 2);
            $subtotal += $lineTotal;
            $verified[] = [
                'id' => (int)$drug['id'],
                'name' => $drug['drug_name'],
                'qty' => $qty,
                'price' => (float)$drug['selling_price'],
                'subtotal' => $lineTotal,
            ];
        }

        $totalAmount = round($subtotal * 1.05, 2); // Includes 5% NHIL/Tax
        $maxRow = $conn->query('SELECT COALESCE(MAX(id), 0) + 2048 AS seq FROM sales')->fetch_assoc();
        $invoiceNo = 'INV-' . (int)$maxRow['seq'];

        $insSale = $conn->prepare('INSERT INTO sales (invoice_no, user_id, payment_method, total_amount) VALUES (?, ?, ?, ?)');
        $insSale->bind_param('sisd', $invoiceNo, $user['id'], $method, $totalAmount);
        $insSale->execute();
        $saleId = (int)$conn->insert_id;

        $insItem = $conn->prepare('INSERT INTO sale_items (sale_id, drug_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)');
        $updStock = $conn->prepare('UPDATE drugs SET stock_qty = stock_qty - ? WHERE id = ?');

        foreach ($verified as $v) {
            $insItem->bind_param('iiidd', $saleId, $v['id'], $v['qty'], $v['price'], $v['subtotal']);
            $insItem->execute();

            $updStock->bind_param('ii', $v['qty'], $v['id']);
            $updStock->execute();
        }

        add_log($conn, 'POS SALE', "Sale #$invoiceNo completed via $method (" . ghc($totalAmount) . ')', $user['full_name']);
        $conn->commit();

        $_SESSION['last_receipt_id'] = $saleId;
        set_flash('success', "Sale #$invoiceNo completed (" . ghc($totalAmount) . ') and stock deducted in MySQL!');
    } catch (Throwable $ex) {
        $conn->rollback();
        set_flash('error', $ex->getMessage());
    }

    header('Location: pos.php');
    exit;
}

$drugs = $conn->query('SELECT id, batch_code, drug_name, category, selling_price, stock_qty, reorder_level, expiry_date FROM drugs WHERE stock_qty > 0 ORDER BY expiry_date ASC')->fetch_all(MYSQLI_ASSOC);
$recentSales = $conn->query('SELECT s.*, u.full_name FROM sales s JOIN users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 5')->fetch_all(MYSQLI_ASSOC);

$lastReceipt = null;
if (!empty($_SESSION['last_receipt_id'])) {
    $rid = (int)$_SESSION['last_receipt_id'];
    unset($_SESSION['last_receipt_id']);
    $rStmt = $conn->prepare('SELECT s.*, u.full_name FROM sales s JOIN users u ON u.id = s.user_id WHERE s.id = ? LIMIT 1');
    $rStmt->bind_param('i', $rid);
    $rStmt->execute();
    $lastReceipt = $rStmt->get_result()->fetch_assoc();
    if ($lastReceipt) {
        $iStmt = $conn->prepare('SELECT si.*, d.drug_name FROM sale_items si JOIN drugs d ON d.id = si.drug_id WHERE si.sale_id = ?');
        $iStmt->bind_param('i', $rid);
        $iStmt->execute();
        $lastReceipt['items'] = $iStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

render_header('POS Cashier | PharmStock', 'POS Cashier Terminal', 'Transaction Processing System (TPS) • FEFO Stock Deduction', 'pos', $user);
?>

<?php if ($lastReceipt): ?>
  <section class="bg-white border border-emerald-300 rounded-xl p-5 shadow-sm print:shadow-none">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3 mb-3">
      <div>
        <span class="text-xs font-bold uppercase text-tealbrand-600">Latest Receipt Saved</span>
        <h2 class="text-lg font-bold text-slate-900 font-mono">#<?= e($lastReceipt['invoice_no']) ?> &bull; <?= ghc($lastReceipt['total_amount']) ?></h2>
        <p class="text-xs text-slate-500">Paid via <?= e($lastReceipt['payment_method']) ?> &bull; Cashier: <?= e($lastReceipt['full_name']) ?></p>
      </div>
      <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg border border-slate-200 hover:border-tealbrand-500 text-xs font-semibold print:hidden">Print Receipt</button>
    </div>
    <div class="grid sm:grid-cols-3 gap-2 text-xs text-slate-700">
      <?php foreach ($lastReceipt['items'] as $it): ?>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200">
          <div class="font-semibold"><?= e($it['drug_name']) ?></div>
          <div class="text-slate-500">Qty: <?= (int)$it['quantity'] ?> &times; <?= ghc($it['unit_price']) ?> = <strong><?= ghc($it['subtotal']) ?></strong></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Left 2/3: Search, Filter & FEFO Drug Catalog -->
  <section class="lg:col-span-8 space-y-4">
    <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm space-y-3">
      <input id="pos-search" type="text" placeholder="Search drug name or batch code (FEFO sorted)..."
             class="w-full px-3.5 py-2.5 rounded-lg border border-slate-200 text-sm focus:outline-none focus:border-tealbrand-500">
      <div class="flex flex-wrap gap-2" id="pos-categories">
        <?php foreach (['All', 'Antimalarial', 'Antibiotic', 'Analgesic', 'Vitamin', 'Antidiabetic'] as $idx => $cat): ?>
          <button type="button" data-cat="<?= e($cat) ?>"
                  class="cat-pill px-3 py-1 rounded-full text-xs font-semibold border transition <?= $idx === 0 ? 'bg-tealbrand-900 text-white border-tealbrand-900' : 'bg-white text-slate-600 border-slate-200 hover:border-tealbrand-500' ?>">
            <?= e($cat) ?>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div id="pos-catalog" class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
      <?php foreach ($drugs as $d):
          $low = ((int)$d['stock_qty'] <= (int)$d['reorder_level']);
      ?>
        <article class="drug-card bg-white border border-slate-200 rounded-xl p-4 shadow-sm flex flex-col justify-between gap-3 hover:border-tealbrand-500 transition"
                 data-name="<?= e(strtolower($d['drug_name'] . ' ' . $d['batch_code'])) ?>"
                 data-cat="<?= e($d['category']) ?>">
          <div>
            <div class="flex items-center justify-between gap-2 mb-2">
              <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?= e($d['batch_code']) ?></span>
              <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold <?= $low ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                <?= (int)$d['stock_qty'] ?> left
              </span>
            </div>
            <h3 class="font-bold text-slate-900 text-sm leading-snug"><?= e($d['drug_name']) ?></h3>
            <p class="text-xs text-slate-500 mt-1"><?= e($d['category']) ?> &bull; Exp <?= e(date('m/Y', strtotime($d['expiry_date']))) ?></p>
          </div>

          <div class="flex items-center justify-between pt-2 border-t border-slate-100">
            <span class="font-bold text-slate-900"><?= ghc($d['selling_price']) ?></span>
            <button type="button"
                    data-id="<?= (int)$d['id'] ?>"
                    data-drug="<?= e($d['drug_name']) ?>"
                    data-price="<?= (float)$d['selling_price'] ?>"
                    data-stock="<?= (int)$d['stock_qty'] ?>"
                    class="add-cart-btn px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-tealbrand-500 hover:text-white text-slate-800 text-xs font-semibold transition">
              + Add
            </button>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Right 1/3: Current Sale Cart + Recent Invoices -->
  <aside class="lg:col-span-4 space-y-5">
    <section class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="font-bold text-slate-900">Current Sale Cart</h2>
        <span id="cart-count" class="px-2.5 py-0.5 rounded-full bg-tealbrand-50 text-tealbrand-600 text-xs font-bold">0 items</span>
      </div>

      <div id="cart-items" class="p-4 space-y-2.5 max-h-72 overflow-y-auto text-sm">
        <p class="text-slate-400 text-center py-6 text-xs">Click <strong>+ Add</strong> on any drug to start a sale.</p>
      </div>

      <form method="POST" action="pos.php" id="pos-checkout-form" class="p-4 bg-slate-50 border-t border-slate-200 space-y-3">
        <input type="hidden" name="action" value="complete_sale">
        <input type="hidden" name="cart_json" id="cart-json" value="[]">

        <div class="space-y-1 text-xs text-slate-600">
          <div class="flex justify-between"><span>Subtotal</span><span id="cart-subtotal" class="font-semibold">GH₵ 0.00</span></div>
          <div class="flex justify-between"><span>Tax / NHIL (5%)</span><span id="cart-tax" class="font-semibold">GH₵ 0.00</span></div>
          <div class="flex justify-between text-base font-bold text-slate-900 pt-1 border-t border-slate-200">
            <span>Total</span><span id="cart-total">GH₵ 0.00</span>
          </div>
        </div>

        <div>
          <label for="payment-method" class="block text-xs font-semibold text-slate-700 mb-1">Payment Method</label>
          <select id="payment-method" name="payment_method" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
            <option value="Mobile Money">Mobile Money</option>
            <option value="Cash">Cash</option>
            <option value="Card">Card</option>
          </select>
        </div>

        <button id="btn-complete-sale" type="submit" disabled
                class="w-full py-2.5 px-4 rounded-lg bg-tealbrand-500 hover:bg-tealbrand-600 disabled:opacity-45 disabled:cursor-not-allowed text-white text-sm font-semibold transition">
          Complete Sale &amp; Deduct Stock
        </button>
      </form>
    </section>

    <section class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-200">
        <h2 class="font-bold text-slate-900 text-sm">Recent POS Receipts</h2>
      </div>
      <div class="p-4 space-y-2.5 text-xs">
        <?php foreach ($recentSales as $rs): ?>
          <div class="flex items-center justify-between pb-2 border-b border-slate-100 last:border-none last:pb-0">
            <div>
              <div class="font-mono font-bold text-slate-800">#<?= e($rs['invoice_no']) ?></div>
              <div class="text-slate-500"><?= e($rs['payment_method']) ?> &bull; <?= e($rs['full_name']) ?></div>
            </div>
            <div class="font-bold text-slate-900"><?= ghc($rs['total_amount']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </aside>
</div>

<script>
  const cart = {};
  let activeCategory = 'All';

  function formatGhc(num) {
    return 'GH₵ ' + Number(num).toFixed(2);
  }

  function addToCart(id, name, price, maxQty) {
    if (!cart[id]) {
      cart[id] = { id, name, price, qty: 0, maxQty };
    }
    if (cart[id].qty < maxQty) {
      cart[id].qty += 1;
    }
    renderCart();
  }

  function changeQty(id, delta) {
    if (!cart[id]) return;
    cart[id].qty += delta;
    if (cart[id].qty <= 0) {
      delete cart[id];
    } else if (cart[id].qty > cart[id].maxQty) {
      cart[id].qty = cart[id].maxQty;
    }
    renderCart();
  }

  function renderCart() {
    const container = document.getElementById('cart-items');
    const items = Object.values(cart);
    let subtotal = 0;
    let totalCount = 0;

    if (items.length === 0) {
      container.innerHTML = '<p class="text-slate-400 text-center py-6 text-xs">Click <strong>+ Add</strong> on any drug to start a sale.</p>';
    } else {
      container.innerHTML = items.map(item => {
        const line = item.price * item.qty;
        subtotal += line;
        totalCount += item.qty;
        return `
          <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
            <div class="min-w-0">
              <div class="font-semibold text-slate-800 truncate">${item.name}</div>
              <div class="text-xs text-slate-500">${formatGhc(item.price)} &times; ${item.qty}</div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
              <button type="button" onclick="changeQty(${item.id}, -1)" class="w-6 h-6 rounded border border-slate-200 bg-white font-bold text-slate-700">-</button>
              <span class="w-5 text-center font-semibold text-xs">${item.qty}</span>
              <button type="button" onclick="changeQty(${item.id}, 1)" class="w-6 h-6 rounded border border-slate-200 bg-white font-bold text-slate-700">+</button>
            </div>
          </div>`;
      }).join('');
    }

    const tax = subtotal * 0.05;
    const total = subtotal + tax;
    document.getElementById('cart-count').textContent = totalCount + ' item(s)';
    document.getElementById('cart-subtotal').textContent = formatGhc(subtotal);
    document.getElementById('cart-tax').textContent = formatGhc(tax);
    document.getElementById('cart-total').textContent = formatGhc(total);
    document.getElementById('cart-json').value = JSON.stringify(items.map(i => ({ id: i.id, qty: i.qty })));
    document.getElementById('btn-complete-sale').disabled = (items.length === 0);
  }

  function filterCatalog() {
    const q = document.getElementById('pos-search').value.trim().toLowerCase();
    document.querySelectorAll('.drug-card').forEach(card => {
      const matchName = card.dataset.name.includes(q);
      const matchCat = (activeCategory === 'All' || card.dataset.cat === activeCategory);
      card.style.display = (matchName && matchCat) ? 'flex' : 'none';
    });
  }

  document.querySelectorAll('.add-cart-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      addToCart(
        Number(btn.dataset.id),
        btn.dataset.drug,
        Number(btn.dataset.price),
        Number(btn.dataset.stock)
      );
    });
  });

  document.getElementById('pos-search').addEventListener('input', filterCatalog);
  document.querySelectorAll('.cat-pill').forEach(btn => {
    btn.addEventListener('click', () => {
      activeCategory = btn.dataset.cat;
      document.querySelectorAll('.cat-pill').forEach(b => {
        const active = (b === btn);
        b.className = active
          ? 'cat-pill px-3 py-1 rounded-full text-xs font-semibold border bg-tealbrand-900 text-white border-tealbrand-900'
          : 'cat-pill px-3 py-1 rounded-full text-xs font-semibold border bg-white text-slate-600 border-slate-200 hover:border-tealbrand-500';
      });
      filterCatalog();
    });
  });
</script>

<?php render_footer(); ?>
