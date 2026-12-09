<?php
/**
 * Controlador principal del panel de administración.
 * Define los módulos, vistas y recursos exclusivos del área admin.
 */

namespace Controllers;

use Classes\Auth;
use MVC\Router;
use Services\Analytics\Analiticas;
use Services\Configuration\ModuloVisibilidadService;
use Services\Analytics\AreasMejora;
use Services\Shared\RangoPeriodo;

class AdminController
{
    /*
     * Catálogo de módulos del panel: lo pinta el sidebar y lo filtra
     * ModuloVisibilidadService según lo que el administrador ocultó.
     *
     * 'rutas' son los prefijos de URL que pertenecen al módulo, para que la
     * guardia de visibilidad cierre también sus subpáginas y formularios. Sin
     * la clave vale 'path'; sólo la declaran los módulos cuya URL no coincide
     * con su ruta de entrada o que conservan redirecciones de nombres viejos.
     */
    public const MODULES = [
        'analytics' => [
            'title' => 'Análisis de datos',
            'path' => '/admin/analytics'
        ],
        'menu' => [
            'title' => 'Menú',
            'path' => '/admin/menu'
        ],
        // La clave se conserva ('productos') porque _sidebar.php ya mapea ese
        // icono; lo que cambió es el módulo: los datos del platillo se editan
        // en Gestión de menú y aquí solo queda la composición de recetas.
        'productos' => [
            'title' => 'Recetas',
            'path' => '/admin/recetas',
            'rutas' => ['/admin/recetas', '/admin/productos'],
        ],
        'inventario' => [
            'title' => 'Inventario',
            'path' => '/admin/inventario'
        ],
        'finanzas' => [
            'title' => 'Finanzas',
            'path' => '/admin/finanzas'
        ],
        'pdv' => [
            'title' => 'Punto de Venta',
            'path' => '/admin/punto-de-venta'
        ],
        'area' => [
            'title' => 'Producción',
            'path' => '/admin/area'
        ],
        'reservations' => [
            'title' => 'Reservaciones',
            'path' => '/admin/reservaciones',
            'rutas' => ['/admin/reservaciones', '/admin/reservations'],
        ],
        'catas' => [
            'title' => 'Catas',
            'path' => '/admin/catas'
        ],
        'feedback' => [
            'title' => 'Feedback de clientes',
            'path' => '/admin/feedback'
        ],
        'tickets' => [
            'title' => 'Tickets',
            'path' => '/admin/tickets'
        ],
        'printers' => [
            'title' => 'Estaciones de impresión',
            'path' => '/admin/printers'
        ],
        'users' => [
            'title' => 'Usuarios',
            'path' => '/admin/usuarios'
        ],
        'configuration' => [
            'title' => 'Configuración',
            'path' => '/admin/configuracion'
        ],
    ];

    public static function index(Router $router): void
    {
        // Análisis es la pantalla inicial del shell interno, salvo que el
        // administrador la haya ocultado: entonces /admin lleva al primer
        // módulo visible del sidebar, que es lo que el usuario ve arriba.
        if (ModuloVisibilidadService::esVisible('analytics')) {
            self::analytics($router);
            return;
        }

        header('Location: ' . ModuloVisibilidadService::rutaInicial(self::MODULES), true, 302);
        exit;
    }

    /**
     * Guardia de visibilidad de módulos. Corre en public/index.php justo
     * después de Auth::proteger(), así que aquí sólo llega quien ya tiene
     * permiso de entrar a la URL.
     *
     * Cierra las páginas y los formularios de un módulo oculto, no sus APIs:
     * las de /admin/api/* las comparten varios módulos (el histórico de precios
     * lo consultan Menú e Inventario; el buzón, todo el panel) y ocultar uno no
     * debe romper a otro que sigue visible. El mapa operativo de reservaciones
     * tampoco pasa por aquí: cuelga de /admin/ pero es una pantalla de piso, y
     * el alcance de la visibilidad son las vistas del panel.
     */
    public static function protegerModulo(string $url): void
    {
        if (!str_starts_with($url, '/admin/')
            || str_starts_with($url, '/admin/api/')
            || $url === '/admin/login'
            || Auth::esMapaReservacionesOperacion($url)
            || !Auth::esAdmin()
        ) {
            return;
        }

        $clave = ModuloVisibilidadService::moduloDeRuta($url, self::MODULES);
        if ($clave === null || ModuloVisibilidadService::esVisible($clave)) {
            return;
        }

        http_response_code(403);
        self::render('modulo-oculto', [
            'activeModule' => $clave,
            'title' => self::MODULES[$clave]['title'],
            'moduloOculto' => self::MODULES[$clave],
        ]);
        exit;
    }

    public static function analytics(Router $router): void
    {
        // Dashboard con datos reales de la BD. Se arma el objeto que el front
        // (analytics-page.js / charts.js) consume como window.AdminAnalyticsMock:
        // { metrics, tickets, payments, charts }.
        $rango = self::rangoAnalytics();
        $analytics = self::construirAnalytics($rango);

        // Analíticas diagnósticas de Nivel 1 (ANALITICAS.md §3): ingeniería de
        // menú, RevPASH y reglas de asociación.
        $analytics['nivel1'] = Analiticas::nivel1($rango['start'], $rango['end']);

        self::render('analytics', [
            'activeModule' => 'analytics',
            'title' => 'Análisis de datos',
            'topbarSection' => 'Análisis',
            'compactTopbar' => true,
            'analytics' => $analytics,
            'rango' => $rango,
            'styles' => [
                '/build/css/admin/analytics.css'
            ],
            'scripts' => [
                '/build/js/vendor/chart.umd.min.js',
                '/build/js/admin/analytics.js'
            ]
        ]);
    }

    /**
     * Resuelve el rango de fechas del dashboard desde $_GET.
     * La lógica vive en Services\Shared\RangoPeriodo porque finanzas e inventario usan
     * exactamente el mismo contrato.
     */
    private static function rangoAnalytics(): array
    {
        return RangoPeriodo::resolver($_GET);
    }

    /** Construye el dataset real del dashboard desde la BD, filtrado por rango. */
    private static function construirAnalytics(array $rango): array
    {
        $money = static fn($n): string => '$' . number_format((float) $n, 0);
        $metrics = [];
        $ticketsTabla = [];
        $pagosTabla = [];
        $charts = [
            'salesByDay' => ['labels' => [], 'values' => []],
            'salesByCategory' => ['labels' => [], 'values' => []],
            'paymentMethods' => ['labels' => ['Efectivo', 'Tarjeta', 'Dividido'], 'values' => [0, 0, 0]],
            'topProducts' => ['labels' => [], 'values' => []],
            'reservationsByDay' => ['labels' => [], 'values' => []],
        ];

        // Límites de fecha (validados en rangoAnalytics; seguros de interpolar).
        $start = $rango['start'];
        $end = $rango['end'];
        // Las ventas se atribuyen al día del COBRO, no al de la apertura: un
        // ticket abierto antes de medianoche y cobrado después caía en el día
        // equivocado. COALESCE cubre los tickets cerrados antes de que
        // existiera hora_cierre.
        $cierre = 'COALESCE(t.hora_cierre, t.hora_apertura)';
        $fTk = "AND {$cierre} >= '{$start} 00:00:00' AND {$cierre} <= '{$end} 23:59:59'";
        $fRes = "fecha >= '{$start}' AND fecha <= '{$end}'";

        try {
            $db = \Model\Ticket::getDB();

            // ── Agregados de tickets cerrados (en el rango) ────────────
            $ventas = 0.0; $numTickets = 0; $comensales = 0;
            $res = $db->query(
                "SELECT COUNT(*) AS n,
                        COALESCE(SUM(t.comensales), 0) AS comensales,
                        COALESCE(SUM(sub.total), 0) AS ventas
                   FROM tickets t
                   LEFT JOIN (SELECT ticket_id, SUM(precio * cantidad) AS total
                                FROM ticket_items WHERE estado <> 'cancelado'
                               GROUP BY ticket_id) sub ON sub.ticket_id = t.id
                  WHERE t.estado = 'cerrado' {$fTk}"
            );
            if ($res && ($r = $res->fetch_assoc())) {
                $numTickets = (int) $r['n'];
                $comensales = (int) $r['comensales'];
                $ventas = (float) $r['ventas'];
            }

            $propTotal = 0.0; $propTickets = 0;
            $res = $db->query(
                "SELECT COALESCE(SUM(propina), 0) AS total,
                        SUM(CASE WHEN propina > 0 THEN 1 ELSE 0 END) AS con
                   FROM tickets t WHERE t.estado = 'cerrado' {$fTk}"
            );
            if ($res && ($r = $res->fetch_assoc())) {
                $propTotal = (float) $r['total'];
                $propTickets = (int) $r['con'];
            }

            $unidades = 0;
            $res = $db->query(
                "SELECT COALESCE(SUM(ti.cantidad), 0) AS u
                   FROM ticket_items ti JOIN tickets t ON t.id = ti.ticket_id
                  WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado' {$fTk}"
            );
            if ($res && ($r = $res->fetch_assoc())) {
                $unidades = (int) $r['u'];
            }

            $numReservas = 0;
            $res = $db->query("SELECT COUNT(*) AS n FROM reservaciones WHERE {$fRes}");
            if ($res && ($r = $res->fetch_assoc())) {
                $numReservas = (int) $r['n'];
            }

            $ticketProm = $numTickets > 0 ? $ventas / $numTickets : 0.0;
            $propProm = $propTickets > 0 ? $propTotal / $propTickets : 0.0;

            // ── Periodo anterior de la misma duración (para la variación) ──
            // Los límites los resuelve RangoPeriodo para que analíticas,
            // finanzas e inventario comparen exactamente el mismo tramo.
            $dias = (int) $rango['dias'];
            $prevEnd = (string) $rango['prevEnd'];
            $prevStart = (string) $rango['prevStart'];
            $ventasPrev = 0.0;
            $res = $db->query(
                "SELECT COALESCE(SUM(sub.total), 0) AS ventas
                   FROM tickets t
                   LEFT JOIN (SELECT ticket_id, SUM(precio * cantidad) AS total
                                FROM ticket_items WHERE estado <> 'cancelado'
                               GROUP BY ticket_id) sub ON sub.ticket_id = t.id
                  WHERE t.estado = 'cerrado'
                        AND {$cierre} >= '{$prevStart} 00:00:00'
                        AND {$cierre} <= '{$prevEnd} 23:59:59'"
            );
            if ($res && ($r = $res->fetch_assoc())) {
                $ventasPrev = (float) $r['ventas'];
            }
            // Sin base de comparación (periodo anterior en cero) no se inventa
            // un "+100%": RangoPeriodo::delta devuelve null y no se pinta.
            $delta = RangoPeriodo::delta($ventas, $ventasPrev);

            $metrics = [
                [
                    'label' => 'Ventas acumuladas',
                    'value' => $money($ventas),
                    'detail' => $numTickets . ' tickets cerrados',
                    'featured' => true,
                    'delta' => $delta,
                    'delta_label' => 'vs. ' . $dias . ' días previos',
                    'prev' => $money($ventasPrev),
                ],
                ['label' => 'Ticket promedio', 'value' => $money($ticketProm), 'detail' => 'Por cuenta cerrada'],
                ['label' => 'Propinas', 'value' => $money($propTotal), 'detail' => $propTickets ? ('prom. ' . $money($propProm)) : 'Sin propinas'],
                ['label' => 'Comensales atendidos', 'value' => number_format($comensales), 'detail' => 'En tickets cerrados'],
                ['label' => 'Platillos vendidos', 'value' => number_format($unidades), 'detail' => 'Unidades', 'priority' => 'secondary'],
                ['label' => 'Reservaciones', 'value' => number_format($numReservas), 'detail' => 'Registradas', 'priority' => 'secondary'],
            ];

            // ── Ventas por día (buckets del rango) ─────────────────────
            $dias = [];
            $cursor = strtotime($start);
            $limite = strtotime($end);
            while ($cursor <= $limite) {
                $dias[date('Y-m-d', $cursor)] = 0.0;
                $cursor = strtotime('+1 day', $cursor);
            }
            $res = $db->query(
                "SELECT DATE({$cierre}) AS d, SUM(ti.precio * ti.cantidad) AS total
                   FROM ticket_items ti JOIN tickets t ON t.id = ti.ticket_id
                  WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado' {$fTk}
                  GROUP BY d"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    if (isset($dias[$r['d']])) {
                        $dias[$r['d']] = (float) $r['total'];
                    }
                }
            }
            foreach ($dias as $d => $v) {
                $charts['salesByDay']['labels'][] = date('d/m', strtotime($d));
                $charts['salesByDay']['values'][] = round($v, 2);
            }

            // Serie del periodo anterior, alineada por índice de día (día 1 con
            // día 1). Alinear por fecha no serviría: son tramos distintos.
            if (!empty($rango['comparar'])) {
                $diasPrev = [];
                $cursor = strtotime($prevStart);
                $limite = strtotime($prevEnd);
                while ($cursor <= $limite) {
                    $diasPrev[date('Y-m-d', $cursor)] = 0.0;
                    $cursor = strtotime('+1 day', $cursor);
                }
                $res = $db->query(
                    "SELECT DATE({$cierre}) AS d, SUM(ti.precio * ti.cantidad) AS total
                       FROM ticket_items ti JOIN tickets t ON t.id = ti.ticket_id
                      WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado'
                            AND {$cierre} >= '{$prevStart} 00:00:00'
                            AND {$cierre} <= '{$prevEnd} 23:59:59'
                      GROUP BY d"
                );
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        if (isset($diasPrev[$r['d']])) {
                            $diasPrev[$r['d']] = (float) $r['total'];
                        }
                    }
                }
                $charts['salesByDay']['compare'] = [
                    'label' => 'Periodo anterior',
                    'values' => array_map(static fn($v): float => round($v, 2), array_values($diasPrev)),
                ];
            }

            // ── Ventas por categoría ───────────────────────────────────
            $res = $db->query(
                "SELECT ti.categoria AS c, SUM(ti.precio * ti.cantidad) AS total
                   FROM ticket_items ti JOIN tickets t ON t.id = ti.ticket_id
                  WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado' {$fTk}
                  GROUP BY ti.categoria ORDER BY total DESC LIMIT 6"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $charts['salesByCategory']['labels'][] = $r['c'];
                    $charts['salesByCategory']['values'][] = round((float) $r['total'], 2);
                }
            }

            // ── Métodos de pago (conteo de tickets) ────────────────────
            $res = $db->query(
                "SELECT t.metodo_pago, COUNT(*) AS n FROM tickets t
                  WHERE t.estado = 'cerrado' {$fTk} GROUP BY t.metodo_pago"
            );
            if ($res) {
                $mapMet = ['efectivo' => 0, 'tarjeta' => 1, 'dividido' => 2];
                while ($r = $res->fetch_assoc()) {
                    // metodo_pago es NULL en tickets cerrados sin cobro (los que
                    // se liberaron o quedaron de arrastre): usarlo como índice
                    // de array dispara un deprecated en PHP 8.4.
                    $metodo = (string) ($r['metodo_pago'] ?? '');
                    if (isset($mapMet[$metodo])) {
                        $charts['paymentMethods']['values'][$mapMet[$metodo]] = (int) $r['n'];
                    }
                }
            }

            // ── Productos más vendidos ─────────────────────────────────
            $res = $db->query(
                "SELECT ti.nombre, SUM(ti.cantidad) AS u
                   FROM ticket_items ti JOIN tickets t ON t.id = ti.ticket_id
                  WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado' {$fTk}
                  GROUP BY ti.nombre ORDER BY u DESC LIMIT 7"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $charts['topProducts']['labels'][] = $r['nombre'];
                    $charts['topProducts']['values'][] = (int) $r['u'];
                }
            }

            // ── Reservaciones por día (buckets del rango) ──────────────
            // Límite propio y no $limite: el bloque del periodo anterior lo
            // reasigna a $prevEnd, y como la comparación va siempre encendida
            // este ciclo no daba una sola vuelta — la gráfica salía vacía.
            $diasR = [];
            $cursorR = strtotime($start);
            $limiteR = strtotime($end);
            while ($cursorR <= $limiteR) {
                $diasR[date('Y-m-d', $cursorR)] = 0;
                $cursorR = strtotime('+1 day', $cursorR);
            }
            $res = $db->query(
                "SELECT fecha AS d, COUNT(*) AS n FROM reservaciones
                  WHERE {$fRes} GROUP BY fecha"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    if (isset($diasR[$r['d']])) {
                        $diasR[$r['d']] = (int) $r['n'];
                    }
                }
            }
            foreach ($diasR as $d => $v) {
                $charts['reservationsByDay']['labels'][] = date('d/m', strtotime($d));
                $charts['reservationsByDay']['values'][] = $v;
            }

            // ── Tabla de actividad reciente (últimos tickets CERRADOS) ─
            $estadoMap = ['cerrado' => 'closed', 'abierto' => 'open', 'cancelado' => 'cancelled'];
            $metodoMap = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'dividido' => 'Dividido'];
            // El {$fTk} faltaba: la tabla mostraba siempre los últimos 12 tickets
            // cerrados, contradiciendo a las métricas de arriba.
            $res = $db->query(
                "SELECT t.id, t.estado, t.metodo_pago, {$cierre} AS fecha_cobro,
                        COALESCE(t.propina, 0) AS propina,
                        m.numero AS mesa_numero, m.nombre AS mesa_nombre,
                        COALESCE(sub.total, 0) AS total
                   FROM tickets t
                   LEFT JOIN ticket_mesas tm ON tm.ticket_id = t.id AND tm.orden = 1
                   LEFT JOIN mesas m ON m.id = tm.mesa_id
                   LEFT JOIN (SELECT ticket_id, SUM(precio * cantidad) AS total
                                FROM ticket_items WHERE estado <> 'cancelado'
                               GROUP BY ticket_id) sub ON sub.ticket_id = t.id
                  WHERE t.estado = 'cerrado' {$fTk}
                  ORDER BY fecha_cobro DESC, t.id DESC LIMIT 12"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $folio = 'T-' . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT);
                    $total = (float) $r['total'];
                    $propina = (float) $r['propina'];
                    // Mismo fallback que el módulo Tickets: nombre si lo tiene,
                    // si no "Mesa N", y un guion si el ticket no traía mesa.
                    $mesa = trim((string) ($r['mesa_nombre'] ?? ''));
                    if ($mesa === '' && $r['mesa_numero'] !== null) {
                        $mesa = 'Mesa ' . (int) $r['mesa_numero'];
                    }

                    $ticketsTabla[] = [
                        'folio' => $folio,
                        'created_at' => $r['fecha_cobro'],
                        'status' => $estadoMap[$r['estado']] ?? $r['estado'],
                        'total' => $total,
                        'mesa' => $mesa !== '' ? $mesa : '—',
                        'propina' => $propina,
                        'propina_pct' => $total > 0 ? round(($propina / $total) * 100, 1) : null,
                    ];
                    $pagosTabla[] = [
                        'folio' => $folio,
                        // Mismo caso: metodo_pago puede venir NULL aunque el
                        // ticket esté cerrado.
                        'metodo' => $r['estado'] === 'cerrado'
                            ? ($metodoMap[(string) ($r['metodo_pago'] ?? '')] ?? '—')
                            : 'Pendiente',
                    ];
                }
            }
        } catch (\Throwable $e) {
            error_log('AdminController::construirAnalytics - ' . $e->getMessage());
        }

        return [
            'metrics' => $metrics,
            'tickets' => $ticketsTabla,
            'payments' => $pagosTabla,
            'charts' => $charts,
        ];
    }

    public static function reservations(Router $router): void
    {
        self::placeholder('reservations');
    }

    public static function feedback(Router $router): void
    {
        $rows = [];
        $stats = ['total' => 0, 'sabor' => null, 'atencion' => null, 'espera' => null, 'global' => null];

        try {
            $result = \Model\Ticket::ejecutarSQL(
                "SELECT calidad_sabor, atencion_mesero, tiempo_espera, experiencia_global, comentario, created_at
                   FROM feedback
                  ORDER BY created_at DESC
                  LIMIT 100"
            );

            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }
            }

            $agg = \Model\Ticket::ejecutarSQL(
                "SELECT COUNT(*) AS total,
                        AVG(calidad_sabor) AS sabor,
                        AVG(atencion_mesero) AS atencion,
                        AVG(tiempo_espera) AS espera,
                        AVG(experiencia_global) AS global_exp
                   FROM feedback"
            );

            if ($agg && ($r = $agg->fetch_assoc())) {
                $stats = [
                    'total' => (int) $r['total'],
                    'sabor' => $r['sabor'] !== null ? round((float) $r['sabor'], 1) : null,
                    'atencion' => $r['atencion'] !== null ? round((float) $r['atencion'], 1) : null,
                    'espera' => $r['espera'] !== null ? round((float) $r['espera'], 1) : null,
                    'global' => $r['global_exp'] !== null ? round((float) $r['global_exp'], 1) : null,
                ];
            }
        } catch (\Throwable $e) {
            // La tabla feedback puede no existir todavía: se muestra el estado vacío.
        }

        // Rendimiento de meseros: atención promedio (del feedback de sus tickets)
        // y % de propina promedio (propina / total de la cuenta). Las dos métricas
        // se calculan en subconsultas separadas para no multiplicar filas al unir
        // feedback (varias reseñas por ticket) con los tickets.
        $meseros = [];
        try {
            $mes = \Model\Ticket::ejecutarSQL(
                "SELECT u.id, u.nombre, u.activo,
                        fb.atencion, fb.n_resenas,
                        tp.tip_pct, tp.n_tickets
                   FROM usuarios u
                   LEFT JOIN (
                        SELECT t.mesero_id, AVG(f.atencion_mesero) AS atencion, COUNT(*) AS n_resenas
                          FROM feedback f
                          JOIN tickets t ON t.id = f.ticket_id
                         WHERE t.mesero_id IS NOT NULL
                         GROUP BY t.mesero_id
                   ) fb ON fb.mesero_id = u.id
                   LEFT JOIN (
                        SELECT t.mesero_id,
                               AVG(t.propina / NULLIF(tot.total, 0)) * 100 AS tip_pct,
                               COUNT(*) AS n_tickets
                          FROM tickets t
                          JOIN (SELECT ticket_id, SUM(precio * cantidad) AS total
                                  FROM ticket_items WHERE estado <> 'cancelado'
                                 GROUP BY ticket_id) tot ON tot.ticket_id = t.id
                         WHERE t.estado = 'cerrado' AND t.mesero_id IS NOT NULL
                         GROUP BY t.mesero_id
                   ) tp ON tp.mesero_id = u.id
                  WHERE u.rol = 'waiter'
                  ORDER BY u.activo DESC, tp.tip_pct DESC, u.nombre ASC"
            );
            if ($mes) {
                while ($row = $mes->fetch_assoc()) {
                    $atencion = $row['atencion'] !== null ? round((float) $row['atencion'], 1) : null;
                    $tipPct   = $row['tip_pct']  !== null ? round((float) $row['tip_pct'], 1)  : null;
                    // Rendimiento combinado 0-100: atención (0-5 -> 0-70) + propina
                    // (0-20% -> 0-30), topado a 100. Solo si hay ambos datos.
                    $rendimiento = null;
                    if ($atencion !== null || $tipPct !== null) {
                        $rendimiento = (int) round(
                            min(70, ($atencion ?? 0) / 5 * 70) +
                            min(30, ($tipPct ?? 0) / 20 * 30)
                        );
                    }
                    $meseros[] = [
                        'nombre'      => $row['nombre'],
                        'activo'      => (int) $row['activo'],
                        'atencion'    => $atencion,
                        'resenas'     => (int) ($row['n_resenas'] ?? 0),
                        'tip_pct'     => $tipPct,
                        'tickets'     => (int) ($row['n_tickets'] ?? 0),
                        'rendimiento' => $rendimiento,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Sin datos de meseros: la sección se muestra vacía.
        }

        self::render('feedback/index', [
            'activeModule' => 'feedback',
            'title' => 'Feedback de clientes',
            'feedbackRows' => $rows,
            'feedbackStats' => $stats,
            'meseros' => $meseros,
            'acciones' => AreasMejora::leer(),
            'accionesActualizadas' => AreasMejora::generadoEn(),
            'n8nConfigurado' => AreasMejora::webhookUrl() !== '',
            'flujoResultado' => $_GET['flujo'] ?? null,
            'styles' => ['/build/css/admin/menu.css'],
            'scripts' => []
        ]);
    }

    /**
     * Dispara el flujo de n8n desde el panel (boton en /admin/feedback).
     * Se invoca por fetch/AJAX y responde JSON. El webhook de n8n responde de
     * inmediato ("Workflow was started"); el flujo continua async y hace POST
     * de vuelta a /api/feedback-n8n con las nuevas areas, que el front detecta
     * mediante polling a feedbackAreas().
     */
    public static function feedbackRefresh(Router $router): void
    {
        header('Content-Type: application/json');

        $webhook = AreasMejora::webhookUrl();
        if ($webhook === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'estado' => 'sin_config',
                'msg' => 'La actualización automática aún no está configurada. Contacta al equipo técnico.']);
            return;
        }

        // El webhook de n8n suele registrarse como GET; se intenta GET y, si el
        // metodo no esta registrado (404/405), se reintenta con POST.
        [$codigo, $error] = self::llamarWebhook($webhook, 'GET');
        if ($codigo === 404 || $codigo === 405) {
            [$codigo, $error] = self::llamarWebhook($webhook, 'POST');
        }

        if ($codigo >= 200 && $codigo < 300) {
            echo json_encode(['ok' => true, 'estado' => 'ok']);
            return;
        }

        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'estado' => 'error',
            'msg' => 'No pudimos conectar con el servicio de análisis. Inténtalo de nuevo en unos minutos.',
        ]);
    }

    /** Ejecuta la peticion al webhook y devuelve [codigoHttp, textoError]. */
    private static function llamarWebhook(string $url, string $metodo): array
    {
        $ch = curl_init($url);
        $opciones = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CUSTOMREQUEST  => $metodo,
        ];
        if ($metodo === 'POST') {
            $opciones[CURLOPT_POSTFIELDS] = json_encode(['origen' => 'admin']);
            $opciones[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }
        curl_setopt_array($ch, $opciones);
        curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);
        // curl_close() es un no-op y esta deprecado desde PHP 8.5; omitirlo
        // evita que el warning contamine el cuerpo JSON de la respuesta.

        return [$codigo, $error];
    }

    /**
     * Devuelve en JSON las areas de mejora actuales y su fecha de generacion.
     * Lo consume el polling del front tras disparar el flujo, para refrescar
     * las tarjetas sin recargar la pagina.
     */
    public static function feedbackAreas(Router $router): void
    {
        header('Content-Type: application/json');
        echo json_encode([
            'generado_en' => AreasMejora::generadoEn(),
            'acciones'    => AreasMejora::leer(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Tickets por página en el histórico. */
    private const TICKETS_POR_PAGINA = 20;

    public static function tickets(Router $router): void
    {
        $rows = [];
        $stats = ['total' => 0, 'abiertos' => 0, 'cerrados' => 0, 'cancelados' => 0, 'ventas' => 0.0];
        $paginaActual = 1;
        $totalPaginas = 1;

        try {
            /*
             * Las métricas van en SU PROPIA consulta, agregada sobre la tabla
             * entera.
             *
             * Antes se calculaban en PHP recorriendo las filas traídas, que eran
             * las 100 más recientes: ya entonces mentían en cuanto había más de
             * cien tickets, y paginando de veinte en veinte pasarían a describir
             * únicamente la página que se está mirando. La franja de arriba dice
             * "cuántos tickets llevamos", no "cuántos hay en pantalla".
             */
            $resumen = \Model\Ticket::ejecutarSQL(
                "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(t.estado = 'abierto'), 0) AS abiertos,
                    COALESCE(SUM(t.estado = 'cerrado'), 0) AS cerrados,
                    COALESCE(SUM(t.estado = 'cancelado'), 0) AS cancelados,
                    COALESCE((
                        SELECT SUM(ti.precio * ti.cantidad)
                          FROM ticket_items ti
                          JOIN tickets tc ON tc.id = ti.ticket_id
                         WHERE tc.estado = 'cerrado' AND ti.estado <> 'cancelado'
                    ), 0) AS ventas
                   FROM tickets t"
            );

            if ($resumen && ($fila = $resumen->fetch_assoc())) {
                $stats = [
                    'total' => (int) $fila['total'],
                    'abiertos' => (int) $fila['abiertos'],
                    'cerrados' => (int) $fila['cerrados'],
                    'cancelados' => (int) $fila['cancelados'],
                    'ventas' => (float) $fila['ventas'],
                ];
            }

            $totalPaginas = max(1, (int) ceil($stats['total'] / self::TICKETS_POR_PAGINA));

            $paginaActual = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$paginaActual || $paginaActual > $totalPaginas) {
                $paginaActual = 1;
            }

            $offset = ($paginaActual - 1) * self::TICKETS_POR_PAGINA;
            $limite = self::TICKETS_POR_PAGINA;

            $result = \Model\Ticket::ejecutarSQL(
                "SELECT t.id, t.nombre, t.comensales, t.estado, t.metodo_pago, t.propina, t.hora_apertura,
                        m.numero AS mesa_numero, m.nombre AS mesa_nombre,
                        COALESCE(SUM(ti.precio * ti.cantidad), 0) AS total,
                        COUNT(ti.id) AS num_items
                   FROM tickets t
                   LEFT JOIN ticket_mesas tm ON tm.ticket_id = t.id AND tm.orden = 1
                   LEFT JOIN mesas m ON m.id = tm.mesa_id
                   LEFT JOIN ticket_items ti ON ti.ticket_id = t.id AND ti.estado <> 'cancelado'
                  GROUP BY t.id
                  ORDER BY t.hora_apertura DESC
                  LIMIT {$limite} OFFSET {$offset}"
            );

            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        } catch (\Throwable $e) {
            // La tabla tickets puede no existir todavía: se muestra el estado vacío.
        }

        self::render('tickets/index', [
            'activeModule' => 'tickets',
            'title' => 'Tickets',
            'ticketRows' => $rows,
            'ticketStats' => $stats,
            'paginaActual' => $paginaActual,
            'totalPaginas' => $totalPaginas,
            'porPagina' => self::TICKETS_POR_PAGINA,
            'styles' => ['/build/css/admin/menu.css'],
            'scripts' => []
        ]);
    }

    public static function printers(Router $router): void
    {
        self::placeholder('printers');
    }

    private static function placeholder(string $module): void
    {
        $moduleData = self::MODULES[$module];

        self::render('dashboard', [
            'activeModule' => $module,
            'title' => $moduleData['title'],
            'placeholderTitle' => $moduleData['title'],
            'styles' => [],
            'scripts' => []
        ]);
    }

    public static function render(string $view, array $data = []): void
    {
        $modules = ModuloVisibilidadService::filtrarVisibles(self::MODULES);
        $panelInicio = ModuloVisibilidadService::rutaInicial(self::MODULES);
        $styles = [];
        $scripts = [];
        foreach ($data as $key => $value) {
            $$key = $value;
        }

        ob_start();
        include_once __DIR__ . "/../views/admin/{$view}.php";
        $content = ob_get_clean();

        include_once __DIR__ . '/../views/admin/layout.php';
    }

    /**
     * Las rutas administrativas pueden reutilizar la misma consulta y devolver
     * solo el fragmento de resultados cuando el cliente lo solicita.
     */
    public static function isPartialRequest(): bool
    {
        return strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
    }

    public static function renderPartial(string $view, array $data = []): void
    {
        foreach ($data as $key => $value) {
            $$key = $value;
        }

        header('Content-Type: text/html; charset=utf-8');
        if (!empty($data['partialUrl'])) {
            header('X-Filter-URL: ' . (string)$data['partialUrl']);
        }
        include __DIR__ . "/../views/admin/{$view}.php";
    }

    public static function filterUrl(string $path, array $params): string
    {
        $params = array_filter($params, static fn($value): bool => (string)$value !== '');
        $query = http_build_query($params);

        return $path . ($query !== '' ? '?' . $query : '');
    }
}
