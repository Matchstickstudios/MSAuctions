<?php
/**
 * Reads a bank statement (.xlsx, .csv or the HTML/tab files some banks call .xls) and finds the players who paid.
 * The file is only read, never stored.
 */
function statement_rows(string $file): array {
    $raw = (string)file_get_contents($file);
    if (strncmp($raw, "PK\x03\x04", 4) === 0) return xlsx_rows($file);
    if (strncmp($raw, '%PDF', 4) === 0) throw new RuntimeException('This is a PDF. Please download the statement as Excel or CSV instead.');
    if (strncmp($raw, "\xD0\xCF\x11\xE0", 4) === 0) throw new RuntimeException('This is an old Excel file (.xls). Open it in Excel or Google Sheets, save it as .xlsx and upload that.');
    if (strncmp($raw, "\xFF\xFE", 2) === 0) $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    elseif (strncmp($raw, "\xFE\xFF", 2) === 0) $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    if (stripos($raw, '<tr') !== false) {
        preg_match_all('/<tr\b.*?(?=<tr\b|<\/table|$)/is', $raw, $m);
        return array_map(function ($tr) {
            preg_match_all('/<t[dh]\b[^>]*>(.*?)(?=<t[dh]\b|<\/tr|$)/is', $tr, $c);
            return array_map(fn($x) => trim(html_entity_decode(strip_tags($x), ENT_QUOTES, 'UTF-8')), $c[1]);
        }, $m[0]);
    }
    $sep = ',';
    foreach ([',', "\t", ';', '|'] as $s) if (substr_count($raw, $s) > substr_count($raw, $sep)) $sep = $s;
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $raw);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $sep, '"', '')) !== false) $rows[] = array_map(fn($c) => trim((string)$c), $r);
    return $rows;
}

function xlsx_rows(string $file): array {
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) throw new RuntimeException('This server cannot read Excel files. Please save the statement as CSV and upload that.');
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) throw new RuntimeException('This Excel file could not be opened.');
    $load = function (string $name) use ($zip): ?DOMDocument {
        $s = $zip->statName($name);
        if (!$s) return null;
        if ($s['size'] > 40000000) throw new RuntimeException('This statement is too large. Please download fewer days.');
        $d = new DOMDocument();
        return @$d->loadXML((string)$zip->getFromName($name), LIBXML_NONET | LIBXML_COMPACT) ? $d : null;
    };
    $text = function (DOMElement $el): string { $s = ''; foreach ($el->getElementsByTagNameNS('*', 't') as $x) $s .= $x->textContent; return $s; };
    $shared = [];
    if ($d = $load('xl/sharedStrings.xml')) foreach ($d->getElementsByTagNameNS('*', 'si') as $si) $shared[] = $text($si);
    $rows = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!preg_match('#^xl/worksheets/[^/]+\.xml$#', $name) || !($d = $load($name))) continue;
        foreach ($d->getElementsByTagNameNS('*', 'row') as $row) {
            $cells = [];
            foreach ($row->getElementsByTagNameNS('*', 'c') as $c) {
                $v = $c->getElementsByTagNameNS('*', 'v')->item(0);
                $val = $c->getAttribute('t') === 'inlineStr' ? $text($c) : ($v ? $v->textContent : '');
                if ($c->getAttribute('t') === 's') $val = $shared[(int)$val] ?? '';
                elseif (preg_match('/^\d(\.\d+)?E\+?\d+$/i', $val)) $val = sprintf('%.0f', (float)$val); // long numbers
                $col = 0;
                foreach (str_split(preg_replace('/\d+/', '', $c->getAttribute('r'))) as $ch) if ($ch !== '') $col = $col * 26 + ord($ch) - 64;
                $cells[$col ? $col - 1 : count($cells)] = trim($val);
            }
            if ($cells) $rows[] = array_replace(array_fill(0, min(max(array_keys($cells)) + 1, 200), ''), $cells);
        }
    }
    return $rows;
}

/** "1,200.00" / "200.00 Cr" => 1200.0, or null when the cell is not an amount. */
function statement_amount(string $c): ?float {
    $c = preg_replace('/^(?:₹|INR|Rs\.?)?\s*|\s*(?:\(?cr\.?\)?)$/iu', '', trim($c));
    return preg_match('/^\+?\d[\d,]*(\.\d+)?$/', (string)$c) ? (float)str_replace([',', '+'], '', $c) : null;
}

/**
 * Compare waiting players with the statement. Returns player id => ['ok'|'amount'|'unsure'|'missing', message].
 * Only money received, for the exact fee, counts as 'ok'. Anything unclear is left for the organiser.
 */
function match_statement(array $rows, array $players): array {
    $creditCol = $typeCol = null;
    $found = [];
    foreach ($rows as $row) {
        // The heading row says which column holds money received.
        $heads = array_filter($row, fn($c) => preg_match('/\b(credit|deposits?|debit|withdrawals?|narration|description|particulars|amount|balance|dr|cr)\b/i', $c) && !preg_match('/\d/', $c) && mb_strlen($c) < 45);
        if (count($heads) >= 2) {
            $creditCol = $typeCol = null;
            foreach ($heads as $i => $h) {
                $cr = preg_match('/\b(credit|deposits?|cr)\b/i', $h);
                $dr = preg_match('/\b(debit|withdrawals?|dr)\b/i', $h);
                if ($cr && !$dr) $creditCol = $i;
                elseif ($cr && $dr) $typeCol = $i;
            }
            continue;
        }
        $line = implode(' ', $row);
        if (!preg_match_all('/(?<!\d)\d{12}(?!\d)/', $line, $m)) continue;
        $dir = null; // true = money in, false = money out
        $amounts = [];
        if ($creditCol !== null) {
            $a = statement_amount($row[$creditCol] ?? '');
            $dir = $a !== null && $a > 0;
            $amounts = [$a];
        } else {
            foreach ($row as $i => $c) {
                if (preg_match('/^(cr|credit)\.?$/i', $c) || preg_match('/^[\d,.]+\s*\(?cr\.?\)?$/i', $c) && $i === $typeCol) $dir = $dir ?? true;
                if (preg_match('/^(dr|debit)\.?$/i', $c) || preg_match('/^[\d,.]+\s*\(?dr\.?\)?$/i', $c) || preg_match('/^-\s*[\d,.]+$/', $c)) $dir = false;
                if (($a = statement_amount($c)) !== null && !preg_match('/^\d{12}$/', $c)) $amounts[] = $a;
            }
        }
        foreach (array_unique($m[0]) as $utr) $found[$utr][] = [$dir, $amounts];
    }
    $out = [];
    foreach ($players as $p) {
        if (!$p['payment_ref']) { $out[$p['id']] = ['missing', 'No Payment ID: check your bank for the name']; continue; }
        $hits = $found[$p['payment_ref']] ?? [];
        $fee = (float)$p['fee_due'];
        if (!$hits) { $out[$p['id']] = ['missing', 'Not in this statement']; continue; }
        $in = array_filter($hits, fn($h) => $h[0] === true);
        $good = array_filter($in, fn($h) => in_array($fee, $h[1], true));
        if (array_filter($hits, fn($h) => $h[0] !== true)) $out[$p['id']] = ['unsure', 'Found, but it may be money sent or returned. Check it yourself.'];
        elseif ($good && count($good) === count($in)) $out[$p['id']] = ['ok', money($fee) . ' received'];
        else $out[$p['id']] = ['amount', 'Found, but the amount is not ' . money($fee)];
    }
    return $out;
}
