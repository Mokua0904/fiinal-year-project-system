<?php
// eckose_pos/pages/pos_cart_ajax.php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['pos_cart'])) {
    $_SESSION['pos_cart'] = [];
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

// 1. ADD TO CART
if ($action === 'add') {
    $id = (int)$_POST['product_id'];
    $qty = (int)$_POST['qty'];
    $spec = trim($_POST['spec']);
    $price = (float)$_POST['price'];
    $name = $_POST['name'];

    // Unique key for the cart (same product with DIFFERENT spec = different cart item)
    $cart_key = $id . '_' . md5($spec);

    if (isset($_SESSION['pos_cart'][$cart_key])) {
        $_SESSION['pos_cart'][$cart_key]['qty'] += $qty;
        $_SESSION['pos_cart'][$cart_key]['subtotal'] = $_SESSION['pos_cart'][$cart_key]['qty'] * $_SESSION['pos_cart'][$cart_key]['price'];
    } else {
        $_SESSION['pos_cart'][$cart_key] = [
            'id' => $id,
            'name' => $name,
            'spec' => $spec,
            'price' => $price,
            'qty' => $qty,
            'subtotal' => $price * $qty
        ];
    }
}

// 2. REMOVE FROM CART
if ($action === 'remove') {
    $key = $_POST['cart_key'];
    if (isset($_SESSION['pos_cart'][$key])) {
        unset($_SESSION['pos_cart'][$key]);
    }
}

// 3. UPDATE SPEC IN CART (From the dropdown)
if ($action === 'update_spec') {
    $old_key = $_POST['cart_key'];
    $new_spec = trim($_POST['new_spec']);
    
    if (isset($_SESSION['pos_cart'][$old_key])) {
        $item = $_SESSION['pos_cart'][$old_key];
        unset($_SESSION['pos_cart'][$old_key]); // Remove old key
        
        $new_key = $item['id'] . '_' . md5($new_spec);
        $item['spec'] = $new_spec;
        
        // If the new key already exists, just add the quantity
        if (isset($_SESSION['pos_cart'][$new_key])) {
            $_SESSION['pos_cart'][$new_key]['qty'] += $item['qty'];
            $_SESSION['pos_cart'][$new_key]['subtotal'] = $_SESSION['pos_cart'][$new_key]['qty'] * $_SESSION['pos_cart'][$new_key]['price'];
        } else {
            $_SESSION['pos_cart'][$new_key] = $item;
        }
    }
}

// 4. CLEAR CART AFTER SUCCESSFUL SALE
if ($action === 'clear') {
    $_SESSION['pos_cart'] = [];
}

// Build response
$cart_items = [];
$total = 0;
foreach ($_SESSION['pos_cart'] as $key => $item) {
    $cart_items[] = [
        'key' => $key,
        'id' => $item['id'],
        'name' => $item['name'],
        'spec' => $item['spec'],
        'price' => (float)$item['price'],
        'qty' => $item['qty'],
        'subtotal' => (float)$item['subtotal']
    ];
    $total += $item['subtotal'];
}

echo json_encode([
    'success' => true,
    'cart' => $cart_items,
    'total' => $total
]);
exit;
?>