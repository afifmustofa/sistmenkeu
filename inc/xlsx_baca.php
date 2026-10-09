<?php
/**
 * Pembaca file Excel (.xlsx) ringan tanpa library tambahan (ZipArchive + XMLReader).
 * Hasil: ['Nama Sheet' => [noBaris => [noKolom(0=A) => nilai]]]. Nilai berupa string, float,
 * atau DateTimeImmutable (untuk sel bertipe tanggal). Rumus dibaca dari nilai tersimpannya.
 */
function xlsx_baca(string $file): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP zip belum aktif di hosting.');
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) throw new RuntimeException('File bukan Excel .xlsx yang valid.');
    $isi = fn(string $p) => ($s = $zip->getFromName($p)) === false ? null : $s;

    // Shared strings
    $ss = [];
    if ($x = $isi('xl/sharedStrings.xml')) {
        $r = new XMLReader(); $r->XML($x, null, LIBXML_NONET | LIBXML_COMPACT);
        $buf = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') $buf = '';
            elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 't' && $buf !== null) {
                // lewati teks fonetik (rPh)
                $buf .= $r->readString();
            } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'rPh') $r->next();
            elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'si') { $ss[] = $buf; $buf = null; }
        }
    }

    // Gaya tanggal: numFmtId bawaan 14–22, 45–47 atau format kustom yang memuat d/m/y
    $gayaTgl = [];
    if ($x = $isi('xl/styles.xml')) {
        $sx = @simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET);
        if ($sx) {
            $fmtTgl = [];
            foreach ($sx->numFmts->numFmt ?? [] as $f) {
                $code = preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string)$f['formatCode']);
                if (preg_match('/[dmy]/i', $code) && !preg_match('/^[#0.,%\s]*$/', $code)) $fmtTgl[(int)$f['numFmtId']] = true;
            }
            $i = 0;
            foreach ($sx->cellXfs->xf ?? [] as $xf) {
                $id = (int)$xf['numFmtId'];
                if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || isset($fmtTgl[$id])) $gayaTgl[$i] = true;
                $i++;
            }
        }
    }

    // Daftar sheet (urutan workbook) → path file
    $wb = @simplexml_load_string((string)$isi('xl/workbook.xml'), 'SimpleXMLElement', LIBXML_NONET);
    $rels = @simplexml_load_string((string)$isi('xl/_rels/workbook.xml.rels'), 'SimpleXMLElement', LIBXML_NONET);
    if (!$wb || !$rels) throw new RuntimeException('Struktur file Excel tidak dikenali.');
    $target = [];
    foreach ($rels->Relationship as $rl) $target[(string)$rl['Id']] = (string)$rl['Target'];
    $hasil = [];
    foreach ($wb->sheets->sheet as $sh) {
        $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $t = $target[$rid] ?? null; if (!$t) continue;
        $path = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/' . $t;
        $xml = $isi($path); if ($xml === null) continue;
        $hasil[(string)$sh['name']] = xlsx_baca_sheet($xml, $ss, $gayaTgl);
    }
    $zip->close();
    return $hasil;
}

function xlsx_baca_sheet(string $xml, array $ss, array $gayaTgl): array {
    $rows = [];
    $r = new XMLReader(); $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    $baris = 0;
    while ($r->read()) {
        if ($r->nodeType !== XMLReader::ELEMENT) continue;
        if ($r->localName === 'row') { $baris = (int)$r->getAttribute('r') ?: $baris + 1; continue; }
        if ($r->localName !== 'c') continue;
        $ref = (string)$r->getAttribute('r');
        $tipe = (string)$r->getAttribute('t');
        $gaya = (int)$r->getAttribute('s');
        $col = 0;
        if (preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
            foreach (str_split($m[1]) as $ch) $col = $col * 26 + (ord($ch) - 64);
            $col--; $baris = (int)$m[2];
        }
        $v = null; $inline = ''; $rumus = false;
        if (!$r->isEmptyElement) {
            $d = $r->depth;
            while ($r->read() && !($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'c' && $r->depth === $d)) {
                if ($r->nodeType !== XMLReader::ELEMENT) continue;
                if ($r->localName === 'v') $v = $r->readString();
                elseif ($r->localName === 't') $inline .= $r->readString();
                elseif ($r->localName === 'f') $rumus = true;
            }
        }
        if ($tipe === 's') $val = $ss[(int)$v] ?? '';
        elseif ($tipe === 'inlineStr') $val = $inline;
        elseif ($tipe === 'str' || $tipe === 'e') $val = (string)$v;
        elseif ($tipe === 'b') $val = $v ? 'TRUE' : 'FALSE';
        elseif ($v === null || $v === '') $val = null;
        elseif (isset($gayaTgl[$gaya]) && is_numeric($v) && $v > 0 && $v < 2958466) {
            $val = (new DateTimeImmutable('1899-12-30'))->modify('+' . (int)floor((float)$v) . ' day');
        } else $val = (float)$v;
        if ($rumus && ($v === null || $v === '')) { $GLOBALS['xlsx_rumus_kosong'] = ($GLOBALS['xlsx_rumus_kosong'] ?? 0) + 1; continue; }
        if ($val === null || $val === '') continue;
        if (is_string($val)) { $val = trim(preg_replace('/\s+/u', ' ', $val)); if ($val === '') continue; }
        $rows[$baris][$col] = $val;
    }
    ksort($rows);
    return $rows;
}
