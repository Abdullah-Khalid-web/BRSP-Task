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
$roles = [];
$error = "";

try {
    // Fetch roles from database - CORRECTED: from roles table, not role_permissions
    if ($conn instanceof PDO) {
        // PDO version
        $sql = "SELECT * FROM roles ORDER BY id DESC";
        $stmt = $conn->query($sql);
        $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // MySQLi version
        $sql = "SELECT * FROM roles ORDER BY id DESC";
        $result = mysqli_query($conn, $sql);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $roles[] = $row;
            }
        } else {
            throw new Exception("Failed to fetch roles: " . mysqli_error($conn));
        }
    }
} catch (Exception $e) {
    $error = "Error fetching roles: " . $e->getMessage();
}
?>
        <!--begin::App Main-->
        <main class="app-main">
            <!--begin::App Content Header-->
            <div class="app-content-header">
                <!--begin::Container-->
                <div class="container-fluid">
                    <!--begin::Row-->
                    <div class="row">
                        <div class="col-sm-6">
                            
                        </div>
                        <div class="col-sm-6">
                            <ol class="breadcrumb float-sm-end">
                                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                <li class="breadcrumb-item active" aria-current="page">Manage Role Permission</li>
                            </ol>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-sm-8">
                            <h3 class="mb-0">Roles</h3>
                        </div>
                        <div class="col-sm-4">
                            <!-- add search  -->
                            <div class="search-container w-50">
                                <i class="fas fa-search search-icon"></i>
                                <input type="text" class="form-control search-input" placeholder="Search roles...">
                            </div>
                        </div>
                    </div>
                    <!--end::Row-->
                </div>
                <!--end::Container-->
            </div>

<!-- Edit Role Modal -->
<div class="modal fade" id="editRoleModal" tabindex="-1" aria-labelledby="editRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editRoleModalLabel">Edit Role</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editRoleForm">
                    <input type="hidden" id="editRoleId">
                    <div class="mb-3">
                        <label for="editRoleName" class="form-label">Role Name</label>
                        <input type="text" class="form-control" id="editRoleName" required>
                    </div>
                    <div class="mb-3">
                        <label for="editRoleDescription" class="form-label">Description</label>
                        <textarea class="form-control" id="editRoleDescription" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="editRoleStatus" class="form-label">Status</label>
                        <select class="form-select" id="editRoleStatus" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveRoleChanges">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteRoleModal" tabindex="-1" aria-labelledby="deleteRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteRoleModalLabel">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the role "<strong id="roleToDeleteName">Admin</strong>"?</p>
                <p class="text-danger"><small>This action cannot be undone.</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteRole">Delete</button>
            </div>
        </div>
    </div>
</div>

<!-- Role Table Section -->
<div class="app-content">
    <div class="container-fluid">
        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Role List</h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Role</th>
                                        <th>Description</th>
                                        <th>Permissions</th>
                                        <th>Status</th>
                                        <th>Created Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($roles)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center">No roles found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($roles as $role): ?>
                                            <tr>
                                                <td><?php echo $role['id']; ?></td>
                                                <td><?php echo htmlspecialchars($role['name']); ?></td>
                                                <td><?php echo htmlspecialchars($role['description'] ?? ''); ?></td>
                                                <td>
                                                    <?php 
                                                    // Fetch permissions for this role from role_permissions table
                                                    $permissions = [];
                                                    $permissionSql = "SELECT name, permission_key FROM role_permissions WHERE role_id = " . intval($role['id']);
                                                    
                                                    if ($conn instanceof PDO) {
                                                        $stmt = $conn->query($permissionSql);
                                                        $permissionData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                                        foreach ($permissionData as $perm) {
                                                            $permissions[] = $perm['name'] . ' (' . $perm['permission_key'] . ')';
                                                        }
                                                    } else {
                                                        $permissionResult = mysqli_query($conn, $permissionSql);
                                                        if ($permissionResult) {    
                                                            while ($permRow = mysqli_fetch_assoc($permissionResult)) {
                                                                $permissions[] = $permRow['name'] . ' (' . $permRow['permission_key'] . ')';
                                                            }
                                                        }
                                                    }
                                                    
                                                    if (!empty($permissions)) {
                                                        echo implode(', ', $permissions);
                                                    } else {
                                                        echo '<span class="text-muted">No permissions</span>';
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $role['status'] == 'active' ? 'success' : 'danger'; ?>">
                                                        <?php echo ucfirst($role['status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo date('M d, Y', strtotime($role['created_at'])); ?></td>
                                                <td>
                                                    <button class="btn btn-sm btn-primary edit-role-btn" 
                                                            data-id="<?php echo $role['id']; ?>" 
                                                            data-name="<?php echo htmlspecialchars($role['name']); ?>" 
                                                            data-description="<?php echo htmlspecialchars($role['description'] ?? ''); ?>"
                                                            data-status="<?php echo $role['status']; ?>">
                                                        Edit
                                                    </button>
                                                    <button class="btn btn-sm btn-danger delete-role-btn" 
                                                            data-id="<?php echo $role['id']; ?>" 
                                                            data-name="<?php echo htmlspecialchars($role['name']); ?>">
                                                        Delete
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Edit Role Functionality
document.addEventListener('DOMContentLoaded', function() {
    // Edit role button click handler
    const editButtons = document.querySelectorAll('.edit-role-btn');
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const roleId = this.getAttribute('data-id');
            const roleName = this.getAttribute('data-name');
            const roleDescription = this.getAttribute('data-description');
            const roleStatus = this.getAttribute('data-status');
            
            // Populate the edit form with current data
            document.getElementById('editRoleId').value = roleId;
            document.getElementById('editRoleName').value = roleName;
            document.getElementById('editRoleDescription').value = roleDescription;
            document.getElementById('editRoleStatus').value = roleStatus;
            
            // Show the edit modal
            const editModal = new bootstrap.Modal(document.getElementById('editRoleModal'));
            editModal.show();
        });
    });

    // Save changes button click handler
    document.getElementById('saveRoleChanges').addEventListener('click', function() {
        const roleId = document.getElementById('editRoleId').value;
        const roleName = document.getElementById('editRoleName').value;
        const roleDescription = document.getElementById('editRoleDescription').value;
        const roleStatus = document.getElementById('editRoleStatus').value;
        
        // Show loading state
        const saveButton = this;
        const originalText = saveButton.innerHTML;
        saveButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
        saveButton.disabled = true;
        
        // AJAX call to update role
        fetch('update_role.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${roleId}&name=${encodeURIComponent(roleName)}&description=${encodeURIComponent(roleDescription)}&status=${roleStatus}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showAlert('Role updated successfully!', 'success');
                // Close the modal
                const editModal = bootstrap.Modal.getInstance(document.getElementById('editRoleModal'));
                editModal.hide();
                // Reload the page after a delay
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
                saveButton.innerHTML = originalText;
                saveButton.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error updating role. Please try again.', 'error');
            saveButton.innerHTML = originalText;
            saveButton.disabled = false;
        });
    });

    // Delete role button click handler
    const deleteButtons = document.querySelectorAll('.delete-role-btn');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            const roleId = this.getAttribute('data-id');
            const roleName = this.getAttribute('data-name');
            
            // Set the role name in the confirmation modal
            document.getElementById('roleToDeleteName').textContent = roleName;
            
            // Store the role ID for the delete action
            document.getElementById('confirmDeleteRole').setAttribute('data-role-id', roleId);
            
            // Show the delete confirmation modal
            const deleteModal = new bootstrap.Modal(document.getElementById('deleteRoleModal'));
            deleteModal.show();
        });
    });

    // Confirm delete button click handler
    document.getElementById('confirmDeleteRole').addEventListener('click', function() {
        const roleId = this.getAttribute('data-role-id');
        
        // Show loading state
        const deleteButton = this;
        const originalText = deleteButton.innerHTML;
        deleteButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Deleting...';
        deleteButton.disabled = true;
        
        // AJAX call to delete role
        fetch('delete_role.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${roleId}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showAlert('Role deleted successfully!', 'success');
                // Close the modal
                const deleteModal = bootstrap.Modal.getInstance(document.getElementById('deleteRoleModal'));
                deleteModal.hide();
                // Reload the page after a delay
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
                deleteButton.innerHTML = originalText;
                deleteButton.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error deleting role. Please try again.', 'error');
            deleteButton.innerHTML = originalText;
            deleteButton.disabled = false;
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

<style>
.table-responsive {
    border-radius: 8px;
    overflow: hidden;
}

.table th {
    background-color: #f8f9fa;
    font-weight: 600;
    border-bottom: 2px solid #dee2e6;
}

.btn-sm {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
    border-radius: 0.2rem;
}

.edit-role-btn, .delete-role-btn {
    margin-right: 5px;
}

.modal-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
}

.modal-footer {
    border-top: 1px solid #dee2e6;
}

.badge {
    font-size: 0.75em;
}

.search-container {
    position: relative;
}

.search-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
}

.search-input {
    padding-left: 40px;
}
</style>
            <!--end::App Content-->
        </main>
        <!--end::App Main-->
        <!--begin::Footer-->    
    <?php include('footer.php')?>
    <!--end::Footer-->