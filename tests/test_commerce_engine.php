<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$results = [];

function assertTest(string $name, bool $condition, string $details = ''): void {
    global $results;
    if ($condition) {
        $results[] = ['name' => $name, 'status' => 'PASS'];
        echo "PASS: $name\n";
    } else {
        $results[] = ['name' => $name, 'status' => 'FAIL', 'details' => $details];
        echo "FAIL: $name ($details)\n";
    }
}

$slug = 'commerce-test-' . time();
$siteRes = SiteManager::createFromHtml(
    '<!DOCTYPE html><html><body><h1>Shop</h1><button data-pd-buy data-pd-sku="SKU-1" data-pd-name="Leather Bag" data-pd-price="15000">Buy Now</button></body></html>',
    'Commerce Test Store',
    $slug
);
assertTest('Created test storefront site', ($siteRes['success'] ?? false) === true);

$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 1. Settings
$saved = Commerce::saveSettings($siteId, [
    'currency' => 'NGN',
    'whatsapp_number' => '+2348012345678',
    'paystack_public_key' => 'pk_test_12345',
    'paystack_secret_key' => 'sk_test_secret_xyz',
]);
assertTest('Saved store settings', $saved === true);
$masked = Commerce::getSettings($siteId, false);
assertTest('Public settings mask secret key', ($masked['paystack_secret_key'] ?? '') === '');
$unmasked = Commerce::getSettings($siteId, true);
assertTest('Private settings preserve secret key', ($unmasked['paystack_secret_key'] ?? '') === 'sk_test_secret_xyz');

// 2. Products & Stock
$prodRes = Commerce::saveProduct($siteId, [
    'sku' => 'SKU-1',
    'name' => 'Leather Bag',
    'price' => 15000,
    'stock' => 5,
]);
assertTest('Created product SKU-1', ($prodRes['ok'] ?? false) === true);

// 3. Place Order via HTTP POST /__pd/order
$payload = json_encode([
    '_site' => $slug,
    'customer_name' => 'Ada Lovelace',
    'customer_email' => 'ada@example.com',
    'customer_phone' => '+2348000000001',
    'shipping_address' => '12 Victoria Island, Lagos',
    'items' => [
        ['sku' => 'SKU-1', 'name' => 'Tampered Name', 'price' => 1, 'qty' => 2],
    ],
]);
$ch = curl_init("$baseUrl/__pd/order");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$respRaw = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$resp = json_decode($respRaw, true);

assertTest('POST /__pd/order returns HTTP 200', $httpCode === 200, "HTTP $httpCode: $respRaw");
assertTest('Order response ok=true with order_code', ($resp['ok'] ?? false) === true && !empty($resp['order_code']));
assertTest('Server-side catalog price enforced (3000000 cents)', (int)($resp['total_cents'] ?? 0) === 3000000, "Total cents: " . ($resp['total_cents'] ?? 'null'));

$productsAfter = Commerce::getProducts($siteId);
assertTest('Product stock decremented from 5 to 3', (int)($productsAfter[0]['stock'] ?? -1) === 3);

// 4. Paystack Webhook signature verification
$webhookBody = json_encode([
    'event' => 'charge.success',
    'data' => [
        'reference' => $resp['order_code'],
        'amount' => 3000000,
    ],
]);
$sig = hash_hmac('sha512', $webhookBody, 'sk_test_secret_xyz');
$ch = curl_init("$baseUrl/__pd/webhook/paystack/$slug");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', "X-Paystack-Signature: $sig"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, $webhookBody);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$whRaw = curl_exec($ch);
$whCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$whResp = json_decode($whRaw, true);
assertTest('Paystack webhook returns HTTP 200', $whCode === 200 && ($whResp['ok'] ?? false) === true, "HTTP $whCode: $whRaw");

$orders = Commerce::getOrders($siteId);
assertTest('Order payment_status updated to paid', ($orders[0]['payment_status'] ?? '') === 'paid');

// 5. Fulfillment & CSV export
$updated = Commerce::updateOrderStatus((int)$orders[0]['id'], $siteId, null, 'fulfilled');
assertTest('Fulfillment status updated to fulfilled', $updated === true);

$csv = Commerce::exportCsv($siteId);
assertTest('CSV export starts cleanly without PHP warnings', str_starts_with($csv, 'order_code,created_at,'));
assertTest('CSV export contains Ada Lovelace', strpos($csv, 'Ada Lovelace') !== false);

// 6. Storefront HTML includes commerce helper script
$liveHtml = file_get_contents("$baseUrl/s/$slug/");
assertTest('Live storefront injects PageDock Commerce Helper', strpos($liveHtml, 'PageDock Zero-Backend Commerce Helper') !== false);

// Cleanup
SiteManager::deleteSite($slug);
assertTest('Cleaned up test storefront site', SiteManager::getSite($slug) === null);

$passed = count(array_filter($results, fn($r) => $r['status'] === 'PASS'));
$total = count($results);
echo "\nRESULTS: $passed / $total TESTS PASSED\n";
exit($passed === $total ? 0 : 1);
