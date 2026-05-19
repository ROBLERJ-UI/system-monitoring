<?php
// api/students.php – Admin CRUD for students + avatar update
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

// Guard: admin only (except update_profile & update_avatar which need student session)
$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');
$isAdmin   = isset($_SESSION['admin']);
$isStudent = isset($_SESSION['student']);

$adminActions = ['list','add','edit','delete','reset_sessions','get'];
if (in_array($action, $adminActions) && !$isAdmin) {
    echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
}
if (in_array($action, ['update_profile','update_avatar']) && !$isStudent) {
    echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
}

// ── LIST ──────────────────────────────────────────────────
if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = '%' . ($conn->real_escape_string($_GET['q'] ?? '')) . '%';
    $stmt = $conn->prepare("SELECT id,firstname,lastname,middlename,course,year_level,email,address,sessions_left FROM users WHERE id LIKE ? OR firstname LIKE ? OR lastname LIKE ? ORDER BY lastname ASC");
    $stmt->bind_param('sss',$q,$q,$q);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── GET ONE STUDENT ───────────────────────────────────────
if ($action === 'get') {
    $id = $_GET['id'] ?? '';
    $stmt = $conn->prepare("SELECT id,firstname,lastname,middlename,course,year_level,email,address,sessions_left FROM users WHERE id=? LIMIT 1");
    $stmt->bind_param('s',$id); $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    echo json_encode(['success'=>(bool)$row,'data'=>$row]); exit;
}

// ── ADD STUDENT (admin) ───────────────────────────────────
if ($action === 'add') {
    $id=$_POST['id']??''; $fn=$_POST['firstname']??''; $ln=$_POST['lastname']??'';
    $mn=$_POST['middlename']??''; $course=$_POST['course']??''; $level=intval($_POST['level']??1);
    $email=$_POST['email']??''; $addr=$_POST['address']??''; $pw=$_POST['password']??'';
    $sess=intval($_POST['sessions']??30);
    if (!$id||!$fn||!$ln||!$email||!$pw) { echo json_encode(['success'=>false,'error'=>'Missing required fields']); exit; }
    if (strlen($pw)<6) { echo json_encode(['success'=>false,'error'=>'Password min 6 chars']); exit; }
    $chk=$conn->prepare("SELECT id FROM users WHERE id=? LIMIT 1"); $chk->bind_param('s',$id); $chk->execute(); $chk->store_result();
    if ($chk->num_rows>0) { echo json_encode(['success'=>false,'error'=>'ID already exists']); exit; }
    $hash=password_hash($pw,PASSWORD_DEFAULT);
    $stmt=$conn->prepare("INSERT INTO users (id,firstname,lastname,middlename,course,year_level,email,address,password,sessions_left) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $stmt->bind_param('sssssisssi',$id,$fn,$ln,$mn,$course,$level,$email,$addr,$hash,$sess);
    if ($stmt->execute()) { echo json_encode(['success'=>true]); } else { echo json_encode(['success'=>false,'error'=>$conn->error]); }
    exit;
}

// ── EDIT STUDENT (admin) ──────────────────────────────────
if ($action === 'edit') {
    $id=$_POST['id']??''; $fn=$_POST['firstname']??''; $ln=$_POST['lastname']??'';
    $mn=$_POST['middlename']??''; $course=$_POST['course']??''; $level=intval($_POST['level']??1);
    $email=$_POST['email']??''; $addr=$_POST['address']??''; $sess=intval($_POST['sessions']??30);
    if (!$id||!$fn||!$ln||!$email) { echo json_encode(['success'=>false,'error'=>'Missing required fields']); exit; }
    $stmt=$conn->prepare("UPDATE users SET firstname=?,lastname=?,middlename=?,course=?,year_level=?,email=?,address=?,sessions_left=? WHERE id=?");
    $stmt->bind_param('ssssissis',$fn,$ln,$mn,$course,$level,$email,$addr,$sess,$id);
    if ($stmt->execute()) { echo json_encode(['success'=>true]); } else { echo json_encode(['success'=>false,'error'=>$conn->error]); }
    exit;
}

// ── DELETE STUDENT ─────────────────────────────────────────
if ($action === 'delete') {
    $id = $_POST['id'] ?? '';
    $stmt=$conn->prepare("DELETE FROM users WHERE id=?"); $stmt->bind_param('s',$id); $stmt->execute();
    echo json_encode(['success'=>true]); exit;
}

// ── RESET ALL SESSIONS ─────────────────────────────────────
if ($action === 'reset_sessions') {
    $conn->query("UPDATE users SET sessions_left=30");
    echo json_encode(['success'=>true]); exit;
}

// ── UPDATE PROFILE (student self-edit) ────────────────────
if ($action === 'update_profile') {
    $sid = $_SESSION['student']['id'];
    $fn=$_POST['firstname']??''; $ln=$_POST['lastname']??'';
    $mn=$_POST['middlename']??''; $course=$_POST['course']??'';
    $level=intval($_POST['level']??1); $email=$_POST['email']??''; $addr=$_POST['address']??'';
    if (!$fn||!$ln||!$email) { echo json_encode(['success'=>false,'error'=>'Missing fields']); exit; }
    $stmt=$conn->prepare("UPDATE users SET firstname=?,lastname=?,middlename=?,course=?,year_level=?,email=?,address=? WHERE id=?");
    $stmt->bind_param('ssssisss',$fn,$ln,$mn,$course,$level,$email,$addr,$sid);
    if ($stmt->execute()) {
        // Refresh session
        $_SESSION['student']['firstname']=$fn; $_SESSION['student']['lastname']=$ln;
        $_SESSION['student']['middlename']=$mn; $_SESSION['student']['course']=$course;
        $_SESSION['student']['level']=$level; $_SESSION['student']['email']=$email;
        $_SESSION['student']['address']=$addr;
        echo json_encode(['success'=>true]);
    } else { echo json_encode(['success'=>false,'error'=>$conn->error]); }
    exit;
}

// ── UPDATE AVATAR (student) ────────────────────────────────
if ($action === 'update_avatar') {
    $sid    = $_SESSION['student']['id'];
    $avatar = $_POST['avatar'] ?? '';
    if (!$avatar) { echo json_encode(['success'=>false,'error'=>'No avatar data']); exit; }
    $stmt = $conn->prepare("UPDATE users SET avatar=? WHERE id=?");
    $stmt->bind_param('ss',$avatar,$sid);
    if ($stmt->execute()) {
        $_SESSION['student']['avatar'] = $avatar;
        echo json_encode(['success'=>true]);
    } else { echo json_encode(['success'=>false,'error'=>$conn->error]); }
    exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
