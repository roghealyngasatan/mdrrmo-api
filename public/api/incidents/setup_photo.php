<?php
declare(strict_types=1);

/**
 * ONE-TIME SETUP: adds photo columns to emergency_incidents.
 * Open once in the browser:
 *   /api/incidents/setup_photo.php?key=YOUR-DISPATCH-API-KEY
 * Then DELETE this file from GitHub.
 */

header('Content-Type: application/json; charset=utf-8');

$key = (string) getenv('DISPATCH_API_KEY');
if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    $pdo = getDatabaseConnection();
    $pdo->exec("
        ALTER TABLE public.emergency_incidents
            ADD COLUMN IF NOT EXISTS photo_data BYTEA,
            ADD COLUMN IF NOT EXISTS photo_mime VARCHAR(50)
    ");
    echo json_encode(['success' => true, 'message' => 'Photo columns are ready.']);
} catch (Throwable $e) {
    error_log('MDRRMO photo setup error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Setup failed. Check Render logs.']);
}
