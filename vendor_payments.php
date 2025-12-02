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

// Initialize variables
$error = '';
$success = '';

// Get parameters
$vendor_id = isset($_GET['vendor_id']) ? intval($_GET['vendor_id']) : 0;
$stock_in_id = isset($_GET['stock_in_id']) ? intval($_GET['stock_in_id']) : 0;

// Get vendors
$sql_vendors = "SELECT id, name FROM vendors WHERE company_id = ? AND status = 'active' ORDER BY name";
$stmt_vendors = $conn->prepare($sql_vendors);
$stmt_vendors->execute([$company_id]);
$vendors = $stmt_vendors->fetchAll();

// Get pending bills for selected vendor
$pending_bills = [];
if($vendor_id > 0) {
    $sql_pending = "SELECT 
                   si.id,
                   si.batch_no,
                   si.stock_in_date,
                   si.total_amount,
                   COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0) as paid_amount,
                   (si.total_amount - COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0)) as due_amount,
                   si.payment_status,
                   COUNT(vp.id) as payment_count
                   FROM stock_in si
                   LEFT JOIN vendor_payments vp ON si.id = vp.stock_in_id
                   WHERE si.vendor_id = ? AND si.company_id = ?
                   GROUP BY si.id
                   HAVING due_amount > 0
                   ORDER BY si.stock_in_date ASC";
    
    $stmt_pending = $conn->prepare($sql_pending);
    $stmt_pending->execute([$vendor_id, $company_id]);
    $pending_bills = $stmt_pending->fetchAll();
}

// Get vendor details if vendor is selected
$vendor_details = null;
if($vendor_id > 0) {
    $sql_vendor = "SELECT * FROM vendors WHERE id = ? AND company_id = ?";
    $stmt_vendor = $conn->prepare($sql_vendor);
    $stmt_vendor->execute([$vendor_id, $company_id]);
    $vendor_details = $stmt_vendor->fetch();
}

// Get bill details if stock_in_id is provided
$bill_details = null;
$payment_history = [];
if($stock_in_id > 0) {
    // Get bill details
    $sql_bill = "SELECT 
                si.*,
                v.name as vendor_name,
                COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0) as paid_amount,
                (si.total_amount - COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0)) as due_amount,
                COUNT(vp.id) as total_payments
                FROM stock_in si
                JOIN vendors v ON si.vendor_id = v.id
                LEFT JOIN vendor_payments vp ON si.id = vp.stock_in_id
                WHERE si.id = ? AND si.company_id = ?
                GROUP BY si.id";
    
    $stmt_bill = $conn->prepare($sql_bill);
    $stmt_bill->execute([$stock_in_id, $company_id]);
    $bill_details = $stmt_bill->fetch();
    
    // Get payment history for this bill
    $sql_payment_history = "SELECT * FROM vendor_payments 
                           WHERE stock_in_id = ? AND company_id = ? 
                           ORDER BY payment_date DESC, created_at DESC";
    $stmt_payment_history = $conn->prepare($sql_payment_history);
    $stmt_payment_history->execute([$stock_in_id, $company_id]);
    $payment_history = $stmt_payment_history->fetchAll();
}

// Handle payment submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['make_payment'])) {
        try {
            $conn->beginTransaction();
            
            $vendor_id = intval($_POST['vendor_id']);
            $stock_in_id = intval($_POST['stock_in_id']);
            $payment_date = $_POST['payment_date'];
            $payment_amount = floatval($_POST['payment_amount']);
            $payment_method = $_POST['payment_method'];
            $reference_no = trim($_POST['reference_no']);
            $description = trim($_POST['description']);
            
            // Validate
            if(empty($vendor_id) || empty($stock_in_id) || empty($payment_date) || $payment_amount <= 0) {
                throw new Exception("Please fill all required fields correctly.");
            }
            
            // Get bill details to validate payment amount
            $sql_bill_check = "SELECT 
                              total_amount,
                              COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0) as paid_amount,
                              (total_amount - COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0)) as due_amount
                              FROM stock_in si
                              LEFT JOIN vendor_payments vp ON si.id = vp.stock_in_id
                              WHERE si.id = ? AND si.company_id = ?
                              GROUP BY si.id";
            
            $stmt_bill_check = $conn->prepare($sql_bill_check);
            $stmt_bill_check->execute([$stock_in_id, $company_id]);
            $bill_check = $stmt_bill_check->fetch();
            
            if(!$bill_check) {
                throw new Exception("Invalid bill selected.");
            }
            
            if($payment_amount > $bill_check['due_amount']) {
                throw new Exception("Payment amount cannot exceed due amount of $" . number_format($bill_check['due_amount'], 2));
            }
            
            // Insert payment
            $sql_payment = "INSERT INTO vendor_payments (company_id, vendor_id, stock_in_id, payment_date, payment_amount, payment_method, reference_no, description, status) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed')";
            $stmt_payment = $conn->prepare($sql_payment);
            $stmt_payment->execute([$company_id, $vendor_id, $stock_in_id, $payment_date, $payment_amount, $payment_method, $reference_no, $description]);
            
            // Calculate new payment status
            $new_paid_amount = $bill_check['paid_amount'] + $payment_amount;
            $new_due_amount = $bill_check['total_amount'] - $new_paid_amount;
            
            $payment_status = 'partial';
            if($new_due_amount <= 0) {
                $payment_status = 'paid';
            } elseif($new_paid_amount <= 0) {
                $payment_status = 'pending';
            }
            
            // Update stock_in payment status
            $sql_update_status = "UPDATE stock_in SET payment_status = ? WHERE id = ?";
            $stmt_update_status = $conn->prepare($sql_update_status);
            $stmt_update_status->execute([$payment_status, $stock_in_id]);
            
            $conn->commit();
            $success = "✅ Payment of $" . number_format($payment_amount, 2) . " recorded successfully!";
            
            // Refresh data
            if($vendor_id > 0) {
                $stmt_pending->execute([$vendor_id, $company_id]);
                $pending_bills = $stmt_pending->fetchAll();
            }
            
            if($stock_in_id > 0) {
                $stmt_bill->execute([$stock_in_id, $company_id]);
                $bill_details = $stmt_bill->fetch();
                
                $stmt_payment_history->execute([$stock_in_id, $company_id]);
                $payment_history = $stmt_payment_history->fetchAll();
            }
            
        } catch(Exception $e) {
            $conn->rollBack();
            $error = "❌ " . $e->getMessage();
        }
    }
}

// Get vendor statistics
$vendor_stats = [];
$sql_stats = "SELECT 
             v.id,
             v.name,
             COUNT(DISTINCT si.id) as total_bills,
             COALESCE(SUM(si.total_amount), 0) as total_purchases,
             COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0) as total_paid,
             (COALESCE(SUM(si.total_amount), 0) - COALESCE(SUM(CASE WHEN vp.status = 'completed' THEN vp.payment_amount ELSE 0 END), 0)) as total_due
             FROM vendors v
             LEFT JOIN stock_in si ON v.id = si.vendor_id AND v.company_id = si.company_id
             LEFT JOIN vendor_payments vp ON si.id = vp.stock_in_id
             WHERE v.company_id = ?
             GROUP BY v.id
             ORDER BY total_due DESC, v.name ASC";
$stmt_stats = $conn->prepare($sql_stats);
$stmt_stats->execute([$company_id]);
$vendor_stats = $stmt_stats->fetchAll();
?>

<!--begin::App Main-->
<main class="app-main vendor-payments-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-money-bill-wave fa-2x text-success me-3"></i>
                        <div>
                            <h4 class="page-title mb-0">Vendor Payments</h4>
                            <small class="text-muted">Manage vendor bills and payments</small>
                        </div>
                    </div>
                    <div class="btn-group">
                        <a href="stock_in.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Add Stock
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card card-stat bg-primary text-white">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h4 class="mb-0">$<?php 
                                    $total_due = array_sum(array_column($vendor_stats, 'total_due'));
                                    echo number_format($total_due, 2); 
                                ?></h4>
                                <small>Total Due</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-money-bill-wave fa-2x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-stat bg-success text-white">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h4 class="mb-0"><?php echo count($vendors); ?></h4>
                                <small>Active Vendors</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-users fa-2x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-stat bg-warning text-white">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h4 class="mb-0"><?php 
                                    $pending_count = array_sum(array_map(function($v) { 
                                        return $v['total_due'] > 0 ? 1 : 0; 
                                    }, $vendor_stats));
                                    echo $pending_count; 
                                ?></h4>
                                <small>Vendors with Due</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-clock fa-2x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-stat bg-info text-white">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h4 class="mb-0"><?php 
                                    $total_bills = array_sum(array_column($vendor_stats, 'total_bills'));
                                    echo $total_bills; 
                                ?></h4>
                                <small>Total Bills</small>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="fas fa-file-invoice-dollar fa-2x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Left Column - Vendors & Bills -->
            <div class="col-lg-4">
                <!-- Vendor Selection -->
                <div class="card mb-4">
                    <div class="card-header bg-light">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-user-tie me-2"></i>Select Vendor
                        </h6>
                    </div>
                    <div class="card-body">
                        <select class="form-select form-select-lg mb-3" id="vendor_id" name="vendor_id" onchange="if(this.value) window.location='vendor_payments.php?vendor_id='+this.value">
                            <option value="">Choose a vendor...</option>
                            <?php foreach($vendors as $vendor): ?>
                                <option value="<?php echo $vendor['id']; ?>" 
                                    <?php echo $vendor_id == $vendor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($vendor['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        
                        <?php if($vendor_id > 0): ?>
                        <div class="d-grid gap-2">
                            <a href="vendor_payments.php" class="btn btn-outline-secondary">
                                <i class="fas fa-times"></i> Clear Selection
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Vendor List with Due Amounts -->
                <div class="card">
                    <div class="card-header bg-light">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-list me-2"></i>Vendors with Due Amounts
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php 
                            $vendors_with_due = array_filter($vendor_stats, function($v) { 
                                return $v['total_due'] > 0; 
                            });
                            
                            if(empty($vendors_with_due)): ?>
                                <div class="list-group-item text-center text-muted py-4">
                                    <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                                    <p class="mb-0">No pending dues!</p>
                                    <small>All vendors are paid up</small>
                                </div>
                            <?php else: ?>
                                <?php foreach($vendors_with_due as $vendor): ?>
                                <a href="vendor_payments.php?vendor_id=<?php echo $vendor['id']; ?>" 
                                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo $vendor_id == $vendor['id'] ? 'active' : ''; ?>">
                                    <div>
                                        <strong><?php echo htmlspecialchars($vendor['name']); ?></strong>
                                        <br>
                                        <small class="<?php echo $vendor_id == $vendor['id'] ? 'text-white' : 'text-muted'; ?>">
                                            <?php echo $vendor['total_bills']; ?> bill<?php echo $vendor['total_bills'] != 1 ? 's' : ''; ?>
                                        </small>
                                    </div>
                                    <span class="badge bg-<?php echo $vendor_id == $vendor['id'] ? 'light text-dark' : 'danger'; ?> rounded-pill">
                                        $<?php echo number_format($vendor['total_due'], 0); ?>
                                    </span>
                                </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Middle Column - Pending Bills -->
            <div class="col-lg-4">
                <?php if($vendor_id > 0): ?>
                <div class="card">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-clock me-2"></i>
                            Pending Bills
                            <span class="badge bg-danger ms-2"><?php echo count($pending_bills); ?></span>
                        </h6>
                        <span class="text-muted"><?php echo htmlspecialchars($vendor_details['name']); ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if(empty($pending_bills)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                <h5 class="text-success">All Paid Up!</h5>
                                <p class="text-muted">No pending bills for this vendor</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach($pending_bills as $bill): ?>
                                <a href="vendor_payments.php?vendor_id=<?php echo $vendor_id; ?>&stock_in_id=<?php echo $bill['id']; ?>" 
                                   class="list-group-item list-group-item-action <?php echo $stock_in_id == $bill['id'] ? 'active' : ''; ?>">
                                    <div class="d-flex w-100 justify-content-between">
                                        <div>
                                            <h6 class="mb-1">Batch #<?php echo htmlspecialchars($bill['batch_no']); ?></h6>
                                            <small class="<?php echo $stock_in_id == $bill['id'] ? 'text-white' : 'text-muted'; ?>">
                                                <?php echo date('M j, Y', strtotime($bill['stock_in_date'])); ?>
                                            </small>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-bold">$<?php echo number_format($bill['due_amount'], 2); ?></div>
                                            <small class="<?php echo $stock_in_id == $bill['id'] ? 'text-white' : 'text-muted'; ?>">
                                                of $<?php echo number_format($bill['total_amount'], 2); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <div class="progress" style="height: 6px;">
                                            <?php 
                                            $progress = (($bill['total_amount'] - $bill['due_amount']) / $bill['total_amount']) * 100;
                                            ?>
                                            <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
                                        </div>
                                        <small class="<?php echo $stock_in_id == $bill['id'] ? 'text-white' : 'text-muted'; ?>">
                                            <?php echo number_format($progress, 0); ?>% paid
                                            <?php if($bill['payment_count'] > 0): ?>
                                                (<?php echo $bill['payment_count']; ?> payment<?php echo $bill['payment_count'] > 1 ? 's' : ''; ?>)
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-hand-pointer fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Select a Vendor</h5>
                        <p class="text-muted">Choose a vendor from the left to view their pending bills</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Right Column - Payment Form -->
            <div class="col-lg-4">
                <?php if($stock_in_id > 0 && $bill_details): ?>
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-credit-card me-2"></i>Make Payment
                        </h6>
                    </div>
                    <div class="card-body">
                        <!-- Bill Summary -->
                        <div class="alert alert-info">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong>Bill #<?php echo htmlspecialchars($bill_details['batch_no']); ?></strong>
                                <span class="badge bg-<?php 
                                    echo $bill_details['payment_status'] == 'paid' ? 'success' : 
                                         ($bill_details['payment_status'] == 'partial' ? 'warning' : 'danger'); 
                                ?>">
                                    <?php echo ucfirst($bill_details['payment_status']); ?>
                                </span>
                            </div>
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="text-success fw-bold">$<?php echo number_format($bill_details['total_amount'], 2); ?></div>
                                    <small>Total</small>
                                </div>
                                <div class="col-4">
                                    <div class="text-primary fw-bold">$<?php echo number_format($bill_details['paid_amount'], 2); ?></div>
                                    <small>Paid</small>
                                </div>
                                <div class="col-4">
                                    <div class="text-danger fw-bold">$<?php echo number_format($bill_details['due_amount'], 2); ?></div>
                                    <small>Due</small>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Form -->
                        <form method="POST" action="" id="paymentForm">
                            <input type="hidden" name="make_payment" value="1">
                            <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>">
                            <input type="hidden" name="stock_in_id" value="<?php echo $stock_in_id; ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">Payment Amount *</label>
                                <input type="number" class="form-control form-control-lg" 
                                       name="payment_amount" 
                                       value="<?php echo number_format($bill_details['due_amount'], 2); ?>"
                                       max="<?php echo $bill_details['due_amount']; ?>"
                                       step="0.01" min="0.01" required>
                                <div class="mt-2">
                                    <small class="text-muted">Quick amounts:</small>
                                    <div class="btn-group w-100 mt-1">
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setPaymentAmount(<?php echo $bill_details['due_amount'] * 0.1; ?>)">10%</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setPaymentAmount(<?php echo $bill_details['due_amount'] * 0.25; ?>)">25%</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setPaymentAmount(<?php echo $bill_details['due_amount'] * 0.5; ?>)">50%</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setPaymentAmount(<?php echo $bill_details['due_amount'] * 0.75; ?>)">75%</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="setPaymentAmount(<?php echo $bill_details['due_amount']; ?>)">100%</button>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Payment Date *</label>
                                <input type="date" class="form-control" name="payment_date" 
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Payment Method *</label>
                                <select class="form-select" name="payment_method" required>
                                    <option value="cash">Cash</option>
                                    <option value="bank_transfer">Bank Transfer</option>
                                    <option value="cheque">Cheque</option>
                                    <option value="online">Online</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Reference Number</label>
                                <input type="text" class="form-control" name="reference_no" 
                                       placeholder="Cheque no, transaction ID...">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control" name="description" rows="2" 
                                          placeholder="Payment details..."></textarea>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-check-circle me-2"></i>Record Payment
                                </button>
                                <a href="vendor_payments.php?vendor_id=<?php echo $vendor_id; ?>" class="btn btn-outline-secondary">
                                    Back to Bills
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Payment History -->
                <?php if(!empty($payment_history)): ?>
                <div class="card mt-3">
                    <div class="card-header bg-light">
                        <h6 class="card-title mb-0">
                            <i class="fas fa-history me-2"></i>Payment History
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach($payment_history as $payment): ?>
                            <div class="list-group-item">
                                <div class="d-flex w-100 justify-content-between">
                                    <div>
                                        <strong class="text-success">$<?php echo number_format($payment['payment_amount'], 2); ?></strong>
                                        <br>
                                        <small class="text-muted">
                                            <?php echo date('M j, Y', strtotime($payment['payment_date'])); ?>
                                            • <?php echo ucfirst($payment['payment_method']); ?>
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-success">Completed</span>
                                        <?php if($payment['reference_no']): ?>
                                            <br>
                                            <small class="text-muted">Ref: <?php echo htmlspecialchars($payment['reference_no']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if($payment['description']): ?>
                                <small class="text-muted"><?php echo htmlspecialchars($payment['description']); ?></small>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php elseif($vendor_id > 0): ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-file-invoice-dollar fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Select a Bill</h5>
                        <p class="text-muted">Choose a bill from the left to make a payment</p>
                    </div>
                </div>
                <?php else: ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-money-bill-wave fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Ready to Pay</h5>
                        <p class="text-muted">Select a vendor and bill to make a payment</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Messages -->
        <?php if($error): ?>
        <div class="toast-container position-fixed top-0 end-0 p-3">
            <div class="toast show" role="alert">
                <div class="toast-header bg-danger text-white">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <strong class="me-auto">Error</strong>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
                </div>
                <div class="toast-body">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if($success): ?>
        <div class="toast-container position-fixed top-0 end-0 p-3">
            <div class="toast show" role="alert">
                <div class="toast-header bg-success text-white">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong class="me-auto">Success</strong>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
                </div>
                <div class="toast-body">
                    <?php echo htmlspecialchars($success); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>
<!--end::App Main-->

<style>
.card-stat {
    border: none;
    border-radius: 10px;
    transition: transform 0.2s;
}
.card-stat:hover {
    transform: translateY(-2px);
}
.list-group-item {
    border: none;
    padding: 1rem;
}
.list-group-item.active {
    background: linear-gradient(45deg, #0d6efd, #0dcaf0);
    border: none;
}
.progress {
    border-radius: 10px;
}
.btn-group .btn {
    flex: 1;
}
</style>

<script>
function setPaymentAmount(amount) {
    const input = document.querySelector('input[name="payment_amount"]');
    if(input) {
        input.value = amount.toFixed(2);
    }
}

// Auto-hide toasts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    const toasts = document.querySelectorAll('.toast');
    toasts.forEach(toast => {
        setTimeout(() => {
            const bsToast = new bootstrap.Toast(toast);
            bsToast.hide();
        }, 5000);
    });
});
</script>

<?php include('footer.php'); ?>