<?php

class Database {
    private static ?PDO $instance = null;

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $driver = defined('DB_DRIVER') ? strtolower(DB_DRIVER) : 'sqlite';

            if ($driver === 'mysql') {
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                self::initMysqlSchema();
            } else {
                $dir = dirname(DB_PATH);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }

                // Re-hydrate SQLite database from Cloudflare R2 if local database file is missing
                if (!file_exists(DB_PATH) && class_exists('R2Storage') && R2Storage::isConfigured()) {
                    $r2Db = R2Storage::getObject('db/pagedock.sqlite');
                    if ($r2Db !== null && strlen($r2Db) > 0) {
                        file_put_contents(DB_PATH, $r2Db);
                    }
                }

                self::$instance = new PDO('sqlite:' . DB_PATH);
                self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$instance->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                
                // Enable foreign keys & WAL mode for high performance
                self::$instance->exec('PRAGMA foreign_keys = ON;');
                self::$instance->exec('PRAGMA journal_mode = WAL;');
                self::$instance->exec('PRAGMA busy_timeout = 5000;');

                self::initSqliteSchema();
            }
        }

        return self::$instance;
    }

    private static function initSqliteSchema(): void {
        $sql = "
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            name TEXT,
            plan TEXT DEFAULT 'free',
            role TEXT DEFAULT 'user',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            claim_token TEXT NOT NULL,
            slug TEXT UNIQUE NOT NULL,
            title TEXT,
            entry_file TEXT DEFAULT 'index.html',
            file_count INTEGER DEFAULT 1,
            total_size_bytes INTEGER DEFAULT 0,
            expires_at DATETIME NULL,
            views_count INTEGER DEFAULT 0,
            current_version INTEGER DEFAULT 1,
            is_suspended INTEGER DEFAULT 0,
            webhook_url TEXT DEFAULT NULL,
            webhook_format TEXT DEFAULT 'generic',
            passcode_hash TEXT DEFAULT NULL,
            seo_title TEXT DEFAULT NULL,
            seo_description TEXT DEFAULT NULL,
            seo_og_image TEXT DEFAULT NULL,
            seo_favicon TEXT DEFAULT NULL,
            seo_noindex INTEGER DEFAULT 0,
            is_published INTEGER DEFAULT 1,
            cookie_consent INTEGER DEFAULT 0,
            hide_badge INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        );

        CREATE INDEX IF NOT EXISTS idx_sites_slug ON sites(slug);
        CREATE INDEX IF NOT EXISTS idx_sites_user ON sites(user_id);
        CREATE INDEX IF NOT EXISTS idx_sites_token ON sites(claim_token);

        CREATE TABLE IF NOT EXISTS site_versions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            version_number INTEGER NOT NULL,
            file_count INTEGER DEFAULT 1,
            total_size_bytes INTEGER DEFAULT 0,
            summary TEXT DEFAULT 'Published deployment',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_versions_site ON site_versions(site_id, version_number);

        CREATE TABLE IF NOT EXISTS form_submissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            form_name TEXT DEFAULT 'Contact',
            is_spam INTEGER DEFAULT 0,
            data_json TEXT NOT NULL,
            ip_address TEXT,
            user_agent TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_forms_site ON form_submissions(site_id);

        CREATE TABLE IF NOT EXISTS analytics_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            path TEXT DEFAULT '/',
            visitor_hash TEXT NOT NULL,
            referrer TEXT,
            referrer_host TEXT,
            device_type TEXT DEFAULT 'desktop',
            country_code TEXT DEFAULT 'XX',
            is_unique INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_analytics_site_created ON analytics_events(site_id, created_at);
        CREATE INDEX IF NOT EXISTS idx_analytics_visitor_date ON analytics_events(site_id, visitor_hash, created_at);

        CREATE TABLE IF NOT EXISTS api_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            name TEXT NOT NULL DEFAULT 'API Token',
            token_hash TEXT UNIQUE NOT NULL,
            token_prefix TEXT NOT NULL,
            refresh_token_hash TEXT UNIQUE DEFAULT NULL,
            scopes TEXT DEFAULT 'mcp sites:read sites:write',
            expires_at DATETIME NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_api_tokens_hash ON api_tokens(token_hash);
        CREATE INDEX IF NOT EXISTS idx_api_tokens_user ON api_tokens(user_id);

        CREATE TABLE IF NOT EXISTS oauth_clients (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id TEXT UNIQUE NOT NULL,
            client_secret_hash TEXT DEFAULT NULL,
            client_name TEXT NOT NULL DEFAULT 'MCP Client',
            redirect_uris_json TEXT NOT NULL,
            grant_types TEXT DEFAULT 'authorization_code refresh_token',
            token_endpoint_auth_method TEXT DEFAULT 'none',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS oauth_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code_hash TEXT UNIQUE NOT NULL,
            client_id TEXT NOT NULL,
            user_id INTEGER NOT NULL,
            redirect_uri TEXT NOT NULL,
            scope TEXT DEFAULT 'mcp sites:read sites:write',
            code_challenge TEXT NOT NULL,
            code_challenge_method TEXT DEFAULT 'S256',
            resource TEXT DEFAULT NULL,
            expires_at DATETIME NOT NULL,
            used INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS store_settings (
            site_id INTEGER PRIMARY KEY,
            currency TEXT DEFAULT 'NGN',
            whatsapp_number TEXT DEFAULT '',
            paystack_public_key TEXT DEFAULT '',
            paystack_secret_key TEXT DEFAULT '',
            stripe_publishable_key TEXT DEFAULT '',
            stripe_secret_key TEXT DEFAULT '',
            notify_webhook_url TEXT DEFAULT '',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            sku TEXT NOT NULL,
            name TEXT NOT NULL,
            price_cents INTEGER NOT NULL DEFAULT 0,
            stock INTEGER DEFAULT -1,
            active INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_id, sku),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_products_site ON products(site_id);

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            order_code TEXT UNIQUE NOT NULL,
            customer_name TEXT NOT NULL,
            customer_email TEXT DEFAULT '',
            customer_phone TEXT DEFAULT '',
            shipping_address TEXT DEFAULT '',
            items_json TEXT NOT NULL,
            total_cents INTEGER NOT NULL DEFAULT 0,
            currency TEXT DEFAULT 'NGN',
            payment_provider TEXT DEFAULT 'manual',
            payment_ref TEXT DEFAULT NULL,
            payment_status TEXT DEFAULT 'pending',
            fulfillment_status TEXT DEFAULT 'unfulfilled',
            ip_address TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_orders_site ON orders(site_id, created_at);
        CREATE INDEX IF NOT EXISTS idx_orders_code ON orders(order_code);

        CREATE TABLE IF NOT EXISTS site_domains (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            domain TEXT UNIQUE NOT NULL,
            verification_token TEXT NOT NULL,
            status TEXT DEFAULT 'pending',
            verified_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_site_domains_site ON site_domains(site_id);
        CREATE INDEX IF NOT EXISTS idx_site_domains_domain ON site_domains(domain);

        CREATE TABLE IF NOT EXISTS site_data_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            collection TEXT NOT NULL,
            data_json TEXT NOT NULL,
            ip_address TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_site_data_lookup ON site_data_records(site_id, collection, created_at);

        CREATE TABLE IF NOT EXISTS site_data_collections (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            collection_name TEXT NOT NULL,
            fields_json TEXT NOT NULL DEFAULT '[]',
            read_rule TEXT NOT NULL DEFAULT 'private',
            add_rule TEXT NOT NULL DEFAULT 'public',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_id, collection_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS site_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            key_name TEXT NOT NULL,
            key_value TEXT NOT NULL,
            is_secret INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_id, key_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS site_secure_calls (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            call_name TEXT NOT NULL,
            target_url TEXT NOT NULL,
            method TEXT DEFAULT 'POST',
            headers_json TEXT DEFAULT '{}',
            body_template TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_id, call_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS media_files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            filename TEXT NOT NULL,
            original_name TEXT NOT NULL,
            mime_type TEXT NOT NULL,
            size_bytes INTEGER NOT NULL DEFAULT 0,
            storage_path TEXT NOT NULL,
            url_path TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_media_user ON media_files(user_id, created_at);

        CREATE TABLE IF NOT EXISTS site_collaborators (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            email TEXT NOT NULL,
            user_id INTEGER DEFAULT NULL,
            role TEXT DEFAULT 'editor',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_id, email),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_collab_site ON site_collaborators(site_id);
        CREATE INDEX IF NOT EXISTS idx_collab_email ON site_collaborators(email);

        CREATE TABLE IF NOT EXISTS clipboard_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            title TEXT DEFAULT 'Untitled Snippet',
            content TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_clipboard_user ON clipboard_items(user_id, created_at);

        CREATE TABLE IF NOT EXISTS site_collections (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            slug TEXT UNIQUE NOT NULL,
            title TEXT NOT NULL,
            description TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS collection_sites (
            collection_id INTEGER NOT NULL,
            site_id INTEGER NOT NULL,
            sort_order INTEGER DEFAULT 0,
            PRIMARY KEY (collection_id, site_id),
            FOREIGN KEY (collection_id) REFERENCES site_collections(id) ON DELETE CASCADE,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS file_transfers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            code TEXT UNIQUE NOT NULL,
            original_name TEXT NOT NULL,
            mime_type TEXT NOT NULL,
            size_bytes INTEGER NOT NULL DEFAULT 0,
            storage_path TEXT NOT NULL,
            downloads INTEGER DEFAULT 0,
            expires_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX IF NOT EXISTS idx_transfers_code ON file_transfers(code);
        ";

        self::$instance->exec($sql);

        // Run migrations for existing SQLite databases before indexing added columns
        self::runSqliteMigrations();

        self::$instance->exec("CREATE INDEX IF NOT EXISTS idx_forms_spam ON form_submissions(is_spam);");
    }

    private static function runSqliteMigrations(): void {
        $cols = self::$instance->query("PRAGMA table_info(form_submissions)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('form_name', $cols)) {
            self::$instance->exec("ALTER TABLE form_submissions ADD COLUMN form_name TEXT DEFAULT 'Contact'");
        }
        if (!in_array('is_spam', $cols)) {
            self::$instance->exec("ALTER TABLE form_submissions ADD COLUMN is_spam INTEGER DEFAULT 0");
        }
        if (!in_array('user_agent', $cols)) {
            self::$instance->exec("ALTER TABLE form_submissions ADD COLUMN user_agent TEXT DEFAULT NULL");
        }

        $storeCols = self::$instance->query("PRAGMA table_info(store_settings)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!empty($storeCols) && !in_array('notify_webhook_url', $storeCols)) {
            self::$instance->exec("ALTER TABLE store_settings ADD COLUMN notify_webhook_url TEXT DEFAULT ''");
        }

        $siteCols = self::$instance->query("PRAGMA table_info(sites)")->fetchAll(PDO::FETCH_COLUMN, 1);
        $siteMigrations = [
            'passcode_hash' => 'TEXT DEFAULT NULL',
            'seo_title' => 'TEXT DEFAULT NULL',
            'seo_description' => 'TEXT DEFAULT NULL',
            'seo_og_image' => 'TEXT DEFAULT NULL',
            'seo_favicon' => 'TEXT DEFAULT NULL',
            'seo_noindex' => 'INTEGER DEFAULT 0',
            'is_published' => 'INTEGER DEFAULT 1',
            'cookie_consent' => 'INTEGER DEFAULT 0',
            'hide_badge' => 'INTEGER DEFAULT 0',
        ];
        foreach ($siteMigrations as $col => $def) {
            if (!in_array($col, $siteCols)) {
                self::$instance->exec("ALTER TABLE sites ADD COLUMN {$col} {$def}");
            }
        }

        // Ensure analytics_events table exists
        self::$instance->exec("
            CREATE TABLE IF NOT EXISTS analytics_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                path TEXT DEFAULT '/',
                visitor_hash TEXT NOT NULL,
                referrer TEXT,
                referrer_host TEXT,
                device_type TEXT DEFAULT 'desktop',
                country_code TEXT DEFAULT 'XX',
                is_unique INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_analytics_site_created ON analytics_events(site_id, created_at);
            CREATE INDEX IF NOT EXISTS idx_analytics_visitor_date ON analytics_events(site_id, visitor_hash, created_at);
        ");

        // Ensure site_versions table and current_version column exist
        $siteCols = self::$instance->query("PRAGMA table_info(sites)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('current_version', $siteCols)) {
            self::$instance->exec("ALTER TABLE sites ADD COLUMN current_version INTEGER DEFAULT 1");
        }
        if (!in_array('is_suspended', $siteCols)) {
            self::$instance->exec("ALTER TABLE sites ADD COLUMN is_suspended INTEGER DEFAULT 0");
        }
        if (!in_array('webhook_url', $siteCols)) {
            self::$instance->exec("ALTER TABLE sites ADD COLUMN webhook_url TEXT DEFAULT NULL");
        }
        if (!in_array('webhook_format', $siteCols)) {
            self::$instance->exec("ALTER TABLE sites ADD COLUMN webhook_format TEXT DEFAULT 'generic'");
        }

        // Ensure user role column exists
        $userCols = self::$instance->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('role', $userCols)) {
            self::$instance->exec("ALTER TABLE users ADD COLUMN role TEXT DEFAULT 'user'");
        }

        // Promote configured admin user if configured
        if (defined('ADMIN_EMAIL') && ADMIN_EMAIL !== '') {
            $updAdmin = self::$instance->prepare("UPDATE users SET role = 'admin' WHERE LOWER(email) = LOWER(?)");
            $updAdmin->execute([ADMIN_EMAIL]);
        }

        if (!in_array('spam_reason', $cols)) {
            self::$instance->exec("ALTER TABLE form_submissions ADD COLUMN spam_reason TEXT DEFAULT NULL");
        }

        self::$instance->exec("
            CREATE TABLE IF NOT EXISTS site_versions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                version_number INTEGER NOT NULL,
                file_count INTEGER DEFAULT 1,
                total_size_bytes INTEGER DEFAULT 0,
                summary TEXT DEFAULT 'Published deployment',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_versions_site ON site_versions(site_id, version_number);
        ");

        self::$instance->exec("
            CREATE TABLE IF NOT EXISTS api_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                name TEXT NOT NULL DEFAULT 'API Token',
                token_hash TEXT UNIQUE NOT NULL,
                token_prefix TEXT NOT NULL,
                refresh_token_hash TEXT UNIQUE DEFAULT NULL,
                scopes TEXT DEFAULT 'mcp sites:read sites:write',
                expires_at DATETIME NULL,
                last_used_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
            CREATE INDEX IF NOT EXISTS idx_api_tokens_hash ON api_tokens(token_hash);
            CREATE INDEX IF NOT EXISTS idx_api_tokens_user ON api_tokens(user_id);

            CREATE TABLE IF NOT EXISTS oauth_clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id TEXT UNIQUE NOT NULL,
                client_secret_hash TEXT DEFAULT NULL,
                client_name TEXT NOT NULL DEFAULT 'MCP Client',
                redirect_uris_json TEXT NOT NULL,
                grant_types TEXT DEFAULT 'authorization_code refresh_token',
                token_endpoint_auth_method TEXT DEFAULT 'none',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS oauth_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code_hash TEXT UNIQUE NOT NULL,
                client_id TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                redirect_uri TEXT NOT NULL,
                scope TEXT DEFAULT 'mcp sites:read sites:write',
                code_challenge TEXT NOT NULL,
                code_challenge_method TEXT DEFAULT 'S256',
                resource TEXT DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                used INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
        ");
    }

    private static function initMysqlSchema(): void {
        $sql = "
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            name VARCHAR(255),
            plan VARCHAR(50) DEFAULT 'free',
            role VARCHAR(50) DEFAULT 'user',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS sites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            claim_token VARCHAR(255) NOT NULL,
            slug VARCHAR(255) UNIQUE NOT NULL,
            title VARCHAR(255),
            entry_file VARCHAR(255) DEFAULT 'index.html',
            file_count INT DEFAULT 1,
            total_size_bytes BIGINT DEFAULT 0,
            expires_at DATETIME NULL,
            views_count INT DEFAULT 0,
            current_version INT DEFAULT 1,
            is_suspended TINYINT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sites_slug (slug),
            INDEX idx_sites_user (user_id),
            INDEX idx_sites_token (claim_token),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS form_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            form_name VARCHAR(255) DEFAULT 'Contact',
            is_spam TINYINT DEFAULT 0,
            data_json MEDIUMTEXT NOT NULL,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_forms_site (site_id),
            INDEX idx_forms_spam (is_spam),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_versions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            version_number INT NOT NULL,
            file_count INT DEFAULT 1,
            total_size_bytes BIGINT DEFAULT 0,
            summary VARCHAR(255) DEFAULT 'Published deployment',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_versions_site (site_id, version_number),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS analytics_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            path VARCHAR(255) DEFAULT '/',
            visitor_hash VARCHAR(64) NOT NULL,
            referrer VARCHAR(500),
            referrer_host VARCHAR(255),
            device_type VARCHAR(20) DEFAULT 'desktop',
            country_code VARCHAR(4) DEFAULT 'XX',
            is_unique TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_analytics_site_created (site_id, created_at),
            INDEX idx_analytics_visitor_date (site_id, visitor_hash, created_at),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(255) NOT NULL DEFAULT 'API Token',
            token_hash VARCHAR(64) UNIQUE NOT NULL,
            token_prefix VARCHAR(32) NOT NULL,
            refresh_token_hash VARCHAR(64) UNIQUE DEFAULT NULL,
            scopes VARCHAR(255) DEFAULT 'mcp sites:read sites:write',
            expires_at DATETIME NULL,
            last_used_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_api_tokens_hash (token_hash),
            INDEX idx_api_tokens_user (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS oauth_clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id VARCHAR(128) UNIQUE NOT NULL,
            client_secret_hash VARCHAR(64) DEFAULT NULL,
            client_name VARCHAR(255) NOT NULL DEFAULT 'MCP Client',
            redirect_uris_json TEXT NOT NULL,
            grant_types VARCHAR(255) DEFAULT 'authorization_code refresh_token',
            token_endpoint_auth_method VARCHAR(64) DEFAULT 'none',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS oauth_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code_hash VARCHAR(64) UNIQUE NOT NULL,
            client_id VARCHAR(128) NOT NULL,
            user_id INT NOT NULL,
            redirect_uri VARCHAR(1000) NOT NULL,
            scope VARCHAR(255) DEFAULT 'mcp sites:read sites:write',
            code_challenge VARCHAR(255) NOT NULL,
            code_challenge_method VARCHAR(16) DEFAULT 'S256',
            resource VARCHAR(500) DEFAULT NULL,
            expires_at DATETIME NOT NULL,
            used TINYINT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_oauth_codes_hash (code_hash),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS store_settings (
            site_id INT PRIMARY KEY,
            currency VARCHAR(10) DEFAULT 'NGN',
            whatsapp_number VARCHAR(32) DEFAULT '',
            paystack_public_key VARCHAR(255) DEFAULT '',
            paystack_secret_key VARCHAR(255) DEFAULT '',
            stripe_publishable_key VARCHAR(255) DEFAULT '',
            stripe_secret_key VARCHAR(255) DEFAULT '',
            notify_webhook_url VARCHAR(512) DEFAULT '',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            sku VARCHAR(128) NOT NULL,
            name VARCHAR(255) NOT NULL,
            price_cents BIGINT NOT NULL DEFAULT 0,
            stock INT DEFAULT -1,
            active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_site_sku (site_id, sku),
            INDEX idx_products_site (site_id),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            order_code VARCHAR(32) UNIQUE NOT NULL,
            customer_name VARCHAR(255) NOT NULL,
            customer_email VARCHAR(255) DEFAULT '',
            customer_phone VARCHAR(64) DEFAULT '',
            shipping_address TEXT,
            items_json MEDIUMTEXT NOT NULL,
            total_cents BIGINT NOT NULL DEFAULT 0,
            currency VARCHAR(10) DEFAULT 'NGN',
            payment_provider VARCHAR(32) DEFAULT 'manual',
            payment_ref VARCHAR(255) DEFAULT NULL,
            payment_status VARCHAR(32) DEFAULT 'pending',
            fulfillment_status VARCHAR(32) DEFAULT 'unfulfilled',
            ip_address VARCHAR(45),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_orders_site (site_id, created_at),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_domains (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            domain VARCHAR(255) UNIQUE NOT NULL,
            verification_token VARCHAR(128) NOT NULL,
            status VARCHAR(32) DEFAULT 'pending',
            verified_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_site_domains_site (site_id),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_data_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            collection VARCHAR(64) NOT NULL,
            data_json MEDIUMTEXT NOT NULL,
            ip_address VARCHAR(45) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_site_data_lookup (site_id, collection, created_at),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_data_collections (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            collection_name VARCHAR(64) NOT NULL,
            fields_json MEDIUMTEXT NOT NULL,
            read_rule VARCHAR(16) NOT NULL DEFAULT 'private',
            add_rule VARCHAR(16) NOT NULL DEFAULT 'public',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_site_data_collection (site_id, collection_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_keys (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            key_name VARCHAR(64) NOT NULL,
            key_value TEXT NOT NULL,
            is_secret TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_site_key (site_id, key_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_secure_calls (
            id INT AUTO_INCREMENT PRIMARY KEY,
            site_id INT NOT NULL,
            call_name VARCHAR(64) NOT NULL,
            target_url TEXT NOT NULL,
            method VARCHAR(10) DEFAULT 'POST',
            headers_json TEXT,
            body_template TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_site_call (site_id, call_name),
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";

        self::$instance->exec($sql);
    }

    /**
     * Backup SQLite database to Cloudflare R2
     */
    public static function syncDatabaseToR2(): bool {
        if (!class_exists('R2Storage') || !R2Storage::isConfigured() || !file_exists(DB_PATH)) {
            return false;
        }

        // Checkpoint SQLite WAL before backing up
        if (self::$instance !== null) {
            try {
                self::$instance->exec('PRAGMA wal_checkpoint(TRUNCATE);');
            } catch (Throwable $e) {}
        }

        $dbBytes = file_get_contents(DB_PATH);
        if ($dbBytes !== false && strlen($dbBytes) > 0) {
            return R2Storage::putObject('db/pagedock.sqlite', $dbBytes, 'application/x-sqlite3');
        }
        return false;
    }
}
