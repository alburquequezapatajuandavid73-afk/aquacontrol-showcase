<x-app-layout>
    <section class="mx-auto mb-5 max-w-6xl px-4">
        <div class="flex flex-col gap-3 rounded-2xl border p-4 sm:flex-row sm:items-center sm:justify-between {{ $cajaAbierta ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
            <div>
                <p class="text-[10px] font-black uppercase tracking-[.18em] {{ $cajaAbierta ? 'text-emerald-700' : 'text-amber-700' }}">Contexto del punto de venta</p>
                @if($sedeOperativa)
                    <p class="mt-1 font-black text-slate-900">Sede {{ $sedeOperativa->nombre }} · {{ $cajaAbierta ? 'Caja abierta · Turno '.ucfirst($cajaAbierta->turno) : 'Caja cerrada' }}</p>
                    <p class="mt-1 text-xs font-semibold text-slate-600">@if($cajaAbierta)Abierta por {{ $cajaAbierta->usuario?->usuario ?? 'usuario no disponible' }} · Operación actual: {{ auth()->user()->usuario }}@elseAbre la caja compartida de esta sede antes de procesar un recojo en planta.@endif</p>
                @else
                    <p class="mt-1 font-black text-amber-900">Tu cuenta no tiene una sede operativa activa.</p>
                @endif
            </div>
            @if(!$cajaAbierta)<span class="status-pill status-warning shrink-0">Reparto disponible</span>@else<span class="status-pill status-success shrink-0">Lista para vender</span>@endif
        </div>
    </section>
    {{-- Estilo para x-cloak --}}
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>

    <div class="max-w-6xl mx-auto my-8 p-4"
        x-data="{
            {{-- 1. Límite de volumen extraído de la tarifa activa --}}
            limiteVolumen: Number('{{ $tarifaActiva->limite_unidades ?? 11 }}'),
            
            {{-- 2. Estado del Formulario --}}
            cajaDisponible: @js((bool) $cajaAbierta),
            canalDespacho: @js($cajaAbierta ? 'planta' : 'delivery'),
            metodoPago: 'EFECTIVO',
            nroOperacionPago: '',
            tipoComprobante: 'NOTA_VENTA',
            formatoComprobante: 'TICKET_80MM',
            pasoActual: 1,
            busquedaProducto: '',
            categoriaProducto: 'TODAS',
            isExpress: 'false',
            direccionEntrega: '',
            direccionAlias: 'Casa',
            direccionAliasTipo: 'Casa',
            referenciaEntrega: '',
            notaAdicional: '',
            sedeId: '',
            zonaRepartoId: '',
            zonaSugerida: '',
            direccionPredeterminada: true,
            direccionModo: 'guardada',
            clienteDireccionId: '',
            direccionesCliente: [],
            procesando: false,
            operationUuid: '{{ (string) \Illuminate\Support\Str::uuid() }}',
            showModalResultado: false,
            mensajeResultado: '',
            redireccionResultado: '',
            showAviso: false,
            avisoTitulo: '',
            avisoMensaje: '',
            avisoTipo: 'warning',
            avisoTimer: null,
            showModalError: false,
            errorTitulo: '',
            errorMensaje: '',

            mostrarAviso(mensaje, titulo = 'Revisa la información', tipo = 'warning') {
                this.avisoTitulo = titulo;
                this.avisoMensaje = mensaje;
                this.avisoTipo = tipo;
                this.showAviso = true;
                if (this.avisoTimer) clearTimeout(this.avisoTimer);
                this.avisoTimer = setTimeout(() => this.showAviso = false, 6500);
            },

            mostrarError(mensaje, titulo = 'No pudimos completar la operación') {
                this.errorTitulo = titulo;
                this.errorMensaje = mensaje;
                this.showModalError = true;
                this.$nextTick(() => this.$refs.botonCerrarError?.focus());
            },

            enfocarAsistente() {
                this.$nextTick(() => this.$refs.asistentePos?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },

            avanzarPaso() {
                if (this.pasoActual === 1) {
                    if (this.canalDespacho === 'planta' && !this.cajaDisponible) {
                        this.mostrarAviso('Abre la caja o selecciona Pedido para reparto.', 'Caja cerrada');
                        return;
                    }
                }

                if (this.pasoActual === 2 && (!this.clienteSeleccionado || !this.destinoValido)) {
                    this.mostrarAviso(
                        this.clienteSeleccionado ? 'Confirma una dirección válida para continuar.' : 'Busca o registra al cliente para continuar.',
                        'Cliente o destino pendiente'
                    );
                    return;
                }

                if (this.pasoActual === 3 && (this.productosSeleccionados.length === 0 || this.errorStockActivo)) {
                    this.mostrarAviso(
                        this.errorStockActivo ? 'Corrige las cantidades que superan el stock disponible.' : 'Selecciona al menos un producto.',
                        'Productos pendientes'
                    );
                    return;
                }

                if (this.pasoActual < 4) {
                    this.pasoActual++;
                    this.enfocarAsistente();
                }
            },

            retrocederPaso() {
                if (this.pasoActual > 1) {
                    this.pasoActual--;
                    this.enfocarAsistente();
                }
            },

            irAPasoAnterior(paso) {
                if (paso < this.pasoActual) {
                    this.pasoActual = paso;
                    this.enfocarAsistente();
                }
            },

            seleccionarCanal(canal) {
                if (canal === 'planta' && !this.cajaDisponible) return;
                if (canal === 'delivery') {
                    this.prepararReparto();
                    return;
                }
                this.canalDespacho = 'planta';
            },

            get direccionSeleccionada() {
                return this.direccionesCliente.find(item => String(item.id) === String(this.clienteDireccionId)) || null;
            },

            get productosSeleccionados() {
                return this.carrito.filter(item => Number(item.cantidad) > 0);
            },

            get categoriasProducto() {
                return [...new Set(this.carrito.map(item => item.categoria).filter(Boolean))].sort();
            },

            productoVisible(item) {
                const termino = this.busquedaProducto.trim().toLocaleLowerCase('es');
                const coincideNombre = !termino || item.nombre.toLocaleLowerCase('es').includes(termino);
                const coincideCategoria = this.categoriaProducto === 'TODAS' || item.categoria === this.categoriaProducto;
                return coincideNombre && coincideCategoria;
            },

            aplicarDireccion() {
                const direccion = this.direccionesCliente.find(item => String(item.id) === String(this.clienteDireccionId));
                if (!direccion) return;
                this.direccionModo = 'guardada';
                this.direccionEntrega = direccion.direccion || '';
                this.referenciaEntrega = direccion.referencia || '';
                this.sedeId = direccion.sede_id || direccion.sede?.id || '';
                this.zonaRepartoId = direccion.zona_reparto_id || direccion.zona_reparto?.id || '';
                this.zonaSugerida = direccion.estado_clasificacion === 'SIN_CLASIFICAR' ? (direccion.sector || '') : '';
                this.direccionAlias = direccion.alias || 'Casa';
            },

            iniciarNuevaDireccion() {
                this.direccionModo = 'nueva';
                this.clienteDireccionId = '';
                this.direccionAliasTipo = 'Casa';
                this.direccionAlias = 'Casa';
                this.direccionEntrega = '';
                this.referenciaEntrega = '';
                this.sedeId = '';
                this.zonaRepartoId = '';
                this.zonaSugerida = '';
                this.direccionPredeterminada = this.direccionesCliente.length === 0;
            },

            prepararReparto() {
                this.canalDespacho = 'delivery';
                if (!this.clienteSeleccionado) return;
                if (this.isExpress === 'true') {
                    this.direccionModo = 'nueva';
                    return;
                }
                const predeterminada = this.direccionesCliente.find(d => d.es_predeterminada) || this.direccionesCliente[0];
                if (predeterminada) {
                    this.clienteDireccionId = String(predeterminada.id);
                    this.aplicarDireccion();
                } else {
                    this.iniciarNuevaDireccion();
                }
            },

            get destinoValido() {
                if (this.canalDespacho !== 'delivery') return true;
                if (this.direccionModo === 'guardada') return Boolean(this.clienteDireccionId);
                return Boolean(this.direccionAlias.trim() && this.direccionEntrega.trim() && (this.zonaRepartoId || this.zonaSugerida.trim()));
            },

            aceptarResultado() {
                const destino = this.redireccionResultado || '{{ route("ventas.index") }}';
                this.showModalResultado = false;
                window.location.href = destino;
            },

            renovarClaveOperacion() {
                this.operationUuid = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
                    ? crypto.randomUUID()
                    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, character => {
                        const random = Math.floor(Math.random() * 16);
                        const value = character === 'x' ? random : (random & 0x3) | 0x8;
                        return value.toString(16);
                    });
            },

            {{-- 3. Carrito Automatizado: Cada producto maneja sus propios precios de la BD --}}
            carrito: [
                @foreach($productos as $index => $prod)
                {
                    id: parseInt('{{ $prod->id }}'),
                    nombre: @js($prod->nombreProducto),
                    categoria: @js($prod->categoria?->nombre ?? 'Sin categoría'),
                    imagen: @js($prod->imagen ? asset('storage/'.$prod->imagen) : null),
                    cantidad: 0,
                    stock_fisico: parseInt('{{ $prod->stock ?? 0 }}'),
                    stock_reservado: parseInt('{{ $prod->stock_reservado ?? 0 }}'),
                    stock_disponible: parseInt('{{ $prod->stock_disponible ?? 0 }}'),
                    
                    {{-- Precios reales inyectados desde la tabla intermedia tarifas_productos --}}
                    p_planta: parseFloat('{{ $prod->precio_planta ?? 0.00 }}'),
                    p_delivery: parseFloat('{{ $prod->precio_delivery ?? 0.00 }}'),
                    p_m_planta: parseFloat('{{ $prod->precio_mayor_planta ?? 0.00 }}'),
                    p_m_delivery: parseFloat('{{ $prod->precio_mayor_delivery ?? 0.00 }}')
                }{{ !$loop->last ? ',' : '' }}
                @endforeach
            ],
            
            {{-- 4. Módulo de Búsqueda y Registro Express --}}
            dniBusqueda: '',
            clienteSeleccionado: null,
            errorBusqueda: false,
            clienteInhabilitado: false,
            cargandoBusqueda: false,
            showModalExpress: false,

            nuevoNombre: '',
            nuevoTelefono: '',
            nuevoEmail: '',
            nuevoTipoCliente: 'Persona',

            buscarCliente() {
                this.errorBusqueda = false;
                this.clienteInhabilitado = false;
                this.clienteSeleccionado = null;
                this.isExpress = 'false';
                
                let documento = this.dniBusqueda.trim();
                if(documento === '') return;
                
                this.cargandoBusqueda = true;

                fetch(`/clientes/buscar-activos?search=${documento}`)
                    .then(response => response.json())
                    .then(data => {
                        this.cargandoBusqueda = false;
                        
                        let encontrado = data.find(c => String(c.documento).trim() === String(documento));
                        
                        if(encontrado) {
                             if(encontrado.estado == 1 || encontrado.estado == true) {
                                 this.clienteSeleccionado = encontrado;
                                 this.direccionesCliente = encontrado.direcciones || [];
                                 const predeterminada = this.direccionesCliente.find(d => d.es_predeterminada) || this.direccionesCliente[0];
                                 this.clienteDireccionId = predeterminada ? String(predeterminada.id) : '';
                                 if (predeterminada) {
                                     this.aplicarDireccion();
                                 } else {
                                     this.iniciarNuevaDireccion();
                                 }
                            } else {
                                this.clienteSeleccionado = null;
                                this.errorBusqueda = true;
                                this.clienteInhabilitado = true;
                            }
                        } else {
                            this.clienteSeleccionado = null;
                            this.errorBusqueda = true;
                            this.clienteInhabilitado = false;
                        }
                    })
                    .catch(error => {
                        this.cargandoBusqueda = false;
                        console.error('Error al consultar la API de clientes:', error);
                        this.mostrarError('No fue posible consultar a los clientes. Verifica la conexión e inténtalo nuevamente.', 'Búsqueda no disponible');
                    });
            },
            
            guardarClienteExpress() {
                const longitudDocumento = this.nuevoTipoCliente === 'Empresa' ? 11 : 8;
                if(!this.nuevoNombre.trim() || this.dniBusqueda.length !== longitudDocumento) {
                    this.mostrarAviso(`Completa el nombre y verifica que el documento tenga ${longitudDocumento} dígitos.`, 'Datos del cliente incompletos');
                    return;
                }
                if(this.canalDespacho === 'delivery' && (!/^\d{9}$/.test(this.nuevoTelefono) || !this.destinoValido)) {
                    this.mostrarAviso('Para reparto ingresa teléfono, alias, dirección y selecciona una zona o describe el sector.', 'Falta completar el destino');
                    return;
                }

                let clienteTemporal = {
                    id: 'NUEVO_CON_DNI_' + this.dniBusqueda,
                    nombre: this.nuevoNombre,
                    documento: this.dniBusqueda,
                    telefono: this.nuevoTelefono,
                    email: this.nuevoEmail,
                    tipo_cliente: this.nuevoTipoCliente,
                    direccion: this.canalDespacho === 'delivery' ? this.direccionEntrega : '',
                    condicion_pago: 'Efectivo'
                };

                this.clienteSeleccionado = clienteTemporal;
                this.direccionesCliente = [];
                this.clienteDireccionId = '';
                this.direccionModo = 'nueva';
                this.isExpress = 'true';
                this.showModalExpress = false;
                this.errorBusqueda = false;
            },

            {{-- 5. Métodos de Cálculo 100% Dinámicos --}}
            calcularFila(item) {
                let cantidadNumerica = parseInt(item.cantidad) || 0;
                let esMayorista = cantidadNumerica > this.limiteVolumen;
                
                if (this.canalDespacho === 'planta') {
                    return esMayorista ? item.p_m_planta : item.p_planta;
                } else {
                    return esMayorista ? item.p_m_delivery : item.p_delivery;
                }
            },

            get totalVenta() {
                let suma = 0;
                this.carrito.forEach(item => {
                    let cant = parseInt(item.cantidad) || 0;
                    if(cant > 0) {
                        suma += cant * this.calcularFila(item);
                    }
                });
                return suma.toFixed(2);
            },

            {{-- Determina si hay alguna inconsistencia de inventario en la pantalla --}}
            get errorStockActivo() {
                return this.carrito.some(item => item.cantidad > item.stock_disponible);
            },

            {{-- 6. Manejo Asíncrono del Envío del Formulario (Evita recarga y abre ticket) --}}
            async submitForm(event) {
                // Validación básica de bloqueo
                if (this.procesando) return;

                if (this.pasoActual !== 4) {
                    this.mostrarAviso('Completa las cuatro etapas antes de confirmar.', 'Proceso incompleto');
                    return;
                }

                if (parseFloat(this.totalVenta) <= 0 || !this.clienteSeleccionado || this.errorStockActivo) {
                    this.mostrarAviso('Verifica que exista un cliente, al menos un producto y que ninguna cantidad supere el stock disponible.', 'La operación aún no está lista');
                    return;
                }

                if (this.canalDespacho === 'delivery' && !this.destinoValido) {
                    this.mostrarAviso('Selecciona una dirección registrada o completa una nueva dirección de entrega.', 'Destino pendiente');
                    return;
                }
                 
                let formData = new FormData(event.target);
                this.procesando = true;
                 
                try {
                    let response = await fetch(event.target.action, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Idempotency-Key': this.operationUuid
                        }
                    });
                    
                    let data = await response.json();
                     
                    if (response.ok && data.success) {
                        if (data.venta_id) {
                            window.open(data.comprobante_url || `/ventas/${data.venta_id}/ticket`, '_blank', 'width=400,height=600');
                            window.location.href = data.redirect_url || '{{ route("ventas.index") }}';
                        } else {
                            this.mensajeResultado = data.message || 'El pedido fue enviado a planificación correctamente.';
                            this.redireccionResultado = data.redirect_url || '{{ route("pedidos.index", ["estado" => "pendiente"]) }}';
                            this.showModalResultado = true;
                        }
                    } else {
                        const errores = data.errors ? Object.values(data.errors).flat() : [];
                        if (data.code !== 'IDEMPOTENCY_IN_PROGRESS') {
                            this.renovarClaveOperacion();
                        }
                        this.mostrarError(errores[0] || data.message || 'Error al procesar la operación');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    this.mostrarError('No recibimos una respuesta válida del servidor. Revisa la conexión y vuelve a intentarlo.', 'Problema de conexión');
                } finally {
                    this.procesando = false;
                }
            }
         }">

        {{-- Botón de regreso técnico --}}
        <div class="mb-6">
            <a href="{{ route('ventas.index') }}" class="inline-flex items-center text-sm font-bold text-slate-500 hover:text-slate-800 transition-colors">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Volver al Historial de Operaciones
            </a>
        </div>

        {{-- AVISO INTERNO NO BLOQUEANTE --}}
        <div x-show="showAviso" x-cloak x-transition
            class="fixed right-4 top-4 z-[90] w-[calc(100%-2rem)] max-w-md overflow-hidden rounded-2xl border bg-white shadow-2xl"
            :class="avisoTipo === 'success' ? 'border-emerald-200' : 'border-amber-200'"
            role="status" aria-live="polite">
            <div class="flex items-start gap-3 p-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg font-black"
                    :class="avisoTipo === 'success' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                    x-text="avisoTipo === 'success' ? '✓' : '!'">
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-black text-slate-900" x-text="avisoTitulo"></p>
                    <p class="mt-1 text-sm font-semibold leading-5 text-slate-600" x-text="avisoMensaje"></p>
                </div>
                <button type="button" @click="showAviso = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar aviso">✕</button>
            </div>
            <div class="h-1" :class="avisoTipo === 'success' ? 'bg-emerald-500' : 'bg-amber-500'"></div>
        </div>

        <div>

            {{-- Formulario Principal (Ahora manejado por Alpine.js) --}}
            <form action="{{ route('ventas.store') }}" method="POST" @submit.prevent="submitForm($event)" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                @csrf
                <input type="hidden" name="operation_uuid" :value="operationUuid">

                {{-- Campos ocultos de control logístico --}}
                <input type="hidden" name="is_express" :value="isExpress">

                {{-- PANEL DEL OPERARIO (IZQUIERDA Y CENTRO) --}}
                <div x-ref="asistentePos" class="md:col-span-2 scroll-mt-5 bg-white rounded-[2.5rem] p-8 border border-slate-100 shadow-xl shadow-slate-100/40 space-y-6">
                    <div>
                        <h2 class="text-xl font-black text-slate-800 tracking-tight">Nueva operación comercial</h2>
                        <p class="text-xs text-slate-400 font-bold uppercase tracking-wider">Un flujo guiado para vender o enviar a planificación</p>
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Etapas del punto de venta">
    @foreach([['01','Operación'],['02','Cliente y destino'],['03','Productos'],['04','Confirmación']] as [$numero, $etapa])
        <button type="button" @click="irAPasoAnterior({{ $loop->iteration }})"
            :disabled="{{ $loop->iteration }} > pasoActual"
            class="rounded-xl border px-3 py-2 text-left transition disabled:cursor-not-allowed"
            :class="pasoActual === {{ $loop->iteration }}
                ? 'border-cyan-500 bg-cyan-50 ring-2 ring-cyan-500/30'
                : (pasoActual > {{ $loop->iteration }} ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-slate-50 opacity-65')">
            <span class="block text-[9px] font-black uppercase tracking-widest"
                :class="pasoActual > {{ $loop->iteration }} ? 'text-emerald-700' : (pasoActual === {{ $loop->iteration }} ? 'text-cyan-700' : 'text-slate-500')">
                <span x-show="pasoActual > {{ $loop->iteration }}" x-cloak>✓</span> Paso {{ $numero }}
            </span>
            <span class="mt-0.5 block text-xs font-bold"
                :class="pasoActual === {{ $loop->iteration }} ? 'text-slate-900' : (pasoActual > {{ $loop->iteration }} ? 'text-slate-700' : 'text-slate-500')">{{ $etapa }}</span>
        </button>
    @endforeach
</div>

                    {{-- PASO 1: TIPO DE OPERACIÓN --}}
                    <section x-show="pasoActual === 1" x-cloak x-transition class="space-y-3 rounded-2xl border border-sky-100 bg-gradient-to-br from-sky-50/80 to-white p-5">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-[.18em] text-blue-700">Paso 1 · Tipo de operación</span>
                            <p class="mt-1 text-xs font-semibold text-slate-500">Elige primero el resultado que necesita el cliente.</p>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="rounded-2xl border-2 p-4 transition"
                                :class="canalDespacho === 'planta' ? 'border-blue-600 bg-white shadow-sm' : 'border-slate-200 bg-white/70'">
                                <button type="button" @click="seleccionarCanal('planta')" :disabled="!cajaDisponible"
                                    class="w-full text-left disabled:cursor-not-allowed disabled:opacity-50">
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="font-black text-slate-900">Venta inmediata</span>
                                        <span class="rounded-full px-2 py-1 text-[9px] font-black uppercase"
                                            :class="cajaDisponible ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                            x-text="cajaDisponible ? 'Caja abierta' : 'Caja cerrada'"></span>
                                    </span>
                                    <span class="mt-2 block text-xs font-semibold text-slate-500">Recojo en planta · genera venta, caja y Nota de venta interna.</span>
                                </button>
                                <a x-show="!cajaDisponible" x-cloak href="{{ route('ventas.index') }}" class="mt-3 inline-flex rounded-xl bg-amber-500 px-3 py-2 text-xs font-black text-white hover:bg-amber-600">Abrir caja</a>
                            </div>
                            <button type="button" @click="seleccionarCanal('delivery')"
                                class="rounded-2xl border-2 p-4 text-left transition"
                                :class="canalDespacho === 'delivery' ? 'border-purple-600 bg-white shadow-sm' : 'border-slate-200 bg-white/70'">
                                <span class="flex items-center justify-between gap-3">
                                    <span class="font-black text-slate-900">Pedido para reparto</span>
                                    <span class="rounded-full bg-purple-100 px-2 py-1 text-[9px] font-black uppercase text-purple-700">Sin caja</span>
                                </span>
                                <span class="mt-2 block text-xs font-semibold text-slate-500">Se enviará a planificación · todavía no genera venta.</span>
                            </button>
                        </div>
                        <input type="hidden" name="tipo_entrega" :value="canalDespacho">
                    </section>

                    <section x-show="pasoActual === 2" x-cloak x-transition class="space-y-6">
                    <div>
                        <span class="text-[10px] font-black uppercase tracking-[.18em] text-sky-700">Paso 2 · Cliente y destino</span>
                        <p class="mt-1 text-xs font-semibold text-slate-500" x-text="canalDespacho === 'planta' ? 'Selecciona al cliente; para recojo no se solicitará dirección.' : 'Selecciona al cliente y confirma una dirección de entrega.'"></p>
                    </div>

                    <div class="grid grid-cols-1 gap-4">
                        {{-- BÚSQUEDA DEL CLIENTE --}}
                        <div class="space-y-4 bg-slate-50/70 p-5 rounded-2xl border border-slate-100/80">
                            <div>
                                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest block mb-1">Búsqueda Documental única</label>
                                <div class="flex gap-2">
                                    <input type="text"
                                        x-model="dniBusqueda"
                                        @input="dniBusqueda = dniBusqueda.replace(/[^0-9]/g, '').slice(0, 11)"
                                        @keyup.enter.prevent="buscarCliente()"
                                        placeholder="Ingresa DNI o RUC..."
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm font-bold text-slate-700 focus:ring-4 focus:ring-blue-50 focus:border-blue-500 transition-all">
                                    <button type="button"
                                        @click="buscarCliente()"
                                        class="px-4 py-2 bg-slate-800 text-white font-black text-xs rounded-xl hover:bg-slate-900 transition-all uppercase tracking-wider flex items-center justify-center min-w-[75px]">
                                        <span x-show="!cargandoBusqueda">Buscar</span>
                                        <span x-show="cargandoBusqueda" x-cloak class="animate-pulse">...</span>
                                    </button>
                                </div>
                            </div>

                            <input type="hidden" name="cliente_id" :value="clienteSeleccionado ? clienteSeleccionado.id : ''" required>

                            <template x-if="clienteSeleccionado && String(clienteSeleccionado.id).includes('NUEVO')">
                                <div>
                                    <input type="hidden" name="express_nombre" :value="clienteSeleccionado.nombre">
                                    <input type="hidden" name="express_dni" :value="clienteSeleccionado.documento">
                                    <input type="hidden" name="express_telefono" :value="clienteSeleccionado.telefono">
                                    <input type="hidden" name="express_email" :value="clienteSeleccionado.email">
                                    <input type="hidden" name="express_tipo_cliente" :value="clienteSeleccionado.tipo_cliente">
                                </div>
                            </template>

                            {{-- Alerta: Cliente Activo Encontrado --}}
                            <div class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl flex items-center justify-between transition-all" x-show="clienteSeleccionado" x-cloak>
                                <div class="space-y-1">
                                    <span class="text-[9px] bg-emerald-600 text-white px-2 py-0.5 rounded-md font-black uppercase tracking-wider inline-block">👤 Cliente Asignado</span>
                                    <p class="text-sm font-black text-slate-800" x-text="clienteSeleccionado?.nombre"></p>
                                    <p class="text-[11px] text-slate-500 font-medium flex items-center gap-1">
                                        📍 <span class="truncate max-w-[170px]" x-text="clienteSeleccionado?.direccion || 'Recojo en Planta'"></span>
                                    </p>
                                </div>
                                <button type="button" @click="clienteSeleccionado = null; dniBusqueda = ''; direccionEntrega = ''; referenciaEntrega = ''; clienteDireccionId = ''; direccionesCliente = []; isExpress = 'false';" class="text-xs text-rose-500 font-black hover:underline uppercase tracking-wider pl-2">Cambiar</button>
                            </div>

                            {{-- Alerta: No Encontrado o Bloqueado --}}
                            <div class="bg-amber-50 border border-amber-100 p-3 rounded-xl space-y-2" x-show="errorBusqueda" x-cloak>
                                <template x-if="clienteInhabilitado">
                                    <div class="space-y-1">
                                        <p class="text-[11px] font-bold text-rose-800 flex items-center">
                                            🚨 BLOQUEADO: El documento <span class="font-black mx-0.5" x-text="dniBusqueda"></span> está INACTIVO.
                                        </p>
                                        <p class="text-[10px] text-slate-500 font-medium leading-tight">
                                            Solicita al administrador reactivar la cuenta desde el catálogo de clientes.
                                        </p>
                                    </div>
                                </template>

                                <template x-if="!clienteInhabilitado">
                                    <div class="space-y-2">
                                        <p class="text-[11px] font-bold text-amber-800">
                                            El Documento <span class="font-black" x-text="dniBusqueda"></span> no existe en el sistema.
                                        </p>
                                        <button type="button"
                                            @click="nuevoNombre=''; nuevoTelefono=''; nuevoEmail=''; nuevoTipoCliente = dniBusqueda.length === 11 ? 'Empresa' : 'Persona'; iniciarNuevaDireccion(); showModalExpress = true"
                                            class="w-full py-2 bg-amber-500 text-white text-[10px] font-black rounded-xl hover:bg-amber-600 transition-all uppercase tracking-wider text-center block">
                                            + Registrar como Cliente Nuevo
                                        </button>
                                    </div>
                                </template>
                            </div>

                            <div x-show="!clienteSeleccionado && !errorBusqueda" class="text-center py-3 bg-white rounded-xl border border-dashed border-slate-200">
                                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Sin Cliente Asignado</p>
                            </div>
                        </div>

                    </div>

                    {{-- DATOS LOGÍSTICOS DE LA RUTA --}}
                    <div x-show="canalDespacho === 'delivery'" x-cloak x-transition
                        class="space-y-4 rounded-2xl border border-purple-100 bg-purple-50/50 p-5">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-widest text-purple-600">Destino para planificación</span>
                            <p class="mt-1 text-xs font-semibold text-slate-500">El pedido quedará pendiente para agruparlo por sede y zona. La venta, caja y comprobante se generarán únicamente al confirmar la entrega.</p>
                        </div>

                        <input type="hidden" name="cliente_direccion_id" :value="direccionModo === 'guardada' ? clienteDireccionId : ''">

                        <div class="space-y-3" x-show="isExpress !== 'true' && clienteSeleccionado" x-cloak>
                            <div class="space-y-1" x-show="direccionesCliente.length">
                                <label for="cliente_direccion_id" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Dirección registrada</label>
                                <select id="cliente_direccion_id" x-model="clienteDireccionId" @change="aplicarDireccion()" :disabled="canalDespacho !== 'delivery' || direccionModo === 'nueva'" class="w-full rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-bold text-slate-700 disabled:bg-slate-100">
                                    <template x-for="direccion in direccionesCliente" :key="direccion.id"><option :value="String(direccion.id)" x-text="`${direccion.alias} · ${direccion.zona_reparto?.nombre || 'Sin clasificar'} · ${direccion.direccion}`"></option></template>
                                </select>
                                <p class="text-[11px] text-slate-500">La sede y la zona se obtienen de esta dirección sin volver a escribirlas.</p>
                            </div>
                            <button type="button" @click="direccionModo === 'nueva' ? prepararReparto() : iniciarNuevaDireccion()"
                                class="inline-flex items-center rounded-xl border border-purple-200 bg-white px-4 py-2 text-xs font-black text-purple-700 transition hover:bg-purple-100"
                                x-text="direccionModo === 'nueva' && direccionesCliente.length ? 'Usar dirección guardada' : '+ Agregar nueva dirección'"></button>
                        </div>

                        <div x-show="direccionModo === 'guardada' && clienteDireccionId" x-cloak class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <p class="text-sm font-black text-emerald-900" x-text="direccionSeleccionada?.alias || direccionAlias"></p>
                                <span class="rounded-full px-2 py-1 text-[9px] font-black uppercase"
                                    :class="direccionSeleccionada?.estado_clasificacion === 'CLASIFICADA' ? 'bg-emerald-200 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                    x-text="direccionSeleccionada?.estado_clasificacion === 'CLASIFICADA' ? 'Clasificada' : 'Sin clasificar'"></span>
                            </div>
                            <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
                                <div><dt class="font-bold text-emerald-700">Zona</dt><dd class="font-semibold text-slate-700" x-text="direccionSeleccionada?.zona_reparto?.nombre || direccionSeleccionada?.sector || 'Pendiente de clasificación'"></dd></div>
                                <div><dt class="font-bold text-emerald-700">Sede derivada</dt><dd class="font-semibold text-slate-700" x-text="direccionSeleccionada?.sede?.nombre || 'Pendiente de clasificación'"></dd></div>
                                <div class="sm:col-span-2"><dt class="font-bold text-emerald-700">Dirección</dt><dd class="font-semibold text-slate-700" x-text="direccionEntrega"></dd></div>
                                <div class="sm:col-span-2"><dt class="font-bold text-emerald-700">Referencia</dt><dd class="font-semibold text-slate-700" x-text="referenciaEntrega || 'Sin referencia adicional'"></dd></div>
                            </dl>
                            <p x-show="direccionSeleccionada?.estado_clasificacion !== 'CLASIFICADA'" x-cloak class="mt-3 rounded-lg bg-amber-100 px-3 py-2 text-[11px] font-bold text-amber-800">El pedido será recibido, pero deberá clasificarse antes de asignarlo.</p>
                        </div>

                        <div x-show="direccionModo === 'nueva'" x-cloak class="space-y-4 rounded-xl border border-dashed border-purple-200 bg-white/70 p-4">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <label for="direccion_alias_tipo" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Alias *</label>
                                    <select id="direccion_alias_tipo" x-model="direccionAliasTipo" @change="direccionAlias = direccionAliasTipo === 'Otro' ? '' : direccionAliasTipo" class="w-full rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-bold text-slate-700">
                                        <option>Casa</option><option>Negocio</option><option>Trabajo</option><option>Otro</option>
                                    </select>
                                    <input x-show="direccionAliasTipo === 'Otro'" x-cloak type="text" x-model="direccionAlias" maxlength="50" placeholder="Ej. Casa de mamá" class="mt-2 w-full rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-bold text-slate-700">
                                    <input type="hidden" name="direccion_alias" :value="direccionModo === 'nueva' ? direccionAlias : ''">
                                </div>
                            <div class="space-y-1">
                                <label for="zona_reparto_id" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Zona de reparto</label>
                                <select id="zona_reparto_id" name="zona_reparto_id" x-model="zonaRepartoId" :disabled="canalDespacho !== 'delivery' || direccionModo !== 'nueva'" class="w-full rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-bold text-slate-700"><option value="">No encuentro mi zona</option>@foreach($sedes as $sede)<optgroup label="{{ $sede->nombre }}">@foreach($sede->zonas as $zona)<option value="{{ $zona->id }}">{{ $zona->nombre }}</option>@endforeach</optgroup>@endforeach</select>
                            </div>
                        </div>

                            <div x-show="!zonaRepartoId" x-cloak class="space-y-1 rounded-xl border border-amber-200 bg-amber-50 p-3">
                                <label for="zona_sugerida" class="text-[10px] font-black uppercase tracking-widest text-amber-800">Describe la zona o sector *</label>
                                <input id="zona_sugerida" name="zona_sugerida" type="text" x-model="zonaSugerida" maxlength="150" :disabled="canalDespacho !== 'delivery' || direccionModo !== 'nueva' || Boolean(zonaRepartoId)" placeholder="Ej. Urbanización Los Pinos, sector norte" class="w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm font-bold text-slate-700">
                                <p class="text-[11px] font-semibold text-amber-700">El pedido se guardará, pero Reparto deberá clasificarlo antes de asignarlo.</p>
                            </div>

                            <div class="space-y-1">
                                <label for="direccion_envio" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Dirección exacta *</label>
                                <input id="direccion_envio" name="direccion_envio" type="text" x-model="direccionEntrega" maxlength="500" :disabled="canalDespacho !== 'delivery' || direccionModo !== 'nueva'" placeholder="Dirección exacta del cliente" class="w-full rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-bold text-slate-700">
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <label for="referencia_entrega" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Referencia</label>
                                    <textarea id="referencia_entrega" name="referencia_entrega" x-model="referenciaEntrega" rows="2" maxlength="500" :disabled="canalDespacho !== 'delivery' || direccionModo !== 'nueva'" placeholder="Ej. Frente al colegio" class="w-full resize-none rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-semibold text-slate-700"></textarea>
                                </div>
                                <label x-show="isExpress !== 'true'" x-cloak class="flex items-center gap-3 rounded-xl border border-purple-100 bg-white px-4 py-3 text-xs font-bold text-slate-600">
                                    <input type="checkbox" name="direccion_predeterminada" value="1" x-model="direccionPredeterminada" class="rounded border-slate-300 text-purple-600 focus:ring-purple-500">
                                    Usar como dirección principal
                                </label>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label for="nota_adicional" class="text-[10px] font-black uppercase tracking-widest text-slate-500">Nota adicional del pedido</label>
                            <textarea id="nota_adicional" name="nota_adicional" x-model="notaAdicional" rows="2" maxlength="1000" :disabled="canalDespacho !== 'delivery'" placeholder="Indicaciones para esta entrega" class="w-full resize-none rounded-xl border border-purple-100 bg-white px-4 py-3 text-sm font-semibold text-slate-700"></textarea>
                        </div>
                    </div>
                    </section>

                    {{-- ÍTEMS DEL PEDIDO --}}
                    <div x-show="pasoActual === 3" x-cloak x-transition class="space-y-3">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-[.18em] text-cyan-700">Paso 3 · Productos</span>
                            <p class="mt-1 text-xs font-semibold text-slate-500">Los precios cambian según el canal y las reservas nunca se ofrecen como disponibles.</p>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="relative block">
                                <span class="sr-only">Buscar producto</span>
                                <input type="search" x-model.debounce.200ms="busquedaProducto" placeholder="Buscar producto…" class="w-full rounded-xl border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 focus:border-cyan-500 focus:ring-cyan-100">
                            </label>
                            <label>
                                <span class="sr-only">Filtrar por categoría</span>
                                <select x-model="categoriaProducto" class="w-full rounded-xl border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700 focus:border-cyan-500 focus:ring-cyan-100">
                                    <option value="TODAS">Todas las categorías</option>
                                    <template x-for="categoria in categoriasProducto" :key="categoria"><option :value="categoria" x-text="categoria"></option></template>
                                </select>
                            </label>
                        </div>

                        <template x-for="(item, index) in carrito" :key="item.id">
                            <div x-show="productoVisible(item)" x-transition class="rounded-2xl border bg-white p-4 transition-all duration-200 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                                :class="item.cantidad > item.stock_disponible ? 'border-rose-200 bg-rose-50/30' : 'border-slate-200'">

                                <div class="flex min-w-0 items-center gap-3">
                                    <template x-if="item.imagen"><img :src="item.imagen" :alt="item.nombre" class="h-14 w-14 shrink-0 rounded-xl border border-slate-200 bg-white object-cover"></template>
                                    <template x-if="!item.imagen"><div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-cyan-100 text-xl text-cyan-700">💧</div></template>
                                    <div class="min-w-0 space-y-1">
                                    <span class="block truncate text-sm font-black text-slate-800" x-text="item.nombre"></span>
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-500" x-text="item.categoria"></span>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600">
                                            Precio: S/ <span x-text="parseFloat(calcularFila(item)).toFixed(2)"></span>
                                        </span>

                                        <span class="rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-bold text-slate-600">Físico: <span x-text="item.stock_fisico"></span></span>

                                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-md"
                                            :class="item.stock_disponible > 0 ? 'border border-cyan-200 bg-cyan-50 text-cyan-700' : 'border border-amber-200 bg-amber-50 text-amber-700'">
                                            Disponibles: <span x-text="item.stock_disponible"></span> un.
                                        </span>

                                        <span x-show="item.stock_reservado > 0" x-cloak
                                            class="rounded-md border border-purple-200 bg-purple-50 px-2 py-0.5 text-[11px] font-bold text-purple-700"
                                            :title="`${item.stock_reservado} unidad(es) protegidas para pedidos pendientes`">
                                            Reservadas: <span x-text="item.stock_reservado"></span> un.
                                        </span>

                                        <span class="text-[11px] text-slate-600 font-bold ml-1" x-show="item.cantidad > 0" x-cloak>
                                            Subtotal: S/. <span x-text="(item.cantidad * parseFloat(calcularFila(item))).toFixed(2)"></span>
                                        </span>
                                    </div>

                                    <template x-if="item.cantidad > item.stock_disponible">
                                        <span class="text-[10px] text-rose-600 font-black block pt-1 animate-pulse">
                                            ⚠️ Excede la existencia actual en el inventario.
                                        </span>
                                    </template>
                                    </div>
                                </div>

                                <input type="hidden" :name="'productos['+index+'][id]'" :value="item.id">

                                <div class="flex items-center space-x-2">
                                    {{-- Selector numérico robusto --}}
                                    <div class="flex items-center bg-white rounded-xl border p-1 shadow-sm transition-all"
                                        :class="item.cantidad > item.stock_disponible ? 'border-rose-300 ring-2 ring-rose-100' : 'border-slate-200'">

                                        <button type="button" @click="if(item.cantidad > 0) item.cantidad--" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 text-slate-600 font-bold">-</button>
                                        <input type="number"
                                            :name="'productos['+index+'][cantidad]'"
                                            x-model.number="item.cantidad"
                                            @input="if(item.cantidad < 0 || item.cantidad === '') item.cantidad = 0"
                                            min="0"
                                            required
                                            class="w-14 text-center border-none font-black text-lg text-slate-800 p-0 focus:ring-0">
                                        <button type="button" @click="if(item.cantidad < item.stock_disponible) item.cantidad++" :disabled="item.cantidad >= item.stock_disponible" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-30 text-slate-600 font-bold">+</button>
                                    </div>

                                    {{-- Botón para resetear cantidad a 0 --}}
                                    <button type="button"
                                        @click="item.cantidad = 0"
                                        class="p-2 text-slate-500 hover:text-rose-500 rounded-xl hover:bg-rose-50 transition-colors"
                                        x-show="item.cantidad > 0"
                                        x-cloak
                                        title="Poner a cero">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-4v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                        <div x-show="!carrito.some(item => productoVisible(item))" x-cloak class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm font-bold text-slate-500">No hay productos que coincidan con estos filtros.</div>
                    </div>

                    @include('ventas.partials.paso-confirmacion')

                    <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-5">
                        <button type="button" x-show="pasoActual > 1" x-cloak @click="retrocederPaso()"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-600 transition hover:bg-slate-50">
                            ← Atrás
                        </button>
                        <span x-show="pasoActual === 1" class="text-xs font-semibold text-slate-400">Selecciona cómo se atenderá esta operación.</span>
                        <button type="button" x-show="pasoActual < 4" x-cloak @click="avanzarPaso()"
                            class="ml-auto rounded-xl bg-blue-600 px-6 py-3 text-sm font-black text-white shadow-lg shadow-blue-500/20 transition hover:bg-blue-700 active:scale-95">
                            Continuar →
                        </button>
                        <p x-show="pasoActual === 4" x-cloak class="ml-auto text-xs font-bold text-emerald-700">Información completa · revisa el resumen antes de confirmar.</p>
                    </div>
                </div>

                {{-- RESUMEN DE PAGO --}}
                <div class="self-start bg-slate-900 rounded-[2.5rem] p-8 text-white flex flex-col justify-between shadow-2xl shadow-slate-900/20 relative overflow-hidden min-h-[460px] md:sticky md:top-5">
                    <div class="absolute -right-10 -bottom-10 w-44 h-44 bg-white/5 rounded-full pointer-events-none"></div>

                    <div class="space-y-5 relative z-10">
                        <div>
                            <span class="text-[9px] font-black text-cyan-400 uppercase tracking-widest block" x-text="`Etapa ${pasoActual} de 4`"></span>
                            <h3 class="text-lg font-bold text-white tracking-tight">Resumen de la operación</h3>
                            <p class="mt-1 text-[11px] font-semibold text-slate-400" x-show="pasoActual < 4" x-cloak>Se actualiza mientras completas el asistente.</p>
                            <p class="mt-1 text-[11px] font-semibold text-slate-400" x-show="pasoActual === 4" x-cloak>Confirma que toda la información sea correcta.</p>
                        </div>

                        <div class="bg-white/5 border border-white/10 rounded-2xl p-4 space-y-2.5 text-xs">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400">Cliente:</span>
                                <span class="font-black text-right max-w-[150px] truncate text-emerald-400"
                                    x-text="clienteSeleccionado ? clienteSeleccionado.nombre : '⚠️ No asignado'"></span>
                            </div>
                            <div class="flex justify-between items-center" x-show="clienteSeleccionado" x-cloak>
                                <span class="text-slate-400">Doc:</span>
                                <span class="font-mono text-slate-300" x-text="clienteSeleccionado?.documento"></span>
                            </div>
                            <hr class="border-white/10">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400">Distribución:</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider"
                                    :class="canalDespacho === 'planta' ? 'bg-blue-500/20 text-blue-400 border border-blue-500/30' : 'bg-purple-500/20 text-purple-400 border border-purple-500/30'"
                                    x-text="canalDespacho === 'planta' ? '🏢 Planta' : '🚚 Reparto'"></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400">Pago:</span>
                                <span class="font-bold text-cyan-300" x-text="metodoPago"></span>
                            </div>
                            <div class="flex justify-between items-center" x-show="['YAPE', 'PLIN', 'TRANSFERENCIA'].includes(metodoPago)" x-cloak>
                                <span class="text-slate-400">Operación:</span>
                                <span class="max-w-[150px] truncate font-mono font-bold text-cyan-300" x-text="nroOperacionPago || 'Pendiente'"></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400">Comprobante:</span>
                                <span class="font-bold text-cyan-300">Nota de venta interna</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400">Formato:</span>
                                <span class="font-bold text-cyan-300">Ticket térmico 80 mm</span>
                            </div>
                            <div class="flex justify-between items-center" x-show="canalDespacho === 'delivery'" x-cloak>
                                <span class="text-slate-400">Destino:</span>
                                <span class="max-w-[150px] truncate text-right font-semibold text-purple-300" x-text="direccionEntrega || 'Pendiente'"></span>
                            </div>
                        </div>

                        <div class="border-t border-b border-white/10 py-3 space-y-3 text-xs">
                            <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider">Productos seleccionados · <span x-text="productosSeleccionados.length"></span></p>
                            <template x-for="item in carrito">
                                <div x-show="parseInt(item.cantidad) > 0" x-cloak class="space-y-1">
                                    <div class="flex justify-between text-slate-400 items-center py-0.5">
                                        <span x-text="item.cantidad + 'x ' + item.nombre"></span>
                                        <span class="font-bold text-slate-200" x-text="'S/. ' + (parseInt(item.cantidad) * calcularFila(item)).toFixed(2)"></span>
                                    </div>
                                    <div x-show="parseInt(item.cantidad) > limiteVolumen" x-cloak class="text-right">
                                        <span class="bg-amber-500/20 text-amber-400 text-[9px] px-2 py-0.5 rounded-md font-black uppercase tracking-wider inline-block border border-amber-500/30">
                                            🔥 Mayorista Aplicado
                                        </span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="rounded-2xl border p-4"
                            :class="canalDespacho === 'planta' ? 'border-blue-400/20 bg-blue-400/10' : 'border-purple-400/20 bg-purple-400/10'">
                            <span class="block text-[10px] font-black uppercase tracking-wider" :class="canalDespacho === 'planta' ? 'text-cyan-300' : 'text-purple-300'">Resultado de esta operación</span>
                            <p class="mt-1 text-xs font-semibold leading-relaxed text-slate-300"
                                x-text="canalDespacho === 'planta' ? 'Se generará la venta, la salida de stock, el movimiento de caja y la Nota de venta interna.' : 'Se creará un pedido pendiente y se reservará el stock. La Nota de venta interna se generará al entregar.'"></p>
                        </div>
                    </div>

                    <div class="space-y-4 pt-6 relative z-10">
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs font-bold text-slate-400" x-text="canalDespacho === 'planta' ? 'Total a cobrar' : 'Total del pedido'"></span>
                            <p class="text-3xl font-black text-white tracking-tight">
                                <span class="text-sm font-medium text-cyan-400 mr-1">S/.</span><span x-text="totalVenta"></span>
                            </p>
                        </div>

                        {{-- El botón se bloquea automáticamente si la venta está vacía, no hay cliente o si se infringe el stock disponible --}}

                        <button type="submit" x-show="pasoActual === 4" x-cloak :disabled="procesando || parseFloat(totalVenta) <= 0 || !clienteSeleccionado || errorStockActivo || !destinoValido || (canalDespacho === 'planta' && !cajaDisponible)"

                            class="w-full py-4 bg-gradient-to-r from-blue-500 to-cyan-500 hover:from-blue-600 hover:to-cyan-600 disabled:opacity-40 disabled:pointer-events-none text-white font-black text-sm rounded-2xl shadow-xl shadow-blue-500/10 transition-all transform active:scale-95 text-center block">

                            <span x-show="!errorStockActivo && !procesando" x-text="canalDespacho === 'planta' ? 'Procesar venta y entregar' : 'Enviar pedido a planificación'"></span>

                            <span x-show="procesando" x-cloak>Procesando...</span>

                            <span x-show="errorStockActivo" x-cloak>⚠️ Corregir Errores de Stock</span>

                        </button>
                    </div>
                </div>
            </form>

            {{-- MODAL FLOTANTE: REGISTRO EXPRESS --}}
            <div x-show="showModalExpress"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/65 p-4 backdrop-blur-sm sm:items-center"
                @keydown.escape.window="showModalExpress = false">

                <div x-show="showModalExpress" x-transition class="my-4 w-full max-w-4xl overflow-hidden rounded-3xl border border-white/60 bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="titulo-cliente-express" @click.away="showModalExpress = false">
                    <div class="relative overflow-hidden bg-gradient-to-r from-slate-950 via-slate-900 to-sky-900 px-6 py-5 text-white sm:px-8">
                        <div class="absolute -right-12 -top-16 h-44 w-44 rounded-full bg-cyan-300/10"></div>
                        <div class="relative flex items-start justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2"><h3 id="titulo-cliente-express" class="text-xl font-black tracking-tight">Nuevo cliente Express</h3><span class="rounded-full px-2.5 py-1 text-[9px] font-black uppercase tracking-widest" :class="canalDespacho === 'delivery' ? 'bg-purple-400/20 text-purple-100' : 'bg-cyan-400/20 text-cyan-100'" x-text="canalDespacho === 'delivery' ? 'Ruta de reparto' : 'Recojo en planta'"></span></div>
                                <p class="mt-1 text-xs font-semibold text-slate-300" x-text="canalDespacho === 'delivery' ? 'Identidad y primer destino reutilizable.' : 'Datos mínimos para una atención inmediata.'"></p>
                            </div>
                            <button type="button" @click="showModalExpress = false" class="rounded-xl p-2 text-slate-300 transition hover:bg-white/10 hover:text-white" aria-label="Cerrar">✕</button>
                        </div>
                    </div>

                    <div class="grid max-h-[68vh] grid-cols-1 gap-5 overflow-y-auto p-6 sm:grid-cols-2 sm:p-8">
                        <div class="sm:col-span-2"><p class="text-[10px] font-black uppercase tracking-[.2em] text-sky-600">01 · Identificación</p><p class="mt-1 text-sm font-bold text-slate-500">El documento evita duplicar clientes en futuras operaciones.</p></div>
                        <div class="space-y-1">
                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Tipo de cliente</label>
                            <select x-model="nuevoTipoCliente" class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700">
                                <option value="Persona">Persona (DNI)</option>
                                <option value="Empresa">Empresa (RUC)</option>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Documento</label>
                            <input type="text" :value="dniBusqueda" disabled class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-black text-slate-400">
                        </div>

                        <div class="space-y-1">
                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Nombres / Razón Social *</label>
                            <input type="text" x-model="nuevoNombre" placeholder="Ej. Juan Pérez Ramos" class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                        </div>

                        <div class="space-y-1 sm:col-span-2">
                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Teléfono / Celular <span x-show="canalDespacho === 'delivery'">*</span></label>
                            <input type="text"
                                x-model="nuevoTelefono"
                                @input="nuevoTelefono = $event.target.value.replace(/\D/g, '').slice(0, 9)"
                                maxlength="9"
                                placeholder="Ej. 987654321"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                        </div>

                        <div class="space-y-1">
                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Correo electrónico (para activar la app)</label>
                            <input type="email" x-model="nuevoEmail" maxlength="255" placeholder="cliente@correo.com" class="w-full px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                            <p class="px-1 text-[10px] font-semibold leading-4 text-slate-400">Si lo omites, la venta continuará, pero el acceso móvil quedará pendiente. Nunca se usará el DNI como contraseña.</p>
                        </div>

                        <div x-show="canalDespacho === 'delivery'" x-cloak class="space-y-4 rounded-2xl border border-purple-100 bg-purple-50/60 p-5 sm:col-span-2">
                            <div><p class="text-[10px] font-black uppercase tracking-[.2em] text-purple-700">02 · Primera dirección</p><p class="mt-1 text-xs font-semibold text-slate-500">Quedará guardada para los próximos pedidos del cliente.</p></div>
                            <div class="grid grid-cols-2 gap-3">
                                <select x-model="direccionAliasTipo" @change="direccionAlias = direccionAliasTipo === 'Otro' ? '' : direccionAliasTipo" class="rounded-xl border border-purple-100 bg-white px-3 py-3 text-sm font-bold text-slate-700">
                                    <option>Casa</option><option>Negocio</option><option>Trabajo</option><option>Otro</option>
                                </select>
                                <input x-show="direccionAliasTipo === 'Otro'" x-cloak type="text" x-model="direccionAlias" maxlength="50" placeholder="Alias personalizado" class="rounded-xl border border-purple-100 bg-white px-3 py-3 text-sm font-bold text-slate-700">
                            </div>
                            <select x-model="zonaRepartoId" class="w-full rounded-xl border border-purple-100 bg-white px-3 py-3 text-sm font-bold text-slate-700">
                                <option value="">No encuentro mi zona</option>
                                @foreach($sedes as $sede)<optgroup label="{{ $sede->nombre }}">@foreach($sede->zonas as $zona)<option value="{{ $zona->id }}">{{ $zona->nombre }}</option>@endforeach</optgroup>@endforeach
                            </select>
                            <input x-show="!zonaRepartoId" x-cloak type="text" x-model="zonaSugerida" maxlength="150" placeholder="Describe la urbanización, sector o zona" class="w-full rounded-xl border border-amber-200 bg-white px-3 py-3 text-sm font-bold text-slate-700">
                            <input type="text" x-model="direccionEntrega" maxlength="500" placeholder="Dirección exacta *" class="w-full rounded-xl border border-purple-100 bg-white px-3 py-3 text-sm font-bold text-slate-700">
                            <textarea x-model="referenciaEntrega" rows="2" maxlength="500" placeholder="Referencia (opcional)" class="w-full resize-none rounded-xl border border-purple-100 bg-white px-3 py-3 text-sm font-semibold text-slate-700"></textarea>
                        </div>
                        <div x-show="canalDespacho !== 'delivery'" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 sm:col-span-2"><p class="text-sm font-black text-emerald-800">✓ Recojo directo en planta</p><p class="mt-1 text-xs font-semibold text-emerald-700">No se solicitará dirección ni información territorial para esta operación.</p></div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 sm:flex-row sm:justify-end sm:px-8">
                        <button type="button" @click="showModalExpress = false" class="rounded-xl border border-slate-200 bg-white px-6 py-3 text-xs font-black uppercase tracking-wider text-slate-600 transition hover:bg-slate-100">
                            Cancelar
                        </button>
                        <button type="button" @click="guardarClienteExpress()" class="rounded-xl bg-gradient-to-r from-sky-600 to-cyan-500 px-7 py-3 text-xs font-black uppercase tracking-wider text-white shadow-lg shadow-sky-500/20 transition hover:from-sky-700 hover:to-cyan-600">
                            Usar cliente
                        </button>
                    </div>
                </div>
            </div>

            {{-- MODAL INTERNO: ERROR DE VALIDACIÓN, SERVIDOR O CONEXIÓN --}}
            <div x-show="showModalError"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-[95] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-labelledby="titulo-error-pos"
                aria-describedby="mensaje-error-pos"
                @keydown.escape.window="showModalError = false"
                @keydown.enter.window="if (showModalError) showModalError = false">
                <div x-show="showModalError" x-transition
                    class="w-full max-w-md overflow-hidden rounded-3xl border border-rose-100 bg-white shadow-2xl">
                    <div class="border-b border-rose-100 bg-rose-50 px-6 py-5">
                        <div class="flex items-start gap-4">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-rose-100 text-xl font-black text-rose-700">!</div>
                            <div class="min-w-0">
                                <p class="text-[10px] font-black uppercase tracking-[.18em] text-rose-600">Operación no completada</p>
                                <h2 id="titulo-error-pos" class="mt-1 text-lg font-black text-slate-900" x-text="errorTitulo"></h2>
                            </div>
                        </div>
                    </div>
                    <div class="px-6 py-5">
                        <p id="mensaje-error-pos" class="text-sm font-semibold leading-6 text-slate-600" x-text="errorMensaje"></p>
                        <p class="mt-3 rounded-xl bg-slate-50 px-4 py-3 text-xs font-semibold text-slate-500">El formulario conserva la información. Corrige el dato indicado o vuelve a intentarlo.</p>
                    </div>
                    <div class="border-t border-slate-100 bg-slate-50 px-6 py-4">
                        <button x-ref="botonCerrarError" type="button" @click="showModalError = false"
                            class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-black text-white transition hover:bg-slate-800 focus:outline-none focus:ring-4 focus:ring-slate-300">
                            Entendido
                        </button>
                    </div>
                </div>
            </div>

            {{-- CONFIRMACIÓN INTERNA: PEDIDO ENVIADO A PLANIFICACIÓN --}}
            <div x-show="showModalResultado"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/55 p-4 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-labelledby="titulo-resultado-reparto"
                @keydown.enter.window="if (showModalResultado) aceptarResultado()">
                <div x-show="showModalResultado" x-transition
                    class="w-full max-w-sm rounded-2xl border border-slate-100 bg-white p-6 text-center shadow-2xl">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h2 id="titulo-resultado-reparto" class="mt-4 text-lg font-black text-slate-900">Pedido pendiente</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600" x-text="mensajeResultado"></p>
                    <button type="button"
                        @click="aceptarResultado()"
                        class="mt-6 w-full rounded-xl bg-sky-600 px-4 py-3 text-sm font-black text-white transition hover:bg-sky-700 focus:outline-none focus:ring-4 focus:ring-sky-200">
                        Aceptar
                    </button>
                </div>
            </div>
        </div>

    </div>

</x-app-layout>
