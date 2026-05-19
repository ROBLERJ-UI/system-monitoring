<?php
// api/sitins.php – Sit-in CRUD
session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');
require_once 'db.php';

$isAdmin   = isset($_SESSION['admin']);
$isStudent = isset($_SESSION['student']);

$action = $_GET['action'] ?? ($_POST['action'] ?? 'active');

// ── LEADERBOARD (public – shown on login page too) ────────
if ($action === 'leaderboard') {
    $filter = $_GET['filter'] ?? 'overall';
    $where = "WHERE s.status='Done' AND s.time_out IS NOT NULL";
    if ($filter === 'today') {
        $where .= " AND DATE(s.time_in) = CURDATE()";
    } else if ($filter === 'week') {
        $where .= " AND YEARWEEK(s.time_in, 1) = YEARWEEK(CURDATE(), 1)";
    }
    $sql = "
        SELECT u.id, CONCAT(u.firstname, ' ', u.lastname) AS name,
               u.course, u.avatar,
               SUM(TIMESTAMPDIFF(MINUTE, s.time_in, s.time_out)) / 60.0 AS total_hours
        FROM users u JOIN sitins s ON u.id = s.student_id
        $where
        GROUP BY u.id ORDER BY total_hours DESC LIMIT 10
    ";
    $rows = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$row) { $row['total_hours'] = number_format((float)$row['total_hours'], 1); }
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

if (!$isAdmin && !$isStudent) {
    echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
}


// ── ACTIVE SIT-INS (admin) ───────────────────────────────
if ($action === 'active') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $q = '%' . ($conn->real_escape_string($_GET['q'] ?? '')) . '%';
    $stmt = $conn->prepare("SELECT * FROM sitins WHERE status='Active' AND (student_id LIKE ? OR student_name LIKE ?) ORDER BY time_in DESC");
    $stmt->bind_param('ss',$q,$q);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── ALL SIT-INS (admin – records/reports) ────────────────
if ($action === 'all') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $q    = '%' . ($conn->real_escape_string($_GET['q'] ?? '')) . '%';
    $date = $conn->real_escape_string($_GET['date'] ?? '');
    $sql  = "SELECT * FROM sitins WHERE (student_id LIKE ? OR student_name LIKE ?)";
    $params = [$q,$q]; $types = 'ss';
    if ($date) { $sql .= " AND DATE(time_in)=?"; $params[]=$date; $types.='s'; }
    $sql .= " ORDER BY time_in DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types,...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── STUDENT HISTORY ───────────────────────────────────────
if ($action === 'history') {
    $sid = $isStudent ? $_SESSION['student']['id'] : ($conn->real_escape_string($_GET['student_id'] ?? ''));
    $stmt = $conn->prepare("SELECT * FROM sitins WHERE student_id=? ORDER BY time_in DESC");
    $stmt->bind_param('s',$sid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── STATS (admin dashboard) ────────────────────────────────
if ($action === 'stats') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $active = $conn->query("SELECT COUNT(*) AS c FROM sitins WHERE status='Active'")->fetch_assoc()['c'];
    $total  = $conn->query("SELECT COUNT(*) AS c FROM sitins")->fetch_assoc()['c'];
    $today  = date('Y-m-d');
    $doneToday = $conn->query("SELECT COUNT(*) AS c FROM sitins WHERE status='Done' AND DATE(time_in)='$today'")->fetch_assoc()['c'];
    $users  = $conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
    echo json_encode(['success'=>true,'active'=>$active,'total'=>$total,'doneToday'=>$doneToday,'users'=>$users]); exit;
}

// ── REGISTER SIT-IN (admin) ────────────────────────────────
if ($action === 'register') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sid     = trim($_POST['student_id'] ?? '');
    $purpose = trim($_POST['purpose'] ?? '');
    $lab     = trim($_POST['lab'] ?? '');
    if (!$sid||!$purpose||!$lab) { echo json_encode(['success'=>false,'error'=>'Missing fields']); exit; }

    // Get student
    $stmt=$conn->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
    $stmt->bind_param('s',$sid); $stmt->execute();
    $user=$stmt->get_result()->fetch_assoc();
    if (!$user) { echo json_encode(['success'=>false,'error'=>'Student not found']); exit; }
    if ($user['sessions_left'] <= 0) { echo json_encode(['success'=>false,'error'=>'No remaining sessions']); exit; }

    // Check already active
    $chk=$conn->prepare("SELECT sit_id FROM sitins WHERE student_id=? AND status='Active' LIMIT 1");
    $chk->bind_param('s',$sid); $chk->execute(); $chk->store_result();
    if ($chk->num_rows > 0) { echo json_encode(['success'=>false,'error'=>'Student is already sitting in']); exit; }

    $sitId   = 'SIT-' . time() . rand(100,999);
    $name    = $user['firstname'] . ' ' . $user['lastname'];
    $sessLeft= $user['sessions_left'];
    $stmt=$conn->prepare("INSERT INTO sitins (sit_id,student_id,student_name,purpose,lab,sessions_left,status,time_in) VALUES (?,?,?,?,?,?,'Active',NOW())");
    $stmt->bind_param('sssssi',$sitId,$sid,$name,$purpose,$lab,$sessLeft);
    $stmt->execute();

    // Push notification
    $title = 'New Sit-in Registered';
    $body  = "You have been registered for a sit-in at $lab for $purpose.";
    $nStmt=$conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'sitin',?,?)");
    $nStmt->bind_param('sss',$sid,$title,$body); $nStmt->execute();

    echo json_encode(['success'=>true,'sit_id'=>$sitId]); exit;
}

// ── MARK DONE (admin) ──────────────────────────────────────
if ($action === 'done') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sitId = $_POST['sit_id'] ?? '';
    // Get sit-in record
    $stmt=$conn->prepare("SELECT * FROM sitins WHERE sit_id=? LIMIT 1");
    $stmt->bind_param('s',$sitId); $stmt->execute();
    $sit=$stmt->get_result()->fetch_assoc();
    if (!$sit) { echo json_encode(['success'=>false,'error'=>'Sit-in not found']); exit; }

    // Deduct session
    $conn->query("UPDATE users SET sessions_left=sessions_left-1 WHERE id='{$conn->real_escape_string($sit['student_id'])}' AND sessions_left>0");
    $newSess=$conn->query("SELECT sessions_left FROM users WHERE id='{$conn->real_escape_string($sit['student_id'])}'") ->fetch_assoc()['sessions_left'];

    // Mark done
    $stmt=$conn->prepare("UPDATE sitins SET status='Done',time_out=NOW(),sessions_left=? WHERE sit_id=?");
    $stmt->bind_param('is',$newSess,$sitId); $stmt->execute();

    // Notify student of completion
    $sid  = $sit['student_id'];
    $title= 'Sit-in Completed';
    $body = "Your sit-in at {$sit['lab']} for {$sit['purpose']} has been marked as done.";
    $nStmt=$conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'done',?,?)");
    $nStmt->bind_param('sss',$sid,$title,$body); $nStmt->execute();

    // ── LEADERBOARD ACHIEVEMENT CHECK ──
    // Check if student is now in Top 10 Overall
    $top10Sql = "
        SELECT u.id 
        FROM users u 
        JOIN sitins s ON u.id = s.student_id 
        WHERE s.status='Done' AND s.time_out IS NOT NULL
        GROUP BY u.id 
        ORDER BY SUM(TIMESTAMPDIFF(MINUTE, s.time_in, s.time_out)) DESC 
        LIMIT 10
    ";
    $top10Res = $conn->query($top10Sql);
    $isTop10 = false;
    while($row = $top10Res->fetch_assoc()){
        if($row['id'] == $sid) { $isTop10 = true; break; }
    }

    if ($isTop10) {
        // Check if already notified recently (last 24h) to avoid spam
        $checkNotif = $conn->prepare("SELECT id FROM notifications WHERE student_id=? AND type='leaderboard' AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY) LIMIT 1");
        $checkNotif->bind_param('s', $sid);
        $checkNotif->execute();
        if ($checkNotif->get_result()->num_rows === 0) {
            $lTitle = "🏆 Leaderboard Achievement!";
            $lBody  = "Congratulations! You have reached the Top 10 Sit-in Leaders. Check the leaderboard to see your ranking!";
            $lStmt  = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'leaderboard',?,?)");
            $lStmt->bind_param('sss', $sid, $lTitle, $lBody);
            $lStmt->execute();
        }
    }

    echo json_encode(['success'=>true,'sessions_left'=>$newSess, 'is_leader'=> $isTop10]); exit;
}

// ── REMOVE SIT-IN (admin) ──────────────────────────────────
if ($action === 'remove') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sitId = $_POST['sit_id'] ?? '';
    $stmt=$conn->prepare("DELETE FROM sitins WHERE sit_id=?");
    $stmt->bind_param('s',$sitId); $stmt->execute();
    echo json_encode(['success'=>true]); exit;
}

// ── STUDENT SUMMARY (stats + full history) ────────────────
if ($action === 'my_summary') {
    if (!$isStudent) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sid = $_SESSION['student']['id'];

    $stats = $conn->query("
        SELECT
            COUNT(*) AS total_sessions,
            COALESCE(SUM(TIMESTAMPDIFF(MINUTE, time_in, time_out)),0) AS total_minutes,
            COALESCE(AVG(TIMESTAMPDIFF(MINUTE, time_in, time_out)),0) AS avg_minutes,
            COALESCE(MAX(TIMESTAMPDIFF(MINUTE, time_in, time_out)),0) AS max_minutes
        FROM sitins
        WHERE student_id='".($conn->real_escape_string($sid))."' AND status='Done' AND time_out IS NOT NULL
    ")->fetch_assoc();

    $fmtMins = function($m) {
        $m = (int)round($m);
        if ($m <= 0) return '—';
        $h = floor($m / 60); $min = $m % 60;
        return $h > 0 ? "{$h}h {$min}m" : "{$min}m";
    };

    $stmt = $conn->prepare("SELECT sit_id,lab,purpose,time_in,time_out,status FROM sitins WHERE student_id=? ORDER BY time_in DESC LIMIT 100");
    $stmt->bind_param('s', $sid); $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($history as &$row) {
        if ($row['time_out']) {
            $mins = (int)round((strtotime($row['time_out']) - strtotime($row['time_in'])) / 60);
            $row['duration']      = $fmtMins($mins);
            $row['duration_mins'] = $mins;
        } else {
            $row['duration']      = 'Active';
            $row['duration_mins'] = 0;
        }
    }

    echo json_encode([
        'success'          => true,
        'total_hours'      => round($stats['total_minutes'] / 60, 1),
        'total_sessions'   => (int)$stats['total_sessions'],
        'avg_duration'     => $fmtMins($stats['avg_minutes']),
        'longest_session'  => $fmtMins($stats['max_minutes']),
        'history'          => $history,
    ]); exit;
}

// ── STUDENT SELF-REGISTER (reservation with PC choice + schedule, creates Pending) ────
if ($action === 'register_self') {
    if (!$isStudent) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sid          = $_SESSION['student']['id'];
    $purpose      = trim($_POST['purpose']      ?? '');
    $lab          = trim($_POST['lab']          ?? '');
    $pc_num       = (int)($_POST['pc_number']   ?? 0);
    $scheduled_at = trim($_POST['scheduled_at'] ?? '');
    if (!$purpose || !$lab || $pc_num <= 0 || !$scheduled_at) { echo json_encode(['success'=>false,'error'=>'Missing fields (purpose, lab, PC number, and schedule date/time are required)']); exit; }

    // Validate scheduled_at is in the future (at least 1 minute ahead)
    $schedTs = strtotime($scheduled_at);
    if (!$schedTs || $schedTs < (time() + 60)) {
        echo json_encode(['success'=>false,'error'=>'Please choose a scheduled time at least 1 minute in the future']); exit;
    }

    // Get student
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
    $stmt->bind_param('s',$sid); $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user) { echo json_encode(['success'=>false,'error'=>'Student not found']); exit; }
    if ($user['sessions_left'] <= 0) { echo json_encode(['success'=>false,'error'=>'No remaining sessions']); exit; }

    // Already has active, pending, or scheduled?
    $chk = $conn->prepare("SELECT sit_id FROM sitins WHERE student_id=? AND status IN ('Active','Pending','Scheduled') LIMIT 1");
    $chk->bind_param('s',$sid); $chk->execute(); $chk->store_result();
    if ($chk->num_rows > 0) { echo json_encode(['success'=>false,'error'=>'You already have an active, pending, or scheduled reservation']); exit; }

    // PC already taken at that time?
    $escLab  = $conn->real_escape_string($lab);
    $escSched = $conn->real_escape_string($scheduled_at);
    $pcTaken = (int)$conn->query("SELECT COUNT(*) AS c FROM sitins WHERE lab='$escLab' AND pc_number=$pc_num AND status IN ('Active','Pending','Scheduled')")->fetch_assoc()['c'];
    if ($pcTaken > 0) { echo json_encode(['success'=>false,'error'=>"PC $pc_num is already reserved. Please choose another."]); exit; }

    $sitId = 'SIT-' . time() . rand(100,999);
    $name  = $user['firstname'] . ' ' . $user['lastname'];
    $sess  = $user['sessions_left'];
    $schedFmt = date('Y-m-d H:i:s', $schedTs);
    $stmt  = $conn->prepare("INSERT INTO sitins (sit_id,student_id,student_name,purpose,lab,pc_number,scheduled_at,sessions_left,status,time_in) VALUES (?,?,?,?,?,?,?,?,'Pending',NOW())");
    $stmt->bind_param('sssssisi',$sitId,$sid,$name,$purpose,$lab,$pc_num,$schedFmt,$sess);
    $stmt->execute();

    $schedDisplay = date('M d, Y g:i A', $schedTs);
    $title = 'Reservation Submitted';
    $body  = "Your reservation for PC $pc_num at $lab ($purpose) scheduled on $schedDisplay is pending admin approval.";
    $nStmt = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'sitin',?,?)");
    $nStmt->bind_param('sss',$sid,$title,$body); $nStmt->execute();

    echo json_encode(['success'=>true,'sit_id'=>$sitId,'status'=>'Pending','scheduled_at'=>$schedFmt]); exit;
}

// ── LAB STATUS (per-PC detail for students + admins) ───────
if ($action === 'lab_status') {
    $labs = ['Lab 524','Lab 526','Lab 530','Lab 542','Lab 544'];
    $cap  = 30;
    $out  = [];
    foreach ($labs as $lab) {
        $esc  = $conn->real_escape_string($lab);
        // Get all occupied/pending/scheduled PCs with their pc_number
        $rows = $conn->query("SELECT pc_number, status FROM sitins WHERE lab='$esc' AND status IN ('Active','Pending','Scheduled') AND pc_number IS NOT NULL")->fetch_all(MYSQLI_ASSOC);
        $takenPCs = [];
        foreach ($rows as $r) {
            $takenPCs[(int)$r['pc_number']] = $r['status'];
        }
        // Count old-style sitins without pc_number as just active slots
        $noPC = (int)$conn->query("SELECT COUNT(*) AS c FROM sitins WHERE lab='$esc' AND status='Active' AND pc_number IS NULL")->fetch_assoc()['c'];
        $active    = count(array_filter($takenPCs, fn($s) => $s === 'Active')) + $noPC;
        $pending   = count(array_filter($takenPCs, fn($s) => $s === 'Pending'));
        $scheduled = count(array_filter($takenPCs, fn($s) => $s === 'Scheduled'));
        $out[] = [
            'name'      => $lab,
            'capacity'  => $cap,
            'active'    => $active,
            'pending'   => $pending,
            'scheduled' => $scheduled,
            'available' => max(0, $cap - $active - $pending - $scheduled),
            'pcs'       => $takenPCs   // pc_number => status map
        ];
    }
    echo json_encode(['success'=>true,'labs'=>$out]); exit;
}

// ── PENDING RESERVATIONS LIST (admin) ────────────────────
if ($action === 'pending_list') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $rows = $conn->query("SELECT s.*, u.course, u.year_level FROM sitins s LEFT JOIN users u ON s.student_id=u.id WHERE s.status IN ('Pending','Scheduled') ORDER BY s.scheduled_at ASC, s.time_in DESC")->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// ── APPROVE RESERVATION (admin) ──────────────────────────
// ALWAYS go through Scheduled if scheduled_at is set (even if time has passed).
// auto_activate handles the Active transition so the sit-in only appears
// in the admin Active dashboard at the correct scheduled time.
if ($action === 'approve') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sitId = trim($_POST['sit_id'] ?? '');

    $sit = $conn->query("SELECT * FROM sitins WHERE sit_id='" . $conn->real_escape_string($sitId) . "' AND status='Pending'")->fetch_assoc();
    if (!$sit) { echo json_encode(['success'=>false,'error'=>'Reservation not found or already processed']); exit; }

    if (!empty($sit['scheduled_at'])) {
        // Has a schedule → always set Scheduled first, no matter what the time is.
        // auto_activate will pick it up and set Active at (or just after) the scheduled time.
        $stmt = $conn->prepare("UPDATE sitins SET status='Scheduled' WHERE sit_id=? AND status='Pending'");
        $stmt->bind_param('s',$sitId); $stmt->execute();

        $schedTs      = strtotime($sit['scheduled_at']);
        $schedDisplay = date('M d, Y g:i A', $schedTs);
        $nSid   = $sit['student_id'];
        $nTitle = 'Reservation Approved ✅';
        $nBody  = "Your reservation for PC {$sit['pc_number']} at {$sit['lab']} has been APPROVED! Your sit-in will automatically start on $schedDisplay. Please be at the lab on time.";
        $nStmt  = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'approved',?,?)");
        $nStmt->bind_param('sss',$nSid,$nTitle,$nBody); $nStmt->execute();

        // If the scheduled time is already past, run auto-activate logic right now
        // so the sit-in becomes Active immediately without waiting 30s for a poll.
        if ($schedTs <= time()) {
            $conn->query("UPDATE sitins SET status='Active', time_in=NOW() WHERE sit_id='" . $conn->real_escape_string($sitId) . "' AND status='Scheduled'");
            $startTitle = '🎉 Sit-in Started!';
            $startBody  = "Your scheduled sit-in at {$sit['lab']} (PC {$sit['pc_number']}) for {$sit['purpose']} has started. Welcome!";
            $sStmt = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'sitin',?,?)");
            $sStmt->bind_param('sss',$nSid,$startTitle,$startBody); $sStmt->execute();
            echo json_encode(['success'=>true,'status'=>'Active','scheduled_at'=>$sit['scheduled_at']]); exit;
        }

        echo json_encode(['success'=>true,'status'=>'Scheduled','scheduled_at'=>$sit['scheduled_at']]); exit;
    } else {
        // No schedule set → activate immediately (walk-in style)
        $stmt = $conn->prepare("UPDATE sitins SET status='Active', time_in=NOW() WHERE sit_id=? AND status='Pending'");
        $stmt->bind_param('s',$sitId); $stmt->execute();

        $nSid   = $sit['student_id'];
        $nTitle = 'Reservation Approved ✅';
        $nBody  = "Your reservation for PC {$sit['pc_number']} at {$sit['lab']} has been APPROVED! You may now sit in.";
        $nStmt  = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'approved',?,?)");
        $nStmt->bind_param('sss',$nSid,$nTitle,$nBody); $nStmt->execute();

        echo json_encode(['success'=>true,'status'=>'Active']); exit;
    }
}

// ── AUTO-ACTIVATE SCHEDULED RESERVATIONS ──────────────────
// Called periodically from frontend polling (every 30s)
// Promotes Scheduled sit-ins whose scheduled_at <= NOW() to Active
if ($action === 'auto_activate') {
    // Allow both students and admins to trigger this
    $due = $conn->query("SELECT * FROM sitins WHERE status='Scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= NOW()")->fetch_all(MYSQLI_ASSOC);
    $activated = [];
    foreach ($due as $sit) {
        $escId = $conn->real_escape_string($sit['sit_id']);
        $conn->query("UPDATE sitins SET status='Active', time_in=NOW() WHERE sit_id='$escId' AND status='Scheduled'");

        // Notify student
        $sid    = $sit['student_id'];
        $nTitle = '🎉 Sit-in Started!';
        $nBody  = "Your scheduled sit-in at {$sit['lab']} (PC {$sit['pc_number']}) for {$sit['purpose']} has started. Welcome!";
        $nStmt  = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'sitin',?,?)");
        $nStmt->bind_param('sss',$sid,$nTitle,$nBody); $nStmt->execute();

        $activated[] = $sit['sit_id'];
    }
    echo json_encode(['success'=>true,'activated'=>$activated,'count'=>count($activated)]); exit;
}

// ── REJECT RESERVATION (admin) ───────────────────────────
if ($action === 'reject') {
    if (!$isAdmin) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
    $sitId  = trim($_POST['sit_id'] ?? '');
    $reason = trim($_POST['reason'] ?? 'No reason provided');
    $sit = $conn->query("SELECT * FROM sitins WHERE sit_id='" . $conn->real_escape_string($sitId) . "'")->fetch_assoc();
    if ($sit) {
        $conn->query("DELETE FROM sitins WHERE sit_id='" . $conn->real_escape_string($sitId) . "'");
        $nSid   = $sit['student_id'];
        $nTitle = 'Reservation Rejected';
        $nBody  = "Your reservation for PC {$sit['pc_number']} at {$sit['lab']} was REJECTED. Reason: $reason";
        $nStmt  = $conn->prepare("INSERT INTO notifications (student_id,type,title,body) VALUES (?,'rejected',?,?)");
        $nStmt->bind_param('sss', $nSid, $nTitle, $nBody);
        $nStmt->execute();
    }
    echo json_encode(['success'=>true]); exit;
}

// ── LEADERBOARD (admin & student) ────────────────────────
if ($action === 'leaderboard') {
    $filter = $_GET['filter'] ?? 'overall';
    $where = "WHERE s.status='Done' AND s.time_out IS NOT NULL";
    if ($filter === 'today') {
        $where .= " AND DATE(s.time_in) = CURDATE()";
    } else if ($filter === 'week') {
        $where .= " AND YEARWEEK(s.time_in, 1) = YEARWEEK(CURDATE(), 1)";
    }
    
    $sql = "
        SELECT 
            u.id, 
            CONCAT(u.firstname, ' ', u.lastname) AS name, 
            u.course, 
            u.avatar,
            SUM(TIMESTAMPDIFF(MINUTE, s.time_in, s.time_out)) / 60.0 AS total_hours 
        FROM users u 
        JOIN sitins s ON u.id = s.student_id 
        $where
        GROUP BY u.id 
        ORDER BY total_hours DESC 
        LIMIT 10
    ";
    
    $rows = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$row) {
        $row['total_hours'] = number_format((float)$row['total_hours'], 1);
    }
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
