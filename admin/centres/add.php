<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$isEdit      = false;
$id          = 0;
$centre      = null;
$defaultType = in_array($_GET['type'] ?? '', VALID_CENTRE_TYPES, true) ? (string)$_GET['type'] : 'authorised_centre';

$initialForm = [
    'centre_type'    => $defaultType,
    'centre_code'    => '',
    'centre_name'    => '',
    'contact_person' => '',
    'address_line'   => '',
    'city'           => '',
    'state'          => '',
    'pincode'        => '',
    'phone'          => '',
    'email'          => '',
    'google_map_url' => '',
    'display_order'  => '0',
    'status'         => '1',
];

$state = handleCentreFormRequest(0, $initialForm);
$form  = $state['form'];
$error = $state['error'];

include __DIR__ . '/form.php';
