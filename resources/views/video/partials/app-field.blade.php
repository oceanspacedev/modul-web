{{-- Aplikasi HP yang menampilkan video ini di menu Bantuan. $video: null di form tambah. --}}
@php $selectedApp = old('app', $video?->app); @endphp
<div class="form-group mt-3 mb-0">
    <label for="app">Tampilkan di aplikasi</label>
    <select name="app" id="app" class="custom-select @error('app') is-invalid @enderror">
        <option value="">Tidak ditampilkan</option>
        @foreach(App\Models\Video::APPS as $key => $name)
            <option value="{{ $key }}" @selected($selectedApp === $key)>{{ $name }}</option>
        @endforeach
    </select>
    <small class="form-text text-muted">Video muncul di menu Bantuan aplikasi itu, selama tidak memakai pretest atau posttest.</small>
    @error('app')
        <span class="invalid-feedback">{{ $message }}</span>
    @enderror
</div>
