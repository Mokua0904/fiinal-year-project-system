<?php
// eckose_pos/includes/sidebar.php
// Renders: <aside> sidebar + topbar + opens <main>.
// Closes: NOTHING — footer.php handles closes.

$role         = $_SESSION['role'] ?? 'Cashier';
$current_page = basename($_SERVER['PHP_SELF']);
$username     = $_SESSION['username'] ?? 'User';

// Page titles map
$page_titles = [
    'dashboard.php'        => 'Dashboard',
    'pos.php'              => 'Point of sale',
    'pos_receipt.php'      => 'Receipt',
    'orders.php'           => 'Online orders',
    'inventory.php'        => 'Inventory',
    'purchase_orders.php'  => 'Purchase orders',
    'suppliers.php'        => 'Suppliers',
    'branches.php'         => 'Branches',
    'customers.php'        => 'Customers',
    'reports.php'          => 'Reports',
    'report_cashiers.php'  => 'Cashier Performance', // <-- NEW
    'alerts.php'           => 'Alerts',
    'users.php'            => 'System users',
];
$page_title = $page_titles[$current_page] ?? ucfirst(str_replace(['.php', '_'], ['', ' '], $current_page));

// Low-stock badge count (Admin only)
$low_stock_count = 0;
if ($role === 'Admin' && isset($pdo)) {
    try {
        $stmt_alerts = $pdo->query("
            SELECT COUNT(*) FROM products
            WHERE stock_quantity <= COALESCE(NULLIF(reorder_point, 0), min_stock_level)
        ");
        $low_stock_count = (int)$stmt_alerts->fetchColumn();
    } catch (Throwable $e) {
        // Fallback query if reorder_point column doesn't exist yet
        try {
            $stmt_alerts = $pdo->query("SELECT COUNT(*) FROM products WHERE stock_quantity <= min_stock_level");
            $low_stock_count = (int)$stmt_alerts->fetchColumn();
        } catch (Throwable $e2) {
            $low_stock_count = 0;
        }
    }
}

// Pending PO count for badge (Admin only)
$pending_po_count = 0;
if ($role === 'Admin' && isset($pdo)) {
    try {
        $stmt_po = $pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status = 'draft'");
        $pending_po_count = (int)$stmt_po->fetchColumn();
    } catch (Throwable $e) {
        $pending_po_count = 0;
    }
}
?>
<style>
/* ============================================================
   Sidebar + topbar chrome — Square system
   ============================================================ */

.sq-sidebar {
    width: 248px;
    flex-shrink: 0;
    background: #ffffff;
    border-right: 1px solid #d9d9d9;
    display: flex;
    flex-direction: column;
    z-index: 30;
    height: 100vh;
}
.sq-sidebar__brand {
    height: 64px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 20px;
    border-bottom: 1px solid #d9d9d9;
    text-decoration: none;
    color: #1a1a1a;
    flex-shrink: 0;
}
.sq-sidebar__brand-mark {
    width: 28px; height: 28px;
    border-radius: 4px;
    background: #1a1a1a;
    position: relative;
    flex-shrink: 0;
}
.sq-sidebar__brand-mark::after {
    content: '';
    position: absolute;
    inset: 8px;
    background: #ffffff;
    border-radius: 1px;
}
.sq-sidebar__brand-name {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 500;
    font-size: 15px;
    letter-spacing: -0.012em;
}
.sq-sidebar__nav {
    flex: 1;
    overflow-y: auto;
    padding: 8px 12px 16px;
}
.sq-sidebar__nav::-webkit-scrollbar { width: 6px; }
.sq-sidebar__nav::-webkit-scrollbar-thumb { background: #d9d9d9; border-radius: 6px; }
.sq-sidebar__section {
    padding: 16px 12px 6px;
    font-size: 11px;
    font-weight: 500;
    color: #737373;
    text-transform: uppercase;
    letter-spacing: 0.06em;
}
.sq-sidebar__link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 9px 12px;
    border-radius: 4px;
    color: #737373;
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
    transition: background-color .12s, color .12s;
    margin-bottom: 2px;
}
.sq-sidebar__link i {
    width: 18px;
    text-align: center;
    font-size: 15px;
    color: #737373;
    transition: color .12s;
    flex-shrink: 0;
}
.sq-sidebar__link:hover {
    background: #f2f2f2;
    color: #1a1a1a;
}
.sq-sidebar__link:hover i { color: #1a1a1a; }
.sq-sidebar__link.is-active {
    background: rgba(0, 106, 255, .06);
    color: #006aff;
}
.sq-sidebar__link.is-active i { color: #006aff; }
.sq-sidebar__badge {
    margin-left: auto;
    background: #006aff;
    color: #fff;
    font-size: 11px;
    font-weight: 500;
    padding: 2px 8px;
    border-radius: 20px;
    min-width: 20px;
    text-align: center;
    line-height: 1.3;
}
.sq-sidebar__badge--error {
    background: #d92d20;
}
.sq-sidebar__foot {
    padding: 12px;
    border-top: 1px solid #d9d9d9;
    flex-shrink: 0;
}
.sq-sidebar__foot a {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 12px;
    border-radius: 4px;
    border: 1px solid #d9d9d9;
    color: #737373;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
    transition: border-color .12s, color .12s;
}
.sq-sidebar__foot a:hover {
    border-color: #1a1a1a;
    color: #1a1a1a;
}

/* Main column */
.sq-main {
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    min-width: 0;
    height: 100vh;
}

/* Topbar */
.sq-topbar {
    height: 64px;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 30px;
    flex-shrink: 0;
    position: relative;
    z-index: 20;
}
.sq-topbar__title {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400;
    font-size: 20px;
    letter-spacing: -0.29px;
    color: #1a1a1a;
    margin: 0;
}
.sq-topbar__right {
    display: flex;
    align-items: center;
    gap: 8px;
    position: relative;
}
.sq-topbar__user {
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    padding: 6px 10px;
    border-radius: 4px;
    transition: background-color .12s;
    border: 0;
    background: transparent;
    font-family: inherit;
}
.sq-topbar__user:hover { background: #f2f2f2; }
.sq-topbar__user-info { text-align: right; line-height: 1.3; }
.sq-topbar__user-info .name {
    font-size: 13px;
    font-weight: 500;
    color: #1a1a1a;
    margin: 0;
}
.sq-topbar__user-info .role {
    font-size: 11px;
    color: #737373;
    margin: 0;
}
.sq-topbar__avatar {
    width: 32px; height: 32px;
    border-radius: 32px;
    background: rgba(0, 106, 255, .08);
    color: #006aff;
    display: grid;
    place-items: center;
    font-family: 'Inter Tight', sans-serif;
    font-weight: 500;
    font-size: 13px;
    flex-shrink: 0;
}

/* User menu */
.sq-user-menu {
    position: absolute;
    top: 56px;
    right: 0;
    width: 220px;
    background: #ffffff;
    border-radius: 24px;
    overflow: hidden;
    z-index: 50;
    box-shadow: 0 4px 16px rgba(0, 0, 0, .08), 0 1px 4px rgba(0, 0, 0, .06);
}
.sq-user-menu[hidden] { display: none; }
.sq-user-menu__head {
    padding: 14px 16px;
    border-bottom: 1px solid #d9d9d9;
}
.sq-user-menu__head-label {
    font-size: 11px;
    color: #737373;
    margin: 0 0 2px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.sq-user-menu__head-name {
    font-size: 13px;
    font-weight: 500;
    color: #1a1a1a;
    margin: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.sq-user-menu__link {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 16px;
    font-size: 13px;
    color: #d92d20;
    text-decoration: none;
    transition: background-color .12s;
}
.sq-user-menu__link:hover { background: rgba(217, 45, 32, .06); }

/* Content area */
.sq-content {
    flex: 1;
    overflow-y: auto;
    background: #f2f2f2;
    min-height: 0;
}
.sq-content::-webkit-scrollbar { width: 8px; }
.sq-content::-webkit-scrollbar-thumb { background: #d9d9d9; border-radius: 8px; }

/* Responsive */
@media (max-width: 768px) {
    .sq-sidebar { display: none; }
    .sq-topbar { padding: 0 16px; }
    .sq-topbar__user-info { display: none; }
}
</style>

<!-- Sidebar -->
<aside class="sq-sidebar">
    <a href="dashboard.php" class="sq-sidebar__brand">
        <span class="sq-sidebar__brand-mark" aria-hidden="true"></span>
        <span class="sq-sidebar__brand-name">ECKOSE</span>
    </a>

    <nav class="sq-sidebar__nav">

        <!-- MAIN -->
        <div class="sq-sidebar__section">Main</div>

        <a href="dashboard.php" class="sq-sidebar__link <?= $current_page === 'dashboard.php' ? 'is-active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        <a href="pos.php" class="sq-sidebar__link <?= $current_page === 'pos.php' ? 'is-active' : '' ?>">
            <i class="fas fa-cash-register"></i>
            <span>Point of sale</span>
        </a>
        <a href="orders.php" class="sq-sidebar__link <?= $current_page === 'orders.php' ? 'is-active' : '' ?>">
            <i class="fas fa-globe"></i>
            <span>Online orders</span>
        </a>

        <?php if ($role === 'Admin'): ?>

            <!-- INVENTORY -->
            <div class="sq-sidebar__section">Inventory</div>

            <a href="inventory.php" class="sq-sidebar__link <?= $current_page === 'inventory.php' ? 'is-active' : '' ?>">
                <i class="fas fa-box"></i>
                <span>Inventory</span>
                <?php if ($low_stock_count > 0): ?>
                    <span class="sq-sidebar__badge sq-sidebar__badge--error"><?= $low_stock_count ?></span>
                <?php endif; ?>
            </a>
            <a href="purchase_orders.php" class="sq-sidebar__link <?= $current_page === 'purchase_orders.php' ? 'is-active' : '' ?>">
                <i class="fas fa-file-invoice"></i>
                <span>Purchase orders</span>
                <?php if ($pending_po_count > 0): ?>
                    <span class="sq-sidebar__badge"><?= $pending_po_count ?></span>
                <?php endif; ?>
            </a>
            <a href="suppliers.php" class="sq-sidebar__link <?= $current_page === 'suppliers.php' ? 'is-active' : '' ?>">
                <i class="fas fa-truck"></i>
                <span>Suppliers</span>
            </a>
            <a href="branches.php" class="sq-sidebar__link <?= $current_page === 'branches.php' ? 'is-active' : '' ?>">
                <i class="fas fa-store-alt"></i>
                <span>Branches</span>
            </a>

            <!-- SALES -->
            <div class="sq-sidebar__section">Sales</div>

            <a href="customers.php" class="sq-sidebar__link <?= $current_page === 'customers.php' ? 'is-active' : '' ?>">
                <i class="fas fa-users"></i>
                <span>Customers</span>
            </a>
            <a href="reports.php" class="sq-sidebar__link <?= $current_page === 'reports.php' ? 'is-active' : '' ?>">
                <i class="fas fa-chart-line"></i>
                <span>Reports</span>
            </a>
            <!-- NEW LINK ADDED HERE -->
            <a href="report_cashiers.php" class="sq-sidebar__link <?= $current_page === 'report_cashiers.php' ? 'is-active' : '' ?>">
                <i class="fas fa-user-tag"></i>
                <span>Cashier Report</span>
            </a>
            <!-- END NEW LINK -->
            <a href="alerts.php" class="sq-sidebar__link <?= $current_page === 'alerts.php' ? 'is-active' : '' ?>">
                <i class="fas fa-bell"></i>
                <span>Alerts</span>
                <?php if ($low_stock_count > 0): ?>
                    <span class="sq-sidebar__badge sq-sidebar__badge--error"><?= $low_stock_count ?></span>
                <?php endif; ?>
            </a>

            <!-- SYSTEM -->
            <div class="sq-sidebar__section">System</div>

            <a href="users.php" class="sq-sidebar__link <?= $current_page === 'users.php' ? 'is-active' : '' ?>">
                <i class="fas fa-user-shield"></i>
                <span>System users</span>
            </a>

        <?php endif; ?>
    </nav>


</aside>

<!-- Main column -->
<div class="sq-main">
    <header class="sq-topbar">
        <h1 class="sq-topbar__title"><?= htmlspecialchars($page_title) ?></h1>

        <!-- Universal search (modern POS feature) -->
        <div class="sq-topbar-search sq-relative">
            <div class="sq-search sq-global-search">
                <i class="fas fa-search"></i>
                <input type="text" id="sqGlobalSearch" placeholder="Search products, customers…" autocomplete="off" spellcheck="false">
            </div>
            <div class="sq-global-results" id="sqGlobalResults"></div>
        </div>

        <div class="sq-topbar__right">
            <button type="button" class="sq-topbar__user" onclick="toggleUserMenu()" aria-label="User menu">
                <div class="sq-topbar__user-info">
                    <p class="name"><?= htmlspecialchars($username) ?></p>
                    <p class="role"><?= htmlspecialchars($role) ?></p>
                </div>
                <div class="sq-topbar__avatar">
                    <?= strtoupper(substr($username, 0, 1)) ?>
                </div>
            </button>

            <div id="userMenu" class="sq-user-menu" hidden>
                <div class="sq-user-menu__head">
                    <p class="sq-user-menu__head-label">Signed in as</p>
                    <p class="sq-user-menu__head-name"><?= htmlspecialchars($username) ?></p>
                </div>
                <a href="../logout.php" class="sq-user-menu__link">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>
        </div>
    </header>

    <script>
        // Universal / quick search — client-side (modern POS feature)
        (function () {
            var input = document.getElementById('sqGlobalSearch');
            var results = document.getElementById('sqGlobalResults');
            if (!input || !results) return;
            var timer;
            function esc(t) {
                return String(t).replace(/[&<>"']/g, function (m) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
                });
            }
            function render(items) {
                if (!items.length) { results.classList.remove('is-open'); results.innerHTML = ''; return; }
                results.innerHTML = items.map(function (it) {
                    return '<a href="' + esc(it.url) + '" class="sq-global-result">' +
                        '<div class="icon"><i class="fas ' + esc(it.icon) + '"></i></div>' +
                        '<div><div class="title">' + esc(it.title) + '</div><div class="sub">' + esc(it.sub || '') + '</div></div>' +
                        (it.badge ? '<span class="sq-badge sq-badge--blue">' + esc(it.badge) + '</span>' : '') +
                        '</a>';
                }).join('');
                results.classList.add('is-open');
            }
            input.addEventListener('input', function () {
                clearTimeout(timer);
                var q = this.value.toLowerCase().trim();
                results.innerHTML = ''; results.classList.remove('is-open');
                if (!q) return;
                timer = setTimeout(function () {
                    var items = [];
                    document.querySelectorAll('.sq-pos-product').forEach(function (c) {
                        if (c.textContent.toLowerCase().indexOf(q) < 0) return;
                        items.push({
                            url: c.dataset.url || '#',
                            title: (c.querySelector('.name') || {}).textContent || 'Product',
                            sub: 'Product',
                            icon: 'fa-box',
                            badge: (c.querySelector('.stock') || {}).textContent || ''
                        });
                    });
                    document.querySelectorAll('.sq-table tbody tr').forEach(function (r) {
                        if (r.textContent.toLowerCase().indexOf(q) < 0) return;
                        items.push({ url: '#', title: (r.querySelector('td') || {}).textContent ? (r.querySelector('td').textContent.trim() || 'Record') : 'Record', sub: 'Record', icon: 'fa-table' });
                    });
                    render(items.slice(0, 8));
                }, 150);
            });
            document.addEventListener('click', function (e) {
                if (!e.target.closest('.sq-topbar-search')) {
                    results.classList.remove('is-open'); results.innerHTML = '';
                }
            });
        })();
    </script>

    <main class="sq-content">