<?php

/* Cadangan jika ekstensi mbstring belum aktif di PHP */
if (!function_exists('mb_strtolower')) { function mb_strtolower($s, $enc = null) { return strtolower($s); } }
if (!function_exists('mb_strlen'))     { function mb_strlen($s, $enc = null) { return strlen($s); } }
if (!function_exists('mb_substr'))     { function mb_substr($s, $start, $len = null, $enc = null) { return $len === null ? substr($s, $start) : substr($s, $start, $len); } }
if (!defined('MB_CASE_TITLE'))         { define('MB_CASE_TITLE', 2); }
if (!function_exists('mb_convert_case')) { function mb_convert_case($s, $mode, $enc = null) { return ucwords(strtolower($s)); } }

function load_data($file) {
    if (!is_file($file)) return false;
    $d = json_decode(file_get_contents($file), true);
    return is_array($d) ? $d : false;
}

// huruf kecil, buang tanda baca, rapikan spasi (spasi antar kata DIPERTAHANKAN)
function normalize($text) {
    $t = mb_strtolower(trim($text), 'UTF-8');
    $t = preg_replace('/[^\p{L}\p{N}\s]/u', '', $t);
    return trim(preg_replace('/\s+/u', ' ', $t));
}

// gabungan kemiripan karakter + kemiripan kata (0-100)
function similarity($a, $b) {
    if ($a === '' || $b === '') return 0;
    if ($a === $b) return 100;
    similar_text($a, $b, $chars);
    $ta = array_unique(explode(' ', $a));
    $tb = array_unique(explode(' ', $b));
    $union = count(array_unique(array_merge($ta, $tb)));
    $words = count(array_intersect($ta, $tb)) / $union * 100;
    return 0.5 * $chars + 0.5 * $words;
}

// "input" di data.json boleh string atau array berisi beberapa variasi pertanyaan
function best_match($input, $qna) {
    $n = normalize($input);
    $best = null;
    $max = 0;
    foreach ($qna as $i => $entry) {
        foreach ((array)($entry['input'] ?? []) as $pattern) {
            $s = similarity($n, normalize($pattern));
            if ($s > $max) { $max = $s; $best = $i; }
        }
    }
    return [$best, $max];
}

/* ---------- Kalkulator aman (tanpa eval) ---------- */
class Calc {
    public $t;
    public $p = 0;
    function __construct($t) { $this->t = $t; }

    static function run($expr) {
        preg_match_all('/\d+(?:\.\d+)?|[+\-*\/()]/', $expr, $m);
        $c = new Calc($m[0]);
        $v = $c->expr();
        if ($c->p !== count($c->t)) throw new Exception('syntax');
        return $v;
    }
    function expr() {
        $v = $this->term();
        while (in_array($this->t[$this->p] ?? '', ['+', '-'], true)) {
            $op = $this->t[$this->p++];
            $r = $this->term();
            $v = $op === '+' ? $v + $r : $v - $r;
        }
        return $v;
    }
    function term() {
        $v = $this->factor();
        while (in_array($this->t[$this->p] ?? '', ['*', '/'], true)) {
            $op = $this->t[$this->p++];
            $r = $this->factor();
            if ($op === '/') {
                if ($r == 0) throw new Exception('div0');
                $v /= $r;
            } else {
                $v *= $r;
            }
        }
        return $v;
    }
    function factor() {
        if (!isset($this->t[$this->p])) throw new Exception('syntax');
        $tok = $this->t[$this->p++];
        if ($tok === '-') return -$this->factor();
        if ($tok === '+') return $this->factor();
        if ($tok === '(') {
            $v = $this->expr();
            if (($this->t[$this->p] ?? null) !== ')') throw new Exception('syntax');
            $this->p++;
            return $v;
        }
        if (is_numeric($tok)) return (float)$tok;
        throw new Exception('syntax');
    }
}

function calc_text($expr) {
    $expr = str_replace(['x', 'X', ':', ','], ['*', '*', '/', '.'], $expr);
    if (!preg_match('/^[\d+\-*\/().\s]+$/', $expr) || !preg_match('/\d/', $expr)) return null;
    try {
        $v = Calc::run($expr);
    } catch (Exception $e) {
        return $e->getMessage() === 'div0' ? 'Tidak bisa membagi dengan nol.' : 'Maaf, ekspresinya belum bisa aku hitung.';
    }
    return 'Hasilnya ' . rtrim(rtrim(number_format($v, 6, ',', '.'), '0'), ',');
}

/* ---------- Fitur khusus (intent) ---------- */
function handle_intents($raw, &$state, $cfg) {
    date_default_timezone_set($cfg['timezone']);
    $n = normalize($raw);

    // ingatan nama
    if (in_array($n, ['siapa namaku', 'namaku siapa', 'nama saya siapa', 'siapa nama saya'], true)) {
        return isset($state['name']) ? "Namamu {$state['name']}." : 'Aku belum tahu namamu. Coba ketik "namaku Budi".';
    }
    if (preg_match('/\b(?:namaku|nama saya|panggil aku|panggil saya)\s+(?:adalah\s+)?(\p{L}{2,20})\b/iu', $raw, $m)) {
        $state['name'] = mb_convert_case($m[1], MB_CASE_TITLE, 'UTF-8');
        return "Senang berkenalan, {$state['name']}! Aku akan mengingat namamu.";
    }
    if ($n === 'lupakan aku') {
        unset($state['name']);
        return 'Oke, namamu sudah aku lupakan.';
    }

    // bantuan
    if (in_array($n, ['bantuan', 'help', 'menu', 'fitur', 'kamu bisa apa'], true)) {
        return "Aku {$cfg['bot_name']}. Yang bisa aku lakukan:\n"
             . "• Ngobrol dari basis pengetahuan\n"
             . "• Menghitung: \"hitung 12*(3+4)\"\n"
             . "• Waktu: \"jam berapa\", \"tanggal berapa\"\n"
             . "• Mengingat nama: \"namaku Budi\"\n"
             . "• \"lupakan aku\" untuk menghapus namamu";
    }

    // waktu & tanggal
    if (preg_match('/\b(jam berapa|pukul berapa)\b/u', $n)) {
        return 'Sekarang pukul ' . date('H:i') . ' (' . $cfg['timezone'] . ').';
    }
    if (preg_match('/\b(tanggal berapa|hari apa|tanggal hari ini)\b/u', $n)) {
        $h = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $b = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return 'Hari ini ' . $h[(int)date('w')] . ', ' . date('j') . ' ' . $b[(int)date('n') - 1] . ' ' . date('Y') . '.';
    }

    // kalkulator
    if (preg_match('/^(?:hitung|berapa)(?:\s+hasil)?\s+(.+?)\s*\??$/iu', $raw, $m)) {
        return calc_text($m[1]);
    }
    return null;
}

function log_unknown($input, $cfg) {
    $line = date('c') . "\t" . str_replace(["\r", "\n", "\t"], ' ', mb_substr($input, 0, 200)) . "\n";
    @file_put_contents($cfg['log_file'], $line, FILE_APPEND | LOCK_EX);
}

/* ---------- Jawaban utama ---------- */
function get_reply($input, $qna, &$state, $cfg) {
    $input = trim($input);

    $r = handle_intents($input, $state, $cfg);
    if ($r !== null) return ['response' => $r, 'source' => 'intent', 'score' => 100];

    [$idx, $score] = best_match($input, $qna);
    if ($idx !== null && $score >= $cfg['threshold']) {
        $opts = array_values((array)($qna[$idx]['response'] ?? []));
        if ($opts) {
            // hindari jawaban yang sama dua kali berturut-turut
            $fresh = array_values(array_diff($opts, [$state['last'] ?? '']));
            if ($fresh) $opts = $fresh;
            $resp = $opts[random_int(0, count($opts) - 1)];
            $state['last'] = $resp;
            $resp = str_replace('{name}', $state['name'] ?? 'kamu', $resp);
            return ['response' => $resp, 'source' => 'kb', 'score' => round($score, 1)];
        }
    }

    log_unknown($input, $cfg);
    $fb = [
        'Maaf, aku belum paham maksudmu. Coba ketik "bantuan".',
        'Hmm, itu belum ada di pengetahuanku. Bisa dengan kata lain?',
        'Aku belum bisa menjawab itu, tapi pertanyaanmu sudah aku catat.',
    ];
    return ['response' => $fb[random_int(0, count($fb) - 1)], 'source' => 'fallback', 'score' => round($score, 1)];
}

/* ---------- Ingatan per sesi (file JSON per sid) ---------- */
function state_path($sid) { return __DIR__ . '/sessions/' . $sid . '.json'; }

function load_state($sid) {
    $f = state_path($sid);
    $d = is_file($f) ? json_decode(file_get_contents($f), true) : null;
    return is_array($d) ? $d : [];
}

function save_state($sid, $state) {
    $dir = __DIR__ . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents(state_path($sid), json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
    if (random_int(1, 50) === 1) { // bersihkan sesi > 1 hari
        foreach (glob($dir . '/*.json') as $f) if (filemtime($f) < time() - 86400) @unlink($f);
    }
}
