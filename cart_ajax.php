<?php
// cart_ajax.php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'config/database.php';

header('Content-Type: application/json');

// If cart doesn't exist, create it
if (!isset($_SESSION['cart'])) { 
    $_SESSION['cart'] = []; 
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. ADD ITEM
    if (isset($_POST['action']) && $_POST['action'] === 'add_ajax') {
        $id = (int)$_POST['product_id'];
        $qty = (int)$_POST['quantity'];
        $spec = isset($_POST['spec']) ? trim($_POST['spec']) : 'Standard';
        $custom_price = isset($_POST['custom_price']) ? (float)$_POST['custom_price'] : 0;

        // Fetch product name from DB to save in session
        $stmt = $pdo->prepare("SELECT product_name, selling_price FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($product) {
            // Determine the final price (use custom if provided, else fallback to base)
            $final_price = ($custom_price > 0) ? $custom_price : $product['selling_price'];
            $subtotal = $final_price * $qty;
            
            $cart_key = $id . '_' . md5($spec);

            if (isset($_SESSION['cart'][$cart_key])) {
                // If item already in cart, increase quantity and update subtotal
                $_SESSION['cart'][$cart_key]['qty'] += $qty;
                $_SESSION['cart'][$cart_key]['subtotal'] = $_SESSION['cart'][$cart_key]['price'] * $_SESSION['cart'][$cart_key]['qty'];
            } else {
                // Save ALL details to the session so checkout.php can read them
                $_SESSION['cart'][$cart_key] = [
                    'id' => $id,
                    'name' => $product['product_name'], // Saving name!
                    'qty' => $qty,
                    'spec' => $spec,
                    'price' => $final_price,
                    'subtotal' => $subtotal             // Saving subtotal!
                ];
            }
        }
    }

    // 2. REMOVE ITEM
    if (isset($_POST['action']) && $_POST['action'] === 'remove_ajax') {
        $key = $_POST['cart_key'];
        if (isset($_SESSION['cart'][$key])) {
            unset($_SESSION['cart'][$key]);
        }
    }

    // 3. BUILD RESPONSE (For the Sidebar Cart UI)
    $cart_items = [];
    $total_price = 0;
    $total_count = 0;

    foreach ($_SESSION['cart'] as $key => $item) {
        // No need to query the database again! We saved everything in the session.
        $total_price += $item['subtotal'];
        $total_count += $item['qty'];

        $cart_items[] = [
            'key' => $key,
            'name' => $item['name'],
            'price' => (float)$item['price'],
            'qty' => $item['qty'],
            'spec' => $item['spec'],
            'subtotal' => (float)$item['subtotal']
        ];
    }

    echo json_encode([
        'success' => true, 
        'cart' => $cart_items, 
        'count' => $total_count,
        'total_price' => (float)$total_price 
    ]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid request']);
exit;
?>