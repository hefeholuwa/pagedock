<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Media Library</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1>Media Library</h1>
            <p class="text-muted">Upload reusable images, fonts, and assets once and reference them across any PageDock site.</p>
        </div>
    </div>

    <div class="submission-card" style="padding:22px; margin-bottom:24px;">
        <h3 style="margin:0 0 8px; font-size:16px;">Upload Asset (up to 10 MB)</h3>
        <form id="media-upload-form" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="file" name="file" required style="flex:1; min-width:220px; padding:8px; border:1px solid var(--border); border-radius:10px; background:var(--bg); font-size:13px;">
            <button type="submit" class="btn-primary btn-sm">Upload to Library</button>
        </form>
        <p id="media-upload-msg" style="margin:10px 0 0; font-size:13px;"></p>
    </div>

    <?php if (empty($media)): ?>
        <div class="empty-inbox-card">
            <div class="empty-icon-box">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            </div>
            <h3>No media uploaded yet</h3>
            <p>Upload PNG, JPG, WebP, GIF, fonts, or PDFs above to get permanent URLs.</p>
        </div>
    <?php else: ?>
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap:16px;">
            <?php foreach ($media as $m): ?>
                <?php $fullUrl = url(ltrim($m['url_path'], '/')); ?>
                <div class="submission-card" style="padding:14px; gap:10px;">
                    <?php if (str_starts_with($m['mime_type'], 'image/')): ?>
                        <img src="<?= htmlspecialchars($fullUrl) ?>" alt="<?= htmlspecialchars($m['original_name']) ?>" style="width:100%; height:130px; object-fit:cover; border-radius:10px; border:1px solid var(--border);">
                    <?php else: ?>
                        <div style="width:100%; height:130px; display:grid; place-items:center; background:var(--bg-2); border-radius:10px; font-family:var(--font-mono); font-size:12px; color:var(--fg-muted);">
                            <?= htmlspecialchars($m['mime_type']) ?>
                        </div>
                    <?php endif; ?>
                    <div style="font-size:13px; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?= htmlspecialchars($m['original_name']) ?></div>
                    <div style="font-size:11px; color:var(--fg-muted);"><?= number_format(((int)$m['size_bytes']) / 1024, 1) ?> KB</div>
                    <div style="display:flex; gap:8px;">
                        <button type="button" class="btn-icon copy-media-btn" data-url="<?= htmlspecialchars($fullUrl) ?>" style="flex:1;">Copy URL</button>
                        <button type="button" class="btn-icon danger delete-media-btn" data-id="<?= (int)$m['id'] ?>">Delete</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('media-upload-form');
    var msg = document.getElementById('media-upload-msg');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            msg.style.color = 'var(--fg-muted)';
            msg.textContent = 'Uploading...';
            fetch('/api/media', { method: 'POST', body: new FormData(form) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.success) window.location.reload();
                    else { msg.style.color = '#dc2626'; msg.textContent = d.error || 'Upload failed.'; }
                })
                .catch(function() { msg.style.color = '#dc2626'; msg.textContent = 'Network error.'; });
        });
    }
    document.querySelectorAll('.copy-media-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            navigator.clipboard.writeText(btn.getAttribute('data-url')).then(function() {
                btn.textContent = 'Copied!';
                setTimeout(function() { btn.textContent = 'Copy URL'; }, 1500);
            });
        });
    });
    document.querySelectorAll('.delete-media-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Delete this media file?')) return;
            fetch('/api/media/' + btn.getAttribute('data-id') + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
