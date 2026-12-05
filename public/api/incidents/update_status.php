<?php
declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * Command Center - Dispatch / Status Update API
 *
 * Endpoint:
 * POST /api/incidents/update_status.php
 *
 * Headers:
 *   Content-Type: application/json
 *   X-API-Key: <value of DISPATCH_API_KEY set in Render>
 *
 * JSON body:
 * {
 *   "incident_id": 29,
 *   "status": "dispatched",              // reported | under_assessment | dispatched | resolved
 *   "responder_type": "Ambulance",       // optional
 *   "responder_name": "Rescue Unit 01",  // optional
 *   "dispatch_notes": "Patient conscious" // optional
 * }
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://mdrrmo-command-n19z.hatchable.site');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');
header('Access-Control-Max-Age: 86400');
header('Cache-Control: no-store');

function mdrrmoUpdateResponse(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    mdrrmoUpdateResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use POST to update an incident.'
    ]);
}

/**
 * Simple API-key check.
 * Set DISPATCH_API_KEY in Render > your web service > Environment.
 */
$expectedKey = (string) getenv('DISPATCH_API_KEY');
$providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');

if ($expectedKey === '') {
    error_log('MDRRMO: DISPATCH_API_KEY is not configured.');
    mdrrmoUpdateResponse(503, [
        'success' => false,
        'message' => 'Dispatch endpoint is not configured on the server.'
    ]);
}

if (!hash_equals($expectedKey, $providedKey)) {
    mdrrmoUpdateResponse(401, [
        'success' => false,
        'message' => 'Unauthorized.'
    ]);
}

/**
 * Read input: JSON body, or form data as a fallback.
 */
$raw = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$incidentId = filter_var($input['incident_id'] ?? null, FILTER_VALIDATE_INT);
$status = strtolower(trim((string) ($input['status'] ?? '')));
$responderType = trim((string) ($input['responder_type'] ?? ''));
$responderName = trim((string) ($input['responder_name'] ?? ''));
$dispatchNotes = trim((string) ($input['dispatch_notes'] ?? ''));

$allowedStatuses = ['reported', 'under_assessment', 'dispatched', 'resolved'];
$allowedResponders = [
    'Ambulance',
    'Fire Truck',
    'Rescue Team',
    'Police',
    'Barangay Responders',
    'MDRRMO Team',
    'Other'
];

if ($incidentId === false || $incidentId === null || $incidentId < 1) {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'A valid incident_id is required.'
    ]);
}

if (!in_array($status, $allowedStatuses, true)) {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'Status must be one of: ' . implode(', ', $allowedStatuses) . '.'
    ]);
}

if ($responderType !== '' && !in_array($responderType, $allowedResponders, true)) {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'Responder type must be one of: ' . implode(', ', $allowedResponders) . '.'
    ]);
}

if ($status === 'dispatched' && $responderType === '') {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'Select a responder type before dispatching.'
    ]);
}

if (mb_strlen($responderName) > 120) {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'Responder / unit name must not exceed 120 characters.'
    ]);
}

if (mb_strlen($dispatchNotes) > 5000) {
    mdrrmoUpdateResponse(422, [
        'success' => false,
        'message' => 'Dispatch notes must not exceed 5000 characters.'
    ]);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection helper was not loaded.');
    }

    $pdo = getDatabaseConnection();

    $sql = "
        UPDATE public.emergency_incidents
        SET
            status         = :status,
            responder_type = COALESCE(NULLIF(:responder_type, ''), responder_type),
            responder_name = COALESCE(NULLIF(:responder_name, ''), responder_name),
            dispatch_notes = COALESCE(NULLIF(:dispatch_notes, ''), dispatch_notes),
            dispatched_at  = CASE
                                 WHEN :status_d = 'dispatched' AND dispatched_at IS NULL
                                 THEN CURRENT_TIMESTAMP
                                 ELSE dispatched_at
                             END,
            resolved_at    = CASE
                                 WHEN :status_r = 'resolved'
                                 THEN COALESCE(resolved_at, CURRENT_TIMESTAMP)
                                 ELSE NULL
                             END,
            updated_at     = CURRENT_TIMESTAMP
        WHERE incident_id = :incident_id
        RETURNING
            incident_id, status, responder_type, responder_name,
            dispatch_notes, dispatched_at, resolved_at, updated_at
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':status'         => $status,
        ':status_d'       => $status,
        ':status_r'       => $status,
        ':responder_type' => $responderType,
        ':responder_name' => $responderName,
        ':dispatch_notes' => $dispatchNotes,
        ':incident_id'    => $incidentId
    ]);

    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$updated) {
        mdrrmoUpdateResponse(404, [
            'success' => false,
            'message' => 'Incident not found.'
        ]);
    }

    $updated['incident_id'] = (int) $updated['incident_id'];

    mdrrmoUpdateResponse(200, [
        'success' => true,
        'message' => 'Incident updated successfully.',
        'data' => $updated
    ]);

} catch (Throwable $e) {
    error_log(
        'MDRRMO update incident API error: ' .
        get_class($e) . ': ' . $e->getMessage()
    );

    mdrrmoUpdateResponse(500, [
        'success' => false,
        'message' => 'Unable to update the incident. Check the Render server logs.'
    ]);
}
