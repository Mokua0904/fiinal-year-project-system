<?php
// eckose_pos/pages/inventory.php
require_once '../includes/auth_check.php';
if ($_SESSION['role'] !== 'Admin') { header("Location: dashboard.php"); exit(); }
require_once '../config/database.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : '';

// Build dynamic query
$sql = "SELECT * FROM products";
$params = [];
$where = [];

if ($search) {
    $where[] = "(product_name LIKE ? OR barcode LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($filter === 'low') {
    $where[] = "(stock_quantity > 0 AND stock_quantity <= COALESCE(reorder_point, min_stock_level))";
} elseif ($filter === 'out') {
    $where[] = "stock_quantity <= 0";
}

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Calculate KPIs
$total_products = count($products);
$low_stock_count = 0;
$out_of_stock_count = 0;
$total_stock_value = 0;

foreach ($products as $p) {
    $stock = (int)$p['stock_quantity'];
    $trigger = (int)($p['reorder_point'] ?? $p['min_stock_level']);
    if ($stock <= 0) $out_of_stock_count++;
    elseif ($stock <= $trigger) $low_stock_count++;
    $total_stock_value += ($stock * $p['selling_price']);
}

// NEW: Fetch Recent Stock Movements (Audit Trail)
$movements_sql = "
    SELECT sm.*, p.product_name, u.first_name, u.last_name, u.username
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    JOIN users u ON sm.user_id = u.id
    ORDER BY sm.created_at DESC
    LIMIT 50
";
$movements_stmt = $pdo->query($movements_sql);
$movements = $movements_stmt->fetchAll();

// Suppliers for the dropdown in the modal
$suppliers = $pdo->query("SELECT id, supplier_name FROM suppliers ORDER BY supplier_name")->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Prevent jumpy scrolling */
    html { scroll-behavior: auto !important; }
    body.modal-open { overflow: hidden !important; }

    /* Layout & Table Enhancements */
    .sq-inventory-table { width: 100%; border-collapse: separate; border-spacing: 0; }
    
    /* Pinned Columns */
    .pinned-left-1 { position: sticky; left: 0; background: var(--sq-paper); z-index: 2; }
    .pinned-left-2 { position: sticky; left: 60px; background: var(--sq-paper); z-index: 2; }
    .pinned-right { position: sticky; right: 0; background: var(--sq-paper); z-index: 2; box-shadow: -4px 0 6px -2px rgba(0,0,0,0.05); }

    /* Status Row Tinting */
    .row-out-of-stock td { background-color: #fef2f2 !important; }
    .row-low-stock td { background-color: #fffbeb !important; }

    /* KPI Cards */
    .kpi-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
    .kpi-card { background: var(--sq-paper); padding: 20px; border-radius: 8px; border: 1px solid var(--sq-platinum); min-width: 0; }
    .kpi-label { font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .kpi-value { font-size: 28px; font-weight: 600; color: var(--sq-carbon); font-family: var(--sq-font-display); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    
    /* Audit Trail Styles */
    .audit-badge { padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase; }
    .audit-badge--sale { background: #fee2e2; color: #991b1b; }
    .audit-badge--adjustment { background: #fef3c7; color: #92400e; }
    .audit-badge--purchase { background: #dcfce7; color: #166534; }

    /* --- BULLETPROOF MODAL CSS --- */
    .sq-modal { position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important; width: 100vw !important; height: 100vh !important; background: rgba(0,0,0,0.6) !important; backdrop-filter: blur(4px) !important; z-index: 99999 !important; display: none !important; align-items: center !important; justify-content: center !important; opacity: 0; transition: opacity 0.2s ease; }
    .sq-modal.is-open { display: flex !important; opacity: 1 !important; }
    .sq-modal__panel { background: var(--sq-paper) !important; border-radius: 12px !important; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04) !important; display: flex !important; flex-direction: column !important; max-height: 90vh !important; width: 95% !important; margin: auto !important; transform: translateY(20px); transition: transform 0.2s ease; }
    .sq-modal.is-open .sq-modal__panel { transform: translateY(0); }
    .sq-modal__panel--xl { max-width: 880px !important; }
    .sq-modal__panel--sm { max-width: 450px !important; }
    .sq-modal__head { padding: 20px 24px !important; border-bottom: 1px solid var(--sq-platinum) !important; display: flex !important; justify-content: space-between !important; align-items: center !important; flex-shrink: 0; }
    .sq-modal__title { margin: 0 !important; font-size: 20px !important; font-weight: 600 !important; color: var(--sq-carbon) !important; }
    .sq-modal__close { background: var(--sq-cloud) !important; border: none !important; width: 32px !important; height: 32px !important; border-radius: 50% !important; display: flex !important; align-items: center !important; justify-content: center !important; color: var(--sq-slate-gray) !important; cursor: pointer !important; transition: all 0.2s !important; font-size: 16px !important; }
    .sq-modal__close:hover { background: #e5e5e5 !important; color: var(--sq-carbon) !important; }
    .sq-modal__body--split { display: grid !important; grid-template-columns: 320px 1fr !important; padding: 0 !important; overflow-y: auto !important; flex: 1 !important; }
    .sq-product-preview-pane { background: var(--sq-cloud) !important; padding: 24px !important; border-right: 1px solid var(--sq-platinum) !important; display: flex !important; flex-direction: column !important; gap: 16px !important; }
    .sq-product-form-pane { padding: 24px 28px !important; display: flex !important; flex-direction: column !important; gap: 20px !important; }
    .sq-form-section { border-bottom: 1px solid var(--sq-cloud) !important; padding-bottom: 18px !important; margin-bottom: 18px !important; }
    .sq-form-section:last-child { border-bottom: none !important; padding-bottom: 0 !important; margin-bottom: 0 !important; }
    .sq-form-section-title { font-size: 12px !important; font-weight: 600 !important; color: var(--sq-slate-gray) !important; text-transform: uppercase !important; letter-spacing: 0.05em !important; margin-bottom: 12px !important; display: flex !important; align-items: center !important; gap: 8px !important; }
    .sq-upload-box { border: 2px dashed var(--sq-platinum) !important; border-radius: 8px !important; background: var(--sq-paper) !important; padding: 20px 16px !important; text-align: center !important; position: relative !important; cursor: pointer !important; transition: border-color 0.2s !important; }
    .sq-upload-box:hover { border-color: var(--sq-signal-blue) !important; }
    .sq-upload-box input[type="file"] { position: absolute !important; inset: 0 !important; opacity: 0 !important; cursor: pointer !important; width: 100% !important; height: 100% !important; }
    .sq-modal__foot { flex-shrink: 0 !important; border-top: 1px solid var(--sq-platinum) !important; padding: 16px 24px !important; background: var(--sq-cloud) !important; border-radius: 0 0 12px 12px !important; display: flex !important; justify-content: flex-end !important; gap: 12px !important; align-items: center !important; }

    @media (max-width: 1024px) { .kpi-row { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 768px) {
        .kpi-row { grid-template-columns: 1fr; }
        .sq-modal__body--split { grid-template-columns: 1fr !important; }
        .sq-product-preview-pane { border-right: none !important; border-bottom: 1px solid var(--sq-platinum) !important; }
    }
</style>

<div class="sq-page" style="padding: 32px; max-width: 1600px; margin: 0 auto;">
    
    <!-- Header & Toolbar -->
    <div class="sq-dash-head" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="sq-h1">Inventory</h1>
            <p class="sq-sub">Manage stock levels, reorder points, and product details.</p>
        </div>
        
        <div style="display:flex; gap:12px; align-items:center; flex-wrap: wrap;">
            <form method="GET" style="display:flex; gap:8px; margin: 0;">
                <select name="filter" class="sq-select" style="width: 160px; height: 40px;" onchange="this.form.submit()">
                    <option value="">All Stock</option>
                    <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out" <?= $filter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
                </select>
                <?php if($search || $filter): ?>
                    <a href="inventory.php" class="sq-btn sq-btn--ghost" style="height: 40px;">Clear</a>
                <?php endif; ?>
            </form>
            <button type="button" id="exportBtn" class="sq-btn sq-btn--outline" style="height: 40px;"><i class="fas fa-file-csv"></i> Export</button>
            <button type="button" id="addProductBtn" class="sq-btn sq-btn--primary" style="height: 40px;"><i class="fas fa-plus"></i> Add Product</button>
        </div>
    </div>

    <?php if (isset($_GET['msg'])): ?><div class="sq-alert sq-alert--success"><?= htmlspecialchars($_GET['msg']) ?></div><?php endif; ?>

    <!-- KPI Summary Cards -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-label">Total Products</div>
            <div class="kpi-value"><?= number_format($total_products) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Stock Value</div>
            <div class="kpi-value" style="color: var(--sq-signal-blue);">Ksh <?= number_format($total_stock_value, 2) ?></div>
        </div>
        <div class="kpi-card" style="<?= $low_stock_count > 0 ? 'border-color: #fbbf24; background: #fffbeb;' : '' ?>">
            <div class="kpi-label">Low Stock Items</div>
            <div class="kpi-value" style="color: #b45309;"><?= number_format($low_stock_count) ?></div>
        </div>
        <div class="kpi-card" style="<?= $out_of_stock_count > 0 ? 'border-color: #f87171; background: #fef2f2;' : '' ?>">
            <div class="kpi-label">Out of Stock</div>
            <div class="kpi-value" style="color: #b91c1c;"><?= number_format($out_of_stock_count) ?></div>
        </div>
    </div>

    <!-- Data Table (Products) -->
    <div class="sq-card sq-card--flat" style="padding: 0; overflow: hidden; margin-bottom: 32px;">
        <div style="overflow-x: auto;">
            <table class="sq-inventory-table">
                <thead style="background: var(--sq-cloud);">
                    <tr>
                        <th class="pinned-left-1" style="padding: 12px 16px; width: 60px;">Image</th>
                        <th class="pinned-left-2" style="padding: 12px 16px; min-width: 250px;">Product & Category</th>
                        <th style="padding: 12px 16px; min-width: 150px;">Serial / Barcode</th>
                        <th style="padding: 12px 16px; text-align: right;">Price</th>
                        <th style="padding: 12px 16px; text-align: center;">Stock</th>
                        <th style="padding: 12px 16px; text-align: center;">Reorder Pt</th>
                        <th class="pinned-right" style="padding: 12px 16px; text-align: right; min-width: 180px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:48px; color:var(--sq-slate);">No products found matching your criteria.</td></tr>
                    <?php else: foreach ($products as $p):
                        $reorder = (int)($p['reorder_point'] ?? 0);
                        $trigger = $reorder > 0 ? $reorder : (int)$p['min_stock_level'];
                        $stock = (int)$p['stock_quantity'];
                        
                        $row_class = '';
                        if ($stock <= 0) $row_class = 'row-out-of-stock';
                        elseif ($stock <= $trigger) $row_class = 'row-low-stock';
                    ?>
                        <tr class="<?= $row_class ?>">
                            <td class="pinned-left-1" style="padding: 12px 16px;">
                                <img src="../assets/images/products/<?= htmlspecialchars($p['image']) ?>" alt="" style="width: 40px; height: 40px; object-fit: cover; border-radius: 6px;" onerror="this.src='../assets/images/placeholder.png'">
                            </td>
                            <td class="pinned-left-2" style="padding: 12px 16px;">
                                <div style="font-weight: 500; color: var(--sq-carbon);"><?= htmlspecialchars($p['product_name']) ?></div>
                                <span class="sq-badge sq-badge--neutral" style="margin-top: 4px; font-size: 10px;"><?= htmlspecialchars($p['category'] ?? 'General') ?></span>
                            </td>
                            <td style="padding: 12px 16px; font-family: monospace; font-size: 12px; color: var(--sq-slate-gray);">
                                <?php if (!empty($p['serial_number'])): ?><div>SN: <?= htmlspecialchars($p['serial_number']) ?></div><?php endif; ?>
                                <?php if (!empty($p['barcode'])): ?><div>Bar: <?= htmlspecialchars($p['barcode']) ?></div><?php endif; ?>
                            </td>
                            <td style="padding: 12px 16px; text-align: right; font-weight: 500;">Ksh <?= number_format($p['selling_price'], 2) ?></td>
                            <td style="padding: 12px 16px; text-align: center;">
                                <?php if ($stock <= 0): ?>
                                    <span class="sq-badge sq-badge--error">Out (0)</span>
                                <?php elseif ($stock <= $trigger): ?>
                                    <span class="sq-badge sq-badge--warning"><?= $stock ?></span>
                                <?php else: ?>
                                    <span class="sq-badge sq-badge--success"><?= $stock ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 12px 16px; text-align: center; font-family: monospace; color: var(--sq-slate-gray);"><?= $reorder > 0 ? $reorder : '—' ?></td>
                            <td class="pinned-right" style="padding: 12px 16px; text-align: right;">
                                <button type="button" onclick="openAdjustModal(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['product_name'])) ?>', <?= $stock ?>)" class="sq-btn sq-btn--outline sq-btn--sm" title="Quick Adjust Stock">
                                    <i class="fas fa-sliders-h"></i>
                                </button>
                                <button type="button" onclick='editProduct(<?= json_encode($p) ?>)' class="sq-btn sq-btn--ghost sq-btn--sm" title="Edit Product">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form action="../actions/product_action.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this product?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="sq-btn sq-btn--ghost-danger sq-btn--sm" title="Delete Product"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- NEW: Audit Trail / Stock Movements Section -->
    <div class="sq-dash-head" style="margin-bottom: 16px;">
        <div>
            <h2 class="sq-h2" style="margin-bottom: 4px;">Stock Movements (Audit Trail)</h2>
            <p class="sq-sub">Live ledger of inventory deductions by cashiers and manual adjustments.</p>
        </div>
    </div>

    <div class="sq-card sq-card--flat" style="padding: 0; overflow: hidden;">
        <div style="overflow-x: auto;">
            <table class="sq-inventory-table">
                <thead style="background: var(--sq-cloud);">
                    <tr>
                        <th style="padding: 12px 16px;">Date & Time</th>
                        <th style="padding: 12px 16px;">Product Name</th>
                        <th style="padding: 12px 16px;">User (Cashier)</th>
                        <th style="padding: 12px 16px;">Type</th>
                        <th style="padding: 12px 16px; text-align: center;">Qty Change</th>
                        <th style="padding: 12px 16px;">Reference / Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($movements)): ?>
                        <tr><td colspan="6" style="text-align:center; padding:32px; color:var(--sq-slate);">No stock movements recorded yet.</td></tr>
                    <?php else: foreach ($movements as $m): 
                        $user_name = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
                        if (empty($user_name)) $user_name = $m['username'];
                        
                        $badge_class = 'audit-badge--adjustment';
                        if ($m['movement_type'] === 'sale') $badge_class = 'audit-badge--sale';
                        if ($m['movement_type'] === 'purchase') $badge_class = 'audit-badge--purchase';
                        
                        $qty_class = $m['quantity_changed'] < 0 ? 'color: #991b1b; font-weight: 600;' : 'color: #166534; font-weight: 600;';
                    ?>
                        <tr>
                            <td style="padding: 12px 16px; color: var(--sq-slate-gray); font-size: 13px;">
                                <?= date('d M Y, h:i A', strtotime($m['created_at'])) ?>
                            </td>
                            <td style="padding: 12px 16px; font-weight: 500;">
                                <?= htmlspecialchars($m['product_name']) ?>
                            </td>
                            <td style="padding: 12px 16px;">
                                <?= htmlspecialchars($user_name) ?> <span style="color:var(--sq-slate-gray); font-size:12px;">(@<?= htmlspecialchars($m['username']) ?>)</span>
                            </td>
                            <td style="padding: 12px 16px;">
                                <span class="audit-badge <?= $badge_class ?>"><?= htmlspecialchars($m['movement_type']) ?></span>
                            </td>
                            <td style="padding: 12px 16px; text-align: center; <?= $qty_class ?>">
                                <?= $m['quantity_changed'] > 0 ? '+' : '' ?><?= (int)$m['quantity_changed'] ?>
                            </td>
                            <td style="padding: 12px 16px; color: var(--sq-slate-gray); font-size: 13px;">
                                <?= htmlspecialchars($m['notes'] ?? '') ?>
                                <?php if ($m['reference_id']): ?>
                                    <br><span style="font-size: 11px; opacity: 0.7;">Ref ID: #<?= $m['reference_id'] ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Main Product Modal (Add/Edit) -->
<div id="productModal" class="sq-modal">
    <div class="sq-modal__panel sq-modal__panel--xl">
        <div class="sq-modal__head">
            <h3 id="modalTitle" class="sq-modal__title">Add new product</h3>
            <button type="button" onclick="closeModal()" class="sq-modal__close"><i class="fas fa-times"></i></button>
        </div>
        
        <form id="productForm" action="../actions/product_action.php" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; flex:1; overflow:hidden;">
            <div class="sq-modal__body--split">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="productId" value="">
                <input type="hidden" name="variants_json" id="variants_json" value="[]">

                <!-- Left Column: Media & Categories -->
                <div class="sq-product-preview-pane">
                    <div class="sq-form-section-title">Product Image</div>
                    <div class="sq-upload-box">
                        <i class="fas fa-cloud-upload-alt" style="font-size: 32px; color: var(--sq-platinum); margin-bottom: 8px;"></i>
                        <div style="font-size: 14px; font-weight: 500; color: var(--sq-carbon);">Click to upload</div>
                        <div style="font-size: 12px; color: var(--sq-slate-gray); margin-top: 4px;">PNG, JPG up to 5MB</div>
                        <input type="file" name="product_image" id="product_image" accept="image/*">
                    </div>

                    <div style="margin-top: 8px;">
                        <label class="sq-field-label">Category *</label>
                        <select name="category" id="category" required class="sq-select">
                            <option value="iPhones">iPhones</option>
                            <option value="Laptops">Laptops</option>
                            <option value="Accessories">Accessories</option>
                            <option value="Gaming">Gaming</option>
                            <option value="Monitors">Monitors</option>
                            <option value="General">General / Other</option>
                        </select>
                    </div>

                    <div style="margin-top: auto; padding-top: 16px;">
                        <label class="sq-field-label">Serial Number</label>
                        <input type="text" name="serial_number" id="serial_number" class="sq-input sq-mono" placeholder="e.g. SN-098873">
                    </div>
                </div>

                <!-- Right Column: Details & Pricing -->
                <div class="sq-product-form-pane">
                    
                    <div class="sq-form-section">
                        <div class="sq-form-section-title"><i class="fas fa-info-circle"></i> Product Details</div>
                        <div style="margin-bottom: 12px;">
                            <label class="sq-field-label">Product Name *</label>
                            <input type="text" name="product_name" id="product_name" required class="sq-input" placeholder="e.g. Dell XPS 15 Laptop">
                        </div>
                        <div class="sq-modal__grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label class="sq-field-label">Barcode</label>
                                <input type="text" name="barcode" id="barcode" class="sq-input sq-mono" placeholder="Scan or enter barcode">
                            </div>
                            <div>
                                <label class="sq-field-label">Specs (comma separated)</label>
                                <input type="text" name="specs" id="specs" class="sq-input" placeholder="e.g. 16GB RAM, 512GB SSD">
                            </div>
                        </div>
                    </div>

                    <div class="sq-form-section">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <label class="sq-field-label" style="margin:0;">Description</label>
                            <button type="button" onclick="generateAIDescription()" id="ai-desc-btn" class="sq-btn sq-btn--ghost sq-btn--sm" style="font-size: 12px; padding: 4px 8px;">
                                <i class="fas fa-sparkles"></i> AI Write
                            </button>
                        </div>
                        <textarea name="description" id="description" class="sq-textarea" rows="3" placeholder="Add product features, condition, or notes..."></textarea>
                    </div>

                    <div class="sq-form-section">
                        <div class="sq-form-section-title"><i class="fas fa-tags"></i> Pricing & Inventory</div>
                        <div class="sq-modal__grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label class="sq-field-label">Selling Price (Ksh) *</label>
                                <input type="number" step="0.01" name="selling_price" id="selling_price" required class="sq-input" placeholder="0.00">
                            </div>
                            <div>
                                <label class="sq-field-label">Cost Price (Ksh) *</label>
                                <input type="number" step="0.01" name="cost_price" id="cost_price" required class="sq-input" placeholder="0.00">
                            </div>
                        </div>
                        <div class="sq-modal__grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 12px;">
                            <div>
                                <label class="sq-field-label">Stock Quantity *</label>
                                <input type="number" name="stock_quantity" id="stock_quantity" required class="sq-input" placeholder="Current available stock">
                            </div>
                            <div>
                                <label class="sq-field-label">Min Stock Alert *</label>
                                <input type="number" name="min_stock_level" id="min_stock_level" value="5" required class="sq-input" placeholder="Alert threshold">
                            </div>
                        </div>
                    </div>

                    <div class="sq-form-section">
                        <div class="sq-form-section-title"><i class="fas fa-sync-alt"></i> Replenishment Settings</div>
                        <div class="sq-modal__grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label class="sq-field-label">Reorder Point</label>
                                <input type="number" name="reorder_point" id="reorder_point" min="0" class="sq-input" placeholder="e.g. 15">
                            </div>
                            <div>
                                <label class="sq-field-label">Safety Stock</label>
                                <input type="number" name="safety_stock" id="safety_stock" min="0" value="5" class="sq-input">
                            </div>
                        </div>
                        <div class="sq-modal__grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 12px;">
                            <div>
                                <label class="sq-field-label">Lead Time (Days)</label>
                                <input type="number" name="lead_time_days" id="lead_time_days" min="1" value="7" class="sq-input">
                            </div>
                            <div>
                                <label class="sq-field-label">Supplier</label>
                                <select name="supplier_id" id="supplier_id" class="sq-select">
                                    <option value="">— Select Supplier —</option>
                                    <?php foreach ($suppliers as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['supplier_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="sq-form-section">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                            <div class="sq-form-section-title" style="margin:0;"><i class="fas fa-layer-group"></i> Product Variants</div>
                            <button type="button" onclick="addVariantRow()" class="sq-btn sq-btn--outline sq-btn--sm" style="font-size:12px; padding: 4px 10px;">
                                <i class="fas fa-plus"></i> Add Variant
                            </button>
                        </div>
                        <div id="variants-container" style="display: flex; flex-direction: column; gap: 8px;">
                            <!-- Variant rows appended by JS -->
                        </div>
                    </div>

                </div>
            </div>

            <div class="sq-modal__foot">
                <button type="button" onclick="closeModal()" class="sq-btn sq-btn--ghost">Cancel</button>
                <button type="submit" class="sq-btn sq-btn--primary">Save Product</button>
            </div>
        </form>
    </div>
</div>

<!-- Quick Stock Adjust Modal -->
<div id="adjustModal" class="sq-modal">
    <div class="sq-modal__panel sq-modal__panel--sm">
        <div class="sq-modal__head">
            <h3 class="sq-modal__title">Adjust Stock</h3>
            <button type="button" onclick="closeAdjustModal()" class="sq-modal__close"><i class="fas fa-times"></i></button>
        </div>
        <form action="../actions/product_action.php" method="POST">
            <div class="sq-modal__body" style="padding: 24px;">
                <input type="hidden" name="action" value="adjust_stock">
                <input type="hidden" name="id" id="adjustProductId">
                
                <h4 style="margin: 0 0 16px 0; font-size: 18px;" id="adjustProductName">Product Name</h4>

                <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px; background: var(--sq-cloud); border-radius: 4px; margin-bottom: 16px;">
                    <div>
                        <div style="font-size: 12px; color: var(--sq-slate-gray); text-transform: uppercase;">Current</div>
                        <div style="font-size: 24px; font-weight: 600; color: var(--sq-carbon);" id="adjustCurrentStock">0</div>
                    </div>
                    <i class="fas fa-arrow-right" style="color: var(--sq-platinum); font-size: 20px;"></i>
                    <div style="text-align: right;">
                        <div style="font-size: 12px; color: var(--sq-slate-gray); text-transform: uppercase;">New Stock</div>
                        <div style="font-size: 24px; font-weight: 600; color: var(--sq-signal-blue);" id="adjustNewStock">0</div>
                    </div>
                </div>

                <div style="margin-bottom:16px;">
                    <label class="sq-field-label">Adjustment (+ or -)</label>
                    <input type="number" name="adjustment_qty" id="adjustmentQty" required class="sq-input" placeholder="e.g. 5 or -2" oninput="calcNewStock()">
                </div>
                
                <div style="margin-bottom:16px;">
                    <label class="sq-field-label">Reason</label>
                    <select name="reason" class="sq-select" required>
                        <option value="Stocktake Correction">Stocktake Correction</option>
                        <option value="Damaged Goods">Damaged Goods</option>
                        <option value="Theft/Loss">Theft/Loss</option>
                        <option value="Return">Customer Return</option>
                        <option value="Restock">New Delivery / Restock</option>
                    </select>
                </div>
            </div>
            <div class="sq-modal__foot">
                <button type="button" onclick="closeAdjustModal()" class="sq-btn sq-btn--ghost">Cancel</button>
                <button type="submit" class="sq-btn sq-btn--primary">Apply Adjustment</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Forces the page to stay at the top when loading the inventory page
        window.scrollTo(0, 0);

        const modal = document.getElementById('productModal');
        const adjustModal = document.getElementById('adjustModal');
        let baseStock = 0;

        // Attach event listeners
        document.getElementById('addProductBtn').addEventListener('click', function() {
            openModal();
        });

        document.getElementById('exportBtn').addEventListener('click', function() {
            exportTableToCSV('inventory.csv');
        });

        // Close modals if clicking the dark background
        window.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
            if (e.target === adjustModal) closeAdjustModal();
        });

        // --- Main Product Modal Logic ---
        window.openModal = function() {
            document.getElementById('modalTitle').innerText = 'Add new product';
            document.getElementById('formAction').value = 'add';
            document.getElementById('productId').value = '';
            document.getElementById('product_name').value = '';
            document.getElementById('category').value = 'General';
            document.getElementById('description').value = '';
            document.getElementById('product_image').value = '';
            document.getElementById('barcode').value = '';
            document.getElementById('specs').value = '';
            document.getElementById('serial_number').value = '';
            document.getElementById('reorder_point').value = '';
            document.getElementById('safety_stock').value = '5';
            document.getElementById('lead_time_days').value = '7';
            document.getElementById('supplier_id').value = '';
            document.getElementById('cost_price').value = '';
            document.getElementById('selling_price').value = '';
            document.getElementById('stock_quantity').value = '';
            document.getElementById('min_stock_level').value = '5';
            document.getElementById('variants-container').innerHTML = '';
            
            modal.classList.add('is-open');
            document.body.classList.add('modal-open');
        }

        window.closeModal = function() { 
            modal.classList.remove('is-open'); 
            document.body.classList.remove('modal-open');
        }

        window.editProduct = function(product) {
            document.getElementById('modalTitle').innerText = 'Edit product';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('productId').value = product.id;
            document.getElementById('product_name').value = product.product_name;
            document.getElementById('category').value = product.category || 'General';
            document.getElementById('description').value = product.description || '';
            document.getElementById('product_image').value = '';
            document.getElementById('barcode').value = product.barcode || '';
            document.getElementById('specs').value = product.specs || '';
            document.getElementById('serial_number').value = product.serial_number || '';
            document.getElementById('reorder_point').value = product.reorder_point || '';
            document.getElementById('safety_stock').value = product.safety_stock || '5';
            document.getElementById('lead_time_days').value = product.lead_time_days || '7';
            document.getElementById('supplier_id').value = product.supplier_id || '';
            document.getElementById('cost_price').value = product.cost_price;
            document.getElementById('selling_price').value = product.selling_price;
            document.getElementById('stock_quantity').value = product.stock_quantity;
            document.getElementById('min_stock_level').value = product.min_stock_level;
            document.getElementById('variants-container').innerHTML = '';
            
            modal.classList.add('is-open');
            document.body.classList.add('modal-open');
        }

        window.addVariantRow = function(specName, price, stock) {
            specName = specName || ''; price = price || ''; stock = stock || '';
            const container = document.getElementById('variants-container');
            const row = document.createElement('div');
            row.className = 'variant-row';
            row.style.display = 'flex'; 
            row.style.gap = '8px'; 
            row.style.alignItems = 'center';
            row.innerHTML = `
                <input type="text" placeholder="Variant (e.g. 256GB Black)" value="${specName}" class="variant-spec sq-input" style="flex:2;">
                <input type="number" placeholder="Price" value="${price}" class="variant-price sq-input" style="flex:1;">
                <input type="number" placeholder="Stock" value="${stock}" class="variant-stock sq-input" style="flex:1;">
                <button type="button" onclick="this.parentElement.remove()" class="sq-btn sq-btn--ghost-danger sq-btn--sm" style="padding: 8px 10px;"><i class="fas fa-times"></i></button>
            `;
            container.appendChild(row);
        }

        document.getElementById('productForm').addEventListener('submit', function() {
            const rows = document.querySelectorAll('.variant-row');
            const variants = [];
            rows.forEach(row => {
                const spec = row.querySelector('.variant-spec').value;
                const price = row.querySelector('.variant-price').value;
                const stock = row.querySelector('.variant-stock').value;
                if (spec && price) variants.push({ spec_name: spec, selling_price: parseFloat(price), stock_quantity: parseInt(stock) || 0 });
            });
            document.getElementById('variants_json').value = JSON.stringify(variants);
        });

        // --- UPDATED AI DESCRIPTION FUNCTION ---
        window.generateAIDescription = function() {
            const productName = document.getElementById('product_name').value;
            const descField = document.getElementById('description');
            const aiBtn = document.getElementById('ai-desc-btn');
            if (!productName.trim()) { alert('Type a Product Name first!'); return; }
            
            aiBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Writing...';
            aiBtn.disabled = true;
            
            fetch('../actions/generate_description.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ product_name: productName })
            })
            .then(async r => {
                const text = await r.text(); 
                try {
                    return JSON.parse(text); 
                } catch (e) {
                    console.error("Server returned broken JSON:", text); 
                    throw new Error("Invalid response from server. Check console.");
                }
            })
            .then(d => { 
                if (d.success) {
                    descField.value = d.description; 
                } else {
                    alert('Error: ' + d.error); 
                }
            })
            .catch((error) => {
                alert('Connection failed: ' + error.message);
            })
            .finally(() => { 
                aiBtn.innerHTML = '<i class="fas fa-sparkles"></i> AI Write'; 
                aiBtn.disabled = false; 
            });
        }

        // --- Quick Adjust Modal Logic ---
        window.openAdjustModal = function(id, name, currentStock) {
            document.getElementById('adjustProductId').value = id;
            document.getElementById('adjustProductName').textContent = name;
            document.getElementById('adjustCurrentStock').textContent = currentStock;
            document.getElementById('adjustNewStock').textContent = currentStock;
            document.getElementById('adjustmentQty').value = '';
            baseStock = currentStock;
            
            adjustModal.classList.add('is-open');
            document.body.classList.add('modal-open');
            
            // Focus input AFTER modal opens to prevent page scrolling
            setTimeout(() => document.getElementById('adjustmentQty').focus(), 100);
        }

        window.closeAdjustModal = function() {
            adjustModal.classList.remove('is-open');
            document.body.classList.remove('modal-open');
        }

        window.calcNewStock = function() {
            const adj = parseInt(document.getElementById('adjustmentQty').value) || 0;
            const newStock = baseStock + adj;
            const newStockEl = document.getElementById('adjustNewStock');
            newStockEl.textContent = newStock;
            newStockEl.style.color = newStock < 0 ? '#d92d20' : 'var(--sq-signal-blue)';
        }

        // --- CSV Export Logic ---
        window.exportTableToCSV = function(filename) {
            var csv = [];
            // ONLY select the main product table, not the audit trail table
            var rows = document.querySelectorAll(".sq-inventory-table:first-of-type tr");
            for (var i = 0; i < rows.length; i++) {
                var row = [], cols = rows[i].querySelectorAll("td, th");
                for (var j = 0; j < cols.length; j++) {
                    if (j === 0 || j === cols.length - 1) continue; 
                    var text = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, " ").trim();
                    row.push('"' + text.replace(/"/g, '""') + '"');
                }
                csv.push(row.join(","));
            }
            var csvFile = new Blob([csv.join("\n")], {type: "text/csv"});
            var downloadLink = document.createElement("a");
            downloadLink.download = filename;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>