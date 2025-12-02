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

// Get product ID from URL
$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($product_id == 0) {
    header('Location: products_list.php');
    exit();
}

// Get product details with stock information
$sql_product = "SELECT p.*, 
               COALESCE(SUM(s.current_quantity), 0) as total_stock,
               COUNT(DISTINCT s.batch_no) as batch_count,
               COALESCE(MIN(s.expiry_date), NULL) as nearest_expiry,
               COALESCE(MAX(s.expiry_date), NULL) as farthest_expiry,
               COALESCE(SUM(s.current_quantity * s.avg_price) / NULLIF(SUM(s.current_quantity), 0), p.price) as avg_cost_price,
               COALESCE(SUM(s.current_quantity * s.avg_price), 0) as total_stock_value
               FROM products p 
               LEFT JOIN stock s ON p.id = s.product_id AND p.company_id = s.company_id
               WHERE p.id = ? AND p.company_id = ?
               GROUP BY p.id";

$stmt_product = $conn->prepare($sql_product);
$stmt_product->execute([$product_id, $company_id]);
$product = $stmt_product->fetch();

if(!$product) {
    header('Location: products_list.php');
    exit();
}

// Get batch details
$sql_batches = "SELECT s.*, 
               (s.current_quantity * s.avg_price) as batch_value,
               DATEDIFF(s.expiry_date, CURDATE()) as days_until_expiry
               FROM stock s 
               WHERE s.product_id = ? AND s.company_id = ?
               ORDER BY s.expiry_date ASC";

$stmt_batches = $conn->prepare($sql_batches);
$stmt_batches->execute([$product_id, $company_id]);
$batches = $stmt_batches->fetchAll();

// Get product ingredients if it's a finished product
$ingredients = [];
if($product['type'] == 'finished') {
    $sql_ingredients = "SELECT i.*, p.name as ingredient_name, p.unit as ingredient_unit, 
                       p.price as ingredient_price, 
                       COALESCE(SUM(s.current_quantity), 0) as ingredient_stock
                       FROM ingredient i
                       JOIN products p ON i.ingredient_product_id = p.id
                       LEFT JOIN stock s ON p.id = s.product_id AND s.company_id = ?
                       WHERE i.product_id = ? AND i.company_id = ?
                       GROUP BY i.id";
    
    $stmt_ingredients = $conn->prepare($sql_ingredients);
    $stmt_ingredients->execute([$company_id, $product_id, $company_id]);
    $ingredients = $stmt_ingredients->fetchAll();
}

// Get sales history (last 30 days)
$sql_sales = "SELECT so.*, b.bill_date, b.bill_no
             FROM stock_out so
             JOIN bill b ON so.bill_id = b.id
             WHERE so.product_id = ? AND so.company_id = ?
             AND b.bill_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
             ORDER BY b.bill_date DESC
             LIMIT 10";

$stmt_sales = $conn->prepare($sql_sales);
$stmt_sales->execute([$product_id, $company_id]);
$recent_sales = $stmt_sales->fetchAll();

// Calculate sales statistics
$sql_sales_stats = "SELECT 
                   COUNT(*) as total_sales,
                   SUM(so.quantity) as total_quantity_sold,
                   SUM(so.total_amount) as total_revenue,
                   AVG(so.price) as avg_sale_price
                   FROM stock_out so
                   JOIN bill b ON so.bill_id = b.id
                   WHERE so.product_id = ? AND so.company_id = ?";

$stmt_sales_stats = $conn->prepare($sql_sales_stats);
$stmt_sales_stats->execute([$product_id, $company_id]);
$sales_stats = $stmt_sales_stats->fetch();

// Calculate expiry alerts
$expiring_soon = 0;
$expired = 0;
foreach($batches as $batch) {
    if($batch['expiry_date']) {
        $days = $batch['days_until_expiry'];
        if($days < 0) {
            $expired++;
        } elseif($days <= 30) {
            $expiring_soon++;
        }
    }
}
?>

<!--begin::App Main-->
<main class="app-main product-details-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Product Details</h4>
                    <div class="btn-group">
                        <a href="products_list.php" class="btn btn-secondary btn-sm">Back to Products</a>
                        <a href="edit_product.php?id=<?php echo $product_id; ?>" class="btn btn-primary btn-sm">Edit Product</a>
                        <a href="stock_in.php?product_id=<?php echo $product_id; ?>" class="btn btn-success btn-sm">Add Stock</a>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <div class="row">
            <!-- Left Column - Product Information -->
            <div class="col-lg-4">
                <!-- Product Card -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title">Product Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-4">
                            <?php if($product['image']): ?>
                                <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                     alt="<?php echo htmlspecialchars($product['name']); ?>" 
                                     class="img-fluid rounded" style="max-height: 200px;">
                            <?php else: ?>
                                <div class="bg-light rounded d-flex align-items-center justify-content-center" 
                                     style="height: 200px;">
                                    <i class="fas fa-box fa-3x text-muted"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <table class="table table-borderless">
                            <tr>
                                <td><strong>Name:</strong></td>
                                <td><?php echo htmlspecialchars($product['name']); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Type:</strong></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $product['type'] == 'raw' ? 'warning' : 
                                             ($product['type'] == 'finished' ? 'success' : 'primary'); 
                                    ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $product['type'])); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Unit:</strong></td>
                                <td><?php echo htmlspecialchars($product['unit']); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Selling Price:</strong></td>
                                <td><strong class="text-success">$<?php echo number_format($product['price'], 2); ?></strong></td>
                            </tr>
                            <tr>
                                <td><strong>Avg Cost:</strong></td>
                                <td><strong class="text-info">$<?php echo number_format($product['avg_cost_price'], 2); ?></strong></td>
                            </tr>
                            <tr>
                                <td><strong>Profit Margin:</strong></td>
                                <td>
                                    <?php 
                                    $margin = $product['price'] - $product['avg_cost_price'];
                                    $margin_percentage = $product['avg_cost_price'] > 0 ? ($margin / $product['avg_cost_price']) * 100 : 0;
                                    $margin_class = $margin_percentage >= 0 ? 'text-success' : 'text-danger';
                                    ?>
                                    <strong class="<?php echo $margin_class; ?>">
                                        $<?php echo number_format($margin, 2); ?> 
                                        (<?php echo number_format($margin_percentage, 1); ?>%)
                                    </strong>
                                </td>
                            </tr>
                            <?php if($product['description']): ?>
                            <tr>
                                <td><strong>Description:</strong></td>
                                <td><?php echo htmlspecialchars($product['description']); ?></td>
                            </tr>
                            <?php endif; ?>
                            <tr>
                                <td><strong>Status:</strong></td>
                                <td>
                                    <span class="badge bg-<?php echo $product['status'] == 'active' ? 'success' : 'danger'; ?>">
                                        <?php echo ucfirst($product['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Created:</strong></td>
                                <td><?php echo date('M j, Y g:i A', strtotime($product['created_at'])); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Updated:</strong></td>
                                <td><?php echo date('M j, Y g:i A', strtotime($product['updated_at'])); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title">Quick Actions</h6>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="stock_in.php?product_id=<?php echo $product_id; ?>" class="btn btn-success">
                                <i class="fas fa-plus-circle"></i> Add Stock
                            </a>
                            <a href="edit_product.php?id=<?php echo $product_id; ?>" class="btn btn-primary">
                                <i class="fas fa-edit"></i> Edit Product
                            </a>
                            <?php if($product['type'] == 'finished'): ?>
                                <a href="product_ingredients.php?id=<?php echo $product_id; ?>" class="btn btn-info">
                                    <i class="fas fa-list"></i> Manage Recipe
                                </a>
                            <?php endif; ?>
                            <a href="sales.php?product_id=<?php echo $product_id; ?>" class="btn btn-warning">
                                <i class="fas fa-cash-register"></i> Make Sale
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column - Stock & Details -->
            <div class="col-lg-8">
                <!-- Stock Overview -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($product['total_stock'], 2); ?></h3>
                                <small>Total Stock (<?php echo htmlspecialchars($product['unit']); ?>)</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h3><?php echo count($batches); ?></h3>
                                <small>Active Batches</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center">
                                <h3>$<?php echo number_format($product['total_stock_value'], 2); ?></h3>
                                <small>Stock Value</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h3><?php echo $sales_stats['total_sales'] ?? 0; ?></h3>
                                <small>Total Sales</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Expiry Alerts -->
                <?php if($expiring_soon > 0 || $expired > 0): ?>
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card border-danger">
                            <div class="card-header bg-danger text-white">
                                <h6 class="card-title mb-0">
                                    <i class="fas fa-exclamation-triangle"></i> Expiry Alerts
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <?php if($expired > 0): ?>
                                    <div class="col-6">
                                        <h4 class="text-danger"><?php echo $expired; ?></h4>
                                        <small>Expired Batches</small>
                                    </div>
                                    <?php endif; ?>
                                    <?php if($expiring_soon > 0): ?>
                                    <div class="col-6">
                                        <h4 class="text-warning"><?php echo $expiring_soon; ?></h4>
                                        <small>Expiring Soon (≤30 days)</small>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Batch Details -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">Stock Batches</h5>
                        <span class="badge bg-primary"><?php echo count($batches); ?> batches</span>
                    </div>
                    <div class="card-body">
                        <?php if(empty($batches)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-box-open fa-2x text-muted mb-2"></i>
                                <p class="text-muted">No stock batches found for this product.</p>
                                <a href="stock_in.php?product_id=<?php echo $product_id; ?>" class="btn btn-success">Add Stock</a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-sm">
                                    <thead>
                                        <tr>
                                            <th>Batch No</th>
                                            <th>Quantity</th>
                                            <th>Avg Cost</th>
                                            <th>Batch Value</th>
                                            <th>Expiry Date</th>
                                            <th>Status</th>
                                            <th>Stock Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($batches as $batch): 
                                            $expiry_status = '';
                                            $expiry_text = '';
                                            
                                            if($batch['expiry_date']) {
                                                if($batch['days_until_expiry'] < 0) {
                                                    $expiry_status = 'danger';
                                                    $expiry_text = 'Expired';
                                                } elseif($batch['days_until_expiry'] <= 30) {
                                                    $expiry_status = 'warning';
                                                    $expiry_text = $batch['days_until_expiry'] . ' days';
                                                } else {
                                                    $expiry_status = 'success';
                                                    $expiry_text = $batch['days_until_expiry'] . ' days';
                                                }
                                            } else {
                                                $expiry_status = 'secondary';
                                                $expiry_text = 'No Expiry';
                                            }
                                        ?>
                                        <tr>
                                            <td><code><?php echo htmlspecialchars($batch['batch_no']); ?></code></td>
                                            <td>
                                                <strong><?php echo number_format($batch['current_quantity'], 2); ?></strong>
                                                <small class="text-muted"><?php echo htmlspecialchars($product['unit']); ?></small>
                                            </td>
                                            <td>$<?php echo number_format($batch['avg_price'], 2); ?></td>
                                            <td>$<?php echo number_format($batch['batch_value'], 2); ?></td>
                                            <td>
                                                <?php if($batch['expiry_date']): ?>
                                                    <?php echo date('M j, Y', strtotime($batch['expiry_date'])); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">No Expiry</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $expiry_status; ?>">
                                                    <?php echo $expiry_text; ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($batch['created_at'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Ingredients Section (for finished products) -->
                <?php if($product['type'] == 'finished' && !empty($ingredients)): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title">Product Recipe</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm">
                                <thead>
                                    <tr>
                                        <th>Ingredient</th>
                                        <th>Quantity Required</th>
                                        <th>Unit</th>
                                        <th>Current Stock</th>
                                        <th>Cost per Unit</th>
                                        <th>Total Cost</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_recipe_cost = 0;
                                    foreach($ingredients as $ingredient): 
                                        $ingredient_cost = $ingredient['quantity_required'] * $ingredient['ingredient_price'];
                                        $total_recipe_cost += $ingredient_cost;
                                        $stock_status = $ingredient['ingredient_stock'] >= $ingredient['quantity_required'] ? 'success' : 'danger';
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($ingredient['ingredient_name']); ?></td>
                                        <td><?php echo number_format($ingredient['quantity_required'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($ingredient['unit']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $stock_status; ?>">
                                                <?php echo number_format($ingredient['ingredient_stock'], 2); ?>
                                                <?php echo htmlspecialchars($ingredient['ingredient_unit']); ?>
                                            </span>
                                        </td>
                                        <td>$<?php echo number_format($ingredient['ingredient_price'], 2); ?></td>
                                        <td>$<?php echo number_format($ingredient_cost, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-info">
                                        <td colspan="5" class="text-end"><strong>Total Recipe Cost:</strong></td>
                                        <td><strong>$<?php echo number_format($total_recipe_cost, 2); ?></strong></td>
                                    </tr>
                                    <tr class="table-success">
                                        <td colspan="5" class="text-end"><strong>Profit per Unit:</strong></td>
                                        <td>
                                            <strong class="text-success">
                                                $<?php echo number_format($product['price'] - $total_recipe_cost, 2); ?>
                                                (<?php echo number_format((($product['price'] - $total_recipe_cost) / $total_recipe_cost) * 100, 1); ?>%)
                                            </strong>
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Recent Sales -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Recent Sales (Last 30 Days)</h5>
                    </div>
                    <div class="card-body">
                        <?php if(empty($recent_sales)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-chart-line fa-2x text-muted mb-2"></i>
                                <p class="text-muted">No recent sales found for this product.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-sm">
                                    <thead>
                                        <tr>
                                            <th>Bill No</th>
                                            <th>Date</th>
                                            <th>Quantity</th>
                                            <th>Price</th>
                                            <th>Total</th>
                                            <th>Batch</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($recent_sales as $sale): ?>
                                        <tr>
                                            <td>
                                                <a href="bill_details.php?id=<?php echo $sale['bill_id']; ?>" class="text-decoration-none">
                                                    <?php echo htmlspecialchars($sale['bill_no']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($sale['bill_date'])); ?></td>
                                            <td><?php echo number_format($sale['quantity'], 2); ?></td>
                                            <td>$<?php echo number_format($sale['price'], 2); ?></td>
                                            <td><strong>$<?php echo number_format($sale['total_amount'], 2); ?></strong></td>
                                            <td><code><?php echo htmlspecialchars($sale['batch_no']); ?></code></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Sales Statistics -->
                            <div class="row mt-3 text-center">
                                <div class="col-md-3">
                                    <h6 class="text-primary"><?php echo $sales_stats['total_sales'] ?? 0; ?></h6>
                                    <small>Total Sales</small>
                                </div>
                                <div class="col-md-3">
                                    <h6 class="text-success"><?php echo number_format($sales_stats['total_quantity_sold'] ?? 0, 2); ?></h6>
                                    <small>Quantity Sold</small>
                                </div>
                                <div class="col-md-3">
                                    <h6 class="text-info">$<?php echo number_format($sales_stats['total_revenue'] ?? 0, 2); ?></h6>
                                    <small>Total Revenue</small>
                                </div>
                                <div class="col-md-3">
                                    <h6 class="text-warning">$<?php echo number_format($sales_stats['avg_sale_price'] ?? 0, 2); ?></h6>
                                    <small>Avg Sale Price</small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
function printProductDetails() {
    window.print();
}

function exportProductData() {
    // Implement export functionality
    alert('Export feature would be implemented here');
}
</script>

<?php include('footer.php'); ?>