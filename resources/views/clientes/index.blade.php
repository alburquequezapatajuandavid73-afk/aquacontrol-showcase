<x-app-layout>
    @php
        $aliasOld = old('direccion_alias');
        $aliasConocidoOld = in_array($aliasOld, ['Casa', 'Negocio', 'Trabajo'], true);
        $clienteNuevo = [
            'tipo_cliente' => old('tipo_cliente') ?? 'Persona',
            'nombre' => old('nombre') ?? '',
            'documento' => old('documento') ?? '',
            'telefono' => old('telefono') ?? '',
            'telefono_whatsapp' => old('telefono_whatsapp') ?? '',
            'whatsapp_mismo_telefono' => ! old('telefono_whatsapp'),
            'email' => old('email') ?? '',
            'direccion_alias_tipo' => $aliasOld ? ($aliasConocidoOld ? $aliasOld : 'Otro') : 'Casa',
            'direccion_alias_personalizado' => ($aliasOld && ! $aliasConocidoOld) ? $aliasOld : '',
            'direccion' => old('direccion') ?? '',
            'referencia' => old('referencia') ?? '',
            'zona_reparto_id' => old('zona_reparto_id') ?? '',
            'zona_sugerida' => old('zona_sugerida') ?? '',
            'condicion_pago' => old('condicion_pago') ?? 'Contado',
            'comprobante_predeterminado' => old('comprobante_predeterminado') ?? 'Boleta',
            'observaciones' => old('observaciones') ?? '',
            'estado' => true,
        ];
        $openModal = filled($erroresCliente);
        $pasoInicial = 1;
        if ($openModal) {
            $errorPaso2 = array_intersect_key($erroresCliente, array_flip(['telefono', 'telefono_whatsapp', 'email', 'direccion', 'referencia', 'direccion_alias', 'zona_reparto_id', 'zona_sugerida']));
            $errorPaso3 = array_intersect_key($erroresCliente, array_flip(['condicion_pago', 'comprobante_predeterminado', 'estado', 'observaciones']));
            $errorPaso1 = array_intersect_key($erroresCliente, array_flip(['tipo_cliente', 'nombre', 'documento']));
            $pasoInicial = $errorPaso1 ? 1 : ($errorPaso2 ? 2 : ($errorPaso3 ? 3 : 1));
        }
    @endphp

    <div class="max-w-6xl mx-auto my-8 p-4 space-y-6" x-data='{
        openModal: {{ $openModal ? 'true' : 'false' }},
        editMode: false,
        pasoCliente: {{ $pasoInicial }},
        cliente: {{ json_encode($clienteNuevo, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) }},
        clienteVacio: {
            tipo_cliente: "Persona",
            nombre: "",
            documento: "",
            telefono: "",
            telefono_whatsapp: "",
            whatsapp_mismo_telefono: true,
            email: "",
            direccion_alias_tipo: "Casa",
            direccion_alias_personalizado: "",
            direccion: "",
            referencia: "",
            zona_reparto_id: "",
            zona_sugerida: "",
            condicion_pago: "Contado",
            comprobante_predeterminado: "Boleta",
            observaciones: "",
            estado: "1"
        },
        erroresCliente: {{ json_encode((object) $erroresCliente, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) }},
        esperandoGuardado: false,
        camposPaso: {
            1: ["tipo_cliente", "nombre", "documento"],
            2: ["telefono", "telefono_whatsapp", "email", "direccion", "referencia", "direccion_alias", "zona_reparto_id", "zona_sugerida"],
            3: ["condicion_pago", "comprobante_predeterminado", "estado", "observaciones"]
        },
        texto(valor) {
            return valor === null || valor === undefined ? "" : String(valor).trim();
        },
        limpiarErroresDePaso(paso) {
            (this.camposPaso[paso] || []).forEach((campo) => { delete this.erroresCliente[campo]; });
        },
        reiniciarErrores() { this.erroresCliente = {}; },
        erroresDelPaso(paso) {
            const c = this.cliente;
            const errores = {};

            if (paso === 1) {
                if (!this.texto(c.tipo_cliente)) {
                    errores.tipo_cliente = "Selecciona la segmentación del cliente.";
                }
                const documento = this.texto(c.documento);
                const digitos = c.tipo_cliente === "Empresa" ? 11 : 8;
                if (!documento) {
                    errores.documento = "El campo documento es obligatorio.";
                } else if (!/^\d+$/.test(documento) || documento.length !== digitos) {
                    errores.documento = "El documento debe tener exactamente " + digitos + " dígitos.";
                }
                const nombre = this.texto(c.nombre);
                if (!nombre) {
                    errores.nombre = "El campo nombre es obligatorio.";
                } else if (nombre.length > 255) {
                    errores.nombre = "El nombre no debe superar los 255 caracteres.";
                }
            }

            if (paso === 2) {
                const telefono = this.texto(c.telefono);
                if (telefono && !/^\d{9}$/.test(telefono)) {
                    errores.telefono = "El teléfono debe contener exactamente 9 dígitos.";
                }
                const telefonoWhatsapp = this.texto(c.telefono_whatsapp);
                if (!c.whatsapp_mismo_telefono && telefonoWhatsapp && !/^\d{9}$/.test(telefonoWhatsapp)) {
                    errores.telefono_whatsapp = "El número de WhatsApp debe contener exactamente 9 dígitos.";
                }
                const email = this.texto(c.email);
                if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    errores.email = "Ingresa un correo electrónico válido.";
                }
                const direccion = this.texto(c.direccion);
                if (direccion && c.direccion_alias_tipo === "Otro" && !this.texto(c.direccion_alias_personalizado)) {
                    errores.direccion_alias = "Indica el alias de la dirección.";
                }
                if (direccion && !this.texto(c.zona_reparto_id) && !this.texto(c.zona_sugerida)) {
                    errores.zona_sugerida = "Describe tu zona o selecciona una zona de reparto.";
                }
            }

            if (paso === 3) {
                if (!["Contado", "Semanal", "Mensual", "Credito"].includes(c.condicion_pago)) {
                    errores.condicion_pago = "Selecciona una condición de pago válida.";
                }
                if (!["Boleta", "Factura"].includes(c.comprobante_predeterminado)) {
                    errores.comprobante_predeterminado = "Selecciona el comprobante predeterminado.";
                }
            }

            return errores;
        },
        aplicarErroresDePaso(paso) {
            this.limpiarErroresDePaso(paso);
            const errores = this.erroresDelPaso(paso);
            Object.assign(this.erroresCliente, errores);
            return Object.keys(errores).length === 0;
        },
        validarPasoCliente(paso) {
            return this.aplicarErroresDePaso(paso);
        },
        pasoValidoCliente(paso) {
            return Object.keys(this.erroresDelPaso(paso)).length === 0;
        },
        validarClienteCompleto() {
            const porPaso = {
                1: this.erroresDelPaso(1),
                2: this.erroresDelPaso(2),
                3: this.erroresDelPaso(3)
            };
            this.erroresCliente = {};
            Object.values(porPaso).forEach((errores) => Object.assign(this.erroresCliente, errores));
            const primerPasoConError = [1, 2, 3].find((paso) => Object.keys(porPaso[paso]).length > 0);
            if (primerPasoConError) {
                this.pasoCliente = primerPasoConError;
                return false;
            }
            return true;
        },
        pasoDesbloqueadoCliente(paso) { return this.pasoCliente >= paso; },
        siguientePasoCliente() {
            if (!this.aplicarErroresDePaso(this.pasoCliente)) {
                return;
            }
            this.pasoCliente = Math.min(3, this.pasoCliente + 1);
        },
        retrocederPasoCliente() { this.pasoCliente = Math.max(1, this.pasoCliente - 1); },
        irAPasoCliente(paso) {
            if (paso <= this.pasoCliente) {
                this.pasoCliente = paso;
            }
        },
        cerrarModalCliente() {
            this.openModal = false;
            this.pasoCliente = 1;
            this.esperandoGuardado = false;
            this.reiniciarErrores();
        },
        abrirModalNuevo() {
            this.cliente = { ...this.clienteVacio };
            this.editMode = false;
            this.pasoCliente = 1;
            this.esperandoGuardado = false;
            this.reiniciarErrores();
            this.openModal = true;
        },
        abrirModalEdicion(datos) {
            const direccion = datos.direccion_predeterminada || {};
            const aliasActual = direccion.alias || datos.direccion_alias || "Casa";
            const aliasConocido = ["Casa", "Negocio", "Trabajo"].includes(aliasActual);

            this.cliente = {
                ...datos,
                tipo_cliente: datos.tipo_cliente || "Persona",
                nombre: datos.nombre || "",
                documento: datos.documento === null || datos.documento === undefined ? "" : String(datos.documento),
                telefono: datos.telefono || "",
                telefono_whatsapp: datos.telefono_whatsapp || "",
                whatsapp_mismo_telefono: !datos.telefono_whatsapp,
                email: datos.email || "",
                direccion: datos.direccion || direccion.direccion || "",
                referencia: datos.referencia || direccion.referencia || "",
                zona_reparto_id: datos.zona_reparto_id || direccion.zona_reparto_id || "",
                zona_sugerida: (datos.zona_reparto_id || direccion.zona_reparto_id) ? "" : (direccion.sector || datos.sector || ""),
                direccion_alias_tipo: aliasConocido ? aliasActual : "Otro",
                direccion_alias_personalizado: aliasConocido ? "" : aliasActual,
                condicion_pago: datos.condicion_pago || "Contado",
                comprobante_predeterminado: datos.comprobante_predeterminado || "Boleta",
                observaciones: datos.observaciones || "",
                estado: datos.estado ? "1" : "0"
            };
            this.editMode = true;
            this.pasoCliente = 1;
            this.esperandoGuardado = false;
            this.reiniciarErrores();
            this.openModal = true;
        }
    }'>

        {{-- Header con acciones --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between space-y-4 md:space-y-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Gestión de Clientes</h1>
                <p class="text-gray-500 mt-1">Administra los clientes del sistema</p>
            </div>
            <button @click="abrirModalNuevo()"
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
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Contacto / Direcci�n</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Condici�n / Tipo</th>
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
                                <div class="text-sm text-gray-600">{{ $item->telefono ?? '�' }}</div>
                                @if($item->telefono_whatsapp && $item->telefono_whatsapp !== $item->telefono)
                                <div class="text-xs font-semibold text-emerald-600">WhatsApp: {{ $item->telefono_whatsapp }}</div>
                                @endif
                                @if($item->direccionPredeterminada)
                                <div class="mt-1 max-w-xs truncate text-xs font-semibold text-slate-500" title="{{ $item->direccionPredeterminada->direccion }}">
                                    {{ $item->direccionPredeterminada->alias }} / {{ $item->direccionPredeterminada->direccion }}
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
                                <div class="mt-1 text-xs font-bold text-amber-600">Sin direcciÓn reutilizable</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-xs font-bold text-slate-700">Pago: <span class="text-blue-600">{{ $item->condicion_pago }}</span></div>
                                <span class="inline-flex mt-1 items-center px-2 py-0.5 rounded-full text-[10px] font-medium {{ $item->tipo_cliente === 'Empresa' ? 'bg-cyan-100 text-cyan-700' : 'bg-purple-100 text-purple-700' }}">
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
                                    <button @click="abrirModalEdicion({{ Illuminate\Support\Js::from($item) }})" class="p-2 text-gray-500 hover:text-amber-600 hover:bg-amber-50 rounded-xl transition-all" title="Editar">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </button>
                                    <form method="POST" action="{{ route('clientes.destroy', $item->id) }}" onsubmit="return confirm('�Est�s seguro de modificar el estado operativo de este cliente?');" class="inline-block">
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
        @include('clientes.partials.modal-cliente')

    </div>
</x-app-layout>

