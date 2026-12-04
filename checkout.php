<?php
session_start();
require_once 'config/database.php';

if (isset($_GET['remove_key'])) {
    $key = $_GET['remove_key'];
    if (isset($_SESSION['cart'][$key])) {
        unset($_SESSION['cart'][$key]);
    }
    header("Location: checkout.php");
    exit;
}

if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    header("Location: index.php");
    exit;
}

$cart_items = [];
$total_price = 0;

foreach ($_SESSION['cart'] as $key => $item) {
    $stmt = $pdo->prepare("SELECT product_name, selling_price FROM products WHERE id = ?");
    $stmt->execute([$item['id']]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($product) {
        $custom_price = isset($item['custom_price']) ? $item['custom_price'] : 0;
        $price = ($custom_price > 0) ? $custom_price : $product['selling_price'];
        
        $subtotal = $price * $item['qty'];
        $total_price += $subtotal;

        $cart_items[] = [
            'key' => $key, 
            'name' => $product['product_name'],
            'price' => $price,
            'qty' => $item['qty'],
            'spec' => isset($item['spec']) ? $item['spec'] : 'Standard',
            'subtotal' => $subtotal
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout — Eckose Techs</title>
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
    --success: #12805c; --error: #d92d20;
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

  /* ---------- Header ---------- */
  .topbar {
    display: flex; align-items: center; justify-content: space-between;
    height: 64px; padding: 0 30px;
    background: var(--paper);
  }
  .topbar__left { display: flex; align-items: center; gap: 16px; }
  .icon-btn {
    width: 36px; height: 36px; border-radius: var(--radius-3xl-2);
    background: transparent; border: 0; cursor: pointer;
    display: grid; place-items: center; color: var(--carbon);
    text-decoration: none;
  }
  .icon-btn:hover { background: var(--cloud); }
  .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; color: var(--carbon); }
  .brand__mark {
    width: 28px; height: 28px;
    border-radius: var(--radius-md);
    background: var(--carbon);
    position: relative;
  }
  .brand__mark::after {
    content: ''; position: absolute; inset: 8px;
    background: var(--paper); border-radius: 1px;
  }
  .brand__name {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 500; font-size: 15px;
    letter-spacing: -0.012em;
  }
  .topbar__right {
    display: flex; align-items: center; gap: 6px;
    font-size: 12px; color: var(--slate);
  }
  .topbar__right i { color: var(--success); }

  /* ---------- Layout ---------- */
  .wrap {
    max-width: 1100px; margin: 0 auto;
    padding: 24px 24px 96px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) 380px;
    gap: 24px;
    align-items: start;
  }
  @media (max-width: 860px) {
    .wrap { grid-template-columns: 1fr; padding-bottom: 120px; }
  }

  /* ---------- Cards ---------- */
  .card {
    background: var(--paper);
    border-radius: var(--radius-3xl);
    padding: 24px;
  }
  .card + .card { margin-top: 16px; }
  .card__title {
    display: flex; align-items: center; gap: 10px;
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 20px; line-height: 1.3;
    letter-spacing: -0.24px;
    margin: 0 0 20px;
  }
  .card__step {
    width: 24px; height: 24px;
    border-radius: var(--radius-3xl-2);
    background: var(--cloud);
    color: var(--slate);
    font-family: 'Inter', sans-serif;
    font-weight: 500; font-size: 12px;
    display: grid; place-items: center;
    flex-shrink: 0;
  }

  /* ---------- Fields ---------- */
  .field { margin-bottom: 16px; }
  .field:last-child { margin-bottom: 0; }
  .field__label {
    display: block; font-size: 13px; font-weight: 500;
    color: var(--carbon); margin-bottom: 6px;
  }
  .field__input {
    width: 100%;
    padding: 12px 15px;
    border: 1px solid var(--platinum);
    border-radius: var(--radius-md);
    background: var(--paper);
    color: var(--carbon);
    font-family: inherit; font-size: 15px;
    outline: none;
    transition: border-color .12s;
  }
  .field__input::placeholder { color: var(--slate); }
  .field__input:focus { border-color: var(--blue); }

  /* ---------- Payment method tiles ---------- */
  .methods {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
  }
  @media (max-width: 480px) { .methods { grid-template-columns: 1fr; } }

  .method {
    padding: 16px;
    border: 1px solid var(--platinum);
    border-radius: var(--radius-md);
    background: var(--paper);
    display: flex; align-items: center; gap: 12px;
    cursor: pointer;
    text-align: left;
    font-family: inherit;
    transition: border-color .12s, background-color .12s;
    min-height: 64px;
  }
  .method:hover { border-color: var(--ash); }
  .method[aria-pressed="true"] {
    border-color: var(--blue);
    background: rgba(0, 106, 255, .04);
  }
  .method__icon {
    width: 36px; height: 36px;
    border-radius: var(--radius-md);
    background: var(--cloud);
    display: grid; place-items: center;
    color: var(--carbon); font-size: 15px;
    flex-shrink: 0;
    transition: background-color .12s, color .12s;
  }
  .method[aria-pressed="true"] .method__icon {
    background: rgba(0, 106, 255, .1);
    color: var(--blue);
  }
  .method__label {
    font-size: 14px; font-weight: 500;
    color: var(--carbon);
    line-height: 1.35;
  }
  .method__sub {
    font-size: 12px; color: var(--slate);
    margin-top: 2px;
  }
  .method__radio {
    width: 18px; height: 18px;
    border-radius: 50%;
    border: 1.5px solid var(--platinum);
    margin-left: auto;
    flex-shrink: 0;
    display: grid; place-items: center;
    transition: all .12s;
  }
  .method[aria-pressed="true"] .method__radio {
    border-color: var(--blue);
    background: var(--blue);
  }
  .method__radio::after {
    content: '';
    width: 6px; height: 6px;
    border-radius: 50%;
    background: var(--paper);
    opacity: 0;
  }
  .method[aria-pressed="true"] .method__radio::after { opacity: 1; }

  /* ---------- Summary ---------- */
  .summary { position: sticky; top: 88px; }
  @media (max-width: 860px) { .summary { position: static; } }

  .summary__items {
    display: flex; flex-direction: column; gap: 14px;
    max-height: 320px; overflow-y: auto;
    padding-right: 4px; margin-bottom: 20px;
  }
  .summary__items::-webkit-scrollbar { width: 6px; }
  .summary__items::-webkit-scrollbar-thumb { background: var(--platinum); border-radius: 6px; }

  .line { display: grid; grid-template-columns: 1fr auto; gap: 12px; align-items: start; }
  .line__name { font-size: 14px; font-weight: 500; color: var(--carbon); line-height: 1.38; }
  .line__spec {
    display: inline-block; font-size: 11px;
    color: var(--slate);
    border: 1px solid var(--platinum);
    padding: 1px 6px; border-radius: var(--radius-md);
    margin-top: 4px;
  }
  .line__detail { font-size: 12px; color: var(--slate); margin-top: 4px; font-variant-numeric: tabular-nums; }
  .line__remove {
    font-size: 11px; color: var(--error); text-decoration: none;
    margin-top: 6px; display: inline-block;
  }
  .line__remove:hover { text-decoration: underline; }
  .line__total {
    font-size: 14px; font-weight: 500; color: var(--carbon);
    font-variant-numeric: tabular-nums; text-align: right;
  }

  .summary__total {
    display: flex; justify-content: space-between; align-items: baseline;
    padding-top: 16px;
    border-top: 1px solid var(--platinum);
    margin-bottom: 20px;
  }
  .summary__total-label { font-size: 14px; color: var(--slate); }
  .summary__total-amount {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 28px;
    letter-spacing: -0.38px;
    font-variant-numeric: tabular-nums;
  }

  /* ---------- Buttons ---------- */
  .btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    width: 100%;
    padding: 13px 20px;
    border-radius: var(--radius-md);
    font-family: 'DM Sans', 'Inter', sans-serif;
    font-weight: 500; font-size: 15px;
    text-decoration: none; cursor: pointer;
    border: 1px solid transparent;
    transition: background-color .12s, border-color .12s;
  }
  .btn--primary {
    background: var(--blue); color: #fff;
    border-color: var(--blue);
    box-shadow: var(--shadow-sm);
  }
  .btn--primary:hover { background: var(--blue-press); border-color: var(--blue-press); }
  .btn--primary:disabled { opacity: .5; pointer-events: none; }

  /* ---------- Mobile sticky footer ---------- */
  .mobile-bar {
    display: none;
    position: fixed; bottom: 0; left: 0; right: 0;
    background: var(--paper);
    border-top: 1px solid var(--platinum);
    padding: 12px 16px 16px;
    z-index: 40;
  }
  @media (max-width: 860px) { .mobile-bar { display: block; } }
  .mobile-bar__inner { max-width: 400px; margin: 0 auto; }

  /* ---------- Modal ---------- */
  .modal {
    position: fixed; inset: 0;
    background: rgba(3, 3, 3, .65);
    display: none; align-items: center; justify-content: center;
    padding: 16px; z-index: 100;
  }
  .modal.is-open { display: flex; }
  .modal__panel {
    background: var(--paper);
    border-radius: var(--radius-3xl);
    padding: 32px 28px;
    max-width: 380px; width: 100%;
    text-align: center;
  }
  .modal__state { display: none; }
  .modal__state.is-active { display: block; }

  .modal__spinner {
    width: 40px; height: 40px;
    border: 3px solid var(--cloud);
    border-top-color: var(--blue);
    border-radius: 50%;
    margin: 0 auto 24px;
    animation: spin 0.9s linear infinite;
  }
  @keyframes spin { to { transform: rotate(360deg); } }

  .modal__icon {
    width: 64px; height: 64px;
    border-radius: var(--radius-3xl-2);
    display: grid; place-items: center;
    margin: 0 auto 20px;
    font-size: 26px;
  }
  .modal__icon--waiting { background: rgba(0, 106, 255, .1); color: var(--blue); }
  .modal__icon--success { background: rgba(18, 128, 92, .12); color: var(--success); }

  .modal__title {
    font-family: 'Inter Tight', sans-serif;
    font-weight: 400; font-size: 22px; line-height: 1.25;
    letter-spacing: -0.29px;
    margin: 0 0 8px;
  }
  .modal__text { font-size: 14px; color: var(--slate); margin: 0 0 20px; line-height: 1.5; }
  .modal__text strong { color: var(--carbon); font-weight: 500; }
  .modal__hint { font-size: 12px; color: var(--ash); }
</style>
</head>
<body>

<header class="topbar">
  <div class="topbar__left">
    <a href="index.php" class="icon-btn" aria-label="Back to cart">
      <i class="fas fa-arrow-left"></i>
    </a>
    <a href="index.php" class="brand">
      <span class="brand__mark" aria-hidden="true"></span>
      <span class="brand__name">ECKOSE</span>
    </a>
  </div>
  <div class="topbar__right">
    <i class="fas fa-lock"></i>
    <span>Secure checkout</span>
  </div>
</header>

<main class="wrap">

  <section>
    <form id="checkoutForm" onsubmit="processOrder(event)">
      <div class="card">
        <h2 class="card__title">
          <span class="card__step">1</span>
          Customer details
        </h2>

        <div class="field">
          <label class="field__label" for="customerName">Full name</label>
          <input class="field__input" type="text" id="customerName" required placeholder="e.g. John Doe">
        </div>

        <div class="field">
          <label class="field__label" for="customerPhone">M-Pesa phone number</label>
          <input class="field__input" type="tel" id="customerPhone" required placeholder="07XX XXX XXX" inputmode="numeric" pattern="[0-9]{10}">
        </div>
      </div>

      <div class="card">
        <h2 class="card__title">
          <span class="card__step">2</span>
          Payment method
        </h2>

        <div class="methods" role="radiogroup" aria-label="Payment method">
          <button type="button" class="method" data-method="mpesa" aria-pressed="true" onclick="selectPayment('mpesa')">
            <span class="method__icon"><i class="fas fa-mobile-alt"></i></span>
            <span>
              <div class="method__label">Lipa na M-Pesa</div>
              <div class="method__sub">STK prompt to your phone</div>
            </span>
            <span class="method__radio" aria-hidden="true"></span>
          </button>

          <button type="button" class="method" data-method="pickup" aria-pressed="false" onclick="selectPayment('pickup')">
            <span class="method__icon"><i class="fas fa-store"></i></span>
            <span>
              <div class="method__label">Pay on pickup</div>
              <div class="method__sub">Reserve now, pay in store</div>
            </span>
            <span class="method__radio" aria-hidden="true"></span>
          </button>
        </div>
      </div>
    </form>
  </section>

  <aside class="summary">
    <div class="card">
      <h2 class="card__title">Order summary</h2>

      <div class="summary__items">
        <?php foreach ($cart_items as $item): ?>
          <div class="line">
            <div>
              <div class="line__name"><?= htmlspecialchars($item['name']) ?></div>
              <span class="line__spec"><?= htmlspecialchars($item['spec']) ?></span>
              <div class="line__detail"><?= $item['qty'] ?> × Ksh <?= number_format($item['price'], 2) ?></div>
              <a href="checkout.php?remove_key=<?= htmlspecialchars($item['key']) ?>" class="line__remove">Remove</a>
            </div>
            <div class="line__total">Ksh <?= number_format($item['subtotal'], 2) ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="summary__total">
        <span class="summary__total-label">Total</span>
        <span class="summary__total-amount">Ksh <?= number_format($total_price, 2) ?></span>
      </div>

      <button type="submit" form="checkoutForm" id="desktopSubmitBtn" class="btn btn--primary">
        <i class="fas fa-lock"></i>
        <span id="submitLabel">Pay with M-Pesa</span>
      </button>
    </div>
  </aside>
</main>

<div class="mobile-bar">
  <div class="mobile-bar__inner">
    <button type="submit" form="checkoutForm" class="btn btn--primary">
      <i class="fas fa-lock"></i>
      <span id="submitLabelMobile">Pay with M-Pesa</span>
    </button>
  </div>
</div>

<div id="processingModal" class="modal">
  <div class="modal__panel">

    <div id="state-loading" class="modal__state is-active">
      <div class="modal__spinner"></div>
      <h3 class="modal__title">Sending prompt…</h3>
      <p class="modal__text">Initiating M-Pesa STK Push.</p>
    </div>

    <div id="state-waiting" class="modal__state">
      <div class="modal__icon modal__icon--waiting">
        <i class="fas fa-mobile-alt"></i>
      </div>
      <h3 class="modal__title">Check your phone</h3>
      <p class="modal__text">
        We sent an M-Pesa prompt to <strong id="displayPhone"></strong>.
        Enter your PIN to complete the payment.
      </p>
      <p class="modal__hint">Do not close this page.</p>
    </div>

    <div id="state-success" class="modal__state">
      <div class="modal__icon modal__icon--success">
        <i class="fas fa-check"></i>
      </div>
      <h3 class="modal__title">Payment received</h3>
      <p class="modal__text">Your order has been placed successfully.</p>
      <a href="index.php" class="btn btn--primary">
        <i class="fas fa-home"></i>
        Return to home
      </a>
    </div>

  </div>
</div>

<script>
  let selectedMethod = 'mpesa';

  function selectPayment(method) {
    selectedMethod = method;

    document.querySelectorAll('.method').forEach(el => {
      el.setAttribute('aria-pressed', String(el.dataset.method === method));
    });

    // Sync the submit button label — small additive fix (was always "Pay with M-Pesa")
    const label = method === 'mpesa' ? 'Pay with M-Pesa' : 'Reserve order';
    const a = document.getElementById('submitLabel');
    const b = document.getElementById('submitLabelMobile');
    if (a) a.textContent = label;
    if (b) b.textContent = label;
  }

  function setModalState(state) {
    ['loading', 'waiting', 'success'].forEach(s => {
      document.getElementById('state-' + s).classList.toggle('is-active', s === state);
    });
  }

  function processOrder(event) {
    event.preventDefault();

    const name = document.getElementById('customerName').value;
    let phone = document.getElementById('customerPhone').value;
    const totalAmount = <?= (float)$total_price ?>;

    phone = phone.replace(/\s+/g, '');
    if (phone.startsWith('0')) {
      phone = '254' + phone.substring(1);
    }

    if (selectedMethod === 'mpesa') {
      document.getElementById('processingModal').classList.add('is-open');
      setModalState('loading');

      let formData = new FormData();
      formData.append('action', 'place_online_order');
      formData.append('name', name);
      formData.append('phone', phone);
      formData.append('total', totalAmount);

      fetch('actions/order_action.php', { method: 'POST', body: formData })
      .then(res => res.json())
      .then(orderData => {
        if (!orderData.success) {
          alert("Error saving order: " + orderData.message);
          document.getElementById('processingModal').classList.remove('is-open');
          return;
        }

        fetch('mpesa_api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            phone: phone,
            amount: totalAmount,
            name: name,
            order_id: orderData.order_id
          })
        })
        .then(response => response.json())
        .then(data => {
          if (!data.success) {
            alert("M-Pesa Error: " + data.message);
            document.getElementById('processingModal').classList.remove('is-open');
            return;
          }

          setModalState('waiting');
          document.getElementById('displayPhone').innerText = phone;

          let pollCount = 0;
          const pollInterval = setInterval(() => {
            pollCount++;
            fetch(`check_payment_status.php?order_id=${orderData.order_id}`)
            .then(res => res.json())
            .then(statusData => {
              if (statusData.status === 'paid') {
                clearInterval(pollInterval);
                setModalState('success');
              }
            })
            .catch(err => console.log("Polling error:", err));

            if (pollCount > 40) {
              clearInterval(pollInterval);
              alert("Payment timeout. Please check your M-Pesa messages.");
              document.getElementById('processingModal').classList.remove('is-open');
            }
          }, 3000);
        })
        .catch(() => {
          alert("Network error reaching M-Pesa API.");
          document.getElementById('processingModal').classList.remove('is-open');
        });
      })
      .catch(() => {
        alert("Could not connect to order processing server.");
        document.getElementById('processingModal').classList.remove('is-open');
      });

    } else {
      alert("Order Reserved! Please pick up your items at our store.");
    }
  }
</script>
</body>
</html>