<?php
// api/auth.php – Login / Logout / Session check
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {

    // ── LOGIN ─────────────────────────────────────────────
    case 'login':
        $id  = trim($_POST['id'] ?? '');
        $pw  = $_POST['password'] ?? '';
        if (!$id || !$pw) { echo json_encode(['success'=>false,'error'=>'Missing credentials']); exit; }

        // 1. Check admins table
        $stmt = $conn->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();
        if ($admin) {
            $ok = password_verify($pw, $admin['password']);
            if (!$ok && $admin['password'] === $pw) {
                // Plain text in DB → upgrade to hash
                $ok = true;
                $hash = password_hash($pw, PASSWORD_DEFAULT);
                $conn->query("UPDATE admins SET password='$hash' WHERE id={$admin['id']}");
            }
            if ($ok) {
                $_SESSION['admin'] = ['id'=>$admin['id'],'username'=>$admin['username']];
                echo json_encode(['success'=>true,'role'=>'admin']);
                exit;
            }
        }

        // 2. Check students table
        $stmt = $conn->prepare("SELECT id,firstname,lastname,middlename,course,year_level,email,address,password,sessions_left,avatar FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if ($user) {
            $ok = password_verify($pw, $user['password']);
            if (!$ok && $user['password'] === $pw) {
                $ok = true;
                $hash = password_hash($pw, PASSWORD_DEFAULT);
                $eid = $conn->real_escape_string($id);
                $conn->query("UPDATE users SET password='$hash' WHERE id='$eid'");
            }
            if ($ok) {
                $_SESSION['student'] = [
                    'id'         => $user['id'],
                    'firstname'  => $user['firstname'],
                    'lastname'   => $user['lastname'],
                    'middlename' => $user['middlename'],
                    'course'     => $user['course'],
                    'level'      => $user['year_level'],
                    'email'      => $user['email'],
                    'address'    => $user['address'],
                    'sessions'   => $user['sessions_left'],
                    'avatar'     => $user['avatar'],
                ];
                $out = $_SESSION['student'];
                echo json_encode(['success'=>true,'role'=>'student','user'=>$out]);
                exit;
            }
        }

        echo json_encode(['success'=>false,'error'=>'Invalid ID Number or Password.']);
        break;

    // ── LOGOUT ────────────────────────────────────────────
    case 'logout':
        session_unset();
        session_destroy();
        echo json_encode(['success'=>true]);
        break;

    // ── CHECK SESSION (student or admin) ──────────────────
    case 'check':
        if (isset($_SESSION['student'])) {
            $sid  = $_SESSION['student']['id'];
            $stmt = $conn->prepare("SELECT id,firstname,lastname,middlename,course,year_level,email,address,sessions_left,avatar FROM users WHERE id=? LIMIT 1");
            $stmt->bind_param('s', $sid);
            $stmt->execute();
            $u = $stmt->get_result()->fetch_assoc();
            if ($u) {
                $_SESSION['student'] = [
                    'id'=>$u['id'],'firstname'=>$u['firstname'],'lastname'=>$u['lastname'],
                    'middlename'=>$u['middlename'],'course'=>$u['course'],'level'=>$u['year_level'],
                    'email'=>$u['email'],'address'=>$u['address'],'sessions'=>$u['sessions_left'],'avatar'=>$u['avatar']
                ];
                echo json_encode(['success'=>true,'role'=>'student','user'=>$_SESSION['student']]);
            } else {
                session_destroy();
                echo json_encode(['success'=>false]);
            }
        } elseif (isset($_SESSION['admin'])) {
            echo json_encode(['success'=>true,'role'=>'admin','user'=>$_SESSION['admin']]);
        } else {
            echo json_encode(['success'=>false]);
        }
        break;

    // ── CHECK ADMIN ONLY ──────────────────────────────────
    case 'check_admin':
        if (isset($_SESSION['admin'])) {
            echo json_encode(['success'=>true,'user'=>$_SESSION['admin']]);
        } else {
            echo json_encode(['success'=>false]);
        }
        break;

    // ── RESET PASSWORD ──────────────────────────────────────
    case 'reset_password':
        $id = trim($_POST['id'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $new_pw = $_POST['new_password'] ?? '';
        if (!$id || !$email || !$new_pw) {
            echo json_encode(['success'=>false,'error'=>'All fields are required.']);
            exit;
        }
        if (strlen($new_pw) < 6) {
            echo json_encode(['success'=>false,'error'=>'New password must be at least 6 characters.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT id FROM users WHERE id=? AND email=? LIMIT 1");
        $stmt->bind_param('ss', $id, $email);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $hash = password_hash($new_pw, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $upd->bind_param('ss', $hash, $id);
            $upd->execute();
            echo json_encode(['success'=>true]);
        } else {
            echo json_encode(['success'=>false,'error'=>'ID Number and Email do not match.']);
        }
        break;

    default:
        echo json_encode(['success'=>false,'error'=>'Unknown action']);
}
