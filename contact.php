<?php
// ============================================================
//  FILE: api/contact.php
//  PURPOSE: Handle contact form submissions
//
//  ENDPOINT:
//    POST /api/contact.php  → Save contact message
// ============================================================

require_once '../config/helpers.php';
require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Only POST method is allowed.');
}

$body    = getRequestBody();
$name    = clean($body['name']    ?? '');
$email   = clean($body['email']   ?? '');
$subject = clean($body['subject'] ?? 'General Inquiry');
$message = clean($body['message'] ?? '');

// Validate
if (!$name || !$email || !$message) {
    sendError('Name, email and message are required.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendError('Please enter a valid email address.');
}
if (strlen($message) < 10) {
    sendError('Message is too short. Please write at least 10 characters.');
}

$conn = getDBConnection();

$stmt = $conn->prepare('
    INSERT INTO contact_messages (name, email, subject, message)
    VALUES (?, ?, ?, ?)
');
$stmt->bind_param('ssss', $name, $email, $subject, $message);

if ($stmt->execute()) {
    sendSuccess([
        'name'    => $name,
        'email'   => $email,
        'subject' => $subject,
    ], "Thank you {$name}! Your message has been received. We'll get back to you at {$email} soon.");
} else {
    sendError('Failed to send message. Please try again.');
}

$stmt->close();
$conn->close();
?>