<?php
session_start();
include('db_connection.php');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: auth/login.php');
    exit();
}

// Check permissions
if($_SESSION['role_name'] == 'user') {
    header('Location: access_denied.php');
    exit();
}

$error = '';
$success = '';
$form_data = [];
$user_id = $_SESSION['user_id'];
$company_id = $_SESSION['company_id'];

// Process form submission for new document
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Check if it's a new category request
    if(isset($_POST['add_new_category'])) {
        $new_category_name = $_POST['new_category_name'] ?? '';
        
        if(empty($new_category_name)) {
            $error = 'Category name is required!';
        } else {
            try {
                $stmt = $conn->prepare("SELECT * FROM lookup WHERE company_id = ? AND name = ?");
                $stmt->execute([$company_id, $new_category_name]);
                $existing_category = $stmt->fetch(PDO::FETCH_ASSOC);
                if($existing_category) {
                    throw new Exception("Category '{$new_category_name}' already exists!");
                }
                else {
                // Insert new category into lookup table
                $stmt = $conn->prepare("
                    INSERT INTO lookup (company_id, name, status) 
                    VALUES (?, ?, 'active')
                ");
                
                $result = $stmt->execute([
                    $company_id,
                    $new_category_name
                ]);

                if($result) {
                    $success = "Category '{$new_category_name}' added successfully!";
                    // Keep the form data for document submission
                    $form_data = $_POST;
                } else {
                    $error = 'Failed to add category. Please try again.';
                    $form_data = $_POST;
                }
            }

            } catch(PDOException $e) {
                // Check if it's a duplicate entry error
                if($e->getCode() == '23000') {
                    $error = "Category '{$new_category_name}' already exists!";
                } else {
                    $error = 'Database error: ' . $e->getMessage();
                }
                $form_data = $_POST;
            }
        }
    } else {
        // Process document submission
        $doc_name = $_POST['doc_name'] ?? '';
        $doc_category_id = $_POST['doc_category'] ?? '';
        $description = $_POST['description'] ?? '';

        // Validation
        if(empty($doc_name)) {
            $error = 'Document name is required!';
            $form_data = $_POST;
        } elseif(empty($doc_category_id)) {
            $error = 'Document category is required!';
            $form_data = $_POST;
        } elseif(empty($_FILES['doc_file']['name'])) {
            $error = 'File is required!';
            $form_data = $_POST;
        } else {
            try {
                // Get company details
                $stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
                $stmt->execute([$company_id]);
                $company = $stmt->fetch(PDO::FETCH_ASSOC);

                // Get document type
                $stmt = $conn->prepare("SELECT * FROM lookup WHERE id = ?");
                $stmt->execute([$doc_category_id]);
                $doc_type = $stmt->fetch(PDO::FETCH_ASSOC);

                // Create directory structure: storage/company_name/company_type/documents/
                $storage_dir = 'storage/' . $company['name'] . '/' . $company['company_type'] . '/documents/';
                if(!is_dir($storage_dir)) {
                    mkdir($storage_dir, 0777, true);
                }

                // Handle file upload
                $doc_file_name = time() . '_' . basename($_FILES['doc_file']['name']);
                $target_file = $storage_dir . $doc_file_name;
                
                // Validate file upload
                if(!move_uploaded_file($_FILES['doc_file']['tmp_name'], $target_file)) {
                    throw new Exception('Failed to upload file.');
                }
                
                // Insert document into database
                $stmt = $conn->prepare("
                    INSERT INTO documents 
                    (company_id, user_id, doc_name, doc_category_id, description, doc_file, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                
                $result = $stmt->execute([
                    $company_id,
                    $user_id,
                    $doc_name,
                    $doc_category_id,
                    $description,
                    $doc_file_name
                ]);

                if($result) {
                    $doc_id = $conn->lastInsertId();
                    $success = "Document #{$doc_id} created successfully!";
                    
                    // Clear form data on success
                    $form_data = [];
                } else {
                    $error = 'Failed to create document. Please try again.';
                    $form_data = $_POST;
                }

            } catch(PDOException $e) {
                $error = 'Database error: ' . $e->getMessage();
                $form_data = $_POST;
            } catch(Exception $e) {
                $error = 'File upload error: ' . $e->getMessage();
                $form_data = $_POST;
            }
        }
    }
}

// Get categories for dropdown
$categories = [];
try {
    $stmt = $conn->prepare("SELECT * FROM lookup WHERE company_id = ? ORDER BY name");
    $stmt->execute([$company_id]);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error loading categories: ' . $e->getMessage();
}

// Include header after processing to avoid header issues
include('header.php');
include('nav.php');
include('sidebar.php');
?>

<style>
/* Change Select2 search box to white */
.select2-search--dropdown {
    background: white !important;
}

.select2-search__field {
    background: white !important;
    color: #000 !important;
    border: 1px solid #dee2e6 !important;
}

/* Optional: Style the dropdown container */
.select2-container--default .select2-results__option--highlighted[aria-selected] {
    background-color: #007bff !important;
    color: white !important;
}

.select2-container--default .select2-selection--single {
    background-color: white !important;
    border: 1px solid #ced4da !important;
}
</style>
<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Add New Document</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="view_documents.php">Documents</a></li>
                        <li class="breadcrumb-item active">Add Document</li>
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
                    <!-- Add New Category Card -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title">Add New Category</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="row g-3 align-items-end">
                                <div class="col-md-8">
                                    <label for="new_category_name" class="form-label">New Category Name</label>
                                    <input type="text" class="form-control" id="new_category_name" name="new_category_name" 
                                           value="<?php echo htmlspecialchars($_POST['new_category_name'] ?? ''); ?>" 
                                           placeholder="Enter new category name" required>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" name="add_new_category" value="1" class="btn btn-outline-primary w-100">
                                        <i class="bi bi-plus-circle"></i> Add Category
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Add Document Card -->
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Add Document</h4>
                        </div>
                        <div class="card-body">
                            <form id="addDocForm" method="POST" enctype="multipart/form-data">
                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_name" class="form-label">Document Name *</label>
                                        <input type="text" class="form-control" id="doc_name" name="doc_name" 
                                        value="<?php echo htmlspecialchars($form_data['doc_name'] ?? ''); ?>" 
                                        required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_category" class="form-label">Document Category *</label>
                                        <select class="form-control js-example-basic-single" id="doc_category" name="doc_category" required>
                                            <option value="">Select Category</option>
                                            <?php foreach($categories as $category): ?>
                                                <option value="<?php echo $category['id']; ?>" 
                                                    <?php echo ($form_data['doc_category'] ?? '') == $category['id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($category['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_file" class="form-label">Document File *</label>
                                        <input type="file" class="form-control" id="doc_file" name="doc_file" 
                                        required>
                                        <div class="form-text">Upload the document (PDF, Word, etc.)</div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Document Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="4"
                                              placeholder="Describe the document purpose, terms, and conditions..."><?php echo htmlspecialchars($form_data['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Create Document
                                    </button>
                                    <a href="view_documents.php" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success && !isset($_POST['add_new_category'])): ?>
                                        <a href="view_documents.php" class="btn btn-success">
                                            <i class="bi bi-list-ul"></i> View All Documents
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

<!-- Modal for Quick Category Add -->
<div class="modal fade" id="quickCategoryModal" tabindex="-1" aria-labelledby="quickCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="quickCategoryModalLabel">Add Quick Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="quickCategoryForm">
                    <div class="mb-3">
                        <label for="quick_category_name" class="form-label">Category Name</label>
                        <input type="text" class="form-control" id="quick_category_name" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveQuickCategory">Save Category</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('addDocForm');
    const docCategorySelect = document.getElementById('doc_category');
    
    form.addEventListener('submit', function(e) {
        const docName = document.getElementById('doc_name').value.trim();
        const docCategory = docCategorySelect.value;
        const docFile = document.getElementById('doc_file').value;

        if (!docName) {
            e.preventDefault();
            alert('Please enter document name.');
            document.getElementById('doc_name').focus();
            return false;
        }

        if (!docCategory) {
            e.preventDefault();
            alert('Please select a document category.');
            docCategorySelect.focus();
            return false;
        }

        if (!docFile) {
            e.preventDefault();
            alert('Please select a file to upload.');
            document.getElementById('doc_file').focus();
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
});


// In your Javascript (external .js resource or <script> tag)
$(document).ready(function() {
    $('.js-example-basic-single').select2();
});
</script>

<?php 
include 'footer.php';
?>