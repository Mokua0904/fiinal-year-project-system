<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

if (($_SESSION['role'] ?? '') !== 'Admin') { 
    header("Location: dashboard.php"); 
    exit(); 
}

$action_msg = '';
$error_msg = '';

// --- 1. Handle Transfer Request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'transfer') {
    $source_id = (int)$_POST['source_branch_id'];
    $dest_id = (int)$_POST['destination_branch_id'];
    $product_id = (int)$_POST['product_id'];
    $qty = (int)$_POST['quantity'];

    if ($source_id === $dest_id) {
        $error_msg = "Source and destination branches cannot be the same.";
    } elseif ($qty <= 0) {
        $error_msg = "Quantity must be greater than zero.";
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Check source product availability
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND branch_id = ?");
            $stmt->execute([$product_id, $source_id]);
            $source_prod = $stmt->fetch();

            if (!$source_prod) {
                throw new Exception("Product not found in the source branch.");
            }
            if ($source_prod['stock_quantity'] < $qty) {
                throw new Exception("Insufficient stock in source branch. Available: {$source_prod['stock_quantity']}");
            }

            // 2. Deduct from source branch
            $stmt = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
            $stmt->execute([$qty, $product_id]);

            // 3. Add to destination branch
            // Check if the product already exists in the destination branch (match by product_name)
            $stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ? AND branch_id = ?");
            $stmt->execute([$source_prod['product_name'], $dest_id]);
            $dest_prod = $stmt->fetch();

            if ($dest_prod) {
                // Update existing
                $stmt = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
                $stmt->execute([$qty, $dest_prod['id']]);
            } else {
                // Clone product to new branch
                $sql = "INSERT INTO products (branch_id, product_name, category, barcode, cost_price, selling_price, stock_quantity, min_stock_level, image) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $dest_id, 
                    $source_prod['product_name'], 
                    $source_prod['category'], 
                    $source_prod['barcode'], 
                    $source_prod['cost_price'], 
                    $source_prod['selling_price'], 
                    $qty, 
                    $source_prod['min_stock_level'], 
                    $source_prod['image']
                ]);
            }

            // 4. Log the transfer
            $stmt = $pdo->prepare("INSERT INTO stock_transfers (source_branch_id, destination_branch_id, product_id, quantity) VALUES (?, ?, ?, ?)");
            $stmt->execute([$source_id, $dest_id, $product_id, $qty]);

            $pdo->commit();
            $action_msg = "Successfully transferred {$qty} units of {$source_prod['product_name']}.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error_msg = $e->getMessage();
        }
    }
}

// --- 2. Fetch Branches & Products for the UI ---
$branches = $pdo->query("SELECT id, branch_name FROM branches WHERE status = 'Active' ORDER BY branch_name")->fetchAll();

// Fetch all products grouped by branch so JavaScript can filter them dynamically
$stmt = $pdo->query("
    SELECT p.id, p.product_name, p.stock_quantity, p.branch_id, p.barcode 
    FROM products p
    WHERE p.stock_quantity > 0
    ORDER BY p.product_name
");
$all_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Transfer History
$history = $pdo->query("
    SELECT st.*, 
           p.product_name, 
           b1.branch_name as source_name, 
           b2.branch_name as dest_name
    FROM stock_transfers st
    JOIN products p ON st.product_id = p.id
    JOIN branches b1 ON st.source_branch_id = b1.id
    JOIN branches b2 ON st.destination_branch_id = b2.id
    ORDER BY st.id DESC LIMIT 50
")->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Page Layout */
    .sq-page-container { padding: 32px; max-width: 1400px; margin: 0 auto; }
    .toolbar-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 16px; flex-wrap: wrap; }

    /* Table */
    .table-wrapper { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; }
    .sq-table th { background: #f8fafc; padding: 16px 24px; font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; border-bottom: 1px solid var(--sq-platinum); }
    .sq-table td { padding: 16px 24px; border-bottom: 1px solid var(--sq-cloud); vertical-align: middle; }
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
    
    /* Modal */
    .sq-modal { position: fixed !important; inset: 0 !important; background: rgba(0,0,0,0.5) !important; backdrop-filter: blur(4px) !important; z-index: 99999 !important; display: none !important; align-items: center !important; justify-content: center !important; }
    .sq-modal.is-open { display: flex !important; }
    .sq-modal__panel { background: var(--sq-paper) !important; border-radius: 12px !important; display: flex !important; flex-direction: column !important; width: 95% !important; max-width: 600px !important; }
    .sq-modal__head { padding: 24px !important; border-bottom: 1px solid var(--sq-platinum) !important; display: flex !important; justify-content: space-between !important; }
    .sq-modal__body { padding: 24px !important; }
    .sq-modal__foot { padding: 16px 24px !important; border-top: 1px solid var(--sq-platinum) !important; background: #f8fafc !important; display: flex !important; justify-content: flex-end !important; gap: 12px !important; }

    .transfer-arrow { display: flex; justify-content: center; align-items: center; color: var(--sq-slate-gray); font-size: 20px; padding: 10px 0; }
</style>

<div class="sq-page-container">
    
    <div class="sq-dash-head" style="margin-bottom: 24px;">
        <div>
            <h1 class="sq-h1">Stock Transfers</h1>
            <p class="sq-sub">Move inventory between branches to balance stock levels.</p>
        </div>
        <div style="display: flex; gap: 12px;">
            <a href="branches.php" class="sq-btn sq-btn--outline" style="height: 44px;">Back to Branches</a>
            <button type="button" onclick="openModal()" class="sq-btn sq-btn--primary" style="height: 44px;">
                <i class="fas fa-exchange-alt"></i> New Transfer
            </button>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($action_msg): ?><div class="sq-alert sq-alert--success"><?= htmlspecialchars($action_msg) ?></div><?php endif; ?>
    <?php if ($error_msg): ?><div class="sq-alert sq-alert--error"><?= htmlspecialchars($error_msg) ?></div><?php endif; ?>

    <!-- Transfer History Table -->
    <div class="table-wrapper">
        <table class="sq-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th>From (Source)</th>
                    <th>To (Destination)</th>
                    <th style="text-align:center;">Quantity</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                    <tr><td colspan="5" style="text-align:center; padding:48px;">No stock transfers recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach($history as $h): ?>
                        <tr>
                            <td class="sq-mono" style="font-size:12px; color:var(--sq-slate-gray);">
                                <?= date('M d, Y h:i A', strtotime($h['created_at'])) ?>
                            </td>
                            <td style="font-weight:600; color:var(--sq-carbon);">
                                <?= htmlspecialchars($h['product_name']) ?>
                            </td>
                            <td>
                                <span class="sq-badge sq-badge--error" style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;">
                                    <i class="fas fa-arrow-up"></i> <?= htmlspecialchars($h['source_name']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="sq-badge sq-badge--success" style="background: #ecfdf5; color: #15803d; border: 1px solid #a7f3d0;">
                                    <i class="fas fa-arrow-down"></i> <?= htmlspecialchars($h['dest_name']) ?>
                                </span>
                            </td>
                            <td style="text-align:center; font-weight:600; font-size:16px;">
                                <?= number_format($h['quantity']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Transfer Modal -->
<div id="transferModal" class="sq-modal">
    <div class="sq-modal__panel">
        <div class="sq-modal__head">
            <h3 style="margin:0; font-size: 20px; font-weight: 600;">Initiate Stock Transfer</h3>
            <button type="button" onclick="closeModal()" style="background:var(--sq-cloud); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        
        <form method="POST" action="">
            <div class="sq-modal__body">
                <input type="hidden" name="action" value="transfer">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="sq-field-label">Source Branch (From) *</label>
                        <select name="source_branch_id" id="source_branch_id" required class="sq-select" onchange="filterProducts()">
                            <option value="">— Select Source —</option>
                            <?php foreach($branches as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['branch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sq-field-label">Destination Branch (To) *</label>
                        <select name="destination_branch_id" id="destination_branch_id" required class="sq-select">
                            <option value="">— Select Destination —</option>
                            <?php foreach($branches as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['branch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Select Product *</label>
                    <select name="product_id" id="product_id" required class="sq-select" onchange="updateMaxQty()">
                        <option value="">— Select a source branch first —</option>
                    </select>
                </div>

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Quantity to Transfer *</label>
                    <input type="number" name="quantity" id="quantity" required class="sq-input" min="1" placeholder="Enter quantity">
                    <div id="stock_hint" style="font-size: 12px; color: var(--sq-slate-gray); margin-top: 6px;"></div>
                </div>
            </div>

            <div class="sq-modal__foot">
                <button type="button" onclick="closeModal()" class="sq-btn sq-btn--ghost">Cancel</button>
                <button type="submit" class="sq-btn sq-btn--primary"><i class="fas fa-check"></i> Execute Transfer</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Pass PHP products to JavaScript
    const allProducts = <?= json_encode($all_products) ?>;
    const modal = document.getElementById('transferModal');
    const productSelect = document.getElementById('product_id');
    const qtyInput = document.getElementById('quantity');
    const stockHint = document.getElementById('stock_hint');

    function openModal() {
        document.getElementById('source_branch_id').value = '';
        document.getElementById('destination_branch_id').value = '';
        productSelect.innerHTML = '<option value="">— Select a source branch first —</option>';
        qtyInput.value = '';
        stockHint.textContent = '';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('is-open');
        document.body.style.overflow = 'auto';
    }

    // Dynamically filter products based on selected source branch
    function filterProducts() {
        const sourceId = document.getElementById('source_branch_id').value;
        productSelect.innerHTML = '<option value="">— Select Product —</option>';
        qtyInput.value = '';
        stockHint.textContent = '';

        if (!sourceId) return;

        // Filter the main product array
        const branchProducts = allProducts.filter(p => p.branch_id == sourceId);

        if (branchProducts.length === 0) {
            productSelect.innerHTML = '<option value="">No stock available in this branch</option>';
            return;
        }

        branchProducts.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = `${p.product_name} (Stock: ${p.stock_quantity})`;
            opt.setAttribute('data-stock', p.stock_quantity);
            productSelect.appendChild(opt);
        });
    }

    // Update the max quantity and hint when a product is selected
    function updateMaxQty() {
        const selectedOption = productSelect.options[productSelect.selectedIndex];
        if (selectedOption.value) {
            const stock = selectedOption.getAttribute('data-stock');
            qtyInput.max = stock;
            stockHint.innerHTML = `<i class="fas fa-info-circle"></i> Available to transfer: <strong>${stock} units</strong>`;
        } else {
            qtyInput.max = '';
            stockHint.textContent = '';
        }
    }

    window.onclick = function(event) {
        if (event.target == modal) closeModal();
    }
</script>

<?php require_once '../includes/footer.php'; ?>