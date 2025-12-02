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

// Get parameters
$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$transaction_type = $_GET['transaction_type'] ?? 'all';

// Get products for filter
$sql_products = "SELECT id, name, unit FROM products WHERE company_id = ? AND status = 'active' ORDER BY name";
$stmt_products = $conn->prepare($sql_products);
$stmt_products->execute([$company_id]);
$products = $stmt_products->fetchAll();

// Get selected product details
$selected_product = null;
if($product_id > 0) {
    $sql_product = "SELECT * FROM products WHERE id = ? AND company_id = ?";
    $stmt_product = $conn->prepare($sql_product);
    $stmt_product->execute([$product_id, $company_id]);
    $selected_product = $stmt_product->fetch();
}

// Get opening balance (stock before start date)
$opening_balance = 0;
if($product_id > 0) {
    $sql_opening = "SELECT COALESCE(SUM(current_quantity), 0) as opening_stock 
                   FROM stock 
                   WHERE product_id = ? AND company_id = ? 
                   AND DATE(created_at) < ?";
    $stmt_opening = $conn->prepare($sql_opening);
    $stmt_opening->execute([$product_id, $company_id, $start_date]);
    $opening_result = $stmt_opening->fetch();
    $opening_balance = $opening_result['opening_stock'];
}

// Get stock-in transactions
$stock_in_data = [];
if($product_id > 0) {
    $sql_stock_in = "SELECT 
                    si.*,
                    v.name as vendor_name,
                    p.name as product_name,
                    p.unit
                    FROM stock_in si
                    JOIN products p ON si.product_id = p.id
                    LEFT JOIN vendors v ON si.vendor_id = v.id
                    WHERE si.product_id = ? AND si.company_id = ?
                    AND DATE(si.stock_in_date) BETWEEN ? AND ?
                    ORDER BY si.stock_in_date DESC, si.created_at DESC";
    
    $stmt_stock_in = $conn->prepare($sql_stock_in);
    $stmt_stock_in->execute([$product_id, $company_id, $start_date, $end_date]);
    $stock_in_data = $stmt_stock_in->fetchAll();
}

// Get stock-out transactions
$stock_out_data = [];
if($product_id > 0) {
    $sql_stock_out = "SELECT 
                     so.*,
                     b.bill_no,
                     b.bill_date,
                     p.name as product_name,
                     p.unit
                     FROM stock_out so
                     JOIN products p ON so.product_id = p.id
                     JOIN bill b ON so.bill_id = b.id
                     WHERE so.product_id = ? AND so.company_id = ?
                     AND DATE(b.bill_date) BETWEEN ? AND ?
                     ORDER BY b.bill_date DESC, so.created_at DESC";
    
    $stmt_stock_out = $conn->prepare($sql_stock_out);
    $stmt_stock_out->execute([$product_id, $company_id, $start_date, $end_date]);
    $stock_out_data = $stmt_stock_out->fetchAll();
}

// Combine and sort all transactions
$all_transactions = [];
$running_balance = $opening_balance;

// Add opening balance entry
if($product_id > 0) {
    $all_transactions[] = [
        'type' => 'opening',
        'date' => $start_date,
        'description' => 'Opening Balance',
        'in_qty' => 0,
        'out_qty' => 0,
        'balance' => $running_balance,
        'reference' => '',
        'details' => 'Balance brought forward'
    ];
}

// Add stock-in transactions
foreach($stock_in_data as $in) {
    $running_balance += $in['quantity'];
    $all_transactions[] = [
        'type' => 'in',
        'date' => $in['stock_in_date'],
        'description' => 'Stock In - ' . $in['vendor_name'],
        'in_qty' => $in['quantity'],
        'out_qty' => 0,
        'balance' => $running_balance,
        'reference' => $in['batch_no'],
        'details' => 'Price: $' . number_format($in['price'], 2) . ' | Vendor: ' . $in['vendor_name']
    ];
}

// Add stock-out transactions
foreach($stock_out_data as $out) {
    $running_balance -= $out['quantity'];
    $all_transactions[] = [
        'type' => 'out',
        'date' => $out['bill_date'],
        'description' => 'Sale - Bill #' . $out['bill_no'],
        'in_qty' => 0,
        'out_qty' => $out['quantity'],
        'balance' => $running_balance,
        'reference' => $out['batch_no'],
        'details' => 'Price: $' . number_format($out['price'], 2) . ' | Bill: ' . $out['bill_no']
    ];
}

// Filter transactions by type if needed
if($transaction_type != 'all' && $product_id > 0) {
    $all_transactions = array_filter($all_transactions, function($transaction) use ($transaction_type) {
        return $transaction['type'] == $transaction_type;
    });
}

// Get current stock
$current_stock = 0;
if($product_id > 0) {
    $sql_current = "SELECT COALESCE(SUM(current_quantity), 0) as current_stock 
                   FROM stock 
                   WHERE product_id = ? AND company_id = ?";
    $stmt_current = $conn->prepare($sql_current);
    $stmt_current->execute([$product_id, $company_id]);
    $current_result = $stmt_current->fetch();
    $current_stock = $current_result['current_stock'];
}

// Calculate totals
$total_in = array_sum(array_column($all_transactions, 'in_qty'));
$total_out = array_sum(array_column($all_transactions, 'out_qty'));
?>

<!--begin::App Main-->
<main class="app-main product-ledger-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Product Ledger</h4>
                    <div class="btn-group">
                        <button class="btn btn-success btn-sm" onclick="exportLedger()">
                            <i class="fas fa-download"></i> Export
                        </button>
                        <button class="btn btn-primary btn-sm" onclick="printLedger()">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Filter Ledger</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" action="" id="ledgerForm">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="product_id" class="form-label">Select Product *</label>
                                    <select class="form-select" id="product_id" name="product_id" required onchange="this.form.submit()">
                                        <option value="">Choose Product...</option>
                                        <?php foreach($products as $product): ?>
                                            <option value="<?php echo $product['id']; ?>" 
                                                <?php echo $product_id == $product['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($product['name']); ?> (<?php echo htmlspecialchars($product['unit']); ?>)
                                            </option>
                                        <?php endforeach; ?>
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
                                
                                <div class="col-md-2">
                                    <label for="transaction_type" class="form-label">Transaction Type</label>
                                    <select class="form-select" id="transaction_type" name="transaction_type">
                                        <option value="all" <?php echo $transaction_type == 'all' ? 'selected' : ''; ?>>All Transactions</option>
                                        <option value="in" <?php echo $transaction_type == 'in' ? 'selected' : ''; ?>>Stock In Only</option>
                                        <option value="out" <?php echo $transaction_type == 'out' ? 'selected' : ''; ?>>Stock Out Only</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-2">
                                    <label class="form-label">&nbsp;</label>
                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-primary">Generate Ledger</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php if($product_id > 0 && $selected_product): ?>
        <!-- Product Summary -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-3">
                                <div class="border-end">
                                    <h4 class="text-primary"><?php echo $selected_product['name']; ?></h4>
                                    <small class="text-muted">Product</small>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="border-end">
                                    <h4 class="text-success"><?php echo number_format($opening_balance, 2); ?></h4>
                                    <small class="text-muted">Opening Stock (<?php echo htmlspecialchars($selected_product['unit']); ?>)</small>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="border-end">
                                    <h4 class="text-info"><?php echo number_format($total_in, 2); ?></h4>
                                    <small class="text-muted">Total In (<?php echo htmlspecialchars($selected_product['unit']); ?>)</small>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="border-end">
                                    <h4 class="text-warning"><?php echo number_format($total_out, 2); ?></h4>
                                    <small class="text-muted">Total Out (<?php echo htmlspecialchars($selected_product['unit']); ?>)</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div>
                                    <h4 class="text-<?php echo $current_stock > 0 ? 'success' : 'danger'; ?>">
                                        <?php echo number_format($current_stock, 2); ?>
                                    </h4>
                                    <small class="text-muted">Current Stock (<?php echo htmlspecialchars($selected_product['unit']); ?>)</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ledger Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">Product Ledger - <?php echo htmlspecialchars($selected_product['name']); ?></h5>
                        <div class="text-muted">
                            Period: <?php echo date('M j, Y', strtotime($start_date)); ?> - <?php echo date('M j, Y', strtotime($end_date)); ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if(empty($all_transactions)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-exchange-alt fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No transactions found</h5>
                                <p class="text-muted">No stock movements found for the selected criteria.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-striped table-bordered">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Date</th>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Reference</th>
                                            <th>In Quantity</th>
                                            <th>Out Quantity</th>
                                            <th>Balance</th>
                                            <th>Details</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($all_transactions as $transaction): 
                                            $type_badge = '';
                                            $type_text = '';
                                            $in_class = '';
                                            $out_class = '';
                                            
                                            switch($transaction['type']) {
                                                case 'opening':
                                                    $type_badge = 'bg-secondary';
                                                    $type_text = 'Opening';
                                                    break;
                                                case 'in':
                                                    $type_badge = 'bg-success';
                                                    $type_text = 'IN';
                                                    $in_class = 'text-success fw-bold';
                                                    break;
                                                case 'out':
                                                    $type_badge = 'bg-danger';
                                                    $type_text = 'OUT';
                                                    $out_class = 'text-danger fw-bold';
                                                    break;
                                            }
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo date('M j, Y', strtotime($transaction['date'])); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $type_badge; ?>">
                                                    <?php echo $type_text; ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($transaction['description']); ?></td>
                                            <td>
                                                <?php if($transaction['reference']): ?>
                                                    <code><?php echo htmlspecialchars($transaction['reference']); ?></code>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="<?php echo $in_class; ?>">
                                                <?php if($transaction['in_qty'] > 0): ?>
                                                    +<?php echo number_format($transaction['in_qty'], 2); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="<?php echo $out_class; ?>">
                                                <?php if($transaction['out_qty'] > 0): ?>
                                                    -<?php echo number_format($transaction['out_qty'], 2); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong class="<?php echo $transaction['balance'] > 0 ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo number_format($transaction['balance'], 2); ?>
                                                </strong>
                                                <small class="text-muted"><?php echo htmlspecialchars($selected_product['unit']); ?></small>
                                            </td>
                                            <td>
                                                <small class="text-muted"><?php echo htmlspecialchars($transaction['details']); ?></small>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-info">
                                        <tr>
                                            <td colspan="4" class="text-end"><strong>Totals:</strong></td>
                                            <td class="text-success fw-bold">
                                                <strong>+<?php echo number_format($total_in, 2); ?></strong>
                                            </td>
                                            <td class="text-danger fw-bold">
                                                <strong>-<?php echo number_format($total_out, 2); ?></strong>
                                            </td>
                                            <td colspan="2" class="fw-bold">
                                                <strong>Closing Balance: <?php echo number_format($current_stock, 2); ?> <?php echo htmlspecialchars($selected_product['unit']); ?></strong>
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            
                            <!-- Transaction Statistics -->
                            <div class="row mt-4 text-center">
                                <div class="col-md-3">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5 class="text-primary"><?php echo count($stock_in_data); ?></h5>
                                            <small>Stock In Entries</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5 class="text-success"><?php echo count($stock_out_data); ?></h5>
                                            <small>Stock Out Entries</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5 class="text-info"><?php echo count($all_transactions); ?></h5>
                                            <small>Total Entries</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5 class="<?php echo $current_stock > 0 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo number_format($current_stock, 2); ?>
                                            </h5>
                                            <small>Current Stock</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <?php elseif($product_id == 0): ?>
        <!-- No Product Selected -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-calculator fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">Product Ledger</h4>
                        <p class="text-muted">Select a product from the dropdown above to view its complete transaction history.</p>
                        <div class="mt-4">
                            <div class="row justify-content-center">
                                <div class="col-md-8">
                                    <div class="alert alert-info">
                                        <h6><i class="fas fa-info-circle"></i> What you'll see in the ledger:</h6>
                                        <ul class="list-unstyled mb-0">
                                            <li><i class="fas fa-arrow-down text-success"></i> All stock-in entries from purchases</li>
                                            <li><i class="fas fa-arrow-up text-danger"></i> All stock-out entries from sales</li>
                                            <li><i class="fas fa-balance-scale text-secondary"></i> Running balance after each transaction</li>
                                            <li><i class="fas fa-chart-line text-primary"></i> Complete audit trail of product movements</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>
<!--end::App Main-->

<script>
function exportLedger() {
    if(<?php echo $product_id; ?> === 0) {
        alert('Please select a product first.');
        return;
    }
    
    const form = document.getElementById('ledgerForm');
    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    
    // You can implement CSV export here
    alert('Export feature would generate a CSV file for the product ledger.\nParameters: ' + params.toString());
    
    // Example implementation:
    // window.open('export_ledger.php?' + params.toString(), '_blank');
}

function printLedger() {
    if(<?php echo $product_id; ?> === 0) {
        alert('Please select a product first.');
        return;
    }
    window.print();
}

// Auto-submit form when dates change
document.addEventListener('DOMContentLoaded', function() {
    const startDate = document.getElementById('start_date');
    const endDate = document.getElementById('end_date');
    const transactionType = document.getElementById('transaction_type');
    
    if(startDate && <?php echo $product_id; ?> > 0) {
        startDate.addEventListener('change', function() {
            document.getElementById('ledgerForm').submit();
        });
    }
    
    if(endDate && <?php echo $product_id; ?> > 0) {
        endDate.addEventListener('change', function() {
            document.getElementById('ledgerForm').submit();
        });
    }
    
    if(transactionType && <?php echo $product_id; ?> > 0) {
        transactionType.addEventListener('change', function() {
            document.getElementById('ledgerForm').submit();
        });
    }
});
</script>

<?php include('footer.php'); ?>