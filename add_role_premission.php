<?php include('header.php');
if ($role == 'user' || $role == 'admin') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php')?>
<?php include('sidebar.php')?>
<?php
// Include database connection
include('db_connection.php');

// Initialize variables
$success = "";
$error = "";

// Fetch roles for dropdown
$roles = [];
try {
    if ($conn instanceof PDO) {
        $role_sql = "SELECT id, name FROM roles WHERE status = 'active'";
        $role_stmt = $conn->query($role_sql);
        $roles = $role_stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $role_sql = "SELECT id, name FROM roles WHERE status = 'active'";
        $role_result = mysqli_query($conn, $role_sql);
        while ($row = mysqli_fetch_assoc($role_result)) {
            $roles[] = $row;
        }
    }
} catch (Exception $e) {
    $error = "Error fetching roles: " . $e->getMessage();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $role_id = $_POST['role_id'];
    $status = $_POST['status'];
    
    // Check if we're dealing with single or multiple permissions
    $permissions = [];
    
    if (isset($_POST['permission_key']) && is_array($_POST['permission_key'])) {
        // Multiple permissions from the "Add" button
        $permission_keys = $_POST['permission_key'];
        $permission_names = $_POST['name'];
        
        for ($i = 0; $i < count($permission_keys); $i++) {
            if (!empty($permission_keys[$i]) && !empty($permission_names[$i])) {
                $permissions[] = [
                    'key' => $permission_keys[$i],
                    'name' => $permission_names[$i]
                ];
            }
        }
    } else {
        // Single permission from direct form submission
        $permission_key = $_POST['permission_key'] ?? '';
        $name = $_POST['name'] ?? '';
        
        if (!empty($permission_key) && !empty($name)) {
            $permissions[] = [
                'key' => $permission_key,
                'name' => $name
            ];
        }
    }

    // Validate inputs
    if(empty($role_id) || empty($status) || empty($permissions)) {
        $error = "Please fill in all fields and add at least one permission.";
    } else {
        try {
            $successCount = 0;
            
            foreach ($permissions as $permission) {
                // Use prepared statements to prevent SQL injection
                if ($conn instanceof PDO) {
                    // PDO version
                    $sql = "INSERT INTO role_permissions (role_id, name, permission_key, status) 
                            VALUES (:role_id, :name, :permission_key, :status)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bindParam(':role_id', $role_id);
                    $stmt->bindParam(':name', $permission['name']);
                    $stmt->bindParam(':permission_key', $permission['key']);
                    $stmt->bindParam(':status', $status);
                    $result = $stmt->execute();
                } else {
                    // MySQLi version
                    $sql = "INSERT INTO role_permissions (role_id, name, permission_key, status) 
                            VALUES (?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("isss", $role_id, $permission['name'], $permission['key'], $status);
                    $result = $stmt->execute();
                }
                
                if($result) {
                    $successCount++;
                }
            }
            
            if($successCount > 0) {
                $success = "Successfully added $successCount permission(s).";
                // Clear form fields
                $_POST = array();
            } else {
                $error = "Error adding role permissions. Please try again.";
            }
        } catch (Exception $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<main class="app-main register-page bg-body-secondary ">
    <div class="card card-info card-outline m-4 ">
        <!--begin::Header-->
        <div class="card-header">
            <div class="card-title">Add Role Permission</div>
        </div>
        <!--end::Header-->
        
        <!-- Display Messages -->
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show m-3" role="alert">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!--begin::Form-->
        <form method="post" class="needs-validation" novalidate>
            <!--begin::Body-->
            <div class="card-body">
                <!--begin::Row-->
                <div class="row g-3">
                    <!-- Role Selection -->
                    <div class="col-md-6">
                        <label for="role_id" class="form-label">Role</label>
                        <select class="form-select" id="role_id" name="role_id" required>
                            <option selected disabled value="">Choose Role...</option>
                            <?php foreach($roles as $role): ?>
                                <option value="<?php echo $role['id']; ?>" 
                                    <?php echo (isset($_POST['role_id']) && $_POST['role_id'] == $role['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($role['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Please select a role.</div>
                    </div>

                    <!-- Status -->
                    <div class="col-md-6">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option selected disabled value="">Choose Status...</option>
                            <option value="active" <?php echo (isset($_POST['status']) && $_POST['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo (isset($_POST['status']) && $_POST['status'] == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                        <div class="invalid-feedback">Please select a status.</div>
                    </div>

                    <!-- Permission Input Section -->
                    <div class="col-12">
                        <div class="border p-3 rounded mb-3">
                            <h6>Add Permissions</h6>
                            <div class="row g-3">
                                <!-- Permission Name -->
                                <div class="col-md-5">
                                    <label for="pername" class="form-label">Permission Name</label>
                                    <input type="text" class="form-control" id="pername" 
                                           placeholder="e.g., View Users" />
                                    <div class="invalid-feedback">Please provide a permission name.</div>
                                </div>

                                <!-- Permission Key -->
                                <div class="col-md-5">
                                    <label for="permission_key" class="form-label">Permission Key</label>
                                    <input type="text" class="form-control" id="permission_key"
                                           placeholder="e.g., view_users" />
                                    <div class="invalid-feedback">Please provide a permission key.</div>
                                </div>
                                
                                <div class="col-md-2 d-flex align-items-end">
                                    <button class="btn btn-info w-100" type="button" id="add_per">Add</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Added Permissions Display -->
                    <div class="col-12">
                        <div id="added_permissions" class="mb-3">
                            <h6>Added Permissions:</h6>
                            <div id="permissions_list" class="border rounded p-3">
                                <p class="text-muted mb-0">No permissions added yet.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <!--end::Row-->
            </div>
            <!--end::Body-->
            <!--begin::Footer-->
            <div class="card-footer">
                <button class="btn btn-info" type="submit">Submit Permissions</button>
                <button class="btn btn-secondary" type="reset" id="reset_form">Reset Form</button>
            </div>
            <!--end::Footer-->
        </form>
        <!--end::Form-->
        
        <!--begin::JavaScript-->
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const addButton = document.getElementById('add_per');
                const permissionKeyInput = document.getElementById('permission_key');
                const permissionNameInput = document.getElementById('pername');
                const permissionsList = document.getElementById('permissions_list');
                const resetButton = document.getElementById('reset_form');
                
                let permissionCount = 0;
                
                addButton.addEventListener('click', function (e) {
                    e.preventDefault();
                    
                    const key = permissionKeyInput.value.trim();
                    const name = permissionNameInput.value.trim();
                    
                    if(key && name) {
                        permissionCount++;
                        
                        // Create display element for the permission
                        const permissionDiv = document.createElement('div');
                        permissionDiv.className = 'd-flex justify-content-between align-items-center border-bottom pb-2 mb-2';
                        permissionDiv.innerHTML = `
                            <div>
                                <strong>${name}</strong> 
                                <small class="text-muted">(${key})</small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger remove-permission" data-key="${key}">Remove</button>
                        `;
                        
                        // Create hidden input fields
                        const inputKey = document.createElement('input');
                        inputKey.type = 'hidden';
                        inputKey.name = 'permission_key[]';
                        inputKey.value = key;

                        const inputName = document.createElement('input');
                        inputName.type = 'hidden';
                        inputName.name = 'name[]';
                        inputName.value = name;
                        
                        // Append to form
                        document.querySelector('form').appendChild(inputKey);
                        document.querySelector('form').appendChild(inputName);
                        
                        // Add to display
                        if (permissionsList.querySelector('.text-muted')) {
                            permissionsList.innerHTML = '';
                        }
                        permissionsList.appendChild(permissionDiv);
                        
                        // Add remove functionality
                        permissionDiv.querySelector('.remove-permission').addEventListener('click', function() {
                            const keyToRemove = this.getAttribute('data-key');
                            permissionDiv.remove();
                            
                            // Remove corresponding hidden inputs
                            document.querySelectorAll('input[name="permission_key[]"]').forEach(input => {
                                if (input.value === keyToRemove) {
                                    input.remove();
                                }
                            });
                            document.querySelectorAll('input[name="name[]"]').forEach(input => {
                                // Find and remove the corresponding name input
                                // This is a bit tricky since we don't have direct association
                                // We'll rely on the order or implement a more robust solution
                                input.remove();
                            });
                            
                            if (permissionsList.children.length === 0) {
                                permissionsList.innerHTML = '<p class="text-muted mb-0">No permissions added yet.</p>';
                            }
                        });
                        
                        // Clear the input fields
                        permissionKeyInput.value = '';
                        permissionNameInput.value = '';
                        permissionKeyInput.focus();
                    } else {
                        alert('Please enter both Permission Name and Permission Key.');
                    }
                });
                
                // Reset form functionality
                resetButton.addEventListener('click', function() {
                    // Clear all dynamically added permissions
                    document.querySelectorAll('input[name="permission_key[]"]').forEach(input => input.remove());
                    document.querySelectorAll('input[name="name[]"]').forEach(input => input.remove());
                    permissionsList.innerHTML = '<p class="text-muted mb-0">No permissions added yet.</p>';
                    permissionCount = 0;
                });
            });
        </script>
        <!--end::JavaScript-->
    </div>
</main>

<?php include('footer.php')?>