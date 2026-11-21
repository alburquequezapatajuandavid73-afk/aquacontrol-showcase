<x-app-layout>
    <div class="max-w-6xl mx-auto my-8 p-4 space-y-6" x-data="{ openModal: false, editMode: false, pasoCliente: 1, cliente: {}, siguientePasoCliente() { if (this.pasoCliente === 1 && (!this.cliente.documento || !this.cliente.nombre)) { return; } this.pasoCliente = Math.min(3, this.pasoCliente + 1); }, retrocederPasoCliente() { this.pasoCliente = Math.max(1, this.pasoCliente - 1); }, irAPasoCliente(paso) { this.pasoCliente = paso; } }">

        {{-- Header con acciones --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between space-y-4 md:space-y-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Gestión de Clientes</h1>
                <p class="text-gray-500 mt-1">Administra los clientes del sistema</p>
            </div>
            <button @click="openModal = true; editMode = false; cliente = {tipo_cliente: 'Persona', nombre:'', documento:'', telefono:'', email:'', direccion_alias_tipo:'Casa', direccion_alias_personalizado:'', direccion:'', referencia:'', zona_reparto_id:'', zona_sugerida:'', condicion_pago:'Contado', comprobante_predeterminado:'Boleta', observaciones:''}"
                class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-medium rounded-xl shadow-lg shadow-blue-500/30 hover:from-blue-700 hover:to-blue-800 transition-all duration-300 hover:shadow-xl hover:shadow-blue-500/40">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Nuevo Cliente
            </button>
        </div>


        {{-- Filtros y buscador --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100">
            <form x-data="{ search: @js($search ?? '') }" x-ref="clientSearch" action="{{ route('clientes.index') }}" method="GET" class="flex flex-col md:flex-row md:items-center gap-4">
                <div class="flex-1 relative">
                    <svg class="w-5 h-5 text-gray-400 absolute left-4 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    <input type="search"
                        name="search"
                        x-model="search"
                        @input.debounce.400ms="$refs.clientSearch.requestSubmit()"
                        value="{{ $search ?? '' }}"
                        autocomplete="off"
                        placeholder="Buscar cliente por nombre, documento..."
                        class="w-full pl-12 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                </div>

                <select name="tipo" onchange="this.form.submit()"
                    class="px-4 py-3 bg-gray-50 border border-gray-200 text-gray-700 text-sm rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                    <option value="">Todos los tipos</option>
                    <option value="Persona" {{ request('tipo') == 'Persona' ? 'selected' : '' }}>Persona Natural</option>
                    <option value="Empresa" {{ request('tipo') == 'Empresa' ? 'selected' : '' }}>Empresa</option>
                </select>

                <select name="estado" onchange="this.form.submit()"
                    class="px-4 py-3 bg-gray-50 border border-gray-200 text-gray-700 text-sm rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                    <option value="">Todos los estados</option>
                    <option value="1" {{ request('estado') === '1' ? 'selected' : '' }}>Activos</option>
                    <option value="0" {{ request('estado') === '0' ? 'selected' : '' }}>Inactivos</option>
                </select>
            </form>
        </div>

        {{-- Tabla de clientes --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Cliente</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Documento</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Contacto / Dirección</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Condición / Tipo</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Estado</th>
                            <th scope="col" class="px-6 py-4 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($clientes as $item)
                        <tr class="hover:bg-gray-50 transition-colors duration-200">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center space-x-3">
                                    <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-xl flex items-center justify-center shadow-md">
                                        <span class="text-sm font-bold text-white">{{ strtoupper(substr($item->nombre, 0, 1)) }}</span>
                                    </div>
                                    <div>
                                        <p class="text-sm font-semibold text-gray-800">{{ $item->nombre }}</p>
                                        <p class="text-xs text-gray-500">ID Cliente #{{ $item->id }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-700 font-mono">{{ $item->documento }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-600">{{ $item->telefono ?? '—' }}</div>
                                @if($item->direccionPredeterminada)
                                <div class="mt-1 max-w-xs truncate text-xs font-semibold text-slate-500" title="{{ $item->direccionPredeterminada->direccion }}">
                                    {{ $item->direccionPredeterminada->alias }} · {{ $item->direccionPredeterminada->direccion }}
                                </div>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[9px] font-black text-sky-700">{{ $item->direcciones_activas_count }} DIRECCIÓN(ES)</span>
                                    @if($item->direcciones_sin_clasificar_count > 0)
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[9px] font-black text-amber-700">{{ $item->direcciones_sin_clasificar_count }} POR CLASIFICAR</span>
                                    @else
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-black text-emerald-700">COBERTURA LISTA</span>
                                    @endif
                                </div>
                                @else
                                <div class="mt-1 text-xs font-bold text-amber-600">Sin dirección reutilizable</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-xs font-bold text-slate-700">Pago: <span class="text-blue-600">{{ $item->condicion_pago }}</span></div>
                                <span class="inline-flex mt-1 items-center px-2 py-0.5 rounded-full text-[10px] font-medium {{ $item->tipo_cliente === 'Empresa' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700' }}">
                                    {{ $item->tipo_cliente }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $item->estado == 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                                    <span class="w-2 h-2 mr-1.5 rounded-full {{ $item->estado == 1 ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                                    {{ $item->estado == 1 ? 'Activo' : 'Inactivo' }}
                                </span>
                                @if($item->acceso_app_estado === \App\Models\Cliente::ACCESO_PENDIENTE)
                                <div class="mt-1"><span class="inline-flex rounded-full bg-amber-100 px-2 py-1 text-[9px] font-black text-amber-700">APP PENDIENTE</span></div>
                                @elseif($item->acceso_app_estado === \App\Models\Cliente::ACCESO_ACTIVO)
                                <div class="mt-1"><span class="inline-flex rounded-full bg-sky-100 px-2 py-1 text-[9px] font-black text-sky-700">APP ACTIVA</span></div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="{{ route('clientes.show', $item->id) }}" class="p-2 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded-xl transition-all" title="Ver Detalles">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                        </svg>
                                    </a>
                                    <button @click="openModal = true; editMode = true; cliente = {{ Illuminate\Support\Js::from($item) }}; const aliasActual = cliente.direccion_predeterminada?.alias || 'Casa'; cliente.direccion_alias_tipo = ['Casa','Negocio','Trabajo'].includes(aliasActual) ? aliasActual : 'Otro'; cliente.direccion_alias_personalizado = cliente.direccion_alias_tipo === 'Otro' ? aliasActual : ''; cliente.zona_sugerida = cliente.zona_reparto_id ? '' : (cliente.sector || '')" class="p-2 text-gray-500 hover:text-amber-600 hover:bg-amber-50 rounded-xl transition-all" title="Editar">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </button>
                                    <form method="POST" action="{{ route('clientes.destroy', $item->id) }}" onsubmit="return confirm('¿Estás seguro de modificar el estado operativo de este cliente?');" class="inline-block">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-2 text-gray-500 {{ $item->estado ? 'hover:text-red-600 hover:bg-red-50' : 'hover:text-emerald-600 hover:bg-emerald-50' }} rounded-xl transition-all" title="{{ $item->estado ? 'Deshabilitar' : 'Habilitar' }}">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <div class="flex flex-col items-center">
                                    <svg class="w-16 h-16 text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zM6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                    </svg>
                                    <h3 class="text-lg font-semibold text-gray-700 mb-2">No hay clientes registrados</h3>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(method_exists($clientes, 'links'))
            <div class="px-6 py-4 border-t border-gray-100">
                {{ $clientes->links() }}
            </div>
            @endif
        </div>

        {{-- MODAL CELESTE REESTILIZADO (CREAR / EDITAR) --}}
        <div class="fixed inset-0 z-50 overflow-y-auto" x-show="openModal" x-cloak style="display: none;">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity backdrop-blur-md bg-slate-900/30" @click="openModal = false"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>

                <div class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full border border-cyan-100/70"
                    x-show="openModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

                    <div class="bg-gradient-to-r from-blue-600 via-cyan-500 to-teal-400 px-6 py-5 flex items-center justify-between shadow-md">
                        <div class="flex items-center space-x-3">
                            <svg class="w-6 h-6 text-white animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9s2.015-9 4.5-9m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582M21 12a8.954 8.954 0 01-1.286 4.512m-14.714 0A8.954 8.954 0 013 12c0-.362.021-.72.063-1.072m17.874 0A8.001 8.001 0 0012 4.5c-4.418 0-8 3.582-8 8a8.001 8.001 0 0014.286 4.512"></path>
                            </svg>
                            <h3 class="text-xl font-black text-white tracking-wide" x-text="editMode ? 'Editar Ficha Técnica del Cliente' : 'Dar de Alta Nuevo Cliente'"></h3>
                        </div>
                        <button @click="openModal = false" class="p-1.5 rounded-xl bg-white/25 text-white hover:bg-white/40 transition-all">
                            <svg class="w-5 h-5 stroke-[3]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>

                    <form :action="editMode ? `/clientes/${cliente.id}` : '{{ route('clientes.store') }}'" method="POST" class="p-6 space-y-5 bg-gradient-to-b from-white to-cyan-50/20">
                        @csrf
                        <template x-if="editMode">
                            <input type="hidden" name="_method" value="PUT">
                        </template>

                        {{-- Indicador de pasos del asistente --}}
                        <div>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                @foreach([['1', 'Identidad', 'Datos de identidad y tipo de cliente.'], ['2', 'Despacho', 'Logística de reparto y cobertura.'], ['3', 'Administración', 'Cobros, comprobante y disponibilidad.']] as [$numero, $titulo, $ayuda])
                                <button type="button" @click="irAPasoCliente({{ $loop->iteration }})"
                                    class="rounded-xl border px-3 py-2 text-left transition"
                                    :class="pasoCliente === {{ $loop->iteration }} ? 'border-cyan-500 bg-cyan-50 ring-2 ring-cyan-100' : 'border-cyan-100 bg-cyan-50/40 opacity-65'">
                                    <span class="block text-[9px] font-black uppercase tracking-widest" :class="pasoCliente >= {{ $loop->iteration }} ? 'text-blue-600' : 'text-slate-400'">Paso {{ $numero }}</span>
                                    <span class="mt-0.5 block text-xs font-bold text-slate-700">{{ $titulo }}</span>
                                    <span class="block text-[10px] font-semibold text-slate-400">{{ $ayuda }}</span>
                                </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIÓN 1: DATOS DE IDENTIDAD --}}
                        <div x-show="pasoCliente === 1" x-cloak class="bg-blue-50/50 p-4 rounded-2xl border border-blue-100/40 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2"><span class="text-xs font-black text-blue-800 uppercase tracking-widest">1. Identidad Base</span></div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Segmentación *</label>
                                <select name="tipo_cliente" x-model="cliente.tipo_cliente" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-semibold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                                    <option value="Persona">Persona Natural (DNI)</option>
                                    <option value="Empresa">Persona Jurídica (RUC)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1" x-text="cliente.tipo_cliente === 'Persona' ? 'Número de DNI *' : 'Número de RUC *'"></label>
                                <input type="text" name="documento" x-model="cliente.documento" :maxlength="cliente.tipo_cliente === 'Empresa' ? 11 : 8" x-on:input="$el.value = $el.value.replace(/[^0-9]/g, '')" :placeholder="cliente.tipo_cliente === 'Persona' ? '8 dígitos' : '11 dígitos'" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-mono focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm" required>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-600 mb-1" x-text="cliente.tipo_cliente === 'Persona' ? 'Nombres y Apellidos *' : 'Razón Social *'"></label>
                                <input type="text" name="nombre" x-model="cliente.nombre" required class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-bold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                            </div>
                        </div>

                        {{-- SECCIÓN 2: LOGÍSTICA DE REPARTO --}}
                        <div x-show="pasoCliente === 2" x-cloak class="bg-cyan-50/30 p-4 rounded-2xl border border-cyan-100/40 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2"><span class="text-xs font-black text-cyan-800 uppercase tracking-widest">2. Despacho y logística de reparto</span></div>

                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Alias de dirección *</label>
                                <select x-model="cliente.direccion_alias_tipo" required class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-semibold text-slate-700">
                                    <option value="Casa">Casa</option>
                                    <option value="Negocio">Negocio</option>
                                    <option value="Trabajo">Trabajo</option>
                                    <option value="Otro">Otro</option>
                                </select>
                                <input type="hidden" name="direccion_alias" :value="cliente.direccion_alias_tipo === 'Otro' ? cliente.direccion_alias_personalizado : cliente.direccion_alias_tipo">
                                <input x-cloak x-show="cliente.direccion_alias_tipo === 'Otro'" x-model="cliente.direccion_alias_personalizado" :required="cliente.direccion_alias_tipo === 'Otro'" maxlength="50" placeholder="Ej. Sucursal Centro" class="mt-2 w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-semibold text-slate-700">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Zona de reparto</label>
                                <select name="zona_reparto_id" x-model="cliente.zona_reparto_id" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-semibold text-slate-700">
                                    <option value="">No encuentro mi zona</option>@foreach($sedes as $sede)<optgroup label="{{ $sede->nombre }}">@foreach($sede->zonas as $zona)<option value="{{ $zona->id }}">{{ $zona->nombre }} · {{ $zona->distrito }}{{ $zona->sector ? ' / '.$zona->sector : '' }}</option>@endforeach</optgroup>@endforeach
                                </select>
                                <p class="mt-1 text-[10px] text-slate-500">La sede, distrito y sector se completan desde la zona.</p>
                                <input x-cloak x-show="!cliente.zona_reparto_id" name="zona_sugerida" x-model="cliente.zona_sugerida" :required="!cliente.zona_reparto_id && cliente.direccion" maxlength="150" placeholder="Describe tu zona, sector o urbanización" class="mt-2 w-full px-4 py-2.5 bg-amber-50 border border-amber-200 rounded-xl text-sm text-slate-700">
                                <p x-cloak x-show="!cliente.zona_reparto_id" class="mt-1 text-[10px] font-semibold text-amber-700">Se guardará pendiente de clasificación y no podrá usarse para reparto hasta que administración la revise.</p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-600 mb-1">Dirección Completa de Entrega</label>
                                <input type="text" name="direccion" x-model="cliente.direccion" placeholder="Ej: Av. Los Incas 450 - Oficina 302" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-medium focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-600 mb-1">Referencia de Ubicación</label>
                                <input type="text" name="referencia" x-model="cliente.referencia" placeholder="Ej: Frente al parque zonal, puerta reja negra" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-medium focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Teléfono Logística</label>
                                <input type="text" name="telefono" x-model="cliente.telefono" maxlength="9" @input="cliente.telefono = $event.target.value.replace(/[^0-9]/g, '')" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-bold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm" placeholder="987654321">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Correo Electrónico</label>
                                <input type="email" name="email" x-model="cliente.email" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-semibold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm" placeholder="correo@empresa.com">
                            </div>
                        </div>

                        {{-- SECCIÓN 3: ADMINISTRACIÓN Y COBRANZAS --}}
                        <div x-show="pasoCliente === 3" x-cloak class="bg-teal-50/30 p-4 rounded-2xl border border-teal-100/40 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2"><span class="text-xs font-black text-teal-800 uppercase tracking-widest">3. Administración y Finanzas</span></div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Condición de Pago *</label>
                                <select name="condicion_pago" x-model="cliente.condicion_pago" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-bold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                                    <option value="Contado">Contado</option>
                                    <option value="Semanal">Semanal</option>
                                    <option value="Mensual">Mensual</option>
                                    <option value="Credito">Crédito</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Comprobante Predeterminado *</label>
                                <select name="comprobante_predeterminado" x-model="cliente.comprobante_predeterminado" class="w-full px-4 py-2.5 bg-white border border-blue-100 rounded-xl text-sm font-bold focus:outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                                    <option value="Boleta">Boleta</option>
                                    <option value="Factura">Factura</option>
                                </select>
                            </div>
                        </div>

                        {{-- Estado (Solo visible al editar) --}}
                        <template x-if="editMode">
                            <div>
                                <label class="block text-xs font-black text-blue-700 uppercase tracking-widest mb-2">Disponibilidad Logística</label>
                                <select name="estado" x-model="cliente.estado" class="w-full px-4 py-3 bg-white border border-blue-100 rounded-xl text-sm font-bold focus:outline-none focus:border-cyan-400 focus:ring-4 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm">
                                    <option value="1">Habilitado para Despachos e Inventario</option>
                                    <option value="0">Deshabilitado / Cuenta Bloqueada</option>
                                </select>
                            </div>
                        </template>

                        {{-- Observaciones --}}
                        <div>
                            <label class="block text-xs font-black text-blue-700 uppercase tracking-widest mb-2">Observaciones Especiales e Instrucciones Internas</label>
                            <textarea name="observaciones" x-model="cliente.observaciones" rows="2" placeholder="Ej: Dejar los bidones en la oficina del supervisor..." class="w-full px-4 py-3 bg-white border border-blue-100 rounded-xl text-sm font-medium focus:outline-none focus:border-cyan-400 focus:ring-4 focus:ring-cyan-100 transition-all text-slate-700 shadow-sm"></textarea>
                        </div>

                        {{-- Acciones del Formulario --}}
                        <div class="pt-4 border-t border-blue-50 flex flex-col gap-3 sm:flex-row sm:justify-end">
                            <button type="button" @click="openModal = false" class="px-5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-sm rounded-xl transition-all sm:order-1">
                                Cerrar Ventana
                            </button>
                            <button type="button" x-show="pasoCliente > 1" @click="retrocederPasoCliente()" class="px-5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-sm rounded-xl transition-all sm:order-2">
                                Volver
                            </button>
                            <button type="button" x-show="pasoCliente < 3" @click="siguientePasoCliente()" class="px-5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-sm rounded-xl transition-all sm:order-3">
                                Continuar
                            </button>
                            <button type="submit" x-show="pasoCliente === 3" x-text="editMode ? 'Procesar Cambios' : 'Dar de Alta Cliente'" class="px-5 py-3 bg-gradient-to-r from-blue-600 to-cyan-500 hover:from-blue-700 hover:to-cyan-600 text-white font-black text-sm rounded-xl shadow-lg shadow-blue-100 transition-all sm:order-4">
                                Procesar Cambios
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>