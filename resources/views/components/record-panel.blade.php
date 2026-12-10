@props(['id', 'noun', 'storeUrl', 'updateUrl'])

{{--
    Panel geser untuk menambah dan mengedit data sederhana dari halaman daftarnya, tanpa halaman create/edit
    terpisah. Satu form dipakai untuk keduanya: tombol Tambah mengosongkannya, tombol Edit mengisinya dari data baris
    (lihat "Panel tambah/edit" di public/script.js).

    Pemicu:
      <button data-record-add="#id">Tambah</button>
      <a href="#" data-record-edit="#id" data-record="@{{ json_encode(['id' => 1, 'name' => '...']) }}">Edit</a>
    Kunci di data-record sama dengan atribut name kolom form di slot.

    `updateUrl` memuat __ID__ di tempat id datanya. Bila validasi gagal, halaman daftar dimuat ulang dengan panel
    terbuka di mode yang sama (kolom tersembunyi _record_id) dan isian terakhir (old()).

    Usage:
    <x-record-panel id="areaPanel" noun="Area" :store-url="route('area.store')" :update-url="route('area.update', '__ID__')">
        ...kolom form memakai old('name')...
    </x-record-panel>
--}}
@php
    $editingId = ctype_digit((string) old('_record_id')) ? (int) old('_record_id') : null;
@endphp

<form action="{{ $editingId ? str_replace('__ID__', (string) $editingId, $updateUrl) : $storeUrl }}" method="POST"
    data-record-form data-store-url="{{ $storeUrl }}" data-update-url="{{ $updateUrl }}" data-noun="{{ $noun }}">
    @csrf
    <input type="hidden" name="_method" value="PUT" @disabled(! $editingId)>
    <input type="hidden" name="_record_id" value="{{ $editingId }}">
    <div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true" @if ($errors->any()) data-show-on-load @endif>
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $id }}Label" data-record-title>{{ $editingId ? 'Edit' : 'Tambah' }} {{ $noun }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                </div>
                <div class="modal-body">
                    {{ $slot }}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" data-record-submit>{{ $editingId ? 'Simpan Perubahan' : 'Simpan' }}</button>
                </div>
            </div>
        </div>
    </div>
</form>
