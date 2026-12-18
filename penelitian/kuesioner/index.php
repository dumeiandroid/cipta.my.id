<?php
/**
 * GENERATOR DATA DUMMY KUESIONER PSIKOLOGI
 * ------------------------------------------------------------
 * Membaca Kumpulan_Kuesioner_Psikologi.txt (folder yang sama),
 * mendeteksi skala/butir, lalu membangkitkan data responden
 * fiktif untuk latihan analisis (korelasi, uji-t, reliabilitas, dsb).
 *
 * Kebutuhan: PHP 7.0+ (disarankan 8.x), ekstensi mbstring dan zip.
 * Jalankan : php -S localhost:8000   lalu buka http://localhost:8000
 *
 * CATATAN: data yang dihasilkan 100% sintetis dan hanya untuk latihan.
 */
mb_internal_encoding('UTF-8');

const SOURCE_FILE = __DIR__ . '/Kumpulan_Kuesioner_Psikologi.txt';
const MAX_N       = 5000;
const PREVIEW_ROWS = 100;

/* Jenjang pendidikan terakhir: [label, usia minimum yang masuk akal, bobot "mahasiswa", bobot "umum"] */
const EDU_LEVELS = [
    ['Belum Tamat SD',     0,  0.001, 0.02],
    ['SD/Sederajat',       12, 0.003, 0.15],
    ['SMP/Sederajat',      15, 0.010, 0.20],
    ['SMA/SMK/Sederajat',  18, 0.620, 0.40],
    ['Diploma (D1-D3)',    21, 0.100, 0.05],
    ['Sarjana (S1/D4)',    22, 0.220, 0.15],
    ['Magister (S2)',      24, 0.040, 0.04],
    ['Doktor (S3)',        27, 0.006, 0.01],
];

/* ============================================================
 * 1. PARSER FILE TXT
 * ============================================================ */

function load_sections(string $path): array
{
    if (!is_readable($path)) return [];
    $t = str_replace(["\r\n", "\r"], "\n", (string)file_get_contents($path));
    $lines = explode("\n", $t);
    $H = str_repeat('#', 80);
    $secs = [];
    $cur = null;
    $n = count($lines);
    for ($i = 0; $i < $n; $i++) {
        $l = $lines[$i];
        // Pembuka bagian: ####, "N. JUDUL", [subjudul], ####
        if ($l === $H && isset($lines[$i + 1]) && preg_match('/^(\d+)\. (.+)$/u', $lines[$i + 1], $m)) {
            $sub = '';
            $end = null;
            if (($lines[$i + 2] ?? '') === $H) {
                $end = $i + 2;
            } elseif (($lines[$i + 3] ?? '') === $H) {
                $sub = trim($lines[$i + 2]);
                $end = $i + 3;
            }
            if ($end !== null) {
                if ($cur) $secs[] = $cur;
                $cur = ['no' => (int)$m[1], 'title' => trim($m[2]), 'sub' => $sub, 'body' => []];
                $i = $end;
                continue;
            }
        }
        if ($cur && preg_match('/^={10,}$/', $l)) { // penutup dokumen
            $secs[] = $cur;
            $cur = null;
            continue;
        }
        if ($cur) $cur['body'][] = $l;
    }
    if ($cur) $secs[] = $cur;
    foreach ($secs as &$sc) {
        $sc['src'] = ['status' => '', 'artikel' => '', 'berkas' => '', 'singkat' => ''];
        $keep = [];
        foreach ($sc['body'] as $ln) {
            if (preg_match('/^STATUS SUMBER:\s*(.+)$/u', $ln, $mm))        { $sc['src']['status']  = trim($mm[1]); }
            elseif (preg_match('/^SUMBER ARTIKEL:\s*(.+)$/u', $ln, $mm))   { $sc['src']['artikel'] = trim($mm[1]); }
            elseif (preg_match('/^SUMBER SINGKAT:\s*(.+)$/u', $ln, $mm))   { $sc['src']['singkat'] = trim($mm[1]); }
            elseif (preg_match('/^BERKAS LAMPIRAN:\s*(.+)$/u', $ln, $mm))  { $sc['src']['berkas']  = trim($mm[1]); }
            else $keep[] = $ln;
        }
        $sc['body'] = $keep;
    }
    unset($sc);
    return $secs;
}

/** Kelas CSS lencana status sumber. */
function src_class(string $st): string
{
    $u = mb_strtoupper($st);
    if ($u === 'JELAS') return 'sj';
    if ($u === 'SEBAGIAN') return 'ss';
    return 'sb';
}

/**
 * Label sumber singkat untuk nama berkas, mis. "Hakim dan Aristawati 2023" atau "Garcia et al 2023".
 * Memakai baris "SUMBER SINGKAT:" di berkas teks bila ada; jika tidak, diturunkan dari teks SUMBER ARTIKEL.
 */
function src_short(array $src): string
{
    if (($src['singkat'] ?? '') !== '') return $src['singkat'];
    $a = trim($src['artikel'] ?? '');
    if ($a === '' || mb_strtoupper($src['status'] ?? '') === 'BELUM ADA') return 'belum diketahui';
    if (!preg_match('/\(((?:19|20)\d{2})\)/u', $a, $ym, PREG_OFFSET_CAPTURE)) return 'sebagian diketahui';
    $year = $ym[1][0];
    $ap = substr($a, 0, $ym[0][1]);                       // bagian penulis (sebelum "(tahun)")
    $etal = (bool)preg_match('/\bet al\.?/iu', $ap);
    $ap = preg_replace('/,?\s*\bet al\.?/iu', '', $ap);
    $names = [];
    foreach (preg_split('/\s*(?:,|&)\s*/u', $ap) as $t) {
        $t = trim($t, " .");
        if ($t === '' || preg_match('/^(?:[A-Z]\.?(?:-|\s)?)+$/u', $t . '.')) continue;   // lewati inisial
        $names[] = $t;
    }
    if (!$names) return 'sebagian diketahui';
    if ($etal || count($names) >= 3) $who = $names[0] . ' et al';
    elseif (count($names) === 2)     $who = $names[0] . ' dan ' . $names[1];
    else                             $who = $names[0];
    return $who . ' ' . $year;
}

/** Sumber dianggap "diketahui" bila artikelnya teridentifikasi (status JELAS atau SEBAGIAN). */
function is_known(array $s): bool
{
    return in_array(mb_strtoupper($s['src']['status'] ?? ''), ['JELAS', 'SEBAGIAN'], true);
}

/** Teks sumber satu baris (untuk CSV/ringkasan). */
function src_text(array $src): string
{
    return $src['artikel'] !== '' ? $src['artikel'] : 'Belum tercatat di berkas sumber';
}

function is_item_line(string $tl): bool
{
    return (bool)preg_match(
        '/^(ITEM\s+\d+\.|\d{1,3}\*?\.\s+\S|[A-Z]{1,5}(?:-[A-Z]{1,3})?\d{1,2}r?\.\s+\S|Item\d+r?$|No\.\s*\d+$)/u',
        $tl
    );
}

/** Tebak rentang skala jawaban dari teks bagian. */
function guess_range(string $body): array
{
    if (preg_match_all('/(?<![\d.,])(\d)\s*=\s*[^\d\s]/u', $body, $m) && count($m[1]) >= 2) {
        $d = array_map('intval', $m[1]);
        return [min($d), max($d), false];
    }
    if (preg_match('/(?:jawaban|respons|skor|skala|likert)[^\n]{0,40}?(\d)\s*[–\-]\s*(\d)/iu', $body, $m)
        && (int)$m[2] > (int)$m[1]) {
        return [(int)$m[1], (int)$m[2], false];
    }
    if (preg_match('/likert\s*(\d)\s*poin/iu', $body, $m)) return [1, (int)$m[1], false];
    if (preg_match('/(\d)\s*tingkat/iu', $body, $m)) return [1, (int)$m[1], false];
    return [1, 5, true]; // tebakan
}

function extract_scales(array $sec): array
{
    $b = $sec['body'];
    $n = count($b);
    $groups = [];
    $codeIdx = [];
    $cur = null;
    $heading = '';

    for ($i = 0; $i < $n; $i++) {
        $tl = trim($b[$i]);
        if ($tl === '') continue;
        $num = null; $text = null; $star = false; $code = null; $rflag = false; $viaNo = false;

        if (preg_match('/^[A-Z]\.\s+(\S.{2,100})$/u', $tl, $m)) {
            $heading = $m[1];
            $cur = null;
            continue;
        }
        if (preg_match('/^ITEM\s+(\d+)\.\s+(\S.*)$/u', $tl, $m)) {
            $num = (int)$m[1]; $text = $m[2];
        } elseif (preg_match('/^(\d{1,3})(\*?)\.\s+(\S.*)$/u', $tl, $m)) {
            if (preg_match('/^(Subskala|Dimensi|Dokumen|Tabel)\b/u', $m[3])) {
                $heading = $m[3]; $cur = null; continue;
            }
            $num = (int)$m[1]; $star = ($m[2] === '*'); $text = $m[3];
        } elseif (preg_match('/^([A-Z]{1,5}(?:-[A-Z]{1,3})?)(\d{1,2})(r?)\.\s+(\S.*)$/u', $tl, $m)) {
            $code = $m[1]; $num = (int)$m[2]; $rflag = ($m[3] === 'r'); $text = $m[4];
        } elseif (preg_match('/^Item(\d+)(r?)$/u', $tl, $m)) {
            $num = (int)$m[1]; $rflag = ($m[2] === 'r');
            for ($j = $i + 1; $j < min($n, $i + 4); $j++) {
                if (trim($b[$j]) !== '' && preg_match('/^\s/', $b[$j])) { $text = trim($b[$j]); break; }
            }
        } elseif (preg_match('/^No\.\s*(\d+)$/u', $tl, $m)) {
            $num = (int)$m[1]; $viaNo = true;
            for ($j = $i + 1; $j < min($n, $i + 4); $j++) {
                if (preg_match('/^\s*Pernyataan:\s*(\S.*)$/u', $b[$j], $mm)) { $text = trim($mm[1]); break; }
            }
        } else {
            continue;
        }
        if ($text === null || $text === '') continue;

        // Penentuan kelompok butir
        if ($code !== null) {
            $key = $code;
            if (!isset($codeIdx[$key])) {
                $groups[] = ['label' => $heading !== '' ? $heading : $code, 'items' => []];
                $codeIdx[$key] = count($groups) - 1;
            }
            $gi = $codeIdx[$key];
        } else {
            if ($num === 1) {
                $groups[] = ['label' => $heading, 'items' => []];
                $cur = count($groups) - 1;
            } elseif ($cur !== null && ($num === count($groups[$cur]['items']) + 1
                    // format "No. n" boleh melompat satu nomor (mis. RES Indonesia: item 8 dihapus)
                    || ($viaNo && $num > ($groups[$cur]['last'] ?? 0) && $num <= ($groups[$cur]['last'] ?? 0) + 2))) {
                // lanjutan urutan
            } else {
                $cur = null;
                continue;
            }
            $gi = $cur;
        }

        // Deteksi butir dibalik (reverse)
        $ctx = $tl;
        for ($j = $i + 1; $j < min($n, $i + 5); $j++) {
            $raw = $b[$j];
            if (trim($raw) === '') continue;
            if (!preg_match('/^\s/', $raw)) break;
            if (is_item_line(trim($raw))) break;
            $ctx .= ' ' . $raw;
        }
        $rev = $star || $rflag
            || preg_match('/\b(reverse|unfavou?rable|dibalik)\b|balik skor:\s*ya\b|\(R\)/iu', $ctx);

        $groups[$gi]['last'] = $num;
        $groups[$gi]['items'][] = [
            'text' => $text,
            'rev'  => (bool)$rev,
            'ph'   => ($text[0] === '['),
        ];
    }

    // Saring kelompok yang layak
    $groups = array_values(array_filter($groups, function ($g) {
        $c = count($g['items']);
        if ($c < 3) return false;
        $ph = count(array_filter($g['items'], function ($x) { return $x['ph']; }));
        return $ph / $c < 0.5;
    }));

    [$min, $max, $guess] = guess_range(implode("\n", $b));
    $scales = [];
    foreach ($groups as $idx => $g) {
        $key = 'S' . $sec['no'] . (count($groups) > 1 ? chr(97 + $idx) : '');
        $items = [];
        foreach ($g['items'] as $k => $it) {
            $items[] = [
                'var'  => sprintf('%s_%02d', $key, $k + 1),
                'text' => $it['text'],
                'rev'  => $it['rev'],
            ];
        }
        $name = $sec['title'] . ($sec['sub'] !== '' ? ' | ' . $sec['sub'] : '');
        if (count($groups) > 1 && $g['label'] !== '') $name .= ' | ' . $g['label'];
        $scales[$key] = [
            'key' => $key, 'sec' => $sec['no'], 'name' => $name,
            'items' => $items, 'min' => $min, 'max' => $max, 'guess' => $guess,
            'src' => $sec['src'] ?? ['status' => '', 'artikel' => '', 'berkas' => ''],
        ];
    }
    return $scales;
}

function load_all_scales(): array
{
    $all = [];
    foreach (load_sections(SOURCE_FILE) as $sec) {
        // Rangkuman jurnal berisi ringkasan (judul bernomor "1. Latar belakang", dst.), bukan butir kuesioner.
        if (preg_match('/^RANGKUMAN JURNAL/iu', $sec['title'])) continue;
        foreach (extract_scales($sec) as $k => $s) $all[$k] = $s;
    }
    return $all;
}

/* ============================================================
 * 2. GENERATOR DATA
 * ============================================================ */

function rnorm(): float
{
    static $spare = null;
    if ($spare !== null) { $v = $spare; $spare = null; return $v; }
    do { $u = mt_rand() / mt_getrandmax(); } while ($u <= 1e-12);
    $v = mt_rand() / mt_getrandmax();
    $r = sqrt(-2 * log($u));
    $spare = $r * sin(2 * M_PI * $v);
    return $r * cos(2 * M_PI * $v);
}

/** Invers CDF normal baku (aproksimasi Acklam). */
function qnorm(float $p): float
{
    $a = [-3.969683028665376e+01, 2.209460984245205e+02, -2.759285104469687e+02, 1.383577518672690e+02, -3.066479806614716e+01, 2.506628277459239e+00];
    $b = [-5.447609879822406e+01, 1.615858368580409e+02, -1.556989798598866e+02, 6.680131188771972e+01, -1.328068155288572e+01];
    $c = [-7.784894002430293e-03, -3.223964580411365e-01, -2.400758277161838e+00, -2.549732539343734e+00, 4.374664141464968e+00, 2.938163982698783e+00];
    $d = [7.784695709041462e-03, 3.224671290700398e-01, 2.445134137142996e+00, 3.754408661907416e+00];
    $pl = 0.02425;
    if ($p < $pl) {
        $q = sqrt(-2 * log($p));
        return ((((($c[0] * $q + $c[1]) * $q + $c[2]) * $q + $c[3]) * $q + $c[4]) * $q + $c[5]) /
               (((($d[0] * $q + $d[1]) * $q + $d[2]) * $q + $d[3]) * $q + 1);
    }
    if ($p > 1 - $pl) {
        $q = sqrt(-2 * log(1 - $p));
        return -((((($c[0] * $q + $c[1]) * $q + $c[2]) * $q + $c[3]) * $q + $c[4]) * $q + $c[5]) /
                (((($d[0] * $q + $d[1]) * $q + $d[2]) * $q + $d[3]) * $q + 1);
    }
    $q = $p - 0.5;
    $r = $q * $q;
    return ((((($a[0] * $r + $a[1]) * $r + $a[2]) * $r + $a[3]) * $r + $a[4]) * $r + $a[5]) * $q /
           ((((($b[0] * $r + $b[1]) * $r + $b[2]) * $r + $b[3]) * $r + $b[4]) * $r + 1);
}

function thresholds(int $k): array
{
    $t = [];
    for ($j = 1; $j < $k; $j++) $t[] = qnorm($j / $k);
    return $t;
}

function generate(array $scales, array $o): array
{
    mt_srand((int)$o['seed']);
    $lam   = $o['loading'];
    $res   = sqrt(max(0.0, 1 - $lam * $lam));
    $rho   = $o['rho'];
    $gl    = sqrt($rho);          // bobot faktor umum
    $sl    = sqrt(1 - $rho);      // bobot khas skala
    $thr   = [];
    $bias  = [];                  // kesulitan butir tetap per butir
    foreach ($scales as $s) {
        $k = $s['max'] - $s['min'] + 1;
        $thr[$s['key']] = thresholds($k);
        foreach ($s['items'] as $it) $bias[$it['var']] = rnorm() * 0.3;
    }

    $rows = [];
    for ($i = 1; $i <= $o['n']; $i++) {
        $grp = null;
        $g = rnorm();
        if ($o['group']) {
            $grp = (mt_rand() / mt_getrandmax() < 0.5) ? 'Kelompok A' : 'Kelompok B';
            if ($grp === 'Kelompok B') $g += $o['effect'];
        }
        $age = (int)round(min($o['age_max'], max($o['age_min'], $o['age_mean'] + $o['age_sd'] * rnorm())));
        $jk  = (mt_rand() / mt_getrandmax() < $o['pct_f'] / 100) ? 'Perempuan' : 'Laki-laki';

        $edu = $o['edu'] ? edu_for((int)$o['seed'], $i, $age, $o['edu_profile']) : null;
        $row = ['id' => $i, 'grp' => $grp, 'jk' => $jk, 'usia' => $age, 'edu' => $edu, 'items' => [], 'tot' => []];
        foreach ($scales as $s) {
            $theta = $gl * $g + $sl * rnorm();
            $t = $thr[$s['key']];
            $miss = false;
            $sum = 0;
            foreach ($s['items'] as $it) {
                $dir = $it['rev'] ? -1 : 1;
                $x = $lam * $theta * $dir + $res * rnorm() + $o['shift'] + $bias[$it['var']];
                $cat = $s['min'];
                foreach ($t as $th) if ($th < $x) $cat++;
                if ($o['miss'] > 0 && mt_rand() / mt_getrandmax() < $o['miss'] / 100) {
                    $row['items'][$it['var']] = null;
                    $miss = true;
                } else {
                    $row['items'][$it['var']] = $cat;
                    $sum += $it['rev'] ? ($s['min'] + $s['max'] - $cat) : $cat;
                }
            }
            $row['tot'][$s['key']] = $miss ? null : $sum;
        }
        $rows[] = $row;
    }
    return $rows;
}

/**
 * Pendidikan terakhir disesuaikan usia: hanya jenjang yang usia minimumnya <= usia responden
 * yang boleh muncul. Memakai pengacak terpisah (crc32 dari seed+ID) agar data butir
 * untuk seed yang sama tidak berubah dan ID yang sama selalu mendapat nilai yang sama di semua berkas.
 */
function edu_for(int $seed, int $id, int $age, string $profile): string
{
    $col = $profile === 'umum' ? 3 : 2;
    $elig = [];
    $tot = 0.0;
    foreach (EDU_LEVELS as $lv) {
        if ($age >= $lv[1]) { $elig[] = $lv; $tot += $lv[$col]; }
    }
    if (!$elig) return EDU_LEVELS[0][0];
    $u = (crc32($seed . '|edu|' . $id) & 0xFFFFFFFF) / 4294967296 * $tot;
    foreach ($elig as $lv) {
        $u -= $lv[$col];
        if ($u <= 0) return $lv[0];
    }
    return end($elig)[0];
}

/* ============================================================
 * 3. STATISTIK RINGKAS
 * ============================================================ */

function var_s(array $x): float
{
    $n = count($x);
    if ($n < 2) return NAN;
    $m = array_sum($x) / $n;
    $s = 0.0;
    foreach ($x as $v) $s += ($v - $m) ** 2;
    return $s / ($n - 1);
}

function scale_stats(array $s, array $rows): array
{
    $tot = [];
    $mat = [];
    foreach ($rows as $r) {
        if ($r['tot'][$s['key']] === null) continue;
        $tot[] = $r['tot'][$s['key']];
        $line = [];
        foreach ($s['items'] as $it) {
            $v = $r['items'][$it['var']];
            $line[] = $it['rev'] ? ($s['min'] + $s['max'] - $v) : $v;
        }
        $mat[] = $line;
    }
    $k = count($s['items']);
    $alpha = NAN;
    if (count($mat) > 2 && $k > 1) {
        $sv = 0.0;
        for ($j = 0; $j < $k; $j++) $sv += var_s(array_column($mat, $j));
        $vt = var_s($tot);
        if ($vt > 0) $alpha = ($k / ($k - 1)) * (1 - $sv / $vt);
    }
    $mean = count($tot) ? array_sum($tot) / count($tot) : NAN;
    return [
        'n' => count($tot), 'k' => $k, 'mean' => $mean,
        'sd' => count($tot) > 1 ? sqrt(var_s($tot)) : NAN, 'alpha' => $alpha,
        'min' => $tot ? min($tot) : NAN, 'max' => $tot ? max($tot) : NAN,
    ];
}

/* ============================================================
 * 4. INPUT & OUTPUT
 * ============================================================ */

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function pv(string $k, $d = '') { return $_POST[$k] ?? $d; }
function pnum(string $k, float $d, float $lo, float $hi): float
{
    $v = isset($_POST[$k]) && is_numeric(str_replace(',', '.', (string)$_POST[$k]))
        ? (float)str_replace(',', '.', (string)$_POST[$k]) : $d;
    return max($lo, min($hi, $v));
}

function build_columns(array $scales, array $o): array
{
    $cols = ['ID'];
    if ($o['group']) $cols[] = 'Kelompok';
    array_push($cols, 'Jenis_Kelamin', 'Usia');
    if ($o['edu']) $cols[] = 'Pendidikan_Terakhir';
    foreach ($scales as $s) foreach ($s['items'] as $it) $cols[] = $it['var'];
    if ($o['totals']) foreach ($scales as $s) $cols[] = 'TOTAL_' . $s['key'];
    return $cols;
}

function row_values(array $r, array $scales, array $o): array
{
    $v = [$r['id']];
    if ($o['group']) $v[] = $r['grp'];
    array_push($v, $r['jk'], $r['usia']);
    if ($o['edu']) $v[] = $r['edu'];
    foreach ($scales as $s) foreach ($s['items'] as $it) $v[] = $r['items'][$it['var']];
    if ($o['totals']) foreach ($scales as $s) $v[] = $r['tot'][$s['key']];
    return $v;
}

/** Nama file aman dari judul kuesioner (tanpa ekstensi), unik dalam satu ZIP. */
function safe_filename(string $name, array &$used, string $suffix = ''): string
{
    // Nama skala = "Judul | Subjudul | Label"; berkas memakai judul (+ label bila ada beberapa skala per bagian)
    $parts = explode(' | ', $name);
    $n = $parts[0];
    if (count($parts) > 2) $n .= ' - ' . end($parts);
    $n = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $n);
    $n = trim((string)preg_replace('/\s+/u', ' ', $n), " .");
    if (mb_strlen($n) > 100) {
        $cut = mb_substr($n, 0, 100);
        $sp = mb_strrpos($cut, ' ');
        $n = rtrim($sp !== false && $sp > 50 ? mb_substr($cut, 0, $sp) : $cut, " .,-");
    }
    if ($n === '') $n = 'kuesioner';
    if ($suffix !== '') {
        $sx = preg_replace('/[\\\\\/:*?"<>|&\x00-\x1F]+/u', ' ', $suffix);
        $sx = trim((string)preg_replace('/\s+/u', ' ', $sx), " .");
        if ($sx !== '') $n .= ' - Sumber ' . $sx;
    }
    $base = $n;
    $i = 2;
    while (isset($used[mb_strtolower($n)])) $n = $base . ' (' . $i++ . ')';
    $used[mb_strtolower($n)] = true;
    return $n;
}

function csv_string(array $scale, array $rows, array $o): string
{
    $f = fopen('php://temp', 'w+');
    $d = $o['delim'];
    $one = [$scale];
    fputcsv($f, build_columns($one, $o), $d);
    foreach ($rows as $r) fputcsv($f, row_values($r, $one, $o), $d);
    rewind($f);
    $out = "\xEF\xBB\xBF" . stream_get_contents($f);
    fclose($f);
    return $out;
}

function xls_string(array $scale, array $rows, array $o): string
{
    $one = [$scale];
    $out = '<html><head><meta charset="UTF-8"></head><body><table border="1"><tr>';
    foreach (build_columns($one, $o) as $c) $out .= '<th>' . h($c) . '</th>';
    $out .= '</tr>';
    foreach ($rows as $r) {
        $out .= '<tr>';
        foreach (row_values($r, $one, $o) as $v) $out .= '<td>' . h($v ?? '') . '</td>';
        $out .= '</tr>';
    }
    return $out . '</table></body></html>';
}

function codebook_string(array $scale, array $o): string
{
    $f = fopen('php://temp', 'w+');
    $d = $o['delim'];
    $sr = $scale['src'];
    $sx = [$sr['status'], src_text($sr), $sr['berkas']];
    fputcsv($f, ['Variabel', 'Skala', 'Bunyi_Butir', 'Butir_Dibalik', 'Min', 'Maks', 'Status_Sumber', 'Sumber_Artikel', 'Berkas_Lampiran'], $d);
    foreach ($scale['items'] as $it) {
        fputcsv($f, array_merge([$it['var'], $scale['name'], $it['text'], $it['rev'] ? 'Ya' : 'Tidak', $scale['min'], $scale['max']], $sx), $d);
    }
    if ($o['edu']) {
        fputcsv($f, array_merge(['Pendidikan_Terakhir', 'Data demografis', 'Pendidikan terakhir responden (disesuaikan usia; profil ' . ($o['edu_profile'] === 'umum' ? 'populasi umum' : 'mahasiswa') . ')', '-', '', ''], $sx), $d);
    }
    if ($o['totals']) {
        fputcsv($f, array_merge(['TOTAL_' . $scale['key'], $scale['name'], 'Skor total (butir dibalik sudah dikoding ulang)', '-', '', ''], $sx), $d);
    }
    rewind($f);
    $out = "\xEF\xBB\xBF" . stream_get_contents($f);
    fclose($f);
    return $out;
}

/**
 * Kirim ZIP berisi satu berkas per kuesioner yang dicentang.
 * Nama berkas = nama kuesioner.  $kind: csv | xls | kamus
 */
function send_zip(string $kind, array $scales, array $rows, array $o): void
{
    if (!class_exists('ZipArchive')) {
        die('Ekstensi PHP "zip" belum aktif. Buka php.ini, hapus tanda ; pada baris extension=zip, lalu restart Apache.');
    }
    $ext = $kind === 'xls' ? 'xls' : 'csv';
    $tmp = tempnam(sys_get_temp_dir(), 'kzip');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) die('Gagal membuat berkas ZIP.');
    $used = [];
    $mf = fopen('php://temp', 'w+');
    fputcsv($mf, ['Berkas', 'Kode', 'Skala', 'Jumlah_Butir', 'Kelompok_Sumber', 'Status_Sumber', 'Sumber_Singkat', 'Sumber_Artikel', 'Berkas_Lampiran'], $o['delim']);
    foreach ($scales as $s) {
        $fn = safe_filename($s['name'], $used, src_short($s['src'])) . '.' . $ext;
        fputcsv($mf, [$fn, $s['key'], $s['name'], count($s['items']), is_known($s) ? 'Sumber diketahui' : 'Sumber belum diketahui', $s['src']['status'], src_short($s['src']), src_text($s['src']), $s['src']['berkas']], $o['delim']);
        if ($kind === 'xls')        $data = xls_string($s, $rows, $o);
        elseif ($kind === 'kamus')  $data = codebook_string($s, $o);
        else                        $data = csv_string($s, $rows, $o);
        $zip->addFromString($fn, $data);
    }
    rewind($mf);
    $zip->addFromString('00_Daftar_Sumber_Artikel.csv', "\xEF\xBB\xBF" . stream_get_contents($mf));
    fclose($mf);
    $zip->close();
    $prefix = $kind === 'kamus' ? 'kamus_data_' : 'data_dummy_';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $prefix . $o['seed'] . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

/** Tampilkan kartu data + ringkasan untuk satu kelompok skala (diketahui / belum diketahui). */
function render_group(array $grp, array $fnames, array $rows, array $opt): void
{
    if (!$grp) { echo '<p class="note">Tidak ada skala terpilih pada kelompok ini.</p>'; return; }
    $f = function ($x, $d = 2) { return is_nan((float)$x) ? '–' : number_format((float)$x, $d, ',', '.'); };
    foreach ($grp as $key => $s) {
        $one   = [$s];
        $fname = $fnames[$key];
        $cols  = build_columns($one, $opt);
        $texts = [];
        foreach ($s['items'] as $it) $texts[$it['var']] = $it['text'] . ($it['rev'] ? ' (dibalik)' : '');
        ?>
  <div class="card">
    <h2><?= h($fname) ?> <span class="note">(<?= count($s['items']) ?> butir &middot; berkas: <code><?= h($fname) ?>.csv</code>)</span></h2>
    <div class="srcbox"><span class="<?= src_class($s['src']['status']) ?>"><?= h($s['src']['status'] !== '' ? $s['src']['status'] : 'TANPA STATUS') ?></span><b>Sumber artikel:</b> <?= h(src_text($s['src'])) ?><?= $s['src']['berkas'] !== '' ? '<br><span class="note">Berkas lampiran: ' . h($s['src']['berkas']) . '</span>' : '' ?></div>
    <div class="tw">
      <table>
        <thead><tr>
          <?php foreach ($cols as $c): ?>
            <th title="<?= h($texts[$c] ?? '') ?>"><?= h($c) ?></th>
          <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach (array_slice($rows, 0, PREVIEW_ROWS) as $r): ?>
          <tr>
          <?php foreach (row_values($r, $one, $opt) as $v): ?>
            <td<?= $v === null ? ' class="na"' : '' ?>><?= $v === null ? '–' : h($v) ?></td>
          <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="note">
      <?= count($rows) > PREVIEW_ROWS ? 'Menampilkan ' . PREVIEW_ROWS . ' baris pertama dari ' . count($rows) . '; berkas unduhan memuat seluruh data. ' : '' ?>
      Arahkan kursor ke nama kolom untuk melihat bunyi butir. Sel &ldquo;–&rdquo; = data hilang.
    </p>
  </div>
        <?php
    }
    ?>
  <div class="card">
    <h2>Ringkasan per skala (dihitung dari data yang dibuat)</h2>
    <div class="tw" style="max-height:none">
      <table class="st">
        <tr><th>Kode</th><th>Skala</th><th>Butir</th><th>N valid</th><th>Rentang skor total</th><th>Rata-rata</th><th>SD</th><th>Cronbach&rsquo;s &alpha;</th><th>Sumber artikel</th></tr>
        <?php foreach ($grp as $s): $st = scale_stats($s, $rows); ?>
          <tr>
            <td><?= h($s['key']) ?></td>
            <td style="white-space:normal;min-width:260px"><?= h($s['name']) ?></td>
            <td><?= $st['k'] ?></td><td><?= $st['n'] ?></td>
            <td><?= $f($s['min'] * $st['k'], 0) ?>–<?= $f($s['max'] * $st['k'], 0) ?></td>
            <td><?= $f($st['mean']) ?></td><td><?= $f($st['sd']) ?></td><td><?= $f($st['alpha']) ?></td>
            <td style="white-space:normal;min-width:320px"><span class="<?= src_class($s['src']['status']) ?>"><?= h($s['src']['status']) ?></span> <?= h(src_text($s['src'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
    <?php
}

/* ============================================================
 * 5. ALUR UTAMA
 * ============================================================ */

$allScales = load_all_scales();
$nKnown    = count(array_filter($allScales, 'is_known'));
$nUnknown  = count($allScales) - $nKnown;
$action    = pv('action', '');
$error     = '';
$rows      = null;
$sel       = [];
$opt       = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    $picked = array_values(array_filter((array)pv('pilih', []), function ($k) use ($allScales) { return isset($allScales[$k]); }));
    foreach ($picked as $k) {
        $s = $allScales[$k];
        $mn = (int)($_POST['min'][$k] ?? $s['min']);
        $mx = (int)($_POST['max'][$k] ?? $s['max']);
        $mn = max(0, min(9, $mn));
        $mx = max($mn + 1, min(11, $mx));
        $s['min'] = $mn; $s['max'] = $mx;
        $sel[$k] = $s;
    }
    $seedIn = trim((string)pv('seed', ''));
    $opt = [
        'n'       => (int)pnum('n', 100, 1, MAX_N),
        'seed'    => ctype_digit($seedIn) ? (int)substr($seedIn, 0, 9) : random_int(1, 999999999),
        'loading' => pnum('loading', 0.65, 0.05, 0.95),
        'shift'   => pnum('shift', 0, -1.5, 1.5),
        'rho'     => pnum('rho', 0.3, 0, 0.9),
        'miss'    => pnum('miss', 0, 0, 30),
        'age_min' => (int)pnum('age_min', 18, 10, 80),
        'age_max' => (int)pnum('age_max', 25, 10, 90),
        'age_mean' => pnum('age_mean', 20.5, 10, 90),
        'age_sd'  => pnum('age_sd', 1.8, 0.1, 20),
        'pct_f'   => pnum('pct_f', 60, 0, 100),
        'group'   => pv('group', '') === '1',
        'effect'  => pnum('effect', 0.4, -2, 2),
        'totals'  => pv('totals', '') === '1',
        'delim'   => pv('delim', ',') === ';' ? ';' : ',',
        'edu'     => pv('edu', '') === '1',
        'edu_profile' => pv('edu_profile', 'mhs') === 'umum' ? 'umum' : 'mhs',
    ];
    if ($opt['age_max'] < $opt['age_min']) $opt['age_max'] = $opt['age_min'];

    if (!$sel) {
        $error = 'Pilih minimal satu skala/kuesioner terlebih dahulu.';
    } else {
        $rows = generate($sel, $opt);
        if (in_array($action, ['csv', 'xls', 'kamus'], true)) send_zip($action, $sel, $rows, $opt);
    }
}

// Nilai awal form
$F = [
    'n' => pv('n', 100), 'seed' => $opt ? $opt['seed'] : pv('seed', ''),
    'loading' => pv('loading', 0.65), 'shift' => pv('shift', 0), 'rho' => pv('rho', 0.3),
    'miss' => pv('miss', 0), 'age_min' => pv('age_min', 18), 'age_max' => pv('age_max', 25),
    'age_mean' => pv('age_mean', 20.5), 'age_sd' => pv('age_sd', 1.8), 'pct_f' => pv('pct_f', 60),
    'effect' => pv('effect', 0.4),
];
$checkedGroup  = ($_SERVER['REQUEST_METHOD'] !== 'POST') ? false : pv('group', '') === '1';
$checkedTotals = ($_SERVER['REQUEST_METHOD'] !== 'POST') ? true : pv('totals', '') === '1';
$checkedEdu    = ($_SERVER['REQUEST_METHOD'] !== 'POST') ? true : pv('edu', '') === '1';
$eduProfSel    = pv('edu_profile', 'mhs');
$delimSel      = pv('delim', ',');
$pickedKeys    = (array)pv('pilih', []);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Generator Data Dummy Kuesioner Psikologi</title>
<style>
:root{--bg:#f6f7fb;--card:#fff;--ink:#1f2937;--mut:#6b7280;--line:#e5e7eb;--acc:#2f5d9e;--acc2:#e8f0fb;--warn:#b45309}
*{box-sizing:border-box}
body{margin:0;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
.wrap{max-width:1180px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:22px;margin:0 0 4px}
.sub{color:var(--mut);margin:0 0 20px}
.card{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:18px;margin-bottom:16px}
.card h2{font-size:16px;margin:0 0 12px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
label{display:block;font-size:13px;color:var(--mut);margin-bottom:3px}
input[type=number],input[type=text],select{width:100%;padding:7px 9px;border:1px solid #cbd5e1;border-radius:6px;font:inherit}
.hint{font-size:12px;color:var(--mut);margin-top:2px}
.scales{max-height:420px;overflow:auto;border:1px solid var(--line);border-radius:8px}
.sc{display:grid;grid-template-columns:28px 1fr 110px;gap:8px;padding:8px 10px;border-bottom:1px solid var(--line);align-items:start}
.sc:last-child{border-bottom:0}
.sc:hover{background:#fafbff}
.sc .nm{font-weight:600;font-size:13.5px}
.sc .meta{font-size:12px;color:var(--mut)}
.rng{display:flex;gap:4px;align-items:center;font-size:12px;color:var(--mut)}
.rng input{width:46px;padding:4px 5px}
details summary{cursor:pointer;color:var(--acc);font-size:12px;margin-top:3px}
details ol{margin:6px 0 0 18px;padding:0;font-size:12px;color:#374151}
.tag{display:inline-block;background:#fef3c7;color:var(--warn);border-radius:4px;padding:0 5px;font-size:11px;margin-left:4px}
.tagr{display:inline-block;background:#fee2e2;color:#b91c1c;border-radius:4px;padding:0 4px;font-size:11px}
.bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px}
button,.btn{background:var(--acc);color:#fff;border:0;border-radius:7px;padding:9px 16px;font:inherit;cursor:pointer}
button.sec{background:var(--acc2);color:var(--acc)}
button.sm{padding:5px 10px;font-size:13px}
.err{background:#fee2e2;color:#991b1b;padding:10px 12px;border-radius:8px;margin-bottom:12px}
.tw{overflow:auto;max-height:560px;border:1px solid var(--line);border-radius:8px}
table{border-collapse:collapse;font-size:12.5px;white-space:nowrap}
th,td{padding:4px 8px;border-bottom:1px solid var(--line);text-align:center}
th{position:sticky;top:0;background:#eef2f9;z-index:1}
td:first-child,th:first-child{position:sticky;left:0;background:#f8fafc;z-index:2}
th:first-child{z-index:3}
td.na{color:#bbb}
.st td,.st th{text-align:left;position:static}
.st th{background:#eef2f9}
.note{font-size:12.5px;color:var(--mut)}
.tabs{display:flex;gap:6px;margin:0 0 10px;border-bottom:2px solid var(--line)}
.tab{background:transparent;color:var(--mut);border:0;border-bottom:3px solid transparent;border-radius:0;padding:8px 14px;margin-bottom:-2px;font:inherit;font-weight:600;cursor:pointer}
.tab.on{color:var(--acc);border-bottom-color:var(--acc)}
.src{font-size:12px;color:#374151;margin-top:3px}
.sj,.ss,.sb{display:inline-block;border-radius:4px;padding:0 6px;font-size:11px;font-weight:600;margin-right:4px}
.sj{background:#dcfce7;color:#166534}.ss{background:#fef3c7;color:#92400e}.sb{background:#fee2e2;color:#991b1b}
.srcbox{background:#f8fafc;border:1px solid var(--line);border-left:3px solid var(--acc);border-radius:6px;padding:7px 10px;margin:0 0 10px;font-size:12.5px}
</style>
</head>
<body>
<div class="wrap">
<h1>Generator Data Dummy Kuesioner Psikologi</h1>
<p class="sub">Membaca <code>Kumpulan_Kuesioner_Psikologi.txt</code>, lalu membuat data responden fiktif untuk latihan analisis. Setiap kuesioner yang dicentang menjadi satu berkas tersendiri (diunduh dalam ZIP, nama berkas = nama kuesioner + sumber artikel). Data bersifat sintetis dan tidak berasal dari responden nyata. Setiap kuesioner disertai keterangan artikel sumbernya (dibaca dari baris <code>SUMBER ARTIKEL</code> pada berkas teks); ZIP juga memuat <code>00_Daftar_Sumber_Artikel.csv</code>.</p>

<?php if (!$allScales): ?>
  <div class="err">File <code>Kumpulan_Kuesioner_Psikologi.txt</code> tidak ditemukan atau tidak dapat dibaca. Letakkan di folder yang sama dengan <code>index.php</code>.</div>
<?php endif; ?>
<?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>

<form method="post" id="f">
  <div class="card">
    <h2>1. Pilih kuesioner / skala <span class="note">(terdeteksi: <?= count($allScales) ?>)</span></h2>
    <div class="tabs">
      <button type="button" class="tab on" id="tabK" data-ns="list" data-k="k" onclick="listTab('k')">Sumber diketahui (<?= $nKnown ?>)</button>
      <button type="button" class="tab" id="tabU" data-ns="list" data-k="u" onclick="listTab('u')">Sumber belum diketahui (<?= $nUnknown ?>)</button>
    </div>
    <div class="bar">
      <input type="text" id="cari" placeholder="Cari skala atau penulis (mis. DASS, burnout, Garcia)..." style="max-width:320px">
      <button type="button" class="sec sm" onclick="tick(true)">Pilih yang tampil</button>
      <button type="button" class="sec sm" onclick="tick(false)">Kosongkan yang tampil</button>
      <button type="button" class="sec sm" onclick="tickAll(false)">Kosongkan semua</button>
      <span class="note" id="cnt"></span>
    </div>
    <div class="scales" id="list">
    <?php foreach ($allScales as $k => $s):
        $isOn = in_array($k, $pickedKeys, true);
        $mn = $_POST['min'][$k] ?? $s['min'];
        $mx = $_POST['max'][$k] ?? $s['max'];
        $nrev = count(array_filter($s['items'], function ($x) { return $x['rev']; }));
    ?>
      <div class="sc" data-k="<?= is_known($s) ? 'k' : 'u' ?>" data-t="<?= h(mb_strtolower($s['name'] . ' ' . $s['src']['artikel'] . ' ' . $s['src']['berkas'])) ?>">
        <input type="checkbox" name="pilih[]" value="<?= h($k) ?>" <?= $isOn ? 'checked' : '' ?>>
        <div>
          <div class="nm"><?= h($s['name']) ?></div>
          <div class="meta">Kode <?= h($k) ?> &middot; <?= count($s['items']) ?> butir<?= $nrev ? " &middot; $nrev butir dibalik" : '' ?><?= $s['guess'] ? '<span class="tag">rentang skala = tebakan, periksa</span>' : '' ?></div>
          <div class="src"><span class="<?= src_class($s['src']['status']) ?>"><?= h($s['src']['status'] !== '' ? $s['src']['status'] : 'TANPA STATUS') ?></span><b>Sumber:</b> <?= h(src_text($s['src'])) ?><?= $s['src']['berkas'] !== '' ? ' <i>[berkas: ' . h($s['src']['berkas']) . ']</i>' : '' ?></div>
          <details><summary>Lihat butir</summary><ol>
            <?php foreach ($s['items'] as $it): ?>
              <li><?= h($it['text']) ?><?= $it['rev'] ? ' <span class="tagr">R</span>' : '' ?></li>
            <?php endforeach; ?>
          </ol></details>
        </div>
        <div class="rng">skala
          <input type="number" name="min[<?= h($k) ?>]" value="<?= h($mn) ?>" min="0" max="9">–
          <input type="number" name="max[<?= h($k) ?>]" value="<?= h($mx) ?>" min="1" max="11">
        </div>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="note">&ldquo;Sumber diketahui&rdquo; = artikel sumber teridentifikasi (status JELAS atau SEBAGIAN); &ldquo;belum diketahui&rdquo; = status BELUM ADA. Skala yang dicentang di kedua tab tetap ikut dibuat. Rentang skala (nilai terendah–tertinggi) dibaca otomatis dari teks; ubah bila tidak sesuai. Butir bertanda <span class="tagr">R</span> dibalik (reverse) dan datanya dibuat berlawanan arah dengan sifat yang diukur.</p>
  </div>

  <div class="card">
    <h2>2. Jumlah &amp; karakteristik responden</h2>
    <div class="grid">
      <div><label>Jumlah responden (maks <?= MAX_N ?>)</label><input type="number" name="n" value="<?= h($F['n']) ?>" min="1" max="<?= MAX_N ?>"></div>
      <div><label>Seed acak (kosongkan = acak)</label><input type="text" name="seed" value="<?= h($F['seed']) ?>" inputmode="numeric"><div class="hint">Seed sama = data sama persis.</div></div>
      <div><label>Persentase perempuan (%)</label><input type="number" name="pct_f" value="<?= h($F['pct_f']) ?>" min="0" max="100"></div>
      <div><label>Usia: rata-rata</label><input type="number" step="0.1" name="age_mean" value="<?= h($F['age_mean']) ?>"></div>
      <div><label>Usia: SD</label><input type="number" step="0.1" name="age_sd" value="<?= h($F['age_sd']) ?>"></div>
      <div><label>Usia: minimum</label><input type="number" name="age_min" value="<?= h($F['age_min']) ?>"></div>
      <div><label>Usia: maksimum</label><input type="number" name="age_max" value="<?= h($F['age_max']) ?>"></div>
    </div>
    <div class="grid" style="margin-top:12px">
      <div><label><input type="checkbox" name="edu" value="1" <?= $checkedEdu ? 'checked' : '' ?>> Sertakan kolom pendidikan terakhir</label>
        <select name="edu_profile"><option value="mhs" <?= $eduProfSel !== 'umum' ? 'selected' : '' ?>>Profil mahasiswa (dominan SMA/SMK &amp; S1)</option><option value="umum" <?= $eduProfSel === 'umum' ? 'selected' : '' ?>>Profil populasi umum (lebih beragam)</option></select>
        <div class="hint">Disesuaikan usia: SD &ge; 12 th, SMP &ge; 15, SMA/SMK &ge; 18, Diploma &ge; 21, S1 &ge; 22, S2 &ge; 24, S3 &ge; 27. Jenjang yang belum masuk akal untuk usia tersebut tidak akan muncul.</div></div>
    </div>
  </div>

  <div class="card">
    <h2>3. Karakter data (untuk latihan analisis)</h2>
    <div class="grid">
      <div><label>Konsistensi butir dalam skala (0,05–0,95)</label><input type="number" step="0.05" name="loading" value="<?= h($F['loading']) ?>"><div class="hint">Makin tinggi, Cronbach&rsquo;s alpha makin tinggi.</div></div>
      <div><label>Korelasi antar skala (0–0,9)</label><input type="number" step="0.05" name="rho" value="<?= h($F['rho']) ?>"><div class="hint">Untuk latihan korelasi/regresi.</div></div>
      <div><label>Kecenderungan jawaban (&minus;1,5 s.d. 1,5)</label><input type="number" step="0.1" name="shift" value="<?= h($F['shift']) ?>"><div class="hint">Positif = condong ke jawaban tinggi.</div></div>
      <div><label>Data hilang (%)</label><input type="number" step="1" name="miss" value="<?= h($F['miss']) ?>" min="0" max="30"><div class="hint">Untuk latihan membersihkan data.</div></div>
    </div>
    <div class="grid" style="margin-top:12px">
      <div><label><input type="checkbox" name="group" value="1" <?= $checkedGroup ? 'checked' : '' ?>> Buat variabel kelompok (A/B)</label>
        <input type="number" step="0.1" name="effect" value="<?= h($F['effect']) ?>"><div class="hint">Selisih kelompok B terhadap A (satuan SD) untuk latihan uji-t/ANOVA.</div></div>
      <div><label><input type="checkbox" name="totals" value="1" <?= $checkedTotals ? 'checked' : '' ?>> Sertakan kolom skor total per skala</label><div class="hint">Butir dibalik otomatis dikoding ulang.</div></div>
      <div><label>Pemisah kolom CSV</label>
        <select name="delim"><option value="," <?= $delimSel === ',' ? 'selected' : '' ?>>Koma ( , )</option><option value=";" <?= $delimSel === ';' ? 'selected' : '' ?>>Titik koma ( ; ) &ndash; Excel Indonesia</option></select></div>
    </div>
  </div>

  <div class="bar">
    <button type="submit" name="action" value="preview">Buat &amp; tampilkan data</button>
    <button type="submit" name="action" value="csv" class="sec">Unduh ZIP (CSV per kuesioner)</button>
    <button type="submit" name="action" value="xls" class="sec">Unduh ZIP (Excel per kuesioner)</button>
    <button type="submit" name="action" value="kamus" class="sec">Unduh ZIP kamus data</button>
  </div>
</form>

<?php if ($rows !== null && $sel):
    $usedNames = [];
    $fnames = [];
    foreach ($sel as $k => $s) $fnames[$k] = safe_filename($s['name'], $usedNames, src_short($s['src']));
    $grpK = array_filter($sel, 'is_known');
    $grpU = array_filter($sel, function ($s) { return !is_known($s); });
    $resTab = $grpK || !$grpU ? 'k' : 'u';
?>
  <p class="note"><?= count($rows) ?> responden &middot; <?= count($sel) ?> kuesioner &rarr; <?= count($sel) ?> berkas dalam ZIP &middot; seed <?= h($opt['seed']) ?>. Responden dengan ID yang sama di tiap berkas adalah orang yang sama.</p>
  <div class="tabs">
    <button type="button" class="tab <?= $resTab === 'k' ? 'on' : '' ?>" data-ns="res" data-k="k" onclick="setTab('res','k')">Sumber diketahui (<?= count($grpK) ?>)</button>
    <button type="button" class="tab <?= $resTab === 'u' ? 'on' : '' ?>" data-ns="res" data-k="u" onclick="setTab('res','u')">Sumber belum diketahui (<?= count($grpU) ?>)</button>
  </div>
  <div data-pns="res" data-k="k" style="<?= $resTab === 'k' ? '' : 'display:none' ?>"><?php render_group($grpK, $fnames, $rows, $opt); ?></div>
  <div data-pns="res" data-k="u" style="<?= $resTab === 'u' ? '' : 'display:none' ?>"><?php render_group($grpU, $fnames, $rows, $opt); ?></div>
<?php endif; ?>

</div>
<script>
const cari = document.getElementById('cari'), cnt = document.getElementById('cnt');
let tabList = '<?= $nKnown > 0 || $nUnknown === 0 ? 'k' : 'u' ?>';
function upd(){ cnt.textContent = document.querySelectorAll('#list input[name="pilih[]"]:checked').length + ' skala dipilih (semua tab)'; }
function terapkan(){
  const q = cari.value.toLowerCase().trim();
  document.querySelectorAll('#list .sc').forEach(e => {
    e.style.display = (e.dataset.k === tabList && e.dataset.t.includes(q)) ? '' : 'none';
  });
  document.querySelectorAll('.tab[data-ns="list"]').forEach(b => b.classList.toggle('on', b.dataset.k === tabList));
}
function listTab(k){ tabList = k; terapkan(); }
function setTab(ns, k){
  document.querySelectorAll('.tab[data-ns="' + ns + '"]').forEach(b => b.classList.toggle('on', b.dataset.k === k));
  document.querySelectorAll('[data-pns="' + ns + '"]').forEach(p => p.style.display = (p.dataset.k === k) ? '' : 'none');
}
cari.addEventListener('input', terapkan);
function tick(v){
  document.querySelectorAll('#list .sc').forEach(e => {
    if (e.style.display !== 'none') e.querySelector('input[type=checkbox]').checked = v;
  });
  upd();
}
function tickAll(v){
  document.querySelectorAll('#list input[type=checkbox]').forEach(c => c.checked = v);
  upd();
}
document.getElementById('list').addEventListener('change', upd);
terapkan();
upd();
</script>
</body>
</html>