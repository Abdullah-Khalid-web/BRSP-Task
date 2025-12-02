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

$project_id = $_GET['id'];

if(!$project_id) {
    header('Location: view_projects.php');
    exit();
}

// Fetch existing project data
$sql = "SELECT * FROM consultant_projects WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->execute([$project_id]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

// Check if project exists
if(!$project) {
    header('Location: view_projects.php');
    exit();
}

$project_time = time() - strtotime($project['created_at']);

include('header.php');

// Check if user is admin
if($role != 'admin' && $project_time > 43200) {
    header('Location: access_denied.php');
    exit();
}

$error = '';
$success = '';

// Process form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $project_name = $_POST['project_name'] ?? '';
    $client_name = $_POST['client_name'] ?? '';
    $description = $_POST['description'] ?? '';
    $status = $_POST['status'] ?? 'pending';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? null;
    $budget = $_POST['budget'] ?? 0;

    // Validation
    if(empty($project_name)) {
        $error = 'Project name is required!';
    } elseif(empty($client_name)) {
        $error = 'Client name is required!';
    } elseif(empty($start_date)) {
        $error = 'Start date is required!';
    } elseif(!in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'])) {
        $error = 'Invalid status!';
    } else {
        try {
            // Update project in database - FIXED: Added project_id as the last parameter
            $stmt = $conn->prepare("
                UPDATE consultant_projects SET 
                    project_name = ?, 
                    client_name = ?, 
                    description = ?, 
                    status = ?, 
                    start_date = ?, 
                    end_date = ?, 
                    budget = ? 
                WHERE id = ?
            ");
            
            $result = $stmt->execute([
                $project_name,
                $client_name,
                $description,
                $status,
                $start_date,
                $end_date ?: null,
                $budget ?: null,
                $project_id  // Added this missing parameter
            ]);

            if($result) {
                $success = "Project #{$project_id} updated successfully!";
                
                // Refresh project data after update
                $sql = "SELECT * FROM consultant_projects WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$project_id]);
                $project = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error = 'Failed to update project. Please try again.';
            }

        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}

// Include header after processing to avoid header issues
include('nav.php');
include('sidebar.php');
?>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Update Project</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="view_projects.php">Projects</a></li>
                        <li class="breadcrumb-item active">Update Project</li>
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
                            <h4 class="card-title">Project Information</h4>
                        </div>
                        <div class="card-body">
                            <form id="updateProjectForm" method="POST">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="project_name" class="form-label">Project Name *</label>
                                        <input type="text" class="form-control" id="project_name" name="project_name" 
                                               value="<?php echo htmlspecialchars($project['project_name'] ?? ''); ?>" 
                                               required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="client_name" class="form-label">Client Name *</label>
                                        <input type="text" class="form-control" id="client_name" name="client_name" 
                                               value="<?php echo htmlspecialchars($project['client_name'] ?? ''); ?>"
                                               required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="start_date" class="form-label">Start Date *</label>
                                        <input type="date" class="form-control" id="start_date" name="start_date" 
                                               value="<?php echo htmlspecialchars($project['start_date'] ?? ''); ?>" 
                                               required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="end_date" class="form-label">End Date</label>
                                        <input type="date" class="form-control" id="end_date" name="end_date" 
                                               value="<?php echo htmlspecialchars($project['end_date'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="budget" class="form-label">Budget (₹)</label>
                                        <input type="number" class="form-control" id="budget" name="budget" 
                                               value="<?php echo htmlspecialchars($project['budget'] ?? ''); ?>"
                                               step="0.01" min="0">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="status" class="form-label">Status *</label>
                                        <select class="form-select" id="status" name="status" required>
                                            <option value="pending" <?php echo ($project['status'] ?? '') == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="in_progress" <?php echo ($project['status'] ?? '') == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                            <option value="completed" <?php echo ($project['status'] ?? '') == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="cancelled" <?php echo ($project['status'] ?? '') == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Project Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="4"
                                              placeholder="Describe the project scope, objectives, and deliverables..."><?php echo htmlspecialchars($project['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Update Project
                                    </button>
                                    <a href="view_projects.php" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success): ?>
                                        <a href="view_projects.php" class="btn btn-success">
                                            <i class="bi bi-list-ul"></i> View All Projects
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
    // Form validation
    const form = document.getElementById('updateProjectForm');
    form.addEventListener('submit', function(e) {
        const projectName = document.getElementById('project_name').value.trim();
        const clientName = document.getElementById('client_name').value.trim();
        const startDate = document.getElementById('start_date').value;

        if (!projectName) {
            e.preventDefault();
            alert('Please enter a project name.');
            document.getElementById('project_name').focus();
            return false;
        }

        if (!clientName) {
            e.preventDefault();
            alert('Please enter client name.');
            document.getElementById('client_name').focus();
            return false;
        }

        if (!startDate) {
            e.preventDefault();
            alert('Please select a start date.');
            document.getElementById('start_date').focus();
            return false;
        }

        // Check if end date is before start date
        const endDate = document.getElementById('end_date').value;
        if (endDate && endDate < startDate) {
            e.preventDefault();
            alert('End date cannot be before start date.');
            document.getElementById('end_date').focus();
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

    // Real-time validation for budget
    const budgetField = document.getElementById('budget');
    budgetField.addEventListener('input', function() {
        if (this.value < 0) {
            this.value = 0;
        }
    });
});
</script>

<?php 
include 'footer.php';
?>