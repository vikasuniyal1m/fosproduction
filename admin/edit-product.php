<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Check for messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: products-list.php');
    exit;
}

$product_id = intval($_GET['id']);

// Get product data
$product_sql = "SELECT p.*, c.name as category_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                WHERE p.id = ?";
$stmt = $conn->prepare($product_sql);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
    header('Location: products-list.php');
    exit;
}

// Get product images
$images_sql = "SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, id ASC";
$stmt = $conn->prepare($images_sql);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$images = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get categories for dropdown
$categories = $conn->query("SELECT id, name FROM categories WHERE status='active' ORDER BY name");

// Parse digital files if JSON (for multiple files)
$digital_files = [];
if (!empty($product['digital_file_path'])) {
    $decoded = json_decode($product['digital_file_path'], true);
    if (is_array($decoded)) {
        $digital_files = $decoded;
    } else {
        $digital_files = [$product['digital_file_path']];
    }
}

// Separate banner image from gallery images
$banner_image = null;
$gallery_images = [];
foreach($images as $image) {
    // Check if this is a banner image (by filename pattern)
    if(strpos($image['image_url'], 'banner_') !== false) {
        $banner_image = $image;
    } else {
        $gallery_images[] = $image;
    }
}
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Edit Product</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">
                <a href="products-list.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    Products
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Edit Product</li>
        </ul>
    </div>

    <!-- Display Messages -->
    <?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= $success ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="includes/update-product.php" enctype="multipart/form-data">
                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                
                <div class="row">
                    <!-- Basic Information -->
                    <div class="col-lg-8">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Basic Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="name" class="form-label">Product Name *</label>
                                        <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($product['name']) ?>" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="sku" class="form-label">SKU *</label>
                                        <input type="text" class="form-control" id="sku" name="sku" value="<?= $product['sku'] ?>" required>
                                    </div>
                                </div>
                                
                                <!-- Product Type Radio Buttons -->
                                <div class="mb-3">
                                    <label class="form-label">Product Type *</label>
                                    <div class="d-flex gap-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="is_digital" id="isDigitalNo" value="0" <?= $product['is_digital'] == 0 ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="isDigitalNo">
                                                <iconify-icon icon="mdi:package-variant" class="me-1"></iconify-icon>
                                                Physical Product
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="is_digital" id="isDigitalYes" value="1" <?= $product['is_digital'] == 1 ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="isDigitalYes">
                                                <iconify-icon icon="mdi:file-download" class="me-1"></iconify-icon>
                                                Digital Product
                                            </label>
                                        </div>
                                    </div>
                                    <div class="form-text">Select "Yes" for downloadable products (e-books, software, music, videos, etc.)</div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="short_description" class="form-label">Short Description</label>
                                    <textarea class="form-control" id="short_description" name="short_description" rows="2"><?= htmlspecialchars($product['short_description']) ?></textarea>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Full Description *</label>
                                    <textarea class="form-control" id="description" name="description" rows="6" required><?= htmlspecialchars($product['description']) ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Pricing -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Pricing</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="price" class="form-label">Regular Price ($) *</label>
                                        <input type="number" class="form-control" id="price" name="price" step="0.01" min="0" value="<?= $product['price'] ?>" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="sale_price" class="form-label">Sale Price ($)</label>
                                        <input type="number" class="form-control" id="sale_price" name="sale_price" step="0.01" min="0" value="<?= $product['sale_price'] ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Inventory - Only for Physical Products -->
                        <div class="card mb-4" id="inventorySection" style="<?= $product['is_digital'] == 1 ? 'display: none;' : '' ?>">
                            <div class="card-header">
                                <h6 class="mb-0">Inventory</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="stock_quantity" class="form-label">Stock Quantity</label>
                                        <input type="number" class="form-control" id="stock_quantity" name="stock_quantity" value="<?= $product['stock_quantity'] !== null && $product['stock_quantity'] !== '' ? (int)$product['stock_quantity'] : '' ?>" min="0" placeholder="Optional (unlimited if empty)">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="low_stock_threshold" class="form-label">Low Stock Threshold</label>
                                        <input type="number" class="form-control" id="low_stock_threshold" name="low_stock_threshold" value="<?= $product['low_stock_threshold'] ?>" min="1">
                                        <div class="form-text">Get notified when stock reaches this level</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Banner Image - Only for Digital Products -->
                        <div class="card mb-4" id="bannerImageSection" style="<?= $product['is_digital'] == 0 ? 'display: none;' : '' ?>">
                            <div class="card-header">
                                <h6 class="mb-0">Banner Image (For Digital Products)</h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info mb-3">
                                    <iconify-icon icon="mdi:information" class="me-2"></iconify-icon>
                                    Upload a banner image for your digital product. This will be displayed prominently on the product page.
                                </div>
                                
                                <!-- Existing Banner Image -->
                                <?php if($banner_image): 
                                    $banner_path = "../uploads/products/" . $banner_image['image_url'];
                                    $banner_exists = file_exists($banner_path);
                                ?>
                                <div class="mb-3">
                                    <label class="form-label">Current Banner Image</label>
                                    <div class="position-relative">
                                        <?php if($banner_exists): ?>
                                            <img src="<?= $banner_path ?>" 
                                                 class="img-fluid rounded w-100" 
                                                 style="max-height: 200px; object-fit: cover;"
                                                 alt="Banner Image">
                                        <?php else: ?>
                                            <div class="bg-light rounded d-flex align-items-center justify-content-center" style="height: 150px;">
                                                <iconify-icon icon="mdi:image-broken" class="text-muted" style="font-size: 48px;"></iconify-icon>
                                            </div>
                                        <?php endif; ?>
                                        <div class="mt-2">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="delete_banner_image" id="delete_banner_image" value="1">
                                                <label class="form-check-label text-danger" for="delete_banner_image">
                                                    <iconify-icon icon="mdi:delete" class="me-1"></iconify-icon>
                                                    Delete current banner image
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- New Banner Image -->
                                <div class="mb-3">
                                    <label class="form-label"><?= $banner_image ? 'Replace Banner Image' : 'Upload Banner Image' ?></label>
                                    <input type="file" class="form-control" name="banner_image" id="bannerImage" accept="image/*">
                                    <div class="form-text mt-2">
                                        <iconify-icon icon="mdi:image" class="me-1"></iconify-icon>
                                        Recommended size: 1200x400 pixels. Supported formats: JPG, PNG, GIF, WebP (Max size: 2MB)
                                    </div>
                                </div>
                                <div id="bannerImagePreview" class="mt-3"></div>
                            </div>
                        </div>

                        <!-- Product Images Gallery -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Product Gallery Images</h6>
                            </div>
                            <div class="card-body">
                                <!-- Existing Gallery Images -->
                                <div class="mb-3">
                                    <label class="form-label">Current Gallery Images</label>
                                    <div class="row g-2 mb-3">
                                        <?php foreach($gallery_images as $image): ?>
                                            <div class="col-4 col-md-3" id="image-<?= $image['id'] ?>">
                                                <div class="position-relative">
                                                    <?php 
                                                    $image_path = "../uploads/products/" . $image['image_url'];
                                                    $file_exists = file_exists($image_path);
                                                    ?>
                                                    <?php if($file_exists): ?>
                                                        <img src="<?= $image_path ?>" 
                                                             class="img-thumbnail w-100" 
                                                             style="height: 100px; object-fit: cover;"
                                                             alt="Product image">
                                                    <?php else: ?>
                                                        <div class="bg-light rounded d-flex align-items-center justify-content-center" style="height: 100px;">
                                                            <iconify-icon icon="mdi:image-broken" class="text-muted" style="font-size: 32px;"></iconify-icon>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="position-absolute top-0 start-0 p-1">
                                                        <?php if($image['is_primary']): ?>
                                                            <span class="badge bg-primary small-badge">Primary</span>
                                                        <?php else: ?>
                                                            <button type="button" 
                                                                    class="btn btn-sm btn-primary small-badge set-primary-btn" 
                                                                    data-id="<?= $image['id'] ?>"
                                                                    data-product="<?= $product['id'] ?>">
                                                                Set Primary
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                    <button type="button" 
                                                            class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 rounded-circle delete-image-btn" 
                                                            data-id="<?= $image['id'] ?>"
                                                            data-product="<?= $product['id'] ?>"
                                                            data-url="<?= $image['image_url'] ?>"
                                                            style="width: 25px; height: 25px; padding: 0; line-height: 1;"
                                                            title="Delete Image">
                                                        <iconify-icon icon="mdi:close" style="font-size: 14px;"></iconify-icon>
                                                    </button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if(empty($gallery_images)): ?>
                                            <div class="col-12 text-center py-3">
                                                <p class="text-muted">No gallery images available</p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- New Gallery Images -->
                                <div class="mb-3">
                                    <label class="form-label">Add New Gallery Images</label>
                                    <input type="file" class="form-control" name="additional_images[]" id="newImages" multiple accept="image/*">
                                    <div class="form-text">You can select multiple images. Supported formats: JPG, PNG, GIF, WebP (Max 5MB per image)</div>
                                </div>
                                <div id="newImagePreview" class="d-flex flex-wrap gap-3 mt-3"></div>
                            </div>
                        </div>

                        <!-- Digital Product Files - Only for Digital Products -->
                        <div class="card mb-4" id="digitalFileSection" style="<?= $product['is_digital'] == 0 ? 'display: none;' : '' ?>">
                            <div class="card-header">
                                <h6 class="mb-0">Digital Product Files</h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info mb-3">
                                    <iconify-icon icon="mdi:information" class="me-2"></iconify-icon>
                                    Upload digital files for your product. You can select multiple files at once.
                                </div>
                                
                                <!-- Existing Digital Files -->
                                <?php if(!empty($digital_files)): ?>
                                <div class="mb-3">
                                    <label class="form-label">Current Digital Files</label>
                                    <?php foreach($digital_files as $index => $file): 
                                        $fileExtension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                                        $icon = 'mdi:file';
                                        $fileType = 'File';
                                        
                                        if ($fileExtension === 'pdf') {
                                            $icon = 'mdi:file-pdf';
                                            $fileType = 'PDF Document';
                                        } elseif ($fileExtension === 'zip') {
                                            $icon = 'mdi:file-zip';
                                            $fileType = 'ZIP Archive';
                                        } elseif ($fileExtension === 'mp3') {
                                            $icon = 'mdi:music';
                                            $fileType = 'Audio File';
                                        } elseif ($fileExtension === 'mp4') {
                                            $icon = 'mdi:video';
                                            $fileType = 'Video File';
                                        } elseif (in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                                            $icon = 'mdi:file-image';
                                            $fileType = 'Image File';
                                        } elseif (in_array($fileExtension, ['doc', 'docx'])) {
                                            $icon = 'mdi:file-word';
                                            $fileType = 'Word Document';
                                        }
                                        
                                        $filePath = '../uploads/digital_products/' . $file;
                                        $fileExists = file_exists($filePath);
                                        $fileSize = $fileExists ? filesize($filePath) : 0;
                                        $fileSizeMB = $fileExists ? number_format($fileSize / (1024 * 1024), 2) : 0;
                                    ?>
                                    <div class="alert alert-info d-flex align-items-center gap-3 mb-2" id="digital-file-<?= $index ?>">
                                        <iconify-icon icon="<?= $icon ?>" class="text-primary" style="font-size: 1.5rem;"></iconify-icon>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold"><?= htmlspecialchars($file) ?></div>
                                            <small class="text-muted"><?= $fileType ?><?= $fileExists ? ' • ' . $fileSizeMB . ' MB' : '' ?></small>
                                        </div>
                                        <?php if($fileExists): ?>
                                        <a href="../uploads/digital_products/<?= htmlspecialchars($file) ?>" 
                                           target="_blank" 
                                           class="btn btn-sm btn-primary">
                                            <iconify-icon icon="mdi:download"></iconify-icon>
                                        </a>
                                        <?php endif; ?>
                                        <div class="form-check">
                                            <input class="form-check-input delete-digital-file" type="checkbox" name="delete_digital_files[]" value="<?= $index ?>" id="delete_file_<?= $index ?>">
                                            <label class="form-check-label small" for="delete_file_<?= $index ?>">Delete</label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- New Digital Files -->
                                <div class="mb-3">
                                    <label class="form-label"><?= !empty($digital_files) ? 'Add More Files' : 'Upload Digital Files' ?></label>
                                    <input type="file" class="form-control" name="digital_files[]" id="digital_files" multiple accept=".mp3,.mp4,.pdf,.zip,.jpg,.jpeg,.png,.doc,.docx">
                                    <div class="form-text mt-2">
                                        <iconify-icon icon="mdi:file-multiple" class="me-1"></iconify-icon>
                                        You can select multiple files at once. Supported formats: MP3, MP4, PDF, ZIP, JPG, PNG, DOC, DOCX (Max per file: 100MB)
                                    </div>
                                </div>
                                <div id="multipleFilePreview" class="mt-3"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar -->
                    <div class="col-lg-4">
                        <!-- Categories & Status -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Product Organization</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label for="category_id" class="form-label">Category *</label>
                                    <select class="form-select" id="category_id" name="category_id" required>
                                        <option value="">Select Category</option>
                                        <?php 
                                        $categories->data_seek(0);
                                        while($cat = $categories->fetch_assoc()): ?>
                                            <option value="<?= $cat['id'] ?>" <?= $cat['id'] == $product['category_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['name']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="status" class="form-label">Status *</label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="active" <?= $product['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                                        <option value="inactive" <?= $product['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                        <option value="draft" <?= $product['status'] == 'draft' ? 'selected' : '' ?>>Draft</option>
                                    </select>
                                </div>
                                
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="featured" name="featured" value="1" <?= $product['featured'] ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="featured">Featured Product</label>
                                </div>
                            </div>
                        </div>

                        <!-- SEO Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">SEO Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label for="meta_title" class="form-label">Meta Title</label>
                                    <input type="text" class="form-control" id="meta_title" name="meta_title" value="<?= htmlspecialchars($product['meta_title']) ?>" maxlength="60">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="meta_description" class="form-label">Meta Description</label>
                                    <textarea class="form-control" id="meta_description" name="meta_description" rows="3" maxlength="160"><?= htmlspecialchars($product['meta_description']) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 justify-content-end pt-4 border-top">
                    <a href="products-list.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                        Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Toggle sections based on product type
document.querySelectorAll('input[name="is_digital"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const inventorySection = document.getElementById('inventorySection');
        const digitalFileSection = document.getElementById('digitalFileSection');
        const bannerImageSection = document.getElementById('bannerImageSection');
        const stockInput = document.getElementById('stock_quantity');
        
        if (this.value === '0') { // Physical product
            if (inventorySection) inventorySection.style.display = 'block';
            if (digitalFileSection) digitalFileSection.style.display = 'none';
            if (bannerImageSection) bannerImageSection.style.display = 'none';
            if (stockInput) stockInput.required = true;
        } else { // Digital product
            if (inventorySection) inventorySection.style.display = 'none';
            if (digitalFileSection) digitalFileSection.style.display = 'block';
            if (bannerImageSection) bannerImageSection.style.display = 'block';
            if (stockInput) stockInput.required = false;
        }
    });
});

// Banner image preview
document.getElementById('bannerImage')?.addEventListener('change', function(e) {
    const preview = document.getElementById('bannerImagePreview');
    preview.innerHTML = '';
    
    if (this.files && this.files.length > 0) {
        const file = this.files[0];
        
        if (!file.type.startsWith('image/')) {
            showNotification('Please select an image file for banner', 'error');
            this.value = '';
            return;
        }
        
        if (file.size > 2 * 1024 * 1024) {
            showNotification('Banner image size must be less than 2MB', 'error');
            this.value = '';
            return;
        }
        
        const reader = new FileReader();
        reader.onload = function(e) {
            const div = document.createElement('div');
            div.className = 'position-relative';
            div.innerHTML = `
                <img src="${e.target.result}" class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 rounded-circle" 
                        style="width: 30px; height: 30px;"
                        onclick="this.parentElement.remove(); document.getElementById('bannerImage').value = '';">
                    <iconify-icon icon="mdi:close" style="font-size: 16px;"></iconify-icon>
                </button>
            `;
            preview.appendChild(div);
        }
        reader.readAsDataURL(file);
    }
});

// Delete image via AJAX
$(document).on('click', '.delete-image-btn', function() {
    const btn = $(this);
    const imageId = btn.data('id');
    const productId = btn.data('product');
    const imageUrl = btn.data('url');
    
    if (confirm('Are you sure you want to delete this image?')) {
        $.ajax({
            url: 'includes/manage-product-images.php',
            method: 'POST',
            data: {
                action: 'delete',
                id: imageId,
                product_id: productId,
                image_url: imageUrl
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#image-' + imageId).remove();
                    showNotification('Image deleted successfully!', 'success');
                    
                    if ($('.delete-image-btn').length === 0) {
                        location.reload();
                    }
                } else {
                    showNotification(response.message || 'Error deleting image', 'error');
                }
            },
            error: function() {
                showNotification('Network error occurred', 'error');
            }
        });
    }
});

// Set primary image via AJAX
$(document).on('click', '.set-primary-btn', function() {
    const btn = $(this);
    const imageId = btn.data('id');
    const productId = btn.data('product');
    
    $.ajax({
        url: 'includes/manage-product-images.php',
        method: 'POST',
        data: {
            action: 'set_primary',
            id: imageId,
            product_id: productId
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                showNotification('Primary image updated successfully!', 'success');
                setTimeout(() => {
                    location.reload();
                }, 1000);
            } else {
                showNotification(response.message || 'Error setting primary image', 'error');
            }
        },
        error: function() {
            showNotification('Network error occurred', 'error');
        }
    });
});

// New gallery images preview
document.getElementById('newImages')?.addEventListener('change', function(e) {
    const preview = document.getElementById('newImagePreview');
    preview.innerHTML = '';
    
    if (this.files) {
        Array.from(this.files).forEach((file, index) => {
            if (!file.type.startsWith('image/')) {
                showNotification('Please select only image files', 'error');
                return;
            }
            
            if (file.size > 5 * 1024 * 1024) {
                showNotification(`${file.name} is too large. Max 5MB per image.`, 'error');
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                const div = document.createElement('div');
                div.className = 'image-preview-item position-relative';
                div.innerHTML = `
                    <img src="${e.target.result}" class="rounded" style="width: 100px; height: 100px; object-fit: cover;">
                    <div class="position-absolute bottom-0 start-0 end-0 bg-dark bg-opacity-75 text-white text-center small p-1" style="font-size: 10px;">
                        ${file.name.length > 20 ? file.name.substring(0, 17) + '...' : file.name}
                    </div>
                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 rounded-circle" 
                            style="width: 25px; height: 25px; padding: 0; line-height: 1;"
                            onclick="this.parentElement.remove()">
                        <iconify-icon icon="mdi:close" style="font-size: 14px;"></iconify-icon>
                    </button>
                `;
                preview.appendChild(div);
            }
            reader.readAsDataURL(file);
        });
    }
});

// Multiple digital files preview
document.getElementById('digital_files')?.addEventListener('change', function(e) {
    const preview = document.getElementById('multipleFilePreview');
    preview.innerHTML = '';
    
    if (this.files && this.files.length > 0) {
        Array.from(this.files).forEach((file, index) => {
            const fileExtension = file.name.split('.').pop().toLowerCase();
            const fileSize = (file.size / (1024 * 1024)).toFixed(2);
            
            if (file.size > 100 * 1024 * 1024) {
                showNotification(`${file.name} exceeds 100MB limit`, 'error');
                return;
            }
            
            let icon = 'mdi:file';
            let fileType = 'File';
            
            if (fileExtension === 'pdf') {
                icon = 'mdi:file-pdf';
                fileType = 'PDF Document';
            } else if (fileExtension === 'zip') {
                icon = 'mdi:file-zip';
                fileType = 'ZIP Archive';
            } else if (fileExtension === 'mp3') {
                icon = 'mdi:music';
                fileType = 'Audio File';
            } else if (fileExtension === 'mp4') {
                icon = 'mdi:video';
                fileType = 'Video File';
            } else if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(fileExtension)) {
                icon = 'mdi:file-image';
                fileType = 'Image File';
            } else if (['doc', 'docx'].includes(fileExtension)) {
                icon = 'mdi:file-word';
                fileType = 'Word Document';
            }
            
            const div = document.createElement('div');
            div.className = 'alert alert-info d-flex align-items-center gap-3 mb-2';
            div.innerHTML = `
                <iconify-icon icon="${icon}" class="text-primary" style="font-size: 1.5rem;"></iconify-icon>
                <div class="flex-grow-1">
                    <div class="fw-semibold">${file.name}</div>
                    <small class="text-muted">${fileType} • ${fileSize} MB</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.alert').remove();">
                    <iconify-icon icon="mdi:close"></iconify-icon>
                </button>
            `;
            preview.appendChild(div);
        });
    }
});

function showNotification(message, type) {
    const existingNotifications = document.querySelectorAll('.alert-notification');
    existingNotifications.forEach(notification => notification.remove());
    
    const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
    const icon = type === 'success' ? 'mdi:check-circle' : 'mdi:alert-circle';
    
    const notification = document.createElement('div');
    notification.className = `alert ${alertClass} alert-notification position-fixed top-0 end-0 m-4`;
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    notification.innerHTML = `
        <div class="d-flex align-items-center">
            <iconify-icon icon="${icon}" class="me-2"></iconify-icon>
            ${message}
        </div>
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 5000);
}
</script>

<style>
.small-badge {
    font-size: 0.6rem;
    padding: 0.1em 0.3em;
}

.image-preview-item {
    transition: transform 0.2s;
    position: relative;
}

.image-preview-item:hover {
    transform: scale(1.05);
}

.alert-notification {
    animation: slideInRight 0.3s ease-out;
    z-index: 9999;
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

.delete-image-btn, .set-primary-btn {
    cursor: pointer;
    transition: all 0.2s;
}

.delete-image-btn:hover {
    background-color: #dc3545 !important;
    transform: scale(1.1);
}

.set-primary-btn:hover {
    background-color: #0b5ed7 !important;
    transform: scale(1.05);
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>