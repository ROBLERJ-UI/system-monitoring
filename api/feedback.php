<?php
// api/feedback.php – Feedback CRUD
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

$isAdmin   = isset($_SESSION['admin']);
$isStudent = isset($_SESSION['student']);
if (!$isAdmin && !$isStudent) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }

$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

// ── LIST ALL (admin) ───────────────────────────────────────
if ($action === 'list') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $q = '%' . ($conn->real_escape_string($_GET['q'] ?? '')) . '%';
    $stmt = $conn->prepare(
        "SELECT f.*, s.lab, s.purpose FROM feedback f
         LEFT JOIN sitins s ON f.sit_id = s.sit_id
         WHERE f.student_id LIKE ? OR f.student_name LIKE ? OR s.lab LIKE ?
         ORDER BY f.submitted_at DESC"
    );
    $stmt->bind_param('sss',$q,$q,$q);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── MY FEEDBACK (student – check which sit-ins have feedback) ─
if ($action === 'my_feedback') {
    if (!$isStudent) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sid  = $_SESSION['student']['id'];
    $stmt = $conn->prepare("SELECT sit_id,rating,comment,submitted_at FROM feedback WHERE student_id=?");
    $stmt->bind_param('s',$sid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── SUBMIT FEEDBACK (student) ──────────────────────────────
if ($action === 'submit') {
    if (!$isStudent) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sid    = $_SESSION['student']['id'];
    $name   = $_SESSION['student']['firstname'] . ' ' . $_SESSION['student']['lastname'];
    $sitId  = trim($_POST['sit_id'] ?? '');
    $rating = intval($_POST['rating'] ?? 0);
    $comment= trim($_POST['comment'] ?? '');
    if (!$sitId || $rating < 1 || $rating > 5) { echo json_encode(['success'=>false,'error'=>'Invalid data']); exit; }

    // Verify sit-in belongs to student and is Done
    $chk=$conn->prepare("SELECT sit_id FROM sitins WHERE sit_id=? AND student_id=? AND status='Done' LIMIT 1");
    $chk->bind_param('ss',$sitId,$sid); $chk->execute(); $chk->store_result();
    if ($chk->num_rows === 0) { echo json_encode(['success'=>false,'error'=>'Sit-in not eligible for feedback']); exit; }

    // Check already submitted
    $chk2=$conn->prepare("SELECT id FROM feedback WHERE sit_id=? LIMIT 1");
    $chk2->bind_param('s',$sitId); $chk2->execute(); $chk2->store_result();
    if ($chk2->num_rows > 0) { echo json_encode(['success'=>false,'error'=>'Feedback already submitted']); exit; }

    $stmt=$conn->prepare("INSERT INTO feedback (sit_id,student_id,student_name,rating,comment) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sssis',$sitId,$sid,$name,$rating,$comment);
    if ($stmt->execute()) { echo json_encode(['success'=>true]); }
    else { echo json_encode(['success'=>false,'error'=>$conn->error]); }
    exit;
}

// ── DELETE FEEDBACK (admin) ────────────────────────────────
if ($action === 'delete') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $id = intval($_POST['id'] ?? 0);
    $conn->query("DELETE FROM feedback WHERE id=$id");
    echo json_encode(['success'=>true]); exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
