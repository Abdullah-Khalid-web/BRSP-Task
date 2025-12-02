<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select2 Tags Example</title>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        body {
            padding: 20px;
            background-color: #f8f9fa;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
            text-align: center;
        }
        .instructions {
            background-color: #e9ecef;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .fixed-code {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Select2 Tags Example</h1>
        
        <div class="instructions">
            <p><strong>Instructions:</strong> Select from the predefined options or type a new value and press Enter to add it as a tag.</p>
        </div>
        
        <h3>Fixed Dropdown:</h3>
        <div class="row">
            <div class="mb-3">
                <select class="form-control js-example-tags">
                    <option selected="selected">orange</option>
                    <option>white</option>
                    <option>purple</option>
                </select>
                <script>
                    $(document).ready(function() {
                        $(".js-example-tags").select2({
                            tags: true
                        });
                    });
                </script>
            </div>
        </div>
        
        <div class="fixed-code">
            <h4>What was fixed:</h4>
            <p>The select element now has the class <code>js-example-tags</code> which matches the selector in the JavaScript code.</p>
            <p><strong>Before:</strong> <code>&lt;select class="form-control"&gt;</code></p>
            <p><strong>After:</strong> <code>&lt;select class="form-control js-example-tags"&gt;</code></p>
        </div>
    </div>
</body>
</html>


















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

// DEBUG: Check session data
echo "<!-- DEBUG: User ID: $user_id -->";

// Get user and company info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$user) {
    die("User not found!");
}

$company_id = $user['company_id'];
echo "<!-- DEBUG: Company ID from user: $company_id -->";

// Get company details
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->execute([$company_id]);
$company = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$company) {
    die("Company not found!");
}

echo "<!-- DEBUG: Company Name: " . $company['name'] . " -->";
echo "<!-- DEBUG: Company Type: " . $company['company_type'] . " -->";

// Handle adding new document category via AJAX/modal
if(isset($_POST['add_category']) && $_POST['add_category'] == 'true') {
    $category_name = trim($_POST['category_name'] ?? '');
    
    if(empty($category_name)) {
        echo json_encode(['success' => false, 'message' => 'Category name is required!']);
        exit();
    }
    
    try {
        $stmt = $conn->prepare("INSERT INTO lookup (company_id, name, status) VALUES (?, ?, 'active')");
        $result = $stmt->execute([$company_id, $category_name]);
        
        if($result) {
            $category_id = $conn->lastInsertId();
            echo json_encode([
                'success' => true, 
                'message' => 'Category added successfully!',
                'category_id' => $category_id,
                'category_name' => $category_name
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to add category.']);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit();
}

// Process main form submission
if($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['add_category'])) {
    // Get form data
    $doc_name = $_POST['doc_name'] ?? '';
    $doc_category = $_POST['doc_category'] ?? '';
    $description = $_POST['description'] ?? '';

    echo "<!-- DEBUG: Form submitted -->";
    echo "<!-- DEBUG: doc_name: $doc_name -->";
    echo "<!-- DEBUG: doc_category: $doc_category -->";
    echo "<!-- DEBUG: description: $description -->";
    echo "<!-- DEBUG: Files: " . print_r($_FILES, true) . " -->";

    // Validation
    if(empty($doc_name)) {
        $error = 'Document name is required!';
        $form_data = $_POST;
    } elseif(empty($doc_category) || $doc_category == 'none') {
        $error = 'Document category is required!';
        $form_data = $_POST;
    } elseif(empty($_FILES['doc_file']['name'])) {
        $error = 'File is required!';
        $form_data = $_POST;
    } else {
        try {
            // Get category info
            $stmt = $conn->prepare("SELECT * FROM lookup WHERE id = ? AND company_id = ?");
            $stmt->execute([$doc_category, $company_id]);
            $category = $stmt->fetch(PDO::FETCH_ASSOC);

            if(!$category) {
                throw new Exception('Invalid document category selected. Category ID: ' . $doc_category . ', Company ID: ' . $company_id);
            }

            echo "<!-- DEBUG: Category found: " . $category['name'] . " -->";

            // Create directory structure: storage/company_name/company_type/category_name/
            $storage_dir = 'storage/' . $company['name'] . '/' . $company['company_type'] . '/' . $category['name'] . '/';
            echo "<!-- DEBUG: Storage directory: $storage_dir -->";
            
            if(!is_dir($storage_dir)) {
                if(mkdir($storage_dir, 0777, true)) {
                    echo "<!-- DEBUG: Directory created successfully -->";
                } else {
                    throw new Exception('Failed to create storage directory: ' . $storage_dir);
                }
            }

            // Handle file upload
            $file_extension = pathinfo($_FILES['doc_file']['name'], PATHINFO_EXTENSION);
            $doc_file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $doc_name) . '.' . $file_extension;
            $target_file = $storage_dir . $doc_file_name;
            
            echo "<!-- DEBUG: Target file: $target_file -->";
            echo "<!-- DEBUG: Temp file: " . $_FILES['doc_file']['tmp_name'] . " -->";
            echo "<!-- DEBUG: File size: " . $_FILES['doc_file']['size'] . " -->";
            
            if(move_uploaded_file($_FILES['doc_file']['tmp_name'], $target_file)) {
                echo "<!-- DEBUG: File uploaded successfully -->";
            } else {
                $upload_error = error_get_last();
                throw new Exception('Failed to upload file. Error: ' . $upload_error['message']);
            }

            // Check if documents table exists
            $table_check = $conn->query("SHOW TABLES LIKE 'documents'");
            if($table_check->rowCount() == 0) {
                throw new Exception('Documents table does not exist!');
            }
            echo "<!-- DEBUG: Documents table exists -->";

            // DEBUG: Check table structure
            $table_structure = $conn->query("DESCRIBE documents");
            echo "<!-- DEBUG: Table structure: -->";
            while($column = $table_structure->fetch(PDO::FETCH_ASSOC)) {
                echo "<!-- DEBUG: Column: " . $column['Field'] . " | Type: " . $column['Type'] . " -->";
            }

            // Prepare the insert statement
            $sql = "INSERT INTO documents (company_id, user_id, doc_name, doc_category_id, description, doc_file, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())";
            
            echo "<!-- DEBUG: SQL: $sql -->";
            echo "<!-- DEBUG: Values to insert: $company_id, $user_id, $doc_name, $doc_category, $description, $doc_file_name -->";

            $stmt = $conn->prepare($sql);
            $result = $stmt->execute([
                $company_id,
                $user_id,
                $doc_name,
                $doc_category,
                $description,
                $doc_file_name
            ]);

            if($result) {
                $doc_id = $conn->lastInsertId();
                $success = "Document #{$doc_id} created successfully in '{$category['name']}' category!";
                echo "<!-- DEBUG: Insert successful! Document ID: $doc_id -->";
                
                // Clear form data on success
                $form_data = [];
            } else {
                $errorInfo = $stmt->errorInfo();
                $error = 'Failed to create document. Database Error: ' . $errorInfo[2];
                $form_data = $_POST;
                
                echo "<!-- DEBUG: PDO Error Info: " . print_r($errorInfo, true) . " -->";
            }

        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
            $form_data = $_POST;
            echo "<!-- DEBUG: PDO Exception: " . $e->getMessage() . " -->";
            echo "<!-- DEBUG: PDO Error Code: " . $e->getCode() . " -->";
        } catch(Exception $e) {
            $error = 'Error: ' . $e->getMessage();
            $form_data = $_POST;
            echo "<!-- DEBUG: General Exception: " . $e->getMessage() . " -->";
        }
    }
}

// TEST: Manual insertion to verify table works
try {
    $test_sql = "INSERT INTO documents (company_id, user_id, doc_name, doc_category_id, description, doc_file) VALUES (?, ?, 'TEST MANUAL', 1, 'TEST DESCRIPTION', 'test.pdf')";
    $test_stmt = $conn->prepare($test_sql);
    $test_result = $test_stmt->execute([$company_id, $user_id]);
    
    if($test_result) {
        echo "<!-- DEBUG: MANUAL TEST INSERT SUCCESSFUL -->";
    } else {
        echo "<!-- DEBUG: MANUAL TEST INSERT FAILED: " . print_r($test_stmt->errorInfo(), true) . " -->";
    }
} catch(Exception $e) {
    echo "<!-- DEBUG: MANUAL TEST EXCEPTION: " . $e->getMessage() . " -->";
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
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title">Add Document</h4>
                        </div>
                        <div class="card-body">
                            <form id="addDocForm" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="add_category" value="false">
                                
                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_name" class="form-label">Document Name *</label>
                                        <input type="text" class="form-control" id="doc_name" name="doc_name" 
                                        value="<?php echo htmlspecialchars($form_data['doc_name'] ?? ''); ?>" 
                                        required>
                                    </div>
                                </div>
                                
                                <!-- <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_category" class="form-label">Document Category *</label>
                                        <div class="input-group">
                                            <select class="form-control" id="doc_category" name="doc_category" required>
                                                <!-- <option value="none" <?php echo (!isset($form_data['doc_category']) || $form_data['doc_category'] == 'none') ? 'selected' : ''; ?>>-- Select Category --</option> -->
                                                <?php
                                                // $stmt = $conn->prepare("SELECT * FROM lookup WHERE company_id = ? AND status = 'active'");
                                                // $stmt->execute([$company_id]);
                                                // while ($category = $stmt->fetch(PDO::FETCH_ASSOC)){
                                                //     $selected = (isset($form_data['doc_category']) && $form_data['doc_category'] == $category['id']) ? 'selected' : '';
                                                //     echo "<option value='" . $category['id'] . "' {$selected}>" . htmlspecialchars($category['name']) . "</option>";
                                                // }
                                                ?>
                                            </select>
                                            <script>
                                            $(document).ready(function() {
                                                $(".doc_category").select2({
                                                    tags: true
                                                });
                                            });
                                            </script>
                                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                                                <i class="bi bi-plus-lg"></i> Add New
                                            </button>
                                        </div>
                                    </div>
                                </div> -->

                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_category" class="form-label">Document Category *</label>
                                        <div class="input-group">
                                            <select class="form-control" id="doc_category" name="doc_category" required>
                                                <option value="none" <?php echo (!isset($form_data['doc_category']) || $form_data['doc_category'] == 'none') ? 'selected' : ''; ?>>-- Select Category --</option>
                                                <?php
                                                $stmt = $conn->prepare("SELECT * FROM lookup WHERE company_id = ? AND status = 'active'");
                                                $stmt->execute([$company_id]);
                                                while ($category = $stmt->fetch(PDO::FETCH_ASSOC)){
                                                    $selected = (isset($form_data['doc_category']) && $form_data['doc_category'] == $category['id']) ? 'selected' : '';
                                                    echo "<option value='" . $category['id'] . "' {$selected}>" . htmlspecialchars($category['name']) . "</option>";
                                                }
                                                ?>
                                            </select>
                                            <script>
                                            $(document).ready(function() {
                                                // FIXED: Changed from .doc_category to #doc_category
                                                $("#doc_category").select2({
                                                    tags: true,
                                                    placeholder: "Select or add a category",
                                                    allowClear: true,
                                                    width: '100%'
                                                });
                                            });
                                            </script>
                                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                                                <i class="bi bi-plus-lg"></i> Add New
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_file" class="form-label">Document File *</label>
                                        <input type="file" class="form-control" id="doc_file" name="doc_file" 
                                        required>
                                        <div class="form-text">Upload the document (PDF, Word, Excel, etc.)</div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Document Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="4"
                                              placeholder="Describe the document purpose and contents..."><?php echo htmlspecialchars($form_data['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Create Document
                                    </button>
                                    <a href="view_documents.php" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success): ?>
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

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addCategoryModalLabel">Add New Document Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addCategoryForm">
                    <div class="mb-3">
                        <label for="category_name" class="form-label">Category Name *</label>
                        <input type="text" class="form-control" id="category_name" name="category_name" required>
                        <div class="form-text">Enter a name for the new document category</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveCategoryBtn">Save Category</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('addDocForm');
    const categorySelect = document.getElementById('doc_category');
    const addCategoryForm = document.getElementById('addCategoryForm');
    const saveCategoryBtn = document.getElementById('saveCategoryBtn');
    const addCategoryModal = new bootstrap.Modal(document.getElementById('addCategoryModal'));
    
    // Form validation
    form.addEventListener('submit', function(e) {
        const docName = document.getElementById('doc_name').value.trim();
        const docCategory = document.getElementById('doc_category').value;
        const docFile = document.getElementById('doc_file').value;

        if (!docName) {
            e.preventDefault();
            alert('Please enter document name.');
            document.getElementById('doc_name').focus();
            return false;
        }

        if (docCategory === 'none') {
            e.preventDefault();
            alert('Please select a document category.');
            document.getElementById('doc_category').focus();
            return false;
        }

        if (!docFile) {
            e.preventDefault();
            alert('Please select a file to upload.');
            document.getElementById('doc_file').focus();
            return false;
        }
    });

    // Handle adding new category
    saveCategoryBtn.addEventListener('click', function() {
        const categoryName = document.getElementById('category_name').value.trim();
        
        if (!categoryName) {
            alert('Please enter a category name.');
            return;
        }
        
        // Send AJAX request to add category
        fetch(window.location.href, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'add_category=true&category_name=' + encodeURIComponent(categoryName)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Add new option to select
                const newOption = new Option(data.category_name, data.category_id, false, true);
                categorySelect.add(newOption);
                
                // Clear and close modal
                document.getElementById('category_name').value = '';
                addCategoryModal.hide();
                
                // Show success message
                alert('Category added successfully!');
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while adding the category.');
        });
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
</script>

<!-- Add this before your footer -->
<div style="display: none;">
    <!-- Hidden elements to prevent JavaScript errors -->
    <div id="sales-chart"></div>
    <div id="revenue-chart"></div>
    <div id="visitors-chart"></div>
    <div id="world-map"></div>
    <div data-sortable="true"></div>
</div>

<script>
// Prevent JavaScript errors
document.addEventListener('DOMContentLoaded', function() {
    // Safe initialization
    try {
        if (typeof $ !== 'undefined' && $('#doc_category').length) {
            $("#doc_category").select2({
                tags: true,
                placeholder: "Select or add a category",
                allowClear: true,
                width: '100%'
            });
        }
    } catch(e) {
        console.warn('Select2 initialization failed:', e);
    }
});
</script>


<?php 
include 'footer.php';
?>

















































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

// Handle adding new category
if(isset($_POST['add_category'])) {
    $category_name = trim($_POST['new_category_name'] ?? '');
    
    if(empty($category_name)) {
        $error = 'Category name is required!';
    } else {
        try {
            $stmt = $conn->prepare("INSERT INTO lookup (company_id, user_id, name, status) VALUES (?, ?, ?, 'active')");
            $result = $stmt->execute([$company_id, $user_id, $category_name]);
            
            if($result) {
                $success = "Category '{$category_name}' added successfully!";
            } else {
                $error = 'Failed to add category. Please try again.';
            }
        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}

// Process form submission for document
// if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['doc_name'])) {
//     // Get form data
//     $doc_name = $_POST['doc_name'] ?? '';
//     $doc_category_id = $_POST['doc_category'] ?? '';
//     $description = $_POST['description'] ?? '';

//     // Validation
//     if(empty($doc_name)) {
//         $error = 'Document name is required!';
//         $form_data = $_POST;
//     } elseif(empty($doc_category_id)) {
//         $error = 'Document category is required!';
//         $form_data = $_POST;
//     } elseif(empty($_FILES['doc_file']['name'])) {
//         $error = 'File is required!';
//         $form_data = $_POST;
//     } else {
//         try {
//             // Get company info
//             $stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
//             $stmt->execute([$company_id]);
//             $company = $stmt->fetch(PDO::FETCH_ASSOC);

//             // Get category info
//             $stmt = $conn->prepare("SELECT * FROM lookup WHERE id = ?");
//             $stmt->execute([$doc_category_id]);
//             $category = $stmt->fetch(PDO::FETCH_ASSOC);

//             // Create directory structure: storage/company_name/company_type/category_name/
//             $storage_dir = 'storage/' . $company['name'] . '/' . $company['company_type'] . '/' . $category['name'] . '/';
//             if(!is_dir($storage_dir)) {
//                 mkdir($storage_dir, 0777, true);
//             }

//             // Handle file upload
//             $doc_file_name = time() . '_' . basename($_FILES['doc_file']['name']);
//             $target_file = $storage_dir . $doc_file_name;
            
//             if(!move_uploaded_file($_FILES['doc_file']['tmp_name'], $target_file)) {
//                 throw new Exception('Failed to upload file.');
//             }
            
//             // Insert document into database - CORRECTED parameter order
//             $stmt = $conn->prepare("
//                 INSERT INTO documents 
//                 (company_id, user_id, doc_name, doc_category_id, description, doc_file, created_at, updated_at) 
//                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
//             ");
            
//             $result = $stmt->execute([
//                 $company_id,
//                 $user_id,
//                 $doc_name,
//                 $doc_category_id,
//                 $description,
//                 $doc_file_name
//             ]);

//             if($result) {
//                 $doc_id = $conn->lastInsertId();
//                 $success = "Document #{$doc_id} created successfully!";
                
//                 // Clear form data on success
//                 $form_data = [];
//             } else {
//                 $error = 'Failed to create document. Please try again.';
//                 $form_data = $_POST;
//             }

//         } catch(PDOException $e) {
//             $error = 'Database error: ' . $e->getMessage();
//             $form_data = $_POST;
//         } catch(Exception $e) {
//             $error = 'File upload error: ' . $e->getMessage();
//             $form_data = $_POST;
//         }
//     }
// }

// Process form submission for document
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['doc_name'])) {
    // Get form data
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
            // Get company info
            $stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
            $stmt->execute([$company_id]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            // Get category info
            $stmt = $conn->prepare("SELECT * FROM lookup WHERE id = ?");
            $stmt->execute([$doc_category_id]);
            $category = $stmt->fetch(PDO::FETCH_ASSOC);

            // Sanitize directory names to remove special characters
            $company_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $company['name']);
            $company_type = preg_replace('/[^a-zA-Z0-9_-]/', '_', $company['company_type']);
            $category_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $category['name']);

            // Create directory structure: storage/company_name/company_type/category_name/
            $storage_dir = 'storage/' . $company_name . '/' . $company_type . '/' . $category_name . '/';
            
            // Create directories recursively if they don't exist
            if(!is_dir($storage_dir)) {
                if(!mkdir($storage_dir, 0755, true)) {
                    throw new Exception('Failed to create directory: ' . $storage_dir);
                }
            }

            // Check if directory is writable
            if(!is_writable($storage_dir)) {
                throw new Exception('Directory is not writable: ' . $storage_dir);
            }

            // Handle file upload - sanitize filename
            $original_filename = basename($_FILES['doc_file']['name']);
            $file_extension = pathinfo($original_filename, PATHINFO_EXTENSION);
            $sanitized_filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($original_filename, PATHINFO_FILENAME));
            $doc_file_name = time() . '_' . $sanitized_filename . '.' . $file_extension;
            $target_file = $storage_dir . $doc_file_name;
            
            // Check file size (limit to 10MB)
            if ($_FILES['doc_file']['size'] > 10 * 1024 * 1024) {
                throw new Exception('File size too large. Maximum size is 10MB.');
            }

            // Check if file already exists
            if (file_exists($target_file)) {
                throw new Exception('File already exists.');
            }

            // Move uploaded file
            if(!move_uploaded_file($_FILES['doc_file']['tmp_name'], $target_file)) {
                throw new Exception('Failed to upload file. Error: ' . $_FILES['doc_file']['error']);
            }

            // Verify file was uploaded successfully
            if(!file_exists($target_file)) {
                throw new Exception('File upload verification failed.');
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
                $success = "Document #{$doc_id} created successfully! File saved in: " . $storage_dir;
                
                // Clear form data on success
                $form_data = [];
            } else {
                throw new Exception('Failed to create document record in database.');
            }

        } catch(PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
            $form_data = $_POST;
        } catch(Exception $e) {
            $error = 'File upload error: ' . $e->getMessage();
            $form_data = $_POST;
            
            // Clean up uploaded file if there was an error after upload
            if(isset($target_file) && file_exists($target_file)) {
                unlink($target_file);
            }
        }
    }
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
                    <h3 class="mb-0">Add New Document</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="view_doc.php">Documents</a></li>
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
                            <h4 class="card-title">Add New Category</h4>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="row g-3 align-items-end">
                                <div class="col-md-8">
                                    <label for="new_category_name" class="form-label">Category Name *</label>
                                    <input type="text" class="form-control" id="new_category_name" name="new_category_name" 
                                           value="<?php echo htmlspecialchars($_POST['new_category_name'] ?? ''); ?>" 
                                           required>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" name="add_category" class="btn btn-success w-100">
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
                                        <select class="form-control doc_category" id="doc_category" name="doc_category" required>
                                            <option value="">Select Category</option>
                                            <?php
                                            $stmt = $conn->prepare("SELECT * FROM lookup WHERE company_id = ? AND status = 'active'");
                                            $stmt->execute([$company_id]);
                                            while ($category = $stmt->fetch(PDO::FETCH_ASSOC)){
                                                $selected = ($form_data['doc_category'] ?? '') == $category['id'] ? 'selected' : '';
                                                echo "<option value='" . $category['id'] . "' $selected>" . htmlspecialchars($category['name']) . "</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="mb-3">
                                        <label for="doc_file" class="form-label">Document File *</label>
                                        <input type="file" class="form-control" id="doc_file" name="doc_file" 
                                        required>
                                        <div class="form-text">Upload the document (PDF, Word, Excel, etc.)</div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Document Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="4"
                                              placeholder="Describe the document purpose, contents, or any relevant information..."><?php echo htmlspecialchars($form_data['description'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-lg"></i> Create Document
                                    </button>
                                    <a href="view_doc.php" class="btn btn-secondary">
                                        <i class="bi bi-x-lg"></i> Cancel
                                    </a>
                                    <?php if($success && isset($doc_id)): ?>
                                        <a href="view_doc.php" class="btn btn-success">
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

<script>
// document.addEventListener('DOMContentLoaded', function() {
//     const form = document.getElementById('addDocForm');
    
//     // Initialize Select2 for category dropdown
//     if($('.doc_category')) {
//         $('.doc_category').select2({
//             placeholder: "Select a category",
//             allowClear: true
//         });
//     }

//     form.addEventListener('submit', function(e) {
//         const docName = document.getElementById('doc_name').value.trim();
//         const docCategory = document.getElementById('doc_category').value;
//         const docFile = document.getElementById('doc_file').value;

//         if (!docName) {
//             e.preventDefault();
//             alert('Please enter document name.');
//             document.getElementById('doc_name').focus();
//             return false;
//         }

//         if (!docCategory) {
//             e.preventDefault();
//             alert('Please select a document category.');
//             return false;
//         }

//         if (!docFile) {
//             e.preventDefault();
//             alert('Please select a file to upload.');
//             document.getElementById('doc_file').focus();
//             return false;
//         }
//     });

//     // Auto-hide success message after 5 seconds
//     const successAlert = document.querySelector('.alert-success');
//     if (successAlert) {
//         setTimeout(() => {
//             successAlert.classList.remove('show');
//             setTimeout(() => successAlert.remove(), 150);
//         }, 5000);
//     }

//     // Refresh categories after adding new one (simple page reload)
//     <?php if(isset($_POST['add_category']) && $success): ?>
//         setTimeout(() => {
//             // Refresh the select2 dropdown
//             if($('.doc_category').length) {
//                 $('.doc_category').val('').trigger('change');
//             }
//         }, 100);
//     <?php endif; ?>
// });

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('addDocForm');
    
    // Initialize Select2 for category dropdown
    if($('.doc_category').length) {
        $('.doc_category').select2({
            placeholder: "Select a category",
            allowClear: true
        });
    }

    form.addEventListener('submit', function(e) {
        const docName = document.getElementById('doc_name').value.trim();
        const docCategory = document.getElementById('doc_category').value;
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
            return false;
        }

        if (!docFile) {
            e.preventDefault();
            alert('Please select a file to upload.');
            document.getElementById('doc_file').focus();
            return false;
        }

        // Check file size client-side
        const fileInput = document.getElementById('doc_file');
        if(fileInput.files[0].size > 10 * 1024 * 1024) { // 10MB
            e.preventDefault();
            alert('File size too large. Maximum size is 10MB.');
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

    // Refresh categories after adding new one
    <?php if(isset($_POST['add_category']) && $success): ?>
        // Reload the page to refresh categories
        setTimeout(() => {
            window.location.reload();
        }, 1000);
    <?php endif; ?>
});
</script>
</script>

<?php 
include 'footer.php';
?>