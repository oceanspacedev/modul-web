<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu pertanyaan/kolom form milik sebuah pelatihan. Kolom form menentukan miliknya: form evaluasi atau form presensi.
 * Keduanya memakai penyusun, penyimpanan, dan validasi yang sama (TrainingEvaluationForm); hanya tipe isiannya yang
 * berbeda.
 */
class TrainingEvaluationQuestion extends Model
{
    /** Skala 1-5 dengan label di kedua ujungnya. */
    public const TYPE_SCALE = 'scale';

    /** Jawaban teks bebas. */
    public const TYPE_TEXT = 'text';

    /** Satu pilihan dari daftar opsi. */
    public const TYPE_CHOICE = 'choice';

    /** Unggah foto (JPG, PNG, WEBP); hanya untuk form presensi. */
    public const TYPE_PHOTO = 'photo';

    public const FORM_EVALUATION = 'evaluation';

    public const FORM_ATTENDANCE = 'attendance';

    /** Tipe jawaban form evaluasi. */
    public const TYPES = [
        self::TYPE_SCALE => 'Skala 1-5',
        self::TYPE_TEXT => 'Jawaban teks',
        self::TYPE_CHOICE => 'Pilihan',
    ];

    /** Tipe isian form presensi. */
    public const ATTENDANCE_TYPES = [
        self::TYPE_PHOTO => 'Foto',
        self::TYPE_TEXT => 'Jawaban teks',
        self::TYPE_CHOICE => 'Pilihan',
    ];

    /** Batas ukuran foto (KB), sama dengan foto bukti presensi lama. */
    public const PHOTO_MAX_KB = 5120;

    public const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** Folder penyimpanan foto presensi, sama dengan foto bukti lama. */
    public const PHOTO_DIRECTORY = 'attendance_proofs';

    /**
     * @return array<string, string>
     */
    public static function typesFor(string $form): array
    {
        return $form === self::FORM_ATTENDANCE ? self::ATTENDANCE_TYPES : self::TYPES;
    }

    /** Batas jumlah opsi sebuah pertanyaan pilihan; cukup untuk daftar panjang seperti nama toko. */
    public const MAX_OPTIONS = 500;

    /** Di atas jumlah ini opsi dianggap daftar panjang: peserta memilih lewat dropdown dan tampilan lain meringkasnya. */
    public const SHORT_LIST_MAX = 10;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function isScale(): bool
    {
        return $this->type === self::TYPE_SCALE;
    }

    public function isPhoto(): bool
    {
        return $this->type === self::TYPE_PHOTO;
    }

    public function isChoice(): bool
    {
        return $this->type === self::TYPE_CHOICE;
    }

    public function hasLongOptionList(): bool
    {
        return count($this->options ?? []) > self::SHORT_LIST_MAX;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::ATTENDANCE_TYPES[$this->type] ?? $this->type;
    }

    public function training()
    {
        return $this->belongsTo(Training::class, 'training_id');
    }
}
