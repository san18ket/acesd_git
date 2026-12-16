<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$centre = getCentreById($id);
if (!$centre) {
    flashSet('centres_error', 'Location not found.');
    redirect('index.php');
}

$isEdit = true;

$initialForm = [
    'centre_type'    => (string)$centre['centre_type'],
    'centre_code'    => (string)$centre['centre_code'],
    'centre_name'    => (string)$centre['centre_name'],
    'contact_person' => (string)($centre['contact_person'] ?? ''),
    'address_line'   => (string)$centre['address_line'],
    'city'           => (string)$centre['city'],
    'state'          => (string)$centre['state'],
    'pincode'        => (string)$centre['pincode'],
    'phone'          => (string)$centre['phone'],
    'email'          => (string)($centre['email'] ?? ''),
    'google_map_url' => (string)($centre['google_map_url'] ?? ''),
    'owner_photo'    => (string)($centre['owner_photo'] ?? ''),
    'display_order'  => (string)$centre['display_order'],
    'status'         => (string)$centre['status'],
];

$state = handleCentreFormRequest($id, $initialForm);
$form  = $state['form'];
$error = $state['error'];

include __DIR__ . '/form.php';
