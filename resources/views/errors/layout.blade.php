<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $codigo }} · {{ $titulo }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-800">
    <main class="flex min-h-screen items-center justify-center p-6">
        <section class="w-full max-w-xl rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-xl sm:p-12">
            <p class="text-sm font-black uppercase tracking-[0.3em] text-cyan-700">Error {{ $codigo }}</p>
            <h1 class="mt-4 text-3xl font-black text-slate-950">{{ $titulo }}</h1>
            <p class="mx-auto mt-4 max-w-md text-sm leading-6 text-slate-600">{{ $mensaje }}</p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="{{ url()->previous() }}" class="btn-secondary justify-center">Volver a la página anterior</a>
                <a href="{{ url('/') }}" class="btn-primary justify-center">Ir al inicio</a>
            </div>
        </section>
    </main>
</body>
</html>
