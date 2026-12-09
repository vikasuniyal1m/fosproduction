<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Handle form submissions
if ($_POST) {
    if (isset($_POST['send_notification'])) {
        $title = $conn->real_escape_string($_POST['title']);
        $message = $conn->real_escape_string($_POST['message']);
        $type = $_POST['type'];
        $target_audience = $_POST['target_audience'];
        $scheduled_at = $_POST['scheduled_at'] ? $_POST['scheduled_at'] : null;
        $status = $scheduled_at ? 'scheduled' : 'sent';
        
        $conn->query("INSERT INTO notifications (title, message, type, target_audience, scheduled_at, status, created_by) 
                     VALUES ('$title', '$message', '$type', '$target_audience', '$scheduled_at', '$status', '{$_SESSION['admin_id']}')");
        
        if ($conn->error) {
            $error = "Error creating notification: " . $conn->error;
        } else {
            $success = "Notification " . ($scheduled_at ? "scheduled" : "sent") . " successfully!";
        }
    }
    
    if (isset($_POST['update_notification'])) {
        $id = $_POST['id'];
        $title = $conn->real_escape_string($_POST['title']);
        $message = $conn->real_escape_string($_POST['message']);
        $type = $_POST['type'];
        $target_audience = $_POST['target_audience'];
        $scheduled_at = $_POST['scheduled_at'] ? $_POST['scheduled_at'] : null;
        $status = $_POST['status'];
        
        $conn->query("UPDATE notifications SET title='$title', message='$message', type='$type', 
                     target_audience='$target_audience', scheduled_at='$scheduled_at', status='$status' 
                     WHERE id='$id'");
        
        if ($conn->error) {
            $error = "Error updating notification: " . $conn->error;
        } else {
            $success = "Notification updated successfully!";
        }
    }
    
    if (isset($_POST['delete_notification'])) {
        $id = $_POST['id'];
        $conn->query("DELETE FROM notifications WHERE id='$id'");
        $success = "Notification deleted successfully!";
    }
    
    if (isset($_POST['send_now'])) {
        $id = $_POST['id'];
        $conn->query("UPDATE notifications SET status='sent', scheduled_at=NULL, sent_count=(SELECT COUNT(*) FROM users) WHERE id='$id'");
        $success = "Notification sent immediately!";
    }
}

// Get all notifications
$notifications = $conn->query("SELECT n.*, a.name as created_by_name 
                              FROM notifications n 
                              LEFT JOIN admin_users a ON n.created_by = a.id 
                              ORDER BY n.created_at DESC");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Push Notifications</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendNotificationModal">
            <iconify-icon icon="mdi:bell-plus" class="me-1"></iconify-icon>
            Send Notification
        </button>
    </div>

    <?php if(isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= $success ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if(isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Notifications Statistics -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $notifications->num_rows ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Notifications</div>
                    <iconify-icon icon="mdi:bell-outline" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COUNT(*) FROM notifications WHERE status='sent'")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Sent</div>
                    <iconify-icon icon="mdi:check-circle-outline" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COUNT(*) FROM notifications WHERE status='scheduled'")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Scheduled</div>
                    <iconify-icon icon="mdi:clock-outline" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-info" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT SUM(sent_count) FROM notifications WHERE status='sent'")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Sent</div>
                    <iconify-icon icon="mdi:account-multiple" class="text-info opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <!-- Notifications Table -->
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 10px;">
        <div class="card-header bg-transparent border-bottom-0 py-3">
            <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">All Notifications</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="font-size: 0.8rem;">Title & Message</th>
                            <th class="text-center" style="font-size: 0.8rem;">Type</th>
                            <th class="text-center" style="font-size: 0.8rem;">Audience</th>
                            <th class="text-center" style="font-size: 0.8rem;">Schedule</th>
                            <th class="text-center" style="font-size: 0.8rem;">Stats</th>
                            <th class="text-center" style="font-size: 0.8rem;">Status</th>
                            <th class="text-center" style="font-size: 0.8rem;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($notification = $notifications->fetch_assoc()): 
                            $status_class = [
                                'draft' => 'secondary',
                                'scheduled' => 'warning', 
                                'sent' => 'success',
                                'cancelled' => 'danger'
                            ][$notification['status']] ?? 'secondary';
                        ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-bold" style="font-size: 0.9rem;"><?= $notification['title'] ?></div>
                                <small class="text-muted" style="font-size: 0.7rem;"><?= $notification['message'] ?></small>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <span class="badge bg-<?= 
                                    $notification['type'] == 'promotional' ? 'primary' : 
                                    ($notification['type'] == 'alert' ? 'danger' : 
                                    ($notification['type'] == 'update' ? 'info' : 'warning'))
                                ?>">
                                    <?= ucfirst($notification['type']) ?>
                                </span>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <?= str_replace('_', ' ', $notification['target_audience']) ?>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <?php if($notification['scheduled_at']): ?>
                                    <?= date('M j, g:i A', strtotime($notification['scheduled_at'])) ?>
                                <?php else: ?>
                                    <span class="text-muted">Immediate</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <div>Sent: <?= $notification['sent_count'] ?></div>
                                <div>Opened: <?= $notification['opened_count'] ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $status_class ?>" style="font-size: 0.7rem;">
                                    <?= ucfirst($notification['status']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <?php if($notification['status'] == 'scheduled'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $notification['id'] ?>">
                                        <button type="submit" name="send_now" class="btn btn-sm btn-success" 
                                                title="Send Now">
                                            <iconify-icon icon="mdi:send"></iconify-icon>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-primary" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editNotificationModal"
                                            data-notification='<?= json_encode($notification) ?>'>
                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $notification['id'] ?>">
                                        <button type="submit" name="delete_notification" class="btn btn-sm btn-outline-danger" 
                                                onclick="return confirm('Are you sure you want to delete this notification?')">
                                            <iconify-icon icon="mdi:delete"></iconify-icon>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Send Notification Modal -->
<div class="modal fade" id="sendNotificationModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Send Push Notification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-12 mb-3">
                            <label class="form-label">Notification Title *</label>
                            <input type="text" name="title" class="form-control" required 
                                   placeholder="e.g., New Cartoon Line Launched!">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Message *</label>
                            <textarea name="message" class="form-control" rows="3" required 
                                      placeholder="Enter your notification message..."></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Notification Type *</label>
                            <select name="type" class="form-select" required>
                                <option value="promotional">Promotional</option>
                                <option value="alert">Alert</option>
                                <option value="update">Update</option>
                                <option value="announcement">Announcement</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Target Audience *</label>
                            <select name="target_audience" class="form-select" required>
                                <option value="all">All Users</option>
                                <option value="active_customers">Active Customers</option>
                                <option value="inactive_customers">Inactive Customers</option>
                                <option value="with_orders">Customers with Orders</option>
                                <option value="without_orders">Customers without Orders</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Schedule Delivery (Optional)</label>
                            <input type="datetime-local" name="scheduled_at" class="form-control">
                            <small class="text-muted">Leave empty to send immediately</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_notification" class="btn btn-primary">Send Notification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Notification Modal -->
<div class="modal fade" id="editNotificationModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Notification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" id="edit_notification_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-12 mb-3">
                            <label class="form-label">Notification Title *</label>
                            <input type="text" name="title" class="form-control" required id="edit_title">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Message *</label>
                            <textarea name="message" class="form-control" rows="3" required id="edit_message"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Notification Type *</label>
                            <select name="type" class="form-select" required id="edit_type">
                                <option value="promotional">Promotional</option>
                                <option value="alert">Alert</option>
                                <option value="update">Update</option>
                                <option value="announcement">Announcement</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Target Audience *</label>
                            <select name="target_audience" class="form-select" required id="edit_target_audience">
                                <option value="all">All Users</option>
                                <option value="active_customers">Active Customers</option>
                                <option value="inactive_customers">Inactive Customers</option>
                                <option value="with_orders">Customers with Orders</option>
                                <option value="without_orders">Customers without Orders</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Schedule Delivery</label>
                            <input type="datetime-local" name="scheduled_at" class="form-control" id="edit_scheduled_at">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="edit_status">
                                <option value="draft">Draft</option>
                                <option value="scheduled">Scheduled</option>
                                <option value="sent">Sent</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_notification" class="btn btn-primary">Update Notification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Edit notification modal handler
document.addEventListener('DOMContentLoaded', function() {
    const editModal = document.getElementById('editNotificationModal');
    editModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const notification = JSON.parse(button.getAttribute('data-notification'));
        
        document.getElementById('edit_notification_id').value = notification.id;
        document.getElementById('edit_title').value = notification.title;
        document.getElementById('edit_message').value = notification.message;
        document.getElementById('edit_type').value = notification.type;
        document.getElementById('edit_target_audience').value = notification.target_audience;
        document.getElementById('edit_status').value = notification.status;
        
        if (notification.scheduled_at) {
            document.getElementById('edit_scheduled_at').value = notification.scheduled_at.replace(' ', 'T');
        } else {
            document.getElementById('edit_scheduled_at').value = '';
        }
    });
});
</script>

<style>
.dashboard-main-body {
    font-family: 'Inter', sans-serif;
}
.card {
    background: #ffffff;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
}
.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.8rem;
    background-color: #f8fafc;
    color: #475569;
    padding: 0.75rem 0.5rem;
}
.table td {
    padding: 0.75rem 0.5rem;
    vertical-align: middle;
    font-size: 0.8rem;
}
.badge {
    font-size: 0.7rem;
    padding: 0.25em 0.6em;
    font-weight: 500;
}
.btn-sm {
    font-size: 0.75rem;
    padding: 0.375rem 0.75rem;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>