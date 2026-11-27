<div class="dashboard-container">
    <div class="dashboard-header">
        <div>
            <h1>WordPress to Static HTML</h1>
            <p class="text-muted">Convert any public WordPress page into fast, zero-maintenance static HTML hosted on PageDock.</p>
        </div>
        <div class="inbox-header-actions">
            <a href="<?= url('dashboard') ?>" class="btn-secondary btn-sm">My Dashboard</a>
        </div>
    </div>

    <div class="submission-card" style="padding:24px; max-width:680px;">
        <h3 style="margin:0 0 8px; font-size:17px;">Import WordPress URL</h3>
        <p class="text-muted" style="font-size:13px; margin:0 0 16px;">Enter your WordPress site or page URL. PageDock fetches the rendered HTML, preserves styles and images, and publishes a clean static copy you can edit visually.</p>
        <form id="wp-import-form" style="display:grid; gap:12px;">
            <input type="url" name="url" placeholder="https://your-wordpress-site.com" required style="width:100%; box-sizing:border-box; padding:11px 14px; border:1px solid var(--border); border-radius:10px; font-size:14px; background:var(--bg); color:var(--fg);">
            <input type="text" name="title" placeholder="Site Title (optional)" style="width:100%; box-sizing:border-box; padding:11px 14px; border:1px solid var(--border); border-radius:10px; font-size:14px; background:var(--bg); color:var(--fg);">
            <button type="submit" id="wp-import-btn" class="btn-primary btn-sm" style="justify-self:start;">Convert &amp; Publish Static Site</button>
            <p id="wp-import-msg" style="margin:4px 0 0; font-size:13px;"></p>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('wp-import-form');
    var btn = document.getElementById('wp-import-btn');
    var msg = document.getElementById('wp-import-msg');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            btn.disabled = true;
            btn.textContent = 'Converting...';
            msg.style.color = 'var(--fg-muted)';
            msg.textContent = 'Fetching WordPress page...';
            var fd = new FormData(form);
            fetch('/api/import-url', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ url: fd.get('url'), title: fd.get('title') })
            }).then(function(r) { return r.json(); }).then(function(d) {
                btn.disabled = false;
                btn.textContent = 'Convert & Publish Static Site';
                if (d.auth_required) {
                    window.location.href = d.login_url || '/register';
                    return;
                }
                if (d.success) {
                    msg.style.color = 'var(--accent)';
                    msg.innerHTML = 'Converted &amp; published! <a href="' + d.url + '" target="_blank">Open Live Static Site &rarr;</a>';
                } else {
                    msg.style.color = '#dc2626';
                    msg.textContent = d.error || 'Conversion failed.';
                }
            }).catch(function() {
                btn.disabled = false;
                btn.textContent = 'Convert & Publish Static Site';
                msg.style.color = '#dc2626';
                msg.textContent = 'Network error.';
            });
        });
    }
});
</script>
