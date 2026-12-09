<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 

// Check for messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// Get pending reviews count
$pending_count = $conn->query("SELECT COUNT(*) FROM reviews WHERE status = 'pending'")->fetch_row()[0];

// Get pending reviews
$reviews_sql = "
    SELECT r.*, p.name as product_name, p.slug as product_slug, u.name as user_name, u.email as user_email
    FROM reviews r
    LEFT JOIN products p ON r.product_id = p.id
    LEFT JOIN users u ON r.user_id = u.id
    WHERE r.status = 'pending'
    ORDER BY r.created_at DESC
";
$reviews = $conn->query($reviews_sql);
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Pending Reviews (<?= $pending_count ?>)</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">
                <a href="reviews-list.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    Reviews
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Pending Reviews</li>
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

    <div class="card">
        <div class="card-header border-bottom bg-base py-16 px-24 d-flex align-items-center flex-wrap gap-3 justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <span class="text-md fw-medium text-secondary-light mb-0">
                    <?= $pending_count ?> review(s) awaiting approval
                </span>
            </div>
            <div class="d-flex gap-2">
                <a href="reviews-list.php" class="btn btn-secondary text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2">
                    <iconify-icon icon="mdi:arrow-left" class="icon text-xl line-height-1"></iconify-icon>
                    Back to All Reviews
                </a>
            </div>
        </div>

        <div class="card-body p-24">
            <?php if ($reviews->num_rows > 0): ?>
                <div class="row g-4">
                    <?php while($review = $reviews->fetch_assoc()): ?>
                        <div class="col-12">
                            <div class="card border">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <div class="d-flex align-items-start gap-3 mb-3">
                                                <div class="flex-shrink-0">
                                                    <div class="bg-light rounded p-2 text-center" style="width: 60px;">
                                                        <div class="fw-bold text-primary"><?= $review['rating'] ?></div>
                                                        <div class="small text-muted">stars</div>
                                                    </div>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1">
                                                        <a href="../product.php?slug=<?= $review['product_slug'] ?>" target="_blank" class="text-primary text-decoration-none">
                                                            <?= htmlspecialchars($review['product_name']) ?>
                                                        </a>
                                                    </h6>
                                                    <?php if (!empty($review['title'])): ?>
                                                        <h6 class="text-dark mb-2"><?= htmlspecialchars($review['title']) ?></h6>
                                                    <?php endif; ?>
                                                    <p class="text-muted mb-2"><?= htmlspecialchars($review['comment']) ?></p>
                                                    <div class="d-flex align-items-center gap-3 text-muted small">
                                                        <div class="d-flex align-items-center gap-1">
                                                            <iconify-icon icon="mdi:account"></iconify-icon>
                                                            <?= htmlspecialchars($review['user_name']) ?>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-1">
                                                            <iconify-icon icon="mdi:email"></iconify-icon>
                                                            <?= $review['user_email'] ?>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-1">
                                                            <iconify-icon icon="mdi:clock"></iconify-icon>
                                                            <?= date('M j, Y g:i A', strtotime($review['created_at'])) ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="d-flex flex-column gap-2 h-100 justify-content-center">
                                                <div class="star-rating mb-2">
                                                    <?php for($i = 1; $i <= 5; $i++): ?>
                                                        <iconify-icon icon="mdi:star<?= $i <= $review['rating'] ? '' : '-outline' ?>" 
                                                            class="<?= $i <= $review['rating'] ? 'text-warning' : 'text-muted' ?>" 
                                                            style="font-size: 20px;"></iconify-icon>
                                                    <?php endfor; ?>
                                                </div>
                                                <div class="d-flex gap-2">
                                                    <button class="btn btn-success btn-sm flex-fill approve-review" 
                                                            data-id="<?= $review['id'] ?>">
                                                        <iconify-icon icon="mdi:check" class="me-1"></iconify-icon>
                                                        Approve
                                                    </button>
                                                    <button class="btn btn-danger btn-sm flex-fill reject-review" 
                                                            data-id="<?= $review['id'] ?>">
                                                        <iconify-icon icon="mdi:close" class="me-1"></iconify-icon>
                                                        Reject
                                                    </button>
                                                    <button class="btn btn-outline-danger btn-sm delete-review" 
                                                            data-id="<?= $review['id'] ?>" 
                                                            data-title="<?= htmlspecialchars($review['title'] ?: 'Review') ?>">
                                                        <iconify-icon icon="mdi:delete"></iconify-icon>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <iconify-icon icon="mdi:comment-check" class="display-4 text-success mb-3"></iconify-icon>
                    <h5 class="text-success">All caught up!</h5>
                    <p class="text-muted">There are no pending reviews to approve.</p>
                    <a href="reviews-list.php" class="btn btn-primary">
                        <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                        Back to All Reviews
                    </a>
                </div>
            <?php endif; ?>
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
.card {
    transition: transform 0.2s;
}
.card:hover {
    transform: translateY(-2px);
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>