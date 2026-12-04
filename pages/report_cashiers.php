<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Restrict to Admin only
if ($_SESSION['role'] !== 'Admin') {
    header("Location: dashboard.php");
    exit();
}

// Get Filters
$start_date = $_GET['start_date'] ?? date('Y-m-d');
$end_date   = $_GET['end_date'] ?? date('Y-m-d');
$cashier_id = $_GET['cashier_id'] ?? '';

// Fetch all users who can make sales
$users_stmt = $pdo->query("SELECT id, first_name, last_name, username FROM users WHERE role IN ('Admin', 'Manager', 'Cashier') ORDER BY first_name ASC");
$all_cashiers = $users_stmt->fetchAll();

// Build the SQL Query
$sql = "
    SELECT 
        u.id AS cashier_id,
        CONCAT(u.first_name, ' ', u.last_name) AS cashier_name,
        u.username,
        COUNT(s.id) AS total_transactions,
        SUM(s.total_amount) AS gross_sales,
        SUM(s.discount_amount) AS total_discounts,
        SUM(s.total_amount - s.discount_amount) AS net_sales,
        AVG(s.total_amount - s.discount_amount) AS avg_order_value
    FROM sales s
    JOIN users u ON s.cashier_id = u.id
    WHERE DATE(s.created_at) BETWEEN ? AND ?
";
$params = [$start_date, $end_date];

if (!empty($cashier_id) && is_numeric($cashier_id)) {
    $sql .= " AND s.cashier_id = ?";
    $params[] = $cashier_id;
}

$sql .= " GROUP BY u.id ORDER BY net_sales DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$report_data = $stmt->fetchAll();

// Calculate Dashboard Totals
$totals = ['transactions' => 0, 'gross' => 0, 'discounts' => 0, 'net' => 0];
foreach ($report_data as $row) {
    $totals['transactions'] += $row['total_transactions'];
    $totals['gross'] += $row['gross_sales'];
    $totals['discounts'] += $row['total_discounts'];
    $totals['net'] += $row['net_sales'];
}

// Get Daily Trend for Line Chart
$trend_sql = "
    SELECT DATE(s.created_at) AS sale_date, SUM(s.total_amount - s.discount_amount) AS daily_net 
    FROM sales s 
    WHERE DATE(s.created_at) BETWEEN ? AND ? 
";
$trend_params = [$start_date, $end_date];
if (!empty($cashier_id) && is_numeric($cashier_id)) {
    $trend_sql .= " AND s.cashier_id = ?";
    $trend_params[] = $cashier_id;
}
$trend_sql .= " GROUP BY DATE(s.created_at) ORDER BY sale_date ASC";

$trend_stmt = $pdo->prepare($trend_sql);
$trend_stmt->execute($trend_params);
$daily_trend = $trend_stmt->fetchAll();

$trend_labels = [];
$trend_data = [];
foreach ($daily_trend as $day) {
    $trend_labels[] = date('M d', strtotime($day['sale_date']));
    $trend_data[] = (float)$day['daily_net'];
}

// Chart Data Prep
$chart_cashier_names = json_encode(array_column($report_data, 'cashier_name'));
$chart_net_sales = json_encode(array_column($report_data, 'net_sales'), JSON_NUMERIC_CHECK);
$chart_trend_labels = json_encode($trend_labels);
$chart_trend_data = json_encode($trend_data, JSON_NUMERIC_CHECK);

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<!-- Load Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    /* =========================================
       FIX FOR SCROLLING: Overrides master CSS
       ========================================= */
    .sq-page {
        height: auto !important;      /* Allows the page to grow taller than the screen */
        min-height: 100%;
        padding-bottom: 60px;         /* Adds space at the bottom so the table isn't hidden */
        overflow-y: auto !important;  /* Forces a scrollbar if needed */
    }

    /* Dashboard Layout */
    .sq-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 24px;
    }
    .sq-kpi-card {
        background: var(--color-paper);
        border: 1px solid var(--color-platinum);
        border-radius: 4px;
        padding: 20px;
    }
    .sq-kpi-card h3 {
        font-size: 12px;
        font-weight: 500;
        color: var(--color-slate-gray);
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin: 0 0 8px 0;
    }
    .sq-kpi-card .value {
        font-family: 'Inter Tight', sans-serif;
        font-size: 28px;
        font-weight: 400;
        color: var(--color-carbon);
    }
    .sq-chart-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        margin-bottom: 24px;
    }
    @media (max-width: 768px) {
        .sq-chart-grid { grid-template-columns: 1fr; }
    }
    .sq-chart-wrapper {
        position: relative;
        height: 220px; /* Reduced height slightly to save space */
        width: 100%;
    }
    .sq-text-right { text-align: right; }
    
    .sq-filter-input {
        padding: 8px 12px;
        border: 1px solid var(--color-platinum);
        border-radius: 4px;
        font-family: inherit;
        font-size: 14px;
        background: var(--color-paper);
        color: var(--color-carbon);
        height: 38px;
    }
</style>

<div class="sq-page">
    <!-- Filter Bar -->
    <div class="sq-card sq-card--flat" style="margin-bottom: 24px; padding: 20px;">
        <form method="GET" style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;">
            <div>
                <label style="font-size: 12px; color: var(--color-slate-gray); display: block; margin-bottom: 4px;">Start Date</label>
                <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" max="<?= date('Y-m-d') ?>" class="sq-filter-input">
            </div>
            <div>
                <label style="font-size: 12px; color: var(--color-slate-gray); display: block; margin-bottom: 4px;">End Date</label>
                <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" max="<?= date('Y-m-d') ?>" class="sq-filter-input">
            </div>
            <div>
                <label style="font-size: 12px; color: var(--color-slate-gray); display: block; margin-bottom: 4px;">Cashier</label>
                <select name="cashier_id" class="sq-filter-input" style="min-width: 180px;">
                    <option value="">All Cashiers</option>
                    <?php foreach ($all_cashiers as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $cashier_id == $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars(trim($c['first_name'] . ' ' . $c['last_name'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="sq-btn sq-btn--primary" style="height: 38px;">Apply</button>
            <button type="button" onclick="window.print()" class="sq-btn sq-btn--ghost" style="height: 38px;">
                <i class="fas fa-print"></i> Print
            </button>
            
            <div style="margin-left: auto; display: flex; gap: 8px;">
                <a href="?start_date=<?= date('Y-m-d') ?>&end_date=<?= date('Y-m-d') ?>&cashier_id=<?= $cashier_id ?>" class="sq-btn sq-btn--ghost" style="height: 38px; font-size: 13px;">Today</a>
                <a href="?start_date=<?= date('Y-m-01') ?>&end_date=<?= date('Y-m-d') ?>&cashier_id=<?= $cashier_id ?>" class="sq-btn sq-btn--ghost" style="height: 38px; font-size: 13px;">This Month</a>
            </div>
        </form>
    </div>

    <!-- KPI CARDS -->
    <div class="sq-kpi-grid">
        <div class="sq-kpi-card">
            <h3>Net Sales</h3>
            <div class="value">Ksh <?= number_format($totals['net'], 2) ?></div>
        </div>
        <div class="sq-kpi-card">
            <h3>Transactions</h3>
            <div class="value"><?= number_format($totals['transactions']) ?></div>
        </div>
        <div class="sq-kpi-card">
            <h3>Avg. Order Value</h3>
            <div class="value">Ksh <?= $totals['transactions'] > 0 ? number_format($totals['net'] / $totals['transactions'], 2) : '0.00' ?></div>
        </div>
        <div class="sq-kpi-card">
            <h3>Total Discounts</h3>
            <div class="value" style="color: var(--color-signal-blue);">Ksh <?= number_format($totals['discounts'], 2) ?></div>
        </div>
    </div>

    <!-- CHARTS ROW -->
    <div class="sq-chart-grid">
        <div class="sq-card sq-card--flat">
            <h3 style="margin-top: 0; font-size: 16px; font-family: 'Inter Tight', sans-serif; font-weight: 400; margin-bottom: 15px;">Top Performers (Net Sales)</h3>
            <div class="sq-chart-wrapper">
                <canvas id="topPerformersChart"></canvas>
            </div>
        </div>
        
        <div class="sq-card sq-card--flat">
            <h3 style="margin-top: 0; font-size: 16px; font-family: 'Inter Tight', sans-serif; font-weight: 400; margin-bottom: 15px;">Daily Sales Trend</h3>
            <div class="sq-chart-wrapper">
                <canvas id="dailyTrendChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Detailed Data Table -->
    <div class="sq-card sq-card--flat" style="padding: 0; overflow: hidden; margin-bottom: 40px;">
        <table class="sq-table" style="margin: 0;">
            <thead style="background: var(--color-cloud);">
                <tr>
                    <th style="padding-left: 20px;">Cashier</th>
                    <th class="sq-text-right">Net Sales (KES)</th>
                    <th class="sq-text-right">Transactions</th>
                    <th class="sq-text-right">Avg. Order (KES)</th>
                    <th class="sq-text-right">Discounts Given</th>
                    <th class="sq-text-right" style="padding-right: 20px;">Performance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report_data)): ?>
                    <tr><td colspan="6" style="text-align: center; padding: 40px; color: var(--color-slate-gray);">No sales found for this selection.</td></tr>
                <?php endif; ?>

                <?php foreach ($report_data as $row): 
                    $discount_percent = $row['gross_sales'] > 0 ? ($row['total_discounts'] / $row['gross_sales']) * 100 : 0;
                    
                    $performance = 'Needs Improvement';
                    $perf_color = 'var(--color-slate-gray)';
                    if ($row['net_sales'] > ($totals['net'] / (count($report_data) ?: 1)) && $discount_percent < 10) {
                        $performance = 'Excellent';
                        $perf_color = 'var(--color-signal-blue)';
                    } elseif ($row['net_sales'] > 0 && $discount_percent < 20) {
                        $performance = 'Good';
                        $perf_color = '#12805c';
                    }
                ?>
                <tr>
                    <td style="padding-left: 20px;">
                        <div style="font-weight: 500; color: var(--color-carbon);"><?= htmlspecialchars($row['cashier_name']) ?></div>
                        <div style="font-size: 12px; color: var(--color-slate-gray);">@<?= htmlspecialchars($row['username']) ?></div>
                    </td>
                    <td class="sq-text-right" style="font-weight: 600;"><?= number_format($row['net_sales'], 2) ?></td>
                    <td class="sq-text-right"><?= number_format($row['total_transactions']) ?></td>
                    <td class="sq-text-right"><?= number_format($row['avg_order_value'], 2) ?></td>
                    <td class="sq-text-right" style="color: var(--color-signal-blue);">
                        <?= number_format($row['total_discounts'], 2) ?> 
                        <span style="font-size: 11px; color: var(--color-slate-gray);">(<?= number_format($discount_percent, 1) ?>%)</span>
                    </td>
                    <td class="sq-text-right" style="padding-right: 20px; font-weight: 600; color: <?= $perf_color ?>;">
                        <?= $performance ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Chart.js Logic -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const cashierNames = <?= $chart_cashier_names ?>;
    const cashierNetSales = <?= $chart_net_sales ?>;
    const trendLabels = <?= $chart_trend_labels ?>;
    const trendData = <?= $chart_trend_data ?>;

    const maxCashierSale = cashierNetSales.length > 0 ? Math.max(...cashierNetSales) : 0;
    const maxTrendSale = trendData.length > 0 ? Math.max(...trendData) : 0;

    // 1. Top Performers Chart
    const topPerformersCtx = document.getElementById('topPerformersChart').getContext('2d');
    new Chart(topPerformersCtx, {
        type: 'bar',
        data: {
            labels: cashierNames.length > 0 ? cashierNames : ['No Data'],
            datasets: [{
                label: 'Net Sales (KES)',
                data: cashierNetSales.length > 0 ? cashierNetSales : [0],
                backgroundColor: 'rgba(0, 106, 255, 0.8)',
                borderColor: 'rgba(0, 106, 255, 1)',
                borderWidth: 1,
                borderRadius: 4,
                barThickness: 40
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { 
                y: { 
                    beginAtZero: true,
                    suggestedMax: maxCashierSale > 0 ? maxCashierSale * 1.2 : 1000 
                } 
            }
        }
    });

    // 2. Daily Trend Line Chart
    const dailyTrendCtx = document.getElementById('dailyTrendChart').getContext('2d');
    new Chart(dailyTrendCtx, {
        type: 'line',
        data: {
            labels: trendLabels.length > 0 ? trendLabels : ['No Data'],
            datasets: [{
                label: 'Daily Net Sales',
                data: trendData.length > 0 ? trendData : [0],
                borderColor: '#006aff',
                backgroundColor: 'rgba(0, 106, 255, 0.1)',
                borderWidth: 2,
                pointBackgroundColor: '#006aff',
                pointRadius: 5,
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { 
                y: { 
                    beginAtZero: true,
                    suggestedMax: maxTrendSale > 0 ? maxTrendSale * 1.2 : 1000
                } 
            }
        }
    });
});
</script>

<style media="print">
    .sq-sidebar, .sq-topbar, .sq-btn, form { display: none !important; }
    .sq-page { margin: 0 !important; padding: 0 !important; height: auto !important; }
    .sq-card { box-shadow: none !important; border: none !important; }
</style>

<?php require_once '../includes/footer.php'; ?>