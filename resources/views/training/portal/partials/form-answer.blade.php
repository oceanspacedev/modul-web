{{--
    Isian satu pertanyaan/kolom form pelatihan di portal peserta sesuai tipenya (skala, pilihan, teks, foto). Dipakai
    form evaluasi dan form presensi kustom. Variabel: $question (TrainingEvaluationQuestion), $field (nama input,
    answers[id]), $old (isian sebelumnya sebagai teks).
--}}
@if($question->isScale())
    <div class="rating-scale">
        @foreach(\App\Support\TrainingEvaluationForm::scale() as $value)
            <label class="rating-option">
                <input type="radio" name="{{ $field }}" value="{{ $value }}" @required($question->is_required)
                    @checked($old === (string) $value)>
                <span>{{ $value }}</span>
            </label>
        @endforeach
    </div>
    @if(filled($question->low_label) || filled($question->high_label))
        <div class="rating-scale-labels gap-2">
            <span class="min-w-0 text-break">{{ $question->low_label }}</span>
            <span class="min-w-0 text-break">{{ $question->high_label }}</span>
        </div>
    @endif
@elseif($question->type === \App\Models\TrainingEvaluationQuestion::TYPE_CHOICE && $question->hasLongOptionList())
    {{-- Daftar panjang (mis. nama toko) dipilih lewat dropdown supaya form tidak memanjang. --}}
    <select name="{{ $field }}" class="form-control" aria-label="{{ $question->question }}" @required($question->is_required)>
        <option value="">Pilih jawaban...</option>
        @foreach($question->options as $option)
            <option value="{{ $option }}" @selected($old === (string) $option)>{{ $option }}</option>
        @endforeach
    </select>
@elseif($question->type === \App\Models\TrainingEvaluationQuestion::TYPE_CHOICE)
    @foreach($question->options ?? [] as $option)
        <label class="option-label">
            <input type="radio" name="{{ $field }}" value="{{ $option }}" @required($question->is_required)
                @checked($old === (string) $option)>
            <div class="min-w-0 text-break">{{ $option }}</div>
        </label>
    @endforeach
@elseif($question->isPhoto())
    {{-- Foto besar diperkecil dulu di perangkat (shrinkAttendanceProof di portal); batas ukurannya dicek server. --}}
    <x-file-dropzone :name="$field" :id="'answerPhoto'.$question->id" :extensions="\App\Models\TrainingEvaluationQuestion::PHOTO_EXTENSIONS"
        accept="image/png, image/jpeg, image/jpg, image/webp" :max-mb="false" compact types="JPG, PNG, atau WEBP"
        title="Pilih atau ambil foto" data-shrink-photo :required="(bool) $question->is_required" />
@else
    <textarea name="{{ $field }}" class="form-control" rows="3" @required($question->is_required)
        maxlength="{{ \App\Support\TrainingEvaluationForm::TEXT_MAX }}"
        aria-label="{{ $question->question }}" placeholder="Tuliskan jawaban Anda...">{{ $old }}</textarea>
@endif
