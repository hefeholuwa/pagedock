<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Site Settings</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1><?= htmlspecialchars($site['title'] ?: 'Untitled Site') ?> &mdash; Site Settings</h1>
            <p class="text-muted">Passcode protection, SEO metadata, and social sharing for <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="accent-text"><?= url('s/' . $site['slug']) ?> &rarr;</a></p>
        </div>
        <div class="inbox-header-actions">
            <a href="<?= url('s/' . $site['slug'] . '/sitemap.xml') ?>" target="_blank" class="btn-secondary btn-sm">sitemap.xml</a>
            <a href="<?= url('s/' . $site['slug'] . '/robots.txt') ?>" target="_blank" class="btn-secondary btn-sm">robots.txt</a>
            <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="btn-primary btn-sm">View Live Site</a>
        </div>
    </div>

    <form id="site-settings-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom:28px;">
        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">Visibility &amp; Passcode Protection</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 12px;">
                Live Status: <?php $isPub = !isset($site['is_published']) || (int)$site['is_published'] === 1; ?>
                <strong style="color:<?= $isPub ? 'var(--accent)' : '#b45309' ?>;"><?= $isPub ? 'Published (Live)' : 'Unpublished (Offline)' ?></strong>
                <button type="button" id="toggle-publish-btn" data-published="<?= $isPub ? '1' : '0' ?>" class="btn-icon" style="margin-left:8px;"><?= $isPub ? 'Unpublish' : 'Republish' ?></button>
            </p>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">
                Passcode: <?php if (!empty($site['passcode_hash'])): ?>
                    <strong style="color:var(--accent);">Protected (Passcode Required)</strong>
                <?php else: ?>
                    <strong>Public (No Passcode)</strong>
                <?php endif; ?>
            </p>
            <div style="display:grid; gap:12px;">
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Set / Change Passcode
                    <input type="password" name="passcode" placeholder="Leave blank to keep current" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <?php if (!empty($site['passcode_hash'])): ?>
                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                        <input type="checkbox" name="clear_passcode" value="1">
                        <span>Remove passcode protection (make site public)</span>
                    </label>
                <?php endif; ?>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted); margin-top:4px;">Link Auto-Expiry (TTL)
                    <select name="ttl" style="width:100%; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                        <option value=""><?= !empty($site['expires_at']) ? 'Keep current (' . htmlspecialchars($site['expires_at']) . ')' : 'Never expire' ?></option>
                        <option value="never">Never expire</option>
                        <option value="1d">1 day from now</option>
                        <option value="7d">7 days from now</option>
                        <option value="30d">30 days from now</option>
                    </select>
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer; margin-top:4px;">
                    <input type="checkbox" name="cookie_consent" value="1" <?= !empty($site['cookie_consent']) ? 'checked' : '' ?>>
                    <span>Show Cookie Consent Banner (holds <code>data-pd-consent</code> scripts)</span>
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                    <input type="checkbox" name="hide_badge" value="1" <?= !empty($site['hide_badge']) ? 'checked' : '' ?>>
                    <span>Hide &ldquo;Hosted on PageDock&rdquo; badge on live site</span>
                </label>
            </div>
        </div>

        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">SEO &amp; Social Sharing</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Override page title, meta description, OG share image, and search indexing.</p>
            <div style="display:grid; gap:10px;">
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Custom SEO Title
                    <input type="text" name="seo_title" value="<?= htmlspecialchars($site['seo_title'] ?? '') ?>" placeholder="My Brand — Official Site" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Meta Description
                    <textarea name="seo_description" rows="2" placeholder="Short summary for Google and social previews..." style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);"><?= htmlspecialchars($site['seo_description'] ?? '') ?></textarea>
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">OG Share Image URL
                    <input type="url" name="seo_og_image" value="<?= htmlspecialchars($site['seo_og_image'] ?? '') ?>" placeholder="https://..." style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Favicon URL
                    <input type="url" name="seo_favicon" value="<?= htmlspecialchars($site['seo_favicon'] ?? '') ?>" placeholder="https://.../favicon.png" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer; margin-top:4px;">
                    <input type="checkbox" name="seo_noindex" value="1" <?= !empty($site['seo_noindex']) ? 'checked' : '' ?>>
                    <span>Hide from search engines (<code>noindex</code>)</span>
                </label>
            </div>
        </div>

        <div style="grid-column: 1 / -1; display:flex; align-items:center; gap:14px;">
            <button type="submit" class="btn-primary btn-sm">Save Site Settings</button>
            <span id="site-settings-msg" style="font-size:13px;"></span>
        </div>
    </form>

    <!-- Site Keys & Secure Calls -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">Site Keys (<code>{{key:NAME}}</code>)</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Store public keys (injected into HTML) or encrypted secrets (server-only for Secure Calls).</p>
            <form id="add-key-form" style="display:grid; gap:8px; margin-bottom:14px;">
                <input type="text" name="key_name" placeholder="Key Name (e.g. RESEND_API_KEY)" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <input type="password" name="key_value" placeholder="Key Value" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <select name="is_secret" aria-label="Key Visibility" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                    <option value="1">Secret (AES-256-GCM Encrypted, server-only)</option>
                    <option value="0">Public (Injected via {{key:NAME}})</option>
                </select>
                <button type="submit" class="btn-secondary btn-sm" style="justify-self:start;">Save Key</button>
            </form>
            <?php if (!empty($keys)): ?>
                <div style="display:grid; gap:8px;">
                    <?php foreach ($keys as $k): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 10px; border:1px solid var(--border); border-radius:8px; font-size:12px;">
                            <span style="min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                                <code><?= htmlspecialchars($k['key_name']) ?></code>
                                <span style="font-size:10px; padding:1px 6px; border-radius:999px; background:var(--bg-2); color:var(--fg-muted); margin:0 4px;"><?= !empty($k['is_secret']) ? 'Secret' : 'Public' ?></span>
                                &middot; <?= htmlspecialchars($k['key_value_masked'] ?? ($k['key_value'] ?? '')) ?>
                            </span>
                            <button type="button" class="btn-icon danger delete-key-btn" data-name="<?= htmlspecialchars($k['key_name']) ?>">Delete</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">Secure Calls (<code>POST /__pd/call/{name}</code>)</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Proxy frontend requests to external APIs while injecting <code>{{key:NAME}}</code> on the server.</p>
            <form id="add-call-form" style="display:grid; gap:8px; margin-bottom:14px;">
                <input type="text" name="call_name" placeholder="Call Name (e.g. send_email)" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <input type="url" name="target_url" placeholder="https://api.resend.com/emails" required style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <input type="text" name="auth_header" placeholder="Authorization header (e.g. Bearer {{key:RESEND_API_KEY}})" style="width:100%; min-width:0; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <button type="submit" class="btn-secondary btn-sm" style="justify-self:start;">Save Secure Call</button>
            </form>
            <?php if (!empty($calls)): ?>
                <div style="display:grid; gap:8px;">
                    <?php foreach ($calls as $c): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 10px; border:1px solid var(--border); border-radius:8px; font-size:12px;">
                            <span style="min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><code>/__pd/call/<?= htmlspecialchars($c['call_name']) ?></code> &rarr; <?= htmlspecialchars($c['target_url']) ?></span>
                            <button type="button" class="btn-icon danger delete-call-btn" data-name="<?= htmlspecialchars($c['call_name']) ?>">Delete</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">Team Collaborators</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Invite teammates by email to manage and edit this site.</p>
            <form id="add-collab-form" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                <input type="email" name="email" placeholder="teammate@example.com" required style="flex:1; min-width:160px; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <select name="role" style="padding:9px 10px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                    <option value="editor">Editor</option>
                    <option value="admin">Admin</option>
                    <option value="viewer">Viewer</option>
                </select>
                <button type="submit" class="btn-secondary btn-sm">Invite</button>
            </form>
            <?php if (!empty($collaborators)): ?>
                <div style="display:grid; gap:8px;">
                    <?php foreach ($collaborators as $col): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 10px; border:1px solid var(--border); border-radius:8px; font-size:12px;">
                            <span><?= htmlspecialchars($col['email']) ?> &middot; <strong><?= htmlspecialchars(strtoupper($col['role'])) ?></strong></span>
                            <button type="button" class="btn-icon danger delete-collab-btn" data-id="<?= (int)$col['id'] ?>">Remove</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var slug = <?= json_encode($site['slug']) ?>;
    var form = document.getElementById('site-settings-form');
    var msg = document.getElementById('site-settings-msg');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            msg.textContent = 'Saving...';
            msg.style.color = 'var(--fg-muted)';
            var fd = new FormData(form);
            var payload = {
                passcode: fd.get('passcode') || '',
                clear_passcode: form.querySelector('[name="clear_passcode"]')?.checked ? 1 : 0,
                seo_title: fd.get('seo_title') || '',
                seo_description: fd.get('seo_description') || '',
                seo_og_image: fd.get('seo_og_image') || '',
                seo_favicon: fd.get('seo_favicon') || '',
                seo_noindex: form.querySelector('[name="seo_noindex"]')?.checked ? 1 : 0,
                cookie_consent: form.querySelector('[name="cookie_consent"]')?.checked ? 1 : 0,
                hide_badge: form.querySelector('[name="hide_badge"]')?.checked ? 1 : 0
            };
            var ttlVal = fd.get('ttl');
            if (ttlVal) payload.ttl = ttlVal;
            fetch('/api/sites/' + encodeURIComponent(slug) + '/settings', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    msg.style.color = 'var(--accent)';
                    msg.textContent = 'Settings saved!';
                    setTimeout(function() { window.location.reload(); }, 600);
                } else {
                    msg.style.color = '#dc2626';
                    msg.textContent = d.error || 'Failed to save settings.';
                }
            });
        });
    }

    var pubBtn = document.getElementById('toggle-publish-btn');
    if (pubBtn) {
        pubBtn.addEventListener('click', function() {
            var isPub = pubBtn.getAttribute('data-published') === '1';
            var action = isPub ? 'unpublish' : 'publish';
            fetch('/api/sites/' + encodeURIComponent(slug) + '/' + action, { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    }

    var keyForm = document.getElementById('add-key-form');
    if (keyForm) {
        keyForm.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch('/api/sites/' + encodeURIComponent(slug) + '/keys', { method: 'POST', body: new FormData(keyForm) })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed'); });
        });
    }
    document.querySelectorAll('.delete-key-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            fetch('/api/sites/' + encodeURIComponent(slug) + '/keys/' + encodeURIComponent(btn.getAttribute('data-name')) + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed to delete key'); });
        });
    });

    var callForm = document.getElementById('add-call-form');
    if (callForm) {
        callForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(callForm);
            var headers = {};
            var auth = (fd.get('auth_header') || '').trim();
            if (auth) headers['Authorization'] = auth;
            fetch('/api/sites/' + encodeURIComponent(slug) + '/calls', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ call_name: fd.get('call_name'), target_url: fd.get('target_url'), method: 'POST', headers: headers })
            }).then(function(r) { return r.json(); })
              .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed'); });
        });
    }
    document.querySelectorAll('.delete-call-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            fetch('/api/sites/' + encodeURIComponent(slug) + '/calls/' + encodeURIComponent(btn.getAttribute('data-name')) + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });

    var collabForm = document.getElementById('add-collab-form');
    if (collabForm) {
        collabForm.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch('/api/sites/' + encodeURIComponent(slug) + '/collaborators', { method: 'POST', body: new FormData(collabForm) })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed'); });
        });
    }
    document.querySelectorAll('.delete-collab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            fetch('/api/sites/' + encodeURIComponent(slug) + '/collaborators/' + btn.getAttribute('data-id') + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
