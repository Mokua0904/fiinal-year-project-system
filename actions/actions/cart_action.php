<?php
session_start();
require_once 'config/database.php';

// Only POST requests accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

$action = $_POST['action'] ?? '';
$cart_key = trim((string)($_POST['cart_key'] ?? ''));
$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

// Ensure cart exists
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Resolve the actual session cart key.
 * - New form sends cart_key directly.
 * - Legacy form sends product_id; find any key starting with "{id}_" or equal to "{id}".
 */
function resolve_cart_key(array $cart, string $providedKey, int $productId): ?string
{
    if ($providedKey !== '' && isset($cart[$providedKey])) {
        return $providedKey;
    }
    if ($productId > 0) {
        if (isset($cart[(string)$productId]) || isset($cart[$productId])) {
            return (string)$productId;
        }
        foreach (array_keys($cart) as $key) {
            if (strpos((string)$key, $productId . '_') === 0) {
                return (string)$key;
            }
        }
    }
    return null;
}

$resolvedKey = resolve_cart_key($_SESSION['cart'], $cart_key, $product_id);

if ($resolvedKey === null) {
    // Nothing to do — bounce back
    header('Location: cart.php');
    exit;
}

try {
    if ($action === 'update') {

        $quantity = max(1, min(999, $quantity)); // clamp 1..999

        // Respect stock if available
        $parts      = explode('_', $resolvedKey);
        $lookupId   = (int)($parts[0] ?? 0);
        if ($lookupId > 0) {
            $stmt = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
            $stmt->execute([$lookupId]);
            $stock = $stmt->fetchColumn();
            if ($stock !== false && $stock !== null) {
                $quantity = min($quantity, max(1, (int)$stock));
            }
        }

        // Update qty on the existing entry (preserves spec, custom_price, etc.)
        $entry = $_SESSION['cart'][$resolvedKey];
        if (is_array($entry)) {
            $entry['qty'] = $quantity;
            $_SESSION['cart'][$resolvedKey] = $entry;
        } else {
            $_SESSION['cart'][$resolvedKey] = $quantity;
        }

    } elseif ($action === 'remove') {

        unset($_SESSION['cart'][$resolvedKey]);

    }
} catch (Throwable $e) {
    error_log('cart_action error: ' . $e->getMessage());
    // swallow and redirect — do not destroy the cart on error
}

// Redirect back to cart
header('Location: cart.php');
exit;