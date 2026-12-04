<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

if (($_SESSION['role'] ?? '') !== 'Admin') { 
    header("Location: dashboard.php"); 
    exit(); 
}

$action_msg = '';
$error_msg = '';

// --- 1. Handle Add / Edit Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['branch_name'] ?? '');
    $manager_id = !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null;
    $address = trim($_POST['address'] ?? '');
    $type = $_POST['branch_type'] ?? 'Branch';
    $status = $_POST['status'] ?? 'Active';

    if ($action === 'add' && $name) {
        try {
            // Notice we are now saving manager_id, not manager_name
            $stmt = $pdo->prepare("INSERT INTO branches (branch_name, manager_id, address, branch_type, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $manager_id, $address, $type, $status]);
            $action_msg = "Branch '$name' added successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error adding branch: " . $e->getMessage();
        }
    } elseif ($action === 'edit' && $name && isset($_POST['id'])) {
        try {
            $stmt = $pdo->prepare("UPDATE branches SET branch_name=?, manager_id=?, address=?, branch_type=?, status=? WHERE id=?");
            $stmt->execute([$name, $manager_id, $address, $type, $status, $_POST['id']]);
            $action_msg = "Branch '$name' updated successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error updating branch: " . $e->getMessage();
        }
    }
}

// --- 2. Fetch Branches with Real-Time Advanced Metrics ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$sql = "
    SELECT b.*, u.username as manager_name,
    (SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE branch_id = b.id AND DATE(created_at) = CURDATE()) as today_sales,
    (SELECT COALESCE(SUM(stock_quantity * selling_price), 0) FROM products WHERE branch_id = b.id) as stock_value,
    (SELECT COUNT(id) FROM users WHERE branch_id = b.id AND status = 'Active') as staff_count
    FROM branches b
    LEFT JOIN users u ON b.manager_id = u.id
";
$params = [];

if ($search) {
    $sql .= " WHERE b.branch_name LIKE ? OR b.address LIKE ?";
    $params = ["%$search%", "%$search%"];
}
$sql .= " ORDER BY b.branch_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$branches = $stmt->fetchAll();

// Fetch managers to populate the dropdown in the modal
$managers = $pdo->query("SELECT id, username FROM users WHERE role IN ('Admin', 'Manager') ORDER BY username")->fetchAll();

// --- 3. Calculate Global KPIs ---
$total_branches = count($branches);
$total_network_sales = 0;
$total_network_stock = 0;
foreach ($branches as $b) {
    $total_network_sales += $b['today_sales'];
    $total_network_stock += $b['stock_value'];
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Page Layout */
    .sq-page-container { padding: 32px; max-width: 1400px; margin: 0 auto; }
    .toolbar-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 16px; flex-wrap: wrap; }
    .toolbar-search { position: relative; display: flex; align-items: center; width: 320px; max-width: 100%; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 6px; }
    .toolbar-search i { position: absolute; left: 14px; color: var(--sq-slate-gray); font-size: 14px; }
    .toolbar-search input { padding: 12px 14px 12px 40px; border: none; background: transparent; width: 100%; outline: none; font-size: 14px; }

    /* KPI Cards */
    .kpi-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 24px; }
    .kpi-card { background: var(--sq-paper); padding: 24px; border-radius: 8px; border: 1px solid var(--sq-platinum); }
    .kpi-label { font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; margin-bottom: 8px; }
    .kpi-value { font-size: 32px; font-weight: 600; color: var(--sq-carbon); font-family: var(--sq-font-display); line-height: 1; }

    /* Table */
    .table-wrapper { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; }
    .sq-table th { background: #f8fafc; padding: 16px 24px; font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; border-bottom: 1px solid var(--sq-platinum); }
    .sq-table td { padding: 16px 24px; border-bottom: 1px solid var(--sq-cloud); vertical-align: middle; }
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
    
    /* Cell Styles */
    .branch-name { font-weight: 600; font-size: 15px; color: var(--sq-carbon); }
    .branch-address { font-size: 12px; color: var(--sq-slate-gray); margin-top: 4px; }
    .metric-value { font-size: 15px; font-weight: 600; color: var(--sq-carbon); }

    /* Modal */
    .sq-modal { position: fixed !important; inset: 0 !important; background: rgba(0,0,0,0.5) !important; backdrop-filter: blur(4px) !important; z-index: 99999 !important; display: none !important; align-items: center !important; justify-content: center !important; }
    .sq-modal.is-open { display: flex !important; }
    .sq-modal__panel { background: var(--sq-paper) !important; border-radius: 12px !important; display: flex !important; flex-direction: column !important; width: 95% !important; max-width: 550px !important; }
    .sq-modal__head { padding: 24px !important; border-bottom: 1px solid var(--sq-platinum) !important; display: flex !important; justify-content: space-between !important; }
    .sq-modal__body { padding: 24px !important; }
    .sq-modal__foot { padding: 16px 24px !important; border-top: 1px solid var(--sq-platinum) !important; background: #f8fafc !important; display: flex !important; justify-content: flex-end !important; gap: 12px !important; }
</style>

<div class="sq-page-container">
    
    <div class="sq-dash-head" style="margin-bottom: 24px;">
        <div>
            <h1 class="sq-h1">Branch Network</h1>
            <p class="sq-sub">Monitor performance, stock levels, and staff across all locations.</p>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($action_msg): ?><div class="sq-alert sq-alert--success"><?= htmlspecialchars($action_msg) ?></div><?php endif; ?>
    <?php if ($error_msg): ?><div class="sq-alert sq-alert--error"><?= htmlspecialchars($error_msg) ?></div><?php endif; ?>

    <!-- Toolbar -->
    <div class="toolbar-row">
        <form method="GET" style="margin: 0;">
            <div class="toolbar-search">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search branches...">
            </div>
        </form>
        <div style="display: flex; gap: 12px;">
            <a href="stock_transfers.php" class="sq-btn sq-btn--outline" style="height: 44px;"><i class="fas fa-exchange-alt"></i> Transfer Stock</a>
            <button type="button" onclick="openModal()" class="sq-btn sq-btn--primary" style="height: 44px;">
                <i class="fas fa-plus"></i> Add Branch
            </button>
        </div>
    </div>

    <!-- Global KPIs -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-label">Total Branches</div>
            <div class="kpi-value"><?= number_format($total_branches) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Network Sales (Today)</div>
            <div class="kpi-value" style="color: #10b981;">Ksh <?= number_format($total_network_sales, 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Network Stock Value</div>
            <div class="kpi-value" style="color: var(--sq-signal-blue);">Ksh <?= number_format($total_network_stock, 2) ?></div>
        </div>
    </div>

    <!-- Advanced Data Table -->
    <div class="table-wrapper">
        <table class="sq-table">
            <thead>
                <tr>
                    <th>Branch Location</th>
                    <th>Manager</th>
                    <th style="text-align:right;">Today's Sales</th>
                    <th style="text-align:right;">Stock Value</th>
                    <th style="text-align:center;">Staff</th>
                    <th style="text-align:center;">Status</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($branches)): ?>
                    <tr><td colspan="7" style="text-align:center; padding:48px;">No branches found.</td></tr>
                <?php else: ?>
                    <?php foreach($branches as $b): ?>
                        <tr>
                            <td>
                                <div class="branch-name">
                                    <?= htmlspecialchars($b['branch_name']) ?>
                                    <?php if(($b['branch_type'] ?? '') === 'HQ'): ?>
                                        <span class="sq-badge sq-badge--signal" style="margin-left: 8px; font-size: 10px;">HQ</span>
                                    <?php endif; ?>
                                </div>
                                <div class="branch-address"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($b['address'] ?? 'No address') ?></div>
                            </td>
                            <td style="font-weight: 500;"><?= htmlspecialchars($b['manager_name'] ?? 'Unassigned') ?></td>
                            <td style="text-align:right;">
                                <div class="metric-value" style="color: #10b981;">Ksh <?= number_format($b['today_sales'], 2) ?></div>
                            </td>
                            <td style="text-align:right;">
                                <div class="metric-value">Ksh <?= number_format($b['stock_value'], 2) ?></div>
                            </td>
                            <td style="text-align:center;">
                                <span class="sq-badge sq-badge--neutral"><i class="fas fa-users" style="font-size:10px;"></i> <?= number_format($b['staff_count']) ?></span>
                            </td>
                            <td style="text-align:center;">
                                <span class="sq-badge <?= ($b['status'] ?? 'Active') === 'Active' ? 'sq-badge--success' : 'sq-badge--error' ?>">
                                    <?= htmlspecialchars($b['status'] ?? 'Active') ?>
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <a href="dashboard.php?branch=<?= $b['id'] ?>" class="sq-btn sq-btn--ghost sq-btn--sm" title="View Branch Dashboard">
                                    <i class="fas fa-chart-pie"></i>
                                </a>
                                <button type="button" onclick='editBranch(<?= json_encode($b) ?>)' class="sq-btn sq-btn--outline sq-btn--sm">
                                    <i class="fas fa-pen"></i> Edit
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Branch Modal (Add/Edit) -->
<div id="branchModal" class="sq-modal">
    <div class="sq-modal__panel">
        <div class="sq-modal__head">
            <h3 id="modalTitle" style="margin:0; font-size: 20px; font-weight: 600;">Add New Branch</h3>
            <button type="button" onclick="closeModal()" style="background:var(--sq-cloud); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        
        <form method="POST" action="">
            <div class="sq-modal__body">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="branchId" value="">

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Branch Name *</label>
                    <input type="text" name="branch_name" id="branch_name" required class="sq-input" placeholder="e.g. Downtown Store">
                </div>

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Assign Manager</label>
                    <select name="manager_id" id="manager_id" class="sq-select">
                        <option value="">— Unassigned —</option>
                        <?php foreach($managers as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Physical Address</label>
                    <textarea name="address" id="address" class="sq-textarea" rows="2"></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div>
                        <label class="sq-field-label">Branch Type</label>
                        <select name="branch_type" id="branch_type" class="sq-select">
                            <option value="Branch">Standard Branch</option>
                            <option value="HQ">Headquarters (HQ)</option>
                            <option value="Warehouse">Warehouse</option>
                        </select>
                    </div>
                    <div>
                        <label class="sq-field-label">Status</label>
                        <select name="status" id="status" class="sq-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="sq-modal__foot">
                <button type="button" onclick="closeModal()" class="sq-btn sq-btn--ghost">Cancel</button>
                <button type="submit" class="sq-btn sq-btn--primary">Save Branch</button>
            </div>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('branchModal');

    function openModal() {
        document.getElementById('modalTitle').innerText = 'Add New Branch';
        document.getElementById('formAction').value = 'add';
        document.getElementById('branchId').value = '';
        
        document.getElementById('branch_name').value = '';
        document.getElementById('manager_id').value = '';
        document.getElementById('address').value = '';
        document.getElementById('branch_type').value = 'Branch';
        document.getElementById('status').value = 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('is-open');
        document.body.style.overflow = 'auto';
    }

    function editBranch(branch) {
        document.getElementById('modalTitle').innerText = 'Edit Branch';
        document.getElementById('formAction').value = 'edit';
        document.getElementById('branchId').value = branch.id;
        
        document.getElementById('branch_name').value = branch.branch_name || '';
        document.getElementById('manager_id').value = branch.manager_id || '';
        document.getElementById('address').value = branch.address || '';
        document.getElementById('branch_type').value = branch.branch_type || 'Branch';
        document.getElementById('status').value = branch.status || 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    window.onclick = function(event) {
        if (event.target == modal) closeModal();
    }
</script>

<?php require_once '../includes/footer.php'; ?>