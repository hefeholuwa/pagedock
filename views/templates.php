<div class="templates-header">
    <div class="templates-hero">
        <span class="badge">Free HTML Website Templates</span>
        <h1>Pick a design.<br><span class="accent-text">Go live in one click.</span></h1>
        <p class="templates-subtitle">
            Clean, mobile-ready starting points for small businesses, portfolios, restaurants, clinics, and product launches.
            Preview any layout, inspect its design tokens, and publish in seconds.
        </p>
    </div>

    <!-- Filter & Search Bar -->
    <div class="templates-filter-bar">
        <div class="category-pills" role="tablist" aria-label="Template categories">
            <button type="button" class="cat-pill active" data-cat="all">
                All <span class="cat-count"><?= count($templates) ?></span>
            </button>
            <?php foreach ($categories as $cat): ?>
                <button type="button" class="cat-pill" data-cat="<?= htmlspecialchars(strtolower($cat)) ?>">
                    <?= htmlspecialchars($cat) ?>
                    <span class="cat-count"><?= (int)($categoryCounts[$cat] ?? 0) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="templates-controls-right">
            <select id="template-sort" class="template-sort-select" aria-label="Sort templates">
                <option value="default">Featured</option>
                <option value="az">Name A–Z</option>
            </select>

            <div class="search-wrapper">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="template-search" placeholder="Search templates, tags..." class="search-input" aria-label="Search templates">
            </div>
        </div>
    </div>

    <div class="templates-count-indicator">
        Showing <span id="template-visible-count"><?= count($templates) ?></span> of <?= count($templates) ?> templates
    </div>
</div>

<!-- Templates Grid -->
<div class="templates-grid-container">
    <div class="templates-grid" id="templates-grid">
        <?php $idx = 0; foreach ($templates as $t): $idx++; ?>
            <article class="template-card"
                 data-index="<?= $idx ?>"
                 data-category="<?= htmlspecialchars(strtolower($t['category'])) ?>"
                 data-title="<?= htmlspecialchars(strtolower($t['title'])) ?>"
                 data-tags="<?= htmlspecialchars(strtolower(implode(' ', $t['tags']))) ?>"
                 data-slug="<?= htmlspecialchars($t['slug']) ?>">

                <div class="template-preview-box preview-trigger-area"
                     data-slug="<?= htmlspecialchars($t['slug']) ?>"
                     data-title="<?= htmlspecialchars($t['title']) ?>"
                     role="button"
                     tabindex="0"
                     aria-label="Preview <?= htmlspecialchars($t['title']) ?>">
                    <div class="card-browser-mockup">
                        <div class="mockup-dots">
                            <span class="m-dot dot-red"></span>
                            <span class="m-dot dot-yellow"></span>
                            <span class="m-dot dot-green"></span>
                        </div>
                        <span class="mockup-domain"><?= htmlspecialchars(preg_replace('#^https?://#', '', url('s/' . $t['slug']))) ?></span>
                    </div>
                    <div class="card-thumb-viewport">
                        <div class="card-thumb-fallback">
                            <span class="visual-category-icon"><?= strtoupper(substr($t['category'], 0, 2)) ?></span>
                            <span class="visual-template-title"><?= htmlspecialchars($t['title']) ?></span>
                        </div>
                        <iframe class="card-thumb-iframe"
                                data-src="/templates/<?= htmlspecialchars($t['slug']) ?>/preview?thumb=1"
                                title="<?= htmlspecialchars($t['title']) ?> preview"
                                sandbox="allow-same-origin"
                                tabindex="-1"
                                aria-hidden="true"></iframe>
                        <div class="card-preview-hover">
                            <span class="btn-preview-pill">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                Live Preview
                            </span>
                        </div>
                    </div>
                </div>

                <div class="template-info">
                    <div class="template-title-row">
                        <h3><a href="/templates/<?= htmlspecialchars($t['slug']) ?>" class="template-title-link"><?= htmlspecialchars($t['title']) ?></a></h3>
                        <span class="template-cat-tag"><?= htmlspecialchars($t['category']) ?></span>
                    </div>
                    <p class="template-desc"><?= htmlspecialchars($t['description']) ?></p>

                    <div class="template-tags" role="list" aria-label="Template tags">
                        <?php foreach ($t['tags'] as $tag): ?>
                            <button type="button" class="t-tag" data-tag="<?= htmlspecialchars(strtolower($tag)) ?>" title="Filter by #<?= htmlspecialchars($tag) ?>">#<?= htmlspecialchars($tag) ?></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="template-actions">
                        <button type="button" class="btn-sm btn-accent use-template-btn" data-slug="<?= htmlspecialchars($t['slug']) ?>">
                            Use Template &rarr;
                        </button>
                        <a href="/templates/<?= htmlspecialchars($t['slug']) ?>" class="btn-sm btn-ghost template-details-link">
                            Details
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <div id="templates-empty-state" class="templates-empty-state hidden">
        <p>No templates match your current filter.</p>
        <button type="button" id="btn-reset-template-filters" class="btn-sm btn-ghost">Reset filters</button>
    </div>

    <!-- Bottom Start From Scratch CTA -->
    <div class="templates-scratch-cta">
        <div class="scratch-cta-icon">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </div>
        <h3>Start from scratch instead?</h3>
        <p>Upload an HTML/ZIP bundle, import any live URL, or generate a layout with AI Prompt.</p>
        <div class="scratch-cta-actions">
            <a href="/" class="btn-sm btn-accent">New Project &rarr;</a>
            <a href="/tools" class="btn-sm btn-ghost">Free HTML Tools</a>
        </div>
    </div>
</div>

<!-- Template Interactive Preview Modal -->
<div id="template-modal" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="modal-template-title">
    <div class="modal-card template-modal-card">
        <div class="modal-header">
            <div class="modal-title-group">
                <h3 id="modal-template-title">Template Preview</h3>
                <span id="modal-template-tier" class="badge-pill desktop-only">Preview</span>
            </div>

            <!-- Viewport Resizers (Desktop/Tablet/Mobile) -->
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
                <button type="button" id="modal-copy-link-btn" class="btn-sm btn-ghost desktop-only" title="Copy shareable preview link">Copy Link</button>
                <button type="button" id="modal-copy-html-btn" class="btn-sm btn-ghost desktop-only" title="Copy template HTML">Copy HTML</button>
                <a href="#" id="modal-download-btn" class="btn-sm btn-ghost desktop-only" download>Download</a>
                <button type="button" id="modal-use-btn" class="btn-sm btn-accent">Use Template &rarr;</button>
                <button type="button" class="modal-close" id="close-template-modal" aria-label="Close preview">&times;</button>
            </div>
        </div>

        <div class="modal-frame-wrapper">
            <iframe id="modal-preview-iframe" src="about:blank" class="modal-preview-frame"></iframe>
        </div>
    </div>
</div>
