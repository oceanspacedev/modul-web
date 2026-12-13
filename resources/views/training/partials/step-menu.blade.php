{{--
    Menu "⋯" di ujung baris Kontrol Sesi: pengaturan yang jarang dipakai (mis. Tidak Dipakai, Wajibkan Foto, Kelola
    pertanyaan), supaya barisnya hanya memuat status dan tombol utamanya.
    $label: nama langkah untuk pembaca layar. $menu: list item, masing-masing
    ['label', 'url'] (tautan), ['label', 'url', 'post' => true, 'confirm' (opsional), 'class' (opsional)] (form POST),
    atau ['header' => 'Judul kelompok'].
--}}
@if(! empty($menu))
    <div class="dropdown">
        <button type="button" class="btn btn-default btn-sm training-step-more" data-toggle="dropdown" data-boundary="window" aria-haspopup="true" aria-expanded="false"
            aria-label="Pengaturan lain {{ $label }}" title="Pengaturan lain">
            <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
        </button>
        <div class="dropdown-menu dropdown-menu-right">
            @foreach($menu as $item)
                @if(isset($item['header']))
                    <h6 class="dropdown-header">{{ $item['header'] }}</h6>
                @elseif($item['post'] ?? false)
                    <form action="{{ $item['url'] }}" method="POST" class="m-0" @isset($item['confirm']) data-confirm="{{ $item['confirm'] }}" @endisset>
                        @csrf
                        <button type="submit" class="dropdown-item {{ $item['class'] ?? '' }}">{{ $item['label'] }}</button>
                    </form>
                @else
                    <a href="{{ $item['url'] }}" class="dropdown-item">{{ $item['label'] }}</a>
                @endif
            @endforeach
        </div>
    </div>
@endif
