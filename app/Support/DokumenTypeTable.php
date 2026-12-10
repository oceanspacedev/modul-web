<?php

namespace App\Support;

/** Tabel Tipe Dokumen (master data). Lihat MasterDataTable. */
final class DokumenTypeTable extends MasterDataTable
{
    public const KEY = 'tipe-dokumen';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama tipe dokumen', 'icon' => 'fas fa-folder', 'visible' => true, 'locked' => true],
        'dokumen' => ['label' => 'Jumlah dokumen', 'icon' => 'fas fa-file-alt', 'visible' => true, 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'dokumen' => ['label' => 'Dokumen', 'column' => 'dokumen', 'some' => 'Sudah dipakai dokumen', 'none' => 'Belum dipakai dokumen'],
    ];

    protected const COUNTS = ['dokumen' => 'documents'];
}
