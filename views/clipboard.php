<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">My Clipboard</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1>My Clipboard</h1>
            <p class="text-muted">Sync HTML snippets, notes, and AI outputs across your devices.</p>
        </div>
    </div>

    <div class="submission-card" style="padding:22px; margin-bottom:24px;">
        <h3 style="margin:0 0 8px; font-size:16px;">Save a Snippet</h3>
        <form id="clipboard-form" style="display:grid; gap:10px;">
            <input type="text" name="title" placeholder="Title (e.g. Hero Section HTML)" style="width:100%; box-sizing:border-box; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
            <textarea name="content" rows="4" required placeholder="Paste HTML, text, or notes here..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; background:var(--bg); color:var(--fg);"></textarea>
            <button type="submit" class="btn-primary btn-sm" style="justify-self:start;">Save to Clipboard</button>
        </form>
    </div>

    <?php if (empty($items)): ?>
        <div class="empty-inbox-card">
            <h3>Clipboard is empty</h3>
            <p>Save any snippet above to access it from any browser signed into your PageDock account.</p>
        </div>
    <?php else: ?>
        <div class="submissions-list">
            <?php foreach ($items as $it): ?>
                <div class="submission-card">
                    <div class="sub-card-header">
                        <div class="sub-header-left">
                            <span class="sub-form-tag"><?= htmlspecialchars($it['title']) ?></span>
                            <span class="sub-date"><?= date('M j, Y g:i A', strtotime($it['created_at'])) ?></span>
                        </div>
                        <div class="sub-header-actions">
                            <button type="button" class="btn-icon copy-clip-btn" data-content="<?= htmlspecialchars($it['content']) ?>">Copy</button>
                            <button type="button" class="btn-icon danger delete-clip-btn" data-id="<?= (int)$it['id'] ?>">Delete</button>
                        </div>
                    </div>
                    <pre style="margin:0; padding:12px; border-radius:10px; background:var(--bg-2); font-size:12px; max-height:180px; overflow:auto;"><?= htmlspecialchars($it['content']) ?></pre>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('clipboard-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch('/api/clipboard', { method: 'POST', body: new FormData(form) })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed'); });
        });
    }
    document.querySelectorAll('.copy-clip-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            navigator.clipboard.writeText(btn.getAttribute('data-content')).then(function() {
                btn.textContent = 'Copied!';
                setTimeout(function() { btn.textContent = 'Copy'; }, 1500);
            });
        });
    });
    document.querySelectorAll('.delete-clip-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            fetch('/api/clipboard/' + btn.getAttribute('data-id') + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
