<?php

session_start();

// Database connection
include('../db_connection.php');

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    // Get form data
    $name = $_POST['name'] ?? '';
    $company_name = $_POST['company_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $type = $_POST['type'] ?? '';
    $address = $_POST['address'] ?? '';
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
            // Check if email already exists in both companies and users table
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
                    $file_size = $_FILES['company_logo']['size'];
                    $max_file_size = 2 * 1024 * 1024; // 2MB
                    
                    if(!in_array(strtolower($file_extension), $allowed_extensions)) {
                        $error = 'Only JPG, JPEG, PNG, and GIF files are allowed.';
                    } elseif($file_size > $max_file_size) {
                        $error = 'File size must be less than 2MB.';
                    } else {
                        $logo_name = uniqid() . '_' . time() . '.' . $file_extension;
                        $logo_path = $upload_dir . $logo_name;
                        
                        if(move_uploaded_file($_FILES['company_logo']['tmp_name'], $logo_path)) {
                            // Store relative path from root for database
                            $logo_path = 'assets/img/companies/' . $logo_name;
                        } else {
                            $error = 'Failed to upload logo. Please try again.';
                        }
                    }
                }

                // If there was a file upload error, stop processing
                if($error) {
                    throw new Exception($error);
                }

                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Start transaction
                $conn->beginTransaction();

                // CORRECTED: Fixed the SQL syntax - added missing commas
                $stmt = $conn->prepare("INSERT INTO companies (name, logo, email, company_type, company_address, password, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                $stmt->execute([$company_name, $logo_path, $email, $type, $address, $hashed_password]);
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

                $success = 'Registration successful! You can now login.';
                $_POST = array(); // Clear form
            }
        } catch(PDOException $e) {
            $conn->rollBack();
            $error = 'Registration failed: ' . $e->getMessage();
        } catch(Exception $e) {
            $conn->rollBack();
            $error = $e->getMessage();
        }
    }
}

?>
<!doctype html>
<html lang="en">
<!--begin::Head-->
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Register Page</title>

  <!--begin::Accessibility Meta Tags-->
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
  <meta name="color-scheme" content="light dark" />
  <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)" />
  <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)" />
  <!--end::Accessibility Meta Tags-->

  <!--begin::Primary Meta Tags-->
  <meta name="title" content="AdminLTE 4 | Register Page" />
  <meta name="author" content="ColorlibHQ" />
  <meta name="description"
    content="AdminLTE is a Free Bootstrap 5 Admin Dashboard, 30 example pages using Vanilla JS. Fully accessible with WCAG 2.1 AA compliance." />
  <meta name="keywords"
    content="bootstrap 5, bootstrap, bootstrap 5 admin dashboard, bootstrap 5 dashboard, bootstrap 5 charts, bootstrap 5 calendar, bootstrap 5 datepicker, bootstrap 5 tables, bootstrap 5 datatable, vanilla js datatable, colorlibhq, colorlibhq dashboard, colorlibhq admin dashboard, accessible admin panel, WCAG compliant" />
  <!--end::Primary Meta Tags-->

  <!--begin::Accessibility Features-->
  <!-- Skip links will be dynamically added by accessibility.js -->
  <meta name="supported-color-schemes" content="light dark" />
  <link rel="preload" href="../css/adminlte.css" as="style" />
  <!--end::Accessibility Features-->

  <!--begin::Fonts-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
    integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" media="print"
    onload="this.media='all'" />
  <!--end::Fonts-->

  <!--begin::Third Party Plugin(OverlayScrollbars)-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/styles/overlayscrollbars.min.css"
    crossorigin="anonymous" />
  <!--end::Third Party Plugin(OverlayScrollbars)-->

  <!--begin::Third Party Plugin(Bootstrap Icons)-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
    crossorigin="anonymous" />
  <!--end::Third Party Plugin(Bootstrap Icons)-->

  <!--begin::Required Plugin(AdminLTE)-->
  <link rel="stylesheet" href="../css/adminlte.css" />
  <!--end::Required Plugin(AdminLTE)-->

  <style>
    .alert {
      border-radius: 0.375rem;
    }
    .register-page {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .register-box {
      width: 400px;
    }
    .form-control:focus {
      border-color: #007bff;
      box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
    }
    .file-input-wrapper {
      position: relative;
      overflow: hidden;
      display: inline-block;
      width: 100%;
    }
    .file-input-wrapper input[type=file] {
      position: absolute;
      left: 0;
      top: 0;
      opacity: 0;
      width: 100%;
      height: 100%;
      cursor: pointer;
    }
    .file-input-label {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.375rem 0.75rem;
      background-color: #fff;
      border: 1px solid #dee2e6;
      border-radius: 0.375rem;
      cursor: pointer;
    }
    .preview-container {
      margin-top: 10px;
      text-align: center;
    }
    .preview-image {
      max-width: 100px;
      max-height: 100px;
      border-radius: 5px;
      border: 1px solid #dee2e6;
    }
  </style>
</head>
<!--end::Head-->
<!--begin::Body-->

<body class="register-page bg-body-secondary">
  <div class="register-box">
    <div class="register-logo">
      <a href="#"><b>BRSP</b> System</a>
    </div>
    <!-- /.register-logo -->
    <div class="card">
      <div class="card-body register-card-body">
        <p class="register-box-msg">Register a new company</p>

        <?php if($error): ?>
          <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <?php if($success): ?>
          <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <form action="" method="post" enctype="multipart/form-data" id="registerForm">
          <div class="input-group mb-3">
            <input type="text" class="form-control" name="name" placeholder="Your Full Name" 
                   value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required />
            <div class="input-group-text">
              <span class="bi bi-person"></span>
            </div>
          </div>
          <div class="input-group mb-3">
            <input type="text" class="form-control" name="company_name" placeholder="Company Name" 
                   value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>" required />
            <div class="input-group-text">
              <span class="bi bi-building"></span>
            </div>
          </div>
          
          <!-- Improved File Upload -->
          <div class="mb-3">
            <label class="form-label">Company Logo (Optional)</label>
            <div class="file-input-wrapper">
              <div class="file-input-label">
                <span id="fileLabel">Choose logo file...</span>
                <span class="bi bi-upload"></span>
              </div>
              <input type="file" class="form-control" name="company_logo" id="companyLogo" 
                     accept=".jpg,.jpeg,.png,.gif" />
            </div>
            <small class="text-muted">Max file size: 2MB. Allowed formats: JPG, PNG, GIF</small>
            <div class="preview-container" id="previewContainer" style="display: none;">
              <img src="" alt="Preview" class="preview-image" id="previewImage">
              <div><small id="fileName"></small></div>
            </div>
          </div>
          
          <div class="input-group mb-3">
            <input type="email" class="form-control" name="email" placeholder="Email" 
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required />
            <div class="input-group-text">
              <span class="bi bi-envelope"></span>
            </div>
          </div>
          
          <div class="input-group mb-3">
              <select class="form-select" id="type" name="type" required>
                <option value="" disabled selected>Select Company Type</option>
                <option value="consultant">Consultant</option>
                <option value="tendor">Tendor</option>
                <option value="pos">POS</option>
              </select>
          </div>
          
          <div class="input-group mb-3">
            <input type="address" class="form-control" name="address" placeholder="Company address" 
                   value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>" required />
            <div class="input-group-text">
              <span class="bi bi-shop"></span>
            </div>
          </div>
          <div class="input-group mb-3">
            <input type="password" class="form-control" name="password" id="password" placeholder="Password" required />
            <div class="input-group-text">
              <span class="bi bi-lock-fill"></span>
            </div>
          </div>
          <div class="input-group mb-3">
            <input type="password" class="form-control" name="confirm_password" id="confirm_password" placeholder="Confirm Password" required />
            <div class="input-group-text">
              <span class="bi bi-lock-fill"></span>
            </div>
            <div class="invalid-feedback" id="passwordError">Passwords do not match</div>
          </div>
          
          <!--begin::Row-->
          <div class="row">
            <div class="col-12">
              <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="agree_terms" id="agree_terms" 
                       <?php echo isset($_POST['agree_terms']) ? 'checked' : ''; ?> required />
                <label class="form-check-label" for="agree_terms">
                  I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">terms and conditions</a>
                </label>
                <div class="invalid-feedback">You must agree to the terms and conditions.</div>
              </div>
            </div>
            <!-- /.col -->
            <div class="col-12">
              <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary">Register Company</button>
              </div>
            </div>
            <!-- /.col -->
          </div>
          <!--end::Row-->
        </form>
  
        <p class="mb-0 mt-3 text-center">
          <a href="login.php" class="text-center">I already have a membership</a>
        </p>
      </div>
      <!-- /.register-card-body -->
    </div>
  </div>
  <!-- /.register-box -->

  <!-- Terms and Conditions Modal -->
  <div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="termsModalLabel">Terms and Conditions</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <h6>1. Acceptance of Terms</h6>
          <p>By registering for an account, you agree to be bound by these terms and conditions.</p>
          
          <h6>2. User Responsibilities</h6>
          <p>You are responsible for maintaining the confidentiality of your account and password.</p>
          
          <h6>3. Data Privacy</h6>
          <p>We respect your privacy and will protect your personal information in accordance with our privacy policy.</p>
          
          <h6>4. Service Usage</h6>
          <p>You agree to use the service only for lawful purposes and in a way that does not infringe the rights of others.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!--begin::Third Party Plugin(OverlayScrollbars)-->
  <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/browser/overlayscrollbars.browser.es6.min.js"
    crossorigin="anonymous"></script>
  <!--end::Third Party Plugin(OverlayScrollbars)-->
  
  <!--begin::Required Plugin(popperjs for Bootstrap 5)-->
  <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
    crossorigin="anonymous"></script>
  <!--end::Required Plugin(popperjs for Bootstrap 5)-->
  
  <!--begin::Required Plugin(Bootstrap 5)-->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
  <!--end::Required Plugin(Bootstrap 5)-->
  
  <!--begin::Required Plugin(AdminLTE)-->
  <script src="../js/adminlte.js"></script>
  <!--end::Required Plugin(AdminLTE)-->
  
  <!--begin::OverlayScrollbars Configure-->
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      // File input preview
      const fileInput = document.getElementById('companyLogo');
      const fileLabel = document.getElementById('fileLabel');
      const previewContainer = document.getElementById('previewContainer');
      const previewImage = document.getElementById('previewImage');
      const fileName = document.getElementById('fileName');
      
      if(fileInput) {
        fileInput.addEventListener('change', function(e) {
          const file = e.target.files[0];
          if(file) {
            fileLabel.textContent = file.name;
            fileName.textContent = file.name;
            
            // Show preview for image files
            if(file.type.startsWith('image/')) {
              const reader = new FileReader();
              reader.onload = function(e) {
                previewImage.src = e.target.result;
                previewContainer.style.display = 'block';
              }
              reader.readAsDataURL(file);
            } else {
              previewContainer.style.display = 'none';
            }
          } else {
            fileLabel.textContent = 'Choose logo file...';
            previewContainer.style.display = 'none';
          }
        });
      }

      // Password match validation
      const password = document.getElementById('password');
      const confirmPassword = document.getElementById('confirm_password');
      const passwordError = document.getElementById('passwordError');
      const form = document.getElementById('registerForm');

      function validatePassword() {
        if(password.value !== confirmPassword.value) {
          confirmPassword.classList.add('is-invalid');
          passwordError.style.display = 'block';
          return false;
        } else {
          confirmPassword.classList.remove('is-invalid');
          passwordError.style.display = 'none';
          return true;
        }
      }

      password.addEventListener('input', validatePassword);
      confirmPassword.addEventListener('input', validatePassword);

      form.addEventListener('submit', function(e) {
        if(!validatePassword()) {
          e.preventDefault();
          e.stopPropagation();
        }
        
        // Basic form validation
        if(!form.checkValidity()) {
          e.preventDefault();
          e.stopPropagation();
        }
        
        form.classList.add('was-validated');
      });
    });
  </script>
  <!--end::OverlayScrollbars Configure-->
</body>
<!--end::Body-->
</html>