<?php
// api/notifications.php – Student notifications
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

if (!isset($_SESSION['student'])) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }

$sid    = $_SESSION['student']['id'];
$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

// ── LIST notifications ──────────────────────────────────────
if ($action === 'list') {
    $stmt = $conn->prepare("SELECT * FROM notifications WHERE student_id=? ORDER BY created_at DESC LIMIT 50");
    $stmt->bind_param('s',$sid);
    $stmt->execute();
    $rows  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $unread= array_reduce($rows, fn($c,$n) => $c + ($n['is_read'] ? 0 : 1), 0);
    echo json_encode(['success'=>true,'data'=>$rows,'unread'=>$unread]); exit;
}

// ── MARK ALL READ ───────────────────────────────────────────
if ($action === 'mark_read') {
    $conn->query("UPDATE notifications SET is_read=1 WHERE student_id='{$conn->real_escape_string($sid)}'");
    echo json_encode(['success'=>true]); exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
