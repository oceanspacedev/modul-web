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
    {{-- Daftar panjang (mis. nama toko): pilihan biasa dalam kotak bergulir yang bisa dicari, supaya form tidak memanjang
         dan peserta cepat menemukan pilihannya. Tanpa JavaScript tetap bisa dipilih dengan menggulir. --}}
    <div class="choice-search" data-choice-search>
        <input type="search" class="form-control choice-search-input" placeholder="Ketik untuk mencari..."
            aria-label="Cari pilihan: {{ $question->question }}" autocomplete="off" data-choice-search-input>
        <div class="choice-search-list" role="radiogroup" aria-label="{{ $question->question }}">
            @foreach($question->options as $option)
                <label class="option-label" data-choice-search-option>
                    <input type="radio" name="{{ $field }}" value="{{ $option }}" @required($question->is_required)
                        @checked($old === (string) $option)>
                    <div class="min-w-0 text-break">{{ $option }}</div>
                </label>
            @endforeach
            <p class="choice-search-empty text-muted small mb-0" data-choice-search-empty hidden>Tidak ada pilihan yang cocok.</p>
        </div>
        {{-- "Dipilih" hanya untuk nilai lama yang memang salah satu pilihan (nilai yang ditolak tidak ikut tampil). --}}
        @php $oldIsOption = filled($old) && in_array($old, array_map('strval', $question->options), true); @endphp
        <p class="choice-search-selected small mb-0" data-choice-search-selected @unless($oldIsOption) hidden @endunless>
            Dipilih: <strong data-choice-search-value>{{ $oldIsOption ? $old : '' }}</strong>
        </p>
    </div>
    @once
        <script>
            // Saring pilihan sesuai kata yang diketik (semua kata harus ada, tanpa peduli huruf besar/kecil).
            (function () {
                function normalize(text) {
                    return (text || '').toLocaleLowerCase('id').replace(/\s+/g, ' ').trim();
                }

                function filter(box, query) {
                    var words = normalize(query).split(' ').filter(Boolean);
                    var shown = 0;
                    box.querySelectorAll('[data-choice-search-option]').forEach(function (option) {
                        var text = normalize(option.textContent);
                        var match = words.every(function (word) { return text.indexOf(word) !== -1; });
                        option.hidden = !match;
                        if (match) shown++;
                    });
                    box.querySelector('[data-choice-search-empty]').hidden = shown > 0;
                }

                document.addEventListener('input', function (event) {
                    if (!event.target.matches('[data-choice-search-input]')) return;
                    filter(event.target.closest('[data-choice-search]'), event.target.value);
                });

                // Enter di kotak cari jangan mengirim form.
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && event.target.matches('[data-choice-search-input]')) event.preventDefault();
                });

                document.addEventListener('change', function (event) {
                    var box = event.target.closest('[data-choice-search]');
                    if (!box || event.target.type !== 'radio') return;
                    box.querySelector('[data-choice-search-value]').textContent = event.target.value;
                    box.querySelector('[data-choice-search-selected]').hidden = false;
                });

                // Pilihan wajib yang belum diisi: kosongkan pencarian supaya browser bisa menunjuk ke daftarnya.
                document.addEventListener('invalid', function (event) {
                    var box = event.target.closest && event.target.closest('[data-choice-search]');
                    if (!box) return;
                    var input = box.querySelector('[data-choice-search-input]');
                    if (input.value) { input.value = ''; filter(box, ''); }
                }, true);
            })();
        </script>
    @endonce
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
