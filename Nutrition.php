<?php
// ============================================================
//  FILE: api/nutrition.php
//  PURPOSE: Log meals and retrieve nutrition plan
//
//  ENDPOINTS:
//    POST /api/nutrition.php?action=log      → Log a meal
//    GET  /api/nutrition.php?action=today    → Get today's meal logs
//    GET  /api/nutrition.php?action=plan     → Get personalized meal plan
//    GET  /api/nutrition.php?action=summary  → Get today's totals
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

$action = $_GET['action'] ?? '';
$userId = getAuthUserId();
$today  = date('Y-m-d');

// ---------------------------------------------------------------
// LOG A MEAL
// ---------------------------------------------------------------
if ($action === 'log') {

    $body      = getRequestBody();
    $mealName  = clean($body['meal_name']  ?? '');
    $foodItems = clean($body['food_items'] ?? '');
    $proteinG  = (float)($body['protein_g'] ?? 0);
    $calories  = (int)($body['calories']   ?? 0);

    if (!$mealName) sendError('Meal name is required.');

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        INSERT INTO meal_logs (user_id, meal_name, food_items, protein_g, calories, log_date)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->bind_param('issdis', $userId, $mealName, $foodItems, $proteinG, $calories, $today);

    if ($stmt->execute()) {
        sendSuccess([
            'meal_name'  => $mealName,
            'protein_g'  => $proteinG,
            'calories'   => $calories,
            'log_date'   => $today,
        ], "{$mealName} logged successfully!");
    } else {
        sendError('Failed to log meal.');
    }

    $stmt->close();
    $conn->close();
}

// ---------------------------------------------------------------
// TODAY — all meals logged today
// ---------------------------------------------------------------
elseif ($action === 'today') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT id, meal_name, food_items, protein_g, calories, log_date, created_at
        FROM meal_logs
        WHERE user_id = ? AND log_date = ?
        ORDER BY created_at ASC
    ');
    $stmt->bind_param('is', $userId, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $meals  = [];
    while ($row = $result->fetch_assoc()) {
        $meals[] = $row;
    }
    $stmt->close();
    $conn->close();

    sendSuccess($meals, count($meals) . ' meals logged today.');
}

// ---------------------------------------------------------------
// SUMMARY — total protein & calories today vs goals
// ---------------------------------------------------------------
elseif ($action === 'summary') {

    $conn = getDBConnection();

    // Get today's totals
    $stmt = $conn->prepare('
        SELECT
            COALESCE(SUM(protein_g), 0)  AS total_protein,
            COALESCE(SUM(calories), 0)   AS total_calories,
            COUNT(*)                      AS meals_logged
        FROM meal_logs
        WHERE user_id = ? AND log_date = ?
    ');
    $stmt->bind_param('is', $userId, $today);
    $stmt->execute();
    $totals = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Get user's goals from profile
    $goalStmt = $conn->prepare('
        SELECT protein_goal, target_calories FROM profiles WHERE user_id = ?
    ');
    $goalStmt->bind_param('i', $userId);
    $goalStmt->execute();
    $goals = $goalStmt->get_result()->fetch_assoc();
    $goalStmt->close();
    $conn->close();

    $proteinGoal  = $goals['protein_goal']      ?? 120;
    $calGoal      = $goals['target_calories']   ?? 2000;
    $totalProtein = round($totals['total_protein']);
    $totalCal     = (int)$totals['total_calories'];

    sendSuccess([
        'total_protein_g'    => $totalProtein,
        'protein_goal_g'     => $proteinGoal,
        'protein_pct'        => min(round(($totalProtein / $proteinGoal) * 100), 100),
        'total_calories'     => $totalCal,
        'calorie_goal'       => $calGoal,
        'calorie_pct'        => min(round(($totalCal / $calGoal) * 100), 100),
        'meals_logged'       => (int)$totals['meals_logged'],
        'remaining_protein'  => max($proteinGoal - $totalProtein, 0),
        'remaining_calories' => max($calGoal - $totalCal, 0),
    ], 'Nutrition summary for today.');
}

// ---------------------------------------------------------------
// PLAN — personalized meal plan based on profile
// ---------------------------------------------------------------
elseif ($action === 'plan') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT fitness_goal, target_calories, protein_goal, weight_kg
        FROM profiles WHERE user_id = ?
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $conn->close();

    if (!$profile) sendError('Profile not found.', 404);

    $goal      = $profile['fitness_goal'];
    $totalCal  = (int)$profile['target_calories'];
    $protein   = (int)$profile['protein_goal'];
    $carbs     = round(($totalCal * 0.45) / 4);
    $fats      = round(($totalCal * 0.25) / 9);

    $mealPlan = [
        'macros' => [
            'calories' => $totalCal,
            'protein'  => $protein,
            'carbs'    => $carbs,
            'fats'     => $fats,
        ],
        'meals' => [
            [
                'meal'  => 'Breakfast',
                'time'  => '7:00 AM',
                'foods' => [
                    ['item' => 'Greek Yogurt (200g)',    'protein_g' => 20, 'calories' => 130],
                    ['item' => 'Oats with Banana',       'protein_g' => 8,  'calories' => 250],
                    ['item' => 'Boiled Eggs (2)',         'protein_g' => 12, 'calories' => 150],
                    ['item' => 'Almonds (30g)',           'protein_g' => 6,  'calories' => 180],
                ],
            ],
            [
                'meal'  => 'Mid-Morning Snack',
                'time'  => '10:30 AM',
                'foods' => [
                    ['item' => 'Whey Protein Shake',     'protein_g' => 25, 'calories' => 150],
                    ['item' => 'Apple + Peanut Butter',  'protein_g' => 7,  'calories' => 200],
                ],
            ],
            [
                'meal'  => 'Lunch',
                'time'  => '1:00 PM',
                'foods' => [
                    ['item' => 'Grilled Chicken (150g)', 'protein_g' => 38, 'calories' => 230],
                    ['item' => 'Brown Rice (1 cup)',      'protein_g' => 5,  'calories' => 220],
                    ['item' => 'Mixed Vegetables',        'protein_g' => 4,  'calories' => 80],
                    ['item' => 'Lentil Soup (1 bowl)',    'protein_g' => 12, 'calories' => 150],
                ],
            ],
            [
                'meal'  => 'Evening Snack',
                'time'  => '4:30 PM',
                'foods' => [
                    ['item' => 'Paneer / Tofu (100g)',   'protein_g' => 18, 'calories' => 200],
                    ['item' => 'Sprouts Salad',           'protein_g' => 8,  'calories' => 100],
                ],
            ],
            [
                'meal'  => 'Dinner',
                'time'  => '7:30 PM',
                'foods' => [
                    ['item' => 'Fish / Salmon (150g)',   'protein_g' => 34, 'calories' => 250],
                    ['item' => 'Quinoa / Dal (1 cup)',   'protein_g' => 9,  'calories' => 180],
                    ['item' => 'Leafy Greens Salad',     'protein_g' => 3,  'calories' => 60],
                    ['item' => 'Low-fat Milk (1 glass)', 'protein_g' => 8,  'calories' => 100],
                ],
            ],
        ],
    ];

    sendSuccess($mealPlan, 'Personalized meal plan generated.');
}

else {
    sendError('Invalid action.');
}
?>