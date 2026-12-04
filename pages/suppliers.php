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
    $name = trim($_POST['supplier_name'] ?? '');
    $code = trim($_POST['supplier_code'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $lead_time = (int)($_POST['lead_time'] ?? 0);
    $status = $_POST['status'] ?? 'Active';

    if ($action === 'add' && $name) {
        try {
            $stmt = $pdo->prepare("INSERT INTO suppliers (supplier_name, supplier_code, contact_person, phone, email, address, lead_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $code, $contact, $phone, $email, $address, $lead_time, $status]);
            $action_msg = "Supplier '$name' added successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error adding supplier: " . $e->getMessage();
        }
    } elseif ($action === 'edit' && $name && isset($_POST['id'])) {
        try {
            $stmt = $pdo->prepare("UPDATE suppliers SET supplier_name=?, supplier_code=?, contact_person=?, phone=?, email=?, address=?, lead_time=?, status=? WHERE id=?");
            $stmt->execute([$name, $code, $contact, $phone, $email, $address, $lead_time, $status, $_POST['id']]);
            $action_msg = "Supplier '$name' updated successfully.";
        } catch (PDOException $e) {
            $error_msg = "Error updating supplier: " . $e->getMessage();
        }
    }
}

// --- 2. Fetch & Search ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sql = "SELECT * FROM suppliers";
$params = [];

if ($search) {
    $sql .= " WHERE supplier_name LIKE ? OR contact_person LIKE ? OR supplier_code LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%"];
}
$sql .= " ORDER BY supplier_name ASC"; // Changed to alphabetical for professionalism

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

// --- 3. Calculate KPIs ---
$total_suppliers = count($suppliers);
$active_suppliers = 0;
$inactive_suppliers = 0;
foreach ($suppliers as $s) {
    if (($s['status'] ?? 'Active') === 'Active') $active_suppliers++;
    else $inactive_suppliers++;
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    /* Page Layout */
    .sq-page-container { padding: 32px; max-width: 1400px; margin: 0 auto; }

    /* Top Toolbar */
    .toolbar-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 16px; flex-wrap: wrap; }
    .toolbar-search { position: relative; display: flex; align-items: center; width: 320px; max-width: 100%; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 6px; transition: border-color 0.2s; }
    .toolbar-search:focus-within { border-color: var(--sq-signal-blue); box-shadow: 0 0 0 3px rgba(0,106,255,0.1); }
    .toolbar-search i { position: absolute; left: 14px; color: var(--sq-slate-gray); font-size: 14px; }
    .toolbar-search input { padding: 12px 14px 12px 40px; border: none; background: transparent; width: 100%; outline: none; font-size: 14px; color: var(--sq-carbon); }

    /* KPI Cards */
    .kpi-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 24px; }
    .kpi-card { background: var(--sq-paper); padding: 24px; border-radius: 8px; border: 1px solid var(--sq-platinum); box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
    .kpi-label { font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px; }
    .kpi-value { font-size: 32px; font-weight: 600; color: var(--sq-carbon); font-family: var(--sq-font-display); line-height: 1; }

    /* Professional Table */
    .table-wrapper { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
    .sq-table { width: 100%; border-collapse: collapse; text-align: left; }
    .sq-table th { background: #f8fafc; padding: 16px 24px; font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--sq-platinum); }
    .sq-table td { padding: 16px 24px; border-bottom: 1px solid var(--sq-cloud); vertical-align: middle; font-size: 14px; color: var(--sq-carbon); }
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
    .sq-table tbody tr:last-child td { border-bottom: none; }
    
    /* Column Specifics */
    .company-cell { display: flex; flex-direction: column; gap: 4px; }
    .company-name { font-weight: 600; font-size: 15px; color: var(--sq-carbon); }
    .company-code { font-family: monospace; font-size: 12px; color: var(--sq-slate-gray); background: var(--sq-cloud); padding: 2px 6px; border-radius: 4px; display: inline-block; width: fit-content; }
    .contact-cell { display: flex; flex-direction: column; gap: 4px; }
    .contact-link { display: inline-flex; align-items: center; gap: 6px; color: var(--sq-slate-gray); text-decoration: none; font-size: 13px; }
    .contact-link:hover { color: var(--sq-signal-blue); }
    
    /* Actions */
    .action-btns { display: flex; justify-content: flex-end; gap: 8px; }

    /* Modal Styles */
    .sq-modal { position: fixed !important; inset: 0 !important; background: rgba(0,0,0,0.5) !important; backdrop-filter: blur(4px) !important; z-index: 99999 !important; display: none !important; align-items: center !important; justify-content: center !important; }
    .sq-modal.is-open { display: flex !important; }
    .sq-modal__panel { background: var(--sq-paper) !important; border-radius: 12px !important; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1) !important; display: flex !important; flex-direction: column !important; max-height: 92vh !important; width: 95% !important; max-width: 650px !important; margin: auto !important; }
    .sq-modal__head { padding: 24px !important; border-bottom: 1px solid var(--sq-platinum) !important; display: flex !important; justify-content: space-between !important; align-items: center !important; }
    .sq-modal__body { padding: 24px !important; overflow-y: auto !important; flex: 1 !important; }
    .sq-modal__foot { padding: 16px 24px !important; border-top: 1px solid var(--sq-platinum) !important; background: #f8fafc !important; display: flex !important; justify-content: flex-end !important; gap: 12px !important; border-radius: 0 0 12px 12px !important; }

    @media (max-width: 768px) {
        .kpi-row { grid-template-columns: 1fr; }
        .toolbar-row { flex-direction: column; align-items: stretch; }
        .toolbar-search { width: 100%; }
    }
</style>

<div class="sq-page-container">
    
    <!-- Header & Toolbar -->
    <div class="sq-dash-head" style="margin-bottom: 24px;">
        <div>
            <h1 class="sq-h1">Suppliers</h1>
            <p class="sq-sub">Manage vendors, procurement details, and contact information.</p>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($action_msg): ?>
        <div class="sq-alert sq-alert--success" style="margin-bottom: 24px;"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($action_msg) ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="sq-alert sq-alert--error" style="margin-bottom: 24px;"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <!-- Toolbar Row (Search + Add Button) -->
    <div class="toolbar-row">
        <form method="GET" style="margin: 0;">
            <div class="toolbar-search">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, contact, or code...">
            </div>
        </form>
        <button type="button" onclick="openModal()" class="sq-btn sq-btn--primary" style="height: 44px; padding: 0 20px;">
            <i class="fas fa-plus"></i> Add Supplier
        </button>
    </div>

    <!-- KPI Cards -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-label">Total Suppliers</div>
            <div class="kpi-value"><?= number_format($total_suppliers) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Active Suppliers</div>
            <div class="kpi-value" style="color: #10b981;"><?= number_format($active_suppliers) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Inactive Suppliers</div>
            <div class="kpi-value" style="color: #ef4444;"><?= number_format($inactive_suppliers) ?></div>
        </div>
    </div>

    <!-- Data Table -->
    <div class="table-wrapper">
        <div style="overflow-x: auto;">
            <table class="sq-table">
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Contact Person</th>
                        <th>Phone / Email</th>
                        <th style="text-align:center;">Lead Time</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($suppliers)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:64px 24px; color:var(--sq-slate-gray);">
                                <i class="fas fa-truck" style="font-size:32px; color:var(--sq-platinum); display:block; margin-bottom:16px;"></i>
                                <div style="font-size: 16px; font-weight: 500; margin-bottom: 4px;">No suppliers found</div>
                                <div style="font-size: 14px;">Add your first supplier to start creating purchase orders.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($suppliers as $s): ?>
                            <tr>
                                <td>
                                    <div class="company-cell">
                                        <span class="company-name"><?= htmlspecialchars($s['supplier_name']) ?></span>
                                        <?php if(!empty($s['supplier_code'])): ?>
                                            <span class="company-code"><?= htmlspecialchars($s['supplier_code']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td style="font-weight: 500;"><?= htmlspecialchars($s['contact_person'] ?? '—') ?></td>
                                <td>
                                    <div class="contact-cell">
                                        <?php if(!empty($s['phone'])): ?>
                                            <a href="tel:<?= htmlspecialchars($s['phone']) ?>" class="contact-link">
                                                <i class="fas fa-phone-alt" style="font-size:11px;"></i> <?= htmlspecialchars($s['phone']) ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if(!empty($s['email'])): ?>
                                            <a href="mailto:<?= htmlspecialchars($s['email']) ?>" class="contact-link">
                                                <i class="fas fa-envelope" style="font-size:11px;"></i> <?= htmlspecialchars($s['email']) ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if(empty($s['phone']) && empty($s['email'])): ?>
                                            <span style="color:var(--sq-slate-gray);">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td style="text-align:center;">
                                    <span class="sq-badge sq-badge--neutral" style="font-family: monospace;"><?= (int)($s['lead_time'] ?? 0) ?> days</span>
                                </td>
                                <td style="text-align:center;">
                                    <span class="sq-badge <?= ($s['status'] ?? 'Active') === 'Active' ? 'sq-badge--success' : 'sq-badge--error' ?>">
                                        <?= htmlspecialchars($s['status'] ?? 'Active') ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-btns">
                                        <a href="purchase_orders.php?supplier=<?= $s['id'] ?>" class="sq-btn sq-btn--ghost sq-btn--sm" title="View Orders">
                                            <i class="fas fa-file-invoice"></i>
                                        </a>
                                        <button type="button" onclick='editSupplier(<?= json_encode($s) ?>)' class="sq-btn sq-btn--outline sq-btn--sm">
                                            <i class="fas fa-pen"></i> Edit
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Supplier Modal (Add/Edit) -->
<div id="supplierModal" class="sq-modal">
    <div class="sq-modal__panel">
        <div class="sq-modal__head">
            <h3 id="modalTitle" style="margin:0; font-size: 20px; font-weight: 600;">Add New Supplier</h3>
            <button type="button" onclick="closeModal()" style="background:var(--sq-cloud); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer; display:flex; align-items:center; justify-content:center;"><i class="fas fa-times"></i></button>
        </div>
        
        <form method="POST" action="">
            <div class="sq-modal__body">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="supplierId" value="">

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Company Name *</label>
                    <input type="text" name="supplier_name" id="supplier_name" required class="sq-input" placeholder="e.g. Acme Corp">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="sq-field-label">Supplier Code</label>
                        <input type="text" name="supplier_code" id="supplier_code" class="sq-input sq-mono" placeholder="e.g. SUP-001">
                    </div>
                    <div>
                        <label class="sq-field-label">Contact Person</label>
                        <input type="text" name="contact_person" id="contact_person" class="sq-input" placeholder="e.g. John Doe">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="sq-field-label">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="sq-input sq-mono" placeholder="e.g. +254 700 000 000">
                    </div>
                    <div>
                        <label class="sq-field-label">Email Address</label>
                        <input type="email" name="email" id="email" class="sq-input" placeholder="e.g. orders@acme.com">
                    </div>
                </div>

                <div style="margin-bottom: 20px;">
                    <label class="sq-field-label">Physical Address</label>
                    <textarea name="address" id="address" class="sq-textarea" rows="2" placeholder="Warehouse or office location..."></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div>
                        <label class="sq-field-label">Lead Time (Days)</label>
                        <input type="number" name="lead_time" id="lead_time" class="sq-input" min="0" value="7">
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
                <button type="submit" class="sq-btn sq-btn--primary">Save Supplier</button>
            </div>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('supplierModal');

    function openModal() {
        document.getElementById('modalTitle').innerText = 'Add New Supplier';
        document.getElementById('formAction').value = 'add';
        document.getElementById('supplierId').value = '';
        
        document.getElementById('supplier_name').value = '';
        document.getElementById('supplier_code').value = '';
        document.getElementById('contact_person').value = '';
        document.getElementById('phone').value = '';
        document.getElementById('email').value = '';
        document.getElementById('address').value = '';
        document.getElementById('lead_time').value = '7';
        document.getElementById('status').value = 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('is-open');
        document.body.style.overflow = 'auto';
    }

    function editSupplier(supplier) {
        document.getElementById('modalTitle').innerText = 'Edit Supplier';
        document.getElementById('formAction').value = 'edit';
        document.getElementById('supplierId').value = supplier.id;
        
        document.getElementById('supplier_name').value = supplier.supplier_name || '';
        document.getElementById('supplier_code').value = supplier.supplier_code || '';
        document.getElementById('contact_person').value = supplier.contact_person || '';
        document.getElementById('phone').value = supplier.phone || '';
        document.getElementById('email').value = supplier.email || '';
        document.getElementById('address').value = supplier.address || '';
        document.getElementById('lead_time').value = supplier.lead_time || '7';
        document.getElementById('status').value = supplier.status || 'Active';
        
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    window.onclick = function(event) {
        if (event.target == modal) closeModal();
    }
</script>

<?php require_once '../includes/footer.php'; ?>