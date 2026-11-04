<x-app-layout>
    @php
        $tipos = [
            \App\Models\MedioPagoEmpresa::YAPE => ['nombre' => 'Yape', 'descripcion' => 'Cobro mediante número móvil y código QR.', 'color' => '#c026d3'],
            \App\Models\MedioPagoEmpresa::PLIN => ['nombre' => 'Plin', 'descripcion' => 'Cobro mediante número móvil y código QR.', 'color' => '#7c3aed'],
            \App\Models\MedioPagoEmpresa::TRANSFERENCIA_BANCARIA => ['nombre' => 'Transferencia bancaria', 'descripcion' => 'Cuenta bancaria o CCI para transferencias.', 'color' => '#0284c7'],
        ];
        $prefijoError = static fn (string $tipo, string $campo): string => "medios.{$tipo}.{$campo}";
    @endphp

    <div class="mx-auto my-8 max-w-6xl px-4 sm:px-6">
        <div class="mb-8 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <div class="mb-2 flex items-center gap-2 text-[11px] font-black uppercase tracking-[0.18em] text-cyan-700">
                    <span class="h-2 w-2 rounded-full bg-cyan-500"></span>
                    Empresa · Configuración comercial
                </div>
                <h2 class="text-2xl font-black tracking-tight text-slate-900">Medios de cobro digitales</h2>
                <p class="mt-1 max-w-2xl text-xs font-medium text-slate-500">Define los datos que verá el cliente al elegir Yape, Plin o transferencia. La configuración es única para toda la empresa y esta pantalla no confirma pagos ni modifica pedidos.</p>
            </div>
            <a href="{{ route('empresa.edit') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-black text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50">
                <svg class="mr-2 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Volver a Empresa
            </a>
        </div>


        <div class="mb-6 rounded-3xl border border-sky-100 bg-sky-50/70 p-5 shadow-sm">
            <div class="flex items-start gap-3">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-sky-600 text-sm font-black text-white shadow-sm shadow-sky-200" aria-hidden="true">◈</span>
                <div class="min-w-0">
                    <p class="text-xs font-black uppercase tracking-wider text-sky-800">Configuración general de la empresa</p>
                    <p class="mt-1 max-w-3xl text-xs font-medium text-slate-600">
                        Estos datos se aplican a <strong class="text-slate-800">todos los clientes</strong>, sin importar la sede o zona de su dirección. Si más adelante necesitas cuentas distintas por local, se habilitará la configuración por sede.
                    </p>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs font-semibold text-rose-800">
                Revisa los datos marcados antes de guardar. Los medios activos necesitan la información mínima de cobro.
            </div>
        @endif

        <form action="{{ route('empresa.medios-cobro.update') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            @foreach ($tipos as $tipo => $meta)
                @php
                    $medio = $medios->get($tipo);
                    $activo = old("medios.{$tipo}.activo", $medio?->activo ?? false);
                    $valor = static fn (string $campo) => old("medios.{$tipo}.{$campo}", $medio?->{$campo});
                @endphp
                <section class="overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-lg shadow-slate-200/40">
                    <div class="flex flex-col gap-4 border-b border-slate-100 bg-slate-50/70 px-6 py-5 md:flex-row md:items-center md:justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-sm font-black" style="color: {{ $meta['color'] }}">{{ $loop->iteration }}</div>
                            <div>
                                <h3 class="text-base font-black text-slate-900">{{ $meta['nombre'] }}</h3>
                                <p class="mt-0.5 text-xs font-medium text-slate-500">{{ $meta['descripcion'] }}</p>
                            </div>
                        </div>
                        <label class="inline-flex cursor-pointer items-center self-start rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 shadow-sm">
                            <input type="hidden" name="medios[{{ $tipo }}][activo]" value="0">
                            <input type="checkbox" name="medios[{{ $tipo }}][activo]" value="1" @checked($activo) class="mr-2 h-4 w-4 rounded border-slate-300 text-cyan-600 focus:ring-cyan-500">
                            Habilitar para clientes
                        </label>
                    </div>

                    <div class="grid gap-5 p-6 lg:grid-cols-12">
                        <div class="space-y-4 lg:col-span-8">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">Titular de la cuenta</label>
                                    <input name="medios[{{ $tipo }}][titular]" value="{{ $valor('titular') }}" maxlength="255" placeholder="Ej.: AquaVida S.A.C. / Nombre del titular" class="w-full rounded-xl border @error($prefijoError($tipo, 'titular')) border-rose-400 @else border-slate-200 @enderror px-3 py-2.5 text-sm font-semibold text-slate-700 outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100">
                                    @error($prefijoError($tipo, 'titular')) <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                @if ($tipo !== \App\Models\MedioPagoEmpresa::TRANSFERENCIA_BANCARIA)
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">Número asociado</label>
                                        <input name="medios[{{ $tipo }}][numero_celular]" value="{{ $valor('numero_celular') }}" inputmode="tel" maxlength="20" placeholder="Ej.: 987 654 321" class="w-full rounded-xl border @error($prefijoError($tipo, 'numero_celular')) border-rose-400 @else border-slate-200 @enderror px-3 py-2.5 text-sm font-semibold text-slate-700 outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100">
                                        @error($prefijoError($tipo, 'numero_celular')) <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                @else
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">Banco</label>
                                        <input name="medios[{{ $tipo }}][banco]" value="{{ $valor('banco') }}" maxlength="100" placeholder="Ej.: BCP" class="w-full rounded-xl border @error($prefijoError($tipo, 'banco')) border-rose-400 @else border-slate-200 @enderror px-3 py-2.5 text-sm font-semibold text-slate-700 outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100">
                                        @error($prefijoError($tipo, 'banco')) <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                @endif
                            </div>

                            @if ($tipo === \App\Models\MedioPagoEmpresa::TRANSFERENCIA_BANCARIA)
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">Número de cuenta <span class="normal-case text-slate-400">(opcional si indicas CCI)</span></label>
                                        <input name="medios[{{ $tipo }}][numero_cuenta]" value="{{ $valor('numero_cuenta') }}" maxlength="80" placeholder="Cuenta bancaria" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 outline-none focus:border-sky-400 focus:ring-2 focus:ring-sky-100">
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">CCI <span class="normal-case text-slate-400">(opcional si indicas cuenta)</span></label>
                                        <input name="medios[{{ $tipo }}][cci]" value="{{ $valor('cci') }}" inputmode="numeric" maxlength="30" placeholder="Código interbancario" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 outline-none focus:border-sky-400 focus:ring-2 focus:ring-sky-100">
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label class="mb-1.5 block text-[11px] font-black uppercase tracking-wider text-slate-500">Indicaciones para el cliente <span class="normal-case text-slate-400">(opcional)</span></label>
                                <textarea name="medios[{{ $tipo }}][instrucciones]" rows="2" maxlength="500" placeholder="Ej.: Realiza el pago y registra el número de operación antes de enviar tu pedido." class="w-full resize-none rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-medium text-slate-700 outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-100">{{ $valor('instrucciones') }}</textarea>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-dashed border-slate-200 bg-slate-50 p-4 lg:col-span-4">
                            <div class="mb-3 flex items-center justify-between">
                                <p class="text-[11px] font-black uppercase tracking-wider text-slate-500">Código QR <span class="normal-case text-slate-400">(opcional)</span></p>
                                @if ($medio?->qr_path)
                                    <a href="{{ route('empresa.medios-cobro.qr', $medio) }}" target="_blank" class="text-[11px] font-black hover:underline" style="color: {{ $meta['color'] }}">Ver actual</a>
                                @endif
                            </div>
                            @if ($medio?->qr_path)
                                <img src="{{ route('empresa.medios-cobro.qr', $medio) }}" alt="QR actual de {{ $meta['nombre'] }}" class="mb-3 h-28 w-28 rounded-xl border border-slate-200 bg-white object-contain p-1">
                            @else
                                <div class="mb-3 flex h-28 w-28 items-center justify-center rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-400">Sin QR</div>
                            @endif
                            <input type="file" name="medios[{{ $tipo }}][qr]" accept="image/png,image/jpeg,image/webp" class="block w-full cursor-pointer text-[11px] text-slate-500 file:mr-2 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-800 file:px-3 file:py-2 file:text-[11px] file:font-black file:text-white hover:file:bg-slate-700">
                            <p class="mt-2 text-[10px] font-medium leading-relaxed text-slate-400">PNG, JPG o WebP. Máximo 2 MB. Se guarda de forma protegida y no se publica como archivo abierto.</p>
                            @error($prefijoError($tipo, 'qr')) <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>
            @endforeach

            <div class="sticky bottom-4 z-10 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-xl shadow-slate-300/30 backdrop-blur sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs font-medium text-slate-500">La app móvil mostrará estos datos en el checkout. Solo activa un medio cuando su información sea correcta.</p>
                <button type="submit" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-slate-900 px-5 py-3 text-xs font-black text-white shadow-lg shadow-slate-300 transition hover:bg-cyan-700">
                    <svg class="mr-2 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Guardar medios de cobro
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
