@extends('layout.main_template')

@php
    // Video panduan direkam ulang dengan scripts/panduan/record.mjs; manifest berisi durasi dan bab (detik + label).
    $videoDir = public_path('assets/panduan/video');
    $manifest = json_decode((string) @file_get_contents($videoDir.'/manifest.json'), true) ?: [];
    $videoUrl = fn (string $id, string $ext) => asset("assets/panduan/video/{$id}.{$ext}").'?v='.@filemtime("{$videoDir}/{$id}.{$ext}");
    $clock = fn (float $seconds) => sprintf('%d:%02d', intdiv((int) $seconds, 60), (int) $seconds % 60);

    $groups = [
        'mulai' => ['label' => 'Mulai', 'icon' => 'fa-flag'],
        'pengaturan' => ['label' => 'Pengaturan (admin)', 'icon' => 'fa-cog'],
        'pelatihan' => ['label' => 'Pelatihan', 'icon' => 'fa-chalkboard-teacher'],
        'pustaka' => ['label' => 'Video, dokumen & modul', 'icon' => 'fa-photo-video'],
        'od' => ['label' => 'Dokumen & OD Report', 'icon' => 'fa-file-signature'],
    ];

    // Teks sengaja singkat: video sudah menunjukkan langkahnya; catatan hanya hal yang tidak terlihat di video.
    $sections = [
        ['id' => 'masuk', 'group' => 'mulai', 'title' => 'Masuk dan mengenal menu', 'lead' => 'Login, menu samping, notifikasi, tema, dan keluar.', 'notes' => [
            'Bisa juga masuk lewat <b>WhatsApp</b>: isi nomor, lalu masukkan kode 6 digit (berlaku 5 menit).',
            'Menu yang tampil mengikuti jabatan Anda. Menu tidak ada? Minta admin mengatur hak aksesnya.',
            'Hasil import, export, dan proses AI dikabarkan lewat ikon lonceng (<b>Notifikasi</b>) dan WhatsApp.',
        ]],
        ['id' => 'master-data', 'group' => 'pengaturan', 'title' => 'Master data', 'lead' => 'Area, Divisi, Posisi, dan Tipe Dokumen. Isi ini sebelum menambah user.', 'notes' => [
            'Nama otomatis menjadi huruf besar dan tidak boleh sama.',
            'Data yang masih dipakai karyawan tidak bisa dihapus.',
        ]],
        ['id' => 'user', 'group' => 'pengaturan', 'title' => 'User', 'lead' => 'Menambah karyawan, mencari, dan mengarsipkan.', 'notes' => [
            'Isi <b>No. HP</b> agar karyawan bisa login lewat WhatsApp dan menerima undangan pelatihan.',
            'Banyak user sekaligus: <b>Import/Export → Download Template</b>, isi, lalu <b>Import User</b>. Hasilnya dikabarkan di Notifikasi.',
            '<b>Arsipkan</b> = tidak bisa login, datanya tetap ada.',
        ]],
        ['id' => 'jabatan', 'group' => 'pengaturan', 'title' => 'Jabatan & hak akses', 'lead' => 'Jabatan menentukan menu dan fitur yang bisa dibuka.', 'notes' => [
            'Jabatan <b>ADMIN</b> selalu punya semua akses.',
            'Centang <b>Trainer</b> di form user agar ia bisa mengelola pelatihan, video, dan dokumen tanpa ganti jabatan.',
        ]],
        ['id' => 'pelatihan-buat', 'group' => 'pelatihan', 'title' => 'Membuat pelatihan', 'lead' => 'Tiga bagian: info pelatihan, langkah peserta, lalu peserta & materi.', 'notes' => [
            'Platform dikosongkan (<b>Tatap muka</b>) untuk pelatihan offline.',
            'Undangan WhatsApp berisi <b>link pribadi</b> tiap peserta; peserta tidak perlu login.',
            'Peserta juga bisa diimpor dari Excel di bagian Peserta & materi.',
        ]],
        ['id' => 'soal', 'group' => 'pelatihan', 'title' => 'Membuat soal kuis', 'lead' => 'Tambah manual, tempel banyak soal sekaligus, atau impor Excel.', 'notes' => [
            'Bila ada pretest dan posttest, tiap soal bisa dipakai di keduanya atau salah satu (<b>Dipakai di</b>).',
            'Import Excel berjalan di belakang layar; satu baris salah membatalkan seluruh file, dan nomor barisnya dikabarkan di Notifikasi.',
            '<b>Buat Soal via AI</b> aktif bila admin sudah mengisi <b>Pengaturan AI</b>.',
        ]],
        ['id' => 'sesi', 'group' => 'pelatihan', 'title' => 'Saat sesi berlangsung', 'lead' => 'Buka presensi, pretest, evaluasi, dan posttest dari tab Kontrol sesi.', 'notes' => [
            'Tiap langkah bisa dibuka sekarang atau dijadwalkan, dan ditutup pada jam tertentu atau setelah sekian menit.',
            'Lewat jam tutup, langkah terkunci sendiri; jawaban yang sedang dikerjakan otomatis terkirim.',
            'Urutan langkah peserta bisa diubah lewat <b>Urutan Langkah Peserta</b> di Kontrol sesi.',
        ]],
        ['id' => 'portal-peserta', 'group' => 'pelatihan', 'phone' => true, 'title' => 'Portal peserta', 'lead' => 'Yang dilihat peserta saat membuka link dari WhatsApp.', 'notes' => [
            'Langkah baru bisa dikerjakan setelah dibuka pemateri.',
            'Pindah tab atau aplikasi lebih dari 3 kali saat kuis membuat jawaban terkirim otomatis.',
            'Jangan bagikan link pribadi ke orang lain.',
        ]],
        ['id' => 'setelah-sesi', 'group' => 'pelatihan', 'title' => 'Setelah sesi', 'lead' => 'Nilai essay, lihat hasil evaluasi, tutup pelatihan, dan ekspor rekap.', 'notes' => [
            'File ekspor diunduh dari menu <b>Notifikasi</b> dan tersedia 7 hari.',
            'Kunci jawaban salah? Perbaiki soalnya, lalu <b>Opsi pelatihan → Hitung ulang nilai</b>.',
            '<b>Rekap Nilai</b> menggabungkan nilai banyak pelatihan dan modul dalam satu Excel.',
        ]],
        ['id' => 'video-materi', 'group' => 'pustaka', 'title' => 'Video materi', 'lead' => 'Unggah file atau tempel link, dengan pretest/posttest bila perlu.', 'notes' => [
            'File maksimal 2 GB. Link Google Drive harus diatur <b>Siapa saja yang memiliki link</b>.',
            'Kuis aktif setelah ada minimal 1 soal; posttest terbuka setelah video ditonton sampai selesai.',
        ]],
        ['id' => 'dokumen', 'group' => 'pustaka', 'title' => 'Dokumen', 'lead' => 'Unggah PDF untuk divisi dan jabatan tertentu.', 'notes' => [
            'PDF maksimal 50 MB. <b>Edit</b> untuk mengunggah versi baru; versi lama ada di <b>Riwayat Versi</b>.',
            '<b>Hapus</b> memindahkan dokumen ke tab <b>Terhapus</b>; bisa dipulihkan.',
        ]],
        ['id' => 'modul', 'group' => 'pustaka', 'title' => 'Membuat modul belajar', 'lead' => 'Belajar mandiri: pretest, materi video/dokumen, lalu posttest.', 'notes' => [
            '<b>Publikasikan Modul</b> aktif setelah ada minimal 1 materi dan 1 soal.',
            'Pilih <b>Game (Quizizz)</b> di Mode Kuis untuk satu soal per layar dengan timer.',
            'Klik judul modul di Kelola Modul untuk melihat rekap nilai dan <b>Export Excel</b>.',
        ]],
        ['id' => 'modul-saya', 'group' => 'pustaka', 'title' => 'Mengerjakan modul (peserta)', 'lead' => 'Modul muncul di Modul Saya bila divisi/jabatan Anda menjadi sasarannya.', 'notes' => [
            'Materi terbuka setelah pretest, dan posttest terbuka setelah semua materi selesai.',
            'Nilai minimal lulus (KKM) tertulis di halaman modul.',
        ]],
        ['id' => 'permintaan', 'group' => 'od', 'title' => 'Mengajukan permintaan dokumen', 'lead' => 'Semua karyawan bisa meminta tim OD membuat atau merevisi dokumen.', 'notes' => [
            'Simpan kode pengajuan; statusnya bisa dilacak lewat tombol <b>Lacak</b>.',
            'Kabar setiap perubahan status dikirim ke WhatsApp pemohon.',
        ]],
        ['id' => 'permintaan-masuk', 'group' => 'od', 'title' => 'Memproses permintaan & approval', 'lead' => 'Untuk tim OD: tentukan PIC, ubah tahap, dan pantau status dokumen.', 'notes' => [
            'Tahap terakhir menandai dokumen selesai dan pemohon dikabari lewat WhatsApp.',
            'Kolom form pengajuan dan tahapan tiap jenis dokumen diatur di <b>Kategori Dokumen</b>.',
        ]],
        ['id' => 'builder', 'group' => 'od', 'title' => 'Dokumen Builder', 'lead' => 'Menyusun dokumen dari jawaban singkat, lalu unduh Word atau PDF.', 'notes' => [
            '<b>Susun dengan AI</b> muncul bila Pengaturan AI sudah diisi; tanpa AI, isi tiap bagian sendiri.',
            'Pertanyaan tiap jenis dokumen bisa diubah lewat <b>Atur langkah</b>.',
        ]],
        ['id' => 'daily-report', 'group' => 'od', 'title' => 'Daily Report', 'lead' => 'Catat aktivitas harian tim OD; Weekly dan Monthly Report terisi sendiri.', 'notes' => [
            'Aktivitas masuk draft dulu; klik <b>Simpan Laporan</b> setelah selesai hari itu.',
            'Leader OD bisa menghubungkan laporan ke Google Sheets di menu <b>Pengaturan</b> OD.',
        ]],
    ];
    $sections = array_values(array_filter($sections, fn ($section) => isset($manifest[$section['id']])));
    $byGroup = collect($sections)->groupBy('group');

    $faq = [
        ['Tidak bisa login', 'Cek username dan kata sandi. Terlalu sering salah? Tunggu 1 menit. Akun diarsipkan? Hubungi admin.'],
        ['Kode OTP WhatsApp tidak masuk', 'Pastikan No. HP di akun benar, tunggu 60 detik, lalu kirim ulang.'],
        ['Peserta tidak bisa presensi atau membuka kuis', 'Langkahnya belum dibuka, jadwal bukanya belum tiba, atau jam tutupnya sudah lewat. Buka lagi dari tab Kontrol sesi. Batas percobaan habis? Pakai Reset Kuis Peserta di menu Aksi peserta.'],
        ['Undangan WhatsApp tidak terkirim', 'No. HP peserta kosong atau salah. Perbaiki di data user, lalu kirim ulang dari menu Aksi peserta.'],
        ['Soal hasil import belum muncul', 'Import berjalan di belakang layar. Tunggu kabarnya di Notifikasi, lalu muat ulang halaman soal.'],
        ['Soal AI atau proses lain lama sekali', 'Proses AI mengantre satu per satu. Lebih dari 15 menit? Minta administrator memeriksa antrean (Horizon).'],
        ['Video Google Drive tidak bisa diputar', 'Ubah akses file menjadi "Siapa saja yang memiliki link".'],
        ['Upload gagal', 'File melebihi batas ukuran. Video maksimal 2 GB, dokumen PDF maksimal 50 MB.'],
    ];
@endphp

@section('content')
<style>
    .guide { max-width: 1180px; }
    .guide-layout { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 40px; align-items: start; }
    .guide-toc { position: sticky; top: calc(var(--topbar-height, 57px) + 1.25rem); max-height: calc(100vh - var(--topbar-height, 57px) - 2.5rem); overflow-y: auto; padding-right: 4px; }
    .guide-toc-group { font-size: .75rem; font-weight: 600; color: var(--gray-500); margin: 18px 0 6px; padding: 0 10px; }
    .guide-toc-group:first-child { margin-top: 0; }
    .guide-toc a { display: block; padding: 6px 10px; border-radius: var(--radius-lg); color: var(--gray-700); font-size: .875rem; line-height: 1.35; }
    .guide-toc a:hover { background: var(--gray-100); color: var(--gray-950); text-decoration: none; }
    .guide-toc a.is-active { background: var(--primary-50); color: var(--primary-700); font-weight: 500; }
    [data-theme="dark"] .guide-toc a.is-active { background: rgba(61, 223, 103, .12); color: var(--primary-500); }

    .guide-roles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-bottom: 48px; }
    .guide-role { display: flex; gap: 14px; align-items: flex-start; padding: 18px 20px; border: 1px solid var(--ring); border-radius: var(--radius-xl); background: var(--surface); color: inherit; transition: border-color .15s ease, box-shadow .15s ease; }
    .guide-role:hover { text-decoration: none; color: inherit; border-color: var(--primary-600); box-shadow: var(--shadow-xs); }
    .guide-role i { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; background: var(--primary-50); color: var(--primary-700); font-size: 1rem; }
    [data-theme="dark"] .guide-role i { background: rgba(61, 223, 103, .12); color: var(--primary-500); }
    .guide-role strong { display: block; color: var(--gray-950); font-weight: 600; margin-bottom: 2px; }
    .guide-role span { font-size: .8125rem; color: var(--gray-500); line-height: 1.45; }

    .guide-group-title { display: flex; align-items: center; gap: 10px; font-family: var(--font-heading); font-size: .8125rem; font-weight: 600; color: var(--gray-500); margin: 0 0 20px; scroll-margin-top: calc(var(--topbar-height, 57px) + 1.25rem); }
    .guide-group-title::after { content: ''; flex: 1; height: 1px; background: var(--ring); }
    .guide-group + .guide-group { margin-top: 56px; }

    .guide-section { scroll-margin-top: calc(var(--topbar-height, 57px) + 1.25rem); }
    .guide-section + .guide-section { margin-top: 44px; padding-top: 44px; border-top: 1px dashed var(--ring); }
    .guide-section h2 { font-family: var(--font-heading); font-size: 1.25rem; font-weight: 600; color: var(--gray-950); margin: 0 0 4px; }
    .guide-lead { color: var(--gray-500); font-size: .9375rem; margin: 0 0 18px; }
    .guide-body { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 24px; align-items: start; }
    .guide-body.is-phone { grid-template-columns: 300px minmax(0, 1fr); }

    .guide-video { position: relative; border-radius: var(--radius-xl); overflow: hidden; background: #0b0b0d; border: 1px solid var(--ring); box-shadow: var(--shadow-lg); }
    .guide-video video { display: block; width: 100%; height: auto; aspect-ratio: 16 / 10; background: #0b0b0d; }
    .is-phone .guide-video video { aspect-ratio: 420 / 860; }
    .guide-duration { position: absolute; top: 10px; right: 10px; padding: 2px 8px; border-radius: 999px; background: rgba(9, 9, 11, .72); color: #fff; font-size: .75rem; font-variant-numeric: tabular-nums; pointer-events: none; }

    .guide-side-title { font-size: .75rem; font-weight: 600; color: var(--gray-500); margin: 0 0 8px; }
    .guide-steps { list-style: none; margin: 0 0 18px; padding: 0; }
    .guide-steps button { display: flex; gap: 10px; width: 100%; text-align: left; align-items: baseline; padding: 7px 10px; border: 0; border-radius: var(--radius-lg); background: transparent; color: var(--gray-700); font-size: .875rem; line-height: 1.4; cursor: pointer; }
    .guide-steps button:hover { background: var(--gray-100); color: var(--gray-950); }
    .guide-steps button.is-current { background: var(--primary-50); color: var(--gray-950); }
    [data-theme="dark"] .guide-steps button.is-current { background: rgba(61, 223, 103, .12); }
    .guide-steps time { flex-shrink: 0; min-width: 34px; font-size: .75rem; font-variant-numeric: tabular-nums; color: var(--primary-700); font-weight: 600; }
    [data-theme="dark"] .guide-steps time { color: var(--primary-500); }

    .guide-notes { margin: 0; padding: 14px 16px; border-radius: var(--radius-lg); background: var(--gray-50); border: 1px solid var(--ring); list-style: none; }
    .guide-notes li { position: relative; padding-left: 16px; font-size: .8125rem; color: var(--gray-700); line-height: 1.55; }
    .guide-notes li + li { margin-top: 8px; }
    .guide-notes li::before { content: ''; position: absolute; left: 0; top: .6em; width: 6px; height: 6px; border-radius: 50%; background: var(--primary-600); }

    .guide-faq details { border: 1px solid var(--ring); border-radius: var(--radius-lg); background: var(--surface); }
    .guide-faq details + details { margin-top: 8px; }
    .guide-faq summary { cursor: pointer; padding: 12px 16px; font-size: .9375rem; font-weight: 500; color: var(--gray-950); list-style: none; display: flex; justify-content: space-between; gap: 12px; }
    .guide-faq summary::-webkit-details-marker { display: none; }
    .guide-faq summary::after { content: '+'; color: var(--gray-500); font-weight: 400; }
    .guide-faq details[open] summary::after { content: '−'; }
    .guide-faq details p { margin: 0; padding: 0 16px 14px; font-size: .875rem; color: var(--gray-700); line-height: 1.6; }
    .guide-access { font-size: .875rem; }
    .guide-access th, .guide-access td { vertical-align: middle !important; }

    @media (max-width: 1199.98px) {
        .guide-body, .guide-body.is-phone { grid-template-columns: minmax(0, 1fr); }
        .is-phone .guide-video { max-width: 320px; }
    }
    @media (max-width: 991.98px) {
        .guide-layout { grid-template-columns: minmax(0, 1fr); gap: 24px; }
        .guide-toc { display: none; }
        .guide-roles { grid-template-columns: minmax(0, 1fr); margin-bottom: 36px; }
    }
</style>

<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Panduan Penggunaan" subtitle="Tonton video tiap fitur dari awal sampai akhir. Klik langkah di samping video untuk lompat ke bagiannya." eyebrow="Bantuan" />
    </div>
</section>

<section class="content">
    <div class="container-fluid guide">
        <div class="guide-roles">
            <a class="guide-role" href="#grup-pelatihan">
                <i class="fas fa-chalkboard-teacher" aria-hidden="true"></i>
                <div><strong>Admin & pemateri</strong><span>Mengatur user, membuat pelatihan, soal, video, dan modul.</span></div>
            </a>
            <a class="guide-role" href="#portal-peserta">
                <i class="fas fa-user-graduate" aria-hidden="true"></i>
                <div><strong>Peserta</strong><span>Membuka link WhatsApp, presensi, kuis, dan Modul Saya.</span></div>
            </a>
            <a class="guide-role" href="#grup-od">
                <i class="fas fa-file-signature" aria-hidden="true"></i>
                <div><strong>Tim OD & pemohon dokumen</strong><span>Permintaan dokumen, Dokumen Builder, approval, dan Daily Report.</span></div>
            </a>
        </div>

        <div class="guide-layout">
            <nav class="guide-toc" aria-label="Daftar isi panduan">
                @foreach ($groups as $key => $group)
                    @continue(! $byGroup->has($key))
                    <div class="guide-toc-group">{{ $group['label'] }}</div>
                    @foreach ($byGroup[$key] as $section)
                        <a href="#{{ $section['id'] }}" data-toc="{{ $section['id'] }}">{{ $section['title'] }}</a>
                    @endforeach
                @endforeach
                <div class="guide-toc-group">Bantuan</div>
                <a href="#masalah-umum" data-toc="masalah-umum">Masalah umum</a>
                <a href="#hak-akses" data-toc="hak-akses">Hak akses</a>
            </nav>

            <div class="min-w-0">
                @foreach ($groups as $key => $group)
                    @continue(! $byGroup->has($key))
                    <div class="guide-group">
                        <h2 class="guide-group-title" id="grup-{{ $key }}"><i class="fas {{ $group['icon'] }}" aria-hidden="true"></i> {{ $group['label'] }}</h2>
                        @foreach ($byGroup[$key] as $section)
                            @php($video = $manifest[$section['id']])
                            <article class="guide-section" id="{{ $section['id'] }}" data-guide-section>
                                <h2>{{ $section['title'] }}</h2>
                                <p class="guide-lead">{{ $section['lead'] }}</p>
                                <div class="guide-body {{ ($section['phone'] ?? false) ? 'is-phone' : '' }}">
                                    <div class="guide-video">
                                        <video controls preload="none" playsinline poster="{{ $videoUrl($section['id'], 'jpg') }}"
                                            aria-label="Video panduan: {{ $section['title'] }}" data-guide-video>
                                            <source src="{{ $videoUrl($section['id'], 'webm') }}" type="video/webm">
                                            Peramban Anda tidak dapat memutar video ini.
                                        </video>
                                        <span class="guide-duration">{{ $clock($video['duration']) }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="guide-side-title">Langkah di video</p>
                                        <ol class="guide-steps">
                                            @foreach ($video['chapters'] as $chapter)
                                                <li>
                                                    <button type="button" data-seek="{{ $chapter['t'] }}">
                                                        <time>{{ $clock($chapter['t']) }}</time><span>{{ $chapter['label'] }}</span>
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ol>
                                        @if ($section['notes'])
                                            <p class="guide-side-title">Perlu diketahui</p>
                                            <ul class="guide-notes">
                                                @foreach ($section['notes'] as $note)
                                                    <li>{!! $note !!}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endforeach

                <div class="guide-group">
                    <h2 class="guide-group-title" id="masalah-umum" data-guide-section><i class="fas fa-life-ring" aria-hidden="true"></i> Masalah umum</h2>
                    <div class="guide-faq">
                        @foreach ($faq as [$question, $answer])
                            <details>
                                <summary>{{ $question }}</summary>
                                <p>{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>

                <div class="guide-group">
                    <h2 class="guide-group-title" id="hak-akses" data-guide-section><i class="fas fa-user-shield" aria-hidden="true"></i> Hak akses bawaan</h2>
                    <div class="table-frame table-responsive">
                        <table class="table guide-access mb-0">
                            <thead>
                                <tr><th>Fitur</th><th class="text-center">ADMIN</th><th class="text-center">Jabatan lain</th><th class="text-center">+ Trainer</th></tr>
                            </thead>
                            <tbody>
                                @foreach ([
                                    ['Dashboard, menonton video, Pelatihan Saya, Modul Saya, membaca dokumen, Permintaan Dokumen', true, true, true],
                                    ['Kelola pelatihan, video, dokumen, dan modul belajar', true, false, true],
                                    ['User, Jabatan & Hak Akses, Master Data', true, false, false],
                                ] as [$feature, $admin, $other, $trainer])
                                    <tr>
                                        <td>{{ $feature }}</td>
                                        @foreach ([$admin, $other, $trainer] as $allowed)
                                            <td class="text-center">@if ($allowed)<i class="fas fa-check text-success" aria-label="Ya"></i>@else<span class="text-muted" aria-label="Tidak">–</span>@endif</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Bisa diubah per jabatan. Menu OD Report hanya untuk anggota tim OD (diatur di form user), dan menu Sistem hanya untuk super admin.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    (function () {
        // Klik langkah: lompat ke detik itu dan putar. Langkah yang sedang tampil di video ikut disorot.
        document.querySelectorAll('[data-guide-section]').forEach(function (section) {
            var video = section.querySelector('[data-guide-video]');
            if (!video) return;
            var buttons = Array.prototype.slice.call(section.querySelectorAll('[data-seek]'));

            // Server tanpa dukungan Range (mis. server PHP bawaan) tidak bisa melompat ke tengah video; video panduan
            // kecil (sekitar 1 MB), jadi muat utuh sekali lalu lompat.
            var whole = null;
            function seekable() {
                return video.seekable.length > 0 && video.seekable.end(0) > 0;
            }
            function loadWhole() {
                whole = whole || fetch(video.querySelector('source').src)
                    .then(function (response) { return response.blob(); })
                    .then(function (blob) {
                        return new Promise(function (resolve) {
                            video.addEventListener('loadedmetadata', resolve, { once: true });
                            video.src = URL.createObjectURL(blob);
                        });
                    });
                return whole;
            }

            buttons.forEach(function (button) {
                button.addEventListener('click', function () {
                    var seek = parseFloat(button.dataset.seek) || 0;
                    var go = function () {
                        if (seek > 0 && !seekable()) {
                            loadWhole().then(function () { video.currentTime = seek; video.play().catch(function () {}); });
                            return;
                        }
                        video.currentTime = seek;
                        video.play().catch(function () {});
                    };
                    if (video.readyState >= 1) { go(); } else { video.addEventListener('loadedmetadata', go, { once: true }); video.load(); }
                });
            });

            video.addEventListener('timeupdate', function () {
                var current = null;
                buttons.forEach(function (button) { if (video.currentTime + 0.25 >= parseFloat(button.dataset.seek)) current = button; });
                buttons.forEach(function (button) { button.classList.toggle('is-current', button === current); });
            });

            // Hanya satu video berputar sekaligus.
            video.addEventListener('play', function () {
                document.querySelectorAll('[data-guide-video]').forEach(function (other) { if (other !== video) other.pause(); });
            });
        });

        // Daftar isi menandai bagian yang sedang dibaca.
        var links = {};
        document.querySelectorAll('[data-toc]').forEach(function (link) { links[link.dataset.toc] = link; });
        if (!('IntersectionObserver' in window)) return;
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting || !links[entry.target.id]) return;
                Object.keys(links).forEach(function (id) { links[id].classList.toggle('is-active', id === entry.target.id); });
            });
        }, { rootMargin: '-30% 0px -60% 0px' });
        document.querySelectorAll('[data-guide-section]').forEach(function (section) { observer.observe(section); });
    })();
</script>
@endsection
