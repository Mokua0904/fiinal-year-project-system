<?php
// eckose_pos/pages/pos_receipt.php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Get the receipt number from the URL
$receipt_no = isset($_GET['receipt']) ? $_GET['receipt'] : '';

if (empty($receipt_no)) {
    die("No receipt number provided.");
}

// Fetch the sale header
$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.first_name, u.last_name, b.branch_name 
    FROM sales s 
    LEFT JOIN users u ON s.user_id = u.id 
    LEFT JOIN branches b ON s.branch_id = b.id
    WHERE s.receipt_no = ?
");
$stmt->execute([$receipt_no]);
$sale = $stmt->fetch();

if (!$sale) {
    die("Receipt not found.");
}

// Fetch the items for this sale
$stmt = $pdo->prepare("
    SELECT si.*, p.product_name 
    FROM sale_items si 
    JOIN products p ON si.product_id = p.id 
    WHERE si.sale_id = ?
");
$stmt->execute([$sale['id']]);
$items = $stmt->fetchAll();

// Calculate Subtotal
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += $item['subtotal'];
}

// Determine Cashier Name
$cashier_name = trim(($sale['first_name'] ?? '') . ' ' . ($sale['last_name'] ?? ''));
if (empty($cashier_name)) {
    $cashier_name = $sale['username'] ?? 'Admin';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Receipt <?= htmlspecialchars($receipt_no) ?> — Eckose Techs</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500&family=Inter:wght@400;500;600&family=DM+Sans:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<!-- Auto-print receipt after 500ms so fonts load properly -->
<script>
    window.addEventListener('load', function () {
        setTimeout(function() {
            window.print();
        }, 500);
    });
</script>

<style>
    :root {
        --rc-blue: #006aff;
        --rc-blue-press: #0057d1;
        --rc-carbon: #1a1a1a;
        --rc-slate: #737373;
        --rc-platinum: #d9d9d9;
        --rc-ash: #b3b3b3;
        --rc-cloud: #f2f2f2;
        --rc-paper: #ffffff;
        --rc-success: #12805c;
        --rc-radius-md: 4px;
        --rc-radius-card: 24px;
        --rc-shadow-btn: rgba(0, 0, 0, .16) 0 1px 4px;
    }

    * { box-sizing: border-box; }
    html, body {
        margin: 0;
        padding: 0;
        background: var(--rc-cloud);
        color: var(--rc-carbon);
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        font-size: 13px;
        line-height: 1.5;
        -webkit-font-smoothing: antialiased;
    }

    .receipt-page {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 32px 16px 96px;
    }

    /* ============ Receipt card ============ */
    .receipt-card {
        background: var(--rc-paper);
        border-radius: var(--rc-radius-card);
        width: 100%;
        max-width: 420px;
        padding: 32px 28px;
        box-shadow: 0 4px 24px rgba(0,0,0,0.05);
    }

    /* ============ Header ============ */
    .receipt-head {
        text-align: center;
        padding-bottom: 20px;
        border-bottom: 1px dashed var(--rc-platinum);
        margin-bottom: 18px;
    }
    .receipt-brand {
        font-family: 'Inter Tight', sans-serif;
        font-weight: 500;
        font-size: 18px;
        letter-spacing: -0.012em;
        color: var(--rc-carbon);
        margin: 0 0 6px;
        text-transform: uppercase;
    }
    .receipt-head__meta {
        font-size: 12px;
        color: var(--rc-slate);
        line-height: 1.5;
    }
    .receipt-head__branch {
        display: inline-block;
        margin-top: 8px;
        font-size: 11px;
        color: var(--rc-slate);
        background: var(--rc-cloud);
        padding: 3px 10px;
        border-radius: var(--rc-radius-md);
        font-weight: 500;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    /* ============ Sale info rows ============ */
    .receipt-info {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-bottom: 20px;
    }
    .receipt-info__row {
        display: flex;
        justify-content: space-between;
        font-size: 12px;
        gap: 12px;
    }
    .receipt-info__label { color: var(--rc-slate); }
    .receipt-info__value {
        color: var(--rc-carbon);
        font-weight: 500;
        text-align: right;
        font-variant-numeric: tabular-nums;
        word-break: break-word;
    }
    .receipt-info__value.uppercase { text-transform: uppercase; letter-spacing: 0.02em; }
    .receipt-info__value.paid {
        color: var(--rc-success);
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .receipt-info__value.paid::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: var(--rc-success);
    }

    /* ============ Items ============ */
    .receipt-items {
        border-top: 1px dashed var(--rc-platinum);
        border-bottom: 1px dashed var(--rc-platinum);
        padding: 14px 0;
        margin-bottom: 14px;
    }
    .receipt-items__head {
        display: grid;
        grid-template-columns: 1fr 36px 60px 60px;
        gap: 8px;
        font-size: 10px;
        font-weight: 500;
        color: var(--rc-slate);
        text-transform: uppercase;
        letter-spacing: 0.06em;
        padding-bottom: 8px;
        border-bottom: 1px solid var(--rc-cloud);
    }
    .receipt-items__head span:nth-child(2),
    .receipt-items__head span:nth-child(3),
    .receipt-items__head span:nth-child(4) { text-align: right; }

    .receipt-item {
        display: grid;
        grid-template-columns: 1fr 36px 60px 60px;
        gap: 8px;
        padding: 10px 0;
        border-bottom: 1px solid var(--rc-cloud);
        font-size: 12px;
        align-items: baseline;
    }
    .receipt-item:last-child { border-bottom: 0; }
    .receipt-item__name {
        color: var(--rc-carbon);
        font-weight: 500;
        line-height: 1.35;
        word-break: break-word;
    }
    .receipt-item__spec {
        display: block;
        font-size: 11px;
        color: var(--rc-slate);
        font-weight: 400;
        margin-top: 2px;
    }
    .receipt-item__qty,
    .receipt-item__price,
    .receipt-item__total {
        text-align: right;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        color: var(--rc-carbon);
    }
    .receipt-item__price { color: var(--rc-slate); font-size: 11px; }
    .receipt-item__total { font-weight: 500; }

    /* ============ Subtotals & Total ============ */
    .receipt-subtotals {
        display: flex;
        flex-direction: column;
        gap: 6px;
        padding-bottom: 16px;
        border-bottom: 1px dashed var(--rc-platinum);
        margin-bottom: 16px;
    }
    .receipt-row {
        display: flex;
        justify-content: space-between;
        font-size: 13px;
        color: var(--rc-slate);
    }
    .receipt-row span:last-child {
        font-weight: 500;
        color: var(--rc-carbon);
        font-variant-numeric: tabular-nums;
    }
    .receipt-row--discount span:last-child {
        color: var(--rc-blue);
    }

    .receipt-total {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        margin-bottom: 24px;
    }
    .receipt-total__label {
        font-size: 13px;
        font-weight: 500;
        color: var(--rc-slate);
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .receipt-total__amount {
        font-family: 'Inter Tight', sans-serif;
        font-weight: 400;
        font-size: 26px;
        letter-spacing: -0.29px;
        color: var(--rc-carbon);
        font-variant-numeric: tabular-nums;
    }

    /* ============ Footer ============ */
    .receipt-foot {
        text-align: center;
        font-size: 11px;
        color: var(--rc-slate);
        line-height: 1.6;
    }
    .receipt-foot__thanks {
        font-weight: 500;
        color: var(--rc-carbon);
        font-size: 12px;
        margin: 0 0 6px;
    }
    .receipt-foot p { margin: 0; }
    .receipt-foot__powered {
        margin-top: 12px !important;
        font-size: 10px;
        color: var(--rc-ash);
        text-transform: uppercase;
        letter-spacing: 0.08em;
    }

    /* ============ Actions bar ============ */
    .receipt-actions {
        position: fixed;
        bottom: 20px;
        left: 50%;
        transform: translateX(-50%);
        display: flex;
        gap: 10px;
        background: var(--rc-paper);
        padding: 10px;
        border-radius: var(--rc-radius-card);
        box-shadow: 0 4px 16px rgba(0, 0, 0, .08), 0 1px 4px rgba(0, 0, 0, .06);
        z-index: 40;
    }
    .receipt-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px 22px;
        border-radius: var(--rc-radius-md);
        font-family: 'DM Sans', 'Inter', sans-serif;
        font-weight: 500;
        font-size: 14px;
        cursor: pointer;
        border: 1px solid transparent;
        transition: background-color .12s, border-color .12s, color .12s;
        text-decoration: none;
        white-space: nowrap;
    }
    .receipt-btn--primary {
        background: var(--rc-blue);
        color: #fff;
        border-color: var(--rc-blue);
        box-shadow: var(--rc-shadow-btn);
    }
    .receipt-btn--primary:hover { background: var(--rc-blue-press); border-color: var(--rc-blue-press); }
    .receipt-btn--ghost { background: transparent; color: var(--rc-blue); border-color: var(--rc-blue); }
    .receipt-btn--ghost:hover { background: rgba(0, 106, 255, .06); }

    /* ============ Print ============ */
    @media print {
        html, body { background: #fff; }
        .receipt-page { padding: 0; min-height: auto; display: block; }
        .receipt-card { max-width: 100%; padding: 10px; border-radius: 0; box-shadow: none; }
        .receipt-actions, .no-print { display: none !important; }
        
        /* Black dividers on thermal paper */
        .receipt-head, .receipt-items, .receipt-subtotals { border-color: #000 !important; }
    }
</style>
</head>
<body>

<div class="receipt-page">

    <div class="receipt-card">

        <!-- Header -->
        <header class="receipt-head">
            <h1 class="receipt-brand">Eckose Techs</h1>
            <div class="receipt-head__meta">
                Nairobi CBD, Kenya<br>
                Tel: +254 700 000 000
            </div>
            <div class="receipt-head__branch">
                <?= htmlspecialchars($sale['branch_name'] ?? 'Main HQ') ?>
            </div>
        </header>

        <!-- Sale info -->
        <section class="receipt-info">
            <div class="receipt-info__row">
                <span class="receipt-info__label">Receipt no.</span>
                <span class="receipt-info__value"><?= htmlspecialchars($sale['receipt_no']) ?></span>
            </div>
            <div class="receipt-info__row">
                <span class="receipt-info__label">Date</span>
                <span class="receipt-info__value"><?= date('d/m/Y · h:i A', strtotime($sale['created_at'])) ?></span>
            </div>
            <div class="receipt-info__row">
                <span class="receipt-info__label">Cashier</span>
                <span class="receipt-info__value"><?= htmlspecialchars($cashier_name) ?></span>
            </div>
            <div class="receipt-info__row">
                <span class="receipt-info__label">Payment</span>
                <span class="receipt-info__value uppercase paid">
                    <?= htmlspecialchars($sale['payment_method']) ?>
                </span>
            </div>
        </section>

        <!-- Items -->
        <section class="receipt-items">
            <div class="receipt-items__head">
                <span>Item</span>
                <span>Qty</span>
                <span>Price</span>
                <span>Total</span>
            </div>

            <?php foreach ($items as $item): ?>
                <div class="receipt-item">
                    <div class="receipt-item__name">
                        <?= htmlspecialchars($item['product_name']) ?>
                        <?php if (!empty($item['selected_spec']) && $item['selected_spec'] !== 'Standard'): ?>
                            <span class="receipt-item__spec">
                                <?= htmlspecialchars($item['selected_spec']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <span class="receipt-item__qty"><?= (int)$item['quantity'] ?></span>
                    <span class="receipt-item__price"><?= number_format($item['unit_price'], 0) ?></span>
                    <span class="receipt-item__total"><?= number_format($item['subtotal'], 0) ?></span>
                </div>
            <?php endforeach; ?>
        </section>

        <!-- Subtotals & Discount -->
        <section class="receipt-subtotals">
            <div class="receipt-row">
                <span>Subtotal</span>
                <span>Ksh <?= number_format($subtotal, 2) ?></span>
            </div>
            
            <?php if (!empty($sale['discount_amount']) && $sale['discount_amount'] > 0): ?>
            <div class="receipt-row receipt-row--discount">
                <span>Discount Applied</span>
                <span>- Ksh <?= number_format($sale['discount_amount'], 2) ?></span>
            </div>
            <?php endif; ?>
        </section>

        <!-- Final Total -->
        <section class="receipt-total">
            <span class="receipt-total__label">Total</span>
            <span class="receipt-total__amount">Ksh <?= number_format($sale['total_amount'], 2) ?></span>
        </section>

        <!-- Footer -->
        <footer class="receipt-foot">
            <p class="receipt-foot__thanks">Thank you for shopping with us!</p>
            <p>Goods sold are not returnable after 7 days.</p>
            <p class="receipt-foot__powered">Powered by Eckose POS</p>
        </footer>

    </div>

    <!-- Actions -->
    <div class="receipt-actions no-print">
        <button type="button" onclick="window.print()" class="receipt-btn receipt-btn--primary">
            <i class="fas fa-print"></i>
            <span>Print receipt</span>
        </button>
        <a href="pos.php" class="receipt-btn receipt-btn--ghost">
            <i class="fas fa-arrow-left"></i>
            <span>Return to POS</span>
        </a>
    </div>

</div>

</body>
</html>