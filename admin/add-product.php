<?php 
include 'includes/admin-auth.php';
$minimal_layout = true;
include 'partials/layouts/layoutTop.php'; 

// Get categories for dropdown
$categories = $conn->query("SELECT id, name FROM categories WHERE status='active' ORDER BY name");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Add New Product</h6>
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
            <li class="fw-medium">Add Product</li>
        </ul>
    </div>

    <div class="card">
        <div class="card-body">
            <form id="productForm" method="POST" action="includes/save-product.php" enctype="multipart/form-data">
                <div class="row">
                    <div class="col-lg-8">
                        <!-- Basic Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Basic Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Product Name *</label>
                                        <input type="text" class="form-control" name="name" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">SKU *</label>
                                        <input type="text" class="form-control" name="sku" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Is Digital Product? *</label>
                                        <div class="d-flex gap-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="is_digital" id="isDigitalNo" value="0" checked>
                                                <label class="form-check-label" for="isDigitalNo">
                                                    <iconify-icon icon="mdi:package-variant" class="me-1"></iconify-icon>
                                                    No (Physical Product)
                                                </label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="is_digital" id="isDigitalYes" value="1">
                                                <label class="form-check-label" for="isDigitalYes">
                                                    <iconify-icon icon="mdi:file-download" class="me-1"></iconify-icon>
                                                    Yes (Digital Product)
                                                </label>
                                            </div>
                                        </div>
                                        <div class="form-text">Select "Yes" for downloadable products (e-books, software, music, videos, etc.)</div>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Short Description</label>
                                        <textarea class="form-control" name="short_description" rows="2"></textarea>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Full Description *</label>
                                        <textarea class="form-control" name="description" rows="4" required></textarea>
                                    </div>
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
                                        <label class="form-label">Regular Price ($) *</label>
                                        <input type="number" class="form-control" name="price" step="0.01" min="0" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Sale Price ($)</label>
                                        <input type="number" class="form-control" name="sale_price" step="0.01" min="0">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Inventory -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Inventory</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Stock Quantity</label>
                                        <input type="number" class="form-control" name="stock_quantity" min="0" placeholder="Optional">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Low Stock Threshold</label>
                                        <input type="number" class="form-control" name="low_stock_threshold" min="1" value="5">
                                        <div class="form-text">Get notified when stock reaches this level</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Product Images - Works for both Physical and Digital -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Product Images (Gallery)</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Upload Gallery Images (JPG, PNG, GIF, WebP)</label>
                                    <input type="file" class="form-control" name="images[]" id="productImages" multiple accept="image/*">
                                    <div class="form-text mt-2">
                                        <iconify-icon icon="mdi:information" class="me-1"></iconify-icon>
                                        You can select multiple images. First image will be set as primary. 
                                        Supported formats: JPG, PNG, GIF, WebP (Max size: 5MB per image)
                                    </div>
                                </div>
                                <div id="imagePreview" class="d-flex flex-wrap gap-3 mt-3"></div>
                            </div>
                        </div>

                        <!-- Banner Image - Only for Digital Products -->
                        <div class="card mb-4" id="bannerImageSection" style="display: none;">
                            <div class="card-header">
                                <h6 class="mb-0">Banner Image (For Digital Products)</h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info mb-3">
                                    <iconify-icon icon="mdi:information" class="me-2"></iconify-icon>
                                    Upload a banner image for your digital product. This will be displayed prominently on the product page.
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Upload Banner Image</label>
                                    <input type="file" class="form-control" name="banner_image" id="bannerImage" accept="image/*">
                                    <div class="form-text mt-2">
                                        <iconify-icon icon="mdi:image" class="me-1"></iconify-icon>
                                        Recommended size: 1200x400 pixels. Supported formats: JPG, PNG, GIF, WebP (Max size: 2MB)
                                    </div>
                                </div>
                                <div id="bannerImagePreview" class="mt-3"></div>
                            </div>
                        </div>

                        <!-- Digital Product Files - Only shows when Digital is selected -->
                        <div class="card mb-4" id="digitalFileSection" style="display: none;">
                            <div class="card-header">
                                <h6 class="mb-0">Digital Product Files</h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info mb-3">
                                    <iconify-icon icon="mdi:information" class="me-2"></iconify-icon>
                                    Upload digital files for your product. You can select multiple files at once.
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Upload Digital Files (Select Multiple)</label>
                                    <input type="file" class="form-control" name="digital_files[]" id="digital_files" multiple accept=".mp3,.mp4,.pdf,.zip,.jpg,.jpeg,.png,.doc,.docx">
                                    <div class="form-text mt-2">
                                        <iconify-icon icon="mdi:file-multiple" class="me-1"></iconify-icon>
                                        You can select multiple files at once. Supported formats: MP3, MP4, PDF, ZIP, JPG, PNG, DOC, DOCX (Max per file: 100MB). Large videos upload with a progress bar — time depends on your internet speed.
                                    </div>
                                </div>
                                <div id="multipleFilePreview" class="mt-3"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- Product Organization -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Product Organization</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Category *</label>
                                    <select class="form-select" name="category_id" required>
                                        <option value="">Select Category</option>
                                        <?php while($cat = $categories->fetch_assoc()): ?>
                                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Status *</label>
                                    <select class="form-select" name="status" required>
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                        <option value="draft">Draft</option>
                                    </select>
                                </div>
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" name="featured" value="1">
                                    <label class="form-check-label">Featured Product</label>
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
                                    <label class="form-label">Meta Title</label>
                                    <input type="text" class="form-control" name="meta_title" maxlength="60">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Meta Description</label>
                                    <textarea class="form-control" name="meta_description" rows="3" maxlength="160"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Product Variants -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Product Variants</h6>
                            </div>
                            <div class="card-body">
                                <div id="variantsContainer">
                                    <div class="variant-item mb-3 p-3 border rounded">
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <input type="text" class="form-control form-control-sm" name="variants[0][size]" placeholder="Size">
                                            </div>
                                            <div class="col-6">
                                                <input type="text" class="form-control form-control-sm" name="variants[0][color]" placeholder="Color">
                                            </div>
                                            <div class="col-6">
                                                <input type="number" class="form-control form-control-sm" name="variants[0][price]" placeholder="Price" step="0.01">
                                            </div>
                                            <div class="col-6">
                                                <input type="number" class="form-control form-control-sm" name="variants[0][stock]" placeholder="Stock" min="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="addVariant()">
                                    <iconify-icon icon="mdi:plus" class="me-1"></iconify-icon>
                                    Add Variant
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 justify-content-end">
                    <a href="products-list.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                        Save Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Upload progress overlay (large digital files) -->
<div id="uploadOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-none" style="background: rgba(0,0,0,0.55); z-index: 10000;">
    <div class="d-flex align-items-center justify-content-center h-100 p-3">
        <div class="card shadow-lg" style="min-width: 320px; max-width: 480px; width: 100%;">
            <div class="card-body p-4">
                <h6 class="fw-semibold mb-2" id="uploadOverlayTitle">Uploading product...</h6>
                <p class="text-muted small mb-3" id="uploadOverlayText">Please keep this page open until upload completes.</p>
                <div class="progress mb-2" style="height: 10px;">
                    <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                </div>
                <div class="d-flex justify-content-between small text-muted">
                    <span id="uploadProgressPercent">0%</span>
                    <span id="uploadProgressFile"></span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let variantCount = 1;

// Toggle sections based on radio selection
document.querySelectorAll('input[name="is_digital"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const digitalFileSection = document.getElementById('digitalFileSection');
        const bannerImageSection = document.getElementById('bannerImageSection');
        
        if (this.value === '1') {
            digitalFileSection.style.display = 'block';
            bannerImageSection.style.display = 'block';
        } else {
            digitalFileSection.style.display = 'none';
            bannerImageSection.style.display = 'none';
            // Clear inputs when switching to physical
            document.getElementById('digital_files').value = '';
            document.getElementById('multipleFilePreview').innerHTML = '';
            document.getElementById('bannerImage').value = '';
            document.getElementById('bannerImagePreview').innerHTML = '';
        }
    });
});

// Image preview for multiple images (Gallery) — blob URLs are instant vs FileReader
document.getElementById('productImages').addEventListener('change', function() {
    const preview = document.getElementById('imagePreview');
    preview.querySelectorAll('img[data-blob]').forEach(img => URL.revokeObjectURL(img.src));
    preview.innerHTML = '';

    if (!this.files) return;

    Array.from(this.files).forEach((file, index) => {
        if (!file.type.startsWith('image/')) {
            showNotification('Please select only image files', 'error');
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            showNotification(`${file.name} is too large. Max 5MB per image.`, 'error');
            return;
        }

        const objectUrl = URL.createObjectURL(file);
        const div = document.createElement('div');
        div.className = 'image-preview-item position-relative';
        div.innerHTML = `
            <img src="${objectUrl}" data-blob="1" class="rounded" style="width: 120px; height: 120px; object-fit: cover; border: 2px solid #dee2e6;">
            <div class="position-absolute bottom-0 start-0 end-0 bg-dark bg-opacity-75 text-white text-center small p-1" style="font-size: 10px;">
                ${file.name.length > 20 ? file.name.substring(0, 17) + '...' : file.name}
            </div>
            ${index === 0 ? '<span class="position-absolute top-0 start-0 badge bg-primary m-1">Primary</span>' : ''}
            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 rounded-circle"
                    style="width: 25px; height: 25px; padding: 0; line-height: 1;"
                    onclick="removeImage(this, ${index})">
                <iconify-icon icon="mdi:close" style="font-size: 14px;"></iconify-icon>
            </button>
        `;
        preview.appendChild(div);
    });
});

// Function to remove image from preview and input
function removeImage(button, index) {
    const input = document.getElementById('productImages');
    const dt = new DataTransfer();
    const files = Array.from(input.files);
    
    files.forEach((file, i) => {
        if (i !== index) {
            dt.items.add(file);
        }
    });
    
    input.files = dt.files;
    button.closest('.image-preview-item').remove();
    
    // Update primary badge if needed
    if (index === 0 && input.files.length > 0) {
        const preview = document.getElementById('imagePreview');
        const firstImage = preview.querySelector('.image-preview-item');
        if (firstImage) {
            const existingBadge = firstImage.querySelector('.badge');
            if (!existingBadge) {
                const badge = document.createElement('span');
                badge.className = 'position-absolute top-0 start-0 badge bg-primary m-1';
                badge.textContent = 'Primary';
                firstImage.appendChild(badge);
            }
        }
    }
}

// Banner image preview
document.getElementById('bannerImage').addEventListener('change', function(e) {
    const preview = document.getElementById('bannerImagePreview');
    preview.innerHTML = '';
    
    if (this.files && this.files.length > 0) {
        const file = this.files[0];
        
        if (!file.type.startsWith('image/')) {
            showNotification('Please select an image file for banner', 'error');
            this.value = '';
            return;
        }
        
        // Validate image size (max 2MB)
        if (file.size > 2 * 1024 * 1024) {
            showNotification('Banner image size must be less than 2MB', 'error');
            this.value = '';
            return;
        }
        
        const objectUrl = URL.createObjectURL(file);
        const div = document.createElement('div');
        div.className = 'position-relative';
        div.innerHTML = `
            <img src="${objectUrl}" data-blob="1" class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 rounded-circle"
                    style="width: 30px; height: 30px;"
                    onclick="URL.revokeObjectURL(this.previousElementSibling.src); this.parentElement.remove(); document.getElementById('bannerImage').value = '';">
                <iconify-icon icon="mdi:close" style="font-size: 16px;"></iconify-icon>
            </button>
        `;
        preview.appendChild(div);
    }
});

// Multiple digital files preview
document.getElementById('digital_files').addEventListener('change', function(e) {
    const preview = document.getElementById('multipleFilePreview');
    preview.innerHTML = '';
    
    if (this.files && this.files.length > 0) {
        Array.from(this.files).forEach((file, index) => {
            const fileExtension = file.name.split('.').pop().toLowerCase();
            const fileSize = (file.size / (1024 * 1024)).toFixed(2);
            
            // Validate file size (max 100MB)
            if (file.size > 100 * 1024 * 1024) {
                showNotification(`${file.name} exceeds 100MB limit`, 'error');
                return;
            }
            
            // Get file icon based on extension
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
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDigitalFile(this, ${index})">
                    <iconify-icon icon="mdi:close"></iconify-icon>
                </button>
            `;
            preview.appendChild(div);
        });
    }
});

// Function to remove digital file
function removeDigitalFile(button, index) {
    const input = document.getElementById('digital_files');
    const dt = new DataTransfer();
    const files = Array.from(input.files);
    
    files.forEach((file, i) => {
        if (i !== index) {
            dt.items.add(file);
        }
    });
    
    input.files = dt.files;
    button.closest('.alert').remove();
}

// Add variant function
function addVariant() {
    const container = document.getElementById('variantsContainer');
    const variantHtml = `
        <div class="variant-item mb-3 p-3 border rounded position-relative">
            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2" onclick="removeVariant(this)">
                <iconify-icon icon="mdi:close"></iconify-icon>
            </button>
            <div class="row g-2">
                <div class="col-6">
                    <input type="text" class="form-control form-control-sm" name="variants[${variantCount}][size]" placeholder="Size">
                </div>
                <div class="col-6">
                    <input type="text" class="form-control form-control-sm" name="variants[${variantCount}][color]" placeholder="Color">
                </div>
                <div class="col-6">
                    <input type="number" class="form-control form-control-sm" name="variants[${variantCount}][price]" placeholder="Price" step="0.01">
                </div>
                <div class="col-6">
                    <input type="number" class="form-control form-control-sm" name="variants[${variantCount}][stock]" placeholder="Stock" min="0">
                </div>
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', variantHtml);
    variantCount++;
}

// Remove variant function
function removeVariant(button) {
    button.closest('.variant-item').remove();
}

function getDigitalFilesList() {
    const input = document.getElementById('digital_files');
    return input.files ? Array.from(input.files) : [];
}

function buildFormDataExcludingDigital(form) {
    const fd = new FormData();
    const entries = new FormData(form);
    for (const [key, value] of entries.entries()) {
        if (key !== 'digital_files[]') {
            fd.append(key, value);
        }
    }
    fd.append('skip_digital', '1');
    return fd;
}

function showUploadOverlay(show) {
    document.getElementById('uploadOverlay').classList.toggle('d-none', !show);
}

function setUploadProgress(percent, title, fileLabel) {
    const p = Math.min(100, Math.max(0, Math.round(percent)));
    document.getElementById('uploadProgressBar').style.width = p + '%';
    document.getElementById('uploadProgressPercent').textContent = p + '%';
    if (title) document.getElementById('uploadOverlayTitle').textContent = title;
    if (fileLabel !== undefined) document.getElementById('uploadProgressFile').textContent = fileLabel;
}

function xhrUpload(url, formData, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.upload.addEventListener('progress', (e) => {
            if (e.lengthComputable && onProgress) {
                onProgress(e.loaded, e.total);
            }
        });
        xhr.onload = () => {
            let data;
            try {
                data = JSON.parse(xhr.responseText);
            } catch (err) {
                reject(new Error('Invalid server response'));
                return;
            }
            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(data);
            } else {
                reject(new Error(data.message || 'Upload failed'));
            }
        };
        xhr.onerror = () => reject(new Error('Network error during upload'));
        xhr.ontimeout = () => reject(new Error('Upload timed out'));
        xhr.timeout = 0;
        xhr.send(formData);
    });
}

async function uploadDigitalFiles(productId, files) {
    const totalBytes = files.reduce((sum, f) => sum + f.size, 0);
    let uploadedBytes = 0;

    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const fileStart = uploadedBytes;

        setUploadProgress(
            10 + (fileStart / totalBytes) * 85,
            'Uploading digital file ' + (i + 1) + ' of ' + files.length,
            file.name
        );

        const fd = new FormData();
        fd.append('product_id', productId);
        fd.append('digital_file', file);

        const result = await xhrUpload('includes/upload-digital-file.php', fd, (loaded, total) => {
            const overall = fileStart + loaded;
            setUploadProgress(
                10 + (overall / totalBytes) * 85,
                'Uploading digital file ' + (i + 1) + ' of ' + files.length,
                file.name + ' (' + formatFileSize(loaded) + ' / ' + formatFileSize(total) + ')'
            );
        });

        if (!result.success) {
            throw new Error(result.message || 'Failed to upload ' + file.name);
        }

        uploadedBytes += file.size;
    }
}

function formatFileSize(bytes) {
    if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return bytes + ' B';
}

// Form submission
document.getElementById('productForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const form = this;
    const name = form.querySelector('input[name="name"]').value.trim();
    const sku = form.querySelector('input[name="sku"]').value.trim();
    const price = form.querySelector('input[name="price"]').value;
    const category = form.querySelector('select[name="category_id"]').value;
    const description = form.querySelector('textarea[name="description"]').value.trim();
    const isDigital = form.querySelector('input[name="is_digital"]:checked').value;
    const digitalFiles = getDigitalFilesList();
    const useSeparateDigitalUpload = isDigital === '1' && digitalFiles.length > 0;

    if (!name) {
        showNotification('Product name is required', 'error');
        form.querySelector('input[name="name"]').focus();
        return;
    }
    if (!sku) {
        showNotification('SKU is required', 'error');
        form.querySelector('input[name="sku"]').focus();
        return;
    }
    if (!price || price <= 0) {
        showNotification('Valid price is required', 'error');
        form.querySelector('input[name="price"]').focus();
        return;
    }
    if (!category) {
        showNotification('Category is required', 'error');
        form.querySelector('select[name="category_id"]').focus();
        return;
    }
    if (!description) {
        showNotification('Product description is required', 'error');
        form.querySelector('textarea[name="description"]').focus();
        return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Saving...';
    submitBtn.disabled = true;

    if (useSeparateDigitalUpload) {
        showUploadOverlay(true);
        setUploadProgress(0, 'Saving product details...', '');
    }

    try {
        const saveFormData = useSeparateDigitalUpload
            ? buildFormDataExcludingDigital(form)
            : new FormData(form);

        const saveData = await xhrUpload('includes/save-product.php', saveFormData, (loaded, total) => {
            if (useSeparateDigitalUpload && total > 0) {
                setUploadProgress((loaded / total) * 8, 'Saving product details...', '');
            }
        });

        if (!saveData.success) {
            throw new Error(saveData.message || 'Error adding product');
        }

        if (useSeparateDigitalUpload) {
            setUploadProgress(10, 'Product saved. Uploading files...', digitalFiles.length + ' file(s)');
            await uploadDigitalFiles(saveData.product_id, digitalFiles);
            setUploadProgress(100, 'Upload complete!', 'Redirecting...');
        }

        window.location.replace('products-list.php');
    } catch (error) {
        console.error('Error:', error);
        showUploadOverlay(false);
        showNotification(error.message || 'Network error occurred. Please try again.', 'error');
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    }
});

// Notification function
function showNotification(message, type = 'info') {
    const existingNotifications = document.querySelectorAll('.alert-notification');
    existingNotifications.forEach(notification => notification.remove());
    
    const alertClass = type === 'success' ? 'alert-success' : 
                      type === 'error' ? 'alert-danger' : 
                      type === 'warning' ? 'alert-warning' : 'alert-info';
    
    const notification = document.createElement('div');
    notification.className = `alert ${alertClass} alert-notification position-fixed top-0 end-0 m-4`;
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    notification.innerHTML = `
        <div class="d-flex align-items-center">
            <iconify-icon icon="${type === 'success' ? 'mdi:check-circle' : type === 'error' ? 'mdi:alert-circle' : 'mdi:information'}" class="me-2"></iconify-icon>
            ${message}
        </div>
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

// Price validation
document.querySelector('input[name="sale_price"]').addEventListener('blur', function() {
    const regularPrice = parseFloat(document.querySelector('input[name="price"]').value);
    const salePrice = parseFloat(this.value);
    
    if (salePrice && salePrice >= regularPrice) {
        showNotification('Sale price should be less than regular price', 'warning');
        this.value = '';
    }
});
</script>

<style>
.image-preview-item {
    transition: transform 0.2s;
    position: relative;
}

.image-preview-item:hover {
    transform: scale(1.05);
}

.variant-item {
    transition: border-color 0.2s;
}

.variant-item:hover {
    border-color: #0d6efd !important;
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

.image-preview-item img {
    border: 2px solid #dee2e6;
}

.form-check-input:checked + .form-check-label {
    color: #0d6efd;
}
</style>

<?php include 'partials/layouts/layoutBottom.php'; ?>