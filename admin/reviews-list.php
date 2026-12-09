<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 

// Check for messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$rating_filter = $_GET['rating'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$where_conditions = [];
$params = [];
$types = '';

if (!empty($status_filter)) {
    $where_conditions[] = "r.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($rating_filter)) {
    $where_conditions[] = "r.rating = ?";
    $params[] = $rating_filter;
    $types .= 'i';
}

if (!empty($search)) {
    $where_conditions[] = "(p.name LIKE ? OR u.name LIKE ? OR r.title LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'sss';
}

$where_sql = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get reviews count for stats
$total_reviews = $conn->query("SELECT COUNT(*) FROM reviews")->fetch_row()[0];
$approved_reviews = $conn->query("SELECT COUNT(*) FROM reviews WHERE status = 'approved'")->fetch_row()[0];
$pending_reviews = $conn->query("SELECT COUNT(*) FROM reviews WHERE status = 'pending'")->fetch_row()[0];
$rejected_reviews = $conn->query("SELECT COUNT(*) FROM reviews WHERE status = 'rejected'")->fetch_row()[0];

// Get reviews
$reviews_sql = "
    SELECT r.*, p.name as product_name, p.slug as product_slug, u.name as user_name, u.email as user_email
    FROM reviews r
    LEFT JOIN products p ON r.product_id = p.id
    LEFT JOIN users u ON r.user_id = u.id
    $where_sql
    ORDER BY r.created_at DESC
";

$stmt = $conn->prepare($reviews_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$reviews = $stmt->get_result();
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Reviews Management</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Reviews</li>
        </ul>
    </div>

    <!-- Display Messages -->
    <?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4">
        <?= $success ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4">
        <?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Quick Stats -->
    <div class="row mb-24">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-primary"><?= $total_reviews ?></div>
                    <div class="stat-label text-muted">Total Reviews</div>
                    <iconify-icon icon="mdi:comment-text-multiple" class="text-primary opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-success"><?= $approved_reviews ?></div>
                    <div class="stat-label text-muted">Approved</div>
                    <iconify-icon icon="mdi:check-circle" class="text-success opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning"><?= $pending_reviews ?></div>
                    <div class="stat-label text-muted">Pending</div>
                    <iconify-icon icon="mdi:clock" class="text-warning opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-danger"><?= $rejected_reviews ?></div>
                    <div class="stat-label text-muted">Rejected</div>
                    <iconify-icon icon="mdi:cancel" class="text-danger opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom bg-base py-16 px-24 d-flex align-items-center flex-wrap gap-3 justify-content-between">
            <div class="d-flex align-items-center flex-wrap gap-3">
                <div class="navbar-search position-relative">
                    <form method="GET" class="d-flex gap-2">
                        <input type="text" name="search" class="bg-base h-40-px w-auto ps-40" placeholder="Search reviews..." value="<?= htmlspecialchars($search) ?>">
                        <iconify-icon icon="mdi:magnify" class="icon position-absolute" style="left: 10px; top: 50%; transform: translateY(-50%);"></iconify-icon>
                    </form>
                </div>

                <select id="status-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px" onchange="this.form.submit()" name="status">
                    <option value="">All Status</option>
                    <option value="approved" <?= $status_filter == 'approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="rejected" <?= $status_filter == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>

                <select id="rating-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px" onchange="this.form.submit()" name="rating">
                    <option value="">All Ratings</option>
                    <option value="5" <?= $rating_filter == '5' ? 'selected' : '' ?>>5 Stars</option>
                    <option value="4" <?= $rating_filter == '4' ? 'selected' : '' ?>>4 Stars</option>
                    <option value="3" <?= $rating_filter == '3' ? 'selected' : '' ?>>3 Stars</option>
                    <option value="2" <?= $rating_filter == '2' ? 'selected' : '' ?>>2 Stars</option>
                    <option value="1" <?= $rating_filter == '1' ? 'selected' : '' ?>>1 Star</option>
                </select>
            </div>
            <div class="d-flex gap-2">
                <a href="pending-reviews.php" class="btn btn-warning text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2">
                    <iconify-icon icon="mdi:clock-alert" class="icon text-xl line-height-1"></iconify-icon>
                    Pending Reviews (<?= $pending_reviews ?>)
                </a>
            </div>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>User</th>
                            <th>Rating</th>
                            <th>Review</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($reviews->num_rows > 0): ?>
                            <?php while($review = $reviews->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold">
                                            <a href="../product.php?slug=<?= $review['product_slug'] ?>" target="_blank" class="text-primary text-decoration-none">
                                                <?= htmlspecialchars($review['product_name']) ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= htmlspecialchars($review['user_name']) ?></div>
                                        <div class="text-muted small"><?= $review['user_email'] ?></div>
                                    </td>
                                    <td>
                                        <div class="star-rating">
                                            <?php for($i = 1; $i <= 5; $i++): ?>
                                                <iconify-icon icon="mdi:star<?= $i <= $review['rating'] ? '' : '-outline' ?>" 
                                                    class="<?= $i <= $review['rating'] ? 'text-warning' : 'text-muted' ?>"></iconify-icon>
                                            <?php endfor; ?>
                                            <span class="text-muted small ms-1">(<?= $review['rating'] ?>/5)</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($review['title'])): ?>
                                            <div class="fw-medium"><?= htmlspecialchars($review['title']) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted"><?= htmlspecialchars($review['comment']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge 
                                            <?= $review['status'] == 'approved' ? 'bg-success' : 
                                               ($review['status'] == 'pending' ? 'bg-warning' : 'bg-danger') ?>">
                                            <?= ucfirst($review['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="text-muted small">
                                            <?= date('M j, Y', strtotime($review['created_at'])) ?>
                                        </div>
                                        <div class="text-muted small">
                                            <?= date('g:i A', strtotime($review['created_at'])) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <?php if ($review['status'] == 'pending'): ?>
                                                <button class="btn btn-sm btn-outline-success approve-review" 
                                                        data-id="<?= $review['id'] ?>" title="Approve">
                                                    <iconify-icon icon="mdi:check"></iconify-icon>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger reject-review" 
                                                        data-id="<?= $review['id'] ?>" title="Reject">
                                                    <iconify-icon icon="mdi:close"></iconify-icon>
                                                </button>
                                            <?php elseif ($review['status'] == 'approved'): ?>
                                                <button class="btn btn-sm btn-outline-warning reject-review" 
                                                        data-id="<?= $review['id'] ?>" title="Reject">
                                                    <iconify-icon icon="mdi:close"></iconify-icon>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-success approve-review" 
                                                        data-id="<?= $review['id'] ?>" title="Approve">
                                                    <iconify-icon icon="mdi:check"></iconify-icon>
                                                </button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm btn-outline-danger delete-review" 
                                                    data-id="<?= $review['id'] ?>" 
                                                    data-title="<?= htmlspecialchars($review['title'] ?: 'Review') ?>"
                                                    title="Delete">
                                                <iconify-icon icon="mdi:delete"></iconify-icon>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <iconify-icon icon="mdi:comment-remove" class="display-4 text-muted mb-3"></iconify-icon>
                                    <h5 class="text-muted">No reviews found</h5>
                                    <p class="text-muted">Try adjusting your search or filters</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the review "<span id="reviewTitle"></span>"?</p>
                <p class="text-danger"><strong>Warning:</strong> This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDelete">Delete Review</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function(){
    let deleteReviewId = null;
    
    // Approve review
    $(document).on('click', '.approve-review', function(){
        const id = $(this).data('id');
        const button = $(this);
        
        // Show loading state
        const originalHtml = button.html();
        button.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon>');
        button.prop('disabled', true);
        
        $.ajax({
            url: 'includes/reviews-action.php',
            method: 'POST',
            data: {
                id: id,
                action: 'approve'
            },
            dataType: 'json',
            success: function(response){
                if(response.success) {
                    showNotification(response.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showNotification(response.message, 'error');
                    button.html(originalHtml);
                    button.prop('disabled', false);
                }
            },
            error: function(){
                showNotification('Network error occurred', 'error');
                button.html(originalHtml);
                button.prop('disabled', false);
            }
        });
    });
    
    // Reject review
    $(document).on('click', '.reject-review', function(){
        const id = $(this).data('id');
        const button = $(this);
        
        // Show loading state
        const originalHtml = button.html();
        button.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon>');
        button.prop('disabled', true);
        
        $.ajax({
            url: 'includes/reviews-action.php',
            method: 'POST',
            data: {
                id: id,
                action: 'reject'
            },
            dataType: 'json',
            success: function(response){
                if(response.success) {
                    showNotification(response.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showNotification(response.message, 'error');
                    button.html(originalHtml);
                    button.prop('disabled', false);
                }
            },
            error: function(){
                showNotification('Network error occurred', 'error');
                button.html(originalHtml);
                button.prop('disabled', false);
            }
        });
    });
    
    // Delete review
    $(document).on('click', '.delete-review', function(){
        deleteReviewId = $(this).data('id');
        const reviewTitle = $(this).data('title');
        $('#reviewTitle').text(reviewTitle);
        $('#deleteModal').modal('show');
    });
    
    $('#confirmDelete').on('click', function(){
        if(!deleteReviewId) return;
        
        const deleteBtn = $(this);
        const originalText = deleteBtn.html();
        
        deleteBtn.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Deleting...');
        deleteBtn.prop('disabled', true);
        
        $.ajax({
            url: 'includes/reviews-action.php',
            method: 'POST',
            data: {
                id: deleteReviewId,
                action: 'delete'
            },
            dataType: 'json',
            success: function(response){
                if(response.success) {
                    showNotification(response.message, 'success');
                    $('#deleteModal').modal('hide');
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    showNotification(response.message, 'error');
                }
                deleteBtn.html(originalText);
                deleteBtn.prop('disabled', false);
                deleteReviewId = null;
            },
            error: function(){
                showNotification('Network error occurred', 'error');
                $('#deleteModal').modal('hide');
                deleteBtn.html(originalText);
                deleteBtn.prop('disabled', false);
                deleteReviewId = null;
            }
        });
    });
    
    function showNotification(message, type) {
        // Remove existing notifications
        $('.alert-notification').remove();
        
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const icon = type === 'success' ? 'mdi:check-circle' : 'mdi:alert-circle';
        
        const notification = $(`
            <div class="alert ${alertClass} alert-notification alert-dismissible fade show position-fixed" style="top: 20px; right: 20px; z-index: 9999; min-width: 300px;">
                <div class="d-flex align-items-center">
                    <iconify-icon icon="${icon}" class="me-2"></iconify-icon>
                    ${message}
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `);
        
        $('body').append(notification);
        
        // Auto remove after 5 seconds
        setTimeout(() => {
            notification.alert('close');
        }, 5000);
    }
});
</script>

<style>
.star-rating {
    display: flex;
    align-items: center;
}
.star-rating iconify-icon {
    font-size: 16px;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>