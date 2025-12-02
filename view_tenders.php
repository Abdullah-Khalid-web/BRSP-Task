<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: auth/login.php');
    exit();
}

// Include header after processing to avoid header issues
include('header.php');
include('nav.php');
include('sidebar.php');

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$deadline_filter = $_GET['deadline'] ?? '';
$search_term = $_GET['search'] ?? '';

// Build query with filters
$query = "SELECT * FROM tender_bids WHERE company_id = ?";
$params = [$_SESSION['company_id']];

if ($status_filter) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

if ($deadline_filter == 'upcoming') {
    $query .= " AND submission_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
}

if ($search_term) {
    $query .= " AND (tender_name LIKE ? OR tender_authority LIKE ?)";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
}

$query .= " ORDER BY created_at DESC";

try {
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $tenders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error loading tenders: " . $e->getMessage();
    $tenders = [];
}

// Get statistics
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM tender_bids WHERE company_id = ?");
    $stmt->execute([$_SESSION['company_id']]);
    $total_tenders = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND status = 'submitted'");
    $stmt->execute([$_SESSION['company_id']]);
    $submitted_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND status = 'under_review'");
    $stmt->execute([$_SESSION['company_id']]);
    $review_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM tender_bids WHERE company_id = ? AND submission_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
    $stmt->execute([$_SESSION['company_id']]);
    $upcoming_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch(PDOException $e) {
    $total_tenders = $submitted_count = $review_count = $upcoming_count = 0;
}
?>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Manage Tenders</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Tenders</li>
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
                    <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if($role != 'viewer'): ?>
                                        
            <!-- Quick Actions -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex gap-3">
                                    <a href="add_tender.php" class="btn btn-primary">
                                        <i class="bi bi-plus-circle"></i> Add New Tender
                                    </a>
                                    <a href="view_tenders.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-clockwise"></i> Refresh
                                    </a>
                                </div>
                                <div class="d-flex gap-2">
                                    <span class="badge bg-primary">Total: <?php echo $total_tenders; ?></span>
                                    <span class="badge bg-success">Submitted: <?php echo $submitted_count; ?></span>
                                    <span class="badge bg-warning">Review: <?php echo $review_count; ?></span>
                                    <span class="badge bg-danger">Upcoming: <?php echo $upcoming_count; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php    endif;?>

            <!-- Filters -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Filters</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-4">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status" onchange="this.form.submit()">
                                        <option value="">All Status</option>
                                        <option value="draft" <?php echo $status_filter == 'draft' ? 'selected' : ''; ?>>Draft</option>
                                        <option value="submitted" <?php echo $status_filter == 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                                        <option value="under_review" <?php echo $status_filter == 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                                        <option value="won" <?php echo $status_filter == 'won' ? 'selected' : ''; ?>>Won</option>
                                        <option value="lost" <?php echo $status_filter == 'lost' ? 'selected' : ''; ?>>Lost</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="deadline" class="form-label">Deadline</label>
                                    <select class="form-select" id="deadline" name="deadline" onchange="this.form.submit()">
                                        <option value="">All Deadlines</option>
                                        <option value="upcoming" <?php echo $deadline_filter == 'upcoming' ? 'selected' : ''; ?>>Upcoming (7 days)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="search" class="form-label">Search</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" id="search" name="search" 
                                               value="<?php echo htmlspecialchars($search_term); ?>" 
                                               placeholder="Search tenders...">
                                        <button class="btn btn-outline-secondary" type="submit">
                                            <i class="bi bi-search"></i>
                                        </button>
                                        <?php if($search_term): ?>
                                            <a href="view_tenders.php" class="btn btn-outline-danger">
                                                <i class="bi bi-x"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tenders Table -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Tender List</h4>
                        </div>
                        <div class="card-body">
                            <?php if(isset($error)): ?>
                                <div class="alert alert-danger">
                                    <?php echo htmlspecialchars($error); ?>
                                </div>
                            <?php endif; ?>

                            <?php if(count($tenders) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Tender Name</th>
                                                <th>Authority</th>
                                                <th>Bid Amount</th>
                                                <th>Status</th>
                                                <th>Submission Date</th>
                                                <th>Result Date</th>
                                                <th>Created</th>
                                                <?php if($role != 'viewer'): ?>
                                                <th>Actions</th>
                                                <?php endif;?>

                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($tenders as $index => $tender): 
                                                $status_badge = '';
                                                switch($tender['status']) {
                                                    case 'submitted': $status_badge = 'bg-success'; break;
                                                    case 'under_review': $status_badge = 'bg-warning'; break;
                                                    case 'draft': $status_badge = 'bg-secondary'; break;
                                                    case 'won': $status_badge = 'bg-primary'; break;
                                                    case 'lost': $status_badge = 'bg-danger'; break;
                                                    default: $status_badge = 'bg-secondary';
                                                }

                                                // Check if submission date is approaching (within 3 days)
                                                $submission_warning = '';
                                                $submission_date = new DateTime($tender['submission_date']);
                                                $today = new DateTime();
                                                $days_until_submission = $today->diff($submission_date)->days;
                                                
                                                if ($days_until_submission <= 3 && $submission_date > $today) {
                                                    $submission_warning = 'text-warning fw-bold';
                                                } elseif ($submission_date < $today) {
                                                    $submission_warning = 'text-danger';
                                                }
                                            ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($tender['tender_name']); ?></strong>
                                                        <?php if($tender['description']): ?>
                                                            <br><small class="text-muted"><?php echo substr(htmlspecialchars($tender['description']), 0, 50); ?>...</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($tender['tender_authority']); ?></td>
                                                    <td>
                                                        <?php if($tender['bid_amount']): ?>
                                                            ₹<?php echo number_format($tender['bid_amount'], 2); ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?php echo $status_badge; ?>">
                                                            <?php echo ucfirst(str_replace('_', ' ', $tender['status'])); ?>
                                                        </span>
                                                    </td>
                                                    <td class="<?php echo $submission_warning; ?>">
                                                        <?php echo date('M j, Y', strtotime($tender['submission_date'])); ?>
                                                        <?php if($days_until_submission <= 3 && $submission_date > $today): ?>
                                                            <br><small class="text-warning">(<?php echo $days_until_submission; ?> days left)</small>
                                                        <?php elseif($submission_date < $today): ?>
                                                            <br><small class="text-danger">(Overdue)</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if($tender['result_date']): ?>
                                                            <?php echo date('M j, Y', strtotime($tender['result_date'])); ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo date('M j, Y', strtotime($tender['created_at'])); ?>
                                                    </td>
                                                    <?php if($role != 'viewer'): ?>
                                                    <td>
                                                        <div class="btn-group btn-group-sm">
                                                            <a href="edit_tender.php?id=<?php echo $tender['id']; ?>" 
                                                               class="btn btn-warning" title="Edit">
                                                                <i class="bi bi-pencil"></i>
                                                            </a>
                                                            <a href="delete_tender.php?id=<?php echo $tender['id']; ?>" 
                                                               class="btn btn-danger" 
                                                               onclick="return confirm('Are you sure you want to delete this tender?')"
                                                               title="Delete">
                                                                <i class="bi bi-trash"></i>
                                                            </a>
                                                            <?php if($tender['status'] == 'draft'): ?>
                                                                <a href="submit_tender.php?id=<?php echo $tender['id']; ?>" 
                                                                   class="btn btn-success" 
                                                                   onclick="return confirm('Mark this tender as submitted?')"
                                                                   title="Mark as Submitted">
                                                                    <i class="bi bi-send"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <?php endif;?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Summary -->
                                <div class="mt-3">
                                    <small class="text-muted">
                                        Showing <?php echo count($tenders); ?> tender(s)
                                        <?php if($status_filter): ?> • Status: <?php echo ucfirst($status_filter); ?><?php endif; ?>
                                        <?php if($deadline_filter): ?> • Deadline: <?php echo ucfirst($deadline_filter); ?><?php endif; ?>
                                        <?php if($search_term): ?> • Search: "<?php echo htmlspecialchars($search_term); ?>"<?php endif; ?>
                                    </small>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="mb-3">
                                        <i class="bi bi-inbox display-1 text-muted"></i>
                                    </div>
                                    <h4 class="text-muted">No Tenders Found</h4>
                                    <p class="text-muted">
                                        <?php if($status_filter || $deadline_filter || $search_term): ?>
                                            No tenders match your current filters. <a href="view_tenders.php">Clear filters</a> to see all tenders.
                                        <?php else: ?>
                                            You haven't added any tenders yet. <a href="add_tender.php">Add your first tender</a> to get started.
                                        <?php endif; ?>
                                    </p>
                                    <a href="add_tender.php" class="btn btn-primary mt-3">
                                        <i class="bi bi-plus-circle"></i> Add New Tender
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide success message after 5 seconds
    const successAlert = document.querySelector('.alert-success');
    if (successAlert) {
        setTimeout(() => {
            successAlert.classList.remove('show');
            setTimeout(() => successAlert.remove(), 150);
        }, 5000);
    }

    // Add confirmation for status changes
    const submitButtons = document.querySelectorAll('a[href*="submit_tender.php"]');
    submitButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            if (!confirm('Are you sure you want to mark this tender as submitted?')) {
                e.preventDefault();
            }
        });
    });

    // Quick search functionality
    const searchInput = document.getElementById('search');
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                if (this.value.length >= 3 || this.value.length === 0) {
                    this.form.submit();
                }
            }, 500);
        });
    }
});
</script>

<?php include('footer.php')?>