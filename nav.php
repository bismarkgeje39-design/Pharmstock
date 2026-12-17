<?php
function render_tailwind_head(string $title, string $description = 'PharmStock Pharmacy Information System'): void {
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= e($description) ?>">
  <title><?= e($title) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', '"Inter"', 'system-ui', 'sans-serif'],
            mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace'],
          },
          colors: {
            tealbrand: {
              950: '#092728',
              900: '#0F3D3E',
              800: '#154E50',
              700: '#1B6365',
              600: '#0D856D',
              500: '#109E82',
              400: '#14B89A',
            }
          }
        }
      }
    };
  </script>
</head>
    <?php
}

function render_header(string $title, string $heading, string $subtitle, string $active, array $user): void {
    render_tailwind_head($title);
    $isAdmin = ($user['role'] === 'admin');
    $initials = strtoupper(substr($user['full_name'], 0, 2));
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    $navClass = static function (string $key) use ($active): string {
        return $key === $active
            ? 'flex items-center justify-between px-3.5 py-2.5 rounded-lg bg-tealbrand-500 text-white font-semibold shadow-sm'
            : 'flex items-center justify-between px-3.5 py-2.5 rounded-lg text-white/80 hover:bg-white/10 hover:text-white transition';
    };
    ?>
<body class="bg-slate-50 text-slate-900 antialiased">
  <div class="min-h-screen flex">
    <!-- Persistent Dark Teal Sidebar -->
    <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full lg:translate-x-0 lg:static bg-tealbrand-900 text-white flex flex-col justify-between p-4 transition-transform duration-200 shrink-0">
      <div class="space-y-6">
        <div class="flex items-center gap-3 px-2 pt-1">
          <div class="w-10 h-10 rounded-xl bg-tealbrand-400/20 border border-tealbrand-400/40 flex items-center justify-center text-tealbrand-400 font-bold text-xl">+</div>
          <div>
            <div class="font-bold text-lg tracking-tight leading-tight">Pharm<span class="text-tealbrand-400">Stock</span></div>
            <div class="text-xs text-white/65">Pharmacy IS &amp; AI DSS</div>
          </div>
        </div>

        <nav class="space-y-1.5" aria-label="Main Navigation">
          <div class="px-3 text-[11px] font-bold uppercase tracking-wider text-white/45 mb-2">Operations &amp; AI</div>

          <?php if ($isAdmin): ?>
            <a id="nav-dashboard" href="dashboard.php" class="<?= $navClass('dashboard') ?>">
              <span>Dashboard</span>
              <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15">MIS</span>
            </a>
          <?php endif; ?>

          <a id="nav-pos" href="pos.php" class="<?= $navClass('pos') ?>">
            <span>POS Cashier</span>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15">TPS</span>
          </a>

          <?php if ($isAdmin): ?>
            <a id="nav-inventory" href="inventory.php" class="<?= $navClass('inventory') ?>">
              <span>Inventory &amp; DB</span>
              <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15">CRUD</span>
            </a>
            <a id="nav-ai" href="ai_forecast.php" class="<?= $navClass('ai') ?>">
              <span>AI Restock Forecast</span>
              <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15">AI</span>
            </a>
            <a id="nav-staff" href="staff.php" class="<?= $navClass('staff') ?>">
              <span>Staff &amp; Access</span>
              <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15">RBAC</span>
            </a>
          <?php else: ?>
            <div class="flex items-center justify-between px-3.5 py-2.5 rounded-lg text-white/45 text-sm">
              <span>Admin Controls</span>
              <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/10">Locked</span>
            </div>
          <?php endif; ?>
        </nav>
      </div>

      <div class="border-t border-white/15 pt-4 space-y-3">
        <div class="flex items-center gap-3 px-1">
          <div class="w-9 h-9 rounded-full bg-tealbrand-400/25 border border-tealbrand-400/50 flex items-center justify-center text-xs font-bold"><?= e($initials) ?></div>
          <div class="min-w-0">
            <div class="text-sm font-semibold truncate"><?= e($user['full_name']) ?></div>
            <div class="text-xs text-white/65 truncate">@<?= e($user['username']) ?> &bull; <?= $isAdmin ? 'Administrator' : 'Employee' ?></div>
          </div>
        </div>
        <a id="btn-logout" href="login.php?logout=1" class="block w-full text-center py-2 px-3 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-sm font-semibold transition">
          Sign Out
        </a>
      </div>
    </aside>

    <!-- Main Workspace -->
    <div class="flex-1 min-w-0 flex flex-col">
      <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center justify-between gap-4 sticky top-0 z-20">
        <div class="flex items-center gap-3">
          <button type="button" id="btn-sidebar-toggle" class="lg:hidden px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-700 text-sm font-semibold" aria-label="Toggle Menu">&#9776;</button>
          <div>
            <h1 class="text-xl font-bold tracking-tight text-slate-900"><?= e($heading) ?></h1>
            <p class="text-xs text-slate-500 mt-0.5"><?= e($subtitle) ?></p>
          </div>
        </div>
        <div class="hidden sm:flex items-center gap-2.5">
          <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            MySQL Connected (phpMyAdmin)
          </span>
          <span class="px-3 py-1.5 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-xs font-semibold">
            Accra Central Pharmacy
          </span>
        </div>
      </header>

      <main class="p-6 max-w-7xl w-full mx-auto flex-1 space-y-6">
        <?php if ($flash):
            $colors = [
                'success' => 'bg-emerald-50 border-emerald-200 text-emerald-900',
                'error'   => 'bg-red-50 border-red-200 text-red-900',
                'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
                'info'    => 'bg-blue-50 border-blue-200 text-blue-900',
            ];
            $cls = $colors[$flash['type']] ?? $colors['info'];
        ?>
          <div class="flash-banner flex items-center justify-between gap-3 px-4 py-3 rounded-xl border <?= $cls ?> text-sm font-medium shadow-sm" role="alert">
            <span><?= e($flash['msg']) ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none opacity-70 hover:opacity-100" aria-label="Dismiss">&times;</button>
          </div>
        <?php endif; ?>
    <?php
}

function render_footer(): void {
    ?>
      </main>
    </div>
  </div>
  <script>
    const sidebar = document.getElementById('app-sidebar');
    const toggleBtn = document.getElementById('btn-sidebar-toggle');
    if (sidebar && toggleBtn) {
      toggleBtn.addEventListener('click', () => sidebar.classList.toggle('-translate-x-full'));
    }
  </script>
</body>
</html>
    <?php
}
