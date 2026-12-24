// Genera la colección de Postman a partir de los contratos OpenAPI de docs/api.
//
//   node pruebas-api/generar-coleccion.mjs
//   (sin Node: docker run --rm -v "${PWD}:/app" -w /app node:22-alpine node pruebas-api/generar-coleccion.mjs)
//
// La colección tiene dos partes:
//   · «Flujo de demostración»: recorrido ordenado con aserciones (código, contrato y tiempo de respuesta).
//   · Una carpeta por servicio con todas sus operaciones, para explorarlas una a una desde Postman.
// Las peticiones a los microservicios se firman en el script de la colección (identidad firmada, JWT HS256),
// igual que lo hace el backend. Regenerar la colección cada vez que cambie un contrato.

import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '..');
const contratos = Object.fromEntries(['catalogo-service', 'itinerary-service', 'ai-service', 'backend'].map(
    (nombre) => [nombre, JSON.parse(readFileSync(join(raiz, 'docs/api', `${nombre}.openapi.json`), 'utf8'))],
));

const BASES = {
    'catalogo-service': '{{catalogoUrl}}',
    'itinerary-service': '{{itineraryUrl}}',
    'ai-service': '{{aiUrl}}',
    backend: '{{gatewayUrl}}',
};

// ─── Scripts de la colección (se serializan con toString: se ejecutan en Postman, no aquí) ────────────────

/* global pm, CryptoJS */
function firmarIdentidad() {
    const nombre = pm.info.requestName;
    const hoy = new Date();
    const fecha = (dias) => new Date(hoy.getTime() + dias * 86400000).toISOString().slice(0, 10);
    pm.variables.set('fechaInicio', fecha(30));
    pm.variables.set('fechaFin', fecha(31));

    if (!pm.request.headers.has('Accept')) {
        pm.request.headers.upsert({ key: 'Accept', value: 'application/json' });
    }

    const servicios = {
        catalogoUrl: { aud: 'tourismcloud-catalogo', kid: 'catalogo-v1', secreto: 'catalogoSecreto', org: true },
        itineraryUrl: { aud: 'tourismcloud-itinerary', kid: 'itinerary-v1', secreto: 'itinerarySecreto', org: true },
        aiUrl: { aud: 'tourismcloud-ai', kid: 'ai-v1', secreto: 'aiSecreto', org: true },
    };
    // Cuentas del seeder del backend (BackendSeeder).
    const identidades = {
        operador: { sub: '1', rol: 'operador_turistico', org: '1' },
        proveedor: { sub: '2', rol: 'proveedor', org: '1' },
        administrador: { sub: '3', rol: 'administrador', org: '1' },
        plataforma: { sub: '9', rol: 'administrador_plataforma', org: null },
        turista: { sub: '4', rol: 'turista', org: null },
        // Agencia Andes (organización 2) y una segunda turista: atacan recursos de Antonella (organización 1).
        operadorAndes: { sub: '7', rol: 'operador_turistico', org: '2' },
        proveedorAndes: { sub: '8', rol: 'proveedor', org: '2' },
        administradorAndes: { sub: '99', rol: 'administrador', org: '2' },
        otraTurista: { sub: '5', rol: 'turista', org: null },
    };

    const url = new (require('postman-collection').Url)(pm.variables.replaceIn(pm.request.url.toString()));
    const destino = url.toString();
    const clave = Object.keys(servicios).find((variable) => {
        const base = (pm.variables.get(variable) || '').replace(/\/$/, '');
        return base !== '' && destino.startsWith(base + '/');
    });
    const ruta = url.getPathWithQuery();
    const esPublica = /^\/api\/catalogo\//.test(ruta) && pm.request.method === 'GET';
    if (!clave || esPublica || nombre.includes('[sin firma]')) {
        return;
    }
    if (nombre.includes('[firma reutilizada]')) {
        pm.request.headers.upsert({ key: 'Authorization', value: 'Bearer ' + pm.collectionVariables.get('ultimoToken') });
        return;
    }

    const servicio = servicios[clave];
    const forzada = (nombre.match(/\[como (\w+)\]/) || [])[1];
    const rol = forzada
        || (/^\/api\/operador\//.test(ruta) ? 'operador'
            : /^\/api\/proveedor\//.test(ruta) ? 'proveedor'
                : /^\/api\/ia\/admin\//.test(ruta) || (/^\/api\/admin\/preferencias$/.test(ruta) && pm.request.method === 'POST') ? 'plataforma'
                    : /^\/api\/(admin|moderacion)\//.test(ruta) ? 'administrador' : 'turista');
    const identidad = identidades[rol];

    let cuerpo = '';
    if (pm.request.body && pm.request.body.mode === 'raw' && pm.request.body.raw) {
        cuerpo = pm.variables.replaceIn(pm.request.body.raw);
        pm.request.headers.upsert({ key: 'Content-Type', value: 'application/json' });
    }
    const tipoContenido = pm.request.headers.has('Content-Type') ? pm.request.headers.get('Content-Type') : '';

    const ahora = Math.floor(Date.now() / 1000);
    const afirmacion = {
        ver: 1, iss: 'tourismcloud-monolito', aud: servicio.aud,
        sub: identidad.sub, rol: identidad.rol, estado: 'activo',
        iat: ahora, exp: ahora + 25, jti: CryptoJS.lib.WordArray.random(16).toString(),
        method: pm.request.method, target: ruta, content_type: tipoContenido,
        body_sha256: CryptoJS.SHA256(cuerpo).toString(),
    };
    if (servicio.org) {
        afirmacion.org = identidad.org;
    }
    if (pm.request.method === 'DELETE' && /^\/api\/moderacion\/valoraciones\//.test(ruta)) {
        afirmacion.accion = 'valoraciones.eliminar_terceros';
    }

    const base64url = (texto) => CryptoJS.enc.Base64.stringify(CryptoJS.enc.Utf8.parse(texto))
        .replace(/=+$/, '').replace(/\+/g, '-').replace(/\//g, '_');
    const secreto = pm.variables.get(servicio.secreto) || '';
    const firmable = base64url(JSON.stringify({ alg: 'HS256', typ: 'tourismcloud-admin+jwt', kid: servicio.kid }))
        + '.' + base64url(JSON.stringify(afirmacion));
    const firma = CryptoJS.enc.Base64.stringify(CryptoJS.HmacSHA256(firmable, nombre.includes('[firma alterada]') ? secreto + 'x' : secreto))
        .replace(/=+$/, '').replace(/\+/g, '-').replace(/\//g, '_');
    const token = firmable + '.' + firma;

    pm.collectionVariables.set('ultimoToken', token);
    pm.request.headers.upsert({ key: 'Authorization', value: 'Bearer ' + token });
}

function comprobacionesComunes() {
    const umbral = Number(pm.variables.get('umbralRespuestaMs') || 2000);
    const limite = pm.info.requestName.includes('[IA]') ? umbral * 15 : umbral;
    pm.test(`Responde en menos de ${limite} ms`, () => pm.expect(pm.response.responseTime).to.be.below(limite));
    pm.test('Devuelve X-Request-ID para correlacionar los logs', () => pm.expect(pm.response.headers.has('X-Request-ID')).to.be.true);
}

const script = (fn) => [`(${fn.toString()})();`];

// ─── Esquemas: se resuelven las referencias y se quitan las anotaciones que no validan ──────────────────────

function resolver(contrato, esquema, visitados = new Set()) {
    if (Array.isArray(esquema)) {
        return esquema.map((valor) => resolver(contrato, valor, visitados));
    }
    if (esquema === null || typeof esquema !== 'object') {
        return esquema;
    }
    if (esquema.$ref) {
        const nombre = esquema.$ref.split('/').pop();
        if (visitados.has(nombre)) {
            return {};
        }
        return resolver(contrato, contrato.components.schemas[nombre], new Set([...visitados, nombre]));
    }
    const limpio = {};
    for (const [clave, valor] of Object.entries(esquema)) {
        if (!['format', 'examples', 'example', 'description', 'title', 'contentMediaType'].includes(clave)) {
            limpio[clave] = resolver(contrato, valor, visitados);
        }
    }
    return limpio;
}

function respuestas(contrato, operacion) {
    const resultado = {};
    for (const [codigo, respuesta] of Object.entries(operacion.responses || {})) {
        let objeto = respuesta;
        if (objeto.$ref) {
            objeto = contrato.components.responses[objeto.$ref.split('/').pop()];
        }
        const esquema = objeto.content?.['application/json']?.schema;
        resultado[codigo] = esquema ? resolver(contrato, esquema) : null;
    }
    return resultado;
}

// ─── Ejemplos de cuerpo para las carpetas por servicio ─────────────────────────────────────────────────────

function ejemplo(contrato, esquema) {
    esquema = esquema?.$ref ? contrato.components.schemas[esquema.$ref.split('/').pop()] : esquema;
    if (!esquema) {
        return null;
    }
    if (esquema.examples?.length) {
        return esquema.examples[0];
    }
    if (esquema.allOf) {
        return Object.assign({}, ...esquema.allOf.map((parte) => ejemplo(contrato, parte)));
    }
    if (esquema.enum?.length) {
        return esquema.enum.find((valor) => valor !== null);
    }
    const tipo = Array.isArray(esquema.type) ? esquema.type.find((valor) => valor !== 'null') : esquema.type;
    switch (tipo) {
        case 'object': {
            const objeto = {};
            for (const [clave, propiedad] of Object.entries(esquema.properties || {})) {
                if ((esquema.required || []).includes(clave) || propiedad.examples) {
                    objeto[clave] = ejemplo(contrato, propiedad);
                }
            }
            return objeto;
        }
        case 'array': return [ejemplo(contrato, esquema.items)].filter((valor) => valor !== null);
        case 'integer': return Math.max(1, esquema.minimum ?? 1);
        case 'number': return Math.max(0, esquema.minimum ?? 1);
        case 'boolean': return true;
        case 'string':
            return esquema.format === 'date' ? '2026-12-15' : esquema.format === 'uuid' ? '00000000-0000-4000-8000-000000000000' : 'texto';
        default: return null;
    }
}

function peticionDeOperacion(nombreContrato, ruta, metodo, operacion) {
    const contrato = contratos[nombreContrato];
    const parametros = operacion.parameters || [];
    const camino = ruta.replace(/\{(\w+)\}/g, (_, nombre) => {
        const parametro = parametros.find((valor) => valor.in === 'path' && valor.name === nombre);
        return String(ejemplo(contrato, parametro?.schema) ?? 1);
    });
    const consulta = parametros.filter((valor) => valor.in === 'query').map((valor) => ({
        key: valor.name, value: String(ejemplo(contrato, valor.schema) ?? ''), disabled: true, description: valor.description || '',
    }));
    const json = operacion.requestBody?.content?.['application/json']?.schema;
    const seguridad = (operacion.security || []).flatMap((requisito) => Object.keys(requisito));
    const cabeceras = seguridad.includes('csrf') ? [{ key: 'X-CSRF-TOKEN', value: '{{csrfToken}}' }] : [];

    return {
        name: operacion.summary || `${metodo.toUpperCase()} ${ruta}`,
        request: {
            method: metodo.toUpperCase(),
            header: cabeceras,
            url: {
                raw: `${BASES[nombreContrato]}/api${camino}`,
                host: [BASES[nombreContrato]],
                path: ['api', ...camino.split('/').filter(Boolean)],
                query: consulta,
            },
            body: json ? { mode: 'raw', raw: JSON.stringify(ejemplo(contrato, json), null, 2), options: { raw: { language: 'json' } } } : undefined,
            description: operacion.description || '',
        },
    };
}

function carpetaDeServicio(nombreContrato) {
    const grupos = new Map();
    for (const [ruta, operaciones] of Object.entries(contratos[nombreContrato].paths)) {
        for (const [metodo, operacion] of Object.entries(operaciones)) {
            const grupo = operacion.tags?.[0] || 'General';
            if (!grupos.has(grupo)) {
                grupos.set(grupo, []);
            }
            grupos.get(grupo).push(peticionDeOperacion(nombreContrato, ruta, metodo, operacion));
        }
    }
    return {
        name: nombreContrato,
        description: contratos[nombreContrato].info.description,
        item: [...grupos].map(([name, item]) => ({ name, item })),
    };
}

// ─── Flujo de demostración ─────────────────────────────────────────────────────────────────────────────────

const U = { gateway: '{{gatewayUrl}}', catalogo: '{{catalogoUrl}}', itinerary: '{{itineraryUrl}}', ai: '{{aiUrl}}' };

const FLUJO = [
    ['1. Gateway y catálogo público', [
        { nombre: 'Listar atractivos por el gateway', url: `${U.gateway}/api/catalogo/atractivos?por_pagina=9`,
            contrato: ['catalogo-service', 'get', '/catalogo/atractivos'], estado: 200,
            extra: `const pagina = pm.response.json().data;
const primero = (Array.isArray(pagina) ? pagina : pagina.data)[0];
pm.test('Hay atractivos cargados por el seeder', () => pm.expect(primero).to.be.an('object'));
pm.collectionVariables.set('atractivoId', String(primero.id));
pm.collectionVariables.set('destinoId', String(primero.destino_id));` },
        { nombre: 'Consultar un atractivo por el gateway', url: `${U.gateway}/api/catalogo/atractivos/{{atractivoId}}`,
            contrato: ['catalogo-service', 'get', '/catalogo/atractivos/{id}'], estado: 200 },
        { nombre: 'Consultar el tipo de cambio (backend)', url: `${U.gateway}/api/exchange-rate/pen-usd`,
            contrato: ['backend', 'get', '/exchange-rate/pen-usd'], estado: [200, 503] },
        { nombre: 'El gateway solo permite lecturas del catálogo', metodo: 'POST', url: `${U.gateway}/api/catalogo/destinos`,
            cuerpo: {}, estado: 403 },
    ]],
    ['2. Seguridad entre servicios', [
        { nombre: 'Sin identidad firmada [sin firma]', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'get', '/operador/actividades'], estado: 401 },
        { nombre: 'Con identidad firmada del operador', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'get', '/operador/actividades'], estado: 200 },
        { nombre: 'Reutilizar el mismo JWT [firma reutilizada]', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'get', '/operador/actividades'], estado: 401 },
        { nombre: 'JWT firmado con otro secreto [firma alterada]', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'get', '/operador/actividades'], estado: 401 },
        { nombre: 'Rol sin permiso [como turista]', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'get', '/operador/actividades'], estado: 403 },
    ]],
    ['3. Operador: ciclo de vida de una actividad (catalogo-service)', [
        { nombre: 'Listar los destinos del operador', url: `${U.catalogo}/api/operador/actividades/destinos`,
            contrato: ['catalogo-service', 'get', '/operador/actividades/destinos'], estado: 200,
            extra: `pm.collectionVariables.set('destinoOperadorId', String(pm.response.json().data[0].id));` },
        { nombre: 'Crear una actividad', metodo: 'POST', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'post', '/operador/actividades'], estado: 201,
            cuerpo: { destino_id: '{{#destinoOperadorId}}', nombre: 'Actividad de prueba de contrato', descripcion: 'Creada por el flujo de demostración.', costo: 45, duracion_estimada_min: 90, estado: 'activo' },
            extra: `pm.collectionVariables.set('actividadId', String(pm.response.json().data.id));` },
        { nombre: 'Rechazar una actividad incompleta', metodo: 'POST', url: `${U.catalogo}/api/operador/actividades`,
            contrato: ['catalogo-service', 'post', '/operador/actividades'], estado: 422, cuerpo: { nombre: '' } },
        { nombre: 'Alternar el estado de la actividad', metodo: 'PATCH', url: `${U.catalogo}/api/operador/actividades/{{actividadId}}/estado`,
            contrato: ['catalogo-service', 'patch', '/operador/actividades/{id}/estado'], estado: 200 },
        { nombre: 'Eliminar la actividad', metodo: 'DELETE', url: `${U.catalogo}/api/operador/actividades/{{actividadId}}`,
            contrato: ['catalogo-service', 'delete', '/operador/actividades/{id}'], estado: 204 },
    ]],
    ['4. Turista: itinerario manual (itinerary-service → catalogo-service)', [
        { nombre: 'Crear un itinerario', metodo: 'POST', url: `${U.itinerary}/api/turista/itinerarios`,
            contrato: ['itinerary-service', 'post', '/turista/itinerarios'], estado: 201,
            cuerpo: { destino_id: '{{#destinoId}}', nombre: 'Itinerario de prueba de contrato', dias: 2, fecha_inicio: '{{fechaInicio}}', componer_automaticamente: false },
            extra: `const datos = pm.response.json().data;
pm.collectionVariables.set('itinerarioId', String(datos.id));
pm.collectionVariables.set('diaId', String(datos.dias_itinerario[0].id));` },
        { nombre: 'Añadir una visita (consulta el catálogo)', metodo: 'POST', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioId}}/items`,
            contrato: ['itinerary-service', 'post', '/turista/itinerarios/{id}/items'], estado: 201,
            cuerpo: { itinerario_dia_id: '{{#diaId}}', hora_inicio: '10:00', hora_fin: '11:30', entidad_tipo: 'atractivo', entidad_id: '{{#atractivoId}}' } },
        { nombre: 'Consultar el itinerario con sus visitas', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioId}}`,
            contrato: ['itinerary-service', 'get', '/turista/itinerarios/{id}'], estado: 200 },
        { nombre: 'Eliminar el itinerario', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioId}}`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}'], estado: 204 },
    ]],
    ['5. IA y BFF: generar y aceptar una propuesta', [
        { nombre: 'Ordenar candidatos por intereses', metodo: 'POST', url: `${U.ai}/api/ia/recomendaciones`,
            contrato: ['ai-service', 'post', '/ia/recomendaciones'], estado: 200,
            cuerpo: { categorias: ['1'], presupuesto: 100, atractivos: [{ id: '9', nombre: 'Bosque', costo: 10, categorias: [{ id: '1', nombre: 'Naturaleza' }] }], actividades: [] } },
        { nombre: 'Obtener el contexto del turista (itinerary-service)', url: `${U.itinerary}/api/turista/contexto-generacion`,
            contrato: ['itinerary-service', 'get', '/turista/contexto-generacion'], estado: 200,
            extra: `const datos = pm.response.json().data;
pm.collectionVariables.set('contextoGeneracion', JSON.stringify({ preferencias: datos.preferencias, reglas_composicion: datos.reglas_composicion }));` },
        { nombre: 'Generar una propuesta de itinerario [IA]', metodo: 'POST', url: `${U.ai}/api/ia/itinerarios/generar`,
            contrato: ['ai-service', 'post', '/ia/itinerarios/generar'], estado: 201,
            cuerpo: { destino_id: '{{#destinoId}}', fecha_inicio: '{{fechaInicio}}', fecha_fin: '{{fechaFin}}', contexto: '{{#contextoGeneracion}}' },
            extra: `pm.collectionVariables.set('propuestaId', String(pm.response.json().solicitud_id));` },
        { nombre: 'Abrir el inicio de sesión (obtiene el token CSRF)', url: `${U.gateway}/login`, html: true, estado: 200,
            extra: `const token = pm.response.text().match(/name="csrf-token" content="([^"]+)"/);
pm.test('La página publica el token CSRF', () => pm.expect(token).to.not.equal(null));
pm.collectionVariables.set('csrfToken', token[1]);` },
        { nombre: 'Iniciar sesión como turista', metodo: 'POST', url: `${U.gateway}/login`, html: true, estado: 200,
            formulario: { _token: '{{csrfToken}}', email: 'turista@tourismcloud.test', password: '{{demoPassword}}' },
            extra: `const token = pm.response.text().match(/name="csrf-token" content="([^"]+)"/);
pm.test('La sesión quedó iniciada', () => pm.expect(pm.response.text()).to.not.include('name="password"'));
pm.collectionVariables.set('csrfToken', token[1]);` },
        { nombre: 'Aceptar sin token CSRF', metodo: 'POST', url: `${U.gateway}/api/ia/itinerarios/propuestas/{{propuestaId}}/aceptar`,
            contrato: ['backend', 'post', '/ia/itinerarios/propuestas/{id}/aceptar'], estado: 419,
            cuerpo: { aceptada: true, nombre: 'Itinerario generado con IA' } },
        { nombre: 'Aceptar la propuesta (BFF → ai-service → itinerary-service)', metodo: 'POST',
            url: `${U.gateway}/api/ia/itinerarios/propuestas/{{propuestaId}}/aceptar`, cabeceras: { 'X-CSRF-TOKEN': '{{csrfToken}}' },
            contrato: ['backend', 'post', '/ia/itinerarios/propuestas/{id}/aceptar'], estado: [200, 201],
            cuerpo: { aceptada: true, nombre: 'Itinerario generado con IA' },
            extra: `pm.collectionVariables.set('itinerarioIaId', String(pm.response.json().data.id));` },
        { nombre: 'El itinerario aceptado está en itinerary-service', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioIaId}}`,
            contrato: ['itinerary-service', 'get', '/turista/itinerarios/{id}'], estado: 200 },
        { nombre: 'Eliminar el itinerario aceptado', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioIaId}}`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}'], estado: 204 },
    ]],
    ['6. Aislamiento entre empresas', [
        { nombre: 'Atractivos de Antonella [como operador]', url: `${U.catalogo}/api/operador/atractivos`,
            contrato: ['catalogo-service', 'get', '/operador/atractivos'], estado: 200,
            extra: `const atractivo = pm.response.json().data[0];
pm.collectionVariables.set('atractivoAntonellaId', String(atractivo.id));
pm.collectionVariables.set('destinoAntonellaId', String(atractivo.destino_id));` },
        { nombre: 'Andes no ve el atractivo de Antonella [como operadorAndes]', url: `${U.catalogo}/api/operador/atractivos/{{atractivoAntonellaId}}`,
            contrato: ['catalogo-service', 'get', '/operador/atractivos/{id}'], estado: 404 },
        { nombre: 'Andes no cambia su estado [como operadorAndes]', metodo: 'PATCH', url: `${U.catalogo}/api/operador/atractivos/{{atractivoAntonellaId}}/estado`,
            cuerpo: { estado: 'inactivo' },
            contrato: ['catalogo-service', 'patch', '/operador/atractivos/{id}/estado'], estado: 404 },
        { nombre: 'Andes no lo elimina [como operadorAndes]', metodo: 'DELETE', url: `${U.catalogo}/api/operador/atractivos/{{atractivoAntonellaId}}`,
            contrato: ['catalogo-service', 'delete', '/operador/atractivos/{id}'], estado: 404 },
        { nombre: 'El listado de Andes no incluye datos de Antonella [como operadorAndes]', url: `${U.catalogo}/api/operador/atractivos`,
            contrato: ['catalogo-service', 'get', '/operador/atractivos'], estado: 200,
            extra: `const ids = pm.response.json().data.map((fila) => String(fila.id));
pm.test('No aparece el atractivo de Antonella', () => pm.expect(ids).to.not.include(pm.collectionVariables.get('atractivoAntonellaId')));` },
        { nombre: 'El atractivo sigue intacto [como operador]', url: `${U.catalogo}/api/operador/atractivos/{{atractivoAntonellaId}}`,
            contrato: ['catalogo-service', 'get', '/operador/atractivos/{id}'], estado: 200 },
        { nombre: 'Establecimientos de Antonella [como proveedor]', url: `${U.catalogo}/api/proveedor/establecimientos`,
            contrato: ['catalogo-service', 'get', '/proveedor/establecimientos'], estado: 200,
            extra: `pm.collectionVariables.set('establecimientoAntonellaId', String(pm.response.json().data[0].id));` },
        { nombre: 'Andes no ve el establecimiento de Antonella [como proveedorAndes]', url: `${U.catalogo}/api/proveedor/establecimientos/{{establecimientoAntonellaId}}`,
            contrato: ['catalogo-service', 'get', '/proveedor/establecimientos/{id}'], estado: 404 },
        { nombre: 'El administrador de Andes no ve el destino de Antonella [como administradorAndes]', url: `${U.catalogo}/api/admin/destinos/{{destinoAntonellaId}}`,
            contrato: ['catalogo-service', 'get', '/admin/destinos/{id}'], estado: 404 },
        { nombre: 'El portal de Andes no publica el atractivo de Antonella', url: `${U.gateway}/api/catalogo/atractivos/{{atractivoAntonellaId}}?organizacion_id=2`,
            contrato: ['catalogo-service', 'get', '/catalogo/atractivos/{id}'], estado: 404 },
        { nombre: 'Itinerario de una turista', metodo: 'POST', url: `${U.itinerary}/api/turista/itinerarios`,
            contrato: ['itinerary-service', 'post', '/turista/itinerarios'], estado: 201,
            cuerpo: { destino_id: '{{#destinoAntonellaId}}', nombre: 'Itinerario privado', dias: 1, fecha_inicio: '{{fechaInicio}}', componer_automaticamente: false },
            extra: `pm.collectionVariables.set('itinerarioPrivadoId', String(pm.response.json().data.id));
pm.collectionVariables.set('diaPrivadoId', String(pm.response.json().data.dias_itinerario[0].id));` },
        { nombre: 'Otra turista no lo ve [como otraTurista]', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}`,
            contrato: ['itinerary-service', 'get', '/turista/itinerarios/{id}'], estado: 404 },
        { nombre: 'Otra turista no lo elimina [como otraTurista]', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}'], estado: 404 },
        { nombre: 'Otra turista no ve la propuesta de IA [como otraTurista]', url: `${U.ai}/api/ia/itinerarios/propuestas/{{propuestaId}}`,
            contrato: ['ai-service', 'get', '/ia/itinerarios/propuestas/{id}'], estado: 404 },
        { nombre: 'Añadir una visita al itinerario privado', metodo: 'POST', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}/items`,
            contrato: ['itinerary-service', 'post', '/turista/itinerarios/{id}/items'], estado: 201,
            cuerpo: { itinerario_dia_id: '{{#diaPrivadoId}}', hora_inicio: '10:00', hora_fin: '11:00', entidad_tipo: 'atractivo', entidad_id: '{{#atractivoAntonellaId}}' } },
        { nombre: 'Enviar el itinerario a la agencia', metodo: 'POST', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}/envio`,
            contrato: ['itinerary-service', 'post', '/turista/itinerarios/{id}/envio'], estado: 200,
            cuerpo: { contacto_telefono: '+51 987 654 321' },
            extra: `pm.test('Queda confirmado con sus fechas', () => {
    const datos = pm.response.json().data;
    pm.expect(datos.estado).to.eql('confirmado');
    pm.expect(datos.envio.fecha_inicio).to.eql(pm.variables.get('fechaInicio'));
});` },
        { nombre: 'No se elimina mientras está enviado', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}'], estado: 422 },
        { nombre: 'La agencia lo ve en su calendario [como administrador]', url: `${U.itinerary}/api/empresa/itinerarios/calendario?desde={{fechaInicio}}&hasta={{fechaInicio}}`,
            contrato: ['itinerary-service', 'get', '/empresa/itinerarios/calendario'], estado: 200,
            extra: `pm.test('El calendario incluye el viaje enviado', () => pm.expect(pm.response.json().data.map((viaje) => viaje.id)).to.include(pm.collectionVariables.get('itinerarioPrivadoId')));` },
        { nombre: 'La agencia lo marca atendido [como administrador]', metodo: 'PATCH', url: `${U.itinerary}/api/empresa/itinerarios/{{itinerarioPrivadoId}}/atendido`,
            contrato: ['itinerary-service', 'patch', '/empresa/itinerarios/{id}/atendido'], estado: 200, cuerpo: {} },
        { nombre: 'Andes no ve el viaje de Antonella [como administradorAndes]', url: `${U.itinerary}/api/empresa/itinerarios/{{itinerarioPrivadoId}}`,
            contrato: ['itinerary-service', 'get', '/empresa/itinerarios/{id}'], estado: 404 },
        { nombre: 'Andes no lo cancela [como administradorAndes]', metodo: 'PATCH', url: `${U.itinerary}/api/empresa/itinerarios/{{itinerarioPrivadoId}}/cancelacion`,
            contrato: ['itinerary-service', 'patch', '/empresa/itinerarios/{id}/cancelacion'], estado: 404, cuerpo: { motivo: 'Intento desde otra empresa.' } },
        { nombre: 'El calendario de Andes no lo incluye [como administradorAndes]', url: `${U.itinerary}/api/empresa/itinerarios/calendario?desde={{fechaInicio}}&hasta={{fechaInicio}}`,
            contrato: ['itinerary-service', 'get', '/empresa/itinerarios/calendario'], estado: 200,
            extra: `pm.test('Sin viajes de Antonella', () => pm.expect(pm.response.json().data.map((viaje) => viaje.id)).to.not.include(pm.collectionVariables.get('itinerarioPrivadoId')));` },
        { nombre: 'La turista ya no retira un viaje atendido', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}/envio`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}/envio'], estado: 422 },
        { nombre: 'La agencia lo cancela [como administrador]', metodo: 'PATCH', url: `${U.itinerary}/api/empresa/itinerarios/{{itinerarioPrivadoId}}/cancelacion`,
            contrato: ['itinerary-service', 'patch', '/empresa/itinerarios/{id}/cancelacion'], estado: 200, cuerpo: { motivo: 'Prueba de la colección.' },
            extra: `pm.test('Queda cancelado', () => pm.expect(pm.response.json().data.estado).to.eql('cancelado'));` },
        { nombre: 'La dueña elimina su itinerario', metodo: 'DELETE', url: `${U.itinerary}/api/turista/itinerarios/{{itinerarioPrivadoId}}`,
            contrato: ['itinerary-service', 'delete', '/turista/itinerarios/{id}'], estado: 204 },
    ]],
    ['7. Administración', [
        { nombre: 'Resumen global de itinerarios', url: `${U.itinerary}/api/admin/itinerarios/resumen`,
            contrato: ['itinerary-service', 'get', '/admin/itinerarios/resumen'], estado: 200 },
        { nombre: 'Configuración de proveedores LLM', url: `${U.ai}/api/ia/admin/configuracion`,
            contrato: ['ai-service', 'get', '/ia/admin/configuracion'], estado: 200 },
    ]],
];

function peticionDelFlujo(paso) {
    const metodo = paso.metodo || 'GET';
    const [, base, camino, consultaTexto] = paso.url.match(/^(\{\{\w+\}\})\/([^?]*)(?:\?(.*))?$/);
    const esperados = [].concat(paso.estado);

    const pruebas = [
        `pm.test('Código ${esperados.join(' o ')}', () => pm.expect(pm.response.code).to.be.oneOf(${JSON.stringify(esperados)}));`,
    ];
    if (paso.contrato) {
        const [nombre, verbo, ruta] = paso.contrato;
        const operacion = contratos[nombre].paths[ruta][verbo];
        const esquemas = respuestas(contratos[nombre], operacion);
        pruebas.push(
            `const contrato = ${JSON.stringify(esquemas)};`,
            `pm.test('El código está documentado en el contrato (${nombre} ${verbo.toUpperCase()} ${ruta})', () => pm.expect(Object.keys(contrato)).to.include(String(pm.response.code)));`,
            `if (contrato[pm.response.code]) { pm.test('La respuesta cumple el esquema del contrato', () => pm.response.to.have.jsonSchema(contrato[pm.response.code])); }`,
        );
    }
    if (paso.extra) {
        pruebas.push(`if (${JSON.stringify(esperados)}.includes(pm.response.code)) {`, ...paso.extra.split('\n').map((linea) => '    ' + linea), '}');
    }

    const cabeceras = Object.entries(paso.cabeceras || {}).map(([key, value]) => ({ key, value }));
    if (paso.html) {
        cabeceras.push({ key: 'Accept', value: 'text/html' });
    }

    let body;
    if (paso.cuerpo) {
        // '{{#variable}}' se emite sin comillas: para enteros y para objetos JSON guardados en una variable.
        const raw = JSON.stringify(paso.cuerpo, null, 2).replace(/"\{\{#(\w+)\}\}"/g, '{{$1}}');
        body = { mode: 'raw', raw, options: { raw: { language: 'json' } } };
    } else if (paso.formulario) {
        body = { mode: 'urlencoded', urlencoded: Object.entries(paso.formulario).map(([key, value]) => ({ key, value })) };
    }

    return {
        name: paso.nombre,
        event: [{ listen: 'test', script: { type: 'text/javascript', exec: pruebas } }],
        request: {
            method: metodo,
            header: cabeceras,
            url: {
                raw: paso.url,
                host: [base],
                path: camino.split('/').filter(Boolean),
                query: consultaTexto ? consultaTexto.split('&').map((par) => ({ key: par.split('=')[0], value: par.split('=')[1] })) : [],
            },
            body,
        },
    };
}

const coleccion = {
    info: {
        name: 'TourismCloud AI',
        description: 'Generada desde docs/api con pruebas-api/generar-coleccion.mjs; no editar a mano. '
            + 'Las peticiones a catalogo-service, itinerary-service y ai-service se firman automáticamente con el '
            + 'secreto del entorno. Marcas en el nombre de una petición: [sin firma], [firma reutilizada], '
            + '[firma alterada], [como <rol>] (operador, proveedor, administrador, plataforma, turista, operadorAndes, proveedorAndes, administradorAndes, otraTurista) e [IA] (umbral de tiempo amplio).',
        schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    },
    event: [
        { listen: 'prerequest', script: { type: 'text/javascript', exec: script(firmarIdentidad) } },
        { listen: 'test', script: { type: 'text/javascript', exec: script(comprobacionesComunes) } },
    ],
    variable: [{ key: 'ultimoToken', value: '' }, { key: 'csrfToken', value: '' }],
    item: [
        { name: 'Flujo de demostración', item: FLUJO.map(([name, pasos]) => ({ name, item: pasos.map(peticionDelFlujo) })) },
        ...Object.keys(contratos).map(carpetaDeServicio),
    ],
};

writeFileSync(join(raiz, 'pruebas-api/tourismcloud.postman_collection.json'), JSON.stringify(coleccion, null, 2) + '\n');
const total = coleccion.item.slice(1).reduce((suma, servicio) => suma + servicio.item.reduce((parcial, grupo) => parcial + grupo.item.length, 0), 0);
console.log(`Colección generada: ${FLUJO.reduce((suma, [, pasos]) => suma + pasos.length, 0)} pasos en el flujo y ${total} operaciones por servicio.`);
