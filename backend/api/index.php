<?php
// Increase limits for large file uploads (300MB+)
ini_set('memory_limit', '512M');
ini_set('post_max_size', '400M');
ini_set('upload_max_filesize', '400M');
ini_set('max_execution_time', '300');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config/database.php';

// Auto-create software_uploads table — stores file on disk, NOT in DB
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS software_uploads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        lab_room VARCHAR(50) NOT NULL,
        filename VARCHAR(255) NOT NULL,
        file_size VARCHAR(50) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        uploaded_by VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    // Migrate legacy table: add file_path if missing, drop file_data if still present
    $cols = $pdo->query("SHOW COLUMNS FROM software_uploads")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('file_path', $cols, true)) {
        $pdo->exec("ALTER TABLE software_uploads ADD COLUMN file_path VARCHAR(500) NOT NULL DEFAULT '' AFTER file_size");
    }
    if (in_array('file_data', $cols, true)) {
        $pdo->exec("ALTER TABLE software_uploads DROP COLUMN file_data");
    }
} catch (PDOException $e) {
    // Silently continue — table may already be correct
}

// Ensure upload directory exists and is protected
$uploadDir = __DIR__ . '/../uploads/software/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
    // Block direct browser access
    file_put_contents($uploadDir . '.htaccess', "Options -Indexes\nDeny from all\n");
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        handleLogin($pdo);
        break;
    case 'register':
        handleRegister($pdo);
        break;
    case 'student_dashboard':
        getStudentDashboard($pdo);
        break;
    case 'student_stats':
        getStudentStats($pdo);
        break;
    case 'student_history':
        getStudentSessionHistory($pdo);
        break;
    case 'notifications':
        getStudentNotifications($pdo);
        break;
    case 'students':
        getStudents($pdo);
        break;
    case 'search_students':
        searchStudents($pdo);
        break;
    case 'create_sitin':
        createSitin($pdo);
        break;
    case 'create_reservation':
        createReservation($pdo);
        break;
    case 'student_reservations':
        getStudentReservations($pdo);
        break;
    case 'admin_reservations':
        getAdminReservations($pdo);
        break;
    case 'approve_reservation':
        approveReservation($pdo);
        break;
    case 'reject_reservation':
        rejectReservation($pdo);
        break;
    case 'current_sitin_records':
        getCurrentSitinRecords($pdo);
        break;
    case 'admin_session_history':
        getAdminSessionHistory($pdo);
        break;
    case 'active_sessions':
        getActiveSessions($pdo);
        break;
    case 'admin_dashboard':
        getAdminDashboard($pdo);
        break;
    case 'stats':
        getStats($pdo);
        break;
    case 'announcements':
        getAnnouncements($pdo);
        break;
    case 'get_software_uploads':
        getSoftwareUploads($pdo);
        break;
    case 'get_software_file':
        getSoftwareFile($pdo);
        break;
    case 'upload_software':
        uploadSoftware($pdo);
        break;
    case 'delete_software':
        deleteSoftware($pdo);
        break;
    case 'get_lab_software':
        getLabSoftware($pdo);
        break;
    case 'import_lab_software':
        importLabSoftware($pdo);
        break;
    case 'get_system_settings':
        getSystemSettings($pdo);
        break;
    case 'toggle_reservations':
        toggleReservations($pdo);
        break;
    case 'admin_pc_status':
        getAdminPcStatus($pdo);
        break;
    case 'admin_force_logout':
        adminForceLogout($pdo);
        break;
    case 'create_announcement':
        createAnnouncement($pdo);
        break;
    case 'feedbacks':
        getFeedbacks($pdo);
        break;
    case 'create_feedback':
    case 'submit_feedback':
        submitFeedback($pdo);
        break;
    case 'review_feedback':
        reviewFeedback($pdo);
        break;
    case 'delete_feedback':
        deleteFeedback($pdo);
        break;
    case 'delete_announcement':
        deleteAnnouncement($pdo);
        break;
    case 'end_session':
        endSession($pdo);
        break;
    case 'reward_history':
        getRewardHistory($pdo);
        break;
    case 'redeem_reward':
        redeemReward($pdo);
        break;
    case 'get_redemptions':
        getRedemptions($pdo);
        break;
    case 'admin_redemptions':
        getAdminRedemptions($pdo);
        break;
    case 'update_redemption':
        updateRedemption($pdo);
        break;
    case 'award_reward_points':
        awardRewardPointsManually($pdo);
        break;
    case 'reset_sessions':
        resetStudentSessions($pdo);
        break;
    case 'lab_occupancy':
        getLabOccupancy($pdo);
        break;
    case 'get_pc_statuses':
        getPcStatuses($pdo);
        break;
    case 'set_pc_status':
        setPcStatus($pdo);
        break;
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

function fetchAnnouncements(PDO $pdo, string $audience = 'student', int $limit = 10): array
{
    $audience = in_array($audience, ['student', 'admin', 'all'], true) ? $audience : 'student';
    $limit = max(1, min($limit, 50));

    if ($audience === 'all') {
        $stmt = $pdo->query("SELECT id, title, body, audience, posted_by, created_at, updated_at
            FROM announcements
            ORDER BY created_at DESC
            LIMIT $limit");
        return $stmt->fetchAll();
    }

    $stmt = $pdo->prepare("SELECT id, title, body, audience, posted_by, created_at, updated_at
        FROM announcements
        WHERE audience = 'all' OR audience = :audience
        ORDER BY created_at DESC
        LIMIT $limit");
    $stmt->execute([':audience' => $audience]);

    return $stmt->fetchAll();
}

function getAnnouncements(PDO $pdo): void
{
    $audience = trim(strtolower($_GET['audience'] ?? 'student'));
    if (!in_array($audience, ['student', 'admin', 'all'], true)) {
        $audience = 'student';
    }

    echo json_encode([
        'success' => true,
        'announcements' => fetchAnnouncements($pdo, $audience, 20),
    ]);
}

function createAnnouncement(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $title = trim((string)($data['title'] ?? ''));
    $body = trim((string)($data['body'] ?? ''));
    $audience = trim(strtolower((string)($data['audience'] ?? 'all')));
    $postedBy = trim((string)($data['posted_by'] ?? 'CCS Admin')) ?: 'CCS Admin';

    if ($title === '' || $body === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Title and message are required']);
        return;
    }

    if (!in_array($audience, ['student', 'admin', 'all'], true)) {
        $audience = 'all';
    }

    $stmt = $pdo->prepare("INSERT INTO announcements (title, body, audience, posted_by) VALUES (:title, :body, :audience, :posted_by)");
    $stmt->execute([
        ':title' => $title,
        ':body' => $body,
        ':audience' => $audience,
        ':posted_by' => $postedBy,
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Announcement posted successfully',
    ]);
}

function deleteAnnouncement(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int)($data['id'] ?? 0);

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Announcement ID is required']);
        return;
    }

    $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = :id");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Announcement deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Announcement not found']);
    }
}

function calculateRewardPoints(int $durationSeconds): int
{
    return max(1, (int)ceil($durationSeconds / 1800));
}

function awardRewardPoints(PDO $pdo, int $userId, int $sourceId, int $points, string $description, string $sourceType = 'sitin'): void
{
    if ($points <= 0) {
        return;
    }

    $pdo->prepare("UPDATE users SET reward_points = reward_points + :points WHERE id = :user_id")
        ->execute([
            ':points' => $points,
            ':user_id' => $userId,
        ]);

    $pdo->prepare("INSERT INTO reward_events (user_id, source_type, source_id, points, description)
        VALUES (:user_id, :source_type, :source_id, :points, :description)")
        ->execute([
            ':user_id' => $userId,
            ':source_type' => $sourceType,
            ':source_id' => $sourceId,
            ':points' => $points,
            ':description' => $description,
        ]);
}

function getRewardHistory(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    $limit = max(1, min((int)($_GET['limit'] ?? 25), 100));

    $sql = "SELECT r.id, r.user_id, r.source_type, r.source_id, r.points, r.description, r.created_at,
            u.id_number, u.first_name, u.last_name, u.course, u.year_level
        FROM reward_events r
        INNER JOIN users u ON u.id = r.user_id";
    $params = [];

    if ($idNumber !== '') {
        $sql .= " WHERE u.id_number = :id_number";
        $params[':id_number'] = $idNumber;
    }

    $sql .= " ORDER BY r.created_at DESC LIMIT $limit";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    echo json_encode([
        'success' => true,
        'rewards' => $stmt->fetchAll(),
    ]);
}

function awardRewardPointsManually(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber = trim((string)($data['id_number'] ?? ''));
    $points = (int)($data['points'] ?? 0);
    $description = trim((string)($data['description'] ?? ''));

    if ($idNumber === '' || $points <= 0 || $description === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number, points, and description are required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    awardRewardPoints($pdo, $userId, 0, $points, $description, 'manual');

    $pointsStmt = $pdo->prepare("SELECT reward_points FROM users WHERE id = :id LIMIT 1");
    $pointsStmt->execute([':id' => $userId]);

    echo json_encode([
        'success' => true,
        'message' => 'Reward points awarded successfully',
        'reward_points' => (int)($pointsStmt->fetchColumn() ?: 0),
    ]);
}

function resetStudentSessions(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber = trim((string)($data['id_number'] ?? ''));
    $remainingSessions = (int)($data['remaining_sessions'] ?? 30);

    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number is required']);
        return;
    }

    if ($remainingSessions < 0) {
        $remainingSessions = 0;
    }

    $stmt = $pdo->prepare("UPDATE users SET remaining_sessions = :remaining_sessions WHERE id_number = :id_number AND role = 'student'");
    $stmt->execute([
        ':remaining_sessions' => $remainingSessions,
        ':id_number' => $idNumber,
    ]);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $sessionsStmt = $pdo->prepare("SELECT remaining_sessions FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $sessionsStmt->execute([':id_number' => $idNumber]);

    echo json_encode([
        'success' => true,
        'message' => 'Sessions reset successfully',
        'remaining_sessions' => (int)($sessionsStmt->fetchColumn() ?: $remainingSessions),
    ]);
}

function getRewardLeaderboard(PDO $pdo, int $limit = 10): array
{
    $limit = max(1, min($limit, 50));
    $stmt = $pdo->query("SELECT
            u.id,
            u.id_number,
            u.first_name,
            u.last_name,
            u.course,
            u.year_level,
            u.remaining_sessions,
            u.reward_points,
            COUNT(CASE WHEN s.status = 'completed' THEN 1 END) AS completed_sessions,
            COALESCE(SUM(CASE WHEN s.status = 'completed' THEN TIMESTAMPDIFF(SECOND, s.time_in, COALESCE(s.time_out, NOW())) ELSE 0 END), 0) AS total_seconds
        FROM users u
        LEFT JOIN sitin_sessions s ON s.user_id = u.id
        WHERE u.role = 'student'
        GROUP BY u.id, u.id_number, u.first_name, u.last_name, u.course, u.year_level, u.remaining_sessions, u.reward_points
    ");

    $rows = $stmt->fetchAll();
    if (!$rows) {
        return [];
    }

    $pointValues = array_map(fn ($row) => (int)$row['reward_points'], $rows);
    $secondValues = array_map(fn ($row) => (int)$row['total_seconds'], $rows);
    $completedValues = array_map(fn ($row) => (int)$row['completed_sessions'], $rows);
    $maxPoints = max(1, max($pointValues));
    $maxSeconds = max(1, max($secondValues));
    $maxCompleted = max(1, max($completedValues));

    foreach ($rows as &$row) {
        $pointScore = ((int)$row['reward_points'] / $maxPoints) * 50;
        $hourScore = ((int)$row['total_seconds'] / $maxSeconds) * 30;
        $taskScore = ((int)$row['completed_sessions'] / $maxCompleted) * 20;
        $row['earned_points_score'] = round($pointScore, 1);
        $row['sit_in_hours_score'] = round($hourScore, 1);
        $row['task_completed_score'] = round($taskScore, 1);
        $row['leaderboard_score'] = round($pointScore + $hourScore + $taskScore, 1);
        $row['total_hours'] = round(((int)$row['total_seconds']) / 3600, 1);
    }
    unset($row);

    usort($rows, function ($left, $right) {
        return ($right['leaderboard_score'] <=> $left['leaderboard_score'])
            ?: ((int)$right['reward_points'] <=> (int)$left['reward_points'])
            ?: ((int)$right['completed_sessions'] <=> (int)$left['completed_sessions'])
            ?: ((int)$right['total_seconds'] <=> (int)$left['total_seconds'])
            ?: strcmp((string)$left['last_name'], (string)$right['last_name'])
            ?: strcmp((string)$left['first_name'], (string)$right['first_name']);
    });

    return array_slice($rows, 0, $limit);
}

function buildStudentNotifications(array $announcements, array $reservations, array $feedbacks, array $rewards): array
{
    $notifications = [];

    foreach ($announcements as $announcement) {
        $notifications[] = [
            'type' => 'announcement',
            'title' => $announcement['title'] ?? 'Announcement',
            'body' => $announcement['body'] ?? '',
            'created_at' => $announcement['created_at'] ?? null,
            'status' => 'info',
        ];
    }

    foreach ($reservations as $reservation) {
        $status = $reservation['status'] ?? 'pending';
        $notifications[] = [
            'type' => 'reservation',
            'title' => 'Reservation ' . ucfirst($status),
            'body' => sprintf('%s in %s for %s', strtoupper((string)($reservation['lab_room'] ?? '-')), (string)($reservation['preferred_date'] ?? '-'), (string)($reservation['purpose'] ?? 'your request')),
            'created_at' => $reservation['created_at'] ?? null,
            'status' => $status,
        ];
    }

    foreach ($feedbacks as $feedback) {
        $notifications[] = [
            'type' => 'feedback',
            'title' => 'Feedback ' . ucfirst((string)($feedback['status'] ?? 'new')),
            'body' => (string)($feedback['subject'] ?? 'Feedback') . ': ' . (string)($feedback['message'] ?? ''),
            'created_at' => $feedback['created_at'] ?? null,
            'status' => $feedback['status'] ?? 'new',
        ];
    }

    foreach ($rewards as $reward) {
        $notifications[] = [
            'type' => 'reward',
            'title' => 'Reward +' . ((int)($reward['points'] ?? 0)) . ' points',
            'body' => (string)($reward['description'] ?? 'Reward activity'),
            'created_at' => $reward['created_at'] ?? null,
            'status' => 'success',
        ];
    }

    usort($notifications, function ($left, $right) {
        return strcmp((string)($right['created_at'] ?? ''), (string)($left['created_at'] ?? ''));
    });

    return array_slice($notifications, 0, 30);
}

function getFeedbacks(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');

    if ($idNumber !== '') {
        $stmt = $pdo->prepare("SELECT f.id, f.user_id, f.subject, f.message, f.status, f.created_at, f.updated_at,
                u.id_number, u.first_name, u.last_name, u.course, u.year_level, u.email
            FROM feedback_entries f
            INNER JOIN users u ON u.id = f.user_id
            WHERE u.id_number = :id_number
            ORDER BY f.created_at DESC
            LIMIT 100");
        $stmt->execute([':id_number' => $idNumber]);
    } else {
        $stmt = $pdo->query("SELECT f.id, f.user_id, f.subject, f.message, f.status, f.created_at, f.updated_at,
                u.id_number, u.first_name, u.last_name, u.course, u.year_level, u.email
            FROM feedback_entries f
            INNER JOIN users u ON u.id = f.user_id
            ORDER BY f.created_at DESC
            LIMIT 100");
    }

    echo json_encode([
        'success' => true,
        'feedbacks' => $stmt->fetchAll(),
    ]);
}

function getStudentStats(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number is required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $statsStmt = $pdo->prepare("SELECT COUNT(id) as session_count, 
           COALESCE(SUM(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))), 0) as total_seconds,
           COALESCE(MAX(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))), 0) as longest_seconds
           FROM sitin_sessions WHERE user_id = :user_id AND status = 'completed'");
    $statsStmt->execute([':user_id' => $userId]);
    $summaryRaw = $statsStmt->fetch();

    $sessionCount = (int)$summaryRaw['session_count'];
    $totalSeconds = (int)$summaryRaw['total_seconds'];
    $longestSeconds = (int)$summaryRaw['longest_seconds'];
    $averageSeconds = $sessionCount > 0 ? (int)round($totalSeconds / $sessionCount) : 0;

    echo json_encode([
        'success' => true,
        'stats' => [
            'session_count' => $sessionCount,
            'total_hours' => round($totalSeconds / 3600, 1),
            'average_duration_formatted' => formatDurationLabel($averageSeconds),
            'longest_session_formatted' => formatDurationLabel($longestSeconds),
        ]
    ]);
}

function getStudentSessionHistory(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number is required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $historyStmt = $pdo->prepare("SELECT id, lab_room, purpose, status, time_in, time_out, TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW())) AS duration_seconds, SEC_TO_TIME(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))) AS duration_time FROM sitin_sessions WHERE user_id = :user_id ORDER BY time_in DESC LIMIT 50");
    $historyStmt->execute([':user_id' => $userId]);

    echo json_encode([
        'success' => true,
        'history' => $historyStmt->fetchAll()
    ]);
}

function getStudentNotifications(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number is required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $announcements = fetchAnnouncements($pdo, 'student', 15);

    $reservationStmt = $pdo->prepare("SELECT lab_room, purpose, preferred_date, status, created_at FROM reservations WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 15");
    $reservationStmt->execute([':user_id' => $userId]);
    $reservations = $reservationStmt->fetchAll();

    $feedbackStmt = $pdo->prepare("SELECT subject, message, status, created_at FROM feedback_entries WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 15");
    $feedbackStmt->execute([':user_id' => $userId]);
    $feedbacks = $feedbackStmt->fetchAll();

    $rewardStmt = $pdo->prepare("SELECT points, description, created_at FROM reward_events WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 15");
    $rewardStmt->execute([':user_id' => $userId]);
    $rewards = $rewardStmt->fetchAll();

    $notifications = buildStudentNotifications($announcements, $reservations, $feedbacks, $rewards);

    echo json_encode([
        'success' => true,
        'notifications' => $notifications
    ]);
}

function submitFeedback(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber = trim((string)($data['id_number'] ?? ''));
    $subject = trim((string)($data['subject'] ?? ''));
    $message = trim((string)($data['message'] ?? ''));

    if ($idNumber === '' || $subject === '' || $message === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number, subject, and message are required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO feedback_entries (user_id, subject, message, status) VALUES (:user_id, :subject, :message, 'new')");
    $stmt->execute([
        ':user_id' => $userId,
        ':subject' => $subject,
        ':message' => $message,
    ]);

    echo json_encode(['success' => true, 'message' => 'Feedback submitted successfully']);
}

function reviewFeedback(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $feedbackId = (int)($data['feedback_id'] ?? 0);
    if ($feedbackId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid feedback ID']);
        return;
    }

    $stmt = $pdo->prepare("UPDATE feedback_entries SET status = 'reviewed' WHERE id = :id");
    $stmt->execute([':id' => $feedbackId]);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Feedback not found or already reviewed']);
        return;
    }

    echo json_encode(['success' => true, 'message' => 'Feedback marked as reviewed']);
}

function deleteFeedback(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int)($data['id'] ?? 0);

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Feedback ID is required']);
        return;
    }

    $stmt = $pdo->prepare("DELETE FROM feedback_entries WHERE id = :id");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Feedback deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Feedback not found']);
    }
}

function handleLogin(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber = trim($data['id_number'] ?? '');
    $password = $data['password'] ?? '';

    if (empty($idNumber) || empty($password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number and Password are required']);
        return;
    }

    $stmt = $pdo->prepare("SELECT id, id_number, first_name, last_name, course, year_level, email, password_hash, remaining_sessions, reward_points, role FROM users WHERE id_number = :id_number");
    $stmt->execute([':id_number' => $idNumber]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid ID Number or Password']);
        return;
    }

    unset($user['password_hash']);
    echo json_encode(['success' => true, 'message' => 'Login successful', 'user' => $user]);
}

function handleRegister(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);

    $required = ['id_number', 'last_name', 'first_name', 'course', 'year_level', 'email', 'password', 'confirm_password'];
    foreach ($required as $field) {
        if (empty(trim($data[$field] ?? ''))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required']);
            return;
        }
    }

    if ($data['password'] !== $data['confirm_password']) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Passwords do not match']);
        return;
    }

    if (strlen($data['password']) < 8) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters']);
        return;
    }

    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid email address']);
        return;
    }

    $allowedCourses = ['BSIT', 'BSCS', 'BSIS', 'ACT'];
    if (!in_array($data['course'], $allowedCourses)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid course selected']);
        return;
    }

    $yearLevel = (int)$data['year_level'];
    if ($yearLevel < 1 || $yearLevel > 4) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Year level must be between 1 and 4']);
        return;
    }

    // Check for duplicate ID number or email
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number OR email = :email");
    $stmt->execute([':id_number' => trim($data['id_number']), ':email' => trim($data['email'])]);
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'ID Number or Email already registered']);
        return;
    }

    $passwordHash = password_hash($data['password'], PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("INSERT INTO users (id_number, last_name, first_name, middle_name, course, year_level, email, password_hash, address, remaining_sessions, reward_points)
        VALUES (:id_number, :last_name, :first_name, :middle_name, :course, :year_level, :email, :password_hash, :address, 30, 0)");


    $stmt->execute([
        ':id_number'   => trim($data['id_number']),
        ':last_name'   => trim($data['last_name']),
        ':first_name'  => trim($data['first_name']),
        ':middle_name' => trim($data['middle_name'] ?? ''),
        ':course'      => $data['course'],
        ':year_level'  => $yearLevel,
        ':email'       => trim($data['email']),
        ':password_hash' => $passwordHash,
        ':address'     => trim($data['address'] ?? ''),
    ]);

    echo json_encode(['success' => true, 'message' => 'Registration successful! You can now login.']);
}

function getActiveSessions(PDO $pdo): void
{
    $stmt = $pdo->prepare("
        SELECT s.id, s.lab_room, s.purpose, s.time_in, s.status,
               u.id_number, u.first_name, u.last_name, u.course, u.year_level, u.remaining_sessions,
               TIMESTAMPDIFF(SECOND, s.time_in, NOW()) AS elapsed_seconds,
               SEC_TO_TIME(TIMESTAMPDIFF(SECOND, s.time_in, NOW())) AS elapsed_time
        FROM sitin_sessions s
        JOIN users u ON s.user_id = u.id
        WHERE s.status = 'active'
        ORDER BY s.time_in DESC
    ");
    $stmt->execute();
    $sessions = $stmt->fetchAll();

    echo json_encode(['success' => true, 'sessions' => $sessions]);
}

function getStats(PDO $pdo): void
{
    $activeCount = $pdo->query("SELECT COUNT(*) FROM sitin_sessions WHERE status = 'active'")->fetchColumn();
    $todayCount = $pdo->query("SELECT COUNT(*) FROM sitin_sessions WHERE DATE(time_in) = CURDATE()")->fetchColumn();
    $totalStudents = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $pendingReservations = $pdo->query("SELECT COUNT(*) FROM reservations WHERE LOWER(TRIM(status)) = 'pending'")->fetchColumn();

    echo json_encode([
        'success' => true,
        'stats' => [
            'active_sessions' => (int)$activeCount,
            'today_sessions' => (int)$todayCount,
            'total_students' => (int)$totalStudents,
            'pending_reservations' => (int)$pendingReservations
        ]
    ]);
}

function endSession(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $sessionId = (int)($data['session_id'] ?? 0);

    if ($sessionId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid session ID']);
        return;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id, user_id, time_in FROM sitin_sessions WHERE id = :id AND status = 'active' LIMIT 1 FOR UPDATE");
        $stmt->execute([':id' => $sessionId]);
        $session = $stmt->fetch();

        if (!$session) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Session not found or already ended']);
            return;
        }

        $updateStmt = $pdo->prepare("UPDATE sitin_sessions SET status = 'completed', time_out = NOW() WHERE id = :id AND status = 'active'");
        $updateStmt->execute([':id' => $sessionId]);

        if ($updateStmt->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Session not found or already ended']);
            return;
        }

        $durationStmt = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, time_in, NOW()) FROM sitin_sessions WHERE id = :id LIMIT 1");
        $durationStmt->execute([':id' => $sessionId]);
        $durationSeconds = (int)($durationStmt->fetchColumn() ?: 0);
        $points = calculateRewardPoints($durationSeconds);
        $description = 'Completed sit-in session #' . $sessionId;
        awardRewardPoints($pdo, (int)$session['user_id'], $sessionId, $points, $description, 'sitin');

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to end session: ' . $e->getMessage()]);
        return;
    }

    echo json_encode(['success' => true, 'message' => 'Session ended successfully']);
}

function getAdminDashboard(PDO $pdo): void
{
    $totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $currentlySitin = (int)$pdo->query("SELECT COUNT(*) FROM sitin_sessions WHERE status = 'active'")->fetchColumn();
    $totalSitin = (int)$pdo->query("SELECT COUNT(*) FROM sitin_sessions")->fetchColumn();
    $totalRewardPoints = (int)$pdo->query("SELECT COALESCE(SUM(reward_points), 0) FROM users WHERE role = 'student'")->fetchColumn();
    $pendingReservations = (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'pending'")->fetchColumn();

    $languageLabels = [
        'C Programming',
        'Java',
        'Python',
        'Web Development',
        'Database',
        'Other'
    ];

    $purposeStmt = $pdo->query("SELECT purpose FROM sitin_sessions");
    $languageCounts = array_fill_keys($languageLabels, 0);

    foreach ($purposeStmt->fetchAll() as $row) {
        $purpose = strtolower(trim((string)($row['purpose'] ?? '')));
        if ($purpose === '') {
            continue;
        }

        if (str_contains($purpose, 'c programming') || preg_match('/\bc\b/', $purpose)) {
            $languageCounts['C Programming']++;
        } elseif (str_contains($purpose, 'java')) {
            $languageCounts['Java']++;
        } elseif (str_contains($purpose, 'python')) {
            $languageCounts['Python']++;
        } elseif (str_contains($purpose, 'web') || str_contains($purpose, 'html') || str_contains($purpose, 'css') || str_contains($purpose, 'javascript') || str_contains($purpose, 'php')) {
            $languageCounts['Web Development']++;
        } elseif (str_contains($purpose, 'database') || str_contains($purpose, 'sql')) {
            $languageCounts['Database']++;
        } else {
            $languageCounts['Other']++;
        }
    }

    echo json_encode([
        'success' => true,
        'stats' => [
            'registered_students' => $totalStudents,
            'currently_sitin'     => $currentlySitin,
            'total_sitin'         => $totalSitin,
            'total_reward_points' => $totalRewardPoints,
            'pending_reservations'=> $pendingReservations,
        ],
        'language_usage' => $languageCounts,
        'leaderboard' => getRewardLeaderboard($pdo, 10),
    ]);
}

function getStudents(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT id, id_number, last_name, first_name, middle_name, course, year_level, email, address, remaining_sessions, reward_points
        FROM users
        WHERE role = 'student'
        ORDER BY last_name ASC, first_name ASC");

    echo json_encode([
        'success' => true,
        'students' => $stmt->fetchAll()
    ]);
}

function searchStudents(PDO $pdo): void
{
    $query = trim($_GET['query'] ?? '');

    if ($query === '') {
        getStudents($pdo);
        return;
    }

    $like = '%' . $query . '%';
    $stmt = $pdo->prepare("SELECT id, id_number, last_name, first_name, middle_name, course, year_level, email, address, remaining_sessions, reward_points
        FROM users
        WHERE role = 'student'
          AND (
              id_number LIKE :like_id
              OR first_name LIKE :like_first
              OR last_name LIKE :like_last
              OR middle_name LIKE :like_middle
              OR email LIKE :like_email
              OR course LIKE :like_course
          )
        ORDER BY last_name ASC, first_name ASC
        LIMIT 50");
    $stmt->execute([
        ':like_id' => $like,
        ':like_first' => $like,
        ':like_last' => $like,
        ':like_middle' => $like,
        ':like_email' => $like,
        ':like_course' => $like,
    ]);

    echo json_encode([
        'success' => true,
        'students' => $stmt->fetchAll()
    ]);
}

function createSitin(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);

    $idNumber = trim((string)($data['id_number'] ?? ''));
    $labRoom = trim((string)($data['lab_room'] ?? ''));
    $purpose = trim((string)($data['purpose'] ?? ''));

    if ($idNumber === '' || $labRoom === '' || $purpose === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number, Lab Room, and Purpose are required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $user = $userStmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $remainingStmt = $pdo->prepare("SELECT remaining_sessions FROM users WHERE id = :user_id LIMIT 1");
    $remainingStmt->execute([':user_id' => (int)$user['id']]);
    $remainingSessions = (int)($remainingStmt->fetchColumn() ?: 0);
    if ($remainingSessions <= 0) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'No remaining sessions left']);
        return;
    }

    $activeCheck = $pdo->prepare("SELECT id FROM sitin_sessions WHERE user_id = :user_id AND status = 'active' LIMIT 1");
    $activeCheck->execute([':user_id' => (int)$user['id']]);
    if ($activeCheck->fetch()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Student already has an active sit-in session']);
        return;
    }

    $insertStmt = $pdo->prepare("INSERT INTO sitin_sessions (user_id, lab_room, purpose, status, time_in)
        VALUES (:user_id, :lab_room, :purpose, 'active', NOW())");
    $insertStmt->execute([
        ':user_id' => (int)$user['id'],
        ':lab_room' => $labRoom,
        ':purpose' => $purpose,
    ]);

    $pdo->prepare("UPDATE users SET remaining_sessions = remaining_sessions - 1 WHERE id = :user_id AND remaining_sessions > 0")
        ->execute([':user_id' => (int)$user['id']]);

    echo json_encode(['success' => true, 'message' => 'Sit-in session created successfully']);
}

function getCurrentSitinRecords(PDO $pdo): void
{
    $stmt = $pdo->prepare("SELECT
            s.id,
            s.time_in,
            s.time_out,
            s.lab_room,
            s.purpose,
            s.status,
            u.id_number,
            u.first_name,
            u.last_name,
            u.course,
            u.year_level,
            u.remaining_sessions,
            TIMESTAMPDIFF(SECOND, s.time_in, NOW()) AS elapsed_seconds,
            SEC_TO_TIME(TIMESTAMPDIFF(SECOND, s.time_in, NOW())) AS elapsed_time
        FROM sitin_sessions s
        INNER JOIN users u ON u.id = s.user_id
        WHERE s.status = 'active'
        ORDER BY s.time_in DESC");
    $stmt->execute();

    echo json_encode([
        'success' => true,
        'records' => $stmt->fetchAll()
    ]);
}

function getAdminSessionHistory(PDO $pdo): void
{
    $stmt = $pdo->prepare("SELECT
            s.id,
            s.lab_room,
            s.purpose,
            s.status,
            s.time_in,
            s.time_out,
            u.id_number,
            u.first_name,
            u.last_name,
            u.remaining_sessions,
            TIMESTAMPDIFF(SECOND, s.time_in, COALESCE(s.time_out, NOW())) AS duration_seconds,
            SEC_TO_TIME(TIMESTAMPDIFF(SECOND, s.time_in, COALESCE(s.time_out, NOW()))) AS duration_time
        FROM sitin_sessions s
        INNER JOIN users u ON u.id = s.user_id
        ORDER BY s.time_in DESC
        LIMIT 100");
    $stmt->execute();

    echo json_encode([
        'success' => true,
        'history' => $stmt->fetchAll()
    ]);
}

function getStudentDashboard(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number is required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id, id_number, last_name, first_name, middle_name, course, year_level, email, address, remaining_sessions, reward_points, role FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $user = $userStmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $activeStmt = $pdo->prepare("SELECT id, lab_room, purpose, status, time_in, time_out, TIMESTAMPDIFF(SECOND, time_in, NOW()) AS duration_seconds, SEC_TO_TIME(TIMESTAMPDIFF(SECOND, time_in, NOW())) AS duration_time FROM sitin_sessions WHERE user_id = :user_id AND status = 'active' ORDER BY time_in DESC");
    $activeStmt->execute([':user_id' => (int)$user['id']]);

    $historyStmt = $pdo->prepare("SELECT id, lab_room, purpose, status, time_in, time_out, TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW())) AS duration_seconds, SEC_TO_TIME(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))) AS duration_time FROM sitin_sessions WHERE user_id = :user_id ORDER BY time_in DESC LIMIT 25");
    $historyStmt->execute([':user_id' => (int)$user['id']]);

    $reservationStmt = $pdo->prepare("SELECT id, lab_room, purpose, preferred_date, preferred_time, status, created_at FROM reservations WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 25");
    $reservationStmt->execute([':user_id' => (int)$user['id']]);

    $announcements = fetchAnnouncements($pdo, 'student', 10);
    $feedbackStmt = $pdo->prepare("SELECT id, subject, message, status, created_at FROM feedback_entries WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10");
    $feedbackStmt->execute([':user_id' => (int)$user['id']]);
    $rewardStmt = $pdo->prepare("SELECT id, source_type, source_id, points, description, created_at FROM reward_events WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10");
    $rewardStmt->execute([':user_id' => (int)$user['id']]);
    $reservations = $reservationStmt->fetchAll();
    $feedbacks = $feedbackStmt->fetchAll();
    $rewards = $rewardStmt->fetchAll();
    $leaderboard = getRewardLeaderboard($pdo, 50);
    $notifications = buildStudentNotifications($announcements, $reservations, $feedbacks, $rewards);

    $statsStmt = $pdo->prepare("SELECT COUNT(id) as session_count, 
           COALESCE(SUM(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))), 0) as total_seconds,
           COALESCE(MAX(TIMESTAMPDIFF(SECOND, time_in, COALESCE(time_out, NOW()))), 0) as longest_seconds
           FROM sitin_sessions WHERE user_id = :user_id AND status = 'completed'");
    $statsStmt->execute([':user_id' => (int)$user['id']]);
    $summaryRaw = $statsStmt->fetch();

    $sessionCount = (int)$summaryRaw['session_count'];
    $totalSeconds = (int)$summaryRaw['total_seconds'];
    $longestSeconds = (int)$summaryRaw['longest_seconds'];
    $averageSeconds = $sessionCount > 0 ? (int)round($totalSeconds / $sessionCount) : 0;

    $summary_stats = [
        'session_count' => $sessionCount,
        'total_hours' => round($totalSeconds / 3600, 1),
        'average_duration_formatted' => formatDurationLabel($averageSeconds),
        'longest_session_formatted' => formatDurationLabel($longestSeconds),
    ];

    unset($user['role']);

    echo json_encode([
        'success' => true,
        'user' => $user,
        'summary_stats' => $summary_stats,
        'active_sessions' => $activeStmt->fetchAll(),
        'history' => $historyStmt->fetchAll(),
        'reservations' => $reservations,
        'announcements' => $announcements,
        'feedback' => $feedbacks,
        'rewards' => $rewards,
        'leaderboard' => $leaderboard,
        'notifications' => $notifications,
    ]);
}

function getLabSoftware(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT id, lab_room, software_name FROM lab_software ORDER BY lab_room, software_name");
    echo json_encode([
        'success' => true,
        'software' => $stmt->fetchAll()
    ]);
}

function importLabSoftware(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $labRoom = trim((string)($data['lab_room'] ?? ''));
    $softwareList = $data['software_list'] ?? [];

    if ($labRoom === '' || !is_array($softwareList) || empty($softwareList)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Lab room and software list are required']);
        return;
    }

    $pdo->prepare("DELETE FROM lab_software WHERE lab_room = :lab")->execute([':lab' => $labRoom]);

    $stmt = $pdo->prepare("INSERT INTO lab_software (lab_room, software_name) VALUES (:lab, :software)");
    foreach ($softwareList as $sw) {
        if (trim((string)$sw) !== '') {
            $stmt->execute([':lab' => $labRoom, ':software' => trim((string)$sw)]);
        }
    }

    echo json_encode(['success' => true, 'message' => 'Software imported successfully']);
}

function getSystemSettings(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
    $settings = [];
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    echo json_encode(['success' => true, 'settings' => $settings]);
}

function toggleReservations(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $enabled = isset($data['enabled']) && $data['enabled'] ? '1' : '0';
    
    $pdo->prepare("UPDATE system_settings SET setting_value = :val WHERE setting_key = 'reservations_enabled'")->execute([':val' => $enabled]);
    echo json_encode(['success' => true, 'message' => 'Reservation settings updated']);
}

function getAdminPcStatus(PDO $pdo): void
{
    $pc = trim($_GET['pc'] ?? '');
    if ($pc === '') {
        http_response_code(400);
        return;
    }

    $stmt = $pdo->prepare("SELECT s.id, s.user_id, s.purpose, s.time_in, TIMESTAMPDIFF(SECOND, s.time_in, NOW()) AS duration_seconds, u.first_name, u.last_name, u.id_number 
        FROM sitin_sessions s 
        INNER JOIN users u ON u.id = s.user_id 
        WHERE s.lab_room = :pc AND s.status = 'active' LIMIT 1");
    $stmt->execute([':pc' => $pc]);
    $activeSession = $stmt->fetch();

    echo json_encode([
        'success' => true,
        'active_session' => $activeSession ?: null
    ]);
}

function adminForceLogout(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $sessionId = (int)($data['session_id'] ?? 0);

    $stmt = $pdo->prepare("UPDATE sitin_sessions SET status = 'completed', time_out = NOW() WHERE id = :id AND status = 'active'");
    $stmt->execute([':id' => $sessionId]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'User logged out successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Session not found or already completed']);
    }
}

function createReservation(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber = trim((string)($data['id_number'] ?? ''));
    $labRoom = trim((string)($data['lab_room'] ?? ''));
    $purpose = trim((string)($data['purpose'] ?? ''));
    $preferredDate = trim((string)($data['preferred_date'] ?? '')) ?: null;
    $preferredTime = trim((string)($data['preferred_time'] ?? '')) ?: null;

    if ($idNumber === '' || $labRoom === '' || $purpose === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID Number, Lab Room, and Purpose are required']);
        return;
    }

    $settingStmt = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'reservations_enabled'");
    $isEnabled = $settingStmt->fetchColumn();
    if ($isEnabled !== false && $isEnabled === '0') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Reservations are currently disabled by the administrator.']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id, remaining_sessions FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $user = $userStmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    if ((int)$user['remaining_sessions'] <= 0) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'No remaining sessions left']);
        return;
    }

    $insertStmt = $pdo->prepare("INSERT INTO reservations (user_id, lab_room, purpose, preferred_date, preferred_time, status) VALUES (:user_id, :lab_room, :purpose, :preferred_date, :preferred_time, 'pending')");
    $insertStmt->execute([
        ':user_id' => (int)$user['id'],
        ':lab_room' => $labRoom,
        ':purpose' => $purpose,
        ':preferred_date' => $preferredDate,
        ':preferred_time' => $preferredTime,
    ]);

    echo json_encode(['success' => true, 'message' => 'Reservation submitted successfully']);
}

function getStudentReservations(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number is required']);
        return;
    }

    $userStmt = $pdo->prepare("SELECT id FROM users WHERE id_number = :id_number AND role = 'student' LIMIT 1");
    $userStmt->execute([':id_number' => $idNumber]);
    $userId = (int)($userStmt->fetchColumn() ?: 0);
    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $stmt = $pdo->prepare("SELECT id, lab_room, purpose, preferred_date, preferred_time, status, created_at FROM reservations WHERE user_id = :user_id ORDER BY created_at DESC");
    $stmt->execute([':user_id' => $userId]);

    echo json_encode(['success' => true, 'reservations' => $stmt->fetchAll()]);
}

function getAdminReservations(PDO $pdo): void
{
    $stmt = $pdo->prepare("SELECT r.id, r.lab_room, r.purpose, r.preferred_date, r.preferred_time, r.status, r.created_at, u.id_number, u.first_name, u.last_name, u.remaining_sessions FROM reservations r INNER JOIN users u ON u.id = r.user_id ORDER BY r.created_at DESC");
    $stmt->execute();

    echo json_encode(['success' => true, 'reservations' => $stmt->fetchAll()]);
}

function approveReservation(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $reservationId = (int)($data['reservation_id'] ?? 0);
    if ($reservationId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid reservation ID']);
        return;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT r.id, r.user_id, r.lab_room, r.purpose, r.status, u.remaining_sessions FROM reservations r INNER JOIN users u ON u.id = r.user_id WHERE r.id = :id LIMIT 1 FOR UPDATE");
        $stmt->execute([':id' => $reservationId]);
        $reservation = $stmt->fetch();

        if (!$reservation) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Reservation not found']);
            return;
        }

        if ($reservation['status'] !== 'pending') {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Reservation already processed']);
            return;
        }

        if ((int)$reservation['remaining_sessions'] <= 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Student has no remaining sessions']);
            return;
        }

        $activeCheck = $pdo->prepare("SELECT id FROM sitin_sessions WHERE user_id = :user_id AND status = 'active' LIMIT 1");
        $activeCheck->execute([':user_id' => (int)$reservation['user_id']]);
        if ($activeCheck->fetch()) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Student already has an active session']);
            return;
        }

        $pdo->prepare("INSERT INTO sitin_sessions (user_id, lab_room, purpose, status, time_in) VALUES (:user_id, :lab_room, :purpose, 'active', NOW())")
            ->execute([
                ':user_id' => (int)$reservation['user_id'],
                ':lab_room' => $reservation['lab_room'],
                ':purpose' => $reservation['purpose'],
            ]);

        $pdo->prepare("UPDATE users SET remaining_sessions = remaining_sessions - 1 WHERE id = :user_id AND remaining_sessions > 0")
            ->execute([':user_id' => (int)$reservation['user_id']]);

        $pdo->prepare("UPDATE reservations SET status = 'approved' WHERE id = :id")
            ->execute([':id' => $reservationId]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Reservation approved and session started']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to approve reservation: ' . $e->getMessage()]);
    }
}

function rejectReservation(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $reservationId = (int)($data['reservation_id'] ?? 0);
    if ($reservationId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid reservation ID']);
        return;
    }

    $stmt = $pdo->prepare("UPDATE reservations SET status = 'rejected' WHERE id = :id AND status = 'pending'");
    $stmt->execute([':id' => $reservationId]);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Reservation not found or already processed']);
        return;
    }

    echo json_encode(['success' => true, 'message' => 'Reservation rejected']);
}

function formatDurationLabel(int $seconds): string
{
    if ($seconds < 60) {
        return $seconds . ' sec';
    }

    $minutes = intdiv($seconds, 60);
    if ($minutes < 60) {
        return $minutes . ' min';
    }

    $hours = intdiv($minutes, 60);
    $remainingMinutes = $minutes % 60;
    return $hours . ' hr' . ($hours > 1 ? 's' : '') . ($remainingMinutes > 0 ? ' ' . $remainingMinutes . ' min' : '');
}

function getLabOccupancy(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT DISTINCT lab_room FROM sitin_sessions WHERE status = 'active' ORDER BY lab_room");
    $occupied = [];
    foreach ($stmt->fetchAll() as $row) {
        $occupied[] = $row['lab_room'];
    }

    // Also return admin-set statuses
    $statusStmt = $pdo->query("SELECT pc_id, status FROM pc_statuses ORDER BY CAST(SUBSTRING(pc_id,2) AS UNSIGNED)");
    $statuses = [];
    foreach ($statusStmt->fetchAll() as $row) {
        $statuses[$row['pc_id']] = $row['status'];
    }

    echo json_encode([
        'success' => true,
        'occupied' => $occupied,
        'statuses' => $statuses,
    ]);
}

function getPcStatuses(PDO $pdo): void
{
    // Ensure all 50 PCs exist
    $insert = $pdo->prepare("INSERT IGNORE INTO pc_statuses (pc_id, status) VALUES (:pc_id, 'available')");
    for ($i = 1; $i <= 50; $i++) {
        $insert->execute([':pc_id' => 'S' . $i]);
    }

    $stmt = $pdo->query("SELECT pc_id, status FROM pc_statuses ORDER BY CAST(SUBSTRING(pc_id,2) AS UNSIGNED)");
    $statuses = [];
    foreach ($stmt->fetchAll() as $row) {
        $statuses[$row['pc_id']] = $row['status'];
    }

    // Also get currently occupied PCs from active sessions
    $occStmt = $pdo->query("SELECT DISTINCT lab_room FROM sitin_sessions WHERE status = 'active'");
    $occupied = array_column($occStmt->fetchAll(), 'lab_room');

    echo json_encode([
        'success' => true,
        'statuses' => $statuses,
        'occupied' => $occupied,
    ]);
}

function setPcStatus(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $allowed = ['available', 'maintenance', 'out_of_order'];

    // Bulk update: { pcs: ['S1','S2',...], status: 'maintenance' }
    // Single update: { pc_id: 'S1', status: 'maintenance' }
    // Bulk all: { all: true, status: 'available' }

    if (!empty($data['all'])) {
        $status = in_array($data['status'], $allowed, true) ? $data['status'] : 'available';
        $pdo->prepare("UPDATE pc_statuses SET status = :status")->execute([':status' => $status]);
        echo json_encode(['success' => true, 'message' => 'All PCs updated']);
        return;
    }

    if (!empty($data['pcs']) && is_array($data['pcs'])) {
        $status = in_array($data['status'], $allowed, true) ? $data['status'] : 'available';
        $stmt = $pdo->prepare("INSERT INTO pc_statuses (pc_id, status) VALUES (:pc_id, :status)
            ON DUPLICATE KEY UPDATE status = VALUES(status)");
        foreach ($data['pcs'] as $pc) {
            $pc = trim((string)$pc);
            if (preg_match('/^S([1-9]|[1-4][0-9]|50)$/', $pc)) {
                $stmt->execute([':pc_id' => $pc, ':status' => $status]);
            }
        }
        echo json_encode(['success' => true, 'message' => 'PCs updated']);
        return;
    }

    $pcId = trim((string)($data['pc_id'] ?? ''));
    $status = $data['status'] ?? 'available';

    if (!preg_match('/^S([1-9]|[1-4][0-9]|50)$/', $pcId)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid PC id']);
        return;
    }
    if (!in_array($status, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid status']);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO pc_statuses (pc_id, status) VALUES (:pc_id, :status)
        ON DUPLICATE KEY UPDATE status = VALUES(status)");
    $stmt->execute([':pc_id' => $pcId, ':status' => $status]);

    echo json_encode(['success' => true, 'message' => 'PC status updated']);
}

function getSoftwareUploads(PDO $pdo): void
{
    $lab = trim($_GET['lab'] ?? '');
    // OPTIMIZATION: Exclude file_data (LONGTEXT) from list to prevent memory issues and slow loads
    $sql = "SELECT id, title, description, lab_room as lab, filename, file_size as size, uploaded_by as uploadedBy, created_at as date 
            FROM software_uploads";
    $params = [];
    
    if ($lab !== '' && $lab !== 'All Labs') {
        $sql .= " WHERE lab_room = :lab OR lab_room = 'All Labs'";
        $params[':lab'] = $lab;
    }
    
    $sql .= " ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    echo json_encode([
        'success' => true,
        'software' => $stmt->fetchAll()
    ]);
}

function getSoftwareFile(PDO $pdo): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        return;
    }

    $stmt = $pdo->prepare("SELECT filename, file_path FROM software_uploads WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $file = $stmt->fetch();

    if (!$file) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'File not found']);
        return;
    }

    $uploadDir = __DIR__ . '/../uploads/software/';
    $fullPath  = $uploadDir . basename($file['file_path']);

    if (!is_file($fullPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Physical file missing on server.']);
        return;
    }

    // Stream the file directly — no base64, no memory bloat
    $mime = mime_content_type($fullPath) ?: 'application/octet-stream';
    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . addslashes($file['filename']) . '"');
    header('Content-Length: ' . filesize($fullPath));
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    // Remove JSON content-type set at top of file
    header_remove('Content-Type');
    header('Content-Type: ' . $mime);
    flush();
    readfile($fullPath);
    exit;
}

function uploadSoftware(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    // ── Validate fields sent as POST form fields ──
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $lab         = trim($_POST['lab'] ?? 'All Labs');
    $uploadedBy  = trim($_POST['uploadedBy'] ?? 'Admin');

    if ($title === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Title is required.']);
        return;
    }

    // ── Validate uploaded file ──
    if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No file was uploaded.']);
        return;
    }

    $file = $_FILES['file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $phpErrors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds the server upload_max_filesize limit. Ask your admin to raise it in php.ini.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds the MAX_FILE_SIZE directive in the form.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. Try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder on the server.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk — check server permissions.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the upload.',
        ];
        $msg = $phpErrors[$file['error']] ?? "PHP upload error code {$file['error']}.";
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $msg]);
        return;
    }

    // ── Extension allow-list ──
    $allowed = ['exe','msi','zip','rar','7z','iso','pdf','txt','doc','docx'];
    $origName = $file['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "File type '.$ext' is not allowed."]);
        return;
    }

    // ── Build a safe storage filename ──
    $uploadDir = __DIR__ . '/../uploads/software/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
        file_put_contents($uploadDir . '.htaccess', "Options -Indexes\nDeny from all\n");
    }

    $safeBase  = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    $storeName = uniqid($safeBase . '_', true) . '.' . $ext;
    $destPath  = $uploadDir . $storeName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Could not move uploaded file to storage. Check folder permissions.']);
        return;
    }

    // ── Format human-readable size ──
    $bytes = $file['size'];
    if ($bytes >= 1073741824)      $sizeLabel = number_format($bytes / 1073741824, 2) . ' GB';
    elseif ($bytes >= 1048576)     $sizeLabel = number_format($bytes / 1048576, 2)    . ' MB';
    elseif ($bytes >= 1024)        $sizeLabel = number_format($bytes / 1024, 2)        . ' KB';
    else                           $sizeLabel = $bytes . ' B';

    // ── Insert record (no file_data — just the path) ──
    try {
        $stmt = $pdo->prepare("INSERT INTO software_uploads
            (title, description, lab_room, filename, file_size, file_path, uploaded_by)
            VALUES (:title, :description, :lab, :filename, :size, :path, :uploadedBy)");
        $stmt->execute([
            ':title'      => $title,
            ':description'=> $description,
            ':lab'        => $lab,
            ':filename'   => $origName,
            ':size'       => $sizeLabel,
            ':path'       => $storeName,
            ':uploadedBy' => $uploadedBy,
        ]);

        echo json_encode(['success' => true, 'message' => 'Software uploaded successfully.']);
    } catch (PDOException $e) {
        // Clean up the file we just moved if the DB insert fails
        @unlink($destPath);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
}

function deleteSoftware(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int)($data['id'] ?? 0);

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        return;
    }

    // Fetch the file path before deleting the record so we can clean up
    $stmt = $pdo->prepare("SELECT file_path FROM software_uploads WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    $del = $pdo->prepare("DELETE FROM software_uploads WHERE id = :id");
    $del->execute([':id' => $id]);

    // Remove the physical file (best-effort; don't fail if already gone)
    if ($row && $row['file_path'] !== '') {
        $path = __DIR__ . '/../uploads/software/' . basename($row['file_path']);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    echo json_encode(['success' => true, 'message' => 'Software deleted successfully']);
}

// ── Auto-create reward_redemptions table ──
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS reward_redemptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        item_name VARCHAR(150) NOT NULL,
        item_cost INT NOT NULL,
        status ENUM('pending','claimed','rejected') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_user_id (user_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) { /* already exists */ }

function redeemReward(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    $idNumber  = trim((string)($data['id_number'] ?? ''));
    $itemName  = trim((string)($data['item_name'] ?? ''));
    $itemCost  = (int)($data['item_cost'] ?? 0);

    if ($idNumber === '' || $itemName === '' || $itemCost <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
        return;
    }

    // Fetch student and check points
    $stmt = $pdo->prepare("SELECT id, reward_points FROM users WHERE id_number = :id AND role = 'student' LIMIT 1");
    $stmt->execute([':id' => $idNumber]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found.']);
        return;
    }

    if ((int)$user['reward_points'] < $itemCost) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Insufficient points. You have {$user['reward_points']} pts but need {$itemCost} pts."]);
        return;
    }

    $pdo->beginTransaction();
    try {
        // Deduct points
        $pdo->prepare("UPDATE users SET reward_points = reward_points - :cost WHERE id = :id")
            ->execute([':cost' => $itemCost, ':id' => $user['id']]);

        // Log deduction in reward_events
        $pdo->prepare("INSERT INTO reward_events (user_id, source_type, source_id, points, description) VALUES (:uid, 'redemption', 0, :pts, :desc)")
            ->execute([':uid' => $user['id'], ':pts' => -$itemCost, ':desc' => "Redeemed: {$itemName}"]);

        // Create redemption record
        $pdo->prepare("INSERT INTO reward_redemptions (user_id, item_name, item_cost) VALUES (:uid, :item, :cost)")
            ->execute([':uid' => $user['id'], ':item' => $itemName, ':cost' => $itemCost]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Redemption submitted. Ready for pickup!']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Redemption failed: ' . $e->getMessage()]);
    }
}

function getRedemptions(PDO $pdo): void
{
    $idNumber = trim($_GET['id_number'] ?? '');
    if ($idNumber === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID number required.']);
        return;
    }

    $stmt = $pdo->prepare("SELECT rr.id, rr.item_name, rr.item_cost, rr.status, rr.created_at
        FROM reward_redemptions rr
        INNER JOIN users u ON u.id = rr.user_id
        WHERE u.id_number = :id
        ORDER BY rr.created_at DESC");
    $stmt->execute([':id' => $idNumber]);

    echo json_encode(['success' => true, 'redemptions' => $stmt->fetchAll()]);
}

function getAdminRedemptions(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT rr.id, rr.item_name, rr.item_cost, rr.status, rr.created_at,
        u.id_number, u.first_name, u.last_name, u.course, u.year_level
        FROM reward_redemptions rr
        INNER JOIN users u ON u.id = rr.user_id
        ORDER BY rr.created_at DESC");

    echo json_encode(['success' => true, 'redemptions' => $stmt->fetchAll()]);
}

function updateRedemption(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }

    $data   = json_decode(file_get_contents('php://input'), true);
    $id     = (int)($data['id'] ?? 0);
    $status = trim((string)($data['status'] ?? ''));

    if ($id <= 0 || !in_array($status, ['claimed', 'rejected'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
        return;
    }

    // If rejecting a pending redemption, refund the points
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT rr.user_id, rr.item_cost, rr.item_name, rr.status FROM reward_redemptions rr WHERE rr.id = :id LIMIT 1 FOR UPDATE");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Redemption not found.']);
            return;
        }

        if ($row['status'] !== 'pending') {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Redemption already processed.']);
            return;
        }

        // Refund points if rejecting
        if ($status === 'rejected') {
            $pdo->prepare("UPDATE users SET reward_points = reward_points + :cost WHERE id = :uid")
                ->execute([':cost' => $row['item_cost'], ':uid' => $row['user_id']]);
            $pdo->prepare("INSERT INTO reward_events (user_id, source_type, source_id, points, description) VALUES (:uid, 'refund', :rid, :pts, :desc)")
                ->execute([':uid' => $row['user_id'], ':rid' => $id, ':pts' => $row['item_cost'], ':desc' => "Refund: {$row['item_name']} redemption rejected"]);
        }

        $pdo->prepare("UPDATE reward_redemptions SET status = :status WHERE id = :id")
            ->execute([':status' => $status, ':id' => $id]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Redemption updated.']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $e->getMessage()]);
    }
}
