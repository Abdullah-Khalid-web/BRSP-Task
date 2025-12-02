<?php include('header.php')?>
<?php include('nav.php')?>
<?php include('sidebar.php')?>

<?php
// Dashboard routing logic
echo $company_type;
if ($is_superadmin) {
    include('superadmin-dashboard.php');
} elseif ($company_type == 'tendor') {
    include('tendor-dashboard.php');
} elseif ($company_type == 'pos') {
    include('pos-dashboard.php');
    // include('tendor-dashboard.php');
    // include('consultant-dashboard.php');
} else {
    include('consultant-dashboard.php');
    // Default to consultant dashboard
}
?>

<?php include('footer.php')?>