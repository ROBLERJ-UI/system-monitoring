<?php
error_reporting(0);
ini_set('display_errors', 0);
ob_start();
header('Content-Type: application/json');
require_once 'db.php';
session_start();

$action = $_GET['action'] ?? '';

if ($action === 'list') {
    try {
        $res = $conn->query("SELECT * FROM software ORDER BY created_at DESC");
        $software = [];
        while ($row = $res->fetch_assoc()) {
            $id = $row['id'];
            $stmtLabs = $conn->prepare("SELECT lab_name FROM software_labs WHERE software_id = ?");
            $stmtLabs->bind_param('i', $id);
            $stmtLabs->execute();
            $labRes = $stmtLabs->get_result();
            $row['labs'] = [];
            while ($lRow = $labRes->fetch_array()) {
                $row['labs'][] = $lRow[0];
            }
            $software[] = $row;
        }
        ob_clean();
        echo json_encode(['success' => true, 'data' => $software]);
        exit;
    } catch (Exception $e) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
} 

elseif ($action === 'add') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ob_clean();
        echo json_encode(['success' => false, 'error' => 'Invalid method']);
        exit;
    }

    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $description = $_POST['description'] ?? '';
    $labs = isset($_POST['labs']) ? explode(',', $_POST['labs']) : [];

    // Check if POST was truncated due to post_max_size
    if (empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => 'The uploaded file exceeds the server\'s post_max_size limit (40MB).']);
        exit;
    }

    if (!$name || !$category) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => 'Name and Category are required']);
        exit;
    }

    $filePath = '';
    if (isset($_FILES['file'])) {
        if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE) {
            ob_clean();
            echo json_encode(['success' => false, 'error' => 'The file exceeds the upload_max_filesize limit (40MB).']);
            exit;
        }
        
        if ($_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../uploads/software/';
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);
            
            $fileName = time() . '_' . basename($_FILES['file']['name']);
            $targetFile = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['file']['tmp_name'], $targetFile)) {
                $filePath = 'uploads/software/' . $fileName;
            }
        }
    }

    try {
        $conn->begin_transaction();
        
        $stmt = $conn->prepare("INSERT INTO software (name, category, description, file_path) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssss', $name, $category, $description, $filePath);
        $stmt->execute();
        $softwareId = $conn->insert_id;

        if (!empty($labs)) {
            $stmtLab = $conn->prepare("INSERT INTO software_labs (software_id, lab_name) VALUES (?, ?)");
            foreach ($labs as $lab) {
                $labName = trim($lab);
                $stmtLab->bind_param('is', $softwareId, $labName);
                $stmtLab->execute();
            }
        }

        $conn->commit();
        ob_clean();
        echo json_encode(['success' => true, 'message' => 'Software added successfully']);
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        ob_clean();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

elseif ($action === 'delete') {
    $id = $_POST['id'] ?? '';
    if (!$id) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => 'ID is required']);
        exit;
    }

    try {
        // Get file path to delete file
        $stmtFile = $conn->prepare("SELECT file_path FROM software WHERE id = ?");
        $stmtFile->bind_param('i', $id);
        $stmtFile->execute();
        $file = $stmtFile->get_result()->fetch_assoc();
        
        if ($file && $file['file_path']) {
            $fullPath = '../' . $file['file_path'];
            if (file_exists($fullPath)) @unlink($fullPath);
        }

        $stmt = $conn->prepare("DELETE FROM software WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        
        ob_clean();
        echo json_encode(['success' => true, 'message' => 'Software deleted successfully']);
        exit;
    } catch (Exception $e) {
        ob_clean();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

else {
    ob_clean();
    echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
?>
