<x-app-layout>
    <div class="max-w-5xl mx-auto my-8 px-4 sm:px-6">
        
        <!-- CABECERA -->
        <div class="mb-8 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Perfil y Datos del Emisor</h2>
                <p class="text-xs text-slate-500 font-semibold mt-1">Configuración fiscal e identidad visual para el panel, la aplicación móvil y los comprobantes</p>
            </div>
            <div class="flex items-center gap-3 self-start md:self-auto">
                <a href="{{ route('empresa.sedes.index') }}" class="inline-flex items-center rounded-xl border border-sky-200 bg-sky-50 px-4 py-2 text-xs font-black text-sky-800 transition hover:bg-sky-100">
                    <svg class="mr-2 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21h18M5 21V7l7-4 7 4v14M9 10h1m4 0h1M9 14h1m4 0h1M9 18h1m4 0h1"/></svg>
                    Sucursales y zonas
                </a>
                <a href="{{ route('empresa.medios-cobro.edit') }}" class="inline-flex items-center rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-2 text-xs font-black text-cyan-800 transition hover:bg-cyan-100">
                    <svg class="mr-2 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a5 5 0 00-10 0v2M5 9h14l-1 11H6L5 9z"/></svg>
                    Medios de cobro
                </a>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-100">
                    <span class="w-2 h-2 rounded-full bg-blue-500 mr-2 animate-pulse"></span>
                    Emisor Activo
                </span>
            </div>
        </div>



        <!-- FORMULARIO DE CONFIGURACIÓN -->
        <form action="{{ route('empresa.update') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-[2.5rem] p-6 sm:p-10 border border-slate-100 shadow-xl shadow-slate-200/50 space-y-8">
            @csrf
            @method('PUT')

            <!-- SECCIÓN 1: LOGOTIPO INSTITUCIONAL -->
            <div class="bg-slate-50/80 border border-slate-100 rounded-3xl p-6 transition-all hover:bg-slate-50">
                <div class="flex flex-col sm:flex-row items-center gap-6">
                    <!-- Preview del Logo -->
                    <div class="relative group shrink-0">
                        <div class="w-28 h-28 rounded-2xl bg-white border-2 border-dashed border-slate-200 flex items-center justify-center p-2 shadow-sm overflow-hidden transition-all group-hover:border-blue-400">
                            <img id="logo-preview" 
                                 src="{{ $empresa->logo ? asset('storage/' . $empresa->logo) : '' }}" 
                                 alt="Logo Empresa" 
                                 class="w-full h-full object-contain {{ $empresa->logo ? '' : 'hidden' }}">
                            
                            <div id="logo-placeholder" class="text-center {{ $empresa->logo ? 'hidden' : '' }}">
                                <svg class="w-8 h-8 text-slate-300 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                                <span class="text-[10px] font-bold text-slate-400 block mt-1">Sin Logo</span>
                            </div>
                        </div>
                    </div>

                    <!-- Input y especificaciones -->
                    <div class="flex-1 space-y-2 text-center sm:text-left">
                        <div class="flex items-center justify-center sm:justify-start gap-2">
                            <label class="text-xs font-black text-slate-800 uppercase tracking-wider">Logotipo Institucional</label>
                            @if($empresa->logo)
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-700">Cargado</span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 font-medium">Este logotipo aparecerá impreso en las notas de venta, boletas, facturas en PDF y en la barra principal del sistema.</p>
                        
                        <div class="pt-2">
                            <input type="file" name="logo" id="logo-input" accept="image/png, image/jpeg, image/webp" 
                                   class="block w-full text-xs text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-slate-900 file:text-white hover:file:bg-blue-600 file:transition-all file:cursor-pointer cursor-pointer">
                        </div>
                        <p class="text-[10px] font-semibold text-slate-400">Recomendado: Formato PNG transparente o JPG (Máx. 2MB, dimensión sugerida: 500x500px)</p>
                    </div>
                </div>
            </div>

            <!-- SECCIÓN 2: ICONO DE MARCA -->
            <div class="rounded-3xl border border-cyan-100 bg-cyan-50/50 p-6">
                <div class="flex flex-col items-center gap-6 sm:flex-row">
                    <div class="shrink-0">
                        <div class="flex h-28 w-28 items-center justify-center overflow-hidden rounded-3xl border-2 border-dashed border-cyan-200 bg-white p-2 shadow-sm">
                            <img id="icono-marca-preview"
                                 src="{{ $empresa->icono_marca ? asset('storage/' . $empresa->icono_marca) : '' }}"
                                 alt="Icono de marca"
                                 class="h-full w-full rounded-2xl object-cover {{ $empresa->icono_marca ? '' : 'hidden' }}">
                            <div id="icono-marca-placeholder" class="text-center {{ $empresa->icono_marca ? 'hidden' : '' }}">
                                <svg class="mx-auto h-9 w-9 text-cyan-300" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Z"/></svg>
                                <span class="mt-1 block text-[10px] font-bold text-slate-400">Sin icono</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex-1 space-y-2 text-center sm:text-left">
                        <div class="flex items-center justify-center gap-2 sm:justify-start">
                            <label for="icono-marca-input" class="text-xs font-black uppercase tracking-wider text-slate-800">Icono de marca</label>
                            @if($empresa->icono_marca)
                                <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Activo</span>
                            @endif
                        </div>
                        <p class="text-xs font-medium text-slate-500">Se mostrará en el acceso, menú del sistema y dentro de la app móvil. No reemplaza el icono instalable del teléfono.</p>
                        <input type="file" name="icono_marca" id="icono-marca-input" accept="image/png,image/jpeg,image/webp"
                               class="block w-full cursor-pointer text-xs text-slate-500 file:mr-4 file:cursor-pointer file:rounded-xl file:border-0 file:bg-cyan-700 file:px-4 file:py-2.5 file:text-xs file:font-black file:text-white hover:file:bg-cyan-800">
                        <p class="text-[10px] font-semibold text-slate-400">Imagen cuadrada entre 128×128 y 2048×2048 px. PNG, JPG o WebP; máximo 2 MB.</p>
                        @error('icono_marca')
                            <p class="text-xs font-bold text-rose-600">{{ $message }}</p>
                        @enderror
                        @if($empresa->icono_marca)
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-700">
                                <input type="checkbox" name="eliminar_icono_marca" value="1" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                Eliminar el icono actual
                            </label>
                        @endif
                    </div>
                </div>
            </div>

            <!-- SECCIÓN 3: DATOS LEGALES Y FISCALES -->
            <div>
                <div class="mb-4 pb-2 border-b border-slate-100">
                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest">Información Legal y Contacto</h3>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Razón Social -->
                    <div class="space-y-1.5 md:col-span-2">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Razón Social *</label>
                        <input type="text" name="razon_social" value="{{ old('razon_social', $empresa->razon_social) }}" required 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                               placeholder="Ej. Comercializadora Agua Express S.A.C.">
                    </div>

                    <!-- Nombre Comercial -->
                    <div class="space-y-1.5">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Nombre Comercial</label>
                        <input type="text" name="nombre_comercial" value="{{ old('nombre_comercial', $empresa->nombre_comercial) }}" 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                               placeholder="Ej. Agua Express">
                    </div>

                    <!-- RUC -->
                    <div class="space-y-1.5">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">RUC (11 Dígitos) *</label>
                        <input type="text" name="ruc" value="{{ old('ruc', $empresa->ruc) }}" maxlength="11" required 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all tracking-widest placeholder:tracking-normal placeholder:text-slate-300"
                               placeholder="20XXXXXXXXX">
                    </div>

                    <!-- Dirección -->
                    <div class="space-y-1.5 md:col-span-2">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Dirección Fiscal / Planta Principal *</label>
                        <input type="text" name="direccion" value="{{ old('direccion', $empresa->direccion) }}" required 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                               placeholder="Av. Principal 123, Urb. Industrial">
                    </div>

                    <!-- Teléfono -->
                    <div class="space-y-1.5">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Teléfono de Contacto</label>
                        <input type="text" name="telefono" value="{{ old('telefono', $empresa->telefono) }}" 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                               placeholder="+51 987 654 321">
                    </div>

                    <!-- Correo -->
                    <div class="space-y-1.5">
                        <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Correo Electrónico</label>
                        <input type="email" name="correo" value="{{ old('correo', $empresa->correo) }}" 
                               class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                               placeholder="contacto@empresa.com">
                    </div>
                </div>
            </div>

            <!-- SECCIÓN 4: CONFIGURACIÓN DE CORRELATIVOS Y SERIES -->
            <div>
                <div class="mb-4 pb-2 border-b border-slate-100">
                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest">Series Predeterminadas de Comprobantes</h3>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                    <!-- Serie de la Nota de venta interna -->
                    <div class="space-y-1.5 bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                        <label class="text-[10px] font-black text-slate-500 uppercase tracking-widest block">Serie Nota de venta interna *</label>
                        <input type="text" name="serie_nota_venta" value="{{ old('serie_nota_venta', $empresa->serie_nota_venta) }}" required 
                               class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-extrabold text-slate-800 text-center uppercase focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Serie Boleta -->
                    <div class="space-y-1.5 bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                        <label class="text-[10px] font-black text-slate-500 uppercase tracking-widest block">Serie Boleta *</label>
                        <input type="text" name="serie_boleta" value="{{ old('serie_boleta', $empresa->serie_boleta) }}" required 
                               class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-extrabold text-slate-800 text-center uppercase focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Serie Factura -->
                    <div class="space-y-1.5 bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                        <label class="text-[10px] font-black text-slate-500 uppercase tracking-widest block">Serie Factura *</label>
                        <input type="text" name="serie_factura" value="{{ old('serie_factura', $empresa->serie_factura) }}" required 
                               class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-extrabold text-slate-800 text-center uppercase focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>
            </div>

            <!-- SECCIÓN 5: MENSAJE TICKET -->
            <div class="space-y-1.5">
                <label class="text-[11px] font-black text-slate-600 uppercase tracking-wider ml-1">Mensaje Institucional (Pie del Ticket)</label>
                <textarea name="mensaje_ticket" rows="2" 
                          class="w-full px-4 py-3 bg-slate-50/50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-50 transition-all placeholder:text-slate-300"
                          placeholder="Ej. ¡Gracias por su preferencia! Conservar este ticket para reclamos o cambios.">{{ old('mensaje_ticket', $empresa->mensaje_ticket) }}</textarea>
            </div>

            <!-- BOTÓN GUARDAR -->
            <div class="flex items-center justify-end pt-4 border-t border-slate-100">
                <button type="submit" 
                        class="w-full sm:w-auto px-8 py-4 bg-slate-900 hover:bg-blue-600 text-white font-black text-xs rounded-2xl shadow-xl shadow-slate-900/10 hover:shadow-blue-500/20 active:scale-95 transition-all uppercase tracking-wider flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    Guardar Configuración
                </button>
            </div>
        </form>

    </div>

    <!-- SCRIPT DE PREVISUALIZACIÓN DE IMAGEN -->
    <script>
        document.getElementById('logo-input').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('logo-preview');
            const placeholder = document.getElementById('logo-placeholder');

            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                    placeholder.classList.add('hidden');
                }
                reader.readAsDataURL(file);
            }
        });

        document.getElementById('icono-marca-input').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('icono-marca-preview');
            const placeholder = document.getElementById('icono-marca-placeholder');

            if (file) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    preview.src = event.target.result;
                    preview.classList.remove('hidden');
                    placeholder.classList.add('hidden');
                }
                reader.readAsDataURL(file);
            }
        });
    </script>
</x-app-layout>
