<x-guest-layout>
    <div class="mb-8">
        <p class="page-kicker">Bienvenido</p>
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">Inicia sesión</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">Ingresa tus credenciales para acceder al sistema.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" value="Correo electrónico" />
            <x-text-input id="email" class="block w-full py-3" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="nombre@empresa.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Contraseña" />

            <x-text-input id="password" class="block w-full py-3"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between gap-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500" name="remember">
                <span class="ms-2 text-sm text-slate-600">Recordarme</span>
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm font-semibold text-sky-700 hover:text-sky-900" href="{{ route('password.request') }}">
                    ¿Olvidaste tu contraseña?
                </a>
            @endif
        </div>

        <div>
            <x-primary-button class="w-full py-3">
                Ingresar al sistema
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
