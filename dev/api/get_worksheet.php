<?php
require_once __DIR__ . '/../../session_init.php';

header('Content-Type: application/json');

if (empty($_SESSION['email'])) {
    http_response_code(401);
    echo json_encode(['success'=>false,'error'=>'Please log in']);
    exit;
}

$week = $_GET['week_start'] ?? null; // expected YYYY-MM-DD (Sunday)
if (!$week) {
    echo json_encode(['success'=>false,'error'=>'week_start required']);
    exit;
}

$user = $_SESSION['email'] ?? 'anonymous';
$uid = $_SESSION['user_id'] ?? null;

try {
    require_once __DIR__ . '/../../config/config.php'; // provides $conn
    if (isset($conn) && $conn instanceof mysqli) {
        $week_start = $week;
        $uid_param = $uid ? (int)$uid : 0;
        $stmt = $conn->prepare("SELECT payload FROM worksheets WHERE week_start = ? AND (user_id = ? OR user_email = ?) ORDER BY updated_at DESC, created_at DESC LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('sis', $week_start, $uid_param, $user);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res && $row = $res->fetch_assoc()) {
                    $payload = json_decode($row['payload'], true);
                    if ($payload && isset($payload['rows'])) {
                        echo json_encode(['success'=>true,'data'=>$payload]);
                        exit;
                    }
                }
            }
            $stmt->close();
        }
    }
} catch (Throwable $e) {
    error_log('get_worksheet: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Unable to load worksheet']);
    exit;
}

echo json_encode(['success'=>true,'data'=>null]);
