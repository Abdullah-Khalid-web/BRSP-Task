<?php
session_start();
include('db_connection.php');

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $company_id = $_POST['id'] ?? '';
        $name = $_POST['name'] ?? '';
        $email = $_POST['email'] ?? '';
        $status = $_POST['status'] ?? 'active';

        // Validate inputs
        if (empty($company_id) || empty($name) || empty($email)) {
            $response['message'] = 'All fields are required';
            echo json_encode($response);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Please enter a valid email address';
            echo json_encode($response);
            exit;
        }

        // Check if email already exists (excluding current company)
        $check_sql = "SELECT id FROM companies WHERE email = ? AND id != ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->execute([$email, $company_id]);
        
        if ($check_stmt->rowCount() > 0) {
            $response['message'] = 'Email already exists';
            echo json_encode($response);
            exit;
        }

        // Handle file upload if new logo is provided
        $logo_path = null;
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../assets/img/companies/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $file_extension = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            $file_size = $_FILES['logo']['size'];
            $max_file_size = 2 * 1024 * 1024; // 2MB
            
            if (!in_array(strtolower($file_extension), $allowed_extensions)) {
                $response['message'] = 'Only JPG, JPEG, PNG, and GIF files are allowed';
                echo json_encode($response);
                exit;
            }
            
            if ($file_size > $max_file_size) {
                $response['message'] = 'File size must be less than 2MB';
                echo json_encode($response);
                exit;
            }
            
            $logo_name = uniqid() . '_' . time() . '.' . $file_extension;
            $logo_path = $upload_dir . $logo_name;
            
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $logo_path)) {
                $logo_path = 'assets/img/companies/' . $logo_name;
                
                // Get old logo path to delete it
                $old_logo_sql = "SELECT logo FROM companies WHERE id = ?";
                $old_logo_stmt = $conn->prepare($old_logo_sql);
                $old_logo_stmt->execute([$company_id]);
                $old_company = $old_logo_stmt->fetch(PDO::FETCH_ASSOC);
                
                // Delete old logo file if exists
                if ($old_company['logo'] && file_exists('../' . $old_company['logo'])) {
                    unlink('../' . $old_company['logo']);
                }
            } else {
                $response['message'] = 'Failed to upload logo';
                echo json_encode($response);
                exit;
            }
        }

        // Update company
        if ($logo_path) {
            $sql = "UPDATE companies SET name = ?, email = ?, logo = ?, status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $email, $logo_path, $status, $company_id]);
        } else {
            $sql = "UPDATE companies SET name = ?, email = ?, status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $email, $status, $company_id]);
        }

        $response['success'] = true;
        $response['message'] = 'Company updated successfully';

    } catch (PDOException $e) {
        $response['message'] = 'Database error: ' . $e->getMessage();
    } catch (Exception $e) {
        $response['message'] = 'Error: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'Invalid request method';
}

echo json_encode($response);
?>