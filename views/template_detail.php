<div class="template-detail-page">
    <nav class="detail-breadcrumbs" aria-label="Breadcrumb">
        <a href="/templates">Templates</a>
        <span>/</span>
        <a href="/templates?cat=<?= urlencode(strtolower($template['category'])) ?>"><?= htmlspecialchars($template['category']) ?></a>
        <span>/</span>
        <span class="crumb-current"><?= htmlspecialchars($template['title']) ?></span>
    </nav>

    <div class="detail-hero-card">
        <div class="detail-hero-main">
            <div class="detail-badges">
                <span class="template-cat-tag"><?= htmlspecialchars($template['category']) ?></span>
            </div>
            <h1><?= htmlspecialchars($template['title']) ?></h1>
            <p class="detail-desc"><?= htmlspecialchars($template['description']) ?></p>

            <div class="detail-actions">
                <button type="button" class="btn-sm btn-accent use-template-btn" data-slug="<?= htmlspecialchars($template['slug']) ?>">
                    Use Template &rarr;
                </button>
                <button type="button" class="btn-sm btn-ghost preview-modal-btn" data-slug="<?= htmlspecialchars($template['slug']) ?>" data-title="<?= htmlspecialchars($template['title']) ?>">
                    Full Screen Preview
                </button>
                <button type="button" id="detail-copy-html-btn" class="btn-sm btn-ghost" data-slug="<?= htmlspecialchars($template['slug']) ?>">
                    Copy HTML
                </button>
                <a href="/templates/<?= htmlspecialchars($template['slug']) ?>/preview" download="<?= htmlspecialchars($template['slug']) ?>.html" class="btn-sm btn-ghost">
                    Download .html
                </a>
            </div>
        </div>

        <div class="detail-stats-grid">
            <div class="detail-stat">
                <span class="stat-label">Sections</span>
                <strong class="stat-value"><?= (int)$meta['sections'] ?></strong>
            </div>
            <div class="detail-stat">
                <span class="stat-label">Forms</span>
                <strong class="stat-value"><?= (int)$meta['forms'] ?></strong>
            </div>
            <div class="detail-stat">
                <span class="stat-label">Bundle Size</span>
                <strong class="stat-value"><?= (int)$meta['size_kb'] ?> KB</strong>
            </div>
            <div class="detail-stat">
                <span class="stat-label">Fonts</span>
                <strong class="stat-value"><?= count($meta['fonts']) ?: 1 ?></strong>
            </div>
        </div>
    </div>

    <!-- Dual Desktop + Mobile Live Mockups -->
    <div class="detail-mockups-grid">
        <div class="detail-mockup-card detail-mockup-desktop">
            <div class="card-browser-mockup">
                <div class="mockup-dots">
                    <span class="m-dot dot-red"></span>
                    <span class="m-dot dot-yellow"></span>
                    <span class="m-dot dot-green"></span>
                </div>
                <span class="mockup-domain">Desktop (1280px) — <?= htmlspecialchars(preg_replace('#^https?://#', '', url('s/' . $template['slug']))) ?></span>
            </div>
            <div class="detail-iframe-box detail-desktop-box">
                <iframe class="detail-scaled-iframe"
                        data-base-width="1280"
                        src="/templates/<?= htmlspecialchars($template['slug']) ?>/preview?thumb=1"
                        title="<?= htmlspecialchars($template['title']) ?> desktop preview"
                        sandbox="allow-same-origin"></iframe>
            </div>
        </div>

        <div class="detail-mockup-card detail-mockup-mobile">
            <div class="card-browser-mockup">
                <div class="mockup-dots">
                    <span class="m-dot dot-red"></span>
                    <span class="m-dot dot-yellow"></span>
                    <span class="m-dot dot-green"></span>
                </div>
                <span class="mockup-domain">Mobile (390px)</span>
            </div>
            <div class="detail-iframe-box detail-mobile-box">
                <iframe class="detail-scaled-iframe"
                        data-base-width="390"
                        src="/templates/<?= htmlspecialchars($template['slug']) ?>/preview?thumb=1"
                        title="<?= htmlspecialchars($template['title']) ?> mobile preview"
                        sandbox="allow-same-origin"></iframe>
            </div>
        </div>
    </div>

    <!-- Design Tokens & Tags -->
    <div class="detail-tokens-grid">
        <div class="detail-token-card">
            <h3>Color Palette</h3>
            <?php if (!empty($meta['colors'])): ?>
                <div class="detail-swatches">
                    <?php foreach ($meta['colors'] as $hex): ?>
                        <div class="detail-swatch">
                            <span class="swatch-dot" style="background: <?= htmlspecialchars($hex) ?>;"></span>
                            <code><?= htmlspecialchars($hex) ?></code>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="token-empty">Uses system/inline styling.</p>
            <?php endif; ?>
        </div>

        <div class="detail-token-card">
            <h3>Typography &amp; Tags</h3>
            <div class="detail-fonts-row">
                <?php if (!empty($meta['fonts'])): ?>
                    <?php foreach ($meta['fonts'] as $font): ?>
                        <span class="font-chip"><?= htmlspecialchars($font) ?></span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span class="font-chip">System Sans</span>
                <?php endif; ?>
            </div>
            <div class="template-tags" style="margin-top: 12px; margin-bottom: 0;">
                <?php foreach ($template['tags'] as $tag): ?>
                    <a href="/templates?q=<?= urlencode($tag) ?>" class="t-tag">#<?= htmlspecialchars($tag) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Keep Browsing Related Templates -->
    <?php if (!empty($related)): ?>
        <section class="detail-related-section">
            <div class="detail-related-header">
                <h2>Keep browsing</h2>
                <a href="/templates" class="btn-sm btn-ghost">All templates &rarr;</a>
            </div>
            <div class="templates-grid">
                <?php foreach ($related as $r): ?>
                    <article class="template-card">
                        <a href="/templates/<?= htmlspecialchars($r['slug']) ?>" class="template-preview-box">
                            <div class="card-browser-mockup">
                                <div class="mockup-dots">
                                    <span class="m-dot dot-red"></span>
                                    <span class="m-dot dot-yellow"></span>
                                    <span class="m-dot dot-green"></span>
                                </div>
                                <span class="mockup-domain"><?= htmlspecialchars(preg_replace('#^https?://#', '', url('s/' . $r['slug']))) ?></span>
                            </div>
                            <div class="card-thumb-viewport">
                                <div class="card-thumb-fallback">
                                    <span class="visual-category-icon"><?= strtoupper(substr($r['category'], 0, 2)) ?></span>
                                    <span class="visual-template-title"><?= htmlspecialchars($r['title']) ?></span>
                                </div>
                                <iframe class="card-thumb-iframe"
                                        data-src="/templates/<?= htmlspecialchars($r['slug']) ?>/preview?thumb=1"
                                        title="<?= htmlspecialchars($r['title']) ?> preview"
                                        sandbox="allow-same-origin"
                                        tabindex="-1"
                                        aria-hidden="true"></iframe>
                            </div>
                        </a>
                        <div class="template-info">
                            <div class="template-title-row">
                                <h3><a href="/templates/<?= htmlspecialchars($r['slug']) ?>" class="template-title-link"><?= htmlspecialchars($r['title']) ?></a></h3>
                                <span class="template-cat-tag"><?= htmlspecialchars($r['category']) ?></span>
                            </div>
                            <p class="template-desc"><?= htmlspecialchars($r['description']) ?></p>
                            <div class="template-actions">
                                <button type="button" class="btn-sm btn-accent use-template-btn" data-slug="<?= htmlspecialchars($r['slug']) ?>">
                                    Use Template &rarr;
                                </button>
                                <a href="/templates/<?= htmlspecialchars($r['slug']) ?>" class="btn-sm btn-ghost template-details-link">
                                    Details
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<!-- Reuse Preview Modal on Detail Page -->
<div id="template-modal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="modal-template-title">
    <div class="modal-card template-modal-card">
        <div class="modal-header">
            <div class="modal-title-group">
                <h3 id="modal-template-title"><?= htmlspecialchars($template['title']) ?></h3>
                <span id="modal-template-tier" class="badge-pill desktop-only">Interactive Preview</span>
            </div>
            <div class="modal-viewport-controls desktop-only">
                <button type="button" class="m-viewport-btn active" data-width="100%" title="Desktop View">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/></svg>
                </button>
                <button type="button" class="m-viewport-btn" data-width="768px" title="Tablet View">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="12" x2="12.01" y1="18" y2="18"/></svg>
                </button>
                <button type="button" class="m-viewport-btn" data-width="375px" title="Mobile View">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="14" height="20" x="5" y="2" rx="2"/><path d="M12 18h.01"/></svg>
                </button>
            </div>
            <div class="modal-header-actions">
                <button type="button" id="modal-copy-link-btn" class="btn-sm btn-ghost desktop-only">Copy Link</button>
                <button type="button" id="modal-copy-html-btn" class="btn-sm btn-ghost desktop-only">Copy HTML</button>
                <a href="/templates/<?= htmlspecialchars($template['slug']) ?>/preview" id="modal-download-btn" class="btn-sm btn-ghost desktop-only" download="<?= htmlspecialchars($template['slug']) ?>.html">Download</a>
                <button type="button" id="modal-use-btn" class="btn-sm btn-accent" data-slug="<?= htmlspecialchars($template['slug']) ?>">Use Template &rarr;</button>
                <button type="button" class="modal-close" id="close-template-modal" aria-label="Close preview">&times;</button>
            </div>
        </div>
        <div class="modal-frame-wrapper">
            <iframe id="modal-preview-iframe" src="about:blank" class="modal-preview-frame"></iframe>
        </div>
    </div>
</div>
