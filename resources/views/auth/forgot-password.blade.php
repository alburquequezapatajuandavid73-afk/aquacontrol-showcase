<x-guest-layout>
    <div class="mb-6">
        <p class="page-kicker">Recuperación segura</p>
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">¿Olvidaste tu contraseña?</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">Ingresa tu correo y, si pertenece a una cuenta, recibirás un enlace válido durante 30 minutos.</p>
    </div>

    <!-- Estado de la sesión -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Correo electrónico -->
        <div>
            <x-input-label for="email" value="Correo electrónico" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="email" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-5 space-y-3">
            <x-primary-button class="w-full justify-center py-3">
                Enviar enlace de recuperación
            </x-primary-button>
            <a href="{{ route('login') }}" class="block text-center text-sm font-semibold text-sky-700 hover:text-sky-900">Volver al inicio de sesión</a>
        </div>
    </form>
</x-guest-layout>
