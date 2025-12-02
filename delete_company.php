<?php
session_start();
include('db_connection.php');

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $company_id = $_POST['id'] ?? '';

        if (empty($company_id)) {
            $response['message'] = 'Company ID is required';
            echo json_encode($response);
            exit;
        }

        // Start transaction
        $conn->beginTransaction();

        // Get company logo path to delete file
        $logo_sql = "SELECT logo FROM companies WHERE id = ?";
        $logo_stmt = $conn->prepare($logo_sql);
        $logo_stmt->execute([$company_id]);
        $company = $logo_stmt->fetch(PDO::FETCH_ASSOC);

        // Delete associated users first (due to foreign key constraints)
        $delete_users_sql = "DELETE FROM users WHERE company_id = ?";
        $delete_users_stmt = $conn->prepare($delete_users_sql);
        $delete_users_stmt->execute([$company_id]);

        // Delete company
        $delete_company_sql = "DELETE FROM companies WHERE id = ?";
        $delete_company_stmt = $conn->prepare($delete_company_sql);
        $delete_company_stmt->execute([$company_id]);

        // Delete logo file if exists
        if ($company['logo'] && file_exists('../' . $company['logo'])) {
            unlink('../' . $company['logo']);
        }

        // Commit transaction
        $conn->commit();

        $response['success'] = true;
        $response['message'] = 'Company and associated users deleted successfully';

    } catch (PDOException $e) {
        $conn->rollBack();
        $response['message'] = 'Database error: ' . $e->getMessage();
    } catch (Exception $e) {
        $conn->rollBack();
        $response['message'] = 'Error: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'Invalid request method';
}

echo json_encode($response);
?>