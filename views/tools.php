<div class="dashboard-container">
    <div class="dashboard-header">
        <div>
            <h1>Free Web &amp; HTML Tools</h1>
            <p class="text-muted">Instant browser-based utilities for creators, marketers, and developers — no sign-up required.</p>
        </div>
        <div class="inbox-header-actions">
            <a href="<?= url() ?>" class="btn-primary btn-sm">Launch a Site &rarr;</a>
        </div>
    </div>

    <div class="inbox-tabs" id="tools-tabs">
        <button type="button" class="inbox-tab active" data-tool="tool-seo">SEO Analyzer</button>
        <button type="button" class="inbox-tab" data-tool="tool-md">Markdown &rarr; HTML</button>
        <button type="button" class="inbox-tab" data-tool="tool-minify">HTML Minifier</button>
        <button type="button" class="inbox-tab" data-tool="tool-clean">HTML Optimizer (HTTPS / Clean)</button>
        <button type="button" class="inbox-tab" data-tool="tool-og">OG &amp; Favicon Generator</button>
        <button type="button" class="inbox-tab" data-tool="tool-grad">CSS Gradient</button>
    </div>

    <!-- 1. SEO Analyzer -->
    <div id="tool-seo" class="submission-card tool-panel" style="padding:22px;">
        <h3 style="margin:0 0 6px;">HTML SEO Analyzer</h3>
        <p class="text-muted" style="font-size:13px; margin:0 0 12px;">Paste your HTML below to check title, meta description, H1, Open Graph tags, and image alt coverage.</p>
        <textarea id="seo-html-in" rows="6" placeholder="<!DOCTYPE html><html><head><title>My Site</title>..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; margin-bottom:10px;"></textarea>
        <button type="button" id="run-seo-btn" class="btn-primary btn-sm" style="align-self:flex-start;">Analyze HTML</button>
        <div id="seo-results" style="margin-top:14px; font-size:13px;"></div>
    </div>

    <!-- 2. Markdown to HTML -->
    <div id="tool-md" class="submission-card tool-panel hidden" style="padding:22px;">
        <h3 style="margin:0 0 6px;">Markdown &rarr; HTML Converter</h3>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:14px; margin-top:12px;">
            <textarea id="md-in" rows="8" placeholder="# Hello PageDock&#10;&#10;Write **Markdown** here..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px;"></textarea>
            <textarea id="md-out" rows="8" readonly placeholder="HTML output..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; background:var(--bg-2);"></textarea>
        </div>
        <button type="button" id="copy-md-btn" class="btn-secondary btn-sm" style="align-self:flex-start; margin-top:10px;">Copy HTML</button>
    </div>

    <!-- 3. HTML Minifier -->
    <div id="tool-minify" class="submission-card tool-panel hidden" style="padding:22px;">
        <h3 style="margin:0 0 6px;">HTML Minifier</h3>
        <textarea id="min-in" rows="6" placeholder="Paste raw HTML to minify..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; margin-bottom:10px;"></textarea>
        <div style="display:flex; gap:10px; align-items:center;">
            <button type="button" id="run-min-btn" class="btn-primary btn-sm">Minify HTML</button>
            <span id="min-stats" style="font-size:12px; color:var(--fg-muted);"></span>
        </div>
        <textarea id="min-out" rows="6" readonly placeholder="Minified output..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; margin-top:10px; background:var(--bg-2);"></textarea>
    </div>

    <!-- 3b. HTML Optimizer (HTTPS Upgrader + Strip Empty Tags) -->
    <div id="tool-clean" class="submission-card tool-panel hidden" style="padding:22px;">
        <h3 style="margin:0 0 6px;">HTML Optimizer (HTTPS Upgrade &amp; Clean Empty Tags)</h3>
        <textarea id="opt-in" rows="6" placeholder="Paste HTML with http:// links or empty tags..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; margin-bottom:10px;"></textarea>
        <button type="button" id="run-opt-btn" class="btn-primary btn-sm" style="align-self:flex-start;">Optimize HTML</button>
        <textarea id="opt-out" rows="6" readonly placeholder="Optimized output..." style="width:100%; box-sizing:border-box; padding:10px; border:1px solid var(--border); border-radius:10px; font-family:var(--font-mono); font-size:12px; margin-top:10px; background:var(--bg-2);"></textarea>
    </div>

    <!-- 4. OG & Favicon Generator -->
    <div id="tool-og" class="submission-card tool-panel hidden" style="padding:22px;">
        <h3 style="margin:0 0 6px;">OG Meta &amp; Favicon Snippet Generator</h3>
        <div style="display:grid; gap:10px; margin-top:10px;">
            <input type="text" id="og-title" placeholder="Page Title" style="padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
            <input type="text" id="og-desc" placeholder="Meta Description" style="padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
            <input type="url" id="og-img" placeholder="https://example.com/share.png" style="padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
            <input type="url" id="og-fav" placeholder="https://example.com/favicon.png" style="padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px;">
        </div>
        <pre id="og-out" style="margin-top:12px; padding:12px; border-radius:10px; background:var(--bg-2); font-size:12px; overflow:auto;"></pre>
    </div>

    <!-- 5. CSS Gradient Generator -->
    <div id="tool-grad" class="submission-card tool-panel hidden" style="padding:22px;">
        <h3 style="margin:0 0 6px;">CSS Gradient Generator</h3>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center; margin:10px 0;">
            <label style="font-size:12px;">Color 1 <input type="color" id="grad-c1" value="#047857"></label>
            <label style="font-size:12px;">Color 2 <input type="color" id="grad-c2" value="#0d9488"></label>
            <label style="font-size:12px;">Angle <input type="range" id="grad-ang" min="0" max="360" value="135"></label>
        </div>
        <div id="grad-preview" style="height:100px; border-radius:12px; border:1px solid var(--border); margin-bottom:10px;"></div>
        <code id="grad-css" style="display:block; padding:10px; background:var(--bg-2); border-radius:8px; font-size:12px;"></code>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('#tools-tabs .inbox-tab').forEach(function(tab) {
        tab.addEventListener('click', function() {
            document.querySelectorAll('#tools-tabs .inbox-tab').forEach(function(t) { t.classList.remove('active'); });
            document.querySelectorAll('.tool-panel').forEach(function(p) { p.classList.add('hidden'); });
            tab.classList.add('active');
            document.getElementById(tab.getAttribute('data-tool')).classList.remove('hidden');
        });
    });

    document.getElementById('run-seo-btn').onclick = function() {
        var html = document.getElementById('seo-html-in').value;
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var checks = [
            ['Title tag (&lt;title&gt;)', !!(doc.querySelector('title') && doc.querySelector('title').textContent.trim())],
            ['Meta description', !!(doc.querySelector('meta[name="description"]')?.getAttribute('content'))],
            ['H1 heading', doc.querySelectorAll('h1').length >= 1],
            ['Open Graph title (og:title)', !!doc.querySelector('meta[property="og:title"]')],
            ['Open Graph image (og:image)', !!doc.querySelector('meta[property="og:image"]')],
            ['All images have alt text', Array.from(doc.querySelectorAll('img')).every(function(i){ return i.hasAttribute('alt'); })]
        ];
        var pass = checks.filter(function(c){ return c[1]; }).length;
        var out = '<p><strong>SEO Score: ' + Math.round((pass / checks.length) * 100) + '% (' + pass + '/' + checks.length + ')</strong></p><ul>';
        checks.forEach(function(c){ out += '<li>' + (c[1] ? 'PASS: ' : 'MISSING: ') + c[0] + '</li>'; });
        document.getElementById('seo-results').innerHTML = out + '</ul>';
    };

    var mdIn = document.getElementById('md-in');
    var mdOut = document.getElementById('md-out');
    function convertMd() {
        var s = mdIn.value
            .replace(/^### (.*)$/gm, '<h3>$1</h3>')
            .replace(/^## (.*)$/gm, '<h2>$1</h2>')
            .replace(/^# (.*)$/gm, '<h1>$1</h1>')
            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\*(.*?)\*/g, '<em>$1</em>')
            .replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2">$1</a>')
            .replace(/\n\n+/g, '</p><p>');
        mdOut.value = s ? '<p>' + s + '</p>' : '';
    }
    mdIn.addEventListener('input', convertMd);
    document.getElementById('copy-md-btn').onclick = function() {
        navigator.clipboard.writeText(mdOut.value);
    };

    document.getElementById('run-min-btn').onclick = function() {
        var raw = document.getElementById('min-in').value;
        var min = raw.replace(/<!--[\s\S]*?-->/g, '').replace(/\s+/g, ' ').replace(/>\s+</g, '><').trim();
        document.getElementById('min-out').value = min;
        document.getElementById('min-stats').textContent = raw.length + ' B -> ' + min.length + ' B';
    };

    document.getElementById('run-opt-btn').onclick = function() {
        var raw = document.getElementById('opt-in').value;
        var out = raw
            .replace(/\b(href|src)=["']http:\/\/([^"']+)["']/gi, '$1="https://$2"')
            .replace(/<(p|div|span|b|i|strong|em)\b[^>]*>\s*<\/\1>/gi, '');
        document.getElementById('opt-out').value = out;
    };

    function updateOg() {
        var t = document.getElementById('og-title').value || 'My Page';
        var d = document.getElementById('og-desc').value || 'Page description';
        var i = document.getElementById('og-img').value || 'https://example.com/og.png';
        var f = document.getElementById('og-fav').value || 'https://example.com/favicon.png';
        document.getElementById('og-out').textContent =
            '<title>' + t + '</title>\n<meta name="description" content="' + d + '">\n<meta property="og:title" content="' + t + '">\n<meta property="og:description" content="' + d + '">\n<meta property="og:image" content="' + i + '">\n<link rel="icon" href="' + f + '">';
    }
    ['og-title', 'og-desc', 'og-img', 'og-fav'].forEach(function(id){ document.getElementById(id).addEventListener('input', updateOg); });
    updateOg();

    function updateGrad() {
        var c1 = document.getElementById('grad-c1').value;
        var c2 = document.getElementById('grad-c2').value;
        var a = document.getElementById('grad-ang').value;
        var css = 'linear-gradient(' + a + 'deg, ' + c1 + ', ' + c2 + ')';
        document.getElementById('grad-preview').style.background = css;
        document.getElementById('grad-css').textContent = 'background: ' + css + ';';
    }
    ['grad-c1', 'grad-c2', 'grad-ang'].forEach(function(id){ document.getElementById(id).addEventListener('input', updateGrad); });
    updateGrad();
});
</script>
