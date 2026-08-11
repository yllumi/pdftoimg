#!/usr/bin/env bash
# =============================================================================
#  pdf2img.sh — Konversi batch file PDF menjadi gambar (PNG/JPEG)
#
#  Menggunakan Ghostscript (gs). Cocok untuk mengonversi semua PDF hasil
#  unduhan download_list.sh, atau PDF apa pun yang ada di sebuah direktori.
#
#  Pemakaian:
#      ./pdf2img.sh                            # pakai default: pdfs/ -> imgs/
#      ./pdf2img.sh -i ./pdfs -o ./imgs
#      ./pdf2img.sh file1.pdf file2.pdf -o ./out
#      ./pdf2img.sh -l daftar.txt -o ./imgs --format jpeg --dpi 200
#      ./pdf2img.sh -i ./pdfs -o ./imgs -c 4 --decode --prefix "cover-"
#
#  Persyaratan: Ghostscript (gs). Opsional: poppler-utils (pdfinfo) untuk
#  deteksi jumlah halaman yang akurat.
# =============================================================================

set -uo pipefail

# ----------------------------------------------------------------------------
#  Konfigurasi (bisa dioverride via argumen CLI)
# ----------------------------------------------------------------------------
INPUT=""                 # direktori / file PDF tunggal / default
LIST=""                  # file berisi daftar path PDF (satu per baris)
OUTDIR="./imgs"          # direktori tujuan
FORMAT="png"             # png | jpeg
DPI=150                  # resolusi
PAGES="all"              # all | 1-5 | 1,3,5
PREFIX=""                # awalan nama file output
CONCURRENT=1             # jumlah konversi paralel
FORCE=0                  # 1 = konversi ulang walau gambar sudah ada
DECODE=0                 # 1 = decode %20 dkk pada nama file (URL-encoded)
QUIET=0                  # 1 = minimalkan output
LOG=""                   # file log (opsional)
DRY_RUN=0                # 1 = hanya tampilkan rencana, tanpa konversi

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

# URL-decode sederhana (%20 -> spasi)
url_decode() {
    local s="$1"
    s="${s//+/ }"
    printf '%b' "${s//%/\\x}"
}

usage() {
    cat <<'EOF'
pdf2img.sh — konversi batch PDF -> gambar (PNG/JPEG) dengan Ghostscript

PEMAKAIAN:
  ./pdf2img.sh [opsi...] [file1.pdf file2.pdf ...]

OPSI:
  -i, --input PATH        Direktori berisi PDF, atau satu file PDF
                          [default: ./pdfs bila ada]
  -l, --list FILE         File berisi daftar path PDF (satu per baris)
  -o, --output-dir DIR    Direktori tujuan          [default: ./imgs]
      --format FMT        png | jpeg                [default: png]
      --dpi N             Resolusi: 72/96/150/200/300 [default: 150]
      --pages SPEC        Halaman: all | 1-5 | 1,3,5 [default: all]
      --prefix TEXT       Awalan nama file output
      --decode            Ubah %20 dkk menjadi spasi pada nama output
  -c, --concurrent N      Konversi paralel          [default: 1]
  -f, --force             Konversi ulang walau gambar sudah ada
      --dry-run           Hanya tampilkan rencana tanpa mengonversi
  -q, --quiet             Minimalkan output
      --log FILE          Tulis log ke file
  -h, --help              Tampilkan bantuan ini

CONTOH:
  ./pdf2img.sh                            # pdfs/ -> imgs/ (PNG 150 dpi)
  ./pdf2img.sh -i ./pdfs -o ./imgs --format jpeg --dpi 200 --decode
  ./pdf2img.sh -i ./pdfs -c 4 --pages 1   # hanya halaman 1 (cover)
EOF
    exit 0
}

# ----------------------------------------------------------------------------
#  Parse argumen
# ----------------------------------------------------------------------------
FILES=()
while [[ $# -gt 0 ]]; do
    case "$1" in
        --input)      INPUT="$2"; shift 2 ;;
        --list)       LIST="$2"; shift 2 ;;
        --output-dir) OUTDIR="$2"; shift 2 ;;
        --format)     FORMAT="$2"; shift 2 ;;
        --dpi)        DPI="$2"; shift 2 ;;
        --pages)      PAGES="$2"; shift 2 ;;
        --prefix)     PREFIX="$2"; shift 2 ;;
        --concurrent) CONCURRENT="$2"; shift 2 ;;
        --log)        LOG="$2"; shift 2 ;;
        --decode)     DECODE=1; shift ;;
        --force)      FORCE=1; shift ;;
        --dry-run)    DRY_RUN=1; shift ;;
        --quiet)      QUIET=1; shift ;;
        -i)           INPUT="$2"; shift 2 ;;
        -l)           LIST="$2"; shift 2 ;;
        -o)           OUTDIR="$2"; shift 2 ;;
        -c)           CONCURRENT="$2"; shift 2 ;;
        -f)           FORCE=1; shift ;;
        -q)           QUIET=1; shift ;;
        -h|--help)    usage ;;
        -*)           err "Argumen tidak dikenal: $1"; usage ;;
        *)            FILES+=("$1"); shift ;;
    esac
done

# ----------------------------------------------------------------------------
#  Validasi
# ----------------------------------------------------------------------------
[[ "$FORMAT" =~ ^(png|jpeg)$ ]] || { err "Format harus png|jpeg."; exit 1; }
[[ "$DPI" =~ ^[0-9]+$ ]] && (( DPI >= 1 && DPI <= 1200 )) || { err "DPI tidak valid (1-1200)."; exit 1; }
[[ "$CONCURRENT" =~ ^[0-9]+$ && "$CONCURRENT" -ge 1 ]] || { err "Nilai -c tidak valid."; exit 1; }
[[ "$PAGES" =~ ^(all|[0-9,\-]+)$ ]] || { err "Format --pages tidak valid."; exit 1; }

DEVICE="png16m"; EXT="png"
[[ "$FORMAT" == "jpeg" ]] && { DEVICE="jpeg"; EXT="jpg"; }

# Temukan Ghostscript
GS_BIN="$(command -v gs || true)"
if [[ -z "$GS_BIN" ]]; then
    for cand in gswin64c gswin32c; do
        GS_BIN="$(command -v "$cand" || true)"
        [[ -n "$GS_BIN" ]] && break
    done
fi
[[ -z "$GS_BIN" ]] && { err "Ghostscript (gs) tidak ditemukan. Instal: apt install ghostscript"; exit 1; }

PDFINFO_BIN="$(command -v pdfinfo || true)"

mkdir -p "$OUTDIR" || { err "Tidak dapat membuat direktori: $OUTDIR"; exit 1; }
[[ -n "$LOG" ]] && { mkdir -p "$(dirname "$LOG")"; : > "$LOG"; }

# ----------------------------------------------------------------------------
#  Kumpulkan daftar PDF
# ----------------------------------------------------------------------------
if [[ ${#FILES[@]} -gt 0 ]]; then
    :   # sudah terisi dari argumen posisi
elif [[ -n "$LIST" ]]; then
    [[ -r "$LIST" ]] || { err "File daftar tidak dapat dibaca: $LIST"; exit 1; }
    mapfile -t FILES < <( sed '/^\s*$/d; /^[[:space:]]*#/d; s/^[[:space:]]*//; s/[[:space:]]*$//' "$LIST" )
elif [[ -n "$INPUT" ]]; then
    if [[ -d "$INPUT" ]]; then
        mapfile -t FILES < <( find "$INPUT" -maxdepth 1 -type f -iname '*.pdf' | sort )
    elif [[ -f "$INPUT" ]]; then
        FILES=("$INPUT")
    else
        err "Input tidak ditemukan: $INPUT"; exit 1
    fi
else
    [[ -d ./pdfs ]] && { mapfile -t FILES < <( find ./pdfs -maxdepth 1 -type f -iname '*.pdf' | sort ); }
    [[ ${#FILES[@]} -eq 0 ]] && { err "Tidak ada PDF. Berikan -i/--input, -l/--list, atau nama file."; usage; }
fi

[[ ${#FILES[@]} -eq 0 ]] && { err "Tidak ada file PDF ditemukan."; exit 1; }

# ----------------------------------------------------------------------------
#  Fungsi bantu
# ----------------------------------------------------------------------------
# Jumlah halaman PDF (pakai pdfinfo; fallback besar)
get_total_pages() {
    local pdf="$1" out
    if [[ -n "$PDFINFO_BIN" ]]; then
        out="$( "$PDFINFO_BIN" "$pdf" 2>/dev/null | awk '/^Pages:/{print $2; exit}' )"
        if [[ -n "$out" && "$out" =~ ^[0-9]+$ ]]; then echo "$out"; return; fi
    fi
    echo 99999
}

# Keluarkan daftar rentang "first-last" (satu per baris) dari spesifikasi halaman
parse_pages() {
    local spec="$1" total="$2"
    spec="$(printf '%s' "$spec" | tr -d ' ')"
    if [[ -z "$spec" || "$spec" == "all" ]]; then echo "1-$total"; return; fi
    local IFS=',' part
    for part in $spec; do
        if [[ "$part" =~ ^([0-9]+)-([0-9]+)$ ]]; then
            local a=$(( ${BASH_REMATCH[1]} )) b=$(( ${BASH_REMATCH[2]} ))
            (( a < 1 )) && a=1
            (( b > total )) && b=$total
            (( a > b )) && { local t=$a; a=$b; b=$t; }
            (( a >= 1 && a <= total )) && echo "$a-$b"
        elif [[ "$part" =~ ^[0-9]+$ ]]; then
            local n=$(( 10#$part ))
            (( n >= 1 && n <= total )) && echo "$n-$n"
        fi
    done
}

# Nama dasar output dari path PDF (opsional --decode)
pdf_base() {
    local b
    b="$(basename "$1")"
    b="${b%.pdf}"; b="${b%.PDF}"
    [[ "$DECODE" == 1 ]] && b="$(url_decode "$b")"
    # buang karakter tidak aman di nama file
    b="$(printf '%s' "$b" | sed 's/[\/:*?"<>|]//g')"
    [[ -n "$PREFIX" ]] && b="${PREFIX}${b}"
    printf '%s' "$b"
}

# Konversi satu PDF (dipanggil sebagai job paralel)
convert_one() {
    local pdf="$1" base total
    base="$(pdf_base "$pdf")"
    total="$(get_total_pages "$pdf")"

    local -a ranges=()
    mapfile -t ranges < <(parse_pages "$PAGES" "$total")
    [[ ${#ranges[@]} -eq 0 ]] && { warn "Tidak ada halaman valid untuk: $pdf"; echo "SKIP $pdf (halaman tidak valid)" >> "$STATUS_FILE"; return; }

    # Lewati bila semua gambar target sudah ada (kecuali --force)
    if [[ "$FORCE" != 1 ]]; then
        local all_exist=1 rng first last p
        for rng in "${ranges[@]}"; do
            first="${rng%-*}"; last="${rng#*-}"
            for (( p=first; p<=last; p++ )); do
                if [[ ! -f "$OUTDIR/${base}_$(printf '%04d' "$p").$EXT" ]]; then
                    all_exist=0; break
                fi
            done
            [[ "$all_exist" == 0 ]] && break
        done
        if [[ "$all_exist" == 1 ]]; then
            log "SKIP  $base (gambar sudah ada)"
            write_log "SKIP  $pdf -> $OUTDIR/${base}_*.${EXT}"
            echo "SKIP $pdf" >> "$STATUS_FILE"
            return
        fi
    fi

    if [[ "$DRY_RUN" == 1 ]]; then
        log "RENCANA $pdf -> $OUTDIR/${base}_*.${EXT} (${FORMAT} ${DPI}dpi, rentang: ${ranges[*]})"
        echo "OK $pdf" >> "$STATUS_FILE"
        return
    fi

    local -a gargs=( "$GS_BIN" -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE="$DEVICE" -r"$DPI" )
    [[ "$FORMAT" == "jpeg" ]] && gargs+=( -dJPEGQ=92 )

    local ri rng first last pattern f pg real
    for ri in "${!ranges[@]}"; do
        rng="${ranges[$ri]}"; first="${rng%-*}"; last="${rng#*-}"
        # pola unik per rentang agar tidak saling menimpa
        pattern="$OUTDIR/.tmp_${base}_${ri}_%04d.$EXT"
        if "${gargs[@]}" -dFirstPage="$first" -dLastPage="$last" \
                -sOutputFile="$pattern" "$pdf" >/dev/null 2>&1; then
            for f in "$OUTDIR"/.tmp_${base}_${ri}_*.$EXT; do
                [[ -e "$f" ]] || continue
                pg="${f##*_}"
                pg="${pg%.$EXT}"
                pg=$(( 10#$pg ))
                real=$(( first + pg - 1 ))
                mv -f "$f" "$OUTDIR/${base}_$(printf '%04d' "$real").$EXT"
            done
        else
            err "gs gagal untuk: $pdf"
            write_log "FAIL  $pdf (gs error)"
            echo "FAIL $pdf" >> "$STATUS_FILE"
            return
        fi
    done

    log "OK    $base -> $OUTDIR/${base}_*.${EXT}"
    write_log "OK    $pdf -> $OUTDIR/${base}_*.${EXT}"
    echo "OK $pdf" >> "$STATUS_FILE"
}

# ----------------------------------------------------------------------------
#  Alur utama
# ----------------------------------------------------------------------------
log "Memulai — PDF: ${#FILES[@]} | format: $FORMAT | dpi: $DPI | pages: $PAGES | paralel: $CONCURRENT"
log "Output: $OUTDIR | Ghostscript: $GS_BIN"

STATUS_FILE="$(mktemp "${TMPDIR:-/tmp}/pdf2img_status.XXXXXX")"
trap 'rm -f "$STATUS_FILE"; jobs -p | xargs -r kill 2>/dev/null; exit 130' INT TERM

idx=0
running=0
for pdf in "${FILES[@]}"; do
    idx=$((idx + 1))
    (
        convert_one "$pdf"
    ) &
    running=$((running + 1))

    if (( running >= CONCURRENT )); then
        wait -n 2>/dev/null
        running=$((running - 1))
    fi
done

wait

# ----------------------------------------------------------------------------
#  Ringkasan
# ----------------------------------------------------------------------------
count=$(wc -l < "$STATUS_FILE")
ok=$(grep -c '^OK ' "$STATUS_FILE" || true)
skip=$(grep -c '^SKIP ' "$STATUS_FILE" || true)
failed=$(grep -c '^FAIL ' "$STATUS_FILE" || true)
rm -f "$STATUS_FILE"

[[ "$DRY_RUN" == 1 ]] && ok="$count"
log "Selesai. Diproses: $count | OK: $ok | Dilewati: $skip | Gagal: $failed"
[[ "$failed" -gt 0 ]] && { err "Ada $failed PDF yang gagal dikonversi."; exit 1; }
exit 0
