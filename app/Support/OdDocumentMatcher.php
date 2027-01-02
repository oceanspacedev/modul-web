<?php

namespace App\Support;

use App\Models\OdDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mencari dokumen yang sudah ada di aplikasi untuk baris baru dari sheet Approval Document, supaya tidak tercatat dua
 * kali. Judulnya sering ditulis berbeda: "SMI-001-IK-GA-INSTRUKSI KERJA PROSES X [PT SMI]" di aplikasi,
 * "IK PROSES X" di sheet. Satu dokumen hanya dipasangkan dengan satu baris.
 */
final class OdDocumentMatcher
{
    /** Selisih tanggal terjauh: judul yang sama di waktu lain adalah dokumen lain (misalnya SE libur tiap tahun). */
    private const MAX_DAYS = 90;

    /** Badan usaha berbeda hanya dianggap salah ketik bila tanggalnya berdekatan. */
    private const MAX_DAYS_OTHER_COMPANY = 31;

    /** @var Collection<string, Collection<int, OdDocument>> jenis dan inti judul → dokumen yang belum berpasangan */
    private Collection $candidates;

    /** @param  Collection<int, OdDocument>  $documents  dokumen yang belum terhubung ke baris sheet */
    public function __construct(Collection $documents)
    {
        $this->candidates = $documents->groupBy(fn (OdDocument $d) => self::key($d->jenis, $d->title));
    }

    /**
     * Badan usaha yang sama didahulukan untuk semua baris, baru sisanya dipasangkan.
     *
     * @param  array<string, array<string, mixed>>  $rows  kunci baris → isi dokumen dari sheet
     * @return array<string, OdDocument>
     */
    public function match(array $rows): array
    {
        $matches = [];
        foreach ([true, false] as $sameCompany) {
            foreach (array_diff_key($rows, $matches) as $key => $row) {
                if ($document = $this->take($row, $sameCompany)) {
                    $matches[$key] = $document;
                }
            }
        }

        return $matches;
    }

    /** Inti judul: tanpa nomor dokumen, bagian, jenis, badan usaha, akhiran file, dan tanda baca. Nomor revisi tetap dibedakan. */
    public static function identity(string $title): string
    {
        $title = Str::upper(trim($title));
        $title = preg_replace(['/\.(DOCX?|PDF|XLSX?)$/', '/\[[^\]]*(\]|$)/', '/\b(CV|PT)\.?\s+[A-Z]+(\s+TE[CK]NOLOGI)?\b/'], ' ', $title);
        $title = preg_replace('/^\s*([A-Z]{2,5}\s*-\s*)?\d{2,4}\s*-\s*([A-Z]+\s*-\s*){0,2}/', '', $title);
        $title = preg_replace('/^\s*((SOP|IK|JD|SE|MEMO INTERNAL|MEMO|SURAT EDARAN|INSTRUKSI KERJA|JOB ?DESK|JOB DESCRIPTION)\b[\s.:-]*)+/', '', $title);

        return preg_replace('/[^A-Z0-9]/', '', $title);
    }

    private static function key(string $jenis, string $title): string
    {
        return Str::upper($jenis).'|'.self::identity($title);
    }

    /** @param  array<string, mixed>  $row */
    private function take(array $row, bool $sameCompany): ?OdDocument
    {
        $key = self::key($row['jenis'], $row['title']);
        $submitted = CarbonImmutable::parse($row['submitted_at']);
        $distance = fn (OdDocument $d) => abs($submitted->diffInDays($d->submitted_at));

        $document = $this->candidates->get($key)
            ?->filter(fn (OdDocument $d) => $sameCompany
                ? $d->badan_usaha === $row['badan_usaha'] && $distance($d) <= self::MAX_DAYS
                : $distance($d) <= self::MAX_DAYS_OTHER_COMPANY)
            ->sortBy($distance)->first();

        if ($document) {
            $this->candidates[$key] = $this->candidates[$key]->reject(fn (OdDocument $d) => $d->is($document));
        }

        return $document;
    }
}
