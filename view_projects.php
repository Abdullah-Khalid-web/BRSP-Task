<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: auth/login.php');
    exit();
}

// Process actions (delete, etc.)
$success = '';
$error = '';

// Handle delete action
if(isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    $company_id = $_SESSION['company_id'];
    
    try {
        // Verify the project belongs to the company
        $stmt = $conn->prepare("SELECT id FROM consultant_projects WHERE id = ? AND company_id = ?");
        $stmt->execute([$delete_id, $company_id]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($project) {
            $stmt = $conn->prepare("DELETE FROM consultant_projects WHERE id = ?");
            $stmt->execute([$delete_id]);
            $success = "Project deleted successfully!";
        } else {
            $error = "Project not found or access denied!";
        }
    } catch(PDOException $e) {
        $error = "Error deleting project: " . $e->getMessage();
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$search_term = $_GET['search'] ?? '';

// Build query with filters
$query = "SELECT * FROM consultant_projects WHERE company_id = ?";
$params = [$_SESSION['company_id']];

if ($status_filter) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

if ($search_term) {
    $query .= " AND (project_name LIKE ? OR client_name LIKE ? OR description LIKE ?)";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
    $params[] = "%$search_term%";
}

$query .= " ORDER BY created_at DESC";

try {
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error loading projects: " . $e->getMessage();
    $projects = [];
}

// Get statistics
try {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM consultant_projects WHERE company_id = ?");
    $stmt->execute([$_SESSION['company_id']]);
    $total_projects = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'pending'");
    $stmt->execute([$_SESSION['company_id']]);
    $pending_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'in_progress'");
    $stmt->execute([$_SESSION['company_id']]);
    $progress_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'completed'");
    $stmt->execute([$_SESSION['company_id']]);
    $completed_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Calculate total budget
    $stmt = $conn->prepare("SELECT COALESCE(SUM(budget), 0) as total_budget FROM consultant_projects WHERE company_id = ?");
    $stmt->execute([$_SESSION['company_id']]);
    $total_budget = $stmt->fetch(PDO::FETCH_ASSOC)['total_budget'];
} catch(PDOException $e) {
    $total_projects = $pending_count = $progress_count = $completed_count = $total_budget = 0;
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
                    <h3 class="mb-0">Manage Projects</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Projects</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <!-- Success Message -->
            <?php if($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Error Message -->
            <?php if($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Quick Actions -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex gap-3">
                                    <a href="add_project.php" class="btn btn-primary">
                                        <i class="bi bi-plus-circle"></i> Add New Project
                                    </a>
                                    <a href="view_projects.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-clockwise"></i> Refresh
                                    </a>
                                </div>
                                <div class="d-flex gap-2">
                                    <span class="badge bg-primary">Total: <?php echo $total_projects; ?></span>
                                    <span class="badge bg-info">Pending: <?php echo $pending_count; ?></span>
                                    <span class="badge bg-warning">In Progress: <?php echo $progress_count; ?></span>
                                    <span class="badge bg-success">Completed: <?php echo $completed_count; ?></span>
                                    <span class="badge bg-secondary">Budget: ₹<?php echo number_format($total_budget, 2); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Filters</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-6">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status" onchange="this.form.submit()">
                                        <option value="">All Status</option>
                                        <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="in_progress" <?php echo $status_filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                        <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="search" class="form-label">Search</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" id="search" name="search" 
                                               value="<?php echo htmlspecialchars($search_term); ?>" 
                                               placeholder="Search projects, clients...">
                                        <button class="btn btn-outline-secondary" type="submit">
                                            <i class="bi bi-search"></i>
                                        </button>
                                        <?php if($search_term): ?>
                                            <a href="view_projects.php" class="btn btn-outline-danger">
                                                <i class="bi bi-x"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Projects Table -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Project List</h4>
                        </div>
                        <div class="card-body">
                            <?php if(count($projects) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Project Name</th>
                                                <th>Client</th>
                                                <th>Budget</th>
                                                <th>Status</th>
                                                <th>Start Date</th>
                                                <th>End Date</th>
                                                <th>Progress</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($projects as $index => $project): 
                                                $status_badge = '';
                                                switch($project['status']) {
                                                    case 'in_progress': $status_badge = 'bg-warning'; break;
                                                    case 'completed': $status_badge = 'bg-success'; break;
                                                    case 'pending': $status_badge = 'bg-info'; break;
                                                    case 'cancelled': $status_badge = 'bg-danger'; break;
                                                    default: $status_badge = 'bg-secondary';
                                                }

                                                // Calculate progress based on dates
                                                $progress = 0;
                                                $today = new DateTime();
                                                $start_date = new DateTime($project['start_date']);
                                                $end_date = $project['end_date'] ? new DateTime($project['end_date']) : null;
                                                
                                                if ($project['status'] == 'completed') {
                                                    $progress = 100;
                                                } elseif ($project['status'] == 'in_progress' && $end_date) {
                                                    $total_days = $start_date->diff($end_date)->days;
                                                    $days_passed = $start_date->diff($today)->days;
                                                    $progress = min(100, max(0, ($days_passed / $total_days) * 100));
                                                }
                                            ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($project['project_name']); ?></strong>
                                                        <?php if($project['description']): ?>
                                                            <br><small class="text-muted"><?php echo substr(htmlspecialchars($project['description']), 0, 50); ?>...</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($project['client_name']); ?></td>
                                                    <td>
                                                        <?php if($project['budget']): ?>
                                                            ₹<?php echo number_format($project['budget'], 2); ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?php echo $status_badge; ?>">
                                                            <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php echo date('M j, Y', strtotime($project['start_date'])); ?>
                                                    </td>
                                                    <td>
                                                        <?php if($project['end_date']): ?>
                                                            <?php echo date('M j, Y', strtotime($project['end_date'])); ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if($project['status'] == 'in_progress'): ?>
                                                            <div class="progress" style="height: 20px;">
                                                                <div class="progress-bar bg-warning" role="progressbar" 
                                                                     style="width: <?php echo $progress; ?>%" 
                                                                     aria-valuenow="<?php echo $progress; ?>" 
                                                                     aria-valuemin="0" aria-valuemax="100">
                                                                    <?php echo round($progress); ?>%
                                                                </div>
                                                            </div>
                                                        <?php elseif($project['status'] == 'completed'): ?>
                                                            <span class="badge bg-success">100% Complete</span>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="btn-group btn-group-sm">
                                                            <a href="edit_project.php?id=<?php echo $project['id']; ?>" 
                                                               class="btn btn-warning" title="Edit">
                                                                <i class="bi bi-pencil"></i>
                                                            </a>
                                                            <a href="view_projects.php?delete_id=<?php echo $project['id']; ?>" 
                                                               class="btn btn-danger" 
                                                               onclick="return confirmDelete()"
                                                               title="Delete">
                                                                <i class="bi bi-trash"></i>
                                                            </a>
                                                            <?php if($project['status'] == 'pending'): ?>
                                                                <a href="update_project_status.php?id=<?php echo $project['id']; ?>&status=in_progress" 
                                                                   class="btn btn-success" 
                                                                   onclick="return confirm('Start this project?')"
                                                                   title="Start Project">
                                                                    <i class="bi bi-play-circle"></i>
                                                                </a>
                                                            <?php elseif($project['status'] == 'in_progress'): ?>
                                                                <a href="update_project_status.php?id=<?php echo $project['id']; ?>&status=completed" 
                                                                   class="btn btn-primary" 
                                                                   onclick="return confirm('Mark this project as completed?')"
                                                                   title="Complete Project">
                                                                    <i class="bi bi-check-circle"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Summary -->
                                <div class="mt-3">
                                    <small class="text-muted">
                                        Showing <?php echo count($projects); ?> project(s)
                                        <?php if($status_filter): ?> • Status: <?php echo ucfirst(str_replace('_', ' ', $status_filter)); ?><?php endif; ?>
                                        <?php if($search_term): ?> • Search: "<?php echo htmlspecialchars($search_term); ?>"<?php endif; ?>
                                    </small>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="mb-3">
                                        <i class="bi bi-folder display-1 text-muted"></i>
                                    </div>
                                    <h4 class="text-muted">No Projects Found</h4>
                                    <p class="text-muted">
                                        <?php if($status_filter || $search_term): ?>
                                            No projects match your current filters. <a href="view_projects.php">Clear filters</a> to see all projects.
                                        <?php else: ?>
                                            You haven't added any projects yet. <a href="add_project.php">Add your first project</a> to get started.
                                        <?php endif; ?>
                                    </p>
                                    <a href="add_project.php" class="btn btn-primary mt-3">
                                        <i class="bi bi-plus-circle"></i> Add New Project
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide success message after 5 seconds
    const successAlert = document.querySelector('.alert-success');
    if (successAlert) {
        setTimeout(() => {
            successAlert.classList.remove('show');
            setTimeout(() => successAlert.remove(), 150);
        }, 5000);
    }

    // Quick search functionality
    const searchInput = document.getElementById('search');
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                if (this.value.length >= 3 || this.value.length === 0) {
                    this.form.submit();
                }
            }, 500);
        });
    }
});

function confirmDelete() {
    return confirm('Are you sure you want to delete this project? This action cannot be undone.');
}
</script>

<?php 
INCLUDE('footer.php');
?>