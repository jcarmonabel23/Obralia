# Obralia

Sistema web de presupuesto y control de obras, multiempresa y multimoneda
(US$ / Bs. con la tasa oficial BCV). Plan y decisiones: [PLAN.md](PLAN.md).

| Carpeta | Qué es |
|---|---|
| `api/` | Aplicación Laravel 12 (PHP 8.4, PostgreSQL 16): **interfaz web** (Blade + Livewire 3 + Tailwind 4) y **API REST** para otros clientes (prefijo `/api/v1`). |
| `deploy/` | Inicialización de la base (roles `owner`/`app`) y script de respaldos. |
| `scripts/` | `smoke.sh`: prueba end-to-end de la interfaz y la API contra los contenedores; `build-icons.mjs`: genera los íconos. |

## Arranque (Docker)

```bash
cp .env.example .env          # cambie APP_KEY y las contraseñas DB_*
docker compose up -d --build  # uso normal: el código va dentro de la imagen
```

- **Uso normal** (probar la aplicación): el código va dentro de la imagen, con OPcache sin revalidar y Laravel
  cacheado (configuración, rutas, vistas y eventos). Las páginas responden en 0,1–0,3 s. Tras cambiar el código:
  `docker compose up -d --build`.
- **Desarrollo** (editar y ver los cambios al instante): `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d`
  monta `api/` en el contenedor. En Windows y macOS esa carpeta compartida es muy lenta (cada página tarda segundos),
  así que úselo solo mientras edita. Las pruebas usan este modo (ver *Pruebas*).

- Aplicación: http://localhost:8088 (API en http://localhost:8088/api/v1) · Correo de desarrollo (OTP): http://localhost:8027
- Detrás de un proxy inverso con TLS, defina `TRUSTED_PROXIES` (su IP o `*`) y `AUTH_COOKIE_SECURE=true`.
- `migrate` ejecuta las migraciones y `obralia:install` (catálogos + administrador). Con `SEED_DEMO=true`
  carga además los datos de prueba.
- Generar `APP_KEY`: `docker compose run --rm migrate php artisan key:generate --show`.
- El administrador de plataforma es `ADMIN_EMAIL` con la clave `ADMIN_INITIAL_PASSWORD`; se le exige cambiarla.

### Publicar desde este PC (Cloudflare Tunnel)

```powershell
powershell -ExecutionPolicy Bypass -File scripts\tunnel\publicar.ps1            # publica y muestra la URL
powershell -ExecutionPolicy Bypass -File scripts\tunnel\publicar.ps1 -Detener   # vuelve al uso normal
```

- Usa un túnel rápido de Cloudflare (sin cuenta): sin abrir puertos en el router ni IP pública, con HTTPS de Cloudflare.
  La URL (`https://<algo>.trycloudflare.com`) se guarda en `TUNNEL_URL` del `.env`.
- La URL cambia cada vez que se ejecuta el script, y la app solo está en línea mientras el PC esté encendido.
  Al encender el PC, vuelva a ejecutarlo.
- Con el túnel, el puerto 8088 solo responde en este PC, las cookies son `Secure` y el límite de intentos de ingreso
  es 10 por minuto e IP (`TUNNEL_AUTH_IP_PER_MINUTE`).
- El correo sigue yendo a Mailpit: los usuarios de fuera **no reciben el código de verificación**. Configure un SMTP
  real (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`) o desactive el código para
  esos usuarios.
- Los usuarios y contraseñas demo son públicos: no los deje activos en una URL compartida.

### Datos de prueba (`SEED_DEMO=true`)

Contraseña de todos los usuarios demo: `Obralia*Demo2026` (no exigen cambio; **solo para pruebas**).
El código de verificación (OTP) llega a Mailpit.

### Opciones de la empresa y de los usuarios

- **Código de verificación:** por defecto se pide al ingresar. En *Seguridad → Usuarios → Datos* se puede desactivar
  para un usuario (entra solo con su contraseña). Si el usuario trabaja en varias empresas, solo lo cambia el
  administrador de la plataforma. Cada cambio queda en la bitácora de accesos.
- **Logo y firmas** (*Parámetros → Datos de la empresa*): logo PNG o JPG (se re-codifica y se reduce a 600 × 240 px)
  con la opción de mostrarlo en los reportes, y las firmas de *Elaborado*, *Revisado* y *Aprobado por* (nombre y CIV).
  Se imprimen en el encabezado y al pie de todos los PDF.
- **Tasa de cambio:** solo la oficial BCV (consulta automática al BCV, con DolarApi de respaldo, o carga manual aprobada
  por otro usuario).

| Usuario | Constructora Ávila | Obras del Lago | Ingeniería Orinoco |
|---|---|---|---|
| `gerente@obralia.local` | Administración completa | Consulta | — |
| `presupuesto@obralia.local` | Presupuestista (precios y obras) | — | Presupuestista |
| `residente@obralia.local` | — | Consulta; solo ve su obra asignada (LAG-001) | — |
| `administracion@obralia.local` | Tasas (aprueba) | Tasas | Tasas |
| `consulta@obralia.local` | Consulta + auditoría | Consulta + auditoría | Consulta + auditoría |

Bases de precios: cada constructora tiene la base *Precios de referencia 2026 (demo)*, con insumos y partidas
de ejemplo en US$ (precios ilustrativos, no son una cotización).

Obras: VIV-001 (Ávila), LAG-001 en bolívares y LAG-002 (Lago), ORI-001 (Orinoco). VIV-001 y LAG-001 traen el
programa encadenado. VIV-001 trae además anticipo, retenciones, mediciones, la valuación Nº 1 aprobada y la Nº 2 en
borrador, el acta de modificación Nº 1 aprobada (un aumento, una disminución y dos obras extras) y dos
reconsideraciones de la valuación 1: la Nº 1 polinómica aprobada y la Nº 2 por insumos en borrador. CAS-001 (Ávila)
es una obra terminada con valuación final, una reconsideración y su cierre aprobado. En Ávila,
`presupuesto@` elabora mediciones, valuaciones, actas, reconsideraciones y cierres, y `administracion@` los aprueba.

## Presupuestos

- **Alcance:** con *Ver todo* se ven todas las obras de la empresa; con *Ver lo propio*, solo las asignadas
  (*Obras → Usuarios asignados*).
- **Precio unitario:** el del APU o un *precio asumido*. *Llegar a un precio* despeja la utilidad o el rendimiento.
- **Proteger** bloquea cualquier cambio del presupuesto. Protege y desprotege quien tiene *Configurar*.
- **Descargas:** presupuesto (con o sin IVA), análisis e insumos en PDF y Excel.

## Cronograma

- Se calcula solo con el presupuesto: duración = cantidad ÷ (rendimiento × cuadrillas), en días laborables. Cambiar
  cantidades o rendimientos mueve el programa al instante.
- **Programa:** Gantt con ruta crítica y holguras. En cada partida: cuadrillas, duración fija (0 = hito),
  "no empezar antes de" y predecesoras (FC con % de avance, CC, desfase). *Encadenar* las ordena de una vez.
- **Calendario:** fecha de inicio, plazo, días laborables y feriados de la obra.
- **Líneas base:** foto del programa para comparar fechas y la curva S. Guardar una exige *Crear*; borrarla, *Eliminar*.
- **Desembolsos y curva S** y **Personal y equipos** por semana o por mes, con descarga en PDF y Excel.

## Mediciones y valuaciones

- **Mediciones** (*Obras → Mediciones*): cómputos por partida (largo × ancho × alto × veces, o cantidad directa;
  negativo descuenta). Las aprueba otra persona y solo las aprobadas pasan a una valuación.
- **Valuaciones:** exigen el presupuesto protegido. Una abierta a la vez por obra: borrador → enviada → aprobada.
  Quien la elabora o envía no la aprueba. Lo acumulado no puede pasar de lo presupuestado.
- **Carátula:** monto valuado − amortización del anticipo = neto; + IVA − retenciones = total a pagar, con su
  equivalente en la otra moneda. La tasa se congela al aprobar.
- **Anticipos y retenciones** por obra; las retenciones se copian a cada valuación nueva.
- **Descargas:** carátula y detalle en PDF, detalle con carátula en Excel, mediciones en PDF y Excel.
- La curva S muestra lo valuado (real) junto a lo programado.

## Aumentos, disminuciones y obras extras

- **Actas de modificación** (*Valuaciones → Modificaciones*): el presupuesto protegido es el contrato original y no
  cambia. Cada acta varía la cantidad contratada de las partidas (positivo = aumento, negativo = disminución) y agrega
  obras extras: desde la base de precios de la obra (con su análisis) o a precio convenido.
- Flujo borrador → enviada → aprobada; quien elabora o envía no aprueba. Una disminución no puede quedar por debajo de
  lo ya valuado. Un acta aprobada se corrige con otra.
- Al aprobar, valuaciones y mediciones toman el contrato modificado; las obras extras aparecen como E1, E2…
- **Descargas:** acta en PDF y Excel. La carátula de la valuación muestra el contrato original y las modificaciones.

## Reconsideraciones de precios

- **Reconsideraciones** (*Reconsideraciones*): ajustan el precio de lo ejecutado en una valuación aprobada, una por
  valuación y método:
  - **Fórmula polinómica:** incidencia de cada familia de insumos (sacada de los análisis de precio) × variación de su
    índice entre el mes del presupuesto y el de ejecución. Los índices se cargan en *Base de precios → Familias e índices*.
  - **Por insumos:** se cargan los precios nuevos de los insumos y cada partida valuada se recalcula.
  - **Diferencial cambiario** (contratos en Bs.): cada partida valuada se recalcula con la tasa de la ejecución.
- Se descuenta la parte cubierta por el anticipo amortizado en la valuación. Mismo flujo de aprobación (quien elabora
  no aprueba). Descargas en PDF y Excel.

## Cierre de obra

- **Cierre** (*Cierre de obra*): cuadro de cierre (cada partida contratada contra lo valuado, con lo no ejecutado) y
  liquidación (contrato modificado, valuado, reconsideraciones, anticipo, retenciones acumuladas y saldo). Sin cierre
  se ve como vista previa.
- Se inicia con las fechas de terminación, recepción provisional y del acta; se envía cuando no quedan documentos
  abiertos y lo aprueba otra persona. Al aprobar, la obra queda terminada y cerrada a documentos nuevos.
- **Descargas:** cuadro de cierre en PDF y Excel, acta de terminación en PDF.

## Tablero, alertas y reportes

- **Resumen e indicadores** (inicio): cartera de obras con contrato modificado, valuado, avance real contra lo
  programado por el cronograma, desvío, plazo y documentos en trámite; totales por moneda. Descarga en PDF y Excel.
- **Alertas** (también en la campana del encabezado): documentos por aprobar o devueltos, obras atrasadas, con plazo
  vencido o sin valuar, y tasas por aprobar o desactualizadas. Cada una enlaza a la pantalla donde se atiende.
- **Reportes:** catálogo con los reportes de la empresa (cartera de obras, registro de valuaciones) y los de cada
  obra (presupuesto, APU, insumos, cronograma, mediciones, cierre), según los permisos de cada usuario.

## Pruebas

```bash
# PHPUnit (usa la base obralia_test; se niega a correr contra otra)
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps migrate php artisan test
# End-to-end contra los contenedores (requiere datos demo y AUTH_IP_PER_MINUTE alto en .env)
docker run --rm --network obralia_app -v "$PWD/scripts:/s:ro" alpine:3.20 sh -c "apk add -q curl jq && sh /s/smoke.sh"
# Interfaz web (Tailwind + Livewire, con Vite): la imagen la compila sola; en desarrollo, tras cambiar vistas o estilos:
cd api && npm ci && npm run build
```
