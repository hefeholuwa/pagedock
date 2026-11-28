<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Site Data API</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1><?= htmlspecialchars($site['title'] ?: 'Untitled Site') ?> &mdash; Site Data</h1>
            <p class="text-muted">Persistent JSON collections stored via <code>GET/POST /__pd/data/{collection}</code> for <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="accent-text"><?= url('s/' . $site['slug']) ?> &rarr;</a></p>
        </div>
        <div class="inbox-header-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($activeCol !== ''): ?>
                <a href="<?= url('api/sites/' . $site['slug'] . '/data/export?collection=' . urlencode($activeCol)) ?>" class="btn-secondary btn-sm">Export CSV</a>
            <?php endif; ?>
            <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="btn-secondary btn-sm">View Live Site</a>
        </div>
    </div>

    <div class="submission-card" style="padding:18px 20px; margin-bottom:20px;">
        <h3 style="margin:0 0 6px; font-size:15px;">Configure Collection Rules</h3>
        <p class="text-muted" style="font-size:13px; margin:0 0 12px;">Control who can read records via <code>GET /__pd/data/{collection}</code> and who can add via <code>POST</code>.</p>
        <form id="collection-schema-form" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="text" name="collection" value="<?= htmlspecialchars($activeCol ?: 'guestbook') ?>" placeholder="Collection name (e.g. waitlist)" required style="flex:1; min-width:160px; padding:8px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
            <select name="read_rule" aria-label="Read permission" style="padding:8px 10px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <option value="private">Read: Team Only (Private)</option>
                <option value="public">Read: Anyone (Public)</option>
            </select>
            <select name="add_rule" aria-label="Add permission" style="padding:8px 10px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                <option value="public">Add: Visitors (Public)</option>
                <option value="private">Add: Team Only (Private)</option>
            </select>
            <button type="submit" class="btn-secondary btn-sm">Save Collection</button>
        </form>
    </div>

    <div class="inbox-stats-row">
        <div class="inbox-stat-card">
            <span class="stat-num"><?= count($collections) ?></span>
            <span class="stat-label">Collections</span>
        </div>
        <div class="inbox-stat-card">
            <span class="stat-num"><?= array_sum(array_map(fn($c) => (int)$c['record_count'], $collections)) ?></span>
            <span class="stat-label">Total Records</span>
        </div>
    </div>

    <?php if (!empty($collections)): ?>
        <div class="inbox-tabs">
            <?php foreach ($collections as $c): ?>
                <a href="<?= url('dashboard/data/' . $site['slug'] . '?collection=' . urlencode($c['collection'])) ?>" class="inbox-tab <?= $activeCol === $c['collection'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($c['collection']) ?> (<?= (int)$c['record_count'] ?>)
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($records)): ?>
        <div class="empty-inbox-card">
            <div class="empty-icon-box">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
            </div>
            <h3>No data records yet</h3>
            <p>Your static or AI-generated frontend can store and query JSON records directly from <code>/__pd/data/{collection}</code>:</p>
            <div class="code-snippet-box">
<pre>await fetch('/__pd/data/bookings', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ name: 'Ada', date: '2026-12-01', slot: '10:00' })
});
const res = await fetch('/__pd/data/bookings').then(r =&gt; r.json());</pre>
            </div>
        </div>
    <?php else: ?>
        <div class="submissions-list">
            <?php foreach ($records as $r): ?>
                <div class="submission-card" id="data-row-<?= (int)$r['id'] ?>">
                    <div class="sub-card-header">
                        <div class="sub-header-left">
                            <span class="sub-form-tag">#<?= (int)$r['id'] ?></span>
                            <span class="sub-form-tag" style="background:rgba(4,120,87,0.12); color:var(--accent);"><?= htmlspecialchars($r['collection']) ?></span>
                            <span class="sub-date"><?= date('M j, Y g:i A', strtotime($r['created_at'])) ?></span>
                        </div>
                        <div class="sub-header-actions">
                            <button type="button" class="btn-icon danger delete-data-btn" data-id="<?= (int)$r['id'] ?>">Delete</button>
                        </div>
                    </div>
                    <div class="sub-fields-grid">
                        <?php foreach ($r['data'] as $k => $v): ?>
                            <div class="sub-field-item">
                                <span class="field-key"><?= htmlspecialchars((string)$k) ?>:</span>
                                <span class="field-val"><?= htmlspecialchars(is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE)) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var slug = <?= json_encode($site['slug']) ?>;
    var schemaForm = document.getElementById('collection-schema-form');
    if (schemaForm) {
        schemaForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(schemaForm);
            fetch('/api/sites/' + encodeURIComponent(slug) + '/data/schema', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    collection: fd.get('collection'),
                    read_rule: fd.get('read_rule'),
                    add_rule: fd.get('add_rule')
                })
            }).then(function(r) { return r.json(); })
              .then(function(d) {
                  if (d.success) window.location.href = '/dashboard/data/' + encodeURIComponent(slug) + '?collection=' + encodeURIComponent(d.collection);
                  else alert(d.error || 'Failed to save collection');
              });
        });
    }
    document.querySelectorAll('.delete-data-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Delete this record?')) return;
            var id = btn.getAttribute('data-id');
            fetch('/api/sites/' + encodeURIComponent(slug) + '/data/' + id + '/delete', { method: 'POST' })
                .then(function(r) { return r.json(); })
                .then(function(d) { if (d.success) window.location.reload(); });
        });
    });
});
</script>
