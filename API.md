# API de Casa Pestalozzi

Referencia técnica de endpoints JSON. El registro ejecutable está en
`public/index.php` y la autorización vigente en
`services/Security/Permisos.php`/`PermisosUsuario.php`, subordinados al
[contrato rector](docs/arquitectura.md). Las tablas de rutas de este inventario
son una ayuda de lectura; no sustituyen el catálogo ni acreditan módulos pendientes.

## Dónde viven

No hay una carpeta de API. Las rutas viven en **dos archivos**:

| Qué | Dónde |
|---|---|
| **Registro de rutas** (URL → `Controller::metodo`) | `public/index.php` |
| **Quién puede llamarlas** | `services/Security/Permisos.php` → `clasificarDirecto()` y catálogo de módulos; constantes auxiliares según la ruta |
| Lógica de cada endpoint | `controllers/*Controller.php` → `services/` |

`Router.php` compara la URL **exacta** y sólo conoce GET, POST y DELETE: no hay
parámetros de ruta, los ids viajan por query string o en el cuerpo JSON. Una
ruta que no esté registrada responde 404 (`ErrorController::noEncontrado`).

El número de registros cambia con cada módulo. Revisar las rutas exactas y sus
verbos en el router al extender esta referencia; no deducir acceso de su prefijo.

## Cómo se protegen

`Auth::proteger()` corre antes del ruteo y usa `Permisos::clasificarDirecto()`
con el perfil actual de permisos usuario/unidad/módulo:

- Las APIs públicas están clasificadas expresamente; una API privada desconocida
  se deniega y no queda pública por omisión.
- Una ruta administrativa necesita el módulo y nivel de su caso de uso; un nombre
  de rol no concede acceso. Las rutas compartidas conservan sus controles propios.
- GET/HEAD solicitan lectura; mutaciones exigen edición o el permiso operativo
  correspondiente. Una sesión NIP no adquiere permisos administrativos.
- Las integraciones n8n entrantes exigen JWT HS256 y las salientes conservan sus contratos de transporte y los endpoints públicos
  de gestión mantienen sus tokens; no se les exige una sesión administrativa.
- El servicio vuelve a verificar ámbito, permisos y pertenencia del recurso. Los
  módulos futuros no se habilitan por agregar su ruta o su tabla.

Nomenclatura de la columna **Acceso**:

- `público`: sin sesión.
- `módulo: x`: sesión con el módulo `x` (basta uno si hay varios).
- `cualquier usuario del panel`: rutas compartidas (`COMPARTIDAS`).
- `secreto: Header`: secreto compartido en ese header HTTP.

---

## 1. Públicas: reservaciones de la landing

Controlador: `ReservacionController`. Las consume `src/js/` de la landing.

| Método | Ruta | Acción | Acceso |
|---|---|---|---|
| GET | `/api/reservaciones/horarios` | `horarios` | público |
| GET | `/api/reservaciones/disponibilidad` | `disponibilidad` | público |
| POST | `/api/reservaciones/retencion` | `retencion`: aparta temporalmente el lugar | público |
| POST | `/api/reservaciones/crear` | `crearVerificada` | público (contacto verificado) |
| POST | `/api/reservaciones/modificar` | `modificarPublica` | público |
| POST | `/api/reservaciones/confirmar-modificacion` | `confirmarModificacion` | público |
| POST | `/api/reservaciones/cancelar` | `cancelarPublica` | público |
| POST | `/api/reservaciones/contacto/codigo` | `solicitarCodigo`: envía el código de verificación | público |
| POST | `/api/reservaciones/contacto/estado` | `estadoCodigo` | público |
| POST | `/api/reservaciones/contacto/verificar` | `verificarContacto` | público |
| GET | `/api/reservaciones/mis-reservaciones` | `misReservaciones` | público (sesión de contacto verificado) |
| POST | `/api/reservaciones/contacto/logout` | `logoutContacto` | público |

### Gestión por enlace con token

Las usa `views/reservaciones/gestionar.php` (la página
`/reservaciones/gestionar?token=…` que llega por correo o WhatsApp).
Controlador: `ReservationManagementAccessController`.

| Método | Ruta | Acción | Acceso |
|---|---|---|---|
| GET, POST | `/api/reservaciones/gestionar/disponibilidad` | `disponibilidad` | sesión de acceso temporal |
| POST | `/api/reservaciones/gestionar/modificar` | `modificar` | sesión de acceso temporal |
| POST | `/api/reservaciones/gestionar/cancelar` | `cancelar` | sesión de acceso temporal |

Al abrir el enlace, la página canjea el token por una sesión de acceso
temporal (`ReservationManagementAccessSession`, con CSRF propio); los
endpoints exigen esa sesión, no el token. Los enlaces ya enviados a clientes
apuntan a la página `/reservaciones/cambio-horario`
(`ScheduleChangeAccessController::show`), que es la misma de gestión y llama a
estas APIs; sus antiguas APIs alias se retiraron (ver «APIs retiradas»).

## 2. Integraciones (máquina a máquina)

| Método | Ruta | Controlador::acción | Acceso |
|---|---|---|---|
| POST | `/api/integraciones/n8n/reservaciones/recordatorios/preparar` | `N8nReservationsController::prepararRecordatorios` | JWT, `aud: reservaciones.recordatorios.preparar` |
| POST | `/api/integraciones/n8n/reservaciones/recordatorios/reclamar` | `N8nReservationsController::reclamarRecordatorio` | JWT, `aud: reservaciones.recordatorios.reclamar` |
| POST | `/api/integraciones/n8n/reservaciones/notificacion-resultado` | `N8nReservationsController::notificacionResultado` | JWT, `aud: reservaciones.notificacion-resultado` |
| POST | `/api/integraciones/n8n/feedback/areas-mejora` | `FeedbackController::recibirN8n` | JWT, `aud: feedback.areas-mejora` |

- Las cuatro exigen `Authorization: Bearer <jwt>` firmado por n8n con
  `JWT_N8N_ENTRADA_SECRET` (§9.2). Lo verifica `Auth::proteger()` antes del
  ruteo; ya no se acepta `X-N8N-Callback-Secret` ni `X-N8N-Secret`.
- Toda ruta bajo `/api/integraciones/` deniega por defecto: una que no esté
  en `Permisos::INTEGRACIONES` responde 401 con cualquier token.
- `/api/feedback-n8n` (secreto opcional) se retiró; áreas de mejora vive en
  la ruta de arriba.

### Saliente: Asistente IA

`/admin/ia` usa `GET /admin/api/consultas`, con intenciones estructuradas del
motor local `Services\Analytics\ConsultasRapidas`. `/admin/panaderia/ia` y
`/admin/global/ia` usan la API bajo su prefijo, que responde
`Services\Analytics\ConsultasRapidasAmbito` con el catálogo de su ámbito. No
llama a un LLM ni al webhook n8n descartado. Ver
[configuración](docs/config.md#asistente-ia).

## 3. Feedback del comensal

| Método | Ruta | Controlador::acción | Acceso |
|---|---|---|---|
| POST | `/api/feedback` | `FeedbackController::guardar` | público (tablet de `/feedback`) |

## 4. Punto de venta (piso)

Controlador: `PuntoVentaController`, salvo donde se indica
`PosReservacionController`. Las consume `src/js/modules/punto-de-venta.js`
(empaquetado en `public/build/js/admin/map.js`).

| Método | Ruta | Acción | Acceso |
|---|---|---|---|
| GET | `/api/punto-de-venta` | `api`: estado del mapa (mesas, tickets, alertas de impresión) | módulo: pdv |
| GET | `/api/ticket-items` | `ticketItems` | módulo: pdv o area |
| POST | `/api/abrir-ticket` | `abrirTicket` | módulo: pdv |
| POST | `/api/enviar-comanda` | `enviarComanda` (resuelve precio de variantes en servidor) | módulo: pdv |
| POST | `/api/entregar-item` | `entregarItem` | módulo: pdv |
| POST | `/api/cancelar-item` | `cancelarItem` | módulo: pdv |
| POST | `/api/cerrar-ticket` | `cerrarTicket` | módulo: pdv |
| POST | `/api/cancelar-mesa` | `cancelarMesa` | módulo: pdv |
| GET | `/api/corte-caja` | `corteCaja` (sólo lectura) | módulo: pdv |
| POST | `/api/sugerencias` | `sugerencias` | módulo: pdv |
| POST | `/api/impresion/alertas/atender` | `atenderAlertasImpresion` | módulo: pdv |

### Reservaciones desde el POS

| Método | Ruta | Controlador::acción | Acceso |
|---|---|---|---|
| GET | `/api/punto-de-venta/reservaciones` | `PuntoVentaController::reservaciones` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/comenzar` | `PuntoVentaController::comenzarReservacion` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/cancelar` | `PuntoVentaController::cancelarReservacion` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/no-show` | `PuntoVentaController::noShowReservacion` | módulo: pdv |
| GET | `/api/punto-de-venta/reservaciones/disponibilidad` | `PosReservacionController::disponibilidad` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/crear` | `PosReservacionController::crear` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/asignar-mesas` | `PosReservacionController::asignarMesas` | módulo: pdv |
| POST | `/api/punto-de-venta/reservaciones/comentario` | `PosReservacionController::comentario` | módulo: pdv (+ `reservations` en editar para el comentario interno) |
| POST | `/api/punto-de-venta/reservaciones/reubicaciones/revisar` | `PosReservacionController::revisarReubicacion` | módulo: pdv |

## 5. Tableros de producción (KDS)

Controlador: `AreaController`. Las consume `src/js/modules/area.js`.

| Método | Ruta | Acción | Acceso |
|---|---|---|---|
| GET | `/api/area-items` | `areaItems` | módulo: area |
| POST | `/api/avanzar-item` | `avanzarItem` | módulo: area |
| POST | `/api/retroceder-item` | `retrocederItem` | módulo: area |

## 6. Configuración de horarios (fuera de `/admin/`)

Controlador: `AdminConfigurationController`. Viven bajo `/api/` por historia,
pero son del panel: están en `Permisos::APIS` con el módulo `configuration`.

| Método | Ruta | Acción | Acceso |
|---|---|---|---|
| GET | `/api/configuracion/horarios/semanales` | `apiObtenerHorarios` | módulo: configuration (ver) |
| POST | `/api/configuracion/horarios/semanales` | `apiGuardarHorarios` | módulo: configuration (editar) |
| POST | `/api/configuracion/horarios/excepciones` | `apiGuardarExcepcion` | módulo: configuration (editar) |
| DELETE | `/api/configuracion/horarios/excepciones` | `apiEliminarExcepcion` | módulo: configuration (editar) |
| POST | `/api/configuracion/horarios/excepciones/estado` | `apiCambiarEstadoExcepcion` | módulo: configuration (editar) |

## 7. Panel administrativo (`/admin/api/*`)

| Método | Ruta | Controlador::acción | Acceso |
|---|---|---|---|
| GET | `/admin/api/analytics/venta-por-hora` | `AdminController::ventaPorHora` | módulo: analytics |
| GET | `/admin/api/consultas` | `AdminConsultasController::consultar` (consultas rápidas) | módulo: analytics, ia, menu, inventario o tickets |
| GET | `/admin/panaderia/api/consultas` (`/catalogo`, `/capacidades`) | `AdminConsultasController` (Asistente de Panadería) | módulo: ia en Panadería |
| GET | `/admin/global/api/consultas` (`/catalogo`, `/capacidades`) | `AdminConsultasController` (Asistente de Global, consolidado) | módulo: ia en Global |
| POST | `/admin/api/menu/variantes` | `AdminMenuController::guardarVariantes` | módulo: menu |
| GET | `/admin/api/inventario/uso` | `AdminInventarioController::uso` (recetas que usan un ingrediente) | módulo: inventario |
| GET | `/admin/api/historial-precios` | `AdminInventarioController::historialPrecios` | módulo: inventario, menu o productos |
| GET | `/admin/api/area-items` | `AdminAreaController::areaItems` | módulo: area |
| POST | `/admin/api/advance-item` | `AdminAreaController::advanceItem` | módulo: area |
| POST | `/admin/api/rollback-item` | `AdminAreaController::rollbackItem` | módulo: area |
| GET | `/admin/api/reservaciones/disponibilidad` | `AdminReservacionController::disponibilidad` | módulo: reservations |
| POST | `/admin/api/reservaciones/estado` | `AdminReservacionController::apiEstado` | módulo: reservations |
| POST | `/admin/api/reservaciones/reubicaciones/revisar` | `AdminReservacionEstrategiaController::revisarReubicacion` | módulo: reservations |
| GET | `/admin/api/feedback-areas` | `AdminController::feedbackAreas` | módulo: feedback |
| GET | `/admin/api/horarios-impactos` | `AdminHorarioImpactoController::show` | módulo: configuration |
| POST | `/admin/api/horarios-impactos/preparar` | `AdminHorarioImpactoController::notify` | módulo: configuration |
| POST | `/admin/api/horarios-impactos/contacto` | `AdminHorarioImpactoController::addContact` | módulo: configuration |
| POST | `/admin/api/horarios-impactos/atender-manual` | `AdminHorarioImpactoController::attendManual` | módulo: configuration |
| POST | `/admin/api/horarios-impactos/acceso-prueba` | `AdminHorarioImpactoController::testLink` | módulo: configuration |
| GET | `/admin/api/buzon` | `AdminBuzonController::listar` | cualquier usuario del panel |
| GET | `/admin/api/buzon/resumen` | `AdminBuzonController::resumen` | cualquier usuario del panel |
| POST | `/admin/api/buzon/sincronizar` | `AdminBuzonController::sincronizar` | cualquier usuario del panel |
| POST | `/admin/api/buzon/leida` | `AdminBuzonController::marcarLeida` | cualquier usuario del panel |
| POST | `/admin/api/reportes` | `AdminConfigurationController::crearReporte` («Reportar un problema») | cualquier usuario del panel |

## 8. Otras salidas de datos (no llevan prefijo de API)

No son `/api/`, pero devuelven datos y no una página del sistema:

| Método | Ruta | Controlador::acción | Qué devuelve | Acceso |
|---|---|---|---|---|
| GET | `/menu` | `MenuController::index` | JSON de la carta pública (`Carta::publica`), lo pide `src/js/modules/menu.js` | público |
| GET | `/menu/pdf` | `MenuController::pdf` | PDF de la carta de comida | público |
| GET | `/maridaje/pdf` | `MenuController::pdfMaridaje` | PDF de la carta de maridaje | público |
| GET | `/admin/menu/pdf` | `AdminMenuController::pdf` | PDF de la carta (sin enlace en el panel) | módulo: menu |
| GET | `/admin/menu/pdf/maridaje` | `AdminMenuController::pdfMaridaje` | PDF de maridaje (sin enlace en el panel) | módulo: menu |
| GET | `/robots.txt` | `SeoController::robots` | texto plano | público |
| GET | `/sitemap.xml` | `SeoController::sitemap` | XML | público |

El resto de las rutas de `public/index.php` son páginas HTML o formularios del
panel con POST-redirect-GET (`/admin/menu/edit`, `/admin/inventario/entrada`,
etc.) y no se documentan aquí.

## APIs retiradas

Se retiraron por completo (ruta, permiso, controlador y servicio que sólo
servía a la ruta) tras comprobar que ningún consumidor las llamaba: ni el
JavaScript de `src/js/` ni los bundles de `public/build/`, ni las vistas, ni los
workflows de `n8n/`, ni el servidor; y un recorrido del POS y del panel no las
pidió. Una llamada nueva recibe 403 de la guardia (una `/api/` desconocida se
deniega) o 404 del router; `run-roles-permisos.php` lo comprueba.

| Ruta | Por qué |
|---|---|
| `GET /api/productos` | **Rota**: apuntaba a `PuntoVentaController::productos`, que se borró en «limpieza parte 1» (2 ago 2026); cualquier llamada daba error fatal. El POS dejó de pedirla ese mismo día: el catálogo llega en la página (`CP_MENU`). |
| `POST /api/actualizar-ticket` | **Rota**: `Comercial::actualizarTicket` llamaba a `ticketAbiertoBloqueado()`, que no existe; respondía error sin renombrar nunca el ticket. Ninguna pantalla la usó. |
| `GET /api/punto-de-venta/mesa-contexto` | Sin consumidor desde que existe: el POS arma el contexto de cada mesa con `GET /api/punto-de-venta`. |
| `POST /api/punto-de-venta/reservaciones/reasignar` | Sin consumidor desde que existe: la reasignación automática se hace desde el panel (`POST /admin/reservaciones/reasignar`). |
| `POST /api/configuracion/horarios/especiales` | Sin consumidor desde que existe: la pantalla de horarios guarda los horarios especiales con `POST /api/configuracion/horarios/excepciones` (tipo `horario_especial`). |
| `GET/POST /api/reservaciones/cambio-horario/disponibilidad`, `POST …/modificar`, `POST …/cancelar` | Alias de `gestionar` sin consumidor desde «Implementa gestión y comunicaciones de reservaciones» (22 ago 2026). Los enlaces enviados llevan a la **página** `/reservaciones/cambio-horario`, que se conserva y llama a `/api/reservaciones/gestionar/*`. |

`/api/feedback-n8n` se había retirado antes (sección 2).

---

## Mantenimiento del inventario

Al agregar rutas, revisar registro exacto, clasificador de permisos directos,
servicio y consumidores. Las APIs privadas desconocidas se deniegan; un prefijo
no concede acceso. Las tablas anteriores no son una auditoría de código para
eliminación y no autorizan retirar endpoints.

Las integraciones entrantes exigen JWT; consultar la sección 9 y [notificaciones](docs/reservaciones/notificaciones.md) para separar secretos y contratos por dirección.

## 9. JWT de integraciones

Las cuatro rutas de la sección 2 requieren `Authorization: Bearer <jwt>` con
HS256, `iss=n8n`, una única `aud` exacta por endpoint, `iat`, `exp` y `jti`.
`JwtIntegracion` valida firma, emisor, audiencia y caducidad, con tolerancia de
30 segundos y vida máxima de 300 segundos. No mantiene un registro antireplay
de `jti`; los callbacks conservan su deduplicación de negocio.

`JWT_N8N_ENTRADA_SECRET` es obligatorio y tiene al menos 32 bytes aleatorios.
No reutilizar secretos de salida. Una sesión administrativa no abre esas rutas;
una integración desconocida se deniega. Los headers entrantes heredados se
rechazan. La antigua ruta `/api/feedback-n8n` ya no está registrada.

El helper de firma saliente usa `JWT_N8N_SALIDA_SECRET`, pero los consumidores
actuales de reservaciones y segundo factor usan `N8nClient` con `X-N8N-Secret`
y `N8N_RESERVATIONS_WEBHOOK_SECRET`; no declarar una migración saliente completa.
Áreas de mejora y sugerencias conservan sus transportes específicos.

Los exports de reservaciones todavía requieren adaptar en la instancia sus
HTTP Request entrantes a JWT y a las URLs de la sección 2. Hasta hacerlo PHP
los rechaza con 401. Validar en TEST sin credenciales reales antes de desplegar;
ver [operación n8n](n8n/README.md). No existe modo mixto de autenticación entrante.

## Administración y consumo M2

HTML GET/POST contextual con sesión, membresía, CSRF y permisos recargados:

| Recurso | Identificador y contrato |
|---|---|
| `/admin[/global|/panaderia]/recetas/articulos` | Catálogo operativo compartido; asociación manual de preparación antigua por IDs |
| `/admin[/global|/panaderia]/recetas/articulos/editar?id=…` | ID de artículo; configurar capacidades, prever y publicar versión inmutable con revisión/huella/confirmación/clave |
| `/admin[/panaderia]/recetas/editar?id=…` | ID de oferta local; receta única versionada (`comp[]`, `comp_cant[]`) y, en `/recetas/almacenes`, almacenes de consumo |
| `/admin/panaderia/menu/variantes?id=…` | Mismo editor y DTO de opciones contextual |
| `POST /admin/panaderia/api/menu/variantes` | JSON; CSRF ligado a Panadería, política separada de precio y composición |

Los corchetes representan alternativas de prefijo, no rutas literales. IDs
inexistentes/ajenos se rechazan; no permiten seleccionar otra unidad del formulario.
El POST de comanda Restaurante vende la oferta con su receta única: no admite
presentaciones (un `presentacion_id` enviado se ignora) y el precio es el de la
oferta más sus variantes. La respuesta conserva el contrato comercial existente. El precio se calcula en servidor. Snapshot operativo y ledger
se confirman juntos; cancelar conserva la compensación histórica. Esta ampliación
no habilita APIs de venta, cobro ni POS de Panadería.
