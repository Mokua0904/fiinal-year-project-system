<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

if (($_SESSION['role'] ?? '') !== 'Admin') { header("Location: dashboard.php"); exit(); }

$today = date('Y-m-d');

$from_date = $_GET['from_date'] ?? $today;
$to_date = $_GET['to_date'] ?? $today;

// Backend validation: Prevent future dates
if ($from_date > $today) $from_date = $today;
if ($to_date > $today) $to_date = $today;

$branch_filter = $_GET['branch_id'] ?? 'All';

$branches = $pdo->query("SELECT id, branch_name FROM branches")->fetchAll();

// --- 1. Main Query ---
$query = "SELECT s.*, u.username as cashier_name, c.full_name as customer_name, b.branch_name
          FROM sales s
          LEFT JOIN users u ON s.user_id = u.id
          LEFT JOIN customers c ON s.customer_id = c.id
          LEFT JOIN branches b ON s.branch_id = b.id
          WHERE DATE(s.created_at) BETWEEN ? AND ?";
$params = [$from_date, $to_date];

if ($branch_filter !== 'All') {
    $query .= " AND s.branch_id = ?";
    $params[] = $branch_filter;
}
$query .= " ORDER BY s.created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// --- 2. Calculate KPIs & Analytics ---
$total_revenue = 0;
$total_transactions = count($sales);
$payment_stats = [];
$branch_stats = [];
$chart_dates = [];
$chart_totals = [];

foreach ($sales as $sale) {
    $total_revenue += $sale['total_amount'];
    
    // Payment breakdown
    $method = $sale['payment_method'] ?? 'Cash';
    if (!isset($payment_stats[$method])) $payment_stats[$method] = 0;
    $payment_stats[$method] += $sale['total_amount'];

    // Branch breakdown
    $b_name = $sale['branch_name'] ?? 'Main HQ';
    if (!isset($branch_stats[$b_name])) $branch_stats[$b_name] = 0;
    $branch_stats[$b_name] += $sale['total_amount'];

    // Chart data (Group by Date)
    $date_key = date('M d', strtotime($sale['created_at']));
    if (!isset($chart_totals[$date_key])) $chart_totals[$date_key] = 0;
    $chart_totals[$date_key] += $sale['total_amount'];
}

$avg_basket = $total_transactions > 0 ? ($total_revenue / $total_transactions) : 0;
$top_payment = !empty($payment_stats) ? array_search(max($payment_stats), $payment_stats) : '—';

// Format Chart Data for JS
$chart_data = [];
foreach($chart_totals as $date => $total) {
    $chart_dates[] = $date;
    $chart_data[] = $total;
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<!-- Load Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    /* --- PRINT STYLES --- */
    .print-only { display: none; } 
    
    @media print {
        .no-print, .sq-sidebar, .sq-topbar { display: none !important; }
        .print-only { display: block !important; text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 20px; }
        .sq-page { padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
        .sq-card, .kpi-card, .table-wrapper { border: 1px solid #ccc !important; box-shadow: none !important; }
        body { background: #fff !important; }
    }

    /* --- SCREEN STYLES --- */
    .kpi-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
    .kpi-card { background: var(--sq-paper); padding: 20px; border-radius: 8px; border: 1px solid var(--sq-platinum); box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
    .kpi-label { font-size: 12px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px; }
    .kpi-value { font-size: 28px; font-weight: 700; color: var(--sq-carbon); font-family: var(--sq-font-display); line-height: 1.1; }
    
    .charts-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; margin-bottom: 24px; }
    .chart-card { background: var(--sq-paper); border: 1px solid var(--sq-platinum); border-radius: 8px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); display: flex; flex-direction: column; }
    .chart-title { font-size: 14px; font-weight: 600; color: var(--sq-slate-gray); text-transform: uppercase; margin-bottom: 20px; letter-spacing: 0.5px; }
    
    /* Fixed Branch Leaderboard Styles */
    .branch-leaderboard { display: flex; flex-direction: column; gap: 12px; height: 100%; justify-content: center; }
    .branch-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #f8fafc; border-radius: 6px; border: 1px solid var(--sq-cloud); }
    .branch-item-name { font-weight: 600; color: var(--sq-carbon); font-size: 14px; }
    .branch-item-amount { font-weight: 700; color: var(--sq-signal-blue); font-size: 15px; }

    @media (max-width: 1024px) {
        .kpi-row { grid-template-columns: 1fr 1fr; }
        .charts-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .kpi-row { grid-template-columns: 1fr; }
    }
</style>

<!-- HIDDEN PRINT HEADER -->
<div class="print-only">
    <h1 style="font-size:24px; margin:0; font-family: sans-serif;">ECKOSE TECHS</h1>
    <h2 style="font-size:16px; margin:4px 0; font-family: sans-serif;">Sales & Revenue Report</h2>
    <p style="font-size:12px; margin:4px 0; font-family: sans-serif;">Period: <?= date('M d, Y', strtotime($from_date)) ?> to <?= date('M d, Y', strtotime($to_date)) ?></p>
</div>

<div class="sq-page" style="padding: 32px; max-width: 1400px; margin: 0 auto;">
    
    <!-- Header -->
    <div class="sq-dash-head no-print" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px;">
        <div>
            <h1 class="sq-h1">Business Intelligence</h1>
            <p class="sq-sub">Analyze sales trends, payments, and branch performance.</p>
        </div>
        <button type="button" onclick="window.print()" class="sq-btn sq-btn--outline" style="height: 40px;">
            <i class="fas fa-file-pdf"></i> Export PDF
        </button>
    </div>

    <!-- Filter Bar -->
    <div class="sq-card no-print" style="margin-bottom:24px; background: var(--sq-cloud); border-color: var(--sq-platinum); padding: 20px;">
        <form method="GET" style="display:flex; gap:16px; flex-wrap:wrap; align-items:flex-end;">
            <div>
                <label class="sq-field-label" style="margin-bottom: 6px;">From date</label>
                <input type="date" name="from_date" max="<?= $today ?>" value="<?= htmlspecialchars($from_date) ?>" class="sq-input" style="background: #fff;">
            </div>
            <div>
                <label class="sq-field-label" style="margin-bottom: 6px;">To date</label>
                <input type="date" name="to_date" max="<?= $today ?>" value="<?= htmlspecialchars($to_date) ?>" class="sq-input" style="background: #fff;">
            </div>
            <div>
                <label class="sq-field-label" style="margin-bottom: 6px;">Branch</label>
                <select name="branch_id" class="sq-select" style="background: #fff;">
                    <option value="All">All branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= $b['id'] ?>" <?= $branch_filter == $b['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b['branch_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="sq-btn sq-btn--primary" style="height: 42px; padding: 0 24px;"><i class="fas fa-filter"></i> Apply Filter</button>
        </form>
    </div>

    <!-- 1. KPI Cards -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-label">Total Revenue</div>
            <div class="kpi-value" style="color: var(--sq-signal-blue);">Ksh <?= number_format($total_revenue, 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Transactions</div>
            <div class="kpi-value"><?= number_format($total_transactions) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Avg. Basket Value</div>
            <div class="kpi-value">Ksh <?= number_format($avg_basket, 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Top Payment Method</div>
            <div class="kpi-value" style="color: #10b981;"><?= htmlspecialchars($top_payment) ?></div>
        </div>
    </div>

    <!-- 2. Visual Charts -->
    <div class="charts-grid no-print">
        <!-- Revenue Trend -->
        <div class="chart-card">
            <div class="chart-title">Revenue Trend</div>
            <div style="flex: 1; min-height: 250px; position: relative;">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Branch Leaderboard / Payment Breakdown -->
        <div class="chart-card">
            <?php if ($branch_filter === 'All'): ?>
                <div class="chart-title">Sales by Branch</div>
                <div class="branch-leaderboard">
                    <?php arsort($branch_stats); foreach($branch_stats as $b_name => $b_total): ?>
                        <div class="branch-item">
                            <span class="branch-item-name"><i class="fas fa-store" style="color:var(--sq-slate-gray); font-size:12px; margin-right:6px;"></i> <?= htmlspecialchars($b_name) ?></span>
                            <span class="branch-item-amount">Ksh <?= number_format($b_total, 2) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($branch_stats)): ?>
                        <div style="text-align:center; color:var(--sq-slate-gray); padding: 20px;">No branch data available.</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="chart-title">Payment Breakdown</div>
                <div style="flex: 1; min-height: 250px; position: relative; display: flex; justify-content: center;">
                    <canvas id="paymentChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. Detailed Transaction Table -->
    <div class="sq-card sq-card--flat" style="padding: 0; overflow: hidden; margin-bottom: 32px;">
        <div style="padding: 20px 24px; border-bottom: 1px solid var(--sq-platinum); background: #f8fafc;" class="no-print">
            <h3 style="margin: 0; font-size: 16px; font-weight: 600;">Transaction Ledger</h3>
        </div>
        
        <div style="overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch;">
            <table class="sq-table" style="width: 100%; min-width: 1000px; border: none;">
                <thead>
                    <tr>
                        <th style="white-space: nowrap;">Date & time</th>
                        <th style="white-space: nowrap;">Receipt no</th>
                        <th style="white-space: nowrap;">Branch</th>
                        <th style="white-space: nowrap;">Cashier</th>
                        <th style="white-space: nowrap;">Customer</th>
                        <th style="white-space: nowrap;">Payment</th>
                        <th style="text-align:right; white-space: nowrap;">Amount (Ksh)</th>
                        <th style="text-align:center; white-space: nowrap;" class="no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sales)): ?>
                        <tr><td colspan="8" style="text-align:center; padding:48px; color:var(--sq-slate);">No sales found for the selected filters.</td></tr>
                    <?php else: foreach ($sales as $sale): ?>
                        <tr>
                            <td class="sq-mono" style="font-size: 13px; color: var(--sq-slate-gray); white-space: nowrap;">
                                <?= date('M d, Y h:i A', strtotime($sale['created_at'])) ?>
                            </td>
                            <td style="font-weight:500; font-family: monospace; white-space: nowrap;">
                                <?= htmlspecialchars($sale['receipt_no']) ?>
                            </td>
                            <td style="white-space: nowrap;"><?= htmlspecialchars($sale['branch_name'] ?? 'Main HQ') ?></td>
                            <td style="white-space: nowrap;"><?= htmlspecialchars($sale['cashier_name'] ?? 'Admin') ?></td>
                            <td style="white-space: nowrap;"><?= htmlspecialchars($sale['customer_name'] ?? '—') ?></td>
                            <td style="white-space: nowrap;">
                                <span class="sq-badge sq-badge--neutral">
                                    <?= htmlspecialchars($sale['payment_method'] ?? 'Cash') ?>
                                </span>
                            </td>
                            <td style="text-align:right; font-weight:600; white-space: nowrap;">
                                <?= number_format($sale['total_amount'], 2) ?>
                            </td>
                            <!-- NEW ACTION COLUMN -->
                            <td style="text-align:center;" class="no-print">
                                <a href="pos_receipt.php?receipt=<?= htmlspecialchars($sale['receipt_no']) ?>&view=admin" target="_blank" class="sq-btn sq-btn--ghost sq-btn--sm" style="padding: 4px 10px; font-size: 12px;">
                                    <i class="fas fa-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // --- Revenue Trend Chart ---
    const ctxTrend = document.getElementById('trendChart').getContext('2d');
    let gradient = ctxTrend.createLinearGradient(0, 0, 0, 250);
    gradient.addColorStop(0, 'rgba(0, 106, 255, 0.2)');
    gradient.addColorStop(1, 'rgba(0, 106, 255, 0)');

    const chartData = <?= json_encode($chart_data ?? []) ?>;
    const maxData = Math.max(...chartData, 0);
    const suggestedMax = maxData === 0 ? 1000 : (maxData * 1.2);

    new Chart(ctxTrend, {
        type: 'line',
        data: {
            labels: <?= json_encode($chart_dates ?? []) ?>,
            datasets: [{
                label: 'Daily Revenue',
                data: chartData,
                borderColor: '#006aff',
                backgroundColor: gradient,
                borderWidth: 3,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#006aff',
                pointBorderWidth: 2,
                pointRadius: 5, 
                pointHoverRadius: 7,
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { 
                legend: { display: false },
                tooltip: { callbacks: { label: function(context) { return ' Ksh ' + context.parsed.y.toLocaleString(); } } }
            },
            scales: {
                y: { beginAtZero: true, suggestedMax: suggestedMax, grid: { color: '#f2f2f2' }, ticks: { callback: (val) => 'Ksh ' + val.toLocaleString() } },
                x: { grid: { display: false } }
            }
        }
    });

    <?php if ($branch_filter !== 'All'): ?>
    // --- Payment Breakdown Chart ---
    const ctxPayment = document.getElementById('paymentChart').getContext('2d');
    new Chart(ctxPayment, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_keys($payment_stats)) ?>,
            datasets: [{
                data: <?= json_encode(array_values($payment_stats)) ?>,
                backgroundColor: ['#006aff', '#10b981', '#f59e0b', '#8b5cf6', '#64748b'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '70%',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 20 } } }
        }
    });
    <?php endif; ?>
</script>

<?php require_once '../includes/footer.php'; ?>