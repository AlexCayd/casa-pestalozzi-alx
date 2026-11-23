<?php

namespace Services\Inventory;

use Model\ActiveRecord;
use Services\Security\ContextoNegocio;

/**
 * Almacén de consumo de cada artículo de una oferta (oferta_consumos).
 *
 * La venta no busca otro almacén si falta la fila: ConsumoOferta rechaza la
 * comanda. Por eso todo artículo que la receta activa o las variantes pueden
 * descontar necesita origen; completar() lo asigna solo con el almacén
 * predeterminado del área (§20) y una persona sólo elige cuando no hay regla.
 */
final class AlmacenesConsumo
{
    // Receta activa, sus subrecetas explotadas y lo que las variantes agregan o
    // meten por sustitución; quitar solo resta artículos que ya están en la base.
    private const REQUERIDOS = "
        SELECT rc.articulo_id AS id FROM recetas r JOIN receta_componentes rc ON rc.receta_id=r.id AND rc.unidad_id=r.unidad_id
         WHERE r.oferta_id=? AND r.unidad_id=? AND r.activo=1 AND rc.articulo_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM receta_componentes_articulos ca WHERE ca.componente_id=rc.id)
        UNION SELECT si.articulo_id FROM recetas r JOIN receta_componentes rc ON rc.receta_id=r.id AND rc.unidad_id=r.unidad_id
         JOIN subreceta_ingredientes si ON si.subreceta_id=rc.subreceta_id AND si.unidad_id=rc.unidad_id
         WHERE r.oferta_id=? AND r.unidad_id=? AND r.activo=1 AND NOT EXISTS(SELECT 1 FROM receta_componentes_articulos ca WHERE ca.componente_id=rc.id)
        UNION SELECT IF(va.accion='agregar',va.articulo_id,va.articulo_nuevo_id) FROM variante_ajustes va
         WHERE va.oferta_id=? AND va.unidad_id=? AND va.accion<>'quitar' AND va.modalidad_destino='almacenado' AND IF(va.accion='agregar',va.articulo_id,va.articulo_nuevo_id) IS NOT NULL
        UNION SELECT si.articulo_id FROM variante_ajustes va JOIN subreceta_ingredientes si
         ON si.unidad_id=va.unidad_id AND si.subreceta_id=IF(va.accion='agregar',va.subreceta_id,va.subreceta_nueva_id)
         WHERE va.oferta_id=? AND va.unidad_id=? AND va.accion<>'quitar' AND va.modalidad_destino='almacenado'";

    /** Filas del formulario: artículo, almacén asignado vigente y almacenes donde puede salir. */
    public static function paraFormulario(string $ctx, int $ofertaId): array
    {
        ContextoNegocio::exigir('productos', 'ver', $ctx);
        return self::filas(ActiveRecord::getDB(), $ofertaId, ContextoNegocio::unidad($ctx));
    }

    /** Artículos que una venta no podría descontar hoy por falta de almacén. */
    public static function pendientes(string $ctx, int $ofertaId): int
    {
        return count(array_filter(self::paraFormulario($ctx, $ofertaId), static fn(array $f): bool => $f['almacen_id'] === null));
    }

    /**
     * Reemplaza las asignaciones de la oferta. Cada artículo requerido necesita
     * un almacén activo del negocio donde esté dado de alta.
     *
     * @param array<int|string,mixed> $asignacion articulo_id => almacen_id
     */
    public static function guardar(string $ctx, int $ofertaId, array $asignacion, bool $asociar = false): array
    {
        ContextoNegocio::exigir('productos', 'editar', $ctx, true);
        $unidadId = ContextoNegocio::unidad($ctx);
        $db = ActiveRecord::getDB();
        return ContextoNegocio::en($ctx, static fn(): array => ContextoNegocio::transaccion(static function () use ($db, $ctx, $unidadId, $ofertaId, $asignacion, $asociar): array {
            ContextoNegocio::exigir('productos', 'editar', $ctx, true);
            $oferta = $db->prepare('SELECT id FROM ofertas_producto WHERE id=? AND unidad_id=? FOR UPDATE');
            $oferta->execute([$ofertaId, $unidadId]);
            if (!$oferta->get_result()->fetch_row()) throw new InventarioError('OFERTA_DENEGADA', 'La oferta no pertenece al negocio activo.');
            $filas = self::filas($db, $ofertaId, $unidadId, true);
            $elegidos = [];
            $asociaciones = 0;
            $motor = null;
            foreach ($filas as $f) {
                $almacen = filter_var($asignacion[$f['articulo_id']] ?? null, FILTER_VALIDATE_INT);
                // Sin elección y con un único almacén donde ya está el artículo, no hay nada que decidir.
                if ($almacen === false && count($f['opciones']) === 1) $almacen = array_key_first($f['opciones']);
                if (!$almacen) throw new InventarioError('ALMACEN_CONSUMO_REQUERIDO', "Elige de qué almacén sale «{$f['nombre']}».");
                if (!isset($f['opciones'][$almacen])) {
                    // Cualquier almacén activo del negocio es elegible; si el artículo aún no está en él, se asocia en este mismo paso.
                    $destino = null;
                    foreach ($f['almacenes'] as $a) if ($a['id'] === $almacen) $destino = $a;
                    if ($destino === null) throw new InventarioError('ALMACEN_CONSUMO_REQUERIDO', "Elige de qué almacén sale «{$f['nombre']}».");
                    if (!$asociar) throw new InventarioError('ASOCIACION_PENDIENTE', "«{$f['nombre']}» aún no está dado de alta en «{$destino['nombre']}». Confirma que se asocie para continuar.");
                    // El motor exige permiso de edición de Almacenes: quien solo edita el menú no asocia por esta vía.
                    $motor ??= new Almacenes($db, ContextoNegocio::actorId(), ContextoNegocio::nivelAuth());
                    $r = $destino['inactiva']
                        ? $motor->configurarAsociacion($ctx, $almacen, $f['articulo_id'], ['activo' => 1])
                        : $motor->asociarArticulo($ctx, $almacen, $f['articulo_id']);
                    if (($r['ok'] ?? null) === false) throw new InventarioError((string)($r['codigo'] ?? 'ASOCIACION_RECHAZADA'), (string)($r['mensaje'] ?? "No se pudo asociar «{$f['nombre']}» a «{$destino['nombre']}»."));
                    $asociaciones++;
                }
                $elegidos[$f['articulo_id']] = $almacen;
            }
            // Reemplazo completo: también retira artículos que la receta o las variantes ya no usan.
            $db->prepare('DELETE FROM oferta_consumos WHERE oferta_id=? AND unidad_id=?')->execute([$ofertaId, $unidadId]);
            $ins = $db->prepare('INSERT INTO oferta_consumos(oferta_id,articulo_id,unidad_id,almacen_id) VALUES (?,?,?,?)');
            foreach ($elegidos as $articulo => $almacen) $ins->execute([$ofertaId, $articulo, $unidadId, $almacen]);
            return ['asignados' => count($elegidos), 'asociaciones_creadas' => $asociaciones];
        }));
    }

    /**
     * §20: completa sola la salida de cada artículo que la oferta puede descontar y que
     * aún no tiene un almacén de consumo vigente. Primero el almacén predeterminado del
     * área del platillo, asociando el artículo ahí si todavía no lo estaba (mínimo 0, sin
     * saldo); si el área no tiene uno, el único almacén donde el artículo ya está. Nunca
     * pisa una elección vigente ni reactiva una asociación desactivada a propósito: eso
     * sigue siendo decisión de una persona. Quien llama ya autorizó y abrió la transacción.
     *
     * @return array{asignados:int,asociaciones_creadas:int}
     */
    public static function completar(\mysqli $db, int $ofertaId, int $unidadId): array
    {
        $fila = $db->execute_query('SELECT a.id FROM ofertas_producto o JOIN areas_produccion ap ON ap.id=o.area_id AND ap.unidad_id=o.unidad_id
            JOIN almacenes a ON a.id=ap.almacen_consumo_id AND a.unidad_id=o.unidad_id AND a.activo=1 WHERE o.id=? AND o.unidad_id=?', [$ofertaId, $unidadId])->fetch_row();
        $predeterminado = $fila ? (int)$fila[0] : null;
        $asignados = 0;
        $asociaciones = 0;
        foreach (self::filas($db, $ofertaId, $unidadId, true) as $f) {
            if ($f['almacen_id'] !== null) continue;
            $articulo = (int)$f['articulo_id'];
            $almacen = null;
            if ($predeterminado !== null) {
                $aa = $db->execute_query('SELECT activo FROM almacen_articulos WHERE almacen_id=? AND articulo_id=? FOR UPDATE', [$predeterminado, $articulo])->fetch_assoc();
                if ($aa === null) {
                    // Un artículo inactivo en el catálogo no se da de alta en ningún almacén.
                    if ((int)($db->execute_query('SELECT activo FROM ingredientes WHERE id=?', [$articulo])->fetch_row()[0] ?? 0) === 1) {
                        $db->execute_query('INSERT INTO almacen_articulos(almacen_id,articulo_id,unidad_id,minimo) VALUES (?,?,?,0)', [$predeterminado, $articulo, $unidadId]);
                        $asociaciones++;
                        $almacen = $predeterminado;
                    }
                } elseif ((int)$aa['activo'] === 1) {
                    $almacen = $predeterminado;
                }
            }
            if ($almacen === null && count($f['opciones']) === 1) $almacen = (int)array_key_first($f['opciones']);
            if ($almacen === null) continue;
            $db->execute_query('INSERT INTO oferta_consumos(oferta_id,articulo_id,unidad_id,almacen_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE almacen_id=VALUES(almacen_id)', [$ofertaId, $articulo, $unidadId, $almacen]);
            $asignados++;
        }
        return ['asignados' => $asignados, 'asociaciones_creadas' => $asociaciones];
    }

    /**
     * Áreas de producción del negocio con su almacén de consumo predeterminado y los
     * almacenes activos elegibles. Global no tiene áreas: devuelve listas vacías.
     *
     * @return array{areas:list<array>,almacenes:list<array>}
     */
    public static function porArea(string $ctx): array
    {
        ContextoNegocio::exigir('inventario', 'ver', $ctx, true);
        if ($ctx === 'global') return ['areas' => [], 'almacenes' => []];
        $db = ActiveRecord::getDB();
        $u = ContextoNegocio::unidad($ctx);
        return [
            'areas' => array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'nombre' => $r['nombre'], 'almacen_id' => $r['almacen_consumo_id'] === null ? null : (int)$r['almacen_consumo_id']],
                $db->execute_query('SELECT id,nombre,almacen_consumo_id FROM areas_produccion WHERE unidad_id=? ORDER BY orden,id', [$u])->fetch_all(MYSQLI_ASSOC)),
            'almacenes' => array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'nombre' => $r['nombre']],
                $db->execute_query('SELECT id,nombre FROM almacenes WHERE unidad_id=? AND activo=1 ORDER BY nombre,id', [$u])->fetch_all(MYSQLI_ASSOC)),
        ];
    }

    /**
     * Fija el almacén predeterminado de cada área (vacío lo retira) y completa en la misma
     * transacción los orígenes pendientes de sus ofertas. Requiere editar Almacenes.
     *
     * @param array<int|string,mixed> $mapa area_id => almacen_id|''
     */
    public static function fijarPorArea(string $ctx, array $mapa): array
    {
        ContextoNegocio::exigir('inventario', 'editar', $ctx, true);
        if ($ctx === 'global') throw new InventarioError('AMBITO_DENEGADO', 'Global no tiene áreas de producción.');
        $db = ActiveRecord::getDB();
        return ContextoNegocio::en($ctx, static fn(): array => ContextoNegocio::transaccion(static function () use ($db, $ctx, $mapa): array {
            ContextoNegocio::exigir('inventario', 'editar', $ctx, true);
            $u = ContextoNegocio::unidad($ctx);
            $total = ['areas' => 0, 'ofertas' => 0, 'asignados' => 0, 'asociaciones_creadas' => 0];
            foreach ($mapa as $areaId => $almacenId) {
                $area = filter_var($areaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$area || (!is_string($almacenId) && !is_int($almacenId))) throw new InventarioError('DATOS_INVALIDOS', 'Revisa los almacenes elegidos para cada área.');
                // Un ID ajeno se rechaza igual que uno inexistente.
                $fila = $db->execute_query('SELECT almacen_consumo_id FROM areas_produccion WHERE id=? AND unidad_id=? FOR UPDATE', [$area, $u])->fetch_assoc();
                if (!$fila) throw new InventarioError('RECURSO_NO_ENCONTRADO', 'No se encontró el área autorizada.');
                $almacen = null;
                if ((string)$almacenId !== '') {
                    $almacen = filter_var($almacenId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if (!$almacen || !$db->execute_query('SELECT 1 FROM almacenes WHERE id=? AND unidad_id=? AND activo=1 FOR UPDATE', [$almacen, $u])->fetch_row())
                        throw new InventarioError('RECURSO_NO_ENCONTRADO', 'Elige un almacén activo de este negocio.');
                }
                if (($fila['almacen_consumo_id'] === null ? null : (int)$fila['almacen_consumo_id']) === $almacen) continue;
                $db->execute_query('UPDATE areas_produccion SET almacen_consumo_id=? WHERE id=? AND unidad_id=?', [$almacen, $area, $u]);
                $total['areas']++;
                if ($almacen === null) continue;
                $r = self::completarArea($db, $u, $area);
                foreach (['ofertas', 'asignados', 'asociaciones_creadas'] as $k) $total[$k] += $r[$k];
            }
            return ['ok' => true] + $total;
        }));
    }

    /** Completa las ofertas de un área tras fijar o cambiar su almacén predeterminado. */
    public static function completarArea(\mysqli $db, int $unidadId, int $areaId): array
    {
        $total = ['ofertas' => 0, 'asignados' => 0, 'asociaciones_creadas' => 0];
        foreach ($db->execute_query('SELECT id FROM ofertas_producto WHERE unidad_id=? AND area_id=? ORDER BY id FOR UPDATE', [$unidadId, $areaId])->fetch_all(MYSQLI_ASSOC) as $o) {
            $r = self::completar($db, (int)$o['id'], $unidadId);
            if ($r['asignados'] > 0) $total['ofertas']++;
            $total['asignados'] += $r['asignados'];
            $total['asociaciones_creadas'] += $r['asociaciones_creadas'];
        }
        return $total;
    }

    private static function filas(\mysqli $db, int $ofertaId, int $unidadId, bool $bloquear = false): array
    {
        $req = $db->prepare(self::REQUERIDOS);
        $req->execute(array_merge(...array_fill(0, 4, [$ofertaId, $unidadId])));
        $ids = array_map('intval', array_column($req->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
        $ids=array_values(array_unique(array_merge($ids,self::requeridosDesglose($ofertaId,$unidadId))));
        if ($ids === []) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $lock = $bloquear ? ' FOR SHARE' : '';
        $stmt = $db->prepare("SELECT aa.articulo_id,a.id,a.nombre FROM almacen_articulos aa JOIN almacenes a ON a.id=aa.almacen_id AND a.unidad_id=aa.unidad_id
            WHERE aa.unidad_id=? AND aa.activo=1 AND a.activo=1 AND aa.articulo_id IN ({$in}) ORDER BY a.nombre{$lock}");
        $stmt->execute(array_merge([$unidadId], $ids));
        $opciones = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $opciones[(int)$r['articulo_id']][(int)$r['id']] = $r['nombre'];
        // Todos los almacenes activos del negocio, con o sin el artículo: elegir uno donde aún no está lo asocia al guardar.
        $stmt = $db->prepare('SELECT id,nombre FROM almacenes WHERE unidad_id=? AND activo=1 ORDER BY nombre');
        $stmt->execute([$unidadId]);
        $todos = array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'nombre' => $r['nombre']], $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        $stmt = $db->prepare("SELECT articulo_id,almacen_id FROM almacen_articulos WHERE unidad_id=? AND activo=0 AND articulo_id IN ({$in})");
        $stmt->execute(array_merge([$unidadId], $ids));
        $inactivas = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $inactivas[(int)$r['articulo_id']][(int)$r['almacen_id']] = true;
        $stmt = $db->prepare("SELECT i.id,i.nombre,i.unidad,oc.almacen_id FROM ingredientes i
            LEFT JOIN oferta_consumos oc ON oc.articulo_id=i.id AND oc.oferta_id=? AND oc.unidad_id=? WHERE i.id IN ({$in}) ORDER BY i.nombre");
        $stmt->execute(array_merge([$ofertaId, $unidadId], $ids));
        $filas = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $id = (int)$r['id'];
            $actual = $r['almacen_id'] === null ? null : (int)$r['almacen_id'];
            // Una asignación a un almacén o asociación ya inactivos cuenta como pendiente.
            $propias = $opciones[$id] ?? [];
            $vigente = isset($propias[$actual]) ? $actual : null;
            $filas[] = ['articulo_id' => $id, 'nombre' => $r['nombre'], 'unidad' => $r['unidad'], 'opciones' => $propias,
                'almacen_id' => $vigente,
                // Con un solo almacén donde ya está el artículo y nada asignado, la pantalla lo propone y el guardado lo aplica.
                'sugerido' => $vigente === null && count($propias) === 1 ? array_key_first($propias) : null,
                'almacenes' => array_map(static fn(array $a): array => $a + ['asociado' => isset($propias[$a['id']]), 'inactiva' => isset($inactivas[$id][$a['id']])], $todos)];
        }
        return $filas;
    }

    /**
     * Artículos hoja que descuenta una elaboración desglosada: los de las preparaciones
     * fijadas en la receta activa y los que una variante mete con su elaboración. Sin
     * esto el origen sólo se pediría para la preparación, que no se descuenta.
     */
    private static function requeridosDesglose(int $oferta, int $u): array
    {
        $ids = [];
        $anidadas = Articulos::sql('SELECT ca.articulo_id,ca.version_receta_id,rc.cantidad,i.unidad FROM recetas r JOIN receta_componentes rc ON rc.receta_id=r.id AND rc.unidad_id=r.unidad_id JOIN receta_componentes_articulos ca ON ca.componente_id=rc.id JOIN ingredientes i ON i.id=ca.articulo_id WHERE r.oferta_id=? AND r.unidad_id=? AND r.activo=1', [$oferta, $u])->get_result()->fetch_all(MYSQLI_ASSOC);
        $entradas = Articulos::sql("SELECT ar.articulo_id,va.receta_destino_id version_receta_id,IF(va.accion='agregar',va.cantidad,va.nueva_cantidad) cantidad,i.unidad FROM variante_ajustes va JOIN producto_variantes pv ON pv.id=va.variante_id AND pv.oferta_id=va.oferta_id AND pv.unidad_id=va.unidad_id JOIN articulo_recetas ar ON ar.id=va.receta_destino_id JOIN ingredientes i ON i.id=ar.articulo_id WHERE va.oferta_id=? AND va.unidad_id=? AND pv.activo=1 AND va.accion<>'quitar' AND va.modalidad_destino='desglosar'", [$oferta, $u])->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach (array_merge($anidadas, $entradas) as $c) {
            $plan = ResolucionArticulos::resolver([$c + ['modalidad' => 'desglosar']], $u, static fn($id) => Articulos::cargarArticulo($id, $u), static fn($id) => Articulos::cargarReceta($id, $u), [], false);
            $ids = array_merge($ids, array_map('intval', array_column($plan['lineas'], 'articulo_id')));
        }
        return array_values(array_unique($ids));
    }
}
