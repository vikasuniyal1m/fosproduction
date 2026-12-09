<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Simple Product Import</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="bi-icon text-sm"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li class="text-muted">-</li>
            <li class="fw-medium">
                <a href="products-list.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    Products
                </a>
            </li>
            <li class="text-muted">-</li>
            <li class="fw-medium text-primary">Simple Import</li>
        </ul>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light border-bottom py-3">
                    <h6 class="mb-0 fw-semibold text-dark">Import Products</h6>
                </div>
                <div class="card-body p-4">
                    <!-- Info Alert -->
                    <div class="alert alert-light border mb-4">
                        <div class="d-flex align-items-start">
                            <iconify-icon icon="mdi:information-outline" class="bi-icon text-info mt-1 me-3"></iconify-icon>
                            <div class="small">
                                <strong class="d-block mb-1">Instructions</strong>
                                Upload a CSV file with product data. The system will automatically process and import the products.
                            </div>
                        </div>
                    </div>

                    <!-- Upload Form -->
                    <form id="importForm" enctype="multipart/form-data" onsubmit="return false;">
                        <div class="row g-4 mb-4"> <!-- Increased gap from g-3 to g-4 -->
                            <div class="col-md-6">
                                <div class="file-upload-area border rounded p-10 text-center bg-light">
                                    <iconify-icon icon="mdi:file-upload-outline" class="bi-icon-xl text-muted mb-3 d-block"></iconify-icon>
                                    <label for="csvFile" class="form-label fw-semibold small text-dark mb-3 d-block">Select CSV File *</label> <!-- Added mb-3 -->
                                    <input type="file" class="form-control form-control-sm d-none" id="csvFile" name="csvFile" accept=".csv" required>
                                    <button type="button" class="btn btn-sm btn-outline-primary mb-3" onclick="document.getElementById('csvFile').click()"> <!-- Added mb-3 -->
                                        <iconify-icon icon="mdi:file-outline" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                        Choose File
                                    </button>
                                    <div class="form-text small text-muted mb-2">Maximum file size: 10MB • CSV format only</div> <!-- Added mb-2 -->
                                    <div id="fileName" class="small text-success mt-3 fw-medium"></div> <!-- Added mt-3 -->
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="options-card border rounded p-10 bg-light h-100">
                                    <h6 class="small fw-semibold text-dark mb-4">Import Options</h6> <!-- Increased mb-3 to mb-4 -->
                                    <div class="form-check mb-4"> <!-- Increased mb-3 to mb-4 -->
                                        <input class="form-check-input me-2" type="checkbox" id="updateExisting" name="updateExisting"> <!-- Added me-2 -->
                                        <label class="form-check-label small text-muted" for="updateExisting">
                                            Update existing products (match by SKU)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-2" type="checkbox" id="notifyLowStock" name="notifyLowStock" checked> <!-- Added me-2 -->
                                        <label class="form-check-label small text-muted" for="notifyLowStock">
                                            Send low stock notifications
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="d-flex gap-3 flex-wrap mt-4"> <!-- Increased gap from 2 to 3, added mt-4 -->
                            <button type="button" class="btn btn-sm btn-outline-secondary px-3"> <!-- Added px-3 -->
                                <iconify-icon icon="mdi:arrow-left" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                Back
                            </button>
                            <button type="button" class="btn btn-sm btn-primary px-4" id="importButton" onclick="startImport()"> <!-- Added px-4 -->
                                <iconify-icon icon="mdi:upload" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                Start Import
                            </button>
                            <a href="products-export.php?template=1" class="btn btn-sm btn-outline-primary px-3"> <!-- Added px-3 -->
                                <iconify-icon icon="mdi:download" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                Download Template
                            </a>
                        </div>
                    </form>

                    <!-- Progress Section -->
                    <div id="progressSection" class="mt-5 p-4 border rounded bg-light" style="display: none;"> <!-- Increased mt-4 to mt-5 -->
                        <h6 class="small fw-semibold text-dark mb-4">Import Progress</h6> <!-- Increased mb-3 to mb-4 -->
                        <div class="progress mb-4" style="height: 8px;"> <!-- Increased mb-3 to mb-4 -->
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" id="progressBar" role="progressbar" style="width: 0%"></div>
                        </div>
                        <div class="text-center small text-muted mb-3" id="progressText">Initializing import process...</div> <!-- Added mb-3 -->
                        
                        <!-- Results -->
                        <div id="results" class="mt-4"></div> <!-- Added mt-4 -->
                    </div>

                    <!-- Preview Section -->
                    <div id="previewSection" class="mt-5 border rounded" style="display: none;"> <!-- Increased mt-4 to mt-5 -->
                        <div class="bg-light border-bottom p-4"> <!-- Increased p-3 to p-4 -->
                            <h6 class="mb-0 small fw-semibold text-dark">Import Preview</h6>
                        </div>
                        <div class="p-4"> <!-- Increased p-3 to p-4 -->
                            <div id="previewContent" class="table-responsive small mb-4"></div> <!-- Added mb-4 -->
                            <div class="mt-4 pt-4 border-top"> <!-- Increased mt-3 to mt-4, pt-3 to pt-4 -->
                                <button type="button" class="btn btn-sm btn-success me-3" onclick="confirmImport()"> <!-- Added me-3 -->
                                    <iconify-icon icon="mdi:check" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                    Confirm Import
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary">
                                    <iconify-icon icon="mdi:close" class="bi-icon me-2"></iconify-icon> <!-- Increased icon spacing -->
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <!-- Field Guide -->
            <div class="card border-0 shadow-sm mb-5"> <!-- Increased mb-4 to mb-5 -->
                <div class="card-header bg-light border-bottom py-3">
                    <h6 class="mb-0 fw-semibold text-dark">CSV Format Guide</h6>
                </div>
                <div class="card-body p-4">
                    <div class="mb-4"> <!-- Increased mb-3 to mb-4 -->
                        <h6 class="small fw-semibold text-dark mb-3">Required Fields</h6> <!-- Added mb-3 -->
                        <div class="d-flex flex-wrap gap-2 mb-4"> <!-- Increased gap from 1 to 2, mb-3 to mb-4 -->
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small px-3 py-2">SKU</span> <!-- Added padding -->
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small px-3 py-2">Name</span>
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small px-3 py-2">Price</span>
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small px-3 py-2">Stock</span>
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 small px-3 py-2">Category ID</span>
                        </div>
                    </div>
                    
                    <div class="mb-4"> <!-- Increased mb-3 to mb-4 -->
                        <h6 class="small fw-semibold text-dark mb-3">Sample CSV Format</h6> <!-- Added mb-3 -->
                        <div class="bg-light border rounded p-4 small"> <!-- Increased p-3 to p-4 -->
                            <code class="text-dark d-block mb-2">sku,name,price,stock_quantity,category_id</code> <!-- Added mb-2 -->
                            <code class="text-muted d-block mb-2">PROD-001,Product Name,29.99,100,1</code> <!-- Added mb-2 -->
                            <code class="text-muted d-block">PROD-002,Another Product,39.99,50,2</code>
                        </div>
                    </div>

                    <div class="mt-5 pt-4 border-top"> <!-- Increased mt-4 to mt-5, pt-3 to pt-4 -->
                        <h6 class="small fw-semibold text-dark mb-3">Available Categories</h6> <!-- Added mb-3 -->
                        <div class="d-flex flex-wrap gap-2"> <!-- Increased gap from 1 to 2 -->
                            <?php
                            $categories = $conn->query("SELECT id, name FROM categories WHERE status='active' ORDER BY name");
                            while($cat = $categories->fetch_assoc()) {
                                echo '<span class="badge bg-light text-dark border small px-3 py-2 mb-2">' . $cat['id'] . ': ' . htmlspecialchars($cat['name']) . '</span>'; // Added padding and mb-2
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Tips -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light border-bottom py-3">
                    <h6 class="mb-0 fw-semibold text-dark">Quick Tips</h6>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex align-items-start mb-4"> <!-- Increased mb-3 to mb-4 -->
                        <iconify-icon icon="mdi:check-circle-outline" class="bi-icon text-success mt-1 me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                        <div class="small text-muted">Ensure SKU values are unique</div>
                    </div>
                    <div class="d-flex align-items-start mb-4"> <!-- Increased mb-3 to mb-4 -->
                        <iconify-icon icon="mdi:check-circle-outline" class="bi-icon text-success mt-1 me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                        <div class="small text-muted">Use valid category IDs from the list</div>
                    </div>
                    <div class="d-flex align-items-start mb-4"> <!-- Increased mb-3 to mb-4 -->
                        <iconify-icon icon="mdi:check-circle-outline" class="bi-icon text-success mt-1 me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                        <div class="small text-muted">Price values should be numbers only</div>
                    </div>
                    <div class="d-flex align-items-start">
                        <iconify-icon icon="mdi:check-circle-outline" class="bi-icon text-success mt-1 me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                        <div class="small text-muted">Stock quantity must be whole numbers</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/iconify-icon@1.0.7/dist/iconify-icon.min.js"></script>

<script>
// File input handling
document.getElementById('csvFile').addEventListener('change', function(e) {
    const file = e.target.files[0];
    const fileNameDisplay = document.getElementById('fileName');
    
    if (file) {
        fileNameDisplay.innerHTML = '<iconify-icon icon="mdi:file-check" class="bi-icon me-2"></iconify-icon>' + file.name; // Increased icon spacing
    } else {
        fileNameDisplay.innerHTML = '';
    }
});

function startImport() {
    console.log('Start import clicked');
    
    const fileInput = document.getElementById('csvFile');
    const file = fileInput.files[0];
    
    if (!file) {
        showNotification('Please select a CSV file first', 'warning');
        return;
    }
    
    // Show progress section
    document.getElementById('progressSection').style.display = 'block';
    document.getElementById('previewSection').style.display = 'none';
    document.getElementById('results').innerHTML = '';
    
    const importBtn = document.getElementById('importButton');
    importBtn.disabled = true;
    importBtn.innerHTML = '<iconify-icon icon="eos-icons:loading" class="bi-icon me-2"></iconify-icon> Processing...';
    
    // Update progress
    updateProgress(10, 'Uploading file...');
    
    const formData = new FormData();
    formData.append('csvFile', file);
    formData.append('updateExisting', document.getElementById('updateExisting').checked ? 'on' : 'off');
    formData.append('notifyLowStock', document.getElementById('notifyLowStock').checked ? 'on' : 'off');
    
    // Use fetch for better compatibility - FIXED URL
    fetch('includes/process-import.php', {  // Changed from process-simple-import.php
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error(`Server returned ${response.status}: ${response.statusText}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Response received:', data);
        updateProgress(100, 'Processing complete!');
        
        setTimeout(() => {
            if (data.success) {
                // Show preview
                document.getElementById('previewContent').innerHTML = data.preview;
                document.getElementById('previewSection').style.display = 'block';
                document.getElementById('progressSection').style.display = 'none';
                
                // Store product count for confirmation
                window.productCount = data.count;
            } else {
                showResult('error', data.message);
            }
            
            // Reset button
            importBtn.disabled = false;
            importBtn.innerHTML = '<iconify-icon icon="mdi:upload" class="bi-icon me-2"></iconify-icon> Start Import';
        }, 1000);
    })
    .catch(error => {
        console.error('Error:', error);
        updateProgress(0, 'Upload failed');
        showResult('error', 'Upload failed: ' + error.message);
        
        // Reset button
        importBtn.disabled = false;
        importBtn.innerHTML = '<iconify-icon icon="mdi:upload" class="bi-icon me-2"></iconify-icon> Start Import';
    });
}

function confirmImport() {
    console.log('Confirm import clicked');
    
    const confirmBtn = document.querySelector('#previewSection .btn-success');
    confirmBtn.disabled = true;
    confirmBtn.innerHTML = '<iconify-icon icon="eos-icons:loading" class="bi-icon me-2"></iconify-icon> Importing...';
    
    // Show progress
    document.getElementById('progressSection').style.display = 'block';
    document.getElementById('previewSection').style.display = 'none';
    updateProgress(10, 'Starting import...');
    
    // FIXED URL
    fetch('includes/confirm-import.php', {  // Changed from confirm-simple-import.php
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'confirm=true'
    })
    .then(response => {
        console.log('Confirm import response status:', response.status);
        if (!response.ok) {
            throw new Error(`Server returned ${response.status}: ${response.statusText}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Import response:', data);
        
        if (data.success) {
            updateProgress(100, 'Import completed!');
            showResult('success', data.message);
            
            // Redirect to products list after 3 seconds
            setTimeout(() => {
                window.location.href = 'products-list.php';
            }, 3000);
        } else {
            updateProgress(0, 'Import failed');
            showResult('error', data.message);
            
            // Re-enable button
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<iconify-icon icon="mdi:check" class="bi-icon me-2"></iconify-icon> Confirm Import';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        updateProgress(0, 'Import failed');
        showResult('error', 'Import failed: ' + error.message);
        
        // Re-enable button
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = '<iconify-icon icon="mdi:check" class="bi-icon me-2"></iconify-icon> Confirm Import';
    });
}


function cancelImport() {
    document.getElementById('previewSection').style.display = 'none';
    document.getElementById('progressSection').style.display = 'none';
    document.getElementById('results').innerHTML = '';
}

function updateProgress(percent, text) {
    document.getElementById('progressBar').style.width = percent + '%';
    document.getElementById('progressText').textContent = text;
}

function showResult(type, message) {
    const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
    const icon = type === 'success' ? 'mdi:check-circle-outline' : 'mdi:alert-circle-outline';
    
    document.getElementById('results').innerHTML = `
        <div class="alert ${alertClass} border-0 small">
            <div class="d-flex align-items-center">
                <iconify-icon icon="${icon}" class="bi-icon me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                ${message}
            </div>
        </div>
    `;
}

function showNotification(message, type) {
    const alertClass = type === 'warning' ? 'alert-warning' : 'alert-info';
    const notification = $(`
        <div class="alert ${alertClass} alert-dismissible fade show position-fixed small" style="top: 20px; right: 20px; z-index: 9999; min-width: 300px;">
            <div class="d-flex align-items-center">
                <iconify-icon icon="mdi:information-outline" class="bi-icon me-3"></iconify-icon> <!-- Increased me-2 to me-3 -->
                ${message}
            </div>
            <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
        </div>
    `);
    
    $('body').append(notification);
    
    setTimeout(() => {
        notification.alert('close');
    }, 4000);
}

// Add event listener for form submission
document.getElementById('importForm').addEventListener('submit', function(e) {
    e.preventDefault();
    startImport();
});

// Back button functionality
document.querySelector('.btn-outline-secondary').addEventListener('click', function() {
    window.history.back();
});
</script>

<style>
/* Custom spacing */
.mb-24 {
    margin-bottom: 1.5rem !important;
}

/* Icon classes */
.bi-icon {
    font-size: 1rem;
}
.bi-icon-sm {
    font-size: 0.875rem;
}
.bi-icon-xl {
    font-size: 2rem;
}

/* Light color scheme */
.bg-light {
    background-color: #f8f9fa !important;
}

.border {
    border-color: #e9ecef !important;
}

.text-muted {
    color: #6c757d !important;
}

/* Small font sizes */
.small {
    font-size: 0.8125rem;
}

/* Card improvements */
.card {
    border-radius: 0.75rem;
}

.file-upload-area {
    transition: all 0.2s 
ease-in-out;
    border-style: dashed !important;
    
    display: flex;
    flex-direction: column;
  
    align-items: center;
}
.file-upload-area:hover {
    background-color: rgba(13, 110, 253, 0.05) !important;
    border-color: #0d6efd !important;
}

/* Progress bar */
.progress {
    border-radius: 0.5rem;
}

/* Badge styles */
.badge {
    font-size: 0.75rem;
    font-weight: 500;
}

/* Code styling */
code {
    font-size: 0.75rem;
    background: transparent;
    padding: 0;
}

/* Hover effects */
.hover-text-primary:hover {
    color: #0d6efd !important;
}

/* Button improvements */
.btn-sm {
    padding: 0.5rem 1rem; /* Increased padding */
    font-size: 0.8125rem;
}

/* Additional spacing utilities */
.gap-3 {
    gap: 1rem !important;
}
.gap-4 {
    gap: 1.5rem !important;
}
.me-3 {
    margin-right: 1rem !important;
}
.mb-3 {
    margin-bottom: 1rem !important;
}
.mb-4 {
    margin-bottom: 1.5rem !important;
}
.mb-5 {
    margin-bottom: 2rem !important;
}
.mt-4 {
    margin-top: 1.5rem !important;
}
.mt-5 {
    margin-top: 2rem !important;
}
.pt-4 {
    padding-top: 1.5rem !important;
}
.px-3 {
    padding-left: 1rem !important;
    padding-right: 1rem !important;
}
.px-4 {
    padding-left: 1.5rem !important;
    padding-right: 1.5rem !important;
}
.py-2 {
    padding-top: 0.5rem !important;
    padding-bottom: 0.5rem !important;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>