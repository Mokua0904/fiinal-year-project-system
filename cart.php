<?php
session_start();
require_once 'config/database.php';

$cart_items  = [];
$total_price = 0;

if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cart_key => $item) {

        $parts      = explode('_', (string)$cart_key);
        $product_id = (int)($parts[0] ?? 0);

        $qty = is_array($item) ? (int)($item['qty'] ?? 0) : (int)$item;
        if (!$product_id || $qty <= 0) continue;

        $stmt = $pdo->prepare("SELECT id, product_name, selling_price, image FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$product) continue;

        $custom_price = isset($item['custom_price']) ? (float)$item['custom_price'] : 0;
        $price        = $custom_price > 0 ? $custom_price : (float)$product['selling_price'];
        $subtotal     = $price * $qty;
        $total_price += $subtotal;

        $cart_items[] = [
            'cart_key'     => $cart_key,
            'id'           => $product['id'],
            'product_name' => $product['product_name'],
            'image'        => $product['image'] ?? 'default.png',
            'spec'         => $item['spec'] ?? 'Standard',
            'qty'          => $qty,
            'price'        => $price,
            'subtotal'     => $subtotal,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Your Cart — Eckose Techs</title>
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
    --error: #d92d20;
    --radius-md: 4px; --radius-2xl: 20px; --radius-3xl: 24px; --radius-3xl-2: 32px;
    --shadow-sm: rgba(0,0,0,.16) 0 1px 4px;
  }
  *, *::before, *::after { box-sizing: border-box; }
  html, body { margin: 0; }
  body {
    background: var(--cloud); color: var(--carbon);
    font-family: 'Inter', ui-sans-serif, system-ui, sans-serif;
    font-size: 14px; line-height: 1.5;
    -webkit-font-smoothing: antialiased;
  }

  /* Topbar */
  .topbar {
    display: flex; align-items: center; justify-content: space-between;
    height: 64px; padding: 0 30px; background: var(--paper);
  }
  .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; color: var(--carbon); }
  .brand__mark {
    width: 28px; height: 28px; border-radius: var(--radius-md);
    background: var(--carbon); position: relative;
  }
  .brand__mark::after {
    content: ''; position: absolute; inset: 8px;
    background: var(--paper); border-radius: 1px;
  }
  .brand__name {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 500; font-size: 15px; letter-spacing: -0.012em;
  }
  .topbar__back {
    display: inline-flex; align-items: center; gap: 8px;
    font-size: 13px; color: var(--slate); text-decoration: none;
  }
  .topbar__back:hover { color: var(--carbon); }

  /* Layout */
  .wrap { max-width: 900px; margin: 0 auto; padding: 40px 24px 80px; }
  .page-title {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 32px;
    letter-spacing: -0.38px; line-height: 1.19;
    margin: 0 0 24px;
  }

  /* Empty state */
  .empty {
    background: var(--paper);
    border-radius: var(--radius-3xl);
    padding: 60px 24px;
    text-align: center;
  }
  .empty i { font-size: 40px; color: var(--ash); margin-bottom: 16px; display: block; }
  .empty p { color: var(--slate); font-size: 15px; margin: 0 0 20px; }

  /* Cart card */
  .cart-card {
    background: var(--paper);
    border-radius: var(--radius-3xl);
    overflow: hidden;
  }
  .cart-card__list { padding: 8px 24px; }

  /* Item row */
  .item {
    display: grid;
    grid-template-columns: 88px 1fr auto;
    gap: 20px;
    padding: 24px 0;
    align-items: center;
    border-bottom: 1px solid var(--platinum);
  }
  .item:last-child { border-bottom: 0; }
  .item__image {
    width: 88px; height: 88px;
    border-radius: var(--radius-2xl);
    background: var(--cloud);
    overflow: hidden;
    display: grid; place-items: center;
  }
  .item__image img {
    width: 100%; height: 100%;
    object-fit: contain; padding: 8px;
  }
  .item__info { min-width: 0; }
  .item__name {
    font-size: 15px; font-weight: 500;
    color: var(--carbon); margin: 0 0 4px;
    line-height: 1.35;
  }
  .item__spec {
    display: inline-block;
    font-size: 11px; color: var(--slate);
    border: 1px solid var(--platinum);
    padding: 1px 6px; border-radius: var(--radius-md);
    margin-bottom: 6px;
  }
  .item__unit {
    font-size: 12px; color: var(--slate);
    font-variant-numeric: tabular-nums;
  }

  .item__right {
    display: flex; flex-direction: column; align-items: flex-end; gap: 10px;
  }
  .item__subtotal {
    font-size: 15px; font-weight: 500;
    color: var(--carbon);
    font-variant-numeric: tabular-nums;
  }

  /* Qty stepper — form POST */
  .qty-form { display: flex; align-items: center; gap: 0; }
  .qty-group {
    display: inline-flex; align-items: center;
    border: 1px solid var(--platinum);
    border-radius: var(--radius-md);
    overflow: hidden;
  }
  .qty-btn {
    width: 32px; height: 36px;
    background: var(--paper);
    border: 0; cursor: pointer;
    color: var(--carbon); font-size: 16px;
    display: grid; place-items: center;
    transition: background-color .12s;
  }
  .qty-btn:hover { background: var(--cloud); }
  .qty-btn:disabled { color: var(--ash); cursor: not-allowed; background: var(--paper); }
  .qty-input {
    width: 44px; height: 36px;
    border: 0; border-left: 1px solid var(--platinum); border-right: 1px solid var(--platinum);
    background: var(--paper);
    text-align: center;
    font-family: inherit; font-size: 14px; font-weight: 500;
    color: var(--carbon);
    outline: none;
    -moz-appearance: textfield;
  }
  .qty-input::-webkit-outer-spin-button,
  .qty-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
  .qty-input:focus { background: rgba(0,106,255,.03); }

  .item__remove {
    font-size: 12px; color: var(--error);
    background: transparent; border: 0; padding: 0;
    cursor: pointer;
  }
  .item__remove:hover { text-decoration: underline; }

  /* Footer */
  .cart-footer {
    padding: 24px;
    background: var(--paper);
    border-top: 1px solid var(--platinum);
    display: flex; justify-content: space-between; align-items: center;
    gap: 16px;
  }
  .cart-footer__total-label {
    font-size: 13px; color: var(--slate);
    text-transform: uppercase; letter-spacing: 0.04em;
    margin-bottom: 4px;
  }
  .cart-footer__total-amount {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 32px;
    letter-spacing: -0.38px;
    font-variant-numeric: tabular-nums;
  }

  /* Buttons */
  .btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 12px 20px;
    border-radius: var(--radius-md);
    font-family: 'DM Sans', 'Inter', sans-serif;
    font-weight: 500; font-size: 15px;
    text-decoration: none; cursor: pointer;
    border: 1px solid transparent;
    transition: background-color .12s, border-color .12s;
    white-space: nowrap;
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

  @media (max-width: 640px) {
    .topbar { padding: 0 18px; }
    .wrap { padding: 24px 16px 60px; }
    .page-title { font-size: 24px; letter-spacing: -0.29px; }
    .cart-card__list { padding: 4px 16px; }
    .item {
      grid-template-columns: 64px 1fr;
      gap: 12px;
      padding: 16px 0;
    }
    .item__image { width: 64px; height: 64px; }
    .item__right {
      grid-column: 1 / -1;
      flex-direction: row;
      justify-content: space-between;
      align-items: center;
      width: 100%;
      padding-top: 12px;
      border-top: 1px dashed var(--platinum);
      margin-top: 4px;
    }
    .cart-footer {
      flex-direction: column; align-items: stretch; gap: 16px;
    }
    .cart-footer > div { text-align: center; }
    .cart-footer .btn { width: 100%; }
  }
</style>
</head>
<body>

<header class="topbar">
  <a href="index.php" class="brand">
    <span class="brand__mark" aria-hidden="true"></span>
    <span class="brand__name">ECKOSE</span>
  </a>
  <a href="index.php" class="topbar__back">
    <i class="fas fa-arrow-left"></i> Continue shopping
  </a>
</header>

<main class="wrap">
  <h1 class="page-title">Shopping cart</h1>

  <?php if (empty($cart_items)): ?>
    <div class="empty">
      <i class="fas fa-shopping-cart"></i>
      <p>Your cart is empty.</p>
      <a href="index.php" class="btn btn--primary">Browse products</a>
    </div>
  <?php else: ?>
    <div class="cart-card">
      <div class="cart-card__list">
        <?php foreach ($cart_items as $item): ?>
          <div class="item">

            <div class="item__image">
              <img src="assets/images/products/<?= htmlspecialchars($item['image']) ?>"
                   alt="<?= htmlspecialchars($item['product_name']) ?>">
            </div>

            <div class="item__info">
              <p class="item__name"><?= htmlspecialchars($item['product_name']) ?></p>
              <span class="item__spec"><?= htmlspecialchars($item['spec']) ?></span>
              <div class="item__unit">Ksh <?= number_format($item['price'], 2) ?> each</div>
            </div>

            <div class="item__right">
              <span class="item__subtotal">
                Ksh <?= number_format($item['subtotal'], 2) ?>
              </span>

              <!-- Qty stepper — form POST to cart_action.php -->
              <form class="qty-form" method="POST" action="cart_action.php">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key']) ?>">
                <div class="qty-group">
                  <button type="button" class="qty-btn" data-qty="-1"
                          aria-label="Decrease quantity"
                          <?= $item['qty'] <= 1 ? 'disabled' : '' ?>>−</button>
                  <input type="number" class="qty-input" name="quantity"
                         value="<?= (int)$item['qty'] ?>" min="1" max="999"
                         inputmode="numeric"
                         data-original="<?= (int)$item['qty'] ?>">
                  <button type="button" class="qty-btn" data-qty="1"
                          aria-label="Increase quantity">+</button>
                </div>
              </form>

              <!-- Remove — form POST -->
              <form method="POST" action="cart_action.php" class="remove-form">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key']) ?>">
                <button type="submit" class="item__remove">Remove</button>
              </form>
            </div>

          </div>
        <?php endforeach; ?>
      </div>

      <div class="cart-footer">
        <div>
          <div class="cart-footer__total-label">Total amount</div>
          <div class="cart-footer__total-amount">Ksh <?= number_format($total_price, 2) ?></div>
        </div>
        <a href="checkout.php" class="btn btn--primary">
          Proceed to checkout
          <i class="fas fa-arrow-right"></i>
        </a>
      </div>
    </div>
  <?php endif; ?>
</main>

<script>
  // +/- buttons: adjust the qty input, then auto-submit that row's form.
  document.querySelectorAll('.item').forEach(row => {
    const form   = row.querySelector('.qty-form');
    const input  = row.querySelector('.qty-input');
    const decBtn = row.querySelector('[data-qty="-1"]');
    const incBtn = row.querySelector('[data-qty="1"]');

    function adjust(delta) {
      const current = parseInt(input.value, 10) || 1;
      const next    = Math.max(1, Math.min(999, current + delta));
      if (next === current) return;
      input.value = next;
      form.submit();
    }

    if (decBtn) decBtn.addEventListener('click', () => adjust(-1));
    if (incBtn) incBtn.addEventListener('click', () => adjust(1));

    // Manual typing: submit when focus leaves AND value actually changed
    input.addEventListener('change', () => {
      const val = parseInt(input.value, 10);
      const original = parseInt(input.dataset.original, 10);
      if (!isNaN(val) && val >= 1 && val !== original) {
        form.submit();
      } else {
        input.value = original; // revert invalid input
      }
    });

    // Enter key also submits
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        input.blur();
      }
    });
  });
</script>

</body>
</html>