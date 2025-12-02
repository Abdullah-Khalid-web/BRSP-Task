<?php
include('header.php');
include('nav.php');
include('sidebar.php');

$user_id = $_SESSION['user_id'] ?? null;
$sql11 = "SELECT * FROM users WHERE id = ?";
$stmt11 = $conn->prepare($sql11);
$stmt11->execute([$user_id]);
$user = $stmt11->fetch(PDO::FETCH_ASSOC);
$company_id = $user['company_id'];

// Pagination setup
$records_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if($page < 1) $page = 1;
$offset = ($page - 1) * $records_per_page;

// Search and filter parameters
$search = $_GET['search'] ?? '';
$type_filter = $_GET['type'] ?? '';
$stock_filter = $_GET['stock'] ?? '';

// Build base query for products with stock information
$sql_products_base = "SELECT p.*, 
                COALESCE(SUM(s.current_quantity), 0) as total_stock,
                COUNT(DISTINCT s.batch_no) as batch_count,
                COALESCE(MIN(s.expiry_date), 'No Expiry') as nearest_expiry,
                COALESCE(SUM(s.current_quantity * s.avg_price) / NULLIF(SUM(s.current_quantity), 0), p.price) as avg_cost_price
                FROM products p 
                LEFT JOIN stock s ON p.id = s.product_id AND p.company_id = s.company_id
                WHERE p.company_id = ? AND p.status = 'active'";

$params = [$company_id];

// Apply filters
if (!empty($search)) {
    $sql_products_base .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($type_filter)) {
    $sql_products_base .= " AND p.type = ?";
    $params[] = $type_filter;
}

// For counting total records - use a separate simpler query
$sql_count = "SELECT COUNT(*) as total FROM products p WHERE p.company_id = ? AND p.status = 'active'";
$count_params = [$company_id];

if (!empty($search)) {
    $sql_count .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $count_params[] = "%$search%";
    $count_params[] = "%$search%";
}

if (!empty($type_filter)) {
    $sql_count .= " AND p.type = ?";
    $count_params[] = $type_filter;
}

$stmt_count = $conn->prepare($sql_count);
$stmt_count->execute($count_params);
$count_result = $stmt_count->fetch();
$total_records = $count_result ? $count_result['total'] : 0;
$total_pages = ceil($total_records / $records_per_page);

// Ensure page is within valid range
if($page > $total_pages && $total_pages > 0) {
    $page = $total_pages;
    $offset = ($page - 1) * $records_per_page;
}

// Apply stock filter to the main query
$sql_products = $sql_products_base;

if (!empty($stock_filter)) {
    if ($stock_filter === 'in_stock') {
        $sql_products .= " HAVING total_stock > 0";
    } elseif ($stock_filter === 'out_of_stock') {
        $sql_products .= " HAVING total_stock <= 0";
    } elseif ($stock_filter === 'low_stock') {
        $sql_products .= " HAVING total_stock > 0 AND total_stock <= p.min_stock_level";
    }
}

// Complete products query with grouping and pagination
$sql_products .= " GROUP BY p.id ORDER BY p.name LIMIT " . (int)$records_per_page . " OFFSET " . (int)$offset;

$stmt_products = $conn->prepare($sql_products);
$stmt_products->execute($params);
$products = $stmt_products->fetchAll();

// Get batch details for each product
foreach ($products as &$product) {
    $sql_batches = "SELECT batch_no, current_quantity, expiry_date, avg_price 
                   FROM stock 
                   WHERE product_id = ? AND company_id = ? AND current_quantity > 0 
                   ORDER BY expiry_date ASC";
    $stmt_batches = $conn->prepare($sql_batches);
    $stmt_batches->execute([$product['id'], $company_id]);
    $product['batches'] = $stmt_batches->fetchAll();
}

// Get product statistics (simplified)
$sql_stats = "SELECT 
             COUNT(*) as total_products,
             COUNT(CASE WHEN type = 'raw' THEN 1 END) as raw_products,
             COUNT(CASE WHEN type = 'finished' THEN 1 END) as finished_products,
             COUNT(CASE WHEN type = 'semi_finished' THEN 1 END) as semi_products
             FROM products 
             WHERE company_id = ? AND status = 'active'";

$stmt_stats = $conn->prepare($sql_stats);
$stmt_stats->execute([$company_id]);
$stats = $stmt_stats->fetch();

// Get in-stock and out-of-stock counts using a simpler approach
$sql_in_stock = "SELECT COUNT(DISTINCT product_id) as in_stock_count 
                FROM stock 
                WHERE company_id = ? AND current_quantity > 0";
$stmt_in_stock = $conn->prepare($sql_in_stock);
$stmt_in_stock->execute([$company_id]);
$in_stock_result = $stmt_in_stock->fetch();
$in_stock_count = $in_stock_result ? $in_stock_result['in_stock_count'] : 0;

$out_of_stock_count = ($stats['total_products'] ?? 0) - $in_stock_count;

// Calculate total inventory value
$sql_inventory_value = "SELECT COALESCE(SUM(s.current_quantity * s.avg_price), 0) as total_value
                       FROM stock s 
                       WHERE s.company_id = ? AND s.current_quantity > 0";
$stmt_value = $conn->prepare($sql_inventory_value);
$stmt_value->execute([$company_id]);
$value_result = $stmt_value->fetch();
$inventory_value = $value_result ? $value_result['total_value'] : 0;
?>

<!--begin::App Main-->
<main class="app-main products-list-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Products Inventory</h4>
                    <div class="btn-group">
                        <a href="products.php" class="btn btn-success btn-sm">Add New Product</a>
                        <a href="stock_in.php" class="btn btn-info btn-sm">Add Stock</a>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card card-primary">
                    <div class="card-body text-center">
                        <h4 class="text-primary"><?php echo $stats['total_products'] ?? 0; ?></h4>
                        <small>Total Products</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-success">
                    <div class="card-body text-center">
                        <h4 class="text-success"><?php echo $in_stock_count; ?></h4>
                        <small>In Stock</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-danger">
                    <div class="card-body text-center">
                        <h4 class="text-danger"><?php echo $out_of_stock_count; ?></h4>
                        <small>Out of Stock</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-warning">
                    <div class="card-body text-center">
                        <h4 class="text-warning">$<?php echo number_format($inventory_value, 2); ?></h4>
                        <small>Inventory Value</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-info">
                    <div class="card-body text-center">
                        <h4 class="text-info"><?php echo $stats['raw_products'] ?? 0; ?></h4>
                        <small>Raw Materials</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-secondary">
                    <div class="card-body text-center">
                        <h4 class="text-secondary"><?php echo $stats['finished_products'] ?? 0; ?></h4>
                        <small>Finished Goods</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search and Filter Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" action="" class="row g-3">
                            <div class="col-md-4">
                                <label for="search" class="form-label">Search Products</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Search by name or description...">
                            </div>
                            <div class="col-md-3">
                                <label for="type" class="form-label">Product Type</label>
                                <select class="form-select" id="type" name="type">
                                    <option value="">All Types</option>
                                    <option value="raw" <?php echo $type_filter === 'raw' ? 'selected' : ''; ?>>Raw Material</option>
                                    <option value="finished" <?php echo $type_filter === 'finished' ? 'selected' : ''; ?>>Finished Product</option>
                                    <option value="semi_finished" <?php echo $type_filter === 'semi_finished' ? 'selected' : ''; ?>>Semi-Finished</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="stock" class="form-label">Stock Status</label>
                                <select class="form-select" id="stock" name="stock">
                                    <option value="">All Status</option>
                                    <option value="in_stock" <?php echo $stock_filter === 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                                    <option value="out_of_stock" <?php echo $stock_filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                                    <option value="low_stock" <?php echo $stock_filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-primary">Filter</button>
                                    <a href="products_list.php" class="btn btn-outline-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Products Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">Products List</h5>
                        <div class="text-muted">
                            <?php if($total_records > 0): ?>
                                Showing <?php echo ($offset + 1); ?> - <?php echo min($offset + $records_per_page, $total_records); ?> of <?php echo $total_records; ?> products
                            <?php else: ?>
                                No products found
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if(empty($products)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-boxes fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No products found</h5>
                                <p class="text-muted">Try adjusting your search criteria or add new products.</p>
                                <a href="products.php" class="btn btn-success">Add New Product</a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-striped">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Product</th>
                                            <th>Type</th>
                                            <th>Total Stock</th>
                                            <th>Batches</th>
                                            <th>Avg Cost</th>
                                            <th>Selling Price</th>
                                            <th>Stock Value</th>
                                            <th>Nearest Expiry</th>
                                            <th>Status</th>
                                            <th style="width: 150px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($products as $product): 
                                            $stock_value = $product['total_stock'] * $product['avg_cost_price'];
                                            $stock_status = $product['total_stock'] > 0 ? 'success' : 'danger';
                                            $stock_status_text = $product['total_stock'] > 0 ? 'In Stock' : 'Out of Stock';
                                            
                                            // Check for low stock
                                            if ($product['total_stock'] > 0 && $product['total_stock'] <= ($product['min_stock_level'] ?? 0)) {
                                                $stock_status = 'warning';
                                                $stock_status_text = 'Low Stock';
                                            }
                                            
                                            // Check expiry
                                            $expiry_status = '';
                                            if ($product['nearest_expiry'] != 'No Expiry' && $product['nearest_expiry'] != '') {
                                                $today = new DateTime();
                                                $expiry = new DateTime($product['nearest_expiry']);
                                                $diff = $today->diff($expiry)->days;
                                                
                                                if ($expiry < $today) {
                                                    $expiry_status = 'text-danger';
                                                } elseif ($diff <= 30) {
                                                    $expiry_status = 'text-warning';
                                                }
                                            }
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <?php if($product['image']): ?>
                                                        <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                                             alt="<?php echo htmlspecialchars($product['name']); ?>" 
                                                             class="rounded me-3" width="50" height="50">
                                                    <?php else: ?>
                                                        <div class="rounded bg-light d-flex align-items-center justify-content-center me-3" 
                                                             style="width: 50px; height: 50px;">
                                                            <i class="fas fa-box text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                                        <?php if($product['description']): ?>
                                                            <br><small class="text-muted"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $product['type'] == 'raw' ? 'warning' : 
                                                         ($product['type'] == 'finished' ? 'success' : 'primary'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $product['type'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div>
                                                    <strong><?php echo number_format($product['total_stock'], 2); ?></strong>
                                                    <small class="text-muted"><?php echo htmlspecialchars($product['unit']); ?></small>
                                                </div>
                                                <?php if(isset($product['min_stock_level']) && $product['min_stock_level'] > 0): ?>
                                                    <small class="text-muted">Min: <?php echo number_format($product['min_stock_level'], 2); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?php echo $product['batch_count']; ?> batches</span>
                                                <?php if($product['batch_count'] > 0): ?>
                                                    <button class="btn btn-sm btn-outline-secondary mt-1" 
                                                            onclick="viewBatches(<?php echo $product['id']; ?>)">
                                                        View
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong>$<?php echo number_format($product['avg_cost_price'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <strong>$<?php echo number_format($product['price'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <strong class="text-success">$<?php echo number_format($stock_value, 2); ?></strong>
                                            </td>
                                            <td class="<?php echo $expiry_status; ?>">
                                                <?php 
                                                if($product['nearest_expiry'] && $product['nearest_expiry'] != 'No Expiry') {
                                                    echo date('M j, Y', strtotime($product['nearest_expiry']));
                                                } else {
                                                    echo 'N/A';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $stock_status; ?>">
                                                    <?php echo $stock_status_text; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="btn-group-vertical btn-group-sm" style="min-width: 120px;">
                                                    <a href="product_details.php?id=<?php echo $product['id']; ?>" 
                                                       class="btn btn-outline-primary mb-1" title="View Details">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                    <a href="stock_in.php?product_id=<?php echo $product['id']; ?>" 
                                                       class="btn btn-outline-success mb-1" title="Add Stock">
                                                        <i class="fas fa-plus"></i> Stock
                                                    </a>
                                                    <?php if($product['type'] == 'finished'): ?>
                                                        <a href="product_ingredients.php?id=<?php echo $product['id']; ?>" 
                                                           class="btn btn-outline-info" title="View Recipe">
                                                            <i class="fas fa-list"></i> Recipe
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <?php if($total_pages > 1): ?>
                            <nav aria-label="Products pagination">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                                <?php echo $i; ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
function viewBatches(productId) {
    window.location.href = 'product_batches.php?id=' + productId;
}

function exportProducts() {
    const params = new URLSearchParams(window.location.search);
    window.open('export_products.php?' + params.toString(), '_blank');
}
</script>

<?php include('footer.php'); ?>