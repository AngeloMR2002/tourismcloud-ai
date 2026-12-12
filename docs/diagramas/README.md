# Diagramas

Cada diagrama tiene su fuente en Mermaid (`.mmd`), que GitHub muestra directamente, y una imagen PNG
generada a partir de ella para el informe.

| Diagrama | Contenido |
| --- | --- |
| [arquitectura.png](arquitectura.png) | Arquitectura distribuida: gateway, backend (BFF + identidad), microservicios, almacenes de datos, servicios externos y tareas. |
| [secuencia.png](secuencia.png) | Flujo completo de IA: generar una propuesta de itinerario, revisarla y aceptarla hasta guardarla en itinerary-service. |
| [kubernetes.png](kubernetes.png) | Despliegue en Kubernetes (`k8s/`): namespace, fases, réplicas, Jobs, CronJobs, volúmenes y configuración. |
| [arquitectura-objetivo.png](arquitectura-objetivo.png) | Arquitectura objetivo en la nube: GCP (Cloud Run, Cloud SQL, Firestore, Cloud Storage, VPC) y ai-service en AWS (ECS Express Mode). Detalle en el [plan de migración](../migracion/plan-de-migracion.md) y las [decisiones de arquitectura](../arquitectura/multinube-y-multiempresa.md). |

## Regenerar las imágenes

Tras editar un `.mmd`, desde la raíz del repositorio:

```bash
docker run --rm -u 0 -v "${PWD}/docs/diagramas:/data" minlag/mermaid-cli:11.4.2 \
  -i /data/arquitectura.mmd -o /data/arquitectura.png -w 1800 -b white -s 2
```

(Cambia `arquitectura` por el nombre del diagrama.)
