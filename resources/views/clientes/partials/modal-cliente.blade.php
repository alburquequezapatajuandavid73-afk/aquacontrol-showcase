{{--
    Modal de cliente (alta y edición) organizado en 3 pasos.
    Usa el estado Alpine definido en clientes/index.blade.php (clienteWizard).
--}}
<div class="fixed inset-0 z-50 overflow-y-auto"
    x-show="openModal"
    x-cloak
    style="display: none;"
    role="dialog"
    aria-modal="true"
    aria-labelledby="titulo-modal-cliente"
    data-testid="modal-cliente"
    x-effect="document.body.classList.toggle('overflow-hidden', openModal)"
    @keydown.escape.window="cerrarModalCliente()">

    <div class="flex min-h-full items-center justify-center p-3 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="cerrarModalCliente()" aria-hidden="true"></div>

        <div class="relative flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl"
            x-show="openModal"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="translate-y-3 opacity-0 sm:scale-95"
            x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="translate-y-0 opacity-100 sm:scale-100"
            x-transition:leave-end="translate-y-2 opacity-0 sm:scale-95">

            {{-- Cabecera --}}
            <header class="flex items-start justify-between gap-4 bg-gradient-to-r from-sky-700 via-cyan-600 to-teal-500 px-4 py-4 sm:px-7">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-white ring-1 ring-white/30">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-[10px] font-bold uppercase tracking-[.2em] text-white/75">Ficha comercial</p>
                        <h3 id="titulo-modal-cliente" class="truncate text-lg font-black leading-tight text-white sm:text-xl"
                            x-text="editMode ? 'Editar cliente' : 'Dar de alta un cliente'"></h3>
                        <p class="mt-0.5 truncate text-xs font-medium text-white/80">
                            <span x-text="editMode ? (cliente.nombre || 'Ficha del cliente') : 'Tres pasos para registrar la ficha'"></span>
                            <span class="mx-1 text-white/40">·</span>
                            <span x-text="'Paso ' + pasoCliente + ' de 3'"></span>
                        </p>
                    </div>
                </div>

                <button type="button"
                    @click="cerrarModalCliente()"
                    title="Cerrar (Esc)"
                    class="shrink-0 rounded-xl bg-white/15 p-2 text-white ring-1 ring-white/25 transition hover:bg-white/30 focus:outline-none focus:ring-4 focus:ring-white/30">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </header>

            <form :action="editMode && cliente.id ? '/clientes/' + cliente.id : '{{ route('clientes.store') }}'"
                method="POST"
                novalidate
                class="flex min-h-0 flex-1 flex-col"
                @submit="if (pasoCliente !== 3 || !validarClienteCompleto()) { $event.preventDefault(); if (pasoCliente !== 3) { siguientePasoCliente(); } }">
                @csrf
                <template x-if="editMode">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="cliente_id" :value="cliente.id || ''">

                {{-- Progreso por pasos --}}
                <nav class="border-b border-slate-200 bg-slate-50 px-4 py-3.5 sm:px-7" aria-label="Pasos del formulario">
                    <ol class="grid grid-cols-3 gap-2">
                        @foreach ([
                            ['titulo' => 'Identidad', 'ayuda' => 'Documento y nombre'],
                            ['titulo' => 'Despacho', 'ayuda' => 'Dirección y contacto'],
                            ['titulo' => 'Administración', 'ayuda' => 'Cobro y comprobante'],
                        ] as $paso)
                            <li>
                                <button type="button"
                                    @click="irAPasoCliente({{ $loop->iteration }})"
                                    :disabled="!pasoDesbloqueadoCliente({{ $loop->iteration }})"
                                    :aria-current="pasoCliente === {{ $loop->iteration }} ? 'step' : null"
                                    :title="!pasoDesbloqueadoCliente({{ $loop->iteration }}) ? 'Completa los pasos anteriores para acceder' : ''"
                                    class="flex w-full items-center gap-2 rounded-2xl border px-2 py-2 text-left transition disabled:cursor-not-allowed sm:px-3"
                                    :class="pasoCliente === {{ $loop->iteration }}
                                        ? 'border-cyan-500 bg-white shadow-sm ring-2 ring-cyan-500/30'
                                        : (pasoCliente > {{ $loop->iteration }} && pasoValidoCliente({{ $loop->iteration }})
                                            ? 'border-emerald-300 bg-emerald-50 hover:border-emerald-400'
                                            : (pasoDesbloqueadoCliente({{ $loop->iteration }})
                                                ? 'border-slate-200 bg-white hover:border-slate-300'
                                                : 'border-slate-200 bg-slate-100 opacity-60'))">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11px] font-black"
                                        :class="pasoCliente === {{ $loop->iteration }}
                                            ? 'bg-cyan-600 text-white'
                                            : (pasoCliente > {{ $loop->iteration }} && pasoValidoCliente({{ $loop->iteration }})
                                                ? 'bg-emerald-600 text-white'
                                                : 'bg-slate-200 text-slate-600')"
                                        x-text="pasoCliente > {{ $loop->iteration }} && pasoValidoCliente({{ $loop->iteration }}) ? '✓' : '{{ $loop->iteration }}'"></span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-[11px] font-black uppercase tracking-wider"
                                            :class="pasoCliente === {{ $loop->iteration }} ? 'text-cyan-700' : (pasoCliente > {{ $loop->iteration }} && pasoValidoCliente({{ $loop->iteration }}) ? 'text-emerald-700' : 'text-slate-500')">
                                            {{ $paso['titulo'] }}
                                        </span>
                                        <span class="hidden truncate text-[11px] font-medium text-slate-500 sm:block">{{ $paso['ayuda'] }}</span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ol>

                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-gradient-to-r from-sky-600 to-cyan-500 transition-all duration-300"
                            :style="'width:' + Math.round((pasoCliente / 3) * 100) + '%'"></div>
                    </div>
                </nav>

                {{-- Cuerpo desplazable --}}
                <div class="min-h-0 flex-1 overflow-y-auto bg-slate-50/60 px-4 py-5 sm:px-7" x-ref="cuerpoModalCliente">

                    {{-- Resumen de errores --}}
                    <div x-show="Object.keys(erroresCliente).length > 0" x-cloak role="alert" aria-live="polite" data-testid="resumen-errores-cliente"
                        class="mb-4 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-rose-700">
                        <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                        </svg>
                        <p class="text-xs font-semibold leading-5">Revisa los campos marcados en rojo antes de continuar.</p>
                    </div>

                    {{-- PASO 1: identidad --}}
                    <section x-show="pasoCliente === 1" x-cloak data-testid="paso-cliente-1" class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="text-sm font-black uppercase tracking-wider text-slate-800">Identidad del cliente</h4>
                                <p class="mt-1 text-xs font-medium text-slate-500">Define el tipo de documento y el nombre con el que se registrará en el sistema.</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-sky-700">Paso 1</span>
                        </div>

                        <div class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2">
                            <div>
                                <label for="cliente-tipo" class="field-label">Segmentación <span class="text-rose-500">*</span></label>
                                <select id="cliente-tipo" name="tipo_cliente" x-model="cliente.tipo_cliente"
                                    @change="if (erroresCliente.documento || erroresCliente.nombre || erroresCliente.tipo_cliente) validarPasoCliente(1)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="Persona">Persona natural (DNI)</option>
                                    <option value="Empresa">Persona jurídica (RUC)</option>
                                </select>
                                <p class="field-help">La longitud del documento cambia según la segmentación.</p>
                            </div>

                            <div>
                                <label for="cliente-documento" class="field-label">
                                    <span x-text="cliente.tipo_cliente === 'Empresa' ? 'Número de RUC' : 'Número de DNI'"></span>
                                    <span class="text-rose-500">*</span>
                                </label>
                                <input id="cliente-documento" type="text" name="documento" inputmode="numeric" autocomplete="off"
                                    x-ref="campo_documento"
                                    x-model="cliente.documento"
                                    :maxlength="cliente.tipo_cliente === 'Empresa' ? 11 : 8"
                                    :placeholder="cliente.tipo_cliente === 'Empresa' ? '11 dígitos' : '8 dígitos'"
                                    :aria-invalid="erroresCliente.documento ? 'true' : 'false'"
                                    @input="cliente.documento = $event.target.value.replace(/\D/g, ''); if (erroresCliente.documento) validarPasoCliente(1)"
                                    class="w-full rounded-xl border bg-white px-3.5 py-2.5 font-mono text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                    :class="erroresCliente.documento ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                <p class="field-error" x-show="erroresCliente.documento" x-text="erroresCliente.documento"></p>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="cliente-nombre" class="field-label">
                                    <span x-text="cliente.tipo_cliente === 'Empresa' ? 'Razón social' : 'Nombres y apellidos'"></span>
                                    <span class="text-rose-500">*</span>
                                </label>
                                <input id="cliente-nombre" type="text" name="nombre" autocomplete="off"
                                    x-ref="campo_nombre"
                                    x-model="cliente.nombre"
                                    @input="if (erroresCliente.nombre) validarPasoCliente(1)"
                                    :aria-invalid="erroresCliente.nombre ? 'true' : 'false'"
                                    :placeholder="cliente.tipo_cliente === 'Empresa' ? 'Ej. Agua Norte S.A.C.' : 'Ej. Juan Pérez Ramírez'"
                                    class="w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-normal placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                    :class="erroresCliente.nombre ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                <p class="field-error" x-show="erroresCliente.nombre" x-text="erroresCliente.nombre"></p>
                            </div>
                        </div>

                        <p class="text-[11px] font-medium text-slate-500">Los campos con <span class="font-black text-rose-500">*</span> son obligatorios para avanzar.</p>
                    </section>

                    {{-- PASO 2: despacho --}}
                    <section x-show="pasoCliente === 2" x-cloak data-testid="paso-cliente-2" class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-sm font-black uppercase tracking-wider text-slate-800">Despacho y cobertura</h4>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-slate-500">Opcional</span>
                                </div>
                                <p class="mt-1 text-xs font-medium text-slate-500">Datos de entrega. Si registras una dirección, necesitamos saber la zona para programar el reparto.</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-cyan-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-cyan-700">Paso 2</span>
                        </div>

                        <div class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2">
                            <div>
                                <label for="cliente-alias" class="field-label">Alias de la dirección</label>
                                <select id="cliente-alias" x-model="cliente.direccion_alias_tipo"
                                    @change="if (erroresCliente.direccion_alias) validarPasoCliente(2)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="Casa">Casa</option>
                                    <option value="Negocio">Negocio</option>
                                    <option value="Trabajo">Trabajo</option>
                                    <option value="Otro">Otro</option>
                                </select>
                                <input type="hidden" name="direccion_alias" :value="cliente.direccion_alias_tipo === 'Otro' ? (cliente.direccion_alias_personalizado || '') : cliente.direccion_alias_tipo">

                                <div x-show="cliente.direccion_alias_tipo === 'Otro'" x-cloak class="mt-2">
                                    <input id="cliente-alias-personalizado" type="text" x-model="cliente.direccion_alias_personalizado"
                                        x-ref="campo_alias" maxlength="50" placeholder="Ej. Sucursal Centro"
                                        :aria-invalid="erroresCliente.direccion_alias ? 'true' : 'false'"
                                        @input="if (erroresCliente.direccion_alias) validarPasoCliente(2)"
                                        class="w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-normal placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                        :class="erroresCliente.direccion_alias ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                    <p class="field-error" x-show="erroresCliente.direccion_alias" x-text="erroresCliente.direccion_alias"></p>
                                </div>
                            </div>

                            <div>
                                <label for="cliente-zona" class="field-label">Zona de reparto</label>
                                <select id="cliente-zona" name="zona_reparto_id" x-model="cliente.zona_reparto_id"
                                    x-ref="campo_zona"
                                    @change="if (cliente.zona_reparto_id) cliente.zona_sugerida = ''; if (erroresCliente.zona_sugerida || erroresCliente.zona_reparto_id) validarPasoCliente(2)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="">No encuentro mi zona</option>
                                    @foreach ($sedes as $sede)
                                        <optgroup label="{{ $sede->nombre }}">
                                            @foreach ($sede->zonas as $zona)
                                                <option value="{{ $zona->id }}">{{ $zona->nombre }} · {{ $zona->distrito }}{{ $zona->sector ? ' / '.$zona->sector : '' }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <p class="field-help">La sede, el distrito y el sector se completan desde la zona.</p>
                                <p class="field-error" x-show="erroresCliente.zona_reparto_id" x-text="erroresCliente.zona_reparto_id"></p>
                            </div>

                            <div class="sm:col-span-2" x-show="!cliente.zona_reparto_id" x-cloak>
                                <label for="cliente-zona-sugerida" class="field-label">Describe tu zona <span class="text-rose-500" x-show="cliente.direccion">*</span></label>
                                <input id="cliente-zona-sugerida" type="text" name="zona_sugerida" x-model="cliente.zona_sugerida"
                                    x-ref="campo_zona_sugerida" maxlength="150" placeholder="Ej. Urbanización Los Álamos, sector 3"
                                    :aria-invalid="erroresCliente.zona_sugerida ? 'true' : 'false'"
                                    @input="if (erroresCliente.zona_sugerida) validarPasoCliente(2)"
                                    class="w-full rounded-xl border bg-amber-50 px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-normal placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                    :class="erroresCliente.zona_sugerida ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-amber-300 focus:border-amber-500 focus:ring-amber-500/15'">
                                <p class="field-error" x-show="erroresCliente.zona_sugerida" x-text="erroresCliente.zona_sugerida"></p>
                                <p class="mt-1.5 text-[11px] font-semibold leading-5 text-amber-700">Quedará pendiente de clasificación y no podrá usarse para reparto hasta que administración la revise.</p>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="cliente-direccion" class="field-label">Dirección completa de entrega</label>
                                <input id="cliente-direccion" type="text" name="direccion" x-model="cliente.direccion"
                                    @input="if (erroresCliente.zona_sugerida) validarPasoCliente(2)"
                                    maxlength="255" placeholder="Ej. Av. Los Incas 450, oficina 302"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                <p class="field-error" x-show="erroresCliente.direccion" x-text="erroresCliente.direccion"></p>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="cliente-referencia" class="field-label">Referencia de ubicación</label>
                                <input id="cliente-referencia" type="text" name="referencia" x-model="cliente.referencia"
                                    maxlength="255" placeholder="Ej. Frente al parque zonal, puerta reja negra"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                <p class="field-error" x-show="erroresCliente.referencia" x-text="erroresCliente.referencia"></p>
                            </div>

                            <div>
                                <label for="cliente-telefono" class="field-label">Teléfono para llamadas</label>
                                <input id="cliente-telefono" type="tel" name="telefono" inputmode="numeric" autocomplete="off"
                                    x-ref="campo_telefono" x-model="cliente.telefono" maxlength="9" placeholder="987654321"
                                    :aria-invalid="erroresCliente.telefono ? 'true' : 'false'"
                                    @input="cliente.telefono = $event.target.value.replace(/\D/g, ''); if (cliente.whatsapp_mismo_telefono) cliente.telefono_whatsapp = cliente.telefono; if (erroresCliente.telefono) validarPasoCliente(2)"
                                    class="w-full rounded-xl border bg-white px-3.5 py-2.5 font-mono text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                    :class="erroresCliente.telefono ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                <p class="field-help">Número al que llamará el repartidor.</p>
                                <p class="field-error" x-show="erroresCliente.telefono" x-text="erroresCliente.telefono"></p>
                            </div>

                            <div>
                                <label for="cliente-telefono-whatsapp" class="field-label">Número de WhatsApp</label>
                                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600">
                                    <input type="checkbox" x-model="cliente.whatsapp_mismo_telefono"
                                        @change="if (cliente.whatsapp_mismo_telefono) { cliente.telefono_whatsapp = cliente.telefono; delete erroresCliente.telefono_whatsapp; } else { $nextTick(() => $refs.campo_telefono_whatsapp?.focus()); }"
                                        class="rounded border-slate-300 text-cyan-600 focus:ring-cyan-500">
                                    Usar el mismo número para WhatsApp
                                </label>
                                <input id="cliente-telefono-whatsapp" type="tel" name="telefono_whatsapp" inputmode="numeric" autocomplete="off"
                                    x-ref="campo_telefono_whatsapp" x-model="cliente.telefono_whatsapp" maxlength="9" placeholder="987654321"
                                    :disabled="cliente.whatsapp_mismo_telefono"
                                    :aria-invalid="erroresCliente.telefono_whatsapp ? 'true' : 'false'"
                                    @input="cliente.telefono_whatsapp = $event.target.value.replace(/\D/g, ''); if (erroresCliente.telefono_whatsapp) validarPasoCliente(2)"
                                    class="mt-2 w-full rounded-xl border bg-white px-3.5 py-2.5 font-mono text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:ring-4 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                                    :class="erroresCliente.telefono_whatsapp ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                <p class="field-help" x-show="cliente.whatsapp_mismo_telefono" x-cloak>Se usará el teléfono de llamadas.</p>
                                <p class="field-error" x-show="erroresCliente.telefono_whatsapp" x-text="erroresCliente.telefono_whatsapp"></p>
                            </div>

                            <div>
                                <label for="cliente-email" class="field-label">Correo electrónico</label>
                                <input id="cliente-email" type="email" name="email" autocomplete="off"
                                    x-ref="campo_email" x-model="cliente.email" placeholder="correo@empresa.com"
                                    :aria-invalid="erroresCliente.email ? 'true' : 'false'"
                                    @input="if (erroresCliente.email) validarPasoCliente(2)"
                                    class="w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition placeholder:font-normal placeholder:text-slate-400 focus:outline-none focus:ring-4"
                                    :class="erroresCliente.email ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300 focus:border-cyan-500 focus:ring-cyan-500/15'">
                                <p class="field-help">Si lo registras, enviaremos la invitación para la app del cliente.</p>
                                <p class="field-error" x-show="erroresCliente.email" x-text="erroresCliente.email"></p>
                            </div>
                        </div>
                    </section>

                    {{-- PASO 3: administración --}}
                    <section x-show="pasoCliente === 3" x-cloak data-testid="paso-cliente-3" class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="text-sm font-black uppercase tracking-wider text-slate-800">Administración y finanzas</h4>
                                <p class="mt-1 text-xs font-medium text-slate-500">Condiciones comerciales con las que se generarán los comprobantes del cliente.</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-teal-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-teal-700">Paso 3</span>
                        </div>

                        <div class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2">
                            <div>
                                <label for="cliente-condicion" class="field-label">Condición de pago <span class="text-rose-500">*</span></label>
                                <select id="cliente-condicion" name="condicion_pago" x-model="cliente.condicion_pago"
                                    @change="if (erroresCliente.condicion_pago) validarPasoCliente(3)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="Contado">Contado</option>
                                    <option value="Semanal">Semanal</option>
                                    <option value="Mensual">Mensual</option>
                                    <option value="Credito">Crédito</option>
                                </select>
                                <p class="field-error" x-show="erroresCliente.condicion_pago" x-text="erroresCliente.condicion_pago"></p>
                            </div>

                            <div>
                                <label for="cliente-comprobante" class="field-label">Comprobante predeterminado <span class="text-rose-500">*</span></label>
                                <select id="cliente-comprobante" name="comprobante_predeterminado" x-model="cliente.comprobante_predeterminado"
                                    @change="if (erroresCliente.comprobante_predeterminado) validarPasoCliente(3)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="Boleta">Boleta</option>
                                    <option value="Factura">Factura</option>
                                </select>
                                <p class="field-error" x-show="erroresCliente.comprobante_predeterminado" x-text="erroresCliente.comprobante_predeterminado"></p>
                            </div>

                            <div class="sm:col-span-2" x-show="editMode" x-cloak>
                                <label for="cliente-estado" class="field-label">Disponibilidad logística</label>
                                <select id="cliente-estado" name="estado" x-model="cliente.estado"
                                    @change="if (erroresCliente.estado) validarPasoCliente(3)"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-sm transition focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15">
                                    <option value="1">Habilitado para despachos e inventario</option>
                                    <option value="0">Deshabilitado / cuenta bloqueada</option>
                                </select>
                                <p class="field-error" x-show="erroresCliente.estado" x-text="erroresCliente.estado"></p>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="cliente-observaciones" class="field-label">Observaciones e instrucciones internas</label>
                                <textarea id="cliente-observaciones" name="observaciones" rows="3" x-model="cliente.observaciones"
                                    placeholder="Ej. Dejar los bidones en la oficina del supervisor."
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-4 focus:ring-cyan-500/15"></textarea>
                                <p class="field-error" x-show="erroresCliente.observaciones" x-text="erroresCliente.observaciones"></p>
                            </div>
                        </div>

                        <div class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-white px-3.5 py-3">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <p class="text-[11px] font-medium leading-5 text-slate-500">
                                La cuenta del cliente se crea sin contraseña. Si registras un correo, se enviará un enlace temporal de activación.
                            </p>
                        </div>
                    </section>
                </div>

                {{-- Pie de acciones --}}
                <footer class="flex flex-col gap-3 border-t border-slate-200 bg-white px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-7">
                    <p class="order-2 text-[11px] font-semibold leading-5 text-slate-500 sm:order-1">
                        <span class="hidden sm:inline">Paso <span x-text="pasoCliente"></span> de 3 · </span>
                        <span x-show="pasoCliente < 3">Completa los campos obligatorios para continuar.</span>
                        <span x-show="pasoCliente === 3" x-cloak>Verifica la información antes de guardar.</span>
                    </p>

                    <div class="order-1 flex flex-wrap items-center justify-end gap-2 sm:order-2">
                        <button type="button" @click="cerrarModalCliente()" class="btn-secondary">
                            Cancelar
                        </button>

                        <button type="button" x-show="pasoCliente > 1" x-cloak @click="retrocederPasoCliente()" class="btn-secondary">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                            Volver
                        </button>

                        <button type="button" x-show="pasoCliente < 3" @click="siguientePasoCliente()" class="btn-primary" data-testid="boton-continuar-cliente">
                            Continuar
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>

                        <button type="submit" x-show="pasoCliente === 3" x-cloak class="btn-primary" data-testid="boton-guardar-cliente">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            <span x-text="editMode ? 'Guardar cambios' : 'Registrar cliente'"></span>
                        </button>
                    </div>
                </footer>
            </form>
        </div>
    </div>
</div>
