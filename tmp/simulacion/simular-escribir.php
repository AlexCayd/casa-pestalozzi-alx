<?php
/** Parte de escritura de simular.php. Se incluye desde ahí con todo el estado en memoria. */
declare(strict_types=1);

/** Inserta por lotes. @param list<list<mixed>> $filas */
function lote(mysqli $db, string $tabla, array $cols, array $filas, int $tam = 800): void {
    for ($i = 0; $i < count($filas); $i += $tam) {
        $vals = [];
        foreach (array_slice($filas, $i, $tam) as $f) {
            $vals[] = '(' . implode(',', array_map(function ($v) use ($db) {
                if ($v instanceof DateTimeInterface) return "'" . $v->format('Y-m-d H:i:s') . "'";
                return q($db, $v);
            }, $f)) . ')';
        }
        $db->query("INSERT INTO {$tabla} (" . implode(',', $cols) . ") VALUES " . implode(',', $vals));
    }
}

$MAPA_PROV = ['Lácteos La Vaquita' => 'Lacteos La Vaquita'];
$PROV_NUEVOS = [
 'Pescados y Mariscos La Nueva Viga' => ['Alfredo Cano', '5557412290', 'pedidos@lanuevaviga.mx', 'Entrega martes y viernes antes de las 7:00. Pescado entero o fileteado.', [2, 5]],
 'Carnes Finas San Bernardino' => ['Mónica Treviño', '5553309812', 'ventas@carnessanbernardino.mx', 'Cortes al vacío. Entrega lunes y jueves.', [1, 4]],
 'Frutas y Legumbres Central de Abasto' => ['Gerardo Peña', '5562118843', null, 'Bodega I-34. Entrega lunes, miércoles y viernes.', [1, 3, 5]],
 'Panificadora Artesanal Coyoacán' => ['Inés Valdés', '5541207766', 'pedidos@panificadoracoyoacan.mx', 'Pan del día. Entrega diaria a las 7:30.', [0, 1, 2, 3, 4, 5, 6]],
 'Distribuidora de Vinos del Valle' => ['Rafael Ocampo', '5550986611', 'contacto@vinosdelvalle.mx', 'Pedido mínimo 6 botellas. Entrega miércoles.', [3]],
 'Grupo Distribuidor de Bebidas' => ['Karla Méndez', '5558870034', 'cdmx@gdbebidas.mx', 'Cerveza, refrescos y aguas. Entrega lunes y jueves.', [1, 4]],
];
$DIAS_PROV_EXIST = ['Cafetalera del Sur' => [2, 5], 'Lacteos La Vaquita' => [1, 2, 3, 4, 5, 6], 'Abarrotes El Puente' => [1, 4]];
// Proveedor de los ingredientes que ya existían.
$PROV_EXIST = [
 'Café molido'=>'Cafetalera del Sur','Leche'=>'Lacteos La Vaquita','Crema'=>'Lacteos La Vaquita','Queso gouda'=>'Lacteos La Vaquita','Queso parmesano'=>'Lacteos La Vaquita','Queso mozzarella'=>'Lacteos La Vaquita',
 'Pollo deshebrado'=>'Carnes Finas San Bernardino','Rib eye'=>'Carnes Finas San Bernardino','Carne molida de res'=>'Carnes Finas San Bernardino','Filete de res'=>'Carnes Finas San Bernardino',
 'Salmón ahumado'=>'Pescados y Mariscos La Nueva Viga','Salmón fresco'=>'Pescados y Mariscos La Nueva Viga','Calamar'=>'Pescados y Mariscos La Nueva Viga',
 'Fruta de temporada'=>'Frutas y Legumbres Central de Abasto','Papa'=>'Frutas y Legumbres Central de Abasto','Aguacate'=>'Frutas y Legumbres Central de Abasto','Frutos rojos'=>'Frutas y Legumbres Central de Abasto','Mezcla de lechugas'=>'Frutas y Legumbres Central de Abasto',
 'Pan de hamburguesa'=>'Panificadora Artesanal Coyoacán','Pan brioche'=>'Panificadora Artesanal Coyoacán','Masa de pizza'=>'Panificadora Artesanal Coyoacán',
];
$EMPAQUE_EXIST = ['Café molido'=>1000,'Agua'=>20000,'Leche'=>12000,'Chocolate en polvo'=>1000,'Azúcar'=>5000,'Canela'=>250,'Piloncillo'=>2000,'Fruta de temporada'=>5000,'Hielo'=>20000,
 'Tortilla de maíz'=>200,'Pollo deshebrado'=>3000,'Queso gouda'=>2000,'Crema'=>4000,'Salsa verde'=>4000,'Rib eye'=>2000,'Carne molida de res'=>3000,'Pan de hamburguesa'=>24,'Papa'=>10000,
 'Queso parmesano'=>1000,'Salmón ahumado'=>1000,'Pan brioche'=>12,'Aguacate'=>4000,'Masa de pizza'=>20,'Salsa de tomate'=>4000,'Queso mozzarella'=>2000,'Mole negro'=>2000,'Frijol refrito'=>5000,
 'Pasta seca'=>5000,'Salsa boloñesa'=>4000,'Frutos rojos'=>1000,'Mezcla de lechugas'=>1000,'Salmón fresco'=>2000,'Calamar'=>2000,'Filete de res'=>2000];
$PERECEDERO = ['Pescados y Mariscos La Nueva Viga'=>1.0,'Frutas y Legumbres Central de Abasto'=>0.9,'Lacteos La Vaquita'=>0.6,'Panificadora Artesanal Coyoacán'=>0.7,'Carnes Finas San Bernardino'=>0.45,
 'Cafetalera del Sur'=>0.05,'Abarrotes El Puente'=>0.08,'Distribuidora de Vinos del Valle'=>0.04,'Grupo Distribuidor de Bebidas'=>0.05];

$db->begin_transaction();
try {
    /* 1. Fuera los fixtures de operación que distorsionaban los tableros. */
    $db->query("DELETE FROM tickets WHERE estado IN ('cerrado','cancelado')");
    $borrados = $db->affected_rows;
    $db->query("DELETE FROM feedback");
    $db->query("DELETE FROM movimientos_inventario");

    /* 2. Proveedores. */
    $provId = [];
    foreach ($PROV_NUEVOS as $n => [$c, $t, $m, $notas]) {
        $db->query("INSERT INTO proveedores (nombre, contacto, telefono, correo, notas, activo, created_at) VALUES (" . q($db, $n) . ',' . q($db, $c) . ',' . q($db, $t) . ',' . q($db, $m) . ',' . q($db, $notas) . ",1,'2026-05-22 12:00:00')");
    }
    $res = $db->query("SELECT id, nombre FROM proveedores");
    while ($r = $res->fetch_assoc()) $provId[$r['nombre']] = (int)$r['id'];
    $diasProv = $DIAS_PROV_EXIST + array_map(fn($x) => $x[4], $PROV_NUEVOS);

    /* 3. Ingredientes nuevos y ajustes de costo. */
    $hist = [];
    foreach ($ING_NUEVOS as $n => [$u, $costo, $costoAlta, $prov, $emp]) {
        $db->query("INSERT INTO ingredientes (nombre, unidad, stock, stock_minimo, costo, activo, created_at) VALUES (" . q($db, $n) . ",'{$u}',0,0," . $costo . ",1,'2026-05-25 10:00:00')");
        $iid = $db->insert_id;
        $ingExist[$n] = ['id' => $iid, 'unidad' => $u, 'costo' => $costo];
        $hist[] = ['ingrediente', $iid, null, $costoAlta ?? $costo, 'alta', null, 1, '2026-05-25 10:00:00'];
        if ($costoAlta !== null) {
            $fCambio = ['Huevo' => '2026-10-06 09:40:00', 'Arrachera' => '2026-09-08 10:15:00', 'Pechuga de pollo' => '2026-08-19 09:05:00', 'Limón' => '2026-08-03 08:50:00',
                        'Refresco de vidrio' => '2026-09-01 12:00:00', 'Naranja' => '2026-10-20 09:30:00', 'Cerveza Modelo Especial' => '2026-07-01 11:00:00', 'Cerveza Victoria' => '2026-07-01 11:00:00'][$n];
            $hist[] = ['ingrediente', $iid, $costoAlta, $costo, 'proveedor', $provId[$MAPA_PROV[$prov] ?? $prov], 1, $fCambio];
        }
    }
    foreach ($AJUSTES_COSTO as $n => [$nuevo, $fecha, $motivo, $prov]) {
        $id = $ingExist[$n]['id'];
        $hist[] = ['ingrediente', $id, $ingExist[$n]['costo'], $nuevo, $motivo, $provId[$prov], 1, $fecha];
        $db->query("UPDATE ingredientes SET costo = {$nuevo} WHERE id = {$id}");
        $ingExist[$n]['costo'] = $nuevo;
    }
    lote($db, 'historial_precios', ['entidad', 'ref_id', 'precio_anterior', 'precio_nuevo', 'motivo', 'proveedor_id', 'usuario_id', 'created_at'], $hist);

    // Proveedor preferente de cada ingrediente.
    $provDe = [];
    foreach ($ING_NUEVOS as $n => $d) $provDe[$n] = $MAPA_PROV[$d[3]] ?? $d[3];
    foreach ($PROV_EXIST as $n => $p) $provDe[$n] = $p;
    foreach ($ingExist as $n => $_) $provDe[$n] = $provDe[$n] ?? 'Abarrotes El Puente';
    $yaLigados = [];
    $res = $db->query("SELECT ingrediente_id, proveedor_id FROM ingrediente_proveedores");
    while ($r = $res->fetch_assoc()) $yaLigados[$r['ingrediente_id'] . '-' . $r['proveedor_id']] = true;
    $ligas = [];
    foreach ($provDe as $n => $p) {
        $iid = $ingExist[$n]['id']; $pid = $provId[$p];
        if (isset($yaLigados["{$iid}-{$pid}"])) continue;
        $ligas[] = [$iid, $pid, round($ingExist[$n]['costo'] * 0.97, 4), null, 1];
    }
    lote($db, 'ingrediente_proveedores', ['ingrediente_id', 'proveedor_id', 'costo', 'codigo', 'preferente'], $ligas);

    /* 4. Recetas nuevas y componentes faltantes. */
    $comp = [];
    foreach ([$RECETAS, $ADICIONES] as $grupo) foreach ($grupo as $prod => $cs) foreach ($cs as [$in, $c]) {
        if ($in[0] === '@') $comp[] = [$productos[$prod]['id'], 'subreceta', $subId[substr($in, 1)], $c];
        else $comp[] = [$productos[$prod]['id'], 'ingrediente', $ingExist[$in]['id'], $c];
    }
    lote($db, 'producto_componentes', ['producto_id', 'tipo', 'ref_id', 'cantidad'], $comp);

    /* 5. Gastos fijos mensuales de un restaurante de este tamaño. */
    $GASTOS = [
     'Renta del local' => ['renta', 95000], 'Mantenimiento del inmueble y predial' => ['renta', 9500],
     'Nómina' => ['nomina', 196000], 'Nómina de piso y barra' => ['nomina', 158000], 'Nómina administrativa' => ['nomina', 76000],
     'IMSS, INFONAVIT e ISN' => ['nomina', 98000],
     'Luz (CFE)' => ['servicios', 26500], 'Gas' => ['servicios', 19800], 'Agua' => ['servicios', 4600], 'Internet y teléfono' => ['servicios', 1900],
     'Desechables, limpieza y químicos' => ['insumos', 26000],
     'Mantenimiento de equipo de cocina' => ['otros', 14500], 'Publicidad y redes sociales' => ['otros', 22000], 'Contabilidad y software' => ['otros', 11800],
     'Comisiones bancarias de terminal' => ['otros', 28500], 'Seguro del local' => ['otros', 4200], 'Lavandería de mantelería y uniformes' => ['otros', 7800],
     'Licencias, permisos y música' => ['otros', 3900], 'Control de plagas' => ['otros', 2400],
    ];
    $gastoAntes = [];
    $res = $db->query("SELECT id, nombre, monto FROM gastos_fijos");
    while ($r = $res->fetch_assoc()) $gastoAntes[$r['nombre']] = [(int)$r['id'], (float)$r['monto']];
    foreach ($GASTOS as $n => [$cat, $monto]) {
        if (isset($gastoAntes[$n])) $db->query("UPDATE gastos_fijos SET categoria='{$cat}', monto={$monto}, activo=1 WHERE id=" . $gastoAntes[$n][0]);
        else $db->query("INSERT INTO gastos_fijos (nombre, categoria, monto, activo, created_at) VALUES (" . q($db, $n) . ",'{$cat}',{$monto},1,'2026-06-01 09:00:00')");
    }
    // La nómina original (un solo renglón) pasa a ser la de cocina.
    $db->query("UPDATE gastos_fijos SET nombre='Nómina de cocina' WHERE nombre='Nómina'");

    /* 6. Reservaciones históricas (capturadas por teléfono/WhatsApp desde el panel). */
    $NOTAS_RES = ['Cumpleaños', 'Aniversario', 'Silla para bebé', 'Mesa tranquila, es junta de trabajo', 'Llegan en dos tiempos', 'Una persona vegetariana', 'Alergia a mariscos', 'Despedida', 'Celebración familiar'];
    $resvIdReal = [];
    foreach (array_merge($resvs, $extra) as $idx => $r) {
        $nota = chance(.22) ? $NOTAS_RES[array_rand($NOTAS_RES)] : null;
        $motivo = $r['estado'] === 'cancelada' ? ['Cambio de planes', 'Se enfermó un invitado', 'Reprogramará', 'Canceló por WhatsApp'][entre(0, 3)] : null;
        $db->query("INSERT INTO reservaciones (nombre, contacto_tipo, contacto, contacto_hash, fecha, hora, comensales, nota, motivo_cancelacion, origen, estado, estado_changed_at, created_at, updated_at) VALUES ("
            . q($db, $r['nombre']) . ",'ninguno',NULL,NULL,'{$r['fecha']}','{$r['hora']}',{$r['n']}," . q($db, $nota) . ',' . q($db, $motivo) . ",'admin','{$r['estado']}','"
            . $r['cambio']->format('Y-m-d H:i:s') . "','" . $r['creada']->format('Y-m-d H:i:s') . "','" . $r['cambio']->format('Y-m-d H:i:s') . "')");
        $rid = $db->insert_id;
        if ($idx < count($resvs)) $resvIdReal[$idx + 1] = $rid;
        $orden = 1;
        foreach ($r['mesas'] as $mid) $db->query("INSERT INTO reservacion_mesas (reservacion_id, mesa_id, orden, created_at) VALUES ({$rid},{$mid}," . $orden++ . ",'" . $r['creada']->format('Y-m-d H:i:s') . "')");
    }

    /* 7. Tickets, mesas, items y pagos. */
    $filasT = []; $filasM = [];
    foreach ($tickets2 as [$id, $n, $nombre, $mo, $ci, $estado, $metodo, $propina, $resvIdx, $mesero, $lugares, $llevar]) {
        $filasT[] = [$id, $n, $nombre, $mo, $estado === 'cerrado' ? $ci : $ci, $estado === 'cerrado' ? $ci : null, $estado, $metodo, $propina, $resvIdx ? $resvIdReal[$resvIdx] : null, $mesero];
        $o = 1;
        foreach ($lugares as $mid) $filasM[] = [$id, $mid, $o++, $mo];
    }
    lote($db, 'tickets', ['id', 'comensales', 'nombre', 'hora_apertura', 'closed_at', 'hora_cierre', 'estado', 'metodo_pago', 'propina', 'reservacion_id', 'mesero_id'], $filasT);
    lote($db, 'ticket_mesas', ['ticket_id', 'mesa_id', 'orden', 'created_at'], $filasM);
    lote($db, 'ticket_items', ['id', 'ticket_id', 'nombre', 'precio', 'categoria', 'area_id', 'comensal', 'cantidad', 'nota', 'estado', 'created_at'], $items);
    lote($db, 'ticket_pagos', ['ticket_id', 'comensal', 'metodo_pago', 'monto', 'created_at'], $pagos);

    /* 8. Tokens de feedback (uno por ticket cerrado, como hace el cierre) y respuestas. */
    $COMENT_BUENOS = ['Todo delicioso, los chilaquiles son de los mejores de la colonia.', 'Excelente atención, volveremos.', 'Muy rico el café de olla.', 'La pizza de burrata increíble.',
     'Ambiente muy agradable para desayunar.', 'El mesero muy atento con los niños.', 'Gran servicio y buena música.', 'Las enmoladas están buenísimas.', 'Muy buena relación calidad-precio.',
     'Los cócteles muy bien preparados, recomiendo la mezcalita.', 'Rico todo, el pan francés espectacular.', 'Atención de diez.', 'Nos encantó la tabla mixta.', 'Muy limpio y bonito el lugar.'];
    $COMENT_MALOS = ['Tardaron bastante en traer la comida.', 'El café llegó frío.', 'Mucho ruido el fin de semana.', 'Tuvimos que pedir la cuenta dos veces.', 'La porción me pareció pequeña para el precio.',
     'Se equivocaron en un platillo.', 'Tardaron en asignarnos mesa aunque había lugares.', 'El término de la carne no fue el que pedí.'];
    $tokNext = (int)$db->query("SELECT COALESCE(MAX(id),0) FROM feedback_tokens")->fetch_row()[0] + 1;
    $filasTok = []; $filasFb = [];
    foreach ($tickets2 as [$id, $n, , $mo, $ci, $estado, , , , , , $llevar]) {
        if ($estado !== 'cerrado') continue;
        $responde = !$llevar && chance(.065);
        $tid = $tokNext++;
        $filasTok[] = [$tid, $id, bin2hex(random_bytes(16)), $responde ? 1 : 0, $ci];
        if (!$responde) continue;
        $dow = (int)$mo->format('w'); $h = (int)$mo->format('G');
        $pico = ($dow === 0 || $dow === 6) && $h < 13 || ($dow === 5 && $h >= 19);
        $base = elegir(['5' => 58, '4' => 30, '3' => 9, '2' => 2, '1' => 1]);
        $calif = fn(int $ajuste) => max(1, min(5, (int)$base + $ajuste + (chance(.25) ? entre(-1, 1) : 0)));
        $espera = $calif($pico ? -1 : 0);
        $global = $calif(0);
        $coment = null;
        if (chance(.80)) $coment = ($global <= 3 || $espera <= 2) ? $COMENT_MALOS[array_rand($COMENT_MALOS)] : $COMENT_BUENOS[array_rand($COMENT_BUENOS)];
        $filasFb[] = [$tid, $id, $calif(0), $calif(0), $espera, $global, $coment, $ci->modify('+' . entre(1, 40) . ' minutes')];
    }
    lote($db, 'feedback_tokens', ['id', 'ticket_id', 'token', 'usado', 'created_at'], $filasTok);
    lote($db, 'feedback', ['token_id', 'ticket_id', 'calidad_sabor', 'atencion_mesero', 'tiempo_espera', 'experiencia_global', 'comentario', 'created_at'], $filasFb);

    /* 9. Inventario: ventas por item, compras por proveedor, mermas y conteos. */
    $recetaId = [];   // producto => [ingrediente_id => cant]
    foreach ($recetaExpl as $p => $ings) foreach ($ings as $in => $c) $recetaId[$p][$ingExist[$in]['id']] = $c;
    $nombreIng = []; $unidadIng = []; $costoIngId = [];
    foreach ($ingExist as $n => $i) { $nombreIng[$i['id']] = $n; $unidadIng[$i['id']] = $i['unidad']; $costoIngId[$i['id']] = $i['costo']; }
    $altaCosto = [];   // costo vigente por fecha (para compras)
    foreach ($hist as $hh) if ($hh[0] === 'ingrediente') $altaCosto[$hh[1]][] = [$hh[7], (float)$hh[3]];
    $costoEn = function (int $iid, string $fecha) use (&$altaCosto, &$costoIngId): float {
        $c = $costoIngId[$iid];
        if (!isset($altaCosto[$iid])) return $c;
        $hs = $altaCosto[$iid]; usort($hs, fn($a, $b) => strcmp($a[0], $b[0]));
        $vig = $hs[0][1]; foreach ($hs as [$f, $v]) if ($f <= $fecha) $vig = $v;
        return $vig;
    };
    $ventaDia = [];   // fecha => [iid => cant]
    $movs = [];
    foreach ($items as [$iid, $tid, $nom, , , , , $cant, , $estado, $creado]) {
        $f = $creado->format('Y-m-d');
        foreach ($recetaId[$nom] as $ing => $c) {
            $q = round($c * $cant, 3);
            $movs[] = [$ing, 'venta', -$q, null, null, null, null, $iid, $creado];
            if ($estado === 'cancelado') { $movs[] = [$ing, 'cancelacion', $q, null, null, null, null, $iid, $creado->modify('+' . entre(2, 8) . ' minutes')]; continue; }
            $ventaDia[$f][$ing] = ($ventaDia[$f][$ing] ?? 0) + $q;
        }
    }
    // Consumo promedio diario por ingrediente (ventana móvil de 14 días) para pedir.
    $fechas = array_keys($ventaDia); sort($fechas);
    $stock = []; $consumoTotal = [];
    foreach ($fechas as $f) foreach ($ventaDia[$f] as $ing => $q) $consumoTotal[$ing] = ($consumoTotal[$ing] ?? 0) + $q;
    $promDia = function (int $ing, string $hasta) use (&$ventaDia): float {
        $t = 0.0; $d = new DateTimeImmutable($hasta);
        for ($i = 1; $i <= 14; $i++) { $f = $d->modify("-{$i} days")->format('Y-m-d'); $t += $ventaDia[$f][$ing] ?? 0; }
        if ($t == 0.0) for ($i = 0; $i < 14; $i++) { $f = $d->modify("+{$i} days")->format('Y-m-d'); $t += $ventaDia[$f][$ing] ?? 0; }
        return $t / 14;
    };
    $empaque = function (int $ing) use (&$nombreIng, $ING_NUEVOS, $EMPAQUE_EXIST): float {
        $n = $nombreIng[$ing]; return (float)($ING_NUEVOS[$n][4] ?? $EMPAQUE_EXIST[$n] ?? 1000);
    };
    $proxEntrega = function (string $prov, DateTimeImmutable $d) use (&$diasProv): int {
        for ($i = 1; $i <= 7; $i++) if (in_array((int)$d->modify("+{$i} days")->format('w'), $diasProv[$prov], true)) return $i;
        return 7;
    };
    $FACT = 4100;
    $usados = array_keys($consumoTotal);
    $dia0 = new DateTimeImmutable('2026-05-31 09:00:00');
    foreach ($usados as $ing) {   // inventario inicial
        $q = ceil($promDia($ing, '2026-06-01') * 5 / $empaque($ing)) * $empaque($ing);
        $stock[$ing] = $q;
        $movs[] = [$ing, 'entrada', $q, null, 'Inventario inicial al arrancar el sistema', $costoEn($ing, '2026-05-31'), 1, null, $dia0];
    }
    $MOTIVOS = [
     'Pescados y Mariscos La Nueva Viga' => ['caducidad' => 6, 'preparacion' => 2, 'dano' => 1],
     'Frutas y Legumbres Central de Abasto' => ['caducidad' => 7, 'dano' => 3, 'preparacion' => 1],
     'Lacteos La Vaquita' => ['caducidad' => 6, 'derrame' => 2, 'dano' => 1],
     'Panificadora Artesanal Coyoacán' => ['caducidad' => 8, 'dano' => 1],
     'Carnes Finas San Bernardino' => ['preparacion' => 4, 'caducidad' => 3, 'dano' => 1],
     'Distribuidora de Vinos del Valle' => ['derrame' => 6, 'preparacion' => 3],
     'Grupo Distribuidor de Bebidas' => ['derrame' => 5, 'dano' => 3],
     'Cafetalera del Sur' => ['preparacion' => 5, 'derrame' => 2],
     'Abarrotes El Puente' => ['caducidad' => 3, 'derrame' => 3, 'dano' => 2],
    ];
    $NOTAS_MERMA = ['caducidad' => ['Se pasó de fecha', 'No rotó a tiempo', 'Olor raro al abrir', 'Producto del fin de semana sin salida', null],
     'dano' => ['Llegó golpeado en la entrega', 'Se cayó la caja en el almacén', 'Empaque roto', null],
     'derrame' => ['Se rompió una botella', 'Derrame en barra', 'Se volcó el contenedor', null],
     'preparacion' => ['Platillo regresado por término', 'Error en la comanda', 'Se quemó en la plancha', 'Molienda mal calibrada', null]];
    $valorMerma = 0.0;
    for ($d = new DateTimeImmutable('2026-06-01'); $d <= $ahora; $d = $d->modify('+1 day')) {
        $f = $d->format('Y-m-d'); $dow = (int)$d->format('w');
        // Compras del día: se pide hasta cubrir la próxima entrega más dos días de colchón.
        foreach ($usados as $ing) {
            $prov = $provDe[$nombreIng[$ing]];
            if (!in_array($dow, $diasProv[$prov], true)) continue;
            $cubrir = $proxEntrega($prov, $d) + 2;
            $objetivo = $promDia($ing, $f) * $cubrir * 1.1;
            if ($stock[$ing] >= $objetivo * 0.55) continue;
            $emp = $empaque($ing);
            $q = ceil(($objetivo - $stock[$ing]) / $emp) * $emp;
            if ($q <= 0) continue;
            $stock[$ing] += $q;
            $hora = $d->setTime($prov === 'Panificadora Artesanal Coyoacán' ? 7 : entre(7, 11), entre(0, 59), entre(0, 59));
            if ($hora > $ahora) continue;
            $movs[] = [$ing, 'entrada', $q, null, 'Compra a ' . $prov . ' · Factura ' . chr(65 + $provId[$prov] % 6) . '-' . ($FACT += entre(1, 7)), $costoEn($ing, $f), 1, null, $hora];
        }
        foreach ($ventaDia[$f] ?? [] as $ing => $q) $stock[$ing] -= $q;
        // Mermas: casi a diario, sesgadas a lo perecedero.
        $nM = poisson(2.6);
        for ($k = 0; $k < $nM; $k++) {
            $w = [];
            foreach ($usados as $ing) { $p = $PERECEDERO[$provDe[$nombreIng[$ing]]] ?? .1; $w[$ing] = $p * $promDia($ing, $f) * $costoIngId[$ing]; }
            $ing = (int)elegir($w);
            $prov = $provDe[$nombreIng[$ing]];
            $mot = elegir($MOTIVOS[$prov] ?? ['otro' => 1]);
            $frac = rnd() * 1.4 + 0.4;
            $q = $promDia($ing, $f) * $frac;
            $q = $unidadIng[$ing] === 'pza' ? max(1, round($q)) : round($q, -1);
            if ($q <= 0 || $q > $stock[$ing]) continue;
            $stock[$ing] -= $q;
            $valorMerma += $q * $costoEn($ing, $f);
            $notas = $NOTAS_MERMA[$mot] ?? [null];
            $hora = $d->setTime(entre(9, 22), entre(0, 59), entre(0, 59));
            if ($hora > $ahora) continue;
            $movs[] = [$ing, 'merma', -$q, $mot, $notas[array_rand($notas)], $costoEn($ing, $f), chance(.75) ? 4 : 1, null, $hora];
        }
        // Conteo físico de fin de mes: pequeñas diferencias contra el sistema.
        if ($d->format('j') === $d->format('t')) {
            $muestra = $usados; shuffle($muestra);
            foreach (array_slice($muestra, 0, entre(8, 14)) as $ing) {
                $dif = $promDia($ing, $f) * (rnd() * 1.6 - 1.0) * 0.6;
                $dif = $unidadIng[$ing] === 'pza' ? round($dif) : round($dif, 0);
                if ($dif == 0 || $stock[$ing] + $dif < 0) continue;
                $stock[$ing] += $dif;
                if ($dif < 0 && chance(.5)) {
                    $valorMerma += -$dif * $costoEn($ing, $f);
                    $movs[] = [$ing, 'merma', $dif, 'faltante', 'Diferencia contra el conteo físico', $costoEn($ing, $f), 1, null, $d->setTime(22, 30)];
                } else {
                    $movs[] = [$ing, 'ajuste', $dif, null, 'Conteo físico de fin de mes', null, 1, null, $d->setTime(22, 30)];
                }
            }
        }
    }
    usort($movs, fn($a, $b) => $a[8] <=> $b[8]);
    lote($db, 'movimientos_inventario', ['ingrediente_id', 'tipo', 'cantidad', 'motivo', 'nota', 'costo_unitario', 'usuario_id', 'ticket_item_id', 'created_at'], $movs, 1500);

    // El stock queda como la suma de su bitácora; el mínimo, en tres días de consumo.
    $db->query("UPDATE ingredientes i LEFT JOIN (SELECT ingrediente_id, SUM(cantidad) s FROM movimientos_inventario GROUP BY ingrediente_id) m ON m.ingrediente_id = i.id SET i.stock = GREATEST(COALESCE(m.s, 0), 0)");
    foreach ($usados as $ing) {
        $min = $promDia($ing, $ahora->format('Y-m-d')) * 3;
        $min = $unidadIng[$ing] === 'pza' ? ceil($min) : round($min, -1);
        $db->query("UPDATE ingredientes SET stock_minimo = {$min} WHERE id = {$ing}");
    }

    $db->commit();
    printf("\nESCRITO en %s: borrados %d tickets de prueba · %d tickets · %d items · %d movimientos · %d reservaciones · %d feedback · merma simulada $%s\n",
        $dbName, $borrados, count($tickets2), count($items), count($movs), count($resvs) + count($extra), count($filasFb), number_format($valorMerma));
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, "ROLLBACK: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
