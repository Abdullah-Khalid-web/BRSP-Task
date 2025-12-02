<?php include('header.php');
if ($role == 'user' || $role == 'admin') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php')?>
<?php include('sidebar.php')?>

<main class="app-main">
    <!--begin::App Content Header-->
    <div class="app-content-header">
        <!--begin::Container-->
        <div class="container-fluid">
            <!--begin::Row-->
            <div class="row">
                <div class="col-sm-6"></div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Manage Companies</li>
                    </ol>
                </div>
            </div>
            <div class="row">
                <div class="col-sm-8">
                    <h3 class="mb-0">View Companies</h3>
                </div>
                <div class="col-sm-4">
                    <div class="search-container w-50">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control search-input" placeholder="Search companies..." id="searchInput">
                    </div>
                </div>
            </div>
            <!--end::Row-->
        </div>
        <!--end::Container-->
    </div>
    <div class="app-content">
        <!--begin::Container-->
        <div class="container-fluid">
            <!--begin::Row-->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Companies List</h3>
                            <div class="card-tools">
                                <a href="add_company.php" class="btn btn-primary btn-sm">
                                    <i class="bi bi-plus-circle"></i> Add New Company
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Logo</th>
                                            <th>Status</th>
                                            <th>Created At</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        include('db_connection.php');
                                        
                                        try {
                                            $sql = "SELECT * FROM companies ORDER BY id DESC";
                                            $stmt = $conn->prepare($sql);
                                            $stmt->execute();
                                            
                                            $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                            
                                            if (count($companies) > 0) {
                                                foreach($companies as $row) {
                                                    $logo = $row['logo'] ? '../' . $row['logo'] : '../assets/img/default-company.png';
                                                    $status_badge = $row['status'] == 'active' ? 'badge bg-success' : 'badge bg-danger';
                                                    
                                                    echo '
                                                    <tr>
                                                        <td>'.$row['id'].'</td>
                                                        <td>'.$row['name'].'</td>
                                                        <td>'.$row['email'].'</td>
                                                        <td>
                                                            <img src="'.$logo.'" alt="Company Logo" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">
                                                        </td>
                                                        <td><span class="'.$status_badge.'">'.ucfirst($row['status']).'</span></td>
                                                        <td>'.date('M j, Y', strtotime($row['created_at'])).'</td>
                                                        <td>
                                                            <button class="btn btn-sm btn-primary edit-company-btn" data-id="'.$row['id'].'"
                                                                data-name="'.$row['name'].'" data-email="'.$row['email'].'"
                                                                data-status="'.$row['status'].'" data-logo="'.$row['logo'].'">
                                                                <i class="bi bi-pencil"></i> Edit
                                                            </button>
                                                            <button class="btn btn-sm btn-danger delete-company-btn" data-id="'.$row['id'].'"
                                                                data-name="'.$row['name'].'">
                                                                <i class="bi bi-trash"></i> Delete
                                                            </button>
                                                        </td>
                                                    </tr>
                                                    ';
                                                }
                                            } else {
                                                echo '<tr><td colspan="7" class="text-center">No companies found</td></tr>';
                                            }
                                        } catch(PDOException $e) {
                                            echo '<tr><td colspan="7" class="text-center text-danger">Error: ' . $e->getMessage() . '</td></tr>';
                                        }
                                        
                                        // Close connection
                                        $conn = null;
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

    <!-- Edit Company Modal -->
    <div class="modal fade" id="editCompanyModal" tabindex="-1" aria-labelledby="editCompanyModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editCompanyModalLabel">Edit Company</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="editCompanyForm" enctype="multipart/form-data">
                        <input type="hidden" id="editCompanyId" name="id">
                        <div class="mb-3">
                            <label for="editCompanyName" class="form-label">Company Name</label>
                            <input type="text" class="form-control" id="editCompanyName" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="editCompanyEmail" class="form-label">Email</label>
                            <input type="email" class="form-control" id="editCompanyEmail" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="editCompanyLogo" class="form-label">Logo</label>
                            <input type="file" class="form-control" id="editCompanyLogo" name="logo" accept="image/*">
                            <div class="form-text">Leave empty to keep current logo</div>
                            <div id="currentLogo" class="mt-2"></div>
                        </div>
                        <div class="mb-3">
                            <label for="editCompanyStatus" class="form-label">Status</label>
                            <select class="form-select" id="editCompanyStatus" name="status" required>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveCompanyChanges">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteCompanyModal" tabindex="-1" aria-labelledby="deleteCompanyModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteCompanyModalLabel">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the company "<strong id="companyToDeleteName">Company Name</strong>"?</p>
                    <p class="text-danger"><small>This action will also delete all users associated with this company and cannot be undone.</small></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteCompany">Delete</button>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include('footer.php') ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Edit Company Modal
    const editButtons = document.querySelectorAll('.edit-company-btn');
    const editCompanyModal = new bootstrap.Modal(document.getElementById('editCompanyModal'));
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const companyId = this.getAttribute('data-id');
            const companyName = this.getAttribute('data-name');
            const companyEmail = this.getAttribute('data-email');
            const companyStatus = this.getAttribute('data-status');
            const companyLogo = this.getAttribute('data-logo');
            
            document.getElementById('editCompanyId').value = companyId;
            document.getElementById('editCompanyName').value = companyName;
            document.getElementById('editCompanyEmail').value = companyEmail;
            document.getElementById('editCompanyStatus').value = companyStatus;
            
            // Show current logo if exists
            const currentLogoDiv = document.getElementById('currentLogo');
            if (companyLogo) {
                currentLogoDiv.innerHTML = `<strong>Current Logo:</strong><br>
                    <img src="../${companyLogo}" alt="Current Logo" style="width: 80px; height: 80px; object-fit: cover; border-radius: 5px; margin-top: 5px;">`;
            } else {
                currentLogoDiv.innerHTML = '<strong>No logo uploaded</strong>';
            }
            
            editCompanyModal.show();
        });
    });
    
    // Delete Company Modal
    const deleteButtons = document.querySelectorAll('.delete-company-btn');
    const deleteCompanyModal = new bootstrap.Modal(document.getElementById('deleteCompanyModal'));
    let companyToDeleteId = null;
    
    deleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            companyToDeleteId = this.getAttribute('data-id');
            const companyName = this.getAttribute('data-name');
            
            document.getElementById('companyToDeleteName').textContent = companyName;
            deleteCompanyModal.show();
        });
    });
    
    // Save changes button
    document.getElementById('saveCompanyChanges').addEventListener('click', function() {
        const saveButton = this;
        const originalText = saveButton.innerHTML;
        saveButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
        saveButton.disabled = true;
        
        const formData = new FormData(document.getElementById('editCompanyForm'));
        
        // AJAX call to update company
        fetch('update_company.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                editCompanyModal.hide();
                showAlert('Company updated successfully!', 'success');
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error updating company. Please try again.', 'error');
        })
        .finally(() => {
            saveButton.innerHTML = originalText;
            saveButton.disabled = false;
        });
    });
    
    // Confirm delete button
    document.getElementById('confirmDeleteCompany').addEventListener('click', function() {
        const deleteButton = this;
        const originalText = deleteButton.innerHTML;
        deleteButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Deleting...';
        deleteButton.disabled = true;
        
        // AJAX call to delete company
        fetch('delete_company.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${companyToDeleteId}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                deleteCompanyModal.hide();
                showAlert('Company deleted successfully!', 'success');
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error deleting company. Please try again.', 'error');
        })
        .finally(() => {
            deleteButton.innerHTML = originalText;
            deleteButton.disabled = false;
        });
    });
    
    // Search functionality
    const searchInput = document.getElementById('searchInput');
    searchInput.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        const rows = document.querySelectorAll('tbody tr');
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            if (text.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
    
    // Alert function
    function showAlert(message, type) {
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const alertHtml = `
            <div class="alert ${alertClass} alert-dismissible fade show" role="alert" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
        document.body.insertAdjacentHTML('beforeend', alertHtml);
        
        // Auto remove after 5 seconds
        setTimeout(() => {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.remove();
            }
        }, 5000);
    }
});
</script>