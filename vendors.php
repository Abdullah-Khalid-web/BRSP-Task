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
$edit_mode = false;
$edit_id = 0;

// Handle form submissions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['add_vendor'])) {
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $cnic = trim($_POST['cnic']);
        $address = trim($_POST['address']);
        
        // Handle image upload
        $image_path = '';
        if(isset($_FILES['picture']) && $_FILES['picture']['error'] == 0) {
            $target_dir = "uploads/vendors/";
            if(!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $image_ext = pathinfo($_FILES['picture']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $image_ext;
            $target_file = $target_dir . $image_name;
            
            if(move_uploaded_file($_FILES['picture']['tmp_name'], $target_file)) {
                $image_path = $target_file;
            }
        }

        // Validate inputs
        if(empty($name)) {
            $error = "Vendor name is required.";
        } elseif(!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format.";
        } else {
            try {
                // Check if vendor already exists (by name or CNIC)
                $sql = "SELECT id FROM vendors WHERE (name = ? OR cnic = ?) AND company_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$name, $cnic, $company_id]);
                
                if($stmt->rowCount() > 0) {
                    $error = "Vendor with this name or CNIC already exists.";
                } else {
                    // Insert vendor
                    $sql = "INSERT INTO vendors (company_id, name, email, picture, cnic, phone, address) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    
                    if($stmt->execute([$company_id, $name, $email, $image_path, $cnic, $phone, $address])) {
                        $success = "Vendor added successfully.";
                        // Clear form
                        $_POST = [];
                    } else {
                        $error = "Error adding vendor.";
                    }
                }
            } catch(PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
    
    // Handle edit vendor
    if(isset($_POST['edit_vendor'])) {
        $edit_id = intval($_POST['edit_id']);
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $cnic = trim($_POST['cnic']);
        $address = trim($_POST['address']);
        
        // Handle image upload
        $image_path = $_POST['existing_picture'] ?? '';
        if(isset($_FILES['picture']) && $_FILES['picture']['error'] == 0) {
            $target_dir = "uploads/vendors/";
            if(!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $image_ext = pathinfo($_FILES['picture']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $image_ext;
            $target_file = $target_dir . $image_name;
            
            if(move_uploaded_file($_FILES['picture']['tmp_name'], $target_file)) {
                // Delete old picture if exists
                if(!empty($image_path) && file_exists($image_path)) {
                    unlink($image_path);
                }
                $image_path = $target_file;
            }
        }

        if(empty($name)) {
            $error = "Vendor name is required.";
        } else {
            try {
                // Check if vendor already exists (excluding current vendor)
                $sql = "SELECT id FROM vendors WHERE (name = ? OR cnic = ?) AND company_id = ? AND id != ?";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$name, $cnic, $company_id, $edit_id]);
                
                if($stmt->rowCount() > 0) {
                    $error = "Another vendor with this name or CNIC already exists.";
                } else {
                    // Update vendor
                    $sql = "UPDATE vendors SET name = ?, email = ?, picture = ?, cnic = ?, phone = ?, address = ?, updated_at = CURRENT_TIMESTAMP 
                            WHERE id = ? AND company_id = ?";
                    $stmt = $conn->prepare($sql);
                    
                    if($stmt->execute([$name, $email, $image_path, $cnic, $phone, $address, $edit_id, $company_id])) {
                        $success = "Vendor updated successfully.";
                        $edit_mode = false;
                        $_POST = [];
                    } else {
                        $error = "Error updating vendor.";
                    }
                }
            } catch(PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Handle delete vendor
if(isset($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    try {
        // Soft delete - set status to inactive
        $sql = "UPDATE vendors SET status = 'inactive', updated_at = CURRENT_TIMESTAMP 
                WHERE id = ? AND company_id = ?";
        $stmt = $conn->prepare($sql);
        
        if($stmt->execute([$delete_id, $company_id])) {
            $success = "Vendor deleted successfully.";
        } else {
            $error = "Error deleting vendor.";
        }
    } catch(PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Handle edit request
if(isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_mode = true;
    
    try {
        $sql = "SELECT * FROM vendors WHERE id = ? AND company_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$edit_id, $company_id]);
        $vendor_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($vendor_data) {
            $_POST = $vendor_data;
            $_POST['existing_picture'] = $vendor_data['picture'];
        } else {
            $error = "Vendor not found.";
            $edit_mode = false;
        }
    } catch(PDOException $e) {
        $error = "Database error: " . $e->getMessage();
        $edit_mode = false;
    }
}

// Get all vendors for display
try {
    $sql_vendors = "SELECT v.*, 
                   COUNT(si.id) as total_purchases,
                   COALESCE(SUM(si.quantity * si.price), 0) as total_amount
                   FROM vendors v 
                   LEFT JOIN stock_in si ON v.id = si.vendor_id AND v.company_id = si.company_id
                   WHERE v.company_id = ? AND v.status = 'active'
                   GROUP BY v.id
                   ORDER BY v.name";
    $stmt_vendors = $conn->prepare($sql_vendors);
    $stmt_vendors->execute([$company_id]);
    $vendors = $stmt_vendors->fetchAll();
} catch(PDOException $e) {
    $error = "Error loading vendors: " . $e->getMessage();
    $vendors = [];
}
?>

<!--begin::App Main-->
<main class="app-main vendors-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box">
                    <h4 class="page-title">Vendor Management</h4>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <div class="row">
            <!--begin::Vendor Form-->
            <div class="">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">
                            <?php echo $edit_mode ? 'Edit Vendor' : 'Add New Vendor'; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Display messages -->
                        <?php if($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($success): ?>
                            <div class="alert alert-success" role="alert">
                                <?php echo htmlspecialchars($success); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" enctype="multipart/form-data" id="vendorForm">
                            <?php if($edit_mode): ?>
                                <input type="hidden" name="edit_vendor" value="1">
                                <input type="hidden" name="edit_id" value="<?php echo $edit_id; ?>">
                                <input type="hidden" name="existing_picture" value="<?php echo htmlspecialchars($_POST['existing_picture'] ?? ''); ?>">
                            <?php else: ?>
                                <input type="hidden" name="add_vendor" value="1">
                            <?php endif; ?>
                            
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="name" class="form-label">Vendor Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" 
                                           required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone"
                                           value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                                </div>
                                
                                <div class="col-12">
                                    <label for="cnic" class="form-label">CNIC/National ID</label>
                                    <input type="text" class="form-control" id="cnic" name="cnic"
                                           value="<?php echo isset($_POST['cnic']) ? htmlspecialchars($_POST['cnic']) : ''; ?>"
                                           placeholder="00000-0000000-0">
                                </div>
                                
                                <div class="col-12">
                                    <label for="address" class="form-label">Address</label>
                                    <textarea class="form-control" id="address" name="address" rows="3"><?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?></textarea>
                                </div>
                                
                                <div class="col-12">
                                    <label for="picture" class="form-label">Vendor Picture/Logo</label>
                                    <input type="file" class="form-control" id="picture" name="picture" accept="image/*">
                                    
                                    <?php if($edit_mode && !empty($_POST['existing_picture'])): ?>
                                        <div class="mt-2">
                                            <img src="<?php echo htmlspecialchars($_POST['existing_picture']); ?>" 
                                                 alt="Current picture" class="img-thumbnail" width="100">
                                            <small class="text-muted d-block">Current picture</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="col-12">
                                    <div class="d-grid gap-2 d-md-flex">
                                        <button type="submit" class="btn btn-primary">
                                            <?php echo $edit_mode ? 'Update Vendor' : 'Add Vendor'; ?>
                                        </button>
                                        <?php if($edit_mode): ?>
                                            <a href="vendors.php" class="btn btn-secondary">Cancel</a>
                                        <?php else: ?>
                                            <button type="reset" class="btn btn-secondary">Reset</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Vendor Statistics -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h6 class="card-title">Vendor Statistics</h6>
                    </div>
                    <div class="card-body">
                        <?php
                        $sql_stats = "SELECT 
                                    COUNT(*) as total_vendors,
                                    COUNT(DISTINCT vendor_id) as active_vendors,
                                    COALESCE(SUM(si.quantity * si.price), 0) as total_purchase_amount
                                    FROM vendors v 
                                    LEFT JOIN stock_in si ON v.id = si.vendor_id AND v.company_id = si.company_id
                                    WHERE v.company_id = ? AND v.status = 'active'";
                        $stmt_stats = $conn->prepare($sql_stats);
                        $stmt_stats->execute([$company_id]);
                        $stats = $stmt_stats->fetch();
                        ?>
                        <div class="row text-center">
                            <div class="col-4">
                                <h4 class="text-primary"><?php echo $stats['total_vendors']; ?></h4>
                                <small class="text-muted">Total Vendors</small>
                            </div>
                            <div class="col-4">
                                <h4 class="text-success"><?php echo $stats['active_vendors']; ?></h4>
                                <small class="text-muted">Active</small>
                            </div>
                            <div class="col-4">
                                <h4 class="text-info">$<?php echo number_format($stats['total_purchase_amount'], 2); ?></h4>
                                <small class="text-muted">Total Purchases</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!--end::Vendor Form-->
            
            <!--begin::Vendors List-->
            <div class="">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">Vendor List</h5>
                        <div class="btn-group">
                            <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                                Import
                            </button>
                            <a href="vendor_purchases.php" class="btn btn-success btn-sm">Purchase History</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if(empty($vendors)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No vendors found. Add your first vendor to get started.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover" id="vendorsTable">
                                    <thead>
                                        <tr>
                                            <th>Vendor</th>
                                            <th>Contact</th>
                                            <th>CNIC</th>
                                            <th>Purchases</th>
                                            <th>Total Amount</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($vendors as $vendor): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <?php if($vendor['picture']): ?>
                                                        <img src="<?php echo htmlspecialchars($vendor['picture']); ?>" 
                                                             alt="<?php echo htmlspecialchars($vendor['name']); ?>" 
                                                             class="rounded-circle me-2" width="40" height="40">
                                                    <?php else: ?>
                                                        <div class="rounded-circle bg-light d-flex align-items-center justify-content-center me-2" 
                                                             style="width: 40px; height: 40px;">
                                                            <i class="fas fa-user text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($vendor['name']); ?></strong>
                                                        <?php if($vendor['address']): ?>
                                                            <br><small class="text-muted"><?php echo htmlspecialchars(substr($vendor['address'], 0, 30)); ?>...</small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if($vendor['email']): ?>
                                                    <div><small><?php echo htmlspecialchars($vendor['email']); ?></small></div>
                                                <?php endif; ?>
                                                <?php if($vendor['phone']): ?>
                                                    <div><small class="text-muted"><?php echo htmlspecialchars($vendor['phone']); ?></small></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($vendor['cnic']); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary"><?php echo $vendor['total_purchases']; ?> orders</span>
                                            </td>
                                            <td>
                                                <strong>$<?php echo number_format($vendor['total_amount'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="vendors.php?edit=<?php echo $vendor['id']; ?>" 
                                                       class="btn btn-outline-primary" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="vendor_purchases.php?vendor_id=<?php echo $vendor['id']; ?>" 
                                                       class="btn btn-outline-info" title="Purchase History">
                                                        <i class="fas fa-history"></i>
                                                    </a>
                                                    <a href="vendors.php?delete=<?php echo $vendor['id']; ?>" 
                                                       class="btn btn-outline-danger" 
                                                       onclick="return confirm('Are you sure you want to delete this vendor?')"
                                                       title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <!--end::Vendors List-->
        </div>
    </div>
</main>
<!--end::App Main-->

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import Vendors</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Download the template file, fill in your vendor data, and upload it here.</p>
                <div class="mb-3">
                    <a href="export_vendor_template.php" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-download"></i> Download Template
                    </a>
                </div>
                <form action="import_vendors.php" method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="vendorFile" class="form-label">Select CSV File</label>
                        <input type="file" class="form-control" id="vendorFile" name="vendor_file" accept=".csv" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Import Vendors</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // CNIC format validation
    const cnicInput = document.getElementById('cnic');
    if(cnicInput) {
        cnicInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if(value.length > 0) {
                value = value.match(/.{1,5}/g).join('-');
                if(value.length > 13) value = value.substring(0, 15);
            }
            e.target.value = value;
        });
    }
    
    // Phone format validation
    const phoneInput = document.getElementById('phone');
    if(phoneInput) {
        phoneInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if(value.length > 0) {
                value = value.replace(/(\d{3})(\d{3})(\d{4})/, '$1-$2-$3');
            }
            e.target.value = value;
        });
    }
});
</script>

<?php include('footer.php'); ?>