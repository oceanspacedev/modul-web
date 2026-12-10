<?php

namespace App\Support;

/** Tabel Area (master data). Lihat MasterDataTable. */
final class AreaTable extends MasterDataTable
{
    public const KEY = 'area';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama area', 'icon' => 'fas fa-building', 'visible' => true, 'locked' => true],
        'divisi' => ['label' => 'Jumlah divisi', 'icon' => 'fas fa-sitemap', 'visible' => true, 'sort' => 'number'],
        'karyawan' => ['label' => 'Jumlah karyawan', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'karyawan' => ['label' => 'Karyawan', 'column' => 'karyawan', 'some' => 'Sudah ada karyawan', 'none' => 'Belum ada karyawan'],
        'divisi' => ['label' => 'Divisi', 'column' => 'divisi', 'some' => 'Sudah ada divisi', 'none' => 'Belum ada divisi'],
    ];

    protected const COUNTS = ['divisi' => 'divisis', 'karyawan' => 'users'];
}
