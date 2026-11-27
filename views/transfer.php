<div class="dashboard-container">
    <div class="dashboard-header">
        <div>
            <h1>Expiring File Transfer</h1>
            <p class="text-muted">Upload any file (up to 50 MB) and get a clean, auto-expiring download link.</p>
        </div>
    </div>

    <div class="submission-card" style="padding:24px; max-width:620px;">
        <form id="transfer-form" enctype="multipart/form-data" style="display:grid; gap:12px;">
            <input type="file" name="file" required style="padding:10px; border:1px solid var(--border); border-radius:10px; background:var(--bg); font-size:13px;">
            <label style="display:grid; gap:4px; font-size:12px; font-weight:600; color:var(--fg-muted);">Link Expires In
                <select name="ttl" style="padding:9px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; background:var(--bg); color:var(--fg);">
                    <option value="1d">1 Day</option>
                    <option value="7d" selected>7 Days</option>
                    <option value="30d">30 Days</option>
                </select>
            </label>
            <button type="submit" id="transfer-btn" class="btn-primary btn-sm" style="justify-self:start;">Create Transfer Link</button>
            <p id="transfer-msg" style="margin:4px 0 0; font-size:13px;"></p>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('transfer-form');
    var btn = document.getElementById('transfer-btn');
    var msg = document.getElementById('transfer-msg');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            btn.disabled = true;
            btn.textContent = 'Uploading...';
            fetch('/api/transfer', { method: 'POST', body: new FormData(form) })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    btn.disabled = false;
                    btn.textContent = 'Create Transfer Link';
                    if (d.auth_required) {
                        window.location.href = d.login_url || '/register';
                        return;
                    }
                    if (d.success) {
                        msg.style.color = 'var(--accent)';
                        msg.innerHTML = 'Ready! Download link: <a href="' + d.url + '" target="_blank">' + d.url + '</a> (expires ' + d.expires_at + ')';
                    } else {
                        msg.style.color = '#dc2626';
                        msg.textContent = d.error || 'Upload failed.';
                    }
                });
        });
    }
});
</script>
