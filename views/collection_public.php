<div class="dashboard-container">
    <div class="dashboard-header">
        <div>
            <h1><?= htmlspecialchars($collection['title']) ?></h1>
            <?php if (!empty($collection['description'])): ?>
                <p class="text-muted"><?= htmlspecialchars($collection['description']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($collection['sites'])): ?>
        <div class="empty-inbox-card">
            <h3>No sites in this collection yet</h3>
        </div>
    <?php else: ?>
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap:18px;">
            <?php foreach ($collection['sites'] as $s): ?>
                <div class="submission-card" style="padding:20px;">
                    <h3 style="margin:0 0 6px; font-size:17px;"><?= htmlspecialchars($s['title'] ?: $s['slug']) ?></h3>
                    <p class="text-muted" style="font-size:12px; margin:0 0 14px; font-family:var(--font-mono);">/s/<?= htmlspecialchars($s['slug']) ?></p>
                    <a href="<?= url('s/' . $s['slug']) ?>" target="_blank" class="btn-primary btn-sm" style="align-self:flex-start;">Open Live Site &rarr;</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
