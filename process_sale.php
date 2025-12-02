<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../auth/login.php');
    exit();
}

// Check if user has permission (admin, manager, or user for POS)
if($_SESSION['role_name'] == 'viewer') {
    header('Location: access_denied.php');
    exit();
}

$success = '';
$error = '';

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
    } elseif(!in_array($payment_method, ['cash', 'card', 'digital'])) {
        $error = 'Invalid payment method!';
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
                
                // Redirect to success page or show success message
                $_SESSION['success_message'] = $success;
                header('Location: pos_sales.php?success=' . urlencode($success));
                exit();
            } else {
                $error = 'Failed to record sale. Please try again.';
            }

        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
            error_log("POS Sale Error: " . $e->getMessage());
        }
    }
    
    // If there's an error, store it in session and redirect back
    if(!empty($error)) {
        $_SESSION['error_message'] = $error;
        $_SESSION['form_data'] = $_POST; // Store form data to repopulate
        header('Location: add_sale.php');
        exit();
    }
} else {
    // If not POST request, redirect to add sale page
    header('Location: add_sale.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Sale - POS System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .loading-spinner {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            flex-direction: column;
        }
        .spinner-border {
            width: 3rem;
            height: 3rem;
        }
    </style>
</head>
<body>
    <div class="loading-spinner">
        <?php if(!empty($error)): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-heading">Error!</h4>
                <p><?php echo htmlspecialchars($error); ?></p>
                <hr>
                <a href="add_sale.php" class="btn btn-danger">Go Back</a>
            </div>
        <?php else: ?>
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Processing Sale...</span>
            </div>
            <div class="mt-3">
                <h4>Processing Sale...</h4>
                <p>Please wait while we record your sale.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        <?php if(!empty($success)): ?>
            // Auto redirect on success
            setTimeout(function() {
                window.location.href = 'pos_sales.php?success=<?php echo urlencode($success); ?>';
            }, 2000);
        <?php elseif(empty($error)): ?>
            // Auto redirect to sales page if no error
            setTimeout(function() {
                window.location.href = 'pos_sales.php';
            }, 1000);
        <?php endif; ?>
    </script>
</body>
</html>