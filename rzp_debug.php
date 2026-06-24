<?php
// TEMPORARY DEBUG FILE - DELETE AFTER FIXING

define('RAZORPAY_KEY_ID',     'rzp_test_T0FFZ86KLTgy6h');
define('RAZORPAY_KEY_SECRET', '7Fvcjq6C5pKGyiG2uHvxR076');

$url = 'https://api.razorpay.com/v1/orders';
$payload = json_encode([
    'amount'   => 50000,
    'currency' => 'INR',
    'receipt'  => 'test_' . time(),
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_VERBOSE        => true,
]);

$resp    = curl_exec($ch);
$code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlerr = curl_error($ch);
$curlno  = curl_errno($ch);
curl_close($ch);

echo "<pre>";
echo "HTTP Code: $code\n";
echo "cURL Error ($curlno): $curlerr\n";
echo "Response: $resp\n";
echo "cURL enabled: " . (function_exists('curl_init') ? 'YES' : 'NO') . "\n";
echo "OpenSSL: " . OPENSSL_VERSION_TEXT . "\n";
echo "</pre>";