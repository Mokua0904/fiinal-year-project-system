<?php
// eckose_pos/actions/orders_action.php
session_start();
require_once '../config/database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'place_online_order') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $total = (float)$_POST['total'];
    
    // Get the payment method sent from the frontend (defaults to M-Pesa)
    $payment_method = isset($_POST['payment_method']) ? $_POST['payment_method'] : 'M-Pesa';
    $display_payment = ($payment_method === 'card') ? 'Card' : 'M-Pesa';

    // Generate the Receipt Number (e.g., ECK-8X9B2A)
    $receipt_no = "ECK-" . strtoupper(substr(md5(uniqid()), 0, 6));

    try {
        // 1. Insert into the 'orders' table
        // ADDED: payment_method column
        $stmt = $pdo->prepare("INSERT INTO orders (receipt_no, customer_name, customer_phone, total_amount, payment_method, order_status) VALUES (?, ?, ?, ?, ?, 'Pending')");
        $stmt->execute([$receipt_no, $name, $phone, $total, $display_payment]);
        $order_id = $pdo->lastInsertId();

        // 2. Insert items into 'order_items'
        if (isset($_SESSION['cart'])) {
            foreach ($_SESSION['cart'] as $item) {
                
                // Use the price from the session (fixes the custom_price warning)
                $price = isset($item['price']) ? (float)$item['price'] : 0;
                $qty = (int)$item['qty'];
                $spec = isset($item['spec']) ? $item['spec'] : 'Standard';

                // ADDED: spec column so it prints on the receipt
                $i_stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, spec, quantity, price) VALUES (?, ?, ?, ?, ?)");
                $i_stmt->execute([$order_id, $item['id'], $spec, $qty, $price]);
            }
        }

        echo json_encode(['success' => true, 'order_id' => $order_id]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Database Error: ' . $e->getMessage()]);
    }
}
?>