<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: auth/login.php');
    exit();
}

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

try {
    $user_id = $_SESSION['user_id'];
    $company_id = $_SESSION['company_id'];
    
    // Get user and company info
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
    $stmt->execute([$user['company_id']]);
    $company = $stmt->fetch(PDO::FETCH_ASSOC);
    $company_type = $company['company_type'] ?? '';
    
    // Different query based on user role - CORRECTED to use documents table
    if($_SESSION['role_name'] == 'admin') {
        $query = "SELECT d.*, u.name as user_name, c.name as company_name, l.name as category_name 
                  FROM documents d 
                  LEFT JOIN users u ON d.user_id = u.id 
                  LEFT JOIN companies c ON d.company_id = c.id 
                  LEFT JOIN lookup l ON d.doc_category_id = l.id 
                  WHERE d.company_id = ? 
                  ORDER BY d.created_at DESC";
        $params = [$company_id];
    } else {
        $query = "SELECT d.*, u.name as user_name, c.name as company_name, l.name as category_name 
                  FROM documents d 
                  LEFT JOIN users u ON d.user_id = u.id 
                  LEFT JOIN companies c ON d.company_id = c.id 
                  LEFT JOIN lookup l ON d.doc_category_id = l.id 
                  WHERE d.company_id = ? AND d.user_id = ? 
                  ORDER BY d.created_at DESC";
        $params = [$company_id, $user_id];
    }
    
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error loading documents: " . $e->getMessage();
    $docs = [];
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
                    <h3 class="mb-0">Manage Documents</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Documents</li>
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
                                    <a href="add_doc.php" class="btn btn-primary">
                                        <i class="bi bi-plus-circle"></i> Add New Document
                                    </a>
                                    <a href="view_doc.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-clockwise"></i> Refresh
                                    </a>
                                </div>
                                <div class="text-muted">
                                    Total Documents: <?php echo count($docs); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Documents Table -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Document List</h4>
                        </div>
                        <div class="card-body">
                            <?php if(count($docs) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Document Name</th>
                                                <th>User Name</th>
                                                <th>Category</th>
                                                <th>Description</th>
                                                <th>File</th>
                                                <th>Created Date</th>
                                                <!-- <th>Actions</th> -->
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($docs as $index => $doc): ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($doc['doc_name']); ?></strong>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($doc['user_name']); ?></td>
                                                    <td>
                                                        <?php if($doc['category_name']): ?>
                                                            <span class="badge bg-primary"><?php echo htmlspecialchars($doc['category_name']); ?></span>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if($doc['description']): ?>
                                                            <?php echo substr(htmlspecialchars($doc['description']), 0, 50); ?>
                                                            <?php if(strlen($doc['description']) > 50): ?>...<?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if($doc['doc_file']): ?>
                                                            <?php
                                                            // Build the correct file path - MATCHING UPLOAD STRUCTURE
                                                            $company_name_safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $company['name']);
                                                            $company_type_safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $company['company_type']);
                                                            $category_name_safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $doc['category_name'] ?? 'general');
                                                            
                                                            $file_path = 'storage/' . $company_name_safe . '/' . $company_type_safe . '/' . $category_name_safe . '/' . $doc['doc_file'];
                                                            
                                                            // Check if file actually exists
                                                            $file_exists = file_exists($file_path);
                                                            ?>
                                                            
                                                            <?php if($file_exists): ?>
                                                                <a href="<?php echo htmlspecialchars($file_path); ?>" 
                                                                target="_blank" 
                                                                class="btn btn-sm btn-outline-primary">
                                                                    <i class="bi bi-download"></i> Download
                                                                </a>
                                                            <?php else: ?>
                                                                <span class="text-danger" title="File not found: <?php echo htmlspecialchars($file_path); ?>">
                                                                    <i class="bi bi-exclamation-triangle"></i> File Missing
                                                                </span>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">No file</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo date('M j, Y', strtotime($doc['created_at'])); ?>
                                                    </td>
                                                    <!-- <td>
                                                        <div class="btn-group">
                                                            <a href="<?php echo htmlspecialchars($file_path ?? '#'); ?>" 
                                                               target="_blank" 
                                                               class="btn btn-sm btn-outline-info" 
                                                               <?php if(!$doc['doc_file']): ?>disabled<?php endif; ?>>
                                                                <i class="bi bi-eye"></i> View
                                                            </a>
                                                            <?php if($_SESSION['role_name'] == 'admin' || $doc['user_id'] == $user_id): ?>
                                                                <a href="edit_doc.php?id=<?php echo $doc['id']; ?>" 
                                                                   class="btn btn-sm btn-outline-warning">
                                                                    <i class="bi bi-pencil"></i> Edit
                                                                </a>
                                                                <a href="delete_doc.php?id=<?php echo $doc['id']; ?>" 
                                                                   class="btn btn-sm btn-outline-danger" 
                                                                   onclick="return confirmDelete()">
                                                                    <i class="bi bi-trash"></i> Delete
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td> -->
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Summary -->
                                <div class="mt-3">
                                    <small class="text-muted">
                                        Showing <?php echo count($docs); ?> document(s)
                                        <?php if($_SESSION['role_name'] != 'admin'): ?> • Your documents only<?php endif; ?>
                                    </small>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="mb-3">
                                        <i class="bi bi-file-earmark display-1 text-muted"></i>
                                    </div>
                                    <h4 class="text-muted">No Documents Found</h4>
                                    <p class="text-muted">
                                        You haven't added any documents yet. <a href="add_doc.php">Add your first document</a> to get started.
                                    </p>
                                    <a href="add_doc.php" class="btn btn-primary mt-3">
                                        <i class="bi bi-plus-circle"></i> Add New Document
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
});

function confirmDelete() {
    return confirm('Are you sure you want to delete this document? This action cannot be undone.');
}
</script>

<?php 
include('footer.php');
?>