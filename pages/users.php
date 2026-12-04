<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Only Admins and Managers can access this page
if (!in_array($_SESSION['role'], ['Admin', 'Manager'])) {
    header("Location: dashboard.php");
    exit();
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isAdmin = $_SESSION['role'] === 'Admin';

/* ---------------- Filters ---------------- */
$search   = trim($_GET['search'] ?? '');
$roleF    = $_GET['role'] ?? '';
$branchF  = isset($_GET['branch']) && $_GET['branch'] !== '' ? (int)$_GET['branch'] : null;
$sort     = $_GET['sort'] ?? 'id';
$dir      = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 15;
$offset   = ($page - 1) * $perPage;

// Whitelist sortable columns
$sortable = [
    'id'         => 'u.id',
    'username'   => 'u.username',
    'role'       => 'u.role',
    'branch'     => 'b.branch_name',
    'status'     => 'u.status',
    'last_login' => 'u.last_login',
];
$orderBy = $sortable[$sort] ?? 'u.id';

/* ---------------- WHERE builder ---------------- */
$where  = [];
$params = [];

// Manager scope: only own branch
if (!$isAdmin) {
    $where[]  = "u.branch_id = ?";
    $params[] = $_SESSION['branch_id'];
} elseif ($branchF !== null) {
    $where[]  = "u.branch_id = ?";
    $params[] = $branchF;
}

if ($roleF !== '' && in_array($roleF, ['Admin','Manager','Cashier'])) {
    $where[]  = "u.role = ?";
    $params[] = $roleF;
}

if ($search !== '') {
    $where[] = "(u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* ---------------- Count for pagination ---------------- */
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN branches b ON u.branch_id = b.id $whereSql");
$countStmt->execute($params);
$totalUsers = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalUsers / $perPage));

/* ---------------- KPI Calculations ---------------- */
// Total active accounts
$activeUsers = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'Active' OR status IS NULL")->fetchColumn();

// Active Shifts (Users currently clocked in)
try {
    $activeShifts = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM shifts WHERE status = 'open'")->fetchColumn();
} catch (PDOException $e) {
    $activeShifts = 0; // Fallback if shifts table doesn't exist yet
}

/* ---------------- Fetch page (with Live Shift Status) ---------------- */
$sql = "SELECT u.*, b.branch_name,
        (SELECT COUNT(*) FROM shifts s WHERE s.user_id = u.id AND s.status = 'open') as is_on_shift
        FROM users u
        LEFT JOIN branches b ON u.branch_id = b.id
        $whereSql
        ORDER BY $orderBy $dir
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

/* ---------------- Branches for filters/modal ---------------- */
$branches = $pdo->query("SELECT id, branch_name FROM branches ORDER BY branch_name")->fetchAll();

/* Helper: build URL preserving current filters */
function buildUrl(array $overrides = []): string {
    $qs = array_merge($_GET, $overrides);
    return '?' . http_build_query($qs);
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
    .toolbar-card { background: var(--sq-paper); padding: 16px; border-radius: 8px; border: 1px solid var(--sq-platinum); margin-bottom: 24px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
    .search-wrapper { position: relative; display: flex; align-items: center; flex: 2; min-width: 250px; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 6px; }
    .search-wrapper i { position: absolute; left: 14px; color: var(--sq-slate-gray); font-size: 14px; }
    .search-wrapper input { padding: 12px 14px 12px 40px; border: none; background: transparent; width: 100%; outline: none; font-size: 14px; }

    /* Table */
    .table-wrapper { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
    .sq-table { width: 100%; border-collapse: collapse; text-align: left; }
    .sq-table th { background: #f8fafc; padding: 16px 24px; font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--sq-platinum); white-space: nowrap; }
    .sq-table td { padding: 16px 24px; border-bottom: 1px solid var(--sq-cloud); vertical-align: middle; font-size: 14px; color: var(--sq-carbon); }
    .sq-table tbody tr:hover td { background-color: #f8fafc; }
    .sq-table tbody tr:last-child td { border-bottom: none; }

    /* Live Shift Indicator */
    .live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #10b981; margin-right: 6px; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2); animation: pulse 2s infinite; }
    @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); } 70% { box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }

    /* Bulk Action Bar */
    .bulk-bar { background: var(--sq-carbon); color: #fff; padding: 12px 24px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
    .bulk-bar select { background: #333; color: #fff; border: 1px solid #555; padding: 6px 12px; border-radius: 4px; }

    /* Modal */
    .sq-modal { position: fixed !important; inset: 0 !important; background: rgba(0,0,0,0.5) !important; backdrop-filter: blur(4px) !important; z-index: 99999 !important; display: none !important; align-items: center !important; justify-content: center !important; }
    .sq-modal.is-open { display: flex !important; }
    .sq-modal__panel { background: var(--sq-paper) !important; border-radius: 12px !important; display: flex !important; flex-direction: column !important; width: 95% !important; max-width: 550px !important; }
    .sq-modal__head { padding: 24px !important; border-bottom: 1px solid var(--sq-platinum) !important; display: flex !important; justify-content: space-between !important; align-items: center !important; }
    .sq-modal__body { padding: 24px !important; max-height: 70vh; overflow-y: auto; }
    .sq-modal__foot { padding: 16px 24px !important; border-top: 1px solid var(--sq-platinum) !important; background: #f8fafc !important; display: flex !important; justify-content: flex-end !important; gap: 12px !important; border-radius: 0 0 12px 12px !important; }
</style>

<div class="sq-page-container">
    
    <!-- Header -->
    <div class="sq-dash-head" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="sq-h1">System Users & Staff</h1>
            <p class="sq-sub">Manage system access, roles, and monitor live cashier shifts.</p>
        </div>
        <div style="display:flex; gap:10px; align-items:center;">
            <a href="export_users.php?<?= http_build_query(array_merge($_GET, ['csrf_token' => $_SESSION['csrf_token']])) ?>" class="sq-btn sq-btn--outline" style="height: 40px;">
                <i class="fas fa-file-csv"></i> Export
            </a>
            <button type="button" onclick="openModal()" class="sq-btn sq-btn--primary" style="height: 40px;">
                <i class="fas fa-user-plus"></i> Add Staff
            </button>
        </div>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <div class="sq-alert sq-alert--success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?></div>
    <?php endif; ?>
    <?php if (isset($_GET['err'])): ?>
        <div class="sq-alert sq-alert--error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_GET['err']) ?></div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-icon" style="background: #f1f5f9; color: #475569;"><i class="fas fa-users"></i></div>
            <div class="kpi-content">
                <div class="kpi-label">Total Staff Accounts</div>
                <div class="kpi-value"><?= number_format($totalUsers) ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon" style="background: #ecfdf5; color: #10b981;"><i class="fas fa-clock"></i></div>
            <div class="kpi-content">
                <div class="kpi-label">Active Shifts Now</div>
                <div class="kpi-value"><?= number_format($activeShifts) ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon" style="background: #eff6ff; color: var(--sq-signal-blue);"><i class="fas fa-user-check"></i></div>
            <div class="kpi-content">
                <div class="kpi-label">Active Accounts</div>
                <div class="kpi-value"><?= number_format($activeUsers) ?></div>
            </div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar-card">
        <form method="GET" style="display: flex; gap: 12px; flex: 1; flex-wrap: wrap; align-items: center;">
            <div class="search-wrapper">
                <i class="fas fa-search"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, username, or email...">
            </div>
            
            <select name="role" class="sq-select" style="width: auto; min-width: 140px;" onchange="this.form.submit()">
                <option value="">All Roles</option>
                <option value="Admin" <?= $roleF === 'Admin' ? 'selected' : '' ?>>Admins</option>
                <option value="Manager" <?= $roleF === 'Manager' ? 'selected' : '' ?>>Managers</option>
                <option value="Cashier" <?= $roleF === 'Cashier' ? 'selected' : '' ?>>Cashiers</option>
            </select>

            <?php if ($isAdmin): ?>
            <select name="branch" class="sq-select" style="width: auto; min-width: 160px;" onchange="this.form.submit()">
                <option value="">All Branches</option>
                <?php foreach ($branches as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $branchF === (int)$b['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($b['branch_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            
            <button type="submit" class="sq-btn sq-btn--primary" style="height: 42px;">Filter</button>
            <?php if ($search || $roleF || $branchF): ?>
                <a href="users.php" class="sq-btn sq-btn--ghost" style="height: 42px;">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Bulk Action Bar -->
    <form method="POST" action="bulk_action.php" id="bulkForm">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <div class="bulk-bar" id="bulkBar" style="display:none;">
            <span id="bulkCount" style="font-weight: 600;">0 selected</span>
            <div style="display:flex; gap:12px; align-items:center;">
                <select name="action" required style="background: #fff; color: var(--sq-carbon); border: none;">
                    <option value="">Bulk action&hellip;</option>
                    <option value="deactivate">Deactivate Users</option>
                    <option value="reactivate">Reactivate Users</option>
                    <?php if ($isAdmin): ?><option value="assign_branch">Assign to branch&hellip;</option><?php endif; ?>
                </select>
                <?php if ($isAdmin): ?>
                <select name="branch_id" id="bulkBranch" style="display:none; background: #fff; color: var(--sq-carbon); border: none;">
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['branch_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button type="submit" class="sq-btn sq-btn--primary sq-btn--sm" onclick="return confirm('Apply this action to selected users?');">Apply Action</button>
            </div>
        </div>

        <!-- Table -->
        <div class="table-wrapper">
            <table class="sq-table">
                <thead>
                    <tr>
                        <th style="width:36px; padding-left:24px;"><input type="checkbox" id="selectAll" style="cursor:pointer;"></th>
                        <?php
                          function sortLink($key, $label, $sort, $dir) {
                              $newDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
                              $icon   = 'fa-sort';
                              if ($sort === $key) { $icon = $dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down'; }
                              $qs     = array_merge($_GET, ['sort' => $key, 'dir' => $newDir, 'page' => 1]);
                              return '<a href="?' . htmlspecialchars(http_build_query($qs)) . '" style="color:inherit; text-decoration:none; display:flex; align-items:center; gap:6px;">'
                                     . $label . ' <i class="fas ' . $icon . '" style="color:var(--sq-platinum);"></i></a>';
                          }
                        ?>
                        <th><?= sortLink('username', 'Staff Member', $sort, $dir) ?></th>
                        <th><?= sortLink('role', 'Role & Branch', $sort, $dir) ?></th>
                        <th style="text-align:center;">Shift Status</th>
                        <th style="text-align:center;">Permissions</th>
                        <th style="text-align:center;"><?= sortLink('status', 'Account', $sort, $dir) ?></th>
                        <th style="text-align:right; padding-right:24px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:48px; color:var(--sq-slate-gray);">No staff found matching your criteria.</td></tr>
                    <?php endif; ?>

                    <?php foreach ($users as $u): ?>
                        <?php
                          $isActive = ($u['status'] ?? 'Active') === 'Active';
                          $canEdit  = $isAdmin || ((int)$u['branch_id'] === (int)$_SESSION['branch_id']);
                          $onShift  = (int)$u['is_on_shift'] > 0;
                        ?>
                        <tr>
                            <td style="padding-left:24px;">
                                <?php if ($canEdit && (int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                    <input type="checkbox" name="ids[]" value="<?= (int)$u['id'] ?>" class="row-check" style="cursor:pointer;">
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; align-items:center; gap:12px;">
                                    <div class="sq-avatar" style="width:40px; height:40px; font-size:16px;">
                                        <?= strtoupper(substr($u['username'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:600; color:var(--sq-carbon);">
                                            <?= htmlspecialchars(trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? ''))) ?: htmlspecialchars($u['username']) ?>
                                        </div>
                                        <div class="sq-mono" style="font-size:12px; color:var(--sq-slate-gray);">
                                            @<?= htmlspecialchars($u['username']) ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="sq-badge <?= $u['role'] === 'Admin' ? 'sq-badge--signal' : 'sq-badge--neutral' ?>">
                                    <?= htmlspecialchars($u['role']) ?>
                                </span>
                                <div style="font-size:12px; color:var(--sq-slate-gray); margin-top:4px;">
                                    <i class="fas fa-store" style="font-size:10px;"></i> <?= htmlspecialchars($u['branch_name'] ?? 'All branches') ?>
                                </div>
                            </td>
                            <td style="text-align:center;">
                                <?php if ($onShift): ?>
                                    <span class="sq-badge sq-badge--success" style="background:#ecfdf5; color:#10b981; border:1px solid #a7f3d0;">
                                        <span class="live-dot"></span> On Shift
                                    </span>
                                <?php else: ?>
                                    <span class="sq-badge sq-badge--neutral" style="color:var(--sq-slate-gray);">Off Duty</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center;">
                                <div style="display:flex; gap:4px; justify-content:center; flex-wrap:wrap;">
                                    <?php if ($u['can_refund']): ?><span class="sq-badge sq-badge--neutral" style="font-size:10px;">Refunds</span><?php endif; ?>
                                    <?php if ($u['can_discount']): ?><span class="sq-badge sq-badge--neutral" style="font-size:10px;">Discounts</span><?php endif; ?>
                                    <?php if (!$u['can_refund'] && !$u['can_discount']): ?><span style="color:var(--sq-platinum);">&mdash;</span><?php endif; ?>
                                </div>
                            </td>
                            <td style="text-align:center;">
                                <?php if ($isActive): ?>
                                    <span class="sq-badge" style="background:transparent; color:var(--sq-carbon); border:1px solid var(--sq-platinum);">Active</span>
                                <?php else: ?>
                                    <span class="sq-badge" style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca;">Suspended</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; padding-right:24px; white-space:nowrap;">
                                <?php if ($canEdit): ?>
                                    <button type="button" class="sq-btn sq-btn--outline sq-btn--sm" onclick='editUser(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, "UTF-8") ?>)'>
                                        <i class="fas fa-pen"></i> Edit
                                    </button>
                                    <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                        <form method="POST" action="toggle_user.php" style="display:inline;" onsubmit="return confirm('<?= $isActive ? "Suspend" : "Reactivate" ?> this account?');">
                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <input type="hidden" name="status" value="<?= $isActive ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" class="sq-btn sq-btn--ghost-danger sq-btn--sm">
                                                <?= $isActive ? 'Suspend' : 'Activate' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="font-size:12px; color:var(--sq-platinum);">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="sq-pagination" style="margin-top:24px; display:flex; justify-content:center; gap:8px;">
            <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars(buildUrl(['page' => $page - 1])) ?>" class="sq-page-btn"><i class="fas fa-chevron-left"></i></a>
            <?php endif; ?>
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?= htmlspecialchars(buildUrl(['page' => $p])) ?>" class="sq-page-btn <?= $p === $page ? 'sq-page-btn--active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= htmlspecialchars(buildUrl(['page' => $page + 1])) ?>" class="sq-page-btn"><i class="fas fa-chevron-right"></i></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal -->
<div id="userModal" class="sq-modal">
    <div class="sq-modal__panel">
        <div class="sq-modal__head">
            <h2 id="modalTitle" style="margin:0; font-size:20px; font-weight:600;">Add Staff Member</h2>
            <button type="button" onclick="closeModal()" style="background:var(--sq-cloud); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>

        <form method="POST" action="save_user.php" id="userForm" autocomplete="off">
            <div class="sq-modal__body">
                <input type="hidden" name="id" id="userId">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                <div style="margin-bottom: 16px;">
                    <label class="sq-field-label">Username *</label>
                    <input type="text" name="username" id="f_username" class="sq-input" required minlength="3" placeholder="e.g. jdoe">
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom: 16px;">
                    <div>
                        <label class="sq-field-label">First name</label>
                        <input type="text" name="first_name" id="f_first_name" class="sq-input" placeholder="John">
                    </div>
                    <div>
                        <label class="sq-field-label">Last name</label>
                        <input type="text" name="last_name" id="f_last_name" class="sq-input" placeholder="Doe">
                    </div>
                </div>

                <div style="margin-bottom: 16px;">
                    <label class="sq-field-label">Email (optional)</label>
                    <input type="email" name="email" id="f_email" class="sq-input" placeholder="john@example.com">
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom: 16px;">
                    <div>
                        <label class="sq-field-label">Role *</label>
                        <select name="role" id="f_role" class="sq-select" required>
                            <option value="Cashier">Cashier (POS Only)</option>
                            <option value="Manager">Manager (Branch Admin)</option>
                            <?php if ($isAdmin): ?><option value="Admin">Admin (Full Access)</option><?php endif; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sq-field-label">Assigned Branch</label>
                        <select name="branch_id" id="f_branch_id" class="sq-select">
                            <option value="">All branches (HQ)</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['branch_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="margin-bottom: 16px;">
                    <label class="sq-field-label">Password <small id="pwHint" style="color:var(--sq-slate-gray); font-weight:normal;">(required for new user)</small></label>
                    <input type="password" name="password" id="f_password" class="sq-input" minlength="6" placeholder="••••••••">
                </div>

                <div style="margin-bottom: 16px;">
                    <label class="sq-field-label">Account Status</label>
                    <select name="status" id="f_status" class="sq-select">
                        <option value="Active">Active (Can log in)</option>
                        <option value="Inactive">Suspended (No access)</option>
                    </select>
                </div>

                <div style="display:flex; gap:24px; margin-top:24px; padding-top:16px; border-top:1px solid var(--sq-cloud);">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-size:14px; font-weight:500;">
                        <input type="checkbox" name="can_refund" value="1" id="f_can_refund" style="width:16px; height:16px; accent-color:var(--sq-signal-blue);"> Can process refunds
                    </label>
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-size:14px; font-weight:500;">
                        <input type="checkbox" name="can_discount" value="1" id="f_can_discount" style="width:16px; height:16px; accent-color:var(--sq-signal-blue);"> Can apply discounts
                    </label>
                </div>
            </div>

            <div class="sq-modal__foot">
                <button type="button" class="sq-btn sq-btn--ghost" onclick="closeModal()">Cancel</button>
                <button type="submit" class="sq-btn sq-btn--primary">Save Staff Account</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(user) {
  const form = document.getElementById('userForm');
  form.reset();
  document.getElementById('modalTitle').textContent = user ? 'Edit Staff Member' : 'Add Staff Member';
  document.getElementById('userId').value = user ? user.id : '';
  document.getElementById('pwHint').textContent = user ? '(leave blank to keep current)' : '(required for new user)';

  if (user) {
    document.getElementById('f_username').value   = user.username || '';
    document.getElementById('f_first_name').value = user.first_name || '';
    document.getElementById('f_last_name').value  = user.last_name || '';
    document.getElementById('f_email').value      = user.email || '';
    document.getElementById('f_role').value       = user.role || 'Cashier';
    document.getElementById('f_branch_id').value  = user.branch_id || '';
    document.getElementById('f_status').value     = user.status || 'Active';
    document.getElementById('f_can_refund').checked   = user.can_refund == 1;
    document.getElementById('f_can_discount').checked = user.can_discount == 1;
    document.getElementById('f_password').required = false;
  } else {
    document.getElementById('f_password').required = true;
  }
  document.getElementById('userModal').classList.add('is-open');
  document.body.style.overflow = 'hidden';
}

function editUser(user) { openModal(user); }

function closeModal() { 
    document.getElementById('userModal').classList.remove('is-open'); 
    document.body.style.overflow = 'auto';
}

document.getElementById('userModal').addEventListener('click', function(e) {
  if (e.target === this) closeModal();
});

/* Bulk selection */
const selectAll   = document.getElementById('selectAll');
const bulkBar     = document.getElementById('bulkBar');
const bulkCount   = document.getElementById('bulkCount');
const bulkBranch  = document.getElementById('bulkBranch');
const bulkAction  = document.querySelector('#bulkForm select[name="action"]');

function refreshBulkBar() {
  const checked = document.querySelectorAll('.row-check:checked').length;
  bulkCount.textContent = checked + ' selected';
  bulkBar.style.display = checked > 0 ? 'flex' : 'none';
}

selectAll?.addEventListener('change', function() {
  document.querySelectorAll('.row-check').forEach(cb => cb.checked = this.checked);
  refreshBulkBar();
});
document.querySelectorAll('.row-check').forEach(cb =>
  cb.addEventListener('change', refreshBulkBar));

bulkAction?.addEventListener('change', function() {
  if (bulkBranch) bulkBranch.style.display = this.value === 'assign_branch' ? 'block' : 'none';
});
</script>

<?php require_once '../includes/footer.php'; ?>