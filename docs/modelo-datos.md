# Modelo de datos: auditoría estática D2

[Arquitectura](arquitectura.md) es la norma; este inventario describe el árbol
versionado, no una base consultada ni autorización de cambios. Inspección de
`database/ddl.sql`, `database/deploy.sql`, las tres migraciones en
`database/actualizaciones/` y consumidores PHP. No se ejecutó SQL. Las 87 tablas
del DDL aparecen una sola vez en la matriz; A1 añade una tabla adicional.

## Inventario y alcance

En `database/ddl.sql`: **87 CREATE TABLE, una vista, 53 CREATE TRIGGER y 176
cláusulas FOREIGN KEY** (173 en CREATE TABLE y tres en ALTER TABLE, una
condicional). Hay **199 declaraciones explícitas de índices** en CREATE TABLE:
87 PRIMARY KEY, 65 UNIQUE KEY nombradas, 6 UNIQUE de columna y 41 KEY/INDEX
no únicos. Se cuentan declaraciones, no índices físicos: MySQL puede crear índices
implícitos para FKs o reutilizar índices; no se infiere el estado de una instancia.
Las declaraciones en migraciones no se suman a las del DDL porque reproducen o
modifican estructuras; no se ha verificado una instalación real.

El DDL deja `productos_oferta` con la proyección histórica M1.2. A1 crea
`oferta_datos_comerciales` (PK `oferta_id` y FK a oferta) y A3 sustituye la
vista por la proyección local. El instalador `Services\Development\Instalacion::ejecutar`
carga DDL, deploy, menú, fixture opcional, A1 y A3 en ese orden; después hace
bootstrap. Por declaraciones, el esquema nuevo posterior a A1 incluye 88 tablas
de aplicación y la misma vista reemplazada; el instalador crea temporalmente
`_cp_instalacion_owner` y la retira al completar. No es un conteo observado en BD.
`deploy.sql` siembra estructura y marcadores `multinegocio-3a-v1`/`3b-v1`;
`esquema_versiones` registra las versiones, no demuestra por sí sola integridad.

No hay migraciones versionadas aparte: `database/` lleva sólo `ddl.sql`,
`deploy.sql` y `development.sql`. M1/M1.2, M2 (artículos, presentaciones y
triggers), A1/A3 (datos locales, validación y vista) y M3–M5 (tipo de venta,
faltantes y proveedores) viven en el DDL con sus marcadores. Las migraciones
retiradas (`m2-articulos.sql`, `a1-…`, `a3-…`, `m3-…`, `m4-…`, `m5-…`) quedan
en el historial de git; cómo tratar una base anterior se describe en
[instalación](desarrollo/instalacion.md#bases-anteriores-a-m2-a1a3-o-m3m5).

## Matriz de dependencias

Cada lista representa tablas declaradas en `ddl.sql`. «Historia» y
«compatibilidad» no significan que carezcan de lectores ni que puedan borrarse.
La referencia al DDL es el `CREATE TABLE` del nombre indicado; las referencias a
clases son puntos de entrada para investigar, no una enumeración exhaustiva de
consumidores. Global no vende; operaciones locales exigen contexto propietario.

| Grupo y tablas | Clasificación | Propiedad, consumidores, integridad y riesgo |
|---|---|---|
| Identidad y permisos: `unidades`, `roles`, `usuarios`, `facultades`, `rol_permisos`, `usuario_unidades`, `usuario_unidad_facultades`, `usuario_unidad_permisos` | Núcleo / compatibilidad | Global y membresías por unidad; `services/Security/ContextoNegocio.php`, `PermisosUsuario.php`, `services/Users/` leen/escriben permisos directos; En modo multinegocio los permisos efectivos son directos; `RolService::guardar` escribe `rol_permisos` y `Rol::permisos`/`::catalogo` lo leen en compatibilidad anterior. FKs de membresía y triggers `trg_membresia_*`, `trg_permiso_*`, `trg_facultad_*`. Alto: preservar autorización. |
| Catálogo y ofertas: `areas_produccion`, `cartas`, `categorias`, `productos`, `ofertas_producto` | Núcleo | Negocio dueño de oferta/categoría/área; `services/Menu/AdministracionMenu.php`, `Ofertas.php` y `MenuPdf.php`; FKs compuestas por unidad y unicidad producto/unidad. Alto: identidad y aislamiento. |
| Maestro e inventario: `ingredientes`, `almacenes`, `almacen_articulos`, `operaciones_inventario`, `movimientos_inventario`, `oferta_consumos` | Núcleo / historia | Maestro compartido, saldo por almacén propietario; `services/Inventory/Almacenes.php`, `AlmacenesConsumo.php`, `ConsumoOferta.php` leen y registran saldo, operaciones y ledger. FKs y `trg_almacen_*`, `trg_movimientos_inmutables_*`. Alto: no reconstruir ni borrar movimientos. |
| Transferencias: `transferencias`, `transferencia_lineas`, `transferencia_historial`, `transferencia_comandos` | Núcleo / historia | Origen y destino autorizados; `services/Inventory/Transferencias.php` registra documentos, comandos y tránsito; FKs y `trg_transferencia_historial_*` preservan trazabilidad. Alto: no confundir tránsito con saldo destino. |
| Recetas y variantes anteriores: `subrecetas`, `subreceta_ingredientes`, `recetas`, `receta_componentes`, `producto_variantes`, `variante_ajustes`, `receta_componentes_articulos` | Núcleo / compatibilidad | Oferta o unidad local; `services/Menu/RecetasOferta.php::guardar`, `Variantes.php`, `services/Inventory/Articulos.php` leen/escriben y adaptan referencias; FKs a recetas y artículos, triggers `m2_sub_*`, `m2_si_*`, `m2_componente_adoptado_*`. Alto: versiones usadas en tickets. |
| Artículos y presentaciones M2: `articulo_configuraciones`, `articulo_recetas`, `articulo_receta_componentes`, `oferta_presentaciones`, `presentacion_versiones`, `presentacion_componentes`, `articulo_correspondencias`, `articulo_comandos` | Núcleo / compatibilidad | Unidad o Global según configuración; `services/Inventory/Articulos.php`, `ResolucionArticulos.php`, `services/Menu/PresentacionesOferta.php::publicar` y `::paraVenta`. FKs de versiones, triggers `m2_ar_*`, `m2_arc_*`, `m2_pv_*`, `m2_pc_*`. Alto: versiones e idempotencia. |
| Ventas y mesas: `mesas`, `tickets`, `pos_operaciones`, `ticket_items`, `ticket_pagos`, `ticket_mesas`, `ticket_item_resoluciones` | Núcleo / historia | Unidad vendedora; `services/Pos/Comercial.php::enviarComanda`, `::cancelarItem` y `services/Menu/PresentacionesOferta.php::congelar` registran venta, resolución y compensación; FKs de ticket/receta, `m2_snapshot_*`. Alto: snapshots, precios, pagos e idempotencia. |
| Caja y vitrina: `vitrina_piezas`, `vitrina_piezas_variante`, `ticket_anulaciones` | Núcleo / historia | Vitrina local ligada a oferta, variante y asociación de almacén/artículo; `services/Menu/VitrinaCaja.php` y `services/Pos/CajaMostrador.php` gestionan piezas y ventas. Las anulaciones referencian ticket, solicitante y autorizador. Alto: consumo, compensación y trazabilidad. |
| Finanzas y proveedores: `operaciones_financieras`, `gastos_fijos`, `proveedores`, `ingrediente_proveedores`, `historial_precios` | Núcleo / historia | Finanzas por negocio; proveedores y artículo según relaciones DDL; `services/Finance/FinanzasNegocio.php::agregados`, `::gastosFijos`, `models/HistorialPrecio.php`, `controllers/AdminInventarioController.php`; FKs y referencias históricas. Alto: no recalcular costos anteriores. |
| Reservas y agenda: `reservaciones`, `verificaciones_contacto`, `reservacion_mesas`, `reservacion_reubicaciones`, `horarios_operacion`, `excepciones_operacion`, `horario_impactos`, `horario_impacto_reservaciones`, `reservacion_recordatorios`, `buzon_notificaciones` | Núcleo / historia | Reservas y agenda por unidad; `services/Reservations/ReservacionMantenimientoService.php`, `services/Scheduling/HorarioOperacionImpactoService.php`, `services/Notifications/ReservationReminderService.php::preparar` y `::reclamar`; FKs y `trg_reservaciones_no_auto_reemplazo_*`. Alto: evitar duplicación, pérdida de estados y datos personales. |
| Comunicación y operación: `catas`, `feedback_tokens`, `feedback`, `impresoras`, `impresion_alertas` | Núcleo / historia | Contexto según cada tabla; `services/Menu/CataService.php`, `controllers/FeedbackController.php`, `services/Pos/ImpresionAlertaService.php`; FKs y claves de acceso/estado en DDL. Medio/alto: privacidad y trazabilidad operativa. |
| Configuración y diagnóstico: `configuracion_anuncio`, `configuracion_pos`, `configuracion_paleta`, `configuracion_reservaciones`, `configuracion_avisos`, `reportes_sistema` | Núcleo | Configuración por unidad donde corresponde; `services/Configuration/SitioConfig.php`, `AvisosCarta.php`, `models/ConfiguracionPaleta.php`, `services/Configuration/ReporteSistemaService.php`. Avisos referencia unidad y editor; FKs por unidad en DDL. Medio: conservar configuración y diagnóstico. |
| Instalación e importación: `importaciones_menu`, `esquema_versiones`, `instalacion_desarrollo` | Compatibilidad / trazabilidad | Registro técnico; `scripts/menu/ImportadorMenu.php`, `services/Development/Instalacion.php::ejecutar`, `database/deploy.sql` y migraciones. Marcadores controlan activación y procedencia. Medio/alto: no retirar por falta de uso en flujo de venta. |
| Productos de casa retirados: `producto_publicaciones`, `producto_estandares`, `oferta_personalizaciones`, `recetas_casa`, `receta_casa_versiones`, `receta_casa_componentes`, `receta_origen_casa`, `producto_cambios_locales`, `receta_casa_composiciones`, `presentacion_estandares` | Historia / compatibilidad | Sin publicación comercial Global operativa A4; FKs y `trg_casa_*`, `m2_casa_composicion_*`, `m2_presentacion_estandar_*` protegen historia. `classes/ImagenUploader.php::eliminar` consulta estándares, publicaciones, personalizaciones y cambios antes de borrar imágenes. Alto: preservación; no proponer eliminación física. |

**Tabla adicional A1:** `oferta_datos_comerciales` es núcleo comercial local:
`services/Menu/DatosComercialesOferta.php` y `services/Menu/AdministracionMenu.php`
validan/gestionan datos; la vista A3 y `classes/ImagenUploader.php::eliminar` los
leen. Una fila por oferta conserva nombre, descripción e imagen; su FK restringe
borrado. Riesgo alto para preservación y aislamiento. La vista `productos_oferta`
es interfaz de lectura compatible, no segunda autoridad de escritura.

## Hallazgos y orden de investigación

1. **Confirmado, alto:** DDL solo conserva una vista histórica; runtime A4
   requiere A3. Comparar marcadores y definición efectiva en una base aislada y
   respaldada antes de diagnosticar divergencias; nunca aplicar DDL de reset a
   una base existente (`a3-datos-comerciales-local.sql`, `DatosComercialesOferta.php`).
2. **Confirmado, alto:** los objetos históricos comerciales también tienen FKs,
   triggers y referencias de imágenes; «sin publicación activa» no equivale a
   «sin dependencias». Investigar relaciones y restauración antes de cualquier
   propuesta futura; aquí no se elimina ni modifica nada.
3. **Alto, compatibilidad de autorización:** `rol_permisos` tiene escritores y
   lectores: `services/Security/RolService.php::guardar` reemplaza filas mediante
   DELETE/INSERT; `models/Rol.php::permisos` y `::catalogo` las consultan;
   `classes/Auth.php::rolActual` usa la resolución de rol en el modo anterior.
   `public/index.php` conserva las rutas `/admin/roles`; en multinegocio,
   `Permisos::clasificarDirecto` las clasifica `solo_sistema` con módulos vacíos
   y `Auth::protegerDirecto` deniega el acceso. La autorización efectiva de ese
   modo usa permisos directos, pero la compatibilidad anterior sigue en código.
   Auditar consumidores y datos antes de cualquier propuesta; no se ha demostrado
   que la estructura sea eliminable.
4. **Bajo, hipótesis de índices:** contrastar las consultas y planes de tickets,
   movimientos y reservas con `idx_ticket_estado`, `idx_ticket_cierre`,
   `idx_mov_unidad_fecha`, `idx_mov_almacen_fecha` e
   `idx_reservaciones_fecha_estado_hora` (`ddl.sql`). No se ha identificado un
   índice redundante ni probado una mejora. Usar `SHOW INDEX` y planes SELECT en
   BD aislada, cardinalidad y coste de escritura antes de proponer algo.
5. **Uso no demostrado:** esta revisión no identifica ninguna tabla completa como
   sin uso; búsquedas parciales no prueban ausencia de consumidores dinámicos,
   migraciones, datos ni integraciones. Completar trazado por tabla y contratos,
   con inspección solo lectura de FKs/triggers y datos autorizados, antes de
   clasificar una candidata. No borrar tablas, índices ni adaptadores por intuición.

## Cierre D4

**Decisión: mantener el esquema y sus adaptadores en esta intervención.** D2 no
demostró tablas, índices, triggers ni código eliminables; la historia comercial,
permisos, reservas, menú de 112 ofertas y ledger conservan dependencias o
contratos. D3 justificó únicamente la consulta financiera agrupada, ya aplicada
sin cambio de esquema. Cualquier simplificación física queda para una fase futura
con dependencias, respaldo, reversión y regresiones aprobadas. El ensayo D3 es
sintético y no valida POS/comanda completa ni la suite financiera; detalles y
límites en [rendimiento](desarrollo/rendimiento.md) y [pruebas](desarrollo/pruebas.md).
