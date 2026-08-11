<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PDF → Gambar Converter</title>
<style>
  :root {
    --bg: #0f172a;
    --panel: #1e293b;
    --panel-2: #273449;
    --border: #334155;
    --text: #e2e8f0;
    --muted: #94a3b8;
    --accent: #38bdf8;
    --accent-2: #0ea5e9;
    --green: #34d399;
    --red: #f87171;
    --amber: #fbbf24;
    --radius: 14px;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: "Segoe UI", system-ui, -apple-system, Roboto, sans-serif;
    background: radial-gradient(1200px 600px at 50% -10%, #1e3a5f 0%, var(--bg) 55%);
    color: var(--text);
    min-height: 100vh;
    padding: 24px 16px 64px;
  }
  .wrap { max-width: 1080px; margin: 0 auto; }
  header { text-align: center; margin-bottom: 28px; }
  header h1 { font-size: 1.9rem; letter-spacing: -0.5px; }
  header h1 span { color: var(--accent); }
  header p { color: var(--muted); margin-top: 6px; }

  .card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 10px 30px rgba(0,0,0,.35);
  }
  .card h2 {
    font-size: .95rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--accent);
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  /* Tabs */
  .tabs { display: flex; gap: 8px; margin-bottom: 16px; }
  .tab {
    flex: 1;
    padding: 11px;
    text-align: center;
    background: var(--panel-2);
    color: var(--muted);
    border: 1px solid var(--border);
    border-radius: 10px;
    cursor: pointer;
    font-weight: 600;
    font-size: .92rem;
    transition: all .15s ease;
  }
  .tab:hover { border-color: var(--accent-2); color: var(--text); }
  .tab.active { background: linear-gradient(135deg, var(--accent-2), var(--accent)); color: #06222e; border-color: transparent; }
  .tab-pane { display: none; }
  .tab-pane.active { display: block; }

  /* Dropzone */
  #dropzone {
    border: 2px dashed var(--border);
    border-radius: 12px;
    padding: 42px 20px;
    text-align: center;
    cursor: pointer;
    transition: all .2s ease;
    color: var(--muted);
  }
  #dropzone:hover, #dropzone.drag {
    border-color: var(--accent);
    background: rgba(56,189,248,.06);
    color: var(--text);
  }
  #dropzone .icon { font-size: 2.6rem; display: block; margin-bottom: 8px; }
  #dropzone strong { color: var(--accent); }

  /* URL input */
  .url-row { display: flex; gap: 10px; }
  .url-row input {
    flex: 1;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    font-size: .95rem;
    outline: none;
  }
  .url-row input:focus { border-color: var(--accent); }

  .file-meta {
    margin-top: 12px;
    font-size: .9rem;
    color: var(--muted);
    display: none;
  }
  .file-meta.show { display: block; }
  .file-meta b { color: var(--text); }

  /* Options */
  .opt-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; }
  .opt label { display: block; font-size: .82rem; color: var(--muted); margin-bottom: 6px; font-weight: 600; }
  .opt select, .opt input {
    width: 100%;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    font-size: .95rem;
    outline: none;
  }
  .opt select:focus, .opt input:focus { border-color: var(--accent); }
  .radio-row { display: flex; gap: 10px; margin-top: 6px; }
  .radio-row label {
    display: flex; align-items: center; gap: 6px;
    padding: 9px 14px;
    border: 1px solid var(--border);
    border-radius: 10px;
    cursor: pointer;
    color: var(--muted);
    font-weight: 600;
    font-size: .88rem;
    margin: 0;
  }
  .radio-row label input { width: auto; accent-color: var(--accent); }
  .radio-row label:has(input:checked) { border-color: var(--accent); color: var(--text); background: rgba(56,189,248,.08); }

  /* Buttons */
  .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 22px;
    border: none;
    border-radius: 10px;
    font-size: .98rem;
    font-weight: 700;
    cursor: pointer;
    transition: transform .1s ease, filter .15s ease;
  }
  .btn:active { transform: translateY(1px); }
  .btn-primary { background: linear-gradient(135deg, var(--accent-2), var(--accent)); color: #06222e; }
  .btn-primary:hover { filter: brightness(1.08); }
  .btn-primary:disabled { opacity: .55; cursor: not-allowed; }
  .btn-green { background: linear-gradient(135deg, #059669, var(--green)); color: #052e1c; }
  .btn-green:hover { filter: brightness(1.08); }
  .btn-green:disabled { opacity: .55; cursor: not-allowed; }
  .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
  .btn-outline:hover { border-color: var(--accent); color: var(--accent); }
  .btn-block { width: 100%; }
  .action-row { margin-top: 16px; text-align: center; }

  /* Progress */
  #progress-wrap { display: none; margin-top: 16px; }
  #progress-wrap.show { display: block; }
  .progress-track { background: var(--panel-2); border-radius: 999px; height: 10px; overflow: hidden; }
  .progress-bar {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, var(--accent-2), var(--accent));
    border-radius: 999px;
    transition: width .25s ease;
  }
  #progress-label { font-size: .85rem; color: var(--muted); margin-top: 8px; text-align: center; }

  /* Messages */
  .msg { display: none; padding: 12px 14px; border-radius: 10px; font-size: .92rem; margin-top: 14px; }
  .msg.show { display: block; }
  .msg.error { background: rgba(248,113,113,.12); border: 1px solid rgba(248,113,113,.4); color: var(--red); }
  .msg.info { background: rgba(56,189,248,.1); border: 1px solid rgba(56,189,248,.35); color: var(--accent); }

  /* Results */
  #results { display: none; }
  #results.show { display: block; }
  .results-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
  .results-head h2 { margin: 0; }
  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 16px;
  }
  .tile {
    background: var(--panel-2);
    border: 1px solid var(--border);
    border-radius: 12px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }
  .tile .thumb { position: relative; background: #0b1220; }
  .tile img { width: 100%; display: block; max-height: 300px; object-fit: contain; }
  .tile .meta {
    padding: 10px 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }
  .tile .meta .name { font-size: .8rem; color: var(--muted); }
  .tile .meta .size { font-size: .75rem; color: var(--muted); }
  .tile .dl {
    padding: 9px 12px;
    text-align: center;
    background: var(--panel);
    border-top: 1px solid var(--border);
    color: var(--accent);
    font-weight: 600;
    font-size: .85rem;
    cursor: pointer;
    text-decoration: none;
  }
  .tile .dl:hover { background: var(--panel-2); }

  footer { text-align: center; color: var(--muted); font-size: .8rem; margin-top: 32px; }

  /* small screens */
  @media (max-width: 560px) {
    .url-row { flex-direction: column; }
    .results-head .btn { width: 100%; }
  }
</style>
</head>
<body>
<div class="wrap">

  <header>
    <h1>📄 → 🖼️ <span>PDF to Image</span></h1>
    <p>Konversi file PDF menjadi gambar PNG/JPEG — via <strong>upload file</strong> atau <strong>link URL</strong>. Semua diproses di browser Anda, tanpa mengirim data ke server.</p>
  </header>

  <!-- Sumber PDF -->
  <div class="card">
    <h2>📥 1. Sumber PDF</h2>
    <div class="tabs">
      <div class="tab active" data-tab="upload">📤 Upload File</div>
      <div class="tab" data-tab="url">🔗 Dari URL Internet</div>
    </div>

    <div class="tab-pane active" id="pane-upload">
      <div id="dropzone">
        <span class="icon">📄</span>
        <strong>Klik / tarik &amp; lepas</strong> file PDF di sini
        <br><small>Format .pdf, maks 100 MB</small>
      </div>
      <input type="file" id="file-input" accept="application/pdf,.pdf" hidden>
      <div class="file-meta" id="file-meta"></div>
    </div>

    <div class="tab-pane" id="pane-url">
      <div class="url-row">
        <input type="url" id="url-input" placeholder="https://contoh.com/dokumen.pdf" spellcheck="false">
        <button class="btn btn-primary" id="fetch-url-btn">Ambil</button>
      </div>
      <p style="color:var(--muted);font-size:.82rem;margin-top:8px">
        ⚠️ Catatan: Beberapa situs tidak mengizinkan akses lintas-domain (CORS). Bila gagal, gunakan versi
        <a href="server/convert.php" style="color:var(--accent)">server/convert.php</a> yang memproses URL di sisi server.
      </p>
    </div>

    <div class="msg info" id="source-msg"></div>
  </div>

  <!-- Pengaturan -->
  <div class="card">
    <h2>⚙️ 2. Pengaturan Konversi</h2>
    <div class="opt-grid">
      <div class="opt">
        <label>Format Gambar</label>
        <div class="radio-row">
          <label><input type="radio" name="format" value="png" checked> PNG</label>
          <label><input type="radio" name="format" value="jpeg"> JPEG</label>
        </div>
      </div>
      <div class="opt">
        <label>Resolusi (DPI)</label>
        <select id="scale">
          <option value="1">72 DPI (1x)</option>
          <option value="1.5">108 DPI (1.5x)</option>
          <option value="2" selected>144 DPI (2x)</option>
          <option value="3">216 DPI (3x)</option>
          <option value="4">288 DPI (4x)</option>
        </select>
      </div>
      <div class="opt">
        <label>Halaman</label>
        <input type="text" id="pages" placeholder="all (atau 1-5, 1,3,5)">
      </div>
    </div>
    <div class="action-row">
      <button class="btn btn-primary btn-block" id="convert-btn" disabled>⚡ Konversi Sekarang</button>
    </div>

    <div id="progress-wrap">
      <div class="progress-track"><div class="progress-bar" id="progress-bar"></div></div>
      <div id="progress-label">Memulai...</div>
    </div>

    <div class="msg error" id="error-msg"></div>
  </div>

  <!-- Hasil -->
  <div class="card" id="results">
    <div class="results-head">
      <h2>🖼️ 3. Hasil Konversi</h2>
      <button class="btn btn-green" id="zip-btn">📦 Download Semua (ZIP)</button>
    </div>
    <div class="grid" id="grid"></div>
  </div>

  <footer>
    Dibuat dengan <a href="https://mozilla.github.io/pdf.js/" target="_blank" style="color:var(--accent)">pdf.js</a> (Mozilla) · &copy; <span id="year"></span>
  </footer>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script>
(function () {
  'use strict';

  document.getElementById('year').textContent = new Date().getFullYear();

  const pdfjsLib = window['pdfjs-dist/build/pdf'] || window.pdfjsLib;
  pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

  // ---------- State ----------
  let pdfDoc = null;      // objek pdf.js
  let sourceName = '';
  let sourceType = '';    // 'file' | 'url'
  let results = [];       // [{dataUrl, name, size}]

  // ---------- Element refs ----------
  const $ = (id) => document.getElementById(id);
  const dropzone = $('dropzone'), fileInput = $('file-input'), fileMeta = $('file-meta');
  const urlInput = $('url-input'), fetchUrlBtn = $('fetch-url-btn');
  const convertBtn = $('convert-btn'), progressWrap = $('progress-wrap');
  const progressBar = $('progress-bar'), progressLabel = $('progress-label');
  const errorMsg = $('error-msg'), sourceMsg = $('source-msg');
  const resultsCard = $('results'), grid = $('grid'), zipBtn = $('zip-btn');

  // ---------- Tabs ----------
  document.querySelectorAll('.tab').forEach(tab => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
      document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
      tab.classList.add('active');
      $('pane-' + tab.dataset.tab).classList.add('active');
    });
  });

  // ---------- Upload ----------
  dropzone.addEventListener('click', () => fileInput.click());
  ['dragenter', 'dragover'].forEach(ev => dropzone.addEventListener(ev, e => {
    e.preventDefault(); dropzone.classList.add('drag');
  }));
  ['dragleave', 'drop'].forEach(ev => dropzone.addEventListener(ev, e => {
    e.preventDefault(); dropzone.classList.remove('drag');
  }));
  dropzone.addEventListener('drop', e => {
    if (e.dataTransfer.files.length) loadFile(e.dataTransfer.files[0]);
  });
  fileInput.addEventListener('change', () => {
    if (fileInput.files.length) loadFile(fileInput.files[0]);
  });

  function loadFile(file) {
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
      showError('File harus berformat PDF.');
      return;
    }
    if (file.size > 100 * 1024 * 1024) { showError('Ukuran file maksimal 100 MB.'); return; }

    const reader = new FileReader();
    reader.onload = async () => {
      try {
        // Validasi magic bytes %PDF
        const buf = new Uint8Array(reader.result);
        const magic = String.fromCharCode(buf[0], buf[1], buf[2], buf[3]);
        if (magic !== '%PDF') { showError('File bukan PDF yang valid.'); return; }

        pdfDoc = await pdfjsLib.getDocument({ data: buf }).promise;
        sourceName = file.name;
        sourceType = 'file';
        fileMeta.innerHTML = `<b>${escapeHtml(file.name)}</b> · ${formatBytes(file.size)} · ${pdfDoc.numPages} halaman ✓`;
        fileMeta.classList.add('show');
        convertBtn.disabled = false;
        clearMsg();
      } catch (err) {
        showError('Gagal membaca PDF: ' + err.message);
      }
    };
    reader.readAsArrayBuffer(file);
  }

  // ---------- URL ----------
  fetchUrlBtn.addEventListener('click', loadFromUrl);
  urlInput.addEventListener('keydown', e => { if (e.key === 'Enter') loadFromUrl(); });

  async function loadFromUrl() {
    const url = urlInput.value.trim();
    if (!url) { showError('Masukkan URL PDF terlebih dahulu.'); return; }
    if (!/^https?:\/\//i.test(url)) { showError('URL harus diawali http:// atau https://'); return; }
    clearMsg();
    showProgress(true, 0, 'Mengunduh PDF...');

    try {
      // Opsi fetch: tipe sebagai blob
      const resp = await fetch(url, { mode: 'cors' });
      if (!resp.ok) throw new Error('HTTP ' + resp.status);
      const blob = await resp.blob();
      const buf = new Uint8Array(await blob.arrayBuffer());
      const magic = String.fromCharCode(buf[0], buf[1], buf[2], buf[3]);
      if (magic !== '%PDF') throw new Error('Konten URL bukan PDF.');

      pdfDoc = await pdfjsLib.getDocument({ data: buf }).promise;
      sourceName = url.split('/').pop() || 'url.pdf';
      sourceType = 'url';
      sourceMsg.textContent = `✓ PDF dimuat dari URL: ${url} (${pdfDoc.numPages} halaman).`;
      sourceMsg.className = 'msg info show';
      convertBtn.disabled = false;
      showProgress(false);
    } catch (err) {
      showError('Gagal mengambil PDF dari URL. ' +
        '(Mungkin situs memblokir CORS. Gunakan server/convert.php untuk URL.) Detail: ' + err.message);
      showProgress(false);
    }
  }

  // ---------- Convert ----------
  convertBtn.addEventListener('click', convert);

  async function convert() {
    if (!pdfDoc) { showError('Pilih PDF dulu (upload atau URL).'); return; }

    const format = document.querySelector('input[name="format"]:checked').value;
    const scale = parseFloat($('scale').value) || 2;
    const pagesInput = $('pages').value.trim();
    const pageNums = parsePages(pagesInput, pdfDoc.numPages);

    if (!pageNums) { showError('Format halaman tidak valid. Contoh: all, 1-5, atau 1,3,5'); return; }

    convertBtn.disabled = true;
    zipBtn.disabled = true;
    resultsCard.classList.remove('show');
    grid.innerHTML = '';
    results = [];
    clearMsg();
    showProgress(true, 0, 'Menyiapkan renderer...');

    const isPng = format === 'png';
    const jpegQuality = 0.92;

    try {
      for (let i = 0; i < pageNums.length; i++) {
        const num = pageNums[i];
        showProgress(i / pageNums.length, `Merender halaman ${num} / ${pdfDoc.numPages}...`);

        const page = await pdfDoc.getPage(num);
        const viewport = page.getViewport({ scale });

        // Render dalam ukuran asli (bukan retina) lalu downscale agar gambar tajam & ukuran wajar
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        const ctx = canvas.getContext('2d');

        await page.render({ canvasContext: ctx, viewport, background: '#ffffff' }).promise;

        const dataUrl = canvas.toDataURL(isPng ? 'image/png' : 'image/jpeg', jpegQuality);
        const label = `${stripExt(sourceName)}_halaman_${num}.${isPng ? 'png' : 'jpg'}`;
        const size = Math.round((dataUrl.length - dataUrl.indexOf(',') - 1) * 0.75); // perkiraan byte
        results.push({ dataUrl, name: label, size });
      }

      renderResults();
      showProgress(false);
      zipBtn.disabled = false;
    } catch (err) {
      showError('Terjadi kesalahan saat merender: ' + err.message);
      showProgress(false);
    } finally {
      convertBtn.disabled = false;
    }
  }

  function renderResults() {
    grid.innerHTML = '';
    results.forEach((r, idx) => {
      const tile = document.createElement('div');
      tile.className = 'tile';
      tile.innerHTML = `
        <div class="thumb"><img src="${r.dataUrl}" alt="${r.name}"></div>
        <div class="meta">
          <span class="name" title="${r.name}">${escapeHtml(r.name)}</span>
          <span class="size">${formatBytes(r.size)}</span>
        </div>
        <a class="dl" download="${r.name}" href="${r.dataUrl}">⬇ Download</a>`;
      grid.appendChild(tile);
    });
    resultsCard.classList.add('show');
    resultsCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ---------- ZIP ----------
  zipBtn.addEventListener('click', async () => {
    if (!results.length) return;
    zipBtn.disabled = true;
    zipBtn.textContent = '⏳ Membuat ZIP...';
    try {
      const zip = new JSZip();
      results.forEach(r => zip.file(r.name, r.dataUrl.split(',')[1], { base64: true }));
      const blob = await zip.generateAsync({ type: 'blob' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `${stripExt(sourceName)}_images.zip`;
      document.body.appendChild(a);
      a.click();
      setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    } catch (err) {
      showError('Gagal membuat ZIP: ' + err.message);
    } finally {
      zipBtn.textContent = '📦 Download Semua (ZIP)';
      zipBtn.disabled = false;
    }
  });

  // ---------- Helpers ----------
  function parsePages(input, total) {
    if (!input || input.toLowerCase() === 'all') {
      return Array.from({ length: total }, (_, i) => i + 1);
    }
    const set = new Set();
    for (const part of input.split(',')) {
      part = part.trim();
      if (!part) continue;
      const m = part.match(/^(\d+)\s*-\s*(\d+)$/);
      if (m) {
        const a = +m[1], b = +m[2];
        for (let i = Math.min(a, b); i <= Math.max(a, b); i++) {
          if (i >= 1 && i <= total) set.add(i);
        }
      } else if (/^\d+$/.test(part)) {
        const n = +part;
        if (n >= 1 && n <= total) set.add(n);
      } else {
        return null;
      }
    }
    if (!set.size) return null;
    return Array.from(set).sort((a, b) => a - b);
  }

  function showProgress(active, pct, label) {
    progressWrap.classList.toggle('show', !!active);
    if (active) {
      progressBar.style.width = (pct * 100) + '%';
      if (label) progressLabel.textContent = label;
    }
  }

  function showError(msg) {
    errorMsg.textContent = '❌ ' + msg;
    errorMsg.classList.add('show');
  }
  function clearMsg() {
    errorMsg.classList.remove('show');
    sourceMsg.classList.remove('show');
  }
  function escapeHtml(s) {
    return s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  function formatBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB';
    return (b / (1024 * 1024)).toFixed(2) + ' MB';
  }
  function stripExt(name) {
    return name.replace(/\.pdf$/i, '').replace(/\.[^.]+$/, '');
  }
})();
</script>
</body>
</html>
