<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Tabel master data sederhana (Area, Posisi, Tipe Dokumen): nama, jumlah data yang memakainya, dan tanggal ditambahkan.
 * Satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable); pencarian, filter, dan urutan dijalankan
 * di database.
 *
 * Kelas turunan mengisi KEY, COLUMNS, FILTERS, dan COUNTS. Setiap kolom di COUNTS adalah hitungan sebuah relasi, dan
 * filter dengan kunci yang sama memilah antara yang sudah dipakai (ada) dan yang belum (kosong).
 */
abstract class MasterDataTable extends DataTable
{
    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    /** @var array<string, string> kolom hitungan => relasi yang dihitung */
    protected const COUNTS = [];

    /** @param Builder<covariant Model> $records */
    public function __construct(Request $request, private Builder $records)
    {
        parent::__construct($request, array_map(
            fn (array $filter) => ['ada' => $filter['some'], 'kosong' => $filter['none']],
            static::FILTERS,
        ));
    }

    /**
     * Baris berikut hitungannya: `<relasi>_count` untuk tiap kolom di COUNTS (lihat countOf()).
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function rows(): LengthAwarePaginator
    {
        $table = $this->records->getModel()->getTable();
        $query = $this->records->clone()->withCount(array_values(static::COUNTS))
            ->when($this->search !== '', fn (Builder $query) => $query->where("{$table}.name", 'like', '%'.$this->search.'%'));

        foreach ($this->active as $column => $state) {
            $state === 'ada' ? $query->has(static::COUNTS[$column]) : $query->doesntHave(static::COUNTS[$column]);
        }

        match (true) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            isset(static::COUNTS[$this->sort]) => $query->orderBy(self::countAlias($this->sort), $this->direction),
            $this->sort === 'ditambahkan' => $this->orderBlanksLast($query, "{$table}.created_at"),
            default => $this->orderBlanksLast($query, "{$table}.name"),
        };

        return $this->paginate($query->orderBy("{$table}.name")->orderBy("{$table}.id"));
    }

    /** Isi kolom hitungan `$column` untuk satu baris hasil rows(). */
    public function countOf(Model $record, string $column): int
    {
        return (int) $record->getAttribute(self::countAlias($column));
    }

    public function isCount(string $column): bool
    {
        return isset(static::COUNTS[$column]);
    }

    private static function countAlias(string $column): string
    {
        return str(static::COUNTS[$column])->snake().'_count';
    }
}
