<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: auth/login.php');
    exit();
}

// Check permissions
if($_SESSION['role_name'] == 'viewer') {
    header('Location: access_denied.php');
    exit();
}

$error = '';
$success = '';
$form_data = [];

// Process form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $tender_name = $_POST['tender_name'] ?? '';
    $tender_authority = $_POST['tender_authority'] ?? '';
    $bid_amount = $_POST['bid_amount'] ?? 0;
    $submission_date = $_POST['submission_date'] ?? '';
    $description = $_POST['description'] ?? '';
    $status = $_POST['status'] ?? 'draft';
    $result_date = $_POST['result_date'] ?? null;
    $company_id = $_SESSION['company_id'];

    // Validation
    if(empty($tender_name)) {
        $error = 'Tender name is required!';
        $form_data = $_POST;
    } elseif(empty($tender_authority)) {
        $error = 'Tender authority is required!';
        $form_data = $_POST;
    } elseif(empty($submission_date)) {
        $error = 'Submission date is required!';
        $form_data = $_POST;
    } elseif(!in_array($status, ['draft', 'submitted', 'under_review'])) {
        $error = 'Invalid status!';
        $form_data = $_POST;
    } else {
        try {
            // Insert tender into database
            $stmt = $conn->prepare("
                INSERT INTO tender_bids 
                (company_id, tender_name, tender_authority, bid_amount, submission_date, description, status, result_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $result = $stmt->execute([
                $company_id,
                $tender_name,
                $tender_authority,
                $bid_amount ?: null,
                $submission_date,
                $description,
                $status,
                $result_date ?: null
            ]);

            if($result) {
                $tender_id = $conn->lastInsertId();
                $success = "Tender #{$tender_id} added successfully!";
                
                // Clear form data on success
                $form_data = [];
            } else {
                $error = 'Failed to add tender. Please try again.';
                $form_data = $_POST;
            }

        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
            $form_data = $_POST;
        }
    }
}

// Include header after processing to avoid header issues
include('header.php');
include('nav.php');
include('sidebar.php');
?>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Add New Tender</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="tender_bids.php">Tenders</a></li>
                        <li class="breadcrumb-item active">Add Tender</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <!-- Display Messages -->
            <?php if($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-lg-8 mx-auto">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Tender Information</h4>
                        </div>
                        <div class="card-body">
                            <form id="addTenderForm" method="POST">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="tender_name" class="form-label">Tender Name *</label>
                                        <input type="text" class="form-control" id="tender_name" name="tender_name" 
                                               value="<?php echo htmlspecialchars($form_data['tender_name'] ?? ''); ?>" 
                                               required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="tender_authority" class="form-label">Tender Authority *</label>
                                        <input type="text" class="form-control" id="tender_authority" name="tender_authority" 
                                               value="<?php echo htmlspecialchars($form_data['tender_authority'] ?? ''); ?>"
                                               required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="bid_amount" class="form-label">Bid Amount (₹)</label>
                                        <input type="number" class="form-control" id="bid_amount" name="bid_amount" 
                                               value="<?php echo htmlspecialchars($form_data['bid_amount'] ?? ''); ?>"
                                               step="0.01" min="0">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="submission_date" class="form-label">Submission Date *</label>
                                        <input type="date" class="form-control" id="submission_date" name="submission_date" 
                                               value="<?php echo htmlspecialchars($form_data['submission_date'] ?? ''); ?>" 
                                               required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="3"
                                              placeholder="Describe the tender details..."><?php echo htmlspecialchars($form_data['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="status" class="form-label">Status *</label>
                                        <select class="form-select" id="status" name="status" required>
                                            <option value="draft" <?php echo ($form_data['status'] ?? '') == 'draft' ? 'selected' : ''; ?>>Draft</option>
                                            <option value="submitted" <?php echo ($form_data['status'] ?? '') == 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                                            <option value="under_review" <?php echo ($form_data['status'] ?? '') == 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="result_date" class="form-label">Expected Result Date</label>
                                        <input type="date" class="form-control" id="result_date" name="result_date" 
                                               value="<?php echo htmlspecialchars($form_data['result_date'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Add Tender
                                    </button>
                                    <a href="#" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success): ?>
                                        <a href="view_tenders.php" class="btn btn-success">
                                            <i class="bi bi-list-ul"></i> View All Tenders
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Set default submission date to today if not already set
    const submissionDateField = document.getElementById('submission_date');
    if (!submissionDateField.value) {
        const today = new Date().toISOString().split('T')[0];
        submissionDateField.value = today;
    }

    // Set default result date to 30 days from today if not already set
    const resultDateField = document.getElementById('result_date');
    if (!resultDateField.value) {
        const futureDate = new Date();
        futureDate.setDate(futureDate.getDate() + 30);
        const futureDateStr = futureDate.toISOString().split('T')[0];
        resultDateField.value = futureDateStr;
    }

    // Auto-focus on first field
    document.getElementById('tender_name').focus();

    // Form validation
    const form = document.getElementById('addTenderForm');
    form.addEventListener('submit', function(e) {
        const tenderName = document.getElementById('tender_name').value.trim();
        const tenderAuthority = document.getElementById('tender_authority').value.trim();
        const submissionDate = document.getElementById('submission_date').value;

        if (!tenderName) {
            e.preventDefault();
            alert('Please enter a tender name.');
            document.getElementById('tender_name').focus();
            return false;
        }

        if (!tenderAuthority) {
            e.preventDefault();
            alert('Please enter tender authority.');
            document.getElementById('tender_authority').focus();
            return false;
        }

        if (!submissionDate) {
            e.preventDefault();
            alert('Please select a submission date.');
            document.getElementById('submission_date').focus();
            return false;
        }

        // Check if submission date is not in the past
        const today = new Date().toISOString().split('T')[0];
        if (submissionDate < today) {
            if (!confirm('Submission date is in the past. Are you sure you want to continue?')) {
                e.preventDefault();
                return false;
            }
        }
    });

    // Auto-hide success message after 5 seconds
    const successAlert = document.querySelector('.alert-success');
    if (successAlert) {
        setTimeout(() => {
            successAlert.classList.remove('show');
            setTimeout(() => successAlert.remove(), 150);
        }, 5000);
    }

    // Real-time validation for bid amount
    const bidAmountField = document.getElementById('bid_amount');
    bidAmountField.addEventListener('input', function() {
        if (this.value < 0) {
            this.value = 0;
        }
    });
});
</script>

<?php 
// Simple footer to avoid chart errors
?>
<?php include('footer.php'); ?>