{{-- LP1: una columna de «Cada uno con lo suyo»: título, captura y lo que hace. --}}
<div class="flex flex-col gap-4 rounded-xl border bg-background p-5">
    <h3 class="text-xl font-semibold">{{ $title }}</h3>
    {{-- Las de celular se ven enteras sobre un fondo; las de escritorio llenan el recuadro desde arriba. --}}
    <div class="aspect-[4/3] overflow-hidden rounded-lg border bg-muted">
        <img src="{{ asset($image) }}" alt="{{ $alt }}" loading="lazy" @class(['h-full w-full', 'object-contain py-3' => $phone ?? false, 'object-cover object-top' => ! ($phone ?? false)])>
    </div>
    <ul class="flex flex-col gap-2 text-sm">
        @foreach ($items as $item)
            <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary"></span><span>{{ $item }}</span></li>
        @endforeach
    </ul>
</div>
