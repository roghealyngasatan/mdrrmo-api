<?php
declare(strict_types=1);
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
            ADD COLUMN IF NOT EXISTS responder_type  VARCHAR(50),
            ADD COLUMN IF NOT EXISTS responder_name  VARCHAR(120),
            ADD COLUMN IF NOT EXISTS dispatch_notes  TEXT,
            ADD COLUMN IF NOT EXISTS dispatched_at   TIMESTAMPTZ,
            ADD COLUMN IF NOT EXISTS resolved_at     TIMESTAMPTZ
    ");
    echo json_encode(['success' => true, 'message' => 'Dispatch columns are ready.']);
} catch (Throwable $e) {
    error_log('MDRRMO setup error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Setup failed. Check Render logs.']);
}
