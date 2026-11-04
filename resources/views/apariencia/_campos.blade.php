{{--
    Campos de una capa de apariencia con vista previa en vivo.
    $capa: lo que esta capa personaliza · $heredado: lo que recibe de la capa superior
    $origen: nombre de la capa superior ("la plataforma", "la empresa", "el sistema")
--}}
@php
    $colores = [
        'color_primario' => ['Color principal', 'Botones, enlaces, títulos de sección y elementos activos.'],
        'color_acento' => ['Color de acento', 'Ícono de la marca, indicadores y detalles del menú.'],
        'color_menu' => ['Color del menú', 'Fondo de la barra lateral y de las cabeceras oscuras.'],
    ];
    $estadoInicial = [
        'valores' => collect(array_keys(\App\Services\AparienciaService::PREDETERMINADA))
            ->mapWithKeys(fn ($clave) => [$clave => old("apariencia.$clave", $capa[$clave] ?? (str_starts_with($clave, 'color_') ? $heredado[$clave] : ''))])
            ->all(),
        'heredar' => collect(array_keys($colores))
            ->mapWithKeys(fn ($clave) => [$clave => (bool) old("heredar.$clave", ! array_key_exists($clave, $capa))])
            ->all(),
        'heredado' => $heredado,
    ];
@endphp

<div class="grid gap-6 lg:grid-cols-[1fr_340px]" x-data="aparienciaFormulario(@js($estadoInicial))">
    <div class="space-y-6">
        <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Colores</h2>
            @foreach($colores as $clave => [$etiqueta, $ayuda])
                <div class="flex flex-col gap-3 border-b border-slate-100 pb-4 last:border-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-bold text-slate-800">{{ $etiqueta }}</p>
                        <p class="text-xs text-slate-500">{{ $ayuda }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <input type="hidden" name="heredar[{{ $clave }}]" value="0">
                            <input type="checkbox" name="heredar[{{ $clave }}]" value="1" x-model="heredar.{{ $clave }}" class="rounded border-slate-300">
                            Heredar de {{ $origen }}
                        </label>
                        <input type="color" name="apariencia[{{ $clave }}]" x-model="valores.{{ $clave }}" :disabled="heredar.{{ $clave }}"
                            class="h-10 w-14 cursor-pointer rounded-lg border border-slate-300 p-1 disabled:cursor-not-allowed disabled:opacity-40" aria-label="{{ $etiqueta }}">
                        <code class="w-16 text-xs font-bold text-slate-500" x-text="efectivo('{{ $clave }}')"></code>
                    </div>
                </div>
            @endforeach
        </section>

        <section class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-3">
            <label class="block text-xs font-black uppercase text-slate-600">Modo
                <select name="apariencia[modo]" x-model="valores.modo" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ \App\Services\AparienciaService::MODOS[$heredado['modo']] }})</option>
                    @foreach(\App\Services\AparienciaService::MODOS as $valor => $nombre)<option value="{{ $valor }}">{{ $nombre }}</option>@endforeach
                </select>
            </label>
            <label class="block text-xs font-black uppercase text-slate-600">Tipografía
                <select name="apariencia[tipografia]" x-model="valores.tipografia" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ $heredado['tipografia'] }})</option>
                    @foreach(\App\Services\AparienciaService::TIPOGRAFIAS as $fuente)<option value="{{ $fuente }}">{{ $fuente === 'Sistema' ? 'Fuente del dispositivo' : $fuente }}</option>@endforeach
                </select>
            </label>
            <label class="block text-xs font-black uppercase text-slate-600">Bordes
                <select name="apariencia[bordes]" x-model="valores.bordes" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ \App\Services\AparienciaService::BORDES[$heredado['bordes']] }})</option>
                    @foreach(\App\Services\AparienciaService::BORDES as $valor => $nombre)<option value="{{ $valor }}">{{ $nombre }}</option>@endforeach
                </select>
            </label>
        </section>
    </div>

    {{-- Vista previa: refleja los valores efectivos (propios o heredados) sin guardar. --}}
    <aside class="h-fit space-y-2 lg:sticky lg:top-24">
        <p class="text-xs font-black uppercase tracking-wider text-slate-500">Vista previa</p>
        <div class="flex overflow-hidden border border-slate-200 shadow-sm" :style="`border-radius:${radio(16)};font-family:${fuente()}`">
            <div class="w-24 space-y-2 p-3" :style="`background:${efectivo('color_menu')}`">
                <span class="block h-7 w-7" :style="`background:${efectivo('color_acento')};border-radius:${radio(8)}`"></span>
                <span class="block h-2 w-14 rounded-full bg-white/30"></span>
                <span class="block h-2 w-10 rounded-full bg-white/20"></span>
                <span class="block h-2 w-12 rounded-full" :style="`background:${efectivo('color_acento')}`"></span>
            </div>
            <div class="flex-1 space-y-3 p-4" :style="oscuro() ? 'background:#0b1220;color:#e2e8f0' : 'background:#f8fafc;color:#0f172a'">
                <p class="text-[10px] font-black uppercase tracking-widest" :style="`color:${efectivo('color_primario')}`">Ventas</p>
                <p class="text-sm font-black">Nueva operación</p>
                <div class="space-y-1 p-3 text-[11px]" :style="(oscuro() ? 'background:#131c2e;' : 'background:#fff;') + `border-radius:${radio(12)}`">
                    <p class="font-bold">Bidón 20 L</p>
                    <p class="opacity-60">2 unidades · S/ 20.00</p>
                </div>
                <span class="inline-block px-3 py-1.5 text-[11px] font-bold text-white" :style="`background:${efectivo('color_primario')};border-radius:${radio(10)}`">Registrar venta</span>
            </div>
        </div>
    </aside>
</div>

@once
    <script>
        function aparienciaFormulario(estado) {
            return {
                ...estado,
                efectivo(clave) {
                    if (clave in this.heredar && this.heredar[clave]) return this.heredado[clave];
                    return this.valores[clave] || this.heredado[clave];
                },
                oscuro() {
                    const modo = this.efectivo('modo');
                    return modo === 'oscuro' || (modo === 'sistema' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                },
                fuente() {
                    const fuente = this.efectivo('tipografia');
                    return fuente === 'Sistema' ? 'system-ui, sans-serif' : `'${fuente}', system-ui, sans-serif`;
                },
                radio(base) {
                    return { redondeado: base, suave: Math.round(base / 2.5), recto: 2 }[this.efectivo('bordes')] + 'px';
                },
            };
        }
    </script>
@endonce
