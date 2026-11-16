# Guía técnica de interfaz

## UX-1: interacción y datos pendientes posteriores a M2

Se conserva la organización de Inicio/sidebar/Menú/Recetas y el modelo M2.
El cierre encadenado de modales finaliza la limpieza del anterior y conserva
el disparador visible de origen. El selector de ingredientes mantiene el fondo
inerte y contiene Tab/Shift+Tab desde el inicio de apertura; Escape restaura foco.

Guardar los datos generales o el uso de un artículo (formularios con
`data-m6-descarta-borrador`) advierte antes de descartar cambios de elaboración, incluida
una previsión todavía no publicada. Cancelar conserva los campos; confirmar
guarda exclusivamente ese formulario. No hay persistencia adicional de recetas.
Los resultados M2 usan un flash de sesión consumible por ruta/recurso: el parámetro
`guardado` por sí solo no acredita éxito. Los rechazos conservan los campos de
capacidades enviados y muestran el error sin éxito simultáneo.

El preview de variantes normaliza las cantidades DECIMAL recibidas como cadenas
y obtiene el costo referencial efectivo del artículo según M2. Cero explícito y
desconocido permanecen distintos. Los errores de artículos/presentaciones conservan
el layout y retorno contextual. Global no tiene identidad ni publicación comercial;
sus artículos operativos no son productos de venta.

Verificación dirigida: `node scripts/tests/run-ux1-ui.cjs` compara también tres
casos de costos con el motor PHP M2 mediante `fixture-ux1-costos.php`.
El HTTP UX-1 asociado a publicación comercial se retiró en A4. Las rutas y
permisos vigentes se comprueban en `pruebas-http-m2.php` sobre una instalación
3E aislada y en `run-menu-a4-ui.cjs`; no se conceden permisos ni se modifica el
esquema desde la prueba de interfaz.

## Menú comercial local A4

Restaurante y Panadería editan nombre, descripción, imagen, precio, categoría,
área, disponibilidad y orden dentro de su propio contexto. La ficha no muestra
valores “definidos por Global”, personalizaciones ni controles de publicación.
Crear una oferta no exige receta ni genera una composición automática; su estado
sin receta se presenta explícitamente. La navegación Global no presenta Productos
de la casa y conserva Artículos, inventario, usuarios, transferencias y PDFs
autorizados.

Las recetas y presentaciones heredadas siguen consultables desde las rutas locales.
Los editores de versiones preservan sus datos y no sustituyen publicaciones
históricas ni convierten recetas a presentaciones automáticamente. El contrato y
las comprobaciones de interfaz están en [Pruebas A4](pruebas.md#cierre-a4).


## M1.1-E: inicio Restaurante y selección compacta

Rama `codex/m11-refinamiento-menus-ux`; HEAD inicial
`029a5ab07de6b2fa00cb76fdeaf1a15129449b79`. Commit de cierre:
`Completa Home Restaurante y selección compacta de M1.1-E` (hash/HEAD final en
`git log -1 --oneline`). Sin push ni merge; árbol limpio al cierre.

`/admin` muestra el inicio de Restaurante y el selector de ámbito lleva a esa ruta.
`/admin/analytics` conserva el dashboard, sus métricas y recursos. El inicio usa
`InicioAdministrativo` y los parciales contextos existentes; quince accesos posibles
en el orden del catálogo, filtrados por autorización vigente. Usuarios exige su
facultad actual. PIN no abre el panel. No se añade un permiso Inicio. El sidebar
Restaurante incorpora Inicio primero, con su SVG existente y estado activo.
Punto de venta y Producción usan las rutas operativas ya autorizadas del catálogo,
`/punto-de-venta` y `/area`, sin conceder configuración ni operación por navegar.

La selección «Almacenes en consulta» es un filtro, no contenido, y no crece con el
número de almacenes. En la página es un solo control (`.almacen-alcance__trigger`):
«N de M almacenes» y, debajo, el reparto por propietario («Global: todos ·
Restaurante: 2 de 3 · Panadería: ninguno»), recortado a un renglón. Abre un panel
(`.almacen-alcance__panel`, popover nativo dentro del mismo formulario GET) con una
columna por propietario en el orden Global, Restaurante, Panadería; cada columna
lleva su rótulo (`.admin-eyebrow`), el recuento `n/m`, los atajos «Todos · Ninguno»
y su propia lista desplazable (320 px). Cada fila muestra el checkbox nativo visible
(`accent-color`), el nombre y sólo lo excepcional: «Inactivo» y «N bajo mínimo · N
agotado(s)». Inactiva: borde discontinuo además de la palabra. Con `:has()` el
anillo de foco va por dentro de la fila completa. En escritorio `inventario.js`
ancla el panel bajo el control; en móvil (≤ 760 px) es hoja inferior con las
columnas apiladas y un solo desplazamiento. Sin JavaScript el panel abre centrado
con `popovertarget` y «Aplicar selección» envía el mismo GET.

Los cambios quedan pendientes hasta «Aplicar»: el pie anuncia cuántos quedarán y
el botón pasa a «Aplicar (N)». Cerrar el panel sin aplicar (Cancelar, Escape, pulsar
fuera o salir con Tab) restablece lo que pintó el servidor (`defaultChecked`), así
el resumen siempre dice lo que muestra la tabla; volver con el historial también lo
restablece. Aplicar sin cambios sólo cierra. Un buscador sin `name` (no viaja en el
GET) acota lo visible sin acentos ni mayúsculas y nunca desmarca; «Todos/Ninguno»
actúan sobre lo visible del grupo. Ninguna acción deja la consulta vacía. Se
conservan búsqueda, alertas y demás filtros del alcance; se descartan páginas y el
antiguo ID único al emitir la selección múltiple explícita.

Al enviar, la tabla, la leyenda y la paginación se cambian por filas esqueleto
(`.almacen-skeleton`, entre 3 y 6 según las filas visibles) con la misma rejilla y
un brillo con desfase por fila; una región `role="status"` anuncia «Actualizando
existencias de la selección…». Con movimiento reducido las barras quedan quietas.
No cambian consultas, permisos, saldos, movimientos, costos ni operaciones físicas.

Archivos: `controllers/AdminController.php`, `AdminContextosController.php`;
`services/Security/InicioAdministrativo.php`; `views/admin/almacenes/index.php`;
`src/scss/admin/modules/inventario.scss`, `src/js/admin/inventario/inventario.js`
y sus tres compilados CSS/JS/map; `package.json`; pruebas `run-inicio-m11.php`,
`run-almacenes-selection-ui.cjs`, `run-almacenes-auto-selection.cjs`,
`pruebas-http-m11-e.php`; esta guía, arquitectura y guía de pruebas vigentes.

Validación: PHP general, JS general y build PASS; Inicio 15, Contextos puro 252,
Usuarios 40, autorización 3B 128, selección de Almacenes 70, representación 16,
HTTP M1.1-E 25 y HTTP UX Almacenes 39 comprobaciones PASS. JS comprueba agrupación,
doble envío, selección múltiple/vacía/todos, filtros, fallback manual y tooltip.
HTTP comprueba Home con/sin Analíticas, selector, dashboard, PIN y 3/7/2 tarjetas.
`test:contextos:db` reproduce el fallo histórico `usuarios.rol`; los otros tres
fallos históricos registrados en M1.1 no se reensayan ni se presentan como PASS.
No se rebajan aserciones ni se cambian fixtures de otros dominios.

Capturas reales fuera de Git, en la carpeta de visualizaciones de este chat:
`m11-e-home-restaurante-oscuro.png`, `m11-e-home-restaurante-claro.png`,
`m11-e-home-restaurante-movil.png`, `m11-e-sidebar-inicio.png`,
`m11-e-almacenes-global.png`, `m11-e-almacenes-restaurante.png`,
`m11-e-almacenes-panaderia.png`, `m11-e-almacenes-seleccion.png`,
`m11-e-almacenes-movil.png` y `m11-e-foco-teclado.png`.
Se verifican temas claro/oscuro, teclado y tamaño 390×844 sin desbordamiento.
La interacción móvil usa navegador a tamaño de teléfono; no certifica hardware
táctil físico ni un lector de pantalla externo. El fallback se verifica mediante
el formulario GET nativo y HTTP; no se desactiva JavaScript global del navegador.
El servidor, sesiones y base temporal se limpian al terminar. M1.2 no se inicia.

## Componentes M1.1

Los inicios de Global, Restaurante y Panadería comparten `contextos/inicio.php` y
`contextos/_modulos.php`: el ámbito como titular (60 px como máximo, para que los
módulos del día queden en la primera pantalla) y teselas con icono relleno y
título, sin descripción, **todas iguales** (decisión de nov 2026: el tamaño ya no
marca jerarquía). La jerarquía es el orden, y es personal (`ordenar()`): primero
lo que la persona visitó, del más reciente al más antiguo (`VisitasModulos`), y
después Restaurante y Panadería en una sola rejilla continua, por grupo
(`InicioAdministrativo::GRUPOS`, de lo diario a lo ocasional) y dentro por
frecuencia (`FRECUENCIA`, `porFrecuencia()`), con el grupo
como etiqueta mono en cada tesela (bajo el título en teléfono); Global conserva sus
bloques (Negocios, Administración, Menús), cada uno ordenado igual. Rejilla
`auto-fill` de 208 px, dos columnas en teléfono. La biblioteca PDF conserva
`contextos/_accesos.php`.
El inicio Restaurante mantiene el dashboard en Analíticas.
Se proyectan únicamente módulos operativos;
transferencias enlaza al espacio de Almacenes. El catálogo Global utiliza tabla
compacta, filtros y paginación; la ficha conserva confirmación de impacto maestro.
La biblioteca PDF reutiliza las mismas tarjetas y el servicio de documentos.
Almacenes agrupa tarjetas en filas por propietario, conserva búsqueda visible,
acciones físicas explícitas y modales compartidos. Las barras usan color para
distribución y texto para alertas (sin saldos negativos desde M3). Las etiquetas también
abren el detalle con foco de teclado. Temas claro/oscuro, foco, Escape y móvil se
revisan en navegador; los assets compilados se entregan junto a las fuentes.

El acceso administrativo tiene dos pasos: contraseña y código, sin acceso al
panel mientras el reto está pendiente. El recuadro de código solo existe en
`development`/`test` explícitos; consultar [credenciales](../usuarios/credenciales.md).
El modal de caja permite turno vigente o día; su ventana y totales se rigen por
[operación](../operacion.md#corte-de-caja-por-turnos). El sitio público de
Panadería solo comprueba navegación y no representa una tienda liberada.

Referencia subordinada a [Arquitectura](../arquitectura.md). Conserva los contratos
visuales y componentes compartidos; no concede permisos ni declara módulos funcionales.
La marca se apoya en el [manual de identidad](../../Manual%20de%20Identidad%20Casa%20Pestalozzi%20Draft.pdf).
Consultar [PRODUCT](../../PRODUCT.md) para propósito, usuarios y accesibilidad.

## Sistemas visuales y tokens

Landing: identidad de restaurante. Panel, POS, KDS y login: sistema administrativo.
Global y Panadería reutilizan el panel de Restaurante. Feedback combina colores
de marca con tipografía administrativa.

| Fuente | Contrato |
|---|---|
| `src/scss/layout/_reset.scss` | Marca, escalas y roles públicos por tono |
| `src/scss/admin/shared/base/_globals.scss` | Roles administrativos y temas |
| `src/scss/admin/shared/abstracts/_variables.scss` | Sass estructural, no color |

Marca: verde `#214F36`, oro `#D1AB66`, beige `#e3d5bb`, crema `#F5F1E8`.
Panel: grises derivados de `--admin-ink: #0b0b0c` y `--admin-paper: #fbfbfa`;
`--admin-gris-0` siempre es fondo y `-11` tinta. Consumir roles, sin nuevos
hex/rgba fuera de los archivos de tokens. Excepciones: datos de área en BD,
espejo PHP de PaletaLanding y respaldos de gráficas.

Marca → escalas color-mix → roles. Separar acento de relleno, acento legible como
texto y tinta sobre acento. Oro sobre crema no sirve como texto. Texto tenue:
4.5:1 mínimo; bordes de componente/foco: 3:1. Recalcular al cambiar fondo.
`--scrim` es velo oscuro sobre foto, no fondo de tema.

Tonos públicos: crema, beige, oro, verde y foto; cafe/vino son alias de oro.
Cada sección tiene tono distinto de su vecina. Incluir alias dentro de cada
tono/tema: las referencias CSS se resuelven donde se declaran.
`[data-modo="oscuro"]` conserva soporte público, sin pantalla activa.
El panel usa `[data-admin-theme="light|dark"]`; el layout aplica preferencia
antes del primer paint. POS, áreas y login fuerzan oscuro sin conmutador.

`puente-tokens-publicos` mapea roles públicos a admin solo en mapa, área, login
y shell operativo. No añadir el inverso: produce ciclos y tokens vacíos.
En panel usar `--admin-on-accent`, no `--on-accent` público.
ConfirmationModal/AppNotice tienen roles propios (`--confirmation-*`,
`--app-notice-*`) declarados en ambos sistemas; cada token nuevo existe en ambos.
Separar rojo de relleno y rojo legible como texto. Destructivo: rojo sólido con
`--admin-on-danger` en ambos temas.

Panel neutro, sin filetes laterales de color. Color funcional significa estado,
serie o disparador de acción. Botones tinted usan relleno sólido y tinta calculada
por contraste; acción principal conserva jerarquía, icono y posición final.
Paleta funcional compartida: ámbar, naranja, rojo, azul, lima, índigo, rosa,
magenta, turquesa y verde. Platillos: preparación ámbar, listo verde, entregado
azul, cancelado gris. El KDS tiene su excepción visual descrita abajo (enviado
en rojo).
PaletaLanding emite los cuatro colores editables después de app.css en cada
página de marca. Mantener su espejo y comprobaciones de contraste sincronizados.

## Tipografía

| Rol | Familia y uso |
|---|---|
| Landing `--serif` | The Seasons 400/700, títulos y acentos |
| Landing `--sans` | TT Wellingtons 300/400/700, cuerpo y rótulos |
| Marca `--logo` / `--admin-logo` | KudosKaps, wordmark, peso explícito 400 |
| Admin `--admin-font-sans` | Satoshi variable 300–900, cuerpo/componentes |
| Admin `--admin-font-titular` | Expose 600, solo titular de página/KDS |
| Admin `--admin-font-cifra` | Expose 600, indicadores y totales aislados |
| Admin `--admin-font-mono` | Geist Mono, rótulos, código y cifras de columna |

Panel sin serif. Aplicar titular por rol/clase, no h2 genérico:
`clamp(28px, 3vw, 36px)`, tracking −0.01em. Cuerpo sans sin tracking;
rótulos mono con .14em. `.admin-num` usa tabular-nums, no tablas enteras en mono.
Expose no tiene tnum: reservar ancho al animar cifras. No sintetizar caras;
servir redonda/itálica reales cuando existan, sin pedir itálica a Expose.

Fuentes locales: Satoshi/Expose y licencia FFL en assets/fonts; Geist Mono por
copyVendorFonts. Fuentes comerciales en assets/fonts/marca: the-seasons-regular/bold
y tt-wellingtons-light/regular/bold, woff2. No extraer subconjuntos del manual ni
publicar versiones de prueba. Sin licencia web/archivos se usa respaldo de sistema;
precargaFuente no emite precarga inexistente. Al retirar fuente buscar consumidores.

Landing: títulos regulares de una sola voz, sin br forzado ni cursivas. Acento por
color/subrayado de oro; em en párrafo es negrita. Eyebrows numerados en italiano,
navegación en español. PDF conserva Playfair/Montserrat TTF hasta tener fuentes
admitidas; isologo en trazos de views/admin/menu/_isologo.svg, generado por
scripts/isologo-pdf.py. Si cambia cara/tracking, regenerar y revisar feedback,
que reutiliza isologo y medallón del hero.

## Componentes administrativos

Reutilizar src/scss/admin/shared/components, views/admin/partials,
views/operation/partials y pickers en views/components/reservations.
Vocabulario: admin-page/card/panel, admin-btn, admin-table, admin-badge,
admin-pagination, admin-field, admin-switch, admin-tabs y admin-pills.

- Iconos PHP: admin_icon en _icons.php; JS: AdminIcons.get en core/icons.js.
  Sincronizar ambos catálogos; grosor por CSS. No emoji/glifos como icono.
  POS usa SVG_PATHS/svgIcon y btnLabel. Mantener separación con inline-flex/gap.
- admin-pills sustituye select para pocas opciones excluyentes: radios reales
  recortados, teclado y respaldo sin :has. No ocultar con display:none. El radio
  va centrado en la pill; `admin-pills--columnas` las pone en dos columnas
  iguales (una en ≤640 px) cuando cada opción lleva ayuda, como la carta de una
  categoría.
- Foto de platillo o categoría: `.admin-foto` + `core/foto-platillo.js`. En el
  formulario de categoría va con `data-foto-modo="categoria"` (sin foto
  prestada ni «Quitar») y `.admin-foto--grande` (vista previa de hasta 420 px,
  se apila bajo 620 px de contenedor). Su texto de estado depende de la carta
  marcada: cada pill lleva `data-foto-con`/`data-foto-sin`.
- Pestañas de categoría del formulario de platillo: `data-filas-equilibradas`
  (`core/filas-equilibradas.js`) las reparte en filas parejas, centradas.
- Select mejorado: core/select.js, combobox etiquetado y lista portada al body.
  AdminSelect.init tras insertar contenido. Piso excluido salvo data-enhance;
  data-native conserva nativo. Revisar z-index al portarlo desde modal.
- Orden: data-sortable y th data-sort-type. Celdas compuestas, fechas o formularios
  requieren data-sort-value. AdminTableSort.reaplicar tras reemplazar contenido;
  admin:reactive-updated vuelve a enlazarlo.
- Paginación: _pagination.php, cinco páginas con elipsis. Métricas por consulta
  total independiente, no sumando solo filas de la página.
- Rango: _range-picker.php, core/range-picker.js y RangoPeriodo. Comparación siempre
  activa con periodo anterior equivalente; default retrospectivo 30 días;
  reservas usa resolverProspectivo. Evitar variable local dias después del include.
- Filtros/tareas: _filtros-estado.php y _tareas-completas.php. Filtro en URL,
  selección aria-current; tareas cuentan lo hecho y métricas independientes de
  búsqueda. Enlace estirado sin position/overflow/transform que reduzca su área.
- Variantes en «Editar platillo»: resumen por grupo (_variantes-resumen.php) y el
  editor completo en `#variantes-modal`, fuera del `<form>` (mismo
  _variantes-editor.php que la página propia). En el panel Ctrl+S sólo guarda
  abierto, guardar cierra y repinta el resumen, y cerrar con cambios pregunta.
  Icono de opción: borde punteado automático, pleno elegido; selector portado
  al body con búsqueda y rejilla (aria-activedescendant, flechas 2D).
- Modales alternan hidden e is-open. `admin:modal-before-close` es cancelable
  (quien tiene cambios pendientes pregunta y cierra con `admin:close-modal`
  `{id, forzar}`); un Escape ya atendido dentro (preventDefault) no cierra el
  modal. Prohibidos alert/confirm/prompt nativos.
  ConfirmationModal.get().open devuelve promesa de acción; customContent muestra
  dependencias y requireText exige leer el elemento (data-confirm-require en form).
  Diálogo especializado captura en document antes del genérico, preservando respaldo.
  La trampa de Tab de `admin.js` (`data-admin-modal`) cuenta sólo lo visible: descarta
  lo que tenga un ancestro `hidden`, `aria-hidden="true"` o `inert` y el contenido de
  un `details` cerrado en cualquier nivel (su `summary` sí cuenta). Los módulos no
  reimplementan la trampa; sólo deciden el foco inicial en `admin:modal-opened`.
- AppNotice.show comunica errores con texto de respaldo. Ocultado diferido del
  modal se invalida al reabrir; duración desde --confirmation-out. No crear una
  instancia nueva por llamada.

.admin-body button/p/h1…h3 supera una clase sola: acotar bajo .admin-body.
Campos globales tienen alta especificidad; preferir contenedor flex para icono
y campo. No aplicar min-height genérico a radios. Comprobar reglas posteriores
antes de duplicar variantes/disabled. ActiveRecord comparte alertas estáticas:
no concatenar la misma lista obtenida desde dos modelos.

## Selector de contexto y Almacenes

`views/admin/partials/_contexto.php` vive al inicio del header (`_topbar.php`),
una sola vez: el sidebar ya no lo lleva. Es una píldora de 40 px —círculo relleno
con el icono del ámbito, rótulo mono «Ámbito», nombre y chevron— que hace pareja
con la del usuario al otro extremo; con un solo ámbito autorizado es una etiqueta
fija, sin botón. Cuando la celda del header no deja sitio al nombre (container
query `ambito`, 150 px) queda icono y chevron; el nombre sigue en la etiqueta
accesible y en el menú. El popover usa la capa superior. Sus enlaces proceden de
`contextosDisponibles` del servidor y conservan `/admin/contexto` y la autorización
existente; el selector no concede acceso por sí mismo. `src/js/admin/core/contextos.js`
gestiona ArrowUp/ArrowDown, Home/End y Escape con devolución de foco al disparador.
El respaldo `noscript` usa un select nativo etiquetado y botón de envío.

Almacenes reutiliza tokens, tipografías, iconos y modales administrativos sin una
biblioteca visual nueva. La pantalla única agrupa tarjetas de almacén por
propietario, ofrece selección múltiple con aplicación explícita y anuncia cambios
pendientes mediante `role="status"`. La protección cliente de la última casilla
complementa la validación del servidor; no la sustituye. Búsqueda, paginación e
historial conservan la selección. Configuración, catálogo e historial se muestran
en modales; las URLs anteriores con `vista` siguen abriendo el modal adecuado.

Las acciones siguen tres niveles de señalética. **Cabecera:** una sola acción
principal, «Asociar artículo» (o «Crear almacén» si el negocio no tiene almacenes
propios activos), con «Registrar entrada» como secundaria; en solo consulta no hay
acciones. **Herramientas:** bajo la selección, botones secundarios pequeños
«Movimientos», «Transferencias» (con el número de pendientes sólo si es mayor que
cero) y «Crear o configurar almacenes»; «Nuevo artículo» vive junto a «Catálogo de
artículos», en la cabecera de la lista. **Fila:** Entrada y Merma
forman un grupo de botones con nombre accesible por artículo; un artículo sin
almacén propio ofrece «Asociar a un almacén» (flujo `?articulo_id=&asociar=`). Lo
secundario de la fila (Configurar asociación, Asociar a otro almacén, Capacidades y
elaboración, Movimientos) va en el menú «Más», un popover nativo anclado por
`inventario.js`: flechas, Inicio y Fin lo recorren, Escape lo cierra y devuelve el
foco, `aria-expanded` sigue el estado y en móvil se presenta como hoja inferior.

Cada operación de un artículo tiene su propio diálogo, `articulo-{id}-{operación}`
(`entrada`, `merma` y `configurar`; el conteo físico se retiró, auditoría A-4), titulado
«Registrar entrada · Canela» y con sólo sus campos, Cancelar y su acción principal
(`views/admin/almacenes/_operacion.php` pinta el diálogo; `_asociacion.php`, un
formulario). Los botones de la fila, «Más» y el selector «Registrar entrada» de la
cabecera abren directamente el diálogo correcto. Si el artículo está en varios
almacenes propios, el diálogo trae su selector «Almacén físico» sin valor previo y un
panel oculto por almacén con su saldo y su formulario; con uno solo, el panel está
visible. Los formularios son los mismos que antes vivían apilados en un modal por
artículo (mismos campos, versión y clave idempotente), así que el DOM no crece salvo
por los marcos de diálogo. La configuración existe en todo almacén propio activo;
entrada y merma sólo donde la asociación y el artículo están activos, y una
fila sin operaciones físicas explica en Acciones cómo resolverlo (ver el estado más abajo)
en lugar de abrir un diálogo vacío. Al abrir, el foco va al selector si falta elegir almacén o al primer campo; Tab
recorre sólo lo visible porque la trampa compartida ignora los paneles ocultos.

En Global, las barras usan el saldo de cada almacén para la proporción; desde M3
no hay saldos negativos ni su trama. El saldo neto exacto procede del backend; nunca se obtiene sumando
anchos o valores de coma flotante. Las etiquetas textuales y botones de detalle
siguen disponibles con cero. Los detalles se abren por hover, foco y pulsación,
admiten recorrerlos con el puntero y cierran con Escape. No depender del color
para identificar una alerta: «Bajo mínimo» lleva el SVG `baja` y texto para lectores. El resumen cuenta artículos e
identidades, sin sumar unidades heterogéneas. El estado «Sin asociación en la
selección» mantiene visible la identidad maestra con saldo y mínimo cero.

Estado en «Existencias por artículo». El del artículo maestro va en la celda Artículo,
pegado al nombre y antes de la unidad (el lector lee «Canela Inactivo g»), con
`admin-status`: activo, que es lo normal, sólo punto verde y palabra en tinta tenue, sin
caja (`almacen-estado--activo`); inactivo, insignia neutra con borde discontinuo
(`almacen-estado--inactivo`, la misma regla que el estado de «Almacenes físicos») y
nombre atenuado. En el desglose, cada almacén lleva como mucho una marca compacta
(`almacen-estado--compacto`): «Almacén inactivo» manda sobre «Asociación inactiva»; la
etiqueta atenúa el nombre y conserva la cifra en tinta plena. La marca es `aria-hidden`
porque el nombre accesible de la etiqueta y del segmento ya dice el estado justo tras el
nombre («Barra · Restaurante, asociación inactiva: …»), y el detalle sustituye «Sin alerta
de mínimo» (no se evalúa) por qué implica y quién lo reactiva («No admite operaciones
físicas hasta que Restaurante la reactive»). La palabra no se repite en Acciones: donde
irían Entrada y Merma, `almacen-row-note` dice la consecuencia y quién la resuelve —el
artículo inactivo a todos («Global debe reactivarlo…» o, en Global, «Se reactiva en el
catálogo…»); asociación o almacén inactivos sólo a quien edita («Reactiva la asociación
desde «Más»…», «Reactiva el almacén desde «Configurar almacenes»…»)—. El antiguo
`<small>` «Artículo inactivo», que sustituía a la unidad, y el «Asociación inactiva» de
Acciones se retiraron.

El modal `almacen-config` («Almacenes físicos», `views/admin/almacenes/_almacenes.php`)
no repite su título: abre con una frase de recuento («7 almacenes en 3 negocios», o «Se
muestran N de M» si la selección acota la lista) y, sin permiso de edición, una sola
nota de solo consulta. Con `$puedeCrearAlmacen`, «Nuevo almacén» es el primario del
modal con el mismo patrón que «Nueva transferencia» (una regla compartida en
`inventario.scss`); llega desplegado si el negocio no tiene almacenes propios activos,
con foco en el propietario. El propietario se elige en `admin-pills` sin valor previo,
porque no cambia después; el formulario envía los mismos campos que el select anterior.
Sin facultad no hay alta ni aviso. La tabla se agrupa por propietario en `tbody` con un
encabezado `scope="rowgroup"`: el negocio actual primero con «Propio» (insignia rellena)
y los demás con «Otro negocio» (contorno) y una nota «Solo consulta: los opera y
configura X» por grupo, nunca por fila. El estado es `admin-status` con punto y palabra;
inactivo, neutro y con borde discontinuo. «Ver artículos» es secundario pequeño en
todas las filas; «Configurar» (sólo propio y con edición) es un `summary` secundario
pequeño con chevron que abre el panel bajo ambos botones (con `::details-content` el
`details` cede su caja a la rejilla y el botón no se mueve). Dentro, «Guardar
configuración» es el primario y «Eliminar almacén vacío», tras un filete, rojo pleno
pequeño con `data-confirm-*` propios: ConfirmationModal pide escribir el nombre. A
600 px o menos cada almacén es una tarjeta: nombre y estado en un renglón, acciones
debajo, y las tres opciones de propietario una por renglón.

«Asociar artículo» (`almacen-asociar`) ya no es un selector de un almacén propio: es un
`fieldset[data-asociar-almacenes]` con un grupo (`role="group"`) por negocio y una
casilla `almacen_ids[]` por almacén donde el usuario edita; con un solo almacén
disponible llega marcado. El alta de artículo (`recetas/articulo-identidad.php`) trae
el mismo patrón, opcional, en `m2-alta-almacenes`. El diálogo de Entrada lista también
almacenes de otros negocios donde el usuario edita, rotulados «Almacén · Negocio»;
Merma y Configurar sólo los del contexto. En Transferencias, `data-asociaciones`
(artículo → almacenes, sin saldos) alimenta `[data-transfer-asociacion]`
(`role="status"`): `inventario.js` avisa qué artículo quedará asociado al destino y
cuál falta en el origen; sin JavaScript lo dice el aviso posterior del servidor. El
aviso va debajo de las líneas (al aparecer no desplaza el selector recién usado), no
reserva renglones y lleva `data-tono`: `aviso` con el rol informativo y `error` (rol de
peligro, negrita y texto que pide corregir) cuando el artículo falta en el origen. En
«Asociar artículo» el orden es artículo y mínimo, luego almacenes; cada negocio es una
caja con rótulo y filas de 44 px, y enviar sin casillas muestra «Elige al menos un
almacén.» en `[data-asociar-error]` (`role="alert"`) con foco en la primera casilla,
sin diálogo nativo; sin JavaScript responde el servidor.

Transferencias amplía esta misma interfaz en Restaurante, Panadería y Global:
`almacen-transferencias` usa el modal administrativo compartido y
`views/admin/almacenes/_transferencias.php`. Solicitud multilínea, documentos,
acciones e historial usan `details`/`summary`; los documentos pendientes aparecen
abiertos. Orden del modal: introducción, alertas de la última operación, la acción y
después «Transferencias e historial». «Nueva transferencia» es la acción principal:
su `summary` lleva `admin-btn admin-btn--primary` con `mas` y un `chevron-abajo` que
gira al abrir; abierto pesa como secundario para que el único primario a la vista sea
el envío del formulario, y el formulario entra con un desplazamiento corto (sólo
opacidad con movimiento reducido). Un solo formulario sirve a los tres casos del
[contrato](../modulos/transferencias.md#fases-según-el-caso-8-nov-2026). Cada opción
lleva `data-contexto` e `inventario.js` anticipa en la pista (`aria-live`) y en el
botón lo que hará el servidor: «Transferir ahora» (mismo negocio o superadministrador),
«Enviar» (origen propio) o «Solicitar» (sólo el destino es propio). Sin JavaScript, el
botón dice «Registrar transferencia» y el aviso posterior nombra el estado resultante.
La pista es una caja hundida neutra en tinta plena, a todo el ancho y con dos renglones
reservados (cambiar de pareja no mueve lo de abajo en escritorio); el botón la cita con
`aria-describedby`, nombra al otro negocio y avisa si origen y destino coinciden. Cada
documento pendiente dice «Siguiente paso:» bajo la ruta: en segunda persona si la
acción está entre las que llegaron del servidor, o con el negocio que debe darlo.
La recepción llega precargada con lo enviado. Sin almacén propio activo, un aviso explica por qué
no hay acción; en solo consulta no hay ni acción ni aviso. El contador de documentos
sólo aparece con documentos (singular con uno), el vacío remite a la acción cuando
existe y la paginación (secundaria pequeña) sólo con más de una página. Estado, origen/destino y propietario se expresan con texto. Las acciones
disponibles llegan del servidor según ámbito y estado; recepción, diferencia y
retorno conservan explicaciones distintas sobre su efecto en existencias.

Bajo la tabla, las acciones forman una barra (`almacen-transfer-actions`, `role="group"`)
de `summary` secundarios con icono, etiqueta y chevron; ninguno es primario. Avanzar
(enviar, recibir, retornar, confirmar) lleva contorno en tinta; registrar
diferencia, `--admin-border-strong`; rechazar y cancelar, el mismo contorno con
`--admin-danger-text`, apartados a la derecha, y su envío es `admin-btn--danger`. Los
`details` de un documento comparten `name` (abrir uno pliega el otro); con
`::details-content` el formulario abierto baja a un panel hundido a todo el ancho y el
botón abierto lleva un filete inferior; a 600 px o menos es un acordeón. El historial es
un secundario pequeño con `reloj`. El cuerpo del modal (`.almacen-modal__body`,
`data-scrollable`) es lo único que se desplaza: cabecera fija, `dvh`, `overscroll-behavior:
contain` y hueco de barra reservado; la tabla documental conserva `contain` sólo a lo ancho
para no cortar la rueda. Al abrir una acción, el historial o la solicitud, `inventario.js`
acerca lo desplegado con `scrollIntoView({block:'nearest'})` (sin animar con movimiento
reducido).

Al agregar una línea, clonar controles nativos limpios, generar nombres/ids y
labels únicos e invocar `AdminSelect.init(row)` después de insertarla; enfocar el
combobox resultante o el select de respaldo. Al quitarla, devolver foco a
«Agregar artículo». La apertura inicial por `vista=transferencias` despacha
`admin:open-modal` desde el arranque de Almacenes en `DOMContentLoaded` (o de
inmediato con documento completo), para que el gestor compartido reciba la
apertura y gestione el foco. No adelantarla a la evaluación del bundle.

Cantidades documentales son cadenas decimales del backend: conservar solicitado,
enviado, recibido, retornado y tránsito sin recalcularlos con flotantes en JS.
Los campos admiten milésimas; recepción/retorno muestran el tránsito como límite
y ayuda por artículo. A 600 px o menos, las líneas del formulario pasan a una
columna y cada fila de la tabla documental se apila con etiquetas `data-label`;
el caption permanece visible, el encabezado se oculta y se elimina el ancho
mínimo de tabla. Mantener unidades y cantidades legibles en ese formato.

El [contrato de Almacenes](../modulos/almacenes.md) detalla selección autorizada,
límites de escritura y comandos de verificación. Revisar también solo lectura,
faltantes, piezas, cero, teclado, temas y móvil sobre el harness desechable 3E.

Faltantes (M3, Fase 2): con pendientes, el aviso «N faltantes por conciliar» va
justo después de las alertas y antes de la selección, en ámbar de estado y con
botón secundario hacia `vista=faltantes`. La bandeja (`_faltantes.php`) usa el modal
compartido y repite las alertas flash dentro, porque la respuesta de conciliar
llega con el modal abierto. Cada origen es una fila; sólo los propios muestran
saldo y el de otro negocio dice que su dueño confirma. Un origen propio sin saldo
no emite campos: un `almacen_id` sin cantidad llegaría como fila. La suma del
reparto se anuncia en `role="status"` con milésimas exactas (BigInt) y no bloquea
el envío. Las regularizaciones se rotulan «Regularización de faltante» y sólo
ofrecen confirmar (motivo editable «Confirmado») o rechazar (motivo obligatorio).
Piezas (Fase 1): con `contenido_pieza`, entrada y merma capturan piezas y
suelto, y la entrada ofrece el
costo por unidad (por omisión) o por pieza en `admin-pills`.

## Piso, reservaciones y POS

Shell/header compartido: POS, KDS y selector de estación. Conservar geometría,
slots y banderas. Reservas se operan en POS: [guía](../reservaciones/reservaciones.md).
Cada pantalla conecta data-confirm-logout; no ofrecer regreso admin al piso.
Centro del header POS: Ahora/proyección, libres y próxima llegada; opciones
ocasionales en menú de usuario.

KDS: tres bandas apiladas (Enviados, En preparación, Listos) sin scroll propio;
comandas en mampostería que recuerdan su columna (`empaquetar()` en
`modules/area.js`); sólo desplaza el tablero. Dos colores con dos trabajos:
la **estación** es el marco —barra superior llena de su color con la tinta de
`AreasProduccion::tintaSobre` (reloj, salir y foco en esa tinta; «Sin conexión»
sobre pastilla del fondo), fondo teñido desde arriba y `theme-color`—; el
**estado** es el lomo de cada banda (columna de ancho fijo a toda su altura;
en vertical, pestaña de 248 px arriba a la izquierda, para que no se lea
como continuación de la barra), lleno de rojo en Enviados, ámbar en En
preparación y verde en Listos (`AreasProduccion::DE_ESTADO`); título del
estado en blanco en los tres: excepción explícita del producto (1.8:1 sobre
ámbar y 2.9:1 sobre verde, bajo el 3:1 de texto grande; el estado lo dicen
también posición y color). No es precedente para otros textos. Rótulo de 19 px bold. El contador va en
pastilla blanca en los tres, con la cifra del color del estado legible sobre
papel (rojo tal cual; ámbar y verde mezclados con tinta, `--banda-cifra`).
Una banda vacía deja el lomo neutro (el color mide
trabajo) y el contador en contorno del color del estado. Bandas rectas, sin
radio ni filete. Estilos de barra acotados a `.area-tablero` (el selector de
estación comparte `.area-page`). Comandas y avances neutros. Hora ámbar a 5
minutos, roja a 10; entregados atenuados al 62%; notas hundidas sin ámbar.
Mono cifras, sans palabras, pesos 400/600/700. Rejilla de comandas
surface-soft sin borde; comanda surface-strong. No llevar color de estación a
la tarjeta donde compita con urgencia. El color de cada estación del
Restaurante se elige en Configuración → Colores de las áreas (`AreasProduccion`:
sólo los diez de la paleta funcional, sin repetir; el espejo PHP lo vigila
`run-areas-produccion.php`); rojo, ámbar y verde se pueden elegir, pero la
pantalla avisa de que coinciden con un estado.

Cajón: módulos flex base cero; fecha española separada de data-iso. Sincronizar
tablas de nombres en pos-workspace.php y shell.js. Calendario abierto en flujo
para evitar recorte. Agenda administrativa: libreta diaria, hora una vez por
franja, estado con forma y palabra. Solo ausencia elegible es urgencia. Búsqueda
conserva periodo/estado; sincronizar nombres entre presenter y pos-reserva-vista.js.

Opciones de platillo por pasos: un grupo por paso, fila de pasos con lo elegido
(en sólido: actual en papel con el número invertido, visto con palomita,
obligatorio pendiente en ámbar con «Elige una») y salto a cualquiera; al agregar abre en el primer obligatorio que
falte, al editar en el 1. Tocar una opción avanza a los 180 ms (se descarta un
segundo toque inmediato); flechas eligen sin avanzar, 1–9 eligen y avanzan como
un toque (el número se ve en la tesela sólo con puntero fino), Enter avanza y
agrega en el último, Retroceso vuelve. Sin nada pendiente, «Agregar» es la única
principal desde el primer paso y «Siguiente» va en neutro sólido. Hoja de 880 px;
teselas a todo el ancho (`columnasOpciones`: hasta 4 en una fila, luego 3 o 4 y
la última fila estirada; 2 en móvil), verticales: icono op-* de 56 px con el
ajuste al otro extremo, «Como en la carta» y el nombre al pie. Si ninguna opción
del paso tiene icono, teselas de sólo texto; si algunas sí, la inicial en el
mismo hueco. La hoja mide su paso más alto y no cambia de alto; movimiento
reducido funde. En Menú, las variantes se editan desde «Editar platillo» (el
listado ya no tiene botón; «N opciones» abre `edit?id=…#variantes`).
Modal POS: título solo nombre; número adicional si no está incluido como palabra.
Cancelar mesa se oculta desde primera fila enviada, incluso cancelada. Cerrar se
deshabilita sin filas o con pendientes; backend revalida. Barras/Llevar: tablero,
alta y ticket con conmutador. Confirmar cambio con carrito sin enviar; cobrar o
descartar vuelve al tablero si quedan pedidos. Vidrio --pos-glass-* local,
panel 78%, columnas 64%; prima legibilidad. _voz.scss: mono rótulo/columna, sans
control, Expose titular/total. Danger sólido, release naranja, pending disabled
con borde discontinuo; una definición por variante.

**POS en sólido** (decisión del producto, nov 2026): todo control del POS
—botones, pestañas, chips, contadores, etiquetas de estado y pines del mapa—
lleva relleno opaco, sin tintes `color-mix(... transparent)` ni botones de
sólo contorno. Se pinta con los tokens `--pos-solido-*` de `.mapa-page`
(`_punto-de-venta.scss`, bloque «Lenguaje sólido del POS»): neutro gris-5 con
papel, activo papel con tinta, ok verde al 75 % con tinta y papel encima (texto
blanco en los pines, como rojo, azul y gris; NO es el verde puro del lomo
«Listos» del KDS, y unificarlos exige recalcular sus tintas), peligro rojo, info azul al 78 % con
tinta y papel encima, aviso ámbar y naranja, cada uno con su `-tinta` (≥ 4.5:1).
En el corte de caja, efectivo va en ámbar y tarjeta en azul, puros de la paleta
(series de gráfica sin texto encima); ahí el ámbar es «efectivo», no el estado
«en preparación» del KDS. El hover oscurece. Siguen translúcidos los realces de fila, velos, sombras,
barras de desplazamiento y gráficas. En `operation/*` se acota a `.mapa-page`
para no tocar KDS, selector ni login.

Topbar: notificación roja por tarjetas pendientes, papel/punto azul si seguimiento;
reportar ámbar, salir neutro/rojo al hover. Contar tarjetas con
ReservacionBuzonBandejaService, no filas crudas. Campana se mueve al subir contador;
reduced-motion conserva señal de color. Colores solo por --tb-*.
Tickets usa totalFiltrado; abiertos ignora periodo, cerrados expresa venta.
Impresoras usa área y tinta por contraste, columna Imprime y prueba JSON en fila.
Corte de caja es consulta, no arqueo persistido: [operación](../operacion.md).
Asistente estructurado: [configuración](../config.md#asistente-ia).

Caja de Panadería: mismo shell, header y tema oscuro del piso; hoja propia
`caja.css` cargada después de `operation.css` y todo bajo `.caja-page` para
ganar a `.admin-body button/h2/input` (los campos repiten la cadena `:not()` de
`_forms.scss`). Color por familias (decisión del usuario, nov 2026: «rojo,
azul, amarillo y verde, los mismos del panel»): caja.js pone `data-fam` =
nombre del color (`rojo`, `azul`, `ambar`, `verde`), que resuelve el servidor:
el elegido en el formulario de categoría de Panadería (`categorias.color`) o,
en automático, el de su posición en la carta repartiendo esa lista en orden
(la quinta categoría repite el rojo). Los nombres viven en el ENUM, en
`CategoriasMenu::COLORES` y en `$familias` de `app-caja.scss`; la muestra del
formulario (`menu.scss`) repite los rellenos. Son los rellenos del POS en sólido: rojo puro, azul 78 % y verde 75 %
con tinta, con papel encima (4.6, 5.0 y 4.7:1), y ámbar puro también con
papel: el usuario pidió texto blanco en todas las teclas, aunque sobre el
amarillo mida 1.8:1 (el foco de las teclas es un anillo bicolor, papel y
tinta, para verse también ahí). Chip, tecla y punto de la línea del ticket hablan el mismo color; el
chip elegido va en papel con aro de su familia. Los chips nunca se recortan:
si no caben, bajan de renglón. «Pocas piezas» es una pastilla de tinta con la
cifra en ámbar (visible sobre las cuatro familias); «Agotado», la tecla en
gris sólido. Encabezado: Horneada verde, Tickets azul y Corte rojo, sólidos
con texto blanco (bajo 960 px, sólo icono). Cobro: Efectivo ámbar y Tarjeta
en el azul de la familia, los dos con texto blanco; se encienden con la primera pieza
(gris apagado sin venta) junto a la losa del total en papel. Todo sólido, con
tokens `--caja-*` espejo de `--pos-solido-*` y tintas medidas. Todo pan con
opciones (uno o varios grupos; sin gajos desde nov 2026) abre la hoja por pasos del POS de
Restaurante (`.mmodal-opts`, `_variantes.scss`, ya en `operation.css`):
`app-caja.scss` sólo declara sus `--pos-solido-*` en `.caja-page` (el ámbar
con papel) y la fija sobre el `<body>`. Íconos del catálogo PHP vía
`<template data-caja-icono>`, incluidos los `op-*` de las opciones. Detalle de comportamiento en
[caja](../modulos/caja-panaderia.md#pantalla).

## Landing, feedback y medios

- Dos landings, restaurante (`/`) y panadería (`/panaderia`), sobre una capa de
  marca común (nav, pie, visor, ubicación…) que recibe sus datos por parámetro:
  reglas y archivos en [landing de la Panadería](../panaderia/landing.md).

- Hero editorial: isologo h1 accesible, texto centrado e ilustración SVG con
  --hero-*; escala contra columna/svh. Despejar botón de menú en móvil. Entrada
  CSS independiente de GSAP. Bucles cubren reduced-motion, no-anim y pausa fuera
  de vista. Marca/índice se retiran mientras cruza hero; boot funciona sin GSAP.
- Después del hero no añadir adornos. No insertar HTML con regex que corte PHP
  en el primer >. Sincronizar secciones, navDestinos, eyebrows y rail.
- Menú crema, destinos españoles sin número, pista solo hover/foco; ficha de hoy,
  dirección y teléfono desde SitioConfig. Foco al abrir, Escape devuelve foco;
  aria-expanded/etiqueta siguen estado. Dibujo activo solo con menú abierto.
- CTA btn-line solid/secondary con SVG y formato en etiqueta. Carta completa en
  Menú, maridaje en Catas. Carta web: una foto grande, producto o fallback categoría,
  sin miniaturas por fila. Escapar textos al usar innerHTML. Maridaje imprime
  todas las bebidas en servidor y conserva secciones sin JS.
- Pestañas accesibles con flechas/indicadores de desborde, arrastre e inercia;
  scroll-snap solo puntero grueso; capturar rueda solo mientras queda recorrido.
- Magnético único magnetic.js, translate separado de transform, puntero fino,
  tope 14×9px, rAF duerme en reposo; apagar con reduced-motion/no-anim.
- Feedback funciona sin JS con formulario/303. Token de un uso se aparta antes
  de insertar y se libera al fallar; usado/desconocido no se vuelve anónimo.
  Caras son radios reales, con estados de carga/éxito/error explícitos.
- Horario público duplicado en _reserva.php/_footer.php: sincronizar ambos.
  Excepción por fecha única; mostrar habitual tachado con rótulo, además del nuevo.
- Fotos con srcsetImagen, decoding async, lazy bajo pliegue; variantes por Gulp.
  CSS/JS usa recursoVersionado, sin versión fija bajo caché immutable.
- SEO usa SitioConfig::url en canonical/OG/robots/sitemap, solo datos reales.
  Token, login, feedback y 404 con noindex. Robots/sitemap son rutas.
- Lightbox con foco, teclado, zoom y gestos, View Transitions con fallback.
  Morfar caja de recorte, no imagen escalada; nombres únicos/pasajeros. currentSrc
  al abrir, original después sin mover caja; cerrar/cambiar resetea zoom.
  Rejilla de tres filas: contador · pie · cerrar arriba; flechas a los lados de
  la foto (abajo, junto al pie, en teléfono); la foto mide contra su celda con
  `cqw/cqh` y ocupa todo el alto libre. Sin botones de zoom (nov 2026): clic
  acerca en el punto y la foto sigue al ratón como lupa (x = p·(1 − s)), otro
  clic aleja; ampliada, un clic fuera de la foto también aleja (no cierra);
  rueda gradúa; táctil, pellizco/arrastre/doble toque; teclado + − 0.

## Movimiento, scroll y gráficas

Tema/módulo en _finishes.scss y llegada en _transitions.scss conviven por tipo.
Tema congela interpolaciones al capturar; módulo mueve solo contenido y nombra
durante navegación; llegada consume marca una vez, nunca desde prefetch.
Permitir salto y movimiento reducido. Curvas de pseudos View Transition resuelven
en html, donde no viven tokens de .admin-body. Login no enfoca inputmode numeric
por JS al tocar pad, para no abrir teclado del sistema.

Lenis requiere reglas CSS públicas y admin. No overflow-x:hidden en body;
revisar sticky/viewport. Contenedor con scroll: overflow-y auto, overscroll contain
y scrollbar de casa. Panel usa data-scrollable para medir desborde real;
no fijar data-lenis-prevent en tablas sin scroll vertical. Landing lo declara
en contenedores que sí requieren scroll propio. Reservar gutter para modales;
no mezclar barras WebKit y propiedades estándar que las sustituyen.
Partials repetidos limpian parámetros con unset. Tono bajo marca por geometría
de bandas directas de main/footer; data-tono-franja gana sobre contenedora.

Chart.js lee tokens literales resolubles, no color-mix sin resolver; repinta en
admin:themechange. Validar contraste/separación para daltonismo con herramienta
disponible. Series categóricas solo cuando identidad es dato; magnitud en un tono.
Sankey Finanzas es SVG propio: última etiqueta hacia dentro, separación medida,
ancho en píxeles para scroll y ambos overflow. ResizeObserver cubre sidebar.
Diagnóstico/formatos vienen del servicio; conservar cascada/comparación y
formato −$1,234.56. No cargar Chart.js para barra de gastos ni formatear en vista.

## Revisión

Editar fuentes, compilar y revisar diff de bundles. Verificar temas, móvil,
tablet, escritorio, teclado, foco, solo consulta, errores y reduced-motion.
Consultar [pruebas](pruebas.md); reglas de negocio permanecen en backend.


## Menú multinegocio M1 y retirada A4

M1 incorporó menús locales y una biblioteca PDF autorizada. A4 retiró la ficha y
el catálogo comercial Global, sus enlaces y la confirmación de publicación. La
UI vigente conserva los formularios locales de Restaurante y Panadería; el
servidor aplica permisos por negocio. Los PDFs Global solo leen cartas de los
negocios para los que se autorizó acceso. El [contrato A4](../modulos/catalogo-comercial.md)
describe la operación y preservación vigentes. La evidencia visual M1 pertenece
a entregas históricas.

## Artículos y composiciones M2

El catálogo y las fichas se comparten entre contextos. Reutilizan sidebar, topbar,
temas, paneles, botones, formularios, tablas desplazables y selector del admin.
No se sustituye el recetario existente de Restaurante. Los enlaces conectan
Almacenes, artículos, recetas, presentaciones y variantes sin duplicar fichas por
negocio. Panadería informa que su configuración no habilita POS ni producción.

El parcial `_articulo-componentes.php` sirve para elaboraciones y presentaciones;
los índices de filas no se reutilizan después de quitar/agregar. Artículo/unidad
se sincronizan y solo se ofrecen versiones del artículo seleccionado. El modo
desde existencias deshabilita el selector nativo de versión, incluido su envío.
La última fila se conserva, las altas reciben foco y el estado anuncia cambios.
El formulario bloquea doble envío y conserva errores, confirmación y revisión.
La previsualización reutiliza `_articulo-prevision.php`, con costo desconocido
explícito y sin simular movimientos. La consulta deja controles de escritura
inactivos; el servidor mantiene las mismas restricciones.

Las pruebas reales y los archivos de evidencia están en
[Pruebas M2](pruebas.md#cierre-m2): escritorio 1280, tableta 768 y móvil 390;
claro/oscuro; teclado; publicación de versión y variante; comparación con la
pantalla conservada de Recetas Restaurante. Se mantuvieron sus tokens y jerarquía.


## Continuidad administrativa UX-2

La clave técnica `productos` conserva sus permisos efectivos y se presenta como
**Artículos y preparaciones** en sidebar, Inicio, encabezado y catálogo en Global,
Restaurante y Panadería. La tarjeta reutiliza el icono `products` del sidebar.
Menú conserva la responsabilidad comercial local por negocio. Presentaciones
pertenece al módulo comercial local; las recetas anteriores siguen consultables
desde sus rutas de negocio, sin convertir datos históricos automáticamente.

El parámetro `volver` conserva el recorrido por URL, sin una navegación compartida
en sesión. `RetornoAdministrativo` valida rutas exactas, contexto, permisos e IDs,
limita longitud/profundidad y conserva filtros permitidos y anclas conocidas.
Un retorno inválido se omite en favor del destino contextual habitual. El guardado
de orígenes conserva oferta y presentación y emite un resultado aleatorio de un
solo uso, vinculado a contexto/oferta/presentación con caducidad de diez minutos;
no se consume desde otra pestaña que consulte una presentación distinta.

El alta de identidad de artículo exige las mismas facultades que Almacenes. Sin
ellas se explica la coordinación con una persona autorizada y se conserva la
búsqueda/configuración permitida de artículos existentes. No hay nuevas solicitudes.
Las confirmaciones de operaciones que mantienen revisión usan el modal compartido
con variante neutra, título, consecuencia y acción específicos.

Pruebas dirigidas: `php scripts/tests/run-ux2.php` y
`php scripts/tests/pruebas-http-ux2.php --fixture ARCHIVO_PRIVADO_DEL_HARNESS`.
El segundo runner exige el harness 127.0.0.1:8094, base aleatoria con propietario,
y crea únicamente datos/perfiles de prueba; excluye la base activa.


## Composiciones y versiones UX-3

La ficha comercial presenta una sola entrada de composición vigente, preparada por
`ComposicionComercial`: anterior compatible, receta de la casa o Presentaciones.
Se reutiliza el editor de componentes M2 y sus selectores, cantidades, modalidades,
versiones y previsión; no se incorpora otro editor. Las recetas anteriores conservan
lectura y escritura compatible, con sus referencias fijadas visibles. Las que no
pueden representarse fielmente en ese contrato se muestran en consulta.

La selección oficial usa `referencia` y carga la configuración canónica publicada;
la revisión de cambios e impacto precede a la confirmación de publicación. Los
controles externos de confirmación pertenecen al mismo formulario mediante `form`;
volver a revisar no exige confirmar la propuesta anterior. El servidor sigue
validando composición, permisos y publicación. Los IDs seleccionados que se hayan
inactivado se conservan visibles; no se sustituyen por la primera opción.

El historial de artículo utiliza una página de lectura y tablas compartidas,
con comparación de versiones y enlaces a las referencias fijadas. Las capacidades
heredadas se muestran según el estado efectivo del servicio; consultar no las
materializa. Los detalles físicos se ocultan sin permiso de Inventario. Los
retornos validados conservan versión, comparación, referencia oficial y presentación
al entrar y salir de Variantes. Ver el [contrato de composiciones](../modulos/recetas.md#integracion-de-composiciones-ux-3).


## Catálogo y ficha persistentes UX-4

El catálogo maestro reutiliza la lista, tabla desplazable, filtros y formularios
de Artículos; se accede desde Almacenes sin mantener un catálogo extenso en modal.
La identidad tiene una ficha persistente y una continuación al artículo exacto.
El escritor sigue siendo Almacenes. Los permisos de consulta, identidad Global,
capacidades y operaciones físicas permanecen separados.

La ficha compacta reutiliza tokens, tarjetas y tipografía existentes. Los estados
reales preceden al formulario; capacidades y datos auxiliares usan revelado nativo
con `details/summary`, controles táctiles y foco visible. Elaboración, cantidades,
modalidades, unidades, requisitos y publicación siguen accesibles. Los cambios
pendientes de elaboración se anuncian y la confirmación UX-1 conserva su protección.
No se almacena el borrador ni se publica al guardar capacidades. Las anclas de
retorno despliegan la sección correspondiente.

Validar catálogo, identidad y ficha en los tres contextos, 1280×900, 768×1024 y
390×844, ambos temas; las tablas pueden desplazarse internamente y la página no.
Conservar el selector compartido, Escape, Tab/Shift+Tab y el foco al cancelar.
Ver [contrato de catálogo persistente](../modulos/almacenes.md#catalogo-persistente-ux-4)
y [contrato de ficha](../modulos/recetas.md#catalogo-y-ficha-ux-4).

## Continuidad administrativa UX-5

El alta comercial ofrece continuar en el producto exacto, conservando el listado
de origen. Mantiene la respuesta HTTP existente. La identidad compartida sigue
creándose desde Nuevo artículo; Almacenes conserva asociaciones y hechos físicos.
Al asociar desde una ficha se preselecciona su artículo, incluso fuera de la
página del selector. El usuario todavía elige explícitamente el almacén propio.

Los orígenes pendientes de Presentaciones enlazan a Almacenes con el artículo y
el retorno a la presentación seleccionada. El enlace queda fuera del label del
selector compartido para que pueda activarse con ratón y teclado. Variantes
muestra al recargar el conteo del mismo servicio de orígenes, solo con permiso
de Productos; no introduce otra validación ni habilita automáticamente la venta.

La receta oficial identifica el almacén guardado cuando el usuario puede
consultarlo. Sus destinos enlazan a las recetas locales autorizadas; el acceso
de vuelta a Global solo aparece con permiso Global. Los mensajes de guardado,
publicación, orígenes y adaptación proceden del resultado confirmado de un uso,
vinculado a ruta e identidad. `guardado=1` por sí solo no acredita una operación.

Esta consolidación no implementa producción ni POS Panadería. Para M2.5 quedan
por diseñar y validar transformaciones físicas, rendimientos reales, entradas y
salidas atómicas, lotes, costos y compensaciones; la configuración administrativa
de una elaboración no crea existencias terminadas.

## Continuidad de capacidades M2 UX

La ficha agrupa capacidades por responsabilidad y muestra sus dependencias reales.
El estado de configuración queda cerca del artículo; la elaboración previa avisa
si falta elaboración propia o almacenamiento y el servicio conserva la validación
final. Los siete campos se envían al mismo formulario existente, aunque el botón de
guardado esté en el encabezado. Un borrador de receta conserva la advertencia
UX-1/UX-4 y no se guarda al cambiar capacidades.

La identidad posterior al alta informa lo que está configurado y ofrece la
siguiente acción autorizada. La asociación toma el artículo exacto en Almacenes,
oculta destinos ya asociados y ofrece volver a la ficha al completar la operación. Los
permisos parciales no presentan acciones de escritura no disponibles; el estado y
el retorno usan rutas autorizadas del contexto.
