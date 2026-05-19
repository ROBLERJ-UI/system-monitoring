<?php
// api/register.php – Student self-registration
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'error'=>'Method not allowed']); exit;
}

$id         = trim($_POST['id'] ?? '');
$firstname  = trim($_POST['firstname'] ?? '');
$lastname   = trim($_POST['lastname'] ?? '');
$middlename = trim($_POST['middlename'] ?? '');
$course     = trim($_POST['course'] ?? '');
$level      = intval($_POST['level'] ?? 1);
$email      = trim($_POST['email'] ?? '');
$address    = trim($_POST['address'] ?? '');
$password   = $_POST['password'] ?? '';
$confirm    = $_POST['confirm'] ?? '';

if (!$id || !$firstname || !$lastname || !$course || !$email || !$password) {
    echo json_encode(['success'=>false,'error'=>'All required fields must be filled.']); exit;
}
if (strlen($password) < 6) {
    echo json_encode(['success'=>false,'error'=>'Password must be at least 6 characters.']); exit;
}
if ($password !== $confirm) {
    echo json_encode(['success'=>false,'error'=>'Passwords do not match.']); exit;
}

// Check duplicate ID
$stmt = $conn->prepare("SELECT id FROM users WHERE id=? LIMIT 1");
$stmt->bind_param('s',$id); $stmt->execute(); $stmt->store_result();
if ($stmt->num_rows > 0) { echo json_encode(['success'=>false,'error'=>'ID Number already registered.']); exit; }

// Check duplicate email
$stmt = $conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
$stmt->bind_param('s',$email); $stmt->execute(); $stmt->store_result();
if ($stmt->num_rows > 0) { echo json_encode(['success'=>false,'error'=>'Email already in use.']); exit; }

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO users (id,firstname,lastname,middlename,course,year_level,email,address,password,sessions_left) VALUES (?,?,?,?,?,?,?,?,?,30)");
$stmt->bind_param('sssssisss', $id,$firstname,$lastname,$middlename,$course,$level,$email,$address,$hash);

if ($stmt->execute()) {
    echo json_encode(['success'=>true,'message'=>'Registration successful!']);
} else {
    echo json_encode(['success'=>false,'error'=>'Registration failed. Please try again.']);
}
