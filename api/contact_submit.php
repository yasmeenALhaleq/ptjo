<?php
/**
 * PTjo — Contact form submission endpoint.
 * Stores contact requests in the contact_requests database table.
 */
require_once __DIR__ . '/../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Only POST is allowed.', 405);
}

$name = input('name');
$email = input('email');
$subject = input('subject');
$message = input('message');
$sourcePage = input('source_page');

if ($name === '') json_error('Please provide your name.');
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Please provide a valid email address.');
if ($subject === '') json_error('Please provide a subject.');
if ($message === '') json_error('Please provide a message.');

try {
    $st = db()->prepare(
        'INSERT INTO contact_requests (full_name, email, subject, message, source_page)
         VALUES (?, ?, ?, ?, ?)' 
    );
    $st->execute([$name, $email, $subject, $message, $sourcePage]);
} catch (PDOException $e) {
    json_error('Failed to save your request. Please try again later.', 500);
}

json_ok(['message' => 'Contact request submitted successfully.']);
