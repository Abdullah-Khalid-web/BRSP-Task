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

$vendor_id = isset($_GET['vendor_id']) ? intval($_GET['vendor_id']) : 0;

// Get vendor details if specific vendor is selected
if($vendor_id > 0) {
    $sql_vendor = "SELECT * FROM vendors WHERE id = ? AND company_id = ?";
    $stmt_vendor = $conn->prepare($sql_vendor);
    $stmt_vendor->execute([$vendor_id, $company_id]);
    $vendor = $stmt_vendor->fetch();
} else {
    $vendor = null;
}

// Get purchase history
$sql_purchases = "SELECT si.*, p.name as product_name, p.unit, v.name as vendor_name
                 FROM stock_in si
                 JOIN products p ON si.product_id = p.id
                 JOIN vendors v ON si.vendor_id = v.id
                 WHERE si.company_id = ?";
$params = [$company_id];

if($vendor_id > 0) {
    $sql_purchases .= " AND si.vendor_id = ?";
    $params[] = $vendor_id;
}

$sql_purchases .= " ORDER BY si.stock_in_date DESC, si.created_at DESC";

$stmt_purchases = $conn->prepare($sql_purchases);
$stmt_purchases->execute($params);
$purchases = $stmt_purchases->fetchAll();

// Get all vendors for filter
$sql_vendors = "SELECT id, name FROM vendors WHERE company_id = ? AND status = 'active' ORDER BY name";
$stmt_vendors = $conn->prepare($sql_vendors);
$stmt_vendors->execute([$company_id]);
$all_vendors = $stmt_vendors->fetchAll();
?>

<!--begin::App Main-->
<main class="app-main vendor-purchases-page bg-body-secondary">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">
                        <?php echo $vendor ? 'Purchase History - ' . htmlspecialchars($vendor['name']) : 'All Vendor Purchases'; ?>
                    </h4>
                    <a href="vendors.php" class="btn btn-secondary btn-sm">Back to Vendors</a>
                </div>
            </div>
        </div>

        <!-- Vendor Filter -->
        <div class="row mb-4">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" action="" class="row g-2">
                            <div class="col-md-8">
                                <select class="form-select" name="vendor_id" onchange="this.form.submit()">
                                    <option value="">All Vendors</option>
                                    <?php foreach($all_vendors as $v): ?>
                                        <option value="<?php echo $v['id']; ?>" 
                                            <?php echo $vendor_id == $v['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($v['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <a href="vendor_purchases.php" class="btn btn-outline-secondary w-100">Clear Filter</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <?php if($vendor): ?>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-4">
                                <h6 class="text-primary">Total Purchases</h6>
                                <h4><?php echo count($purchases); ?></h4>
                            </div>
                            <div class="col-4">
                                <h6 class="text-success">Total Items</h6>
                                <h4><?php echo array_sum(array_column($purchases, 'quantity')); ?></h4>
                            </div>
                            <div class="col-4">
                                <h6 class="text-info">Total Amount</h6>
                                <h4>$<?php echo number_format(array_sum(array_map(function($p) { 
                                    return $p['quantity'] * $p['price']; 
                                }, $purchases)), 2); ?></h4>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Purchases Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Purchase Records</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <?php if(!$vendor): ?><th>Vendor</th><?php endif; ?>
                                        <th>Product</th>
                                        <th>Batch No</th>
                                        <th>Quantity</th>
                                        <th>Price</th>
                                        <th>Total</th>
                                        <th>Date</th>
                                        <th>Expiry</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($purchases)): ?>
                                        <tr>
                                            <td colspan="<?php echo $vendor ? 8 : 9; ?>" class="text-center py-4">
                                                <i class="fas fa-box-open fa-2x text-muted mb-2"></i>
                                                <p class="text-muted">No purchase records found.</p>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($purchases as $purchase): ?>
                                        <tr>
                                            <?php if(!$vendor): ?>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($purchase['vendor_name']); ?></strong>
                                                </td>
                                            <?php endif; ?>
                                            <td><?php echo htmlspecialchars($purchase['product_name']); ?></td>
                                            <td><code><?php echo htmlspecialchars($purchase['batch_no']); ?></code></td>
                                            <td>
                                                <?php echo number_format($purchase['quantity'], 2); ?>
                                                <small class="text-muted"><?php echo htmlspecialchars($purchase['unit']); ?></small>
                                            </td>
                                            <td>$<?php echo number_format($purchase['price'], 2); ?></td>
                                            <td><strong>$<?php echo number_format($purchase['quantity'] * $purchase['price'], 2); ?></strong></td>
                                            <td><?php echo date('M j, Y', strtotime($purchase['stock_in_date'])); ?></td>
                                            <td>
                                                <?php if($purchase['expiry_date']): ?>
                                                    <?php echo date('M j, Y', strtotime($purchase['expiry_date'])); ?>
                                                    <?php 
                                                    $expiry_status = '';
                                                    $today = new DateTime();
                                                    $expiry = new DateTime($purchase['expiry_date']);
                                                    $diff = $today->diff($expiry)->days;
                                                    
                                                    if($expiry < $today) {
                                                        $expiry_status = 'danger';
                                                    } elseif($diff <= 30) {
                                                        $expiry_status = 'warning';
                                                    }
                                                    
                                                    if($expiry_status): ?>
                                                        <span class="badge bg-<?php echo $expiry_status; ?>">!</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-info" 
                                                        onclick="viewPurchaseDetails(<?php echo $purchase['id']; ?>)"
                                                        title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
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
function viewPurchaseDetails(purchaseId) {
    // You can implement a modal to show purchase details
    alert('Purchase ID: ' + purchaseId + '\nDetailed view would show here.');
    // Alternatively, you can redirect to a detailed page
    // window.location.href = 'purchase_details.php?id=' + purchaseId;
}
</script>

<?php include('footer.php'); ?>