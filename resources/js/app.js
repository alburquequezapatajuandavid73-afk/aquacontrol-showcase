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
