<?php
/**
 * Get User Addresses API
 * GET /api/addresses/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Check if user_addresses table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'user_addresses'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    // Return empty array if table doesn't exist
    sendSuccess('Addresses retrieved successfully', [
        'addresses' => []
    ]);
}

// Get addresses
$stmt = $conn->prepare("
    SELECT 
        id,
        name,
        phone,
        address_line1,
        address_line2,
        city,
        state,
        pincode,
        type,
        label,
        is_default,
        created_at,
        updated_at
    FROM user_addresses
    WHERE user_id = ?
    ORDER BY is_default DESC, created_at DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

$addresses = [];
while ($row = $result->fetch_assoc()) {
    $addresses[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'phone' => $row['phone'],
        'address_line1' => $row['address_line1'],
        'address_line2' => $row['address_line2'],
        'city' => $row['city'],
        'state' => $row['state'],
        'pincode' => $row['pincode'],
        'type' => $row['type'] ?? 'home',
        'label' => $row['label'] ?? $row['type'] ?? 'home',
        'is_default' => (bool)$row['is_default'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

sendSuccess('Addresses retrieved successfully', [
    'addresses' => $addresses
]);

?>

