<?php
// eckose_pos/pages/alerts.php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

if (($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: dashboard.php");
    exit();
}

// Fetch low-stock products with velocity
$stmt = $pdo->query("
    SELECT
        p.id, p.product_name, p.stock_quantity, p.min_stock_level,
        p.reorder_point, p.safety_stock, p.lead_time_days, p.cost_price,
        s.supplier_name,
        COALESCE((
            SELECT SUM(si.quantity)
            FROM sale_items si
            JOIN sales s2 ON si.sale_id = s2.id
            WHERE si.product_id = p.id AND s2.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ) / 30.0, 0) AS daily_velocity
    FROM products p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.stock_quantity <= COALESCE(NULLIF(p.reorder_point, 0), p.min_stock_level)
    ORDER BY p.stock_quantity ASC
");
$alerts = $stmt->fetchAll();

// Compute derived values and URGENCY BUCKETS
$overdue_items = [];
$order_today_items = [];
$incoming_items = [];

foreach ($alerts as $a) {
    $velocity = (float)$a['daily_velocity'];
    $lead_time = (int)($a['lead_time_days'] ?? 7) ?: 7;
    $safety    = (int)($a['safety_stock'] ?? 5);
    $reorder   = (int)($a['reorder_point'] ?? 0);

    if ($reorder <= 0) {
        $reorder = (int)ceil($velocity * $lead_time) + $safety;
    }

    $a['auto_reorder']    = $reorder;
    $a['days_left']       = $velocity > 0 ? round($a['stock_quantity'] / $velocity, 1) : null;
    $a['suggested_order'] = max(1, $reorder - (int)$a['stock_quantity']);
    $a['is_out']          = (int)$a['stock_quantity'] <= 0;
    $a['line_cost']       = $a['suggested_order'] * (float)$a['cost_price'];
    $a['calc_explanation'] = "Velocity ({$velocity}/day) × Lead Time ({$lead_time} days) + Safety ({$safety}) = {$reorder} units";

    // Triage logic
    if ($a['is_out'] || ($a['days_left'] !== null && $a['days_left'] <= 1)) {
        $overdue_items[] = $a;
    } elseif ($a['days_left'] !== null && $a['days_left'] <= $lead_time) {
        $order_today_items[] = $a;
    } else {
        $incoming_items[] = $a;
    }
}

$all_alerts = array_merge($overdue_items, $order_today_items, $incoming_items);

// Aggregate KPIs
$total_items   = count($all_alerts);
$out_of_stock  = count(array_filter($all_alerts, fn($x) => $x['is_out']));
$total_cost    = array_sum(array_column($all_alerts, 'line_cost'));

$suppliers = $pdo->query("SELECT id, supplier_name FROM suppliers WHERE status = 'Active' OR status IS NULL ORDER BY supplier_name")->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Page Layout */
    .sq-page-container { padding: 32px; max-width: 1400px; margin: 0 auto; }
    
    /* KPI Cards */
    .kpi-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 24px; }
    .kpi-card { background: var(--sq-paper); padding: 24px; border-radius: 8px; border: 1px solid var(--sq-platinum); box-shadow: 0 1px 3px rgba(0,0,0,0.02); display: flex; align-items: center; gap: 20px; }
    .kpi-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    .kpi-content { display: flex; flex-direction: column; }
    .kpi-label { font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; }
    .kpi-value { font-size: 28px; font-weight: 700; color: var(--sq-carbon); font-family: var(--sq-font-display); line-height: 1; }

    /* Triage Sections */
    .triage-group { margin-bottom: 32px; }
    .triage-header { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; padding: 0 4px; }
    .triage-title { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin: 0; }
    .triage-count { font-size: 12px; padding: 2px 8px; border-radius: 12px; font-weight: 600; }
    
    .triage-overdue .triage-title { color: #b91c1c; }
    .triage-overdue .triage-count { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    
    .triage-today .triage-title { color: #b45309; }
    .triage-today .triage-count { background: #fffbeb; color: #b45309; border: 1px solid #fcd34d; }

    .triage-incoming .triage-title { color: var(--sq-signal-blue); }
    .triage-incoming .triage-count { background: rgba(0, 106, 255, 0.06); color: var(--sq-signal-blue); border: 1px solid #bfdbfe; }

    /* Empty State */
    .empty-state-card { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 12px; padding: 80px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); }
    .empty-icon-wrapper { width: 80px; height: 80px; border-radius: 50%; background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 36px; margin-bottom: 24px; }
    
    /* Explainability Tooltip */
    .calc-info { cursor: help; color: var(--sq-slate-gray); margin-left: 4px; font-size: 12px; }
    .calc-info:hover { color: var(--sq-carbon); }
    
    /* Table row hover */
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
</style>

<div class="sq-page-container">
    
    <!-- Header -->
    <div class="sq-dash-head" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="sq-h1">Replenishment Queue</h1>
            <p class="sq-sub">Prioritized items to restock based on real-time sales velocity.</p>
        </div>
        <a href="purchase_orders.php" class="sq-btn sq-btn--outline" style="height: 40px;">
            <i class="fas fa-file-invoice"></i> View Purchase Orders
        </a>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <div class="sq-alert sq-alert--success"><?= htmlspecialchars($_GET['msg']) ?></div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-icon" style="background: #f1f5f9; color: #475569;">
                <i class="fas fa-boxes"></i>
            </div>
            <div class="kpi-content">
                <div class="kpi-label">Items Flagged</div>
                <div class="kpi-value"><?= $total_items ?></div>
            </div>
        </div>
        
        <div class="kpi-card" style="<?= $out_of_stock > 0 ? 'border-color: #fca5a5; background: #fef2f2;' : '' ?>">
            <div class="kpi-icon" style="<?= $out_of_stock > 0 ? 'background: #fee2e2; color: #b91c1c;' : 'background: #f1f5f9; color: #475569;' ?>">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="kpi-content">
                <div class="kpi-label" style="<?= $out_of_stock > 0 ? 'color: #b91c1c;' : '' ?>">Out of Stock</div>
                <div class="kpi-value" style="<?= $out_of_stock > 0 ? 'color: #b91c1c;' : '' ?>"><?= $out_of_stock ?></div>
            </div>
        </div>
        
        <div class="kpi-card">
            <div class="kpi-icon" style="background: #eff6ff; color: var(--sq-signal-blue);">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="kpi-content">
                <div class="kpi-label">Est. Restock Cost</div>
                <div class="kpi-value">Ksh <?= number_format($total_cost, 0) ?></div>
            </div>
        </div>
    </div>

    <?php if (empty($all_alerts)): ?>
        <!-- Professional Empty State -->
        <div class="empty-state-card">
            <div class="empty-icon-wrapper">
                <i class="fas fa-check"></i>
            </div>
            <h2 style="font-size: 24px; font-weight: 700; color: var(--sq-carbon); margin: 0 0 8px 0;">All stock levels are healthy</h2>
            <p style="font-size: 15px; color: var(--sq-slate-gray); max-width: 400px; margin: 0 0 24px 0; line-height: 1.5;">
                Excellent! No products are currently below their reorder point. Your inventory is fully optimized.
            </p>
            <a href="inventory.php" class="sq-btn sq-btn--primary" style="height: 44px;">
                <i class="fas fa-box"></i> Go to Inventory
            </a>
        </div>
    <?php else: ?>
        <form method="POST" action="../actions/po_action.php" id="poForm">
            <input type="hidden" name="action" value="create_from_alerts">

            <?php 
            // Helper function to render a table section
            function renderTriageTable($items, $group_class, $group_title, $icon) {
                if (empty($items)) return;
                ?>
                <div class="triage-group <?= $group_class ?>">
                    <div class="triage-header">
                        <i class="fas <?= $icon ?>"></i>
                        <h3 class="triage-title"><?= $group_title ?></h3>
                        <span class="triage-count"><?= count($items) ?> items</span>
                    </div>
                    <div class="table-wrapper" style="background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                        <table class="sq-table" style="border: none; width: 100%;">
                            <thead style="background: #f8fafc;">
                                <tr>
                                    <th style="width: 40px; padding-left: 20px;"><input type="checkbox" class="select-all-group" style="width:16px; height:16px; accent-color:var(--sq-signal-blue); cursor:pointer;"></th>
                                    <th>Product</th>
                                    <th style="text-align:center;">Stock</th>
                                    <th style="text-align:center;">Velocity</th>
                                    <th style="text-align:center;">Days Left</th>
                                    <th style="text-align:center;">Rec. Qty <i class="fas fa-info-circle calc-info" title="Auto-calculated based on Velocity × Lead Time + Safety Stock"></i></th>
                                    <th style="text-align:right; padding-right: 20px;">Est. Cost</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $a): ?>
                                    <tr>
                                        <td style="padding-left: 20px;">
                                            <input type="checkbox" name="product_ids[]" value="<?= (int)$a['id'] ?>" class="row-check" style="width:16px; height:16px; accent-color:var(--sq-signal-blue); cursor:pointer;">
                                        </td>
                                        <td>
                                            <div style="font-weight:600; color: var(--sq-carbon);"><?= htmlspecialchars($a['product_name']) ?></div>
                                            <div style="font-size:11px; color:var(--sq-slate-gray); margin-top:2px;">
                                                <i class="fas fa-truck"></i> <?= htmlspecialchars($a['supplier_name'] ?? 'No supplier assigned') ?>
                                            </div>
                                        </td>
                                        <td style="text-align:center;">
                                            <span class="sq-badge <?= $a['is_out'] ? 'sq-badge--error' : 'sq-badge--warning' ?>"><?= (int)$a['stock_quantity'] ?></span>
                                        </td>
                                        <td style="text-align:center;" class="sq-mono"><?= number_format((float)$a['daily_velocity'], 2) ?>/day</td>
                                        <td style="text-align:center; <?= ($a['days_left'] !== null && $a['days_left'] < 3) ? 'color:#b91c1c; font-weight:700;' : '' ?>">
                                            <?= $a['days_left'] === null ? '—' : number_format($a['days_left'], 1) . 'd' ?>
                                        </td>
                                        <td style="text-align:center;">
                                            <div style="display:flex; align-items:center; justify-content:center; gap:6px;">
                                                <input type="number" name="quantities[<?= (int)$a['id'] ?>]" value="<?= (int)$a['suggested_order'] ?>" min="1" class="sq-input" style="width:70px; text-align:center; padding:6px; font-weight:600;">
                                                <i class="fas fa-question-circle calc-info" title="<?= htmlspecialchars($a['calc_explanation']) ?>"></i>
                                            </div>
                                        </td>
                                        <td style="text-align:right; font-weight:600; padding-right: 20px;">Ksh <?= number_format((float)$a['line_cost'], 0) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php
            }

            // Render the 3 sections
            renderTriageTable($overdue_items, 'triage-overdue', 'Critical / Overdue', 'fa-exclamation-circle');
            renderTriageTable($order_today_items, 'triage-today', 'Order Today', 'fa-clock');
            renderTriageTable($incoming_items, 'triage-incoming', 'Monitor / Incoming', 'fa-box-open');
            ?>

            <!-- Action Bar -->
            <div class="sq-card" style="position: sticky; bottom: 24px; z-index: 10; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); border: 1px solid var(--sq-platinum); border-radius: 12px; background: var(--sq-paper); padding: 24px;">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
                    <div>
                        <label class="sq-field-label">Assign to supplier</label>
                        <select name="supplier_id" class="sq-select">
                            <option value="">— Optional: Apply to all —</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['supplier_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sq-field-label">Notes</label>
                        <input type="text" name="notes" class="sq-input" placeholder="e.g. Urgent delivery needed">
                    </div>
                </div>
                <button type="submit" class="sq-btn sq-btn--primary" style="width:100%; height:52px; font-size:16px; font-weight:600;" id="createPOBtn" disabled>
                    <i class="fas fa-file-invoice"></i> Generate Purchase Order
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
    (function () {
        const groupSelectAlls = document.querySelectorAll('.select-all-group');
        const rowChecks = Array.from(document.querySelectorAll('.row-check'));
        const submitBtn = document.getElementById('createPOBtn');
        
        if (!submitBtn) return;

        function updateBtn() {
            const any = rowChecks.some(c => c.checked);
            submitBtn.disabled = !any;
            // Change style based on state
            if (any) {
                submitBtn.style.opacity = '1';
                submitBtn.style.cursor = 'pointer';
            } else {
                submitBtn.style.opacity = '0.5';
                submitBtn.style.cursor = 'not-allowed';
            }
        }

        groupSelectAlls.forEach(groupCheck => {
            groupCheck.addEventListener('change', (e) => {
                const table = e.target.closest('table');
                const checkboxes = table.querySelectorAll('.row-check');
                checkboxes.forEach(c => c.checked = e.target.checked);
                updateBtn();
            });
        });

        rowChecks.forEach(c => c.addEventListener('change', updateBtn));
        updateBtn();
    })();
</script>

<?php require_once '../includes/footer.php'; ?>