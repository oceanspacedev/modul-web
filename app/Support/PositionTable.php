<?php

namespace App\Support;

/** Tabel Posisi (master data). Lihat MasterDataTable. */
final class PositionTable extends MasterDataTable
{
    public const KEY = 'posisi';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama posisi', 'icon' => 'fas fa-id-badge', 'visible' => true, 'locked' => true],
        'karyawan' => ['label' => 'Jumlah karyawan', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'karyawan' => ['label' => 'Karyawan', 'column' => 'karyawan', 'some' => 'Sudah ada karyawan', 'none' => 'Belum ada karyawan'],
    ];

    protected const COUNTS = ['karyawan' => 'users'];
}
