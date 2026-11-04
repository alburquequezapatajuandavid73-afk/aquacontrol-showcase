@php($esAlta = ! $empresa->exists)
<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <a href="{{ route('plataforma.empresas.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800">← Volver a empresas</a>
                <p class="mt-3 text-xs font-black uppercase tracking-[0.2em] text-indigo-600">Plataforma</p>
                <h1 class="mt-1 text-2xl font-black text-slate-900">{{ $esAlta ? 'Nueva empresa' : 'Editar '.$empresa->razon_social }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $esAlta
                        ? 'Se creará con su sucursal principal y el catálogo técnico base (categorías de insumo, presentaciones de envase y fondo de envases en planta).'
                        : 'Datos fiscales y código de acceso de la empresa. Sus sucursales, usuarios y operación se gestionan entrando a la empresa.' }}
                </p>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
                    <p class="font-black">Revisa la información indicada:</p>
                    <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ $esAlta ? route('plataforma.empresas.store') : route('plataforma.empresas.update', $empresa) }}"
                class="space-y-6" x-data="{ crearAdministrador: @js((bool) old('crear_administrador', $esAlta)) }">
                @csrf
                @unless($esAlta) @method('PUT') @endunless

                <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Datos de la empresa</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-xs font-black uppercase text-slate-600">Razón social
                            <input name="razon_social" value="{{ old('razon_social', $empresa->razon_social) }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600">Nombre comercial
                            <input name="nombre_comercial" value="{{ old('nombre_comercial', $empresa->nombre_comercial) }}" maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600">RUC
                            <input name="ruc" value="{{ old('ruc', $empresa->ruc) }}" required inputmode="numeric" pattern="\d{11}" maxlength="11" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600">Código de acceso
                            <input name="codigo" value="{{ old('codigo', $empresa->codigo) }}" required maxlength="40" placeholder="agua-del-norte" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            <span class="mt-1 block text-[11px] font-normal normal-case text-slate-400">Identifica a la empresa en la app móvil (cabecera X-Empresa). Solo letras, números y guiones.</span>
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600 sm:col-span-2">Dirección fiscal
                            <input name="direccion" value="{{ old('direccion', $empresa->direccion) }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600">Teléfono
                            <input name="telefono" value="{{ old('telefono', $empresa->telefono) }}" maxlength="30" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="block text-xs font-black uppercase text-slate-600">Correo
                            <input type="email" name="correo" value="{{ old('correo', $empresa->correo) }}" maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                    </div>
                </section>

                @if($esAlta)
                    <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div>
                            <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Sucursal principal</h2>
                            <p class="text-xs text-slate-500">Punto de despacho y caja inicial. Luego se pueden agregar más sucursales desde Reparto › Sedes.</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="block text-xs font-black uppercase text-slate-600">Código
                                <input name="sucursal[codigo]" value="{{ old('sucursal.codigo', 'PRINCIPAL') }}" required maxlength="30" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">Nombre
                                <input name="sucursal[nombre]" value="{{ old('sucursal.nombre', 'Sede principal') }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">Dirección de despacho
                                <input name="sucursal[direccion]" value="{{ old('sucursal.direccion') }}" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">Distrito
                                <input name="sucursal[distrito]" value="{{ old('sucursal.distrito') }}" required maxlength="100" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                        </div>
                    </section>

                    <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <label class="flex items-start gap-3">
                            <input type="hidden" name="crear_administrador" value="0">
                            <input type="checkbox" name="crear_administrador" value="1" x-model="crearAdministrador" class="mt-1 rounded border-slate-300 text-indigo-600">
                            <span>
                                <span class="block text-sm font-black uppercase tracking-wider text-slate-700">Crear administrador de la empresa</span>
                                <span class="block text-xs text-slate-500">Tendrá todos los módulos de su empresa, excepto la gestión de roles, que es de la plataforma.</span>
                            </span>
                        </label>
                        <div x-show="crearAdministrador" x-cloak class="grid gap-4 sm:grid-cols-2">
                            <label class="block text-xs font-black uppercase text-slate-600">Usuario
                                <input name="administrador[usuario]" value="{{ old('administrador.usuario') }}" :required="crearAdministrador" maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">Correo
                                <input type="email" name="administrador[email]" value="{{ old('administrador.email') }}" :required="crearAdministrador" maxlength="255" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">DNI
                                <input name="administrador[dni]" value="{{ old('administrador.dni') }}" :required="crearAdministrador" inputmode="numeric" pattern="\d{8}" maxlength="8" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                            <div></div>
                            <label class="block text-xs font-black uppercase text-slate-600">Contraseña
                                <input type="password" name="administrador[password]" :required="crearAdministrador" autocomplete="new-password" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                                <span class="mt-1 block text-[11px] font-normal normal-case text-slate-400">Mínimo 10 caracteres con mayúsculas, minúsculas y números.</span>
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">Confirmar contraseña
                                <input type="password" name="administrador[password_confirmation]" :required="crearAdministrador" autocomplete="new-password" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                            </label>
                        </div>
                    </section>
                @endif

                <div class="flex justify-end gap-3">
                    <a href="{{ route('plataforma.empresas.index') }}" class="btn-secondary justify-center">Cancelar</a>
                    <button class="btn-primary justify-center">{{ $esAlta ? 'Crear empresa' : 'Guardar cambios' }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
