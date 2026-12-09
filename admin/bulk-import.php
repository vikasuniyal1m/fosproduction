<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Bulk Product Import</h6>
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
            <li class="fw-medium text-primary">Bulk Import</li>
        </ul>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <!-- Import Actions Section -->
            <div class="card mb-24">
                <div class="card-header bg-light border-bottom">
                    <h6 class="mb-0 fw-semibold">Import Products</h6>
                </div>
                <div class="card-body">
                    <!-- Info Alert -->
                    <div class="alert alert-light border mb-24">
                        <div class="d-flex align-items-start">
                            <iconify-icon icon="mdi:information-outline" class="bi-icon text-info mt-1 me-3"></iconify-icon>
                            <div>
                                <strong class="d-block mb-2">Import Instructions</strong>
                                <ol class="mb-0 ps-3 small text-muted">
                                    <li class="mb-1">Download the template file below</li>
                                    <li class="mb-1">Fill in your product data following the field guide</li>
                                    <li class="mb-1">Upload the completed CSV file</li>
                                    <li class="mb-1">Review and confirm the import</li>
                                    <li>Supported formats: CSV only</li>
                                </ol>
                            </div>
                        </div>
                    </div>

                    <!-- Action Cards -->
                    <div class="row g-2 mb-24">
                        <div class="col-md-6">
                            <div class="card border h-100 hover-shadow-sm">
                                <div class="card-body text-center p-3">
                                    <div class="bg-primary bg-opacity-10 rounded-circle d-inline-flex align-items-center justify-content-center mb-3 bi-icon-container">
                                        <iconify-icon icon="mdi:file-download-outline" class="bi-icon-xl text-primary"></iconify-icon>
                                    </div>
                                    <h6 class="fw-semibold text-primary mb-2">Download Template</h6>
                                    <p class="text-muted small mb-3">Get the CSV template with all required fields</p>
                                    <a href="products-export.php?template=1" class="btn btn-sm btn-outline-primary w-100">
                                        <iconify-icon icon="mdi:download" class="bi-icon me-1"></iconify-icon>
                                        Download Template
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border h-100 hover-shadow-sm">
                                <div class="card-body text-center p-3">
                                    <div class="bg-success bg-opacity-10 rounded-circle d-inline-flex align-items-center justify-content-center mb-3 bi-icon-container">
                                        <iconify-icon icon="mdi:file-upload-outline" class="bi-icon-xl text-success"></iconify-icon>
                                    </div>
                                    <h6 class="fw-semibold text-success mb-2">Upload File</h6>
                                    <p class="text-muted small mb-3">Upload your completed CSV file</p>
                                    <!-- Fixed: Direct link to import.php instead of modal -->
                                    <a href="import.php" class="btn btn-sm btn-outline-success w-100">
                                        <iconify-icon icon="mdi:upload" class="bi-icon me-1"></iconify-icon>
                                        Upload File
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Import History Section -->
                    <div class="border-top pt-24">
                        <h6 class="fw-semibold mb-3 text-muted">Recent Import History</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th class="small fw-semibold text-muted">Date</th>
                                        <th class="small fw-semibold text-muted">File Name</th>
                                        <th class="small fw-semibold text-muted">Status</th>
                                        <th class="small fw-semibold text-muted">Products</th>
                                        <th class="small fw-semibold text-muted">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="import-history" class="small">
                                    <!-- Will be loaded via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <!-- Field Mapping Guide -->
            <div class="card mb-24">
                <div class="card-header bg-light border-bottom">
                    <h6 class="mb-0 fw-semibold">CSV Field Guide</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-borderless mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="small fw-semibold text-muted ps-3">Field</th>
                                    <th class="small fw-semibold text-muted">Required</th>
                                    <th class="small fw-semibold text-muted pe-3">Description</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-primary">sku</code></td>
                                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Required</span></td>
                                    <td class="pe-3 text-muted">Unique product identifier</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-primary">name</code></td>
                                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Required</span></td>
                                    <td class="pe-3 text-muted">Product name</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-info">description</code></td>
                                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Optional</span></td>
                                    <td class="pe-3 text-muted">Full product description</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-info">short_description</code></td>
                                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Optional</span></td>
                                    <td class="pe-3 text-muted">Brief product description</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-primary">price</code></td>
                                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Required</span></td>
                                    <td class="pe-3 text-muted">Regular price (decimal)</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-info">sale_price</code></td>
                                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Optional</span></td>
                                    <td class="pe-3 text-muted">Sale price (decimal)</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-primary">stock_quantity</code></td>
                                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Required</span></td>
                                    <td class="pe-3 text-muted">Stock quantity (integer)</td>
                                </tr>
                                <tr class="border-bottom">
                                    <td class="ps-3"><code class="text-primary">category_id</code></td>
                                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Required</span></td>
                                    <td class="pe-3 text-muted">Category ID from system</td>
                                </tr>
                                <tr>
                                    <td class="ps-3"><code class="text-info">status</code></td>
                                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Optional</span></td>
                                    <td class="pe-3 text-muted">active/inactive/draft</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="card">
                <div class="card-header bg-light border-bottom">
                    <h6 class="mb-0 fw-semibold">Import Statistics</h6>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3 p-2 rounded hover-bg-light">
                        <span class="small text-muted">Total Imports</span>
                        <strong class="text-primary" id="total-imports">0</strong>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mb-3 p-2 rounded hover-bg-light">
                        <span class="small text-muted">Successful</span>
                        <strong class="text-success" id="successful-imports">0</strong>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mb-3 p-2 rounded hover-bg-light">
                        <span class="small text-muted">Failed</span>
                        <strong class="text-danger" id="failed-imports">0</strong>
                    </div>
                    <div class="d-flex align-items-center justify-content-between p-2 rounded hover-bg-light">
                        <span class="small text-muted">Last Import</span>
                        <strong class="text-info" id="last-import">Never</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include './partials/layouts/layoutBottom.php'; ?>

<style>
/* Custom spacing utilities */
.mb-24 {
    margin-bottom: 1.5rem !important;
}
.pt-24 {
    padding-top: 1.5rem !important;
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
.bi-icon-container {
    width: 60px;
    height: 60px;
}

/* Light hover effects */
.hover-shadow-sm {
    transition: all 0.2s ease-in-out;
}
.hover-shadow-sm:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.hover-bg-light:hover {
    background-color: rgba(0,0,0,0.02);
}

.hover-text-primary:hover {
    color: #0d6efd !important;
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

/* Badge styles */
.badge {
    font-size: 0.75rem;
    font-weight: 500;
    padding: 0.25rem 0.5rem;
}

/* Code styling */
code {
    font-size: 0.75rem;
    padding: 0.125rem 0.25rem;
    background: rgba(13, 110, 253, 0.08);
    border-radius: 0.25rem;
}

/* Table improvements */
.table-sm th,
.table-sm td {
    padding: 0.5rem 0.75rem;
}

.table-borderless td,
.table-borderless th {
    border: none;
}

/* Card improvements */
.card {
    border: 1px solid #e9ecef;
    border-radius: 0.5rem;
}

.card-header {
    padding: 0.75rem 1rem;
}

.card-body {
    padding: 1rem;
}
</style>

<script>
$(document).ready(function(){
    loadImportHistory();
    loadImportStats();

    function loadImportHistory() {
        $.get('includes/get-import-history.php', function(data){
            $('#import-history').html(data);
        });
    }

    function loadImportStats() {
        $.get('includes/get-import-stats.php', function(data){
            $('#total-imports').text(data.total_imports);
            $('#successful-imports').text(data.successful_imports);
            $('#failed-imports').text(data.failed_imports);
            $('#last-import').text(data.last_import);
        }, 'json');
    }
});
</script>