<?php
// eckose_pos/actions/sale_process.php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'User not logged in']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || empty($data['cart'])) {
    echo json_encode(['success' => false, 'error' => 'Cart is empty']);
    exit;
}

$user_id         = $_SESSION['user_id'];
$branch_id       = $_SESSION['branch_id'] ?? 1;
$payment_method  = $data['payment_method'] ?? 'Cash';
$phone           = $data['mpesa_phone'] ?? null;
$discount_amount = (float)($data['discount'] ?? 0.00); 
$customer_name   = $data['customer_name'] ?? null;     

// Active shift
$stmt = $pdo->prepare("SELECT id FROM shifts WHERE user_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
$stmt->execute([$user_id]);
$shift = $stmt->fetch();
$shift_id = $shift ? $shift['id'] : null;

$receipt_no = "POS-" . strtoupper(uniqid());

$subtotal = 0;
foreach ($data['cart'] as $item) {
    $subtotal += ($item['price'] * $item['qty']);
}
$total_amount = max(0, $subtotal - $discount_amount); 

try {
    $pdo->beginTransaction();

    // Dynamically build the query based on what columns exist in your table
    $columns = ['receipt_no', 'user_id', 'shift_id', 'branch_id', 'total_amount', 'payment_method'];
    $values = [$receipt_no, $user_id, $shift_id, $branch_id, $total_amount, $payment_method];
    
    $colCheck = $pdo->query("SHOW COLUMNS FROM sales");
    $existingCols = $colCheck->fetchAll(PDO::FETCH_COLUMN);

    if (in_array('cashier_id', $existingCols)) {
        $columns[] = 'cashier_id';
        $values[] = $user_id; 
    }
    if (in_array('discount_amount', $existingCols)) {
        $columns[] = 'discount_amount';
        $values[] = $discount_amount;
    }
    if (in_array('customer_phone', $existingCols)) {
        $columns[] = 'customer_phone';
        $values[] = $phone;
    }
    if (in_array('customer_name', $existingCols) && $customer_name !== null) {
        $columns[] = 'customer_name';
        $values[] = $customer_name;
    }

    $sql = "INSERT INTO sales (" . implode(', ', $columns) . ") VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ")";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    
    $sale_id = $pdo->lastInsertId();

    // Prepare statements for item insertion, stock deduction, and movement log
    $ins_item = $pdo->prepare(
        "INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, subtotal, selected_spec)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    
    $dec_stock = $pdo->prepare(
        "UPDATE products SET stock_quantity = stock_quantity - ?
         WHERE id = ? AND stock_quantity >= ?"
    );

    // NEW: Prepare the anti-theft inventory log
    $ins_movement = $pdo->prepare(
        "INSERT INTO stock_movements (product_id, user_id, movement_type, quantity_changed, reference_id, notes)
         VALUES (?, ?, 'sale', ?, ?, 'Deducted via POS')"
    );

    foreach ($data['cart'] as $item) {
        $product_id    = (int)$item['id'];
        $qty           = (int)$item['qty'];
        $price         = (float)$item['price'];
        $line_subtotal = $price * $qty;
        $selected_spec = $item['specs'] ?? 'Standard';

        $ins_item->execute([$sale_id, $product_id, $qty, $price, $line_subtotal, $selected_spec]);

        $dec_stock->execute([$qty, $product_id, $qty]);
        if ($dec_stock->rowCount() === 0) {
            throw new RuntimeException("Insufficient stock for product ID #{$product_id}.");
        }

        // NEW: Log the stock movement
        // We pass -$qty so the movement log shows a negative number (e.g., -1)
        $ins_movement->execute([$product_id, $user_id, -$qty, $sale_id]);
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'receipt_no' => $receipt_no]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}