<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['cart'])) {
    
    $customer_name  = trim($_POST['customer_name'] ?? '');
    $customer_phone = trim($_POST['customer_phone'] ?? '');
    $payment_method = $_POST['payment_method'] ?? 'Mpesa';
    $delivery_fee   = isset($_POST['delivery_fee']) ? (float)$_POST['delivery_fee'] : 0;
    
    $total_amount = 0;
    $items_to_process = [];

    // ── 1. Extract product IDs from cart keys, look up prices
    foreach ($_SESSION['cart'] as $cart_key => $item) {
        $parts = explode('_', $cart_key);
        $real_product_id = (int)$parts[0]; 
        $qty = (int)$item['qty'];

        $stmt = $pdo->prepare("SELECT id, selling_price, stock_quantity FROM products WHERE id = ?");
        $stmt->execute([$real_product_id]);
        $product = $stmt->fetch();

        if ($product) {
            $item_total = $product['selling_price'] * $qty;
            $total_amount += $item_total;

            $items_to_process[] = [
                'product_id' => $product['id'],
                'qty'        => $qty,
                'price'      => $product['selling_price'],
                'new_stock'  => $product['stock_quantity'] - $qty
            ];
        }
    }

    $final_total = $total_amount + $delivery_fee;
    $receipt_no  = "ECK-" . strtoupper(substr(uniqid(), -6)); 

    // ── 2. M-Pesa STK push if method is Mpesa
    if ($payment_method === 'Mpesa') {
        require_once 'mpesa_api.php';
        $clean_phone = preg_replace('/[^0-9]/', '', $customer_phone);
        if (strlen($clean_phone) == 10 && strpos($clean_phone, '0') === 0) {
            $clean_phone = '254' . substr($clean_phone, 1); 
        }
        
        $stk_result = initiateSTKPush($clean_phone, $final_total, $receipt_no, 'Eckose Techs');
        
        if (!$stk_result['success']) {
            // Bounce back to checkout with a readable error instead of a raw die()
            header("Location: checkout.php?error=" . urlencode($stk_result['error']));
            exit;
        }
    }

    // ── 3. Save order + items + decrement stock (transaction)
    try {
        $pdo->beginTransaction();

        $insert = $pdo->prepare(
            "INSERT INTO orders (receipt_no, customer_name, customer_phone, total_amount, payment_status)
             VALUES (?, ?, ?, ?, 'Paid')"
        );
        $insert->execute([$receipt_no, $customer_name, $customer_phone, $final_total]);
        $order_id = $pdo->lastInsertId();

        foreach ($items_to_process as $item) {
            $stmt = $pdo->prepare(
                "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$order_id, $item['product_id'], $item['qty'], $item['price']]);

            $update = $pdo->prepare("UPDATE products SET stock_quantity = ? WHERE id = ?");
            $update->execute([$item['new_stock'], $item['product_id']]);
        }

        $pdo->commit();
        unset($_SESSION['cart']);
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        die("Database Error: " . $e->getMessage());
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
<style>
  :root {
    --blue: #006aff; --blue-press: #0057d1;
    --carbon: #1a1a1a; --slate: #737373;
    --platinum: #d9d9d9; --ash: #b3b3b3;
    --cloud: #f2f2f2; --paper: #ffffff; --obsidian: #030303;
    --success: #12805c;
    --radius-md: 4px; --radius-2xl: 20px; --radius-3xl: 24px; --radius-3xl-2: 32px;
    --shadow-sm: rgba(0,0,0,.16) 0 1px 4px;
  }
  *, *::before, *::after { box-sizing: border-box; }
  html, body { min-height: 100%; margin: 0; }
  body {
    background: var(--cloud);
    color: var(--carbon);
    font-family: 'Inter', ui-sans-serif, system-ui, sans-serif;
    font-size: 14px; line-height: 1.5;
    display: flex; align-items: center; justify-content: center;
    padding: 24px;
    -webkit-font-smoothing: antialiased;
  }

  .receipt {
    background: var(--paper);
    border-radius: var(--radius-3xl);
    max-width: 440px;
    width: 100%;
    padding: 32px;
  }

  /* Success header */
  .receipt__success {
    display: flex; align-items: center; gap: 12px;
    margin-bottom: 24px;
  }
  .receipt__check {
    width: 44px; height: 44px;
    border-radius: var(--radius-3xl-2);
    background: rgba(18, 128, 92, .1);
    color: var(--success);
    display: grid; place-items: center;
    font-size: 20px;
    flex-shrink: 0;
  }
  .receipt__success-text h1 {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 20px;
    letter-spacing: -0.24px; line-height: 1.3;
    margin: 0; color: var(--carbon);
  }
  .receipt__success-text p {
    font-size: 12px; color: var(--slate);
    margin: 2px 0 0;
  }

  /* Dashed body — thermal-paper feel */
  .receipt__body {
    border-top: 1px dashed var(--platinum);
    border-bottom: 1px dashed var(--platinum);
    padding: 18px 0;
    margin-bottom: 20px;
    display: flex; flex-direction: column; gap: 10px;
  }
  .receipt__row {
    display: flex; justify-content: space-between;
    font-size: 13px; gap: 12px;
  }
  .receipt__row .label { color: var(--slate); }
  .receipt__row .value {
    color: var(--carbon); font-weight: 500;
    text-align: right; word-break: break-word;
  }
  .receipt__row .value.uppercase {
    text-transform: uppercase; letter-spacing: 0.02em;
  }

  /* Total block */
  .receipt__total {
    display: flex; justify-content: space-between; align-items: baseline;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--platinum);
  }
  .receipt__total-label { font-size: 14px; color: var(--slate); }
  .receipt__total-amount {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 28px;
    letter-spacing: -0.38px;
    color: var(--carbon);
    font-variant-numeric: tabular-nums;
  }
  .receipt__paid-badge {
    display: inline-flex; align-items: center; gap: 6px;
    margin-top: 4px;
    font-size: 11px; font-weight: 500;
    color: var(--success);
    text-transform: uppercase; letter-spacing: 0.04em;
  }
  .receipt__paid-badge::before {
    content: ''; width: 6px; height: 6px;
    border-radius: 50%; background: var(--success);
  }

  /* Actions */
  .receipt__actions { display: flex; flex-direction: column; gap: 10px; }
  .btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 13px 20px;
    border-radius: var(--radius-md);
    font-family: 'DM Sans', 'Inter', sans-serif;
    font-weight: 500; font-size: 15px;
    text-decoration: none; cursor: pointer;
    border: 1px solid transparent;
    transition: background-color .12s, border-color .12s;
    width: 100%;
  }
  .btn--primary {
    background: var(--blue); color: #fff;
    border-color: var(--blue);
    box-shadow: var(--shadow-sm);
  }
  .btn--primary:hover { background: var(--blue-press); border-color: var(--blue-press); }
  .btn--ghost {
    background: transparent; color: var(--blue);
    border: 1px solid var(--blue);
  }
  .btn--ghost:hover { background: rgba(0, 106, 255, .06); }

  .receipt__hint {
    text-align: center; font-size: 12px;
    color: var(--slate); margin-top: 16px;
  }

  /* Print */
  @media print {
    body { background: #fff; padding: 0; display: block; }
    .no-print { display: none !important; }
    .receipt { max-width: 100%; padding: 0; border-radius: 0; }
    .receipt__body { border-color: #000; }
  }
</style>
</head>
<body>

<div class="receipt">

  <div class="receipt__success">
    <div class="receipt__check"><i class="fas fa-check"></i></div>
    <div class="receipt__success-text">
      <h1>Payment successful</h1>
      <p>Show this receipt at the counter.</p>
    </div>
  </div>

  <div class="receipt__body">
    <div class="receipt__row">
      <span class="label">Receipt no.</span>
      <span class="value"><?= htmlspecialchars($receipt_no) ?></span>
    </div>
    <div class="receipt__row">
      <span class="label">Customer</span>
      <span class="value"><?= htmlspecialchars($customer_name !== '' ? $customer_name : '—') ?></span>
    </div>
    <div class="receipt__row">
      <span class="label">Phone</span>
      <span class="value"><?= htmlspecialchars($customer_phone !== '' ? $customer_phone : '—') ?></span>
    </div>
    <div class="receipt__row">
      <span class="label">Payment</span>
      <span class="value uppercase"><?= htmlspecialchars($payment_method) ?></span>
    </div>
    <div class="receipt__row">
      <span class="label">Delivery</span>
      <span class="value"><?= $delivery_fee > 0 ? 'Ksh ' . number_format($delivery_fee, 2) : 'Store pickup' ?></span>
    </div>
  </div>

  <div class="receipt__total">
    <div>
      <div class="receipt__total-label">Total paid</div>
      <div class="receipt__paid-badge">Paid</div>
    </div>
    <div class="receipt__total-amount">Ksh <?= number_format($final_total, 2) ?></div>
  </div>

  <div class="receipt__actions no-print">
    <button type="button" class="btn btn--primary" onclick="window.print()">
      <i class="fas fa-print"></i> Print receipt
    </button>
    <a href="index.php" class="btn btn--ghost">
      <i class="fas fa-plus"></i> New sale
    </a>
  </div>

  <p class="receipt__hint no-print">
    Thank you for shopping at Eckose Techs.
  </p>

</div>

</body>
</html>
<?php
} else {
    header("Location: index.php");
    exit();
}
?>