<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 

// Check for messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Categories Management</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Categories</li>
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

    <div class="row">
        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><?= isset($_GET['edit']) ? 'Edit Category' : 'Add New Category' ?></h6>
                </div>
                <div class="card-body">
                    <form id="categoryForm">
                        <?php if(isset($_GET['edit'])): 
                            $edit_id = intval($_GET['edit']);
                            $edit_stmt = $conn->prepare("SELECT * FROM categories WHERE id = ?");
                            $edit_stmt->bind_param('i', $edit_id);
                            $edit_stmt->execute();
                            $category = $edit_stmt->get_result()->fetch_assoc();
                            if (!$category) {
                                header('Location: categories.php');
                                exit;
                            }
                        ?>
                            <input type="hidden" name="category_id" value="<?= $category['id'] ?>">
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label for="name" class="form-label">Category Name *</label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?= htmlspecialchars($category['name'] ?? '') ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= htmlspecialchars($category['description'] ?? '') ?></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="parent_id" class="form-label">Parent Category</label>
                            <select class="form-select" id="parent_id" name="parent_id">
                                <option value="0">No Parent (Main Category)</option>
                                <?php
                                $exclude_id = $category['id'] ?? 0;
                                // Get only main categories (where parent_id is NULL or 0)
                                $parent_cats = $conn->query("
                                    SELECT id, name 
                                    FROM categories 
                                    WHERE (parent_id IS NULL OR parent_id = 0) 
                                    AND id != $exclude_id 
                                    ORDER BY name
                                ");
                                while($parent = $parent_cats->fetch_assoc()): 
                                    $selected = (($category['parent_id'] ?? 0) == $parent['id']) ? 'selected' : '';
                                ?>
                                    <option value="<?= $parent['id'] ?>" <?= $selected ?>>
                                        <?= htmlspecialchars($parent['name']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="active" <?= ($category['status'] ?? 'active') == 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= ($category['status'] ?? '') == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <?php if(isset($_GET['edit'])): ?>
                                <a href="categories.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary">
                                <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                                <?= isset($_GET['edit']) ? 'Update Category' : 'Add Category' ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">All Categories</h6>
                    <div class="d-flex gap-2">
                        <select id="status-filter" class="form-select form-select-sm w-auto">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Parent</th>
                                    <th>Products</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="categories-table">
                                <?php
                                $categories_sql = "
                                    SELECT c.*, 
                                           (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count,
                                           p.name as parent_name
                                    FROM categories c
                                    LEFT JOIN categories p ON c.parent_id = p.id
                                    ORDER BY c.parent_id IS NULL DESC, c.parent_id, c.name
                                ";
                                $categories_result = $conn->query($categories_sql);
                                
                                if ($categories_result->num_rows > 0):
                                    while($cat = $categories_result->fetch_assoc()): 
                                        $parent_display = $cat['parent_name'] ? htmlspecialchars($cat['parent_name']) : 
                                                         (($cat['parent_id'] == 0 || $cat['parent_id'] === NULL) ? 
                                                         '<span class="text-muted">Main Category</span>' : 
                                                         '<span class="text-warning">Parent Deleted</span>');
                                ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($cat['name']) ?></div>
                                                <div class="text-muted small"><?= $cat['slug'] ?></div>
                                            </td>
                                            <td><?= htmlspecialchars($cat['description']) ?: '-' ?></td>
                                            <td><?= $parent_display ?></td>
                                            <td>
                                                <span class="badge bg-primary"><?= $cat['product_count'] ?></span>
                                            </td>
                                            <td>
                                                <span class="badge <?= $cat['status'] == 'active' ? 'bg-success' : 'bg-danger' ?>">
                                                    <?= ucfirst($cat['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <a href="categories.php?edit=<?= $cat['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                                    </a>
                                                    <button class="btn btn-sm btn-outline-warning toggle-status" 
                                                            data-id="<?= $cat['id'] ?>" 
                                                            data-status="<?= $cat['status'] ?>"
                                                            title="<?= $cat['status'] == 'active' ? 'Deactivate' : 'Activate' ?>">
                                                        <iconify-icon icon="mdi:<?= $cat['status'] == 'active' ? 'eye-off' : 'eye' ?>"></iconify-icon>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger delete-category" 
                                                            data-id="<?= $cat['id'] ?>" 
                                                            data-name="<?= htmlspecialchars($cat['name']) ?>"
                                                            title="Delete">
                                                        <iconify-icon icon="mdi:delete"></iconify-icon>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile;
                                else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4 text-muted">
                                            No categories found. Add your first category using the form.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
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
                <p>Are you sure you want to delete "<span id="categoryName"></span>"?</p>
                <p class="text-danger"><strong>Warning:</strong> This action cannot be undone. Products in this category will become uncategorized.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDelete">Delete Category</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function(){
    let deleteCategoryId = null;
    
    // Category form submission
    $('#categoryForm').on('submit', function(e){
        e.preventDefault();
        
        const formData = $(this).serialize();
        const submitBtn = $(this).find('button[type="submit"]');
        const originalText = submitBtn.html();
        
        // Show loading state
        submitBtn.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Saving...');
        submitBtn.prop('disabled', true);
        
        $.ajax({
            url: 'includes/save-category.php',
            method: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response){
                if(response.success) {
                    showNotification(response.message, 'success');
                    setTimeout(() => {
                        window.location.href = 'categories.php';
                    }, 1500);
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error:', error);
                showNotification('Network error occurred. Please try again.', 'error');
            },
            complete: function(){
                submitBtn.html(originalText);
                submitBtn.prop('disabled', false);
            }
        });
    });
    
    // Toggle category status
    $(document).on('click', '.toggle-status', function(){
        const id = $(this).data('id');
        const currentStatus = $(this).data('status');
        const newStatus = currentStatus === 'active' ? 'inactive' : 'active';
        const button = $(this);
        
        // Show loading state
        const originalHtml = button.html();
        button.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon>');
        button.prop('disabled', true);
        
        $.ajax({
            url: 'includes/categories-action.php',
            method: 'POST',
            data: {
                id: id,
                action: 'toggle_status',
                status: newStatus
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
    
    // Delete category
    $(document).on('click', '.delete-category', function(){
        deleteCategoryId = $(this).data('id');
        const categoryName = $(this).data('name');
        $('#categoryName').text(categoryName);
        $('#deleteModal').modal('show');
    });
    
    $('#confirmDelete').on('click', function(){
        if(!deleteCategoryId) return;
        
        const deleteBtn = $(this);
        const originalText = deleteBtn.html();
        
        deleteBtn.html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Deleting...');
        deleteBtn.prop('disabled', true);
        
        $.ajax({
            url: 'includes/categories-action.php',
            method: 'POST',
            data: {
                id: deleteCategoryId,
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
                    $('#deleteModal').modal('hide');
                }
                deleteBtn.html(originalText);
                deleteBtn.prop('disabled', false);
                deleteCategoryId = null;
            },
            error: function(){
                showNotification('Network error occurred', 'error');
                $('#deleteModal').modal('hide');
                deleteBtn.html(originalText);
                deleteBtn.prop('disabled', false);
                deleteCategoryId = null;
            }
        });
    });
    
    // Status filter
    $('#status-filter').on('change', function(){
        const status = $(this).val();
        
        if(status) {
            $('#categories-table tr').each(function(){
                const row = $(this);
                const statusBadge = row.find('.badge');
                if(statusBadge.length) {
                    const rowStatus = statusBadge.text().toLowerCase();
                    if(rowStatus === status) {
                        row.show();
                    } else {
                        row.hide();
                    }
                }
            });
        } else {
            $('#categories-table tr').show();
        }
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
.alert-notification {
    animation: slideInRight 0.3s ease-out;
}

@keyframes slideInRight {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>