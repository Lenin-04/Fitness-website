<?php
// ============================================================
//  FILE: api/profile.php
//  PURPOSE: Save and retrieve the user's fitness profile
//           and auto-calculate BMI, TDEE, protein, water goals
//
//  ENDPOINTS:
//    POST /api/profile.php?action=save    → Save profile + calculate all values
//    GET  /api/profile.php?action=get     → Fetch saved profile
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

$action = $_GET['action'] ?? '';
$userId = getAuthUserId();   // Requires valid token in Authorization header

// ---------------------------------------------------------------
// SAVE PROFILE — receives form data, calculates everything
// ---------------------------------------------------------------
if ($action === 'save') {

    $body = getRequestBody();

    // Validate required fields
    $gender   = clean($body['gender']         ?? '');
    $age      = (int)($body['age']            ?? 0);
    $weight   = (float)($body['weight']       ?? 0);
    $height   = (float)($body['height']       ?? 0);
    $goal     = clean($body['fitness_goal']   ?? '');
    $activity = clean($body['activity_level'] ?? '');

    if (!$gender || !$age || !$weight || !$height || !$goal || !$activity) {
        sendError('All fields (gender, age, weight, height, goal, activity) are required.');
    }

    // ------ BMI Calculation ------
    // Formula: weight(kg) / height(m)^2
    $heightM = $height / 100;
    $bmi     = round($weight / ($heightM * $heightM), 2);

    // ------ BMR (Mifflin-St Jeor Equation) ------
    // Male:   10×weight + 6.25×height − 5×age + 5
    // Female: 10×weight + 6.25×height − 5×age − 161
    if ($gender === 'male') {
        $bmr = (10 * $weight) + (6.25 * $height) - (5 * $age) + 5;
    } else {
        $bmr = (10 * $weight) + (6.25 * $height) - (5 * $age) - 161;
    }
    $bmr = round($bmr);

    // ------ TDEE (Total Daily Energy Expenditure) ------
    // Multiply BMR by activity multiplier
    $activityMultipliers = [
        'sedentary' => 1.2,
        'light'     => 1.375,
        'moderate'  => 1.55,
        'active'    => 1.725,
        'extra'     => 1.9
    ];
    $multiplier = $activityMultipliers[$activity] ?? 1.55;
    $tdee       = round($bmr * $multiplier);

    // ------ Target Calories based on goal ------
    switch ($goal) {
        case 'lose':       $targetCal = $tdee - 500; break;  // Calorie deficit
        case 'gain':       $targetCal = $tdee + 300; break;  // Calorie surplus
        case 'endurance':  $targetCal = $tdee + 100; break;  // Slight surplus
        default:           $targetCal = $tdee;               // Maintenance
    }
    $targetCal = round($targetCal);

    // ------ Daily Protein Goal ------
    // 1.6–2.2g per kg of body weight depending on goal
    $proteinFactors = [
        'lose'      => 1.8,
        'gain'      => 2.2,
        'maintain'  => 1.6,
        'endurance' => 1.6,
    ];
    $proteinFactor = $proteinFactors[$goal] ?? 1.6;
    $proteinGoal   = round($weight * $proteinFactor);

    // ------ Daily Water Goal ------
    // 35ml per kg + bonus for activity level
    $waterBonus = [
        'sedentary' => 0,
        'light'     => 200,
        'moderate'  => 400,
        'active'    => 600,
        'extra'     => 800
    ];
    $waterGoalMl = round(($weight * 35) + ($waterBonus[$activity] ?? 400));

    // ------ Save or update profile in database ------
    $conn = getDBConnection();

    // Check if profile already exists for this user
    $checkStmt = $conn->prepare('SELECT id FROM profiles WHERE user_id = ?');
    $checkStmt->bind_param('i', $userId);
    $checkStmt->execute();
    $checkStmt->store_result();
    $exists = $checkStmt->num_rows > 0;
    $checkStmt->close();

    if ($exists) {
        // UPDATE existing profile
        $stmt = $conn->prepare('
            UPDATE profiles SET
                gender=?, age=?, weight_kg=?, height_cm=?, fitness_goal=?, activity_level=?,
                bmi=?, bmr=?, tdee=?, target_calories=?, protein_goal=?, water_goal_ml=?
            WHERE user_id=?
        ');
        $stmt->bind_param(
            'siiddssiiiiii',
            $gender, $age, $weight, $height, $goal, $activity,
            $bmi, $bmr, $tdee, $targetCal, $proteinGoal, $waterGoalMl,
            $userId
        );
    } else {
        // INSERT new profile
        $stmt = $conn->prepare('
            INSERT INTO profiles
                (user_id, gender, age, weight_kg, height_cm, fitness_goal, activity_level,
                 bmi, bmr, tdee, target_calories, protein_goal, water_goal_ml)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->bind_param(
            'isiddssdiiiii',
            $userId, $gender, $age, $weight, $height, $goal, $activity,
            $bmi, $bmr, $tdee, $targetCal, $proteinGoal, $waterGoalMl
        );
    }

    if ($stmt->execute()) {
        sendSuccess([
            'bmi'             => $bmi,
            'bmi_category'    => getBMICategory($bmi),
            'bmr'             => $bmr,
            'tdee'            => $tdee,
            'target_calories' => $targetCal,
            'protein_goal_g'  => $proteinGoal,
            'water_goal_ml'   => $waterGoalMl,
            'ideal_weight'    => getIdealWeightRange($height),
        ], 'Profile saved and plan generated successfully!');
    } else {
        sendError('Failed to save profile: ' . $conn->error);
    }

    $stmt->close();
    $conn->close();
}

// ---------------------------------------------------------------
// GET PROFILE
// ---------------------------------------------------------------
elseif ($action === 'get') {

    $conn = getDBConnection();

    $stmt = $conn->prepare('
        SELECT p.*, u.name, u.email
        FROM profiles p
        JOIN users u ON u.id = p.user_id
        WHERE p.user_id = ?
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result  = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if (!$profile) {
        sendError('No profile found. Please complete the setup form first.', 404);
    }

    $profile['bmi_category']  = getBMICategory((float)$profile['bmi']);
    $profile['ideal_weight']  = getIdealWeightRange((float)$profile['height_cm']);

    sendSuccess($profile, 'Profile retrieved successfully.');
}

else {
    sendError('Invalid action. Use ?action=save or ?action=get');
}

// ---------------------------------------------------------------
// Helper: BMI Category string
// ---------------------------------------------------------------
function getBMICategory($bmi) {
    if ($bmi < 18.5) return 'Underweight';
    if ($bmi < 25.0) return 'Healthy Weight';
    if ($bmi < 30.0) return 'Overweight';
    if ($bmi < 35.0) return 'Obese Class I';
    return 'Obese Class II+';
}

// ---------------------------------------------------------------
// Helper: Ideal weight range for given height
// ---------------------------------------------------------------
function getIdealWeightRange($heightCm) {
    $heightM = $heightCm / 100;
    $min = round(18.5 * $heightM * $heightM);
    $max = round(24.9 * $heightM * $heightM);
    return "{$min}–{$max} kg";
}
?>