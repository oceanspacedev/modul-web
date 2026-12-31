<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Ekspor Word Job Description dalam template perusahaan: Arial Narrow 12 pt di A4, kop (logo, badan usaha, nomor,
 * revisi, tanggal berlaku, halaman) di header halaman sehingga berulang di setiap halaman, lalu isi dari JobDescription.
 * Lebar kolom (twip) mengikuti template perusahaan. Isian kosong dicetak "-" kecuali penanda tangan, sama dengan kertas di
 * editor.
 */
final class JobDescriptionWord
{
    private const WIDTH = 9626;

    private const HEADER_COLUMNS = [1925, 4428, 1636, 1637];

    private const DUTY_COLUMNS = [625, 7380, 1621];

    private const ROW_COLUMNS = [480, 3250, 260, 5636];

    private const SIGN_COLUMNS = [4043, 1540, 4043];

    /** Logo dimuat ke kotak 92 x 54 px tanpa diperbesar; 1 px = 9525 EMU. */
    private const LOGO_BOX = [92, 54];

    private const EMU_PER_PX = 9525;

    private const IMAGE_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpeg'];

    private DocxWriter $word;

    private function __construct(private readonly JobDescription $jd)
    {
        $this->word = (new DocxWriter)->page('Arial Narrow', 24, 255, [
            'top' => 2100, 'right' => 1140, 'bottom' => 1140, 'left' => 1140, 'header' => 220, 'footer' => 220,
        ]);
    }

    public static function save(JobDescription $jd, string $path): void
    {
        (new self($jd))->build()->save($path);
    }

    private function build(): DocxWriter
    {
        $jd = $this->jd;
        $word = $this->word->header($this->letterhead().$this->word->p('', '<w:spacing w:after="60"/>'));

        $word->raw($this->heading('identity'))
            ->raw($this->table(self::ROW_COLUMNS, array_map(fn (array $row) => $this->tr(self::ROW_COLUMNS, [
                [$this->para($row['number']), ['left' => 220, 'right' => 20]],
                [$this->para($row['label']), ['left' => $row['indent'] ? 200 : 40]],
                [$this->para($row['value'] === null ? '' : ':', ['align' => 'center']), ['left' => 10, 'right' => 10]],
                [$this->para($row['value'] === null ? '' : self::dash($row['value']), ['terms' => $row['terms']])],
            ]), $jd->identity)))
            ->raw($this->heading('summary'))
            ->raw($this->para(self::dash($jd->summary), ['terms' => true, 'align' => 'both', 'props' => '<w:spacing w:before="10" w:after="100" w:line="260" w:lineRule="auto"/><w:ind w:left="240"/>']))
            ->raw($this->heading('duties'))
            ->raw($this->duties());

        if ($jd->isLeader) {
            $word->raw($this->heading(JobDescription::AUTHORITY));
            foreach ($jd->authority as $i => $point) {
                $word->raw($this->word->p(
                    $this->word->runs(($i + 1).'.  ').$this->termRuns($point),
                    '<w:spacing w:before="15" w:after="35" w:line="250" w:lineRule="auto"/><w:ind w:left="540" w:hanging="260"/><w:jc w:val="both"/>'
                ));
            }
        }

        $word->raw($this->heading('qualifications'));
        foreach ($jd->qualifications as $row) {
            // Label kualifikasi tetap satu halaman dengan poin-poinnya.
            $keep = $row['value'] === null;
            $word->raw($this->table(self::ROW_COLUMNS, [$this->tr(self::ROW_COLUMNS, [
                [$this->para($row['number'], ['keep' => $keep]), ['left' => 220, 'right' => 20]],
                [$this->para($row['label'], ['italic' => $row['italic'], 'keep' => $keep]), ['left' => 40]],
                [$this->para(':', ['align' => 'center', 'keep' => $keep]), ['left' => 10, 'right' => 10]],
                [$this->para($keep ? '' : self::dash($row['value']), ['terms' => true, 'keep' => $keep])],
            ])]));

            foreach ($row['points'] as $point) {
                $word->raw($this->word->p(
                    $this->word->runs('●  ', size: 18).$this->termRuns($point),
                    '<w:spacing w:before="15" w:after="30" w:line="250" w:lineRule="auto"/><w:ind w:left="760" w:hanging="240"/>'
                ));
            }
        }

        return $word->raw($this->word->p('', '<w:spacing w:before="180"/>'))->raw($this->signatures());
    }

    /** Kop berbingkai: logo (4 baris), badan usaha (2 baris), JOB DESCRIPTION + posisi (2 baris), dan identitas dokumen. */
    private function letterhead(): string
    {
        $jd = $this->jd;
        $page = $this->word->p($this->word->field('PAGE').$this->word->runs(' dari ').$this->word->field('NUMPAGES'));
        $title = $this->para('JOB DESCRIPTION', ['bold' => true, 'italic' => true, 'align' => 'center', 'props' => '<w:spacing w:after="10"/>'])
            .$this->para('('.self::dash($jd->position).')', ['bold' => true, 'align' => 'center']);
        $middle = [$this->para(self::dash($jd->company), ['bold' => true, 'align' => 'center']), '', $title, ''];

        $rows = [];
        foreach ([['Nomor', $jd->number], ['Revisi', $jd->revision], ['Berlaku Tanggal', $jd->effectiveDate], ['Halaman', null]] as $i => [$label, $value]) {
            $rows[] = $this->tr(self::HEADER_COLUMNS, [
                [$i === 0 ? $this->logo() : '', ['merge' => $i === 0 ? 'restart' : 'continue', 'valign' => 'center', 'left' => 50, 'right' => 50]],
                [$middle[$i], ['merge' => $i % 2 === 0 ? 'restart' : 'continue', 'valign' => 'center']],
                [$this->para($label), ['valign' => 'center']],
                [$value === null ? $page : $this->para(self::dash($value)), ['valign' => 'center']],
            ], cantSplit: false);
        }

        return $this->table(self::HEADER_COLUMNS, $rows, borders: true);
    }

    /** Logo draf sebagai gambar sebaris; tanpa logo (atau file tidak terbaca) sel dibiarkan kosong. */
    private function logo(): string
    {
        $bytes = null;
        if ($this->jd->logoPath) {
            try {
                $bytes = Storage::get($this->jd->logoPath);
            } catch (Throwable) {
                $bytes = null;
            }
        }

        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $info || ! isset(self::IMAGE_TYPES[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
            return '';
        }

        $scale = min(self::LOGO_BOX[0] / $info[0], self::LOGO_BOX[1] / $info[1], 1);
        $id = $this->word->headerImage($bytes, self::IMAGE_TYPES[$info[2]]);

        return $this->word->p(
            $this->word->image($id, (int) round($info[0] * $scale * self::EMU_PER_PX), (int) round($info[1] * $scale * self::EMU_PER_PX)),
            '<w:jc w:val="center"/>'
        );
    }

    /** Tabel tugas: judul kolom berulang di tiap halaman, baris tidak terpotong, sel kategori digabung ke bawah. */
    private function duties(): string
    {
        $margins = [['left' => 45, 'right' => 45], ['left' => 95, 'right' => 95], ['left' => 60, 'right' => 60]];
        $rows = [$this->tr(self::DUTY_COLUMNS, array_map(
            fn (string $label, array $margin) => [$this->para($label, ['bold' => true, 'align' => 'center']), ['valign' => 'center', ...$margin]],
            ['NO', 'TANGGUNG JAWAB', 'KATEGORI'],
            $margins
        ), header: true)];

        foreach ($this->jd->duties as $duty) {
            $first = $duty['span'] > 0;
            $rows[] = $this->tr(self::DUTY_COLUMNS, [
                [$this->para($duty['number'].'.'), $margins[0]],
                [$this->para($duty['text'], ['terms' => true, 'align' => 'both']), $margins[1]],
                [$first ? $this->para($duty['category'], ['align' => 'center']) : '', ['merge' => $first ? 'restart' : 'continue', 'valign' => 'center', ...$margins[2]]],
            ]);
        }

        return $this->table(self::DUTY_COLUMNS, $rows, borders: true);
    }

    /** Diketahui oleh (kiri) dan Disetujui oleh (kanan): label, jabatan miring, ruang tanda tangan, lalu nama. */
    private function signatures(): string
    {
        [$left, $right] = $this->jd->signers;
        // Setiap paragraf "keep with next" sampai baris nama, supaya blok tanda tangan tidak terpotong ke halaman lain.
        $keep = ['keep' => true, 'align' => 'center'];
        $pair = fn (string $leftCell, string $rightCell, bool $last = false) => $this->tr(self::SIGN_COLUMNS, [
            [$leftCell], [$last ? '' : $this->word->p('', '<w:keepNext/>')], [$rightCell],
        ]);
        $space = $this->word->p('', '<w:keepNext/><w:spacing w:before="860"/>');

        return $this->table(self::SIGN_COLUMNS, [
            $pair($this->para($left['label'], $keep), $this->para($right['label'], $keep)),
            $pair($this->para($left['title'], ['italic' => true, ...$keep]), $this->para($right['title'], ['italic' => true, ...$keep])),
            $pair($space, $space),
            $pair($this->para($left['person'], ['align' => 'center']), $this->para($right['person'], ['align' => 'center']), last: true),
        ]);
    }

    private function heading(string $key): string
    {
        ['letter' => $letter, 'title' => $title] = $this->jd->headings[$key];

        return $this->word->p($this->word->runs($letter.'.  '.$title, bold: true), '<w:keepNext/><w:spacing w:before="220" w:after="70"/>');
    }

    private static function dash(string $value): string
    {
        return $value !== '' ? $value : '-';
    }

    /**
     * Satu paragraf. Opsi: bold, italic, terms (istilah asing miring), align, keep (tetap bersama baris berikutnya),
     * props (pPr tambahan sebelum perataan).
     */
    private function para(string $text, array $options = []): string
    {
        $bold = $options['bold'] ?? false;
        $runs = ! empty($options['terms']) ? $this->termRuns($text, $bold) : $this->word->runs($text, $bold, italic: $options['italic'] ?? false);

        return $this->word->p($runs, (! empty($options['keep']) ? '<w:keepNext/>' : '').($options['props'] ?? '').'<w:jc w:val="'.($options['align'] ?? 'left').'"/>');
    }

    private function termRuns(string $text, bool $bold = false): string
    {
        return implode('', array_map(fn (array $run) => $this->word->runs($run['text'], $bold, italic: $run['italic']), $this->jd->runs($text)))
            ?: $this->word->runs('');
    }

    /** @param  list<string>  $rows */
    private function table(array $columns, array $rows, bool $borders = false): string
    {
        $border = $borders
            ? '<w:tblBorders>'.implode('', array_map(fn (string $side) => "<w:{$side} w:val=\"single\" w:sz=\"6\" w:space=\"0\" w:color=\"000000\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders>'
            : '';

        return '<w:tbl><w:tblPr><w:tblW w:w="'.self::WIDTH.'" w:type="dxa"/>'.$border.'<w:tblLayout w:type="fixed"/></w:tblPr>'
            .'<w:tblGrid>'.implode('', array_map(fn (int $width) => "<w:gridCol w:w=\"{$width}\"/>", $columns)).'</w:tblGrid>'
            .implode('', $rows).'</w:tbl>';
    }

    /**
     * Satu baris tabel. Tiap sel = [isi XML, opsi]; opsi: merge (restart / continue = gabung dengan sel di atasnya),
     * valign (bawaan top), left / right (margin twip).
     *
     * @param  list<int>  $columns
     * @param  list<array{0: string, 1?: array<string, mixed>}>  $cells
     */
    private function tr(array $columns, array $cells, bool $header = false, bool $cantSplit = true): string
    {
        $xml = '';
        foreach ($cells as $i => $cell) {
            $options = $cell[1] ?? [];
            $merge = match ($options['merge'] ?? null) {
                'restart' => '<w:vMerge w:val="restart"/>',
                'continue' => '<w:vMerge/>',
                default => '',
            };
            $margin = '<w:tcMar><w:top w:w="35" w:type="dxa"/><w:left w:w="'.($options['left'] ?? 75).'" w:type="dxa"/>'
                .'<w:bottom w:w="35" w:type="dxa"/><w:right w:w="'.($options['right'] ?? 75).'" w:type="dxa"/></w:tcMar>';
            $align = $options['valign'] ?? 'top';

            // Sel Word wajib berisi paragraf, termasuk sel lanjutan gabungan.
            $xml .= "<w:tc><w:tcPr><w:tcW w:w=\"{$columns[$i]}\" w:type=\"dxa\"/>{$merge}{$margin}<w:vAlign w:val=\"{$align}\"/></w:tcPr>"
                .($cell[0] !== '' ? $cell[0] : $this->word->p('')).'</w:tc>';
        }

        $props = ($cantSplit ? '<w:cantSplit/>' : '').($header ? '<w:tblHeader/>' : '');

        return '<w:tr>'.($props !== '' ? "<w:trPr>{$props}</w:trPr>" : '').$xml.'</w:tr>';
    }
}
