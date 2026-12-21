# Diagramas

Cada diagrama tiene su fuente en Mermaid (`.mmd`), que GitHub muestra directamente, y una imagen PNG
generada a partir de ella para el informe.

| Diagrama | Contenido |
| --- | --- |
| [arquitectura.png](arquitectura.png) | Arquitectura distribuida: gateway, backend (BFF + identidad, planes y cobro, cuota semanal de IA), microservicios, almacenes de datos y volúmenes de archivos (imágenes del catálogo y logos de las empresas), servicios externos (LLM, Google, Mercado Pago, BCRP, correo) y tareas. |
| [secuencia.png](secuencia.png) | Flujo completo de IA: generar una propuesta de itinerario (con la cuota semanal del plan y el aviso cuando faltan las fechas), revisarla y aceptarla hasta guardarla en itinerary-service. |
| [secuencia-envio.png](secuencia-envio.png) | Envío de un itinerario a la agencia: aviso por correo al operador o a los administradores, calendario de viajes, viaje atendido (ya no se puede retirar), cancelación con aviso al turista y retiro antes de que lo atiendan. |
| [secuencia-pago.png](secuencia-pago.png) | Suscripción al plan Pro con Mercado Pago: pago, vuelta a la plataforma, aviso firmado (webhook), activación hasta el próximo cobro + 3 días y alternativa de demostración `planes:activar-pro`. |
| [modelo-datos.png](modelo-datos.png) | Modelo entidad-relación general: las tablas de dominio de las 3 bases y las colecciones de Firestore, con las claves foráneas (líneas continuas) y las referencias lógicas entre bases (líneas punteadas). |
| [modelo-datos-backend.png](modelo-datos-backend.png), [modelo-datos-catalogo.png](modelo-datos-catalogo.png), [modelo-datos-itinerarios.png](modelo-datos-itinerarios.png) | Modelo entidad-relación de cada base con todas sus columnas, tipos, claves (PK, FK, UK), obligatoriedad y cardinalidades. Detalle en el [diccionario de datos](../arquitectura/modelo-de-datos.md). |
| [kubernetes.png](kubernetes.png) | Despliegue en Kubernetes (`k8s/`): namespace, fases, réplicas, Jobs, CronJobs, volúmenes y configuración. |
| [arquitectura-objetivo.png](arquitectura-objetivo.png) | Arquitectura en la nube tal como se desplegó: GCP (Cloud Run con ai de respaldo, Cloud SQL, Firestore, Cloud Storage, VPC con Cloud NAT, operación y federación de identidades) y ai-service en AWS (ECS Express Mode con filtro de IP), con la latencia medida entre nubes. Detalle en el [plan de migración](../migracion/plan-de-migracion.md) y las [decisiones de arquitectura](../arquitectura/multinube-y-multiempresa.md). |

## Regenerar las imágenes

Tras editar un `.mmd`, desde la raíz del repositorio:

```bash
docker run --rm -u 0 -v "${PWD}/docs/diagramas:/data" minlag/mermaid-cli:11.4.2 \
  -i /data/arquitectura.mmd -o /data/arquitectura.png -w 1800 -b white -s 2
```

(Cambia `arquitectura` por el nombre del diagrama.)
