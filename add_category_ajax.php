<?php
session_start();
include('db_connection.php');

header('Content-Type: application/json');

// Check if user is logged in
if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $company_id = $_POST['company_id'] ?? $_SESSION['company_id'];
    $user_id = $_POST['user_id'] ?? $_SESSION['user_id'];
    $category_name = $_POST['category_name'] ?? '';
    
    if(empty($category_name)) {
        echo json_encode(['success' => false, 'message' => 'Category name is required']);
        exit();
    }
    
    try {
        // Insert new category into lookup table
        $stmt = $conn->prepare("
            INSERT INTO lookup (company_id, user_id, name, status) 
            VALUES (?, ?, ?, 'active')
        ");
        
        $result = $stmt->execute([
            $company_id,
            $user_id,
            $category_name
        ]);

        if($result) {
            $category_id = $conn->lastInsertId();
            echo json_encode([
                'success' => true, 
                'message' => 'Category added successfully',
                'category_id' => $category_id
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to add category']);
        }

    } catch(PDOException $e) {
        if($e->getCode() == '23000') {
            echo json_encode(['success' => false, 'message' => 'Category already exists']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>