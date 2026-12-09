<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Define upload directory path
$upload_dir = "uploads/banners/";

// Debug function
function debug_log($message) {
    error_log("BANNER DEBUG: " . $message);
    echo "<!-- DEBUG: " . htmlspecialchars($message) . " -->\n";
}

// Handle form submissions
if ($_POST) {
    debug_log("=== FORM SUBMISSION START ===");
    debug_log("POST data: " . print_r($_POST, true));
    debug_log("FILES data: " . print_r($_FILES, true));
    
    if (isset($_POST['add_banner'])) {
        try {
            debug_log("Starting ADD BANNER process");
            
            // Get form data
            $title = trim($_POST['title']);
            $description = trim($_POST['description'] ?? '');
            $link_url = trim($_POST['link_url'] ?? '');
            $link_text = trim($_POST['link_text'] ?? '');
            $position = $_POST['position'];
            $status = $_POST['status'];
            $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
            $end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
            
            debug_log("Form data extracted - Title: $title, Position: $position");

            // Basic validation
            if (empty($title) || empty($position) || empty($status)) {
                throw new Exception('Please fill all required fields');
            }

            // Handle file upload
            if (empty($_FILES['banner_image']['name'])) {
                throw new Exception('Please select a banner image');
            }

            debug_log("File selected: " . $_FILES['banner_image']['name']);
            debug_log("File error code: " . $_FILES['banner_image']['error']);
            debug_log("File size: " . $_FILES['banner_image']['size']);
            debug_log("Temp file: " . $_FILES['banner_image']['tmp_name']);
            debug_log("Temp file exists: " . (file_exists($_FILES['banner_image']['tmp_name']) ? 'Yes' : 'No'));

            if ($_FILES['banner_image']['error'] !== UPLOAD_ERR_OK) {
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE => 'File too large (php.ini limit)',
                    UPLOAD_ERR_FORM_SIZE => 'File too large (form limit)',
                    UPLOAD_ERR_PARTIAL => 'File upload incomplete',
                    UPLOAD_ERR_NO_FILE => 'No file selected',
                    UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                    UPLOAD_ERR_CANT_WRITE => 'Failed to write to disk',
                    UPLOAD_ERR_EXTENSION => 'PHP extension stopped upload'
                ];
                $error_msg = $upload_errors[$_FILES['banner_image']['error']] ?? 'Unknown upload error';
                throw new Exception('File upload error: ' . $error_msg);
            }

            debug_log("Checking upload directory: " . $upload_dir);
            debug_log("Directory exists: " . (is_dir($upload_dir) ? 'Yes' : 'No'));
            debug_log("Directory writable: " . (is_writable($upload_dir) ? 'Yes' : 'No'));

            if (!is_dir($upload_dir)) {
                debug_log("Attempting to create directory: " . $upload_dir);
                if (!mkdir($upload_dir, 0755, true)) {
                    throw new Exception('Failed to create upload directory. Please manually create: uploads/banners/');
                }
                debug_log("Directory created successfully");
            }

            // Verify directory is writable
            if (!is_writable($upload_dir)) {
                $perms = fileperms($upload_dir);
                throw new Exception('Upload directory is not writable. Current permissions: ' . decoct($perms & 0777));
            }

            $file_extension = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            debug_log("File extension: " . $file_extension);

            if (!in_array($file_extension, $allowed_extensions)) {
                throw new Exception('Invalid file type. Only JPG, JPEG, PNG, GIF, and WEBP are allowed.');
            }

            // Check file size (max 5MB)
            if ($_FILES['banner_image']['size'] > 5 * 1024 * 1024) {
                throw new Exception('File size too large. Maximum size is 5MB.');
            }

            $filename = 'banner_' . time() . '_' . uniqid() . '.' . $file_extension;
            $filepath = $upload_dir . $filename;
            
            debug_log("Target filename: " . $filename);
            debug_log("Target filepath: " . $filepath);

            debug_log("Attempting move_uploaded_file...");
            if (!move_uploaded_file($_FILES['banner_image']['tmp_name'], $filepath)) {
                // Additional debug info
                debug_log("move_uploaded_file FAILED");
                debug_log("Source exists: " . (file_exists($_FILES['banner_image']['tmp_name']) ? 'Yes' : 'No'));
                debug_log("Source readable: " . (is_readable($_FILES['banner_image']['tmp_name']) ? 'Yes' : 'No'));
                debug_log("Target directory writable: " . (is_writable($upload_dir) ? 'Yes' : 'No'));
                debug_log("Target file writable: " . (is_writable($filepath) ? 'Yes' : 'No'));
                
                throw new Exception('Failed to upload image. Please try again.');
            }

            debug_log("File moved successfully to: " . $filepath);
            debug_log("File exists at destination: " . (file_exists($filepath) ? 'Yes' : 'No'));
            debug_log("File size at destination: " . filesize($filepath));

            // Escape data for database
            $escaped_title = $conn->real_escape_string($title);
            $escaped_description = $conn->real_escape_string($description);
            $escaped_link_url = $conn->real_escape_string($link_url);
            $escaped_link_text = $conn->real_escape_string($link_text);

            // Handle NULL dates
            $start_date_sql = $start_date ? "'$start_date'" : 'NULL';
            $end_date_sql = $end_date ? "'$end_date'" : 'NULL';

            // Insert into database
            $sql = "INSERT INTO banners (title, description, image_url, link_url, link_text, position, status, start_date, end_date, created_by) 
                    VALUES ('$escaped_title', '$escaped_description', '$filename', '$escaped_link_url', '$escaped_link_text', '$position', '$status', $start_date_sql, $end_date_sql, '{$_SESSION['admin_id']}')";
            
            debug_log("SQL query: " . $sql);

            if ($conn->query($sql)) {
                $success = "Banner created successfully!";
                debug_log("Banner created in database successfully");
            } else {
                // Delete uploaded file if DB insert failed
                if (file_exists($filepath)) {
                    unlink($filepath);
                    debug_log("Deleted uploaded file due to DB error");
                }
                throw new Exception('Database error: ' . $conn->error);
            }

        } catch (Exception $e) {
            $error = $e->getMessage();
            debug_log("ERROR in add_banner: " . $e->getMessage());
        }
    }
    
    if (isset($_POST['update_banner'])) {
        try {
            debug_log("Starting UPDATE BANNER process");
            
            $id = intval($_POST['id']);
            $title = trim($_POST['title']);
            $description = trim($_POST['description'] ?? '');
            $link_url = trim($_POST['link_url'] ?? '');
            $link_text = trim($_POST['link_text'] ?? '');
            $position = $_POST['position'];
            $status = $_POST['status'];
            $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
            $end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : null;

            // Basic validation
            if (empty($title) || empty($position) || empty($status)) {
                throw new Exception('Please fill all required fields');
            }

            // Handle file upload if new image provided
            $image_sql = '';
            if (!empty($_FILES['banner_image']['name'])) {
                debug_log("New image provided for update");
                
                if ($_FILES['banner_image']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('File upload error: ' . $_FILES['banner_image']['error']);
                }

                if (!is_dir($upload_dir)) {
                    if (!mkdir($upload_dir, 0755, true)) {
                        throw new Exception('Failed to create upload directory. Please manually create: uploads/banners/');
                    }
                }

                $file_extension = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (!in_array($file_extension, $allowed_extensions)) {
                    throw new Exception('Invalid file type. Only JPG, JPEG, PNG, GIF, and WEBP are allowed.');
                }

                // Check file size (max 5MB)
                if ($_FILES['banner_image']['size'] > 5 * 1024 * 1024) {
                    throw new Exception('File size too large. Maximum size is 5MB.');
                }

                $filename = 'banner_' . time() . '_' . uniqid() . '.' . $file_extension;
                $filepath = $upload_dir . $filename;

                if (!move_uploaded_file($_FILES['banner_image']['tmp_name'], $filepath)) {
                    throw new Exception('Failed to upload new image. Please try again.');
                }

                // Get old image for deletion
                $result = $conn->query("SELECT image_url FROM banners WHERE id='$id'");
                if ($result->num_rows > 0) {
                    $old_banner = $result->fetch_assoc();
                    $old_image_path = $upload_dir . $old_banner['image_url'];

                    // Delete old image
                    if (file_exists($old_image_path)) {
                        unlink($old_image_path);
                        debug_log("Deleted old image: " . $old_banner['image_url']);
                    }
                }

                $image_sql = ", image_url='$filename'";
                debug_log("Image updated to: " . $filename);
            }

            // Escape data for database
            $escaped_title = $conn->real_escape_string($title);
            $escaped_description = $conn->real_escape_string($description);
            $escaped_link_url = $conn->real_escape_string($link_url);
            $escaped_link_text = $conn->real_escape_string($link_text);

            // Handle NULL dates
            $start_date_sql = $start_date ? "'$start_date'" : 'NULL';
            $end_date_sql = $end_date ? "'$end_date'" : 'NULL';

            // Update database
            $sql = "UPDATE banners SET 
                    title='$escaped_title', 
                    description='$escaped_description', 
                    link_url='$escaped_link_url', 
                    link_text='$escaped_link_text', 
                    position='$position', 
                    status='$status', 
                    start_date=$start_date_sql, 
                    end_date=$end_date_sql 
                    $image_sql 
                    WHERE id='$id'";

            debug_log("Update SQL: " . $sql);

            if ($conn->query($sql)) {
                $success = "Banner updated successfully!";
                debug_log("Banner updated successfully");
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }

        } catch (Exception $e) {
            $error = $e->getMessage();
            debug_log("ERROR in update_banner: " . $e->getMessage());
        }
    }
    
    if (isset($_POST['delete_banner'])) {
        try {
            debug_log("Starting DELETE BANNER process");
            
            $id = intval($_POST['id']);

            // Get image path before deletion
            $result = $conn->query("SELECT image_url FROM banners WHERE id='$id'");
            if ($result->num_rows > 0) {
                $banner = $result->fetch_assoc();
                $image_path = $upload_dir . $banner['image_url'];

                // Delete image file
                if (file_exists($image_path)) {
                    unlink($image_path);
                    debug_log("Deleted image file: " . $banner['image_url']);
                }
            }

            if ($conn->query("DELETE FROM banners WHERE id='$id'")) {
                $success = "Banner deleted successfully!";
                debug_log("Banner deleted from database");
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }

        } catch (Exception $e) {
            $error = $e->getMessage();
            debug_log("ERROR in delete_banner: " . $e->getMessage());
        }
    }
    
    debug_log("=== FORM SUBMISSION END ===");
}

// Get all banners
$banners = $conn->query("SELECT b.*, a.name as created_by_name 
                        FROM banners b 
                        LEFT JOIN admin_users a ON b.created_by = a.id 
                        ORDER BY b.position, b.created_at DESC");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Banners Management</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addBannerModal">
            <iconify-icon icon="mdi:image-plus" class="me-1"></iconify-icon>
            Add New Banner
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

    <!-- Banners Statistics -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $banners->num_rows ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Banners</div>
                    <iconify-icon icon="mdi:image-multiple" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COUNT(*) FROM banners WHERE status='active' AND (start_date IS NULL OR start_date <= NOW()) AND (end_date IS NULL OR end_date >= NOW())")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Active Banners</div>
                    <iconify-icon icon="mdi:check-circle-outline" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COUNT(*) FROM banners WHERE position='top'")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Top Banners</div>
                    <iconify-icon icon="mdi:arrow-up" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-info" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COUNT(*) FROM banners WHERE position='sidebar'")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Sidebar Banners</div>
                    <iconify-icon icon="mdi:view-sidebar" class="text-info opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <!-- Banners Grid -->
    <div class="row">
        <?php 
        // Reset pointer and loop through banners again
        $banners->data_seek(0);
        while($banner = $banners->fetch_assoc()): 
            $now = time();
            $start = $banner['start_date'] ? strtotime($banner['start_date']) : null;
            $end = $banner['end_date'] ? strtotime($banner['end_date']) : null;
            
            $is_active = $banner['status'] == 'active' && 
                        (!$start || $start <= $now) && 
                        (!$end || $end >= $now);
            
            $status_class = $is_active ? 'success' : 'danger';
            $status_text = $is_active ? 'Active' : 'Inactive';
            
            // Check if image exists
            $image_path = "uploads/banners/" . $banner['image_url'];
            $image_exists = file_exists($image_path);
        ?>
        <div class="col-md-6 col-lg-4 mb-4">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <?php if($image_exists): ?>
                <img src="uploads/banners/<?= $banner['image_url'] ?>" class="card-img-top" alt="<?= htmlspecialchars($banner['title']) ?>" style="height: 200px; object-fit: cover;">
                <?php else: ?>
                <div class="card-img-top bg-light d-flex align-items-center justify-content-center" style="height: 200px; position: relative;">
                    <iconify-icon icon="mdi:image-off" class="text-muted" style="font-size: 3rem;"></iconify-icon>
                    <small class="position-absolute bottom-0 start-0 text-danger p-1 bg-white">Image: <?= $banner['image_url'] ?></small>
                </div>
                <?php endif; ?>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <h6 class="card-title mb-0"><?= htmlspecialchars($banner['title']) ?></h6>
                        <span class="badge bg-<?= $status_class ?>"><?= $status_text ?></span>
                    </div>
                    <p class="card-text text-muted small"><?= htmlspecialchars($banner['description']) ?></p>
                    <div class="mb-2">
                        <small class="text-muted">
                            <strong>Position:</strong> <?= ucfirst($banner['position']) ?><br>
                            <strong>Link:</strong> <?= $banner['link_text'] ?: 'No link' ?>
                        </small>
                    </div>
                    <?php if($banner['start_date'] || $banner['end_date']): ?>
                    <div class="mb-2">
                        <small class="text-muted">
                            <?php if($banner['start_date']): ?>
                            <strong>From:</strong> <?= date('M j, Y', strtotime($banner['start_date'])) ?><br>
                            <?php endif; ?>
                            <?php if($banner['end_date']): ?>
                            <strong>To:</strong> <?= date('M j, Y', strtotime($banner['end_date'])) ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-transparent">
                    <div class="d-flex justify-content-between">
                        <button class="btn btn-sm btn-outline-primary edit-banner-btn" 
                                data-bs-toggle="modal" 
                                data-bs-target="#editBannerModal"
                                data-banner='<?= htmlspecialchars(json_encode($banner), ENT_QUOTES, 'UTF-8') ?>'>
                            <iconify-icon icon="mdi:pencil"></iconify-icon>
                        </button>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="id" value="<?= $banner['id'] ?>">
                            <button type="submit" name="delete_banner" class="btn btn-sm btn-outline-danger" 
                                    onclick="return confirm('Are you sure you want to delete this banner?')">
                                <iconify-icon icon="mdi:delete"></iconify-icon>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
</div>

<!-- Add Banner Modal -->
<div class="modal fade" id="addBannerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Banner Title *</label>
                            <input type="text" name="title" class="form-control" required 
                                   placeholder="e.g., Cartoon Line Launch">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Position *</label>
                            <select name="position" class="form-select" required>
                                <option value="top">Top</option>
                                <option value="middle">Middle</option>
                                <option value="bottom">Bottom</option>
                                <option value="sidebar">Sidebar</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Banner description..."></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Link URL</label>
                            <input type="url" name="link_url" class="form-control" 
                                   placeholder="https://example.com">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Link Text</label>
                            <input type="text" name="link_text" class="form-control" 
                                   placeholder="e.g., Shop Now">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Banner Image *</label>
                            <input type="file" name="banner_image" class="form-control" accept="image/*" required>
                            <small class="text-muted">Max file size: 5MB. Supported: JPG, PNG, GIF, WebP</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_banner" class="btn btn-primary">Create Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Banner Modal -->
<div class="modal fade" id="editBannerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="id" id="edit_banner_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Banner Title *</label>
                            <input type="text" name="title" class="form-control" required id="edit_title">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Position *</label>
                            <select name="position" class="form-select" required id="edit_position">
                                <option value="top">Top</option>
                                <option value="middle">Middle</option>
                                <option value="bottom">Bottom</option>
                                <option value="sidebar">Sidebar</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" id="edit_description"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Link URL</label>
                            <input type="url" name="link_url" class="form-control" id="edit_link_url">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Link Text</label>
                            <input type="text" name="link_text" class="form-control" id="edit_link_text">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control" id="edit_start_date">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-control" id="edit_end_date">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="edit_status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Current Image</label>
                            <div id="current_image_preview" class="mb-2"></div>
                            <label class="form-label">Update Banner Image (Optional)</label>
                            <input type="file" name="banner_image" class="form-control" accept="image/*">
                            <small class="text-muted">Leave empty to keep current image. Max file size: 5MB</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_banner" class="btn btn-primary">Update Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Edit banner modal handler
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-banner-btn');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const banner = JSON.parse(this.getAttribute('data-banner'));
            
            document.getElementById('edit_banner_id').value = banner.id;
            document.getElementById('edit_title').value = banner.title;
            document.getElementById('edit_description').value = banner.description || '';
            document.getElementById('edit_position').value = banner.position;
            document.getElementById('edit_link_url').value = banner.link_url || '';
            document.getElementById('edit_link_text').value = banner.link_text || '';
            document.getElementById('edit_status').value = banner.status;
            document.getElementById('edit_start_date').value = banner.start_date || '';
            document.getElementById('edit_end_date').value = banner.end_date || '';
            
            // Show current image
            const preview = document.getElementById('current_image_preview');
            if (banner.image_url) {
                preview.innerHTML = `<img src="uploads/banners/${banner.image_url}" class="img-thumbnail" style="max-height: 100px;" alt="Current banner">`;
            } else {
                preview.innerHTML = '<div class="text-muted">No image</div>';
            }
        });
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