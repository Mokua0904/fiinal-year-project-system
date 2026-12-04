<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

$action_msg = '';
$error_msg = '';

// --- 1. Handle Add / Edit Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $type = $_POST['customer_type'] ?? 'Walk-in';
    $status = $_POST['status'] ?? 'Active';

    if ($action === 'add' && $name) {
        try {
            $stmt = $pdo->prepare("INSERT INTO customers (full_name, phone, email, customer_type, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $phone, $email, $type, $status]);
            $action_msg = "Customer '$name' added successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error adding customer: " . $e->getMessage();
        }
    } elseif ($action === 'edit' && $name && isset($_POST['id'])) {
        try {
            $stmt = $pdo->prepare("UPDATE customers SET full_name=?, phone=?, email=?, customer_type=?, status=? WHERE id=?");
            $stmt->execute([$name, $phone, $email, $type, $status, $_POST['id']]);
            $action_msg = "Customer '$name' updated successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error updating customer: " . $e->getMessage();
        }
    }
}

// --- 2. Fetch Customers ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sql = "SELECT * FROM customers";
$params = [];

if ($search) {
    $sql .= " WHERE full_name LIKE ? OR phone LIKE ? OR email LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%"];
}
$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

// --- 3. Calculate KPIs ---
$total_customers = count($customers);
$vip_count = 0;
$total_revenue = 0;

foreach ($customers as $c) {
    if (($c['customer_type'] ?? '') === 'VIP') $vip_count++;
    $total_revenue += ($c['total_spend'] ?? 0);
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
    .customer-cell { display: flex; align-items: center; gap: 12px; }
    .customer-name { font-weight: 600; font-size: 15px; color: var(--sq-carbon); }
    .customer-meta { font-size: 12px; color: var(--sq-slate-gray); margin-top: 2px; }
    .contact-info { display: flex; flex-direction: column; gap: 4px; font-size: 13px; }
    .contact-link { color: var(--sq-slate-gray); text-decoration: none; display: flex; align-items: center; gap: 6px; }
    .contact-link:hover { color: var(--sq-signal-blue); }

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
            <h1 class="sq-h1">Customers</h1>
            <p class="sq-sub">Track clients, contact info, loyalty tiers, and spending history.</p>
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
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, phone, or email...">
            </div>
        </form>
        <button type="button" onclick="openModal()" class="sq-btn sq-btn--primary" style="height: 44px;">
            <i class="fas fa-user-plus"></i> Add Customer
        </button>
    </div>

    <!-- KPIs -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-label">Total Customers</div>
            <div class="kpi-value"><?= number_format($total_customers) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">VIP Members</div>
            <div class="kpi-value" style="color: #8b5cf6;"><?= number_format($vip_count) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Customer Spend</div>
            <div class="kpi-value" style="color: #10b981;">Ksh <?= number_format($total_revenue, 2) ?></div>
        </div>
    </div>

    <!-- Table -->
    <div class="table-wrapper">
        <table class="sq-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Contact Information</th>
                    <th style="text-align:center;">Loyalty Tier</th>
                    <th style="text-align:right;">Total Spend</th>
                    <th style="text-align:center;">Last Visit</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="6" style="text-align:center; padding:48px;">No customers found.</td></tr>
                <?php else: ?>
                    <?php foreach($customers as $c): ?>
                        <tr>
                            <td>
                                <div class="customer-cell">
                                    <div class="sq-avatar" style="width:40px; height:40px; font-size:16px;">
                                        <?= strtoupper(substr($c['full_name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="customer-name"><?= htmlspecialchars($c['full_name']) ?></div>
                                        <div class="customer-meta">Joined <?= date('M d, Y', strtotime($c['created_at'])) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <?php if(!empty($c['phone'])): ?>
                                        <a href="tel:<?= htmlspecialchars($c['phone']) ?>" class="contact-link"><i class="fas fa-phone-alt" style="font-size:10px;"></i> <?= htmlspecialchars($c['phone']) ?></a>
                                    <?php endif; ?>
                                    <?php if(!empty($c['email'])): ?>
                                        <a href="mailto:<?= htmlspecialchars($c['email']) ?>" class="contact-link"><i class="fas fa-envelope" style="font-size:10px;"></i> <?= htmlspecialchars($c['email']) ?></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="text-align:center;">
                                <?php 
                                    $type = $c['customer_type'] ?? 'Walk-in';
                                    $badge = $type === 'VIP' ? 'sq-badge--signal' : 'sq-badge--neutral';
                                ?>
                                <span class="sq-badge <?= $badge ?>"><?= htmlspecialchars($type) ?></span>
                            </td>
                            <td style="text-align:right; font-weight:600; color:var(--sq-carbon);">
                                Ksh <?= number_format($c['total_spend'] ?? 0, 2) ?>
                            </td>
                            <td style="text-align:center; font-size:13px; color:var(--sq-slate-gray);">
                                <?= !empty($c['last_visit']) ? date('M d, Y', strtotime($c['last_visit'])) : 'Never' ?>
                            </td>
                            <td style="text-align:right;">
                                <button type="button" onclick='editCustomer(<?= json_encode($c) ?>)' class="sq-btn sq-btn--outline sq-btn--sm">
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

<!-- Customer Modal (Add/Edit) -->
<div id="customerModal" class="sq-modal">
    <div class="sq-modal__panel">
        <div class="sq-modal__head">
            <h3 id="modalTitle" style="margin:0; font-size: 20px; font-weight: 600;">Add New Customer</h3>
            <button type="button" onclick="closeModal()" style="background:var(--sq-cloud); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        
        <form method="POST" action="">
            <div class="sq-modal__body">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="customerId" value="">

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Full Name *</label>
                    <input type="text" name="full_name" id="full_name" required class="sq-input" placeholder="e.g. John Doe">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="sq-field-label">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="sq-input sq-mono" placeholder="e.g. 0712 345 678">
                    </div>
                    <div>
                        <label class="sq-field-label">Email Address</label>
                        <input type="email" name="email" id="email" class="sq-input" placeholder="e.g. john@example.com">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div>
                        <label class="sq-field-label">Customer Type</label>
                        <select name="customer_type" id="customer_type" class="sq-select">
                            <option value="Walk-in">Walk-in / Standard</option>
                            <option value="VIP">VIP / Loyalty</option>
                            <option value="Wholesale">Wholesale</option>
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
                <button type="submit" class="sq-btn sq-btn--primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('customerModal');

    function openModal() {
        document.getElementById('modalTitle').innerText = 'Add New Customer';
        document.getElementById('formAction').value = 'add';
        document.getElementById('customerId').value = '';
        
        document.getElementById('full_name').value = '';
        document.getElementById('phone').value = '';
        document.getElementById('email').value = '';
        document.getElementById('customer_type').value = 'Walk-in';
        document.getElementById('status').value = 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('is-open');
        document.body.style.overflow = 'auto';
    }

    function editCustomer(customer) {
        document.getElementById('modalTitle').innerText = 'Edit Customer';
        document.getElementById('formAction').value = 'edit';
        document.getElementById('customerId').value = customer.id;
        
        document.getElementById('full_name').value = customer.full_name || '';
        document.getElementById('phone').value = customer.phone || '';
        document.getElementById('email').value = customer.email || '';
        document.getElementById('customer_type').value = customer.customer_type || 'Walk-in';
        document.getElementById('status').value = customer.status || 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    window.onclick = function(event) {
        if (event.target == modal) closeModal();
    }
</script>

<?php require_once '../includes/footer.php'; ?>