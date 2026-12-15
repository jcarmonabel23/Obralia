# Obralia: plan de implementación

Sistema web de **presupuesto y control de obras** (presupuestos con análisis de precios unitarios,
cronograma, valuaciones, reconsideraciones de precios y cierre de obra), construido sobre **Laravel + PostgreSQL**. Es un desarrollo **propio e
independiente**: no comparte código, dependencias ni servicios con FabriHub ni con otros sistemas.

- Nombre: **Obralia**.
- Multimoneda: **USD** y **Bolívar (VES)** con la tasa oficial **BCV**, con histórico (la paralela se retiró el 15/12/2026).
- **Multiempresa** desde el inicio: cada usuario elige la constructora con la que trabaja y sus permisos dependen de ella.
- Rama de desarrollo: `dev` → `qa` → `main`.

> **Estado (15/12/2026):** fases 0 a 12 terminadas (la 5, migración de datos de otro sistema, se retiró); la interfaz web es Blade + Livewire dentro de la aplicación Laravel. Falta la fase 13 (producción). Ver la tabla de la sección 8.

---

## 1. Arquitectura

Una aplicación Laravel (`api/`) que sirve la interfaz web y la API REST, con su Dockerfile propio:

```
 Navegador / otros clientes
    │ http(s)://obralia  (un solo origen; TLS en un proxy inverso delante)
    ▼
┌───────────────────────────────┐  api/  — Laravel 12 (PHP 8.4).
│ nginx + php-fpm (contenedor)  │  Interfaz web: Blade + Livewire 3 (Alpine) + Tailwind 4, sesión de Laravel
│ + queue worker + scheduler    │  enlazada a user_sessions, CSP estricta. API REST /api/v1 (Bearer + cookie
└──────────────┬────────────────┘  httpOnly de refresh) para móvil e integraciones. Ambas usan los mismos Services.
               │ PDO pgsql (red interna "datos", sin salida)
┌──────────────▼────────────────┐
│ PostgreSQL 16                 │  Rol owner (migraciones) y rol app (solo DML). RLS FORCE por empresa,
└───────────────────────────────┘  trigger de auditoría, extensiones pgcrypto/pg_trgm/unaccent.
   + mailpit (dev) · backup (pg_dump diario 7d/4s/6m) · pgAdmin (perfil tools)
```

**Decisión tomada:** la interfaz web vive en la misma aplicación Laravel (fase 12; antes era una SPA React aparte en
`web/`). La API REST se mantiene como contrato estable para otros clientes. Sin CORS: todo bajo el mismo origen.

## 2. Stack

| Capa | Tecnología |
|---|---|
| Aplicación (`api/`) | Laravel 12, PHP 8.4, `brick/math` (decimales exactos), colas en base de datos, Scheduler, tokens opacos propios (sin JWT ni Sanctum) |
| Interfaz web (`api/resources`) | Blade + Livewire 3 (con Alpine), Tailwind 4, Vite 6, íconos Tabler en SVG; gráficos (Gantt, curva S, histogramas) en SVG generado en el servidor |
| BD | PostgreSQL 16; migraciones Laravel con SQL crudo para RLS, funciones y triggers |
| Pruebas | PHPUnit (cálculo, parsers de tasas, autenticación, aislamiento por empresa) + `scripts/smoke.sh` end-to-end |
| Infra | Docker Compose: `db`, `migrate`, `api`, `queue`, `scheduler`, `mailpit`, `backup`, `pgadmin` (perfil tools) |
| Reportes (fase 4+) | PDF con dompdf, Excel con PhpSpreadsheet |

## 3. Seguridad y permisos

| Nivel | Implementación en Laravel |
|---|---|
| **1. Identidad** | Login email + contraseña (bcrypt 12). Política: ≥10 caracteres, mayúscula, número y símbolo. **Cambio obligatorio** en el primer ingreso. `users_passwords_history`: no reutilizar las últimas 5 |
| **2. Segundo factor** | **OTP de 6 dígitos por correo**, guardado hasheado, vence a los 5 min, 3 intentos (`users_otp`). Activo por defecto; se puede desactivar por usuario (`users.otp_enabled`), queda en la bitácora |
| **3. Sesión** | Interfaz web: sesión de Laravel (cookie httpOnly, regenerada al ingresar) enlazada a una fila de `user_sessions`. API: token de acceso opaco de 15 min (solo en memoria del navegador) + token de refresh rotativo de 8 h en cookie `httpOnly; SameSite=Strict` limitada a `/api/v1/auth`. Ambos se guardan hasheados (SHA-256). Reutilizar un refresh ya rotado revoca la sesión (robo). Cierre por inactividad (30 min), "cerrar todas las sesiones" y revocación por sesión |
| **4. Fuerza bruta** | 5 intentos fallidos bloquean la cuenta 15 min. `RateLimiter` por IP en `/login`, `/otp`, `/forgot-password`. Todo en `users_auth_history` (IP, user-agent, trace_id) |
| **5. RBAC por módulo y por empresa** | `catalogs_modules` (árbol módulo → pantalla), `catalogs_permissions` (slugs `access, view, view_all, add_new, edit, delete, download, import, approve, close, configure`), `catalogs_roles.permissions` y `users_modules(role_ids[], permissions[])`. **Permisos efectivos = unión de roles + extras**, resueltos al iniciar sesión y cacheados. Las asignaciones (`user_modules`) son **por empresa**: un usuario puede ser presupuestista en una constructora y consulta en otra. Administrador de empresa = todos los permisos de su empresa; administrador de plataforma = todo. Backend: middleware `module:PRC_INPUTS,edit` en cada ruta. Interfaz web: menú filtrado, `Ui::can()` en las vistas y permiso de cada acción de Livewire; ocultar no basta, autoriza el servidor |
| **6. Alcance de datos** | `users_projects`: un residente/inspector sólo ve sus obras. `view` = lo propio, `view_all` = todo |
| **7. Segregación de funciones** | Quien elabora una valuación no la aprueba; quien carga una tasa manual no la aprueba; cerrar una obra exige `close`. Presupuesto **protegido** sólo se modifica con `configure` |
| **8. Auditoría** | Middleware `TraceId` (`x-trace-id`) + `trace_api_logs`. Trigger genérico `fn_audit()` (old/new JSONB) en tablas de negocio; un middleware hace `SET LOCAL app.user_id/app.company_id` en cada transacción. El rol de la app no puede `UPDATE/DELETE` en `audit_log`. `metrics_module_usage` registra visitas |
| **9. Aplicación** | FormRequests en toda entrada, Eloquent/Query Builder parametrizado, CSP + headers (helmet equivalente con middleware), CSRF de Laravel, errores sin stack en producción |
| **10. Infraestructura** | La app conecta con rol DML (no superusuario); migraciones con rol owner. BD sólo en red interna, contenedores `read_only` y `no-new-privileges`, respaldos diarios, pgAdmin en 127.0.0.1 |
| **Multiempresa** | Desde el inicio: `companies`, `users_companies`, `company_id` + **RLS** en tablas de negocio, FK compuestas, administrador de plataforma vs. administrador de empresa, selector de empresa en la cabecera |

**Roles semilla:** `ADMIN`, `ESTIMATOR` (presupuestista/ingeniero de costos), `PLANNER` (planificación y
cronograma), `RESIDENT` (ingeniero residente: mediciones), `INSPECTOR` (aprueba mediciones y valuaciones
por el contratante), `ACCOUNTANT` (administración: tasas, anticipos, retenciones), `VIEWER`.

## 4. Multimoneda USD / VES

1. **Catálogos:** `currencies` (USD, VES) y `exchange_rates(rate_date, rate_type BCV, rate NUMERIC(20,8) Bs. por US$,
   source BCV|DOLARAPI|MANUAL, status, approved_by)`. El programador consulta el BCV (y DolarApi, solo la oficial, de respaldo)
   a las 08:30, 13:30 y 17:30; si falla se carga a mano y la aprueba otro usuario (segregación de funciones).
2. **Cada precio guarda su moneda de origen:** un insumo puede cotizarse en USD (cemento importado) o en
   VES (mano de obra por tabulador). `price NUMERIC(20,4)` + `currency_id`.
3. **Cada obra tiene una moneda de contrato** (USD o VES) y opcionalmente una **moneda de referencia**.
   Al calcular un APU, cada insumo se convierte a la moneda del contrato con la tasa de la **fecha de
   presupuesto** (guardada en la obra: `budget_rate_date`, `budget_rate`).
4. **Documentos con tasa congelada:** valuaciones, actas de aumentos/disminuciones y cierre guardan
   `rate_used` y montos en ambas monedas al momento de su aprobación. Nunca se recalcula un documento
   aprobado con la tasa de hoy.
5. **Visualización dual:** toggle USD/Bs en cabecera; todo reporte imprime moneda de contrato y su
   equivalente con la tasa y fecha indicadas al pie.
6. **Aritmética exacta:** `brick/math` en PHP y `NUMERIC` en PostgreSQL. Nada de `float`. Reglas de redondeo
   parametrizables (2 decimales en totales, 4 en precios unitarios, 8 en tasas).
7. **Diferencial cambiario en reconsideraciones:** además de la fórmula polinómica por índices, se ofrece
   la reconsideración por variación de tasa para obras contratadas en VES con insumos dolarizados.

## 5. Módulos

| Módulo raíz | Pantallas (code) | Qué cubre |
|---|---|---|
| `DASHBOARD` | `DSH_INDICATORS`, `DSH_ALERTS`, `DSH_REPORTS` | Resumen: nº de obras/partidas, avance físico y financiero, curva S, tasa del día |
| `PRICES` (Base de datos de precios) | `PRC_MATERIALS`, `PRC_EQUIPMENT`, `PRC_LABOR` (cargos/tabulador), `PRC_FAMILIES` (canasta básica BCV), `PRC_UNITS`, `PRC_ITEMS` (partidas modelo con APU y código COVENIN), `PRC_PRICE_BOOKS` (bases de precios: importar/actualizar), `PRC_INDEXES` (índices BCV mensuales por familia) | "Base de datos", insumos, búsqueda dinámica, importar partida/insumo desde otra base, materiales regulados |
| `PROJECTS` (Obras) | `PRJ_PROJECTS` (datos de la obra/contrato), `PRJ_BUDGETS` (presupuesto + APU), `PRJ_MEASUREMENTS` (cómputos/mediciones), `PRJ_CHANGES` (aumentos, disminuciones, obras extras) | Ventana de proyectos, presupuesto, APU, obras extras |
| `SCHEDULE` (Cronograma) | `SCH_GANTT`, `SCH_CASHFLOW` (desembolsos y curva S), `SCH_RESOURCES` (histograma de MO y equipos) | Cronograma por días/semanas/meses con dependencias y % |
| `VALUATIONS` | `VAL_VALUATIONS`, `VAL_ADVANCES` (anticipos y amortización), `VAL_DEDUCTIONS` (retenciones/deducciones de carátula) | Valuaciones, carátula, valuación final |
| `ESCALATION` (Reconsideraciones) | `ESC_POLYNOMIAL` (fórmula polinómica por índices), `ESC_INPUTS` (por variación de precios de insumos), `ESC_EXCHANGE` (por diferencial cambiario) | Reconsideración de precios (Decreto 1.417), incidencia por familias |
| `CLOSING` | `CLS_CLOSING` (cuadro de cierre, liquidación, acta de terminación) | Cierre de obra |
| `SETTINGS` | `SET_COMPANY`, `SET_PARAMETERS` (horas/día, FCAS, bonos, % indirectos por defecto, IVA), `SET_CURRENCIES` (monedas y tasas), `SET_COST_STRUCTURES` (estructura estándar y estructura tipo Industria Petrolera), `SET_SEQUENCES` | Parámetros de la empresa, firmas, moneda, costos indirectos, estructuras de costo |
| `ADMIN` | `ADM_USERS`, `ADM_ROLES`, `ADM_MODULES`, `ADM_COMPANIES`, `ADM_AUDIT`, `ADM_METRICS` | Nuevo (seguridad y administración) |

## 6. Modelo de datos (resumen)

Convenciones: tablas en inglés snake_case, catálogos con prefijo `catalogs_`, PK `uuid`, `code`
de negocio único por empresa, columnas `is_active, order_list, metadata JSONB, created_at/by,
updated_at/by`, `COMMENT ON` en todas las columnas, `company_id` + RLS en tablas de negocio.

| Bloque | Tablas |
|---|---|
| Seguridad | `users`, `users_companies`, `users_modules`, `users_projects`, `users_sessions`, `users_auth_history`, `users_passwords_history`, `users_otp`, `catalogs_roles`, `catalogs_permissions`, `catalogs_modules`, `audit_log`, `trace_api_logs`, `metrics_module_usage`, `notifications` |
| Empresa / parámetros | `companies`, `parameters` (clave/valor tipado), `document_sequences`, `signatures`, `cost_structures` (+ `cost_structures_items`: administración, imprevistos, utilidad, financiamiento, etc.), `labor_burden_factors` (FCAS/prestaciones), `bonuses` (tipo, monto, condición de aplicación) |
| Monedas | `catalogs_currencies`, `exchange_rates` |
| Precios | `catalogs_units`, `input_families` (canasta BCV), `family_indexes(family, month, value)`, `inputs` (tipo MATERIAL/EQUIPMENT/LABOR, unidad, familia, precio, moneda, `waste_pct` por defecto, depreciación/alquiler para equipos, salario diario para MO), `inputs_prices_history`, `price_books`, `item_templates` (partida modelo: código, COVENIN, descripción, unidad, rendimiento), `item_templates_inputs` |
| Obras | `projects` (contrato, propietario/ente, ubicación, fechas, moneda, tasa y parámetros congelados, `is_protected`, totales), `project_users` (alcance de quien solo ve lo propio), `project_inputs` (insumos de la obra con su precio), `budget_items` (capítulos y partidas: nº alterno, código, COVENIN, cantidad, rendimiento, precio asumido, porcentajes propios, tipo ORIGINAL/EXTRA/ADDITIONAL), `budget_item_inputs` (APU: insumo, cantidad, desperdicio, depreciación) |
| Mediciones | `measurements` (partida, fecha, descripción, largo × ancho × alto × veces = cantidad, estado DRAFT/APPROVED) |
| Cronograma | `schedule_tasks` (partida, inicio, duración, holgura), `schedule_dependencies` (predecesora, tipo FC/CC, % de dependencia, desfase), `schedule_baselines` |
| Valuaciones | `valuations` (nº o texto alterno p. ej. "Val. Última", período, fecha, estado, tasa congelada), `valuations_items` (cantidad del período, acumulado), `advances`, `advances_amortizations`, `valuations_deductions` |
| Cambios | `change_orders` (AUMENTO/DISMINUCION/EXTRA/ADICIONAL, acta, aprobación), `change_orders_items` |
| Reconsideraciones | `escalations` (método, valuación base, índices inicial y final, % anticipo a descontar), `escalations_families` (coeficiente de incidencia, índices, variación), `escalations_items` |
| Cierre | `closings`, `closings_summary` |

### Reglas de cálculo

| Regla | Dónde vive | Cómo |
|---|---|---|
| Costo de mano de obra de la partida | `ApuCalculator` (PHP, probado con Pest) | Σ(cantidad × salario) × (1 + FCAS %) + bonos (cesta ticket, etc.) ÷ rendimiento |
| Costo de equipos | `ApuCalculator` | Σ(cantidad × costo × depreciación/tarifa) ÷ rendimiento |
| Costo de materiales | `ApuCalculator` | Σ(cantidad × precio × (1 + desperdicio %)) |
| Precio unitario | `ApuCalculator` | Costo directo × (1 + administración) × (1 + imprevistos) × (1 + utilidad) [+ financiamiento], según la estructura de costo de la obra o el override de la partida; **precio asumido** y **recálculo inverso** (ajustar rendimiento o utilidad para llegar a un precio dado) |
| Conversión de moneda | `Money` value object | Cada insumo se lleva a la moneda del contrato con la tasa de la obra |
| Presupuesto | `BudgetService` | Recalcular todo, proteger/desproteger, reordenar por COVENIN, compactar y renumerar, insertar espacios, total con/sin IVA, resumen por capítulo, presupuesto sin APU |
| Explosión de insumos | SQL (vista) | Total de materiales, equipos y MO requeridos por obra, con incidencia (gráfico) |
| Cronograma | `ScheduleService` | Duración = cantidad ÷ (rendimiento × cuadrillas); CPM con dependencias y % de avance requerido de la predecesora; vistas días/semanas/meses |
| Valuación | `ValuationService` | Cantidad del período ≤ presupuestado − valuado (si excede, sugiere aumento); amortización del anticipo proporcional; IVA; retenciones/deducciones de carátula; tasa congelada al aprobar |
| Reconsideración polinómica | `EscalationService` | Coeficientes de incidencia por familia a partir del APU; P = P0 × Σ(coef × I1/I0); descuento por anticipo recibido (Art. 62, Decreto 1.417); verificación "OK/ERROR" cuando hay insumos sin familia o precios asumidos |
| Cierre | `ClosingService` | Original + aumentos + extras − disminuciones vs. valuado; saldo a favor/en contra |

## 7. Interfaz web (`api/`, Blade + Livewire)

```
api/app/Livewire/       una clase por pantalla: Auth, Account, Admin, Settings, Prices, Projects, Schedule,
                        Valuations, Escalations, Closing, Dashboard (+ Home); base Component (permisos, toasts,
                        llamadas en proceso a la API con App\Support\Web\Api) y CrudPage para listados
api/resources/views/    layout (menú por permisos, selector de empresa, US$/Bs., tasas, alertas), livewire/ y partials/
api/app/Http/Controllers/Web/DownloadController.php   descargas PDF/Excel con el permiso de cada módulo
api/routes/web.php      rutas en español con el middleware module:CÓDIGO,access
```

Paleta propia ocre/terracota, Inter, modo claro/oscuro. La ficha de partida muestra el APU
(materiales / equipos / mano de obra, prestaciones, bonos, administración y utilidad) y permite
recalcularlo al vuelo en US$ o Bs. con la tasa BCV y con porcentajes alternos. Búsqueda dinámica
por prefijo y con `*` para "contiene".

## 8. Plan por fases

| Fase | Entregable | Estado |
|---|---|---|
| **0. Base** | Proyectos `api/` y `web/` independientes, Docker Compose, roles de BD, `.env.example`, health check, respaldos | ✅ Terminada |
| **1. Seguridad + multiempresa** | Login + OTP + cambio obligatorio, política y bloqueo, tokens con rotación, RBAC por módulo **y por empresa**, RLS, selector de empresa, administración de usuarios/roles/módulos/empresas, auditoría y trazas | ✅ Terminada |
| **2. Parámetros y monedas** | Datos de empresa, parámetros de cálculo, bonos, firmas, correlativos; USD/VES, tasa **BCV** (consulta automática 3 veces al día + carga manual con aprobación por otro usuario), conversor | ✅ Terminada |
| **3. Base de precios** | Bases de precios, unidades, familias e índices, insumos con historial y ajuste porcentual, partidas con APU editable en US$/Bs. | ✅ Terminada |
| **4. Obras y presupuesto** | Datos de la obra, presupuesto con APU, operaciones del presupuesto (recalcular, proteger, reordenar, renumerar, precio asumido, recálculo inverso), resumen, explosión de insumos, PDF/Excel | ✅ Terminada |
| **5. Migración de datos** | Importar bases y obras de otro sistema | Retirada (14/12/2026): las bases y las obras se cargan en Obralia |
| **6. Cronograma** | Gantt con dependencias y %, línea base, desembolsos, curva S, histograma | ✅ Terminada (ruta crítica, calendario y feriados, PDF y Excel) |
| **7. Mediciones y valuaciones** | Mediciones, valuaciones, anticipo y amortización, deducciones, IVA, carátula, tasa congelada, flujo de aprobación | ✅ Terminada (carátula y detalle en PDF/Excel, curva S real) |
| **8. Aumentos, disminuciones y obras extras** | Actas de cambio y partidas extra | ✅ Terminada (actas con aumentos, disminuciones y obras extras con análisis o precio convenido; PDF y Excel) |
| **9. Reconsideraciones** | Fórmula polinómica por índices, por insumos y por diferencial cambiario | ✅ Terminada (una por valuación aprobada y método; descuento del anticipo; PDF y Excel) |
| **10. Cierre de obra** | Cuadro de cierre, valuación final, acta | ✅ Terminada (liquidación, acta de terminación, bloqueo de la obra cerrada; PDF y Excel) |
| **11. Tablero, alertas y reportes** | KPIs, alertas, catálogo de reportes | ✅ Terminada (cartera con avance real y programado, alertas por usuario, catálogo de reportes; PDF y Excel) |
| **12. Interfaz web en Laravel** | Reemplazar la SPA React (`web/`) por Blade + Livewire dentro de `api/`, pantalla por pantalla: 12.1 base (ingreso, sesión, menú, mi cuenta); 12.2 seguridad y parámetros; 12.3 base de precios; 12.4 obras y presupuesto; 12.5 cronograma; 12.6 mediciones y valuaciones; 12.7 modificaciones, reconsideraciones y cierre; 12.8 tablero, alertas y reportes; 12.9 retiro de `web/` | ✅ Terminada |
| **13. Producción** | Endurecimiento, `DEPLOY.md`, HTTPS, restauración de respaldos probada | Pendiente |

## 9. Decisiones tomadas

1. **Independencia total de FabriHub:** sin código, paquetes ni servicios compartidos. Solo se conservan ideas
   generales de seguridad (OTP, RBAC por módulo, RLS, auditoría), implementadas desde cero.
2. **API REST propia** (`api/`, Laravel) para cualquier cliente. La SPA separada (`web/`) se reemplazó en la fase 12 por la
   interfaz Blade + Livewire en la misma aplicación (decisión 21).
3. **Multiempresa desde el inicio**, con permisos atados a la empresa activa y tres empresas de prueba.
4. **Solo tasa BCV** (la paralela se retiró el 15/12/2026): desde bcv.org.ve (la imagen incluye el certificado
   intermedio que su servidor no envía), con ve.dolarapi.com (oficial) de respaldo; cargas manuales con segregación de funciones.
5. **Sin importación de otros sistemas** (decidido el 14/12/2026): las bases de precios y las obras se cargan en
   Obralia. Los datos de prueba usan una base de precios de referencia propia.
6. **Insumos propios de la obra (fase 4):** cada obra tiene su copia de los insumos (`project_inputs`) con un solo
   precio por insumo, compartido por todas sus partidas. Cambiarlo recalcula la obra; cambiar la base de precios no
   la toca hasta usar *Traer precios de la base*.
7. **Parámetros y tasa congelados en la obra:** porcentajes, IVA, bonos y tasa se copian al crearla. La tasa siempre
   sale de las aprobadas a la fecha del presupuesto; no se puede escribir a mano en la obra.
8. **Numeración automática:** las partidas se numeran solas según su orden, así que no hacen falta las opciones
   "insertar espacios" ni "compactar". Un Nº alterno por partida permite imprimir otro número.
9. **Capítulos como renglones:** una partida pertenece al último capítulo que la precede.
10. **Cronograma calculado, no guardado (fase 6):** las fechas salen siempre del presupuesto vigente (cantidad ÷
    (rendimiento × cuadrillas)), las precedencias y el calendario de la obra. Solo se guardan los ajustes (cuadrillas,
    duración fija, "no antes de"), las precedencias y las líneas base, que son copias inmutables para comparar.
11. **Precedencias:** fin-comienzo con % de avance de la predecesora (3FC50%) y comienzo-comienzo,
    con desfase en días laborables. No hay fin-fin. Las precedencias circulares se rechazan.
12. **Alcance propio del cronograma:** *Ver todo* en el cronograma no da acceso a los presupuestos, y el programa no
    muestra montos; los desembolsos sí, en su propia pantalla.
13. **Desembolsos y recursos:** cada partida reparte su monto (sin IVA) y su mano de obra y equipos por igual entre sus
    días laborables. Los días de recursos suman lo mismo que la explosión de insumos. El avance real (curva S) sale de
    las valuaciones aprobadas, ubicadas en el período donde termina cada una.
14. **Valuaciones (fase 7):** solo se valúa una obra con el presupuesto protegido, y mientras tenga valuaciones no se
    desprotege. Hay una sola valuación abierta por obra (borrador o enviada); la siguiente empieza el día después de
    la anterior. Lo valuado acumulado no puede pasar de lo presupuestado: la diferencia va a un aumento (fase 8).
15. **Separación de funciones:** quien elabora o envía una valuación no la aprueba, y quien carga una medición no la
    aprueba. Solo las mediciones aprobadas pasan a una valuación.
16. **Montos de la carátula:** amortización = % de anticipo × monto valuado, sin pasar del saldo recibido; la valuación
    final amortiza todo el saldo. El IVA va sobre el neto (o sobre la utilidad si la obra lo aplica así) y cada
    retención sobre su base (monto valuado, neto o IVA). La tasa se congela al aprobar; reabrir la suelta y solo se
    reabre la última valuación.
17. **Modificaciones de obra (fase 8):** el presupuesto protegido es el contrato original y no se toca. Los aumentos,
    disminuciones y obras extras van en actas (borrador → enviada → aprobada, aprueba otra persona, una abierta por obra).
    Cantidad contratada = original + variaciones aprobadas; valuaciones y mediciones usan esa cantidad. Las obras extras
    son partidas nuevas (con el análisis de la base de precios de la obra o a precio convenido), numeradas E1, E2… Una
    disminución no puede dejar una partida por debajo de lo ya valuado. Un acta aprobada no se reabre: se corrige con
    otra. El cronograma y la curva S programada siguen el presupuesto original; las copias de obra no llevan extras.
18. **Reconsideraciones (fase 9):** se reconsidera lo ejecutado en una valuación aprobada, una por valuación y método,
    con el mismo flujo de aprobación. Fórmula polinómica: coeficiente de cada familia = su parte del costo directo de lo
    valuado según los análisis de precio (mano de obra con prestaciones y bonos, equipos por día ÷ rendimiento), y
    variación = monto × coeficiente × (I1 ÷ I0 − 1), con I0 del mes del presupuesto e I1 del mes de ejecución. Por
    insumos y por diferencial cambiario: cada partida valuada se recalcula con los precios o la tasa nuevos y su precio
    de contrato se ajusta en esa proporción. El diferencial cambiario solo aplica a contratos en Bs. A lo reconocido
    se le descuenta la parte del anticipo amortizado en la valuación. Insumos sin familia y partidas sin análisis no se
    ajustan (se avisa); sin índices no se puede enviar.
19. **Cierre de obra (fase 10):** uno por obra, con el mismo flujo de aprobación. No se envía con valuaciones, actas o
    reconsideraciones abiertas; la falta de valuación final, el anticipo sin amortizar y la obra no ejecutada solo se
    avisan. Liquidación sin IVA: saldo = reconsideraciones aprobadas − anticipo por amortizar (positivo, a favor del
    contratista). Al aprobar se congelan cuadro, liquidación y tasa, la obra pasa a TERMINADA y no admite valuaciones,
    mediciones, actas ni reconsideraciones. Un cierre aprobado no se reabre.
20. **Tablero (fase 11):** indicadores y alertas se calculan al consultar, sin tablas nuevas. Avance real = valuado
    aprobado ÷ presupuesto original; programado = curva S del cronograma a hoy; atrasada si el desvío pasa de 10 puntos.
    Alertas: por aprobar (solo a quien puede aprobar y no elaboró), devueltas (a quien elaboró), plazo vencido, atrasada,
    sin valuar en 45 días, tasas manuales por aprobar y BCV con 4 días o más. Los totales se separan por moneda, sin
    convertir. Los reportes por obra del catálogo usan la descarga de su módulo, con su permiso y alcance.
21. **Interfaz web en Laravel (fase 12):** la SPA React se reemplaza por Blade + Livewire 3 (con Alpine) y Tailwind 4,
    servidos por la misma aplicación Laravel. Las pantallas llaman a los mismos servicios que la API (no a la API por
    HTTP). La sesión web es una sesión de Laravel enlazada a una fila de `user_sessions` creada con el mismo flujo de
    contraseña + OTP (`AuthFlow`), así que aplican la misma inactividad, revocación y bitácora. Cada acción de Livewire
    vuelve a pasar por la autenticación y por el permiso del módulo de su página, y comprueba el permiso de la acción
    (editar, aprobar…). La API REST se mantiene para otros clientes. Terminada la migración (12.9) se retiró `web/`: la aplicación
    se publica en el 8088. Solo se confía en `X-Forwarded-*` si se define `TRUSTED_PROXIES` (proxy inverso con TLS);
    `AUTH_COOKIE_SECURE` marca como seguras la cookie de refresh y la de sesión web.
22. **Antes de producción (15/12/2026):** el código de verificación se puede desactivar por usuario (si trabaja en varias
    empresas, solo lo cambia el administrador de la plataforma). Cada empresa tiene logo (tabla `company_logos`,
    re-codificado como PNG para no guardar el archivo original) con la opción de mostrarlo en los reportes, y tres firmas
    fijas: elaborado, revisado y aprobado por (nombre y CIV), impresas en todos los PDF. Se retiró la tasa paralela:
    solo se usa la BCV.
