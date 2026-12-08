{{-- Pilihan kategori untuk nomor pengelola. $prefix membedakan id checkbox antar modal, $selected = id kategori terpilih. --}}
<label class="d-block">Kategori</label>
<div class="row">
    @foreach ($allCategories as $option)
        <div class="col-6">
            <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="{{ $prefix }}-category-{{ $option->id }}" name="category_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, $selected, true))>
                <label class="custom-control-label font-weight-normal" for="{{ $prefix }}-category-{{ $option->id }}">
                    {{ $option->code }}@unless ($option->is_active) <span class="text-muted">(nonaktif)</span>@endunless
                </label>
            </div>
        </div>
    @endforeach
</div>
<small class="form-text text-muted">Nomor ini hanya dikabari pengajuan kategori yang dicentang. Tanpa centang = semua kategori.</small>
