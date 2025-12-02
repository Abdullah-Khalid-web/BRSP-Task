<?php include('header.php');
if ($role == 'user' || $role == 'admin') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php')?>
<?php include('sidebar.php')?>
<?php

// Database connection
include('db_connection.php');

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    // Get form data
    $name = $_POST['name'] ?? '';
    $company_name = $_POST['company_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $agree_terms = isset($_POST['agree_terms']) ? true : false;

    // Validation
    if(empty($name) || empty($company_name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = 'All fields are required!';
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address!';
    } elseif($password !== $confirm_password) {
        $error = 'Passwords do not match!';
    } elseif(strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long!';
    } elseif(!$agree_terms) {
        $error = 'You must agree to the terms and conditions!';
    } else {
        try {
            // Check if email already exists in companies or users table
            $stmt = $conn->prepare("SELECT id FROM companies WHERE email = ? UNION SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email, $email]);
            
            if($stmt->rowCount() > 0) {
                $error = 'Email already registered!';
            } else {
                // Handle file upload
                $logo_path = null;
                if(isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = '../assets/img/companies/';
                    if(!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $file_extension = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
                    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                    
                    if(in_array(strtolower($file_extension), $allowed_extensions)) {
                        $logo_name = uniqid() . '_' . time() . '.' . $file_extension;
                        $logo_path = $upload_dir . $logo_name;
                        
                        if(move_uploaded_file($_FILES['company_logo']['tmp_name'], $logo_path)) {
                            $logo_path = 'assets/img/companies/' . $logo_name;
                        }
                    }
                }

                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Start transaction
                $conn->beginTransaction();

                // Insert company
                $stmt = $conn->prepare("INSERT INTO companies (name, logo, email, password, status) VALUES (?, ?, ?, ?, 'active')");
                $stmt->execute([$company_name, $logo_path, $email, $hashed_password]);
                $company_id = $conn->lastInsertId();

                // Get the default Admin role
                $stmt = $conn->prepare("SELECT id FROM roles WHERE name = 'Admin'");
                $stmt->execute();
                $role = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // If Admin role doesn't exist, create it
                if(!$role) {
                    $stmt = $conn->prepare("INSERT INTO roles (name, status) VALUES ('Admin', 'active')");
                    $stmt->execute();
                    $role_id = $conn->lastInsertId();
                } else {
                    $role_id = $role['id'];
                }

                // Insert user (company admin)
                $stmt = $conn->prepare("INSERT INTO users (name, email, password, role_id, company_id, status) VALUES (?, ?, ?, ?, ?, 'active')");
                $stmt->execute([$name, $email, $hashed_password, $role_id, $company_id]);

                // Commit transaction
                $conn->commit();

                $success = 'Company added successfully!';
                $_POST = array(); // Clear form
            }
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = 'Registration failed: ' . $e->getMessage();
        } catch(Exception $e) {
            $conn->rollBack();
            $error = 'Registration failed: ' . $e->getMessage();
        }
    }
}
?>

<main class="app-main register-page bg-body-secondary ">
    <div class="card card-info card-outline m-4 ">
        <!--begin::Header-->
        <div class="card-header">
            <div class="card-title">Add Company</div>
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
        <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
            <!--begin::Body-->
            <div class="card-body">
                <!--begin::Row-->
                <div class="row g-3">
                    <!-- Admin Name -->
                    <div class="col-md-6">
                        <label for="name" class="form-label">Admin Name</label>
                        <input type="text" class="form-control" id="name" name="name" 
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide admin name.</div>
                    </div>

                    <!-- Company Name -->
                    <div class="col-md-6">
                        <label for="company_name" class="form-label">Company Name</label>
                        <input type="text" class="form-control" id="company_name" name="company_name" 
                               value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>" required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide company name.</div>
                    </div>

                    <!-- Email -->
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" id="inputGroupPrepend">@</span>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required />
                        </div>
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide a valid email.</div>
                    </div>

                    <!-- Company Logo -->
                    <div class="col-md-6">
                        <label for="company_logo" class="form-label">Company Logo</label>
                        <input type="file" class="form-control" id="company_logo" name="company_logo" 
                               accept=".jpg,.jpeg,.png,.gif" />
                        <div class="form-text">Optional: Upload company logo (JPG, PNG, GIF)</div>
                    </div>

                    <!-- Password -->
                    <div class="col-md-6">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide password.</div>
                    </div>

                    <!-- Confirm Password -->
                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label">Confirm Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please confirm your password.</div>
                    </div>

                    <!-- Terms and Conditions -->
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="agree_terms" name="agree_terms" 
                                   <?php echo (isset($_POST['agree_terms']) && $_POST['agree_terms']) ? 'checked' : ''; ?> required />
                            <label class="form-check-label" for="agree_terms">
                                I agree to the terms and conditions
                            </label>
                            <div class="invalid-feedback">You must agree before submitting.</div>
                        </div>
                    </div>
                </div>
                <!--end::Row-->
            </div>
            <!--end::Body-->
            <!--begin::Footer-->
            <div class="card-footer">
                <button class="btn btn-info" type="submit">Add Company</button>
                <button class="btn btn-secondary" type="reset">Reset</button>
            </div>
            <!--end::Footer-->
        </form>
        <!--end::Form-->
        
        <!--begin::JavaScript-->
        <script>
            // Form validation
            document.addEventListener('DOMContentLoaded', function () {
                const forms = document.querySelectorAll('.needs-validation');
                
                Array.from(forms).forEach(function (form) {
                    form.addEventListener('submit', function (event) {
                        if (!form.checkValidity()) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        
                        // Check password match
                        const password = document.getElementById('password');
                        const confirmPassword = document.getElementById('confirm_password');
                        
                        if (password.value !== confirmPassword.value) {
                            confirmPassword.setCustomValidity('Passwords do not match');
                            event.preventDefault();
                            event.stopPropagation();
                        } else {
                            confirmPassword.setCustomValidity('');
                        }
                        
                        form.classList.add('was-validated');
                    }, false);
                });
                
                // Real-time password match validation
                const password = document.getElementById('password');
                const confirmPassword = document.getElementById('confirm_password');
                
                function validatePassword() {
                    if (password.value !== confirmPassword.value) {
                        confirmPassword.setCustomValidity('Passwords do not match');
                    } else {
                        confirmPassword.setCustomValidity('');
                    confirmPassword.classList.remove('is-invalid');
                        confirmPassword.classList.add('is-valid');
                    }
                }
                
                password.addEventListener('input', validatePassword);
                confirmPassword.addEventListener('input', validatePassword);
            });
        </script>
        <!--end::JavaScript-->
    </div>
</main>

<?php include('footer.php')?>