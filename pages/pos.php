<?php
// eckose_pos/pages/pos.php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// 1. Fetch products that have stock
$stmt = $pdo->query("SELECT id, product_name, description, image, selling_price, stock_quantity FROM products WHERE stock_quantity > 0");
$products = $stmt->fetchAll();

// 2. Fetch ALL variants and group them by product_id
$stmt = $pdo->query("SELECT * FROM product_variants WHERE stock_quantity > 0");
$variants_raw = $stmt->fetchAll();

$variants_by_product = [];
foreach ($variants_raw as $v) {
    $variants_by_product[$v['product_id']][] = $v;
}

// Check if we are processing an online order
$online_order_id = isset($_GET['online_order_id']) ? (int)$_GET['online_order_id'] : 0;
$online_order_data = null;

if ($online_order_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                oi.product_id, 
                oi.quantity AS quantity, 
                p.product_name, 
                p.image, 
                p.selling_price, 
                p.stock_quantity 
            FROM order_items oi 
            JOIN products p ON oi.product_id = p.id 
            WHERE oi.order_id = ?
        ");
        $stmt->execute([$online_order_id]);
        $online_order_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $online_order_data = [];
    }
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
/* ============================================================
   POS register — Square system
   ============================================================ */
.sq-pos {
    display: grid;
    grid-template-columns: 1fr 420px;
    gap: 24px;
    padding: 24px;
    height: calc(100vh - 64px);
    max-width: 1600px;
    margin: 0 auto;
    box-sizing: border-box;
    font-family: 'Inter', ui-sans-serif, system-ui, sans-serif;
    font-size: 14px;
    line-height: 1.5;
    color: #1a1a1a;
    -webkit-font-smoothing: antialiased;
}
.sq-pos *, .sq-pos *::before, .sq-pos *::after { box-sizing: border-box; }

/* ---------- Left column ---------- */
.pos-left {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-height: 0;
    min-width: 0;
}

.pos-top-bar { display: flex; gap: 12px; flex-shrink: 0; }
.pos-btn-hold { background: #ffffff; border: 1px solid #d9d9d9; border-radius: 4px; padding: 0 16px; font-family: 'DM Sans', sans-serif; font-weight: 500; font-size: 14px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: 0.2s; }
.pos-btn-hold:hover { border-color: #006aff; color: #006aff; }

.pos-search { position: relative; flex: 1; }
.pos-search input { width: 100%; padding: 12px 16px 12px 44px; border: 1px solid #d9d9d9; border-radius: 4px; background: #ffffff; color: #1a1a1a; font: inherit; font-size: 15px; outline: none; transition: border-color .12s; }
.pos-search input:focus { border-color: #006aff; }
.pos-search input::placeholder { color: #737373; }
.pos-search i { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #737373; font-size: 14px; pointer-events: none; }

.pos-grid { flex: 1; min-height: 0; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 12px; align-content: start; padding-right: 4px; }
.pos-grid::-webkit-scrollbar, .pos-ticket-items::-webkit-scrollbar { width: 8px; }
.pos-grid::-webkit-scrollbar-thumb, .pos-ticket-items::-webkit-scrollbar-thumb { background: #d9d9d9; border-radius: 8px; }

.product-card { background: #ffffff; border-radius: 24px; padding: 12px; cursor: pointer; display: flex; flex-direction: column; gap: 8px; border: 1px solid transparent; transition: transform .1s; text-align: left; font: inherit; }
.product-card:hover { transform: translateY(-2px); border-color: #d9d9d9; }
.product-card:active { transform: translateY(0); }
.product-card__image { aspect-ratio: 1; background: #f2f2f2; border-radius: 20px; overflow: hidden; display: grid; place-items: center; padding: 8px; }
.product-card__image img { width: 100%; height: 100%; object-fit: contain; transition: transform .3s; }
.product-card:hover .product-card__image img { transform: scale(1.05); }
.product-card__name { font-size: 14px; font-weight: 500; color: #1a1a1a; margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 1.35; }
.product-card__meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: auto; }
.product-card__price { font-size: 14px; font-weight: 500; color: #1a1a1a; font-variant-numeric: tabular-nums; }
.product-card__stock { font-size: 11px; color: #737373; font-variant-numeric: tabular-nums; }

/* ---------- Right column (ticket) ---------- */
.pos-ticket { background: #ffffff; border-radius: 24px; display: flex; flex-direction: column; min-height: 0; overflow: hidden; border: 1px solid #d9d9d9; }
.pos-ticket-head { padding: 20px 20px 16px; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; }
.pos-ticket-title { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 18px; letter-spacing: -0.24px; margin: 0; color: #1a1a1a; }

.pos-btn-clear { background: transparent; border: none; color: #d92d20; font-family: 'Inter', sans-serif; font-size: 12px; font-weight: 500; cursor: pointer; }
.pos-btn-clear:hover { text-decoration: underline; }

.pos-ticket-items { flex: 1; min-height: 0; overflow-y: auto; padding: 0 20px; }
.pos-ticket-empty { padding: 60px 20px; text-align: center; color: #737373; font-size: 14px; line-height: 1.6; }
.pos-ticket-empty i { display: block; font-size: 28px; color: #b3b3b3; margin-bottom: 12px; }

.pos-line { display: grid; grid-template-columns: 1fr auto; gap: 10px; padding: 14px 0; border-bottom: 1px solid #d9d9d9; align-items: start; }
.pos-line:last-child { border-bottom: 0; }
.pos-line__name { font-size: 14px; font-weight: 500; color: #1a1a1a; margin: 0; line-height: 1.35; }
.pos-line__spec { display: inline-block; font-size: 11px; color: #737373; border: 1px solid #d9d9d9; padding: 1px 6px; border-radius: 4px; margin-top: 4px; }
.pos-line__price { font-size: 12px; color: #737373; margin-top: 4px; font-variant-numeric: tabular-nums; }
.pos-line__right { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
.pos-line__qty { display: inline-flex; align-items: center; border: 1px solid #d9d9d9; border-radius: 4px; overflow: hidden; }
.pos-line__qty button { width: 28px; height: 28px; border: 0; background: transparent; cursor: pointer; color: #1a1a1a; display: grid; place-items: center; transition: background-color .12s; }
.pos-line__qty button:hover { background: #f2f2f2; }
.pos-line__qty input { width: 36px; height: 28px; border: 0; border-left: 1px solid #d9d9d9; border-right: 1px solid #d9d9d9; text-align: center; font: inherit; font-weight: 500; color: #1a1a1a; background: transparent; outline: none; -moz-appearance: textfield; font-variant-numeric: tabular-nums; }
.pos-line__qty input::-webkit-outer-spin-button, .pos-line__qty input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.pos-line__total { font-size: 14px; font-weight: 500; color: #1a1a1a; font-variant-numeric: tabular-nums; }
.pos-line__remove { font-size: 11px; color: #d92d20; background: transparent; border: 0; padding: 0; cursor: pointer; }
.pos-line__remove:hover { text-decoration: underline; }

/* ---------- Ticket footer ---------- */
.pos-ticket-foot { padding: 16px 20px 20px; border-top: 1px solid #d9d9d9; flex-shrink: 0; }

.pos-customer-row { margin-bottom: 12px; }
.pos-input-small { width: 100%; padding: 8px 12px; border: 1px solid #d9d9d9; border-radius: 4px; font-size: 13px; outline: none; }
.pos-input-small:focus { border-color: #006aff; }

.pos-subtotal-row { display: flex; justify-content: space-between; font-size: 13px; color: #737373; margin-bottom: 8px; }
.pos-discount-row { display: flex; justify-content: space-between; align-items: center; font-size: 13px; color: #737373; margin-bottom: 12px; }
.pos-discount-input { width: 80px; padding: 6px; border: 1px solid #d9d9d9; border-radius: 4px; text-align: right; font-size: 13px; outline: none; }

.pos-total { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 16px; border-top: 1px solid #d9d9d9; padding-top: 16px; }
.pos-total__label { font-size: 14px; font-weight: 500; color: #1a1a1a; }
.pos-total__amount { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 32px; letter-spacing: -0.38px; color: #1a1a1a; font-variant-numeric: tabular-nums; }

.pos-payments { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 12px; }
.pos-payment { position: relative; cursor: pointer; display: block; }
.pos-payment input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.pos-payment__face { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 10px 8px; border-radius: 4px; border: 1px solid #d9d9d9; background: #ffffff; font-size: 12px; font-weight: 500; color: #737373; text-align: center; transition: all .12s; min-height: 56px; }
.pos-payment:hover .pos-payment__face { border-color: #b3b3b3; color: #1a1a1a; }
.pos-payment input:checked + .pos-payment__face { background: rgba(0, 106, 255, .06); border-color: #006aff; color: #006aff; }
.pos-payment__face i { font-size: 16px; }

.pos-checkout { width: 100%; padding: 14px 20px; background: #006aff; color: #ffffff; border: 1px solid #006aff; border-radius: 4px; font-family: 'DM Sans', 'Inter', sans-serif; font-weight: 500; font-size: 16px; cursor: pointer; box-shadow: rgba(0, 0, 0, .16) 0 1px 4px; transition: background-color .12s, border-color .12s; display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; }
.pos-checkout:hover:not(:disabled) { background: #0057d1; border-color: #0057d1; }
.pos-checkout:disabled { background: #f2f2f2; color: #b3b3b3; border-color: transparent; box-shadow: none; cursor: not-allowed; }

/* ---------- Modals ---------- */
.pos-modal { position: fixed; inset: 0; z-index: 60; background: rgba(3, 3, 3, .65); display: none; align-items: center; justify-content: center; padding: 16px; }
.pos-modal.is-open { display: flex; }
.pos-modal__panel { background: #ffffff; border-radius: 24px; width: 100%; max-width: 440px; overflow: hidden; display: flex; flex-direction: column; max-height: 90vh; }
.pos-modal__head { padding: 20px 24px 16px; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 1px solid #d9d9d9; }
.pos-modal__title { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 20px; letter-spacing: -0.24px; line-height: 1.3; margin: 0; color: #1a1a1a; }
.pos-modal__subtitle { font-size: 13px; color: #737373; margin: 4px 0 0; font-variant-numeric: tabular-nums; }
.pos-modal__close { width: 32px; height: 32px; border-radius: 32px; background: #f2f2f2; border: 0; display: grid; place-items: center; cursor: pointer; color: #1a1a1a; flex-shrink: 0; transition: background-color .12s; }
.pos-modal__close:hover { background: #d9d9d9; }
.pos-modal__body { padding: 20px 24px; overflow-y: auto; }
.pos-modal__foot { padding: 16px 24px 20px; border-top: 1px solid #d9d9d9; display: flex; gap: 10px; }
.pos-modal__label { display: block; font-size: 12px; font-weight: 500; color: #737373; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 8px; }
.pos-modal__input { width: 100%; padding: 12px 16px; border: 1px solid #d9d9d9; border-radius: 4px; background: #ffffff; color: #1a1a1a; font: inherit; font-size: 16px; outline: none; transition: border-color .12s; font-variant-numeric: tabular-nums; }
.pos-modal__input:focus { border-color: #006aff; }
.pos-modal__input--big { font-family: 'Inter Tight', sans-serif; font-size: 24px; letter-spacing: -0.24px; text-align: right; }

.pos-specs { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.spec-btn { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; padding: 10px 12px; border: 1px solid #d9d9d9; background: #ffffff; border-radius: 4px; cursor: pointer; font: inherit; text-align: left; transition: all .12s; }
.spec-btn:hover { border-color: #b3b3b3; }
.spec-btn.is-selected { background: rgba(0, 106, 255, .06); border-color: #006aff; }
.spec-btn__name { font-size: 13px; font-weight: 500; color: #1a1a1a; }
.spec-btn.is-selected .spec-btn__name { color: #006aff; }
.spec-btn__price { font-size: 12px; color: #737373; font-variant-numeric: tabular-nums; }
.spec-btn.is-selected .spec-btn__price { color: #006aff; }

.pos-btn { flex: 1; padding: 12px 16px; border-radius: 4px; font-family: 'DM Sans', 'Inter', sans-serif; font-weight: 500; font-size: 15px; cursor: pointer; border: 1px solid transparent; transition: all .12s; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
.pos-btn--primary { background: #006aff; color: #ffffff; border-color: #006aff; }
.pos-btn--primary:hover:not(:disabled) { background: #0057d1; border-color: #0057d1; }
.pos-btn--primary:disabled { opacity: .45; cursor: not-allowed; }
.pos-btn--ghost { background: transparent; color: #006aff; border-color: #006aff; }
.pos-btn--ghost:hover { background: rgba(0, 106, 255, .06); }

.pos-change { display: flex; justify-content: space-between; align-items: center; padding: 14px 16px; background: #f2f2f2; border-radius: 4px; margin-top: 12px; }
.pos-change__label { font-size: 13px; color: #737373; }
.pos-change__amount { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 20px; letter-spacing: -0.24px; color: #12805c; font-variant-numeric: tabular-nums; }
.pos-change__amount.is-negative { color: #d92d20; }

.pos-card-load { text-align: center; padding: 24px 0; color: #737373; font-size: 13px; }
.pos-card-load__spinner { width: 40px; height: 40px; border: 3px solid #f2f2f2; border-top-color: #006aff; border-radius: 50%; margin: 0 auto 12px; animation: pos-spin 0.9s linear infinite; }
@keyframes pos-spin { to { transform: rotate(360deg); } }

.pos-grid-empty { grid-column: 1 / -1; padding: 60px 20px; text-align: center; color: #737373; }

@media (max-width: 1023px) {
    .sq-pos { grid-template-columns: 1fr; height: auto; padding: 16px; }
    .pos-grid { max-height: 60vh; }
    .pos-ticket { max-height: none; }
}
</style>

<!-- Pass PHP data to JavaScript -->
<script>
    const initialOnlineOrder = <?= json_encode($online_order_data ?? []) ?>;
    const onlineOrderId = <?= $online_order_id ?>;
</script>

<div class="sq-pos">

    <!-- LEFT: Product grid -->
    <section class="pos-left">
        
        <div class="pos-top-bar">
            <div class="pos-search">
                <i class="fas fa-search"></i>
                <input type="text" id="pos-search"
                       placeholder="Scan barcode or search product… (Press Enter to add)"
                       autocomplete="off"
                       onkeyup="filterProducts()"
                       onkeydown="handleBarcodeScan(event)">
            </div>
            <button type="button" class="pos-btn-hold" onclick="holdSale()" title="Hold current sale">
                <i class="fas fa-pause"></i> Hold
            </button>
            <button type="button" class="pos-btn-hold" onclick="resumeSale()" id="resume-btn" style="display: none;" title="Resume held sale">
                <i class="fas fa-play"></i> Resume
            </button>
            <button type="button" class="pos-btn-hold" onclick="toggleCFD()" id="cfd-toggle" title="Customer-facing display">
                <i class="fas fa-tv"></i> Customer Display
            </button>
        </div>

        <div class="pos-grid" id="product-grid">
            <?php foreach ($products as $product): ?>
                <button type="button" class="product-card"
                        data-name="<?= strtolower(htmlspecialchars($product['product_name'])) ?>"
                        data-barcode="<?= htmlspecialchars($product['id']) ?>"
                        onclick='handleProductClick(
                            <?= htmlspecialchars(json_encode($product), ENT_QUOTES, "UTF-8") ?>,
                            <?= htmlspecialchars(json_encode($variants_by_product[$product['id']] ?? []), ENT_QUOTES, "UTF-8") ?>
                        )'>
                    <div class="product-card__image">
                        <img src="../assets/images/products/<?= htmlspecialchars($product['image'] ?? 'default.png') ?>"
                             alt="<?= htmlspecialchars($product['product_name']) ?>">
                    </div>
                    <p class="product-card__name"><?= htmlspecialchars($product['product_name']) ?></p>
                    <div class="product-card__meta">
                        <span class="product-card__price">Ksh <?= number_format($product['selling_price'], 0) ?></span>
                        <span class="product-card__stock"><?= (int)$product['stock_quantity'] ?> left</span>
                    </div>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- RIGHT: Ticket -->
    <aside class="pos-ticket">
        <div class="pos-ticket-head">
            <h2 class="pos-ticket-title">Current sale</h2>
            <button type="button" class="pos-btn-clear" onclick="clearCart()">Clear cart</button>
        </div>

        <div class="pos-ticket-items">
            <div id="cart-items"></div>
            <div id="empty-cart-msg" class="pos-ticket-empty">
                <i class="fas fa-barcode"></i>
                Scan or click a product to start.
            </div>
        </div>

        <div class="pos-ticket-foot">
            
            <div class="pos-customer-row">
                <input type="text" id="customer-search" class="pos-input-small" placeholder="Attach Customer (Optional)..." list="customers-list">
                <datalist id="customers-list">
                    <!-- <option value="John Doe"> -->
                </datalist>
            </div>

            <div class="pos-discount-row">
                <span>Discount (Ksh)</span>
                <input type="number" id="discount-input" class="pos-discount-input" placeholder="0" min="0" oninput="updateCartUI()">
            </div>

            <div class="pos-subtotal-row">
                <span>Subtotal</span>
                <span id="cart-subtotal">Ksh 0</span>
            </div>

            <div class="pos-total">
                <span class="pos-total__label">Total</span>
                <span class="pos-total__amount" id="cart-total">Ksh 0</span>
            </div>

            <div class="pos-payments">
                <label class="pos-payment">
                    <input type="radio" name="payment" value="Cash" checked>
                    <span class="pos-payment__face">
                        <i class="fas fa-money-bill"></i>
                        Cash
                    </span>
                </label>
                <label class="pos-payment">
                    <input type="radio" name="payment" value="Mpesa">
                    <span class="pos-payment__face">
                        <i class="fas fa-mobile-alt"></i>
                        M-Pesa
                    </span>
                </label>
                <label class="pos-payment">
                    <input type="radio" name="payment" value="Card">
                    <span class="pos-payment__face">
                        <i class="fas fa-credit-card"></i>
                        Card
                    </span>
                </label>
            </div>

            <button type="button" onclick="processCheckout()" id="checkout-btn" disabled class="pos-checkout">
                <i class="fas fa-check-circle"></i>
                <span>Complete sale</span>
            </button>
        </div>
    </aside>
</div>

<!-- Customer-facing display -->
<div class="sq-cfd" id="sqCfd">
    <div class="sq-cfd-header">
        <span>Customer Display</span>
        <span id="sqCfdStatus" class="sq-badge sq-badge--neutral">OFF</span>
    </div>
    <div class="sq-cfd-body" id="sqCfdBody">
        <div style="text-align:center; color:var(--sq-slate); padding-top:24px;">Waiting for sale…</div>
    </div>
    <div class="sq-cfd-total" id="sqCfdTotal">Ksh 0</div>
    <div class="sq-cfd-prompt">Tap to pay</div>
</div>

<!-- SPECIFICATION MODAL -->
<div id="specModal" class="pos-modal">
    <div class="pos-modal__panel">
        <div class="pos-modal__head">
            <div>
                <h3 class="pos-modal__title" id="spec-modal-name">Product name</h3>
                <p class="pos-modal__subtitle" id="spec-modal-price">Select an option</p>
            </div>
            <button type="button" onclick="closeSpecModal()" class="pos-modal__close" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="pos-modal__body">
            <label class="pos-modal__label">Specification</label>
            <div class="pos-specs" id="spec-options-container"></div>
        </div>
        <div class="pos-modal__foot">
            <button type="button" onclick="confirmAddToCart()" id="spec-confirm-btn" class="pos-btn pos-btn--primary" disabled>
                Add to cart
            </button>
        </div>
    </div>
</div>

<!-- CASH PAYMENT MODAL -->
<div id="cashModal" class="pos-modal">
    <div class="pos-modal__panel">
        <div class="pos-modal__head">
            <div>
                <h3 class="pos-modal__title">Cash payment</h3>
                <p class="pos-modal__subtitle">Total: Ksh <span id="cash-modal-total">0</span></p>
            </div>
            <button type="button" onclick="closeCashModal()" class="pos-modal__close" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="pos-modal__body">
            <label class="pos-modal__label" for="cash-received">Cash received</label>
            <input type="number" id="cash-received" class="pos-modal__input pos-modal__input--big"
                   placeholder="0.00" inputmode="decimal" oninput="calculateChange()">
            <div class="pos-change">
                <span class="pos-change__label">Change due</span>
                <span class="pos-change__amount" id="change-due">Ksh 0</span>
            </div>
        </div>
        <div class="pos-modal__foot">
            <button type="button" onclick="closeCashModal()" class="pos-btn pos-btn--ghost">Cancel</button>
            <button type="button" onclick="completeCashSale()" id="confirm-cash-btn" class="pos-btn pos-btn--primary" disabled>Complete sale</button>
        </div>
    </div>
</div>

<!-- M-PESA / CARD MODAL -->
<div id="digitalModal" class="pos-modal">
    <div class="pos-modal__panel">
        <div class="pos-modal__head">
            <div>
                <h3 class="pos-modal__title" id="digital-modal-title">M-Pesa payment</h3>
                <p class="pos-modal__subtitle">Total: Ksh <span id="digital-modal-total">0</span></p>
            </div>
            <button type="button" onclick="closeDigitalModal()" class="pos-modal__close" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="pos-modal__body">
            <div id="mpesa-input-area">
                <label class="pos-modal__label" for="mpesa-phone">Customer phone number</label>
                <input type="tel" id="mpesa-phone" class="pos-modal__input" placeholder="07XX XXX XXX" inputmode="numeric">
            </div>
            <div id="card-input-area" style="display:none;">
                <div class="pos-card-load">
                    <div class="pos-card-load__spinner"></div>
                    Waiting for card terminal…
                </div>
            </div>
        </div>
        <div class="pos-modal__foot">
            <button type="button" onclick="closeDigitalModal()" class="pos-btn pos-btn--ghost">Cancel</button>
            <button type="button" id="stk-btn" class="pos-btn pos-btn--primary">Send STK push</button>
        </div>
    </div>
</div>

<script>
    let cart = [];
    let currentPaymentMethod = 'Cash';
    let saleTotal = 0;

    let currentProductForSpec = null;
    let currentVariants = [];
    let selectedVariantId = null;

    document.addEventListener('DOMContentLoaded', () => {
        if (localStorage.getItem('held_cart')) {
            document.getElementById('resume-btn').style.display = 'flex';
        }
    });

    function handleBarcodeScan(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            const searchTerm = event.target.value.trim();
            if (!searchTerm) return;

            const cards = document.querySelectorAll('.product-card');
            for (let card of cards) {
                if (card.getAttribute('data-barcode') === searchTerm || card.getAttribute('data-name') === searchTerm.toLowerCase()) {
                    card.click();
                    event.target.value = '';
                    filterProducts();
                    return;
                }
            }
            alert('Barcode not found: ' + searchTerm);
        }
    }

    function filterProducts() {
        const searchTerm = document.getElementById('pos-search').value.toLowerCase();
        document.querySelectorAll('.product-card').forEach(card => {
            const name = card.getAttribute('data-name');
            card.style.display = name.includes(searchTerm) ? '' : 'none';
        });
    }

    function handleProductClick(product, variants) {
        if (variants && variants.length > 0) {
            currentProductForSpec = product;
            currentVariants = variants;
            selectedVariantId = null;

            document.getElementById('spec-modal-name').innerText = product.product_name;
            document.getElementById('spec-modal-price').innerText = 'Select an option';

            const container = document.getElementById('spec-options-container');
            container.innerHTML = '';

            variants.forEach(variant => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'spec-btn';
                btn.innerHTML = `
                    <span class="spec-btn__name">${variant.spec_name}</span>
                    <span class="spec-btn__price">Ksh ${parseFloat(variant.selling_price).toLocaleString()}</span>
                `;

                btn.onclick = () => {
                    container.querySelectorAll('.spec-btn').forEach(b => b.classList.remove('is-selected'));
                    btn.classList.add('is-selected');

                    selectedVariantId = variant.id;
                    document.getElementById('spec-modal-price').innerText = `Ksh ${parseFloat(variant.selling_price).toLocaleString()}`;
                    document.getElementById('spec-confirm-btn').disabled = false;
                };
                container.appendChild(btn);
            });

            document.getElementById('spec-confirm-btn').disabled = true;
            document.getElementById('specModal').classList.add('is-open');
        } else {
            addToCart(product, 'Standard', product.selling_price, product.stock_quantity, null);
        }
    }

    function closeSpecModal() {
        document.getElementById('specModal').classList.remove('is-open');
        currentProductForSpec = null;
        selectedVariantId = null;
    }

    function confirmAddToCart() {
        if (currentProductForSpec && selectedVariantId) {
            const variant = currentVariants.find(v => v.id === selectedVariantId);
            addToCart(currentProductForSpec, variant.spec_name, variant.selling_price, variant.stock_quantity, variant.id);
            closeSpecModal();
        }
    }

    function addToCart(product, specName, price, maxStock, variantId) {
        let existingItem = cart.find(item => item.id === product.id && item.variant_id === variantId);

        if (existingItem) {
            if (existingItem.qty < maxStock) existingItem.qty += 1;
            else alert('Max stock reached for this specification!');
        } else {
            cart.push({
                id: product.id,
                variant_id: variantId,
                name: product.product_name,
                specs: specName,
                price: parseFloat(price),
                qty: 1,
                maxStock: parseInt(maxStock)
            });
        }
        updateCartUI();
    }

    function changeQty(id, variantId, newQty) {
        let item = cart.find(i => i.id === id && i.variant_id === variantId);
        if (item) {
            let val = parseInt(newQty);
            item.qty = isNaN(val) || val < 1 ? 1 : Math.min(val, item.maxStock);
        }
        updateCartUI();
    }

    function removeFromCart(id, variantId) {
        cart = cart.filter(item => !(item.id === id && item.variant_id === variantId));
        updateCartUI();
    }

    function clearCart() {
        if (cart.length === 0) return;
        if (confirm("Are you sure you want to clear the cart?")) {
            cart = [];
            document.getElementById('discount-input').value = '';
            updateCartUI();
        }
    }

    function holdSale() {
        if (cart.length === 0) return alert("Cart is empty.");
        localStorage.setItem('held_cart', JSON.stringify(cart));
        cart = [];
        updateCartUI();
        document.getElementById('resume-btn').style.display = 'flex';
        alert("Sale placed on hold.");
    }

    function resumeSale() {
        const held = localStorage.getItem('held_cart');
        if (held) {
            cart = JSON.parse(held);
            localStorage.removeItem('held_cart');
            document.getElementById('resume-btn').style.display = 'none';
            updateCartUI();
        }
    }

    function updateCartUI() {
        const cartContainer = document.getElementById('cart-items');
        const totalContainer = document.getElementById('cart-total');
        const subtotalContainer = document.getElementById('cart-subtotal');
        const checkoutBtn = document.getElementById('checkout-btn');
        const emptyMsg = document.getElementById('empty-cart-msg');

        cartContainer.innerHTML = '';
        let total = 0;
        let subtotal = 0;

        emptyMsg.style.display = cart.length === 0 ? 'block' : 'none';

        cart.forEach(item => {
            const itemTotal = item.price * item.qty;
            subtotal += itemTotal;

            const specBadge = item.specs !== 'Standard'
                ? `<span class="pos-line__spec">${item.specs}</span>`
                : '';

            cartContainer.innerHTML += `
                <div class="pos-line">
                    <div>
                        <p class="pos-line__name">${item.name}</p>
                        ${specBadge}
                        <div class="pos-line__price">Ksh ${item.price.toLocaleString()} each</div>
                    </div>
                    <div class="pos-line__right">
                        <span class="pos-line__total">Ksh ${itemTotal.toLocaleString()}</span>
                        <div class="pos-line__qty">
                            <button type="button" onclick="changeQty(${item.id}, ${item.variant_id}, ${item.qty - 1})" aria-label="Decrease">
                                <i class="fas fa-minus" style="font-size:10px"></i>
                            </button>
                            <input type="number" value="${item.qty}" min="1" max="${item.maxStock}"
                                   onchange="changeQty(${item.id}, ${item.variant_id}, this.value)">
                            <button type="button" onclick="changeQty(${item.id}, ${item.variant_id}, ${item.qty + 1})" aria-label="Increase">
                                <i class="fas fa-plus" style="font-size:10px"></i>
                            </button>
                        </div>
                        <button type="button" class="pos-line__remove" onclick="removeFromCart(${item.id}, ${item.variant_id})">Remove</button>
                    </div>
                </div>
            `;
        });

        const discountVal = parseFloat(document.getElementById('discount-input').value) || 0;
        total = Math.max(0, subtotal - discountVal); 

        subtotalContainer.innerText = `Ksh ${subtotal.toLocaleString()}`;
        totalContainer.innerText = `Ksh ${total.toLocaleString()}`;

        updateCFD();

        if (cart.length === 0) {
            checkoutBtn.disabled = true;
            checkoutBtn.innerHTML = '<i class="fas fa-check-circle"></i> <span>Complete sale</span>';
        } else {
            checkoutBtn.disabled = false;
            checkoutBtn.innerHTML = `<i class="fas fa-check-circle"></i> <span>Pay Ksh ${total.toLocaleString()}</span>`;
        }
    }

    document.querySelectorAll('input[name="payment"]').forEach(radio => {
        radio.addEventListener('change', (e) => {
            currentPaymentMethod = e.target.value;
        });
    });

    function processCheckout() {
        if (cart.length === 0) return alert('Cart is empty!');

        saleTotal = parseFloat(document.getElementById('cart-total').innerText.replace(/[^0-9.-]+/g, ''));
        const actionBtn = document.getElementById('stk-btn');

        if (currentPaymentMethod === 'Cash') {
            document.getElementById('cash-modal-total').innerText = saleTotal.toLocaleString();
            document.getElementById('cashModal').classList.add('is-open');
            document.getElementById('cash-received').value = '';
            document.getElementById('change-due').innerText = 'Ksh 0';
            document.getElementById('change-due').classList.remove('is-negative');
            document.getElementById('confirm-cash-btn').disabled = true;
            setTimeout(() => document.getElementById('cash-received').focus(), 50);
        } else if (currentPaymentMethod === 'Mpesa') {
            document.getElementById('digital-modal-title').innerText = 'M-Pesa payment';
            document.getElementById('digital-modal-total').innerText = saleTotal.toLocaleString();
            document.getElementById('mpesa-input-area').style.display = 'block';
            document.getElementById('card-input-area').style.display = 'none';
            
            // Reset button to STK push mode
            actionBtn.style.display = 'block';
            actionBtn.innerHTML = 'Send STK push';
            actionBtn.disabled = false;
            actionBtn.onclick = triggerStkPush;

            document.getElementById('digitalModal').classList.add('is-open');
            setTimeout(() => document.getElementById('mpesa-phone').focus(), 50);
        } else if (currentPaymentMethod === 'Card') {
            document.getElementById('digital-modal-title').innerText = 'Card payment';
            document.getElementById('digital-modal-total').innerText = saleTotal.toLocaleString();
            document.getElementById('mpesa-input-area').style.display = 'none';
            document.getElementById('card-input-area').style.display = 'block';
            
            // FIXED: Change the button to let the cashier manually confirm the card payment
            actionBtn.style.display = 'block';
            actionBtn.innerHTML = 'Confirm Card Paid';
            actionBtn.disabled = false;
            actionBtn.onclick = function() {
                closeDigitalModal();
                completeSale('Card');
            };

            document.getElementById('digitalModal').classList.add('is-open');
        }
    }
      
    

    function calculateChange() {
        const received = parseFloat(document.getElementById('cash-received').value) || 0;
        const change = received - saleTotal;
        const changeEl = document.getElementById('change-due');

        changeEl.innerText = change >= 0 ? 'Ksh ' + change.toLocaleString() : 'Insufficient';
        changeEl.classList.toggle('is-negative', change < 0);
        document.getElementById('confirm-cash-btn').disabled = change < 0;
    }

    function closeCashModal() {
        document.getElementById('cashModal').classList.remove('is-open');
    }

    function completeCashSale() {
        closeCashModal();
        completeSale('Cash');
    }

    function triggerStkPush() {
        const phone = document.getElementById('mpesa-phone').value;
        if (phone.length < 10) return alert('Enter a valid M-Pesa phone number (e.g. 07XXXXXXXX)');

        const btn = document.getElementById('stk-btn');
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending…';
        btn.disabled = true;

        fetch('../mpesa_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ phone: phone, amount: saleTotal })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('STK push sent to ' + phone + '.\n\nAsk the customer to enter their PIN.');
                closeDigitalModal();
                completeSale('Mpesa');
            } else {
                alert('M-Pesa error: ' + data.message);
                btn.innerHTML = 'Send STK push';
                btn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Network error. Could not reach the M-Pesa API.');
            btn.innerHTML = 'Send STK push';
            btn.disabled = false;
        });
    }

    function closeDigitalModal() {
        document.getElementById('digitalModal').classList.remove('is-open');
            const actionBtn =  document.getElementById('stk-btn');  action.innerHTML = 'Send STK push';
          actionBtn.disabled = false;
          actionBtn.onclick = triggerStkPush;
       
    }

    function completeSale(method) {
        const btn = document.getElementById('checkout-btn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Finalizing…</span>';

        const discount = parseFloat(document.getElementById('discount-input').value) || 0;
        const customer = document.getElementById('customer-search').value;

        fetch('../actions/sale_process.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                cart: cart,
                payment_method: method,
                mpesa_phone: method === 'Mpesa' ? document.getElementById('mpesa-phone').value : null,
                discount: discount,          
                customer_name: customer      
            })
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (e) {
                // Bulletproof JSON parser: Strips out any hidden PHP characters
                const start = text.indexOf('{');
                const end = text.lastIndexOf('}');
                if (start !== -1 && end !== -1) {
                    try {
                        return JSON.parse(text.substring(start, end + 1));
                    } catch (err) {
                        throw new Error("Failed to parse server response: " + text);
                    }
                }
                throw new Error("Server returned invalid data: " + text);
            }
        })
        .then(data => {
            if (data.success) {
                // 1. Clear cart & localStorage to ensure a fresh start
                cart = [];
                localStorage.removeItem('held_cart');
                document.getElementById('discount-input').value = '';
                document.getElementById('customer-search').value = '';
                
                // 2. Redirect to receipt (This triggers the print window)
                if (typeof onlineOrderId !== 'undefined' && onlineOrderId > 0) {
                    fetch('../actions/mark_order_collected.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ order_id: onlineOrderId })
                    })
                    .then(() => {
                        window.location.href = `pos_receipt.php?receipt=${data.receipt_no}`;
                    });
                } else {
                    window.location.href = `pos_receipt.php?receipt=${data.receipt_no}`;
                }
            } else {
                alert('System Error: ' + data.error);
                btn.disabled = false;
                updateCartUI();
            }
        })
        .catch(error => {
            alert('CRITICAL ERROR:\n\n' + error.message);
            btn.disabled = false;
            updateCartUI();
        });
    }

    if (initialOnlineOrder && initialOnlineOrder.length > 0) {
        initialOnlineOrder.forEach(item => {
            let existingItem = cart.find(i => i.id === item.product_id);
            if (existingItem) {
                existingItem.qty += parseInt(item.quantity);
            } else {
                cart.push({
                    id: item.product_id,
                    name: item.product_name,
                    specs: 'Standard',
                    price: parseFloat(item.selling_price),
                    qty: parseInt(item.quantity),
                    maxStock: parseInt(item.stock_quantity),
                    variant_id: null
                });
            }
        });
        updateCartUI();
        alert('Online order loaded into POS. Please select payment method.');
    } else {
        updateCartUI();
    }

    function updateCFD() {
        var panel = document.getElementById("sqCfd");
        var statusEl = document.getElementById("sqCfdStatus");
        var bodyEl = document.getElementById("sqCfdBody");
        var totalEl = document.getElementById("sqCfdTotal");
        var toggle = document.getElementById("cfd-toggle");
        if (!panel) { return; }
        var total = 0;
        for (var k = 0; k < cart.length; k++) { total += cart[k].price * cart[k].qty; }
        if (cart.length === 0) {
            bodyEl.innerHTML = "<div style='text-align:center;color:var(--sq-slate);padding-top:24px;'>Waiting for sale...</div>";
            totalEl.innerText = "Ksh 0";
        } else {
            var rows = "";
            for (var k = 0; k < cart.length; k++) {
                var i = cart[k];
                var spec = i.specs !== "Standard" ? " <span style='font-size:11px;color:var(--sq-slate);'>(" + i.specs + ")</span>" : "";
                rows += "<div style='display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px solid var(--sq-platinum-soft);font-size:13px;'><span>" + i.name + spec + "</span><span>Ksh " + (i.price*i.qty).toLocaleString() + "</span></div>";
            }
            bodyEl.innerHTML = rows + "<div style='padding-top:8px;font-weight:600;font-size:14px;border-top:1px solid var(--sq-platinum);margin-top:8px;padding-top:8px;'>Total: Ksh " + total.toLocaleString() + "</div>";
            totalEl.innerText = "Ksh " + total.toLocaleString();
        }
        var on = panel.classList.contains("is-open");
        statusEl.innerText = on ? "LIVE" : "OFF";
        statusEl.className = "sq-badge sq-badge--" + (on ? "success" : "neutral");
        if (toggle) { toggle.classList.toggle("sq-btn--primary", on); }
    }
    function toggleCFD() {
        var panel = document.getElementById("sqCfd");
        var toggle = document.getElementById("cfd-toggle");
        if (!panel) { return; }
        panel.classList.toggle("is-open");
        var on = panel.classList.contains("is-open");
        document.getElementById("sqCfdStatus").innerText = on ? "LIVE" : "OFF";
        document.getElementById("sqCfdStatus").className = "sq-badge sq-badge--" + (on ? "success" : "neutral");
        if (toggle) { toggle.classList.toggle("sq-btn--primary", on); }
        updateCFD();
    }
</script>

<?php require_once '../includes/footer.php'; ?>