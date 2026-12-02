<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Divisi;
use App\Models\Document;
use App\Models\DokumenType;
use App\Models\LearningModule;
use App\Models\OdActivity;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Position;
use App\Models\Role;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\TrainingQuestion;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Data contoh untuk aplikasi demo yang dipakai merekam video panduan (scripts/panduan). Semua nama, nomor, dan
 * isi di sini fiktif. Jangan dijalankan di database asli.
 */
class GuideDemoSeeder extends Seeder
{
    /** Password akun demo; hanya berlaku di database demo panduan. */
    public const PASSWORD = 'panduan123';

    /** Token link portal peserta contoh yang dibuka di video portal peserta. */
    public const PARTICIPANT_TOKEN = 'demo-portal-andi-saputra';

    public function run(): void
    {
        if (! app()->environment('guide', 'testing')) {
            $this->command?->error('GuideDemoSeeder hanya untuk aplikasi demo panduan (APP_ENV=guide).');

            return;
        }

        $this->call(RoleAndPermissionSeeder::class);

        [$areas, $divisis] = $this->masterData();
        $users = $this->users($areas, $divisis);
        [$documents, $videos] = $this->library($divisis, $users['admin']);
        $this->training($users);
        $this->learningModule($users['admin'], $documents, $videos);
        $this->odReport($users);
    }

    /**
     * @return array{0: array<string, Area>, 1: array<string, Divisi>}
     */
    private function masterData(): array
    {
        $areas = [];
        foreach (['PT Samudra Nusantara', 'PT Samudra Logistik', 'PT Samudra Digital'] as $name) {
            $areas[$name] = Area::create(['name' => $name]);
        }

        $divisis = [];
        foreach ([
            'Human Capital' => 'PT Samudra Nusantara',
            'Finance' => 'PT Samudra Nusantara',
            'Operasional' => 'PT Samudra Logistik',
            'Customer Service' => 'PT Samudra Logistik',
            'IT' => 'PT Samudra Digital',
        ] as $name => $area) {
            $divisis[$name] = Divisi::create(['name' => $name, 'area_id' => $areas[$area]->id]);
        }

        foreach (['Staff Administrasi', 'Supervisor', 'Analis', 'Koordinator Lapangan'] as $name) {
            Position::create(['name' => $name]);
        }

        foreach (['SOP', 'Kebijakan', 'Formulir', 'Instruksi Kerja'] as $name) {
            DokumenType::create(['name' => $name]);
        }

        return [$areas, $divisis];
    }

    /**
     * @param  array<string, Area>  $areas
     * @param  array<string, Divisi>  $divisis
     * @return array<string, User>
     */
    private function users(array $areas, array $divisis): array
    {
        $password = Hash::make(self::PASSWORD);
        $role = fn (string $name) => Role::findByName($name, 'web');
        $make = function (string $name, string $username, string $divisi, string $jabatan, int $number, ?User $approval = null) use ($password, $divisis, $role): User {
            $user = User::create([
                'nama_lengkap' => mb_strtoupper($name),
                'username' => $username,
                'employee_id' => sprintf('SN.%03d', $number),
                'email' => $username.'@contoh.test',
                'no_hp' => sprintf('0812%08d', 30000000 + $number),
                'password' => $password,
                'area_id' => $divisis[$divisi]->area_id,
                'divisi_id' => $divisis[$divisi]->id,
                'position_id' => null,
                'approval_id' => $approval?->id,
                'last_seen' => now()->subMinutes($number * 7),
            ]);
            $user->assignJabatan($role($jabatan), true);

            return $user;
        };

        $admin = $make('Rina Kartika', 'admin', 'Human Capital', User::ROLE_ADMIN, 1);
        $admin->update(['data_access' => User::DATA_ACCESS_ALL]);
        $admin->setOdReportAccess(User::OD_LEADER);

        $manager = $make('Hendra Wijaya', 'hendra', 'Customer Service', 'MANAGER', 2);
        $trainer = $make('Bagus Pratama', 'bagus', 'Human Capital', 'TEAM LEADER', 3, $manager);
        $trainer->setTrainer(true);
        $odStaff = $make('Dewi Lestari', 'dewi', 'Human Capital', User::ROLE_STAFF, 4, $manager);
        $odStaff->setOdReportAccess(User::OD_STAFF);

        $names = [
            'Andi Saputra', 'Citra Ayu', 'Deni Firmansyah', 'Eka Putri', 'Fajar Nugroho', 'Gita Rahayu',
            'Indah Permata', 'Joko Susilo', 'Kartini Sari', 'Lukman Hakim', 'Maya Anggraini', 'Nanda Pratama',
            'Oktavia Wulandari', 'Pandu Kusuma', 'Rizky Hidayat', 'Sari Utami', 'Taufik Rahman', 'Vina Melati',
            'Wahyu Setiawan', 'Yudi Prasetyo', 'Zahra Nadia', 'Arif Budiman',
        ];
        $divisiNames = array_keys($divisis);
        $staff = [];
        foreach ($names as $i => $name) {
            $username = strtolower(explode(' ', $name)[0]);
            $staff[$username] = $make($name, $username, $divisiNames[$i % count($divisiNames)], User::ROLE_STAFF, 10 + $i, $manager);
        }

        return ['admin' => $admin, 'manager' => $manager, 'trainer' => $trainer, 'odStaff' => $odStaff, ...$staff];
    }

    /**
     * @param  array<string, Divisi>  $divisis
     * @return array{0: list<Document>, 1: list<Video>}
     */
    private function library(array $divisis, User $admin): array
    {
        $staffRole = Role::findByName(User::ROLE_STAFF, 'web');
        $types = DokumenType::pluck('id', 'name');

        $documents = [];
        foreach ([
            ['SOP Pelayanan Pelanggan', 'SOP', 'Customer Service'],
            ['Kebijakan Cuti Karyawan', 'Kebijakan', 'Human Capital'],
            ['Instruksi Kerja Penerimaan Barang', 'Instruksi Kerja', 'Operasional'],
        ] as [$name, $type, $divisi]) {
            $path = 'panduan-demo-'.str($name)->slug().'.pdf';
            Storage::disk('public')->put('dokumen/'.$path, $this->pdf($name));
            $documents[] = Document::create([
                'name' => $name,
                'divisi_id' => $divisis[$divisi]->id,
                'role_id' => $staffRole->id,
                'document_type' => $types[$type],
                'path' => $path,
                'version' => 1,
                'is_active' => true,
            ]);
        }

        // Video contoh berupa file lokal (kartu judul polos) supaya rekaman tidak memuat konten dari luar.
        $assets = base_path('scripts/panduan/assets');
        $videos = [];
        foreach ([
            ['Menyapa Pelanggan dengan Ramah', 'Cara membuka percakapan dan menanyakan kebutuhan pelanggan.', 'cover-menyapa.jpg'],
            ['Menangani Keluhan Pelanggan', 'Langkah mendengarkan, meminta maaf, dan menawarkan solusi.', 'cover-keluhan.jpg'],
        ] as [$title, $description, $cover]) {
            $slug = str($title)->slug();
            Storage::disk('public')->put("videos/panduan-demo-{$slug}.webm", file_get_contents($assets.'/contoh-video.webm'));
            Storage::disk('public')->put("videos/thumbnails/panduan-demo-{$slug}.jpg", file_get_contents($assets.'/'.$cover));
            $videos[] = Video::create([
                'title' => $title,
                'description' => $description,
                'video_type' => 'file',
                'video_file' => "videos/panduan-demo-{$slug}.webm",
                'thumbnail' => "videos/thumbnails/panduan-demo-{$slug}.jpg",
                'views_count' => random_int(12, 80),
            ]);
        }

        return [$documents, $videos];
    }

    /**
     * Pelatihan yang sedang berjalan: dipakai video "Saat sesi", "Setelah sesi", dan portal peserta.
     *
     * @param  array<string, User>  $users
     */
    private function training(array $users): void
    {
        $training = Training::create([
            'title' => 'Pelayanan Pelanggan Prima',
            'trainer_id' => $users['trainer']->id,
            'description' => 'Standar menyapa, mendengarkan, dan menyelesaikan keluhan pelanggan.',
            'training_date' => today()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'meeting_platform' => 'zoom',
            'meeting_link' => 'https://zoom.us/j/1234567890',
            'status' => 'ongoing',
            'has_pretest' => true,
            'has_posttest' => true,
            'has_attendance' => true,
            'has_evaluation' => true,
            'quiz_max_attempts' => 1,
            'pretest_max_attempts' => 1,
            'setup_completed_at' => now(),
        ]);
        $training->addDefaultEvaluationQuestions();

        foreach ([
            ['Apa yang pertama dilakukan saat pelanggan datang?', ['Menyapa dengan ramah dan menawarkan bantuan', 'Menunggu pelanggan bicara dulu', 'Langsung menjelaskan promo', 'Meminta nomor telepon'], 'a'],
            ['Saat pelanggan marah, sikap yang tepat adalah?', ['Membalas dengan nada tinggi', 'Mendengarkan sampai selesai lalu meminta maaf', 'Mengalihkan ke rekan lain', 'Mengakhiri percakapan'], 'b'],
            ['Berapa lama maksimal pelanggan menunggu jawaban chat?', ['30 menit', '1 jam', '5 menit', '1 hari'], 'c'],
            ['Kapan keluhan dianggap selesai?', ['Saat pelanggan berhenti membalas', 'Setelah solusi diterima dan dicatat', 'Setelah diteruskan ke atasan', 'Setelah 24 jam'], 'b'],
        ] as [$question, $options, $answer]) {
            TrainingQuestion::create([
                'training_id' => $training->id,
                'type' => 'multiple_choice',
                'question' => $question,
                'option_a' => $options[0],
                'option_b' => $options[1],
                'option_c' => $options[2],
                'option_d' => $options[3],
                'correct_answer' => $answer,
                'used_in' => TrainingQuestion::USED_IN_BOTH,
            ]);
        }
        TrainingQuestion::create([
            'training_id' => $training->id,
            'type' => 'essay',
            'question' => 'Ceritakan satu cara Anda menenangkan pelanggan yang kecewa.',
            'correct_answer' => 'Mendengarkan, meminta maaf, lalu menawarkan solusi yang jelas.',
            'used_in' => Training::PHASE_POSTTEST,
        ]);

        $statuses = ['hadir', 'hadir', 'hadir', 'tidak_hadir', 'hadir', 'hadir', 'pending', 'hadir', 'pending', 'hadir', 'hadir', 'pending'];
        $participants = collect($users)->except(['admin', 'manager', 'trainer', 'odStaff'])->values()->take(12);
        foreach ($participants as $i => $user) {
            $isAndi = $user->username === 'andi';
            TrainingParticipant::create([
                'training_id' => $training->id,
                'user_id' => $user->id,
                'token' => $isAndi ? self::PARTICIPANT_TOKEN : 'demo-portal-'.$user->username,
                'attendance_status' => $isAndi ? 'pending' : $statuses[$i],
                'attended_at' => ! $isAndi && $statuses[$i] === 'hadir' ? now()->setTime(9, 5 + $i) : null,
                'attendance_notes' => ! $isAndi && $statuses[$i] === 'tidak_hadir' ? 'Sedang dinas luar kota' : null,
                'wa_sent_at' => now()->subDay(),
                'wa_status' => 'sent',
            ]);
        }
    }

    /**
     * Modul yang sudah dipublikasikan: dipakai video "Modul Saya" (peserta).
     *
     * @param  list<Document>  $documents
     * @param  list<Video>  $videos
     */
    private function learningModule(User $admin, array $documents, array $videos): void
    {
        $module = LearningModule::create([
            'title' => 'Dasar Pelayanan Pelanggan',
            'description' => 'Belajar mandiri: menyapa, menangani keluhan, dan mengikuti SOP pelayanan.',
            'passing_score' => 70,
            'shuffle_questions' => false,
            'is_published' => false,
            'created_by' => $admin->id,
            'has_pretest' => true,
            'has_posttest' => true,
            'pretest_max_attempts' => 1,
            'posttest_max_attempts' => 2,
            'quiz_mode' => 'formal',
        ]);

        foreach ([$videos[0], $documents[0]] as $sort => $material) {
            $module->items()->create([
                'materialable_type' => $material instanceof Video ? 'video' : 'document',
                'materialable_id' => $material->id,
                'sort_order' => $sort + 1,
            ]);
        }

        foreach ([
            ['Salam pembuka yang dianjurkan SOP adalah?', ['Halo, ada apa?', 'Selamat pagi, ada yang bisa kami bantu?', 'Silakan antre', 'Mau beli apa?'], 'b'],
            ['Langkah pertama menangani keluhan adalah?', ['Mendengarkan keluhan sampai selesai', 'Memberi diskon', 'Menyalahkan bagian lain', 'Menutup telepon'], 'a'],
            ['Keluhan yang sudah selesai harus?', ['Dihapus', 'Dilupakan', 'Dicatat di sistem', 'Diteruskan ke media sosial'], 'c'],
        ] as $sort => [$question, $options, $answer]) {
            $module->questions()->create([
                'question' => $question,
                'option_a' => $options[0],
                'option_b' => $options[1],
                'option_c' => $options[2],
                'option_d' => $options[3],
                'correct_answer' => $answer,
                'sort_order' => $sort + 1,
            ]);
        }

        $module->update(['is_published' => true]);
    }

    /**
     * Isi awal Approval Dokumen dan Daily Report supaya daftarnya tidak kosong di video.
     *
     * @param  array<string, User>  $users
     */
    private function odReport(array $users): void
    {
        $open = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN);

        foreach ([
            ['SOP Rekrutmen Karyawan', 'SOP', $users['admin']],
            ['Kebijakan Kerja Jarak Jauh', 'KEB', $users['odStaff']],
        ] as [$title, $jenis, $pic]) {
            OdDocument::create([
                'title' => $title,
                'jenis' => $jenis,
                'badan_usaha' => 'PT Samudra Nusantara',
                'od_document_status_id' => $open->id,
                'pic_user_id' => $pic->id,
                'submitted_at' => today()->subDays(3),
                'month' => today()->format('Y-m'),
            ]);
        }

        foreach (['Review draf SOP Rekrutmen bersama HC', 'Rapat koordinasi kebijakan kerja jarak jauh'] as $i => $name) {
            OdActivity::create([
                'user_id' => $users['admin']->id,
                'date' => today()->subDay(),
                'name' => $name,
                'result' => $i === 0 ? OdActivity::RESULT_DONE : OdActivity::RESULT_PROGRESS,
                'saved_at' => now()->subDay(),
                'sort' => $i + 1,
            ]);
        }
    }

    /**
     * PDF satu halaman berisi judul dokumen, cukup untuk dibuka di peramban.
     */
    private function pdf(string $title): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $title);
        $stream = "BT /F1 22 Tf 72 720 Td ({$text}) Tj ET\nBT /F1 12 Tf 72 690 Td (Contoh dokumen untuk panduan aplikasi Modul.) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
