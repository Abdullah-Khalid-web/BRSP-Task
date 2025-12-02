<?php include('header.php');
include('nav.php');
include('sidebar.php')?>






<main class="app-main">
    <div class="app-wrapper">
        <div class="app-content pt-3 p-md-3 p-lg-4">
            <div class="container-xl">
                <div class="row g-3 mb-4 align-items-center justify-content-center">
                    <div class="col-auto">
                        <h1 class="app-page-title">Access Denied</h1>
                    </div>
                </div>
                <div class="row justify-content-center">
                    <div class="col-md-8">
                        <div class="alert alert-danger text-center" role="alert">
                            <h4 class="alert-heading">Access Denied</h4>
                            <p>You do not have permission to access this page.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-primary">Go to Home Page</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php include('footer.php')?>