<?php
// eckose_pos/mpesa_api.php

// Turn on ALL errors for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Load environment variables from .env file
$env = parse_ini_file(__DIR__ . '/.env');

$consumerKey = $env['MPESA_CONSUMER_KEY'] ?? 'YOUR_CONSUMER_KEY_HERE';
$consumerSecret = $env['MPESA_CONSUMER_SECRET'] ?? 'YOUR_CONSUMER_SECRET_HERE';
$passkey = $env['MPESA_PASSKEY'] ?? 'YOUR_PASSKEY_HERE';

// Force the output to be JSON
header('Content-Type: application/json');

// 1. Check if cURL is enabled
if (!function_exists('curl_init')) {
    echo json_encode(['success' => false, 'message' => 'FATAL: cURL is not enabled in your PHP.ini']);
    exit;
}

// 2. Get the data from JavaScript
$input = json_decode(file_get_contents('php://input'), true);
$phone = $input['phone'] ?? '';
$amount = $input['amount'] ?? 1; // Default to 1 for testing
$order_id = $input['order_id'] ?? 'UNKNOWN';

if (empty($phone)) {
    echo json_encode(['success' => false, 'message' => 'Error: No phone number received.']);
    exit;
}

// 3. Safaricom Sandbox Settings
$shortcode = '174379'; 

// Format phone (0700... -> 254700...)
$phone = preg_replace('/^0/', '254', $phone);

// 4. Try to get Access Token
$url = 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';
$curl = curl_init();
curl_setopt($curl, CURLOPT_URL, $url);
curl_setopt($curl, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . base64_encode($consumerKey . ':' . $consumerSecret)]);
curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);

$result = curl_exec($curl);

if ($result === false) {
    echo json_encode(['success' => false, 'message' => 'cURL Error (Token): ' . curl_error($curl)]);
    curl_close($curl);
    exit;
}
curl_close($curl);

$response = json_decode($result);

if (!isset($response->access_token)) {
    echo json_encode([
        'success' => false, 
        'message' => 'Safaricom rejected credentials. Check your .env keys.',
        'safaricom_response' => $response
    ]);
    exit;
}

$accessToken = $response->access_token;

// 5. Prepare STK Push
$timestamp = date('YmdHis');
$password = base64_encode($shortcode . $passkey . $timestamp);

// 🛠️ YOUR NGROK URL IS ADDED HERE
$callbackUrl = 'https://anthem-muscular-wok.ngrok-free.dev/mpesa_callback.php'; 

$stkUrl = 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest';
$curl = curl_init();
curl_setopt($curl, CURLOPT_URL, $stkUrl);
curl_setopt($curl, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'Content-Type: application/json'
]);

$curl_post_data = [
    'BusinessShortCode' => $shortcode,
    'Password' => $password,
    'Timestamp' => $timestamp,
    'TransactionType' => 'CustomerPayBillOnline',
    'Amount' => 1, // Hardcoded 1 for Sandbox testing
    'PartyA' => $phone,
    'PartyB' => $shortcode,
    'PhoneNumber' => $phone,
    'CallBackURL' => $callbackUrl,
    'AccountReference' => 'Order_' . $order_id,
    'TransactionDesc' => 'Payment for Eckose Order'
];

curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curl, CURLOPT_POST, true);
curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($curl_post_data));
curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);

$result = curl_exec($curl);

if ($result === false) {
    echo json_encode(['success' => false, 'message' => 'cURL Error (STK Push): ' . curl_error($curl)]);
    curl_close($curl);
    exit;
}
curl_close($curl);

$stkResponse = json_decode($result);

// 6. Final Output to Frontend
if (isset($stkResponse->ResponseCode) && $stkResponse->ResponseCode === '0') {
    echo json_encode([
        'success' => true, 
        'message' => 'STK Push sent successfully',
        'checkout_request_id' => $stkResponse->CheckoutRequestID
    ]);
} else {
    echo json_encode([
        'success' => false, 
        'message' => 'Safaricom STK push failed',
        'safaricom_response' => $stkResponse
    ]);
}
?>