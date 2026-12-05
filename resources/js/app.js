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
