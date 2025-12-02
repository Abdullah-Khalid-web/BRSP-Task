<?php 
include('header.php');

// Check permissions - only admin and super admin can access
if ($role == 'user' || $role == 'viewer') {
    header('Location: access_denied.php');
    exit();
}

// Check if company_id is set, if not get it from database
if (!isset($_SESSION['company_id']) || empty($_SESSION['company_id'])) {
    include('db_connection.php');
    $stmt = $conn->prepare("SELECT company_id FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    $_SESSION['company_id'] = $user_data['company_id'] ?? null;
}

include('nav.php');
include('sidebar.php');
?>

<!--end::Sidebar-->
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
                        <li class="breadcrumb-item active" aria-current="page">Manage User</li>
                    </ol>
                </div>
            </div>
            <div class="row">
                <div class="col-sm-8">
                    <h3 class="mb-0">View User</h3>
                </div>
                <div class="col-sm-4">
                    <!-- add search  -->
                    <div class="search-container w-50">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control search-input" placeholder="Search users...">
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
                            <h3 class="card-title">User List</h3>
                            <div class="card-tools">
                                <a href="add_user.php" class="btn btn-primary btn-sm">
                                    <i class="bi bi-person-plus"></i> Add New User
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
                                            <th>Role</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        include('db_connection.php');
                                        
                                        try {
                                            // Only show users from the same company
                                            $company_id = $_SESSION['company_id'];
                                            
                                            if (empty($company_id)) {
                                                throw new Exception("Company ID not found");
                                            }
                                            
                                            $sql = "SELECT u.*, r.name as role_name 
                                                    FROM users u 
                                                    LEFT JOIN roles r ON u.role_id = r.id 
                                                    WHERE u.company_id = :company_id 
                                                    ORDER BY u.id DESC";
                                            $stmt = $conn->prepare($sql);
                                            $stmt->execute([':company_id' => $company_id]);
                                            
                                            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                            
                                            if (count($users) > 0) {
                                                foreach($users as $row) { 
                                                    $status_badge = $row['status'] == 'active' ? 
                                                        '<span class="badge bg-success">Active</span>' : 
                                                        '<span class="badge bg-danger">Inactive</span>';
                                                    
                                                    echo '
                                                    <tr>
                                                        <td>'.$row['id'].'</td>
                                                        <td>'.$row['name'].'</td>
                                                        <td>'.$row['email'].'</td>
                                                        <td>'.($row['role_name'] ?? 'User').'</td>
                                                        <td>'.$status_badge.'</td>
                                                        <td>
                                                            <button class="btn btn-sm btn-primary edit-user-btn" data-id="'.$row['id'].'"
                                                                data-name="'.$row['name'].'" data-email="'.$row['email'].'"
                                                                data-role="'.$row['role_id'].'" data-status="'.$row['status'].'">
                                                                Edit
                                                            </button>';
                                                        
                                                    // Don't allow deactivating yourself
                                                    if ($row['id'] != $_SESSION['user_id']) {
                                                        if ($row['status'] == 'active') {
                                                            echo '<button class="btn btn-sm btn-warning deactivate-user-btn" data-id="'.$row['id'].'"
                                                                    data-name="'.$row['name'].'">
                                                                    Deactivate
                                                                </button>';
                                                        } else {
                                                            echo '<button class="btn btn-sm btn-success activate-user-btn" data-id="'.$row['id'].'"
                                                                    data-name="'.$row['name'].'">
                                                                    Activate
                                                                </button>';
                                                        }
                                                        echo '<button class="btn btn-sm btn-danger delete-user-btn" data-id="'.$row['id'].'"
                                                                data-name="'.$row['name'].'">
                                                                Delete
                                                            </button>';
                                                    }
                                                    
                                                    echo '</td>
                                                    </tr>
                                                    ';
                                                }
                                            } else {
                                                echo '<tr><td colspan="6" class="text-center">No users found in your company</td></tr>';
                                            }
                                        } catch(PDOException $e) {
                                            echo '<tr><td colspan="6" class="text-center">Database Error: ' . $e->getMessage() . '</td></tr>';
                                        } catch(Exception $e) {
                                            echo '<tr><td colspan="6" class="text-center">Error: ' . $e->getMessage() . '</td></tr>';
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

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editUserModalLabel">Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="editUserForm">
                        <input type="hidden" id="editUserId">
                        <div class="mb-3">
                            <label for="editUserName" class="form-label">Name</label>
                            <input type="text" class="form-control" id="editUserName" required>
                        </div>
                        <div class="mb-3">
                            <label for="editUserEmail" class="form-label">Email</label>
                            <input type="email" class="form-control" id="editUserEmail" required>
                        </div>
                        <div class="mb-3">
                            <label for="editUserRole" class="form-label">Role</label>
                            <select class="form-select" id="editUserRole" required>
                                <option value="">Select Role</option>
                                <?php
                                // Fetch roles from database
                                include('db_connection.php');
                                $stmt = $conn->prepare("SELECT * FROM roles WHERE status = 'active'");
                                $stmt->execute();
                                $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                foreach($roles as $role_item) {
                                    echo '<option value="'.$role_item['id'].'">'.$role_item['name'].'</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="editUserStatus" class="form-label">Status</label>
                            <select class="form-select" id="editUserStatus" required>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveUserChanges">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteUserModalLabel">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the user "<strong id="userToDeleteName">John Doe</strong>"?</p>
                    <p class="text-danger"><small>This action cannot be undone.</small></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteUser">Delete</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Activate/Deactivate Confirmation Modal -->
    <div class="modal fade" id="statusUserModal" tabindex="-1" aria-labelledby="statusUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="statusUserModalLabel">Confirm Status Change</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p id="statusModalMessage">Are you sure you want to change the status of user "<strong id="userToStatusName">John Doe</strong>"?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="confirmStatusChange">Confirm</button>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include('footer.php') ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Edit User Modal
    const editButtons = document.querySelectorAll('.edit-user-btn');
    const editUserModal = new bootstrap.Modal(document.getElementById('editUserModal'));
    let currentEditUserId = null;
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            currentEditUserId = this.getAttribute('data-id');
            const userName = this.getAttribute('data-name');
            const userEmail = this.getAttribute('data-email');
            const userRole = this.getAttribute('data-role');
            const userStatus = this.getAttribute('data-status');
            
            document.getElementById('editUserId').value = currentEditUserId;
            document.getElementById('editUserName').value = userName;
            document.getElementById('editUserEmail').value = userEmail;
            document.getElementById('editUserRole').value = userRole;
            document.getElementById('editUserStatus').value = userStatus;
            
            editUserModal.show();
        });
    });
    
    // Delete User Modal
    const deleteButtons = document.querySelectorAll('.delete-user-btn');
    const deleteUserModal = new bootstrap.Modal(document.getElementById('deleteUserModal'));
    let userToDeleteId = null;
    
    deleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            userToDeleteId = this.getAttribute('data-id');
            const userName = this.getAttribute('data-name');
            
            document.getElementById('userToDeleteName').textContent = userName;
            deleteUserModal.show();
        });
    });
    
    // Status Change Modal
    const deactivateButtons = document.querySelectorAll('.deactivate-user-btn, .activate-user-btn');
    const statusUserModal = new bootstrap.Modal(document.getElementById('statusUserModal'));
    let userToStatusId = null;
    let statusAction = '';
    
    deactivateButtons.forEach(button => {
        button.addEventListener('click', function() {
            userToStatusId = this.getAttribute('data-id');
            const userName = this.getAttribute('data-name');
            statusAction = this.classList.contains('deactivate-user-btn') ? 'deactivate' : 'activate';
            
            document.getElementById('userToStatusName').textContent = userName;
            document.getElementById('statusUserModalLabel').textContent = 
                statusAction === 'deactivate' ? 'Confirm Deactivation' : 'Confirm Activation';
            document.getElementById('statusModalMessage').innerHTML = 
                statusAction === 'deactivate' ? 
                `Are you sure you want to deactivate the user "<strong>${userName}</strong>"?` :
                `Are you sure you want to activate the user "<strong>${userName}</strong>"?`;
            document.getElementById('confirmStatusChange').className = 
                statusAction === 'deactivate' ? 'btn btn-warning' : 'btn btn-success';
            document.getElementById('confirmStatusChange').textContent = 
                statusAction === 'deactivate' ? 'Deactivate' : 'Activate';
            
            statusUserModal.show();
        });
    });
    
    // Save changes button
    document.getElementById('saveUserChanges').addEventListener('click', function() {
        const userId = document.getElementById('editUserId').value;
        const userName = document.getElementById('editUserName').value;
        const userEmail = document.getElementById('editUserEmail').value;
        const userRole = document.getElementById('editUserRole').value;
        const userStatus = document.getElementById('editUserStatus').value;
        
        // Basic validation
        if (!userName || !userEmail || !userRole || !userStatus) {
            alert('Please fill in all fields');
            return;
        }
        
        const saveButton = this;
        const originalText = saveButton.innerHTML;
        saveButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
        saveButton.disabled = true;
        
        // AJAX call to update user
        fetch('update_user.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${userId}&name=${encodeURIComponent(userName)}&email=${encodeURIComponent(userEmail)}&role_id=${userRole}&status=${userStatus}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                editUserModal.hide();
                showAlert('User updated successfully!', 'success');
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error updating user. Please try again.', 'error');
        })
        .finally(() => {
            saveButton.innerHTML = originalText;
            saveButton.disabled = false;
        });
    });
    
    // Confirm delete button
    document.getElementById('confirmDeleteUser').addEventListener('click', function() {
        const deleteButton = this;
        const originalText = deleteButton.innerHTML;
        deleteButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Deleting...';
        deleteButton.disabled = true;
        
        // AJAX call to delete user
        fetch('delete_user.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${userToDeleteId}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                deleteUserModal.hide();
                showAlert('User deleted successfully!', 'success');
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('Error deleting user. Please try again.', 'error');
        })
        .finally(() => {
            deleteButton.innerHTML = originalText;
            deleteButton.disabled = false;
        });
    });
    
    // Confirm status change button
    document.getElementById('confirmStatusChange').addEventListener('click', function() {
        const statusButton = this;
        const originalText = statusButton.innerHTML;
        statusButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Updating...';
        statusButton.disabled = true;
        
        const newStatus = statusAction === 'deactivate' ? 'inactive' : 'active';
        
        // AJAX call to change user status
        fetch('update_user_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=${userToStatusId}&status=${newStatus}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                statusUserModal.hide();
                showAlert(`User ${statusAction}d successfully!`, 'success');
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('Error: ' + data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert(`Error ${statusAction}ing user. Please try again.`, 'error');
        })
        .finally(() => {
            statusButton.innerHTML = originalText;
            statusButton.disabled = false;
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