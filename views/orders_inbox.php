<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Orders &amp; Store</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1><?= htmlspecialchars($site['title'] ?: 'Untitled Store') ?> &mdash; Orders &amp; Store</h1>
            <p class="text-muted">Zero-backend storefront orders, product catalog, and payment settings for <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="accent-text"><?= url('s/' . $site['slug']) ?> &rarr;</a></p>
        </div>
        <div class="inbox-header-actions">
            <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="btn-secondary btn-sm">View Live Store</a>
            <a href="<?= url('api/sites/' . $site['slug'] . '/orders/export') ?>" class="btn-primary btn-sm">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Export Orders CSV
            </a>
        </div>
    </div>

    <!-- KPI Stats Strip -->
    <div class="inbox-stats-row">
        <div class="inbox-stat-card">
            <span class="stat-num"><?= (int)$stats['total_orders'] ?></span>
            <span class="stat-label">Total Orders</span>
        </div>
        <div class="inbox-stat-card">
            <span class="stat-num"><?= (int)$stats['paid_orders'] ?></span>
            <span class="stat-label">Paid Orders</span>
        </div>
        <div class="inbox-stat-card">
            <span class="stat-num"><?= (int)$stats['pending_fulfillment'] ?></span>
            <span class="stat-label">Pending Fulfillment</span>
        </div>
        <div class="inbox-stat-card">
            <span class="stat-num"><?= htmlspecialchars($settings['currency'] ?? 'NGN') ?> <?= number_format(((int)$stats['revenue_cents']) / 100, 2) ?></span>
            <span class="stat-label">Gross Revenue</span>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="inbox-tabs">
        <a href="<?= url('dashboard/orders/' . $site['slug']) ?>" class="inbox-tab <?= empty($filter) ? 'active' : '' ?>">All Orders (<?= (int)$stats['total_orders'] ?>)</a>
        <a href="<?= url('dashboard/orders/' . $site['slug'] . '?status=unfulfilled') ?>" class="inbox-tab <?= $filter === 'unfulfilled' ? 'active' : '' ?>">Unfulfilled (<?= (int)$stats['pending_fulfillment'] ?>)</a>
        <a href="<?= url('dashboard/orders/' . $site['slug'] . '?status=fulfilled') ?>" class="inbox-tab <?= $filter === 'fulfilled' ? 'active' : '' ?>">Fulfilled</a>
    </div>

    <!-- Orders List -->
    <div style="margin-bottom: 32px;">
        <?php if (empty($orders)): ?>
            <div class="empty-inbox-card">
                <div class="empty-icon-box">
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                </div>
                <h3>No orders yet</h3>
                <p>Add <code>data-pd-buy data-pd-name="Sneakers" data-pd-price="25000"</code> to any button in your site HTML, or point any checkout form to <code>/__pd/order</code>.</p>
            </div>
        <?php else: ?>
            <div class="submissions-list">
                <?php foreach ($orders as $o): ?>
                    <div class="submission-card" id="order-row-<?= (int)$o['id'] ?>">
                        <div class="sub-card-header">
                            <div class="sub-header-left">
                                <span class="sub-form-tag"><?= htmlspecialchars($o['order_code']) ?></span>
                                <span class="sub-form-tag" style="background:rgba(4,120,87,0.12); color:var(--accent);">
                                    <?= htmlspecialchars($o['currency']) ?> <?= number_format(((int)$o['total_cents']) / 100, 2) ?>
                                </span>
                                <span class="sub-date">
                                    Payment: <strong><?= htmlspecialchars(strtoupper($o['payment_status'])) ?></strong> &middot;
                                    Fulfillment: <strong><?= htmlspecialchars(strtoupper($o['fulfillment_status'])) ?></strong> &middot;
                                    <?= date('M j, Y g:i A', strtotime($o['created_at'])) ?>
                                </span>
                            </div>
                            <div class="sub-header-actions">
                                <?php if ($o['payment_status'] !== 'paid'): ?>
                                    <button type="button" class="btn-icon order-status-btn" data-id="<?= (int)$o['id'] ?>" data-payment="paid">Mark Paid</button>
                                <?php endif; ?>
                                <?php if ($o['fulfillment_status'] !== 'fulfilled'): ?>
                                    <button type="button" class="btn-icon order-status-btn" data-id="<?= (int)$o['id'] ?>" data-fulfillment="fulfilled">Mark Fulfilled</button>
                                <?php endif; ?>
                                <button type="button" class="btn-icon danger order-delete-btn" data-id="<?= (int)$o['id'] ?>">Delete</button>
                            </div>
                        </div>

                        <div class="sub-fields-grid">
                            <div class="sub-field-item">
                                <span class="field-key">Customer:</span>
                                <span class="field-val"><?= htmlspecialchars($o['customer_name']) ?></span>
                            </div>
                            <?php if (!empty($o['customer_email'])): ?>
                                <div class="sub-field-item">
                                    <span class="field-key">Email:</span>
                                    <span class="field-val"><?= htmlspecialchars($o['customer_email']) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($o['customer_phone'])): ?>
                                <div class="sub-field-item">
                                    <span class="field-key">Phone:</span>
                                    <span class="field-val"><?= htmlspecialchars($o['customer_phone']) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($o['shipping_address'])): ?>
                                <div class="sub-field-item">
                                    <span class="field-key">Address:</span>
                                    <span class="field-val"><?= htmlspecialchars($o['shipping_address']) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="sub-field-item" style="grid-column: 1 / -1;">
                                <span class="field-key">Items:</span>
                                <span class="field-val">
                                    <?php foreach ($o['items'] as $idx => $it): ?>
                                        <?= $idx > 0 ? ' &bull; ' : '' ?><?= (int)($it['qty'] ?? 1) ?>&times; <?= htmlspecialchars($it['name'] ?? 'Item') ?> (<?= htmlspecialchars($o['currency']) ?> <?= number_format(((int)($it['line_total_cents'] ?? 0)) / 100, 2) ?>)
                                    <?php endforeach; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Product Catalog + Store Settings -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
        <div class="submission-card" style="padding:22px; min-width:0; overflow:hidden;">
            <h3 style="margin:0 0 6px; font-size:16px;">Product Catalog (Optional Stock &amp; Price Lock)</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Products added here enforce server-side prices and auto-decrement stock when ordered by SKU.</p>
            <form id="add-product-form" style="display:grid; gap:10px; margin-bottom:16px;">
                <input type="text" name="name" placeholder="Product Name (e.g. Leather Tote)" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px;">
                    <input type="text" name="sku" placeholder="SKU (optional)" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                    <input type="number" name="price" step="0.01" min="0" placeholder="Price" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                    <input type="number" name="stock" placeholder="Stock (-1=unlim)" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </div>
                <button type="submit" class="btn-primary btn-sm" style="justify-self:start;">Save Product</button>
            </form>
            <?php if (!empty($products)): ?>
                <div style="display:grid; gap:8px;">
                    <?php foreach ($products as $p): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
                            <div style="min-width:0;">
                                <strong><?= htmlspecialchars($p['name']) ?></strong>
                                <span style="color:var(--fg-muted); font-family:var(--font-mono); font-size:11px;">[<?= htmlspecialchars($p['sku']) ?>]</span>
                                &mdash; <?= htmlspecialchars($settings['currency'] ?? 'NGN') ?> <?= number_format(((int)$p['price_cents']) / 100, 2) ?>
                                (Stock: <?= (int)$p['stock'] < 0 ? 'Unlimited' : (int)$p['stock'] ?>)
                            </div>
                            <button type="button" class="btn-icon danger delete-product-btn" data-id="<?= (int)$p['id'] ?>">Delete</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="submission-card" style="padding:22px; min-width:0; overflow:hidden;">
            <h3 style="margin:0 0 6px; font-size:16px;">Store &amp; Payment Settings</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px; word-break:break-all;">Paystack Webhook URL: <code><?= htmlspecialchars(url('__pd/webhook/paystack/' . $site['slug'])) ?></code></p>
            <form id="store-settings-form" style="display:grid; gap:10px;">
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Currency (e.g. NGN, USD, GHS)
                    <input type="text" name="currency" value="<?= htmlspecialchars($settings['currency'] ?? 'NGN') ?>" maxlength="5" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">WhatsApp Order Number (optional, with country code)
                    <input type="text" name="whatsapp_number" value="<?= htmlspecialchars($settings['whatsapp_number'] ?? '') ?>" placeholder="2348012345678" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Paystack Public Key (optional)
                    <input type="text" name="paystack_public_key" value="<?= htmlspecialchars($settings['paystack_public_key'] ?? '') ?>" placeholder="pk_live_..." style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Paystack Secret Key (for webhook verification)
                    <input type="password" name="paystack_secret_key" value="<?= htmlspecialchars($settings['paystack_secret_key'] ?? '') ?>" placeholder="sk_live_..." style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Order &amp; Lead Webhook URL (optional &mdash; Slack, Discord, Zapier, n8n)
                    <input type="url" name="notify_webhook_url" value="<?= htmlspecialchars($settings['notify_webhook_url'] ?? '') ?>" placeholder="https://hooks.slack.com/services/..." style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <button type="submit" class="btn-primary btn-sm" style="justify-self:start;">Save Store Settings</button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var slug = <?= json_encode($site['slug']) ?>;

    document.querySelectorAll('.order-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = btn.getAttribute('data-id');
            var payload = {};
            if (btn.getAttribute('data-payment')) payload.payment_status = btn.getAttribute('data-payment');
            if (btn.getAttribute('data-fulfillment')) payload.fulfillment_status = btn.getAttribute('data-fulfillment');
            fetch('/api/sites/' + encodeURIComponent(slug) + '/orders/' + id + '/status', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload)
            }).then(function(r) { return r.json(); }).then(function(d) {
                if (d.success) window.location.reload();
            });
        });
    });

    document.querySelectorAll('.order-delete-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Delete this order?')) return;
            var id = btn.getAttribute('data-id');
            fetch('/api/sites/' + encodeURIComponent(slug) + '/orders/' + id + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });

    var prodForm = document.getElementById('add-product-form');
    if (prodForm) {
        prodForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(prodForm);
            fetch('/api/sites/' + encodeURIComponent(slug) + '/products', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.ok || d.success) window.location.reload(); else alert(d.error || 'Error'); });
        });
    }

    document.querySelectorAll('.delete-product-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = btn.getAttribute('data-id');
            fetch('/api/sites/' + encodeURIComponent(slug) + '/products/' + id + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });

    var settingsForm = document.getElementById('store-settings-form');
    if (settingsForm) {
        settingsForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(settingsForm);
            fetch('/api/sites/' + encodeURIComponent(slug) + '/store-settings', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) alert('Store settings saved!'); else alert(d.error || 'Error'); });
        });
    }
});
</script>
