<?php

namespace App\Http\Requests;

use App\Models\MeetingAccount;
use App\Models\Training;
use App\Support\Meetings\MeetingProviders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreTrainingRequest extends FormRequest
{
    /**
     * Authorization is handled by TrainingPolicy on the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'trainer_id' => ['required', 'integer', 'exists:users,id'],
            'description' => ['nullable', 'string'],
            'training_date' => ['required', 'date'],
            'start_time' => ['required'],
            'end_time' => ['required'],
            'meeting_link' => ['nullable', 'url:http,https', 'max:2048'],
            'meeting_platform' => ['nullable', Rule::in(array_keys(MeetingProviders::all()))],
            'meeting_monitoring_enabled' => ['nullable', 'boolean'],
            'meeting_account_id' => ['nullable', 'integer', 'min:1'],
            // Peserta boleh dipilih manual, diimpor dari Excel, atau keduanya; minimal salah satu.
            'participants' => ['required_without:participant_file', 'array', 'min:1'],
            'participants.*' => ['integer', 'exists:users,id'],
            'participant_file' => ['nullable', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['integer', 'exists:documents,id'],
            'send_wa_now' => ['nullable', 'boolean'],
            'quiz_mode' => ['nullable', 'in:formal,game'],
            ...Training::quizRuleValidation(),
            'has_evaluation' => ['nullable', 'boolean'],
            'has_attendance' => ['nullable', 'boolean'],
            'is_attendance_active' => ['nullable', 'boolean'],
            'require_attendance_proof' => ['nullable', 'boolean'],
            ...Training::attendanceRuleValidation(),
        ];
    }

    /**
     * Nama kolom di pesan validasi, sama dengan label di form.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'trainer_id' => 'pemateri',
            'description' => 'deskripsi',
            'training_date' => 'tanggal',
            'start_time' => 'jam mulai',
            'end_time' => 'jam selesai',
            'meeting_link' => 'tautan meeting',
            'meeting_platform' => 'platform pelatihan',
            'meeting_account_id' => 'akun meeting',
            'participants' => 'peserta',
            'participant_file' => 'file peserta',
            'documents' => 'dokumen materi',
            'documents.*' => 'dokumen materi',
            'status' => 'status',
            ...Training::attendanceRuleAttributes(),
        ];
    }

    /**
     * Columns written to the trainings table.
     *
     * @return array<string, mixed>
     */
    public function trainingData(?Training $training = null): array
    {
        $meeting = $this->meetingData($training);

        return [
            ...$this->safe()->only(['title', 'trainer_id', 'description', 'training_date', 'start_time', 'end_time']),
            ...$meeting,
            ...$this->attendanceData($meeting, $training),
        ];
    }

    /**
     * Cara presensi (form di portal atau catatan meeting); kosong bila form tidak mengirim
     * pilihan itu atau pelatihannya tidak memakai presensi. Presensi dari catatan meeting hanya bisa dipilih bila
     * monitoring meetingnya aktif atau rapatnya sudah terekam (lihat Training::meetingAttendanceAvailable()), karena
     * tanpa itu tidak ada catatan untuk dijadikan presensi.
     *
     * @param  array<string, mixed>  $meeting  hasil meetingData()
     * @return array<string, mixed>
     */
    private function attendanceData(array $meeting, ?Training $training): array
    {
        $usesAttendance = $this->has('has_attendance') ? $this->boolean('has_attendance') : ($training?->has_attendance ?? true);
        if (! $this->has('attendance_source') || ! $usesAttendance) {
            return [];
        }

        $source = $this->validated('attendance_source');
        // Pelatihan yang presensinya sudah dari meeting, atau sudah punya rapat yang terekam, tetap boleh walau
        // monitoringnya kini mati: catatan lamanya masih bisa dijadikan presensi.
        $hasRecords = $training !== null && filled($meeting['meeting_link'])
            && ($training->attendance_source === Training::ATTENDANCE_FROM_MEETING || $training->hasMeetingRecords());
        if ($source === Training::ATTENDANCE_FROM_MEETING && ! $meeting['meeting_monitoring_enabled'] && ! $hasRecords) {
            throw ValidationException::withMessages([
                'attendance_source' => 'Presensi dari kehadiran di meeting memerlukan monitoring yang aktif. Aktifkan monitoring dan pilih akun penyelenggaranya, atau pilih presensi di portal.',
            ]);
        }

        return [
            'attendance_source' => $source,
        ];
    }

    /**
     * Keep existing callers that only send meeting_link compatible with older training records.
     *
     * @return array<string, mixed>
     */
    private function meetingData(?Training $training): array
    {
        $input = $this->safe()->only(['meeting_platform', 'meeting_link', 'meeting_monitoring_enabled', 'meeting_account_id']);
        $link = array_key_exists('meeting_link', $input) ? $input['meeting_link'] : $training?->meeting_link;
        $explicitPlatform = array_key_exists('meeting_platform', $input);
        $platform = $explicitPlatform
            ? $input['meeting_platform']
            : ($link === $training?->meeting_link ? $training?->meeting_platform : null);

        if ($explicitPlatform && $platform === null) {
            $link = null;
        }

        $inferredPlatform = MeetingProviders::fromLink($link)?->key();
        if ($platform !== null && $inferredPlatform === null) {
            throw ValidationException::withMessages(['meeting_link' => 'Isi tautan untuk platform meeting ini.']);
        }
        if ($explicitPlatform && $platform !== null && $platform !== 'other' && $platform !== $inferredPlatform) {
            throw ValidationException::withMessages(['meeting_link' => 'Tautan tidak sesuai dengan platform meeting yang dipilih.']);
        }

        // Pemantauan dan akun penyelenggara hanya berlaku pada platform yang integrasinya tersedia.
        $provider = MeetingProviders::find($platform ?? $inferredPlatform);
        $enabled = false;
        $accountId = null;
        if ($provider?->hasIntegration()) {
            $enabled = (bool) (array_key_exists('meeting_monitoring_enabled', $input)
                ? $input['meeting_monitoring_enabled']
                : $training?->meeting_monitoring_enabled);
            $accountId = array_key_exists('meeting_account_id', $input) ? $input['meeting_account_id'] : $training?->meeting_account_id;
            $accountId = $accountId === null ? null : (int) $accountId;
            if ($enabled && $provider->meetingCode($link) === null) {
                throw ValidationException::withMessages(['meeting_link' => "Monitoring memerlukan tautan gabung {$provider->label()} yang memuat kode rapat."]);
            }
            if ($enabled && $accountId === null) {
                throw ValidationException::withMessages(['meeting_account_id' => "Pilih akun {$provider->label()} penyelenggara untuk mengaktifkan monitoring."]);
            }
            if ($accountId !== null) {
                $this->ensureAccountIsAvailable($training, $accountId, $provider->key(), $link, $enabled);
            }
        }

        return [
            'meeting_platform' => $platform,
            'meeting_link' => $link,
            'meeting_monitoring_enabled' => $enabled,
            'meeting_account_id' => $accountId,
        ];
    }

    private function ensureAccountIsAvailable(?Training $training, int $accountId, string $provider, string $link, bool $enabled): void
    {
        $account = MeetingAccount::query()->lockForUpdate()->find($accountId, ['id', 'user_id', 'provider']);
        $retainingLinkedAccount = $training?->meeting_account_id === $accountId
            && $training->meeting_link === $link
            && (! $enabled || $training->meeting_monitoring_enabled);

        if ($account === null
            || $account->provider !== $provider
            || ($account->user_id !== $this->user()->getKey() && ! $retainingLinkedAccount)) {
            throw ValidationException::withMessages(['meeting_account_id' => 'Pilih akun milik Anda yang sesuai dengan platform meeting ini.']);
        }
    }

    /**
     * Kolom aturan kuis dari blok Aturan Kuis (quiz[...]); kosong bila form tidak mengirimnya.
     *
     * @return array<string, mixed>
     */
    public function quizRules(): array
    {
        $quiz = $this->validated('quiz');

        return is_array($quiz) ? Training::quizRulesFromInput($quiz) : [];
    }

    /**
     * @return array<int, int>
     */
    public function participantIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('participants') ?? [])));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'participants.required_without' => 'Pilih minimal satu peserta atau impor peserta dari file Excel.',
        ];
    }
}
