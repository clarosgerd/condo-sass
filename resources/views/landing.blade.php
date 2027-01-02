@php
    $description = 'Cobranza de expensas con QR, portería en el celular, reservas, avisos y votaciones: la administración de tus condominios en un solo lugar.';
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>{{ $name }} · Administración de condominios</title>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ url('/') }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $name }}">
        <meta property="og:title" content="{{ $name }} · Administración de condominios">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:url" content="{{ url('/') }}">
        <meta property="og:image" content="{{ asset('landing/og.jpg') }}">
        <meta property="og:locale" content="es_BO">
        <meta name="twitter:card" content="summary_large_image">

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="theme-color" content="{{ \App\Http\Controllers\PwaController::THEME_COLOR }}">

        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        {{-- Arriba --}}
        <header class="sticky top-0 z-10 border-b bg-background/90 backdrop-blur">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <a href="{{ url('/') }}" class="flex items-center gap-2 font-semibold">
                    @include('landing.logo')
                    {{ $name }}
                </a>
                <nav class="flex items-center gap-1 text-sm sm:gap-2">
                    <a href="#funciones" class="hidden rounded-md px-3 py-2 text-muted-foreground hover:text-foreground md:inline">Funciones</a>
                    @if ($plans !== [])
                        <a href="#precios" class="hidden rounded-md px-3 py-2 text-muted-foreground hover:text-foreground md:inline">Precios</a>
                    @endif
                    @if ($signedIn)
                        <a href="{{ route('dashboard') }}" class="rounded-md bg-primary px-3 py-2 font-medium text-primary-foreground hover:bg-primary/90">Entrar al panel</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-md px-3 py-2 font-medium hover:bg-accent">Ingresar</a>
                        <a href="{{ route('signup.create') }}" class="hidden rounded-md bg-primary px-3 py-2 font-medium text-primary-foreground hover:bg-primary/90 sm:inline">Registrá tu administradora</a>
                    @endif
                </nav>
            </div>
        </header>

        <main>
            {{-- Hero --}}
            <section class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-14 sm:px-6 md:py-20 lg:grid-cols-2">
                <div class="flex flex-col gap-6">
                    <p class="text-sm font-medium text-primary">Para administradoras de condominios</p>
                    <h1 class="text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
                        Las expensas cobradas, la portería al día y los residentes informados.
                    </h1>
                    <p class="text-lg text-pretty text-muted-foreground">
                        {{ $name }} junta en un solo lugar la cobranza con QR, la portería en el celular, las reservas, los avisos y las votaciones. Cada vecino ve lo suyo desde su teléfono.
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('signup.create') }}" class="rounded-md bg-primary px-5 py-3 font-medium text-primary-foreground hover:bg-primary/90">Registrá tu administradora</a>
                        @if ($demo)
                            <a href="#demo" class="rounded-md border px-5 py-3 font-medium hover:bg-accent">Probá la demo</a>
                        @else
                            <a href="#funciones" class="rounded-md border px-5 py-3 font-medium hover:bg-accent">Ver qué hace</a>
                        @endif
                    </div>
                </div>
                <img src="{{ asset('landing/panel.jpg') }}" alt="El panel de la administración con la cobranza del mes, los ingresos de hoy y lo pendiente" width="1400" height="900" class="w-full rounded-xl border shadow-lg" fetchpriority="high">
            </section>

            {{-- Para quién --}}
            <section id="funciones" class="scroll-mt-16 border-t bg-muted/40">
                <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                    <h2 class="text-3xl font-semibold tracking-tight">Cada uno con lo suyo</h2>
                    <p class="mt-2 max-w-2xl text-muted-foreground">La administración, los residentes y la guardia entran con su cuenta y ven solo lo que les toca.</p>

                    <div class="mt-10 grid gap-8 lg:grid-cols-3">
                        @include('landing.audience', [
                            'title' => 'Administración',
                            'image' => 'landing/cobranza.jpg',
                            'alt' => 'La cobranza del mes con los cargos y los abonos de cada vivienda',
                            'items' => [
                                'Expensas, cuotas extraordinarias y estado de deudas de cada vivienda.',
                                'Cobro por QR con tu propia cuenta: el pago se concilia solo.',
                                'Recordatorio de deuda por WhatsApp con un toque.',
                                'Egresos, presupuesto del año, cajas, fondos y conciliación con el extracto.',
                                'Reportes para el directorio y rendición de cuentas.',
                            ],
                        ])
                        @include('landing.audience', [
                            'title' => 'Residentes',
                            'image' => 'landing/residente.jpg',
                            'phone' => true,
                            'alt' => 'La pantalla del residente en el celular',
                            'items' => [
                                'Pagan las expensas con QR y ven sus recibos.',
                                'Invitan visitas con un QR que mandan por WhatsApp.',
                                'Reservan las áreas comunes, con pago y garantía si corresponde.',
                                'Reciben avisos, votan y se suman a las reuniones.',
                                'Avisan algo roto y siguen el pedido hasta que se resuelve.',
                            ],
                        ])
                        @include('landing.audience', [
                            'title' => 'Portería',
                            'image' => 'landing/porteria.jpg',
                            'phone' => true,
                            'alt' => 'El registro de un ingreso en portería desde el celular',
                            'items' => [
                                'Registran cada ingreso en el celular, en lugar del cuaderno.',
                                'Siguen registrando sin conexión: se sincroniza al volver.',
                                'Leen el QR de la invitación y el residente recibe el aviso.',
                                'Rondas con puntos QR y horario.',
                                'Alarmas de los residentes al instante.',
                            ],
                        ])
                    </div>
                </div>
            </section>

            {{-- Más --}}
            <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 class="text-3xl font-semibold tracking-tight">Y además</h2>
                <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ([
                        ['Una app en el celular', 'Se instala desde el navegador, sin tiendas, y manda avisos al teléfono.'],
                        ['Varios condominios', 'Una administradora lleva todos sus condominios, cada uno con su equipo y sus roles.'],
                        ['Luz, agua y gas', 'Lecturas de medidores y facturas de servicios que se leen solas con IA (plan Profesional).'],
                        ['Ayuda en cada pantalla', 'Guías para la administración, los residentes y la guardia, con el botón Ayuda.'],
                    ] as [$title, $text])
                        <div class="rounded-xl border p-5">
                            <h3 class="font-semibold">{{ $title }}</h3>
                            <p class="mt-2 text-sm text-muted-foreground">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- LP2: Probá la demo --}}
            @if ($demo)
                <section id="demo" class="scroll-mt-16 border-t">
                    <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                        <h2 class="text-3xl font-semibold tracking-tight">Probá la demo</h2>
                        <p class="mt-2 max-w-2xl text-muted-foreground">Entrá sin registrarte a un condominio de ejemplo, con cobranza, portería y reservas cargadas. Elegí cómo querés verlo. Lo que cargues se borra cada noche.</p>
                        <div class="mt-8 grid gap-4 sm:grid-cols-3">
                            @foreach ([
                                'admin' => ['Como administración', 'La cobranza, los egresos, los reportes y todo el condominio.'],
                                'propietario' => ['Como residente', 'Los pagos con QR, las visitas, las reservas y los avisos.'],
                                'guardia' => ['Como portería', 'El registro de ingresos en el celular y las alarmas.'],
                            ] as $role => [$title, $text])
                                <form method="POST" action="{{ route('demo.login', $role) }}" class="flex flex-col rounded-xl border p-5">
                                    @csrf
                                    <h3 class="font-semibold">{{ $title }}</h3>
                                    <p class="mt-2 flex-1 text-sm text-muted-foreground">{{ $text }}</p>
                                    <button type="submit" class="mt-4 rounded-md bg-primary px-4 py-2 font-medium text-primary-foreground hover:bg-primary/90">Entrar</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            {{-- Cómo empezar --}}
            <section class="border-t bg-muted/40">
                <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                    <h2 class="text-3xl font-semibold tracking-tight">Cómo empezar</h2>
                    <ol class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ([
                            ['Registrate', 'Cargá los datos de tu administradora y verificá tu correo.'],
                            ['Pagá el primer mes', 'Por QR o con una transferencia. Cuando lo revisamos, te damos el alta.'],
                            ['Creá el condominio', 'Cargá las viviendas, a mano o desde una planilla, y armá la cobranza.'],
                            ['Invitá a la gente', 'Tu equipo, los residentes y la guardia reciben su invitación por correo.'],
                        ] as $i => [$title, $text])
                            <li class="rounded-xl border bg-background p-5">
                                <span class="flex size-8 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">{{ $i + 1 }}</span>
                                <h3 class="mt-3 font-semibold">{{ $title }}</h3>
                                <p class="mt-2 text-sm text-muted-foreground">{{ $text }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- Precios --}}
            @if ($plans !== [])
                <section id="precios" class="mx-auto scroll-mt-16 max-w-6xl px-4 py-16 sm:px-6">
                    <h2 class="text-3xl font-semibold tracking-tight">Precios</h2>
                    <p class="mt-2 max-w-2xl text-muted-foreground">Una suscripción mensual según la cantidad de viviendas, más un porcentaje de lo que cobrás por el sistema. Las cuotas extraordinarias no cuentan.</p>
                    <div @class(['mt-8 grid gap-6', 'md:grid-cols-2' => count($plans) === 2, 'md:grid-cols-3' => count($plans) >= 3])>
                        @foreach ($plans as $plan)
                            <div class="flex flex-col rounded-xl border p-6">
                                <h3 class="text-lg font-semibold">{{ $plan['name'] }}</h3>
                                <p class="text-sm text-muted-foreground">{{ $plan['range'] }}</p>
                                <p class="mt-4 text-3xl font-semibold">{{ $plan['price'] }}<span class="text-base font-normal text-muted-foreground"> al mes</span></p>
                                <ul class="mt-4 flex flex-col gap-2 text-sm">
                                    <li>+ {{ $plan['usage'] }} de lo recaudado en el mes</li>
                                    @if ($plan['unitPrice'] !== null)
                                        <li>+ {{ $plan['unitPrice'] }} por vivienda</li>
                                    @endif
                                    @foreach ($plan['features'] as $feature)
                                        <li>{{ $feature }}</li>
                                    @endforeach
                                </ul>
                                <a href="{{ route('signup.create') }}" class="mt-6 rounded-md border px-4 py-2 text-center font-medium hover:bg-accent">Empezar</a>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Contacto --}}
            <section id="contacto" class="scroll-mt-16 border-t bg-muted/40">
                <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                    <h2 class="text-3xl font-semibold tracking-tight">Hablemos</h2>
                    <p class="mt-2 max-w-2xl text-muted-foreground">¿Querés ver si {{ $name }} sirve para tu condominio? Escribinos y te lo mostramos.</p>
                    @if ($supportEmail !== '')
                        <a href="mailto:{{ $supportEmail }}" class="mt-6 inline-block rounded-md bg-primary px-5 py-3 font-medium text-primary-foreground hover:bg-primary/90">{{ $supportEmail }}</a>
                    @endif
                </div>
            </section>
        </main>

        <footer class="border-t">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <span class="flex items-center gap-2">@include('landing.logo') {{ $name }} · {{ now()->year }}</span>
                <span class="flex gap-4">
                    <a href="{{ route('login') }}" class="hover:text-foreground">Ingresar</a>
                    <a href="{{ route('signup.create') }}" class="hover:text-foreground">Registrá tu administradora</a>
                </span>
            </div>
        </footer>
    </body>
</html>
