#!/usr/bin/env bash
# =============================================================================
#  download_list.sh — Unduh massal daftar URL dari sebuah file teks
#
#  Format file daftar: satu URL per baris. Baris kosong & baris komentar (#)
#  diabaikan secara otomatis. URL duplikat hanya diunduh sekali.
#
#  Contoh file urls.txt:
#      # Daftar dokumen
#      https://contoh.com/file1.pdf
#      https://contoh.com/docs/laporan.pdf
#      http://server.local/buku-baru.pdf
#
#  Pemakaian:
#      ./download_list.sh -i urls.txt
#      ./download_list.sh -i urls.txt -o ./pdf -c 5 --type pdf
#      cat urls.txt | ./download_list.sh -i - --resume --force
#
#  Semua opsi juga bisa dibaca dari variabel lingkungan (lihat bagian CONFIG).
# =============================================================================

set -uo pipefail

# ----------------------------------------------------------------------------
#  Konfigurasi (bisa dioverride via argumen CLI)
# ----------------------------------------------------------------------------
INPUT=""                 # file daftar URL (wajib); "-" = baca dari stdin
OUTDIR="./downloads"     # direktori tujuan
CONCURRENT=1             # jumlah unduhan paralel
MAX_RETRIES=3            # jumlah percobaan per URL
TIMEOUT=60               # timeout koneksi per file (detik)
RATE_LIMIT=""            # batas kecepatan, mis. "1M" (kosong = tanpa batas)
USER_AGENT="Mozilla/5.0 (compatible; download_list/1.0)"
REFERER=""               # header Referer
AUTH=""                  # basic auth "user:pass" (opsional)
HEADERS=()               # header tambahan (dapat diulang -H)
TYPE=""                  # hanya unduh URL berakhiran ekstensi, mis. "pdf,jpg"
FORCE=0                  # 1 = unduh ulang walau file sudah ada
RESUME=0                 # 1 = lanjutkan unduhan yang terputus (curl -C -)
USE_CD=0                 # 1 = pakai nama file dari header Content-Disposition
QUIET=0                  # 1 = minimalkan output
LOG=""                   # jalur file log (opsional)
PREFIX=""                # awalan nama file, mis. "dokumen-"

# ----------------------------------------------------------------------------
#  Utilitas
# ----------------------------------------------------------------------------
NOW() { date '+%Y-%m-%d %H:%M:%S'; }

log()  { [[ "$QUIET" == 1 ]] || printf '%s  %s\n' "$(NOW)" "$*"; }
warn() { printf '%s  \033[33m[!]\033[0m %s\n' "$(NOW)" "$*" >&2; }
err()  { printf '%s  \033[31m[x]\033[0m %s\n' "$(NOW)" "$*" >&2; }

write_log() {
    [[ -n "$LOG" ]] && printf '%s  %s\n' "$(NOW)" "$*" >> "$LOG"
}

usage() {
    cat <<'EOF'
download_list.sh — unduh massal daftar URL dari file teks

PEMAKAIAN:
  ./download_list.sh -i <file_urls> [opsi...]
  cat <file_urls> | ./download_list.sh -i - [opsi...]

OPSI:
  -i, --input FILE        File daftar URL (wajib; "-" = baca stdin)
  -o, --output-dir DIR    Direktori tujuan          [default: ./downloads]
  -c, --concurrent N      Unduhan paralel           [default: 1]
  -r, --retries N         Percobaan per URL         [default: 3]
  -t, --timeout SEC       Timeout koneksi (detik)   [default: 60]
      --rate-limit RATE   Batas kecepatan, mis. "1M" atau "500k"
      --user-agent UA     User-Agent                [default: download_list/1.0]
      --referer URL       Set header Referer
      --auth USER:PASS    Autentikasi basic
  -H, --header HEADER     Header tambahan (dapat diulang)
      --type EXT[,EXT..]  Hanya URL berakhiran ekstensi tsb, mis. "pdf,jpg"
      --prefix PREFIX     Awalan nama file hasil
      --resume            Lanjutkan unduhan yang terputus
      --use-cd            Gunakan nama file dari header Content-Disposition
  -f, --force             Unduh ulang walau file sudah ada
  -q, --quiet             Minimalkan output
  -l, --log FILE          Tulis log ke file
  -h, --help              Tampilkan bantuan ini

CONTOH:
  ./download_list.sh -i urls.txt -c 5 -o ./pdf --type pdf --resume
  ./download_list.sh -i urls.txt --rate-limit 1M --force
EOF
    exit 0
}

# Terjemahkan argumen panjang ke pendek (agar mudah diparse)
while [[ $# -gt 0 ]]; do
    case "$1" in
        --input)     INPUT="$2"; shift 2 ;;
        --output-dir) OUTDIR="$2"; shift 2 ;;
        --concurrent) CONCURRENT="$2"; shift 2 ;;
        --retries)   MAX_RETRIES="$2"; shift 2 ;;
        --timeout)   TIMEOUT="$2"; shift 2 ;;
        --rate-limit) RATE_LIMIT="$2"; shift 2 ;;
        --user-agent) USER_AGENT="$2"; shift 2 ;;
        --referer)   REFERER="$2"; shift 2 ;;
        --auth)      AUTH="$2"; shift 2 ;;
        --header)    HEADERS+=("-H" "$2"); shift 2 ;;
        --type)      TYPE="$2"; shift 2 ;;
        --prefix)    PREFIX="$2"; shift 2 ;;
        --log)       LOG="$2"; shift 2 ;;
        --resume)    RESUME=1; shift ;;
        --use-cd)    USE_CD=1; shift ;;
        --force)     FORCE=1; shift ;;
        --quiet)     QUIET=1; shift ;;
        -i)          INPUT="$2"; shift 2 ;;
        -o)          OUTDIR="$2"; shift 2 ;;
        -c)          CONCURRENT="$2"; shift 2 ;;
        -r)          MAX_RETRIES="$2"; shift 2 ;;
        -t)          TIMEOUT="$2"; shift 2 ;;
        -H)          HEADERS+=("-H" "$2"); shift 2 ;;
        -f)          FORCE=1; shift ;;
        -q)          QUIET=1; shift ;;
        -l)          LOG="$2"; shift 2 ;;
        -h|--help)   usage ;;
        *) err "Argumen tidak dikenal: $1"; usage ;;
    esac
done

# ----------------------------------------------------------------------------
#  Validasi
# ----------------------------------------------------------------------------
[[ -z "$INPUT" ]] && { err "Argumen -i/--input wajib diisi."; usage; }
[[ "$INPUT" != "-" && ! -r "$INPUT" ]] && { err "File daftar tidak dapat dibaca: $INPUT"; exit 1; }
[[ "$CONCURRENT" =~ ^[0-9]+$ && "$CONCURRENT" -ge 1 ]] || { err "Nilai -c/--concurrent tidak valid."; exit 1; }
[[ "$MAX_RETRIES" =~ ^[0-9]+$ ]] || { err "Nilai -r/--retries tidak valid."; exit 1; }
[[ "$TIMEOUT" =~ ^[0-9]+$ && "$TIMEOUT" -ge 1 ]] || { err "Nilai -t/--timeout tidak valid."; exit 1; }

mkdir -p "$OUTDIR" || { err "Tidak dapat membuat direktori: $OUTDIR"; exit 1; }

if [[ -n "$LOG" ]]; then
    mkdir -p "$(dirname "$LOG")"
    : > "$LOG"
fi

# ----------------------------------------------------------------------------
#  Fungsi bantu
# ----------------------------------------------------------------------------
# Ubah URL menjadi nama file aman dari path URL (abaikan query string)
url_to_name() {
    local url="$1" idx="$2" path name
    path="${url%%\?*}"                       # buang query string
    path="${path%%\#*}"                      # buang fragment
    name="$(basename "$path")"
    # buang karakter yang tidak aman di nama file
    name="$(printf '%s' "$name" | sed 's/[\/:*?"<>|]//g')"
    if [[ -z "$name" || "$name" == "." || "$name" == ".." ]]; then
        name="file_$(printf '%05d' "$idx")"
    fi
    [[ -n "$PREFIX" ]] && name="${PREFIX}${name}"
    printf '%s' "$name"
}

# Unduh satu URL (dipanggil sebagai job paralel)
download_one() {
    local url="$1" idx="$2" name target attempts=0 rc=0 use_resume="$RESUME"
    name="$(url_to_name "$url" "$idx")"
    target="$OUTDIR/$name"

    # Lewati bila file sudah ada (kecuali --force)
    if [[ -f "$target" && "$FORCE" != 1 ]]; then
        log "SKIP  $name (sudah ada)"
        write_log "SKIP  $url -> $target"
        echo "SKIP $url" >> "$STATUS_FILE"
        return 0
    fi

    local -a base=(
        -L --fail --silent --show-error
        --connect-timeout "$TIMEOUT"
        --max-time $((TIMEOUT * 5))
        -A "$USER_AGENT"
    )
    [[ -n "$RATE_LIMIT" ]] && base+=( --limit-rate "$RATE_LIMIT" )
    [[ -n "$REFERER" ]]   && base+=( -e "$REFERER" )
    [[ -n "$AUTH" ]]      && base+=( -u "$AUTH" )
    [[ ${#HEADERS[@]} -gt 0 ]] && base+=( "${HEADERS[@]}" )

    while (( attempts < MAX_RETRIES )); do
        ((attempts++))
        local -a cargs=( "${base[@]}" )
        # --resume: lanjutkan file .part yang belum selesai (bila server mendukung)
        if [[ "$use_resume" == 1 && -f "$target.part" ]]; then
            cargs+=( -C - )
        fi

        if [[ "$USE_CD" == 1 ]]; then
            # nama file diambil dari Content-Disposition (butuh mode -OJ)
            ( cd "$OUTDIR" && curl "${cargs[@]}" -J -O "$url" )
        else
            curl "${cargs[@]}" -o "$target.part" "$url"
        fi
        rc=$?

        if (( rc == 0 )); then
            [[ "$USE_CD" != 1 && -f "$target.part" ]] && mv -f "$target.part" "$target"
            if [[ -f "$target" ]]; then
                local size; size="$(du -h "$target" 2>/dev/null | cut -f1)"
                log "OK    $name (${size:-?})"
                write_log "OK    $url -> $target"
            else
                log "OK    $name"
                write_log "OK    $url -> $name"
            fi
            echo "OK $url" >> "$STATUS_FILE"
            return 0
        elif (( rc == 33 )); then
            # Server tidak mendukung byte-range (resume) → unduh dari awal
            warn "server tidak mendukung resume ($name) — mengulang dari awal"
            write_log "FAIL  $url (resume tidak didukung, code $rc)"
            rm -f "$target.part"
            use_resume=0
        else
            warn "gagal(kode $rc) $url — percobaan $attempts/$MAX_RETRIES"
            write_log "FAIL  $url (attempt $attempts, code $rc)"
        fi
        sleep "$((attempts * 2))"   # backoff
    done

    err "GAGAL $url (setelah $MAX_RETRIES percobaan)"
    write_log "GAGAL $url"
    echo "FAIL $url" >> "$STATUS_FILE"
    return 1
}

# ----------------------------------------------------------------------------
#  Alur utama
# ----------------------------------------------------------------------------
log "Memulai — target: $OUTDIR | paralel: $CONCURRENT | retries: $MAX_RETRIES"
log "Sumber daftar: ${INPUT:-(stdin)}"

if [[ -n "$TYPE" ]]; then
    # normalisasi: pdf,jpg -> "pdf|jpg"
    TYPE_PATTERN="$(printf '%s' "$TYPE" | tr ',' '|' | sed 's/\.//g')"
    log "Filter tipe file: *.$TYPE"
fi

# File status sementara untuk mengumpulkan hasil dari job paralel
STATUS_FILE="$(mktemp "${TMPDIR:-/tmp}/dl_status.XXXXXX")"
trap 'rm -f "$STATUS_FILE"; jobs -p | xargs -r kill 2>/dev/null; exit 130' INT TERM

# Baca, bersihkan (trim / komentar / baris kosong), dan deduplikasi daftar URL
mapfile -t URLS < <(
    { [[ "$INPUT" == "-" ]] && cat || cat "$INPUT"; } |
    awk '{ sub(/^[ \t]+/,""); sub(/[ \t]+$/,""); if ($0=="" || $0 ~ /^#/) next; print }' |
    awk '!seen[$0]++'
)

[[ ${#URLS[@]} -eq 0 ]] && { warn "Tidak ada URL valid dalam daftar."; rm -f "$STATUS_FILE"; exit 0; }

# Jalankan job dengan paralelisme
idx=0
running=0
for url in "${URLS[@]}"; do
    if [[ -n "$TYPE" ]]; then
        printf '%s' "$url" | grep -qiE "\.($TYPE_PATTERN)([?#]|$)" || continue
    fi
    idx=$((idx + 1))

    # Jalankan job di background; hasil dicatat ke STATUS_FILE (tulisan pendek
    # dengan O_APPEND bersifat atomik sehingga aman untuk akses paralel).
    (
        download_one "$url" "$idx"
    ) &
    running=$((running + 1))

    # Batasi jumlah job paralel
    if (( running >= CONCURRENT )); then
        wait -n 2>/dev/null
        running=$((running - 1))
    fi
done

wait   # tunggu semua job selesai

# ----------------------------------------------------------------------------
#  Ringkasan
# ----------------------------------------------------------------------------
count=$(wc -l < "$STATUS_FILE")
downloaded=$(grep -c '^OK ' "$STATUS_FILE" || true)
failed=$(grep -c '^FAIL ' "$STATUS_FILE" || true)
skipped=$(grep -c '^SKIP ' "$STATUS_FILE" || true)
rm -f "$STATUS_FILE"

log "Selesai. Total diproses: $count | OK: $downloaded | Dilewati: $skipped | Gagal: $failed"
[[ "$failed" -gt 0 ]] && { err "Ada $failed URL yang gagal diunduh."; exit 1; }
exit 0
