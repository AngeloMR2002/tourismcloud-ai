# Kubernetes

Manifiestos para desplegar TourismCloud AI completo en Kubernetes con las mismas imágenes que docker compose.
Probado en el Kubernetes de Docker Desktop (un nodo). Diagrama: [docs/diagramas/kubernetes.png](../docs/diagramas/kubernetes.png).

| Ruta | Contenido |
| --- | --- |
| `base/` | Recursos comunes a cualquier entorno (Kustomize). Un archivo por componente. |
| `local/` | Entorno Docker Desktop: imágenes con etiqueta `local` y gateway como `LoadBalancer` en `localhost:8080`. |
| `desplegar.sh` | Crea los Secrets desde `.env` y aplica por fases, esperando a cada una. |
| `ejecutar-newman.sh` | Pruebas de contrato (Newman) desde un pod dentro del clúster. |
| `eliminar.sh` | Borra el namespace con todos sus datos. |

## Qué se despliega (namespace `tourismcloud`)

| Fase | Recursos |
| --- | --- |
| `datos` | StatefulSet `postgres` (una base y un usuario por servicio, PVC de 2 Gi), Deployment `firestore` (emulador), PVC `catalogo-archivos`, ConfigMaps. |
| `tareas` | Jobs `postgres-limites` y `<servicio>-migraciones`: se ejecutan una vez por despliegue, antes de los servicios. |
| `servicios` | Deployments + Services `catalogo` (2), `itinerary` (2), `ai` (1), `backend` (2), con sondas `/up`; CronJobs `<servicio>-mantenimiento` cada hora (`concurrencyPolicy: Forbid`). |
| `entrada` | Deployment `gateway` (2 réplicas) y su Service. |

Decisiones:

- **Secretos con privilegio mínimo**: un Secret por servicio (`catalogo-secretos`, `itinerary-secretos`,
  `ai-secretos`, `backend-secretos`, `postgres-secretos`) con solo las claves que ese servicio usa. Los crea
  `desplegar.sh` desde el `.env` de la raíz; nunca se guardan en el repositorio. Lo no secreto va en ConfigMaps
  (`tourismcloud-comun` y uno por servicio).
- **Una sola fuente para PostgreSQL**: los scripts de `docker/postgres/` se montan con `configMapGenerator`.
- **Actualizaciones sin corte**: `maxUnavailable: 0` y sondas de disponibilidad; el tráfico solo llega a pods listos.
- **Gateway**: misma imagen que en compose; solo cambian `GATEWAY_DESTINO_*`, con el nombre DNS completo
  (`backend.tourismcloud.svc.cluster.local`) porque el resolver de Nginx no usa los dominios de búsqueda.
- `enableServiceLinks: false` en todos los pods: Kubernetes no inyecta variables como `POSTGRES_PORT`.
- Archivos del catálogo: un initContainer copia la estructura de `storage/app` al volumen y lo cede a `www-data`.
  `ReadWriteOnce` sirve con un nodo; con varios nodos (GKE) se usará Cloud Storage.

## Uso (Docker Desktop)

Requisitos: Kubernetes activado en Docker Desktop, `.env` generado e imágenes construidas
(`docker compose build`). Detén docker compose antes, porque ambos publican el puerto 8080.

```bash
kubectl config use-context docker-desktop
bash k8s/desplegar.sh --sembrar      # despliega y carga los datos de demostración
bash k8s/ejecutar-newman.sh          # pruebas de contrato (la primera puede fallar por el arranque en frío de ai)
# http://localhost:8080
bash k8s/eliminar.sh                 # borra todo, datos incluidos (no toca los volúmenes de docker compose)
```

`desplegar.sh` se puede repetir: vuelve a ejecutar las migraciones y reinicia los servicios para que lean
la configuración nueva.

## Operación

```bash
kubectl -n tourismcloud get pods
kubectl -n tourismcloud logs deploy/backend -f
kubectl -n tourismcloud scale deploy/backend --replicas=4
kubectl -n tourismcloud rollout restart deploy/catalogo
kubectl -n tourismcloud create job mant-manual --from=cronjob/catalogo-mantenimiento
```

## Resultados de la verificación local

- Despliegue completo por fases: 11 pods en ejecución, 4 Jobs completados.
- Newman: 139/139 aserciones (la primera ejecución, 138/139 por el arranque en frío de ai-service).
- Autorreparación: al borrar un pod de `catalogo`, el Deployment crea otro y vuelve a 2/2 en unos 7 s.
- Escalado de `backend` de 2 a 4 réplicas y vuelta a 2.
- Reinicio progresivo de `backend` y `catalogo` con tráfico continuo: 228 peticiones, todas 200.
- CronJobs de mantenimiento lanzados a mano: completados sin error.
