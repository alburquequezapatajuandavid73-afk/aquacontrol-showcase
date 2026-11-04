<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <a href="{{ route('apariencia.edit') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800">← Volver a apariencia</a>
                <p class="mt-3 text-xs font-black uppercase tracking-[0.2em] text-sky-700">Sucursal</p>
                <h1 class="mt-1 text-2xl font-black text-slate-900">Apariencia de {{ $sede->nombre }}</h1>
                <p class="mt-1 text-sm text-slate-500">Marca "Heredar" en lo que deba seguir el formato de la empresa.</p>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('apariencia.sucursal.update', $sede) }}" class="space-y-6">
                @csrf @method('PUT')
                @include('apariencia._campos', ['capa' => $capa, 'heredado' => $heredado, 'origen' => 'la empresa'])
                <div class="flex justify-end gap-3">
                    <a href="{{ route('apariencia.edit') }}" class="btn-secondary justify-center">Cancelar</a>
                    <button class="btn-primary justify-center">Guardar apariencia de la sucursal</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
