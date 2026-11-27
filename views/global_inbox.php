<div class="dashboard-container">
    <div class="inbox-breadcrumb">
        <a href="<?= url('dashboard') ?>">&larr; Back to Dashboard</a>
        <span class="sep">/</span>
        <span class="current">Global Inbox</span>
    </div>

    <div class="dashboard-header">
        <div>
            <h1>Global Leads Inbox</h1>
            <p class="text-muted">All recent verified form submissions across your PageDock sites.</p>
        </div>
    </div>

    <?php if (empty($submissions)): ?>
        <div class="empty-inbox-card">
            <div class="empty-icon-box">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            </div>
            <h3>No leads yet</h3>
            <p>Submissions from any site's contact form will appear here in one unified feed.</p>
        </div>
    <?php else: ?>
        <div class="submissions-list">
            <?php foreach ($submissions as $sub): ?>
                <div class="submission-card">
                    <div class="sub-card-header">
                        <div class="sub-header-left">
                            <a href="<?= url('dashboard/forms/' . $sub['site_slug']) ?>" class="sub-form-tag" style="text-decoration:none;"><?= htmlspecialchars($sub['site_title'] ?: $sub['site_slug']) ?></a>
                            <span class="sub-form-tag" style="background:rgba(4,120,87,0.12); color:var(--accent);"><?= htmlspecialchars($sub['form_name'] ?: 'Contact') ?></span>
                            <span class="sub-date"><?= date('M j, Y g:i A', strtotime($sub['created_at'])) ?></span>
                        </div>
                        <div class="sub-header-actions">
                            <a href="<?= url('dashboard/forms/' . $sub['site_slug']) ?>" class="btn-icon" style="text-decoration:none;">Open Site Inbox &rarr;</a>
                        </div>
                    </div>
                    <div class="sub-fields-grid">
                        <?php foreach ($sub['data'] as $k => $v): ?>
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
