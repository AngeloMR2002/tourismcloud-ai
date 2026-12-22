# Pruebas de carga

## Avalancha contra el catálogo (`avalancha-catalogo.js`)

**Objetivo.** Comprobar que una sobrecarga en un microservicio no se propaga a los demás, aunque compartan
el mismo servidor PostgreSQL (una base y un usuario por servicio).

**Escenario** (herramienta: [k6](https://k6.io), imagen `grafana/k6:0.54.0`):

| Escenario | Carga | Qué mide |
| --- | --- | --- |
| `avalancha_catalogo` | 150 usuarios virtuales durante 60 s, sin pausa, contra `GET /api/catalogo/atractivos?busqueda=a` (búsqueda `ILIKE`, la consulta pública más costosa). Va directa a `catalogo-service` por la red interna: simula un ataque distribuido desde muchas IP, donde el límite por IP del gateway no ayuda. | Peticiones atendidas, latencia |
| `sondeo_backend` | Un administrador inicia sesión por el gateway y abre el panel de usuarios cada 4 s durante 80 s. Ese panel solo usa la base de datos del backend. | Éxito y latencia de un usuario legítimo de otro servicio |

**Criterios de aceptación** (umbrales de k6): sondeo exitoso > 99 %, y p95 del login y del panel < 2 s.

### Cómo ejecutarla

Con el sistema levantado y los datos de prueba cargados (ver «Ejecutar con Docker» en el README raíz):

```bash
# Línea base, sin avalancha
docker run --rm --network tourismcloud_interna -v "${PWD}/pruebas-carga:/scripts" \
    grafana/k6:0.54.0 run -e AVALANCHA=no /scripts/avalancha-catalogo.js

# Con avalancha; en otra terminal, las conexiones a PostgreSQL por servicio
docker run --rm --network tourismcloud_interna -v "${PWD}/pruebas-carga:/scripts" \
    grafana/k6:0.54.0 run /scripts/avalancha-catalogo.js
sh pruebas-carga/monitor-conexiones.sh 90
```

En Git Bash para Windows, antepón `MSYS_NO_PATHCONV=1` al comando `docker run` y usa `$(pwd -W)` en lugar
de `${PWD}`. El número de usuarios de la avalancha se cambia con `-e VUS=…`.

### Resultados (27/11/2026, Docker Desktop en un portátil de desarrollo)

Todo —los contenedores y el generador de carga— se ejecutó en la misma máquina: los tiempos absolutos no
representan la capacidad en la nube, pero las comparaciones entre ejecuciones sí son válidas. El aumento de
latencia del sondeo bajo carga se debe sobre todo a que todos comparten la misma CPU.

| Métrica | Línea base | Avalancha con `KeepAlive On` | Avalancha con `KeepAlive Off` (final) |
| --- | --- | --- | --- |
| Sondeo del backend exitoso | 100 % (21/21) | 100 % (21/21) | **100 % (21/21)** |
| Login del sondeo, p95 | 326 ms | 1,35 s | **777 ms** |
| Panel del sondeo, p95 | 39 ms | 220 ms | **176 ms** |
| Avalancha atendida | — | 96,7 % (207 esperas agotadas a 30 s) | **100 % (7698/7698)** |
| Rendimiento de la avalancha | — | 79 peticiones/s | **97 peticiones/s** |
| Latencia de la avalancha | — | Unos clientes atendidos y otros nunca | Media 1,2 s, máxima 2,1 s |
| Conexiones del catálogo a PostgreSQL | — | máx. 17 | máx. 17 (tope de procesos 25, cupo 30) |

### Resultados en la nube (21/12/2026, GCP)

PA6 y PA7 del plan de migración, con el mismo escenario: k6 en un Job de Cloud Run dentro de la VPC (manual de
despliegue, F8.4), la avalancha directa a la URL interna del catálogo y el sondeo por el gateway público
(`tourismai.cloud`). El catálogo tiene como máximo 2 instancias de 12 peticiones simultáneas (presupuesto de
conexiones, plan de migración 2.1).

| Métrica | Línea base | Avalancha |
| --- | --- | --- |
| Sondeo del backend exitoso | 100 % (21/21) | **100 % (21/21)** |
| Login del sondeo, p95 | 422 ms | **628 ms** |
| Panel del sondeo, p95 | 118 ms | **395 ms** |
| Avalancha atendida | — | **100 % (3498/3498)** |
| Rendimiento de la avalancha | — | ≈ 58 peticiones/s |
| Latencia de la avalancha | — | Media ≈ 2,6 s, p95 ≈ 7,8 s |
| Instancias del catálogo | — | 4 en el pico (máximo configurado: 2) |
| Errores de base de datos o rechazos (429/5xx) del catálogo | — | 0 |

1. **El aislamiento se mantiene en la nube.** El usuario del backend siguió al 100 % y muy por debajo de 2 s,
   aunque el catálogo estaba saturado.
2. **Menos rendimiento que en local, sin rechazos.** El tope de instancias limita el catálogo a 24 peticiones a
   la vez; Cloud Run encola el resto y todas se atienden, con espera. Es el precio de proteger las conexiones de
   Cloud SQL (`db-g1-small`, 100 conexiones para las 3 bases).
3. **El máximo de instancias puede superarse por un momento.** Ante el pico, Cloud Run llegó a 4 instancias. El
   cupo de conexiones del rol del catálogo (30) es la barrera que no se supera: si se alcanzara, solo el catálogo
   recibiría errores de conexión y las demás bases seguirían disponibles.
4. **El panel de conexiones de Cloud SQL no ve picos cortos** (muestrea una vez por minuto y marcó 2): la
   evidencia de que no se agotaron las conexiones son los registros sin errores.

### Conclusiones

1. **Aislamiento entre servicios.** Con el catálogo saturado, el backend siguió atendiendo al 100 %: el
   catálogo no puede usar más conexiones que su cupo (`docker/postgres/limites-por-servicio.sql`) y sus
   procesos de Apache están limitados por debajo de ese cupo.
2. **Hallazgo: `KeepAlive` causaba inanición de clientes.** Con Apache *prefork*, procesos limitados y
   conexiones persistentes, cada proceso quedaba atado a una conexión: unos pocos clientes se atendían sin
   pausa y el resto esperaba hasta agotar el tiempo, en oleadas separadas exactamente 30 s. Al desactivar
   `KeepAlive` en las imágenes, la espera se reparte entre todos: 0 fallos y un 22 % más de rendimiento.
   Detrás del gateway, abrir una conexión por petición en la red interna cuesta poco.
