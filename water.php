<?php
// ============================================================
//  FILE: api/water.php
//  PURPOSE: Log and retrieve daily water intake
//
//  ENDPOINTS:
//    POST /api/water.php?action=log      → Save today's glass count
//    GET  /api/water.php?action=today    → Get today's water log
//    GET  /api/water.php?action=history  → Get last 7 days log
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

$action = $_GET['action'] ?? '';
$userId = getAuthUserId();
$today  = date('Y-m-d');

// ---------------------------------------------------------------
// LOG WATER — save or update today's glass count
// ---------------------------------------------------------------
if ($action === 'log') {

    $body    = getRequestBody();
    $glasses = (int)($body['glasses'] ?? 0);

    if ($glasses < 0 || $glasses > 20) {
        sendError('Glasses must be between 0 and 20.');
    }

    $conn = getDBConnection();

    // INSERT or UPDATE using ON DUPLICATE KEY (because of UNIQUE KEY on user_id + log_date)
    $stmt = $conn->prepare('
        INSERT INTO water_logs (user_id, glasses, log_date)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE glasses = VALUES(glasses)
    ');
    $stmt->bind_param('iis', $userId, $glasses, $today);

    if ($stmt->execute()) {
        // Fetch user's water goal to calculate percentage
        $goalStmt = $conn->prepare('SELECT water_goal_ml FROM profiles WHERE user_id = ?');
        $goalStmt->bind_param('i', $userId);
        $goalStmt->execute();
        $goalResult  = $goalStmt->get_result();
        $profile     = $goalResult->fetch_assoc();
        $goalStmt->close();

        $goalMl      = $profile['water_goal_ml'] ?? 2000;
        $consumedMl  = $glasses * 250;
        $percentage  = min(round(($consumedMl / $goalMl) * 100), 100);

        sendSuccess([
            'glasses'      => $glasses,
            'consumed_ml'  => $consumedMl,
            'goal_ml'      => $goalMl,
            'percentage'   => $percentage,
            'log_date'     => $today,
            'goal_reached' => $consumedMl >= $goalMl,
        ], "Water log updated. You've had {$consumedMl}ml today ({$percentage}% of goal).");
    } else {
        sendError('Failed to save water log.');
    }

    $stmt->close();
    $conn->close();
}

// ---------------------------------------------------------------
// TODAY — get current water log
// ---------------------------------------------------------------
elseif ($action === 'today') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT w.glasses, w.log_date, p.water_goal_ml
        FROM water_logs w
        JOIN profiles p ON p.user_id = w.user_id
        WHERE w.user_id = ? AND w.log_date = ?
    ');
    $stmt->bind_param('is', $userId, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $log    = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if (!$log) {
        sendSuccess([
            'glasses'     => 0,
            'consumed_ml' => 0,
            'goal_ml'     => 2000,
            'percentage'  => 0,
            'log_date'    => $today,
        ], 'No water logged yet today. Stay hydrated!');
    }

    $consumedMl = $log['glasses'] * 250;
    $percentage = min(round(($consumedMl / $log['water_goal_ml']) * 100), 100);

    sendSuccess([
        'glasses'      => (int)$log['glasses'],
        'consumed_ml'  => $consumedMl,
        'goal_ml'      => (int)$log['water_goal_ml'],
        'percentage'   => $percentage,
        'log_date'     => $log['log_date'],
        'goal_reached' => $consumedMl >= $log['water_goal_ml'],
    ]);
}

// ---------------------------------------------------------------
// HISTORY — last 7 days
// ---------------------------------------------------------------
elseif ($action === 'history') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT w.glasses, w.log_date,
               p.water_goal_ml,
               (w.glasses * 250) AS consumed_ml
        FROM water_logs w
        JOIN profiles p ON p.user_id = w.user_id
        WHERE w.user_id = ?
        ORDER BY w.log_date DESC
        LIMIT 7
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $history = [];
    while ($row = $result->fetch_assoc()) {
        $row['percentage'] = min(round(($row['consumed_ml'] / $row['water_goal_ml']) * 100), 100);
        $history[] = $row;
    }

    $stmt->close();
    $conn->close();

    sendSuccess($history, 'Water history for the last 7 days.');
}

else {
    sendError('Invalid action. Use ?action=log, ?action=today, or ?action=history');
}
?>