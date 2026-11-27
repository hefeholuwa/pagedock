<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Custom Domains</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1><?= htmlspecialchars($site['title'] ?: 'Untitled Site') ?> &mdash; Custom Domains</h1>
            <p class="text-muted">Connect your own domain name (e.g. <code>www.mybrand.com</code>) to <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="accent-text"><?= url('s/' . $site['slug']) ?> &rarr;</a></p>
        </div>
        <div class="inbox-header-actions">
            <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="btn-secondary btn-sm">View Live Site</a>
        </div>
    </div>

    <!-- Add Domain Card -->
    <div class="submission-card" style="padding:22px; margin-bottom:24px;">
        <h3 style="margin:0 0 6px; font-size:16px;">Connect a Custom Domain</h3>
        <p class="text-muted" style="font-size:13px; margin:0 0 14px;">Enter your domain or subdomain, then add the verification DNS record at your registrar.</p>
        <form id="add-domain-form" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="text" name="domain" placeholder="www.mybrand.com" required style="flex:1; min-width:220px; box-sizing:border-box; padding:10px 14px; border:1px solid var(--border); border-radius:10px; font-size:14px; background:var(--bg); color:var(--fg);">
            <button type="submit" class="btn-primary btn-sm">Add Domain</button>
        </form>
        <p id="domain-form-msg" style="margin:10px 0 0; font-size:13px;"></p>
    </div>

    <!-- Connected Domains List -->
    <?php if (empty($domains)): ?>
        <div class="empty-inbox-card">
            <div class="empty-icon-box">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
            </div>
            <h3>No custom domains connected yet</h3>
            <p>Add a domain above to get your DNS TXT &amp; CNAME setup instructions.</p>
        </div>
    <?php else: ?>
        <div class="submissions-list">
            <?php foreach ($domains as $d): ?>
                <div class="submission-card" id="domain-row-<?= (int)$d['id'] ?>">
                    <div class="sub-card-header">
                        <div class="sub-header-left">
                            <span class="sub-form-tag"><?= htmlspecialchars($d['domain']) ?></span>
                            <?php if ($d['status'] === 'verified'): ?>
                                <span class="sub-form-tag" style="background:rgba(4,120,87,0.12); color:var(--accent);">VERIFIED</span>
                            <?php else: ?>
                                <span class="sub-form-tag" style="background:rgba(245,158,11,0.15); color:#b45309;">PENDING DNS</span>
                            <?php endif; ?>
                            <span class="sub-date">Added <?= date('M j, Y', strtotime($d['created_at'])) ?></span>
                        </div>
                        <div class="sub-header-actions">
                            <?php if ($d['status'] !== 'verified'): ?>
                                <button type="button" class="btn-icon verify-domain-btn" data-id="<?= (int)$d['id'] ?>">Verify DNS</button>
                            <?php endif; ?>
                            <button type="button" class="btn-icon danger delete-domain-btn" data-id="<?= (int)$d['id'] ?>">Remove</button>
                        </div>
                    </div>

                    <div class="sub-fields-grid">
                        <div class="sub-field-item">
                            <span class="field-key">Step 1 (CNAME):</span>
                            <span class="field-val"><code><?= htmlspecialchars($d['domain']) ?></code> &rarr; <code><?= htmlspecialchars(explode(':', $platformHost)[0]) ?></code></span>
                        </div>
                        <div class="sub-field-item" style="grid-column: 1 / -1;">
                            <span class="field-key">Step 2 (TXT Record):</span>
                            <span class="field-val">Host: <code>_pagedock-verify.<?= htmlspecialchars($d['domain']) ?></code> &middot; Value: <code><?= htmlspecialchars($d['verification_token']) ?></code></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var slug = <?= json_encode($site['slug']) ?>;
    var addForm = document.getElementById('add-domain-form');
    var formMsg = document.getElementById('domain-form-msg');

    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            e.preventDefault();
            formMsg.textContent = 'Adding domain...';
            formMsg.style.color = 'var(--fg-muted)';
            var fd = new FormData(addForm);
            fetch('/api/sites/' + encodeURIComponent(slug) + '/domains', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success) { window.location.reload(); }
                    else { formMsg.style.color = '#dc2626'; formMsg.textContent = d.error || 'Could not add domain.'; }
                })
                .catch(function() { formMsg.style.color = '#dc2626'; formMsg.textContent = 'Network error.'; });
        });
    }

    document.querySelectorAll('.verify-domain-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = btn.getAttribute('data-id');
            btn.disabled = true;
            btn.textContent = 'Checking...';
            fetch('/api/sites/' + encodeURIComponent(slug) + '/domains/' + id + '/verify', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success) { window.location.reload(); }
                    else { alert(d.error || 'DNS verification failed.'); btn.disabled = false; btn.textContent = 'Verify DNS'; }
                });
        });
    });

    document.querySelectorAll('.delete-domain-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Remove this custom domain?')) return;
            var id = btn.getAttribute('data-id');
            fetch('/api/sites/' + encodeURIComponent(slug) + '/domains/' + id + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
