<?php
include('header.php');
include('nav.php');
include('sidebar.php');
?>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Sales History</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Sales</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <!-- Success Message -->
            <?php if(isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <!-- Quick Actions -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex gap-3">
                                <a href="add_sale.php" class="btn btn-success">
                                    <i class="bi bi-plus-circle"></i> Add New Sale
                                </a>
                                <a href="view_sales.php" class="btn btn-primary">
                                    <i class="bi bi-arrow-clockwise"></i> Refresh
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Sales Table -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">All Sales</h4>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Sale ID</th>
                                            <th>Customer</th>
                                            <th>Amount</th>
                                            <th>Payment Method</th>
                                            <th>Date & Time</th>
                                            <th>Status</th>
                                            <?php if($role != 'viewer'): ?>
                                                <th>Actions</th>
                                            <?php endif;?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        include('db_connection.php');
                                        $company_id = $_SESSION['company_id'];
                                        
                                        try {
                                            $stmt = $conn->prepare("SELECT * FROM pos_sales WHERE company_id = ? ORDER BY sale_date DESC");
                                            $stmt->execute([$company_id]);
                                            $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                            
                                            if(count($sales) > 0) {
                                                foreach($sales as $sale) {
                                                    $payment_badge = '';
                                                    switch($sale['payment_method']) {
                                                        case 'cash': $payment_badge = 'bg-success'; break;
                                                        case 'card': $payment_badge = 'bg-primary'; break;
                                                        case 'digital': $payment_badge = 'bg-info'; break;
                                                        default: $payment_badge = 'bg-secondary';
                                                    }
                                                    
                                                    $status_badge = $sale['status'] == 'completed' ? 'bg-success' : 'bg-warning';
                                                    
                                                    echo "<tr>
                                                        <td>#{$sale['id']}</td>
                                                        <td>{$sale['customer_name']}</td>
                                                        <td>₹" . number_format($sale['total_amount'], 2) . "</td>
                                                        <td><span class='badge {$payment_badge}'>{$sale['payment_method']}</span></td>
                                                        <td>" . date('M j, Y H:i', strtotime($sale['sale_date'])) . "</td>
                                                        <td><span class='badge {$status_badge}'>{$sale['status']}</span></td>
                                                        ";
                                                        if($role != 'viewer'): 
                                                            echo"
                                                            <td>
                                                            <a href='edit_sale.php?id={$sale['id']}' class='btn btn-sm btn-warning'>Edit</a>
                                                            <a href='delete_sale.php?id={$sale['id']}' class='btn btn-sm btn-danger' onclick='return confirm(\"Are you sure you want to delete this sale?\")'>Delete</a>
                                                            </td>
                                                            ";
                                                        endif;
                                                        echo "
                                                    </tr>";
                                                }
                                            } else {
                                                echo "<tr>
                                                    <td colspan='7' class='text-center'>
                                                        No sales found. <a href='add_sale.php'>Add your first sale</a>
                                                    </td>
                                                </tr>";
                                            }
                                        } catch(PDOException $e) {
                                            echo "<tr>
                                                <td colspan='7' class='text-center text-danger'>
                                                    Error loading sales: " . htmlspecialchars($e->getMessage()) . "
                                                </td>
                                            </tr>";
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include('footer.php'); ?>