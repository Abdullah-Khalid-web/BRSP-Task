<main class="app-main">
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Tender Dashboard</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item active" aria-current="page">Tender Dashboard</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="app-content">
    <div class="container-fluid">
        <!-- Quick Actions -->
        <?php if($role != 'viewer'): ?>

        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-title">Quick Actions</h4>
                    </div>
                    <div class="card-body">
                        <div class="d-flex gap-3">
                            <a href="add_tender.php" class="btn btn-primary">
                                <i class="bi bi-plus-circle"></i> Add New Tender
                            </a>
                            <a href="view_tenders.php" class="btn btn-success">
                                <i class="bi bi-list-ul"></i> View All Tenders
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif;?>

        <div class="row">
            <!-- Tender Statistics -->
            <?php
            include('db_connection.php');
            $company_id = $_SESSION['company_id'];
            
            $active_tenders = 0;
            $bids_submitted = 0;
            $bids_under_review = 0;
            $upcoming_deadlines = 0;
            
            try {
                // Active Tenders
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ?");
                $stmt->execute([$company_id]);
                $active_tenders = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Bids Submitted
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND status = 'submitted'");
                $stmt->execute([$company_id]);
                $bids_submitted = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Bids Under Review
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND status = 'under_review'");
                $stmt->execute([$company_id]);
                $bids_under_review = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Upcoming Deadlines
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND submission_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
                $stmt->execute([$company_id]);
                $upcoming_deadlines = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
            } catch(PDOException $e) {
                error_log("Tender dashboard error: " . $e->getMessage());
            }
            ?>
            
            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-primary">
                    <div class="inner">
                        <h3><?php echo $active_tenders; ?></h3>
                        <p>Total Tenders</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9 12H15M9 16H15M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_tenders.php" class="small-box-footer link-light">
                        View All <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-success">
                    <div class="inner">
                        <h3><?php echo $bids_submitted; ?></h3>
                        <p>Submitted Bids</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_tenders.php?status=submitted" class="small-box-footer link-light">
                        View Submitted <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-warning">
                    <div class="inner">
                        <h3><?php echo $bids_under_review; ?></h3>
                        <p>Under Review</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 8V12L15 15M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_tenders.php?status=under_review" class="small-box-footer link-dark">
                        View Review <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-danger">
                    <div class="inner">
                        <h3><?php echo $upcoming_deadlines; ?></h3>
                        <p>Upcoming Deadlines</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 8V12L15 15M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_tenders.php?deadline=upcoming" class="small-box-footer link-light">
                        View Deadlines <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Tenders -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="card-title">Recent Tenders</h3>
                        <a href="view_tenders.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Tender Name</th>
                                        <th>Authority</th>
                                        <th>Bid Amount</th>
                                        <th>Status</th>
                                        <th>Deadline</th>
                                        <?php if($role != 'viewer'): ?>
                                        <th>Actions</th>
                                        <?php endif;?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    try {
                                        $stmt = $conn->prepare("SELECT * FROM tender_bids WHERE company_id = ? ORDER BY created_at DESC LIMIT 5");
                                        $stmt->execute([$company_id]);
                                        $tenders = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                        
                                        if(count($tenders) > 0) {
                                            foreach($tenders as $tender) {
                                                $status_badge = '';
                                                switch($tender['status']) {
                                                    case 'submitted': $status_badge = 'bg-success'; break;
                                                    case 'under_review': $status_badge = 'bg-warning'; break;
                                                    case 'draft': $status_badge = 'bg-secondary'; break;
                                                    case 'won': $status_badge = 'bg-primary'; break;
                                                    case 'lost': $status_badge = 'bg-danger'; break;
                                                    default: $status_badge = 'bg-secondary';
                                                }
                                                echo "<tr>
                                                    <td>{$tender['tender_name']}</td>
                                                    <td>{$tender['tender_authority']}</td>
                                                    <td>₹" . number_format($tender['bid_amount'], 2) . "</td>
                                                    <td><span class='badge {$status_badge}'>{$tender['status']}</span></td>
                                                    <td>{$tender['submission_date']}</td>
                                                ";
                                                if($role != 'viewer'): 
                                                    echo"
                                                    <td>
                                                        <a href='edit_tender.php?id={$tender['id']}' class='btn btn-sm btn-warning'>Edit</a>
                                                        <a href='delete_tender.php?id={$tender['id']}' class='btn btn-sm btn-danger' onclick='return confirm(\"Are you sure?\")'>Delete</a>
                                                    </td>
                                                    ";
                                                endif;
                                                echo"
                                                </tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='6' class='text-center'>No tenders found. <a href='add_tender.php'>Add your first tender</a></td></tr>";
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