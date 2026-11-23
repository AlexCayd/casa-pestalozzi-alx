<?php
// §20 (docs/arquitectura.md): entrada y conciliación de un faltante en un paso, entrada
// que asocia sola el artículo y almacén de consumo predeterminado por área.
// Base temporal propia: php scripts/tests/run-almacen-area.php --host=... --base=... --entorno=development
require __DIR__.'/soporte-m12.php';
use Services\Inventory\AdministracionAlmacenes;
use Services\Inventory\Almacenes;
use Services\Inventory\AlmacenesConsumo;
use Services\Inventory\Articulos as A;
use Services\Menu\RecetasOferta;
use Services\Pos\Comercial;
use Services\Security\ContextoNegocio as C;

m12Pruebas(static function(mysqli $db,string $root,callable $a){
    $no=static function(callable $f,string $m,?string $codigo=null)use($a){
        try{$r=$f();$ok=is_array($r)&&empty($r['ok']);$c=$r['codigo']??null;}catch(Throwable $e){$ok=true;$c=$e->codigo??null;}
        $a($ok&&($codigo===null||$c===$codigo),$m.($codigo!==null&&$c!==$codigo?" (código {$c})":''));
    };
    $actor=C::actorId();$nivel=C::nivelAuth();
    $motor=new Almacenes($db,$actor,$nivel);$admin=new AdministracionAlmacenes($db,$actor,$nivel);
    $saldo=static fn($w,$id)=>($r=$db->execute_query('SELECT saldo FROM almacen_articulos WHERE almacen_id=? AND articulo_id=?',[$w,$id])->fetch_row())?(string)$r[0]:null;
    $origen=static fn($o,$id)=>($r=$db->execute_query('SELECT almacen_id FROM oferta_consumos WHERE oferta_id=? AND articulo_id=?',[$o,$id])->fetch_row())?(int)$r[0]:null;
    $nuevo=static function(string $nombre)use($motor,$a){$r=$motor->crearArticulo('global',['nombre'=>$nombre,'unidad'=>'pza','costo'=>'3.0000']);$a(!empty($r['ok']),'Alta '.$nombre);$id=(int)$r['articulo_id'];
        foreach(['global','restaurante'] as $ctx)A::configurar($ctx,$id,['comprable'=>1,'componente'=>1,'elaborable'=>0,'almacenable'=>1,'costo_conocido'=>1,'activo'=>1],0);return $id;};

    // 1. La entrada asocia sola el artículo a un almacén propio donde aún no está.
    $kiwi=$nuevo('Kiwi §20');
    $a($saldo(1006,$kiwi)===null,'El kiwi no está en Refrigeración');
    $r=$motor->registrarEntrada('restaurante',['clave'=>'s20_entrada_kiwi_01','referencia'=>'s20_entrada_kiwi_01','motivo'=>'compra','lineas'=>[['almacen_id'=>1006,'articulo_id'=>$kiwi,'cantidad'=>'5.000']]]);
    $a(!empty($r['ok'])&&($r['asociados'][0]['almacen_id']??0)===1006,'La entrada crea la asociación: '.json_encode($r));
    $a($saldo(1006,$kiwi)==='5.000','La entrada queda en el saldo del almacén');
    $a((string)$db->query("SELECT minimo FROM almacen_articulos WHERE almacen_id=1006 AND articulo_id=$kiwi")->fetch_row()[0]==='0.000','La asociación automática nace con mínimo 0');
    $a(!empty($motor->registrarEntrada('restaurante',['clave'=>'s20_entrada_kiwi_01','referencia'=>'s20_entrada_kiwi_01','motivo'=>'compra','lineas'=>[['almacen_id'=>1006,'articulo_id'=>$kiwi,'cantidad'=>'5.000']]])['reintento']),'Replay sin duplicar');
    $a($saldo(1006,$kiwi)==='5.000','El replay no suma otra vez');
    $motor->registrarMerma('restaurante',['clave'=>'s20_merma_kiwi_001','referencia'=>'s20_merma_kiwi_001','motivo'=>'caducidad','lineas'=>[['almacen_id'=>1006,'articulo_id'=>$kiwi,'cantidad'=>'5.000']]]);
    $a(!empty($motor->configurarAsociacion('restaurante',1006,$kiwi,['activo'=>0])['ok']),'Desactivar la asociación');
    $no(fn()=>$motor->registrarEntrada('restaurante',['clave'=>'s20_entrada_kiwi_02','referencia'=>'s20_entrada_kiwi_02','motivo'=>'compra','lineas'=>[['almacen_id'=>1006,'articulo_id'=>$kiwi,'cantidad'=>'1.000']]]),'Una asociación desactivada no se reactiva con una entrada','ASOCIACION_INACTIVA');
    $no(fn()=>$motor->registrarEntrada('restaurante',['clave'=>'s20_entrada_kiwi_03','referencia'=>'s20_entrada_kiwi_03','motivo'=>'compra','lineas'=>[['almacen_id'=>1003,'articulo_id'=>$kiwi,'cantidad'=>'1.000']]]),'Un almacén de otro negocio no se asocia desde Restaurante');
    $a($saldo(1003,$kiwi)===null,'Sin asociación en el almacén ajeno');

    // 2. Almacén predeterminado por área: permisos, IDs ajenos y completar.
    $base=$db->query('SELECT * FROM ofertas_producto WHERE unidad_id=2 ORDER BY id LIMIT 1')->fetch_assoc();$area=(int)$base['area_id'];
    $areaPan=(int)$db->query('SELECT id FROM areas_produccion WHERE unidad_id=3 ORDER BY id LIMIT 1')->fetch_row()[0];
    $no(fn()=>AlmacenesConsumo::fijarPorArea('restaurante',[$areaPan=>'1002']),'Un área de otro negocio se rechaza','RECURSO_NO_ENCONTRADO');
    $no(fn()=>AlmacenesConsumo::fijarPorArea('restaurante',[$area=>'1003']),'Un almacén de otro negocio se rechaza','RECURSO_NO_ENCONTRADO');
    $no(fn()=>AlmacenesConsumo::fijarPorArea('global',[$area=>'1001']),'Global no tiene áreas','AMBITO_DENEGADO');
    $a((int)$db->query("SELECT COUNT(*) FROM areas_produccion WHERE almacen_consumo_id IS NOT NULL")->fetch_row()[0]===0,'Los rechazos no fijan nada');

    $limon=$nuevo('Limón §20');$hielo=$nuevo('Hielo §20');
    $a(!empty($motor->asociarArticulo('restaurante',1005,$hielo)['ok'])&&!empty($motor->asociarArticulo('restaurante',1002,$hielo)['ok']),'Hielo ya está en Barra y Cocina');
    $db->query("INSERT INTO productos(nombre) VALUES('Limonada §20')");$prod=(int)$db->insert_id;
    $db->execute_query("INSERT INTO ofertas_producto(producto_id,unidad_id,categoria_id,precio,area_id,activo,tipo_venta,tipo_venta_estado) VALUES(?,2,?,?,?,1,'preparado','confirmado')",[$prod,$base['categoria_id'],'45.00',$area]);$oferta=(int)$db->insert_id;
    $db->execute_query('INSERT INTO oferta_datos_comerciales(oferta_id,nombre,descripcion,img) VALUES(?,?,?,NULL)',[$oferta,'Limonada §20','Sintético']);
    $receta=[['tipo'=>'ingrediente','ref_id'=>$limon,'cantidad'=>'2.000','version_receta_id'=>null],['tipo'=>'ingrediente','ref_id'=>$hielo,'cantidad'=>'1.000','version_receta_id'=>null]];
    $r=RecetasOferta::guardar('restaurante',$oferta,$receta);$a(!empty($r['ok']),'Receta sin almacén predeterminado');
    $a($origen($oferta,$limon)===null&&$origen($oferta,$hielo)===null,'Sin regla: limón (sin almacén) y hielo (dos almacenes) quedan pendientes');

    $r=AlmacenesConsumo::fijarPorArea('restaurante',[$area=>'1006']);
    $a(!empty($r['ok'])&&$r['asignados']>=2&&$r['asociaciones_creadas']>=1,'Fijar el almacén del área completa lo pendiente: '.json_encode($r));
    $a($origen($oferta,$limon)===1006&&$origen($oferta,$hielo)===1006,'Limón y hielo salen de Refrigeración');
    $a($saldo(1006,$limon)==='0.000'&&$saldo(1006,$hielo)==='0.000','Se asociaron sin saldo');
    $a($saldo(1006,$kiwi)!==null,'La asociación desactivada del kiwi sigue ahí (no se tocó)');

    // Una elección hecha a mano no se pisa al guardar otra receta.
    $r=AlmacenesConsumo::guardar('restaurante',$oferta,[$limon=>1006,$hielo=>1005]);$a(!empty($r['ok']),'Elegir Barra a mano para el hielo');
    $r=RecetasOferta::guardar('restaurante',$oferta,array_merge($receta,[['tipo'=>'ingrediente','ref_id'=>$kiwi,'cantidad'=>'1.000','version_receta_id'=>null]]));$a(!empty($r['ok']),'Nueva versión con kiwi');
    $a($origen($oferta,$hielo)===1005,'La elección manual del hielo se conserva');
    $a($origen($oferta,$kiwi)===null,'El kiwi (asociación desactivada en el almacén del área) queda para una persona');

    // Retirar el predeterminado no cambia orígenes; el lector no puede fijarlo.
    $r=AlmacenesConsumo::fijarPorArea('restaurante',[$area=>'']);$a(!empty($r['ok'])&&$origen($oferta,$limon)===1006,'Retirar el predeterminado conserva los orígenes');
    $super=$_SESSION['id'];
    $lector=FixtureAutorizacion3B::usuario($db,'s20_lector',['restaurante'=>['permisos'=>['inventario'=>'ver','productos'=>'editar','menu'=>'ver']]]);
    $_SESSION['id']=$lector['id'];
    $no(fn()=>AlmacenesConsumo::fijarPorArea('restaurante',[$area=>'1006']),'Sin editar Almacenes no se fija el predeterminado');
    $a(AlmacenesConsumo::porArea('restaurante')['areas']!==[],'Con ver Almacenes se consulta');
    $_SESSION['id']=$super;
    $a((int)$db->query("SELECT COUNT(*) FROM areas_produccion WHERE id=$area AND almacen_consumo_id IS NULL")->fetch_row()[0]===1,'El intento del lector no fijó nada');

    // 3. Entrada + conciliación de un faltante en un paso.
    $r=AlmacenesConsumo::fijarPorArea('restaurante',[$area=>'1006']);$a(!empty($r['ok']),'Refrigeración vuelve a ser el almacén del área');
    $db->query("INSERT INTO tickets(unidad_id,comensales,nombre,estado) VALUES(2,1,'§20','abierto')");$ticket=(int)$db->insert_id;
    $a(!empty($motor->registrarEntrada('restaurante',['clave'=>'s20_hielo_barra_01','referencia'=>'s20_hielo_barra_01','motivo'=>'compra','lineas'=>[['almacen_id'=>1005,'articulo_id'=>$hielo,'cantidad'=>'50.000']]])['ok']),'Hielo con saldo en Barra');
    // Kiwi con origen a mano en Cocina para poder vender.
    $a(!empty(AlmacenesConsumo::guardar('restaurante',$oferta,[$limon=>1006,$hielo=>1005,$kiwi=>1002],true)['ok']),'Kiwi sale de Cocina');
    $r=Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>3]],'s20_comanda_limonada_1','restaurante');$a(!empty($r['ok']),'La comanda sale sin limón: '.json_encode($r));
    $f=$db->execute_query("SELECT * FROM faltantes_inventario WHERE ticket_item_id=? AND articulo_id=?",[(int)$r['item_ids'][0],$limon])->fetch_assoc();
    $a($f&&$f['cantidad']==='6.000'&&(int)$f['almacen_id']===1006,'Faltan 6 limones en Refrigeración');
    $datos=static fn(array $extra)=>$extra+['admin_csrf'=>'x','accion'=>'entrada_conciliar','volver_vista'=>'faltantes','faltante_id'=>(string)$f['id'],'version'=>(string)$f['version'],'restante'=>'6.000','clave'=>'s20_entrada_conciliar_0001','almacen_id'=>'1006','cantidad'=>'10.000','costo_unitario'=>'2.5000'];
    $movsAntes=(int)$db->query('SELECT COUNT(*) FROM movimientos_inventario')->fetch_row()[0];
    $no(fn()=>$admin->guardar('restaurante','entrada_conciliar',$datos(['cantidad'=>'4.000','clave'=>'s20_entrada_corta_00001'])),'Una entrada menor a lo pendiente se rechaza','CANTIDAD_INSUFICIENTE');
    $no(fn()=>$admin->guardar('restaurante','entrada_conciliar',$datos(['almacen_id'=>'1003','clave'=>'s20_entrada_ajena_00001'])),'Un almacén de otro negocio se rechaza','ALMACEN_INVALIDO');
    $no(fn()=>$admin->guardar('restaurante','entrada_conciliar',$datos(['version'=>'999','clave'=>'s20_entrada_version_001'])),'Versión vieja: rollback de la entrada','VERSION_CONFLICTO');
    $no(fn()=>$admin->guardar('panaderia','entrada_conciliar',$datos(['clave'=>'s20_entrada_otro_ctx_01'])),'Un faltante de otro negocio no se ve desde Panadería');
    $a((int)$db->query('SELECT COUNT(*) FROM movimientos_inventario')->fetch_row()[0]===$movsAntes&&$saldo(1006,$limon)==='0.000','Los rechazos no dejan entrada ni consumo');
    $r=$admin->guardar('restaurante','entrada_conciliar',$datos([]));
    $a(!empty($r['ok'])&&($r['codigo']??'')==='ENTRADA_CONCILIADA','Entrada y conciliación en un paso: '.json_encode($r));
    $f2=$db->execute_query('SELECT * FROM faltantes_inventario WHERE id=?',[(int)$f['id']])->fetch_assoc();
    $a($f2['estado']==='conciliado'&&$f2['cantidad_conciliada']==='6.000','El faltante queda conciliado');
    $a($saldo(1006,$limon)==='4.000','Entraron 10 y se consumieron los 6 pendientes');
    $a(!empty($admin->guardar('restaurante','entrada_conciliar',$datos([]))['reintento']),'Replay idempotente');
    $a($saldo(1006,$limon)==='4.000','El replay no registra otra entrada');

    // A otro almacén propio sin el artículo: lo asocia y regulariza con transferencia.
    $r=Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>3]],'s20_comanda_limonada_2','restaurante');$a(!empty($r['ok']),'Segunda comanda');
    $f=$db->execute_query("SELECT * FROM faltantes_inventario WHERE ticket_item_id=? AND articulo_id=?",[(int)$r['item_ids'][0],$limon])->fetch_assoc();
    $a($f&&$f['cantidad']==='2.000','Faltan 2 limones (había 4)');
    $a($saldo(1002,$limon)===null,'Cocina no tiene limón');
    $r=$admin->guardar('restaurante','entrada_conciliar',$datos(['faltante_id'=>(string)$f['id'],'version'=>(string)$f['version'],'restante'=>'2.000','almacen_id'=>'1002','cantidad'=>'2.000','clave'=>'s20_entrada_cocina_0001']));
    $a(!empty($r['ok'])&&!empty($r['asociados']),'Entrada en Cocina asociada y conciliada: '.json_encode($r));
    $a($saldo(1002,$limon)==='0.000'&&$db->execute_query('SELECT estado FROM faltantes_inventario WHERE id=?',[(int)$f['id']])->fetch_row()[0]==='conciliado','Lo pendiente se transfirió y consumió');
    $a((int)$db->query("SELECT COUNT(*) FROM transferencias WHERE tipo='regularizacion' AND almacen_origen_id=1002 AND almacen_destino_id=1006 AND estado='recibida'")->fetch_row()[0]===1,'Queda la transferencia de regularización');
    $a((int)$db->query('SELECT COUNT(*) FROM almacen_articulos WHERE saldo<0')->fetch_row()[0]===0,'Ningún saldo negativo');
    $a((int)$db->query('SELECT COUNT(*) FROM productos WHERE id<1000')->fetch_row()[0]===112,'112 productos preservados');
},'§20 almacén por área',true);
