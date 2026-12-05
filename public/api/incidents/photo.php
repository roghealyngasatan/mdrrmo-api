<?php
declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * Incident Photo API
 *
 * Endpoint:
 * GET /api/incidents/photo.php?id=31
 *
 * Returns the photo uploaded with an emergency report,
 * so it can be used directly in an <img src="..."> tag.
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function mdrrmoPhotoError(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    mdrrmoPhotoError(405, 'Method not allowed. Use GET.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    mdrrmoPhotoError(422, 'A valid incident id is required.');
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';

    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare('
        SELECT photo_data, photo_mime
        FROM public.emergency_incidents
        WHERE incident_id = :id
    ');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || $row['photo_data'] === null) {
        mdrrmoPhotoError(404, 'No photo for this incident.');
    }

    // PostgreSQL BYTEA comes back as a stream.
    $data = is_resource($row['photo_data'])
        ? stream_get_contents($row['photo_data'])
        : (string) $row['photo_data'];

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime = in_array($row['photo_mime'], $allowedMimes, true)
        ? $row['photo_mime']
        : 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($data));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');

    echo $data;
    exit;

} catch (Throwable $e) {
    error_log('MDRRMO photo API error: ' . get_class($e) . ': ' . $e->getMessage());
    mdrrmoPhotoError(500, 'Unable to load the photo. Check the Render server logs.');
}
