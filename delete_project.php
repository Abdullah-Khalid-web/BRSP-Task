<?php

include('header.php');
$id = intval($_GET['id'] ?? 0);  // Convert to integer

if($role == 'admin') {
    $stmt = $conn->prepare("DELETE FROM consultant_projects WHERE id = ? AND company_id = ?");
    $stmt->execute([$id, $company['id']]); // Combine parameters into a single array
    header('Location: consultant-dashboard.php?msg=Project+deleted+successfully');
    exit();
} else {
    header('Location: access_denied.php');
    exit();
}

?>