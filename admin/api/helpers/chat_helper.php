<?php
/**
 * Chat Helper Functions
 * AI Bot Logic for Intent Matching and Response Generation
 */

require_once __DIR__ . '/../config.php';

/**
 * Match user message to intent
 */
function matchIntent($userMessage, $userId = null) {
    global $conn;
    
    // Normalize message
    $normalized = strtolower(trim($userMessage));
    $normalized = preg_replace('/[^a-z0-9\s]/', '', $normalized);
    $words = explode(' ', $normalized);
    $words = array_filter($words, function($w) { return strlen($w) > 1; });
    
    // Get all active intents
    $stmt = $conn->prepare("SELECT * FROM chat_intents WHERE is_active = 1 ORDER BY priority DESC");
    $stmt->execute();
    $result = $stmt->get_result();
    
    $bestMatch = null;
    $bestScore = 0;
    
    while ($intent = $result->fetch_assoc()) {
        $keywords = json_decode($intent['keywords'], true);
        if (!is_array($keywords)) {
            continue;
        }
        
        $score = 0;
        $matchedKeywords = [];
        
        // Check keyword matches - improved algorithm
        foreach ($keywords as $keyword) {
            $keyword = strtolower(trim($keyword));
            
            // Exact match - highest score
            if ($normalized === $keyword || in_array($keyword, $words)) {
                $score += 3;
                $matchedKeywords[] = $keyword;
            }
            // Contains match - medium score
            elseif (strpos($normalized, $keyword) !== false) {
                $score += 2;
                $matchedKeywords[] = $keyword;
            }
            // Partial word match - lower score
            elseif (strlen($keyword) > 3) {
                foreach ($words as $word) {
                    if (strpos($word, $keyword) !== false || strpos($keyword, $word) !== false) {
                        $score += 1;
                        $matchedKeywords[] = $keyword;
                        break;
                    }
                }
            }
        }
        
        // Calculate confidence - improved formula
        // If at least one keyword matched, give it a chance
        if ($score > 0) {
            // Base confidence on matched keywords vs total keywords
            $baseConfidence = count($keywords) > 0 ? ($score / (count($keywords) * 2)) * 100 : 0;
            
            // Boost if multiple keywords matched
            if (count($matchedKeywords) >= 2) {
                $baseConfidence += 20;
            }
            
            // Boost if exact match found
            if ($score >= 3) {
                $baseConfidence += 30;
            }
            
            $confidence = min(100, $baseConfidence);
            
            // Update best match if this is better
            if ($confidence > $bestScore) {
                $bestScore = $confidence;
                $bestMatch = [
                    'intent' => $intent,
                    'confidence' => $confidence,
                    'matched_keywords' => array_unique($matchedKeywords)
                ];
            }
        }
    }
    
    // Return best match if confidence is above threshold (lowered to 15%)
    if ($bestMatch && $bestMatch['confidence'] >= 15) {
        return $bestMatch;
    }
    
    // Default to general FAQ search
    return [
        'intent' => ['intent_name' => 'faq', 'response' => 'DYNAMIC_FAQ_SEARCH'],
        'confidence' => 10,
        'matched_keywords' => []
    ];
}


/**
 * Generate bot response based on intent and context
 */
function generateBotResponse($intentMatch, $userId = null, $conversationId = null) {
    global $conn;
    
    if (!isset($intentMatch['intent'])) {
        return generateHelpfulFallbackResponse();
    }
    
    $intent = $intentMatch['intent'];
    $intentName = $intent['intent_name'] ?? '';
    $response = $intent['response'] ?? '';
    
    // Handle dynamic responses
    if ($response === 'DYNAMIC_ORDER_STATUS') {
        return generateOrderStatusResponse($userId);
    } elseif ($response === 'DYNAMIC_PRODUCT_SEARCH') {
        return generateProductSearchResponse($intentMatch['user_message'] ?? '');
    } elseif ($response === 'DYNAMIC_FAQ_SEARCH') {
        return generateFAQSearchResponse($intentMatch['user_message'] ?? '');
    }
    
    // Return static response with helpful suggestions
    return addHelpfulSuggestions($response, $intentName);
}

/**
 * Generate order status response
 */
function generateOrderStatusResponse($userId) {
    global $conn;
    
    if (!$userId) {
        return 'Hi! To check your order status, please login to your account. Once logged in, I can show you all your orders and their current status.';
    }
    
    // Get user's recent orders
    $stmt = $conn->prepare("
        SELECT id, order_number, status, total_amount, created_at 
        FROM orders 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return 'You don\'t have any orders yet. Start shopping to place your first order! Browse our products and add items to your cart. Would you like to see our featured products?';
    }
    
    $orders = [];
    $pendingCount = 0;
    $deliveredCount = 0;
    
    while ($row = $result->fetch_assoc()) {
        $statusText = getOrderStatusText($row['status']);
        $date = date('d M Y', strtotime($row['created_at']));
        $orders[] = "• Order #{$row['order_number']} - {$statusText} (₹{$row['total_amount']}) - {$date}";
        
        if ($row['status'] === 'pending' || $row['status'] === 'processing' || $row['status'] === 'shipped') {
            $pendingCount++;
        } elseif ($row['status'] === 'delivered') {
            $deliveredCount++;
        }
    }
    
    $response = "Here are your recent orders:\n\n" . implode("\n", $orders);
    
    if ($pendingCount > 0) {
        $response .= "\n\nYou have {$pendingCount} order(s) in progress. They will be delivered soon!";
    }
    
    $response .= "\n\nWould you like to:\n• View details of a specific order\n• Track a shipment\n• Check delivery status";
    
    return $response;
}

/**
 * Get order status in Hindi/English
 */
function getOrderStatusText($status) {
    $statusMap = [
        'pending' => 'Processing',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'returned' => 'Returned'
    ];
    
    return $statusMap[$status] ?? ucfirst($status);
}

/**
 * Generate helpful fallback response when intent not clear
 */
function generateHelpfulFallbackResponse() {
    return "I'm here to help! You can ask me about:\n\n📦 **Orders**\n• Order status and tracking\n• Order history\n• Cancel or return orders\n\n💳 **Payments**\n• Payment methods\n• Add payment method\n• Payment issues\n\n🚚 **Shipping**\n• Delivery time\n• Shipping charges\n• Track package\n\n🔄 **Returns & Refunds**\n• Return policy\n• Refund process\n• Exchange products\n\n🛍️ **Products**\n• Search products\n• Product availability\n• Product prices\n\n👤 **Account**\n• Profile settings\n• Address management\n• Password change\n\nWhat would you like to know?";
}

/**
 * Add helpful suggestions to responses
 */
function addHelpfulSuggestions($response, $intentName) {
    $suggestions = [];
    
    switch ($intentName) {
        case 'payment':
            $suggestions[] = "💡 Tip: You can add multiple payment methods for faster checkout!";
            break;
        case 'shipping':
            $suggestions[] = "💡 Tip: Orders above ₹500 qualify for free shipping!";
            break;
        case 'refund':
            $suggestions[] = "💡 Tip: Keep products in original packaging for easy returns!";
            break;
        case 'account':
            $suggestions[] = "💡 Tip: Keep your profile updated for faster checkout!";
            break;
    }
    
    if (!empty($suggestions)) {
        $response .= "\n\n" . implode("\n", $suggestions);
    }
    
    return $response;
}

/**
 * Generate product search response
 */
function generateProductSearchResponse($userMessage) {
    global $conn;
    
    // Extract product name from message
    $searchTerm = extractSearchTerm($userMessage);
    
    if (empty($searchTerm)) {
        return 'I\'d be happy to help you find products! Please tell me:\n\n• Product name\n• Category (e.g., T-shirts, Home, Electronics)\n• What you\'re looking for\n\nYou can also browse by category or check our featured products!';
    }
    
    // Search products
    $searchQuery = "%{$searchTerm}%";
    $stmt = $conn->prepare("
        SELECT id, name, price, sale_price, stock_quantity 
        FROM products 
        WHERE (name LIKE ? OR short_description LIKE ?) 
        AND status = 'active' 
        LIMIT 5
    ");
    $stmt->bind_param("ss", $searchQuery, $searchQuery);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return "I couldn't find any products matching '{$searchTerm}'. Let me help you:\n\n• Try a different search term\n• Browse by category\n• Check our featured products\n• View bestsellers\n\nWhat would you like to do?";
    }
    
    $products = [];
    $inStockCount = 0;
    
    while ($row = $result->fetch_assoc()) {
        $price = $row['sale_price'] ?? $row['price'];
        $stock = $row['stock_quantity'] > 0 ? '✅ In Stock' : '❌ Out of Stock';
        $products[] = "• {$row['name']} - ₹{$price} ({$stock})";
        
        if ($row['stock_quantity'] > 0) {
            $inStockCount++;
        }
    }
    
    $response = "I found " . $result->num_rows . " product(s) matching '{$searchTerm}':\n\n" . implode("\n", $products);
    
    if ($inStockCount > 0) {
        $response .= "\n\n{$inStockCount} product(s) are available right now!";
    }
    
    $response .= "\n\nWould you like to:\n• View details of any product\n• Add to cart\n• Check price and availability";
    
    return $response;
}


/**
 * Generate FAQ search response
 */
function generateFAQSearchResponse($userMessage) {
    global $conn;
    
    $searchTerm = extractSearchTerm($userMessage);
    $normalized = strtolower(trim($userMessage));
    
    // If search term is empty, try to extract meaningful words
    if (empty($searchTerm) || strlen($searchTerm) < 2) {
        // Try to find common question patterns
        $commonPatterns = [
            'order' => ['order', 'order status', 'track', 'delivery'],
            'payment' => ['payment', 'pay', 'card', 'upi', 'wallet'],
            'return' => ['return', 'refund', 'cancel', 'exchange'],
            'shipping' => ['shipping', 'delivery', 'dispatch', 'courier'],
            'product' => ['product', 'item', 'price', 'stock', 'available'],
            'account' => ['account', 'profile', 'password', 'settings'],
        ];
        
        foreach ($commonPatterns as $topic => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($normalized, $keyword) !== false) {
                    $searchTerm = $keyword;
                    break 2;
                }
            }
        }
    }
    
    // If still empty, provide general help
    if (empty($searchTerm) || strlen($searchTerm) < 2) {
        return generateHelpfulFallbackResponse();
    }
    
    // Search FAQs with multiple strategies
    $searchQuery = "%{$searchTerm}%";
    
    // Strategy 1: Search in question and answer
    $stmt = $conn->prepare("
        SELECT question, answer, 
               CASE 
                   WHEN question LIKE ? THEN 3
                   WHEN answer LIKE ? THEN 2
                   ELSE 1
               END as relevance
        FROM chat_faqs 
        WHERE (question LIKE ? OR answer LIKE ? OR keywords LIKE ?) 
        AND is_active = 1 
        ORDER BY relevance DESC
        LIMIT 5
    ");
    $searchQuery2 = "%{$searchTerm}%";
    $stmt->bind_param("sssss", $searchQuery, $searchQuery, $searchQuery, $searchQuery, $searchQuery2);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Try word-by-word search
        $words = explode(' ', $searchTerm);
        $wordQueries = [];
        $params = [];
        $types = '';
        
        foreach ($words as $word) {
            if (strlen($word) > 2) {
                $wordQueries[] = "(question LIKE ? OR answer LIKE ?)";
                $wordParam = "%{$word}%";
                $params[] = $wordParam;
                $params[] = $wordParam;
                $types .= 'ss';
            }
        }
        
        if (!empty($wordQueries)) {
            $wordQuery = implode(' OR ', $wordQueries);
            $wordStmt = $conn->prepare("
                SELECT question, answer 
                FROM chat_faqs 
                WHERE ({$wordQuery}) 
                AND is_active = 1 
                LIMIT 3
            ");
            $wordStmt->bind_param($types, ...$params);
            $wordStmt->execute();
            $wordResult = $wordStmt->get_result();
            
            if ($wordResult->num_rows > 0) {
                $faqs = [];
                while ($row = $wordResult->fetch_assoc()) {
                    $faqs[] = "**Q: {$row['question']}**\n{$row['answer']}";
                }
                return implode("\n\n", $faqs) . "\n\nIs there anything else I can help you with?";
            }
        }
        
        // Final fallback - provide helpful suggestions
        return generateHelpfulFallbackResponse();
    }
    
    $faqs = [];
    while ($row = $result->fetch_assoc()) {
        $faqs[] = "**Q: {$row['question']}**\n{$row['answer']}";
    }
    
    return implode("\n\n", $faqs) . "\n\nDo you need any other help?";
}

/**
 * Extract search term from message
 */
function extractSearchTerm($message) {
    // Remove common English stop words
    $stopWords = [
        'is', 'are', 'the', 'a', 'an', 'what', 'where', 'when', 'how', 'why', 'which', 'who',
        'please', 'pls', 'help', 'can', 'could', 'would', 'should', 'will', 'do', 'does', 'did',
        'i', 'you', 'he', 'she', 'it', 'we', 'they', 'me', 'him', 'her', 'us', 'them',
        'this', 'that', 'these', 'those', 'my', 'your', 'his', 'her', 'its', 'our', 'their'
    ];
    
    $normalized = strtolower(trim($message));
    $words = preg_split('/[\s,\.!?]+/', $normalized);
    $words = array_filter($words, function($word) use ($stopWords) {
        $word = trim($word);
        return !in_array($word, $stopWords) && strlen($word) > 2;
    });
    
    $result = implode(' ', $words);
    
    // If result is too short, return original message (cleaned)
    if (strlen($result) < 3) {
        $result = preg_replace('/[^a-z0-9\s]/', '', $normalized);
        $result = preg_replace('/\s+/', ' ', $result);
    }
    
    return trim($result);
}

/**
 * Get user context for better responses
 */
function getUserContext($userId) {
    global $conn;
    
    $context = [
        'recent_orders' => [],
        'cart_items' => 0,
        'wishlist_items' => 0
    ];
    
    if (!$userId) {
        return $context;
    }
    
    // Get recent orders count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $context['orders_count'] = $row['count'];
    }
    
    // Get cart items count
    $cartStmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE user_id = ?");
    $cartStmt->bind_param("i", $userId);
    $cartStmt->execute();
    $cartResult = $cartStmt->get_result();
    if ($cartRow = $cartResult->fetch_assoc()) {
        $context['cart_items'] = $cartRow['count'];
    }
    
    // Get wishlist items count
    $wishlistStmt = $conn->query("SHOW TABLES LIKE 'wishlist'");
    if ($wishlistStmt && $wishlistStmt->num_rows > 0) {
        $wishlistCountStmt = $conn->prepare("SELECT COUNT(*) as count FROM wishlist WHERE user_id = ?");
        $wishlistCountStmt->bind_param("i", $userId);
        $wishlistCountStmt->execute();
        $wishlistResult = $wishlistCountStmt->get_result();
        if ($wishlistRow = $wishlistResult->fetch_assoc()) {
            $context['wishlist_items'] = $wishlistRow['count'];
        }
    }
    
    return $context;
}

?>

