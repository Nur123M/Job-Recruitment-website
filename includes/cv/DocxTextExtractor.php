<?php
/**
 * DOCX text extractor using PHP's built-in ZipArchive + DOMDocument.
 */
class DocxTextExtractor
{
    public function extract(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['text' => '', 'extractable' => false, 'error' => 'File not readable'];
        }
        if (!class_exists('ZipArchive')) {
            return ['text' => '', 'extractable' => false, 'error' => 'ZipArchive extension not enabled'];
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return ['text' => '', 'extractable' => false, 'error' => 'Not a valid DOCX file'];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false || $xml === '') {
            return ['text' => '', 'extractable' => false, 'error' => 'DOCX has no document.xml'];
        }

        // Parse XML safely
        $prevUseErrors = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (!$loaded) {
            return ['text' => '', 'extractable' => false, 'error' => 'Could not parse DOCX XML'];
        }

        $text = '';
        foreach ($doc->getElementsByTagName('p') as $p) {
            $line = '';
            foreach ($p->getElementsByTagName('t') as $t) {
                $line .= $t->textContent;
            }
            $text .= trim($line) . "\n";
        }

        // Also grab tables (some CVs put skills in tables)
        foreach ($doc->getElementsByTagName('tbl') as $tbl) {
            $text .= "\n";
            foreach ($tbl->getElementsByTagName('tr') as $tr) {
                $cells = [];
                foreach ($tr->getElementsByTagName('tc') as $tc) {
                    $cellText = '';
                    foreach ($tc->getElementsByTagName('t') as $t) {
                        $cellText .= $t->textContent . ' ';
                    }
                    $cells[] = trim($cellText);
                }
                $text .= implode(' | ', $cells) . "\n";
            }
        }

        $text = trim($text);
        $extractable = strlen($text) >= 50;
        return [
            'text'        => $text,
            'extractable' => $extractable,
            'error'       => $extractable ? null : 'No text found in DOCX',
        ];
    }
}