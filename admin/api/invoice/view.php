<?php
/**
 * User Invoice View Page (Mobile-Friendly)
 * GET /api/invoice/view.php?id={order_id}&token={api_token}
 * Displays invoice HTML (copied from generate-invoice.php but for users with API token auth)
 */

// Set proper headers for HTML content FIRST (before config.php sets JSON headers)
if (php_sapi_name() !== 'cli' && !defined('STDIN')) {
    // Override any previous headers
    header_remove('Content-Type');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
    header('Access-Control-Allow-Origin: *');
}

// Include database connection directly (skip config.php to avoid JSON headers)
require_once __DIR__ . '/../../includes/db.php';

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Get order ID and token
$orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$token = $_GET['token'] ?? '';

if (!$orderId) {
    die("Order ID is required");
}

// Verify user authentication via token
if (empty($token)) {
    die("Authentication token is required");
}

try {
    // Verify token and get user (manual verification)
    global $conn;
    $user = null;
    
    // Decode URL-encoded token
    $token = urldecode($token);
    
    // Check if api_token column exists
    $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'api_token'");
    if ($columnCheck && $columnCheck->num_rows > 0) {
        // Column exists, verify token from database
        $stmt = $conn->prepare("SELECT id, name, email, phone, status FROM users WHERE api_token = ? AND status = 'active'");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
        }
    } else {
        // Column doesn't exist - decode token to get user ID
        try {
            $decoded = base64_decode($token, true);
            if ($decoded !== false) {
                $parts = explode(':', $decoded);
                if (count($parts) === 2) {
                    $userId = intval($parts[0]);
                    if ($userId > 0) {
                        $stmt = $conn->prepare("SELECT id, name, email, phone, status FROM users WHERE id = ? AND status = 'active'");
                        $stmt->bind_param("i", $userId);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        if ($result->num_rows > 0) {
                            $user = $result->fetch_assoc();
                        }
                    }
                }
            }
        } catch (Exception $e) {
            // Invalid token
        }
    }
    
    if (!$user) {
        die("Invalid or expired token");
    }
    
    $userId = $user['id'];
    
    // Get order details with addresses (same structure as order details API)
    $orderQuery = "
        SELECT 
            o.*,
            u.name as customer_name,
            u.email as customer_email,
            u.phone as customer_phone,
            
            -- Shipping Address
            sa.id as shipping_address_id,
            sa.name as shipping_name,
            sa.phone as shipping_phone,
            sa.address_line1 as shipping_address_line1,
            sa.address_line2 as shipping_address_line2,
            sa.city as shipping_city,
            sa.state as shipping_state,
            sa.pincode as shipping_pincode,
            sa.type as shipping_address_type,
            
            -- Billing Address
            ba.id as billing_address_id,
            ba.name as billing_name,
            ba.phone as billing_phone,
            ba.address_line1 as billing_address_line1,
            ba.address_line2 as billing_address_line2,
            ba.city as billing_city,
            ba.state as billing_state,
            ba.pincode as billing_pincode
            
        FROM orders o
        INNER JOIN users u ON o.user_id = u.id
        LEFT JOIN user_addresses sa ON o.shipping_address_id = sa.id AND sa.user_id = u.id
        LEFT JOIN user_addresses ba ON o.billing_address_id = ba.id AND ba.user_id = u.id
        WHERE o.id = ? AND o.user_id = ?
    ";
    $stmt = $conn->prepare($orderQuery);
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    
    if (!$order) {
        die("Order not found or you don't have permission to view this invoice");
    }
    
    // Get order items
    $itemsQuery = "
        SELECT oi.*, p.name as product_name, p.sku as product_sku
        FROM order_items oi 
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
    ";
    $stmt = $conn->prepare($itemsQuery);
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order_items = $stmt->get_result();
    
    // Get shipping address (from JOIN or parse from text field)
    $shippingAddress = null;
    if (!empty($order['shipping_address_id']) && !empty($order['shipping_name'])) {
        // Use data from JOIN
        $shippingAddress = [
            'name' => $order['shipping_name'],
            'phone' => $order['shipping_phone'],
            'address_line1' => $order['shipping_address_line1'],
            'address_line2' => $order['shipping_address_line2'],
            'city' => $order['shipping_city'],
            'state' => $order['shipping_state'],
            'pincode' => $order['shipping_pincode'],
            'country' => 'India'
        ];
    } elseif (!empty($order['shipping_address'])) {
        // Parse from JSON text field (for old orders)
        $addressData = json_decode($order['shipping_address'], true);
        if ($addressData) {
            $shippingAddress = $addressData;
        }
    }
    
    // Get billing address
    $billingAddress = null;
    if (!empty($order['billing_address_id']) && !empty($order['billing_name'])) {
        $billingAddress = [
            'name' => $order['billing_name'],
            'phone' => $order['billing_phone'],
            'address_line1' => $order['billing_address_line1'],
            'address_line2' => $order['billing_address_line2'],
            'city' => $order['billing_city'],
            'state' => $order['billing_state'],
            'pincode' => $order['billing_pincode'],
            'country' => 'India'
        ];
    } elseif (!empty($order['billing_address'])) {
        $billingData = json_decode($order['billing_address'], true);
        if ($billingData) {
            $billingAddress = $billingData;
        }
    }
    
    // If no billing address, use shipping address
    if (!$billingAddress && $shippingAddress) {
        $billingAddress = $shippingAddress;
    }
    
    // Get store settings
    $settingsQuery = "SELECT key_name, key_value FROM settings";
    $settingsResult = $conn->query($settingsQuery);
    $settings = [];
    while($row = $settingsResult->fetch_assoc()) {
        $settings[$row['key_name']] = $row['key_value'];
    }
    
    // Calculate subtotal
    $subtotal = 0;
    while($item = $order_items->fetch_assoc()) {
        $subtotal += $item['total'];
    }
    $order_items->data_seek(0); // Reset pointer
    
    // Format shipping address
    $shippingAddressText = '';
    if ($shippingAddress) {
        $shippingAddressText = 
            ($shippingAddress['name'] ?? '') . "\n" .
            ($shippingAddress['phone'] ?? '') . "\n" .
            ($shippingAddress['address_line1'] ?? '') . "\n" .
            ($shippingAddress['address_line2'] ?? '') . "\n" .
            ($shippingAddress['city'] ?? '') . ', ' . 
            ($shippingAddress['state'] ?? '') . ' ' . 
            ($shippingAddress['pincode'] ?? '') . "\n" .
            ($shippingAddress['country'] ?? 'India');
    } else {
        $shippingAddressText = 'Same as billing address';
    }
    
    // Format billing address
    $billingAddressText = '';
    if ($billingAddress) {
        $billingAddressText = 
            ($billingAddress['name'] ?? '') . "\n" .
            ($billingAddress['phone'] ?? '') . "\n" .
            ($billingAddress['address_line1'] ?? '') . "\n" .
            ($billingAddress['address_line2'] ?? '') . "\n" .
            ($billingAddress['city'] ?? '') . ', ' . 
            ($billingAddress['state'] ?? '') . ' ' . 
            ($billingAddress['pincode'] ?? '') . "\n" .
            ($billingAddress['country'] ?? 'India');
    }
    
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Invoice #<?= htmlspecialchars($order['order_number']) ?></title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 14px;
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 10px;
            background: #f5f5f5;
        }
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 15px;
            border: 1px solid #ddd;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            display: flex;
            flex-direction: column;
            margin-bottom: 20px;
            border-bottom: 2px solid #6495ED;
            padding-bottom: 15px;
        }
        .store-info h1 {
            color: #6495ED;
            margin: 0 0 8px 0;
            font-size: 20px;
        }
        .store-info p {
            margin: 4px 0;
            font-size: 12px;
        }
        .invoice-info {
            margin-top: 10px;
        }
        .invoice-info h2 {
            margin: 0 0 8px 0;
            color: #333;
            font-size: 18px;
        }
        .invoice-info p {
            margin: 4px 0;
            font-size: 12px;
        }
        .details-grid {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 20px;
        }
        .section {
            margin-bottom: 15px;
        }
        .section h3 {
            border-bottom: 1px solid #eee;
            padding-bottom: 5px;
            margin-bottom: 8px;
            color: #6495ED;
            font-size: 14px;
        }
        .section p {
            margin: 4px 0;
            font-size: 12px;
            line-height: 1.5;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            font-size: 12px;
        }
        th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            padding: 8px 4px;
            text-align: left;
            font-weight: 600;
            font-size: 11px;
        }
        td {
            padding: 8px 4px;
            border-bottom: 1px solid #dee2e6;
            font-size: 11px;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .totals {
            width: 100%;
            margin-left: 0;
        }
        .totals table {
            margin-bottom: 0;
        }
        .totals td {
            border-bottom: none;
            padding: 5px 4px;
        }
        .totals tr:last-child td {
            border-top: 2px solid #dee2e6;
            font-weight: bold;
            font-size: 14px;
        }
        .footer {
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
            font-size: 11px;
        }
        .status-badge {
            display: inline-block;
            padding: 3px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-paid { background: #d1edff; color: #0c5460; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .status-processing { background: #cfe2ff; color: #084298; }
        .status-shipped { background: #d1e7dd; color: #0f5132; }
        .action-buttons {
            margin-top: 15px;
            text-align: center;
            display: flex;
            gap: 10px;
            justify-content: center;
            flex-wrap: wrap;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 24px;
            background: #6495ED;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            min-width: 140px;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .btn:hover {
            background: #4a7bc8;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        .btn:active {
            background: #3a6bb8;
            transform: translateY(0);
        }
        .btn-secondary {
            background: #6c757d;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .btn-pdf {
            background: #dc3545;
        }
        .btn-pdf:hover {
            background: #c82333;
        }
        .btn span {
            font-size: 16px;
            margin-right: 6px;
        }
        @media print {
            body { margin: 0; padding: 0; background: white; }
            .invoice-container { border: none; padding: 0; box-shadow: none; }
            .no-print { display: none; }
            .action-buttons { display: none; }
        }
        @media (min-width: 600px) {
            body {
                padding: 20px;
            }
            .invoice-container {
                padding: 30px;
            }
            .header {
                flex-direction: row;
                justify-content: space-between;
                align-items: flex-start;
            }
            .invoice-info {
                text-align: right;
                margin-top: 0;
            }
            .details-grid {
                flex-direction: row;
                grid-template-columns: 1fr 1fr;
                display: grid;
            }
            .totals {
                width: 300px;
                margin-left: auto;
            }
            table {
                font-size: 14px;
            }
            th, td {
                padding: 10px;
                font-size: 14px;
            }
            .store-info h1 {
                font-size: 24px;
            }
            .invoice-info h2 {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="invoice-container">
        <!-- Header -->
        <div class="header">
            <div class="store-info">
                <h1><?= htmlspecialchars($settings['store_name'] ?? 'E-Commerce Store') ?></h1>
                <p>
                    <?= htmlspecialchars($settings['store_email'] ?? '') ?><br>
                    <?= htmlspecialchars($settings['store_phone'] ?? '') ?>
                </p>
            </div>
            <div class="invoice-info">
                <h2>INVOICE</h2>
                <p>
                    <strong>Order #:</strong> <?= htmlspecialchars($order['order_number']) ?><br>
                    <strong>Date:</strong> <?= date('M j, Y', strtotime($order['order_date'])) ?><br>
                    <strong>Status:</strong> 
                    <span class="status-badge status-<?= htmlspecialchars($order['status']) ?>">
                        <?= ucfirst($order['status']) ?>
                    </span>
                </p>
            </div>
        </div>

        <!-- Customer & Order Details -->
        <div class="details-grid">
            <div class="section">
                <h3>Bill To</h3>
                <p>
                    <strong><?= htmlspecialchars($order['customer_name']) ?></strong><br>
                    <?= htmlspecialchars($order['customer_email']) ?><br>
                    <?= $order['customer_phone'] ? htmlspecialchars($order['customer_phone']) : '' ?>
                </p>
                <?php if ($billingAddressText): ?>
                <p style="white-space: pre-line; margin-top: 8px; font-size: 11px; color: #666;">
                    <?= htmlspecialchars($billingAddressText) ?>
                </p>
                <?php endif; ?>
            </div>
            <div class="section">
                <h3>Ship To</h3>
                <p style="white-space: pre-line;"><?= htmlspecialchars($shippingAddressText) ?></p>
            </div>
        </div>

        <!-- Order Items -->
        <div class="section">
            <h3>Order Items</h3>
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-right">Price</th>
                        <th class="text-center">Qty</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($item = $order_items->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?= htmlspecialchars($item['product_name']) ?>
                            <?php if($item['product_sku']): ?>
                            <br><small>SKU: <?= htmlspecialchars($item['product_sku']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-right">$<?= number_format($item['price'], 2) ?></td>
                        <td class="text-center"><?= $item['quantity'] ?></td>
                        <td class="text-right">$<?= number_format($item['total'], 2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <!-- Totals -->
        <div class="totals">
            <table>
                <tr>
                    <td>Subtotal:</td>
                    <td class="text-right">$<?= number_format($order['subtotal'] ?? $subtotal, 2) ?></td>
                </tr>
                <?php 
                $shippingAmount = $order['shipping_amount'] ?? $order['shipping_charges'] ?? $order['shipping_cost'] ?? 0;
                if ($shippingAmount > 0): ?>
                <tr>
                    <td>Shipping:</td>
                    <td class="text-right">$<?= number_format($shippingAmount, 2) ?></td>
                </tr>
                <?php endif; ?>
                <?php 
                $taxAmount = $order['tax_amount'] ?? $order['tax'] ?? 0;
                if ($taxAmount > 0): ?>
                <tr>
                    <td>Tax:</td>
                    <td class="text-right">$<?= number_format($taxAmount, 2) ?></td>
                </tr>
                <?php endif; ?>
                <?php 
                $discountAmount = $order['discount_amount'] ?? $order['discount'] ?? 0;
                if ($discountAmount > 0): ?>
                <tr>
                    <td>Discount:</td>
                    <td class="text-right">-$<?= number_format($discountAmount, 2) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td><strong>Total:</strong></td>
                    <td class="text-right"><strong>$<?= number_format($order['total_amount'], 2) ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- Payment Information -->
        <div class="section">
            <h3>Payment Information</h3>
            <p>
                <strong>Payment Method:</strong> <?= ucfirst(str_replace('_', ' ', $order['payment_method'] ?? 'N/A')) ?><br>
                <strong>Payment Status:</strong> 
                <span class="status-badge status-<?= htmlspecialchars($order['payment_status']) ?>">
                    <?= ucfirst($order['payment_status']) ?>
                </span>
            </p>
            <?php if (!empty($order['tracking_number'])): ?>
            <p style="margin-top: 8px;">
                <strong>Tracking Number:</strong> <?= htmlspecialchars($order['tracking_number']) ?>
            </p>
            <?php endif; ?>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>
                Thank you for your business!<br>
                <?= htmlspecialchars($settings['store_name'] ?? 'E-Commerce Store') ?> | 
                Generated on <?= date('F j, Y \a\t g:i A') ?>
            </p>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons no-print">
            <button onclick="printInvoice()" class="btn">
                <span style="margin-right: 5px;">🖨️</span>
                Print Invoice
            </button>
            <button onclick="saveAsPDF()" class="btn btn-pdf">
                <span style="margin-right: 5px;">📄</span>
                Save as PDF
            </button>
            <button onclick="shareInvoice()" class="btn" style="background: #28a745;">
                <span style="margin-right: 5px;">📤</span>
                Share
            </button>
            <button onclick="closeWindow()" class="btn btn-secondary">Close</button>
        </div>
    </div>

    <!-- Load html2pdf library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        // Wait for DOM to be fully loaded
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Invoice page loaded');
            
            // Auto-print option
            const urlParams = new URLSearchParams(window.location.search);
            if(urlParams.get('print') === '1') {
                setTimeout(() => {
                    window.print();
                }, 500);
            }
        });
        
        // Print Invoice Function - Professional Implementation
        function printInvoice() {
            console.log('Print button clicked');
            try {
                // Hide buttons before printing
                const buttons = document.querySelector('.action-buttons');
                if (buttons) {
                    buttons.style.display = 'none';
                }
                
                // Small delay to ensure buttons are hidden
                setTimeout(() => {
                    // Trigger print dialog
                    window.print();
                    
                    // Show buttons after printing (with delay)
                    setTimeout(() => {
                        if (buttons) {
                            buttons.style.display = 'flex';
                        }
                    }, 1000);
                }, 100);
            } catch (error) {
                console.error('Print error:', error);
                alert('Error opening print dialog. Please use Ctrl+P (Cmd+P on Mac) to print.');
            }
        }
        
        // Save as PDF Function - Professional Implementation with Download
        function saveAsPDF() {
            console.log('Save PDF button clicked');
            
            // Check if html2pdf is loaded
            if (typeof html2pdf === 'undefined') {
                console.error('html2pdf library not loaded');
                alert('PDF library not loaded. Please refresh the page and try again.');
                // Fallback: Open print dialog
                window.print();
                return;
            }
            
            try {
                const invoiceContainer = document.querySelector('.invoice-container');
                if (!invoiceContainer) {
                    alert('Error: Invoice content not found');
                    return;
                }
                
                // Show professional loading overlay
                const loadingOverlay = document.createElement('div');
                loadingOverlay.id = 'pdfLoadingOverlay';
                loadingOverlay.style.cssText = `
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(0, 0, 0, 0.7);
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    align-items: center;
                    z-index: 99999;
                    color: white;
                    font-family: Arial, sans-serif;
                `;
                loadingOverlay.innerHTML = `
                    <div style="text-align: center;">
                        <div style="border: 4px solid #f3f3f3; border-top: 4px solid #6495ED; border-radius: 50%; width: 50px; height: 50px; animation: spin 1s linear infinite; margin: 0 auto 20px;"></div>
                        <p style="font-size: 18px; margin: 0;">Generating PDF...</p>
                        <p style="font-size: 14px; margin: 10px 0 0 0; opacity: 0.8;">Please wait</p>
                    </div>
                    <style>
                        @keyframes spin {
                            0% { transform: rotate(0deg); }
                            100% { transform: rotate(360deg); }
                        }
                    </style>
                `;
                document.body.appendChild(loadingOverlay);
                
                // Generate filename
                const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
                const timestamp = new Date().getTime();
                const filename = `Invoice_${orderNumber}_${timestamp}.pdf`;
                
                // PDF options - Professional settings
                const options = {
                    margin: [10, 10, 10, 10],
                    filename: filename,
                    image: { 
                        type: 'jpeg', 
                        quality: 0.98 
                    },
                    html2canvas: { 
                        scale: 2,
                        useCORS: true,
                        logging: false,
                        letterRendering: true,
                        allowTaint: false
                    },
                    jsPDF: { 
                        unit: 'mm', 
                        format: 'a4', 
                        orientation: 'portrait',
                        compress: true
                    },
                    pagebreak: { 
                        mode: ['avoid-all', 'css', 'legacy'] 
                    }
                };
                
                // Generate and download PDF
                html2pdf()
                    .set(options)
                    .from(invoiceContainer)
                    .save()
                    .then(() => {
                        console.log('PDF generated successfully');
                        // Remove loading overlay
                        const overlay = document.getElementById('pdfLoadingOverlay');
                        if (overlay) {
                            overlay.remove();
                        }
                        // Show success message
                        showNotification('PDF downloaded successfully!', 'success');
                    })
                    .catch((error) => {
                        console.error('PDF generation error:', error);
                        // Remove loading overlay
                        const overlay = document.getElementById('pdfLoadingOverlay');
                        if (overlay) {
                            overlay.remove();
                        }
                        // Show error and fallback
                        showNotification('PDF generation failed. Opening print dialog...', 'error');
                        setTimeout(() => {
                            window.print();
                        }, 1000);
                    });
            } catch (error) {
                console.error('Error:', error);
                const overlay = document.getElementById('pdfLoadingOverlay');
                if (overlay) {
                    overlay.remove();
                }
                alert('PDF generation not available. Opening print dialog. Please select "Save as PDF" from the print dialog.');
                window.print();
            }
        }
        
        // Share Invoice Function - Professional Implementation
        function shareInvoice() {
            console.log('Share button clicked');
            
            const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
            const invoiceData = {
                title: `Invoice #${orderNumber}`,
                text: `Invoice for Order #${orderNumber}`,
                url: window.location.href
            };
            
            // Check if Web Share API is available (Mobile devices)
            if (navigator.share && navigator.share !== undefined) {
                navigator.share(invoiceData)
                    .then(() => {
                        console.log('Share successful');
                        showNotification('Invoice shared successfully!', 'success');
                    })
                    .catch((error) => {
                        console.log('Share cancelled or error:', error);
                        if (error.name !== 'AbortError') {
                            fallbackShare();
                        }
                    });
            } else {
                // Desktop fallback
                fallbackShare();
            }
        }
        
        // Fallback share function
        function fallbackShare() {
            const url = window.location.href;
            const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
            
            // Try to copy to clipboard
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url)
                    .then(() => {
                        showNotification('Invoice URL copied to clipboard!', 'success');
                    })
                    .catch(() => {
                        showShareDialog();
                    });
            } else {
                showShareDialog();
            }
        }
        
        // Show professional share dialog
        function showShareDialog() {
            const url = window.location.href;
            const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
            const shareText = `Invoice #${orderNumber}\n\n${url}`;
            
            // Remove existing dialog if any
            const existingDialog = document.getElementById('shareDialog');
            if (existingDialog) {
                existingDialog.remove();
            }
            
            // Create professional share dialog
            const shareDialog = document.createElement('div');
            shareDialog.id = 'shareDialog';
            shareDialog.style.cssText = `
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                background: white;
                padding: 25px;
                border-radius: 12px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.3);
                z-index: 10000;
                max-width: 450px;
                width: 90%;
                font-family: Arial, sans-serif;
            `;
            shareDialog.innerHTML = `
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h3 style="margin: 0; color: #333; font-size: 20px;">Share Invoice</h3>
                    <button onclick="closeShareDialog()" style="background: none; border: none; font-size: 24px; cursor: pointer; color: #999; padding: 0; width: 30px; height: 30px; line-height: 30px;">&times;</button>
                </div>
                <textarea id="shareUrl" readonly style="width: 100%; height: 80px; padding: 12px; border: 2px solid #ddd; border-radius: 6px; margin-bottom: 15px; font-size: 14px; resize: none; box-sizing: border-box;">${shareText}</textarea>
                <div style="display: flex; gap: 10px;">
                    <button onclick="copyShareUrl()" style="flex: 1; padding: 12px; background: #6495ED; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500; transition: background 0.3s;">
                        📋 Copy Link
                    </button>
                    <button onclick="closeShareDialog()" style="flex: 1; padding: 12px; background: #6c757d; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500; transition: background 0.3s;">
                        Close
                    </button>
                </div>
            `;
            document.body.appendChild(shareDialog);
            
            // Add backdrop
            const backdrop = document.createElement('div');
            backdrop.id = 'shareDialogBackdrop';
            backdrop.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999;';
            backdrop.onclick = closeShareDialog;
            document.body.appendChild(backdrop);
            
            // Focus textarea
            setTimeout(() => {
                const textarea = document.getElementById('shareUrl');
                if (textarea) {
                    textarea.select();
                }
            }, 100);
        }
        
        // Copy share URL function
        window.copyShareUrl = function() {
            const textarea = document.getElementById('shareUrl');
            if (textarea) {
                textarea.select();
                textarea.setSelectionRange(0, 99999); // For mobile devices
                
                try {
                    document.execCommand('copy');
                    closeShareDialog();
                    showNotification('Link copied to clipboard!', 'success');
                } catch (err) {
                    console.error('Copy failed:', err);
                    showNotification('Failed to copy. Please select and copy manually.', 'error');
                }
            }
        };
        
        // Close share dialog function
        window.closeShareDialog = function() {
            const dialog = document.getElementById('shareDialog');
            const backdrop = document.getElementById('shareDialogBackdrop');
            if (dialog) dialog.remove();
            if (backdrop) backdrop.remove();
        };
        
        // Show notification function
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? '#28a745' : '#dc3545'};
                color: white;
                padding: 15px 20px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.2);
                z-index: 10001;
                font-family: Arial, sans-serif;
                font-size: 14px;
                max-width: 300px;
                animation: slideIn 0.3s ease;
            `;
            notification.textContent = message;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => {
                    notification.remove();
                }, 300);
            }, 3000);
            
            // Add animations
            if (!document.getElementById('notificationStyles')) {
                const style = document.createElement('style');
                style.id = 'notificationStyles';
                style.textContent = `
                    @keyframes slideIn {
                        from { transform: translateX(400px); opacity: 0; }
                        to { transform: translateX(0); opacity: 1; }
                    }
                    @keyframes slideOut {
                        from { transform: translateX(0); opacity: 1; }
                        to { transform: translateX(400px); opacity: 0; }
                    }
                `;
                document.head.appendChild(style);
            }
        }
        
        // Close Window Function
        function closeWindow() {
            if (window.opener) {
                window.close();
            } else {
                window.close();
                setTimeout(() => {
                    if (!document.hidden) {
                        if (window.history.length > 1) {
                            window.history.back();
                        } else {
                            window.location.href = '/';
                        }
                    }
                }, 100);
            }
        }
        
        // Enhanced print function with better formatting
        window.addEventListener('beforeprint', function() {
            document.body.style.background = 'white';
        });
        
        window.addEventListener('afterprint', function() {
            document.body.style.background = '#f5f5f5';
        });
    </script>
</body>
</html>
<?php
} catch (Exception $e) {
    die("Error loading invoice: " . htmlspecialchars($e->getMessage()));
}
?>

