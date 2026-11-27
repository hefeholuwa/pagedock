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

    <form id="site-settings-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
        <div class="submission-card" style="padding:22px; min-width:0;">
            <h3 style="margin:0 0 6px; font-size:16px;">Passcode Protection</h3>
            <p class="text-muted" style="font-size:13px; margin:0 0 14px;">
                Status: <?php if (!empty($site['passcode_hash'])): ?>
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
                seo_noindex: form.querySelector('[name="seo_noindex"]')?.checked ? 1 : 0
            };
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
});
</script>
