<?php
// actions/generate_description.php
header('Content-Type: application/json');

// Get the JSON data sent from the fetch() call
$data = json_decode(file_get_contents('php://input'), true);
$product_name = isset($data['product_name']) ? trim($data['product_name']) : '';

if (empty($product_name)) {
    echo json_encode(['success' => false, 'error' => 'Product name is required.']);
    exit;
}

$name_lower = strtolower($product_name);
$description = "";

if (strpos($name_lower, 'iphone') !== false || strpos($name_lower, 'samsung') !== false || strpos($name_lower, 'phone') !== false) {
    $description = "The $product_name is built for users who demand the best. Its expansive Super Retina display features a high refresh rate for smooth scrolling and an Always-On display. Inside is a powerful processor paired with an advanced Pro camera system, making the $product_name a serious tool for photography, gaming and demanding mobile workflows.\n\nKey Features:\n• Premium display with high peak brightness\n• Advanced multi-lens camera system\n• All-day battery life with fast charging\n• eSIM and 5G connectivity\n• IP68 water and dust resistance";
} elseif (strpos($name_lower, 'mac') !== false || strpos($name_lower, 'book') !== false || strpos($name_lower, 'laptop') !== false) {
    $description = "The $product_name delivers incredible performance and amazing battery life. With a stunning Liquid Retina display and a sleek, durable design, it’s built for everything from everyday tasks to intensive creative workflows. The advanced thermal system ensures it stays cool under pressure.\n\nKey Features:\n• Ultra-fast processor and graphics\n• Stunning high-resolution display\n• Up to 18 hours of battery life\n• MagSafe charging and Thunderbolt ports\n• Backlit Magic Keyboard with Touch ID";
} else {
    $description = "Elevate your setup with the $product_name. Engineered for premium performance, unmatched reliability, and a sleek design, this is a must-have item. Perfect for both casual users and professionals, the $product_name seamlessly integrates into your daily life, offering top-tier features that deliver exceptional value.\n\nKey Features:\n• Premium build quality\n• High-performance output\n• Sleek and modern design\n• Reliable daily operation";
}

// Simulate network delay so the loading spinner shows
sleep(1);

echo json_encode([
    'success' => true,
    'description' => $description
]);
exit;
?>