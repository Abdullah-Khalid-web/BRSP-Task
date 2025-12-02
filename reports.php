<?php
include('header.php');
if ($role == 'user' || $role == 'viewer') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php');
include('sidebar.php');

$user_id = $_SESSION['user_id'] ?? null;
$sql11 = "SELECT * FROM users WHERE id = ?";
$stmt11 = $conn->prepare($sql11);
$stmt11->execute([$user_id]);
$user = $stmt11->fetch(PDO::FETCH_ASSOC);
$company_id = $user['company_id'];

// Default date range (last 30 days)
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$report_type = $_GET['report_type'] ?? 'sales_summary';
$product_id = $_GET['product_id'] ?? '';
$category = $_GET['category'] ?? '';

// Get products for filters
$sql_products = "SELECT id, name FROM products WHERE company_id = ? AND status = 'active' ORDER BY name";
$stmt_products = $conn->prepare($sql_products);
$stmt_products->execute([$company_id]);
$products = $stmt_products->fetchAll();

// Sales Summary Report
if($report_type == 'sales_summary') {
    $sql_sales = "SELECT 
                 DATE(b.bill_date) as sale_date,
                 COUNT(*) as total_bills,
                 SUM(b.total_price) as total_revenue,
                 SUM(so.quantity) as total_quantity_sold,
                 AVG(b.total_price) as avg_bill_amount
                 FROM bill b
                 JOIN stock_out so ON b.id = so.bill_id
                 WHERE b.company_id = ? AND b.status = 'paid'
                 AND DATE(b.bill_date) BETWEEN ? AND ?
                 GROUP BY DATE(b.bill_date)
                 ORDER BY sale_date DESC";
    
    $stmt_sales = $conn->prepare($sql_sales);
    $stmt_sales->execute([$company_id, $start_date, $end_date]);
    $sales_data = $stmt_sales->fetchAll();
    
    // Total statistics
    $sql_totals = "SELECT 
                  COUNT(*) as total_bills,
                  SUM(total_price) as total_revenue,
                  AVG(total_price) as avg_bill
                  FROM bill 
                  WHERE company_id = ? AND status = 'paid'
                  AND DATE(bill_date) BETWEEN ? AND ?";
    
    $stmt_totals = $conn->prepare($sql_totals);
    $stmt_totals->execute([$company_id, $start_date, $end_date]);
    $totals = $stmt_totals->fetch();
}

// Product Sales Report
if($report_type == 'product_sales') {
    $sql_product_sales = "SELECT 
                         p.id,
                         p.name,
                         p.unit,
                         SUM(so.quantity) as total_sold,
                         SUM(so.total_amount) as total_revenue,
                         AVG(so.price) as avg_sale_price,
                         COUNT(DISTINCT so.bill_id) as times_sold
                         FROM products p
                         JOIN stock_out so ON p.id = so.product_id
                         JOIN bill b ON so.bill_id = b.id
                         WHERE p.company_id = ? AND b.status = 'paid'";
    
    $params = [$company_id];
    
    if(!empty($product_id)) {
        $sql_product_sales .= " AND p.id = ?";
        $params[] = $product_id;
    }
    
    $sql_product_sales .= " AND DATE(b.bill_date) BETWEEN ? AND ?
                           GROUP BY p.id
                           ORDER BY total_revenue DESC";
    
    $params[] = $start_date;
    $params[] = $end_date;
    
    $stmt_product_sales = $conn->prepare($sql_product_sales);
    $stmt_product_sales->execute($params);
    $product_sales = $stmt_product_sales->fetchAll();
}

// Inventory Report
if($report_type == 'inventory') {
    $sql_inventory = "SELECT 
                     p.id,
                     p.name,
                     p.type,
                     p.unit,
                     p.price as selling_price,
                     COALESCE(SUM(s.current_quantity), 0) as current_stock,
                     COALESCE(SUM(s.current_quantity * s.avg_price), 0) as stock_value,
                     COUNT(DISTINCT s.batch_no) as batch_count,
                     COALESCE(MIN(s.expiry_date), NULL) as nearest_expiry
                     FROM products p
                     LEFT JOIN stock s ON p.id = s.product_id AND s.company_id = p.company_id
                     WHERE p.company_id = ? AND p.status = 'active'";
    
    $params = [$company_id];
    
    if(!empty($category)) {
        $sql_inventory .= " AND p.type = ?";
        $params[] = $category;
    }
    
    $sql_inventory .= " GROUP BY p.id
                       ORDER BY stock_value DESC";
    
    $stmt_inventory = $conn->prepare($sql_inventory);
    $stmt_inventory->execute($params);
    $inventory_data = $stmt_inventory->fetchAll();
}

// Ingredient Usage Report
if($report_type == 'ingredient_usage') {
    $sql_ingredient_usage = "SELECT 
                            p.id as product_id,
                            p.name as product_name,
                            ip.id as ingredient_id,
                            ip.name as ingredient_name,
                            ip.unit as ingredient_unit,
                            i.quantity_required,
                            SUM(so.quantity) as product_sold,
                            (i.quantity_required * SUM(so.quantity)) as total_ingredient_used,
                            ipc.current_stock as ingredient_current_stock
                            FROM products p
                            JOIN ingredient i ON p.id = i.product_id
                            JOIN products ip ON i.ingredient_product_id = ip.id
                            JOIN stock_out so ON p.id = so.product_id
                            JOIN bill b ON so.bill_id = b.id
                            LEFT JOIN (
                                SELECT product_id, SUM(current_quantity) as current_stock
                                FROM stock 
                                WHERE company_id = ?
                                GROUP BY product_id
                            ) ipc ON ip.id = ipc.product_id
                            WHERE p.company_id = ? AND p.type = 'finished' 
                            AND b.status = 'paid'
                            AND DATE(b.bill_date) BETWEEN ? AND ?";
    
    $params = [$company_id, $company_id, $start_date, $end_date];
    
    if(!empty($product_id)) {
        $sql_ingredient_usage .= " AND p.id = ?";
        $params[] = $product_id;
    }
    
    $sql_ingredient_usage .= " GROUP BY p.id, ip.id
                              ORDER BY total_ingredient_used DESC";
    
    $stmt_ingredient_usage = $conn->prepare($sql_ingredient_usage);
    $stmt_ingredient_usage->execute($params);
    $ingredient_usage = $stmt_ingredient_usage->fetchAll();
}

// Low Stock Report
if($report_type == 'low_stock') {
    $sql_low_stock = "SELECT 
                     p.id,
                     p.name,
                     p.unit,
                     p.min_stock_level,
                     COALESCE(SUM(s.current_quantity), 0) as current_stock,
                     COALESCE(MIN(s.expiry_date), NULL) as nearest_expiry
                     FROM products p
                     LEFT JOIN stock s ON p.id = s.product_id AND s.company_id = p.company_id
                     WHERE p.company_id = ? AND p.status = 'active'
                     GROUP BY p.id
                     HAVING current_stock <= p.min_stock_level OR current_stock = 0
                     ORDER BY current_stock ASC";
    
    $stmt_low_stock = $conn->prepare($sql_low_stock);
    $stmt_low_stock->execute([$company_id]);
    $low_stock_items = $stmt_low_stock->fetchAll();
}

// Expiry Report
if($report_type == 'expiry') {
    $sql_expiry = "SELECT 
                  p.id,
                  p.name,
                  p.unit,
                  s.batch_no,
                  s.current_quantity,
                  s.expiry_date,
                  s.avg_price,
                  DATEDIFF(s.expiry_date, CURDATE()) as days_until_expiry
                  FROM stock s
                  JOIN products p ON s.product_id = p.id
                  WHERE s.company_id = ? AND s.current_quantity > 0 
                  AND s.expiry_date IS NOT NULL
                  ORDER BY s.expiry_date ASC";
    
    $stmt_expiry = $conn->prepare($sql_expiry);
    $stmt_expiry->execute([$company_id]);
    $expiry_data = $stmt_expiry->fetchAll();
}
?>

<!--begin::App Main-->
<main class="app-main reports-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Business Reports & Analytics</h4>
                    <div class="btn-group">
                        <button class="btn btn-success btn-sm" onclick="exportReport()">
                            <i class="fas fa-download"></i> Export Report
                        </button>
                        <button class="btn btn-primary btn-sm" onclick="printReport()">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <!-- Report Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Report Filters</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" action="" id="reportForm">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="report_type" class="form-label">Report Type</label>
                                    <select class="form-select" id="report_type" name="report_type" onchange="updateFilters()">
                                        <option value="sales_summary" <?php echo $report_type == 'sales_summary' ? 'selected' : ''; ?>>Sales Summary</option>
                                        <option value="product_sales" <?php echo $report_type == 'product_sales' ? 'selected' : ''; ?>>Product Sales</option>
                                        <option value="inventory" <?php echo $report_type == 'inventory' ? 'selected' : ''; ?>>Inventory Status</option>
                                        <option value="ingredient_usage" <?php echo $report_type == 'ingredient_usage' ? 'selected' : ''; ?>>Ingredient Usage</option>
                                        <option value="low_stock" <?php echo $report_type == 'low_stock' ? 'selected' : ''; ?>>Low Stock Alert</option>
                                        <option value="expiry" <?php echo $report_type == 'expiry' ? 'selected' : ''; ?>>Expiry Report</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-2">
                                    <label for="start_date" class="form-label">Start Date</label>
                                    <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $start_date; ?>">
                                </div>
                                
                                <div class="col-md-2">
                                    <label for="end_date" class="form-label">End Date</label>
                                    <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $end_date; ?>">
                                </div>
                                
                                <div class="col-md-2" id="productFilter" style="display: <?php echo in_array($report_type, ['product_sales', 'ingredient_usage']) ? 'block' : 'none'; ?>;">
                                    <label for="product_id" class="form-label">Product</label>
                                    <select class="form-select" id="product_id" name="product_id">
                                        <option value="">All Products</option>
                                        <?php foreach($products as $product): ?>
                                            <option value="<?php echo $product['id']; ?>" <?php echo $product_id == $product['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($product['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-2" id="categoryFilter" style="display: <?php echo $report_type == 'inventory' ? 'block' : 'none'; ?>;">
                                    <label for="category" class="form-label">Category</label>
                                    <select class="form-select" id="category" name="category">
                                        <option value="">All Categories</option>
                                        <option value="raw" <?php echo $category == 'raw' ? 'selected' : ''; ?>>Raw Materials</option>
                                        <option value="finished" <?php echo $category == 'finished' ? 'selected' : ''; ?>>Finished Products</option>
                                        <option value="semi_finished" <?php echo $category == 'semi_finished' ? 'selected' : ''; ?>>Semi-Finished</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-1">
                                    <label class="form-label">&nbsp;</label>
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-primary">Generate</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Report Content -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">
                            <?php 
                            $report_titles = [
                                'sales_summary' => 'Sales Summary Report',
                                'product_sales' => 'Product Sales Report',
                                'inventory' => 'Inventory Status Report',
                                'ingredient_usage' => 'Ingredient Usage Report',
                                'low_stock' => 'Low Stock Alert Report',
                                'expiry' => 'Product Expiry Report'
                            ];
                            echo $report_titles[$report_type];
                            ?>
                        </h5>
                        <div class="text-muted">
                            Period: <?php echo date('M j, Y', strtotime($start_date)); ?> - <?php echo date('M j, Y', strtotime($end_date)); ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <!-- Sales Summary Report -->
                        <?php if($report_type == 'sales_summary'): ?>
                            <?php if(empty($sales_data)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                                    <h5 class="text-muted">No sales data found</h5>
                                    <p class="text-muted">No sales records found for the selected period.</p>
                                </div>
                            <?php else: ?>
                                <!-- Summary Cards -->
                                <div class="row mb-4">
                                    <div class="col-md-3">
                                        <div class="card bg-primary text-white">
                                            <div class="card-body text-center">
                                                <h3><?php echo $totals['total_bills']; ?></h3>
                                                <small>Total Bills</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-success text-white">
                                            <div class="card-body text-center">
                                                <h3>$<?php echo number_format($totals['total_revenue'], 2); ?></h3>
                                                <small>Total Revenue</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-info text-white">
                                            <div class="card-body text-center">
                                                <h3>$<?php echo number_format($totals['avg_bill'], 2); ?></h3>
                                                <small>Average Bill</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-warning text-white">
                                            <div class="card-body text-center">
                                                <h3><?php echo count($sales_data); ?></h3>
                                                <small>Active Days</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Date</th>
                                                <th>Bills Count</th>
                                                <th>Quantity Sold</th>
                                                <th>Revenue</th>
                                                <th>Average Bill</th>
                                                <th>Trend</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($sales_data as $sale): ?>
                                            <tr>
                                                <td><strong><?php echo date('M j, Y', strtotime($sale['sale_date'])); ?></strong></td>
                                                <td><?php echo $sale['total_bills']; ?></td>
                                                <td><?php echo number_format($sale['total_quantity_sold'], 2); ?></td>
                                                <td><strong class="text-success">$<?php echo number_format($sale['total_revenue'], 2); ?></strong></td>
                                                <td>$<?php echo number_format($sale['avg_bill_amount'], 2); ?></td>
                                                <td>
                                                    <?php if($sale['total_revenue'] > 100): ?>
                                                        <span class="badge bg-success">High</span>
                                                    <?php elseif($sale['total_revenue'] > 50): ?>
                                                        <span class="badge bg-warning">Medium</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Low</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                        <!-- Product Sales Report -->
                        <?php elseif($report_type == 'product_sales'): ?>
                            <?php if(empty($product_sales)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-box fa-3x text-muted mb-3"></i>
                                    <h5 class="text-muted">No product sales data</h5>
                                    <p class="text-muted">No sales found for the selected criteria.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Product</th>
                                                <th>Times Sold</th>
                                                <th>Total Quantity</th>
                                                <th>Avg Sale Price</th>
                                                <th>Total Revenue</th>
                                                <th>Performance</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($product_sales as $product): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                                    <br><small class="text-muted">Unit: <?php echo htmlspecialchars($product['unit']); ?></small>
                                                </td>
                                                <td><?php echo $product['times_sold']; ?></td>
                                                <td><?php echo number_format($product['total_sold'], 2); ?> <?php echo htmlspecialchars($product['unit']); ?></td>
                                                <td>$<?php echo number_format($product['avg_sale_price'], 2); ?></td>
                                                <td><strong class="text-success">$<?php echo number_format($product['total_revenue'], 2); ?></strong></td>
                                                <td>
                                                    <?php 
                                                    $performance = $product['total_revenue'] / array_sum(array_column($product_sales, 'total_revenue')) * 100;
                                                    if($performance > 20): ?>
                                                        <span class="badge bg-success">Top</span>
                                                    <?php elseif($performance > 10): ?>
                                                        <span class="badge bg-warning">Good</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-info">Average</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                        <!-- Inventory Report -->
                        <?php elseif($report_type == 'inventory'): ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-striped">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Product</th>
                                            <th>Type</th>
                                            <th>Current Stock</th>
                                            <th>Batches</th>
                                            <th>Selling Price</th>
                                            <th>Stock Value</th>
                                            <th>Nearest Expiry</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($inventory_data as $item): 
                                            $stock_status = $item['current_stock'] > 0 ? 'success' : 'danger';
                                            $stock_status_text = $item['current_stock'] > 0 ? 'In Stock' : 'Out of Stock';
                                            
                                            if($item['current_stock'] > 0 && $item['current_stock'] <= 10) {
                                                $stock_status = 'warning';
                                                $stock_status_text = 'Low Stock';
                                            }
                                        ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $item['type'] == 'raw' ? 'warning' : 
                                                         ($item['type'] == 'finished' ? 'success' : 'primary'); 
                                                ?>">
                                                    <?php echo ucfirst($item['type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo number_format($item['current_stock'], 2); ?> 
                                                <small class="text-muted"><?php echo htmlspecialchars($item['unit']); ?></small>
                                            </td>
                                            <td><?php echo $item['batch_count']; ?> batches</td>
                                            <td>$<?php echo number_format($item['selling_price'], 2); ?></td>
                                            <td><strong class="text-info">$<?php echo number_format($item['stock_value'], 2); ?></strong></td>
                                            <td>
                                                <?php if($item['nearest_expiry']): ?>
                                                    <?php echo date('M j, Y', strtotime($item['nearest_expiry'])); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $stock_status; ?>">
                                                    <?php echo $stock_status_text; ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                        <!-- Ingredient Usage Report -->
                        <?php elseif($report_type == 'ingredient_usage'): ?>
                            <?php if(empty($ingredient_usage)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-list fa-3x text-muted mb-3"></i>
                                    <h5 class="text-muted">No ingredient usage data</h5>
                                    <p class="text-muted">No finished product sales found for the selected period.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Product</th>
                                                <th>Ingredient</th>
                                                <th>Qty per Unit</th>
                                                <th>Product Sold</th>
                                                <th>Total Used</th>
                                                <th>Current Stock</th>
                                                <th>Usage Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($ingredient_usage as $usage): 
                                                $usage_percentage = $usage['ingredient_current_stock'] > 0 ? 
                                                    ($usage['total_ingredient_used'] / $usage['ingredient_current_stock']) * 100 : 0;
                                                $status_class = $usage_percentage > 80 ? 'danger' : ($usage_percentage > 50 ? 'warning' : 'success');
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($usage['product_name']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($usage['ingredient_name']); ?></td>
                                                <td><?php echo number_format($usage['quantity_required'], 2); ?> <?php echo htmlspecialchars($usage['ingredient_unit']); ?></td>
                                                <td><?php echo number_format($usage['product_sold'], 2); ?></td>
                                                <td><?php echo number_format($usage['total_ingredient_used'], 2); ?> <?php echo htmlspecialchars($usage['ingredient_unit']); ?></td>
                                                <td><?php echo number_format($usage['ingredient_current_stock'], 2); ?> <?php echo htmlspecialchars($usage['ingredient_unit']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $status_class; ?>">
                                                        <?php echo number_format($usage_percentage, 1); ?>% Used
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                        <!-- Low Stock Report -->
                        <?php elseif($report_type == 'low_stock'): ?>
                            <?php if(empty($low_stock_items)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                    <h5 class="text-success">All products are well stocked!</h5>
                                    <p class="text-muted">No low stock alerts at this time.</p>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>Alert:</strong> <?php echo count($low_stock_items); ?> product(s) need attention
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-warning">
                                            <tr>
                                                <th>Product</th>
                                                <th>Current Stock</th>
                                                <th>Minimum Level</th>
                                                <th>Difference</th>
                                                <th>Nearest Expiry</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($low_stock_items as $item): 
                                                $difference = $item['min_stock_level'] - $item['current_stock'];
                                                $status = $item['current_stock'] == 0 ? 'Out of Stock' : 'Low Stock';
                                                $badge_class = $item['current_stock'] == 0 ? 'danger' : 'warning';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                                                <td>
                                                    <span class="text-danger"><?php echo number_format($item['current_stock'], 2); ?></span>
                                                    <small class="text-muted"><?php echo htmlspecialchars($item['unit']); ?></small>
                                                </td>
                                                <td><?php echo number_format($item['min_stock_level'], 2); ?> <?php echo htmlspecialchars($item['unit']); ?></td>
                                                <td>
                                                    <span class="text-danger">-<?php echo number_format($difference, 2); ?></span>
                                                    <?php echo htmlspecialchars($item['unit']); ?>
                                                </td>
                                                <td>
                                                    <?php if($item['nearest_expiry']): ?>
                                                        <?php echo date('M j, Y', strtotime($item['nearest_expiry'])); ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">N/A</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $badge_class; ?>">
                                                        <?php echo $status; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="stock_in.php?product_id=<?php echo $item['id']; ?>" class="btn btn-success btn-sm">
                                                        <i class="fas fa-plus"></i> Add Stock
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                        <!-- Expiry Report -->
                        <?php elseif($report_type == 'expiry'): ?>
                            <?php if(empty($expiry_data)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-calendar-check fa-3x text-success mb-3"></i>
                                    <h5 class="text-success">No expiry concerns!</h5>
                                    <p class="text-muted">All products have sufficient shelf life.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Product</th>
                                                <th>Batch No</th>
                                                <th>Quantity</th>
                                                <th>Expiry Date</th>
                                                <th>Days Left</th>
                                                <th>Status</th>
                                                <th>Value</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($expiry_data as $item): 
                                                $status_class = '';
                                                $status_text = '';
                                                
                                                if($item['days_until_expiry'] < 0) {
                                                    $status_class = 'danger';
                                                    $status_text = 'Expired';
                                                } elseif($item['days_until_expiry'] <= 7) {
                                                    $status_class = 'danger';
                                                    $status_text = 'Critical';
                                                } elseif($item['days_until_expiry'] <= 30) {
                                                    $status_class = 'warning';
                                                    $status_text = 'Soon';
                                                } else {
                                                    $status_class = 'success';
                                                    $status_text = 'Good';
                                                }
                                                
                                                $batch_value = $item['current_quantity'] * $item['avg_price'];
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                                                <td><code><?php echo htmlspecialchars($item['batch_no']); ?></code></td>
                                                <td><?php echo number_format($item['current_quantity'], 2); ?> <?php echo htmlspecialchars($item['unit']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($item['expiry_date'])); ?></td>
                                                <td>
                                                    <?php if($item['days_until_expiry'] < 0): ?>
                                                        <span class="text-danger">Expired <?php echo abs($item['days_until_expiry']); ?> days ago</span>
                                                    <?php else: ?>
                                                        <?php echo $item['days_until_expiry']; ?> days
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $status_class; ?>">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                </td>
                                                <td>$<?php echo number_format($batch_value, 2); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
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
function updateFilters() {
    const reportType = document.getElementById('report_type').value;
    const productFilter = document.getElementById('productFilter');
    const categoryFilter = document.getElementById('categoryFilter');
    
    // Show/hide filters based on report type
    if(reportType === 'product_sales' || reportType === 'ingredient_usage') {
        productFilter.style.display = 'block';
        categoryFilter.style.display = 'none';
    } else if(reportType === 'inventory') {
        productFilter.style.display = 'none';
        categoryFilter.style.display = 'block';
    } else {
        productFilter.style.display = 'none';
        categoryFilter.style.display = 'none';
    }
    
    // Update date requirements
    const startDate = document.getElementById('start_date');
    const endDate = document.getElementById('end_date');
    
    if(reportType === 'low_stock' || reportType === 'expiry') {
        startDate.required = false;
        endDate.required = false;
    } else {
        startDate.required = true;
        endDate.required = true;
    }
}

function exportReport() {
    const form = document.getElementById('reportForm');
    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    
    // You can implement CSV export here
    alert('Export feature would generate a CSV file for the current report.\nParameters: ' + params.toString());
    
    // Example implementation:
    // window.open('export_reports.php?' + params.toString(), '_blank');
}

function printReport() {
    window.print();
}

// Initialize filters on page load
document.addEventListener('DOMContentLoaded', function() {
    updateFilters();
});
</script>

<?php include('footer.php'); ?>