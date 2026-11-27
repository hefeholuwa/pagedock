<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Collections</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1>Showcase Collections</h1>
            <p class="text-muted">Group multiple hosted sites under one shareable portfolio or client-handoff link (<code>/c/{slug}</code>).</p>
        </div>
    </div>

    <div class="submission-card" style="padding:22px; margin-bottom:24px;">
        <h3 style="margin:0 0 8px; font-size:16px;">Create a Collection</h3>
        <form id="create-collection-form" style="display:flex; gap:10px; flex-wrap:wrap;">
            <input type="text" name="title" placeholder="Collection Title (e.g. Q4 Client Concepts)" required style="flex:1; min-width:200px; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
            <input type="text" name="description" placeholder="Short description (optional)" style="flex:1; min-width:200px; padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
            <button type="submit" class="btn-primary btn-sm">Create Collection</button>
        </form>
    </div>

    <?php if (empty($collections)): ?>
        <div class="empty-inbox-card">
            <h3>No collections yet</h3>
            <p>Create a collection above to group sites into a single shareable showcase.</p>
        </div>
    <?php else: ?>
        <div class="submissions-list">
            <?php foreach ($collections as $col): ?>
                <div class="submission-card">
                    <div class="sub-card-header">
                        <div class="sub-header-left">
                            <span class="sub-form-tag"><?= htmlspecialchars($col['title']) ?></span>
                            <a href="<?= url('c/' . $col['slug']) ?>" target="_blank" class="accent-text" style="font-size:13px;"><?= url('c/' . $col['slug']) ?> &rarr;</a>
                        </div>
                        <div class="sub-header-actions">
                            <button type="button" class="btn-icon danger delete-col-btn" data-id="<?= (int)$col['id'] ?>">Delete</button>
                        </div>
                    </div>
                    <form class="add-site-to-col-form" data-col-id="<?= (int)$col['id'] ?>" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <select name="site_id" style="flex:1; min-width:200px; padding:8px 10px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
                            <?php foreach ($sites as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['title'] ?: $s['slug']) ?> (/s/<?= htmlspecialchars($s['slug']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-secondary btn-sm">Add Site</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('create-collection-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch('/api/collections', { method: 'POST', body: new FormData(form) })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); else alert(d.error || 'Failed'); });
        });
    }
    document.querySelectorAll('.add-site-to-col-form').forEach(function(f) {
        f.addEventListener('submit', function(e) {
            e.preventDefault();
            fetch('/api/collections/' + f.getAttribute('data-col-id') + '/add-site', { method: 'POST', body: new FormData(f) })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) alert('Site added to collection!'); });
        });
    });
    document.querySelectorAll('.delete-col-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            fetch('/api/collections/' + btn.getAttribute('data-id') + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
