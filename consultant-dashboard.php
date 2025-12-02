<main class="app-main">
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Consultant Dashboard</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item active" aria-current="page">Consultant Dashboard</li>
                </ol>
            </div>
        </div>
    </div>
</div>


<div class="app-content">
    <div class="container-fluid">
        <?php 
        if($role != 'viewer'): 
        ?>
        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-title">Quick Actions</h4>
                    </div>
                    <div class="card-body">
                        <div class="d-flex gap-3">
                            <a href="add_project.php" class="btn btn-primary">
                                <i class="bi bi-plus-circle"></i> Add New Project
                            </a>
                            <a href="view_projects.php" class="btn btn-success">
                                <i class="bi bi-list-ul"></i> View All Projects
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php 
        endif; 
        ?>

        <div class="row">
            <!-- Consultant Statistics -->
            <?php
            include('db_connection.php');
            $company_id = $_SESSION['company_id'];
            
            $total_projects = 0;
            $active_projects = 0;
            $completed_projects = 0;
            $pending_projects = 0;
            
            try {
                // Total Projects
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ?");
                $stmt->execute([$company_id]);
                $total_projects = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Active Projects
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'in_progress'");
                $stmt->execute([$company_id]);
                $active_projects = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Completed Projects
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'completed'");
                $stmt->execute([$company_id]);
                $completed_projects = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Pending Projects
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM consultant_projects WHERE company_id = ? AND status = 'pending'");
                $stmt->execute([$company_id]);
                $pending_projects = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                
            } catch(PDOException $e) {
                error_log("Consultant dashboard error: " . $e->getMessage());
            }
            ?>
            
            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-primary">
                    <div class="inner">
                        <h3><?php echo $total_projects; ?></h3>
                        <p>Total Projects</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M21.5 5.5L12 16L2.5 5.5H21.5Z"/>
                    </svg>
                    <a href="view_projects.php" class="small-box-footer link-light">
                        View All <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-success">
                    <div class="inner">
                        <h3><?php echo $completed_projects; ?></h3>
                        <p>Completed Projects</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_projects.php?status=completed" class="small-box-footer link-light">
                        View Completed <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-warning">
                    <div class="inner">
                        <h3><?php echo $active_projects; ?></h3>
                        <p>Active Projects</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 8V12L15 15M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z"/>
                    </svg>
                    <a href="view_projects.php?status=in_progress" class="small-box-footer link-dark">
                        View Active <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <div class="small-box text-bg-info">
                    <div class="inner">
                        <h3><?php echo $pending_projects; ?></h3>
                        <p>Pending Projects</p>
                    </div>
                    <svg class="small-box-icon" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3 8L10.8906 13.2604C11.5624 13.7083 12.4376 13.7083 13.1094 13.2604L21 8M5 19H19C20.1046 19 21 18.1046 21 17V7C21 5.89543 20.1046 5 19 5H5C3.89543 5 3 5.89543 3 7V17C3 18.1046 3.89543 19 5 19Z"/>
                    </svg>
                    <a href="view_projects.php?status=pending" class="small-box-footer link-light">
                        View Pending <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Projects -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="card-title">Recent Projects</h3>
                        <a href="view_projects.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Project Name</th>
                                        <th>Client</th>
                                        <th>Budget</th>
                                        <th>Status</th>
                                        <th>Start Date</th>
                                        <?php if($role != 'viewer'): ?>
                                        <th>Actions</th>
                                        <?php    endif;?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    try {
                                        $stmt = $conn->prepare("SELECT * FROM consultant_projects WHERE company_id = ? ORDER BY created_at DESC LIMIT 5");
                                        $stmt->execute([$company_id]);
                                        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                        
                                        if(count($projects) > 0) {
                                            foreach($projects as $project) {
                                                $status_badge = '';
                                                switch($project['status']) {
                                                    case 'in_progress': $status_badge = 'bg-warning'; break;
                                                    case 'completed': $status_badge = 'bg-success'; break;
                                                    case 'pending': $status_badge = 'bg-info'; break;
                                                    case 'cancelled': $status_badge = 'bg-danger'; break;
                                                    default: $status_badge = 'bg-secondary';
                                                }
                                                echo "<tr>
                                                    <td>{$project['project_name']}</td>
                                                    <td>{$project['client_name']}</td>
                                                    <td>" . number_format($project['budget'], 2) . " PKr</td>
                                                    <td><span class='badge {$status_badge}'>{$project['status']}</span></td>
                                                    <td>{$project['start_date']}</td>
                                                   ";
                                                   if($role != 'viewer'): 
                                                    echo"

                                                    <td>
                                                        <a href='edit_project.php?id={$project['id']}' class='btn btn-sm btn-warning'>Edit</a>
                                                        <a href='delete_project.php?id={$project['id']}' class='btn btn-sm btn-danger' onclick='return confirm(\"Are you sure?\")'>Delete</a>
                                                    </td>
                                                    ";
                                                    endif;
                                                echo"
                                                    </tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='6' class='text-center'>No projects found. <a href='add_project.php'>Add your first project</a></td></tr>";
                                        }
                                    } catch(PDOException $e) {
                                        echo "<tr><td colspan='6' class='text-center'>Error loading data</td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</main>