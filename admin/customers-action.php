<?php
include './includes/db.php';

header('Content-Type: application/json');

if ($_POST['action'] === 'activate') {
    $id = intval($_POST['id']);
    
    $stmt = $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Customer activated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error activating customer']);
    }
    
} elseif ($_POST['action'] === 'deactivate') {
    $id = intval($_POST['id']);
    
    $stmt = $conn->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Customer deactivated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error deactivating customer']);
    }
    
} elseif ($_POST['action'] === 'get_details') {
    $id = intval($_POST['id']);
    
    // Get customer basic info
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $customer = $stmt->get_result()->fetch_assoc();
    
    if ($customer) {
        // Get order statistics
        $order_stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as total_spent,
                AVG(total_amount) as avg_order_value,
                MIN(order_date) as first_order,
                MAX(order_date) as last_order
            FROM orders 
            WHERE user_id = ?
        ");
        $order_stmt->bind_param("i", $id);
        $order_stmt->execute();
        $order_stats = $order_stmt->get_result()->fetch_assoc();
        
        // Get recent orders
        $recent_orders_stmt = $conn->prepare("
            SELECT o.*, COUNT(oi.id) as item_count
            FROM orders o
            LEFT JOIN order_items oi ON o.id = oi.order_id
            WHERE o.user_id = ? 
            GROUP BY o.id
            ORDER BY o.order_date DESC 
            LIMIT 5
        ");
        $recent_orders_stmt->bind_param("i", $id);
        $recent_orders_stmt->execute();
        $recent_orders = $recent_orders_stmt->get_result();
        
        $html = '
        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Customer Information</h6>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <div class="customer-avatar mx-auto mb-2" style="width: 60px; height: 60px; font-size: 24px;">
                                ' . strtoupper(substr($customer['name'], 0, 1)) . '
                            </div>
                            <h5>' . htmlspecialchars($customer['name']) . '</h5>
                            <span class="status-badge status-' . $customer['status'] . '">' . ucfirst($customer['status']) . '</span>
                        </div>
                        <table class="table table-sm">
                            <tr><td><strong>Email:</strong></td><td>' . htmlspecialchars($customer['email']) . '</td></tr>
                            <tr><td><strong>Phone:</strong></td><td>' . ($customer['phone'] ? htmlspecialchars($customer['phone']) : 'N/A') . '</td></tr>
                            <tr><td><strong>Joined:</strong></td><td>' . date('M j, Y g:i A', strtotime($customer['created_at'])) . '</td></tr>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card mb-3">
                    <div class="card-header">
                        <h6 class="mb-0">Order Statistics</h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-3">
                                <div class="stat-number text-primary">' . ($order_stats['total_orders'] ?? 0) . '</div>
                                <div class="stat-label">Total Orders</div>
                            </div>
                            <div class="col-3">
                                <div class="stat-number text-success">$' . number_format(($order_stats['total_spent'] ?? 0), 2) . '</div>
                                <div class="stat-label">Total Spent</div>
                            </div>
                            <div class="col-3">
                                <div class="stat-number text-info">$' . number_format(($order_stats['avg_order_value'] ?? 0), 2) . '</div>
                                <div class="stat-label">Avg. Order</div>
                            </div>
                            <div class="col-3">
                                <div class="stat-number text-warning">' . ($order_stats['first_order'] ? date('M Y', strtotime($order_stats['first_order'])) : 'N/A') . '</div>
                                <div class="stat-label">First Order</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Recent Orders</h6>
                    </div>
                    <div class="card-body">
        ';
        
        if ($recent_orders->num_rows > 0) {
            $html .= '<div class="table-responsive">';
            $html .= '<table class="table table-sm">';
            $html .= '<thead><tr><th>Order #</th><th>Date</th><th>Items</th><th>Amount</th><th>Status</th></tr></thead>';
            $html .= '<tbody>';
            
            while($order = $recent_orders->fetch_assoc()) {
                $status_class = $order['status'] == 'delivered' ? 'success' : 
                              ($order['status'] == 'pending' ? 'warning' : 
                              ($order['status'] == 'cancelled' ? 'danger' : 'info'));
                
                $html .= '<tr>';
                $html .= '<td>#' . $order['order_number'] . '</td>';
                $html .= '<td>' . date('M j, Y', strtotime($order['order_date'])) . '</td>';
                $html .= '<td>' . $order['item_count'] . ' items</td>';
                $html .= '<td>$' . number_format($order['total_amount'], 2) . '</td>';
                $html .= '<td><span class="badge bg-' . $status_class . '">' . ucfirst($order['status']) . '</span></td>';
                $html .= '</tr>';
            }
            
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p class="text-muted text-center mb-0">No orders found</p>';
        }
        
        $html .= '
                    </div>
                </div>
            </div>
        </div>
        ';
        
        echo json_encode(['success' => true, 'html' => $html]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Customer not found']);
    }
}
?>