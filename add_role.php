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

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $name = $_POST['name'];
    $role_des = $_POST['role_des'];

    // Validate inputs
    if(empty($name) || empty($role_des)) {
        $error = "Please fill in all fields.";
    } else {
        // Use prepared statements to prevent SQL injection
        try {
            // Check if using PDO or MySQLi
            if ($conn instanceof PDO) {
                // PDO version - corrected column names
                $sql = "INSERT INTO roles (name, role_des) VALUES (:name, :role_des)";
                $stmt = $conn->prepare($sql);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':role_des', $role_des);
                $result = $stmt->execute();
            } else {
                // MySQLi version
                $sql = "INSERT INTO roles (name, role_des) VALUES (?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ss", $name, $role_des);
                $result = $stmt->execute();
            }

            if($result) {
                $success = "Role added successfully.";
                // Clear form fields
                $_POST = array();
            } else {
                $error = "Error adding role. Please try again.";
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
            <div class="card-title">Add Role</div>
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
        <form method="post" novalidate>
            <!--begin::Body-->
            <div class="card-body">
                <!--begin::Row-->
                <div class="row g-3">
                    <!--begin::Col-->
                    <div class="col-12">
                        <label for="name" class="form-label">Role name</label>
                        <input type="text" class="form-control" id="name" name="name" 
                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" 
                               required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide a role name.</div>
                    </div>

                    <div class="col-12">
                        <label for="role_des" class="form-label">Role description</label>
                        <input type="text" class="form-control" id="role_des" name="role_des"
                               value="<?php echo isset($_POST['role_des']) ? htmlspecialchars($_POST['role_des']) : ''; ?>"
                               required />
                        <div class="valid-feedback">Looks good!</div>
                        <div class="invalid-feedback">Please provide a role description.</div>
                    </div>
                    <!--end::Col-->
                </div>
                <!--end::Row-->
            </div>
            <!--end::Body-->
            <!--begin::Footer-->
            <div class="card-footer">
                <button class="btn btn-info" type="submit">Submit form</button>
                <button class="btn btn-secondary" type="reset">Reset</button>
            </div>
            <!--end::Footer-->
        </form>
        <!--end-->
    </div>
</main>

<?php include('footer.php')?>