<?php
// eckose_pos/actions/po_action.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../config/database.php';

// 1. Login Check
if (!isset($_SESSION['user_id'])) {
    die("<h2>Security Error: You are not logged in.</h2><p>Please go back and log in again.</p>");
}

// 2. Role Check (Admin only)
if (($_SESSION['role'] ?? '') !== 'Admin') {
    die("<h2>Permission Denied: You are not an Admin.</h2><p>Your current role is: " . htmlspecialchars($_SESSION['role'] ?? 'None') . "</p>");
}

// 3. Request Method Check
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("<h2>Error: Invalid request.</h2><p>You must submit the form via POST.</p>");
}

$action  = $_POST['action']  ?? '';
$user_id = $_SESSION['user_id'];

// ---- CREATE PURCHASE ORDER FROM SELECTED ALERT ITEMS ----
if ($action === 'create_from_alerts') {
    $product_ids = $_POST['product_ids'] ?? [];   // array of ints
    $quantities  = $_POST['quantities']  ?? [];   // keyed by product_id
    $supplier_id = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $notes       = trim($_POST['notes'] ?? '');

    // Filter to only valid product IDs with positive quantity
    $lines = [];
    foreach ($product_ids as $pid) {
        $pid = (int)$pid;
        $qty = isset($quantities[$pid]) ? (int)$quantities[$pid] : 0;
        if ($pid > 0 && $qty > 0) {
            $lines[$pid] = $qty;
        }
    }

    if (empty($lines)) {
        die("<h2>Form Error: No items selected.</h2><p>The system did not receive any product IDs or quantities. Please make sure you ticked the checkbox.</p>");
    }

    try {
        $pdo->beginTransaction();

        // Generate PO Number
        $po_number = 'PO-' . date('Ymd-His') . '-' . strtoupper(substr(uniqid(), -4));

        // Insert PO Header
        $ins = $pdo->prepare(
            "INSERT INTO purchase_orders (po_number, supplier_id, status, notes, created_by)
             VALUES (?, ?, 'draft', ?, ?)"
        );
        $ins->execute([$po_number, $supplier_id, $notes ?: null, $user_id]);
        $po_id = (int)$pdo->lastInsertId();

        // Insert PO Items
        $ins_item = $pdo->prepare(
            "INSERT INTO purchase_order_items (po_id, product_id, quantity, unit_cost)
             VALUES (?, ?, ?, ?)"
        );
        $get_cost = $pdo->prepare("SELECT cost_price FROM products WHERE id = ?");

        foreach ($lines as $pid => $qty) {
            $get_cost->execute([$pid]);
            $cost = (float)($get_cost->fetchColumn() ?: 0);
            $ins_item->execute([$po_id, $pid, $qty, $cost]);
        }

        $pdo->commit();
        
        // Success! Go to the purchase orders page
        header("Location: ../pages/purchase_orders.php?msg=" . urlencode("Purchase order {$po_number} created."));
        exit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        
        // THIS WILL SHOW THE EXACT DATABASE ERROR
        die("<h2>Database Error!</h2><p><strong>Error Message:</strong> " . $e->getMessage() . "</p><p>Check your database columns in phpMyAdmin.</p>");
    }
}

// ---- RECEIVE PURCHASE ORDER (increments stock) ----
if ($action === 'receive') {
    $po_id = (int)($_POST['po_id'] ?? 0);
    if ($po_id <= 0) {
        die("<h2>Error: Invalid PO ID.</h2>");
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT status FROM purchase_orders WHERE id = ? FOR UPDATE");
        $stmt->execute([$po_id]);
        $po = $stmt->fetch();

        if (!$po) throw new RuntimeException('Purchase order not found.');
        if ($po['status'] === 'received') throw new RuntimeException('This PO has already been received.');
        if ($po['status'] === 'cancelled') throw new RuntimeException('Cannot receive a cancelled PO.');

        $stmt = $pdo->prepare("SELECT product_id, quantity FROM purchase_order_items WHERE po_id = ?");
        $stmt->execute([$po_id]);
        $items = $stmt->fetchAll();

        if (empty($items)) throw new RuntimeException('Purchase order has no items.');

        $inc = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
        foreach ($items as $it) {
            $inc->execute([(int)$it['quantity'], (int)$it['product_id']]);
        }

        $pdo->prepare("UPDATE purchase_orders SET status = 'received', received_at = NOW() WHERE id = ?")
            ->execute([$po_id]);

        $pdo->commit();
        header("Location: ../pages/purchase_orders.php?msg=" . urlencode('Purchase order received — stock updated.'));
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        die("<h2>Receive Error!</h2><p>" . $e->getMessage() . "</p>");
    }
}

// ---- CANCEL PURCHASE ORDER ----
if ($action === 'cancel') {
    $po_id = (int)($_POST['po_id'] ?? 0);
    try {
        $pdo->prepare("UPDATE purchase_orders SET status = 'cancelled' WHERE id = ? AND status = 'draft'")
            ->execute([$po_id]);
        header("Location: ../pages/purchase_orders.php?msg=" . urlencode('Purchase order cancelled.'));
        exit();
    } catch (Throwable $e) {
        die("<h2>Cancel Error!</h2><p>" . $e->getMessage() . "</p>");
    }
}

// Fallback
die("<h2>Unknown Action</h2><p>The system didn't know what to do with this request.</p>");