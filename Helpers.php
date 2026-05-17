<?php
// ============================================================
//  FILE: config/helpers.php
//  PURPOSE: Shared helper functions used across all API files
// ============================================================

// ----- CORS Headers (allow frontend to call this API) -----
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');            // In production, replace * with your domain
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle browser preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ----- Send a success JSON response -----
function sendSuccess($data = [], $message = 'Success') {
    echo json_encode([
        'success' => true,
        'message' => $message,
        'data'    => $data
    ]);
    exit();
}

// ----- Send an error JSON response -----
function sendError($message = 'An error occurred', $code = 400) {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $message,
        'data'    => null
    ]);
    exit();
}

// ----- Get JSON body from POST request -----
function getRequestBody() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return $data ?? [];
}

// ----- Sanitize a string input -----
function clean($str) {
    return htmlspecialchars(strip_tags(trim($str)));
}

// ----- Simple JWT-like token (for demo; use real JWT library in production) -----
define('SECRET_KEY', 'fitpulse_secret_key_change_this_2024');

function generateToken($userId) {
    $payload = base64_encode(json_encode(['user_id' => $userId, 'exp' => time() + 86400]));
    $sig     = hash_hmac('sha256', $payload, SECRET_KEY);
    return $payload . '.' . $sig;
}

function verifyToken($token) {
    if (!$token) return null;
    $parts = explode('.', $token);
    if (count($parts) !== 2) return null;
    [$payload, $sig] = $parts;
    $expectedSig = hash_hmac('sha256', $payload, SECRET_KEY);
    if (!hash_equals($expectedSig, $sig)) return null;
    $data = json_decode(base64_decode($payload), true);
    if ($data['exp'] < time()) return null;   // Token expired
    return $data['user_id'];
}

// ----- Get authenticated user ID from Authorization header -----
function getAuthUserId() {
    $headers = getallheaders();
    $auth    = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    $token   = str_replace('Bearer ', '', $auth);
    $userId  = verifyToken($token);
    if (!$userId) sendError('Unauthorized. Please login first.', 401);
    return $userId;
}
?>