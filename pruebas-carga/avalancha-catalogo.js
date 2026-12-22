// Prueba de carga: avalancha contra la API pública del catálogo mientras un usuario legítimo usa el
// backend. Comprueba que una sobrecarga en un servicio no se propaga a los demás, que comparten el
// mismo servidor PostgreSQL (límite de conexiones por servicio y procesos de Apache acotados).
//
// La avalancha va directa a catalogo-service por la red interna, sin pasar por el gateway: simula un
// ataque distribuido desde muchas IP, donde el límite por IP del gateway no ayuda.
//
// Uso (con el sistema levantado; ver pruebas-carga/README.md):
//   docker run --rm --network tourismcloud_interna -v "${PWD}/pruebas-carga:/scripts" \
//       grafana/k6:0.54.0 run /scripts/avalancha-catalogo.js
// Línea base sin avalancha: añade -e AVALANCHA=no
// En la nube (Job de Cloud Run en la VPC): GATEWAY es la URL pública, CATALOGO la URL interna del catálogo y
// SONDEO_PASSWORD la contraseña de demostración (secreto demo-password); ver docs/migracion/manual-de-despliegue.md.

import http from 'k6/http';
import { check } from 'k6';
import { Rate, Trend } from 'k6/metrics';

const GATEWAY = __ENV.GATEWAY || 'http://gateway';
const CATALOGO = __ENV.CATALOGO || 'http://catalogo:8080';
const CON_AVALANCHA = (__ENV.AVALANCHA || 'si') !== 'no';
const USUARIOS_AVALANCHA = Number(__ENV.VUS || 150);
const SONDEO_EMAIL = __ENV.SONDEO_EMAIL || 'admin@tourismcloud.test';
const SONDEO_PASSWORD = __ENV.SONDEO_PASSWORD || 'password';

const sondeoLogin = new Trend('sondeo_login_ms', true);
const sondeoPanel = new Trend('sondeo_panel_ms', true);
const sondeoExitoso = new Rate('sondeo_exitoso');
const avalanchaAtendida = new Rate('avalancha_atendida');

const escenarios = {
    // Un administrador inicia sesión y abre el panel de usuarios cada 4 s (15 por minuto, dentro del
    // límite de autenticación del gateway). Solo usa la base de datos del backend.
    sondeo_backend: {
        executor: 'constant-arrival-rate',
        rate: 15,
        timeUnit: '1m',
        duration: '80s',
        preAllocatedVUs: 4,
        exec: 'sondeo',
    },
};

if (CON_AVALANCHA) {
    escenarios.avalancha_catalogo = {
        executor: 'constant-vus',
        vus: USUARIOS_AVALANCHA,
        duration: '60s',
        startTime: '10s',
        exec: 'avalancha',
    };
}

export const options = {
    scenarios: escenarios,
    thresholds: {
        // El usuario legítimo del backend no debe notar la avalancha contra el catálogo.
        sondeo_exitoso: ['rate>0.99'],
        sondeo_login_ms: ['p(95)<2000'],
        sondeo_panel_ms: ['p(95)<2000'],
    },
    summaryTrendStats: ['avg', 'med', 'p(95)', 'max'],
};

// Búsqueda con ILIKE sobre nombre y descripción: la consulta pública más costosa del catálogo.
export function avalancha() {
    const respuesta = http.get(`${CATALOGO}/api/catalogo/atractivos?busqueda=a&page=${1 + Math.floor(Math.random() * 3)}`, {
        tags: { tipo: 'avalancha' },
        timeout: '30s',
    });
    avalanchaAtendida.add(respuesta.status === 200);
}

export function sondeo() {
    const jar = new http.CookieJar();
    const parametros = { jar, tags: { tipo: 'sondeo' } };

    const formulario = http.get(`${GATEWAY}/login`, parametros);
    const token = formulario.html().find('input[name=_token]').attr('value');
    const login = http.post(`${GATEWAY}/login`, {
        _token: token,
        email: SONDEO_EMAIL,
        password: SONDEO_PASSWORD,
    }, { ...parametros, redirects: 0 });
    sondeoLogin.add(login.timings.duration);

    const panel = http.get(`${GATEWAY}/admin/usuarios`, parametros);
    sondeoPanel.add(panel.timings.duration);

    sondeoExitoso.add(check(null, {
        'login correcto': () => login.status === 302 && String(login.headers.Location).endsWith('/admin/usuarios'),
        'panel de usuarios disponible': () => panel.status === 200,
    }));
}
