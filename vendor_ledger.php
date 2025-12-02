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
$vendor_id = isset($_GET['vendor_id']) ? intval($_GET['vendor_id']) : 0;
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$export = isset($_GET['export']) ? $_GET['export'] : '';

// Get vendors
$sql_vendors = "SELECT id, name FROM vendors WHERE company_id = ? AND status = 'active' ORDER BY name";
$stmt_vendors = $conn->prepare($sql_vendors);
$stmt_vendors->execute([$company_id]);
$vendors = $stmt_vendors->fetchAll();

// Get vendor details if selected
$vendor_details = null;
if($vendor_id > 0) {
    $sql_vendor = "SELECT name, phone FROM vendors WHERE id = ? AND company_id = ?";
    $stmt_vendor = $conn->prepare($sql_vendor);
    $stmt_vendor->execute([$vendor_id, $company_id]);
    $vendor_details = $stmt_vendor->fetch();
}

// Get all vendor summary data
$vendor_summary = [];
$overall_totals = [
    'total_purchases' => 0,
    'total_payments' => 0,
    'total_balance' => 0,
    'vendors_count' => count($vendors)
];

foreach($vendors as $vendor) {
    // Get purchases
    $sql_purchases = "SELECT SUM(total_amount) as total FROM stock_in WHERE vendor_id = ? AND company_id = ?";
    $stmt_purchases = $conn->prepare($sql_purchases);
    $stmt_purchases->execute([$vendor['id'], $company_id]);
    $purchases = $stmt_purchases->fetch();
    $purchase_total = $purchases['total'] ?: 0;
    
    // Get payments
    $sql_payments = "SELECT SUM(payment_amount) as total FROM vendor_payments WHERE vendor_id = ? AND company_id = ? AND status = 'completed'";
    $stmt_payments = $conn->prepare($sql_payments);
    $stmt_payments->execute([$vendor['id'], $company_id]);
    $payments = $stmt_payments->fetch();
    $payment_total = $payments['total'] ?: 0;
    
    // Calculate balance
    $balance = $purchase_total - $payment_total;
    
    // Count bills
    $sql_bills = "SELECT COUNT(*) as count FROM stock_in WHERE vendor_id = ? AND company_id = ?";
    $stmt_bills = $conn->prepare($sql_bills);
    $stmt_bills->execute([$vendor['id'], $company_id]);
    $bills = $stmt_bills->fetch();
    
    $vendor_summary[] = [
        'id' => $vendor['id'],
        'name' => $vendor['name'],
        'purchases' => $purchase_total,
        'payments' => $payment_total,
        'balance' => $balance,
        'bill_count' => $bills['count'] ?: 0
    ];
    
    // Update overall totals
    $overall_totals['total_purchases'] += $purchase_total;
    $overall_totals['total_payments'] += $payment_total;
    $overall_totals['total_balance'] += $balance;
}

// Sort by balance (highest due first)
usort($vendor_summary, function($a, $b) {
    return $b['balance'] <=> $a['balance'];
});

// Get transactions for selected vendor or all vendors
$transactions = [];
$transaction_totals = [
    'purchases' => 0,
    'payments' => 0,
    'net_balance' => 0
];

if($vendor_id > 0) {
    // Get transactions for specific vendor with date filter
    $sql_transactions = "SELECT 
                        'Purchase' as type,
                        si.stock_in_date as date,
                        CONCAT('Bill #', si.batch_no) as description,
                        si.total_amount as amount,
                        0 as payment_amount,
                        si.payment_status as status,
                        si.id as ref_id
                        FROM stock_in si
                        WHERE si.vendor_id = ? AND si.company_id = ?
                        AND si.stock_in_date BETWEEN ? AND ?
                        
                        UNION ALL
                        
                        SELECT 
                        'Payment' as type,
                        vp.payment_date as date,
                        CONCAT('Payment via ', vp.payment_method) as description,
                        0 as amount,
                        vp.payment_amount as payment_amount,
                        vp.status,
                        vp.id as ref_id
                        FROM vendor_payments vp
                        WHERE vp.vendor_id = ? AND vp.company_id = ?
                        AND vp.payment_date BETWEEN ? AND ? AND vp.status = 'completed'
                        ORDER BY date DESC";
    
    $stmt_transactions = $conn->prepare($sql_transactions);
    $stmt_transactions->execute([$vendor_id, $company_id, $start_date, $end_date, $vendor_id, $company_id, $start_date, $end_date]);
    $transactions = $stmt_transactions->fetchAll();
} else {
    // Get all transactions with date filter
    $sql_transactions = "SELECT 
                        'Purchase' as type,
                        si.stock_in_date as date,
                        CONCAT(v.name, ' - Bill #', si.batch_no) as description,
                        si.total_amount as amount,
                        0 as payment_amount,
                        si.payment_status as status,
                        si.id as ref_id,
                        v.name as vendor_name
                        FROM stock_in si
                        JOIN vendors v ON si.vendor_id = v.id
                        WHERE si.company_id = ?
                        AND si.stock_in_date BETWEEN ? AND ?
                        
                        UNION ALL
                        
                        SELECT 
                        'Payment' as type,
                        vp.payment_date as date,
                        CONCAT(v.name, ' - Payment') as description,
                        0 as amount,
                        vp.payment_amount as payment_amount,
                        vp.status,
                        vp.id as ref_id,
                        v.name as vendor_name
                        FROM vendor_payments vp
                        JOIN vendors v ON vp.vendor_id = v.id
                        WHERE vp.company_id = ?
                        AND vp.payment_date BETWEEN ? AND ? AND vp.status = 'completed'
                        ORDER BY date DESC";
    
    $stmt_transactions = $conn->prepare($sql_transactions);
    $stmt_transactions->execute([$company_id, $start_date, $end_date, $company_id, $start_date, $end_date]);
    $transactions = $stmt_transactions->fetchAll();
}

// Calculate transaction totals
foreach($transactions as $trans) {
    if($trans['type'] == 'Purchase') {
        $transaction_totals['purchases'] += $trans['amount'];
    } else {
        $transaction_totals['payments'] += $trans['payment_amount'];
    }
}
$transaction_totals['net_balance'] = $transaction_totals['purchases'] - $transaction_totals['payments'];

// Handle export to CSV
if($export == 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="vendor_ledger_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    if($vendor_id > 0) {
        // Export single vendor data
        fputcsv($output, ['Vendor Ledger - ' . ($vendor_details['name'] ?? 'All Vendors')]);
        fputcsv($output, ['Period:', $start_date . ' to ' . $end_date]);
        fputcsv($output, ['']); // Empty row
        
        fputcsv($output, ['Date', 'Type', 'Description', 'Amount', 'Status']);
        
        foreach($transactions as $trans) {
            $amount = $trans['type'] == 'Purchase' ? $trans['amount'] : $trans['payment_amount'];
            $amount_display = $trans['type'] == 'Purchase' ? '-' . $amount : '+' . $amount;
            
            fputcsv($output, [
                $trans['date'],
                $trans['type'],
                $trans['description'],
                $amount_display,
                $trans['status']
            ]);
        }
        
        fputcsv($output, ['']); // Empty row
        fputcsv($output, ['Total Purchases:', '$' . number_format($transaction_totals['purchases'], 2)]);
        fputcsv($output, ['Total Payments:', '$' . number_format($transaction_totals['payments'], 2)]);
        fputcsv($output, ['Net Balance:', '$' . number_format($transaction_totals['net_balance'], 2)]);
    } else {
        // Export all vendors summary
        fputcsv($output, ['Vendor Balance Sheet']);
        fputcsv($output, ['Generated on:', date('Y-m-d H:i:s')]);
        fputcsv($output, ['']); // Empty row
        
        fputcsv($output, ['Vendor Name', 'Total Purchases', 'Total Payments', 'Current Balance', 'Bill Count']);
        
        foreach($vendor_summary as $vendor) {
            fputcsv($output, [
                $vendor['name'],
                '$' . number_format($vendor['purchases'], 2),
                '$' . number_format($vendor['payments'], 2),
                '$' . number_format($vendor['balance'], 2),
                $vendor['bill_count']
            ]);
        }
        
        fputcsv($output, ['']); // Empty row
        fputcsv($output, ['TOTALS:', 
            '$' . number_format($overall_totals['total_purchases'], 2),
            '$' . number_format($overall_totals['total_payments'], 2),
            '$' . number_format($overall_totals['total_balance'], 2),
            ''
        ]);
    }
    
    fclose($output);
    exit();
}
?>

<!--begin::App Main-->
<main class="app-main vendor-ledger-page bg-body-secondary">
    <div class="container-fluid">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-file-invoice-dollar fa-2x text-primary me-3"></i>
                        <div>
                            <h4 class="page-title mb-0">Vendor Ledger</h4>
                            <small class="text-muted">Track vendor bills and payments</small>
                        </div>
                    </div>
                    <div class="btn-group">
                        <a href="vendor_payments.php" class="btn btn-success btn-sm">
                            <i class="fas fa-money-bill-wave me-1"></i> Make Payment
                        </a>
                        <a href="stock_in.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus me-1"></i> Add Bill
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter & Export Section -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <form method="GET" action="" class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Select Vendor</label>
                                <select class="form-select" name="vendor_id" onchange="this.form.submit()">
                                    <option value="0">All Vendors</option>
                                    <?php foreach($vendors as $vendor): ?>
                                    <option value="<?php echo $vendor['id']; ?>" <?php echo $vendor_id == $vendor['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($vendor['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">From Date</label>
                                <input type="date" class="form-control" name="start_date" value="<?php echo $start_date; ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">To Date</label>
                                <input type="date" class="form-control" name="end_date" value="<?php echo $end_date; ?>">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-filter me-1"></i> Filter
                                </button>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-primary" onclick="printPage()">
                                <i class="fas fa-print me-1"></i> Print
                            </button>
                            <a href="vendor_ledger.php?vendor_id=<?php echo $vendor_id; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&export=csv" 
                               class="btn btn-outline-success">
                                <i class="fas fa-download me-1"></i> Download CSV
                            </a>
                            <a href="vendor_ledger.php" class="btn btn-outline-secondary">
                                <i class="fas fa-times me-1"></i> Clear
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Section -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card bg-light">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Purchases</h6>
                                <h4 class="text-danger mb-0">$<?php echo number_format($overall_totals['total_purchases'], 2); ?></h4>
                            </div>
                            <i class="fas fa-shopping-cart fa-2x text-danger opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card bg-light">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Payments</h6>
                                <h4 class="text-success mb-0">$<?php echo number_format($overall_totals['total_payments'], 2); ?></h4>
                            </div>
                            <i class="fas fa-credit-card fa-2x text-success opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card <?php echo $overall_totals['total_balance'] > 0 ? 'bg-danger text-white' : 'bg-success text-white'; ?>">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1">Net Balance</h6>
                                <h4 class="mb-0">$<?php echo number_format(abs($overall_totals['total_balance']), 2); ?></h4>
                                <small><?php echo $overall_totals['total_balance'] > 0 ? 'You Owe' : 'They Owe'; ?></small>
                            </div>
                            <i class="fas fa-scale-balanced fa-2x opacity-75"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vendor Summary Table -->
        <div class="card mb-4">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="fas fa-users me-2"></i>
                    <?php if($vendor_id > 0): ?>
                        <?php echo htmlspecialchars($vendor_details['name'] ?? 'Vendor'); ?> - Balance Summary
                    <?php else: ?>
                        All Vendors Balance Summary
                    <?php endif; ?>
                </h5>
                <span class="badge bg-primary"><?php echo $vendor_id > 0 ? '1 vendor' : count($vendors) . ' vendors'; ?></span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Vendor Name</th>
                                <th class="text-end">Total Purchases</th>
                                <th class="text-end">Total Payments</th>
                                <th class="text-end">Current Balance</th>
                                <th class="text-center">Bills</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $display_data = $vendor_id > 0 ? 
                                array_filter($vendor_summary, function($v) use ($vendor_id) { return $v['id'] == $vendor_id; }) : 
                                $vendor_summary;
                            ?>
                            
                            <?php if(empty($display_data)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-users-slash fa-2x text-muted mb-2"></i>
                                        <p class="text-muted mb-0">No vendors found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($display_data as $vendor): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($vendor['name']); ?></strong>
                                        <a href="vendor_ledger.php?vendor_id=<?php echo $vendor['id']; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" 
                                           class="btn btn-sm btn-outline-primary ms-2">
                                            View Details
                                        </a>
                                    </td>
                                    <td class="text-end text-danger">
                                        $<?php echo number_format($vendor['purchases'], 2); ?>
                                    </td>
                                    <td class="text-end text-success">
                                        $<?php echo number_format($vendor['payments'], 2); ?>
                                    </td>
                                    <td class="text-end fw-bold <?php echo $vendor['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                        $<?php echo number_format(abs($vendor['balance']), 2); ?>
                                        <br>
                                        <small class="<?php echo $vendor['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                            <?php echo $vendor['balance'] > 0 ? 'You Owe' : 'They Owe'; ?>
                                        </small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-info"><?php echo $vendor['bill_count']; ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php if($vendor['balance'] > 0): ?>
                                            <span class="badge bg-danger">Due</span>
                                        <?php elseif($vendor['balance'] < 0): ?>
                                            <span class="badge bg-success">Credit</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Settled</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if(!$vendor_id > 0): ?>
                        <tfoot class="table-light">
                            <tr class="fw-bold">
                                <td>TOTALS:</td>
                                <td class="text-end text-danger">$<?php echo number_format($overall_totals['total_purchases'], 2); ?></td>
                                <td class="text-end text-success">$<?php echo number_format($overall_totals['total_payments'], 2); ?></td>
                                <td class="text-end <?php echo $overall_totals['total_balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                    $<?php echo number_format(abs($overall_totals['total_balance']), 2); ?>
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="card">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="fas fa-exchange-alt me-2"></i>
                    <?php if($vendor_id > 0): ?>
                        Transactions - <?php echo htmlspecialchars($vendor_details['name'] ?? 'Vendor'); ?>
                    <?php else: ?>
                        All Transactions
                    <?php endif; ?>
                    <small class="text-muted ms-2">
                        (<?php echo date('M d, Y', strtotime($start_date)); ?> to <?php echo date('M d, Y', strtotime($end_date)); ?>)
                    </small>
                </h5>
                <span class="badge bg-primary"><?php echo count($transactions); ?> records</span>
            </div>
            <div class="card-body p-0">
                <?php if(empty($transactions)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">No Transactions Found</h5>
                        <p class="text-muted">No transactions found for the selected filters.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <?php if(!$vendor_id > 0): ?>
                                        <th>Vendor</th>
                                    <?php endif; ?>
                                    <th>Type</th>
                                    <th>Description</th>
                                    <th class="text-end">Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($transactions as $trans): ?>
                                <tr>
                                    <td>
                                        <small><?php echo date('M d, Y', strtotime($trans['date'])); ?></small>
                                    </td>
                                    <?php if(!$vendor_id > 0): ?>
                                    <td>
                                        <small><?php echo htmlspecialchars($trans['vendor_name'] ?? '-'); ?></small>
                                    </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="badge bg-<?php echo $trans['type'] == 'Purchase' ? 'danger' : 'success'; ?>">
                                            <?php echo $trans['type']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($trans['description']); ?>
                                    </td>
                                    <td class="text-end fw-bold <?php echo $trans['type'] == 'Purchase' ? 'text-danger' : 'text-success'; ?>">
                                        <?php if($trans['type'] == 'Purchase'): ?>
                                            -$<?php echo number_format($trans['amount'], 2); ?>
                                        <?php else: ?>
                                            +$<?php echo number_format($trans['payment_amount'], 2); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($trans['type'] == 'Purchase'): ?>
                                            <span class="badge bg-<?php 
                                                echo $trans['status'] == 'paid' ? 'success' : 
                                                     ($trans['status'] == 'partial' ? 'warning' : 'secondary');
                                            ?>">
                                                <?php echo ucfirst($trans['status']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Completed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr class="fw-bold">
                                    <td colspan="<?php echo $vendor_id > 0 ? 3 : 4; ?>">TOTALS:</td>
                                    <td class="text-end">
                                        <span class="text-danger">-$<?php echo number_format($transaction_totals['purchases'], 2); ?></span>
                                        <br>
                                        <span class="text-success">+$<?php echo number_format($transaction_totals['payments'], 2); ?></span>
                                    </td>
                                    <td class="<?php echo $transaction_totals['net_balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                        Net: $<?php echo number_format(abs($transaction_totals['net_balance']), 2); ?>
                                        <?php echo $transaction_totals['net_balance'] > 0 ? '(Due)' : '(Credit)'; ?>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<style>
.card {
    border: none;
    border-radius: 10px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}
.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.875rem;
    text-transform: uppercase;
    color: #6c757d;
}
.table td {
    vertical-align: middle;
}
</style>

<script>
function printPage() {
    const printWindow = window.open('', '_blank');
    const title = "<?php echo $vendor_id > 0 ? 'Vendor Ledger - ' . htmlspecialchars($vendor_details['name'] ?? '') : 'Vendor Balance Sheet'; ?>";
    const period = "<?php echo date('M d, Y', strtotime($start_date)) . ' to ' . date('M d, Y', strtotime($end_date)); ?>";
    
    let printContent = `
        <html>
        <head>
            <title>${title}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
                .header h2 { margin: 0; color: #2c3e50; }
                .header p { margin: 5px 0; color: #7f8c8d; }
                .print-date { text-align: right; margin-bottom: 20px; color: #7f8c8d; }
                table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                th { background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; padding: 10px; text-align: left; }
                td { padding: 8px 10px; border-bottom: 1px solid #dee2e6; }
                .text-end { text-align: right; }
                .text-center { text-align: center; }
                .text-danger { color: #dc3545; }
                .text-success { color: #198754; }
                .badge { padding: 3px 8px; border-radius: 4px; font-size: 12px; }
                .bg-danger { background-color: #dc3545; color: white; }
                .bg-success { background-color: #198754; color: white; }
                .bg-warning { background-color: #ffc107; color: black; }
                .bg-secondary { background-color: #6c757d; color: white; }
                .summary { margin: 20px 0; padding: 15px; background-color: #f8f9fa; border-radius: 5px; }
                .totals { margin-top: 30px; padding-top: 15px; border-top: 2px solid #333; }
            </style>
        </head>
        <body>
            <div class="header">
                <h2>${title}</h2>
                <p>Period: ${period}</p>
                <p>Generated on: ${new Date().toLocaleDateString()} ${new Date().toLocaleTimeString()}</p>
            </div>
    `;
    
    // Add vendor summary
    printContent += `
        <div class="summary">
            <h4>Balance Summary</h4>
            <table>
                <tr>
                    <th>Vendor</th>
                    <th class="text-end">Purchases</th>
                    <th class="text-end">Payments</th>
                    <th class="text-end">Balance</th>
                    <th>Status</th>
                </tr>
    `;
    
    <?php if($vendor_id > 0): ?>
        <?php $vendor = array_filter($vendor_summary, function($v) use ($vendor_id) { return $v['id'] == $vendor_id; })[0] ?? null; ?>
        <?php if($vendor): ?>
        printContent += `
            <tr>
                <td><?php echo htmlspecialchars($vendor['name']); ?></td>
                <td class="text-end text-danger">$<?php echo number_format($vendor['purchases'], 2); ?></td>
                <td class="text-end text-success">$<?php echo number_format($vendor['payments'], 2); ?></td>
                <td class="text-end <?php echo $vendor['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                    $<?php echo number_format(abs($vendor['balance']), 2); ?>
                </td>
                <td>
                    <?php if($vendor['balance'] > 0): ?>
                        <span class="badge bg-danger">Due</span>
                    <?php elseif($vendor['balance'] < 0): ?>
                        <span class="badge bg-success">Credit</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Settled</span>
                    <?php endif; ?>
                </td>
            </tr>
        `;
        <?php endif; ?>
    <?php else: ?>
        <?php foreach($vendor_summary as $vendor): ?>
        printContent += `
            <tr>
                <td><?php echo htmlspecialchars($vendor['name']); ?></td>
                <td class="text-end text-danger">$<?php echo number_format($vendor['purchases'], 2); ?></td>
                <td class="text-end text-success">$<?php echo number_format($vendor['payments'], 2); ?></td>
                <td class="text-end <?php echo $vendor['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                    $<?php echo number_format(abs($vendor['balance']), 2); ?>
                </td>
                <td>
                    <?php if($vendor['balance'] > 0): ?>
                        <span class="badge bg-danger">Due</span>
                    <?php elseif($vendor['balance'] < 0): ?>
                        <span class="badge bg-success">Credit</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Settled</span>
                    <?php endif; ?>
                </td>
            </tr>
        `;
        <?php endforeach; ?>
    <?php endif; ?>
    
    printContent += `
            </table>
        </div>
        
        <div class="summary">
            <h4>Transaction Details</h4>
            <table>
                <tr>
                    <th>Date</th>
                    <?php if(!$vendor_id > 0): ?>
                        <th>Vendor</th>
                    <?php endif; ?>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                </tr>
    `;
    
    <?php foreach($transactions as $trans): ?>
    printContent += `
        <tr>
            <td><?php echo date('M d, Y', strtotime($trans['date'])); ?></td>
            <?php if(!$vendor_id > 0): ?>
            <td><?php echo htmlspecialchars($trans['vendor_name'] ?? '-'); ?></td>
            <?php endif; ?>
            <td>
                <span class="badge bg-<?php echo $trans['type'] == 'Purchase' ? 'danger' : 'success'; ?>">
                    <?php echo $trans['type']; ?>
                </span>
            </td>
            <td><?php echo htmlspecialchars($trans['description']); ?></td>
            <td class="text-end <?php echo $trans['type'] == 'Purchase' ? 'text-danger' : 'text-success'; ?>">
                <?php if($trans['type'] == 'Purchase'): ?>
                    -$<?php echo number_format($trans['amount'], 2); ?>
                <?php else: ?>
                    +$<?php echo number_format($trans['payment_amount'], 2); ?>
                <?php endif; ?>
            </td>
            <td>
                <?php if($trans['type'] == 'Purchase'): ?>
                    <span class="badge bg-<?php 
                        echo $trans['status'] == 'paid' ? 'success' : 
                             ($trans['status'] == 'partial' ? 'warning' : 'secondary');
                    ?>">
                        <?php echo ucfirst($trans['status']); ?>
                    </span>
                <?php else: ?>
                    <span class="badge bg-success">Completed</span>
                <?php endif; ?>
            </td>
        </tr>
    `;
    <?php endforeach; ?>
    
    printContent += `
                <tr class="totals">
                    <td colspan="<?php echo $vendor_id > 0 ? 4 : 5; ?>"><strong>Totals:</strong></td>
                    <td class="text-end">
                        <div class="text-danger">Purchases: -$<?php echo number_format($transaction_totals['purchases'], 2); ?></div>
                        <div class="text-success">Payments: +$<?php echo number_format($transaction_totals['payments'], 2); ?></div>
                        <div class="<?php echo $transaction_totals['net_balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                            <strong>Net Balance: $<?php echo number_format(abs($transaction_totals['net_balance']), 2); ?>
                            (<?php echo $transaction_totals['net_balance'] > 0 ? 'Due' : 'Credit'; ?>)</strong>
                        </div>
                    </td>
                    <td></td>
                </tr>
            </table>
        </div>
    </body>
    </html>
    `;
    
    printWindow.document.write(printContent);
    printWindow.document.close();
    printWindow.print();
}
</script>

<?php include('footer.php'); ?>