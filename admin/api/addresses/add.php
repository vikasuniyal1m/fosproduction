<?php
/**
 * Add Address API
 * POST /api/addresses/add.php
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

// Check if table exists, if not return error
$tableCheck = $conn->query("SHOW TABLES LIKE 'user_addresses'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    sendError('Address management is not available yet. Please contact support.');
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$name = securityCleanText($input['name'] ?? '', 120) ?? '';
$phone = securityCleanText($input['phone'] ?? '', 25) ?? '';
$addressLine1 = securityCleanText($input['address_line1'] ?? '', 255) ?? '';
$addressLine2 = securityCleanText($input['address_line2'] ?? '', 255) ?? '';
$city = securityCleanText($input['city'] ?? '', 100) ?? '';
$state = securityCleanText($input['state'] ?? '', 100) ?? '';
$pincode = securityCleanText($input['pincode'] ?? '', 20) ?? '';
$type = securityCleanText($input['type'] ?? 'home', 30) ?? 'home';
$isDefault = isset($input['is_default']) ? (int)$input['is_default'] : 0;

// Validation
$errors = [];

if (empty($name)) {
    $errors['name'] = 'Name is required';
}

if (empty($phone)) {
    $errors['phone'] = 'Phone number is required';
} elseif (!validatePhone($phone)) {
    $errors['phone'] = 'Invalid phone number';
}

if (empty($addressLine1)) {
    $errors['address_line1'] = 'Address is required';
}

if (empty($city)) {
    $errors['city'] = 'City is required';
}

if (empty($state)) {
    $errors['state'] = 'State is required';
}

if (empty($pincode)) {
    $errors['pincode'] = 'Pincode is required';
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// If setting as default, unset other default addresses
if ($isDefault) {
    $unsetStmt = $conn->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
    $unsetStmt->bind_param("i", $userId);
    $unsetStmt->execute();
}

// Insert address
$label = ucfirst($type);
$stmt = $conn->prepare("
    INSERT INTO user_addresses (
        user_id, name, phone, address_line1, address_line2, 
        city, state, pincode, type, label, is_default
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "isssssssssi",
    $userId, $name, $phone, $addressLine1, $addressLine2,
    $city, $state, $pincode, $type, $label, $isDefault
);

if ($stmt->execute()) {
    $addressId = $conn->insert_id;
    
    // Get created address
    $getStmt = $conn->prepare("SELECT * FROM user_addresses WHERE id = ?");
    $getStmt->bind_param("i", $addressId);
    $getStmt->execute();
    $result = $getStmt->get_result();
    $address = $result->fetch_assoc();
    
    sendSuccess('Address added successfully', [
        'address' => [
            'id' => (int)$address['id'],
            'name' => $address['name'],
            'phone' => $address['phone'],
            'address_line1' => $address['address_line1'],
            'address_line2' => $address['address_line2'],
            'city' => $address['city'],
            'state' => $address['state'],
            'pincode' => $address['pincode'],
            'type' => $address['type'],
            'label' => $address['label'],
            'is_default' => (bool)$address['is_default'],
        ]
    ], 201);
} else {
    sendError('Failed to add address: ' . $conn->error);
}

?>

