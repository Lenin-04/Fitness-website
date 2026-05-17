<?php
// ============================================================
//  FILE: api/auth.php
//  PURPOSE: Handle user Register & Login
//
//  ENDPOINTS:
//    POST /api/auth.php?action=register  → Create new account
//    POST /api/auth.php?action=login     → Login, returns token
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

$action = $_GET['action'] ?? '';
$body   = getRequestBody();

// ---------------------------------------------------------------
// REGISTER
// ---------------------------------------------------------------
if ($action === 'register') {

    // 1. Read & validate inputs
    $name     = clean($body['name']     ?? '');
    $email    = clean($body['email']    ?? '');
    $password =       $body['password'] ?? '';

    if (!$name || !$email || !$password) {
        sendError('Name, email and password are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendError('Invalid email address.');
    }
    if (strlen($password) < 6) {
        sendError('Password must be at least 6 characters.');
    }

    $conn = getDBConnection();

    // 2. Check if email already exists
    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        sendError('Email is already registered. Please login.');
    }
    $stmt->close();

    // 3. Hash the password (NEVER store plain passwords)
    $hashed = password_hash($password, PASSWORD_BCRYPT);

    // 4. Insert new user
    $stmt = $conn->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $name, $email, $hashed);

    if ($stmt->execute()) {
        $userId = $conn->insert_id;
        $token  = generateToken($userId);
        sendSuccess([
            'user_id' => $userId,
            'name'    => $name,
            'email'   => $email,
            'token'   => $token
        ], 'Account created successfully! Welcome to FitPulse.');
    } else {
        sendError('Registration failed. Please try again.');
    }

    $stmt->close();
    $conn->close();
}

// ---------------------------------------------------------------
// LOGIN
// ---------------------------------------------------------------
elseif ($action === 'login') {

    $email    = clean($body['email']    ?? '');
    $password =       $body['password'] ?? '';

    if (!$email || !$password) {
        sendError('Email and password are required.');
    }

    $conn = getDBConnection();

    // Find user by email
    $stmt = $conn->prepare('SELECT id, name, email, password FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user   = $result->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password'])) {
        sendError('Invalid email or password.', 401);
    }

    $token = generateToken($user['id']);

    sendSuccess([
        'user_id' => $user['id'],
        'name'    => $user['name'],
        'email'   => $user['email'],
        'token'   => $token
    ], 'Login successful! Welcome back, ' . $user['name'] . '.');

    $conn->close();
}

else {
    sendError('Invalid action. Use ?action=register or ?action=login');
}
?>