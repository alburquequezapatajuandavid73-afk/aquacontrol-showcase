{{--
    Campos de una capa de apariencia con vista previa en vivo.
    $capa: lo que esta capa personaliza · $heredado: lo que recibe de la capa superior
    $origen: nombre de la capa superior ("la plataforma", "la empresa", "el sistema")
--}}
@php
    $colores = [
        'color_primario' => ['Color principal', 'Botones, enlaces y títulos de sección.'],
        'color_acento' => ['Color de acento', 'Ícono de la marca e indicadores del menú.'],
        'color_menu' => ['Color del menú', 'Barra lateral y cabeceras oscuras.'],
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

<div class="space-y-6" x-data="aparienciaFormulario(@js($estadoInicial))">
    {{-- Vista previa: refleja los valores efectivos (propios o heredados) antes de guardar. --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="mb-3 px-2 text-xs font-black uppercase tracking-wider text-slate-500">Vista previa</p>
        <div class="flex min-h-44 overflow-hidden border border-slate-200" :style="`border-radius:${radio(16)};font-family:${fuente()}`">
            <div class="w-32 shrink-0 space-y-3 p-4 sm:w-44" :style="`background:${efectivo('color_menu')}`">
                <div class="flex items-center gap-2">
                    <span class="block h-8 w-8 shrink-0" :style="`background:${efectivo('color_acento')};border-radius:${radio(8)}`"></span>
                    <span class="hidden text-xs font-bold text-white sm:block">Mi planta</span>
                </div>
                <span class="block h-2 w-20 rounded-full bg-white/30"></span>
                <span class="block h-2 w-16 rounded-full bg-white/20"></span>
                <span class="flex items-center gap-2"><span class="block h-2 w-14 rounded-full bg-white/40"></span><span class="block h-1.5 w-1.5 rounded-full" :style="`background:${efectivo('color_acento')}`"></span></span>
                <span class="block h-2 w-12 rounded-full bg-white/20"></span>
            </div>
            <div class="flex-1 space-y-3 p-5" :style="oscuro() ? 'background:#0b1220;color:#e2e8f0' : 'background:#f8fafc;color:#0f172a'">
                <p class="text-[11px] font-black uppercase tracking-widest" :style="`color:${efectivo('color_primario')}`">Ventas</p>
                <p class="text-base font-black">Nueva operación</p>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-36 flex-1 space-y-1 p-3 text-xs" :style="(oscuro() ? 'background:#131c2e;' : 'background:#fff;border:1px solid #e2e8f0;') + `border-radius:${radio(12)}`">
                        <p class="font-bold">Bidón 20 L</p>
                        <p class="opacity-60">2 unidades · S/ 20.00</p>
                    </div>
                    <span class="inline-block px-4 py-2 text-xs font-bold text-white" :style="`background:${efectivo('color_primario')};border-radius:${radio(10)}`">Registrar venta</span>
                </div>
            </div>
        </div>
    </section>

    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="text-sm font-black uppercase tracking-wider text-slate-700">Colores</h3>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            @foreach($colores as $clave => [$etiqueta, $ayuda])
                <div class="space-y-3 rounded-2xl border p-4" :class="heredar.{{ $clave }} ? 'border-dashed border-slate-300 bg-slate-50' : 'border-slate-200'">
                    <div>
                        <p class="text-sm font-bold text-slate-800">{{ $etiqueta }}</p>
                        <p class="text-xs text-slate-500">{{ $ayuda }}</p>
                    </div>
                    <div class="flex items-center gap-2" :class="heredar.{{ $clave }} && 'opacity-50'">
                        <input type="color" name="apariencia[{{ $clave }}]" x-model="valores.{{ $clave }}" :disabled="heredar.{{ $clave }}"
                            class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 p-1 disabled:cursor-not-allowed" aria-label="{{ $etiqueta }}">
                        <input type="text" x-model="valores.{{ $clave }}" :disabled="heredar.{{ $clave }}" maxlength="7" spellcheck="false"
                            class="w-full min-w-0 rounded-lg border-slate-300 font-mono text-sm uppercase" aria-label="{{ $etiqueta }} en hexadecimal">
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600">
                        <input type="hidden" name="heredar[{{ $clave }}]" value="0">
                        <input type="checkbox" name="heredar[{{ $clave }}]" value="1" x-model="heredar.{{ $clave }}"
                            @change="if (heredar.{{ $clave }}) valores.{{ $clave }} = heredado.{{ $clave }}" class="rounded border-slate-300">
                        <span>Heredar de {{ $origen }}</span>
                        <span class="ml-auto h-4 w-4 rounded border border-slate-300" :style="`background:${heredado.{{ $clave }}}`" title="Valor heredado"></span>
                    </label>
                </div>
            @endforeach
        </div>
    </section>

    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="text-sm font-black uppercase tracking-wider text-slate-700">Estilo</h3>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            <label class="block text-xs font-black uppercase text-slate-600">Modo
                <select name="apariencia[modo]" x-model="valores.modo" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ \App\Services\AparienciaService::MODOS[$heredado['modo']] }})</option>
                    @foreach(\App\Services\AparienciaService::MODOS as $valor => $nombre)<option value="{{ $valor }}">{{ $nombre }}</option>@endforeach
                </select>
            </label>
            <label class="block text-xs font-black uppercase text-slate-600">Tipografía
                <select name="apariencia[tipografia]" x-model="valores.tipografia" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ $heredado['tipografia'] === 'Sistema' ? 'del dispositivo' : $heredado['tipografia'] }})</option>
                    @foreach(\App\Services\AparienciaService::TIPOGRAFIAS as $fuente)<option value="{{ $fuente }}">{{ $fuente === 'Sistema' ? 'Fuente del dispositivo' : $fuente }}</option>@endforeach
                </select>
            </label>
            <label class="block text-xs font-black uppercase text-slate-600">Bordes
                <select name="apariencia[bordes]" x-model="valores.bordes" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    <option value="">Heredar ({{ \App\Services\AparienciaService::BORDES[$heredado['bordes']] }})</option>
                    @foreach(\App\Services\AparienciaService::BORDES as $valor => $nombre)<option value="{{ $valor }}">{{ $nombre }}</option>@endforeach
                </select>
            </label>
        </div>
    </section>
</div>

@once
    <script>
        function aparienciaFormulario(estado) {
            const hex = /^#[0-9a-fA-F]{6}$/;
            return {
                ...estado,
                efectivo(clave) {
                    if (clave in this.heredar) {
                        return this.heredar[clave] || ! hex.test(this.valores[clave] || '') ? this.heredado[clave] : this.valores[clave];
                    }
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
