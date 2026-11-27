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
        <div class="inbox-header-actions">
            <a href="<?= url('s/' . $site['slug']) ?>" target="_blank" class="btn-secondary btn-sm">View Live Site</a>
        </div>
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
