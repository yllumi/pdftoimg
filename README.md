# PDF → Gambar Converter

Alat untuk mengkonversi file PDF menjadi gambar (PNG/JPEG). Mendukung dua sumber:
**upload file** maupun **link PDF dari internet**.

Ada **dua versi** dengan kelebihan masing-masing:

| | `index.html` (client-side) | `server/convert.php` (server-side) |
|---|---|---|
| Cara kerja | Diproses di browser pakai [pdf.js](https://mozilla.github.io/pdf.js/) | Diproses di server pakai Ghostscript |
| Upload file | ✅ | ✅ |
| Link URL | ⚠️ Hanya bila server tujuan mengizinkan CORS | ✅ Bisa URL apa pun |
| Butuh server | ❌ (cukup buka file-nya) | ✅ PHP + Ghostscript |
| Privasi | Data tidak pernah meninggalkan browser | File dikirim ke server |
| Download | Per gambar + ZIP | Per gambar + ZIP (ZIP via ekstensi `zip`/CLI) |

> **Rekomendasi:** Untuk kasus umum, pakai `index.html` (buka langsung di browser,
> tanpa perlu server). Untuk URL yang diblokir CORS, gunakan `server/convert.php`.

---

## 1. Versi Client-side — `index.html`

Tidak perlu server. Buka file langsung di browser:

```bash
# cukup klik dua kali index.html, atau jalankan server statis:
python3 -m http.server 8000
# lalu buka http://localhost:8000
```

**Cara pakai:**
1. Tab **Upload File** → klik / seret file PDF, **atau**
   Tab **Dari URL Internet** → tempel link PDF → tombol **Ambil**.
2. Atur **Format** (PNG/JPEG), **Resolusi (DPI)**, dan **Halaman** (`all`, `1-5`, `1,3,5`).
3. Klik **Konversi Sekarang**.
4. Unduh tiap gambar atau **Download Semua (ZIP)**.

> ⚠️ Catatan CORS: banyak situs tidak mengizinkan browser lain mengambil file-nya.
> Jika gagal di tab URL, gunakan versi server di bawah.

## 2. Versi Server-side — `server/convert.php`

Konversi dilakukan server, jadi **tidak terbatas CORS** dan cocok untuk PDF besar.

### Persyaratan (di server / mesin lokal)
- PHP 7.4+ dengan ekstensi `curl` dan `zip` (opsional tapi disarankan)
- [Ghostscript](https://ghostscript.com/) — program konversi utamanya
- (opsional) `poppler-utils` — untuk deteksi jumlah halaman yang akurat

```bash
# Ubuntu / Debian
sudo apt install php-cli php-curl php-zip ghostscript poppler-utils

# macOS
brew install php ghostscript poppler
```

### Menjalankan
Letakkan folder `server/` di dalam document root (mis. `htdocs`, `www`, atau `public_html`),
lalu akses:

```bash
# misal pakai PHP built-in server dari folder project:
php -S localhost:8000
# buka http://localhost:8000/server/convert.php
```

### Parameter (form POST / query string)

| Parameter | Nilai | Default | Keterangan |
|---|---|---|---|
| `file` | upload | – | Upload PDF (field multipart) |
| `url` | `https://...pdf` | – | Link PDF dari internet |
| `format` | `png` / `jpeg` | `png` | Format gambar |
| `dpi` | `72/96/150/200/300` | `150` | Resolusi |
| `pages` | `all` / `1-5` / `1,3,5` | `all` | Halaman yang dikonversi |
| `mode` | `zip` / `preview` | `zip` | `zip`=unduh ZIP, `preview`=lihat di halaman |
| `filename` | teks | nama sumber | Nama dasar file hasil |

### Contoh

```bash
# 1. Upload file (via curl)
curl -F "file=@dokumen.pdf" -F "format=jpeg" -F "dpi=200" \
     -o hasil.zip http://localhost:8000/server/convert.php

# 2. Konversi dari URL (3 halaman pertama)
curl "http://localhost:8000/server/convert.php?url=https://contoh.com/dokumen.pdf&pages=1-3&format=png" \
     -o hasil.zip

# 3. Preview di browser
curl "http://localhost:8000/server/convert.php?url=https://contoh.com/dokumen.pdf&mode=preview"
```

---

## 3. Versi Bash (unduh massal + konversi batch)

Untuk mengelola banyak file PDF dari terminal, tersedia dua skrip pelengkap:
`download_list.sh` (mengunduh daftar URL) dan `pdf2img.sh` (mengonversi batch PDF → gambar).
Keduanya membutuhkan `bash` dan `curl` / `ghostscript`.

### 3a. Unduh massal — `download_list.sh`

Mengunduh semua URL dari file teks (satu URL per baris; `#` = komentar; duplikat otomatis dilewati).

```bash
./download_list.sh -i urls.txt                          # unduh semua
./download_list.sh -i urls.txt -c 5 -o ./pdfs --type pdf --resume   # paralel + PDF saja
cat urls.txt | ./download_list.sh -i - -o ./files       # mode pipe
```

Opsi utama: `-o` direktori tujuan, `-c` paralel, `-r` retries, `-t` timeout,
`--rate-limit`, `--referer`, `--auth`, `-H` header, `--type` filter ekstensi,
`--prefix`, `--resume`, `--use-cd`, `-f/--force`, `-q/--quiet`, `-l/--log`.

### 3b. Konversi batch — `pdf2img.sh`

Mengonversi semua PDF dalam sebuah direktori (atau daftar file) menjadi gambar
PNG/JPEG menggunakan Ghostscript. Otomatis melewati file yang sudah ada (kecuali `--force`).

```bash
./pdf2img.sh                              # pdfs/ -> imgs/ (PNG 150 dpi)
./pdf2img.sh -i ./pdfs -o ./imgs -c 4 --format jpeg --dpi 200
./pdf2img.sh -i ./pdfs --pages 1          # hanya halaman 1 (mis. cover)
./pdf2img.sh file1.pdf file2.pdf -o ./out # file tertentu
```

Opsi utama: `-i` input (dir/file), `-l` file daftar, `-o` output, `--format png|jpeg`,
`--dpi` (1-1200), `--pages all|1-5|1,3,5`, `--prefix`, `--decode` (ubah `%20`→spasi),
`-c` paralel, `-f/--force`, `--dry-run`, `-q/--quiet`, `--log`.

Contoh alur kerja lengkap (unduh lalu konversi):

```bash
./download_list.sh -i urls.txt -o ./pdfs --type pdf --resume
./pdf2img.sh -i ./pdfs -o ./imgs -c 4
```

---

## Struktur File

```
pdftoimg/
├── index.html          # versi client-side (pdf.js), buka langsung di browser
├── server/
│   └── convert.php     # versi server-side (Ghostscript)
├── download_list.sh    # bash: unduh massal daftar URL
├── pdf2img.sh          # bash: konversi batch PDF -> gambar
├── pdfs.txt            # contoh daftar URL (untuk download_list.sh)
├── pdfs/               # hasil unduhan
├── imgs/               # hasil konversi
└── README.md
```

## Catatan Keamanan

- `server/convert.php` memvalidasi bahwa data yang diterima benar-benar PDF
  (memeriksa *magic bytes* `%PDF`) dan membatasi ukuran file.
- URL hanya diizinkan `http`/`https`; input difilter agar tidak bisa menyisipkan perintah shell.
- Semua file kerja dibuat di direktori temp dan otomatis dibersihkan setelah selesai.
- Untuk pemakaian produksi di internet, pertimbangkan menambahkan autentikasi,
  rate-limiting, dan batas jumlah halaman agar server tidak disalahgunakan.
