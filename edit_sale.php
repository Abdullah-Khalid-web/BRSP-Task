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
    $customer_name = $_POST['customer_name'] ?? 'Walk-in Customer';
    $total_amount = $_POST['total_amount'] ?? 0;
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $sale_date = $_POST['sale_date'] ?? date('Y-m-d H:i:s');
    $notes = $_POST['notes'] ?? '';
    $company_id = $_SESSION['company_id'];

    // Validation
    if(empty($total_amount) || $total_amount <= 0) {
        $error = 'Total amount is required and must be greater than 0!';
        $form_data = $_POST;
    } elseif(!in_array($payment_method, ['cash', 'card', 'digital'])) {
        $error = 'Invalid payment method!';
        $form_data = $_POST;
    } else {
        try {
            // Insert sale into database
            $stmt = $conn->prepare("
                INSERT INTO pos_sales 
                (company_id, customer_name, total_amount, payment_method, sale_date, notes, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'completed')
            ");
            
            $result = $stmt->execute([
                $company_id,
                $customer_name,
                $total_amount,
                $payment_method,
                $sale_date,
                $notes
            ]);

            if($result) {
                $sale_id = $conn->lastInsertId();
                $success = "Sale #{$sale_id} recorded successfully!";
                
                // Clear form data on success
                $form_data = [];
            } else {
                $error = 'Failed to record sale. Please try again.';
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
                    <h3 class="mb-0">Add New Sale</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="pos_sales.php">Sales</a></li>
                        <li class="breadcrumb-item active">Add Sale</li>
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
                            <h4 class="card-title">Sale Information</h4>
                        </div>
                        <div class="card-body">
                            <form id="addSaleForm" method="POST">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="customer_name" class="form-label">Customer Name</label>
                                        <input type="text" class="form-control" id="customer_name" name="customer_name" 
                                               value="<?php echo htmlspecialchars($form_data['customer_name'] ?? 'Walk-in Customer'); ?>" 
                                               placeholder="Walk-in Customer">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="total_amount" class="form-label">Total Amount (₹) *</label>
                                        <input type="number" class="form-control" id="total_amount" name="total_amount" 
                                               value="<?php echo htmlspecialchars($form_data['total_amount'] ?? ''); ?>"
                                               step="0.01" min="0" required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="payment_method" class="form-label">Payment Method *</label>
                                        <select class="form-select" id="payment_method" name="payment_method" required>
                                            <option value="cash" <?php echo ($form_data['payment_method'] ?? '') == 'cash' ? 'selected' : ''; ?>>Cash</option>
                                            <option value="card" <?php echo ($form_data['payment_method'] ?? '') == 'card' ? 'selected' : ''; ?>>Card</option>
                                            <option value="digital" <?php echo ($form_data['payment_method'] ?? '') == 'digital' ? 'selected' : ''; ?>>Digital Payment</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="sale_date" class="form-label">Sale Date *</label>
                                        <input type="datetime-local" class="form-control" id="sale_date" name="sale_date" 
                                               value="<?php echo htmlspecialchars($form_data['sale_date'] ?? date('Y-m-d\TH:i')); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="notes" class="form-label">Notes</label>
                                    <textarea class="form-control" id="notes" name="notes" rows="2" 
                                              placeholder="Any additional notes..."><?php echo htmlspecialchars($form_data['notes'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-check-lg"></i> Record Sale
                                    </button>
                                    <a href="add_sale.php" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success): ?>
                                        <a href="view_sales.php" class="btn btn-primary">
                                            <i class="bi bi-list-ul"></i> View All Sales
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
    // Set current date and time as default if not already set
    const saleDateField = document.getElementById('sale_date');
    if (!saleDateField.value) {
        const now = new Date();
        const localDateTime = now.toISOString().slice(0, 16);
        saleDateField.value = localDateTime;
    }

    // Auto-focus on first field
    document.getElementById('customer_name').focus();

    // Form validation
    const form = document.getElementById('addSaleForm');
    form.addEventListener('submit', function(e) {
        const totalAmount = document.getElementById('total_amount').value;
        if (!totalAmount || totalAmount <= 0) {
            e.preventDefault();
            alert('Please enter a valid total amount greater than 0.');
            document.getElementById('total_amount').focus();
            return false;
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
});
</script>

<?php 
include('footer.php');
?>