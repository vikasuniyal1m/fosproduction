<?php
/**
 * Create Order API
 * POST /api/orders/create.php
 * Creates a new order from cart items
 */

// Suppress all errors and warnings for clean JSON output
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', '/tmp/php_errors.log');

// Clean any previous output
if (ob_get_length()) ob_clean();
ob_start();

// Function to send clean JSON response
function sendCleanJson($data, $statusCode = 200) {
    // Clean output buffer
    if (ob_get_length()) ob_clean();
    
    // Set headers
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    
    // Set status code
    http_response_code($statusCode);
    
    // Encode and send JSON
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../../includes/stock-helper.php';
require_once __DIR__ . '/../helpers/pricing.php';

// Only POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Add debugging for FOS LENS orders
error_log("=== ORDER CREATE DEBUG ===");
error_log("Request method: " . $_SERVER['REQUEST_METHOD']);
error_log("Request URI: " . $_SERVER['REQUEST_URI']);
error_log("Content type: " . ($_SERVER['CONTENT_TYPE'] ?? 'not set'));
error_log("Raw input: " . file_get_contents('php://input'));

try {
    // Verify authentication
    $user = verifyAuth();
    $userId = $user['id'];
    error_log("User authenticated: $userId");
    
    // Get request data
    $data = json_decode(file_get_contents('php://input'), true);
    error_log("Decoded data: " . json_encode($data));
    if (!is_array($data)) {
        throw new Exception('Invalid request body');
    }

    // Idempotency: a retried request with the same key returns the first result, never a second order
    $idempotencyKey = idempotencyKeyFromRequest($data);
    if ($idempotencyKey !== null) {
        idempotencyBegin('order:' . $userId, $idempotencyKey);
    }

    $shippingAddressId = intval($data['shipping_address_id'] ?? 0);
    $billingAddressId = intval($data['billing_address_id'] ?? $shippingAddressId);
    $paymentMethodId = intval($data['payment_method_id'] ?? 0);
    $paymentMethod = is_string($data['payment_method'] ?? null) ? trim($data['payment_method']) : 'cod';
    // 'paid' when app sends after Stripe success – then has_purchased & download work (no payment again, lifetime download)
    $paymentStatus = $data['payment_status'] ?? null;
    $couponCode = is_string($data['coupon_code'] ?? null) ? trim($data['coupon_code']) : null;
    $referralCode = is_string($data['referral_code'] ?? null) ? trim($data['referral_code']) : null;
    $purpose = is_string($data['purpose'] ?? null) ? trim($data['purpose']) : '';
    $notes = securityCleanText($data['notes'] ?? null, 1000);
    
    // Verify address belongs to user (digital-only check done after cart is loaded)
    if ($shippingAddressId) {
        $addrCheck = $conn->prepare("SELECT id FROM user_addresses WHERE id = ? AND user_id = ?");
        $addrCheck->bind_param("ii", $shippingAddressId, $userId);
        $addrCheck->execute();
        if ($addrCheck->get_result()->num_rows === 0) {
            sendError('Invalid shipping address', 400);
        }
    }
    
    // Verify payment method belongs to user (if provided)
    if ($paymentMethodId) {
        $pmCheck = $conn->prepare("SELECT id FROM user_payment_methods WHERE id = ? AND user_id = ? AND is_active = 1");
        $pmCheck->bind_param("ii", $paymentMethodId, $userId);
        $pmCheck->execute();
        if ($pmCheck->get_result()->num_rows === 0) {
            sendError('Invalid payment method', 400);
        }
    }
    
    global $conn;
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Check for direct items array (for FOS LENS and other direct purchases)
        $directItems = $data['items'] ?? null;
        
        if ($directItems && is_array($directItems) && count($directItems) > 0) {
            // Use direct items array (FOS LENS / watch face) - skip cart check entirely
            error_log("Using direct items array for order creation");
            $cartItems = [];
            $subtotal = 0;
            $hasPhysicalItems = false;
            
            foreach ($directItems as $item) {
                if (!is_array($item)) {
                    throw new Exception('Invalid item in order');
                }
                // Price, name and digital flag come from the database, never from the client
                $directProductId = isset($item['product_id']) ? (int)$item['product_id'] : 0;
                $productPricing = $directProductId > 0 ? pricingProduct($conn, $directProductId) : null;
                if (!$productPricing) {
                    throw new Exception('Invalid product in order');
                }
                $isWatchFace = ($purpose === 'watch_face');
                if ($isWatchFace) {
                    $wfCfg = pricingSetting($conn, 'watch_face_price', null);
                    $price = ($wfCfg !== null && (float)$wfCfg > 0) ? round((float)$wfCfg, 2) : PRICING_WATCH_FACE_PRICE;
                    $quantity = 1;
                } else {
                    $price = $productPricing['price'];
                    $quantity = $productPricing['is_digital'] ? 1 : max(1, min(99, intval($item['quantity'] ?? 1)));
                }
                $itemTotal = $price * $quantity;
                $subtotal += $itemTotal;
                
                $cartItems[] = [
                    'cart_item_id' => 0,
                    'product_id' => $directProductId,
                    'product_name' => $productPricing['name'],
                    'product_slug' => '',
                    'product_sku' => '',
                    'quantity' => $quantity,
                    'price' => $price,
                    'item_total' => $itemTotal,
                    'size' => null,
                    'color' => null,
                    'variant_id' => null,
                    'image' => '',
                    'stock_quantity' => 999, // No stock check for direct items
                    'is_digital' => $productPricing['is_digital'],
                ];
                if (!$productPricing['is_digital']) {
                    $hasPhysicalItems = true;
                }
            }
        } else {
            // Check which optional columns exist in cart table
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'size'");
            $cartHasSize = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'color'");
            $cartHasColor = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'variant_id'");
            $cartHasVariantId = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            // Build cart query dynamically based on available columns
            $cartSelectFields = "c.id as cart_item_id, c.product_id, c.quantity";
            if ($cartHasSize) {
                $cartSelectFields .= ", c.size";
            }
            if ($cartHasColor) {
                $cartSelectFields .= ", c.color";
            }
            if ($cartHasVariantId) {
                $cartSelectFields .= ", c.variant_id";
            }
            
            // Get cart items - use cart table (not cart_items). Include is_digital for digital-only order (no address).
            $cartQuery = "SELECT 
                $cartSelectFields,
                p.name as product_name,
                p.slug as product_slug,
                p.sku as product_sku,
                p.price,
                p.sale_price,
                p.stock_quantity,
                COALESCE(p.is_digital, 0) as is_digital,
                (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
            FROM cart c
            INNER JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ?";
            
            error_log("Cart query for user $userId: $cartQuery");
            
            $stmt = $conn->prepare($cartQuery);
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            error_log("Cart items found for user $userId: " . $result->num_rows);
            
            if ($result->num_rows === 0) {
                throw new Exception('Cart is empty');
            }
            
            $cartItems = [];
            $subtotal = 0;
            $hasPhysicalItems = false;

            while ($row = $result->fetch_assoc()) {
                $isDigital = (int)($row['is_digital'] ?? 0) === 1;

                // Check stock (skip for digital products)
                if (!$isDigital && !stockIsUnlimited($row['stock_quantity']) && (int)$row['stock_quantity'] < (int)$row['quantity']) {
                    throw new Exception('Insufficient stock for ' . $row['product_name']);
                }

                if (!$isDigital) {
                    $hasPhysicalItems = true;
                }
                
                $price = pricingEffectivePrice($row['price'], $row['sale_price']);
                $itemTotal = $price * $row['quantity'];
                $subtotal += $itemTotal;
                
                $cartItems[] = [
                    'cart_item_id' => $row['cart_item_id'],
                    'product_id' => $row['product_id'],
                    'product_name' => $row['product_name'],
                    'product_slug' => $row['product_slug'],
                    'product_sku' => $row['product_sku'],
                    'quantity' => $row['quantity'],
                    'price' => $price,
                    'item_total' => $itemTotal,
                    'size' => $cartHasSize ? ($row['size'] ?? null) : null,
                    'color' => $cartHasColor ? ($row['color'] ?? null) : null,
                    'variant_id' => $cartHasVariantId ? ($row['variant_id'] ?? null) : null,
                    'image' => $row['image'],
                    'stock_quantity' => $row['stock_quantity'],
                    'is_digital' => $isDigital,
                ];
            }
        }
        
        // Digital-only: allow no shipping address when all items are digital
        $digitalOnly = count($cartItems) > 0 && !$hasPhysicalItems;
        if (!$shippingAddressId && !$digitalOnly) {
            $conn->rollback();
            sendError('Shipping address is required', 400);
        }
        
        // Shipping and tax: server rules + admin Tax Configuration (same as checkout/summary.php)
        $shippingCharges = pricingCalculateShipping($subtotal, $digitalOnly);
        $tax = pricingCalculateTax($subtotal, $digitalOnly, pricingGetTaxConfig($conn));
        
        // Calculate discount from coupon
        $discount = 0;
        if ($couponCode) {
            $couponQuery = "SELECT * FROM coupons WHERE code = ? AND status = 'active'";
            $stmt = $conn->prepare($couponQuery);
            $stmt->bind_param("s", $couponCode);
            $stmt->execute();
            $couponResult = $stmt->get_result();
            
            if ($couponResult->num_rows > 0) {
                $coupon = $couponResult->fetch_assoc();
                $now = date('Y-m-d H:i:s');
                
                if ($subtotal >= $coupon['min_order_amount'] &&
                    (!$coupon['valid_from'] || $now >= $coupon['valid_from']) &&
                    (!$coupon['valid_until'] || $now <= $coupon['valid_until']) &&
                    (!$coupon['usage_limit'] || $coupon['used_count'] < $coupon['usage_limit'])) {
                    
                    if ($coupon['discount_type'] === 'percentage') {
                        $discount = $subtotal * ($coupon['discount_value'] / 100);
                        if ($coupon['max_discount_amount'] && $discount > $coupon['max_discount_amount']) {
                            $discount = $coupon['max_discount_amount'];
                        }
                    } else {
                        $discount = $coupon['discount_value'];
                    }
                    
                    if ($discount > $subtotal) {
                        $discount = $subtotal;
                    }
                }
            }
        }
        
        // Calculate total
        $total = $subtotal + $shippingCharges + $tax - $discount;
        
        // Generate order number
        $orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
        
        // Calculate loyalty points: 1 point per 10 currency units spent (adjustable)
        $pointsEarned = intval($total / 10);
        
        // Create order
        // Using actual database column names: shipping_cost, tax_amount, discount_amount, total_amount
        // Note: subtotal is not stored, it's calculated from order_items when needed
        // Store both ID (for foreign key) and JSON (for backup)
        // Note: points_earned and referral_code_used columns will be added via migration
        $orderQuery = "INSERT INTO orders (
            user_id, order_number, status, payment_status, payment_method, payment_method_id,
            shipping_cost, tax_amount, discount_amount, total_amount,
            shipping_address_id, billing_address_id,
            shipping_address, billing_address, order_notes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $status = 'pending';
        // Digital + paid (watch face / stickers / audio) — completed, not shipping pending
        if ($paymentStatus === 'paid' && $digitalOnly) {
            $status = 'completed';
        }
        // Set payment status: if provided use it, else auto-set based on payment method
        if ($paymentStatus === null) {
            // Auto-set payment status based on payment method
            if ($paymentMethod === 'cod') {
                $paymentStatus = 'pending'; // COD is paid on delivery
            } else {
                $paymentStatus = 'pending'; // Online payments start as pending until verified
            }
        }
        // Validate payment_status value
        $allowedStatuses = ['pending', 'paid', 'failed', 'refunded'];
        if (!in_array($paymentStatus, $allowedStatuses)) {
            $paymentStatus = 'pending';
        }

        // The server decides payment status. COD is always pending.
        // Online 'paid' needs a Stripe PaymentIntent that succeeded, belongs to this user,
        // matches this exact total, and has not been used for another order.
        if ($paymentMethod === 'cod') {
            $paymentStatus = 'pending';
        } elseif ($paymentStatus === 'paid') {
            $paymentIntentRef = is_string($data['payment_intent_id'] ?? null) ? trim($data['payment_intent_id']) : '';
            $allowLegacyWithoutPi = (($_ENV['ALLOW_LEGACY_PAID_WITHOUT_PI'] ?? getenv('ALLOW_LEGACY_PAID_WITHOUT_PI') ?: '0') === '1');
            if ($paymentIntentRef !== '' || !$allowLegacyWithoutPi) {
                securityVerifyPaymentIntent($paymentIntentRef, $userId, (int)round($total * 100));
                securityClaimPaymentIntent($paymentIntentRef);
            }
        }
        
        // Get address details for storage (as text/JSON)
        $shippingAddressText = null;
        $billingAddressText = null;
        
        if ($shippingAddressId) {
            $addrQuery = $conn->prepare("SELECT * FROM user_addresses WHERE id = ? AND user_id = ?");
            $addrQuery->bind_param("ii", $shippingAddressId, $userId);
            $addrQuery->execute();
            $addrResult = $addrQuery->get_result();
            if ($addrRow = $addrResult->fetch_assoc()) {
                $shippingAddressText = json_encode([
                    'name' => $addrRow['name'],
                    'phone' => $addrRow['phone'],
                    'address_line1' => $addrRow['address_line1'],
                    'address_line2' => $addrRow['address_line2'],
                    'city' => $addrRow['city'],
                    'state' => $addrRow['state'],
                    'pincode' => $addrRow['pincode'],
                    'type' => $addrRow['type'] ?? 'home'
                ]);
            }
        }
        
        if ($billingAddressId) {
            $addrQuery = $conn->prepare("SELECT * FROM user_addresses WHERE id = ? AND user_id = ?");
            $addrQuery->bind_param("ii", $billingAddressId, $userId);
            $addrQuery->execute();
            $addrResult = $addrQuery->get_result();
            if ($addrRow = $addrResult->fetch_assoc()) {
                $billingAddressText = json_encode([
                    'name' => $addrRow['name'],
                    'phone' => $addrRow['phone'],
                    'address_line1' => $addrRow['address_line1'],
                    'address_line2' => $addrRow['address_line2'],
                    'city' => $addrRow['city'],
                    'state' => $addrRow['state'],
                    'pincode' => $addrRow['pincode'],
                    'type' => $addrRow['type'] ?? 'home'
                ]);
            }
        }
        
        // Use NULL if IDs are 0
        $shippingAddressIdValue = $shippingAddressId > 0 ? $shippingAddressId : null;
        $billingAddressIdValue = $billingAddressId > 0 ? $billingAddressId : null;
        $paymentMethodIdValue = $paymentMethodId > 0 ? $paymentMethodId : null;
        
        $stmt = $conn->prepare($orderQuery);
        $stmt->bind_param(
            "issssiddddiisss",
            $userId,
            $orderNumber,
            $status,
            $paymentStatus,
            $paymentMethod,
            $paymentMethodIdValue,
            $shippingCharges,
            $tax,
            $discount,
            $total,
            $shippingAddressIdValue,
            $billingAddressIdValue,
            $shippingAddressText,
            $billingAddressText,
            $notes
        );
        
        if (!$stmt->execute()) {
            throw new Exception('Failed to create order: ' . $stmt->error);
        }
        
        $orderId = $conn->insert_id;
        
        // Create order items and update stock
        foreach ($cartItems as $item) {
            // Insert order item
            // Note: order_items table में सिर्फ ये columns हैं: order_id, product_id, variant_id, product_name, price, quantity, total
            $itemQuery = "INSERT INTO order_items (
                order_id, product_id, variant_id, product_name, price, quantity, total
            ) VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            // Use NULL if variant_id is 0 or empty
            $variantIdValue = !empty($item['variant_id']) && $item['variant_id'] > 0 ? $item['variant_id'] : null;
            
            // Use 0 if product_id is null or 0 (for FOS Lens and other special orders)
            $productIdValue = !empty($item['product_id']) && $item['product_id'] > 0 ? $item['product_id'] : 0;
            
            $stmt = $conn->prepare($itemQuery);
            // We have 7 parameters: order_id, product_id, variant_id, product_name, price, quantity, total
            // Type string: i (order_id) + i (product_id) + i (variant_id) + s (product_name) + d (price) + i (quantity) + d (total)
            $stmt->bind_param(
                "iiisidd",
                $orderId,
                $productIdValue,
                $variantIdValue,
                $item['product_name'],
                $item['price'],
                $item['quantity'],
                $item['item_total']
            );
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to create order item: ' . $stmt->error);
            }
            
            // Update product stock only for physical products
            if (!empty($item['product_id']) && $item['product_id'] > 0 && empty($item['is_digital'])) {
                $updateStockQuery = "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?";
                $stmt = $conn->prepare($updateStockQuery);
                $stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                
                if (!$stmt->execute()) {
                    throw new Exception('Failed to update stock: ' . $stmt->error);
                }
            }
            
            // Handle sticker products - add to user's sticker library for download (skip for FOS Lens)
            if (!empty($item['product_id']) && $item['product_id'] > 0) {
                $stickerCheck = $conn->prepare("
                    SELECT sp.id as pack_id FROM sticker_packs sp 
                    WHERE sp.product_id = ?
                ");
                $stickerCheck->bind_param("i", $item['product_id']);
                $stickerCheck->execute();
                $stickerResult = $stickerCheck->get_result();
            } else {
                $stickerResult = null; // Skip sticker handling for FOS Lens
            }
            
            if ($stickerResult && $stickerResult->num_rows > 0) {
                $stickerPack = $stickerResult->fetch_assoc();
                $packId = $stickerPack['pack_id'];

                try {
                    $addStickerLib = $conn->prepare("
                        INSERT INTO user_stickers (user_id, pack_id, product_id, order_id, is_active) 
                        VALUES (?, ?, ?, ?, 1)
                        ON DUPLICATE KEY UPDATE is_active = 1, order_id = ?, downloaded_at = NULL
                    ");
                    if ($addStickerLib) {
                        $addStickerLib->bind_param("iiiii", $userId, $packId, $item['product_id'], $orderId, $orderId);
                        $addStickerLib->execute();
                        $addStickerLib->close();
                    }
                } catch (Exception $stickerEx) {
                    error_log('Sticker library insert skipped: ' . $stickerEx->getMessage());
                }
            }
            if (isset($stickerCheck)) {
                $stickerCheck->close();
            }
        }
        
        // Update coupon usage count
        if ($couponCode && $discount > 0) {
            $updateCouponQuery = "UPDATE coupons SET used_count = used_count + 1 WHERE code = ?";
            $stmt = $conn->prepare($updateCouponQuery);
            $stmt->bind_param("s", $couponCode);
            $stmt->execute();
        }
        
        // Award loyalty points to user's account
        if ($pointsEarned > 0) {
            $addPointsQuery = "UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?";
            $stmt = $conn->prepare($addPointsQuery);
            $stmt->bind_param("ii", $pointsEarned, $userId);
            $stmt->execute();
        }
        
        // Handle referral rewards: If referral code was used, give rewards
        if ($referralCode) {
            // Find referrer
            $refStmt = $conn->prepare("SELECT id FROM users WHERE referral_code = ?");
            $refStmt->bind_param("s", $referralCode);
            $refStmt->execute();
            $refResult = $refStmt->get_result();
            
            if ($refResult->num_rows > 0) {
                $referrer = $refResult->fetch_assoc();
                $referrerId = $referrer['id'];
                
                // Give referrer 100 bonus points when their referral makes first order
                $checkFirstOrder = $conn->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ? AND status != 'cancelled'");
                $checkFirstOrder->bind_param("i", $userId);
                $checkFirstOrder->execute();
                $firstOrderResult = $checkFirstOrder->get_result();
                $orderCount = (int)($firstOrderResult->fetch_assoc()['count'] ?? 0);
                
                if ($orderCount == 1) {
                    // First order - give referrer bonus
                    $bonusPoints = 100;
                    $bonusStmt = $conn->prepare("UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?");
                    $bonusStmt->bind_param("ii", $bonusPoints, $referrerId);
                    $bonusStmt->execute();
                }
            }
        }
        
        // Clear cart (delete all items) - Order successfully created
        $clearCartQuery = "DELETE FROM cart WHERE user_id = ?";
        $stmt = $conn->prepare($clearCartQuery);
        $stmt->bind_param("i", $userId);
        
        if (!$stmt->execute()) {
            // Log error but don't fail the order (cart can be cleared later)
            error_log('Failed to clear cart for user ' . $userId . ': ' . $stmt->error);
        }
        
        // Commit transaction
        $conn->commit();
        
        // Get created order details
        $orderQuery = "SELECT * FROM orders WHERE id = ?";
        $stmt = $conn->prepare($orderQuery);
        $stmt->bind_param("i", $orderId);
        $stmt->execute();
        $result = $stmt->get_result();
        $order = $result->fetch_assoc();

        // In-app notification (polling — no Firebase)
        try {
            require_once __DIR__ . '/../helpers/in_app_notification_helper.php';
            notifyOrderPlaced($conn, $userId, $order);
        } catch (Exception $notifyEx) {
            error_log('In-app order notification skipped: ' . $notifyEx->getMessage());
        }
        
        // Email functionality disabled for now
        $emailSent = false;
        $emailError = 'Email functionality disabled';
        
        // Skip notifications for FOS LENS orders to prevent PHP warnings
        // Notifications can cause issues with direct item orders
        
        sendSuccess('Order created successfully', [
            'order' => [
                'id' => (int)$order['id'],
                'order_number' => $order['order_number'],
                'status' => $order['status'],
                'total_amount' => floatval($order['total_amount']),
                'payment_status' => $order['payment_status'],
                'created_at' => $order['created_at']
            ],
            'order_id' => (int)$order['id'],
            'email_sent' => $emailSent,
            'email_error' => $emailError ?? null
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    error_log("Order creation error: " . $e->getMessage());
    sendError('Failed to create order: ' . $e->getMessage(), null, 400);
}

?>

