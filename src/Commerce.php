<?php

/**
 * PageDock Zero-Backend Commerce Engine
 *
 * Powers storefront product catalogs, cart checkouts (/__pd/order),
 * Paystack payment verification/webhooks, and per-site Orders Inbox.
 */
class Commerce {

    /**
     * Get store settings for a site (with defaults).
     */
    public static function getSettings(int $siteId, bool $includeSecrets = false): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM store_settings WHERE site_id = ?");
        $stmt->execute([$siteId]);
        $row = $stmt->fetch();

        $settings = [
            'site_id' => $siteId,
            'currency' => $row['currency'] ?? 'NGN',
            'whatsapp_number' => $row['whatsapp_number'] ?? '',
            'paystack_public_key' => $row['paystack_public_key'] ?? '',
            'stripe_publishable_key' => $row['stripe_publishable_key'] ?? '',
        ];

        if ($includeSecrets) {
            $settings['paystack_secret_key'] = $row['paystack_secret_key'] ?? '';
            $settings['stripe_secret_key'] = $row['stripe_secret_key'] ?? '';
            $settings['notify_webhook_url'] = $row['notify_webhook_url'] ?? '';
        }

        return $settings;
    }

    /**
     * Save store settings for a site.
     */
    public static function saveSettings(int $siteId, array $data): bool {
        $db = Database::getConnection();
        $existing = self::getSettings($siteId, true);

        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($data['currency'] ?? $existing['currency'])));
        if ($currency === '' || strlen($currency) > 5) {
            $currency = 'NGN';
        }
        $whatsapp = trim((string)($data['whatsapp_number'] ?? $existing['whatsapp_number']));
        $paystackPub = trim((string)($data['paystack_public_key'] ?? $existing['paystack_public_key']));
        $paystackSec = array_key_exists('paystack_secret_key', $data)
            ? trim((string)$data['paystack_secret_key'])
            : $existing['paystack_secret_key'];
        $stripePub = trim((string)($data['stripe_publishable_key'] ?? $existing['stripe_publishable_key']));
        $stripeSec = array_key_exists('stripe_secret_key', $data)
            ? trim((string)$data['stripe_secret_key'])
            : $existing['stripe_secret_key'];
        $webhookUrl = array_key_exists('notify_webhook_url', $data)
            ? trim((string)$data['notify_webhook_url'])
            : ($existing['notify_webhook_url'] ?? '');
        if ($webhookUrl !== '' && !preg_match('#^https?://#i', $webhookUrl)) {
            $webhookUrl = '';
        }

        $stmt = $db->prepare("SELECT site_id FROM store_settings WHERE site_id = ?");
        $stmt->execute([$siteId]);
        if ($stmt->fetch()) {
            $upd = $db->prepare("UPDATE store_settings SET currency = ?, whatsapp_number = ?, paystack_public_key = ?, paystack_secret_key = ?, stripe_publishable_key = ?, stripe_secret_key = ?, notify_webhook_url = ?, updated_at = CURRENT_TIMESTAMP WHERE site_id = ?");
            return $upd->execute([$currency, $whatsapp, $paystackPub, $paystackSec, $stripePub, $stripeSec, $webhookUrl, $siteId]);
        }

        $ins = $db->prepare("INSERT INTO store_settings (site_id, currency, whatsapp_number, paystack_public_key, paystack_secret_key, stripe_publishable_key, stripe_secret_key, notify_webhook_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        return $ins->execute([$siteId, $currency, $whatsapp, $paystackPub, $paystackSec, $stripePub, $stripeSec, $webhookUrl]);
    }

    /**
     * List catalog products for a site.
     */
    public static function getProducts(int $siteId, bool $activeOnly = false): array {
        $db = Database::getConnection();
        $sql = $activeOnly
            ? "SELECT * FROM products WHERE site_id = ? AND active = 1 ORDER BY id DESC"
            : "SELECT * FROM products WHERE site_id = ? ORDER BY id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute([$siteId]);
        return $stmt->fetchAll();
    }

    /**
     * Create or update a product by SKU for a site.
     */
    public static function saveProduct(int $siteId, array $data): array {
        $name = trim((string)($data['name'] ?? ''));
        $sku = trim((string)($data['sku'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Product name is required.'];
        }
        if ($sku === '') {
            $sku = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
            $sku = trim($sku, '-') ?: ('sku-' . substr(bin2hex(random_bytes(3)), 0, 6));
        }

        $priceCents = isset($data['price_cents'])
            ? max(0, (int)$data['price_cents'])
            : max(0, (int)round((float)($data['price'] ?? 0) * 100));
        $stock = isset($data['stock']) && $data['stock'] !== '' ? (int)$data['stock'] : -1;
        $active = isset($data['active']) ? ((int)$data['active'] ? 1 : 0) : 1;

        $db = Database::getConnection();
        $check = $db->prepare("SELECT id FROM products WHERE site_id = ? AND sku = ?");
        $check->execute([$siteId, $sku]);
        $existing = $check->fetch();

        if ($existing) {
            $upd = $db->prepare("UPDATE products SET name = ?, price_cents = ?, stock = ?, active = ? WHERE id = ? AND site_id = ?");
            $upd->execute([$name, $priceCents, $stock, $active, $existing['id'], $siteId]);
            $id = (int)$existing['id'];
        } else {
            $ins = $db->prepare("INSERT INTO products (site_id, sku, name, price_cents, stock, active) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->execute([$siteId, $sku, $name, $priceCents, $stock, $active]);
            $id = (int)$db->lastInsertId();
        }

        return ['ok' => true, 'id' => $id, 'sku' => $sku, 'name' => $name, 'price_cents' => $priceCents, 'stock' => $stock];
    }

    /**
     * Delete a product from a site's catalog.
     */
    public static function deleteProduct(int $id, int $siteId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM products WHERE id = ? AND site_id = ?");
        return $stmt->execute([$id, $siteId]);
    }

    /**
     * Resolve target site from _site field or HTTP Referer (mirrors Forms::resolveSiteFromRequest).
     */
    public static function resolveSiteFromRequest(array $payload = []): ?array {
        $slug = trim((string)($payload['_site'] ?? $payload['slug'] ?? ''));
        if ($slug !== '') {
            $site = SiteManager::getSite($slug);
            if ($site) {
                return $site;
            }
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if ($referer !== '') {
            $refPath = parse_url($referer, PHP_URL_PATH) ?: '';
            if (preg_match('#(?:^|/)s/([a-zA-Z0-9\-_]+)(?:/|$)#', $refPath, $matches)) {
                return SiteManager::getSite($matches[1]);
            }
        }

        return null;
    }

    /**
     * Create a new storefront order for a site.
     */
    public static function createOrder(string $slug, array $payload): array {
        $site = SiteManager::getSite($slug);
        if (!$site) {
            return ['success' => false, 'ok' => false, 'error' => 'Site not found.', 'status_code' => 404];
        }
        if ((int)($site['is_suspended'] ?? 0) === 1) {
            return ['success' => false, 'ok' => false, 'error' => 'Site is currently suspended.', 'status_code' => 403];
        }

        $siteId = (int)$site['id'];
        $settings = self::getSettings($siteId, false);

        $customerName = trim((string)($payload['customer_name'] ?? $payload['name'] ?? ''));
        $customerEmail = trim((string)($payload['customer_email'] ?? $payload['email'] ?? ''));
        $customerPhone = trim((string)($payload['customer_phone'] ?? $payload['phone'] ?? ''));
        $shippingAddress = trim((string)($payload['shipping_address'] ?? $payload['address'] ?? ''));

        if ($customerName === '') {
            return ['success' => false, 'ok' => false, 'error' => 'Customer name is required.', 'status_code' => 400];
        }
        if ($customerEmail === '' && $customerPhone === '') {
            return ['success' => false, 'ok' => false, 'error' => 'Customer email or phone is required.', 'status_code' => 400];
        }

        $rawItems = $payload['items'] ?? [];
        if (is_string($rawItems)) {
            $rawItems = json_decode($rawItems, true) ?: [];
        }
        if (empty($rawItems) && !empty($payload['product'])) {
            $rawItems = [[
                'sku' => $payload['sku'] ?? '',
                'name' => $payload['product'],
                'qty' => (int)($payload['qty'] ?? 1),
                'price' => $payload['price'] ?? 0,
                'price_cents' => $payload['price_cents'] ?? null,
            ]];
        }
        if (empty($rawItems) || !is_array($rawItems)) {
            return ['success' => false, 'ok' => false, 'error' => 'At least one item is required.', 'status_code' => 400];
        }

        $db = Database::getConnection();
        $catalogBySku = [];
        foreach (self::getProducts($siteId, true) as $p) {
            $catalogBySku[$p['sku']] = $p;
        }

        $normalizedItems = [];
        $totalCents = 0;
        $stockUpdates = [];

        foreach ($rawItems as $item) {
            if (!is_array($item)) continue;
            $sku = trim((string)($item['sku'] ?? ''));
            $name = trim((string)($item['name'] ?? $item['title'] ?? 'Item'));
            $qty = max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1));

            if ($sku !== '' && isset($catalogBySku[$sku])) {
                $prod = $catalogBySku[$sku];
                $name = $prod['name'];
                $unitCents = (int)$prod['price_cents'];
                $stock = (int)$prod['stock'];
                if ($stock >= 0 && $stock < $qty) {
                    return ['success' => false, 'ok' => false, 'error' => "Insufficient stock for {$name}.", 'status_code' => 409];
                }
                if ($stock >= 0) {
                    $stockUpdates[] = ['id' => (int)$prod['id'], 'qty' => $qty];
                }
            } else {
                $unitCents = isset($item['price_cents']) && $item['price_cents'] !== null
                    ? max(0, (int)$item['price_cents'])
                    : max(0, (int)round((float)($item['price'] ?? 0) * 100));
            }

            $lineCents = $unitCents * $qty;
            $totalCents += $lineCents;
            $normalizedItems[] = [
                'sku' => $sku,
                'name' => $name,
                'qty' => $qty,
                'unit_price_cents' => $unitCents,
                'line_total_cents' => $lineCents,
            ];
        }

        if (empty($normalizedItems)) {
            return ['success' => false, 'ok' => false, 'error' => 'No valid order items provided.', 'status_code' => 400];
        }

        $orderCode = 'PD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $currency = strtoupper((string)($payload['currency'] ?? $settings['currency'] ?? 'NGN'));
        $provider = trim((string)($payload['payment_provider'] ?? 'manual'));
        $paymentRef = isset($payload['payment_ref']) ? trim((string)$payload['payment_ref']) : null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        $stmt = $db->prepare("INSERT INTO orders (site_id, order_code, customer_name, customer_email, customer_phone, shipping_address, items_json, total_cents, currency, payment_provider, payment_ref, payment_status, fulfillment_status, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'unfulfilled', ?)");
        $stmt->execute([
            $siteId,
            $orderCode,
            $customerName,
            $customerEmail,
            $customerPhone,
            $shippingAddress,
            json_encode($normalizedItems, JSON_UNESCAPED_UNICODE),
            $totalCents,
            $currency,
            $provider,
            $paymentRef,
            $ip
        ]);
        $orderId = (int)$db->lastInsertId();

        foreach ($stockUpdates as $su) {
            $dec = $db->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND site_id = ? AND stock >= ?");
            $dec->execute([$su['qty'], $su['id'], $siteId, $su['qty']]);
        }

        self::fireOwnerWebhook($siteId, 'order.created', [
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'site_slug' => $site['slug'],
            'customer_name' => $customerName,
            'customer_email' => $customerEmail,
            'customer_phone' => $customerPhone,
            'total_cents' => $totalCents,
            'currency' => $currency,
            'items' => $normalizedItems,
        ]);
        if (class_exists('Mailer')) {
            Mailer::notifySiteOwner($siteId, "[PageDock] New Order {$orderCode}", "<p>Order <strong>{$orderCode}</strong> from " . htmlspecialchars($customerName) . " ({$currency} " . number_format($totalCents / 100, 2) . ").</p>");
        }

        return [
            'success' => true,
            'ok' => true,
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'total_cents' => $totalCents,
            'currency' => $currency,
            'payment_status' => 'pending',
            'paystack_public_key' => $settings['paystack_public_key'],
            'whatsapp_number' => $settings['whatsapp_number'],
            'message' => "Order {$orderCode} received! Thank you."
        ];
    }

    /**
     * Handle Paystack webhook for a site (HMAC-SHA512 verified).
     */
    public static function handlePaystackWebhook(string $slug, string $rawBody, string $signature): array {
        $site = SiteManager::getSite($slug);
        if (!$site) {
            return ['ok' => false, 'error' => 'Site not found.', 'status_code' => 404];
        }
        $siteId = (int)$site['id'];
        $settings = self::getSettings($siteId, true);
        $secret = $settings['paystack_secret_key'] ?? '';

        if ($secret === '' || $signature === '') {
            return ['ok' => false, 'error' => 'Paystack secret or signature missing.', 'status_code' => 401];
        }

        $expected = hash_hmac('sha512', $rawBody, $secret);
        if (!hash_equals($expected, $signature)) {
            return ['ok' => false, 'error' => 'Invalid signature.', 'status_code' => 401];
        }

        $event = json_decode($rawBody, true);
        if (($event['event'] ?? '') !== 'charge.success') {
            return ['ok' => true, 'ignored' => true];
        }

        $data = $event['data'] ?? [];
        $orderCode = trim((string)($data['metadata']['order_code'] ?? $data['reference'] ?? ''));
        $ref = trim((string)($data['reference'] ?? ''));

        if ($orderCode !== '') {
            $db = Database::getConnection();
            $stmt = $db->prepare("UPDATE orders SET payment_status = 'paid', payment_provider = 'paystack', payment_ref = ? WHERE site_id = ? AND (order_code = ? OR payment_ref = ?)");
            $stmt->execute([$ref, $siteId, $orderCode, $ref]);
        }

        return ['ok' => true, 'order_code' => $orderCode];
    }

    /**
     * Retrieve orders for a site.
     */
    public static function getOrders(int $siteId, ?string $fulfillmentFilter = null): array {
        $db = Database::getConnection();
        if ($fulfillmentFilter !== null && $fulfillmentFilter !== '') {
            $stmt = $db->prepare("SELECT * FROM orders WHERE site_id = ? AND fulfillment_status = ? ORDER BY created_at DESC, id DESC");
            $stmt->execute([$siteId, $fulfillmentFilter]);
        } else {
            $stmt = $db->prepare("SELECT * FROM orders WHERE site_id = ? ORDER BY created_at DESC, id DESC");
            $stmt->execute([$siteId]);
        }
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['items'] = json_decode($row['items_json'], true) ?: [];
        }
        return $rows;
    }

    /**
     * Update payment or fulfillment status on an order.
     */
    public static function updateOrderStatus(int $id, int $siteId, ?string $paymentStatus = null, ?string $fulfillmentStatus = null): bool {
        $db = Database::getConnection();
        $fields = [];
        $params = [];

        if ($paymentStatus !== null && in_array($paymentStatus, ['pending', 'paid', 'failed'], true)) {
            $fields[] = 'payment_status = ?';
            $params[] = $paymentStatus;
        }
        if ($fulfillmentStatus !== null && in_array($fulfillmentStatus, ['unfulfilled', 'fulfilled', 'cancelled'], true)) {
            $fields[] = 'fulfillment_status = ?';
            $params[] = $fulfillmentStatus;
        }
        if (empty($fields)) {
            return false;
        }

        $params[] = $id;
        $params[] = $siteId;
        $stmt = $db->prepare("UPDATE orders SET " . implode(', ', $fields) . " WHERE id = ? AND site_id = ?");
        return $stmt->execute($params);
    }

    /**
     * Delete an order.
     */
    public static function deleteOrder(int $id, int $siteId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM orders WHERE id = ? AND site_id = ?");
        return $stmt->execute([$id, $siteId]);
    }

    /**
     * Get order statistics for a site.
     */
    public static function getOrderStats(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) as total_orders, SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_orders, SUM(CASE WHEN fulfillment_status = 'unfulfilled' THEN 1 ELSE 0 END) as pending_fulfillment, COALESCE(SUM(CASE WHEN fulfillment_status != 'cancelled' THEN total_cents ELSE 0 END), 0) as revenue_cents FROM orders WHERE site_id = ?");
        $stmt->execute([$siteId]);
        $row = $stmt->fetch();
        return [
            'total_orders' => (int)($row['total_orders'] ?? 0),
            'paid_orders' => (int)($row['paid_orders'] ?? 0),
            'pending_fulfillment' => (int)($row['pending_fulfillment'] ?? 0),
            'revenue_cents' => (int)($row['revenue_cents'] ?? 0),
        ];
    }

    /**
     * Export orders to CSV.
     */
    public static function exportCsv(int $siteId): string {
        $orders = self::getOrders($siteId);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['order_code', 'created_at', 'customer_name', 'customer_email', 'customer_phone', 'shipping_address', 'items', 'total', 'currency', 'payment_status', 'fulfillment_status'], ',', '"', '\\');

        foreach ($orders as $o) {
            $itemSummary = implode('; ', array_map(function ($it) {
                return ($it['qty'] ?? 1) . 'x ' . ($it['name'] ?? 'Item');
            }, $o['items']));
            fputcsv($out, [
                $o['order_code'],
                $o['created_at'],
                $o['customer_name'],
                $o['customer_email'],
                $o['customer_phone'],
                $o['shipping_address'],
                $itemSummary,
                number_format(((int)$o['total_cents']) / 100, 2, '.', ''),
                $o['currency'],
                $o['payment_status'],
                $o['fulfillment_status']
            ], ',', '"', '\\');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    /**
     * Dispatch a non-blocking JSON webhook to the store owner's configured URL.
     */
    public static function fireOwnerWebhook(int $siteId, string $event, array $payload): void {
        $settings = self::getSettings($siteId, true);
        $url = trim((string)($settings['notify_webhook_url'] ?? ''));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return;
        }
        $body = json_encode([
            'event' => $event,
            'site_id' => $siteId,
            'timestamp' => date('c'),
            'data' => $payload,
        ], JSON_UNESCAPED_UNICODE);

        $sigSecret = $settings['paystack_secret_key'] ?: ($payload['site_slug'] ?? (string)$siteId);
        $signature = 'sha256=' . hash_hmac('sha256', $body, $sigSecret);

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-PageDock-Event: {$event}\r\nX-PageDock-Signature: {$signature}\r\n",
                'content' => $body,
                'timeout' => 1.5,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents($url, false, $ctx);
    }
}
