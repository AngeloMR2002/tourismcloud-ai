# Plan de Migración a la Nube — TourismCloud AI

**Proyecto:** TourismCloud AI, plataforma web para planificación turística
**Asignatura:** Aplicaciones en la Nube — Universidad Nacional del Santa
**Integrantes:** Mejía Ramírez Angelo Daniel · Paredes Pairazamán Edison Leví · Daza Terrones Aldair Gian Pieer · Hernandez Chala Mike Jhoan · Palomino Totimura Ayrton
**Fecha:** 25 de octubre de 2026

Este documento presentamos el plan para migrar TourismCloud AI, aplicación web desarrollada con PHP/Laravel y PostgreSQL, desde el entorno local hacia Google Cloud. Se organiza según los nueve elementos del contenido mínimo exigido por la guía del Trabajo Producto. Como aún no existe una máquina virtual desplegada, los parámetros de infraestructura son propuestas que el equipo confirmará durante la ejecución, y las responsabilidades se asignan por función: Coordinación, Cloud, Datos y backend, Seguridad y QA.

## Contenido

1. [Inventario](#1-inventario)
2. [Evaluación de compatibilidad](#2-evaluación-de-compatibilidad)
3. [Estrategia](#3-estrategia)
4. [Arquitectura objetivo](#4-arquitectura-objetivo)
5. [Secuencia](#5-secuencia)
6. [Seguridad](#6-seguridad)
7. [Pruebas de aceptación](#7-pruebas-de-aceptación)
8. [Riesgos y reversión](#8-riesgos-y-reversión)
9. [Costos](#9-costos)

---

## 1. Inventario

### Aplicación

Aplicación web Laravel modular con doce módulos de negocio: catálogos de destinos, atractivos, establecimientos, actividades y rutas, además de usuarios, preferencias, itinerarios, agenda, panel de control y valoraciones. La interfaz se genera en el servidor con plantillas Blade y expone el recurso REST `GET /api/exchange-rate/pen-usd` para consultar el tipo de cambio. Repositorio: <https://github.com/AngeloMR2002/tourismcloud-ai>.

### Runtime y versión de PHP/Laravel

El archivo `composer.json` exige PHP `^8.4` y Laravel `^13.17`. En el servidor, PHP se ejecutará mediante PHP-FPM detrás de Nginx, y las versiones exactas instaladas se registrarán como evidencia del despliegue.

### Dependencias

La aplicación utiliza Laravel Sanctum para la autenticación y Laravel Socialite para el inicio de sesión con Google, ambos fijados en `composer.lock` para reproducir las mismas versiones en la nube. Consume tres servicios externos: la fuente del BCRP para el tipo de cambio, Google OAuth y un servidor de correo SMTP para recuperar contraseñas.

### Base de datos

PostgreSQL 16 con 25 tablas definidas por 25 migraciones, que incluyen claves foráneas, restricciones `CHECK`, índices y eliminación lógica, y cuatro seeders de demostración. La base de QA se mantiene en local y no se migra.

### Archivos y almacenamiento

Las portadas de actividades, rutas, atractivos y establecimientos, en formato JPG, PNG o WebP de hasta 5 MB, se guardan en el disco público de Laravel (`storage/app/public`) y se publican mediante el enlace simbólico `public/storage`. La base de datos solo almacena la ruta de cada imagen.

### Variables de configuración

La configuración se define en el archivo `.env`, excluido del repositorio. Las variables que contienen credenciales se tratan como secretos.

| Variable | Valor previsto | Tratamiento |
|---|---|---|
| `APP_ENV` y `APP_DEBUG` | `production` y `false` | Evita mostrar errores internos. |
| `APP_KEY` | Clave del entorno de origen | Secreto; se conserva para no invalidar sesiones. |
| `APP_URL` | `https://<dominio o IP>` | URL pública de la máquina virtual. |
| `DB_HOST` y `DB_PORT` | `127.0.0.1` y `5432` | Conexión solo local. |
| `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` | `tourismcloud`, `tc_app` y contraseña generada | La contraseña es secreto. |
| `FILESYSTEM_DISK` | `public` | Mantiene el almacenamiento de portadas. |
| `MAIL_*` y `GOOGLE_*` | Credenciales SMTP y OAuth con el nuevo dominio | Secretos; la URI de retorno se registra en Google. |
| `APP_TIMEZONE` y `LOG_LEVEL` | `America/Lima` y `warning` | Fechas coherentes y registros sin datos sensibles. |

---

## 2. Evaluación de compatibilidad

La evaluación se realizó sobre Ubuntu Server 24.04 LTS, sistema propuesto para la máquina virtual. La aplicación es compatible con este entorno sin modificar su código; solo requiere los ajustes de configuración que se describen a continuación.

### Dependencias que deben instalarse en Linux

Nginx, PHP 8.4 con PHP-FPM, PostgreSQL 16, Composer 2, Git, unzip y Certbot para el certificado HTTPS. Node.js solo se instalará si los recursos de la interfaz se compilan con Vite.

### Requisitos de PHP y extensiones

Ubuntu 24.04 trae PHP 8.3 en sus repositorios oficiales, por lo que PHP 8.4 se instalará desde el repositorio `ondrej/php`. Se requieren las extensiones `pgsql`, `mbstring`, `xml`, `curl`, `zip`, `gd`, `intl`, `bcmath` y `fileinfo`; esta última es necesaria para validar el tipo real de las imágenes. Además, PHP limita las cargas a 2 MB por defecto, mientras que la aplicación admite imágenes de 5 MB, de modo que deben ampliarse `upload_max_filesize` y `post_max_size` en PHP y `client_max_body_size` en Nginx.

### Acceso a la base de datos

Ubuntu 24.04 incluye PostgreSQL 16, la misma versión usada en las pruebas, por lo que el esquema se comportará igual que en local. La aplicación y la base compartirán la instancia y se conectarán por `127.0.0.1` con el usuario `tc_app`, sin privilegios de superusuario; el puerto 5432 no se abrirá al exterior.

### Archivos persistentes

Las portadas se guardarán en el disco persistente de la instancia, que conserva su contenido tras reinicios. Los directorios `storage` y `bootstrap/cache` deberán pertenecer al usuario `www-data` y será necesario recrear el enlace simbólico de almacenamiento. Como Linux distingue mayúsculas de minúsculas en los nombres de archivo, las pruebas de aceptación deberán recorrer todos los módulos para detectar diferencias.

---

## 3. Estrategia

### Justificación de la estrategia inicial

Se adopta el rehospedaje (*rehost*) en Compute Engine: trasladar la aplicación tal como funciona hoy a una máquina virtual Linux, con la base de datos y los archivos en la misma instancia. Es la opción de menor riesgo, porque no modifica el código ya verificado con pruebas automatizadas; cumple lo que la guía solicita para la primera unidad; permite documentar de forma explícita la configuración del servidor, la red y la seguridad; y mantiene un costo bajo al usar una sola instancia pequeña. La migración a servicios gestionados, como Cloud SQL y Cloud Storage, y la separación en microservicios se reservan para las unidades siguientes.

### Componentes que se migrarán primero

Primero se migrarán el código del commit fijado, la base de datos con sus datos aprobados y las portadas, porque conforman el flujo central del sistema y ninguno funciona sin los otros. Después se habilitarán las integraciones externas, es decir, el tipo de cambio, el correo y el inicio de sesión con Google, que solo pueden validarse con la aplicación operativa.

---

## 4. Arquitectura objetivo

### Diagrama previsto

Los usuarios acceden por HTTPS a una IP estática; el firewall solo admite tráfico web y SSH mediante Identity-Aware Proxy. Dentro de la instancia, Nginx entrega las solicitudes a PHP-FPM, que ejecuta Laravel y se conecta a PostgreSQL de forma local. Las portadas residen en el disco persistente, protegido con instantáneas.

```mermaid
flowchart TB
  U["Usuarios: administrador · operador turístico · proveedor · turista"]
  subgraph GCP["Google Cloud · proyecto TourismCloud AI"]
    FW["Firewall VPC: 80/443 público · 22 solo desde IAP"]
    subgraph VM["VM Compute Engine · Ubuntu 24.04 LTS · IP externa estática"]
      NG["Nginx · HTTPS (Let's Encrypt)"]
      PHP["PHP-FPM 8.4 · Laravel 13<br/>Blade · Sanctum · Socialite"]
      DB[("PostgreSQL 16<br/>solo 127.0.0.1:5432")]
      ST["Disco persistente<br/>storage/app/public (portadas)"]
      LG["Logs Laravel / Nginx"]
    end
    SN["Snapshots del disco"]
  end
  EXT["Servicios externos: API BCRP/SBS · Google OAuth · SMTP"]
  subgraph LOC["Se mantiene local"]
    DEV["Desarrollo y base _test (QA)"]
    GH["Repositorio GitHub"]
    BK["Respaldo previo · entorno de retorno"]
  end
  U -- "HTTPS 443" --> FW --> NG --> PHP
  PHP --> DB
  PHP --> ST
  PHP --> LG
  PHP -- "HTTPS saliente" --> EXT
  VM -.-> SN
  DEV --> GH
  GH -- "git clone del commit fijado" --> PHP
  BK -. "pg_dump / tar de portadas" .-> DB
```

### Qué se mantendrá en local y qué pasará a Cloud

| Componente | Se mantiene en local | Pasa a Google Cloud |
|---|---|---|
| Código fuente | Repositorio GitHub y entornos de desarrollo. | Copia del commit fijado. |
| Aplicación web | Instancia local de desarrollo. | Nginx, PHP-FPM 8.4 y Laravel 13. |
| Base de datos | Bases de desarrollo y de QA. | PostgreSQL 16 de demostración. |
| Portadas | Copia de respaldo. | Disco persistente de la instancia. |
| Secretos | Gestor de contraseñas del equipo. | Archivo `.env` protegido. |
| Respaldo y retorno | Entorno local operativo. | Instantáneas y volcados de la base. |

---

## 5. Secuencia

La migración se ejecuta en siete pasos, precedidos por el respaldo descrito en la sección de riesgos y reversión.

| Paso | Actividades | Responsable | Evidencia |
|---|---|---|---|
| 1. Preparar VM | Crear la instancia e2-small con Ubuntu 24.04, disco de 20 GB y cuenta de servicio dedicada; habilitar SSH por Identity-Aware Proxy. | Cloud | Captura con región, zona y recursos. |
| 2. Instalar runtime y servidor web | Instalar PHP 8.4 y extensiones, Nginx, PostgreSQL 16 y Composer; ampliar límites de carga y configurar el sitio con raíz en `public`. | Cloud | Versiones instaladas. |
| 3. Configurar variables | Crear el `.env` de producción en un directorio compartido con permisos 640, reutilizando la `APP_KEY` de origen. | Seguridad | Archivo presente, sin mostrar valores. |
| 4. Transferir código | Clonar el commit fijado, enlazar el `.env`, instalar dependencias con `composer install --no-dev` y asignar permisos a `www-data`. | Datos y backend | Hash del commit. |
| 5. Crear o importar BD | Crear usuario y base; importar el volcado con `pg_restore` o ejecutar migraciones y seeders; copiar portadas y recrear `storage:link`. | Datos y backend | Estado de migraciones y conteos. |
| 6. Configurar red y firewall | Reservar la IP estática, crear las reglas mínimas, eliminar las reglas abiertas por defecto y emitir el certificado HTTPS. | Cloud y Seguridad | Reglas exportadas y URL segura. |
| 7. Probar y habilitar acceso | Ejecutar las pruebas de aceptación y, si se aprueban, publicar la URL de demostración. | QA | Registro de pruebas con fecha. |

---

## 6. Seguridad

### SSH

El acceso administrativo se realiza por SSH mediante un túnel de Identity-Aware Proxy, autenticado con la cuenta de Google de cada integrante y claves de OS Login, sin contraseñas ni acceso directo como root. Solo los integrantes con función Cloud pueden conectarse.

### Reglas de firewall mínimas

Solo se permite el tráfico indispensable. Las reglas predeterminadas `default-allow-ssh` y `default-allow-rdp` se eliminan.

| Regla | Puerto | Origen | Propósito |
|---|---|---|---|
| `allow-web` | TCP 80 y 443 | Cualquier origen | Acceso público a la aplicación. |
| `allow-ssh-iap` | TCP 22 | `35.235.240.0/20` | SSH solo desde Identity-Aware Proxy. |
| Sin regla | TCP 5432 | Ninguno | PostgreSQL inaccesible desde fuera. |

### Permisos

En Google Cloud, solo la función Cloud administra la instancia y el resto del equipo tiene acceso de lectura; la máquina usa una cuenta de servicio limitada a escribir registros y métricas. En el servidor, `www-data` solo puede escribir en `storage` y `bootstrap/cache`. En la base de datos, `tc_app` solo es propietario de `tourismcloud`. En la aplicación se mantienen el control por roles y la verificación de titularidad ya implementados.

### Gestión de secretos

La `APP_KEY`, la contraseña de la base y las credenciales de OAuth y correo existen únicamente en el `.env` del servidor, con propietario `root`, grupo `www-data` y permisos 640. El archivo no se versiona y los secretos se comparten solo mediante un gestor de contraseñas.

### HTTPS previsto

Se emitirá un certificado gratuito de Let's Encrypt con Certbot, que se renueva automáticamente. Nginx redirigirá HTTP hacia HTTPS y las cookies de sesión se marcarán como seguras. Se requiere un dominio, que puede ser propio o derivado de la IP estática.

### Protección de credenciales

El modo de depuración permanece desactivado para que los errores no revelen información interna; Nginx bloquea el acceso a archivos ocultos como `.env` y `.git`; las contraseñas de usuarios se almacenan cifradas; los respaldos se transfieren por canales cifrados y se eliminan del servidor tras la importación; y ninguna evidencia debe mostrar el contenido del `.env`.

---

## 7. Pruebas de aceptación

Tras la migración, QA ejecutará en la instancia las siguientes verificaciones, registrando para cada una la fecha, el commit desplegado y una captura. La migración se acepta cuando se aprueban todas las verificaciones marcadas como críticas.

| Categoría | Verificación | Resultado esperado | Crítica |
|---|---|---|---|
| Inicio de sesión | Ingresar con administrador, operador, proveedor y turista. | Cada perfil accede solo a sus áreas. | Sí |
| Inicio de sesión | Abrir un área de otro rol o datos de otro turista. | Acceso rechazado sin alterar datos. | Sí |
| Operaciones críticas | Como operador, registrar una actividad y una ruta con dos paradas. | Se guardan con su orden; los datos inválidos se rechazan. | No |
| Operaciones críticas | Como turista, registrar preferencias, crear un itinerario y ver la agenda. | Itinerario acorde con presupuesto, horario e intereses. | Sí |
| Persistencia | Cerrar sesión, reiniciar la instancia y volver a consultar el itinerario. | Los datos se conservan y los servicios inician solos. | Sí |
| Persistencia | Comparar migraciones aplicadas y conteos por tabla con el origen. | Coincidencia total. | Sí |
| Carga de archivos | Subir una portada WebP de unos 4 MB. | Se guarda y se muestra. | No |
| Carga de archivos | Subir un SVG y una imagen mayor de 5 MB. | Ambos se rechazan. | No |
| Conectividad | Abrir la URL desde una red externa por HTTP y HTTPS. | Certificado válido y redirección a HTTPS. | Sí |
| Conectividad | Consultar el endpoint de tipo de cambio. | Respuesta 200 con la tasa o 503 con mensaje. | No |
| Conectividad | Intentar acceder al puerto 5432 y a `/.env` desde fuera. | Conexión rechazada y error 403 o 404. | No |

---

## 8. Riesgos y reversión

### Riesgos de incompatibilidad, pérdida de datos e indisponibilidad

| Tipo | Riesgo | Impacto | Mitigación |
|---|---|---|---|
| Incompatibilidad | PHP 8.4 ausente en el repositorio oficial | Alto | Instalar desde `ondrej/php` y validar con Composer. |
| Incompatibilidad | Extensión faltante o límite de carga bajo | Medio | Aplicar la lista de extensiones y probar la carga de archivos. |
| Pérdida de datos | Falla al exportar o importar la base | Alto | Respaldo previo probado y comparación de conteos. |
| Pérdida de datos | Portadas incompletas o sin permisos | Medio | Comparar número de archivos y asignar permisos a `www-data`. |
| Indisponibilidad | Memoria insuficiente en e2-small | Medio | Monitorear y escalar a e2-medium si es necesario. |
| Indisponibilidad | Error de configuración en firewall o Nginx | Alto | Validar con `nginx -t` y probar desde una red externa. |
| Indisponibilidad | Tiempo insuficiente antes de la demostración | Alto | Ensayar la migración con anticipación. |

### Respaldo previo

Antes de migrar se genera un volcado de la base con `pg_dump`, comprobado mediante una restauración en una base vacía; un archivo comprimido con las portadas; y el registro del commit junto con una copia protegida del `.env`. Todo se guarda fuera de la instancia. Una vez operativa, se toma una instantánea del disco antes de cada actualización.

### Procedimiento para volver al entorno anterior

Si falla una verificación crítica que no puede corregirse a tiempo, se detecta pérdida de datos o se expone una credencial, Coordinación decide revertir y se procede así:

1. Detener Nginx en la instancia para retirar el tráfico.
2. Continuar la operación en el entorno local, que se conserva intacto durante toda la migración.
3. Exportar los datos creados en la nube que deban conservarse.
4. Restaurar la última instantánea válida o recrear la instancia desde los respaldos.
5. Verificar inicio de sesión, conteos y flujo del turista antes de reabrir el acceso, y registrar la causa y la corrección.

---

## 9. Costos

### Estimación preliminar de recursos necesarios

Se requiere una instancia e2-small, con 2 vCPU compartidas y 2 GB de RAM, en la región `southamerica-west1` de Santiago de Chile, la más cercana al Perú; un disco persistente balanceado de 20 GB; una IP externa estática; tres instantáneas del disco; y Cloud Logging dentro de su cuota gratuita. La capacidad de la instancia se confirmará con las pruebas de aceptación.

### Supuestos

Se consideran dos escenarios: continuo, con la instancia encendida las 730 horas del mes, y académico, con unas 60 horas mensuales de trabajo y demostraciones. Se asumen 10 GB de instantáneas, 5 GB de tráfico saliente al mes y menos de 50 GB de registros. Los precios de lista en dólares se convirtieron a S/ 3,43 por dólar; los montos son referenciales, no incluyen impuestos y pueden cubrirse con el crédito de prueba de Google Cloud.

### Recursos que generan costo

| Recurso | Qué genera el costo | Tarifa | Continuo | Académico |
|---|---|---|---:|---:|
| Máquina virtual e2-small | Horas encendida. | S/ 0,082 por hora | S/ 60,09 | S/ 4,94 |
| Disco de 20 GB | Capacidad reservada, aun con la instancia apagada. | S/ 0,49 por GB al mes | S/ 9,81 | S/ 9,81 |
| IP estática | Horas reservada; cuesta el doble si la instancia está apagada. | S/ 0,017 a S/ 0,034 por hora | S/ 12,52 | S/ 24,01 |
| Instantáneas | Gigabytes almacenados. | S/ 0,17 por GB al mes | S/ 1,72 | S/ 1,72 |
| Tráfico saliente | Datos enviados a Internet. | S/ 0,41 por GB | S/ 2,06 | S/ 2,06 |
| Cloud Logging | Registros por encima de 50 GB. | S/ 1,72 por GB | S/ 0,00 | S/ 0,00 |
| **Total mensual** | | | **S/ 86,20** | **S/ 42,54** |

El costo mensual estimado es de S/ 86,20 con la instancia siempre encendida y de S/ 42,54 en el escenario académico. En este último, la IP estática es el recurso más costoso, por lo que conviene liberarla al finalizar el curso. El monto definitivo se confirmará con la calculadora de precios de Google Cloud antes del despliegue.
