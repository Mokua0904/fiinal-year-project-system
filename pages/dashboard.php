<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

$role = $_SESSION['role'] ?? 'Cashier';
$user_id = $_SESSION['user_id'] ?? null;
$username = $_SESSION['username'] ?? 'User';

// =====================================================================
// ADMIN VIEW (Command Center)
// =====================================================================
if ($role === 'Admin') {
    // --- Fetch Data ---
    $stats = ['total_products' => 0, 'low_stock' => 0, 'todays_sales' => 0, 'todays_transactions' => 0, 'avg_basket' => 0];
    try {
        $stats['total_products'] = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
        $stats['low_stock']      = $pdo->query("SELECT COUNT(*) FROM products WHERE stock_quantity <= min_stock_level")->fetchColumn();
        $stats['todays_sales']   = $pdo->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn() ?: 0;
        $stats['todays_transactions'] = $pdo->query("SELECT COUNT(*) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn() ?: 0;
        
        if ($stats['todays_transactions'] > 0) {
            $stats['avg_basket'] = $stats['todays_sales'] / $stats['todays_transactions'];
        }
    } catch (PDOException $e) { error_log("KPI Error: " . $e->getMessage()); }

    // Sales Trend (Last 7 Days)
    $sales_trend = [];
    try {
        $stmt = $pdo->query("
            SELECT DATE(created_at) as sale_date, SUM(total_amount) as daily_total 
            FROM sales 
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) 
            GROUP BY DATE(created_at) 
            ORDER BY sale_date ASC
        ");
        $sales_trend = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Trend Error: " . $e->getMessage()); }
    
    // Prepare Chart Data
    $chart_labels = [];
    $chart_data = [];
    foreach($sales_trend as $t) {
        $chart_labels[] = date('D', strtotime($t['sale_date']));
        $chart_data[] = $t['daily_total'];
    }

    // Top Products
    $top_products = [];
    try {
        $stmt = $pdo->query("
            SELECT p.product_name as name, SUM(si.quantity) as qty_sold 
            FROM sale_items si 
            JOIN products p ON si.product_id = p.id 
            JOIN sales s ON si.sale_id = s.id 
            WHERE DATE(s.created_at) = CURDATE() 
            GROUP BY p.id 
            ORDER BY qty_sold DESC 
            LIMIT 5
        ");
        $top_products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Top Products Error: " . $e->getMessage()); }

    // Live Shifts
    $active_shifts = [];
    try {
        $stmt = $pdo->query("
            SELECT s.*, u.username 
            FROM shifts s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.status = 'open' 
            ORDER BY s.start_time DESC
        ");
        $active_shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Shift Error: " . $e->getMessage()); }

    // Recent Sales
    $recent_sales = [];
    try {
        $stmt = $pdo->query("
            SELECT s.receipt_no, s.total_amount, s.created_at, u.username AS cashier 
            FROM sales s 
            LEFT JOIN users u ON s.user_id = u.id 
            ORDER BY s.created_at DESC 
            LIMIT 5
        ");
        $recent_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Recent Sales Error: " . $e->getMessage()); }

    require_once '../includes/header.php';
    require_once '../includes/sidebar.php';
    ?>

    <!-- Load Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .sq-dashboard { max-width: 1400px; margin: 0 auto; padding: 32px; display: flex; flex-direction: column; gap: 24px; }
        .sq-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 8px; }
        .sq-header h1 { font-family: 'Inter Tight', sans-serif; font-size: 32px; font-weight: 400; margin: 0; }
        .sq-header p { font-size: 14px; color: var(--sq-slate); margin: 4px 0 0 0; }
        .sq-date { font-size: 14px; color: var(--sq-slate); display: flex; align-items: center; gap: 8px; }
        
        .sq-kpi-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px; }
        .sq-kpi-card { background: var(--sq-paper); padding: 24px; border-radius: 8px; border: 1px solid var(--sq-platinum); display: flex; flex-direction: column; gap: 8px; }
        .sq-kpi-label { font-size: 13px; font-weight: 500; color: var(--sq-slate); text-transform: uppercase; }
        .sq-kpi-value { font-family: 'Inter Tight', sans-serif; font-size: 36px; font-weight: 400; margin: 0; }
        
        .sq-mid-row { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; }
        .sq-card { background: var(--sq-paper); padding: 24px; border-radius: 8px; border: 1px solid var(--sq-platinum); display: flex; flex-direction: column; }
        .sq-card-title { font-family: 'Inter Tight', sans-serif; font-size: 20px; font-weight: 400; margin: 0 0 24px 0; }
        
        .sq-table { width: 100%; border-collapse: collapse; }
        .sq-table th { text-align: left; font-size: 12px; font-weight: 500; color: var(--sq-slate); padding: 12px; border-bottom: 1px solid var(--sq-platinum); }
        .sq-table td { font-size: 14px; padding: 14px 12px; border-bottom: 1px solid var(--sq-cloud); }
        
        .sq-bottom-row { display: grid; grid-template-columns: 1fr 2fr; gap: 24px; }
        .sq-btn { display: inline-flex; align-items: center; justify-content: center; font-family: 'DM Sans', sans-serif; font-size: 16px; font-weight: 500; padding: 12px 20px; border-radius: 4px; text-decoration: none; gap: 8px; border: none; cursor: pointer; }
        .sq-btn--primary { background: var(--sq-blue); color: #fff; }
        .sq-btn--ghost { background: transparent; color: var(--sq-blue); border: 1px solid var(--sq-blue); }
        
        .sq-shift-row { display: flex; justify-content: space-between; align-items: center; padding: 16px 0; border-bottom: 1px solid var(--sq-cloud); }
        .sq-shift-row:last-child { border-bottom: none; }
    </style>

    <div class="sq-dashboard">
        <div class="sq-header">
            <div><h1>Command Center</h1><p>Real-time store performance overview</p></div>
            <div class="sq-date"><i class="far fa-calendar-alt"></i> <?= date('l, F j, Y') ?></div>
        </div>

        <div class="sq-kpi-row">
            <div class="sq-kpi-card"><span class="sq-kpi-label">Today's Revenue</span><h2 class="sq-kpi-value">Ksh <?= number_format($stats['todays_sales']) ?></h2></div>
            <div class="sq-kpi-card"><span class="sq-kpi-label">Transactions</span><h2 class="sq-kpi-value"><?= number_format($stats['todays_transactions']) ?></h2></div>
            <div class="sq-kpi-card"><span class="sq-kpi-label">Avg. Basket Value</span><h2 class="sq-kpi-value">Ksh <?= number_format($stats['avg_basket']) ?></h2></div>
            <div class="sq-kpi-card"><span class="sq-kpi-label">Low Stock Alerts</span><h2 class="sq-kpi-value" style="<?= $stats['low_stock'] > 0 ? 'color: #d92d20;' : '' ?>"><?= number_format($stats['low_stock']) ?></h2></div>
        </div>

        <div class="sq-mid-row">
            <div class="sq-card">
                <h3 class="sq-card-title">Sales Trend (Last 7 Days)</h3>
                <div style="flex: 1; position: relative; min-height: 300px;"><canvas id="salesChart"></canvas></div>
            </div>
            <div class="sq-card">
                <h3 class="sq-card-title">Top Products Today</h3>
                <table class="sq-table">
                    <thead><tr><th>Product Name</th><th style="text-align: right;">Qty Sold</th></tr></thead>
                    <tbody>
                        <?php if(empty($top_products)): ?>
                            <tr><td colspan="2" style="text-align: center; padding: 32px;">No sales today.</td></tr>
                        <?php else: foreach($top_products as $p): ?>
                            <tr><td><?= htmlspecialchars($p['name']) ?></td><td style="text-align: right;"><?= $p['qty_sold'] ?></td></tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="sq-bottom-row">
            <div class="sq-card">
                <h3 class="sq-card-title">Live Shifts</h3>
                <?php if(empty($active_shifts)): ?>
                    <p style="color: var(--sq-slate); font-size: 14px;">No active cashier shifts.</p>
                <?php else: foreach($active_shifts as $shift): ?>
                    <div class="sq-shift-row">
                        <div>
                            <div style="font-weight: 500; font-size: 14px;"><?= htmlspecialchars($shift['username']) ?></div>
                            <div style="font-size: 12px; color: var(--sq-slate);">Started: <?= date('h:i A', strtotime($shift['start_time'])) ?></div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-weight: 500; font-size: 14px;">Ksh <?= number_format($shift['opening_float'], 2) ?></div>
                            <div style="font-size: 12px; color: var(--sq-slate);">Float</div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
                <div style="margin-top: auto; padding-top: 24px; display: flex; gap: 12px;">
                    <a href="pos.php" class="sq-btn sq-btn--primary" style="flex: 1;"><i class="fas fa-cash-register"></i> Open POS</a>
                </div>
            </div>

            <div class="sq-card">
                <h3 class="sq-card-title">Recent Transactions</h3>
                <table class="sq-table">
                    <thead><tr><th>Receipt No</th><th>Cashier</th><th>Time</th><th style="text-align: right;">Amount</th></tr></thead>
                    <tbody>
                        <?php if(empty($recent_sales)): ?>
                            <tr><td colspan="4" style="text-align: center; padding: 32px;">No recent sales.</td></tr>
                        <?php else: foreach($recent_sales as $sale): ?>
                            <tr>
                                <td><?= htmlspecialchars($sale['receipt_no']) ?></td>
                                <td><?= htmlspecialchars($sale['cashier'] ?? 'System') ?></td>
                                <td style="color: var(--sq-slate);"><?= date('h:i A', strtotime($sale['created_at'])) ?></td>
                                <td style="text-align: right; font-weight: 500;">Ksh <?= number_format($sale['total_amount'], 2) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('salesChart').getContext('2d');
        let gradient = ctx.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(0, 106, 255, 0.2)');
        gradient.addColorStop(1, 'rgba(0, 106, 255, 0)');
        const chartData = <?= json_encode($chart_data) ?>;
        const yAxisMax = chartData.every(val => val === 0) ? 1000 : Math.max(...chartData) * 1.2;

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_labels) ?>,
                datasets: [{
                    label: 'Daily Revenue (Ksh)', data: chartData, borderColor: '#006aff', backgroundColor: gradient,
                    borderWidth: 2, pointBackgroundColor: '#ffffff', pointBorderColor: '#006aff', pointBorderWidth: 2,
                    pointRadius: 4, pointHoverRadius: 6, fill: true, tension: 0.4
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, suggestedMax: yAxisMax, grid: { color: '#f2f2f2' } },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>

    <?php
    require_once '../includes/footer.php';
    exit();
}

// =====================================================================
// CASHIER / MANAGER VIEW (Shift Management)
// =====================================================================

$shift_msg = '';
$shift_err = '';

// 1. Handle "Start Shift" form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_shift'])) {
    $opening_float = (float)($_POST['opening_float'] ?? 0);
    
    // Check if they already have an open shift
    $stmt = $pdo->prepare("SELECT id FROM shifts WHERE user_id = ? AND status = 'open'");
    $stmt->execute([$user_id]);
    
    if ($stmt->fetch()) {
        $shift_err = "You already have an active shift open.";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO shifts (user_id, opening_float, status, start_time) VALUES (?, ?, 'open', NOW())");
            $stmt->execute([$user_id, $opening_float]);
            $shift_msg = "Shift started successfully! You can now access the POS.";
        } catch (PDOException $e) {
            $shift_err = "Error starting shift: " . $e->getMessage();
        }
    }
}

// 2. Handle "End Shift" form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['end_shift'])) {
    try {
        $stmt = $pdo->prepare("UPDATE shifts SET status = 'closed', end_time = NOW() WHERE user_id = ? AND status = 'open'");
        $stmt->execute([$user_id]);
        $shift_msg = "Shift ended successfully. Your drawer is now closed.";
    } catch (PDOException $e) {
        $shift_err = "Error ending shift: " . $e->getMessage();
    }
}

// 3. Fetch current shift status
$my_shift = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM shifts WHERE user_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $my_shift = $stmt->fetch();
} catch (PDOException $e) {}

// 4. Fetch cashier's personal sales for today
$my_today_sales = 0;
$my_today_txns = 0;
if ($my_shift) {
    try {
        // Only count sales that happened during this specific shift
        $stmt = $pdo->prepare("SELECT SUM(total_amount), COUNT(id) FROM sales WHERE user_id = ? AND created_at >= ?");
        $stmt->execute([$user_id, $my_shift['start_time']]);
        $my_stats = $stmt->fetch(PDO::FETCH_NUM);
        $my_today_sales = $my_stats[0] ?? 0;
        $my_today_txns = $my_stats[1] ?? 0;
    } catch (PDOException $e) {}
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    .live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #10b981; margin-right: 6px; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2); animation: pulse 2s infinite; }
    @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); } 70% { box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
    
    /* Clean up number input arrows */
    input[type=number]::-webkit-inner-spin-button, 
    input[type=number]::-webkit-outer-spin-button { 
        -webkit-appearance: none; 
        margin: 0; 
    }
    input[type=number] {
        -moz-appearance: textfield;
    }
</style>

<div class="sq-page" style="padding: 32px; max-width: 800px; margin: 0 auto;">
    
    <!-- Header -->
    <div class="sq-dash-head" style="margin-bottom: 32px;">
        <div>
            <h1 class="sq-h1">Terminal Access</h1>
            <p class="sq-sub">Welcome back, <?= htmlspecialchars($username) ?> (<?= htmlspecialchars($role) ?>)</p>
        </div>
        <div class="sq-date">
            <i class="far fa-calendar-alt"></i> <?= date('l, F j, Y') ?>
        </div>
    </div>

    <?php if ($shift_msg): ?>
        <div class="sq-alert sq-alert--success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($shift_msg) ?></div>
    <?php endif; ?>
    <?php if ($shift_err): ?>
        <div class="sq-alert sq-alert--error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($shift_err) ?></div>
    <?php endif; ?>

    <?php if (!$my_shift): ?>
        <!-- ========================================== -->
        <!-- NO ACTIVE SHIFT (Show Start Shift Form)    -->
        <!-- ========================================== -->
        <div class="sq-card" style="text-align: center; padding: 56px 40px; border-top: 4px solid var(--sq-signal-blue); box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
            
            <div style="width: 72px; height: 72px; border-radius: 50%; background: #eff6ff; color: var(--sq-signal-blue); display: flex; align-items: center; justify-content: center; font-size: 32px; margin: 0 auto 24px auto;">
                <i class="fas fa-cash-register"></i>
            </div>
            
            <h2 style="font-size: 24px; font-weight: 700; color: var(--sq-carbon); margin-bottom: 12px;">Open Your Shift</h2>
            <p style="color: var(--sq-slate-gray); max-width: 420px; margin: 0 auto 32px auto; font-size: 15px; line-height: 1.6;">
                To begin processing sales, you must declare the starting cash (float) in your drawer. This ensures accurate end-of-day reconciliation.
            </p>

            <form method="POST" action="" style="max-width: 320px; margin: 0 auto;">
                <div style="margin-bottom: 24px; text-align: left;">
                    <label class="sq-field-label" style="text-align: center; display: block; margin-bottom: 8px; font-size: 13px;">Opening Float (Ksh) *</label>
                    
                    <!-- Professional Input Wrapper -->
                    <div style="position: relative; display: flex; align-items: center; background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 6px; transition: border-color 0.2s;">
                        <span style="position: absolute; left: 16px; color: var(--sq-slate-gray); font-weight: 600; font-size: 15px;">Ksh</span>
                        <input type="number" name="opening_float" step="0.01" min="0" required class="sq-input" placeholder="0.00" 
                               style="border: none; background: transparent; width: 100%; padding: 14px 14px 14px 54px; font-size: 18px; font-weight: 600; color: var(--sq-carbon); outline: none;">
                    </div>
                </div>
                
                <button type="submit" name="start_shift" class="sq-btn sq-btn--primary" style="width: 100%; height: 52px; font-size: 16px; font-weight: 600; border-radius: 6px; box-shadow: 0 4px 6px rgba(0, 106, 255, 0.2);">
                    <i class="fas fa-play"></i> Start Shift & Unlock POS
                </button>
            </form>
        </div>

    <?php else: ?>
        <!-- ========================================== -->
        <!-- ACTIVE SHIFT (Show POS Access & Stats)     -->
        <!-- ========================================== -->
        
        <div class="sq-card" style="background: #ecfdf5; border-color: #a7f3d0; margin-bottom: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                        <span class="live-dot"></span>
                        <h3 style="margin: 0; font-size: 18px; font-weight: 700; color: #065f46;">Shift Active</h3>
                    </div>
                    <p style="margin: 0; color: #047857; font-size: 14px;">
                        Started at <?= date('h:i A', strtotime($my_shift['start_time'])) ?> &middot; Opening Float: <strong>Ksh <?= number_format($my_shift['opening_float'], 2) ?></strong>
                    </p>
                </div>
                <form method="POST" action="" onsubmit="return confirm('Are you sure you want to end your shift? Make sure you count your cash drawer.');">
                    <button type="submit" name="end_shift" class="sq-btn sq-btn--ghost-danger" style="border-color: #fca5a5; color: #b91c1c; background: #fff;">
                        End Shift
                    </button>
                </form>
            </div>
        </div>

        <!-- Quick Stats for this Shift -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 32px;">
            <div class="sq-card" style="padding: 24px;">
                <div style="font-size: 13px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; margin-bottom: 8px;">Shift Sales</div>
                <div style="font-size: 32px; font-weight: 700; color: var(--sq-signal-blue);">Ksh <?= number_format($my_today_sales, 2) ?></div>
            </div>
            <div class="sq-card" style="padding: 24px;">
                <div style="font-size: 13px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; margin-bottom: 8px;">Transactions</div>
                <div style="font-size: 32px; font-weight: 700; color: var(--sq-carbon);"><?= number_format($my_today_txns) ?></div>
            </div>
        </div>

        <!-- Big Action Button -->
        <div class="sq-card" style="text-align: center; padding: 40px 24px;">
            <h3 style="margin-bottom: 8px; font-size: 20px; font-weight: 600;">Ready to serve customers</h3>
            <p style="color: var(--sq-slate-gray); margin-bottom: 24px;">Your terminal is unlocked and ready for sales.</p>
            <a href="pos.php" class="sq-btn sq-btn--primary" style="height: 56px; padding: 0 40px; font-size: 18px; border-radius: 6px; box-shadow: 0 4px 6px rgba(0, 106, 255, 0.2);">
                <i class="fas fa-cash-register"></i> Open POS Terminal
            </a>
        </div>

    <?php endif; ?>
</div>

<?php
require_once '../includes/footer.php';
?>