import './bootstrap';

// Iconos servidos desde el build local: evita el CSS bloqueante de CDN y una
// conexión externa en cada navegación entre módulos. La interfaz solo usa el
// estilo sólido, así que no se cargan fuentes de marcas ni regular.
import '@fortawesome/fontawesome-free/css/fontawesome.min.css';
import '@fortawesome/fontawesome-free/css/solid.min.css';

import Alpine from 'alpinejs';
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import './reparto-map';

window.Alpine = Alpine;
window.Swal = Swal;

Alpine.start();
