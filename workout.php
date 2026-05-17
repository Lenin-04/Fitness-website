<?php
// ============================================================
//  FILE: api/workout.php
//  PURPOSE: Log and retrieve workout sessions
//
//  ENDPOINTS:
//    POST /api/workout.php?action=log      → Log a completed workout
//    GET  /api/workout.php?action=history  → Get last 30 days of logs
//    GET  /api/workout.php?action=streak   → Get weekly streak (7 days)
//    GET  /api/workout.php?action=plan     → Get recommended workout plan
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

$action = $_GET['action'] ?? '';
$userId = getAuthUserId();
$today  = date('Y-m-d');

// ---------------------------------------------------------------
// LOG — mark a workout as done today
// ---------------------------------------------------------------
if ($action === 'log') {

    $body        = getRequestBody();
    $dayName     = clean($body['day_name']     ?? date('l'));
    $workoutType = clean($body['workout_type'] ?? '');
    $notes       = clean($body['notes']        ?? '');

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        INSERT INTO workout_logs (user_id, day_name, workout_type, notes, log_date)
        VALUES (?, ?, ?, ?, ?)
    ');
    $stmt->bind_param('issss', $userId, $dayName, $workoutType, $notes, $today);

    if ($stmt->execute()) {
        sendSuccess([
            'day_name'     => $dayName,
            'workout_type' => $workoutType,
            'log_date'     => $today,
        ], "Workout logged! Great job completing your {$dayName} session! 💪");
    } else {
        sendError('Failed to log workout.');
    }

    $stmt->close();
    $conn->close();
}

// ---------------------------------------------------------------
// STREAK — which days this week have been completed
// ---------------------------------------------------------------
elseif ($action === 'streak') {

    $conn = getDBConnection();

    // Get Monday of current week
    $monday = date('Y-m-d', strtotime('monday this week'));
    $sunday = date('Y-m-d', strtotime('sunday this week'));

    $stmt = $conn->prepare('
        SELECT DAYNAME(log_date) AS day_name, log_date, workout_type
        FROM workout_logs
        WHERE user_id = ? AND log_date BETWEEN ? AND ?
        ORDER BY log_date ASC
    ');
    $stmt->bind_param('iss', $userId, $monday, $sunday);
    $stmt->execute();
    $result = $stmt->get_result();

    $weekDays = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    $streak   = [];

    foreach ($weekDays as $day) {
        $streak[$day] = ['completed' => false, 'workout_type' => null, 'date' => null];
    }

    while ($row = $result->fetch_assoc()) {
        $day = $row['day_name'];
        if (isset($streak[$day])) {
            $streak[$day] = [
                'completed'    => true,
                'workout_type' => $row['workout_type'],
                'date'         => $row['log_date'],
            ];
        }
    }

    $completedCount = count(array_filter($streak, fn($d) => $d['completed']));

    $stmt->close();
    $conn->close();

    sendSuccess([
        'week_streak'     => $streak,
        'days_completed'  => $completedCount,
        'week_start'      => $monday,
        'week_end'        => $sunday,
    ], "This week: {$completedCount}/7 days completed.");
}

// ---------------------------------------------------------------
// HISTORY — last 30 workouts
// ---------------------------------------------------------------
elseif ($action === 'history') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT id, day_name, workout_type, notes, log_date, created_at
        FROM workout_logs
        WHERE user_id = ?
        ORDER BY log_date DESC
        LIMIT 30
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result   = $stmt->get_result();
    $workouts = [];
    while ($row = $result->fetch_assoc()) {
        $workouts[] = $row;
    }
    $stmt->close();
    $conn->close();

    sendSuccess($workouts, count($workouts) . ' workout sessions found.');
}

// ---------------------------------------------------------------
// PLAN — return the personalized workout plan based on goal
// ---------------------------------------------------------------
elseif ($action === 'plan') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('SELECT fitness_goal, activity_level, age FROM profiles WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result  = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if (!$profile) sendError('Profile not found. Please complete setup first.', 404);

    $plan = getWorkoutPlan($profile['fitness_goal'], $profile['activity_level'], $profile['age']);
    sendSuccess($plan, 'Workout plan generated for goal: ' . $profile['fitness_goal']);
}

else {
    sendError('Invalid action.');
}

// ---------------------------------------------------------------
// Helper: Return workout plan array based on goal
// ---------------------------------------------------------------
function getWorkoutPlan($goal, $activity, $age) {
    $isIntense = in_array($activity, ['active', 'extra']);
    $isElder   = $age > 50;

    $plans = [
        'lose' => [
            ['day' => 'Monday',    'type' => 'Cardio + Core',     'focus' => 'HIIT + Abs'],
            ['day' => 'Tuesday',   'type' => 'Upper Body',        'focus' => 'Push-ups, Rows, Press'],
            ['day' => 'Wednesday', 'type' => 'Active Recovery',   'focus' => 'Walk + Yoga'],
            ['day' => 'Thursday',  'type' => 'Lower Body',        'focus' => 'Squats, Lunges, Glutes'],
            ['day' => 'Friday',    'type' => 'HIIT Cardio',       'focus' => 'Burpees, Jumping Jacks'],
            ['day' => 'Saturday',  'type' => 'Full Body',         'focus' => 'Circuit Training'],
            ['day' => 'Sunday',    'type' => 'Rest Day',          'focus' => 'Stretch + Meal Prep'],
        ],
        'gain' => [
            ['day' => 'Monday',    'type' => 'Chest + Triceps',   'focus' => 'Bench Press, Dips'],
            ['day' => 'Tuesday',   'type' => 'Back + Biceps',     'focus' => 'Pull-ups, Rows, Curls'],
            ['day' => 'Wednesday', 'type' => 'Legs',              'focus' => 'Squats, Deadlifts, Press'],
            ['day' => 'Thursday',  'type' => 'Shoulders',         'focus' => 'OHP, Lateral Raises'],
            ['day' => 'Friday',    'type' => 'Full Body Power',   'focus' => 'Compound Lifts'],
            ['day' => 'Saturday',  'type' => 'Arms + Core',       'focus' => 'Isolation + Planks'],
            ['day' => 'Sunday',    'type' => 'Rest + Recovery',   'focus' => 'Foam Roll + Sleep'],
        ],
        'endurance' => [
            ['day' => 'Monday',    'type' => 'Long Run',          'focus' => '30-45 min steady pace'],
            ['day' => 'Tuesday',   'type' => 'Strength Circuit',  'focus' => 'Full body light weights'],
            ['day' => 'Wednesday', 'type' => 'Cycling / Swim',    'focus' => 'Cross-training 40 min'],
            ['day' => 'Thursday',  'type' => 'Tempo Run',         'focus' => 'Faster paced 20 min'],
            ['day' => 'Friday',    'type' => 'Core + Mobility',   'focus' => 'Yoga + Plank work'],
            ['day' => 'Saturday',  'type' => 'Long Cardio',       'focus' => '60 min mixed cardio'],
            ['day' => 'Sunday',    'type' => 'Rest',              'focus' => 'Active recovery walk'],
        ],
        'maintain' => [
            ['day' => 'Monday',    'type' => 'Upper Body',        'focus' => 'Moderate weights'],
            ['day' => 'Tuesday',   'type' => 'Cardio',            'focus' => '30 min jog'],
            ['day' => 'Wednesday', 'type' => 'Lower Body',        'focus' => 'Squats + Lunges'],
            ['day' => 'Thursday',  'type' => 'Active Rest',       'focus' => 'Walk + Stretch'],
            ['day' => 'Friday',    'type' => 'Full Body',         'focus' => 'Balanced circuit'],
            ['day' => 'Saturday',  'type' => 'Cardio + Core',     'focus' => 'HIIT light + Abs'],
            ['day' => 'Sunday',    'type' => 'Rest',              'focus' => 'Recovery'],
        ],
    ];

    return $plans[$goal] ?? $plans['maintain'];
}
?>