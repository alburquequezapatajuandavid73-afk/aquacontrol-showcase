<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8" x-data="{ nuevo: @js($errors->any()) }">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-sky-700">Plataforma</p>
                    <h1 class="mt-1 text-2xl font-black text-slate-900">Equipo de soporte</h1>
                    <p class="mt-1 text-sm text-slate-500">Personas con acceso a todas las empresas. No aparecen en los usuarios de ninguna empresa. Crear una cuenta exige confirmar tu contraseña y queda auditado.</p>
                </div>
                <button type="button" @click="nuevo = !nuevo" class="btn-primary justify-center">+ Agregar persona</button>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif

            <form x-show="nuevo" x-cloak method="POST" action="{{ route('plataforma.equipo.store') }}" class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
                @csrf
                <label class="block text-xs font-black uppercase text-slate-600">Usuario
                    <input name="usuario" value="{{ old('usuario') }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                </label>
                <label class="block text-xs font-black uppercase text-slate-600">Correo
                    <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                </label>
                <label class="block text-xs font-black uppercase text-slate-600">DNI
                    <input name="dni" value="{{ old('dni') }}" required inputmode="numeric" pattern="\d{8}" maxlength="8" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                </label>
                <div></div>
                <label class="block text-xs font-black uppercase text-slate-600">Contraseña
                    <input type="password" name="password" required autocomplete="new-password" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <span class="mt-1 block text-[11px] font-normal normal-case text-slate-400">Mínimo 10 caracteres con mayúsculas, minúsculas y números.</span>
                </label>
                <label class="block text-xs font-black uppercase text-slate-600">Confirmar contraseña
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                </label>
                <label class="block rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs font-black uppercase text-amber-900 sm:col-span-2">Tu contraseña actual (obligatoria)
                    <input type="password" name="current_password" required autocomplete="current-password" class="mt-1 w-full rounded-xl border-amber-300 bg-white text-sm">
                    <span class="mt-1 block text-[11px] font-normal normal-case text-amber-800">Confirma tu contraseña para autorizar una cuenta con acceso total. La operación queda registrada en la auditoría de plataforma.</span>
                </label>
                <div class="flex justify-end gap-3 sm:col-span-2">
                    <button type="button" @click="nuevo = false" class="btn-secondary justify-center">Cancelar</button>
                    <button class="btn-primary justify-center">Agregar al equipo</button>
                </div>
            </form>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <ul class="divide-y divide-slate-100">
                    @foreach($equipo as $miembro)
                        <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between {{ $miembro->estado ? '' : 'opacity-60' }}">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-sky-100 font-black text-sky-800">{{ mb_strtoupper(mb_substr($miembro->usuario, 0, 1)) }}</span>
                                <div>
                                    <p class="font-black text-slate-900">{{ $miembro->usuario }} @if($miembro->is(auth()->user()))<span class="text-xs font-semibold text-slate-400">(tú)</span>@endif</p>
                                    <p class="text-xs text-slate-500">{{ $miembro->email }} · DNI {{ $miembro->dni }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $miembro->estado ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-100 text-slate-500' }}">{{ $miembro->estado ? 'Activo' : 'Desactivado' }}</span>
                                @unless($miembro->is(auth()->user()))
                                    <form method="POST" action="{{ route('plataforma.equipo.estado', $miembro->id) }}">@csrf @method('PATCH')
                                        <button class="rounded-xl px-3 py-2 text-xs font-black {{ $miembro->estado ? 'text-rose-700 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $miembro->estado ? 'Desactivar' : 'Reactivar' }}</button>
                                    </form>
                                @endunless
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
