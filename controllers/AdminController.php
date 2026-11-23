<?php
/**
 * Controlador principal del panel de administración.
 * Define los módulos, vistas y recursos exclusivos del área admin.
 */

namespace Controllers;

use Classes\Auth;
use MVC\Router;
use Services\Analytics\Analiticas;
use Services\Analytics\AreasMejora;
use Services\Shared\RangoPeriodo;

class AdminController
{
    public const MODULES = [
        'analytics' => [
            'title' => 'Análisis de datos',
            'path' => '/admin/analytics'
        ],
        // Junto a Análisis porque es la otra manera de preguntarle a los datos,
        // y arriba para que se vea sin desplazar el menú.
        'ia' => [
            'title' => 'Asistente IA',
            'path' => '/admin/ia'
        ],
        'menu' => [
            'title' => 'Menú',
            'path' => '/admin/menu'
        ],
        // La clave se conserva ('productos') porque _sidebar.php ya mapea ese
        // icono; lo que cambió es el módulo: los datos del platillo se editan
        // en Gestión de menú y aquí solo queda la composición de recetas.
        'productos' => [
            'title' => 'Artículos y preparaciones',
            'path' => '/admin/recetas/articulos'
        ],
        'inventario' => [
            'title' => 'Almacenes',
            'path' => '/admin/almacenes'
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
            'path' => '/admin/reservaciones'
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
        'roles' => [
            'title' => 'Roles y permisos',
            'path' => '/admin/roles'
        ],
    ];

    public static function index(Router $router): void
    {
        if (Auth::multinegocio()) {
            if (!in_array('restaurante', Auth::contextos(), true)) {
                header('Location: ' . Auth::destinoPorRol(), true, 302);
                exit;
            }
            AdminContextosController::inicioSeguro();
            return;
        }
        if (!in_array('restaurante', Auth::contextos(), true)) {
            header('Location: ' . Auth::destinoPorRol(), true, 302);
            exit;
        }
        // El inicio administrativo conserva la frontera frente al acceso operativo.
        $rol = Auth::rolActual();
        if (\Services\Security\Permisos::acceso($rol['sistema'], $rol['permisos']) !== 'contrasena') {
            header('Location: ' . Auth::destinoPorRol(), true, 302);
            exit;
        }
        $inicio = \Services\Security\InicioAdministrativo::restaurante(static fn(string $mod):bool => Auth::puede($mod));
        self::render('contextos/inicio', $inicio + ['nombreInicio'=>'Restaurante','activeModule'=>'inicio','title'=>'Inicio','topbarSection'=>'Inicio']);
    }

    public static function analytics(Router $router): void
    {
        // Dashboard con datos reales de la BD. Se arma el objeto que el front
        // (analytics-page.js / charts.js) consume como window.AdminAnalyticsMock:
        // { metrics, tickets, payments, charts }.
        $rango = self::rangoAnalytics();
        $ctx = \Services\Security\ContextoNegocio::nuevo() ? \Services\Security\ContextoNegocio::slug() : 'restaurante';
        // Global no vende: su análisis es el comparativo de los dos negocios.
        if ($ctx === 'global') {
            self::analyticsGlobal($rango);
            return;
        }
        $analytics = self::construirAnalytics($rango);

        // Analíticas diagnósticas de Nivel 1 (docs/modulos/analiticas.md §3): ingeniería de
        // menú, RevPASH (en Panadería, el mapa de calor de venta) y reglas de
        // asociación.
        $analytics['nivel1'] = Analiticas::nivel1($rango['start'], $rango['end']);
        $base = $ctx === 'restaurante' ? '/admin' : '/admin/' . $ctx;
        $informeHref = null;
        $informeAviso = null;
        if ($ctx === 'restaurante' && \Services\Security\ContextoNegocio::nuevo()) {
            try {
                $periodoInforme = RangoPeriodo::resolverInforme(['desde' => $rango['start'], 'hasta' => $rango['end']]);
                $informeHref = '/admin/analytics/informe.pdf?' . http_build_query([
                    'desde' => $periodoInforme['start'], 'hasta' => $periodoInforme['end'],
                ], '', '&', PHP_QUERY_RFC3986);
            } catch (\InvalidArgumentException $e) {
                $informeAviso = 'Seleccione un periodo válido de hasta 366 días para generar el informe.';
            }
        }

        self::render('analytics', [
            'activeModule' => 'analytics',
            'title' => 'Análisis de datos',
            'topbarSection' => 'Análisis',
            'compactTopbar' => true,
            // Lo que la vista dice distinto por negocio: Panadería vende en
            // caja (sin propinas, comensales, mesas ni reservaciones) y su
            // tabla de horas se pide a su propia API.
            'anAmbito' => $ctx,
            'anApiVentaPorHora' => $base . '/api/analytics/venta-por-hora',
            'analytics' => $analytics,
            'rango' => $rango,
            'informeHref' => $informeHref,
            'informeAviso' => $informeAviso,
            'styles' => [
                '/build/css/admin/analytics.css'
            ],
            'scripts' => [
                '/build/js/vendor/chart.umd.min.js',
                '/build/js/admin/analytics.js'
            ]
        ]);
    }

    /** Informe de análisis del Restaurante; el contexto se autoriza en servidor. */
    public static function analyticsInforme(Router $router): void
    {
        try {
            if (!Auth::check() || \Services\Security\ContextoNegocio::nivelAuth() !== 'contrasena') {
                http_response_code(403);
                echo 'No tienes permiso para generar este informe.';
                return;
            }
            \Services\Security\ContextoNegocio::exigir('analytics', 'ver', 'restaurante');
            foreach (['unidad_id', 'negocio', 'slug'] as $parametro) {
                if (array_key_exists($parametro, $_GET)) throw new \InvalidArgumentException('Parámetro no admitido.');
            }
            $rango = RangoPeriodo::resolverInforme($_GET);
            $unidad = \Services\Security\ContextoNegocio::vendedora('restaurante');
            $ahora = date('Y-m-d H:i:s');
            $db = \Services\Security\ContextoNegocio::db();
            $documento = \Services\Shared\LecturaConsistente::ejecutar($db, static fn ($db) => \Services\Analytics\AnalisisNegocio::informe($db, $unidad, $rango, $ahora));
            $archivo = 'informe-analytics-restaurante-' . $rango['start'] . '_' . $rango['end'] . '.pdf';
            Auth::liberarSesion();
            \Services\Shared\GeneradorPdf::emitir($documento, $archivo);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo 'Seleccione un periodo válido de hasta 366 días.';
        } catch (\Services\Inventory\InventarioError $e) {
            if (in_array($e->codigo, ['NO_AUTORIZADO', 'NIVEL_AUTH_REQUERIDO', 'AMBITO_DENEGADO', 'PERMISO_DENEGADO'], true)) {
                http_response_code(403);
                echo 'No tienes permiso para generar este informe.';
            } else {
                http_response_code(500);
                error_log('No se pudo generar el informe de análisis.');
                echo 'No se pudo generar el informe de análisis.';
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            error_log('No se pudo generar el informe de análisis.');
            echo 'No se pudo generar el informe de análisis.';
        }
    }

    /**
     * GET /admin/api/analytics/venta-por-hora?desde=&hasta=
     * La tabla de §3.5 cuando el usuario cambia sus fechas; la primera carga
     * ya viene en el JSON de la página con el periodo del selector.
     */
    public static function ventaPorHora(Router $router): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // Mismo contrato y validación que el selector de periodo.
        $rango = RangoPeriodo::resolver($_GET);
        echo json_encode([
            'ok' => true,
            'desde' => $rango['start'],
            'hasta' => $rango['end'],
            'porHora' => Analiticas::ventasPorHora($rango['start'], $rango['end']),
        ], JSON_UNESCAPED_UNICODE);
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

    /**
     * Análisis de datos de Global: los dos negocios comparados y los productos
     * de la casa (AnalisisConsolidado). Sólo lectura.
     */
    private static function analyticsGlobal(array $rango): void
    {
        $consolidado = null;
        $error = '';
        try {
            $consolidado = \Services\Analytics\AnalisisConsolidado::armar($rango);
        } catch (\Services\Inventory\InventarioError $e) {
            if (in_array($e->codigo, ['PERMISO_DENEGADO', 'AMBITO_DENEGADO'], true)) http_response_code(403);
            $error = 'No tienes permiso para ver el análisis de la organización.';
        } catch (\Throwable $e) {
            error_log('AdminController::analyticsGlobal - ' . $e->getMessage());
            $error = 'No se pudo cargar el análisis de la organización.';
        }
        // Al análisis de un negocio sólo se ofrece ir si la persona puede
        // abrirlo: leer el comparativo no concede el de cada negocio.
        $enlaces = [];
        foreach (\Services\Analytics\AnalisisNegocio::NEGOCIOS as $slug) {
            if (Auth::puede('analytics', 'ver', $slug)) {
                $enlaces[$slug] = ($slug === 'restaurante' ? '/admin' : '/admin/' . $slug) . '/analytics?'
                    . http_build_query(array_intersect_key($_GET, array_flip(['rango', 'desde', 'hasta'])));
            }
        }

        self::render('analytics-global', [
            'activeModule' => 'analytics',
            'title' => 'Análisis de datos',
            'topbarSection' => 'Análisis',
            'compactTopbar' => true,
            'rango' => $rango,
            'consolidado' => $consolidado,
            'errorConsolidado' => $error,
            'enlacesNegocio' => $enlaces,
            'styles' => ['/build/css/admin/analytics.css'],
            'scripts' => ['/build/js/vendor/chart.umd.min.js', '/build/js/admin/analytics.js'],
        ]);
    }

    /** Construye el dataset real del dashboard desde la BD, filtrado por rango. */
    private static function construirAnalytics(array $rango): array
    {
        // Restaurante y Panadería: el tablero sale de AnalisisNegocio, acotado
        // por la unidad del negocio de la ruta. Lo de abajo es el camino del
        // esquema anterior a la multiunidad.
        if (\Services\Security\ContextoNegocio::nuevo()) {
            $ctx = \Services\Security\ContextoNegocio::slug();
            \Services\Security\ContextoNegocio::exigir('analytics', 'ver', $ctx);
            $vacio = ['metrics' => [], 'tickets' => [], 'payments' => [], 'charts' => [
                'salesByDay' => ['labels' => [], 'values' => []], 'salesByCategory' => ['labels' => [], 'values' => []],
                'paymentMethods' => ['labels' => ['Efectivo', 'Tarjeta', 'Dividido'], 'values' => [0, 0, 0]],
                'topProducts' => ['labels' => [], 'values' => []], 'reservationsByDay' => ['labels' => [], 'values' => []]]];
            try {
                return \Services\Analytics\AnalisisNegocio::descriptivo(\Services\Security\ContextoNegocio::db(), $ctx, \Services\Security\ContextoNegocio::unidad($ctx), $rango);
            } catch (\Throwable $e) {
                error_log('AdminController::construirAnalytics - ' . $e->getMessage());
                return $vacio;
            }
        }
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
        $fTk .= \Model\Ticket::filtroUnidad('t');
        $fRes .= \Model\Reservacion::filtroUnidad();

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
                                FROM ticket_items WHERE estado <> 'cancelado'" . \Model\TicketItem::filtroUnidad() . "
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
                                FROM ticket_items WHERE estado <> 'cancelado'" . \Model\TicketItem::filtroUnidad() . "
                               GROUP BY ticket_id) sub ON sub.ticket_id = t.id
                  WHERE t.estado = 'cerrado'" . \Model\Ticket::filtroUnidad('t') . "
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
                      WHERE t.estado = 'cerrado' AND ti.estado <> 'cancelado'" . \Model\Ticket::filtroUnidad('t') . "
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
            $diasR = [];
            $cursorR = strtotime($start);
            while ($cursorR <= $limite) {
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
                                FROM ticket_items WHERE estado <> 'cancelado'" . \Model\TicketItem::filtroUnidad() . "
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
                   FROM feedback WHERE 1=1" . \Model\Ticket::filtroUnidad() . "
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
                   FROM feedback WHERE 1=1" . \Model\Ticket::filtroUnidad()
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
            $filtroMesero=\Services\Security\ContextoNegocio::nuevo()
                ? "EXISTS (SELECT 1 FROM usuario_unidades mu JOIN usuario_unidad_permisos pu ON pu.usuario_id=mu.usuario_id AND pu.unidad_id=mu.unidad_id WHERE mu.usuario_id=u.id AND mu.activo=1 AND mu.unidad_id=" . \Model\Ticket::unidadRestaurante() . " AND pu.modulo='pdv' AND pu.nivel='operar')"
                : "u.rol = 'waiter'";
            $mes = \Model\Ticket::ejecutarSQL(
                "SELECT u.id, u.nombre, u.activo,
                        fb.atencion, fb.n_resenas,
                        tp.tip_pct, tp.n_tickets
                   FROM usuarios u
                   LEFT JOIN (
                        SELECT t.mesero_id, AVG(f.atencion_mesero) AS atencion, COUNT(*) AS n_resenas
                          FROM feedback f
                          JOIN tickets t ON t.id = f.ticket_id
                         WHERE t.mesero_id IS NOT NULL" . \Model\Ticket::filtroUnidad('t') . "
                         GROUP BY t.mesero_id
                   ) fb ON fb.mesero_id = u.id
                   LEFT JOIN (
                        SELECT t.mesero_id,
                               AVG(t.propina / NULLIF(tot.total, 0)) * 100 AS tip_pct,
                               COUNT(*) AS n_tickets
                          FROM tickets t
                          JOIN (SELECT ticket_id, SUM(precio * cantidad) AS total
                                  FROM ticket_items WHERE estado <> 'cancelado'" . \Model\TicketItem::filtroUnidad() . "
                                 GROUP BY ticket_id) tot ON tot.ticket_id = t.id
                         WHERE t.estado = 'cerrado' AND t.mesero_id IS NOT NULL" . \Model\Ticket::filtroUnidad('t') . "
                         GROUP BY t.mesero_id
                   ) tp ON tp.mesero_id = u.id
                  WHERE {$filtroMesero}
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
     * de vuelta a /api/integraciones/n8n/feedback/areas-mejora con las nuevas areas, que el front detecta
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

    /**
     * Histórico de tickets: franja de cuatro filtros con sus cifras y la lista
     * paginada de 20 en 20. Los datos los arma Services\Pos\HistorialTickets;
     * aquí sólo se resuelven periodo, estado y página.
     *
     * Con X-Requested-With responde SÓLO el bloque de la lista: las tarjetas
     * son filtros, y tickets.js cambia de estado sin recargar la página (las
     * cifras no dependen del estado elegido, así que no hay que repintarlas).
     */
    public static function tickets(Router $router): void
    {
        $rango = RangoPeriodo::resolver($_GET, 30);
        $estado = \Services\Pos\HistorialTickets::estado($_GET['estado'] ?? '');
        $resumen = null;
        $filas = [];
        $total = 0;
        $paginaActual = 1;
        $totalPaginas = 1;

        try {
            $resumen = \Services\Pos\HistorialTickets::resumen($rango);
            $total = \Services\Pos\HistorialTickets::totalFiltrado($resumen, $estado);
            $totalPaginas = max(1, (int) ceil($total / \Services\Pos\HistorialTickets::POR_PAGINA));

            $paginaActual = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$paginaActual || $paginaActual > $totalPaginas) {
                $paginaActual = 1;
            }

            $filas = \Services\Pos\HistorialTickets::pagina($rango, $estado, $paginaActual);
        } catch (\Throwable $e) {
            // La tabla tickets puede no existir todavía: se muestra el estado vacío.
            error_log('AdminController::tickets - ' . $e->getMessage());
        }

        $informeHref = null;
        $informeAviso = null;
        if (\Services\Security\ContextoNegocio::nuevo()) {
            try {
                $periodoInforme = RangoPeriodo::resolverInforme(['desde' => $rango['start'], 'hasta' => $rango['end']]);
                $informeHref = '/admin/tickets/informe.pdf?' . http_build_query([
                    'desde' => $periodoInforme['start'], 'hasta' => $periodoInforme['end'],
                ], '', '&', PHP_QUERY_RFC3986);
            } catch (\InvalidArgumentException $e) {
                $informeAviso = 'Seleccione un periodo válido de hasta 366 días para generar el informe.';
            }
        }

        $datos = [
            'rango' => $rango,
            'estado' => $estado,
            'resumen' => $resumen,
            'ticketRows' => $filas,
            'totalFiltrado' => $total,
            'paginaActual' => $paginaActual,
            'totalPaginas' => $totalPaginas,
            'porPagina' => \Services\Pos\HistorialTickets::POR_PAGINA,
            'informeHref' => $informeHref,
            'informeAviso' => $informeAviso,
        ];

        if (self::isPartialRequest()) {
            self::renderPartial('tickets/_lista', $datos);
            return;
        }

        self::render('tickets/index', $datos + [
            'activeModule' => 'tickets',
            'title' => 'Tickets',
            // Ya no carga menu.css: la vista dejó de tomar prestada la
            // estructura de Menú y tiene hoja propia.
            'styles' => ['/build/css/admin/tickets.css'],
            'scripts' => ['/build/js/admin/tickets.js'],
        ]);
    }

    /** Informe de tickets del Restaurante; el contexto se autoriza en servidor. */
    public static function ticketsInforme(Router $router): void
    {
        try {
            if (!Auth::check() || \Services\Security\ContextoNegocio::nivelAuth() !== 'contrasena') {
                http_response_code(403);
                echo 'No tienes permiso para generar este informe.';
                return;
            }
            \Services\Security\ContextoNegocio::exigir('tickets', 'ver', 'restaurante');
            foreach (['unidad_id', 'negocio', 'slug'] as $parametro) {
                if (array_key_exists($parametro, $_GET)) throw new \InvalidArgumentException('Parámetro no admitido.');
            }
            $rango = RangoPeriodo::resolverInforme($_GET);
            $unidad = \Services\Security\ContextoNegocio::vendedora('restaurante');
            $ahora = date('Y-m-d H:i:s');
            $db = \Services\Security\ContextoNegocio::db();
            $documento = \Services\Shared\LecturaConsistente::ejecutar($db, static fn ($db) => \Services\Pos\HistorialTickets::informe($db, $unidad, $rango, $ahora));
            $archivo = 'informe-tickets-restaurante-' . $rango['start'] . '_' . $rango['end'] . '.pdf';
            Auth::liberarSesion();
            \Services\Shared\GeneradorPdf::emitir($documento, $archivo);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo 'Seleccione un periodo válido de hasta 366 días.';
        } catch (\Services\Inventory\InventarioError $e) {
            if (in_array($e->codigo, ['NO_AUTORIZADO', 'NIVEL_AUTH_REQUERIDO', 'AMBITO_DENEGADO', 'PERMISO_DENEGADO'], true)) {
                http_response_code(403);
                echo 'No tienes permiso para generar este informe.';
            } else {
                http_response_code(500);
                error_log('No se pudo generar el informe de tickets.');
                echo 'No se pudo generar el informe de tickets.';
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            error_log('No se pudo generar el informe de tickets.');
            echo 'No se pudo generar el informe de tickets.';
        }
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
        // El menú sólo enseña lo que el rol puede abrir: un enlace que lleva
        // a un rebote no es navegación.
        $modules = array_filter(
            self::MODULES,
            static fn (string $clave): bool => Auth::puede($clave),
            ARRAY_FILTER_USE_KEY
        );
        $styles = [];
        $scripts = [];

        // El aviso de «sólo consulta» que dejó la guardia al rechazar un
        // guardado. Lo pinta el layout con AppNotice y no las alertas de la
        // vista: puede caer en cualquier módulo, y no todos cargan los
        // estilos del parcial de alertas.
        $avisoPermiso = Auth::consumirAvisoPermiso();

        foreach ($data as $key => $value) {
            $$key = $value;
        }

        $contextoActivo = \Services\Security\Contextos::deRuta($_SERVER['PATH_INFO'] ?? '/admin');
        $contextosDisponibles = Auth::contextos();
        $modoMultinegocio = Auth::multinegocio();
        $modules = AdminContextosController::navegacion($contextoActivo, $modules);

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
