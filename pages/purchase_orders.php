<?php
// eckose_pos/pages/purchase_orders.php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

if (($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: dashboard.php");
    exit();
}

// --- 1. Filtering & Search Logic ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Added total_amount calculation to fix the bug
$sql = "
    SELECT po.*,
           s.supplier_name,
           (SELECT COUNT(*) FROM purchase_order_items WHERE po_id = po.id) AS item_count,
           (SELECT SUM(quantity) FROM purchase_order_items WHERE po_id = po.id) AS total_units,
           (SELECT SUM(quantity * unit_cost) FROM purchase_order_items WHERE po_id = po.id) AS total_amount
    FROM purchase_orders po
    LEFT JOIN suppliers s ON po.supplier_id = s.id
";
$where = [];
$params = [];

if ($search) {
    $where[] = "(po.po_number LIKE ? OR s.supplier_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($status_filter) {
    $where[] = "po.status = ?";
    $params[] = $status_filter;
}

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY po.id DESC LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// --- 2. Calculate KPIs ---
$total_pos = count($orders);
$pending_pos = 0;
$total_value = 0;
foreach ($orders as $o) {
    if ($o['status'] === 'draft') $pending_pos++;
    // Added ?? 0 to prevent undefined array key warning if a PO has no items
    if ($o['status'] !== 'cancelled') $total_value += ($o['total_amount'] ?? 0);
}

// --- 3. Fetch Line Items for Detail View ---
$detail_po = null;
$detail_items = [];
if (!empty($_GET['view'])) {
    $view_id = (int)$_GET['view'];
    
    $stmt = $pdo->prepare("
        SELECT po.*, s.supplier_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON po.supplier_id = s.id
        WHERE po.id = ?
    ");
    $stmt->execute([$view_id]);
    $detail_po = $stmt->fetch();

    if ($detail_po) {
        $stmt = $pdo->prepare("
            SELECT poi.*, p.product_name, p.image, p.stock_quantity, p.barcode
            FROM purchase_order_items poi
            JOIN products p ON poi.product_id = p.id
            WHERE poi.po_id = ?
        ");
        $stmt->execute([$view_id]);
        $detail_items = $stmt->fetchAll();
    }
}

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

    /* Toolbar */
    .toolbar-card { background: var(--sq-paper); padding: 16px; border-radius: 8px; border: 1px solid var(--sq-platinum); margin-bottom: 24px; display: flex; gap: 16px; flex-wrap: wrap; align-items: center; }
    .search-wrapper { position: relative; display: flex; align-items: center; flex: 2; min-width: 250px; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 6px; }
    .search-wrapper i { position: absolute; left: 14px; color: var(--sq-slate-gray); font-size: 14px; }
    .search-wrapper input { padding: 12px 14px 12px 40px; border: none; background: transparent; width: 100%; outline: none; font-size: 14px; }

    /* Table */
    .table-wrapper { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
    .sq-table { width: 100%; border-collapse: collapse; text-align: left; }
    .sq-table th { background: #f8fafc; padding: 16px 24px; font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--sq-platinum); }
    .sq-table td { padding: 16px 24px; border-bottom: 1px solid var(--sq-cloud); vertical-align: middle; font-size: 14px; color: var(--sq-carbon); }
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
    .sq-table tbody tr:last-child td { border-bottom: none; }
    
    /* Print Styles */
    @media print {
        .no-print, .sq-sidebar, .sq-topbar { display: none !important; }
        .sq-page-container { padding: 0 !important; margin: 0 !important; }
        .sq-card, .table-wrapper { border: 1px solid #ccc !important; box-shadow: none !important; }
        body { background: #fff !important; }
    }
</style>

<div class="sq-page-container">
    
    <!-- Header -->
    <div class="sq-dash-head no-print" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="sq-h1">Purchase Orders</h1>
            <p class="sq-sub">Restock orders, track drafts, and receive deliveries.</p>
        </div>
        <a href="alerts.php" class="sq-btn sq-btn--primary" style="height: 44px; white-space: nowrap;">
            <i class="fas fa-plus"></i> New PO from alerts
        </a>
    </div>

    <!-- Alerts -->
    <div class="no-print">
        <?php if (isset($_GET['msg'])): ?>
            <div class="sq-alert sq-alert--success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['error'])): ?>
            <div class="sq-alert sq-alert--error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_GET['error']) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($detail_po): ?>
        <!-- ========================================== -->
        <!-- DETAIL VIEW (Invoice Look)                 -->
        <!-- ========================================== -->
        
        <div class="sq-card no-print" style="margin-bottom:16px; background: var(--sq-cloud); border-color: var(--sq-platinum);">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px;">
                <div>
                    <h2 class="sq-h2" style="font-size:24px; margin-bottom:8px; font-family: monospace;"><?= htmlspecialchars($detail_po['po_number']) ?></h2>
                    <div style="font-size:14px; color: var(--sq-slate-gray); line-height: 1.6;">
                        <strong>Supplier:</strong> <?= htmlspecialchars($detail_po['supplier_name'] ?? 'No supplier assigned') ?><br>
                        <strong>Date:</strong> <?= date('M d, Y H:i', strtotime($detail_po['created_at'])) ?>
                    </div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items: flex-start;">
                    <span class="sq-badge <?= $detail_po['status'] === 'received' ? 'sq-badge--success' : ($detail_po['status'] === 'cancelled' ? 'sq-badge--error' : 'sq-badge--warning') ?>" style="font-size: 14px; padding: 6px 12px;">
                        <?= ucfirst($detail_po['status']) ?>
                    </span>
                    <button onclick="window.print()" class="sq-btn sq-btn--outline sq-btn--sm" style="height: 36px;">
                        <i class="fas fa-print"></i> Print PO
                    </button>
                    <a href="purchase_orders.php" class="sq-btn sq-btn--ghost sq-btn--sm" style="height: 36px;">Back to list</a>
                </div>
            </div>
        </div>

        <div class="table-wrapper" style="margin-bottom: 24px;">
            <table class="sq-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Barcode</th>
                        <th style="text-align:center;">Current Stock</th>
                        <th style="text-align:center;">Ordered Qty</th>
                        <th style="text-align:right;">Unit Cost</th>
                        <th style="text-align:right;">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $grand = 0; foreach ($detail_items as $it): $line = $it['quantity'] * $it['unit_cost']; $grand += $line; ?>
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:12px;">
                                    <img src="../assets/images/products/<?= htmlspecialchars($it['image'] ?? 'default.png') ?>" style="width:40px; height:40px; border-radius:6px; object-fit:cover;" onerror="this.src='../assets/images/placeholder.png'">
                                    <span style="font-weight:600;"><?= htmlspecialchars($it['product_name']) ?></span>
                                </div>
                            </td>
                            <td class="sq-mono" style="color: var(--sq-slate-gray); font-size: 13px;">
                                <?= htmlspecialchars($it['barcode'] ?? '—') ?>
                            </td>
                            <td style="text-align:center;" class="sq-mono">
                                <span class="sq-badge sq-badge--neutral"><?= (int)$it['stock_quantity'] ?></span>
                            </td>
                            <td style="text-align:center; font-weight:700; font-size:16px;"><?= (int)$it['quantity'] ?></td>
                            <td style="text-align:right;" class="sq-mono">Ksh <?= number_format($it['unit_cost'], 2) ?></td>
                            <td style="text-align:right; font-weight:600;">Ksh <?= number_format($line, 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background:#f8fafc; border-top: 2px solid var(--sq-platinum);">
                        <td colspan="5" style="text-align:right; font-size: 16px; font-weight: 600; padding: 20px;">Grand Total</td>
                        <td style="text-align:right; font-size: 20px; font-weight: 700; color: var(--sq-signal-blue); padding: 20px;">Ksh <?= number_format($grand, 2) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <?php if ($detail_po['status'] === 'draft'): ?>
            <div style="display:flex; gap:12px;" class="no-print">
                <form action="../actions/po_action.php" method="POST" onsubmit="return confirm('Receive this PO? Stock will be added to each product. This cannot be undone.');">
                    <input type="hidden" name="action" value="receive">
                    <input type="hidden" name="po_id" value="<?= $detail_po['id'] ?>">
                    <button type="submit" class="sq-btn sq-btn--primary" style="height: 48px; padding: 0 24px;">
                        <i class="fas fa-box-open"></i> Receive Stock into Inventory
                    </button>
                </form>
                <form action="../actions/po_action.php" method="POST" onsubmit="return confirm('Cancel this purchase order?');">
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="po_id" value="<?= $detail_po['id'] ?>">
                    <button type="submit" class="sq-btn sq-btn--ghost-danger" style="height: 48px;">
                        Cancel PO
                    </button>
                </form>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- ========================================== -->
        <!-- LIST VIEW                                  -->
        <!-- ========================================== -->

        <!-- KPI Cards -->
        <div class="kpi-row no-print">
            <div class="kpi-card">
                <div class="kpi-icon" style="background: #f1f5f9; color: #475569;">
                    <i class="fas fa-file-invoice"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Total Orders</div>
                    <div class="kpi-value"><?= number_format($total_pos) ?></div>
                </div>
            </div>
            <div class="kpi-card" style="<?= $pending_pos > 0 ? 'border-color: #fcd34d; background: #fffbeb;' : '' ?>">
                <div class="kpi-icon" style="<?= $pending_pos > 0 ? 'background: #fef3c7; color: #b45309;' : 'background: #f1f5f9; color: #475569;' ?>">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label" style="<?= $pending_pos > 0 ? 'color: #b45309;' : '' ?>">Pending Drafts</div>
                    <div class="kpi-value" style="<?= $pending_pos > 0 ? 'color: #b45309;' : '' ?>"><?= number_format($pending_pos) ?></div>
                </div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon" style="background: #eff6ff; color: var(--sq-signal-blue);">
                    <i class="fas fa-money-check-alt"></i>
                </div>
                <div class="kpi-content">
                    <div class="kpi-label">Total Value Ordered</div>
                    <div class="kpi-value" style="color: var(--sq-signal-blue);">Ksh <?= number_format($total_value, 2) ?></div>
                </div>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="toolbar-card no-print">
            <form method="GET" style="display: flex; gap: 12px; flex: 1; flex-wrap: wrap; align-items: center;">
                <div class="search-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search PO number or supplier..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <select name="status" class="sq-select" style="width: auto; flex: 1; min-width: 160px;" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="draft" <?= $status_filter === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="received" <?= $status_filter === 'received' ? 'selected' : '' ?>>Received</option>
                    <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
                <button type="submit" class="sq-btn sq-btn--outline" style="height: 44px;">Filter</button>
                <?php if ($search || $status_filter): ?>
                    <a href="purchase_orders.php" class="sq-btn sq-btn--ghost" style="height: 44px;">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table -->
        <div class="table-wrapper">
            <table class="sq-table">
                <thead>
                    <tr>
                        <th>PO Number</th>
                        <th>Supplier</th>
                        <th style="text-align:center;">Items</th>
                        <th style="text-align:center;">Total Units</th>
                        <th style="text-align:right;">Total Amount</th> 
                        <th style="text-align:center;">Status</th>
                        <th>Created</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="8" style="padding: 0;">
                                <!-- Professional Empty State -->
                                <div style="padding: 64px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                    <div style="width: 64px; height: 64px; border-radius: 50%; background: #f1f5f9; color: #94a3b8; display: flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 16px;">
                                        <i class="fas fa-file-invoice"></i>
                                    </div>
                                    <h3 style="font-size: 18px; font-weight: 600; color: var(--sq-carbon); margin-bottom: 8px;">No purchase orders found</h3>
                                    <p style="color: var(--sq-slate-gray); margin-bottom: 24px;">You haven't created any purchase orders yet. Go to Alerts to generate one from low-stock items.</p>
                                    <a href="alerts.php" class="sq-btn sq-btn--primary" style="height: 40px;">
                                        Go to Alerts
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php else: foreach ($orders as $o): ?>
                        <tr>
                            <td style="font-weight:700; font-family: monospace; color: var(--sq-signal-blue);"><?= htmlspecialchars($o['po_number']) ?></td>
                            <td style="font-weight:500;"><?= htmlspecialchars($o['supplier_name'] ?? '—') ?></td>
                            <td style="text-align:center;" class="sq-mono"><?= (int)$o['item_count'] ?></td>
                            <td style="text-align:center;" class="sq-mono"><?= (int)$o['total_units'] ?></td>
                            
                            <td style="text-align:right; font-weight:600; color:var(--sq-signal-blue);">
                                Ksh <?= number_format($o['total_amount'] ?? 0, 2) ?>
                            </td>

                            <td style="text-align:center;">
                                <span class="sq-badge
                                    <?= $o['status'] === 'received' ? 'sq-badge--success' :
                                       ($o['status'] === 'cancelled' ? 'sq-badge--error' : 'sq-badge--warning') ?>">
                                    <?= ucfirst($o['status']) ?>
                                </span>
                            </td>
                            <td class="sq-mono" style="font-size: 13px; color: var(--sq-slate-gray);"><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
                            <td style="text-align:right;">
                                <a href="purchase_orders.php?view=<?= $o['id'] ?>" class="sq-btn sq-btn--outline sq-btn--sm">
                                    <i class="fas fa-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>