<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// --- Handle Actions (POST Requests) ---
$action_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel_order' && isset($_POST['order_id'])) {
        $order_id = $_POST['order_id'];
        try {
            $stmt = $pdo->prepare("UPDATE orders SET order_status = 'Cancelled' WHERE id = ?");
            $stmt->execute([$order_id]);
            $action_msg = "Order #$order_id has been cancelled.";
        } catch (PDOException $e) {
            $error_msg = "Failed to cancel order: " . $e->getMessage();
        }
    } elseif ($action === 'bulk_process' && !empty($_POST['bulk_ids'])) {
        $ids = $_POST['bulk_ids'];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $pdo->prepare("UPDATE orders SET order_status = 'Processing' WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $action_msg = count($ids) . " orders moved to Processing.";
        } catch (PDOException $e) {
            $error_msg = "Bulk update failed: " . $e->getMessage();
        }
    }
}

// --- Fetch Orders ---
$sql = "SELECT * FROM orders WHERE (order_status = 'Pending' OR order_status IS NULL) ORDER BY created_at DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $orders = $stmt->fetchAll();
} catch (PDOException $e) {
    $orders = [];
    $error_msg = "Database error: " . $e->getMessage();
}

// Fetch Order Items for the Preview Modal (Example)
$preview_items = [];
if (!empty($orders)) {
    $first_order_id = $orders[0]['id'];
    try {
        $item_stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $item_stmt->execute([$first_order_id]);
        $preview_items = $item_stmt->fetchAll();
    } catch (PDOException $e) {
        // Silently fail if table doesn't exist
    }
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Ensures the page can scroll if content is long */
    .sq-main-content-scroll {
        height: calc(100vh - 64px); /* Adjust 64px if your header is taller */
        overflow-y: auto;
        padding: 32px;
    }

    /* Enhanced Modal Styles */
    .sq-modal-overlay {
        background: rgba(26, 26, 26, 0.6);
        backdrop-filter: blur(5px);
    }
    .sq-modal-panel {
        max-width: 580px;
        border-radius: 12px;
        border: none;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        overflow: hidden;
        max-height: 90vh; /* Prevents modal from going off-screen */
        display: flex;
        flex-direction: column;
    }
    .sq-modal-body {
        padding: 0;
        overflow-y: auto; /* Makes the modal content scrollable */
        flex: 1;
    }
    .sq-modal-header {
        border-bottom: 1px solid var(--sq-platinum);
        padding: 20px 24px;
        background: var(--sq-paper);
    }
    .sq-modal-title {
        font-size: 22px;
        font-weight: 600;
        color: var(--sq-carbon);
    }
    .sq-order-header-section {
        background: var(--sq-cloud);
        padding: 24px;
        border-bottom: 1px solid var(--sq-platinum);
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }
    .sq-order-meta { text-align: right; }
    .sq-order-meta .label {
        font-size: 12px; color: var(--sq-slate-gray);
        text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;
    }
    .sq-order-meta .value {
        font-size: 16px; font-weight: 500;
        color: var(--sq-carbon); font-family: monospace;
    }
    .sq-customer-section {
        padding: 24px;
        border-bottom: 1px solid var(--sq-platinum);
    }
    .sq-section-title {
        font-size: 12px; font-weight: 600; color: var(--sq-slate-gray);
        text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 12px;
    }
    .sq-customer-name { font-size: 18px; font-weight: 600; color: var(--sq-carbon); margin-bottom: 4px; }
    .sq-customer-contact { font-size: 14px; color: var(--sq-slate-gray); font-family: monospace; }
    .sq-items-section { padding: 24px; }
    .sq-items-table { width: 100%; border-collapse: collapse; }
    .sq-items-table th {
        text-align: left; font-size: 12px; font-weight: 600;
        color: var(--sq-slate-gray); text-transform: uppercase;
        padding-bottom: 12px; border-bottom: 1px solid var(--sq-platinum);
    }
    .sq-items-table td {
        padding: 12px 0; border-bottom: 1px solid var(--sq-cloud); font-size: 14px;
    }
    .sq-items-table .item-name { font-weight: 500; color: var(--sq-carbon); }
    .sq-items-table .item-qty { text-align: center; color: var(--sq-slate-gray); }
    .sq-items-table .item-price { text-align: right; font-weight: 500; font-family: monospace; }
    .sq-totals-section {
        padding: 24px; background: var(--sq-cloud); border-top: 1px solid var(--sq-platinum);
    }
    .sq-total-row { display: flex; justify-content: space-between; font-size: 14px; color: var(--sq-slate-gray); margin-bottom: 8px; }
    .sq-total-row.grand-total {
        font-size: 20px; font-weight: 600; color: var(--sq-carbon);
        margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--sq-platinum);
    }
    .sq-modal-footer {
        padding: 16px 24px; border-top: 1px solid var(--sq-platinum);
        background: var(--sq-paper); display: flex; justify-content: flex-end; gap: 12px;
    }

    /* Fixes the search icon overlapping text */
    .sq-search { position: relative; display: inline-flex; align-items: center; width: 100%; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: var(--sq-radius-inputs); }
    .sq-search i { position: absolute; left: 12px; color: var(--sq-slate-gray); z-index: 2; }
    .sq-search input { padding: 10px 14px 10px 38px; border: none; background: transparent; width: 100%; outline: none; }
</style>

<!-- Added a wrapper div to handle scrolling -->
<div class="sq-main-content-scroll">
    <div class="sq-page" style="max-width: 1400px; margin: 0 auto;">
        
        <!-- Header -->
        <div class="sq-dash-head" style="margin-bottom: 24px;">
            <div>
                <h1 class="sq-h1">Pending Orders</h1>
                <p class="sq-sub">Review, filter, and process online orders for fulfillment.</p>
            </div>
            <!-- Changed Badge color to match brand standard -->
            <span class="sq-badge sq-badge--signal" style="font-size: 14px; padding: 6px 12px;">
                <i class="fas fa-clock"></i> <?= count($orders) ?> Pending
            </span>
        </div>

        <!-- Alerts -->
        <?php if ($action_msg): ?>
            <div class="sq-alert sq-alert--success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($action_msg) ?></div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="sq-alert sq-alert--error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_msg) ?></div>
        <?php endif; ?>

        <!-- Orders Table (Removed extra search bar) -->
        <form method="POST" action="">
            <div class="sq-card sq-card--flat" style="padding: 0; overflow: hidden;">
                <table class="sq-table" style="border: none; border-radius: 0; width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 40px; padding-left: 20px;"><input type="checkbox" id="selectAll" onclick="toggleAll(this)" style="cursor: pointer;"></th>
                            <th>Receipt</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding:48px; color:var(--sq-slate-gray);">
                                    <i class="fas fa-check-circle" style="font-size:32px; color:var(--sq-success); display:block; margin-bottom:12px;"></i>
                                    All caught up! No pending orders.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $o): ?>
                                <tr>
                                    <td style="padding-left: 20px;"><input type="checkbox" name="bulk_ids[]" value="<?= $o['id'] ?>" class="order-checkbox" style="cursor: pointer;"></td>
                                    <td style="font-weight: 500; font-family: monospace;"><?= htmlspecialchars($o['receipt_no']) ?></td>
                                    <td><?= htmlspecialchars($o['customer_name']) ?></td>
                                    <td class="sq-mono"><?= htmlspecialchars($o['customer_phone']) ?></td>
                                    <td class="sq-mono"><?= date('M d, Y h:i A', strtotime($o['created_at'])) ?></td>
                                    <td style="font-weight: 500;">Ksh <?= number_format($o['total_amount'], 2) ?></td>
                                    <td style="text-align:right; display: flex; justify-content: flex-end; gap: 8px; align-items: center; height: 60px;">
                                        <button type="button" class="sq-btn sq-btn--ghost sq-btn--sm" onclick="openPreviewModal(<?= $o['id'] ?>)" title="View Details"><i class="fas fa-eye"></i></button>
                                        <a href="pos.php?online_order_id=<?= $o['id'] ?>" class="sq-btn sq-btn--primary sq-btn--sm"><i class="fas fa-cash-register"></i> Process</a>
                                        <button type="submit" name="action" value="cancel_order" class="sq-btn sq-btn--ghost-danger sq-btn--sm" onclick="return confirm('Are you sure you want to cancel this order?');" title="Cancel Order"><i class="fas fa-times"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Bulk Actions Bar -->
            <div id="bulkActionsBar" style="display: none; margin-top: 16px; padding: 16px; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 4px; align-items: center; justify-content: space-between;">
                <span style="font-size: 14px; font-weight: 500;"><span id="selectedCount">0</span> orders selected</span>
                <div style="display: flex; gap: 8px;">
                    <button type="submit" name="action" value="bulk_process" class="sq-btn sq-btn--primary sq-btn--sm"><i class="fas fa-tasks"></i> Mark as Processing</button>
                    <button type="button" class="sq-btn sq-btn--ghost sq-btn--sm" onclick="clearSelection()">Clear Selection</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Order Details Modal -->
<div id="previewModal" class="sq-modal-overlay">
    <div class="sq-modal-panel">
        <div class="sq-modal-header">
            <div>
                <h2 class="sq-modal-title">Order Details</h2>
                <p class="sq-sub" style="margin: 4px 0 0 0;">Review the items before processing.</p>
            </div>
            <button class="sq-modal-close" onclick="closePreviewModal()" style="border:none; background:transparent; cursor:pointer; font-size:20px; color:var(--sq-slate-gray);"><i class="fas fa-times"></i></button>
        </div>

        <div class="sq-modal-body">
            <div class="sq-order-header-section">
                <div>
                    <div class="sq-section-title">Receipt</div>
                    <div class="sq-customer-name" style="font-family: monospace;"><?= htmlspecialchars($orders[0]['receipt_no'] ?? 'N/A') ?></div>
                </div>
                <div class="sq-order-meta">
                    <div class="label">Date</div>
                    <div class="value"><?= isset($orders[0]['created_at']) ? date('M d, Y', strtotime($orders[0]['created_at'])) : 'N/A' ?></div>
                    <div class="label" style="margin-top: 8px;">Time</div>
                    <div class="value"><?= isset($orders[0]['created_at']) ? date('h:i A', strtotime($orders[0]['created_at'])) : 'N/A' ?></div>
                </div>
            </div>

            <div class="sq-customer-section">
                <div class="sq-section-title">Customer</div>
                <div class="sq-customer-name"><?= htmlspecialchars($orders[0]['customer_name'] ?? 'N/A') ?></div>
                <div class="sq-customer-contact"><?= htmlspecialchars($orders[0]['customer_phone'] ?? '') ?></div>
            </div>

            <div class="sq-items-section">
                <div class="sq-section-title" style="margin-bottom: 16px;">Items Ordered</div>
                <?php if (empty($preview_items)): ?>
                    <p style="color: var(--sq-slate-gray); font-size: 14px; margin: 0;">No item details available.</p>
                <?php else: ?>
                    <table class="sq-items-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th style="text-align: center; width: 60px;">Qty</th>
                                <th style="text-align: right;">Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview_items as $item): ?>
                                <tr>
                                    <td class="item-name"><?= htmlspecialchars($item['product_name'] ?? 'Product') ?></td>
                                    <td class="item-qty"><?= $item['quantity'] ?? 1 ?></td>
                                    <td class="item-price">Ksh <?= number_format($item['price'] ?? 0, 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="sq-totals-section">
                <div class="sq-total-row">
                    <span>Subtotal</span>
                    <span style="font-family: monospace;">Ksh <?= number_format(($orders[0]['total_amount'] ?? 0) * 0.84, 2) ?></span>
                </div>
                <div class="sq-total-row">
                    <span>Tax (16%)</span>
                    <span style="font-family: monospace;">Ksh <?= number_format(($orders[0]['total_amount'] ?? 0) * 0.16, 2) ?></span>
                </div>
                <div class="sq-total-row grand-total">
                    <span>Total</span>
                    <span style="font-family: monospace; color: var(--sq-signal-blue);">Ksh <?= number_format($orders[0]['total_amount'] ?? 0, 2) ?></span>
                </div>
            </div>
        </div>

        <div class="sq-modal-footer">
            <button type="button" class="sq-btn sq-btn--ghost" onclick="closePreviewModal()">Close</button>
            <a href="pos.php?online_order_id=<?= $orders[0]['id'] ?? '' ?>" class="sq-btn sq-btn--primary"><i class="fas fa-cash-register"></i> Process in POS</a>
        </div>
    </div>
</div>

<script>
    function openPreviewModal(orderId) {
        document.getElementById('previewModal').classList.add('is-open');
    }
    function closePreviewModal() {
        document.getElementById('previewModal').classList.remove('is-open');
    }
    document.getElementById('previewModal').addEventListener('click', function(e) {
        if (e.target === this) closePreviewModal();
    });

    const selectAllCheckbox = document.getElementById('selectAll');
    const orderCheckboxes = document.querySelectorAll('.order-checkbox');
    const bulkActionsBar = document.getElementById('bulkActionsBar');
    const selectedCountSpan = document.getElementById('selectedCount');

    function toggleAll(source) {
        orderCheckboxes.forEach(cb => cb.checked = source.checked);
        updateBulkBar();
    }
    function updateBulkBar() {
        const checkedCount = document.querySelectorAll('.order-checkbox:checked').length;
        selectedCountSpan.textContent = checkedCount;
        bulkActionsBar.style.display = checkedCount > 0 ? 'flex' : 'none';
    }
    orderCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateBulkBar);
    });
    function clearSelection() {
        selectAllCheckbox.checked = false;
        orderCheckboxes.forEach(cb => cb.checked = false);
        updateBulkBar();
    }
</script>

<?php require_once '../includes/footer.php'; ?>