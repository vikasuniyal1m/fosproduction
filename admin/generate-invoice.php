<?php
include './includes/admin-auth.php';
include './includes/db.php';

if(!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: orders.php');
    exit;
}

$order_id = (int)$_GET['id'];

// Get order details with addresses (same structure as order details API)
$order_sql = "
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
    WHERE o.id = ?
";
$stmt = $conn->prepare($order_sql);
$stmt->bind_param('i', $order_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if(!$order) {
    die("Order not found");
}

// Get order items
$items_sql = "
    SELECT oi.*, p.name as product_name, p.sku as product_sku
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
";
$stmt = $conn->prepare($items_sql);
$stmt->bind_param('i', $order_id);
$stmt->execute();
$order_items = $stmt->get_result();

// Get shipping address (from JOIN or parse from text field)
$shippingAddress = null;
if (!empty($order['shipping_address_id']) && !empty($order['shipping_name'])) {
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

// Format addresses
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

// Get store settings
$settings_sql = "SELECT key_name, key_value FROM settings";
$settings_result = $conn->query($settings_sql);
$settings = [];
while($row = $settings_result->fetch_assoc()) {
    $settings[$row['key_name']] = $row['key_value'];
}

// Calculate subtotal
$subtotal = 0;
while($item = $order_items->fetch_assoc()) {
    $subtotal += $item['total'];
}
$order_items->data_seek(0); // Reset pointer
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?= $order['order_number'] ?></title>
    <style>
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 14px;
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 20px;
        }
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border: 1px solid #ddd;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            border-bottom: 2px solid #6495ED;
            padding-bottom: 20px;
        }
        .store-info h1 {
            color: #6495ED;
            margin: 0 0 10px 0;
            font-size: 24px;
        }
        .invoice-info {
            text-align: right;
        }
        .invoice-info h2 {
            margin: 0 0 10px 0;
            color: #333;
        }
        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        .section {
            margin-bottom: 20px;
        }
        .section h3 {
            border-bottom: 1px solid #eee;
            padding-bottom: 5px;
            margin-bottom: 10px;
            color: #6495ED;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            padding: 10px;
            text-align: left;
            font-weight: 600;
        }
        td {
            padding: 10px;
            border-bottom: 1px solid #dee2e6;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .totals {
            width: 300px;
            margin-left: auto;
        }
        .totals table {
            margin-bottom: 0;
        }
        .totals td {
            border-bottom: none;
            padding: 5px 10px;
        }
        .totals tr:last-child td {
            border-top: 2px solid #dee2e6;
            font-weight: bold;
            font-size: 16px;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
            font-size: 12px;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-paid { background: #d1edff; color: #0c5460; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #6495ED;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            font-size: 14px;
            margin: 5px;
        }
        .btn:hover {
            background: #4a7bc8;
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
        @media print {
            body { margin: 0; padding: 0; }
            .invoice-container { border: none; padding: 0; }
            .no-print { display: none; }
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
                    <strong>Order #:</strong> <?= $order['order_number'] ?><br>
                    <strong>Date:</strong> <?= date('M j, Y', strtotime($order['order_date'])) ?><br>
                    <strong>Status:</strong> 
                    <span class="status-badge status-<?= $order['status'] ?>">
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
                <p style="white-space: pre-line; margin-top: 8px; font-size: 12px; color: #666;">
                    <?= htmlspecialchars($billingAddressText) ?>
                </p>
                <?php endif; ?>
            </div>
            <div class="section">
                <h3>Ship To</h3>
                <p style="white-space: pre-line;">
                    <?= htmlspecialchars($shippingAddressText) ?>
                </p>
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
                            <br><small>SKU: <?= $item['product_sku'] ?></small>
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
                    <td class="text-right">$<?= number_format($subtotal, 2) ?></td>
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
                <span class="status-badge status-<?= $order['payment_status'] ?>">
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
        <div class="no-print text-center mt-4" style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; padding: 15px; background: #f8f9fa; border-radius: 8px;">
            <button onclick="printInvoice()" class="btn" style="display: inline-flex; align-items: center; justify-content: center; padding: 12px 24px; background: #6495ED; color: white; text-decoration: none; border-radius: 6px; border: none; cursor: pointer; font-size: 14px; font-weight: 500; min-width: 140px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <span style="font-size: 16px; margin-right: 6px;">🖨️</span>
                Print Invoice
            </button>
            <button onclick="saveAsPDF()" class="btn btn-pdf" style="display: inline-flex; align-items: center; justify-content: center; padding: 12px 24px; background: #dc3545; color: white; text-decoration: none; border-radius: 6px; border: none; cursor: pointer; font-size: 14px; font-weight: 500; min-width: 140px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <span style="font-size: 16px; margin-right: 6px;">📄</span>
                Save as PDF
            </button>
            <button onclick="shareInvoice()" class="btn" style="display: inline-flex; align-items: center; justify-content: center; padding: 12px 24px; background: #28a745; color: white; text-decoration: none; border-radius: 6px; border: none; cursor: pointer; font-size: 14px; font-weight: 500; min-width: 140px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <span style="font-size: 16px; margin-right: 6px;">📤</span>
                Share
            </button>
            <button onclick="closeWindow()" class="btn btn-secondary" style="display: inline-flex; align-items: center; justify-content: center; padding: 12px 24px; background: #6c757d; color: white; text-decoration: none; border-radius: 6px; border: none; cursor: pointer; font-size: 14px; font-weight: 500; min-width: 140px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">Close</button>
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
                const buttons = document.querySelector('.no-print');
                if (buttons) {
                    buttons.style.display = 'none';
                }
                
                setTimeout(() => {
                    window.print();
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
            
            if (typeof html2pdf === 'undefined') {
                console.error('html2pdf library not loaded');
                alert('PDF library not loaded. Please refresh the page and try again.');
                window.print();
                return;
            }
            
            try {
                const invoiceContainer = document.querySelector('.invoice-container');
                if (!invoiceContainer) {
                    alert('Error: Invoice content not found');
                    return;
                }
                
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
                
                const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
                const timestamp = new Date().getTime();
                const filename = `Invoice_${orderNumber}_${timestamp}.pdf`;
                
                const options = {
                    margin: [10, 10, 10, 10],
                    filename: filename,
                    image: { type: 'jpeg', quality: 0.98 },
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
                    pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
                };
                
                html2pdf()
                    .set(options)
                    .from(invoiceContainer)
                    .save()
                    .then(() => {
                        console.log('PDF generated successfully');
                        const overlay = document.getElementById('pdfLoadingOverlay');
                        if (overlay) overlay.remove();
                        showNotification('PDF downloaded successfully!', 'success');
                    })
                    .catch((error) => {
                        console.error('PDF generation error:', error);
                        const overlay = document.getElementById('pdfLoadingOverlay');
                        if (overlay) overlay.remove();
                        showNotification('PDF generation failed. Opening print dialog...', 'error');
                        setTimeout(() => window.print(), 1000);
                    });
            } catch (error) {
                console.error('Error:', error);
                const overlay = document.getElementById('pdfLoadingOverlay');
                if (overlay) overlay.remove();
                alert('PDF generation not available. Opening print dialog.');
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
            
            if (navigator.share && navigator.share !== undefined) {
                navigator.share(invoiceData)
                    .then(() => {
                        showNotification('Invoice shared successfully!', 'success');
                    })
                    .catch((error) => {
                        if (error.name !== 'AbortError') {
                            fallbackShare();
                        }
                    });
            } else {
                fallbackShare();
            }
        }
        
        function fallbackShare() {
            const url = window.location.href;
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
        
        function showShareDialog() {
            const url = window.location.href;
            const orderNumber = '<?= htmlspecialchars($order['order_number'] ?? 'INV') ?>';
            const shareText = `Invoice #${orderNumber}\n\n${url}`;
            
            const existingDialog = document.getElementById('shareDialog');
            if (existingDialog) existingDialog.remove();
            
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
                    <button onclick="copyShareUrl()" style="flex: 1; padding: 12px; background: #6495ED; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500;">📋 Copy Link</button>
                    <button onclick="closeShareDialog()" style="flex: 1; padding: 12px; background: #6c757d; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500;">Close</button>
                </div>
            `;
            document.body.appendChild(shareDialog);
            
            const backdrop = document.createElement('div');
            backdrop.id = 'shareDialogBackdrop';
            backdrop.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999;';
            backdrop.onclick = closeShareDialog;
            document.body.appendChild(backdrop);
            
            setTimeout(() => {
                const textarea = document.getElementById('shareUrl');
                if (textarea) textarea.select();
            }, 100);
        }
        
        window.copyShareUrl = function() {
            const textarea = document.getElementById('shareUrl');
            if (textarea) {
                textarea.select();
                textarea.setSelectionRange(0, 99999);
                try {
                    document.execCommand('copy');
                    closeShareDialog();
                    showNotification('Link copied to clipboard!', 'success');
                } catch (err) {
                    showNotification('Failed to copy. Please select and copy manually.', 'error');
                }
            }
        };
        
        window.closeShareDialog = function() {
            const dialog = document.getElementById('shareDialog');
            const backdrop = document.getElementById('shareDialogBackdrop');
            if (dialog) dialog.remove();
            if (backdrop) backdrop.remove();
        };
        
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
                setTimeout(() => notification.remove(), 300);
            }, 3000);
            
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
                            window.location.href = 'orders.php';
                        }
                    }
                }, 100);
            }
        }
        
        window.addEventListener('beforeprint', function() {
            document.body.style.background = 'white';
        });
        
        window.addEventListener('afterprint', function() {
            document.body.style.background = '';
        });
    </script>
</body>
</html>