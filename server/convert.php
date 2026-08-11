<?php
/**
 * convert.php — Konversi PDF ke gambar (server-side) menggunakan Ghostscript.
 *
 * Fitur:
 *  - Terima file PDF yang di-upload (multipart/form-data, field name = "file")
 *  - Terima link PDF dari internet (field "url" atau query string "?url=")
 *  - Parameter opsional:
 *      format : png (default) | jpeg
 *      dpi    : 72 | 96 | 150 | 200 | 300   (default 150)
 *      pages  : all (default) | "1-5" | "1,3,5"
 *      mode   : zip (default, unduh semua dalam satu file ZIP)
 *               preview (tampilkan halaman HTML dengan gambar inline)
 *      filename : nama dasar file hasil (opsional)
 *
 * Contoh penggunaan:
 *   POST /server/convert.php                (upload file field="file")
 *   POST /server/convert.php?url=...&format=jpeg&dpi=200&pages=1-3
 *   GET  /server/convert.php                (menampilkan formulir)
 *
 * Syarat: PHP (zip extension opsional), Ghostscript (gs) terinstal.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(120);

/* ---------------- Konfigurasi ---------------- */
const GS_BIN        = '/usr/bin/gs';                 // ubah jika gs berada di path lain
const PDFINFO_BIN   = '/usr/bin/pdfinfo';            // (opsional) poppler-utils untuk jumlah halaman
const MAX_FILE_SIZE = 60 * 1024 * 1024;              // 60 MB
const MAX_URL_SIZE  = 60 * 1024 * 1024;              // batas unduhan URL
const ALLOWED_FORMATS = ['png', 'jpeg'];
const ALLOWED_DPIS    = [72, 96, 150, 200, 300];

/* ---------------- Utilitas ---------------- */

function fail(string $message, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function ok(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function is_pdf_data(string $data): bool
{
    return strlen($data) >= 4 && substr($data, 0, 4) === '%PDF';
}

function sanitize_name(string $name): string
{
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
    $name = trim($name, '._-');
    return $name !== '' ? $name : 'pdf';
}

function find_bin(string|array $names): ?string
{
    foreach (is_array($names) ? $names : [$names] as $n) {
        $out = trim((string) shell_exec('command -v ' . escapeshellarg($n) . ' 2>/dev/null'));
        if ($out !== '' && is_executable($out)) return $out;
    }
    return null;
}

/**
 * Ambil konten dari URL dengan batas ukuran (curl jika ada, fallback stream).
 */
function fetch_url(string $url): string
{
    if (!preg_match('#^https?://#i', $url)) {
        fail('URL harus diawali http:// atau https://');
    }

    $ch = curl_init($url);
    if ($ch !== false) {
        $out = fopen('php://temp', 'w+');
        curl_setopt_array($ch, [
            CURLOPT_FILE          => $out,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS     => 5,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT       => 60,
            CURLOPT_USERAGENT     => 'Mozilla/5.0 (compatible; PDF2IMG/1.0)',
            CURLOPT_SSL_VERIFYPEER => false, // beberapa sertifikat kendala
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use ($out) {
            if (ftell($out) > MAX_URL_SIZE) return 0; // batalkan bila melebihi limit
            fwrite($out, $chunk);
            return strlen($chunk);
        });

        $exec = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        rewind($out);
        $data = stream_get_contents($out);
        fclose($out);

        if ($exec === false) fail('Gagal mengunduh URL: ' . $err, 502);
        if ($code >= 400) fail("URL merespons HTTP $code", 502);
        if (strlen($data) > MAX_URL_SIZE) fail('Ukuran file dari URL melebihi batas.', 413);
        return $data;
    }

    // Fallback: stream context
    $ctx = stream_context_create(['http' => [
        'timeout' => 60,
        'follow_location' => 1,
        'user_agent' => 'Mozilla/5.0 (compatible; PDF2IMG/1.0)',
        'ignore_errors' => true,
    ]]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false) fail('Gagal mengunduh URL.', 502);
    if (strlen($data) > MAX_URL_SIZE) fail('Ukuran file dari URL melebihi batas.', 413);
    return $data;
}

/**
 * Parsing pilihan halaman -> [first, last]. List tidak berurutan (>1 range)
 * dikonversi menjadi beberapa pasangan range.
 * @return array<int, array{0:int,1:int}>
 */
function parse_pages(string $pages, int $total): array
{
    $pages = trim($pages);
    if ($pages === '' || strtolower($pages) === 'all') {
        return [[1, $total]];
    }
    $ranges = [];
    foreach (explode(',', $pages) as $part) {
        $part = trim($part);
        if ($part === '') continue;
        if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $m)) {
            $a = max(1, min((int) $m[1], (int) $m[2], $total));
            $b = min($total, max((int) $m[1], (int) $m[2]));
            if ($a <= $b) $ranges[] = [$a, $b];
        } elseif (preg_match('/^\d+$/', $part)) {
            $n = (int) $part;
            if ($n >= 1 && $n <= $total) $ranges[] = [$n, $n];
        } else {
            fail("Format halaman tidak valid: \"$part\" (contoh: all, 1-5, 1,3,5)");
        }
    }
    if (!$ranges) fail('Tidak ada halaman yang valid dalam rentang 1..' . $total);
    return $ranges;
}

function get_total_pages(string $pdf, string $pdfinfoBin): int
{
    if ($pdfinfoBin) {
        $out = shell_exec($pdfinfoBin . ' ' . escapeshellarg($pdf) . ' 2>/dev/null');
        if ($out && preg_match('/^Pages:\s+(\d+)/m', $out, $m)) {
            return (int) $m[1];
        }
    }
    return 9999; // tidak diketahui; gs akan berhenti di akhir dokumen
}

function build_zip(array $files, string $zipPath): bool
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            foreach ($files as $f) {
                $zip->addFile($f['path'], $f['name']);
            }
            $zip->close();
            return true;
        }
        return false;
    }
    // Fallback ke perintah zip CLI
    $list = implode(' ', array_map(function ($f) { return escapeshellarg($f['path']); }, $files));
    shell_exec('cd ' . escapeshellarg(dirname($files[0]['path'])) . ' && zip -j ' .
        escapeshellarg($zipPath) . ' ' . $list . ' 2>/dev/null');
    return is_file($zipPath) && filesize($zipPath) > 0;
}

/* ---------------- Alur utama ---------------- */

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && !isset($_GET['url'])) {
    // Tampilkan formulir sederhana
    header('Content-Type: text/html; charset=utf-8');
    $self = htmlspecialchars($_SERVER['PHP_SELF'] ?? 'convert.php');
    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PDF → Gambar (Server)</title>
<style>
  body{font-family:system-ui,Segoe UI,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;justify-content:center;padding:40px 16px}
  .card{max-width:560px;width:100%;background:#1e293b;border:1px solid #334155;border-radius:14px;padding:26px}
  h1{font-size:1.4rem;margin:0 0 6px} p{color:#94a3b8;font-size:.9rem;margin:0 0 18px}
  label{display:block;font-size:.82rem;color:#94a3b8;margin:12px 0 5px;font-weight:600}
  input,select{width:100%;padding:11px 12px;border-radius:10px;border:1px solid #334155;background:#273449;color:#e2e8f0;font-size:.95rem;outline:none}
  input:focus,select:focus{border-color:#38bdf8}
  input[type=file]{padding:8px}
  button{margin-top:18px;width:100%;padding:12px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#38bdf8);color:#06222e;font-weight:700;font-size:1rem;cursor:pointer}
  button:hover{filter:brightness(1.08)}
  .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  code{background:#0b1220;padding:1px 5px;border-radius:5px;font-size:.85em}
</style></head>
<body>
<div class="card">
  <h1>🖼️ PDF → Gambar (server-side)</h1>
  <p>Konversi dengan Ghostscript. Dapat menerima <b>upload file</b> maupun <b>link URL</b> (tanpa masalah CORS).</p>
  <form method="post" enctype="multipart/form-data">
    <label>Upload file PDF</label>
    <input type="file" name="file" accept="application/pdf,.pdf">
    <label>— atau — URL PDF dari internet</label>
    <input type="url" name="url" placeholder="https://contoh.com/dokumen.pdf">
    <div class="row">
      <div><label>Format</label>
        <select name="format"><option value="png">PNG</option><option value="jpeg">JPEG</option></select></div>
      <div><label>DPI</label>
        <select name="dpi"><option value="72">72</option><option value="96">96</option><option value="150" selected>150</option><option value="200">200</option><option value="300">300</option></select></div>
    </div>
    <label>Halaman <small style="color:#64748b">(all / 1-5 / 1,3,5)</small></label>
    <input type="text" name="pages" value="all">
    <label>Mode output</label>
    <select name="mode"><option value="zip">ZIP (unduh semua gambar)</option><option value="preview">Preview di halaman</option></select>
    <button type="submit">⚡ Konversi</button>
  </form>
</div>
</body></html>
HTML;
    exit;
}

/* ---- Parameter ---- */
$format   = strtolower((string) ($_POST['format']  ?? $_GET['format']  ?? 'png'));
$dpi      = (int)     ($_POST['dpi']     ?? $_GET['dpi']     ?? 150);
$pagesStr = (string)  ($_POST['pages']    ?? $_GET['pages']    ?? 'all');
$mode     = strtolower((string) ($_POST['mode']     ?? $_GET['mode']     ?? 'zip'));
$filename = (string)  ($_POST['filename'] ?? $_GET['filename'] ?? '');

if (!in_array($format, ALLOWED_FORMATS, true))  fail("Format \"$format\" tidak didukung (png|jpeg)");
if (!in_array($dpi, ALLOWED_DPIS, true))        fail("DPI $dpi tidak didukung (72|96|150|200|300)");
if (!in_array($mode, ['zip', 'preview'], true)) fail("Mode \"$mode\" tidak didukung (zip|preview)");

/* ---- Ambil sumber PDF ---- */
$url   = trim((string) ($_POST['url'] ?? $_GET['url'] ?? ''));
$hasUpload = isset($_FILES['file']) && is_uploaded_file($_FILES['file']['tmp_name']);

$data     = '';
$baseName = 'pdf';

if ($hasUpload && $url === '') {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) fail('Gagal meng-upload file (kode ' . $file['error'] . ')', 400);
    if ($file['size'] > MAX_FILE_SIZE)    fail('Ukuran file melebihi batas ' . (MAX_FILE_SIZE / 1048576) . ' MB.', 413);
    $data = file_get_contents($file['tmp_name']);
    $baseName = $filename !== '' ? $filename : pathinfo($file['name'], PATHINFO_FILENAME);
} elseif ($url !== '') {
    $data = fetch_url($url);
    $baseName = $filename !== '' ? $filename : pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_FILENAME);
} else {
    fail('Tidak ada sumber PDF: kirim file (field "file") atau URL (field "url").');
}

if (!is_pdf_data($data)) {
    fail('Data yang diterima bukan file PDF yang valid.');
}
$baseName = sanitize_name($baseName !== '' ? $baseName : 'pdf');

/* ---- Buat direktori kerja sementara ---- */
$work = sys_get_temp_dir() . '/pdf2img_' . bin2hex(random_bytes(6));
if (!mkdir($work, 0700, true)) fail('Tidak dapat membuat direktori kerja.');

register_shutdown_function(function () use ($work) {
    if (is_dir($work)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
        @rmdir($work);
    }
});

$pdfPath = $work . '/input.pdf';
file_put_contents($pdfPath, $data);
unset($data);

/* ---- Lokasi binari ---- */
$gsBin      = is_executable(GS_BIN) ? GS_BIN : find_bin(['gs', 'gswin64c', 'gswin32c']);
$pdfinfoBin = is_executable(PDFINFO_BIN) ? PDFINFO_BIN : find_bin('pdfinfo');

if (!$gsBin) {
    fail('Ghostscript (gs) tidak ditemukan di server. Instal: apt install ghostscript', 500);
}

$total   = get_total_pages($pdfPath, $pdfinfoBin);
$ranges  = parse_pages($pagesStr, $total);

$device = $format === 'jpeg' ? 'jpeg' : 'png16m';
$ext    = $format === 'jpeg' ? 'jpg'  : 'png';

$images = [];
$seq = 0;
$gsOut = '';

/* ---- Konversi per rentang halaman ---- */
foreach ($ranges as $ri => [$first, $last]) {
    // Pola output unik per rentang agar antar-rentang tidak saling menimpa
    $outPattern = $work . '/r' . $ri . '_out_%03d.' . $ext;
    $cmd = escapeshellarg($gsBin) .
        ' -dNOPAUSE -dBATCH -dSAFER' .
        ' -sDEVICE=' . $device .
        ' -r' . $dpi .
        ' -dFirstPage=' . $first .
        ' -dLastPage=' . $last .
        ($format === 'jpeg' ? ' -dJPEGQ=92 -dJPEGOPTIMIZE' : '') .
        ' -sOutputFile=' . escapeshellarg($outPattern) .
        ' ' . escapeshellarg($pdfPath) . ' 2>&1';

    $gsOut = shell_exec($cmd);

    // Kumpulkan hasil file (pola r<idx>_out_<nomor>.<ext>)
    $produced = glob($work . '/r' . $ri . '_out_*.' . $ext) ?: [];
    sort($produced);
    foreach ($produced as $p) {
        if (!preg_match('/r\d+_out_(\d+)\.' . preg_quote($ext, '/') . '$/', $p, $m)) continue;
        // gs menomori file mulai dari 001 per rentang; hitung halaman PDF aslinya
        $page = $first + (int) $m[1] - 1;
        if ($page < $first || $page > $last) continue;
        $seq++;
        $images[] = [
            'path' => $p,
            'name' => sprintf('%s_%04d.%s', $baseName, $page, $ext),
        ];
    }
    // Catatan: file tidak dihapus di sini; pembersihan dilakukan otomatis
    // oleh register_shutdown_function() setelah seluruh respons selesai.
}

if (!$images) {
    fail('Konversi gagal / tidak ada halaman yang dihasilkan. Output gs: ' . substr((string) $gsOut, 0, 500), 500);
}

/* ---- Output ---- */
if ($mode === 'preview') {
    header('Content-Type: text/html; charset=utf-8');
    $items = '';
    foreach ($images as $img) {
        $b64 = base64_encode(file_get_contents($img['path']));
        $mime = $format === 'jpeg' ? 'image/jpeg' : 'image/png';
        $items .= '<div class="tile"><img src="data:' . $mime . ';base64,' . $b64 . '" alt="' . htmlspecialchars($img['name']) . '">'
                . '<a href="data:' . $mime . ';base64,' . $b64 . '" download="' . htmlspecialchars($img['name']) . '">⬇ ' . htmlspecialchars($img['name']) . '</a></div>';
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Hasil Konversi</title>'
       . '<style>body{background:#0f172a;color:#e2e8f0;font-family:system-ui,sans-serif;padding:24px}'
       . '.tile{display:inline-block;margin:10px;background:#1e293b;border:1px solid #334155;border-radius:12px;padding:10px;text-align:center}'
       . 'img{max-width:300px;max-height:340px;display:block;border-radius:8px;margin-bottom:8px}'
       . 'a{color:#38bdf8;font-size:.9rem;text-decoration:none}'
       . 'h1{font-size:1.3rem}</style></head><body>'
       . '<h1>🖼️ Hasil: ' . count($images) . ' gambar</h1>' . $items . '</body></html>';
    exit;
}

/* ---- mode zip ---- */
$zipPath = $work . '/output.zip';
if (!build_zip($images, $zipPath)) {
    fail('Tidak dapat membuat file ZIP (butuh ekstensi zip atau perintah zip).', 500);
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $baseName . '_images.zip"');
header('Content-Length: ' . filesize($zipPath));
readfile($zipPath);
exit;
