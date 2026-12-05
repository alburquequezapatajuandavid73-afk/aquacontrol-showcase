import './bootstrap';

// Iconos servidos desde el build local: evita el CSS bloqueante de CDN y una
// conexión externa en cada navegación entre módulos. La interfaz solo usa el
// estilo sólido, así que no se cargan fuentes de marcas ni regular.
import '@fortawesome/fontawesome-free/css/fontawesome.min.css';
import '@fortawesome/fontawesome-free/css/solid.min.css';

import Alpine from 'alpinejs';
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import * as Turbo from '@hotwired/turbo';
import './reparto-map';

window.Alpine = Alpine;
window.Swal = Swal;

Alpine.start();

// Fase 1 · Frontend agilidad (sin tocar controladores/servicios ni flujos):
// Hotwire Turbo convierte la navegación en frames parciales y cachea; el
// `<turbo-frame id="main">` sólo reemplaza el contenido, y `#sidebar`
// `data-turbo-permanent` NO se re-renderiza ni se re-descarga al cambiar de
// módulo. Todo el HTML/CSS/JS es el mismo; no cambia lógica de servidor.
// `data-turbo="false"` en un enlace/formulario fuerza recarga completa (opt-out
// reversible). `@hotwired/turbo` no cambia reglas, métodos ni respuestas.
Turbo.start();

// Ciclo de vida unificado: MPA inicial + Turbo `turbo:load`/`turbo:render`.
// Re-inicializa widgets/notificaciones en `app:page-ready` sin recargar.
function appPageReady(source) {
    const run = () => {
        // Re-inicializa widgets visibles sin recargar. Las funciones viven en
        // `window` para sobrevivir a la restauración de caché de Turbo.
        try {
            if (document.getElementById('banner-notificaciones') && typeof window.refrescarAlertas === 'function') {
                window.refrescarAlertas();
            }
        } catch (_) { /* noop */ }
        try {
            if (document.getElementById('contenedor-barras') && typeof window.cargarGraficoVentas === 'function') {
                window.cargarGraficoVentas(6);
            }
        } catch (_) { /* noop */ }
        try { document.dispatchEvent(new CustomEvent('app:page-ready', { detail: { source } })); } catch (_) { /* noop */ }
    };
    if (typeof requestAnimationFrame === 'function') {
        requestAnimationFrame(run);
    } else {
        run();
    }
}
document.addEventListener('DOMContentLoaded', () => appPageReady('DOMContentLoaded'));
document.addEventListener('turbo:load', () => appPageReady('turbo:load'));
document.addEventListener('turbo:render', () => appPageReady('turbo:render'));
document.addEventListener('turbo:frame-load', () => appPageReady('turbo:frame-load'));

// No cachear widgets que se reconstruyen con JS: se repintan en cada carga.
document.addEventListener('turbo:before-cache', () => {
    const barras = document.getElementById('contenedor-barras');
    if (barras) barras.innerHTML = '';
});


// `#sidebar` `data-turbo-permanent` no se re-renderiza; pero la "sombra"
// activa (`aria-current` + clases + icono + punto) debe pasar al módulo
// presionado. Sincronizamos SOLO los enlaces desde la respuesta del servidor
// (que ya renderiza `request()->routeIs(...)` correctamente) sin recargar el
// sidebar ni tocar lógica. Clave = `href` (route-generated, idéntico).
function syncSidebarActive(newBody) {
    const sidebar = document.querySelector('#sidebar');
    const incomingSidebar = newBody && newBody.querySelector ? newBody.querySelector('#sidebar') : null;
    if (!sidebar || !incomingSidebar) return;

    const currentLinks = Array.from(sidebar.querySelectorAll('nav a[href]'));
    const incomingByHref = new Map();
    incomingSidebar.querySelectorAll('nav a[href]').forEach((a) => incomingByHref.set(a.getAttribute('href'), a));

    currentLinks.forEach((a) => {
        const inc = incomingByHref.get(a.getAttribute('href'));
        if (!inc) return;
        // Reemplazar el enlace por el renderizado por el servidor para esta ruta.
        const replacement = inc.cloneNode(true);
        a.replaceWith(replacement);
    });
}

document.addEventListener('turbo:before-render', (event) => {
    try { syncSidebarActive(event.detail && event.detail.newBody); } catch (_) { /* no bloquear navegación */ }
});

// Scroll del sidebar (`<nav class="custom-scrollbar flex-1 overflow-y-auto">`):
// con `data-turbo-permanent` no debe volver al inicio al cambiar de módulo.
// Persistimos `scrollTop` y lo restauramos; NO se re-renderiza el sidebar.
const SIDEBAR_NAV_SEL = '#sidebar nav';
const SIDEBAR_SCROLL_KEY = 'sidebar:scrollTop';

function sidebarNav() { return document.querySelector(SIDEBAR_NAV_SEL); }
function saveSidebarScroll() {
    const nav = sidebarNav();
    if (!nav) return;
    try { sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(nav.scrollTop)); } catch (_) { /* noop */ }
}
function savedSidebarScrollTop() {
    try { const v = sessionStorage.getItem(SIDEBAR_SCROLL_KEY); return v ? parseFloat(v) : 0; } catch (_) { return 0; }
}
function restoreSidebarScroll() {
    const nav = sidebarNav();
    if (!nav) return;
    const top = savedSidebarScrollTop();
    try { nav.scrollTop = top; } catch (_) { /* noop */ }
    if (typeof requestAnimationFrame === 'function') requestAnimationFrame(() => { try { nav.scrollTop = top; } catch (_) {} });
}

document.addEventListener('turbo:before-render', saveSidebarScroll);
document.addEventListener('turbo:before-cache', saveSidebarScroll);
document.addEventListener('turbo:render', restoreSidebarScroll);
document.addEventListener('turbo:load', restoreSidebarScroll);
document.addEventListener('turbo:frame-load', restoreSidebarScroll);
document.addEventListener('DOMContentLoaded', restoreSidebarScroll);
window.addEventListener('pagehide', saveSidebarScroll);
window.addEventListener('beforeunload', saveSidebarScroll);
document.addEventListener('scroll', (event) => {
    const t = event.target;
    if (t && t.matches && t.matches(SIDEBAR_NAV_SEL)) saveSidebarScroll();
}, true);

// No perder scroll al reemplazar enlaces dentro del `<nav>`.
(function hookSyncSidebarScroll() {
    const orig = syncSidebarActive;
    syncSidebarActive = function (newBody) { // eslint-disable-line no-global-assign
        const nav = sidebarNav();
        const top = nav ? nav.scrollTop : savedSidebarScrollTop();
        orig(newBody);
        try {
            const n = sidebarNav();
            if (n) {
                n.scrollTop = top;
                if (typeof requestAnimationFrame === 'function') requestAnimationFrame(() => { try { n.scrollTop = top; } catch (_) {} });
            }
        } catch (_) { /* noop */ }
        saveSidebarScroll();
    };
})();
