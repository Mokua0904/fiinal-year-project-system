<?php
// eckose_pos/mpesa_callback.php
require_once 'config/database.php'; // Adjust path if needed

// Read the JSON data sent by Safaricom
$callbackJSONData = file_get_contents('php://input');
$callbackData = json_decode($callbackJSONData, true);

// Save the raw data to a log file so you can debug it
file_put_contents('mpesa_log.txt', $callbackJSONData . PHP_EOL, FILE_APPEND);

$resultCode = $callbackData['Body']['stkCallback']['ResultCode'] ?? null;
$checkoutRequestID = $callbackData['Body']['stkCallback']['CheckoutRequestID'] ?? '';

if ($resultCode === 0) {
    // Payment was successful
    $amount = $callbackData['Body']['stkCallback']['CallbackMetadata']['Item'][0]['Value'] ?? 0;
    $mpesaReceiptNumber = $callbackData['Body']['stkCallback']['CallbackMetadata']['Item'][1]['Value'] ?? '';
    $phoneNumber = $callbackData['Body']['stkCallback']['CallbackMetadata']['Item'][4]['Value'] ?? '';

    // Update your database to mark the order as paid
    // (Make sure your table has a 'payment_status' or 'status' column)
    $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'paid', mpesa_receipt = ? WHERE phone = ? AND payment_status = 'pending'");
    $stmt->execute([$mpesaReceiptNumber, $phoneNumber]);
}

// Safaricom expects a 200 OK response with this JSON to stop retrying
header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
?>