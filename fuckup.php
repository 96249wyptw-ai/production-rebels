<?php
/*
 * Production Rebels – Fuckup-Wand
 * --------------------------------
 * submit  (POST)            neuen Fuckup als "wartet auf Freigabe" speichern, liefert Prüf-Link
 * list    (GET)             freigegebene Fuckups als JSON (für die Wand auf der Startseite)
 * review  (GET  id,t)       Prüfseite mit Rechtschreibprüfung, Buttons Freigeben / Ablehnen
 * approve (POST id,t,...)   freigeben -> erscheint sofort auf der Wand
 * reject  (POST id,t)       ablehnen  -> Eintrag wird gelöscht
 *
 * Daten liegen in ./data (per .htaccess von außen gesperrt).
 * Freigabe nur mit geheimem Einmal-Code aus der Mail.
 */

declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const DATA_DIR   = __DIR__ . '/data';
const PEND_DIR   = DATA_DIR . '/pending';
const APPROVED   = DATA_DIR . '/approved.json';
const RATE_FILE  = DATA_DIR . '/rate.json';
const PHASES     = ['idee', 'prototyp', 'vorserie', 'serie'];
const MAX_TEXT   = 600;
const MAX_LEHRE  = 250;
const MAX_NAME   = 40;
const RATE_LIMIT = 5;          // Meldungen pro IP und Stunde
const PEND_DAYS  = 60;         // unbearbeitete Meldungen werden danach gelöscht

/* ---------- Grundgerüst ---------- */

function ensure_dirs(): void {
    if (!is_dir(PEND_DIR)) { @mkdir(PEND_DIR, 0750, true); }
    $ht = DATA_DIR . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht,
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file(DATA_DIR . '/index.html')) { @file_put_contents(DATA_DIR . '/index.html', ''); }
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean(string $s, int $max): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? '';
    $s = trim($s);
    if (mb_strlen($s) > $max) { $s = mb_substr($s, 0, $max); }
    return $s;
}

function valid_id(string $id): bool { return (bool)preg_match('/^[a-f0-9]{16}$/', $id); }

function pending_path(string $id): string { return PEND_DIR . '/' . $id . '.json'; }

function load_pending(string $id, string $token): ?array {
    if (!valid_id($id) || $token === '') { return null; }
    $p = pending_path($id);
    if (!is_file($p)) { return null; }
    $d = json_decode((string)file_get_contents($p), true);
    if (!is_array($d) || !hash_equals($d['token_hash'] ?? '', hash('sha256', $token))) { return null; }
    return $d;
}

function with_locked_json(string $file, callable $fn) {
    $fh = fopen($file, 'c+');
    if (!$fh) { return null; }
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = json_decode($raw ?: '[]', true);
    if (!is_array($data)) { $data = []; }
    $result = $fn($data);
    ftruncate($fh, 0); rewind($fh);
    fwrite($fh, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($fh); flock($fh, LOCK_UN); fclose($fh);
    return $result;
}

function base_url(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? 'production-rebels.com');
    $dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/fuckup.php')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function cleanup_old_pending(): void {
    foreach (glob(PEND_DIR . '/*.json') ?: [] as $f) {
        if (filemtime($f) < time() - PEND_DAYS * 86400) { @unlink($f); }
    }
}

ensure_dirs();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

/* ---------- list: freigegebene Fuckups ---------- */
if ($action === 'list') {
    $items = is_file(APPROVED) ? json_decode((string)file_get_contents(APPROVED), true) : [];
    if (!is_array($items)) { $items = []; }
    $out = array_map(function ($x) {
        return ['text' => $x['text'], 'lehre' => $x['lehre'], 'name' => $x['name'], 'phase' => $x['phase']];
    }, array_reverse($items));   // neueste zuerst
    header('Cache-Control: no-cache');
    json_out(['items' => $out]);
}

/* ---------- submit: neue Meldung ---------- */
if ($action === 'submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['botcheck'])) { json_out(['success' => true]); }     // Spam-Falle still schlucken

    $text  = clean((string)($_POST['fuckup'] ?? ''), MAX_TEXT);
    $lehre = clean((string)($_POST['lehre'] ?? ''), MAX_LEHRE);
    $name  = clean((string)($_POST['vorname'] ?? ''), MAX_NAME);
    $phase = strtolower(clean((string)($_POST['phase'] ?? ''), 20));
    if (!in_array($phase, PHASES, true)) { $phase = 'prototyp'; }
    if (mb_strlen($text) < 5 || $name === '') { json_out(['success' => false, 'error' => 'Bitte Fuckup und Vornamen angeben.'], 422); }

    // einfache Bremse gegen Massen-Einsendungen
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d-H'));
    $tooMany = with_locked_json(RATE_FILE, function (array &$r) use ($ipHash) {
        $hour = date('Y-m-d-H');
        foreach (array_keys($r) as $k) { if (strpos($k, $hour) !== 0) { unset($r[$k]); } }
        $key = $hour . '|' . $ipHash;
        $r[$key] = ($r[$key] ?? 0) + 1;
        return $r[$key] > RATE_LIMIT;
    });
    if ($tooMany) { json_out(['success' => false, 'error' => 'Zu viele Meldungen – bitte später noch einmal.'], 429); }

    cleanup_old_pending();
    $id    = bin2hex(random_bytes(8));
    $token = bin2hex(random_bytes(24));
    $entry = [
        'id' => $id, 'token_hash' => hash('sha256', $token), 'created' => date('c'),
        'text' => $text, 'lehre' => $lehre, 'name' => $name, 'phase' => $phase,
    ];
    file_put_contents(pending_path($id), json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    json_out(['success' => true, 'review_url' => base_url() . '/fuckup.php?action=review&id=' . $id . '&t=' . $token]);
}

/* ---------- Prüfseite (HTML) ---------- */
function page(string $title, string $body): void {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>' . htmlspecialchars($title) . ' – Fuckup-Wand</title><style>'
       . 'body{font-family:Lato,Arial,sans-serif;background:#f6f2fa;color:#111;margin:0;padding:24px}'
       . '.box{max-width:640px;margin:0 auto;background:#fff;border-radius:18px;padding:26px;box-shadow:0 20px 50px rgba(30,10,50,.12)}'
       . 'h1{font-size:22px;margin:0 0 6px}p.s{color:#555;margin:0 0 18px;font-size:14.5px;line-height:1.5}'
       . 'label{display:block;font-weight:700;font-size:13px;margin:14px 0 6px;color:#3D4A9A;text-transform:uppercase;letter-spacing:.4px}'
       . 'textarea,input,select{width:100%;box-sizing:border-box;border:1.5px solid #e3dcec;border-radius:12px;padding:10px 12px;font:inherit;font-size:16px}'
       . 'textarea{min-height:110px;resize:vertical;line-height:1.45}'
       . '.row{display:flex;gap:10px;margin-top:22px;flex-wrap:wrap}'
       . 'button{border:0;border-radius:100px;padding:12px 24px;font:inherit;font-weight:900;cursor:pointer}'
       . '.ok{background:#8656A3;color:#fff}.no{background:#fff;color:#DA4A66;border:2px solid #DA4A66}'
       . '.msg{padding:14px 16px;border-radius:12px;background:#eef8f1;color:#1d6b3a;font-weight:700}'
       . '.msg.r{background:#fdecef;color:#a3213b}a{color:#8656A3;font-weight:700}'
       . '</style></head><body><div class="box">' . $body . '</div></body></html>';
    exit;
}

if ($action === 'review') {
    $id = (string)($_GET['id'] ?? ''); $t = (string)($_GET['t'] ?? '');
    $d = load_pending($id, $t);
    if (!$d) {
        page('Nicht gefunden', '<h1>Dieser Link ist nicht (mehr) gültig</h1><p class="s">Der Fuckup wurde vermutlich schon freigegeben oder abgelehnt.</p><p><a href="./#fuckups">Zur Fuckup-Wand →</a></p>');
    }
    $h = function (string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
    $opts = '';
    foreach (PHASES as $p) { $opts .= '<option value="' . $p . '"' . ($p === $d['phase'] ? ' selected' : '') . '>' . ucfirst($p) . '</option>'; }
    page('Fuckup prüfen',
        '<h1>Fuckup prüfen</h1><p class="s">Eingereicht am ' . $h(date('d.m.Y, H:i', strtotime($d['created']))) . ' Uhr. '
      . 'Bitte nur <b>Tippfehler korrigieren</b> (rot unterkringelt) – den Inhalt nicht umformulieren. Danach „Freigeben“: Der Zettel hängt sofort an der Wand.</p>'
      . '<form method="post" action="fuckup.php">'
      . '<input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="' . $h($id) . '"><input type="hidden" name="t" value="' . $h($t) . '">'
      . '<label for="f">Fuckup</label><textarea id="f" name="fuckup" spellcheck="true" lang="de" maxlength="' . MAX_TEXT . '" required>' . $h($d['text']) . '</textarea>'
      . '<label for="l">Lehre</label><textarea id="l" name="lehre" spellcheck="true" lang="de" maxlength="' . MAX_LEHRE . '" style="min-height:70px">' . $h($d['lehre']) . '</textarea>'
      . '<label for="n">Vorname</label><input id="n" name="vorname" spellcheck="true" lang="de" maxlength="' . MAX_NAME . '" required value="' . $h($d['name']) . '">'
      . '<label for="p">Phase</label><select id="p" name="phase">' . $opts . '</select>'
      . '<div class="row"><button class="ok" type="submit">Freigeben</button>'
      . '<button class="no" type="submit" formaction="fuckup.php?action=reject" formnovalidate onclick="return confirm(\'Diesen Fuckup wirklich ablehnen und löschen?\')">Ablehnen</button></div>'
      . '</form>');
}

/* ---------- approve / reject ---------- */
if (($action === 'approve' || $action === 'reject') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (string)($_POST['id'] ?? ''); $t = (string)($_POST['t'] ?? '');
    $d = load_pending($id, $t);
    if (!$d) {
        page('Nicht gefunden', '<h1>Dieser Link ist nicht (mehr) gültig</h1><p class="s">Der Fuckup wurde vermutlich schon bearbeitet.</p><p><a href="./#fuckups">Zur Fuckup-Wand →</a></p>');
    }
    if ($action === 'reject') {
        @unlink(pending_path($id));
        page('Abgelehnt', '<div class="msg r">Abgelehnt – der Fuckup wurde gelöscht.</div><p style="margin-top:18px"><a href="./#fuckups">Zur Fuckup-Wand →</a></p>');
    }
    $text  = clean((string)($_POST['fuckup'] ?? $d['text']), MAX_TEXT);
    $lehre = clean((string)($_POST['lehre'] ?? $d['lehre']), MAX_LEHRE);
    $name  = clean((string)($_POST['vorname'] ?? $d['name']), MAX_NAME);
    $phase = strtolower((string)($_POST['phase'] ?? $d['phase']));
    if (!in_array($phase, PHASES, true)) { $phase = $d['phase']; }
    if ($text === '' || $name === '') { page('Fehler', '<div class="msg r">Fuckup und Vorname dürfen nicht leer sein.</div>'); }

    with_locked_json(APPROVED, function (array &$items) use ($id, $text, $lehre, $name, $phase) {
        $items[] = ['id' => $id, 'approved' => date('c'), 'text' => $text, 'lehre' => $lehre, 'name' => $name, 'phase' => $phase];
        return null;
    });
    @unlink(pending_path($id));
    page('Freigegeben', '<div class="msg">Freigegeben – der Zettel hängt jetzt an der Fuckup-Wand.</div><p style="margin-top:18px"><a href="./#fuckups">Zur Fuckup-Wand →</a></p>');
}

json_out(['success' => false, 'error' => 'Unbekannte Aktion'], 400);
