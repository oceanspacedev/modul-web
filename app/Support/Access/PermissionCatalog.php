<?php

namespace App\Support\Access;

use App\Models\Role;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Daftar semua hak akses aplikasi, satu-satunya sumbernya (padanan hasil `shield:generate` di aplikasi Filament).
 *
 * Nama hak akses mengikuti pola filament-shield: `Aksi:Subjek` (ViewAny:Training, Update:Role). Ada tiga kelompok,
 * yang juga menjadi tab di form Peran:
 *
 * - resources: data yang dikelola, satu bagian per subjek dengan aksi-aksinya (lihat/tambah/ubah/hapus, ...).
 * - pages:     halaman atau menu yang dibuka apa adanya (Dashboard, Pelatihan Saya, ...).
 * - custom:    hak akses lain yang tidak berbentuk data maupun halaman.
 *
 * Menambah hak akses baru cukup di sini, lalu pakai namanya di policy / `#[Authorize]` / `@can`. Barisnya di tabel
 * permissions dibuat oleh sync() (migrasi, seeder, `php artisan access:sync`) atau saat pertama kali dicentang di form
 * Peran. Super Admin tidak perlu diberi apa pun: ia lolos lewat Gate::before.
 */
final class PermissionCatalog
{
    public const GUARD = 'web';

    public const TAB_RESOURCES = 'resources';

    public const TAB_PAGES = 'pages';

    public const TAB_CUSTOM = 'custom';

    public const TABS = [
        self::TAB_RESOURCES => ['label' => 'Data', 'icon' => 'fas fa-database'],
        self::TAB_PAGES => ['label' => 'Halaman', 'icon' => 'fas fa-window-maximize'],
        self::TAB_CUSTOM => ['label' => 'Khusus', 'icon' => 'fas fa-sliders-h'],
    ];

    /**
     * Subjek data beserta aksinya: subjek => [label, icon, description, actions => [aksi => label]].
     */
    private const RESOURCES = [
        'Training' => [
            'label' => 'Pelatihan',
            'icon' => 'fas fa-chalkboard-teacher',
            'description' => 'Jadwal pelatihan beserta peserta, soal, presensi, evaluasi, dan meeting-nya.',
            'actions' => [
                'ViewAny' => 'Membuka Jadwal Pelatihan dan Akun Meeting',
                'View' => 'Melihat detail, hasil, dan rekap pelatihan',
                'Create' => 'Membuat pelatihan',
                'Update' => 'Mengelola pelatihan: peserta, soal, sesi, presensi, WhatsApp, meeting',
                'Delete' => 'Menghapus pelatihan',
            ],
        ],
        'LearningModule' => [
            'label' => 'Modul Belajar',
            'icon' => 'fas fa-graduation-cap',
            'description' => 'Modul belajar mandiri dengan materi, pretest, dan posttest.',
            'actions' => [
                'ViewAny' => 'Membuka daftar Kelola Modul',
                'View' => 'Melihat detail dan rekap nilai modul',
                'Create' => 'Membuat modul',
                'Update' => 'Mengubah modul, materi, soal, dan publikasinya',
                'Delete' => 'Menghapus modul',
            ],
        ],
        'Video' => [
            'label' => 'Video Materi',
            'icon' => 'fas fa-play-circle',
            'description' => 'Galeri video materi dan kuisnya.',
            'actions' => [
                'ViewAny' => 'Melihat menu Galeri Video',
                'Create' => 'Mengunggah video',
                'Update' => 'Mengubah video dan kuisnya',
                'Delete' => 'Menghapus video',
            ],
        ],
        'VideoComment' => [
            'label' => 'Komentar Video',
            'icon' => 'fas fa-comments',
            'description' => 'Komentar dan pertanyaan di halaman video.',
            'actions' => [
                'Create' => 'Mengirim komentar dan pertanyaan',
                'Delete' => 'Menghapus komentar siapa pun',
            ],
        ],
        'Document' => [
            'label' => 'Dokumen Modul',
            'icon' => 'fas fa-file-alt',
            'description' => 'Dokumen modul (SOP, panduan, ...) dan kuisnya.',
            'actions' => [
                'ViewAny' => 'Melihat daftar dokumen',
                'View' => 'Membuka dokumen dan riwayat versinya',
                'Create' => 'Mengunggah dokumen',
                'Update' => 'Mengubah dokumen dan kuisnya, mengaktifkan atau menonaktifkan',
                'Delete' => 'Menghapus dokumen',
                'Restore' => 'Memulihkan dokumen yang dihapus',
            ],
        ],
        'User' => [
            'label' => 'Pengguna',
            'icon' => 'fas fa-users',
            'description' => 'Akun karyawan. Karyawan yang terlihat tetap mengikuti cakupan badan usaha dan tim.',
            'actions' => [
                'ViewAny' => 'Melihat daftar pengguna',
                'Create' => 'Menambah pengguna',
                'Update' => 'Mengubah pengguna',
                'Delete' => 'Mengarsipkan pengguna',
                'Restore' => 'Mengaktifkan kembali pengguna yang diarsipkan',
                'Impersonate' => 'Masuk sebagai pengguna lain yang bisa ia kelola',
            ],
        ],
        'Role' => [
            'label' => 'Peran & Hak Akses',
            'icon' => 'fas fa-user-shield',
            'description' => 'Peran akses sistem dan hak akses yang dibawanya.',
            'actions' => [
                'ViewAny' => 'Melihat daftar peran',
                'View' => 'Melihat detail peran dan anggotanya',
                'Create' => 'Membuat peran',
                'Update' => 'Mengubah nama dan hak akses peran',
                'Delete' => 'Menghapus peran',
                'Assign' => 'Menetapkan peran ke pengguna',
            ],
        ],
        'Area' => [
            'label' => 'Area',
            'icon' => 'fas fa-map-marker-alt',
            'description' => 'Master area / badan usaha.',
            'actions' => self::MASTER_ACTIONS,
        ],
        'Divisi' => [
            'label' => 'Divisi',
            'icon' => 'fas fa-sitemap',
            'description' => 'Master divisi.',
            'actions' => self::MASTER_ACTIONS,
        ],
        'Position' => [
            'label' => 'Posisi',
            'icon' => 'fas fa-briefcase',
            'description' => 'Master posisi kerja.',
            'actions' => self::MASTER_ACTIONS,
        ],
        'Jabatan' => [
            'label' => 'Jabatan',
            'icon' => 'fas fa-id-badge',
            'description' => 'Master jabatan karyawan (STAFF, TEAM LEADER, ...). Tidak membawa hak akses.',
            'actions' => self::MASTER_ACTIONS,
        ],
        'DokumenType' => [
            'label' => 'Tipe Dokumen',
            'icon' => 'fas fa-tags',
            'description' => 'Master tipe dokumen modul.',
            'actions' => self::MASTER_ACTIONS,
        ],
        'Application' => [
            'label' => 'Aplikasi',
            'icon' => 'fas fa-th-large',
            'description' => 'Master aplikasi yang memakai video dari sini (SAM App, DnD, ...).',
            'actions' => self::MASTER_ACTIONS,
        ],
    ];

    private const MASTER_ACTIONS = [
        'ViewAny' => 'Melihat daftar',
        'Create' => 'Menambah',
        'Update' => 'Mengubah',
        'Delete' => 'Menghapus',
    ];

    /** Halaman: hak akses => [label, description]. */
    private const PAGES = [
        'View:Dashboard' => ['label' => 'Dashboard', 'description' => 'Membuka Dashboard dan statistik pelatihan.'],
        'View:MyTrainings' => ['label' => 'Pelatihan Saya', 'description' => 'Menu pelatihan yang diikuti karyawan.'],
        'View:MyLearningModules' => ['label' => 'Modul Saya', 'description' => 'Mengerjakan Modul Belajar: pretest, materi, posttest.'],
    ];

    /** Hak akses khusus: hak akses => [label, description]. */
    private const CUSTOM = [
        'Access:OdReport' => [
            'label' => 'OD Report: anggota tim',
            'description' => 'Mengisi OD Report, dokumen OD, Dokumen Builder, dan memproses permintaan dokumen miliknya.',
        ],
        'Manage:OdReport' => [
            'label' => 'OD Report: leader',
            'description' => 'Melihat data seluruh tim OD serta mengatur status, Google Sheets, kategori dokumen, dan form pengajuan.',
        ],
    ];

    /** Hak akses yang membuka menu Master Data di sidebar dan Dashboard. */
    public const MASTER_DATA_MENUS = ['ViewAny:Area', 'ViewAny:Divisi', 'ViewAny:Position', 'ViewAny:Jabatan', 'ViewAny:DokumenType', 'ViewAny:Application'];

    /**
     * Hak akses bawaan tiap peran yang dibuat seeder. Hanya dipasang ke peran yang belum punya hak akses sama sekali,
     * jadi pengaturan admin di halaman Peran tidak tertimpa. Peran lain dibuat admin dari halaman Peran.
     *
     * @return array<string, list<string>> nama peran => hak akses
     */
    public static function defaultRolePermissions(): array
    {
        return [
            Role::ADMIN => self::names(),
            Role::USER => [
                'View:Dashboard', 'View:MyTrainings', 'View:MyLearningModules',
                'ViewAny:Video', 'Create:VideoComment', 'ViewAny:Document', 'View:Document',
            ],
            Role::TRAINER => [
                ...self::of('Training', 'ViewAny', 'View', 'Create', 'Update', 'Delete'),
                ...self::of('LearningModule', 'ViewAny', 'View', 'Create', 'Update', 'Delete'),
                ...self::of('Video', 'ViewAny', 'Create', 'Update', 'Delete'),
                ...self::of('Document', 'ViewAny', 'View', 'Create', 'Update', 'Delete', 'Restore'),
            ],
            Role::OD_STAFF => ['Access:OdReport'],
            Role::OD_LEADER => ['Access:OdReport', 'Manage:OdReport'],
        ];
    }

    /**
     * Nama hak akses beberapa aksi untuk satu subjek.
     *
     * @return list<string>
     */
    public static function of(string $subject, string ...$actions): array
    {
        return array_map(fn (string $action) => self::name($action, $subject), $actions);
    }

    /**
     * Bagian-bagian tab Data: subjek => [label, icon, description, permissions => [nama => label]].
     *
     * @return array<string, array{label: string, icon: string, description: string, permissions: array<string, string>}>
     */
    public static function resources(): array
    {
        return collect(self::RESOURCES)->map(fn (array $resource, string $subject) => [
            'label' => $resource['label'],
            'icon' => $resource['icon'],
            'description' => $resource['description'],
            'permissions' => collect($resource['actions'])
                ->mapWithKeys(fn (string $label, string $action) => [self::name($action, $subject) => $label])
                ->all(),
        ])->all();
    }

    /** @return array<string, array{label: string, description: string}> */
    public static function pages(): array
    {
        return self::PAGES;
    }

    /** @return array<string, array{label: string, description: string}> */
    public static function custom(): array
    {
        return self::CUSTOM;
    }

    public static function name(string $action, string $subject): string
    {
        return $action.':'.$subject;
    }

    /**
     * Semua nama hak akses di katalog.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return [
            ...collect(self::resources())->flatMap(fn (array $resource) => array_keys($resource['permissions']))->all(),
            ...array_keys(self::PAGES),
            ...array_keys(self::CUSTOM),
        ];
    }

    /**
     * Jumlah hak akses per tab, untuk lencana di judul tab.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        return [
            self::TAB_RESOURCES => collect(self::resources())->sum(fn (array $resource) => count($resource['permissions'])),
            self::TAB_PAGES => count(self::PAGES),
            self::TAB_CUSTOM => count(self::CUSTOM),
        ];
    }

    /** Label untuk satu hak akses, mis. "Pelatihan: Membuat pelatihan". Nama di luar katalog dikembalikan apa adanya. */
    public static function label(string $permission): string
    {
        foreach (self::resources() as $resource) {
            if (isset($resource['permissions'][$permission])) {
                return $resource['label'].': '.$resource['permissions'][$permission];
            }
        }

        return (self::PAGES[$permission] ?? self::CUSTOM[$permission] ?? null)['label'] ?? $permission;
    }

    /**
     * Samakan tabel permissions dengan katalog: yang belum ada dibuat, dan dengan $prune yang sudah tidak ada di katalog
     * dihapus (berikut pemberiannya ke peran dan pengguna).
     *
     * @return array{created: list<string>, pruned: list<string>}
     */
    public static function sync(bool $prune = false): array
    {
        $existing = Permission::query()->where('guard_name', self::GUARD)->pluck('name');
        $created = collect(self::names())->diff($existing)->values();

        foreach ($created as $name) {
            Permission::create(['name' => $name, 'guard_name' => self::GUARD]);
        }

        $pruned = $prune ? $existing->diff(self::names())->values() : new Collection;
        if ($pruned->isNotEmpty()) {
            Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $pruned)->get()->each->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['created' => $created->all(), 'pruned' => $pruned->all()];
    }
}
