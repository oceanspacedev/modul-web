<?php

namespace App\Support;

/**
 * Isi halaman Panduan Penggunaan, disusun per menu seperti menu samping: tiap menu punya satu atau lebih video
 * (direkam ulang dengan scripts/panduan/record.mjs), kata kunci untuk pencarian, dan satu tips singkat. Durasi dan
 * langkah tiap video dibaca dari manifest yang ditulis perekam.
 */
class UserGuide
{
    public const VIDEO_DIR = 'assets/panduan/video';

    /** Kelompok sama dengan judul di menu samping. */
    public const GROUPS = [
        'mulai' => 'Mulai',
        'menu' => 'Menu',
        'pustaka' => 'Pustaka',
        'kegiatan' => 'Kegiatan',
        'laporan' => 'Laporan',
        'dokumen' => 'Dokumen',
        'report' => 'Report',
        'pengaturan' => 'Pengaturan',
        'sistem' => 'Sistem',
    ];

    /** Video yang direkam dalam layar HP. */
    private const PHONE_VIDEOS = ['portal-peserta'];

    /**
     * Menu yang sudah punya video, berurutan seperti menu samping, lengkap dengan durasi dan langkah tiap video.
     *
     * @return list<array{id: string, group: string, label: string, icon: string, keywords: string, tip: string, duration: int, videos: list<array{id: string, title: string, phone: bool, duration: int, chapters: list<array{t: float, label: string}>}>}>
     */
    public static function menus(): array
    {
        $manifest = self::manifest();
        $menus = [];

        foreach (self::catalog() as $menu) {
            $videos = [];
            foreach ($menu['videos'] as $id) {
                if (! isset($manifest[$id])) {
                    continue;
                }
                $videos[] = [
                    'id' => $id,
                    'title' => $manifest[$id]['title'],
                    'phone' => in_array($id, self::PHONE_VIDEOS, true),
                    'duration' => (int) $manifest[$id]['duration'],
                    'chapters' => $manifest[$id]['chapters'],
                ];
            }
            if ($videos !== []) {
                $menus[] = [...$menu, 'videos' => $videos, 'duration' => array_sum(array_column($videos, 'duration'))];
            }
        }

        return $menus;
    }

    public static function videoUrl(string $id, string $extension): string
    {
        $path = self::VIDEO_DIR.'/'.$id.'.'.$extension;

        return asset($path).'?v='.@filemtime(public_path($path));
    }

    public static function clock(float $seconds): string
    {
        return sprintf('%d:%02d', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }

    /**
     * @return array<string, array{title: string, duration: int, chapters: list<array{t: float, label: string}>}>
     */
    private static function manifest(): array
    {
        return json_decode((string) @file_get_contents(public_path(self::VIDEO_DIR.'/manifest.json')), true) ?: [];
    }

    /**
     * Nama menu dan ikon sama dengan menu samping. Teks sengaja singkat: video sudah menunjukkan langkahnya; tips hanya
     * satu hal penting yang tidak terlihat di video.
     *
     * @return list<array{id: string, group: string, label: string, icon: string, keywords: string, tip: string, videos: list<string>}>
     */
    private static function catalog(): array
    {
        return [
            ['id' => 'masuk', 'group' => 'mulai', 'label' => 'Masuk & keluar', 'icon' => 'fas fa-sign-in-alt', 'keywords' => 'login logout keluar kata sandi password otp whatsapp menu tema',
                'tip' => 'Lupa kata sandi? Masuk lewat <b>WhatsApp</b> dengan kode 6 digit.', 'videos' => ['masuk']],
            ['id' => 'dashboard', 'group' => 'menu', 'label' => 'Dashboard', 'icon' => 'fas fa-th-large', 'keywords' => 'beranda ringkasan statistik',
                'tip' => 'Isi kartu di Dashboard mengikuti hak akses peran Anda.', 'videos' => ['dashboard']],
            ['id' => 'notifikasi', 'group' => 'menu', 'label' => 'Notifikasi', 'icon' => 'far fa-bell', 'keywords' => 'lonceng unduh download export import hasil',
                'tip' => 'File hasil export tersedia 7 hari, lalu dihapus otomatis.', 'videos' => ['notifikasi']],
            ['id' => 'video-materi', 'group' => 'pustaka', 'label' => 'Video Materi', 'icon' => 'far fa-play-circle', 'keywords' => 'video upload link youtube google drive pretest posttest kuis',
                'tip' => 'Link Google Drive harus diatur <b>Siapa saja yang memiliki link</b>.', 'videos' => ['video-materi']],
            ['id' => 'dokumen', 'group' => 'pustaka', 'label' => 'Dokumen', 'icon' => 'far fa-file-alt', 'keywords' => 'pdf upload versi riwayat pretest posttest kuis',
                'tip' => 'Edit untuk versi baru; versi lama tetap ada di <b>Riwayat Versi</b>.', 'videos' => ['dokumen']],
            ['id' => 'jadwal-pelatihan', 'group' => 'kegiatan', 'label' => 'Jadwal Pelatihan', 'icon' => 'fas fa-calendar-alt', 'keywords' => 'pelatihan training buat peserta undangan soal kuis pretest posttest presensi evaluasi sesi nilai essay rekap ekspor zoom meeting monitoring kamera',
                'tip' => 'Peserta tidak perlu login; mereka membuka link pribadi dari WhatsApp.', 'videos' => ['pelatihan-buat', 'soal', 'sesi', 'setelah-sesi']],
            ['id' => 'pelatihan-saya', 'group' => 'kegiatan', 'label' => 'Pelatihan Saya', 'icon' => 'fas fa-user-graduate', 'keywords' => 'peserta portal link whatsapp presensi kuis pretest posttest evaluasi',
                'tip' => 'Baca petunjuk dulu. Halaman soal tidak terlihat 5 detik atau lebih? Durasinya dicatat, jawaban tidak dikirim.', 'videos' => ['pelatihan-saya', 'portal-peserta']],
            ['id' => 'kelola-modul', 'group' => 'kegiatan', 'label' => 'Kelola Modul', 'icon' => 'fas fa-tasks', 'keywords' => 'modul belajar buat materi soal publikasi',
                'tip' => 'Publikasikan butuh minimal 1 materi dan 1 soal.', 'videos' => ['modul']],
            ['id' => 'modul-saya', 'group' => 'kegiatan', 'label' => 'Modul Saya', 'icon' => 'fas fa-book-reader', 'keywords' => 'modul belajar peserta pretest materi posttest lulus',
                'tip' => 'Posttest terbuka setelah semua materi selesai.', 'videos' => ['modul-saya']],
            ['id' => 'rekap-nilai', 'group' => 'laporan', 'label' => 'Rekap Nilai', 'icon' => 'fas fa-chart-line', 'keywords' => 'nilai export excel laporan',
                'tip' => 'Satu file berisi nilai banyak pelatihan dan modul sekaligus.', 'videos' => ['rekap-nilai']],
            ['id' => 'kategori-dokumen', 'group' => 'dokumen', 'label' => 'Kategori Dokumen', 'icon' => 'fas fa-tags', 'keywords' => 'jenis tahapan pic form pengajuan builder',
                'tip' => 'Tahap terakhir menandai dokumen selesai.', 'videos' => ['kategori-dokumen']],
            ['id' => 'permintaan-dokumen', 'group' => 'dokumen', 'label' => 'Permintaan Dokumen', 'icon' => 'fas fa-paper-plane', 'keywords' => 'ajukan permintaan lacak kode sop',
                'tip' => 'Simpan kode pengajuan untuk melacak statusnya.', 'videos' => ['permintaan']],
            ['id' => 'permintaan-masuk', 'group' => 'dokumen', 'label' => 'Permintaan Masuk', 'icon' => 'fas fa-inbox', 'keywords' => 'proses pic tahap komentar pemohon',
                'tip' => 'Pemohon dikabari lewat WhatsApp setiap status berubah.', 'videos' => ['permintaan-masuk']],
            ['id' => 'dokumen-builder', 'group' => 'dokumen', 'label' => 'Dokumen Builder', 'icon' => 'fas fa-magic', 'keywords' => 'susun dokumen ai word pdf jobdesk job description',
                'tip' => 'Jobdesk: unggah poin mentah, AI memilahnya, lalu rapikan langsung di kertas A4 sebelum unduh Word atau PDF.', 'videos' => ['builder']],
            ['id' => 'approval-dokumen', 'group' => 'dokumen', 'label' => 'Approval Dokumen', 'icon' => 'fas fa-file-signature', 'keywords' => 'status release dokumen od achievement tahunan setahun excel',
                'tip' => 'Status Release butuh file dokumen final. <b>Ekspor Achievement Tahunan</b> berisi satu tab per jenis dokumen.', 'videos' => ['approval-dokumen']],
            ['id' => 'daily-report', 'group' => 'report', 'label' => 'Daily Report', 'icon' => 'fas fa-edit', 'keywords' => 'laporan harian aktivitas od',
                'tip' => 'Klik <b>Simpan Laporan</b> setelah aktivitas hari itu selesai.', 'videos' => ['daily-report']],
            ['id' => 'weekly-report', 'group' => 'report', 'label' => 'Weekly Report', 'icon' => 'fas fa-calendar-week', 'keywords' => 'laporan mingguan od excel',
                'tip' => 'Isinya otomatis dari Daily Report; tidak perlu diisi ulang.', 'videos' => ['weekly-report']],
            ['id' => 'monthly-report', 'group' => 'report', 'label' => 'Monthly Report', 'icon' => 'fas fa-calendar-alt', 'keywords' => 'laporan bulanan achievement od excel',
                'tip' => 'Isinya otomatis dari Daily Report dan Approval Dokumen.', 'videos' => ['monthly-report']],
            ['id' => 'pengaturan-od', 'group' => 'report', 'label' => 'Pengaturan OD', 'icon' => 'fas fa-cog', 'keywords' => 'status google sheets apps script od report',
                'tip' => 'Status yang masih dipakai dokumen tidak bisa dihapus.', 'videos' => ['od-pengaturan']],
            ['id' => 'user', 'group' => 'pengaturan', 'label' => 'User', 'icon' => 'fas fa-users', 'keywords' => 'karyawan pengguna tambah import excel arsip no hp',
                'tip' => 'Isi <b>No. HP</b> agar user bisa login lewat WhatsApp dan menerima undangan.', 'videos' => ['user']],
            ['id' => 'peran', 'group' => 'pengaturan', 'label' => 'Peran & Hak Akses', 'icon' => 'fas fa-user-shield', 'keywords' => 'role izin permission trainer admin super admin',
                'tip' => 'Tambahkan peran <b>Trainer</b> di form user agar ia bisa mengelola pelatihan.', 'videos' => ['peran']],
            ['id' => 'master-data', 'group' => 'pengaturan', 'label' => 'Master Data', 'icon' => 'fas fa-database', 'keywords' => 'area divisi posisi tipe dokumen badan usaha',
                'tip' => 'Isi master data dulu sebelum menambah user.', 'videos' => ['master-data']],
            ['id' => 'pengaturan-ai', 'group' => 'sistem', 'label' => 'Pengaturan AI', 'icon' => 'fas fa-robot', 'keywords' => 'gemini openai anthropic api key model soal otomatis',
                'tip' => 'Setelah tersimpan, tombol <b>Buat Soal via AI</b> dan <b>Susun dengan AI</b> aktif.', 'videos' => ['pengaturan-ai']],
            ['id' => 'pengaturan-helpdesk', 'group' => 'sistem', 'label' => 'Pengaturan Helpdesk', 'icon' => 'fas fa-plug', 'keywords' => 'koneksi kode helpdesk tiket',
                'tip' => 'Kode lama tetap berlaku sementara setelah kode baru dibuat.', 'videos' => ['pengaturan-helpdesk']],
        ];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function faq(): array
    {
        return [
            ['Tidak bisa login', 'Cek username dan kata sandi, atau masuk lewat WhatsApp. Akun diarsipkan? Hubungi admin.'],
            ['Menu tidak muncul', 'Peran Anda belum punya izinnya. Minta admin mengatur di Peran & Hak Akses.'],
            ['Peserta tidak bisa presensi atau membuka kuis', 'Langkahnya belum dibuka atau jam tutupnya lewat. Buka lagi dari tab Kontrol sesi.'],
            ['Presensi peserta masih "Belum direkap"', 'Presensinya diambil dari Zoom/meeting. Jalankan monitoring saat sesi, lalu periksa pasangan nama dan klik Simpan Presensi di halaman meeting.'],
            ['Undangan WhatsApp tidak terkirim', 'No. HP peserta kosong atau salah. Perbaiki di data user, lalu kirim ulang.'],
            ['Upload gagal', 'File terlalu besar. Video maksimal 2 GB, dokumen PDF maksimal 50 MB.'],
        ];
    }
}
