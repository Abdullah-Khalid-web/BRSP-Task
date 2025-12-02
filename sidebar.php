
<!--begin::Sidebar-->
<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
    <!--begin::Sidebar Brand-->
    <div class="sidebar-brand">
        <!--begin::Brand Link-->
        <a href="dashboard.php" class="brand-link">
            <!--begin::Brand Image-->
            <img src="assests/img/logo.jpg" alt="AdminLTE Logo" class="brand-image opacity-75 shadow" />
            <!--end::Brand Image-->
            <!--begin::Brand Text-->
            <span class="brand-text fw-light">BRSP</span>
            <!--end::Brand Text-->
        </a>
        <!--end::Brand Link-->
    </div>
    <!--end::Sidebar Brand-->
    
    <!--begin::Sidebar Wrapper-->
    <div class="sidebar-wrapper">
        <nav class="mt-2">
            <!--begin::Sidebar Menu-->
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="navigation"
                aria-label="Main navigation" data-accordion="false" id="navigation">
                
                <!-- Dashboard - Visible to all roles -->
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                        <i class="nav-icon bi bi-speedometer"></i>
                        <p>Dashboard</p>
                    </a>
                </li>

                <!-- Company Management - Only for Super Admin -->
                <?php if($is_superadmin): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-building"></i>
                        <p>
                            Company
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="company_add.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'company_add.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-plus-circle"></i>
                                <p>Add Company</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="view_company.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'view_company.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-list-ul"></i>
                                <p>Manage Companies</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>

                <!-- User Management - For Super Admin and Admin -->
                <?php if($is_admin): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Users
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="add_user.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'add_user.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add User</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="view_user.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'view_user.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Manage Users</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>

                <!-- User Management - For Super Admin and Admin -->
                <?php if($role == "admin"): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Reports
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="add_doc.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'add_user.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add Doc</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="view_doc.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'view_user.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Manage Doc</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>

                <!--  Management - For Admin AND user -->
                <?php if($company_type == 'consultant'): ?>
                <?php if($role == 'admin' || $role == 'user' ): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Project Management
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="add_project.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'add_project.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add Project</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="view_projects.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'view_user.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>View Project</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>
                <?php endif; ?>

                <!--  Management - For Admin AND user -->
                <?php if($company_type == 'pos'): ?>
                <?php if($role == 'admin' || $role == 'user' ): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Product Management
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="products.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Products</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="stock_in.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Add Stock</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="product_ledger.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Product ledger</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="products_list.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Product List</p>
                            </a>
                        </li>
                    </ul>
                </li>
                
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Sales Management
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="sales.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add Sale</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="bills.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Bills</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="reports.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Sales Report</p>
                            </a>
                        </li>
                    </ul>
                </li>
                
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Vendor Management
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="vendors.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add Vendors</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="vendor_payments.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Vendor payments</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="vendor_ledger.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Vendor ledger</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="vendor_purchases.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Details</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>
                <?php endif; ?>

                <!--  Management - For Admin AND user -->
                <?php if($company_type == 'tendor'): ?>
                <?php if($role == 'admin' || $role == 'user' ): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people"></i>
                        <p>
                            Tendor Management
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="add_tendor.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-person-plus"></i>
                                <p>Add Tendor</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="view_tendors.php" class="nav-link <?php ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>View Tendor</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>
                <?php endif; ?>

                <!-- Role Management - Only for Super Admin -->
                <?php if($is_superadmin): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-shield-check"></i>
                        <p>
                            Roles & Permissions
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="add_role.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'add_role.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-plus-circle"></i>
                                <p>Add Roles</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="mange_role.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'mange_role.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>Manage Roles</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="add_role_premission.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'add_role_premission.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-key"></i>
                                <p>Add Role Permission</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage_role_per.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'manage_role_per.php' ? 'active' : ''; ?>">
                                <i class="nav-icon bi bi-list-check"></i>
                                <p>Manage Role Permissions</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>

            </ul>
            <!--end::Sidebar Menu-->
        </nav>
    </div>
    <!--end::Sidebar Wrapper-->
</aside>
<!--end::Sidebar-->