/**
 * PageDock Studio Pro Extensions
 * 1. Quick Finder Modal (Cmd/Ctrl+Shift+F or Cmd/Ctrl+K)
 * 2. Pre-Publish Layout & Overflow Check Modal (Desktop + 375px)
 * 3. Fullscreen Preview Toggle (Esc to exit)
 * 4. AI Edit / Chat Panel (BYOK: OpenAI, Anthropic, Gemini) with 1-Click Undo
 */
(function () {
    'use strict';

    const DEFAULT_MODELS = {
        openai: 'gpt-4o-mini',
        anthropic: 'claude-3-5-haiku-latest',
        gemini: 'gemini-2.5-flash'
    };

    const STORAGE_KEYS = {
        provider: 'pd_ai_provider',
        model: 'pd_ai_model',
        keyPrefix: 'pd_ai_key_'
    };

    let aiUndoStack = [];
    let qfSelectedIndex = 0;
    let qfCurrentItems = [];

    function getConfig() {
        return window.STUDIO_CONFIG || {};
    }

    function getAceEditor() {
        const container = document.getElementById('ace-editor-container');
        if (container && container.env && container.env.editor) {
            return container.env.editor;
        }
        if (typeof ace !== 'undefined' && container) {
            try {
                return ace.edit(container);
            } catch (err) {
                return null;
            }
        }
        return null;
    }

    function getEditorContent() {
        const ed = getAceEditor();
        if (ed) return ed.getValue();
        const ta = document.getElementById('fallback-textarea');
        if (ta) return ta.value;
        return getConfig().initialContent || '';
    }

    function setEditorContent(newHtml) {
        const ed = getAceEditor();
        if (ed) {
            const cursor = ed.getCursorPosition();
            ed.setValue(newHtml, -1);
            try {
                ed.moveCursorToPosition(cursor);
            } catch (err) {
                // ignore out-of-bounds cursor
            }
            ed.resize();
            return true;
        }
        const ta = document.getElementById('fallback-textarea');
        if (ta) {
            ta.value = newHtml;
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            return true;
        }
        return false;
    }

    function showProToast(message) {
        const toast = document.getElementById('studio-toast');
        const msgEl = document.getElementById('toast-message');
        if (toast && msgEl) {
            msgEl.textContent = message;
            toast.classList.add('show');
            clearTimeout(toast._pdProTimer);
            toast._pdProTimer = setTimeout(() => {
                toast.classList.remove('show');
            }, 2600);
        }
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function injectStyles() {
        if (document.getElementById('pd-editor-pro-styles')) return;
        const style = document.createElement('style');
        style.id = 'pd-editor-pro-styles';
        style.textContent = `
            .pd-pro-backdrop {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(11, 20, 17, 0.72);
                backdrop-filter: blur(4px);
                z-index: 99980;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .pd-pro-backdrop.open {
                display: flex;
            }
            .pd-pro-modal {
                background: #141a18;
                color: #eef5f1;
                border: 1px solid #2b3a33;
                border-radius: 14px;
                width: 100%;
                max-width: 640px;
                max-height: 82vh;
                display: flex;
                flex-direction: column;
                overflow: hidden;
                box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
                font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            }
            .pd-pro-modal-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 14px 18px;
                border-bottom: 1px solid #2b3a33;
                background: #0f1714;
            }
            .pd-pro-modal-title {
                font-size: 14px;
                font-weight: 700;
                color: #eef5f1;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .pd-pro-close {
                background: transparent;
                border: 1px solid #2b3a33;
                color: #93a59c;
                width: 28px;
                height: 28px;
                border-radius: 8px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 16px;
                line-height: 1;
            }
            .pd-pro-close:hover {
                color: #eef5f1;
                border-color: #3a4f45;
                background: #1c2521;
            }
            .pd-pro-body {
                padding: 16px 18px;
                overflow-y: auto;
                display: flex;
                flex-direction: column;
                gap: 12px;
            }
            .pd-pro-input, .pd-pro-select, .pd-pro-textarea {
                width: 100%;
                background: #0f1714;
                color: #eef5f1;
                border: 1px solid #2b3a33;
                border-radius: 10px;
                padding: 9px 12px;
                font-size: 13px;
                font-family: inherit;
                outline: none;
            }
            .pd-pro-input:focus, .pd-pro-select:focus, .pd-pro-textarea:focus {
                border-color: #10b981;
            }
            .pd-pro-textarea {
                min-height: 92px;
                resize: vertical;
                line-height: 1.5;
            }
            .pd-pro-btn {
                background: #1c2521;
                color: #eef5f1;
                border: 1px solid #2b3a33;
                border-radius: 9px;
                padding: 7px 13px;
                font-size: 12.5px;
                font-weight: 600;
                font-family: inherit;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                transition: background 0.15s ease, border-color 0.15s ease;
            }
            .pd-pro-btn:hover:not(:disabled) {
                background: #24312b;
                border-color: #3a4f45;
            }
            .pd-pro-btn:disabled {
                opacity: 0.45;
                cursor: not-allowed;
            }
            .pd-pro-btn-primary {
                background: #047857;
                border-color: #059669;
                color: #ffffff;
            }
            .pd-pro-btn-primary:hover:not(:disabled) {
                background: #065f46;
                border-color: #10b981;
            }
            .pd-qf-list {
                display: flex;
                flex-direction: column;
                gap: 4px;
                max-height: 360px;
                overflow-y: auto;
            }
            .pd-qf-item {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                width: 100%;
                text-align: left;
                background: #0f1714;
                border: 1px solid transparent;
                border-radius: 9px;
                padding: 9px 12px;
                color: #eef5f1;
                cursor: pointer;
                font-family: inherit;
                font-size: 13px;
            }
            .pd-qf-item:hover, .pd-qf-item.active {
                background: #1c2521;
                border-color: #10b981;
            }
            .pd-qf-badge {
                font-size: 10.5px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                padding: 2px 7px;
                border-radius: 999px;
                background: #20332b;
                color: #10b981;
                flex-shrink: 0;
            }
            .pd-qf-sub {
                font-size: 11.5px;
                color: #93a59c;
                font-family: 'JetBrains Mono', monospace;
            }
            .pd-lc-card {
                background: #0f1714;
                border: 1px solid #2b3a33;
                border-radius: 10px;
                padding: 12px 14px;
            }
            .pd-lc-card-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 6px;
                font-size: 13px;
                font-weight: 700;
            }
            .pd-lc-status {
                font-size: 11px;
                font-weight: 700;
                padding: 2px 8px;
                border-radius: 999px;
                text-transform: uppercase;
            }
            .pd-lc-pass {
                background: rgba(16, 185, 129, 0.16);
                color: #34d399;
                border: 1px solid rgba(16, 185, 129, 0.35);
            }
            .pd-lc-warn {
                background: rgba(245, 158, 11, 0.16);
                color: #fbbf24;
                border: 1px solid rgba(245, 158, 11, 0.35);
            }
            .pd-lc-fail {
                background: rgba(239, 68, 68, 0.16);
                color: #f87171;
                border: 1px solid rgba(239, 68, 68, 0.35);
            }
            .pd-lc-list {
                margin-top: 6px;
                padding-left: 16px;
                font-size: 12px;
                color: #93a59c;
                font-family: 'JetBrains Mono', monospace;
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            .pd-ai-row {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            .pd-ai-label {
                display: block;
                font-size: 11.5px;
                font-weight: 600;
                color: #93a59c;
                margin-bottom: 5px;
            }
            .pd-ai-status {
                font-size: 12.5px;
                padding: 9px 12px;
                border-radius: 9px;
                background: #0f1714;
                border: 1px solid #2b3a33;
                color: #93a59c;
                display: none;
            }
            .pd-ai-status.visible { display: block; }
            .pd-ai-status.error {
                border-color: rgba(239, 68, 68, 0.5);
                color: #fca5a5;
                background: rgba(127, 29, 29, 0.25);
            }
            .pd-ai-status.success {
                border-color: rgba(16, 185, 129, 0.5);
                color: #6ee7b7;
                background: rgba(6, 78, 59, 0.25);
            }
            body.pd-fullscreen-preview .studio-header,
            body.pd-fullscreen-preview .editor-pane,
            body.pd-fullscreen-preview .split-resizer,
            body.pd-fullscreen-preview .resizer {
                display: none !important;
            }
            body.pd-fullscreen-preview .preview-pane {
                position: fixed !important;
                inset: 0 !important;
                width: 100vw !important;
                height: 100vh !important;
                max-width: none !important;
                z-index: 9500 !important;
            }
            .pd-fs-exit-pill {
                display: none;
                position: fixed;
                bottom: 18px;
                right: 18px;
                z-index: 9600;
                background: #141a18;
                color: #eef5f1;
                border: 1px solid #2b3a33;
                border-radius: 999px;
                padding: 8px 14px;
                font-size: 12px;
                font-weight: 600;
                font-family: inherit;
                cursor: pointer;
                box-shadow: 0 10px 28px rgba(0, 0, 0, 0.35);
            }
            body.pd-fullscreen-preview .pd-fs-exit-pill {
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
        `;
        document.head.appendChild(style);
    }

    /* =========================================================================
     * 1. Quick Finder Modal (Cmd/Ctrl+Shift+F or Cmd/Ctrl+K)
     * ========================================================================= */
    function createQuickFinderModal() {
        if (document.getElementById('pd-quick-finder-modal')) return;
        const el = document.createElement('div');
        el.id = 'pd-quick-finder-modal';
        el.className = 'pd-pro-backdrop';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'Quick Finder');
        el.innerHTML = `
            <div class="pd-pro-modal" style="max-width:560px;">
                <div class="pd-pro-modal-header">
                    <span class="pd-pro-modal-title">Quick Finder</span>
                    <button type="button" class="pd-pro-close" id="pd-qf-close" aria-label="Close">&times;</button>
                </div>
                <div class="pd-pro-body">
                    <input type="text" id="pd-qf-input" class="pd-pro-input" placeholder="Search files, page headings, or editor actions..." autocomplete="off">
                    <div id="pd-qf-list" class="pd-qf-list"></div>
                </div>
            </div>
        `;
        document.body.appendChild(el);

        el.addEventListener('click', (e) => {
            if (e.target === el) closeQuickFinder();
        });
        document.getElementById('pd-qf-close').addEventListener('click', closeQuickFinder);

        const input = document.getElementById('pd-qf-input');
        input.addEventListener('input', () => {
            qfSelectedIndex = 0;
            renderQuickFinderList(input.value);
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (qfCurrentItems.length) {
                    qfSelectedIndex = (qfSelectedIndex + 1) % qfCurrentItems.length;
                    highlightQfItem();
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (qfCurrentItems.length) {
                    qfSelectedIndex = (qfSelectedIndex - 1 + qfCurrentItems.length) % qfCurrentItems.length;
                    highlightQfItem();
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (qfCurrentItems[qfSelectedIndex]) {
                    qfCurrentItems[qfSelectedIndex].run();
                    closeQuickFinder();
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeQuickFinder();
            }
        });
    }

    function collectQuickFinderItems() {
        const items = [];
        const files = Array.isArray(getConfig().files) ? getConfig().files : [];
        files.forEach((file) => {
            items.push({
                type: 'File',
                label: file,
                sub: 'Switch file tab',
                run: () => {
                    const tab = document.querySelector(`.file-tab[data-file="${CSS.escape(file)}"]`);
                    if (tab) tab.click();
                }
            });
        });

        const iframe = document.getElementById('preview-iframe');
        if (iframe) {
            try {
                const doc = iframe.contentDocument;
                if (doc) {
                    const headings = doc.querySelectorAll('h1, h2, h3, h4, h5, h6');
                    headings.forEach((h) => {
                        const txt = (h.textContent || '').trim();
                        if (!txt) return;
                        items.push({
                            type: h.tagName.toLowerCase(),
                            label: txt.slice(0, 72),
                            sub: 'Scroll to heading',
                            run: () => {
                                h.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                const prevOutline = h.style.outline;
                                h.style.outline = '2px solid #10b981';
                                setTimeout(() => { h.style.outline = prevOutline; }, 1400);
                            }
                        });
                    });
                }
            } catch (err) {
                // ignore cross-origin iframe access
            }
        }

        const actions = [
            { label: 'View: Split Mode', sub: 'Layout', run: () => document.querySelector('.layout-btn[data-layout="split"]')?.click() },
            { label: 'View: Code Only', sub: 'Layout', run: () => document.querySelector('.layout-btn[data-layout="code"]')?.click() },
            { label: 'View: Preview Only', sub: 'Layout', run: () => document.querySelector('.layout-btn[data-layout="preview"]')?.click() },
            { label: 'Toggle Edit Mode', sub: 'Action', run: () => document.getElementById('btn-edit-mode')?.click() },
            { label: 'Pre-Publish Layout Check', sub: 'Action', run: () => openLayoutCheckModal() },
            { label: 'Toggle Fullscreen Preview', sub: 'Action', run: () => toggleFullscreenPreview() },
            { label: 'AI Edit (BYOK)', sub: 'Action', run: () => openAiModal() },
            { label: 'Open Media Library', sub: 'Modal', run: () => document.getElementById('btn-media-modal')?.click() },
            { label: 'Open Version History', sub: 'Modal', run: () => document.getElementById('btn-history-modal')?.click() },
            { label: 'Open Keyboard Shortcuts', sub: 'Modal', run: () => document.getElementById('btn-shortcuts-modal')?.click() },
            { label: 'Save & Publish Site', sub: 'Action', run: () => document.getElementById('btn-save-publish')?.click() }
        ];
        actions.forEach((a) => items.push({ type: 'Action', label: a.label, sub: a.sub, run: a.run }));

        return items;
    }

    function highlightQfItem() {
        const nodes = document.querySelectorAll('#pd-qf-list .pd-qf-item');
        nodes.forEach((n, idx) => {
            n.classList.toggle('active', idx === qfSelectedIndex);
            if (idx === qfSelectedIndex) n.scrollIntoView({ block: 'nearest' });
        });
    }

    function renderQuickFinderList(query) {
        const listEl = document.getElementById('pd-qf-list');
        if (!listEl) return;
        const q = (query || '').trim().toLowerCase();
        const all = collectQuickFinderItems();
        qfCurrentItems = q
            ? all.filter((item) => item.label.toLowerCase().includes(q) || item.type.toLowerCase().includes(q) || item.sub.toLowerCase().includes(q))
            : all;

        if (!qfCurrentItems.length) {
            listEl.innerHTML = '<div style="padding:18px;text-align:center;color:#93a59c;font-size:13px;">No matching files, headings, or actions.</div>';
            return;
        }

        listEl.innerHTML = qfCurrentItems.map((item, idx) => `
            <button type="button" class="pd-qf-item ${idx === qfSelectedIndex ? 'active' : ''}" data-qf-idx="${idx}">
                <span style="display:flex;align-items:center;gap:8px;min-width:0;">
                    <span class="pd-qf-badge">${escapeHtml(item.type)}</span>
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(item.label)}</span>
                </span>
                <span class="pd-qf-sub">${escapeHtml(item.sub)}</span>
            </button>
        `).join('');

        listEl.querySelectorAll('.pd-qf-item').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.qfIdx);
                if (qfCurrentItems[idx]) {
                    qfCurrentItems[idx].run();
                    closeQuickFinder();
                }
            });
        });
    }

    function openQuickFinder() {
        createQuickFinderModal();
        const modal = document.getElementById('pd-quick-finder-modal');
        const input = document.getElementById('pd-qf-input');
        qfSelectedIndex = 0;
        input.value = '';
        renderQuickFinderList('');
        modal.classList.add('open');
        setTimeout(() => input.focus(), 20);
    }

    function closeQuickFinder() {
        const modal = document.getElementById('pd-quick-finder-modal');
        if (modal) modal.classList.remove('open');
    }

    /* =========================================================================
     * 2. Pre-Publish Layout & Overflow Check Modal
     * ========================================================================= */
    function createLayoutCheckModal() {
        if (document.getElementById('pd-layout-check-modal')) return;
        const el = document.createElement('div');
        el.id = 'pd-layout-check-modal';
        el.className = 'pd-pro-backdrop';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'Pre-Publish Layout Check');
        el.innerHTML = `
            <div class="pd-pro-modal">
                <div class="pd-pro-modal-header">
                    <span class="pd-pro-modal-title">Pre-Publish Layout &amp; Overflow Check</span>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <button type="button" class="pd-pro-btn" id="pd-lc-rerun">Re-run</button>
                        <button type="button" class="pd-pro-close" id="pd-lc-close" aria-label="Close">&times;</button>
                    </div>
                </div>
                <div class="pd-pro-body" id="pd-lc-results"></div>
            </div>
        `;
        document.body.appendChild(el);
        el.addEventListener('click', (e) => {
            if (e.target === el) el.classList.remove('open');
        });
        document.getElementById('pd-lc-close').addEventListener('click', () => el.classList.remove('open'));
        document.getElementById('pd-lc-rerun').addEventListener('click', runLayoutChecks);
    }

    function findOverflowingElements(doc, viewportWidth) {
        const offenders = [];
        const nodes = doc.querySelectorAll('body *');
        for (let i = 0; i < nodes.length && offenders.length < 6; i++) {
            const rect = nodes[i].getBoundingClientRect();
            if (rect.width > 0 && rect.right > viewportWidth + 1) {
                const idPart = nodes[i].id ? '#' + nodes[i].id : '';
                const clsPart = typeof nodes[i].className === 'string' && nodes[i].className.trim()
                    ? '.' + nodes[i].className.trim().split(/\s+/).slice(0, 2).join('.')
                    : '';
                offenders.push(`${nodes[i].tagName.toLowerCase()}${idPart}${clsPart} (right: ${Math.round(rect.right)}px)`);
            }
        }
        return offenders;
    }

    function runLayoutChecks() {
        const container = document.getElementById('pd-lc-results');
        if (!container) return;

        const iframe = document.getElementById('preview-iframe');
        const wrapper = document.getElementById('preview-wrapper');
        if (!iframe) {
            container.innerHTML = '<div class="pd-lc-card">Preview iframe not found.</div>';
            return;
        }

        let doc = null;
        try {
            doc = iframe.contentDocument;
        } catch (err) {
            doc = null;
        }

        if (!doc || !doc.documentElement) {
            container.innerHTML = '<div class="pd-lc-card">Cannot inspect preview document (not loaded or cross-origin).</div>';
            return;
        }

        // Desktop overflow check
        const desktopClientW = doc.documentElement.clientWidth || iframe.clientWidth || 1280;
        const desktopScrollW = doc.documentElement.scrollWidth;
        const desktopOverflow = desktopScrollW > desktopClientW + 1;
        const desktopOffenders = desktopOverflow ? findOverflowingElements(doc, desktopClientW) : [];

        // 375px mobile overflow check
        const prevIframeWidth = iframe.style.width;
        const prevIframeMinWidth = iframe.style.minWidth;
        const prevIframeMaxWidth = iframe.style.maxWidth;
        const prevWrapperWidth = wrapper ? wrapper.style.width : '';
        let mobileScrollW = 375;
        let mobileOverflow = false;
        let mobileOffenders = [];
        try {
            if (wrapper) wrapper.style.width = '375px';
            iframe.style.width = '375px';
            iframe.style.minWidth = '375px';
            iframe.style.maxWidth = '375px';
            void doc.documentElement.offsetWidth;
            mobileScrollW = doc.documentElement.scrollWidth;
            mobileOverflow = mobileScrollW > 376;
            if (mobileOverflow) {
                mobileOffenders = findOverflowingElements(doc, 375);
            }
        } finally {
            iframe.style.width = prevIframeWidth;
            iframe.style.minWidth = prevIframeMinWidth;
            iframe.style.maxWidth = prevIframeMaxWidth;
            if (wrapper) wrapper.style.width = prevWrapperWidth;
        }

        // Broken images (naturalWidth === 0)
        const imgs = Array.from(doc.querySelectorAll('img'));
        const brokenImgs = imgs.filter((img) => {
            const src = (img.getAttribute('src') || '').trim();
            if (!src) return true;
            return img.complete && img.naturalWidth === 0;
        }).map((img) => img.getAttribute('src') || '(empty src)');

        // Missing alt text
        const missingAlt = imgs.filter((img) => {
            const alt = img.getAttribute('alt');
            return alt === null || alt.trim() === '';
        }).map((img) => img.getAttribute('src') || '<img without src>');

        // Empty hrefs
        const links = Array.from(doc.querySelectorAll('a'));
        const emptyHrefs = links.filter((a) => {
            const href = (a.getAttribute('href') || '').trim();
            return href === '' || href === '#';
        }).map((a) => (a.textContent || '').trim().slice(0, 40) || '(unlabeled link)');

        const cards = [
            {
                title: `Desktop Horizontal Overflow (${desktopClientW}px)`,
                status: desktopOverflow ? 'fail' : 'pass',
                badge: desktopOverflow ? `Overflow (${desktopScrollW}px)` : 'Pass',
                items: desktopOffenders
            },
            {
                title: 'Mobile Horizontal Overflow (375px)',
                status: mobileOverflow ? 'fail' : 'pass',
                badge: mobileOverflow ? `Overflow (${mobileScrollW}px)` : 'Pass',
                items: mobileOffenders
            },
            {
                title: `Broken Images (${imgs.length} total)`,
                status: brokenImgs.length ? 'fail' : 'pass',
                badge: brokenImgs.length ? `${brokenImgs.length} Broken` : 'Pass',
                items: brokenImgs
            },
            {
                title: `Missing Image Alt Text (${imgs.length} images)`,
                status: missingAlt.length ? 'warn' : 'pass',
                badge: missingAlt.length ? `${missingAlt.length} Missing` : 'Pass',
                items: missingAlt
            },
            {
                title: `Empty or '#' Link Hrefs (${links.length} links)`,
                status: emptyHrefs.length ? 'warn' : 'pass',
                badge: emptyHrefs.length ? `${emptyHrefs.length} Empty` : 'Pass',
                items: emptyHrefs
            }
        ];

        container.innerHTML = cards.map((card) => `
            <div class="pd-lc-card">
                <div class="pd-lc-card-head">
                    <span>${escapeHtml(card.title)}</span>
                    <span class="pd-lc-status pd-lc-${card.status}">${escapeHtml(card.badge)}</span>
                </div>
                ${card.items.length ? `<ul class="pd-lc-list">${card.items.slice(0, 8).map((it) => `<li>${escapeHtml(it)}</li>`).join('')}</ul>` : ''}
            </div>
        `).join('');
    }

    function openLayoutCheckModal() {
        createLayoutCheckModal();
        document.getElementById('pd-layout-check-modal').classList.add('open');
        runLayoutChecks();
    }

    /* =========================================================================
     * 3. Fullscreen Preview Toggle
     * ========================================================================= */
    function ensureFullscreenExitButton() {
        if (document.getElementById('pd-fs-exit-btn')) return;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.id = 'pd-fs-exit-btn';
        btn.className = 'pd-fs-exit-pill';
        btn.textContent = 'Exit Fullscreen (Esc)';
        btn.addEventListener('click', () => setFullscreenPreview(false));
        document.body.appendChild(btn);
    }

    function setFullscreenPreview(enable) {
        ensureFullscreenExitButton();
        const isActive = Boolean(enable);
        document.body.classList.toggle('pd-fullscreen-preview', isActive);
        const btn = document.getElementById('btn-fullscreen-preview');
        if (btn) btn.classList.toggle('active', isActive);
        window.dispatchEvent(new Event('resize'));
    }

    function toggleFullscreenPreview() {
        setFullscreenPreview(!document.body.classList.contains('pd-fullscreen-preview'));
    }

    /* =========================================================================
     * 4. AI Edit / Chat Panel (BYOK)
     * ========================================================================= */
    function getSavedKey(provider) {
        return localStorage.getItem(STORAGE_KEYS.keyPrefix + provider) || '';
    }

    function createAiModal() {
        if (document.getElementById('pd-ai-modal')) return;
        const savedProvider = localStorage.getItem(STORAGE_KEYS.provider) || 'openai';
        const savedModel = localStorage.getItem(STORAGE_KEYS.model) || DEFAULT_MODELS[savedProvider];
        const savedKey = getSavedKey(savedProvider);

        const el = document.createElement('div');
        el.id = 'pd-ai-modal';
        el.className = 'pd-pro-backdrop';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'AI Edit BYOK');
        el.innerHTML = `
            <div class="pd-pro-modal">
                <div class="pd-pro-modal-header">
                    <span class="pd-pro-modal-title">AI Edit (Bring Your Own Key)</span>
                    <button type="button" class="pd-pro-close" id="pd-ai-close" aria-label="Close">&times;</button>
                </div>
                <div class="pd-pro-body">
                    <div class="pd-ai-row">
                        <div>
                            <label class="pd-ai-label" for="pd-ai-provider">Provider</label>
                            <select id="pd-ai-provider" class="pd-pro-select">
                                <option value="openai">OpenAI</option>
                                <option value="anthropic">Anthropic</option>
                                <option value="gemini">Google Gemini</option>
                            </select>
                        </div>
                        <div>
                            <label class="pd-ai-label" for="pd-ai-model">Model</label>
                            <input type="text" id="pd-ai-model" class="pd-pro-input" placeholder="Model ID">
                        </div>
                    </div>

                    <div>
                        <label class="pd-ai-label" for="pd-ai-key">API Key (stored locally in your browser)</label>
                        <div style="display:flex;gap:8px;">
                            <input type="password" id="pd-ai-key" class="pd-pro-input" placeholder="Paste your API key...">
                            <button type="button" class="pd-pro-btn" id="pd-ai-save-key">Save Key</button>
                        </div>
                    </div>

                    <div>
                        <label class="pd-ai-label" for="pd-ai-prompt">Edit Instruction</label>
                        <textarea id="pd-ai-prompt" class="pd-pro-textarea" placeholder="Describe what to change in the current HTML file..."></textarea>
                    </div>

                    <div id="pd-ai-status" class="pd-ai-status"></div>

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                        <button type="button" class="pd-pro-btn" id="pd-ai-undo-btn" disabled>Undo Last AI Edit</button>
                        <button type="button" class="pd-pro-btn pd-pro-btn-primary" id="pd-ai-submit-btn">Apply AI Edit</button>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(el);

        const providerEl = document.getElementById('pd-ai-provider');
        const modelEl = document.getElementById('pd-ai-model');
        const keyEl = document.getElementById('pd-ai-key');
        const promptEl = document.getElementById('pd-ai-prompt');
        const statusEl = document.getElementById('pd-ai-status');
        const undoBtn = document.getElementById('pd-ai-undo-btn');
        const submitBtn = document.getElementById('pd-ai-submit-btn');

        providerEl.value = savedProvider;
        modelEl.value = savedModel;
        keyEl.value = savedKey;

        providerEl.addEventListener('change', () => {
            const p = providerEl.value;
            localStorage.setItem(STORAGE_KEYS.provider, p);
            modelEl.value = DEFAULT_MODELS[p] || '';
            localStorage.setItem(STORAGE_KEYS.model, modelEl.value);
            keyEl.value = getSavedKey(p);
        });

        modelEl.addEventListener('change', () => {
            localStorage.setItem(STORAGE_KEYS.model, modelEl.value.trim());
        });

        document.getElementById('pd-ai-save-key').addEventListener('click', () => {
            const p = providerEl.value;
            const k = keyEl.value.trim();
            if (!k) {
                localStorage.removeItem(STORAGE_KEYS.keyPrefix + p);
                setAiStatus(statusEl, 'Cleared saved key for ' + p + '.', 'success');
                return;
            }
            localStorage.setItem(STORAGE_KEYS.keyPrefix + p, k);
            setAiStatus(statusEl, 'API key saved in localStorage for ' + p + '.', 'success');
        });

        undoBtn.addEventListener('click', () => {
            if (!aiUndoStack.length) return;
            const prevHtml = aiUndoStack.pop();
            setEditorContent(prevHtml);
            undoBtn.disabled = aiUndoStack.length === 0;
            setAiStatus(statusEl, 'Reverted last AI edit.', 'success');
            showProToast('Reverted last AI edit');
        });

        submitBtn.addEventListener('click', async () => {
            const slug = getConfig().slug;
            const provider = providerEl.value;
            const model = modelEl.value.trim() || DEFAULT_MODELS[provider];
            const apiKey = keyEl.value.trim() || getSavedKey(provider);
            const prompt = promptEl.value.trim();

            if (!apiKey) {
                setAiStatus(statusEl, 'Please enter and save your API key first.', 'error');
                return;
            }
            if (!prompt) {
                setAiStatus(statusEl, 'Please enter an edit instruction.', 'error');
                return;
            }
            if (!slug) {
                setAiStatus(statusEl, 'Missing site slug in STUDIO_CONFIG.', 'error');
                return;
            }

            localStorage.setItem(STORAGE_KEYS.provider, provider);
            localStorage.setItem(STORAGE_KEYS.model, model);
            localStorage.setItem(STORAGE_KEYS.keyPrefix + provider, apiKey);

            const currentHtml = getEditorContent();
            submitBtn.disabled = true;
            submitBtn.textContent = 'Generating...';
            setAiStatus(statusEl, 'Sending request to ' + provider + ' (' + model + ')...', '');

            try {
                const res = await fetch('/api/editor/' + encodeURIComponent(slug) + '/ai', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        provider: provider,
                        api_key: apiKey,
                        model: model,
                        prompt: prompt,
                        html: currentHtml,
                        selected_html: ''
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success || typeof data.html !== 'string') {
                    const errMsg = data.error || data.message || ('Request failed (' + res.status + ')');
                    setAiStatus(statusEl, errMsg, 'error');
                    return;
                }

                aiUndoStack.push(currentHtml);
                undoBtn.disabled = false;
                setEditorContent(data.html);
                setAiStatus(statusEl, data.summary || 'AI edit applied to editor.', 'success');
                showProToast('AI edit applied');
            } catch (err) {
                setAiStatus(statusEl, 'Network error: ' + err.message, 'error');
            } finally {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Apply AI Edit';
            }
        });

        el.addEventListener('click', (e) => {
            if (e.target === el) el.classList.remove('open');
        });
        document.getElementById('pd-ai-close').addEventListener('click', () => el.classList.remove('open'));
    }

    function setAiStatus(el, msg, kind) {
        if (!el) return;
        el.textContent = msg;
        el.className = 'pd-ai-status visible' + (kind ? ' ' + kind : '');
    }

    function openAiModal() {
        createAiModal();
        document.getElementById('pd-ai-modal').classList.add('open');
        setTimeout(() => document.getElementById('pd-ai-prompt')?.focus(), 20);
    }

    /* =========================================================================
     * Initialization & Global Hotkeys
     * ========================================================================= */
    document.addEventListener('DOMContentLoaded', () => {
        injectStyles();

        document.getElementById('btn-quick-finder')?.addEventListener('click', openQuickFinder);
        document.getElementById('btn-layout-check')?.addEventListener('click', openLayoutCheckModal);
        document.getElementById('btn-fullscreen-preview')?.addEventListener('click', toggleFullscreenPreview);
        document.getElementById('btn-ai-edit')?.addEventListener('click', openAiModal);

        document.addEventListener('keydown', (e) => {
            const mod = e.metaKey || e.ctrlKey;
            const key = (e.key || '').toLowerCase();

            if (mod && ((e.shiftKey && key === 'f') || (!e.shiftKey && key === 'k'))) {
                e.preventDefault();
                openQuickFinder();
                return;
            }

            if (key === 'escape') {
                const qf = document.getElementById('pd-quick-finder-modal');
                const lc = document.getElementById('pd-layout-check-modal');
                const ai = document.getElementById('pd-ai-modal');
                if (qf && qf.classList.contains('open')) {
                    closeQuickFinder();
                    return;
                }
                if (lc && lc.classList.contains('open')) {
                    lc.classList.remove('open');
                    return;
                }
                if (ai && ai.classList.contains('open')) {
                    ai.classList.remove('open');
                    return;
                }
                if (document.body.classList.contains('pd-fullscreen-preview')) {
                    setFullscreenPreview(false);
                }
            }
        });
    });
})();
