<?php

class Router {
    private static function requireAuthJson(): bool {
        if (!Auth::check()) {
            json_response([
                'success' => false,
                'error' => 'Please create an account or sign in to continue.',
                'auth_required' => true,
                'login_url' => url('register')
            ], 401);
            return false;
        }
        return true;
    }

    public static function handle(): void {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Trim slashes
        $path = trim($uri, '/');
        $parts = $path === '' ? [] : explode('/', $path);

        // 0. Favicon handler (/favicon.svg & /favicon.ico)
        if ($path === 'favicon.svg' || $path === 'favicon.ico') {
            $favPath = PUBLIC_DIR . '/favicon.svg';
            if (is_file($favPath)) {
                header('Content-Type: image/svg+xml; charset=utf-8');
                header('Cache-Control: public, max-age=86400');
                readfile($favPath);
                return;
            }
        }

        // 0a-health. Fast Health Check & Keep-Alive Endpoint
        if ($path === 'health' || $path === 'ping') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            echo json_encode([
                'status' => 'ok',
                'app' => APP_NAME,
                'version' => APP_VERSION,
                'storage' => defined('STORAGE_DRIVER') ? STORAGE_DRIVER : 'local',
                'timestamp' => time()
            ]);
            return;
        }

        // 0b. Remote MCP Endpoint (ChatGPT Apps / Connectors & AI Clients)
        if ($path === 'mcp') {
            McpServer::handle($method);
            return;
        }

        // 0c. OAuth 2.1 Discovery & Dynamic Client Registration for MCP
        if ($method === 'OPTIONS' && (!empty($parts) && (in_array($parts[0], ['.well-known', 'oauth'], true) || $path === 'openapi.json'))) {
            OAuthServer::sendCorsHeaders();
            http_response_code(204);
            exit;
        }

        if (($path === '.well-known/oauth-protected-resource' || $path === '.well-known/oauth-protected-resource/mcp') && $method === 'GET') {
            OAuthServer::handleProtectedResourceMetadata();
            return;
        }

        if (($path === '.well-known/oauth-authorization-server' || $path === '.well-known/oauth-authorization-server/mcp' || $path === '.well-known/openid-configuration' || $path === '.well-known/openid-configuration/mcp') && $method === 'GET') {
            OAuthServer::handleAuthServerMetadata();
            return;
        }

        if ($path === '.well-known/jwks.json' && $method === 'GET') {
            OAuthServer::handleJwks();
            return;
        }

        if (($path === 'oauth/register' || $path === 'mcp/register' || $path === 'register_client') && $method === 'POST') {
            OAuthServer::handleRegister();
            return;
        }

        if (($path === 'oauth/authorize' || $path === 'mcp/authorize') && ($method === 'GET' || $method === 'POST')) {
            OAuthServer::handleAuthorize($method);
            return;
        }

        if (($path === 'oauth/token' || $path === 'mcp/token') && $method === 'POST') {
            OAuthServer::handleToken();
            return;
        }

        if ($path === 'openapi.json' && $method === 'GET') {
            self::renderOpenApiSpec();
            return;
        }

        // 0c-1b. Caddy On-Demand TLS Verification Endpoint: GET /api/domains/tls-check?domain=...
        if ($path === 'api/domains/tls-check' && $method === 'GET') {
            $dom = strtolower(trim((string)($_GET['domain'] ?? '')));
            $appHost = strtolower(parse_url(url(), PHP_URL_HOST) ?: '');
            if ($dom !== '' && ($dom === $appHost || DomainManager::resolveSiteByHost($dom) !== null)) {
                http_response_code(200);
                echo 'ok';
                return;
            }
            http_response_code(404);
            echo 'unknown domain';
            return;
        }

        // 0c-2. Custom Domain Routing (HTTP_HOST -> verified site)
        $reqHost = $_SERVER['HTTP_HOST'] ?? '';
        if ($reqHost !== '' && empty(array_intersect([$parts[0] ?? ''], ['__pd', '__hh', 'f', 'api', 's', 'health', 'ping']))) {
            $customSite = DomainManager::resolveSiteByHost($reqHost);
            if ($customSite) {
                self::serveSiteFile($customSite['slug'], $path);
                return;
            }
        }

        // 0d. Layer 3b Safety Net: If a stray root-relative asset request arrives at /{asset} with an /s/{slug} Referer
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext && ($parts[0] ?? '') !== 's' && in_array($ext, ['css', 'js', 'png', 'jpg', 'jpeg', 'svg', 'webp', 'gif', 'ico', 'woff', 'woff2', 'ttf', 'json', 'map'], true)) {
            $publicCandidate = realpath(PUBLIC_DIR . '/' . $path);
            if (!$publicCandidate || !is_file($publicCandidate)) {
                $referer = $_SERVER['HTTP_REFERER'] ?? '';
                if ($referer && preg_match('#/s/([a-zA-Z0-9_-]+)#', $referer, $refMatch)) {
                    $refSlug = $refMatch[1];
                    self::serveSiteFile($refSlug, $path);
                    return;
                }
            }
        }

        // 1. Serving Hosted Static Sites: /s/{slug} or /s/{slug}/{filepath}
        if (!empty($parts) && $parts[0] === 's') {
            $slug = $parts[1] ?? null;
            if (!$slug) {
                http_response_code(404);
                echo "Site slug missing";
                return;
            }

            // Layer 3 Safety Net: If a stray relative request arrives at /s/{asset} or /s/{subpath}
            $slugExt = strtolower(pathinfo($slug, PATHINFO_EXTENSION));
            if ($slugExt && in_array($slugExt, ['css', 'js', 'png', 'jpg', 'jpeg', 'svg', 'webp', 'gif', 'ico', 'woff', 'woff2', 'ttf', 'json', 'map'], true)) {
                $referer = $_SERVER['HTTP_REFERER'] ?? '';
                if ($referer && preg_match('#/s/([a-zA-Z0-9_-]+)#', $referer, $refMatch)) {
                    $refSlug = $refMatch[1];
                    $strayPath = implode('/', array_slice($parts, 1));
                    self::serveSiteFile($refSlug, $strayPath);
                    return;
                }
            }

            $subpath = implode('/', array_slice($parts, 2));

            // Layer 1: Canonical trailing slash redirect for site root URLs in browsers
            $pathOnly = parse_url($uri, PHP_URL_PATH) ?? '';
            if ($subpath === '' && !str_ends_with($pathOnly, '/')) {
                $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
                if (str_contains($accept, 'text/html') && empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                    header('Location: ' . url('s/' . $slug . '/') . $qs, true, 301);
                    exit;
                }
            }

            self::serveSiteFile($slug, $subpath);
            return;
        }

        // 2a. CORS Pre-Flight for Forms, Commerce, Site Data, Secure Calls & API
        if (($path === '__pd/form' || $path === '__hh/form' || $path === '__pd/order' || (($parts[0] ?? '') === '__pd' && in_array($parts[1] ?? '', ['data', 'call'], true)) || (!empty($parts) && ($parts[0] === 'f' || $parts[0] === 'api'))) && $method === 'OPTIONS') {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, X-Requested-With');
            header('Access-Control-Max-Age: 86400');
            exit;
        }

        // 2a-1. Clean Form Endpoint: POST /f/{slug}
        if (!empty($parts) && $parts[0] === 'f' && isset($parts[1]) && $method === 'POST') {
            $slug = $parts[1];
            $data = $_POST;
            if (empty($data)) {
                $raw = file_get_contents('php://input');
                $data = json_decode($raw, true) ?: [];
            }

            $res = Forms::submit($slug, $data);
            $statusCode = $res['status_code'] ?? ($res['success'] ? 200 : 400);

            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Headers: Content-Type, Accept');

            if (isset($_POST['_redirect']) && !empty($res['redirect'])) {
                redirect($res['redirect']);
                return;
            }

            $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
            $isJson = str_contains($accept, 'application/json') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
            if ($isJson || empty($_POST)) {
                json_response($res, $statusCode);
                return;
            }

            // Standard HTML fallback page
            if ($res['success']) {
                echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>Message Sent — PageDock</title><style>body{background:#0d0f12;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;} .box{background:#15181e;border:1px solid #232730;padding:40px;border-radius:12px;text-align:center;max-width:440px;} h1{color:#C7F547;font-size:22px;margin-bottom:12px;} p{color:#8b949e;font-size:15px;} a{color:#C7F547;text-decoration:none;font-weight:600;display:inline-block;margin-top:20px;}</style></head><body><div class='box'><h1>" . htmlspecialchars($res['message']) . "</h1><p>Your response has been securely recorded.</p><p><a href='javascript:history.back()'>&larr; Return to website</a></p></div></body></html>";
                return;
            }
            http_response_code($statusCode);
            echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>Submission Error — PageDock</title><style>body{background:#0d0f12;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;} .box{background:#15181e;border:1px solid #e5484d;padding:40px;border-radius:12px;text-align:center;max-width:440px;} h1{color:#e5484d;font-size:22px;margin-bottom:12px;} p{color:#8b949e;font-size:15px;} a{color:#e5484d;text-decoration:none;font-weight:600;display:inline-block;margin-top:20px;}</style></head><body><div class='box'><h1>Submission Error</h1><p>" . htmlspecialchars($res['error']) . "</p><p><a href='javascript:history.back()'>&larr; Go back and correct</a></p></div></body></html>";
            return;
        }

        // 2a-2. Universal Form Endpoint: POST /__pd/form or /__hh/form (HTMLHost legacy alias)
        if (($path === '__pd/form' || $path === '__hh/form') && $method === 'POST') {
            header('Access-Control-Allow-Origin: *');
            self::handleUniversalForm();
            return;
        }

        // 2a-2b. Universal Commerce Order Endpoint: POST /__pd/order
        if ($path === '__pd/order' && $method === 'POST') {
            header('Access-Control-Allow-Origin: *');
            $data = $_POST;
            if (empty($data)) {
                $raw = file_get_contents('php://input');
                $data = json_decode($raw, true) ?: [];
            }
            $site = Commerce::resolveSiteFromRequest($data);
            if (!$site) {
                json_response(['success' => false, 'ok' => false, 'error' => 'Could not determine target PageDock store.'], 404);
                return;
            }
            $res = Commerce::createOrder($site['slug'], $data);
            json_response($res, $res['status_code'] ?? ($res['success'] ? 200 : 400));
            return;
        }

        // 2a-2d. Scoped Site Data API: GET/POST /__pd/data/{collection}
        if (($parts[0] ?? '') === '__pd' && ($parts[1] ?? '') === 'data' && isset($parts[2])) {
            header('Access-Control-Allow-Origin: *');
            $collection = $parts[2];
            if ($method === 'GET') {
                $site = Forms::resolveSiteFromRequest($_GET);
                if (!$site) {
                    json_response(['success' => false, 'ok' => false, 'error' => 'Could not determine target site.'], 404);
                    return;
                }
                $schema = SiteData::getCollectionSchema((int)$site['id'], $collection);
                if ($schema && ($schema['read_rule'] ?? 'private') === 'private') {
                    json_response(['success' => false, 'ok' => false, 'error' => 'Collection not found or private.'], 404);
                    return;
                }
                $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
                $offset = (int)($_GET['offset'] ?? 0);
                $cursor = isset($_GET['cursor']) ? (int)$_GET['cursor'] : null;
                $order = (string)($_GET['order'] ?? 'desc');
                $filters = $_GET;
                unset($filters['_site'], $filters['limit'], $filters['offset'], $filters['cursor'], $filters['order']);
                $records = SiteData::listRecords((int)$site['id'], $collection, $limit + 1, $offset, $cursor, $order, $filters);
                $next = null;
                if (count($records) > $limit) {
                    array_pop($records);
                    $last = end($records);
                    $next = $last ? $last['id'] : null;
                }
                json_response([
                    'success' => true,
                    'ok' => true,
                    'collection' => SiteData::sanitizeCollection($collection),
                    'records' => $records,
                    'next' => $next,
                ]);
                return;
            }
            if ($method === 'POST') {
                $raw = file_get_contents('php://input');
                $jsonBody = json_decode($raw, true);
                $data = is_array($jsonBody) ? array_merge($_POST, $jsonBody) : $_POST;
                if (empty($data['_site']) && !empty($_GET['_site'])) {
                    $data['_site'] = $_GET['_site'];
                }
                $site = Forms::resolveSiteFromRequest($data);
                if (!$site) {
                    json_response(['success' => false, 'ok' => false, 'error' => 'Could not determine target site.'], 404);
                    return;
                }
                $res = SiteData::createRecord((int)$site['id'], $collection, $data, false);
                json_response($res, $res['status_code'] ?? 200);
                return;
            }
        }

        // 2a-2e. Server-Proxied Secure Call Endpoint: POST /__pd/call/{name}
        if (($parts[0] ?? '') === '__pd' && ($parts[1] ?? '') === 'call' && isset($parts[2]) && $method === 'POST') {
            header('Access-Control-Allow-Origin: *');
            $raw = file_get_contents('php://input');
            $jsonBody = json_decode($raw, true);
            $data = is_array($jsonBody) ? array_merge($_POST, $jsonBody) : $_POST;
            if (empty($data['_site']) && !empty($_GET['_site'])) {
                $data['_site'] = $_GET['_site'];
            }
            $site = Forms::resolveSiteFromRequest($data);
            if (!$site) {
                json_response(['ok' => false, 'error' => 'Could not determine target site.'], 404);
                return;
            }
            $res = SecretsManager::executeCall((int)$site['id'], $parts[2], $data);
            json_response($res, $res['status_code'] ?? 200);
            return;
        }

        // 2a-2f. URL Importer API: POST /api/import-url
        if ($path === 'api/import-url' && $method === 'POST') {
            if (!self::requireAuthJson()) return;
            $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $url = (string)($payload['url'] ?? '');
            $title = isset($payload['title']) && trim((string)$payload['title']) !== '' ? trim((string)$payload['title']) : null;
            $slug = isset($payload['slug']) && trim((string)$payload['slug']) !== '' ? trim((string)$payload['slug']) : null;
            $res = UrlImporter::import($url, $title, $slug);
            json_response($res, ($res['success'] ?? false) ? 200 : 400);
            return;
        }

        // 2a-2h. Cross-Device Clipboard API: GET/POST /api/clipboard, POST /api/clipboard/{id}/delete
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'clipboard') {
            if (!self::requireAuthJson()) return;
            $uid = Auth::id();
            $db = Database::getConnection();
            if (isset($parts[2]) && ($parts[3] ?? '') === 'delete' && $method === 'POST') {
                $stmt = $db->prepare("DELETE FROM clipboard_items WHERE id = ? AND user_id = ?");
                json_response(['success' => $stmt->execute([(int)$parts[2], $uid])]);
                return;
            }
            if ($method === 'GET') {
                $stmt = $db->prepare("SELECT * FROM clipboard_items WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
                $stmt->execute([$uid]);
                json_response(['success' => true, 'items' => $stmt->fetchAll()]);
                return;
            }
            if ($method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                $content = trim((string)($payload['content'] ?? ''));
                if ($content === '') {
                    json_response(['success' => false, 'error' => 'Clipboard content cannot be empty.'], 400);
                    return;
                }
                $title = trim((string)($payload['title'] ?? 'Untitled Snippet')) ?: 'Untitled Snippet';
                $stmt = $db->prepare("INSERT INTO clipboard_items (user_id, title, content) VALUES (?, ?, ?)");
                $stmt->execute([$uid, $title, $content]);
                json_response(['success' => true, 'id' => (int)$db->lastInsertId()]);
                return;
            }
        }
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'media') {
            if (!Auth::check()) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 401);
                return;
            }
            $uid = Auth::id();
            if (isset($parts[2]) && ($parts[3] ?? '') === 'delete' && $method === 'POST') {
                json_response(['success' => MediaManager::delete((int)$parts[2], $uid)]);
                return;
            }
            if ($method === 'GET') {
                json_response(['success' => true, 'media' => MediaManager::listByUser($uid)]);
                return;
            }
            if ($method === 'POST') {
                if (empty($_FILES['file'])) {
                    json_response(['success' => false, 'error' => 'No file provided.'], 400);
                    return;
                }
                $res = MediaManager::upload($uid, $_FILES['file']);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }
        }

        // 2a-2c. Paystack Webhook Endpoint: POST /__pd/webhook/paystack/{slug}
        if (!empty($parts) && $parts[0] === '__pd' && ($parts[1] ?? '') === 'webhook' && ($parts[2] ?? '') === 'paystack' && isset($parts[3]) && $method === 'POST') {
            $rawBody = file_get_contents('php://input');
            $sig = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
            $res = Commerce::handlePaystackWebhook($parts[3], $rawBody, $sig);
            json_response($res, $res['status_code'] ?? 200);
            return;
        }

        // 2a-3. Form Endpoint Developer Guide & Status: GET /__pd/form, /__hh/form, /f, or /f/{slug}
        if (($path === '__pd/form' || $path === '__hh/form' || $path === 'f' || (!empty($parts) && $parts[0] === 'f')) && $method === 'GET') {
            header('Access-Control-Allow-Origin: *');
            $targetSlug = (!empty($parts) && $parts[0] === 'f' && isset($parts[1])) ? $parts[1] : null;
            self::renderFormEndpointGuide($path, $targetSlug);
            return;
        }

        // 2a-2. Cookieless Edge Analytics Beacon: POST /__pd/v or /__hh/v
        if (($path === '__pd/v' || $path === '__hh/v') && $method === 'POST') {
            $raw = file_get_contents('php://input');
            $payload = json_decode($raw, true) ?: $_POST;
            $res = Analytics::recordView($payload, $_SERVER);
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Headers: Content-Type');
            json_response($res, $res['ok'] ? 200 : 400);
            return;
        }

        // 2a-3. Site Analytics JSON API: GET /api/sites/{slug}/analytics
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'analytics') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['error' => 'Unauthorized'], 403);
                return;
            }
            $days = isset($_GET['days']) ? (int)$_GET['days'] : 30;
            $data = Analytics::getSiteAnalytics((int)$site['id'], $days);
            header('Access-Control-Allow-Origin: *');
            json_response(['success' => true, 'site' => $site['slug'], 'analytics' => $data]);
            return;
        }

        // 2b-0. Form Submissions JSON API: GET /api/sites/{slug}/forms
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'forms' && !isset($parts[4]) && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['error' => 'Unauthorized'], 403);
                return;
            }
            $isSpam = null;
            if (isset($_GET['is_spam'])) {
                $isSpam = filter_var($_GET['is_spam'], FILTER_VALIDATE_BOOLEAN);
            } elseif (isset($_GET['spam'])) {
                $isSpam = filter_var($_GET['spam'], FILTER_VALIDATE_BOOLEAN);
            }
            $submissions = Forms::getSubmissions((int)$site['id'], $isSpam);
            $stats = Forms::getSubmissionStats((int)$site['id']);
            header('Access-Control-Allow-Origin: *');
            json_response([
                'success' => true,
                'site' => $site['slug'],
                'count' => count($submissions),
                'stats' => $stats,
                'submissions' => $submissions
            ]);
            return;
        }

        // 2b. Form Submissions CSV Export: GET /api/sites/{slug}/forms/export
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'forms' && ($parts[4] ?? '') === 'export') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['error' => 'Site not found'], 404);
            }
            $includeSpam = isset($_GET['spam']) && $_GET['spam'] === '1';
            $csv = Forms::exportCsv((int)$site['id'], $includeSpam);
            header('Access-Control-Allow-Origin: *');
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="form-submissions-' . $slug . '.csv"');
            echo $csv;
            return;
        }

        // 2b-2. Commerce, Domains, Site Data, Settings, Unpublish, Keys, Calls & Collaborators API
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && isset($parts[2], $parts[3]) && in_array($parts[3], ['orders', 'products', 'store-settings', 'domains', 'data', 'settings', 'unpublish', 'publish', 'keys', 'calls', 'collaborators'], true)) {
            $slug = $parts[2];
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $siteId = (int)$site['id'];
            $resource = $parts[3];

            if ($resource === 'orders') {
                if (($parts[4] ?? '') === 'export' && $method === 'GET') {
                    $csv = Commerce::exportCsv($siteId);
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="orders-' . $slug . '.csv"');
                    echo $csv;
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'status' && $method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $ok = Commerce::updateOrderStatus((int)$parts[4], $siteId, $payload['payment_status'] ?? null, $payload['fulfillment_status'] ?? null);
                    json_response(['success' => (bool)$ok]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    $ok = Commerce::deleteOrder((int)$parts[4], $siteId);
                    json_response(['success' => (bool)$ok]);
                    return;
                }
                if ($method === 'GET') {
                    json_response([
                        'success' => true,
                        'site' => $slug,
                        'stats' => Commerce::getOrderStats($siteId),
                        'orders' => Commerce::getOrders($siteId, $_GET['status'] ?? null),
                    ]);
                    return;
                }
            }

            if ($resource === 'products') {
                if ($method === 'GET') {
                    json_response(['success' => true, 'products' => Commerce::getProducts($siteId)]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    json_response(['success' => Commerce::deleteProduct((int)$parts[4], $siteId)]);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $res = Commerce::saveProduct($siteId, $payload);
                    json_response($res, ($res['ok'] ?? false) ? 200 : 400);
                    return;
                }
            }

            if ($resource === 'store-settings' && $method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                $ok = Commerce::saveSettings($siteId, $payload);
                json_response(['success' => (bool)$ok]);
                return;
            }

            if ($resource === 'domains') {
                if ($method === 'GET') {
                    json_response(['success' => true, 'domains' => DomainManager::listDomains($siteId)]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'verify' && $method === 'POST') {
                    $res = DomainManager::verifyDomain((int)$parts[4], $siteId);
                    json_response($res, $res['success'] ? 200 : 400);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    json_response(['success' => DomainManager::deleteDomain((int)$parts[4], $siteId)]);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $res = DomainManager::addDomain($siteId, (string)($payload['domain'] ?? ''));
                    json_response($res, $res['success'] ? 200 : 400);
                    return;
                }
            }

            if ($resource === 'data') {
                if (($parts[4] ?? '') === 'export' && $method === 'GET') {
                    $col = SiteData::sanitizeCollection((string)($_GET['collection'] ?? ''));
                    if ($col === '') {
                        json_response(['success' => false, 'error' => 'Collection name required.'], 400);
                        return;
                    }
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $col . '-export.csv"');
                    echo SiteData::exportCsv($siteId, $col);
                    return;
                }
                if (($parts[4] ?? '') === 'schema' && $method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $res = SiteData::setCollectionSchema(
                        $siteId,
                        (string)($payload['collection'] ?? ''),
                        is_array($payload['fields'] ?? null) ? $payload['fields'] : [],
                        (string)($payload['read_rule'] ?? 'private'),
                        (string)($payload['add_rule'] ?? 'public')
                    );
                    json_response($res, ($res['success'] ?? false) ? 200 : 400);
                    return;
                }
                if ($method === 'GET') {
                    $col = (string)($_GET['collection'] ?? '');
                    if ($col !== '') {
                        json_response([
                            'success' => true,
                            'schema' => SiteData::getCollectionSchema($siteId, $col),
                            'records' => SiteData::listRecords($siteId, $col),
                        ]);
                    } else {
                        json_response(['success' => true, 'collections' => SiteData::getCollectionsSummary($siteId)]);
                    }
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    json_response(['success' => SiteData::deleteRecord((int)$parts[4], $siteId)]);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $col = (string)($payload['collection'] ?? '');
                    $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
                    $res = SiteData::createRecord($siteId, $col, $data, true);
                    json_response($res, $res['status_code'] ?? 200);
                    return;
                }
            }

            if ($resource === 'settings' && $method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                $ok = SiteManager::updateSiteSettings($siteId, $payload);
                json_response(['success' => (bool)$ok]);
                return;
            }

            if ($resource === 'unpublish' && $method === 'POST') {
                json_response(['success' => SiteManager::setPublished($siteId, false), 'is_published' => 0]);
                return;
            }

            if ($resource === 'publish' && $method === 'POST') {
                json_response(['success' => SiteManager::setPublished($siteId, true), 'is_published' => 1]);
                return;
            }

            if ($resource === 'keys') {
                if ($method === 'GET') {
                    json_response(['success' => true, 'keys' => SecretsManager::listKeys($siteId, true)]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    $res = SecretsManager::deleteKey($siteId, $parts[4]);
                    json_response($res, ($res['success'] ?? false) ? 200 : 400);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $isSecret = array_key_exists('is_secret', $payload) ? !empty($payload['is_secret']) : null;
                    $res = SecretsManager::setKey($siteId, (string)($payload['key_name'] ?? ''), (string)($payload['key_value'] ?? ''), $isSecret);
                    json_response($res, $res['success'] ? 200 : 400);
                    return;
                }
            }

            if ($resource === 'calls') {
                if ($method === 'GET') {
                    json_response(['success' => true, 'calls' => SecretsManager::listCalls($siteId)]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    json_response(['success' => SecretsManager::deleteCall($siteId, $parts[4])]);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $res = SecretsManager::setCall($siteId, $payload);
                    json_response($res, $res['success'] ? 200 : 400);
                    return;
                }
            }

            if ($resource === 'collaborators') {
                if ($method === 'GET') {
                    json_response(['success' => true, 'collaborators' => SiteManager::listCollaborators($siteId)]);
                    return;
                }
                if (isset($parts[4]) && ($parts[5] ?? '') === 'delete' && $method === 'POST') {
                    json_response(['success' => SiteManager::removeCollaborator((int)$parts[4], $siteId)]);
                    return;
                }
                if ($method === 'POST') {
                    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                    $res = SiteManager::addCollaborator($siteId, (string)($payload['email'] ?? ''), (string)($payload['role'] ?? 'editor'));
                    json_response($res, $res['success'] ? 200 : 400);
                    return;
                }
            }
        }

        // 2c. Delete Form Submission: POST /api/forms/{id}/delete
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'forms' && ($parts[3] ?? '') === 'delete' && $method === 'POST') {
            $id = (int)($parts[2] ?? 0);
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT s.* FROM form_submissions f JOIN sites s ON f.site_id = s.id WHERE f.id = ?");
            $stmt->execute([$id]);
            $site = $stmt->fetch();
            if (!$site) {
                json_response(['success' => false, 'error' => 'Submission not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $res = Forms::deleteSubmission($id, (int)$site['id']);
            json_response(['success' => (bool)$res]);
            return;
        }

        // 2d. Toggle Form Spam Status: POST /api/forms/{id}/toggle-spam
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'forms' && ($parts[3] ?? '') === 'toggle-spam' && $method === 'POST') {
            $id = (int)($parts[2] ?? 0);
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT s.* FROM form_submissions f JOIN sites s ON f.site_id = s.id WHERE f.id = ?");
            $stmt->execute([$id]);
            $site = $stmt->fetch();
            if (!$site) {
                json_response(['success' => false, 'error' => 'Submission not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $res = Forms::toggleSpam($id, (int)$site['id']);
            json_response(['success' => (bool)$res]);
            return;
        }

        // 2e. Legacy Form submission endpoint: /api/forms/{slug}
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'forms') {
            $slug = $parts[2] ?? null;
            if (!$slug || $method !== 'POST') {
                json_response(['success' => false, 'error' => 'Invalid form submission request'], 400);
            }

            $data = $_POST;
            if (empty($data)) {
                $raw = file_get_contents('php://input');
                $data = json_decode($raw, true) ?: [];
            }

            $res = Forms::submit($slug, $data);
            $statusCode = $res['status_code'] ?? ($res['success'] ? 200 : 400);
            
            // If submitted from standard HTML form with redirect
            if (isset($_POST['_redirect']) && !empty($res['redirect'])) {
                redirect($res['redirect']);
            }

            json_response($res, $statusCode);
            return;
        }

        // 2e-admin. Platform Administration API: /api/admin/*
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'admin') {
            if (!Auth::isAdmin()) {
                json_response(['success' => false, 'error' => 'Administrator access required'], 403);
                return;
            }

            $adminAction = $parts[2] ?? '';

            // POST /api/admin/sites/{slug}/toggle-status
            if ($adminAction === 'sites' && ($parts[4] ?? '') === 'toggle-status' && $method === 'POST') {
                $slug = $parts[3] ?? '';
                $res = Admin::toggleSiteSuspension($slug);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }

            // POST /api/admin/sites/{slug}/delete
            if ($adminAction === 'sites' && ($parts[4] ?? '') === 'delete' && $method === 'POST') {
                $slug = $parts[3] ?? '';
                $res = Admin::deleteSite($slug);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }

            // POST /api/admin/users/{id}/toggle-role
            if ($adminAction === 'users' && ($parts[4] ?? '') === 'toggle-role' && $method === 'POST') {
                $userId = (int)($parts[3] ?? 0);
                $res = Admin::toggleUserRole($userId);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }

            // POST /api/admin/maintenance/sync-db
            if ($adminAction === 'maintenance' && ($parts[3] ?? '') === 'sync-db' && $method === 'POST') {
                $ok = Database::syncDatabaseToR2();
                json_response(['success' => $ok, 'message' => $ok ? 'Database backup synced to Cloudflare R2' : 'Storage unconfigured or backup failed']);
                return;
            }

            // POST /api/admin/maintenance/cleanup-expired
            if ($adminAction === 'maintenance' && ($parts[3] ?? '') === 'cleanup-expired' && $method === 'POST') {
                $res = Admin::cleanupExpiredSites();
                json_response($res);
                return;
            }

            json_response(['error' => 'Unknown admin endpoint'], 404);
            return;
        }

        // 2f. Surge / Redoost Unified cURL & Agent Deploy Endpoint: POST/PUT /api/deploy
        if ($path === 'api/deploy' && ($method === 'POST' || $method === 'PUT')) {
            self::handleApiDeploy();
            return;
        }

        // 3. API Upload: POST /api/upload
        if ($path === 'api/upload' && $method === 'POST') {
            if (!self::requireAuthJson()) return;
            self::handleApiUpload();
            return;
        }

        // 4. API Paste: POST /api/paste
        if ($path === 'api/paste' && $method === 'POST') {
            if (!self::requireAuthJson()) return;
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;
            $html = $data['html'] ?? '';
            $title = $data['title'] ?? null;
            $slug = $data['slug'] ?? null;
            $res = SiteManager::createFromHtml($html, $title, $slug);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 5. API Update Site HTML / Files: POST /api/editor/{slug}
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'editor') {
            if (($parts[3] ?? '') === 'ai' && !self::requireAuthJson()) return;
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            $canManage = $site && SiteManager::canManage($site);
            if (!$canManage && !self::requireAuthJson()) return;
            if (!$site || !$canManage) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;

            if (($parts[3] ?? '') === 'ai') {
                if ($method !== 'POST') {
                    json_response(['success' => false, 'error' => 'Method not allowed'], 405);
                    return;
                }
                $res = AiProxy::generate(is_array($data) ? $data : []);
                $status = (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400));
                unset($res['status']);
                json_response($res, $status);
                return;
            }

            if (isset($data['files']) && is_array($data['files'])) {
                $res = SiteManager::updateSiteFiles($slug, $data['files'], $data['summary'] ?? null);
            } else {
                $html = $data['html'] ?? '';
                $file = $data['file'] ?? $_GET['file'] ?? null;
                $res = SiteManager::updateSiteHtml($slug, $html, $file);
            }
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 5b. API Tokens (Personal Access Tokens for ChatGPT Actions / API / CLI)
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'tokens') {
            $userId = Auth::id();
            if (!$userId) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 401);
                return;
            }
            if (count($parts) === 2 && $method === 'GET') {
                json_response(['success' => true, 'tokens' => Auth::listApiTokens($userId)]);
                return;
            }
            if (count($parts) === 2 && $method === 'POST') {
                $raw = file_get_contents('php://input');
                $data = json_decode($raw ?: '', true) ?: $_POST;
                $name = trim((string)($data['name'] ?? 'ChatGPT / API Key'));
                $created = Auth::createApiToken($userId, $name);
                json_response(['success' => true, 'token' => $created], 201);
                return;
            }
            if (count($parts) === 4 && ($parts[3] ?? '') === 'revoke' && $method === 'POST') {
                $tokenId = (int)$parts[2];
                $revoked = Auth::revokeApiToken($userId, $tokenId);
                json_response(['success' => $revoked], $revoked ? 200 : 404);
                return;
            }
        }

        // 5c. List Sites / Get Site Metadata: GET /api/sites and GET /api/sites/{slug}
        if ($path === 'api/sites' && $method === 'GET') {
            $slugParam = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
            if ($slugParam !== '') {
                $site = SiteManager::getSite($slugParam);
                if (!$site) {
                    json_response(['success' => false, 'error' => 'Site not found'], 404);
                    return;
                }
                if (!SiteManager::canManage($site)) {
                    json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                    return;
                }
                $site['liveUrl'] = url('s/' . $site['slug'] . '/');
                $site['editorUrl'] = url('editor/' . $site['slug']);
                $site['files'] = SiteManager::getSiteFileList($site['slug']);
                json_response(['success' => true, 'site' => $site]);
                return;
            }

            if (!Auth::check() && empty(Auth::getActiveGuestTokens())) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 401);
                return;
            }
            $sites = SiteManager::getUserSites();
            foreach ($sites as &$s) {
                $s['liveUrl'] = url('s/' . $s['slug'] . '/');
                $s['editorUrl'] = url('editor/' . $s['slug']);
            }
            unset($s);
            json_response(['success' => true, 'count' => count($sites), 'sites' => $sites]);
            return;
        }

        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && count($parts) === 3 && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $site['liveUrl'] = url('s/' . $site['slug'] . '/');
            $site['editorUrl'] = url('editor/' . $site['slug']);
            $site['files'] = SiteManager::getSiteFileList($site['slug']);
            json_response(['success' => true, 'site' => $site]);
            return;
        }

        // 6. API Delete Site: POST /api/sites/{slug}/delete
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'delete') {
            $slug = $parts[2] ?? null;
            $res = SiteManager::deleteSite($slug);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-1. List Site Versions: GET /api/sites/{slug}/versions
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'versions' && count($parts) === 4 && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $versions = VersionManager::getVersions((int)$site['id']);
            json_response([
                'success' => true,
                'slug' => $site['slug'],
                'current_version' => (int)($site['current_version'] ?? 1),
                'versions' => $versions
            ]);
            return;
        }

        // 6c-2. Restore Specific Version: POST /api/sites/{slug}/versions/{n}/restore
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'versions' && ($parts[5] ?? '') === 'restore' && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $versionNum = (int)($parts[4] ?? 0);
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            $res = VersionManager::restoreVersion($site, $versionNum);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-3. Get Specific File Content: GET /api/sites/{slug}/file?path=...
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'file' && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site || !SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized or site not found'], 403);
                return;
            }
            $relPath = $_GET['path'] ?? 'index.html';
            $content = SiteManager::getSiteHtml($slug, $relPath);
            if ($content === null) {
                json_response(['success' => false, 'error' => 'File not found'], 404);
                return;
            }
            json_response(['success' => true, 'path' => $relPath, 'content' => $content]);
            return;
        }

        // 6c-4. List All Site Files: GET /api/sites/{slug}/files
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'files' && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site || !SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized or site not found'], 403);
                return;
            }
            $files = SiteManager::getSiteFileList($slug);
            json_response(['success' => true, 'slug' => $slug, 'files' => $files]);
            return;
        }

        // 6c-3. 1-Click Rollback Endpoint: POST /api/sites/{slug}/rollback
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'rollback' && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;
            $targetVersion = isset($data['version']) ? (int)$data['version'] : 0;

            if ($targetVersion <= 0) {
                $current = (int)($site['current_version'] ?? 1);
                $targetVersion = max(1, $current - 1);
            }

            $res = VersionManager::restoreVersion($site, $targetVersion);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-4. Inspect Shared Blocks & Drift: GET /api/sites/{slug}/shared-blocks
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'shared-blocks' && count($parts) === 4 && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $res = SharedLayoutManager::inspectSite($slug);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-5. Synchronize Shared Block: POST /api/sites/{slug}/sync-shared
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'sync-shared' && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;

            $blockName = trim($data['block_name'] ?? '');
            if (!$blockName) {
                json_response(['success' => false, 'error' => 'block_name is required.'], 400);
                return;
            }

            $content = $data['content'] ?? null;
            $sourcePage = $data['source_page'] ?? null;
            $attributes = $data['attributes'] ?? [];

            // If content is not explicitly provided, extract from source_page or consensus
            if ($content === null) {
                $inspection = SharedLayoutManager::inspectSite($slug);
                if (!empty($inspection['blocks'][$blockName]['canonical_sample'])) {
                    $content = $inspection['blocks'][$blockName]['canonical_sample'];
                    if (empty($attributes) && !empty($inspection['blocks'][$blockName]['canonical_attributes'])) {
                        $attributes = $inspection['blocks'][$blockName]['canonical_attributes'];
                    }
                } else {
                    json_response(['success' => false, 'error' => "No template content found for block '{$blockName}'."], 400);
                    return;
                }
            }

            $res = SharedLayoutManager::syncBlock($slug, $blockName, $content, $sourcePage, $attributes);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-6. Site Media API: GET /api/sites/{slug}/media
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'media' && count($parts) === 4 && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $siteDir = realpath(SITES_DIR . '/' . $slug);
            if (!$siteDir || !is_dir($siteDir)) {
                json_response(['success' => false, 'error' => 'Site directory not found'], 404);
                return;
            }

            $mediaExts = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico', 'mp4', 'webm', 'pdf'];
            $files = [];

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($siteDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isFile()) {
                    $relPath = ltrim(substr($item->getPathname(), strlen($siteDir)), '/\\');
                    $relPath = str_replace('\\', '/', $relPath);

                    if (str_starts_with($relPath, '.') || str_contains($relPath, '/.')) {
                        continue;
                    }

                    $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
                    if (in_array($ext, $mediaExts, true)) {
                        $size = $item->getSize();
                        $formattedSize = $size >= 1048576 
                            ? round($size / 1048576, 1) . ' MB' 
                            : ($size >= 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B');

                        $files[] = [
                            'name' => basename($relPath),
                            'relPath' => $relPath,
                            'url' => url('s/' . $slug . '/' . $relPath),
                            'size' => $size,
                            'formattedSize' => $formattedSize,
                            'isImage' => in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico'], true),
                            'updatedAt' => date('Y-m-d H:i:s', $item->getMTime())
                        ];
                    }
                }
            }

            usort($files, fn($a, $b) => strcmp($b['updatedAt'], $a['updatedAt']));

            json_response([
                'success' => true,
                'slug' => $slug,
                'files' => $files
            ]);
            return;
        }

        // 6c-7. Site Media Upload: POST /api/sites/{slug}/media
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'media' && count($parts) === 4 && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $siteDir = realpath(SITES_DIR . '/' . $slug);
            if (!$siteDir || !is_dir($siteDir)) {
                json_response(['success' => false, 'error' => 'Site directory not found'], 404);
                return;
            }

            $assetsDir = $siteDir . '/assets';
            if (!is_dir($assetsDir)) {
                mkdir($assetsDir, 0755, true);
            }

            $uploadedFile = $_FILES['file'] ?? null;
            if (!$uploadedFile || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
                $errCode = $uploadedFile['error'] ?? null;
                $iniUploadMax = ini_get('upload_max_filesize') ?: '2M';
                $iniPostMax = ini_get('post_max_size') ?: '8M';

                if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                    $errorMsg = "File size exceeds server upload limit (max {$iniUploadMax}).";
                } elseif ($errCode === UPLOAD_ERR_PARTIAL) {
                    $errorMsg = "File upload was only partially received.";
                } elseif ($errCode === UPLOAD_ERR_NO_FILE || empty($_FILES)) {
                    $errorMsg = "No file received. If the file is large, it may exceed server post_max_size ({$iniPostMax}).";
                } elseif ($errCode === UPLOAD_ERR_NO_TMP_DIR) {
                    $errorMsg = "Server temporary upload folder is missing.";
                } elseif ($errCode === UPLOAD_ERR_CANT_WRITE) {
                    $errorMsg = "Failed to write uploaded file to disk.";
                } else {
                    $errorMsg = "Upload error occurred (code {$errCode}).";
                }
                json_response(['success' => false, 'error' => $errorMsg], 400);
                return;
            }

            $origName = basename($uploadedFile['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico', 'mp4', 'webm', 'pdf'];

            if (!in_array($ext, $allowedExts, true)) {
                json_response(['success' => false, 'error' => 'Unsupported file type. Allowed: ' . implode(', ', $allowedExts)], 400);
                return;
            }

            $rawName = pathinfo($origName, PATHINFO_FILENAME);
            $cleanName = preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower($rawName));
            $cleanName = trim($cleanName, '-');
            if (empty($cleanName)) $cleanName = 'asset_' . time();
            $targetFileName = $cleanName . '.' . $ext;
            $targetPath = $assetsDir . '/' . $targetFileName;

            $counter = 1;
            while (file_exists($targetPath)) {
                $targetFileName = $cleanName . '-' . $counter . '.' . $ext;
                $targetPath = $assetsDir . '/' . $targetFileName;
                $counter++;
            }

            if (!move_uploaded_file($uploadedFile['tmp_name'], $targetPath)) {
                json_response(['success' => false, 'error' => 'Failed to save uploaded file.'], 500);
                return;
            }

            $size = filesize($targetPath);
            $formattedSize = $size >= 1048576 
                ? round($size / 1048576, 1) . ' MB' 
                : ($size >= 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B');

            $relPath = 'assets/' . $targetFileName;

            json_response([
                'success' => true,
                'file' => [
                    'name' => $targetFileName,
                    'relPath' => $relPath,
                    'url' => url('s/' . $slug . '/' . $relPath),
                    'size' => $size,
                    'formattedSize' => $formattedSize,
                    'isImage' => in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico'], true)
                ]
            ]);
            return;
        }

        // 6c-8. Site Media Delete: POST /api/sites/{slug}/media/delete
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'media' && ($parts[4] ?? '') === 'delete' && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $siteDir = realpath(SITES_DIR . '/' . $slug);
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;
            $relPath = ltrim($data['relPath'] ?? $data['file'] ?? '', '/\\');

            if (empty($relPath)) {
                json_response(['success' => false, 'error' => 'File path required'], 400);
                return;
            }

            $targetPath = realpath($siteDir . '/' . $relPath);
            if (!$targetPath || !str_starts_with($targetPath, $siteDir) || !is_file($targetPath)) {
                json_response(['success' => false, 'error' => 'File not found or invalid path'], 404);
                return;
            }

            @unlink($targetPath);
            json_response(['success' => true, 'message' => 'File deleted']);
            return;
        }

        // 6c-9. Site Pages List: GET /api/sites/{slug}/pages
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'pages' && count($parts) === 4 && $method === 'GET') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $siteDir = realpath(SITES_DIR . '/' . $slug);
            if (!$siteDir || !is_dir($siteDir)) {
                json_response(['success' => false, 'error' => 'Site directory not found'], 404);
                return;
            }

            $allFiles = SharedLayoutManager::findAllHtmlFiles($slug);
            $entryFile = $site['entry_file'] ?: 'index.html';
            $pages = [];

            foreach ($allFiles as $f) {
                $fullPath = $siteDir . '/' . $f;
                $size = file_exists($fullPath) ? filesize($fullPath) : 0;
                $formattedSize = $size >= 1048576 
                    ? round($size / 1048576, 1) . ' MB' 
                    : ($size >= 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B');

                $pageTitle = ucfirst(preg_replace('/\.html?$/i', '', basename($f)));
                if (file_exists($fullPath)) {
                    $content = @file_get_contents($fullPath);
                    if ($content && preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $content, $tMatch)) {
                        $rawT = trim(strip_tags($tMatch[1]));
                        if ($rawT) $pageTitle = $rawT;
                    }
                }

                $cleanRoute = preg_replace('/\.html?$/i', '', $f);
                $cleanRoute = ($cleanRoute === 'index') ? '' : $cleanRoute;

                $pages[] = [
                    'file' => $f,
                    'relPath' => $f,
                    'title' => $pageTitle,
                    'url' => url('s/' . $slug . ($cleanRoute ? '/' . $cleanRoute : '')),
                    'size' => $size,
                    'formattedSize' => $formattedSize,
                    'isEntry' => ($f === $entryFile || ($f === 'index.html' && !$site['entry_file']))
                ];
            }

            json_response(['success' => true, 'pages' => $pages]);
            return;
        }

        // 6c-10. Site Page Create: POST /api/sites/{slug}/pages
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'pages' && count($parts) === 4 && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;

            $title = trim($data['title'] ?? '');
            $filename = trim($data['filename'] ?? $data['file'] ?? '');
            $layout = trim($data['layout'] ?? 'inherit');
            $sourceFile = trim($data['sourceFile'] ?? $data['source_file'] ?? 'index.html');

            if (empty($filename) && !empty($title)) {
                $filename = preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower($title)) . '.html';
            }

            if (empty($filename)) {
                json_response(['success' => false, 'error' => 'Filename or title required.'], 400);
                return;
            }

            $res = SiteManager::createPage($slug, $filename, $title, $layout, $sourceFile);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c-11. Site Page Delete: POST /api/sites/{slug}/pages/delete
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'sites' && ($parts[3] ?? '') === 'pages' && ($parts[4] ?? '') === 'delete' && $method === 'POST') {
            $slug = $parts[2] ?? '';
            $site = SiteManager::getSite($slug);
            if (!$site) {
                json_response(['success' => false, 'error' => 'Site not found'], 404);
                return;
            }
            if (!SiteManager::canManage($site)) {
                json_response(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }

            $siteDir = realpath(SITES_DIR . '/' . $slug);
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: $_POST;
            $relPath = ltrim($data['file'] ?? $data['relPath'] ?? '', '/\\');

            if (empty($relPath)) {
                json_response(['success' => false, 'error' => 'File path required'], 400);
                return;
            }

            $entryFile = $site['entry_file'] ?: 'index.html';
            if ($relPath === $entryFile || $relPath === 'index.html') {
                json_response(['success' => false, 'error' => 'Cannot delete the entry page of the site.'], 400);
                return;
            }

            $targetPath = realpath($siteDir . '/' . $relPath);
            if (!$targetPath || !str_starts_with($targetPath, $siteDir) || !is_file($targetPath)) {
                json_response(['success' => false, 'error' => 'File not found or invalid path'], 404);
                return;
            }

            @unlink($targetPath);
            json_response(['success' => true, 'message' => 'Page deleted']);
            return;
        }

        // 6b. API Clone Template to New Site: POST /api/templates/{slug}/use
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'templates' && ($parts[3] ?? '') === 'use' && $method === 'POST') {
            if (!self::requireAuthJson()) return;
            $templateSlug = $parts[2] ?? '';
            $template = Templates::get($templateSlug);
            if (!$template) {
                json_response(['success' => false, 'error' => 'Template not found'], 404);
            }

            $preferredSlug = $_POST['slug'] ?? null;
            $res = SiteManager::createFromHtml($template['html'], $template['title'], $preferredSlug);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }

        // 6c. Template Live Preview: GET /templates/{slug}/preview
        if (!empty($parts) && $parts[0] === 'templates' && ($parts[2] ?? '') === 'preview') {
            $templateSlug = $parts[1] ?? '';
            $template = Templates::get($templateSlug);
            if (!$template) {
                http_response_code(404);
                echo "Template not found";
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
            $html = $template['html'];
            if (isset($_GET['thumb'])) {
                $html = preg_replace('/<script\b[^>]*>[^<]*(?:<(?!\/script\b)[^<]*)*<\/script\s*>/i', '', $html) ?? $html;
                $html = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
            }
            echo $html;
            return;
        }

        // 6c-2. Template Detail Page: GET /templates/{slug}
        if (count($parts) === 2 && $parts[0] === 'templates' && $method === 'GET') {
            $templateSlug = $parts[1];
            $template = Templates::get($templateSlug);
            if (!$template) {
                http_response_code(404);
                render_view('404', ['title' => 'Template Not Found — PageDock']);
                return;
            }
            render_view('template_detail', [
                'template' => $template,
                'meta' => Templates::extractMetadata($template),
                'related' => Templates::getRelated($templateSlug, 3),
                'title' => $template['title'] . ' — HTML Template — PageDock'
            ]);
            return;
        }

        // 6d. Templates Gallery Page: GET /templates
        if ($path === 'templates') {
            $allTemplates = Templates::getAll();
            $categories = Templates::getCategories();
            $categoryCounts = Templates::getCategoryCounts();
            render_view('templates', [
                'templates' => $allTemplates,
                'categories' => $categories,
                'categoryCounts' => $categoryCounts,
                'title' => 'HTML Website Templates — PageDock'
            ]);
            return;
        }

        // 6e. Free Web Tools Hub: GET /tools
        if ($path === 'tools') {
            render_view('tools', [
                'title' => 'Free Web & HTML Tools — PageDock'
            ]);
            return;
        }

        // 6f. WordPress to HTML Static Migration: GET /wordpress-to-html
        if ($path === 'wordpress-to-html') {
            render_view('wordpress_import', [
                'title' => 'WordPress to Static HTML — PageDock'
            ]);
            return;
        }

        // 6g. Expiring File Transfer: GET /transfer, POST /api/transfer, GET /t/{code}
        if ($path === 'transfer') {
            render_view('transfer', [
                'title' => 'Expiring File Transfer — PageDock'
            ]);
            return;
        }
        if ($path === 'api/transfer' && $method === 'POST') {
            if (!self::requireAuthJson()) return;
            if (empty($_FILES['file'])) {
                json_response(['success' => false, 'error' => 'No file provided.'], 400);
                return;
            }
            $ttl = (string)($_POST['ttl'] ?? '7d');
            $res = TransferManager::upload(Auth::id(), $_FILES['file'], $ttl);
            json_response($res, $res['success'] ? 200 : 400);
            return;
        }
        if (!empty($parts) && $parts[0] === 't' && isset($parts[1])) {
            $tr = TransferManager::getByCode($parts[1]);
            if (!$tr || strtotime($tr['expires_at']) <= time() || !file_exists($tr['storage_path'])) {
                http_response_code(410);
                echo "<!DOCTYPE html><html><body style='font-family:sans-serif;text-align:center;padding:60px;'><h1>Transfer Expired or Not Found</h1><p>This file transfer link is no longer available.</p></body></html>";
                return;
            }
            TransferManager::incrementDownloads((int)$tr['id']);
            header('Content-Type: ' . $tr['mime_type']);
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $tr['original_name']) . '"');
            header('Content-Length: ' . filesize($tr['storage_path']));
            readfile($tr['storage_path']);
            return;
        }

        // 6h. Multi-Site Showcase Collections: GET /c/{slug}, /dashboard/collections, /api/collections
        if (!empty($parts) && $parts[0] === 'c' && isset($parts[1])) {
            $col = CollectionManager::getBySlug($parts[1]);
            if (!$col) {
                render_view('404', ['title' => 'Collection Not Found']);
                return;
            }
            render_view('collection_public', [
                'collection' => $col,
                'title' => htmlspecialchars($col['title']) . ' — PageDock Showcase'
            ]);
            return;
        }
        if (!empty($parts) && $parts[0] === 'api' && ($parts[1] ?? '') === 'collections') {
            if (!self::requireAuthJson()) return;
            $uid = Auth::id();
            if (isset($parts[2]) && ($parts[3] ?? '') === 'add-site' && $method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                json_response(['success' => CollectionManager::addSite((int)$parts[2], $uid, (int)($payload['site_id'] ?? 0))]);
                return;
            }
            if (isset($parts[2]) && ($parts[3] ?? '') === 'remove-site' && $method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                json_response(['success' => CollectionManager::removeSite((int)$parts[2], $uid, (int)($payload['site_id'] ?? 0))]);
                return;
            }
            if (isset($parts[2]) && ($parts[3] ?? '') === 'delete' && $method === 'POST') {
                json_response(['success' => CollectionManager::delete((int)$parts[2], $uid)]);
                return;
            }
            if ($method === 'GET') {
                json_response(['success' => true, 'collections' => CollectionManager::listByUser($uid)]);
                return;
            }
            if ($method === 'POST') {
                $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
                $res = CollectionManager::create($uid, (string)($payload['title'] ?? ''), (string)($payload['description'] ?? ''), $payload['slug'] ?? null);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }
        }
        if ($path === 'dashboard/collections') {
            if (!Auth::check()) {
                redirect('login?redirect=dashboard/collections');
                return;
            }
            render_view('collections', [
                'collections' => CollectionManager::listByUser(Auth::id()),
                'sites' => SiteManager::getUserSites(),
                'title' => 'Showcase Collections — PageDock'
            ]);
            return;
        }

        // 7. Studio & Responsive Canvas: /editor/{slug}
        if (!empty($parts) && ($parts[0] === 'editor' || $parts[0] === 'studio')) {
            $slug = $parts[1] ?? '';
            if (!$slug) {
                redirect('dashboard');
                return;
            }
            $site = SiteManager::getSite($slug);
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }
            if (!Auth::check() || !SiteManager::canManage($site)) {
                redirect('register?redirect=editor/' . $slug);
                return;
            }
            $files = SiteManager::getSiteFileList($slug);
            $initialFile = $files[0] ?? 'index.html';
            $initialContent = SiteManager::getSiteHtml($slug, $initialFile) ?? '';
            render_view('editor', [
                'site' => $site,
                'files' => $files,
                'initialFile' => $initialFile,
                'initialContent' => $initialContent,
                'title' => 'Studio — ' . ($site['title'] ?: $site['slug'])
            ], false);
            return;
        }

        // 8. Dashboard (Authentication Required)
        if ($path === 'dashboard') {
            if (!Auth::hasSession()) {
                redirect('login?redirect=dashboard');
                return;
            }

            $sites = SiteManager::getUserSites();
            $apiTokens = Auth::listApiTokens((int)Auth::id());
            render_view('dashboard', [
                'sites' => $sites,
                'apiTokens' => $apiTokens,
                'user' => Auth::user(),
                'title' => 'Dashboard — PageDock'
            ]);
            return;
        }

        // 8b. Dashboard Forms Inbox: /dashboard/forms/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'forms') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }

            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/forms/' . $slug));
                return;
            }

            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }

            $showSpam = isset($_GET['spam']) && $_GET['spam'] === '1';
            $submissions = Forms::getSubmissions((int)$site['id'], $showSpam);
            $stats = Forms::getSubmissionStats((int)$site['id']);

            render_view('forms_inbox', [
                'site' => $site,
                'submissions' => $submissions,
                'stats' => $stats,
                'showSpam' => $showSpam,
                'title' => 'Forms Inbox — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8b-2. Dashboard Orders & Store Inbox: /dashboard/orders/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'orders') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }
            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/orders/' . $slug));
                return;
            }
            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }
            $filter = $_GET['status'] ?? null;
            $orders = Commerce::getOrders((int)$site['id'], $filter);
            $stats = Commerce::getOrderStats((int)$site['id']);
            $products = Commerce::getProducts((int)$site['id'], false);
            $settings = Commerce::getSettings((int)$site['id'], true);

            render_view('orders_inbox', [
                'site' => $site,
                'orders' => $orders,
                'stats' => $stats,
                'products' => $products,
                'settings' => $settings,
                'filter' => $filter,
                'title' => 'Orders & Store — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8b-3. Dashboard Custom Domains: /dashboard/domains/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'domains') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }
            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/domains/' . $slug));
                return;
            }
            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }
            $domains = DomainManager::listDomains((int)$site['id']);
            $platformHost = $_SERVER['HTTP_HOST'] ?? 'pagedock.app';

            render_view('domains', [
                'site' => $site,
                'domains' => $domains,
                'platformHost' => $platformHost,
                'title' => 'Custom Domains — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8b-4. Dashboard Site Data Explorer: /dashboard/data/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'data') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }
            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/data/' . $slug));
                return;
            }
            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }
            $siteId = (int)$site['id'];
            $collections = SiteData::getCollectionsSummary($siteId);
            $activeCol = SiteData::sanitizeCollection((string)($_GET['collection'] ?? ($collections[0]['collection'] ?? '')));
            $records = $activeCol !== '' ? SiteData::listRecords($siteId, $activeCol, 100) : [];

            render_view('site_data', [
                'site' => $site,
                'collections' => $collections,
                'activeCol' => $activeCol,
                'records' => $records,
                'title' => 'Site Data — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8b-5. Dashboard Site Settings (Passcode & SEO): /dashboard/settings/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'settings') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }
            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/settings/' . $slug));
                return;
            }
            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }
            render_view('site_settings', [
                'site' => $site,
                'keys' => SecretsManager::listKeys((int)$site['id'], true),
                'calls' => SecretsManager::listCalls((int)$site['id']),
                'collaborators' => SiteManager::listCollaborators((int)$site['id']),
                'title' => 'Site Settings — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8b-5b. Cross-Site Global Inbox: /dashboard/inbox
        if ($path === 'dashboard/inbox') {
            if (!Auth::check()) {
                redirect('login?redirect=dashboard/inbox');
                return;
            }
            $submissions = Forms::getAllUserSubmissions(Auth::id(), 100);
            render_view('global_inbox', [
                'submissions' => $submissions,
                'title' => 'Global Leads Inbox — PageDock'
            ]);
            return;
        }

        // 8b-6. Dashboard Media Library: /dashboard/media
        if ($path === 'dashboard/media') {
            if (!Auth::check()) {
                redirect('login?redirect=dashboard/media');
                return;
            }
            $media = MediaManager::listByUser(Auth::id());
            render_view('media', [
                'media' => $media,
                'title' => 'Media Library — PageDock'
            ]);
            return;
        }

        // 8b-7. Dashboard Cross-Device Clipboard: /dashboard/clipboard
        if ($path === 'dashboard/clipboard') {
            if (!Auth::check()) {
                redirect('login?redirect=dashboard/clipboard');
                return;
            }
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT * FROM clipboard_items WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
            $stmt->execute([Auth::id()]);
            render_view('clipboard', [
                'items' => $stmt->fetchAll(),
                'title' => 'My Clipboard — PageDock'
            ]);
            return;
        }

        // 8c. Dashboard Site Analytics: /dashboard/analytics/{slug}
        if (!empty($parts) && $parts[0] === 'dashboard' && ($parts[1] ?? '') === 'analytics') {
            $slug = $parts[2] ?? null;
            $site = $slug ? SiteManager::getSite($slug) : null;
            if (!$site) {
                render_view('404', ['title' => 'Site Not Found']);
                return;
            }

            if (!Auth::check() && !isset($_GET['token']) && empty(Auth::getActiveGuestTokens())) {
                redirect('login?redirect=' . urlencode('dashboard/analytics/' . $slug));
                return;
            }

            if (!SiteManager::canManage($site)) {
                http_response_code(403);
                render_view('404', ['title' => 'Forbidden — Unauthorized']);
                return;
            }

            $days = isset($_GET['days']) ? (int)$_GET['days'] : 30;
            $analytics = Analytics::getSiteAnalytics((int)$site['id'], $days);

            render_view('analytics', [
                'site' => $site,
                'analytics' => $analytics,
                'days' => $days,
                'title' => 'Analytics — ' . htmlspecialchars($site['title'] ?: $site['slug'])
            ]);
            return;
        }

        // 8c. Claim Site Endpoint: /claim?token=...
        if ($path === 'claim' || (!empty($parts) && $parts[0] === 'claim')) {
            $token = $_REQUEST['token'] ?? null;
            if (!$token) {
                redirect('dashboard');
                return;
            }
            if (!Auth::check()) {
                redirect('login?redirect=' . urlencode('claim?token=' . $token));
                return;
            }
            $res = SiteManager::claimSite($token, Auth::id());
            if ($res['success']) {
                redirect('dashboard?claimed=' . urlencode($res['slug']));
            } else {
                redirect('dashboard?error=' . urlencode($res['error']));
            }
            return;
        }

        // 8d. Admin Platform Console: /admin
        if ($path === 'admin') {
            Auth::requireAdmin();

            $stats = Admin::getPlatformStats();
            $sites = Admin::getAllSites('', '', 100);
            $users = Admin::getAllUsers('', 100);
            $activity = Admin::getRecentActivity(25);

            render_view('admin', [
                'stats' => $stats,
                'sites' => $sites,
                'users' => $users,
                'activity' => $activity,
                'user' => Auth::user(),
                'title' => 'Admin Console — PageDock'
            ]);
            return;
        }

        // 9. Auth Routes
        if ($path === 'login') {
            if (Auth::hasSession()) {
                redirect('dashboard');
                return;
            }

            $redirectTarget = $_REQUEST['redirect'] ?? 'dashboard';

            if ($method === 'POST') {
                $email = $_POST['email'] ?? '';
                $password = $_POST['password'] ?? '';
                $res = Auth::login($email, $password);
                if ($res['success']) {
                    $rawDest = (string)($_POST['redirect'] ?? '');
                    $dest = (!empty($rawDest) && !str_starts_with($rawDest, 'http') && !str_starts_with($rawDest, '//')) ? ltrim($rawDest, '/') : 'dashboard';
                    redirect($dest);
                } else {
                    render_view('login', [
                        'error' => $res['error'],
                        'redirect' => $redirectTarget,
                        'title' => 'Sign In — PageDock'
                    ]);
                }
                return;
            }
            render_view('login', [
                'redirect' => $redirectTarget,
                'title' => 'Sign In — PageDock'
            ]);
            return;
        }

        if ($path === 'register') {
            if (Auth::hasSession()) {
                redirect('dashboard');
                return;
            }

            $redirectTarget = $_REQUEST['redirect'] ?? 'dashboard';

            if ($method === 'POST') {
                $email = $_POST['email'] ?? '';
                $password = $_POST['password'] ?? '';
                $name = $_POST['name'] ?? '';
                $res = Auth::register($email, $password, $name);
                if ($res['success']) {
                    $rawDest = (string)($_POST['redirect'] ?? '');
                    $dest = (!empty($rawDest) && !str_starts_with($rawDest, 'http') && !str_starts_with($rawDest, '//')) ? ltrim($rawDest, '/') : 'dashboard';
                    redirect($dest);
                } else {
                    render_view('register', [
                        'error' => $res['error'],
                        'redirect' => $redirectTarget,
                        'title' => 'Create Account — PageDock'
                    ]);
                }
                return;
            }
            render_view('register', [
                'redirect' => $redirectTarget,
                'title' => 'Create Account — PageDock'
            ]);
            return;
        }

        if ($path === 'logout') {
            Auth::logout();
            redirect('');
            return;
        }

        // 10. Documentation
        if ($path === 'docs') {
            render_view('docs', ['title' => 'Documentation — PageDock']);
            return;
        }

        // 11. Home page / Default
        if ($path === '') {
            render_view('home', [
                'title' => 'PageDock — Put your business online in seconds',
                'bodyClass' => 'page-home'
            ]);
            return;
        }

        // 404 Fallback
        http_response_code(404);
        render_view('404', ['title' => 'Page Not Found']);
    }

    /**
     * Handle HTMLHost Universal Form Submissions: POST /__pd/form
     */
    private static function handleUniversalForm(): void {
        $data = $_POST;
        if (empty($data)) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: [];
        }

        $res = Forms::handleUniversalSubmit($data);
        $statusCode = $res['status_code'] ?? ($res['success'] ? 200 : 400);

        // Check if request expects JSON (Fetch, XHR, or client form script)
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isJson = str_contains($accept, 'application/json') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        if ($isJson) {
            json_response($res, $statusCode);
            return;
        }

        // Standard HTML Form submission (No-JS fallback)
        if ($res['success']) {
            if (!empty($res['redirect'])) {
                // If redirect is provided, resolve against site referrer or path
                $referer = $_SERVER['HTTP_REFERER'] ?? '';
                if ($referer) {
                    $base = preg_replace('#(/s/[^/]+).*$#', '$1', $referer);
                    header('Location: ' . rtrim($base, '/') . '/' . ltrim($res['redirect'], '/'));
                    exit;
                }
                redirect($res['redirect']);
                return;
            }
            // Clean confirmation page
            echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>Message Sent — PageDock</title><style>body{background:#0d0f12;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;} .box{background:#15181e;border:1px solid #232730;padding:40px;border-radius:12px;text-align:center;max-width:440px;} h1{color:#C7F547;font-size:22px;margin-bottom:12px;} p{color:#8b949e;font-size:15px;} a{color:#C7F547;text-decoration:none;font-weight:600;display:inline-block;margin-top:20px;}</style></head><body><div class='box'><h1>" . htmlspecialchars($res['message']) . "</h1><p>Your response has been securely recorded.</p><p><a href='javascript:history.back()'>&larr; Return to website</a></p></div></body></html>";
            return;
        }

        // Error response for standard HTML submit
        http_response_code($statusCode);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>Submission Error — PageDock</title><style>body{background:#0d0f12;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;} .box{background:#15181e;border:1px solid #e5484d;padding:40px;border-radius:12px;text-align:center;max-width:440px;} h1{color:#e5484d;font-size:22px;margin-bottom:12px;} p{color:#8b949e;font-size:15px;} a{color:#e5484d;text-decoration:none;font-weight:600;display:inline-block;margin-top:20px;}</style></head><body><div class='box'><h1>Submission Error</h1><p>" . htmlspecialchars($res['error']) . "</p><p><a href='javascript:history.back()'>&larr; Go back and correct</a></p></div></body></html>";
    }

    /**
     * Render Developer Endpoint Guide & Status for GET requests on form endpoints
     */
    private static function renderFormEndpointGuide(string $endpoint, ?string $targetSlug = null): void {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isJson = str_contains($accept, 'application/json') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_GET['format']) && $_GET['format'] === 'json');

        if ($isJson) {
            json_response([
                'status' => 'operational',
                'service' => 'PageDock Zero-Backend Form Engine',
                'endpoint' => '/' . ltrim($endpoint, '/'),
                'method' => 'POST',
                'target_slug' => $targetSlug,
                'aliases' => ['/__pd/form', '/__hh/form', '/f/{slug}'],
                'description' => 'Endpoint active and ready to receive HTTP POST form submissions.',
                'docs' => url('docs#forms')
            ]);
            return;
        }

        render_view('form_guide', [
            'endpoint' => '/' . ltrim($endpoint, '/'),
            'targetSlug' => $targetSlug,
            'title' => 'Form Engine Endpoint — PageDock'
        ]);
    }

    /**
     * Handle file or zip upload
     */
    private static function handleApiUpload(): void {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: [];
            if (!empty($data['html'])) {
                $res = SiteManager::createFromHtml($data['html'], $data['title'] ?? null, $data['slug'] ?? null);
                json_response($res, $res['success'] ? 200 : 400);
                return;
            }
            json_response(['success' => false, 'error' => 'No file uploaded or upload error.'], 400);
            return;
        }

        $file = $_FILES['file'];
        $origName = $file['name'];
        $tmpPath = $file['tmp_name'];
        $size = $file['size'];

        if ($size > MAX_UPLOAD_BYTES) {
            json_response(['success' => false, 'error' => 'File exceeds 50MB limit.'], 400);
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $preferredSlug = $_POST['slug'] ?? null;
        $title = $_POST['title'] ?? pathinfo($origName, PATHINFO_FILENAME);

        if ($ext === 'zip') {
            $res = SiteManager::createFromZip($tmpPath, $title, $preferredSlug);
            json_response($res, $res['success'] ? 200 : 400);
        } elseif ($ext === 'html' || $ext === 'htm') {
            $content = file_get_contents($tmpPath);
            $res = SiteManager::createFromHtml($content, $title, $preferredSlug);
            json_response($res, $res['success'] ? 200 : 400);
        } else {
            json_response(['success' => false, 'error' => 'Unsupported file type. Please upload .html or .zip.'], 400);
        }
    }

    /**
     * Unified cURL & Agent Deployment Endpoint: POST /api/deploy
     * Synthesized from sintaxi/surge & whyredfire/redoost
     */
    private static function handleApiDeploy(): void {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, PUT, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Project-Slug, X-Claim-Token, X-Title');

        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        $isCurl = str_contains($ua, 'curl') || str_contains($ua, 'httpie') || str_contains($ua, 'wget');

        $preferredSlug = $_POST['slug'] ?? $_GET['slug'] ?? $_SERVER['HTTP_X_PROJECT_SLUG'] ?? null;
        $title = $_POST['title'] ?? $_GET['title'] ?? $_SERVER['HTTP_X_TITLE'] ?? null;
        $res = null;

        if (!empty($_FILES['file']['tmp_name'])) {
            $file = $_FILES['file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                self::renderDeployResponse(['success' => false, 'error' => 'File upload failed with error code ' . $file['error']], 400, $isCurl);
                return;
            }

            $origName = strtolower($file['name']);
            if (str_ends_with($origName, '.zip')) {
                $res = SiteManager::deployFromZip($file['tmp_name'], $title, $preferredSlug);
            } else {
                $content = file_get_contents($file['tmp_name']);
                $res = SiteManager::deployFromHtml($content, $title, $preferredSlug);
            }
        } else {
            $rawBody = file_get_contents('php://input');
            if (empty($rawBody)) {
                self::renderDeployResponse([
                    'success' => false,
                    'error' => 'No files or body provided. Example: curl -F "file=@site.zip" ' . url('api/deploy')
                ], 400, $isCurl);
                return;
            }

            $jsonData = json_decode($rawBody, true);
            if (is_array($jsonData) && !empty($jsonData['html'])) {
                $res = SiteManager::deployFromHtml($jsonData['html'], $jsonData['title'] ?? $title, $jsonData['slug'] ?? $preferredSlug);
            } elseif (str_starts_with($rawBody, "PK\x03\x04") || str_starts_with($rawBody, "PK\x05\x06")) {
                $tmpZip = tempnam(sys_get_temp_dir(), 'pd_deploy_') . '.zip';
                file_put_contents($tmpZip, $rawBody);
                $res = SiteManager::deployFromZip($tmpZip, $title, $preferredSlug);
                @unlink($tmpZip);
            } else {
                $res = SiteManager::deployFromHtml($rawBody, $title, $preferredSlug);
            }
        }

        $status = ($res && !empty($res['success'])) ? 200 : ($res['status_code'] ?? 400);
        self::renderDeployResponse($res ?: ['success' => false, 'error' => 'Deployment processing failed.'], $status, $isCurl);
    }

    private static function renderDeployResponse(array $res, int $statusCode, bool $isCurl): void {
        http_response_code($statusCode);
        if ($isCurl) {
            header('Content-Type: text/plain; charset=utf-8');
            if (!empty($res['success'])) {
                $slug = $res['slug'] ?? '';
                $url = $res['url'] ?? url('s/' . $slug);
                $editUrl = url('editor/' . $slug);
                $claim = $res['claim_token'] ?? '';
                $action = !empty($res['updated']) ? 'Updated' : 'Published';
                echo "\n[SUCCESS] {$action} to PageDock successfully!\n\n";
                echo "Live URL:    {$url}\n";
                echo "Edit Online: {$editUrl}\n";
                if ($claim) {
                    echo "Claim Token: {$claim}\n";
                }
                echo "\nTo deploy updates:\n";
                echo "  curl -F \"file=@dist.zip\" -H \"X-Claim-Token: {$claim}\" " . url('api/deploy') . "?slug={$slug}\n\n";
            } else {
                echo "\n[ERROR] Deployment Failed: " . ($res['error'] ?? 'Unknown error') . "\n\n";
            }
            exit;
        }

        json_response($res, $statusCode);
    }

    /**
     * Safely serve static files from sites/{slug}/ with Clean URLs, _redirects, and custom 404
     */
    private static function serveSiteFile(string $slug, string $subpath): void {
        $site = SiteManager::getSite($slug);
        if (!$site) {
            http_response_code(404);
            echo "<h1>404 — Site not found</h1><p>The requested PageDock site does not exist.</p>";
            return;
        }

        if (!empty($site['is_suspended'])) {
            http_response_code(451);
            echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\"><title>Site Suspended — PageDock</title><style>body{font-family:sans-serif;background:#0b0f19;color:#fff;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}div{text-align:center;max-width:480px;padding:32px;background:#161d2f;border:1px solid #2d3748;border-radius:12px;}h1{color:#ef4444;font-size:24px;margin-bottom:8px;}p{color:#94a3b8;font-size:14px;line-height:1.6;}</style></head><body><div><h1>Site Suspended</h1><p>This deployment has been suspended by the platform administrator for policy review.</p></div></body></html>";
            return;
        }

        if (isset($site['is_published']) && (int)$site['is_published'] === 0) {
            http_response_code(404);
            echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\"><title>Site Unpublished — PageDock</title><style>body{font-family:sans-serif;background:#f4f7f5;color:#0b1411;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}div{text-align:center;max-width:460px;padding:32px;background:#fff;border:1px solid #e1e8e4;border-radius:16px;}h1{font-size:22px;margin:0 0 8px;}p{color:#56625c;font-size:14px;line-height:1.6;margin:0;}</style></head><body><div><h1>Site Unpublished</h1><p>This site is currently offline. The owner can republish it from the PageDock dashboard.</p></div></body></html>";
            return;
        }

        if (!empty($site['expires_at']) && strtotime($site['expires_at']) <= time()) {
            http_response_code(410);
            echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\"><title>Link Expired — PageDock</title><style>body{font-family:sans-serif;background:#f4f7f5;color:#0b1411;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}div{text-align:center;max-width:460px;padding:32px;background:#fff;border:1px solid #e1e8e4;border-radius:16px;}h1{font-size:22px;margin:0 0 8px;}p{color:#56625c;font-size:14px;line-height:1.6;margin:0;}</style></head><body><div><h1>Link Expired</h1><p>This temporary PageDock link has expired. The owner can extend or remove its expiry from Site Settings.</p></div></body></html>";
            return;
        }

        // Passcode Protection Gate (when passcode_hash is set)
        if (!empty($site['passcode_hash'])) {
            $secret = defined('APP_SECRET') ? APP_SECRET : md5(__FILE__);
            $cookieName = 'pd_unlock_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $site['slug']);
            $expectedSig = hash_hmac('sha256', $site['slug'] . ':' . $site['passcode_hash'], $secret);
            $isUnlocked = isset($_COOKIE[$cookieName]) && hash_equals($expectedSig, (string)$_COOKIE[$cookieName]);
            $unlockError = '';

            if (!$isUnlocked && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['_pd_passcode'])) {
                if (password_verify((string)$_POST['_pd_passcode'], $site['passcode_hash'])) {
                    setcookie($cookieName, $expectedSig, [
                        'expires' => time() + 86400 * 7,
                        'path' => '/',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                    $redir = $_SERVER['REQUEST_URI'] ?? url('s/' . $site['slug'] . '/');
                    header('Location: ' . $redir, true, 303);
                    exit;
                }
                $unlockError = 'Incorrect passcode. Please try again.';
            }

            if (!$isUnlocked) {
                http_response_code(401);
                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-cache, no-store, must-revalidate');
                $siteTitleEsc = htmlspecialchars($site['title'] ?: $site['slug']);
                $errHtml = $unlockError ? '<p style="color:#dc2626;font-size:13px;margin:0 0 12px;">' . htmlspecialchars($unlockError) . '</p>' : '';
                echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1.0\"><title>Protected Site — {$siteTitleEsc}</title><style>body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f4f7f5;color:#0b1411;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:16px;}form{background:#fff;border:1px solid #e1e8e4;border-radius:16px;padding:32px;max-width:380px;width:100%;box-shadow:0 12px 32px rgba(6,59,44,0.08);}h1{font-size:20px;margin:0 0 8px;}p{color:#56625c;font-size:14px;margin:0 0 18px;}input{width:100%;box-sizing:border-box;padding:11px 14px;border:1px solid #c6d3cc;border-radius:10px;font-size:14px;margin-bottom:12px;}button{width:100%;padding:11px 16px;background:#047857;color:#fff;border:0;border-radius:999px;font-weight:700;font-size:14px;cursor:pointer;}</style></head><body><form method=\"POST\"><h1>Protected Site</h1><p>Enter the passcode to view <strong>{$siteTitleEsc}</strong>.</p>{$errHtml}<input type=\"password\" name=\"_pd_passcode\" placeholder=\"Enter passcode\" required autofocus><button type=\"submit\">Unlock Site</button></form></body></html>";
                return;
            }
        }

        $siteDir = realpath(SITES_DIR . '/' . $slug);
        if (!$siteDir || !is_dir($siteDir)) {
            if (class_exists('R2Storage') && R2Storage::isConfigured()) {
                $targetDir = SITES_DIR . '/' . $slug;
                R2Storage::syncR2ToDirectory('sites/' . $slug, $targetDir);
                $siteDir = realpath($targetDir);
            }
        }
        if (!$siteDir || !is_dir($siteDir)) {
            http_response_code(404);
            echo "<h1>Site files missing</h1>";
            return;
        }

        // Auto-heal sites where files were nested inside a folder or contain OS junk
        if (!file_exists($siteDir . '/index.html') && !file_exists($siteDir . '/index.htm')) {
            SiteManager::normalizeExtractedSite($siteDir);
        }

        $trimmedSubpath = trim($subpath, '/');
        $lowerSubpath = strtolower($trimmedSubpath);

        // 0-seo. Auto-generated robots.txt & sitemap.xml if not provided in site files
        if ($lowerSubpath === 'robots.txt' && !file_exists($siteDir . '/robots.txt')) {
            header('Content-Type: text/plain; charset=utf-8');
            if (!empty($site['seo_noindex'])) {
                echo "User-agent: *\nDisallow: /\n";
            } else {
                echo "User-agent: *\nAllow: /\nSitemap: " . url('s/' . $site['slug'] . '/sitemap.xml') . "\n";
            }
            return;
        }
        if ($lowerSubpath === 'sitemap.xml' && !file_exists($siteDir . '/sitemap.xml')) {
            header('Content-Type: application/xml; charset=utf-8');
            $baseSiteUrl = rtrim(url('s/' . $site['slug']), '/');
            $urls = [];
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($siteDir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile()) continue;
                $fext = strtolower($f->getExtension());
                if ($fext !== 'html' && $fext !== 'htm') continue;
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($siteDir) + 1));
                if (str_starts_with($rel, '.') || strtolower($rel) === '404.html') continue;
                $clean = preg_replace('/(^|\/)index\.html?$/i', '$1', $rel);
                $clean = preg_replace('/\.html?$/i', '', $clean);
                $urls[] = $baseSiteUrl . '/' . ltrim($clean, '/');
            }
            echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
            foreach ($urls as $u) {
                echo "  <url><loc>" . htmlspecialchars($u, ENT_XML1) . "</loc></url>\n";
            }
            echo "</urlset>\n";
            return;
        }

        // 1. Security: Never serve _redirects or hidden files/folders (.snapshots, .env, .git, etc.) publicly
        $hasHiddenSegment = false;
        foreach (explode('/', $lowerSubpath) as $seg) {
            if (str_starts_with($seg, '.')) {
                $hasHiddenSegment = true;
                break;
            }
        }
        if ($lowerSubpath === '_redirects' || $hasHiddenSegment) {
            http_response_code(404);
            self::renderSite404($siteDir, $site);
            return;
        }

        // 2. Netlify-Style _redirects Check
        $redirectRules = RedirectManager::parse($siteDir);
        if (!empty($redirectRules)) {
            $currentReqPath = '/' . $trimmedSubpath;
            $matched = RedirectManager::match($redirectRules, $currentReqPath, $_GET);
            if ($matched) {
                $target = $matched['target'];
                $status = $matched['status'];
                if (preg_match('#^https?://#i', $target)) {
                    header('Location: ' . $target, true, $status);
                    exit;
                }
                $siteBaseUrl = url('s/' . $slug);
                $finalUrl = rtrim($siteBaseUrl, '/') . '/' . ltrim($target, '/');
                header('Location: ' . $finalUrl, true, $status);
                exit;
            }
        }

        // 3. Clean URL Handling (Strip .html from URLs with 301 Redirect, preserving query strings)
        if ($trimmedSubpath !== '') {
            $ext = strtolower(pathinfo($trimmedSubpath, PATHINFO_EXTENSION));
            if ($ext === 'html' || $ext === 'htm') {
                $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                if ($lowerSubpath === 'index.html' || $lowerSubpath === 'index.htm') {
                    header('Location: ' . url('s/' . $slug . '/') . $qs, true, 301);
                    exit;
                }
                // Do not redirect subfolder index files e.g. blog/index.html so relative assets resolve
                if (!str_ends_with($lowerSubpath, '/index.html') && !str_ends_with($lowerSubpath, '/index.htm')) {
                    $cleanSubpath = preg_replace('/\.(html|htm)$/i', '', $trimmedSubpath);
                    header('Location: ' . url('s/' . $slug . '/' . $cleanSubpath) . $qs, true, 301);
                    exit;
                }
            }
        }

        // 4. File Resolution Strategy
        $fileToServe = null;

        if ($trimmedSubpath === '') {
            $entry = $site['entry_file'] ?: 'index.html';
            $candidate = realpath($siteDir . '/' . $entry);
            if ($candidate && str_starts_with($candidate, $siteDir) && is_file($candidate)) {
                $fileToServe = $candidate;
            } elseif (file_exists($siteDir . '/index.html')) {
                $fileToServe = realpath($siteDir . '/index.html');
            } elseif (file_exists($siteDir . '/index.htm')) {
                $fileToServe = realpath($siteDir . '/index.htm');
            } else {
                $fileToServe = self::findFileCaseInsensitive($siteDir, $entry);
            }
        } else {
            // A. Direct file exists (e.g. style.css, script.js, image.png)
            $directCandidate = realpath($siteDir . '/' . $trimmedSubpath);
            if ($directCandidate && str_starts_with($directCandidate, $siteDir) && is_file($directCandidate)) {
                $fileToServe = $directCandidate;
            }
            // B. Clean URL resolution: path.html (e.g. /about -> about.html)
            elseif (file_exists($siteDir . '/' . $trimmedSubpath . '.html')) {
                $htmlCandidate = realpath($siteDir . '/' . $trimmedSubpath . '.html');
                if ($htmlCandidate && str_starts_with($htmlCandidate, $siteDir) && is_file($htmlCandidate)) {
                    $fileToServe = $htmlCandidate;
                }
            }
            // C. Folder index resolution: path/index.html (e.g. /blog -> blog/index.html)
            elseif (file_exists($siteDir . '/' . $trimmedSubpath . '/index.html')) {
                $folderCandidate = realpath($siteDir . '/' . $trimmedSubpath . '/index.html');
                if ($folderCandidate && str_starts_with($folderCandidate, $siteDir) && is_file($folderCandidate)) {
                    $fileToServe = $folderCandidate;
                }
            }
            // D. Relative to entry file directory (if entry file is in a subfolder e.g. dist/index.html)
            if (!$fileToServe && !empty($site['entry_file'])) {
                $entryDir = dirname($site['entry_file']);
                if ($entryDir !== '.' && $entryDir !== '') {
                    $subCandidate = realpath($siteDir . '/' . $entryDir . '/' . $trimmedSubpath);
                    if ($subCandidate && str_starts_with($subCandidate, $siteDir) && is_file($subCandidate)) {
                        $fileToServe = $subCandidate;
                    }
                }
            }
            // E. Case-insensitive lookup (vital for Linux / cPanel hosting)
            if (!$fileToServe) {
                $ciCandidate = self::findFileCaseInsensitive($siteDir, $trimmedSubpath);
                if ($ciCandidate) {
                    $fileToServe = $ciCandidate;
                }
            }
            // F. Common subfolder search (e.g. requested 'style.css' but file is in 'css/style.css' or 'assets/style.css')
            if (!$fileToServe && !str_contains($trimmedSubpath, '/')) {
                foreach (['css', 'assets', 'assets/css', 'js', 'assets/js', 'img', 'images', 'assets/img'] as $commonDir) {
                    $nested = realpath($siteDir . '/' . $commonDir . '/' . $trimmedSubpath);
                    if ($nested && str_starts_with($nested, $siteDir) && is_file($nested)) {
                        $fileToServe = $nested;
                        break;
                    }
                    $ciNested = self::findFileCaseInsensitive($siteDir, $commonDir . '/' . $trimmedSubpath);
                    if ($ciNested) {
                        $fileToServe = $ciNested;
                        break;
                    }
                }
            }

            // G. Common stylesheet and script name aliasing (e.g. style.css <-> styles.css, app.js <-> main.js)
            if (!$fileToServe && !str_contains($trimmedSubpath, '/')) {
                $subExt = strtolower(pathinfo($trimmedSubpath, PATHINFO_EXTENSION));
                $aliases = [];
                if ($subExt === 'css') {
                    $aliases = ['style.css', 'styles.css', 'main.css', 'app.css'];
                } elseif ($subExt === 'js') {
                    $aliases = ['script.js', 'scripts.js', 'main.js', 'app.js', 'bundle.js'];
                }
                foreach ($aliases as $alias) {
                    if (strtolower($alias) === strtolower($trimmedSubpath)) continue;
                    $candidate = realpath($siteDir . '/' . $alias);
                    if ($candidate && str_starts_with($candidate, $siteDir) && is_file($candidate)) {
                        $fileToServe = $candidate;
                        break;
                    }
                    $ciCandidate = self::findFileCaseInsensitive($siteDir, $alias);
                    if ($ciCandidate) {
                        $fileToServe = $ciCandidate;
                        break;
                    }
                    foreach (['css', 'assets', 'assets/css', 'js', 'assets/js'] as $sub) {
                        $subCandidate = realpath($siteDir . '/' . $sub . '/' . $alias);
                        if ($subCandidate && str_starts_with($subCandidate, $siteDir) && is_file($subCandidate)) {
                            $fileToServe = $subCandidate;
                            break 2;
                        }
                    }
                }
            }
        }

        // 5. Fallback: Render custom 404.html or default 404
        if (!$fileToServe) {
            http_response_code(404);
            self::renderSite404($siteDir, $site);
            return;
        }

        self::outputFile($fileToServe, $site);
    }

    /**
     * Case-insensitive file finder for Linux hosts
     */
    private static function findFileCaseInsensitive(string $dir, string $relative): ?string {
        $parts = explode('/', trim($relative, '/'));
        $current = $dir;
        foreach ($parts as $part) {
            if (!is_dir($current)) return null;
            $entries = scandir($current);
            $found = false;
            $lowerPart = strtolower($part);
            foreach ($entries as $e) {
                if (strtolower($e) === $lowerPart) {
                    $current .= '/' . $e;
                    $found = true;
                    break;
                }
            }
            if (!$found) return null;
        }
        $real = realpath($current);
        return ($real && str_starts_with($real, $dir) && is_file($real)) ? $real : null;
    }

    /**
     * Render site-specific custom 404.html or clean PageDock 404
     */
    private static function renderSite404(string $siteDir, array $site): void {
        $custom404 = realpath($siteDir . '/404.html');
        if ($custom404 && str_starts_with($custom404, $siteDir) && is_file($custom404)) {
            self::outputFile($custom404, $site, 404);
            return;
        }

        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>404 — Page Not Found</title>";
        echo "<style>body{background:#0d0f12;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;text-align:center;} .box{background:#15181e;border:1px solid #232730;padding:40px;border-radius:12px;max-width:440px;} h1{color:#C7F547;margin-bottom:8px;font-size:24px;} p{color:#8b949e;font-size:15px;line-height:1.5;} a{color:#C7F547;text-decoration:none;font-weight:600;}</style></head>";
        echo "<body><div class='box'><h1>404 — Page Not Found</h1><p>The page you are looking for does not exist on this site.</p><p style='margin-top:20px;'><a href='" . url('s/' . $site['slug']) . "'>&larr; Return to site home</a></p></div></body></html>";
    }

    /**
     * Output a file with proper MIME type, link hygiene, and PageDock badge
     */
    private static function outputFile(string $filePath, array $site, int $statusCode = 200): void {
        http_response_code($statusCode);

        $mimeTypes = [
            'html' => 'text/html; charset=utf-8',
            'htm'  => 'text/html; charset=utf-8',
            'css'  => 'text/css; charset=utf-8',
            'js'   => 'application/javascript; charset=utf-8',
            'json' => 'application/json',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
            'webp' => 'image/webp',
            'ico'  => 'image/x-icon',
            'ttf'  => 'font/ttf',
            'woff' => 'font/woff',
            'woff2'=> 'font/woff2',
            'txt'  => 'text/plain; charset=utf-8',
            'pdf'  => 'application/pdf',
        ];

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $contentType = $mimeTypes[$ext] ?? 'application/octet-stream';

        header('Content-Type: ' . $contentType);
        header('Cache-Control: public, max-age=3600');

        if ($ext === 'html' || $ext === 'htm') {
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('Pragma: no-cache');
            header('Expires: 0');

            $content = file_get_contents($filePath);

            // Layer 4 Grounding: ensure relative links (style.css, script.js, images/) resolve to the site directory
            // Use root-relative base (/s/{slug}/) to eliminate mixed-content blocking across HTTP/HTTPS and proxy boundaries
            $siteBase = '/s/' . $site['slug'] . '/';
            if (preg_match('/<base\b[^>]*>/i', $content)) {
                $content = preg_replace('/<base\b[^>]*>/i', "<base href=\"{$siteBase}\">", $content, 1);
            } else {
                if (stripos($content, '<head>') !== false) {
                    $content = str_ireplace('<head>', "<head>\n    <base href=\"{$siteBase}\">", $content);
                } elseif (stripos($content, '<head') !== false) {
                    $content = preg_replace('/(<head[^>]*>)/i', "$1\n    <base href=\"{$siteBase}\">", $content, 1);
                } else {
                    $content = "<base href=\"{$siteBase}\">\n" . $content;
                }
            }

            // Per-site SEO & Social Meta Injection
            $seoTags = '';
            if (!empty($site['seo_title'])) {
                $tEsc = htmlspecialchars($site['seo_title'], ENT_QUOTES);
                if (preg_match('/<title>.*?<\/title>/is', $content)) {
                    $content = preg_replace('/<title>.*?<\/title>/is', "<title>{$tEsc}</title>", $content, 1);
                } else {
                    $seoTags .= "<title>{$tEsc}</title>\n";
                }
                $seoTags .= "<meta property=\"og:title\" content=\"{$tEsc}\">\n";
            }
            if (!empty($site['seo_description'])) {
                $dEsc = htmlspecialchars($site['seo_description'], ENT_QUOTES);
                $seoTags .= "<meta name=\"description\" content=\"{$dEsc}\">\n<meta property=\"og:description\" content=\"{$dEsc}\">\n";
            }
            if (!empty($site['seo_og_image'])) {
                $ogEsc = htmlspecialchars($site['seo_og_image'], ENT_QUOTES);
                $seoTags .= "<meta property=\"og:image\" content=\"{$ogEsc}\">\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
            }
            if (!empty($site['seo_favicon'])) {
                $favEsc = htmlspecialchars($site['seo_favicon'], ENT_QUOTES);
                $seoTags .= "<link rel=\"icon\" href=\"{$favEsc}\">\n";
            }
            if (!empty($site['seo_noindex'])) {
                $seoTags .= "<meta name=\"robots\" content=\"noindex, nofollow\">\n";
            }
            if ($seoTags !== '') {
                if (stripos($content, '</head>') !== false) {
                    $content = str_ireplace('</head>', $seoTags . '</head>', $content);
                } else {
                    $content = $seoTags . $content;
                }
            }

            // Rewrite root-relative asset URLs (e.g. href="/style.css" or src="/script.js") to site-relative URLs
            $content = preg_replace_callback(
                '/\b(href|src)=(["\'])\/([^\/"\'][^"\']*)\2/i',
                function ($m) use ($siteBase) {
                    $attr = $m[1];
                    $quote = $m[2];
                    $relPath = $m[3];
                    if (str_starts_with($relPath, '__pd/') || 
                        str_starts_with($relPath, '__hh/') || 
                        str_starts_with($relPath, 'f/') || 
                        str_starts_with($relPath, 's/') || 
                        str_starts_with($relPath, 'api/')) {
                        return $m[0];
                    }
                    return "{$attr}={$quote}{$siteBase}{$relPath}{$quote}";
                },
                $content
            );

            // Critical CSS Delivery: If primary stylesheet exists on disk and is <= 256KB,
            // inline it directly into <head> so the page renders instantly with zero FOUC,
            // zero proxy/cookie drops, and zero mixed-content blocks across all browsers and proxies.
            $siteDir = realpath(SITES_DIR . '/' . $site['slug']);
            if ($siteDir && is_dir($siteDir)) {
                $primaryCssCandidates = ['styles.css', 'style.css', 'css/styles.css', 'css/style.css', 'assets/css/style.css', 'assets/style.css'];
                $foundCssContent = null;
                foreach ($primaryCssCandidates as $cssRel) {
                    $cssPath = realpath($siteDir . '/' . $cssRel);
                    if ($cssPath && str_starts_with($cssPath, $siteDir) && is_file($cssPath)) {
                        $cssSize = filesize($cssPath);
                        if ($cssSize > 0 && $cssSize <= 256 * 1024) {
                            $foundCssContent = file_get_contents($cssPath);
                            break;
                        }
                    }
                }
                if ($foundCssContent !== null) {
                    $inlineCssTag = "\n    <style id=\"pagedock-direct-css\">\n" . $foundCssContent . "\n    </style>\n";
                    if (stripos($content, '</head>') !== false) {
                        $content = str_ireplace('</head>', $inlineCssTag . '</head>', $content);
                    } else {
                        $content = $inlineCssTag . $content;
                    }
                }
            }

            // Outbound Link Hygiene: add rel="nofollow ugc" to external links on unverified sites
            $content = preg_replace_callback('/<a\s+([^>]*href=["\'](https?:\/\/[^"\']+)["\'][^>]*)>/i', function($matches) {
                $tag = $matches[0];
                $attrs = $matches[1];
                if (preg_match('/rel=["\']([^"\']*)["\']/i', $attrs, $relMatch)) {
                    $existingRel = $relMatch[1];
                    if (!str_contains($existingRel, 'nofollow')) {
                        $newRel = trim($existingRel . ' nofollow ugc');
                        return str_replace($relMatch[0], 'rel="' . $newRel . '"', $tag);
                    }
                    return $tag;
                }
                return '<a ' . $attrs . ' rel="nofollow ugc">';
            }, $content);

            // Injected Unobtrusive Form Script for /__pd/form (HTMLHost Master Spec Section 7)
            $formScript = '';
            if (stripos($content, '<form') !== false) {
                $formScript = '
                <!-- PageDock Zero-Backend Form Engine Injected Helper -->
                <script>
                (function(){
                    document.addEventListener("DOMContentLoaded", function(){
                        var allForms = document.querySelectorAll("form");
                        var forms = Array.prototype.filter.call(allForms, function(f){
                            if (f.hasAttribute("data-pd-ignore")) return false;
                            var rawAction = (f.getAttribute("action") || "").trim();
                            var isPd = rawAction.indexOf("/__pd/form") !== -1 || rawAction.indexOf("/__hh/form") !== -1 || rawAction.indexOf("/f/") !== -1 || rawAction.indexOf("/api/forms") !== -1 || f.hasAttribute("data-pd-form");
                            if (isPd) return true;
                            var method = (f.getAttribute("method") || "").trim().toLowerCase();
                            var role = (f.getAttribute("role") || "").trim().toLowerCase();
                            if (method === "get" || role === "search" || f.hasAttribute("onsubmit")) return false;
                            return rawAction === "" || rawAction === "#" || rawAction.charAt(0) === "#";
                        });
                        forms.forEach(function(f){
                            if (!f.querySelector("input[name=\"_pd_hp\"]")) {
                                var hp = document.createElement("div");
                                hp.setAttribute("aria-hidden", "true");
                                hp.style.cssText = "position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden";
                                hp.innerHTML = "<label>Leave this field empty <input type=\"text\" name=\"_pd_hp\" tabindex=\"-1\" autocomplete=\"off\"></label>";
                                f.appendChild(hp);
                            }
                            if (!f.querySelector("input[name=\"_pd_ts\"]")) {
                                var ts = document.createElement("input");
                                ts.type = "hidden";
                                ts.name = "_pd_ts";
                                ts.value = Math.floor(Date.now() / 1000);
                                f.appendChild(ts);
                            }
                            f.addEventListener("submit", function(e){
                                if (e.defaultPrevented) return;
                                e.preventDefault();
                                var btn = f.querySelector("[type=\"submit\"]");
                                if (btn) btn.disabled = true;
                                var msg = f.querySelector("[data-pd-form-msg]");
                                if (!msg) {
                                    msg = document.createElement("p");
                                    msg.setAttribute("data-pd-form-msg", "");
                                    msg.setAttribute("role", "status");
                                    msg.style.cssText = "margin-top:12px;font-size:14px;";
                                    f.appendChild(msg);
                                }
                                msg.removeAttribute("data-state");
                                msg.textContent = "Sending...";
                                var fd = new FormData(f);
                                var rawAction = (f.getAttribute("action") || "").trim();
                                var isPdEndpoint = rawAction.indexOf("/__pd/form") !== -1 || rawAction.indexOf("/__hh/form") !== -1 || rawAction.indexOf("/f/") !== -1 || rawAction.indexOf("/api/forms") !== -1;
                                var targetAction = isPdEndpoint ? rawAction : "' . url('__pd/form') . '";
                                fetch(targetAction, {
                                    method: "POST",
                                    headers: { "Accept": "application/json" },
                                    body: fd
                                })
                                .then(function(r){ return r.json(); })
                                .then(function(d){
                                    if (btn) btn.disabled = false;
                                    if (d.ok || d.success) {
                                        msg.setAttribute("data-state", "success");
                                        msg.textContent = d.message || "Thanks! Your message has been sent.";
                                        f.reset();
                                        if (d.redirect) {
                                            setTimeout(function(){ window.location.href = d.redirect; }, 600);
                                        }
                                    } else {
                                        msg.setAttribute("data-state", "error");
                                        msg.textContent = d.error || "Failed to send message.";
                                    }
                                })
                                .catch(function(){
                                    if (btn) btn.disabled = false;
                                    msg.setAttribute("data-state", "error");
                                    msg.textContent = "Network error. Please try again.";
                                });
                            });
                        });
                    });
                })();
                </script>
                ';
            }

            $commerceScript = '';
            if (stripos($content, 'data-pd-buy') !== false || stripos($content, 'data-pd-add') !== false || stripos($content, 'data-pd-cart') !== false || stripos($content, '__pd/order') !== false) {
                $storeSettings = Commerce::getSettings((int)$site['id'], false);
                $storeCurrency = htmlspecialchars($storeSettings['currency'] ?? 'NGN', ENT_QUOTES);
                $orderEndpoint = htmlspecialchars(url('__pd/order'), ENT_QUOTES);
                $slugEsc = htmlspecialchars((string)($site['slug'] ?? ''), ENT_QUOTES);
                $commerceScript = '
                <!-- PageDock Zero-Backend Commerce Helper -->
                <script>
                (function(){
                    var SLUG = "' . $slugEsc . '";
                    var CURRENCY = "' . $storeCurrency . '";
                    var ORDER_URL = "' . $orderEndpoint . '";
                    var KEY = "pd_cart_" + SLUG;
                    function loadCart(){ try { return JSON.parse(localStorage.getItem(KEY) || "[]"); } catch(e){ return []; } }
                    function saveCart(c){ try { localStorage.setItem(KEY, JSON.stringify(c)); } catch(e){} renderPill(); }
                    function addItem(item){
                        var c = loadCart();
                        var found = c.find(function(x){ return x.name === item.name && (x.sku || "") === (item.sku || ""); });
                        if (found) found.qty += (item.qty || 1); else c.push({ sku: item.sku || "", name: item.name, price: Number(item.price || 0), qty: item.qty || 1 });
                        saveCart(c);
                    }
                    var pill = null, modal = null;
                    function renderPill(){
                        var c = loadCart();
                        var count = c.reduce(function(s,x){ return s + x.qty; }, 0);
                        if (!pill) {
                            pill = document.createElement("button");
                            pill.type = "button";
                            pill.id = "pd-cart-pill";
                            pill.style.cssText = "position:fixed;bottom:20px;left:20px;z-index:99990;background:#047857;color:#fff;border:none;border-radius:999px;padding:10px 18px;font:600 14px/1 system-ui,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.22);cursor:pointer;display:none;";
                            pill.addEventListener("click", openCheckout);
                            document.body.appendChild(pill);
                        }
                        if (count > 0) {
                            var total = c.reduce(function(s,x){ return s + x.price * x.qty; }, 0);
                            pill.textContent = "Cart (" + count + ") \u00b7 " + CURRENCY + " " + total.toFixed(2);
                            pill.style.display = "inline-flex";
                        } else {
                            pill.style.display = "none";
                        }
                    }
                    function openCheckout(){
                        if (modal) modal.remove();
                        var c = loadCart();
                        if (!c.length) return;
                        var total = c.reduce(function(s,x){ return s + x.price * x.qty; }, 0);
                        modal = document.createElement("div");
                        modal.id = "pd-checkout-modal";
                        modal.style.cssText = "position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;padding:16px;font-family:system-ui,sans-serif;";
                        var itemsHtml = c.map(function(x){ return "<div style=\\"display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #eee;font-size:13px;\\"><span>" + x.qty + "x " + x.name.replace(/</g,"&lt;") + "</span><strong>" + CURRENCY + " " + (x.price * x.qty).toFixed(2) + "</strong></div>"; }).join("");
                        modal.innerHTML = "<div style=\\"background:#fff;color:#111;border-radius:14px;max-width:420px;width:100%;padding:22px;box-shadow:0 20px 50px rgba(0,0,0,.3);\\">"
                            + "<div style=\\"display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;\\"><h3 style=\\"margin:0;font-size:18px;\\">Checkout</h3><button type=\\"button\\" id=\\"pd-co-close\\" style=\\"border:none;background:none;font-size:20px;cursor:pointer;\\">&times;</button></div>"
                            + "<div style=\\"margin-bottom:14px;\\">" + itemsHtml + "<div style=\\"display:flex;justify-content:space-between;padding-top:8px;font-weight:700;\\"><span>Total</span><span>" + CURRENCY + " " + total.toFixed(2) + "</span></div></div>"
                            + "<form id=\\"pd-co-form\\" style=\\"display:grid;gap:8px;\\">"
                            + "<input name=\\"customer_name\\" placeholder=\\"Full Name\\" required style=\\"padding:10px;border:1px solid #d1d5db;border-radius:8px;\\">"
                            + "<input name=\\"customer_email\\" type=\\"email\\" placeholder=\\"Email Address\\" required style=\\"padding:10px;border:1px solid #d1d5db;border-radius:8px;\\">"
                            + "<input name=\\"customer_phone\\" placeholder=\\"Phone / WhatsApp\\" style=\\"padding:10px;border:1px solid #d1d5db;border-radius:8px;\\">"
                            + "<input name=\\"shipping_address\\" placeholder=\\"Delivery Address\\" style=\\"padding:10px;border:1px solid #d1d5db;border-radius:8px;\\">"
                            + "<button type=\\"submit\\" style=\\"margin-top:4px;padding:11px;border:none;border-radius:8px;background:#047857;color:#fff;font-weight:700;cursor:pointer;\\">Place Order</button>"
                            + "<div id=\\"pd-co-msg\\" style=\\"font-size:13px;margin-top:4px;\\"></div>"
                            + "</form></div>";
                        document.body.appendChild(modal);
                        modal.querySelector("#pd-co-close").onclick = function(){ modal.remove(); };
                        modal.querySelector("#pd-co-form").onsubmit = function(e){
                            e.preventDefault();
                            var f = e.target, msg = modal.querySelector("#pd-co-msg");
                            msg.textContent = "Placing order...";
                            var cartItems = loadCart();
                            var custEmail = (f.customer_email.value || "").trim();
                            var custName = (f.customer_name.value || "").trim();
                            fetch(ORDER_URL, {
                                method: "POST",
                                headers: { "Content-Type": "application/json", "Accept": "application/json" },
                                body: JSON.stringify({
                                    _site: SLUG,
                                    customer_name: custName,
                                    customer_email: custEmail,
                                    customer_phone: (f.customer_phone.value || "").trim(),
                                    shipping_address: (f.shipping_address.value || "").trim(),
                                    items: cartItems
                                })
                            }).then(function(r){ return r.json(); }).then(function(d){
                                    if (d.ok || d.success) {
                                        saveCart([]);
                                        msg.style.color = "#047857";
                                        if (d.paystack_public_key && custEmail) {
                                            msg.textContent = "Order " + d.order_code + " created. Opening Paystack...";
                                            var openPaystack = function(){
                                                var handler = window.PaystackPop.setup({
                                                    key: d.paystack_public_key,
                                                    email: custEmail,
                                                    amount: d.total_cents,
                                                    currency: d.currency || "NGN",
                                                    ref: d.order_code,
                                                    callback: function(){
                                                        msg.textContent = "Payment complete! Order " + d.order_code;
                                                        setTimeout(function(){ if (modal) modal.remove(); }, 2000);
                                                    },
                                                    onClose: function(){
                                                        msg.textContent = "Order " + d.order_code + " saved (payment pending).";
                                                    }
                                                });
                                                handler.openIframe();
                                            };
                                            if (window.PaystackPop) { openPaystack(); }
                                            else {
                                                var ps = document.createElement("script");
                                                ps.src = "https://js.paystack.co/v1/inline.js";
                                                ps.onload = openPaystack;
                                                ps.onerror = function(){ msg.textContent = "Order " + d.order_code + " saved (could not load Paystack)."; };
                                                document.head.appendChild(ps);
                                            }
                                        } else if (d.whatsapp_number) {
                                            var waNum = String(d.whatsapp_number).replace(/[^0-9]/g, "");
                                            var summary = cartItems.map(function(it){ return it.qty + "x " + it.name; }).join(", ");
                                            var waText = "Hi! I just placed order *" + d.order_code + "* (" + d.currency + " " + (d.total_cents/100).toFixed(2) + ") for: " + summary + ". Name: " + custName;
                                            var waUrl = "https://wa.me/" + waNum + "?text=" + encodeURIComponent(waText);
                                            msg.innerHTML = "";
                                            var txt = document.createTextNode("Order " + d.order_code + " saved! ");
                                            var lnk = document.createElement("a");
                                            lnk.href = waUrl;
                                            lnk.target = "_blank";
                                            lnk.rel = "noopener";
                                            lnk.textContent = "Complete on WhatsApp \u2192";
                                            lnk.style.cssText = "color:#047857;font-weight:700;text-decoration:underline;";
                                            msg.appendChild(txt);
                                            msg.appendChild(lnk);
                                            window.open(waUrl, "_blank", "noopener");
                                        } else {
                                            msg.textContent = d.message || ("Order " + d.order_code + " placed!");
                                            setTimeout(function(){ if (modal) modal.remove(); }, 1800);
                                        }
                                    } else {
                                        msg.style.color = "#dc2626";
                                        msg.textContent = d.error || "Order failed.";
                                    }
                                }).catch(function(){ msg.style.color = "#dc2626"; msg.textContent = "Network error."; });
                        };
                    }
                    document.addEventListener("DOMContentLoaded", function(){
                        renderPill();
                        document.querySelectorAll("[data-pd-buy], [data-pd-add]").forEach(function(btn){
                            btn.addEventListener("click", function(e){
                                e.preventDefault();
                                addItem({
                                    sku: btn.getAttribute("data-pd-sku") || "",
                                    name: btn.getAttribute("data-pd-name") || "Product",
                                    price: btn.getAttribute("data-pd-price") || 0,
                                    qty: Number(btn.getAttribute("data-pd-qty") || 1)
                                });
                                if (btn.hasAttribute("data-pd-buy")) openCheckout();
                            });
                        });
                    });
                })();
                </script>';
            }

            // Floating PageDock badge (unless hidden by owner)
            $badge = '';
            if (empty($site['hide_badge'])) {
                $badge = '
                <!-- PageDock Badge -->
                <div id="pagedock-badge" style="position:fixed;bottom:max(12px,env(safe-area-inset-bottom,12px));right:max(12px,env(safe-area-inset-right,12px));z-index:999999;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;font-size:11px;box-shadow:0 4px 14px rgba(0,0,0,0.3);touch-action:manipulation;">
                    <a href="' . url() . '" target="_blank" style="display:flex;align-items:center;gap:6px;background:rgba(20,20,22,0.92);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);color:#ededed;padding:5px 9px;border-radius:6px;border:1px solid #2a2a2e;text-decoration:none;font-weight:500;">
                        <span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:#C7F547;"></span>
                        <span>Hosted on <strong>PageDock</strong></span>
                    </a>
                </div>
                ';
            }

            // Privacy-Preserving Cookieless Analytics Edge Beacon (HTMLHost Master Spec Section 8)
            $analyticsBeacon = '
            <!-- PageDock Cookieless Analytics Edge Beacon -->
            <script>
            (function(){
                try {
                    var p = {
                        _site: ' . json_encode($site['slug']) . ',
                        path: window.location.pathname,
                        referrer: document.referrer || ""
                    };
                    var u = ' . json_encode(url('__pd/v'), JSON_UNESCAPED_SLASHES) . ';
                    var payload = JSON.stringify(p);
                    if (navigator.sendBeacon) {
                        navigator.sendBeacon(u, new Blob([payload], { type: "application/json" }));
                    } else if (window.fetch) {
                        fetch(u, { method: "POST", headers: { "Content-Type": "application/json" }, body: payload, keepalive: true }).catch(function(){});
                    }
                } catch(e){}
            })();
            </script>
            ';

            $consentScript = '';
            if (!empty($site['cookie_consent'])) {
                $consentScript = '
                <!-- PageDock Cookie Consent Banner -->
                <script>
                (function(){
                    function activateConsentedScripts(){
                        document.querySelectorAll("script[type=\"text/plain\"][data-pd-consent]").forEach(function(s){
                            var n = document.createElement("script");
                            if (s.src) n.src = s.src; else n.textContent = s.textContent;
                            document.head.appendChild(n);
                            s.remove();
                        });
                    }
                    try {
                        var st = localStorage.getItem("pd_consent_" + ' . json_encode($site['slug']) . ');
                        if (st === "accepted") { activateConsentedScripts(); return; }
                        if (st === "declined") { return; }
                    } catch(e){}
                    document.addEventListener("DOMContentLoaded", function(){
                        var b = document.createElement("div");
                        b.id = "pd-cookie-banner";
                        b.style.cssText = "position:fixed;bottom:16px;left:16px;z-index:999998;background:#fff;color:#0b1411;border:1px solid #e1e8e4;border-radius:14px;padding:14px 16px;max-width:340px;box-shadow:0 12px 32px rgba(0,0,0,0.14);font-family:sans-serif;font-size:13px;";
                        b.innerHTML = "<p style=\"margin:0 0 10px;line-height:1.4;\">This site uses cookies for analytics and essential features.</p><div style=\"display:flex;gap:8px;\"><button type=\"button\" id=\"pd-cc-acc\" style=\"background:#047857;color:#fff;border:0;border-radius:999px;padding:6px 14px;font-weight:700;cursor:pointer;font-size:12px;\">Accept</button><button type=\"button\" id=\"pd-cc-dec\" style=\"background:#f4f7f5;color:#0b1411;border:1px solid #e1e8e4;border-radius:999px;padding:6px 14px;font-weight:600;cursor:pointer;font-size:12px;\">Decline</button></div>";
                        document.body.appendChild(b);
                        document.getElementById("pd-cc-acc").onclick = function(){ try{ localStorage.setItem("pd_consent_" + ' . json_encode($site['slug']) . ', "accepted"); }catch(e){} activateConsentedScripts(); b.remove(); };
                        document.getElementById("pd-cc-dec").onclick = function(){ try{ localStorage.setItem("pd_consent_" + ' . json_encode($site['slug']) . ', "declined"); }catch(e){} b.remove(); };
                    });
                })();
                </script>';
            }

            if (class_exists('SecretsManager')) {
                $content = SecretsManager::injectPublicKeys((int)$site['id'], $content);
            }

            $injectedPayload = $formScript . $commerceScript . $consentScript . $badge . $analyticsBeacon;

            if (stripos($content, '</body>') !== false) {
                $content = str_ireplace('</body>', $injectedPayload . '</body>', $content);
            } else {
                $content .= $injectedPayload;
            }

            echo $content;
            return;
        }

        readfile($filePath);
    }

    private static function renderOpenApiSpec(): void {
        OAuthServer::sendCorsHeaders();
        $base = rtrim(url(), '/');
        json_response([
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'PageDock API',
                'version' => APP_VERSION,
                'description' => 'Deploy static HTML sites, edit files, inspect versions, roll back, and read analytics/form leads on PageDock.',
            ],
            'servers' => [['url' => $base]],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                    ],
                ],
            ],
            'security' => [['bearerAuth' => []]],
            'paths' => [
                '/api/sites' => [
                    'get' => [
                        'operationId' => 'listSites',
                        'summary' => 'List all websites belonging to the authenticated account',
                        'responses' => ['200' => ['description' => 'List of sites']],
                    ],
                ],
                '/api/sites/{slug}' => [
                    'get' => [
                        'operationId' => 'getSite',
                        'summary' => 'Get metadata and file list for a site',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'responses' => ['200' => ['description' => 'Site details']],
                    ],
                ],
                '/api/deploy' => [
                    'post' => [
                        'operationId' => 'deployHtmlSite',
                        'summary' => 'Publish a new HTML site or update an existing site by slug',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['html'],
                                        'properties' => [
                                            'html' => ['type' => 'string', 'description' => 'Complete HTML document'],
                                            'title' => ['type' => 'string'],
                                            'slug' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['200' => ['description' => 'Published or updated site metadata']],
                    ],
                ],
                '/api/editor/{slug}' => [
                    'post' => [
                        'operationId' => 'updateSiteFiles',
                        'summary' => 'Update HTML or multiple files in an existing site',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'html' => ['type' => 'string'],
                                            'file' => ['type' => 'string'],
                                            'files' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                                            'summary' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['200' => ['description' => 'Updated files']],
                    ],
                ],
                '/api/sites/{slug}/files' => [
                    'get' => [
                        'operationId' => 'listSiteFiles',
                        'summary' => 'List all files inside a site',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'responses' => ['200' => ['description' => 'File paths array']],
                    ],
                ],
                '/api/sites/{slug}/file' => [
                    'get' => [
                        'operationId' => 'getSiteFile',
                        'summary' => 'Read a specific file from a site',
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                            ['name' => 'path', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'default' => 'index.html']],
                        ],
                        'responses' => ['200' => ['description' => 'File contents']],
                    ],
                ],
                '/api/sites/{slug}/versions' => [
                    'get' => [
                        'operationId' => 'listSiteVersions',
                        'summary' => 'List deployment version snapshots',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'responses' => ['200' => ['description' => 'Version snapshots']],
                    ],
                ],
                '/api/sites/{slug}/rollback' => [
                    'post' => [
                        'operationId' => 'rollbackSiteVersion',
                        'summary' => 'Rollback a site to a previous version snapshot',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'requestBody' => [
                            'required' => false,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => ['version' => ['type' => 'integer']],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['200' => ['description' => 'Rollback result']],
                    ],
                ],
                '/api/sites/{slug}/analytics' => [
                    'get' => [
                        'operationId' => 'getSiteAnalytics',
                        'summary' => 'Get visitor analytics for a site',
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                            ['name' => 'days', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'default' => 30]],
                        ],
                        'responses' => ['200' => ['description' => 'Analytics metrics']],
                    ],
                ],
                '/api/sites/{slug}/forms' => [
                    'get' => [
                        'operationId' => 'listFormSubmissions',
                        'summary' => 'List captured form submissions for a site',
                        'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                        'responses' => ['200' => ['description' => 'Form submissions']],
                    ],
                ],
            ],
        ]);
    }
}
