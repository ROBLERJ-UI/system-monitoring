<?php
// api/announcements.php – Announcements CRUD
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Credentials: true');
require_once 'db.php';

$isAdmin   = isset($_SESSION['admin']);
$isStudent = isset($_SESSION['student']);

$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

// ── LIST (students & admin can read) ───────────────────────
if ($action === 'list') {
    if (!$isAdmin && !$isStudent) {
        echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
    }
    $rows = $conn->query("SELECT * FROM announcements ORDER BY posted_at DESC")->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── ADD (admin only) ───────────────────────────────────────
if ($action === 'add') {
    if (!$isAdmin) {
        echo json_encode(['success'=>false,'error'=>'Unauthorized – admin session not found. Please re-login.']);
        exit;
    }
    $content = trim($_POST['content'] ?? '');
    if (!$content) {
        echo json_encode(['success'=>false,'error'=>'Content is required']); exit;
    }
    $stmt = $conn->prepare("INSERT INTO announcements (content, author) VALUES (?, 'Admin')");
    $stmt->bind_param('s', $content);
    if (!$stmt->execute()) {
        echo json_encode(['success'=>false,'error'=>'DB error: '.$conn->error]); exit;
    }

    // Push notification to ALL students
    $students = $conn->query("SELECT id FROM users")->fetch_all(MYSQLI_ASSOC);
    $title    = 'New Announcement';
    $preview  = mb_strlen($content) > 80 ? mb_substr($content,0,80).'…' : $content;
    $nStmt    = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'announce',?,?)");
    foreach ($students as $s) {
        $nStmt->bind_param('sss', $s['id'], $title, $preview);
        $nStmt->execute();
    }
    echo json_encode(['success'=>true]); exit;
}

// ── DELETE (admin only) ────────────────────────────────────
if ($action === 'delete') {
    if (!$isAdmin) {
        echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
    }
    $id = intval($_POST['id'] ?? 0);
    $conn->query("DELETE FROM announcements WHERE id=$id");
    echo json_encode(['success'=>true]); exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
