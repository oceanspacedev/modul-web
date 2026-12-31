<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Penulis file Word (.docx) sederhana untuk ekspor Dokumen Builder: judul, paragraf, poin, langkah bernomor, dan
 * tabel dua kolom. Tata letak khusus (mis. JobDescriptionWord) menyusun XML-nya sendiri lewat p(), runs(), raw(), dan
 * kop halaman berulang lewat header(). Cukup untuk dokumen teks tanpa perlu paket tambahan; file kecil, jadi aman
 * dibuat di dalam request.
 */
final class DocxWriter
{
    private const NAMESPACES = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
        .' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        .' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';

    private const IMAGE_TYPES = ['png' => 'image/png', 'jpeg' => 'image/jpeg'];

    /** @var list<string> */
    private array $body = [];

    private ?string $header = null;

    /** @var array<string, string> nama file di word/media => isi */
    private array $headerImages = [];

    private int $drawings = 0;

    private string $font = 'Calibri';

    private int $size = 22;

    private int $line = 276;

    /** @var array{top: int, right: int, bottom: int, left: int, header: int, footer: int} twip */
    private array $margins = ['top' => 1440, 'right' => 1440, 'bottom' => 1440, 'left' => 1440, 'header' => 708, 'footer' => 708];

    /**
     * Huruf, ukuran (setengah poin), jarak baris, dan margin halaman (twip) dokumen.
     *
     * @param  array<string, int>  $margins
     */
    public function page(string $font, int $size, int $line, array $margins = []): self
    {
        $this->font = $font;
        $this->size = $size;
        $this->line = $line;
        $this->margins = [...$this->margins, ...$margins];

        return $this;
    }

    public function heading(string $text, int $size = 28, string $align = 'left'): self
    {
        $this->body[] = $this->p($this->runs($text, bold: true, size: $size), "<w:keepNext/><w:spacing w:before=\"240\" w:after=\"120\"/><w:jc w:val=\"{$this->align($align)}\"/>");

        return $this;
    }

    public function paragraph(string $text, bool $bold = false, int $size = 22, string $align = 'both'): self
    {
        $this->body[] = $this->p($this->runs($text, $bold, $size), "<w:spacing w:after=\"120\"/><w:jc w:val=\"{$this->align($align)}\"/>");

        return $this;
    }

    public function bullet(string $text): self
    {
        $this->body[] = $this->p($this->runs("•\t".$text), '<w:tabs><w:tab w:val="left" w:pos="720"/></w:tabs><w:spacing w:after="60"/><w:ind w:left="720" w:hanging="360"/>');

        return $this;
    }

    /** Butir berjudul, mis. "Peran: tanggung jawab"; bernomor bila $number diisi. */
    public function item(string $title, string $text, ?int $number = null): self
    {
        $marker = $number !== null ? $number.'.' : '•';
        $runs = $this->runs($marker."\t");

        if ($title !== '') {
            $runs .= $this->runs($title.($text !== '' ? ': ' : ''), bold: true);
        }
        if ($text !== '') {
            $runs .= $this->runs($text);
        }

        $this->body[] = $this->p($runs, '<w:tabs><w:tab w:val="left" w:pos="720"/></w:tabs><w:spacing w:after="80"/><w:ind w:left="720" w:hanging="360"/><w:jc w:val="both"/>');

        return $this;
    }

    /**
     * Tabel dua kolom berbingkai (label tebal di kiri).
     *
     * @param  array<string, string>  $rows
     */
    public function table(array $rows): self
    {
        $border = '<w:top w:val="single" w:sz="6" w:color="000000"/><w:left w:val="single" w:sz="6" w:color="000000"/><w:bottom w:val="single" w:sz="6" w:color="000000"/><w:right w:val="single" w:sz="6" w:color="000000"/><w:insideH w:val="single" w:sz="6" w:color="000000"/><w:insideV w:val="single" w:sz="6" w:color="000000"/>';

        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'.$border.'</w:tblBorders><w:tblCellMar><w:left w:w="100" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="2800"/><w:gridCol w:w="6200"/></w:tblGrid>';

        foreach ($rows as $label => $value) {
            $xml .= '<w:tr>'
                .'<w:tc><w:tcPr><w:tcW w:w="2800" w:type="dxa"/></w:tcPr>'.$this->p($this->runs((string) $label, bold: true, size: 20)).'</w:tc>'
                .'<w:tc><w:tcPr><w:tcW w:w="6200" w:type="dxa"/></w:tcPr>'.$this->p($this->runs($value, size: 20)).'</w:tc>'
                .'</w:tr>';
        }

        $this->body[] = $xml.'</w:tbl>';
        $this->body[] = $this->p('');

        return $this;
    }

    /** XML isi dokumen yang sudah jadi (paragraf atau tabel dari p() dan runs()). */
    public function raw(string $xml): self
    {
        $this->body[] = $xml;

        return $this;
    }

    /** Kop halaman yang berulang di setiap halaman; isinya harus diakhiri paragraf. */
    public function header(string $xml): self
    {
        $this->header = $xml;

        return $this;
    }

    /**
     * Simpan gambar untuk kop halaman dan kembalikan id relasinya untuk image().
     *
     * @param  string  $type  png atau jpeg
     */
    public function headerImage(string $bytes, string $type): string
    {
        $id = 'rIdImage'.(count($this->headerImages) + 1);
        $this->headerImages[$id.'.'.$type] = $bytes;

        return $id;
    }

    /** Run berisi gambar sebaris, ukuran dalam EMU. */
    public function image(string $relationshipId, int $width, int $height): string
    {
        $id = ++$this->drawings;

        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            ."<wp:extent cx=\"{$width}\" cy=\"{$height}\"/><wp:docPr id=\"{$id}\" name=\"Gambar {$id}\"/>"
            .'<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            ."<pic:nvPicPr><pic:cNvPr id=\"{$id}\" name=\"Gambar {$id}\"/><pic:cNvPicPr/></pic:nvPicPr>"
            ."<pic:blipFill><a:blip r:embed=\"{$relationshipId}\"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>"
            ."<pic:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$width}\" cy=\"{$height}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></pic:spPr>"
            .'</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    /** Kolom isian Word (mis. PAGE, NUMPAGES) yang dihitung Word saat dibuka. */
    public function field(string $instruction, string $placeholder = '1'): string
    {
        return "<w:fldSimple w:instr=\" {$instruction} \">".$this->runs($placeholder).'</w:fldSimple>';
    }

    public function save(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File Word tidak bisa dibuat.');
        }

        $header = $this->header !== null;
        $types = array_unique(array_map(fn (string $file) => pathinfo($file, PATHINFO_EXTENSION), array_keys($this->headerImages)));

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .implode('', array_map(fn (string $type) => "<Default Extension=\"{$type}\" ContentType=\"".self::IMAGE_TYPES[$type].'"/>', $types))
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .($header ? '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>' : '')
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');

        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .($header ? '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>' : '')
            .'</Relationships>');

        $font = $this->escape($this->font);
        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            ."<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii=\"{$font}\" w:hAnsi=\"{$font}\" w:cs=\"{$font}\" w:eastAsia=\"{$font}\"/><w:sz w:val=\"{$this->size}\"/><w:szCs w:val=\"{$this->size}\"/><w:lang w:val=\"id-ID\"/></w:rPr></w:rPrDefault>"
            ."<w:pPrDefault><w:pPr><w:spacing w:after=\"0\" w:line=\"{$this->line}\" w:lineRule=\"auto\"/></w:pPr></w:pPrDefault></w:docDefaults>"
            .'</w:styles>');

        if ($header) {
            $zip->addFromString('word/header1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<w:hdr '.self::NAMESPACES.'>'.$this->header.'</w:hdr>');

            $zip->addFromString('word/_rels/header1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .implode('', array_map(
                    fn (string $file) => '<Relationship Id="'.pathinfo($file, PATHINFO_FILENAME).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/'.$file.'"/>',
                    array_keys($this->headerImages)
                ))
                .'</Relationships>');

            foreach ($this->headerImages as $file => $bytes) {
                $zip->addFromString('word/media/'.$file, $bytes);
            }
        }

        $m = $this->margins;
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document '.self::NAMESPACES.'><w:body>'
            .implode('', $this->body)
            .'<w:sectPr>'.($header ? '<w:headerReference w:type="default" r:id="rId2"/>' : '')
            ."<w:pgSz w:w=\"11906\" w:h=\"16838\"/><w:pgMar w:top=\"{$m['top']}\" w:right=\"{$m['right']}\" w:bottom=\"{$m['bottom']}\" w:left=\"{$m['left']}\" w:header=\"{$m['header']}\" w:footer=\"{$m['footer']}\" w:gutter=\"0\"/></w:sectPr>"
            .'</w:body></w:document>');

        $zip->close();
    }

    public function p(string $runs, string $properties = ''): string
    {
        return '<w:p>'.($properties !== '' ? "<w:pPr>{$properties}</w:pPr>" : '').$runs.'</w:p>';
    }

    /** Teks satu run; baris baru jadi <w:br/>, tab jadi <w:tab/>. */
    public function runs(string $text, bool $bold = false, ?int $size = null, bool $italic = false): string
    {
        $props = ($bold ? '<w:b/>' : '').($italic ? '<w:i/>' : '').($size ? "<w:sz w:val=\"{$size}\"/><w:szCs w:val=\"{$size}\"/>" : '');
        $props = $props !== '' ? "<w:rPr>{$props}</w:rPr>" : '';

        $parts = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            $segments = array_map(
                fn ($segment) => '<w:t xml:space="preserve">'.$this->escape($segment).'</w:t>',
                explode("\t", $line)
            );
            $parts[] = ($i > 0 ? '<w:br/>' : '').implode('<w:tab/>', $segments);
        }

        return "<w:r>{$props}".implode('', $parts).'</w:r>';
    }

    private function escape(string $text): string
    {
        // Buang karakter kontrol yang tidak sah di XML.
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function align(string $align): string
    {
        return in_array($align, ['left', 'center', 'right', 'both'], true) ? $align : 'left';
    }
}
