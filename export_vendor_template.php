<?php
include('header.php');

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="vendor_import_template.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['name', 'email', 'phone', 'cnic', 'address']);

// Add some example rows
fputcsv($output, ['Vendor One', 'vendor1@email.com', '123-456-7890', '12345-6789012-3', '123 Main Street']);
fputcsv($output, ['Vendor Two', 'vendor2@email.com', '098-765-4321', '98765-4321098-7', '456 Oak Avenue']);

fclose($output);
exit;