const LEAFLET_VERSION = '1.9.4';
const LEAFLET_CSS = `https://unpkg.com/leaflet@${LEAFLET_VERSION}/dist/leaflet.css`;
const LEAFLET_JS = `https://unpkg.com/leaflet@${LEAFLET_VERSION}/dist/leaflet.js`;

function cargarLeaflet() {
    if (window.__leafletLoading) return window.__leafletLoading;

    const estilos = new Promise((resolve, reject) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = LEAFLET_CSS;
        link.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
        link.crossOrigin = 'anonymous';
        link.onload = resolve;
        link.onerror = () => reject(new Error('No se pudieron cargar los estilos seguros del mapa.'));
        document.head.appendChild(link);
    });

    const libreria = window.L ? Promise.resolve(window.L) : new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = LEAFLET_JS;
        script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
        script.crossOrigin = 'anonymous';
        script.onload = () => resolve(window.L);
        script.onerror = () => reject(new Error('No se pudo cargar el componente del mapa.'));
        document.head.appendChild(script);
    });

    window.__leafletLoading = Promise.all([estilos, libreria]).then(([, L]) => L);
    return window.__leafletLoading;
}

window.territorioConfiguracion = (configuracion, contextoAnterior = null, datosAnteriores = {}) => ({
    sedeModal: false,
    zonaModal: false,
    sedeForm: {},
    zonaForm: {},
    inicializar() {
        if (!contextoAnterior) return;
        const [tipo, id] = contextoAnterior.split(':');
        if (tipo === 'sede') {
            this.abrirSede(id === 'new' ? null : configuracion.sedes.find((item) => String(item.id) === id), datosAnteriores);
        }
        if (tipo === 'zona') {
            this.abrirZona(id === 'new' ? null : configuracion.zonas.find((item) => String(item.id) === id), datosAnteriores.sede_id || configuracion.sedeSeleccionada, datosAnteriores);
        }
    },
    abrirSede(sede = null, anteriores = null) {
        const base = sede || {
            id: null, action: configuracion.sedeStore, codigo: '', nombre: '', direccion: '', distrito: '',
            latitud: '', longitud: '', es_principal: configuracion.sedes.length === 0,
        };
        this.sedeForm = {
            ...base,
            ...(anteriores || {}),
            es_principal: anteriores
                ? ['1', 1, true, 'true'].includes(anteriores.es_principal)
                : Boolean(base.es_principal),
        };
        this.sedeModal = true;
        this.$nextTick(() => window.dispatchEvent(new CustomEvent('territory-picker:update', {
            detail: { id: 'sede-picker', latitud: this.sedeForm.latitud, longitud: this.sedeForm.longitud },
        })));
    },
    cerrarSede() { this.sedeModal = false; },
    abrirZona(zona = null, sedeId = null, anteriores = null) {
        const base = zona || {
            id: null, action: configuracion.zonaStore,
            sede_id: sedeId || configuracion.sedeSeleccionada || configuracion.sedes.find((item) => item.es_principal)?.id || '',
            codigo: '', nombre: '', distrito: '', sector: '', prioridad_operativa: 'NORMAL',
            latitud: '', longitud: '', radio_cobertura_km: '',
        };
        this.zonaForm = { ...base, ...(anteriores || {}), sede_id: Number(anteriores?.sede_id || base.sede_id) };
        this.zonaModal = true;
        this.$nextTick(() => window.dispatchEvent(new CustomEvent('territory-picker:update', {
            detail: { id: 'zona-picker', latitud: this.zonaForm.latitud, longitud: this.zonaForm.longitud },
        })));
    },
    cerrarZona() { this.zonaModal = false; },
});

async function iniciarSelectorTerritorial(elemento) {
    const L = await cargarLeaflet();
    const mapa = L.map(elemento, { zoomControl: true }).setView([-9.19, -75.0152], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(mapa);

    const latitudInput = document.getElementById(elemento.dataset.latInput);
    const longitudInput = document.getElementById(elemento.dataset.lngInput);
    const texto = document.querySelector(`[data-territory-coordinates="${elemento.id}"]`);
    let marcador = null;

    const establecer = (latitud, longitud, centrar = true) => {
        const lat = Number(latitud);
        const lng = Number(longitud);
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || latitud === '' || longitud === '') {
            if (marcador) { mapa.removeLayer(marcador); marcador = null; }
            if (texto) texto.textContent = 'Sin ubicación seleccionada';
            return;
        }
        if (!marcador) marcador = L.marker([lat, lng], { draggable: true }).addTo(mapa);
        else marcador.setLatLng([lat, lng]);
        if (centrar) mapa.setView([lat, lng], 16);
        latitudInput.value = lat.toFixed(7);
        longitudInput.value = lng.toFixed(7);
        latitudInput.dispatchEvent(new Event('input', { bubbles: true }));
        longitudInput.dispatchEvent(new Event('input', { bubbles: true }));
        if (texto) texto.textContent = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
        marcador.off('dragend').on('dragend', (evento) => establecer(evento.target.getLatLng().lat, evento.target.getLatLng().lng, false));
    };

    mapa.on('click', (evento) => establecer(evento.latlng.lat, evento.latlng.lng, false));
    window.addEventListener('territory-picker:update', (evento) => {
        if (evento.detail?.id !== elemento.id) return;
        window.setTimeout(() => {
            mapa.invalidateSize();
            establecer(evento.detail.latitud, evento.detail.longitud);
        }, 120);
    });
    document.querySelector(`[data-territory-geolocate="${elemento.id}"]`)?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            if (texto) texto.textContent = 'El navegador no permite consultar la ubicación.';
            return;
        }
        if (texto) texto.textContent = 'Obteniendo ubicación…';
        navigator.geolocation.getCurrentPosition(
            (posicion) => establecer(posicion.coords.latitude, posicion.coords.longitude),
            () => { if (texto) texto.textContent = 'No se pudo obtener la ubicación. Selecciónala en el mapa.'; },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    });
}

const escapar = (valor) => String(valor ?? '').replace(/[&<>'"]/g, (caracter) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
}[caracter]));

const iniciales = (nombre) => String(nombre ?? '?')
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((parte) => parte.charAt(0))
    .join('')
    .toUpperCase() || '?';

function etiquetaSenal(senal) {
    return {
        reciente: ['Ubicación reciente', '#059669'],
        atrasada: ['Ubicación atrasada', '#d97706'],
        sin_senal: ['Sin señal reciente', '#dc2626'],
        sin_ubicacion: ['Aún sin ubicación', '#64748b'],
    }[senal] || ['Sin información', '#64748b'];
}

async function iniciarMapa(elemento) {
    const L = await cargarLeaflet();
    const mapa = L.map(elemento.querySelector('[data-map-canvas]'), { zoomControl: true }).setView([-9.19, -75.0152], 5);
    L.tileLayer(elemento.dataset.tilesUrl, {
        attribution: elemento.dataset.attribution,
        maxZoom: 19,
    }).addTo(mapa);

    const capa = L.layerGroup().addTo(mapa);
    const lista = elemento.querySelector('[data-map-list]');
    const estado = elemento.querySelector('[data-map-status]');
    const resumen = elemento.querySelector('[data-map-summary]');
    const endpoint = new URL(elemento.dataset.endpoint, window.location.origin);
    const sede = elemento.dataset.sede;
    const repartidor = elemento.dataset.repartidor;
    if (sede) endpoint.searchParams.set('sede_id', sede);
    if (repartidor) endpoint.searchParams.set('repartidor_id', repartidor);

    let primeraCarga = true;
    let cargando = false;
    let limitesActuales = [];

    const actualizar = async () => {
        if (cargando) return;
        cargando = true;
        estado.textContent = 'Actualizando…';
        try {
            const respuesta = await fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!respuesta.ok) throw new Error('No fue posible consultar las rutas.');
            const payload = await respuesta.json();
            const rutas = payload.data || [];
            capa.clearLayers();
            lista.innerHTML = '';
            const limites = [];
            let conSenal = 0;

            rutas.forEach((ruta) => {
                const [textoSenal, color] = etiquetaSenal(ruta.senal);
                if (ruta.senal === 'reciente') conSenal += 1;

                const zonas = Array.isArray(ruta.zonas) && ruta.zonas.length ? ruta.zonas.join(' · ') : 'Sin zonas asignadas';
                const totalPedidos = Number(ruta.total_pedidos || 0);
                const pendientes = Number(ruta.pedidos_pendientes || 0);
                const completados = Math.max(0, totalPedidos - pendientes);
                const avance = totalPedidos > 0 ? Math.round((completados / totalPedidos) * 100) : 0;
                const minutos = ruta.minutos_sin_actualizar;
                const actualizado = minutos === null || minutos === undefined
                    ? 'Sin actualizar'
                    : (Number(minutos) <= 0 ? 'Ahora' : `Hace ${Number(minutos)} min`);

                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'group w-full overflow-hidden rounded-2xl border border-white/10 bg-white/[.04] text-left transition hover:border-cyan-400/60 hover:bg-white/[.08]';
                item.setAttribute('aria-label', `Centrar ${ruta.repartidor} en el mapa`);
                item.innerHTML = `
                    <div class="flex items-start gap-2.5 p-3">
                        <span class="relative grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-slate-800 text-[11px] font-black text-cyan-300 ring-1 ring-white/10">
                            ${escapar(iniciales(ruta.repartidor))}
                            <span class="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full ring-2 ring-slate-900" style="background:${color}"></span>
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <strong class="truncate text-xs font-black text-white">${escapar(ruta.repartidor)}</strong>
                                <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[8px] font-black uppercase tracking-wide" style="background:${color}22;color:${color}">${textoSenal}</span>
                            </div>

                            <p class="mt-0.5 truncate text-[9px] font-semibold text-slate-400">
                                Lote #${escapar(ruta.id)} · ${escapar(ruta.vehiculo_placa || 'Sin placa')}
                            </p>

                            <p class="truncate text-[9px] text-slate-500" title="${escapar(zonas)}">
                                ${escapar(ruta.sede || 'Sin sede')} · ${escapar(zonas)}
                            </p>
                        </div>
                    </div>

                    <div class="border-t border-white/5 px-3 py-2">
                        <div class="flex items-center justify-between gap-2 text-[9px] font-semibold text-slate-400">
                            <span>${pendientes}/${totalPedidos} pendientes</span>
                            <span style="color:${color}">${actualizado}</span>
                        </div>

                        <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full transition-all" style="width:${avance}%;background:${color}"></div>
                        </div>

                        <div class="mt-1 flex items-center justify-between text-[8px] font-bold uppercase tracking-wide text-slate-500">
                            <span>${avance}% completado</span>
                            <span class="text-cyan-300 opacity-0 transition group-hover:opacity-100">Centrar →</span>
                        </div>
                    </div>
                `;
                lista.appendChild(item);

                const recorrido = ruta.recorrido || [];
                if (recorrido.length > 1) {
                    const puntos = recorrido.map((punto) => [punto.latitud, punto.longitud]);
                    L.polyline(puntos, { color, weight: 4, opacity: .7 }).addTo(capa);
                    limites.push(...puntos);
                }
                if (ruta.ultima_ubicacion) {
                    const punto = [ruta.ultima_ubicacion.latitud, ruta.ultima_ubicacion.longitud];
                    limites.push(punto);
                    const precision = Number(ruta.ultima_ubicacion.precision_metros || 0);
                    if (precision > 0) {
                        L.circle(punto, { radius: precision, color, weight: 1, opacity: .35, fillColor: color, fillOpacity: .08 }).addTo(capa);
                    }
                    const capturado = ruta.ultima_ubicacion.capturado_at
                        ? new Date(ruta.ultima_ubicacion.capturado_at).toLocaleString('es-PE')
                        : 'Sin hora';
                    const marcador = L.circleMarker(punto, { radius: 9, color: '#fff', weight: 3, fillColor: color, fillOpacity: 1 })
                        .bindPopup(`<strong>${escapar(ruta.repartidor)}</strong><br>Lote #${ruta.id}<br>${textoSenal}<br><small>${escapar(ruta.sede || 'Sin sede')}<br>${escapar(capturado)}${precision > 0 ? `<br>Precisión aproximada: ${Math.round(precision)} m` : ''}</small>`)
                        .addTo(capa);
                    item.addEventListener('click', () => { mapa.setView(punto, 16); marcador.openPopup(); });
                }
                (ruta.pedidos || []).filter((pedido) => pedido.latitud !== null && pedido.longitud !== null).forEach((pedido) => {
                    const destino = [pedido.latitud, pedido.longitud];
                    limites.push(destino);
                    const entregado = pedido.estado === 'entregado';
                    L.circleMarker(destino, { radius: 5, color: entregado ? '#059669' : '#2563eb', fillColor: '#fff', fillOpacity: 1 })
                        .bindPopup(`<strong>${escapar(pedido.codigo)}</strong><br>${escapar(pedido.direccion)}<br><small>${entregado ? 'Entregado' : 'Pendiente en ruta'}</small>`)
                        .addTo(capa);
                });
            });

            if (rutas.length === 0) lista.innerHTML = '<div class="rounded-2xl border border-dashed border-white/15 bg-white/[.03] p-5 text-center text-xs font-semibold text-slate-400">No hay lotes en ruta con estos filtros.</div>';
            limitesActuales = limites;
            resumen.textContent = `${rutas.length} ruta(s) · ${conSenal} con ubicación reciente`;
            estado.textContent = `Actualizado ${new Date(payload.meta?.actualizado_at || Date.now()).toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' })}`;
            if (primeraCarga && limites.length) mapa.fitBounds(limites, { padding: [30, 30], maxZoom: 16 });
            primeraCarga = false;
        } catch (error) {
            estado.textContent = error.message;
        } finally {
            cargando = false;
        }
    };

    elemento.querySelector('[data-map-refresh]').addEventListener('click', actualizar);
    elemento.querySelector('[data-map-fit]')?.addEventListener('click', () => {
        if (limitesActuales.length) {
            mapa.fitBounds(limitesActuales, { padding: [40, 40], maxZoom: 16 });
            return;
        }

        mapa.setView([-9.19, -75.0152], 5);
    });
    window.addEventListener('reparto-map-visible', () => setTimeout(() => mapa.invalidateSize(), 100));
    await actualizar();
    window.setInterval(() => {
        if (document.visibilityState === 'visible') actualizar();
    }, Math.max(30, Number(elemento.dataset.refresh || 60)) * 1000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') actualizar();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-confirm-territory]').forEach((formulario) => {
        formulario.addEventListener('submit', async (evento) => {
            if (formulario.dataset.confirmed === 'true') return;
            evento.preventDefault();
            const accion = formulario.dataset.actionLabel || 'actualizar';
            const nombre = formulario.dataset.name || 'este registro';
            const resultado = await window.Swal.fire({
                title: `¿${accion.charAt(0).toUpperCase()}${accion.slice(1)} ${nombre}?`,
                text: accion === 'desactivar'
                    ? 'Se conservará el historial. La acción se bloqueará si existen operaciones activas.'
                    : 'El registro volverá a estar disponible para la operación.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: `Sí, ${accion}`,
                cancelButtonText: 'Cancelar',
                confirmButtonColor: accion === 'desactivar' ? '#e11d48' : '#0284c7',
                reverseButtons: true,
            });
            if (resultado.isConfirmed) {
                formulario.dataset.confirmed = 'true';
                formulario.requestSubmit();
            }
        });
    });

    document.querySelectorAll('[data-territory-picker]').forEach((elemento) => {
        iniciarSelectorTerritorial(elemento).catch((error) => {
            elemento.innerHTML = `<div class="grid h-full place-items-center p-5 text-center text-xs text-rose-600">${escapar(error.message)}</div>`;
        });
    });
    document.querySelectorAll('[data-reparto-map]').forEach((elemento) => {
        iniciarMapa(elemento).catch((error) => {
            const estado = elemento.querySelector('[data-map-status]');
            if (estado) estado.textContent = error.message;
        });
    });
});
