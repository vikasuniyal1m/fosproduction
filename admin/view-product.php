<?php 
include './includes/admin-auth.php';
include './includes/db.php';
require_once './includes/stock-helper.php';
include './partials/layouts/layoutTop.php'; 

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

// Get product variants
$variants_sql = "SELECT * FROM product_variants WHERE product_id = ? ORDER BY id ASC";
$stmt = $conn->prepare($variants_sql);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$variants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get product reviews
$reviews_sql = "SELECT r.*, u.name as customer_name 
                FROM reviews r 
                JOIN users u ON r.user_id = u.id 
                WHERE r.product_id = ? AND r.status = 'approved'
                ORDER BY r.created_at DESC";
$stmt = $conn->prepare($reviews_sql);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get order count for this product
$order_count_sql = "SELECT SUM(oi.quantity) as total_sold 
                    FROM order_items oi 
                    JOIN orders o ON oi.order_id = o.id 
                    WHERE oi.product_id = ? AND o.status = 'delivered'";
$stmt = $conn->prepare($order_count_sql);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$order_data = $stmt->get_result()->fetch_assoc();
$total_sold = $order_data['total_sold'] ?? 0;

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
    // Check if this is a banner image (by filename pattern or we can add a column)
    // For now, we'll assume any image with 'banner' in filename or first non-primary image could be banner
    // You might want to add a 'is_banner' column to product_images table
    if(strpos($image['image_url'], 'banner_') !== false) {
        $banner_image = $image;
    } else {
        $gallery_images[] = $image;
    }
}
?>

<div class="dashboard-main-body">
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Product Details</h4>
            <p class="text-muted mb-0">View complete product information</p>
        </div>
        <div class="d-flex gap-2">
            <a href="edit-product.php?id=<?= $product['id'] ?>" class="btn btn-primary">
                <iconify-icon icon="mdi:pencil" class="me-1"></iconify-icon>
                Edit Product
            </a>
            <a href="products-list.php" class="btn btn-outline-secondary">
                <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                Back to Products
            </a>
        </div>
    </div>

    <!-- Banner Image (Only for Digital Products) -->
    <?php if($product['is_digital'] == 1 && $banner_image): 
        $banner_path = "../uploads/products/" . $banner_image['image_url'];
        if(file_exists($banner_path)):
    ?>
    <div class="card mb-4">
        <div class="card-body p-0">
            <img src="<?= $banner_path ?>" 
                 class="img-fluid w-100 rounded" 
                 style="max-height: 300px; object-fit: cover;"
                 alt="Product Banner">
        </div>
    </div>
    <?php endif; endif; ?>

    <div class="row">
        <!-- Left Column - Product Images & Basic Info -->
        <div class="col-lg-8">
            <!-- Product Images Gallery -->
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Product Gallery</h6>
                </div>
                <div class="card-body">
                    <?php if(!empty($gallery_images)): ?>
                        <div class="row g-3">
                            <!-- Primary Image (Large) -->
                            <?php 
                            $primary_image = null;
                            $other_images = [];
                            foreach($gallery_images as $image) {
                                if($image['is_primary']) {
                                    $primary_image = $image;
                                } else {
                                    $other_images[] = $image;
                                }
                            }
                            
                            // Function to check if image exists
                            function imageExists($imagePath) {
                                return file_exists($imagePath) && !is_dir($imagePath);
                            }
                            ?>
                            
                            <?php if($primary_image): 
                                $image_path = "../uploads/products/" . $primary_image['image_url'];
                            ?>
                            <div class="col-12">
                                <div class="text-center mb-3">
                                    <?php if(imageExists($image_path)): ?>
                                        <img src="<?= $image_path ?>" 
                                             class="img-fluid rounded product-image-main" 
                                             style="max-height: 400px; object-fit: contain; cursor: pointer;"
                                             alt="<?= htmlspecialchars($product['name']) ?>"
                                             onclick="showImage('<?= $image_path ?>')">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-5 text-center">
                                            <iconify-icon icon="mdi:image-broken" class="display-1 text-muted"></iconify-icon>
                                            <p class="text-muted mt-2">Image file not found</p>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mt-2">
                                        <span class="badge bg-primary">Primary Image</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Other Images -->
                            <?php if(!empty($other_images)): ?>
                            <div class="col-12">
                                <h6 class="mb-3">Additional Images</h6>
                                <div class="row g-2">
                                    <?php foreach($other_images as $image): 
                                        $image_path = "../uploads/products/" . $image['image_url'];
                                    ?>
                                    <div class="col-3 col-md-2">
                                        <?php if(imageExists($image_path)): ?>
                                            <img src="<?= $image_path ?>" 
                                                 class="img-thumbnail w-100 product-image-thumb" 
                                                 style="height: 100px; object-fit: cover; cursor: pointer;"
                                                 alt="<?= htmlspecialchars($product['name']) ?>"
                                                 onclick="showImage('<?= $image_path ?>')">
                                        <?php else: ?>
                                            <div class="bg-light rounded d-flex align-items-center justify-content-center" style="height: 100px;">
                                                <iconify-icon icon="mdi:image-broken" class="text-muted"></iconify-icon>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <?php if($product['is_digital'] == 1): ?>
                                <iconify-icon icon="mdi:file-download" class="display-4 text-info mb-3"></iconify-icon>
                                <p class="text-muted">Digital product - No gallery images available</p>
                            <?php else: ?>
                                <iconify-icon icon="mdi:image-off" class="display-4 text-muted mb-3"></iconify-icon>
                                <p class="text-muted">No images available for this product</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Product Description -->
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Product Description</h6>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h6 class="text-muted mb-2">Short Description</h6>
                        <p class="mb-0"><?= !empty($product['short_description']) ? nl2br(htmlspecialchars($product['short_description'])) : '<span class="text-muted">No short description</span>' ?></p>
                    </div>
                    
                    <div>
                        <h6 class="text-muted mb-2">Full Description</h6>
                        <div class="mb-0"><?= !empty($product['description']) ? nl2br(htmlspecialchars($product['description'])) : '<span class="text-muted">No description available</span>' ?></div>
                    </div>
                </div>
            </div>

            <!-- Product Variants (Only for Physical Products) -->
            <?php if($product['is_digital'] == 0 && !empty($variants)): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Product Variants</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Size</th>
                                    <th>Color</th>
                                    <th>Price</th>
                                    <th>Stock</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($variants as $variant): ?>
                                <tr>
                                    <td><?= $variant['size'] ? htmlspecialchars($variant['size']) : '<span class="text-muted">-</span>' ?></td>
                                    <td><?= $variant['color'] ? htmlspecialchars($variant['color']) : '<span class="text-muted">-</span>' ?></td>
                                    <td>$<?= number_format($variant['price'] ?? $product['price'], 2) ?></td>
                                    <td>
                                        <span class="badge bg-<?= ($variant['stock_quantity'] ?? 0) > 0 ? 'success' : 'danger' ?>">
                                            <?= $variant['stock_quantity'] ?? 0 ?> in stock
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Product Reviews -->
            <?php if(!empty($reviews)): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Customer Reviews (<?= count($reviews) ?>)</h6>
                </div>
                <div class="card-body">
                    <?php foreach($reviews as $review): ?>
                    <div class="border-bottom pb-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="mb-1"><?= htmlspecialchars($review['customer_name']) ?></h6>
                                <div class="text-warning mb-1">
                                    <?php for($i = 1; $i <= 5; $i++): ?>
                                        <iconify-icon icon="<?= $i <= $review['rating'] ? 'mdi:star' : 'mdi:star-outline' ?>"></iconify-icon>
                                    <?php endfor; ?>
                                    <span class="text-muted ms-1">(<?= $review['rating'] ?>/5)</span>
                                </div>
                            </div>
                            <small class="text-muted"><?= date('M j, Y', strtotime($review['created_at'])) ?></small>
                        </div>
                        <?php if($review['title']): ?>
                            <h6 class="text-primary mb-2"><?= htmlspecialchars($review['title']) ?></h6>
                        <?php endif; ?>
                        <p class="mb-0"><?= nl2br(htmlspecialchars($review['comment'])) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column - Product Details -->
        <div class="col-lg-4">
            <!-- Product Summary -->
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Product Summary</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <h4 class="text-primary mb-2"><?= htmlspecialchars($product['name']) ?></h4>
                        <p class="text-muted mb-0">SKU: <code><?= $product['sku'] ?></code></p>
                    </div>

                    <div class="row g-3">
                        <div class="col-6">
                            <div class="text-center p-3 rounded bg-light">
                                <div class="fw-bold text-primary mb-1">$<?= number_format($product['price'], 2) ?></div>
                                <small class="text-muted">Regular Price</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center p-3 rounded bg-light">
                                <div class="fw-bold text-success mb-1">
                                    <?php if($product['sale_price']): ?>
                                        $<?= number_format($product['sale_price'], 2) ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted">Sale Price</small>
                            </div>
                        </div>
                    </div>

                    <hr>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Product Type</label>
                        <div class="d-flex align-items-center">
                            <?php if($product['is_digital'] == 1): ?>
                                <iconify-icon icon="mdi:file-download" class="text-info me-2"></iconify-icon>
                                <span>Digital Product</span>
                                <span class="badge bg-info ms-2">Downloadable</span>
                            <?php else: ?>
                                <iconify-icon icon="mdi:package-variant" class="text-primary me-2"></iconify-icon>
                                <span>Physical Product</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Stock Status</label>
                        <?php $stock_info = getStockStatus($product['stock_quantity']); ?>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="badge bg-<?= $stock_info['status'] === 'unlimited' || $stock_info['status'] === 'in' ? 'success' : ($stock_info['status'] === 'low' ? 'warning' : 'danger') ?>">
                                <?= htmlspecialchars($stock_info['label']) ?>
                            </span>
                            <span class="text-muted"><?= htmlspecialchars($stock_info['units']) ?></span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Total Sold</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:shopping" class="text-success me-2"></iconify-icon>
                            <span class="fw-semibold"><?= $total_sold ?> units</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Category</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:folder" class="text-info me-2"></iconify-icon>
                            <span><?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Status</label>
                        <div>
                            <span class="badge bg-<?= $product['status'] == 'active' ? 'success' : ($product['status'] == 'inactive' ? 'danger' : 'warning') ?>">
                                <?= ucfirst($product['status']) ?>
                            </span>
                            <?php if($product['featured']): ?>
                                <span class="badge bg-primary ms-1">Featured</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if($product['is_digital'] == 0): ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Low Stock Alert</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:alert" class="text-warning me-2"></iconify-icon>
                            <span><?= $product['low_stock_threshold'] ?> units threshold</span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Digital Files Section -->
                    <?php if($product['is_digital'] == 1 && !empty($digital_files)): ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Digital Files</label>
                        <?php foreach($digital_files as $file): 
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
                        <div class="d-flex align-items-center gap-2 mt-2 p-2 bg-light rounded">
                            <iconify-icon icon="<?= $icon ?>" class="text-primary"></iconify-icon>
                            <div class="flex-grow-1">
                                <div class="fw-semibold small"><?= htmlspecialchars($file) ?></div>
                                <small class="text-muted"><?= $fileType ?><?= $fileExists ? ' • ' . $fileSizeMB . ' MB' : '' ?></small>
                            </div>
                            <?php if($fileExists): ?>
                            <a href="../uploads/digital_products/<?= htmlspecialchars($file) ?>" 
                               target="_blank" 
                               class="btn btn-sm btn-primary">
                                <iconify-icon icon="mdi:download"></iconify-icon>
                            </a>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SEO Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">SEO Information</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Meta Title</label>
                        <p class="mb-0"><?= !empty($product['meta_title']) ? htmlspecialchars($product['meta_title']) : '<span class="text-muted">Not set</span>' ?></p>
                    </div>
                    
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Meta Description</label>
                        <p class="mb-0"><?= !empty($product['meta_description']) ? htmlspecialchars($product['meta_description']) : '<span class="text-muted">Not set</span>' ?></p>
                    </div>
                </div>
            </div>

            <!-- Product Statistics -->
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Product Statistics</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Created Date</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:calendar-plus" class="text-info me-2"></iconify-icon>
                            <span><?= date('M j, Y g:i A', strtotime($product['created_at'])) ?></span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Last Updated</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:calendar-edit" class="text-warning me-2"></iconify-icon>
                            <span><?= date('M j, Y g:i A', strtotime($product['updated_at'])) ?></span>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold">Product ID</label>
                        <div class="d-flex align-items-center">
                            <iconify-icon icon="mdi:identifier" class="text-secondary me-2"></iconify-icon>
                            <code><?= $product['id'] ?></code>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Product Image</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" style="max-height: 80vh;">
            </div>
        </div>
    </div>
</div>

<script>
function showImage(imageSrc) {
    document.getElementById('modalImage').src = imageSrc;
    new bootstrap.Modal(document.getElementById('imageModal')).show();
}
</script>

<style>
.product-image-main {
    max-height: 400px;
    object-fit: contain;
    cursor: pointer;
}

.product-image-thumb {
    height: 100px;
    object-fit: cover;
    cursor: pointer;
    transition: transform 0.2s ease;
}

.product-image-thumb:hover {
    transform: scale(1.05);
    box-shadow: 0 0 10px rgba(0,0,0,0.2);
}

.badge {
    font-size: 0.75rem;
    padding: 0.35em 0.65em;
}

.small-badge {
    font-size: 0.6rem;
    padding: 0.1em 0.3em;
}

.card {
    border: 1px solid #e0e0e0;
    border-radius: 12px;
}

.card-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #e0e0e0;
    padding: 1rem 1.25rem;
}

.table th {
    background-color: #f8f9fa;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>