<?php
/* Uji lewat terminal:  php test.php   (ketik /exit untuk keluar, /reset untuk hapus ingatan) */
require_once __DIR__ . '/funcs.php';
$cfg = require __DIR__ . '/config.php';
$qna = load_data($cfg['data_file']);
if ($qna === false) exit("Gagal memuat data.json\n");

function ask($prompt) {
    if (function_exists('readline')) return readline($prompt);
    echo $prompt;
    $l = fgets(STDIN);
    return $l === false ? '/exit' : rtrim($l);
}

$state = [];
while (true) {
    $input = trim((string)ask('Me: '));
    if ($input === '') continue;
    if ($input === '/exit') exit(0);
    if ($input === '/reset') { $state = []; echo "Bot: (ingatan dihapus)\n"; continue; }
    $r = get_reply($input, $qna, $state, $cfg);
    echo "Bot: {$r['response']}   [{$r['source']}, skor {$r['score']}]\n";
}
