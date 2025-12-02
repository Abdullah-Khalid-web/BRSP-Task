<?php
include('header.php');
if ($role == 'user' || $role == 'viewer') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php');
include('sidebar.php');

$user_id = $_SESSION['user_id'] ?? null;
$company_id = $_SESSION['company_id'] ?? null;

// Get filter parameters
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$payment_method = $_GET['payment_method'] ?? '';

// Build query
$sql_bills = "SELECT b.*, u.name as cashier_name 
             FROM bill b 
             LEFT JOIN users u ON b.user_id = u.id 
             WHERE b.company_id = ?";
$params = [$company_id];

if(!empty($start_date) && !empty($end_date)) {
    $sql_bills .= " AND DATE(b.bill_date) BETWEEN ? AND ?";
    $params[] = $start_date;
    $params[] = $end_date;
}

if(!empty($payment_method)) {
    $sql_bills .= " AND b.payment_method = ?";
    $params[] = $payment_method;
}

$sql_bills .= " ORDER BY b.bill_date DESC";

$stmt_bills = $conn->prepare($sql_bills);
$stmt_bills->execute($params);
$bills = $stmt_bills->fetchAll();

// Get statistics
$sql_stats = "SELECT 
             COUNT(*) as total_bills,
             COALESCE(SUM(total_price), 0) as total_revenue,
             AVG(total_price) as avg_bill
             FROM bill 
             WHERE company_id = ? AND DATE(bill_date) BETWEEN ? AND ?";
$stmt_stats = $conn->prepare($sql_stats);
$stmt_stats->execute([$company_id, $start_date, $end_date]);
$stats = $stmt_stats->fetch();
?>

<!--begin::App Main-->
<main class="app-main bills-page bg-body-secondary">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Bills & Sales History</h4>
                    <a href="sales.php" class="btn btn-success btn-sm">New Sale</a>
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $stats['total_bills']; ?></h4>
                        <p>Total Bills</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h4>$<?php echo number_format($stats['total_revenue'], 2); ?></h4>
                        <p>Total Revenue</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h4>$<?php echo number_format($stats['avg_bill'], 2); ?></h4>
                        <p>Average Bill</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body text-center">
                        <h4><?php echo count(array_filter($bills, function($b) { return $b['payment_method'] === 'cash'; })); ?></h4>
                        <p>Cash Sales</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" action="" class="row g-3">
                            <div class="col-md-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $start_date; ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $end_date; ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="payment_method" class="form-label">Payment Method</label>
                                <select class="form-select" id="payment_method" name="payment_method">
                                    <option value="">All Methods</option>
                                    <option value="cash" <?php echo $payment_method === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                    <option value="card" <?php echo $payment_method === 'card' ? 'selected' : ''; ?>>Card</option>
                                    <option value="online" <?php echo $payment_method === 'online' ? 'selected' : ''; ?>>Online</option>
                                    <option value="wallet" <?php echo $payment_method === 'wallet' ? 'selected' : ''; ?>>Wallet</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary">Filter</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bills Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Sales History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="billsTable">
                                <thead>
                                    <tr>
                                        <th>Bill No</th>
                                        <th>Date & Time</th>
                                        <th>Customer</th>
                                        <th>Cashier</th>
                                        <th>Items</th>
                                        <th>Subtotal</th>
                                        <th>Tax</th>
                                        <th>Total</th>
                                        <th>Payment</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($bills)): ?>
                                        <tr>
                                            <td colspan="10" class="text-center py-4">
                                                <i class="fas fa-receipt fa-2x text-muted mb-2"></i>
                                                <p class="text-muted">No bills found for the selected period.</p>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($bills as $bill): 
                                            $client_info = json_decode($bill['client_info'], true);
                                            // Get item count for this bill
                                            $sql_items_count = "SELECT COUNT(*) as item_count FROM stock_out WHERE bill_id = ?";
                                            $stmt_items_count = $conn->prepare($sql_items_count);
                                            $stmt_items_count->execute([$bill['id']]);
                                            $item_count = $stmt_items_count->fetch()['item_count'];
                                        ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($bill['bill_no']); ?></strong></td>
                                            <td><?php echo date('M j, Y g:i A', strtotime($bill['bill_date'])); ?></td>
                                            <td>
                                                <?php 
                                                if($client_info && !empty($client_info['name'])) {
                                                    echo htmlspecialchars($client_info['name']);
                                                } else {
                                                    echo 'Walk-in Customer';
                                                }
                                                ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($bill['cashier_name'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="badge bg-primary"><?php echo $item_count; ?> items</span>
                                            </td>
                                            <td>$<?php echo number_format($bill['price'], 2); ?></td>
                                            <td>$<?php echo number_format($bill['tax'], 2); ?></td>
                                            <td><strong>$<?php echo number_format($bill['total_price'], 2); ?></strong></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $bill['payment_method'] === 'cash' ? 'success' : 
                                                         ($bill['payment_method'] === 'card' ? 'info' : 
                                                         ($bill['payment_method'] === 'online' ? 'primary' : 'warning')); 
                                                ?>">
                                                    <?php echo ucfirst($bill['payment_method']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="bill_details.php?id=<?php echo $bill['id']; ?>" 
                                                       class="btn btn-outline-primary" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="print_bill.php?id=<?php echo $bill['id']; ?>" 
                                                       target="_blank" class="btn btn-outline-info" title="Print">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <?php if($role == 'admin' || $role == 'super admin'): ?>
                                                        <a href="void_bill.php?id=<?php echo $bill['id']; ?>" 
                                                           class="btn btn-outline-danger" 
                                                           onclick="return confirm('Are you sure you want to void this bill?')"
                                                           title="Void Bill">
                                                            <i class="fas fa-ban"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
// Add DataTable functionality if needed
document.addEventListener('DOMContentLoaded', function() {
    // You can initialize DataTable here if you include the library
    // $('#billsTable').DataTable();
});
</script>

<?php include('footer.php'); ?>