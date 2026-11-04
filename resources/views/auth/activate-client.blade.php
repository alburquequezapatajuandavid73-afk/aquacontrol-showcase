<x-guest-layout>
    <div class="space-y-6">
        @if(session('activation_success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-700">✓</div>
                <h1 class="mt-3 text-xl font-black text-slate-900">Cuenta activada</h1>
                <p class="mt-2 text-sm leading-6 text-emerald-800">{{ session('activation_success') }}</p>
            </div>
        @elseif($valido)
            <div>
                <p class="text-xs font-black uppercase tracking-[.2em] text-cyan-600">Activación segura</p>
                <h1 class="mt-2 text-2xl font-black text-slate-900">Crea tu contraseña</h1>
                <p class="mt-2 text-sm leading-6 text-slate-500">
                    Hola, {{ $cliente->nombre }}. Esta contraseña será privada y reemplaza cualquier clave temporal. La planta nunca necesita conocerla.
                </p>
            </div>

            <form method="POST" action="{{ route('cliente.activacion.store') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div>
                    <x-input-label for="password" value="Nueva contraseña" />
                    <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" required autofocus autocomplete="new-password" />
                    <p class="mt-2 text-xs text-slate-500">Mínimo 10 caracteres, con mayúsculas, minúsculas y números.</p>
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="password_confirmation" value="Confirmar contraseña" />
                    <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                </div>

                <x-input-error :messages="$errors->get('token')" />
                <button type="submit" class="flex w-full items-center justify-center rounded-xl bg-cyan-600 px-5 py-3 text-sm font-black text-white shadow-lg shadow-cyan-100 transition hover:bg-cyan-700">
                    Activar mi cuenta
                </button>
            </form>
        @else
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-100 text-xl text-amber-700">!</div>
                <h1 class="mt-3 text-xl font-black text-slate-900">Enlace no disponible</h1>
                <p class="mt-2 text-sm leading-6 text-amber-800">El enlace venció, ya fue utilizado o fue reemplazado. Solicita a la planta un nuevo correo de activación.</p>
            </div>
        @endif
    </div>
</x-guest-layout>
