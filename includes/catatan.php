<?php
// includes/catatan.php — Format isi catatan: sanitasi HTML editor + turunan judul.
//
// Editor catatan menyimpan HTML (bold, list, rata teks). Semua HTML dari klien
// wajib lewat catatanSanitizeHtml() sebelum masuk database, dan isi dari
// database juga disanitasi ulang saat dibaca agar aman ditempel ke innerHTML.

/**
 * Tag yang boleh tersimpan dari editor catatan.
 * Sengaja sempit: hanya format yang memang dihasilkan toolbar.
 */
function catatanTagDiizinkan(): array
{
    return [
        'p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike',
        'ul', 'ol', 'li', 'pre', 'code', 'blockquote',
    ];
}

/**
 * Parse HTML ke DOMDocument dengan encoding UTF-8.
 * Mengembalikan [DOMDocument, rootElement] atau null bila gagal.
 */
function catatanDom(string $html): ?array
{
    if (!class_exists('DOMDocument')) {
        return null;
    }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $sebelum = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML(
        '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'
        . '<div id="catatan-root">' . $html . '</div></body></html>',
        LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($sebelum);

    if (!$ok) {
        return null;
    }

    $root = (new DOMXPath($doc))->query('//*[@id="catatan-root"]')->item(0);
    if (!$root instanceof DOMElement) {
        return null;
    }

    return [$doc, $root];
}

/**
 * Bersihkan anak sebuah node secara rekursif.
 * Tag berbahaya dibuang beserta isinya; tag tak dikenal dilepas pembungkusnya
 * (isinya tetap) setelah isinya dibersihkan lebih dulu.
 */
function catatanBersihkanAnak(DOMNode $node, DOMDocument $doc, array $diizinkan): void
{
    $anak = [];
    foreach ($node->childNodes as $child) {
        $anak[] = $child;
    }

    foreach ($anak as $child) {
        if ($child instanceof DOMText) {
            continue;
        }

        // Komentar, processing instruction, dan node non-elemen dibuang.
        if (!$child instanceof DOMElement) {
            $node->removeChild($child);
            continue;
        }

        $tag = strtolower($child->tagName);

        // Tag berbahaya: buang beserta seluruh isinya.
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'link', 'meta'], true)) {
            $node->removeChild($child);
            continue;
        }

        // Tag tak dikenal: bersihkan isinya dulu, lalu lepas pembungkusnya.
        if (!isset($diizinkan[$tag])) {
            catatanBersihkanAnak($child, $doc, $diizinkan);
            while ($child->firstChild) {
                $node->insertBefore($child->firstChild, $child);
            }
            $node->removeChild($child);
            continue;
        }

        // Buang semua atribut. Satu-satunya yang dipertahankan: text-align aman.
        $rata = '';
        if ($child->hasAttributes()) {
            foreach (iterator_to_array($child->attributes) as $attr) {
                if (strtolower($attr->name) === 'style') {
                    foreach (explode(';', $attr->value) as $deklarasi) {
                        $bagian = explode(':', $deklarasi, 2);
                        if (count($bagian) !== 2) {
                            continue;
                        }
                        $properti = strtolower(trim($bagian[0]));
                        $nilai    = strtolower(trim($bagian[1]));
                        if ($properti === 'text-align' && in_array($nilai, ['left', 'center', 'right', 'justify'], true)) {
                            $rata = $nilai;
                        }
                    }
                }
                $child->removeAttribute($attr->name);
            }
        }
        if ($rata !== '') {
            $child->setAttribute('style', 'text-align: ' . $rata);
        }

        // <strike> usang dari execCommand dinormalisasi jadi <s>.
        if ($tag === 'strike') {
            $s = $doc->createElement('s');
            while ($child->firstChild) {
                $s->appendChild($child->firstChild);
            }
            $node->replaceChild($s, $child);
            $child = $s;
        }

        catatanBersihkanAnak($child, $doc, $diizinkan);
    }
}

/**
 * Sanitasi HTML catatan. Output hanya berisi tag whitelist tanpa atribut
 * berbahaya, sehingga aman disimpan dan ditempel kembali ke innerHTML.
 */
function catatanSanitizeHtml(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // Batas aman sebelum parsing; UI normal jauh di bawah angka ini.
    if (strlen($html) > 400000) {
        $html = substr($html, 0, 400000);
    }

    $parsed = catatanDom($html);
    if ($parsed === null) {
        // Fallback bila ekstensi DOM tidak tersedia: buang tag & atribut.
        $teks = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $html);
        $teks = strip_tags((string)$teks, '<p><div><br><b><strong><i><em><u><s><ul><ol><li><pre><code><blockquote>');
        $teks = preg_replace('/<([a-z0-9]+)\s[^>]*>/i', '<$1>', (string)$teks);
        return trim((string)$teks);
    }

    [$doc, $root] = $parsed;
    $diizinkan = array_flip(catatanTagDiizinkan());
    catatanBersihkanAnak($root, $doc, $diizinkan);

    $hasil = '';
    foreach ($root->childNodes as $child) {
        $hasil .= $doc->saveHTML($child);
    }

    return trim($hasil);
}

/**
 * Ubah teks polos (catatan lama) menjadi paragraf HTML yang aman.
 */
function catatanPlainToHtml(string $teks): string
{
    $teks = str_replace(["\r\n", "\r"], "\n", trim($teks));
    if ($teks === '') {
        return '';
    }

    $hasil = '';
    foreach (explode("\n", $teks) as $baris) {
        $baris = rtrim($baris);
        if (trim($baris) === '') {
            $hasil .= '<p><br></p>';
        } else {
            $hasil .= '<p>' . htmlspecialchars($baris, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }
    }

    return $hasil;
}

/**
 * Apakah isi tersimpan sudah berupa HTML editor (bukan teks polos lama)?
 */
function catatanTampakHtml(string $isi): bool
{
    return (bool)preg_match('/<\s*(p|div|br|b|strong|i|em|u|s|strike|ul|ol|li|pre|code|blockquote)(\s|\/|>)/i', $isi);
}

/**
 * Siapkan isi untuk editor: HTML lama disanitasi, teks polos dikonversi.
 */
function catatanIsiHtml(string $isi): string
{
    if (catatanTampakHtml($isi)) {
        return catatanSanitizeHtml($isi);
    }

    return catatanPlainToHtml($isi);
}

/**
 * Potong judul ke 200 karakter tanpa memotong multibyte.
 */
function catatanPotongJudul(string $teks): string
{
    $teks = trim($teks);
    if ($teks === '') {
        return 'Tanpa judul';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($teks, 0, 200);
    }

    return substr($teks, 0, 200);
}

/**
 * Ambil judul dari baris/blok pertama isi HTML.
 * Server yang menentukan judul agar selalu sinkron dengan baris pertama.
 */
function catatanJudulDariHtml(string $html): string
{
    $parsed = catatanDom($html);
    if ($parsed === null) {
        $teks = preg_replace('/\s+/u', ' ', strip_tags($html));
        return catatanPotongJudul((string)$teks);
    }

    [$doc, $root] = $parsed;

    // Blok yang bisa mewakili satu baris. ul/ol dilewati agar yang terbaca
    // adalah item pertamanya, bukan gabungan seluruh daftar.
    $blok = ['p', 'div', 'li', 'pre', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    foreach ($root->getElementsByTagName('*') as $el) {
        if (!in_array(strtolower($el->tagName), $blok, true)) {
            continue;
        }

        $teks = preg_replace('/\s+/u', ' ', $el->textContent);
        $teks = trim((string)$teks);
        if ($teks !== '') {
            return catatanPotongJudul($teks);
        }
    }

    $teks = preg_replace('/\s+/u', ' ', $root->textContent);
    return catatanPotongJudul((string)$teks);
}

/**
 * Apakah isi HTML tidak punya teks sama sekali (hanya tag/garis baru)?
 */
function catatanKosong(string $html): bool
{
    $teks = str_replace(["\xC2\xA0", '&nbsp;'], ' ', strip_tags($html));
    $teks = preg_replace('/\s+/u', ' ', $teks);

    return trim((string)$teks) === '';
}
