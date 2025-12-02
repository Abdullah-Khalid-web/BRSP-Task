<main class="app-main">
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">POS Dashboard</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item active" aria-current="page">POS Dashboard</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="app-content">
    <div class="container-fluid">
        
        <?php if($role != 'viewer'): ?>
        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-title">Quick Actions</h4>
                    </div>
                    <div class="card-body">
                        <div class="d-flex gap-3">
                            <a href="add_sale.php" class="btn btn-success">
                                <i class="bi bi-plus-circle"></i> Add New Sale
                            </a>
                            <a href="view_sales.php" class="btn btn-primary">
                                <i class="bi bi-list-ul"></i> View All Sales
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php    endif;?>        


        <div class="row">
            <!-- POS Statistics -->
            <?php
            include('db_connection.php');
            $company_id = $_SESSION['company_id'];
            
            $today_sales = 0;
            $today_transactions = 0;
            $total_sales = 0;
            $total_transactions = 0;
            
            try {
                // Today's Sales
                $stmt = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) as total FROM pos_sales WHERE company_id = ? AND DATE(sale_date) = CURDATE()");
                $stmt->execute([$company_id]);
                $today_sales = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                // Today's Transactions
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM pos_sales WHERE company_id = ? AND DATE(sale_date) = CURDATE()");
                $stmt->execute([$company_id]);
                $today_transactions = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Total Sales
                $stmt = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) as total FROM pos_sales WHERE company_id = ?");
                $stmt->execute([$company_id]);
                $total_sales = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                // Total Transactions
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM pos_sales WHERE company_id = ?");
                $stmt->execute([$company_id]);
                $total_transactions = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
            } catch(PDOException $e) {
                error_log("POS dashboard error: " . $e->getMessage());
            }
            ?>
            
            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-success">
                    <div class="inner">
                        <h3>₹<?php echo number_format($today_sales, 2); ?></h3>
                        <p>Today's Sales</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M2.25 2.25a.75.75 0 000 1.5h1.386c.17 0 .318.114.362.278l2.558 9.592a3.752 3.752 0 00-2.806 3.63c0 .414.336.75.75.75h15.75a.75.75 0 000-1.5H5.378A2.25 2.25 0 017.5 15h11.218a.75.75 0 00.674-.421 60.358 60.358 0 002.96-7.228.75.75 0 00-.525-.965A60.864 60.864 0 005.68 4.509l-.232-.867A1.875 1.875 0 003.636 2.25H2.25zM3.75 20.25a1.5 1.5 0 113 0 1.5 1.5 0 01-3 0zM16.5 20.25a1.5 1.5 0 113 0 1.5 1.5 0 01-3 0z"/>
                    </svg>
                    <a href="view_sales.php?filter=today" class="small-box-footer link-light">
                        View Today <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-info">
                    <div class="inner">
                        <h3><?php echo $today_transactions; ?></h3>
                        <p>Today's Transactions</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 7.5V12M12 12V16.5M12 12H16.5M12 12H7.5M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_sales.php?filter=today" class="small-box-footer link-light">
                        View Transactions <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-primary">
                    <div class="inner">
                        <h3>₹<?php echo number_format($total_sales, 2); ?></h3>
                        <p>Total Sales</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 8v8m-4-4h8m-8.5-6l-1 12h10l-1-12h-8z"/>
                    </svg>
                    <a href="view_sales.php" class="small-box-footer link-light">
                        View All Sales <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-warning">
                    <div class="inner">
                        <h3><?php echo $total_transactions; ?></h3>
                        <p>Total Transactions</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3 4.5h14.25M3 9h9.75M3 13.5h9.75m4.5-4.5v9.75m0-9.75l-3 3m3-3l3 3"/>
                    </svg>
                    <a href="view_sales.php" class="small-box-footer link-dark">
                        View All <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Sales -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="card-title">Recent Sales</h3>
                        <a href="view_sales.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Sale ID</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Payment Method</th>
                                        <th>Date & Time</th>
                                        <?php if($role != 'viewer'): ?>
                                        <th>Actions</th>
                                        <?php    endif;?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    try {
                                        $stmt = $conn->prepare("SELECT * FROM pos_sales WHERE company_id = ? ORDER BY sale_date DESC LIMIT 5");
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
                                                echo "<tr>
                                                    <td>#{$sale['id']}</td>
                                                    <td>{$sale['customer_name']}</td>
                                                    <td>₹" . number_format($sale['total_amount'], 2) . "</td>
                                                    <td><span class='badge {$payment_badge}'>{$sale['payment_method']}</span></td>
                                                    <td>" . date('M j, H:i', strtotime($sale['sale_date'])) . "</td>
                                                    ";
                                                if($role != 'viewer'):
                                                    echo "
                                                    <td>
                                                    <a href='edit_sale.php?id={$sale['id']}' class='btn btn-sm btn-warning'>Edit</a>
                                                    <a href='delete_sale.php?id={$sale['id']}' class='btn btn-sm btn-danger' onclick='return confirm(\"Are you sure?\")'>Delete</a>
                                                    </td>";
                                                    endif;
                                                echo"
                                                </tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='6' class='text-center'>No sales found. <a href='add_sale.php'>Add your first sale</a></td></tr>";
                                        }
                                    } catch(PDOException $e) {
                                        echo "<tr><td colspan='6' class='text-center'>Error loading data</td></tr>";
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