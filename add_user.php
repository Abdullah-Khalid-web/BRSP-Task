<?php

include('header.php');
if ($role == 'user' || $role == 'viewer') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php');
include('sidebar.php');

// Initialize variables
$error = '';
$success = '';

$user_id = $_SESSION['user_id'] ?? null;
$sql11 = "SELECT * FROM users WHERE id = ?";
$stmt11 = $conn->prepare($sql11);
$stmt11->execute([$user_id]);
$user = $stmt11->fetch(PDO::FETCH_ASSOC);
$company_id = $user['company_id'] ;

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $cpassword = $_POST['cpassword'];
    $role = intval($_POST['role']); // Ensure role is an integer

    // Validate inputs
    if(empty($username) || empty($email) || empty($password) || empty($cpassword) || empty($role)) {
        $error = "All fields are required.";
    } elseif($password !== $cpassword) {
        $error = "Passwords do not match.";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } elseif(strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            // Check if email already exists using PDO prepared statement
            $sql = "SELECT id FROM users WHERE email = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$email]);
            
            if($stmt->rowCount() > 0) {
                $error = "Email already exists.";
            } else {
                // Hash the password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Insert user using PDO prepared statement
                $sql = "INSERT INTO users (name, email, password, role_id, company_id) VALUES (?, ?, ?, ?,?)";
                $stmt = $conn->prepare($sql);
                
                if($stmt->execute([$username, $email, $hashed_password, $role, $company_id])) {
                    $success = "User added successfully.";
                    // Clear form fields
                    $username = $email = $password = $cpassword = $role = '';
                } else {
                    $error = "Error adding user.";
                }
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!--begin::App Main-->
<main class="app-main register-page bg-body-secondary">
    <div class="card card-info card-outline m-4">
        <!--begin::Header-->
        <div class="card-header">
            <div class="card-title">Add user</div>
        </div>
        <!--end::Header-->
        
        <!-- Display messages -->
        <?php if($error): ?>
            <div class="alert alert-danger m-3" role="alert">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if($success): ?>
            <div class="alert alert-success m-3" role="alert">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <!--begin::Form-->
        <form class="needs-validation" method="POST" action="" novalidate>
            <!--begin::Body-->
            <div class="card-body">
                <!--begin::Row-->
                <div class="row g-3">
                    <!--begin::Col-->
                    <div class="col-md-6">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" class="form-control" id="username" name="username" 
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" 
                               required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide a username.</div>
                    </div>
                    <!--end::Col-->
                    
                    <!--begin::Col-->
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" id="inputGroupPrepend">@</span>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                                   required />
                        </div>
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide a valid email.</div>
                    </div>
                    <!--end::Col-->
                    
                    <!--begin::Col-->
                    <div class="col-md-6">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" class="form-control" id="password" name="password" 
                               aria-describedby="passwordHelp" required />
                        <div class="invalid-feedback">Please provide a password.</div>
                        <small id="passwordHelp" class="form-text text-muted">Password must be at least 6 characters long.</small>
                    </div>
                    <!--end::Col-->
                    
                    <!--begin::Col-->
                    <div class="col-md-6">
                        <label for="cpassword" class="form-label">Confirm Password</label>
                        <input type="password" class="form-control" id="cpassword" name="cpassword" required />
                        <div class="invalid-feedback">Please confirm your password.</div>
                    </div>
                    <!--end::Col-->
                    
                    <!--begin::Col-->
                    <div class="col-12">
                        <label for="role" class="form-label">Role</label>
                        <select class="form-select" id="role" name="role" required>
                            <option selected disabled value="">Choose...</option>
                            <?php
                            try {
                                $sql1 = "SELECT * FROM roles";
                                $stmt1 = $conn->query($sql1);
                                $roles = $stmt1->fetchAll();
                                
                                foreach($roles as $row1) {
                                    $selected = (isset($_POST['role']) && $_POST['role'] == $row1['id']) ? 'selected' : '';
                                    // Try different possible column names for role name
                                    $role_name = '';
                                    if(isset($row1['name'])) {
                                        $role_name = $row1['name'];
                                    } elseif(isset($row1['role_name'])) {
                                        $role_name = $row1['role_name'];
                                    } elseif(isset($row1['role'])) {
                                        $role_name = $row1['role'];
                                    } else {
                                        $role_name = "Role " . $row1['id'];
                                    }
                                    if(strtolower($role_name) == 'super admin' || strtolower($role_name) == 'admin') {
                                        continue; // Skip super admin role for non-super admin users
                                    }
                                    echo "<option value='" . intval($row1['id']) . "' $selected>" . htmlspecialchars($role_name) . "</option>";
                                }
                            } catch(PDOException $e) {
                                echo "<option disabled>Error loading roles</option>";
                            }
                            ?>
                        </select>
                        <div class="invalid-feedback">Please select a role.</div>
                    </div>
                    <!--end::Col-->
                </div>
                <!--end::Row-->
            </div>
            <!--end::Body-->
            
            <!--begin::Footer-->
            <div class="card-footer">
                <button class="btn btn-info" type="submit">Submit form</button>
            </div>
            <!--end::Footer-->
        </form>
        <!--end::Form-->
        
        <!--begin::JavaScript-->
        <script>
            // Example starter JavaScript for disabling form submissions if there are invalid fields
            (() => {
                'use strict';

                // Fetch all the forms we want to apply custom Bootstrap validation styles to
                const forms = document.querySelectorAll('.needs-validation');

                // Loop over them and prevent submission
                Array.from(forms).forEach((form) => {
                    form.addEventListener(
                        'submit',
                        (event) => {
                            if (!form.checkValidity()) {
                                event.preventDefault();
                                event.stopPropagation();
                            }

                            form.classList.add('was-validated');
                        },
                        false,
                    );
                });
            })();
        </script>
        <!--end::JavaScript-->
    </div>
</main>
<!--end::App Main-->

<?php include('footer.php'); ?>