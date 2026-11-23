<?php
require __DIR__.'/soporte-m12.php';
use Services\Inventory\Articulos as A;
use Services\Inventory\Almacenes;
use Services\Menu\RecetasOferta;
use Services\Pos\Comercial;
use Services\Security\ContextoNegocio as C;
m12Pruebas(static function(mysqli $db,string $root,callable $a){
    $no=static function(callable $f,string $m)use($a){try{$r=$f();$ok=is_array($r)&&empty($r['ok']);}catch(Throwable){$ok=true;}$a($ok,$m);};
    $hash=static function(string $table)use($db){return hash('sha256',json_encode($db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetch_all(MYSQLI_ASSOC),JSON_THROW_ON_ERROR));};
    $original=[];foreach(['productos','ofertas_producto','ticket_items','movimientos_inventario','almacen_articulos','producto_publicaciones','receta_casa_versiones'] as $t)$original[$t]=$hash($t);
    $legacyTables=['producto_estandares','producto_publicaciones','oferta_personalizaciones','producto_cambios_locales','recetas_casa','receta_casa_versiones','receta_casa_componentes','receta_casa_composiciones','receta_origen_casa'];
    $legacyBefore=[];foreach($legacyTables as $t)$legacyBefore[$t]=$hash($t);
    // M2 vive en ddl.sql, sin migración aparte que reaplicar.
    $a(!is_dir($root.'/database/actualizaciones'),'M2 sin migración aparte: el esquema está en ddl.sql');
    $motor=new Almacenes($db,C::actorId(),C::nivelAuth());
    $nuevo=static function(string $nombre,string $unidad,string $costo,string $ctx='restaurante')use($motor,$a){$r=$motor->crearArticulo('global',['nombre'=>$nombre,'unidad'=>$unidad,'costo'=>$costo]);$a(!empty($r['ok']),'Alta artículo '.$nombre);$id=(int)$r['articulo_id'];$r=A::configurar($ctx,$id,['comprable'=>1,'componente'=>1,'elaborable'=>1,'almacenable'=>1,'costo_conocido'=>1,'activo'=>1],0);$a(!empty($r['ok']),'Capacidades combinables');return $id;};
    $masa=$nuevo('Masa madre M2','g','0.0500');$rol=$nuevo('Rol de canela M2','pza','12.0000');$vino=$nuevo('Vino abierto M2','ml','0.1000');$botella=$nuevo('Botella sellada M2','pza','75.0000');$crema=$nuevo('Crema de servicio M2','g','0.2000');
    $m=['rendimiento'=>'100.000','unidad'=>'g','componentes'=>[['articulo_id'=>1001,'cantidad'=>'200.000','unidad'=>'g','modalidad'=>'almacenado']]];
    $r=A::publicar('restaurante',$masa,$m,1,'receta_masa_m2_0001',true);$a(!empty($r['ok']),'Publicar preparación intermedia');$rm=(int)$r['version_id'];
    $r2=A::publicar('restaurante',$masa,$m,1,'receta_masa_m2_0001',true);$a(!empty($r2['reintento'])&&$r2['version_id']===$rm,'Publicación idempotente');
    $m['rendimiento']='200.000';$no(fn()=>A::publicar('restaurante',$masa,$m,2,'receta_masa_m2_0001',true),'Clave no admite otro contenido');$m['rendimiento']='100.000';
    $r=A::publicar('restaurante',$rol,['rendimiento'=>'12.000','unidad'=>'pza','componentes'=>[['articulo_id'=>$masa,'cantidad'=>'60.000','unidad'=>'g','modalidad'=>'desglosar','version_receta_id'=>$rm]]],1,'receta_rol_m2_00001',true);$a(!empty($r['ok']),'Elaboración anidada con rendimiento doce');$rr=(int)$r['version_id'];
    $a($r['plan']['lineas'][0]['cantidad']==='120.000','Previsión de lote sin producción física');
    $no(fn()=>$db->execute_query('UPDATE articulo_recetas SET rendimiento=? WHERE id=?',['1.000',$rm]),'SQL receta publicada inmutable');
    $no(fn()=>$db->execute_query('DELETE FROM articulo_receta_componentes WHERE receta_id=?',[$rm]),'SQL composición histórica protegida');
    $no(fn()=>$db->execute_query('INSERT INTO articulo_receta_componentes(receta_id,articulo_id,cantidad,unidad,modalidad) VALUES(?,?,?,?,?)',[$rm,1001,'1.000','g','almacenado']),'SQL impide agregar componente publicado');
    $no(fn()=>A::publicar('restaurante',$masa,['rendimiento'=>'1.000','unidad'=>'g','componentes'=>[['articulo_id'=>$rol,'cantidad'=>'1.000','unidad'=>'pza','modalidad'=>'desglosar','version_receta_id'=>$rr]]],2,'receta_circular_m2_001',true),'Ciclo indirecto rechaza nueva versión y rollback');
    $a((int)$db->execute_query('SELECT COUNT(*) FROM articulo_recetas WHERE articulo_id=?',[$masa])->fetch_row()[0]===1,'No queda versión parcial tras ciclo');
    $no(fn()=>A::publicar('panaderia',$rol,['rendimiento'=>'1.000','unidad'=>'pza','componentes'=>[['articulo_id'=>$masa,'cantidad'=>'1.000','unidad'=>'g','modalidad'=>'desglosar','version_receta_id'=>$rm]]],0,'receta_ajena_m2_0001',true),'No escribir configuración ajena');
    $a($hash('almacen_articulos')===$original['almacen_articulos'] && $hash('movimientos_inventario')===$original['movimientos_inventario'],'Configurar y publicar no produce existencias');
    // Comercio sintético independiente de los 112 originales.
    $db->query("INSERT INTO productos(nombre) VALUES('Vino de prueba M2')");$prod=(int)$db->insert_id;
    $base=$db->query('SELECT * FROM ofertas_producto WHERE unidad_id=2 ORDER BY id LIMIT 1')->fetch_assoc();
    $db->execute_query('INSERT INTO ofertas_producto(producto_id,unidad_id,categoria_id,precio,area_id,activo) VALUES(?,2,?,?,?,1)',[$prod,$base['categoria_id'],'100.00',$base['area_id']]);$oferta=(int)$db->insert_id;
    $db->execute_query('INSERT INTO oferta_datos_comerciales(oferta_id,nombre,descripcion,img) VALUES(?,?,?,NULL)',[$oferta,'Vino de prueba M2','Comercio sintético de la prueba']);
    $r=A::publicar('restaurante',$vino,['rendimiento'=>'750.000','unidad'=>'ml','procedencia'=>'Apertura explícita prevista; sin transformación física M2','componentes'=>[['articulo_id'=>$botella,'cantidad'=>'1.000','unidad'=>'pza','modalidad'=>'almacenado']]],1,'apertura_vino_prevista_m2',true);$a(!empty($r['ok'])&&$r['plan']['lineas'][0]['articulo_id']===$botella,'Apertura prevista relaciona botella sellada y vino abierto sin movimientos');
    // Un platillo tiene una sola receta (sin presentaciones): la copa descuenta 150 ml del vino.
    // version_receta_id explícito en null: el vino abierto se descuenta de existencias, no de su apertura.
    $copa=static fn(string $ml)=>[['tipo'=>'ingrediente','ref_id'=>$vino,'cantidad'=>$ml,'version_receta_id'=>null]];
    $r=RecetasOferta::guardar('restaurante',$oferta,$copa('150.000'));$a(!empty($r['ok'])&&$r['version']===1,'Receta única de la copa');
    $a($hash('almacen_articulos')===$original['almacen_articulos'],'Guardar la receta no crea stock');
    foreach([$vino,$botella,$crema,$rol] as $id){$a(!empty($motor->asociarArticulo('restaurante',1002,$id)['ok']),'Asociar al motor único');$db->execute_query('INSERT INTO oferta_consumos(oferta_id,articulo_id,unidad_id,almacen_id) VALUES(?,?,2,1002)',[$oferta,$id]);}
    $a(!empty($motor->registrarEntrada('restaurante',['clave'=>'entrada_vino_m2_0001','referencia'=>'entrada_vino_m2_0001','motivo'=>'compra','lineas'=>[['almacen_id'=>1002,'articulo_id'=>$vino,'cantidad'=>'750.000'],['almacen_id'=>1002,'articulo_id'=>$botella,'cantidad'=>'2.000'],['almacen_id'=>1002,'articulo_id'=>$crema,'cantidad'=>'200.000']]])['ok']),'Existencias solo por entrada trazable');
    $a(!empty(A::configurar('restaurante',$rol,['produccion_previa'=>1],2)['ok']),'Producción previa explícita, independiente de tener receta');
    $db->query("INSERT INTO tickets(unidad_id,comensales,nombre,estado) VALUES(2,1,'Comanda M2','abierto')");$ticket=(int)$db->insert_id;
    $saldo=static fn($id)=>(string)$db->execute_query('SELECT saldo FROM almacen_articulos WHERE almacen_id=1002 AND articulo_id=?',[$id])->fetch_row()[0];
    $antes=$saldo($botella);$r=Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>2]],'comanda_copa_m2_0001','restaurante');$a(!empty($r['ok']),'Comanda real de dos copas: '.json_encode($r));$item=(int)$r['item_ids'][0];
    $a($saldo($vino)==='450.000','Dos copas consumen 300 ml');$a($saldo($botella)===$antes,'La venta no abre una botella');
    $a($db->execute_query('SELECT nombre,precio FROM ticket_items WHERE id=?',[$item])->fetch_row()===['Vino de prueba M2','100.00'],'Nombre y precio son los del producto');
    $snap=$db->execute_query('SELECT * FROM ticket_item_resoluciones WHERE ticket_item_id=?',[$item])->fetch_assoc();$a($snap!==null&&(int)$snap['oferta_id']===$oferta,'Resolución congelada');
    $a($db->execute_query('SELECT costo_unitario FROM ticket_items WHERE id=?',[$item])->fetch_row()[0]==='15.0000','Costo por copa congelado');
    $r2=Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>2]],'comanda_copa_m2_0001','restaurante');$a(!empty($r2['reintento'])&&$saldo($vino)==='450.000','Comanda idempotente');
    $r=RecetasOferta::guardar('restaurante',$oferta,$copa('100.000'));$a(!empty($r['ok'])&&$r['version']===2,'Nueva versión de la receta');
    $a($snap===$db->execute_query('SELECT * FROM ticket_item_resoluciones WHERE ticket_item_id=?',[$item])->fetch_assoc(),'Guardar receta no reescribe snapshot');
    $r=Comercial::cancelarItem($item,'restaurante');$a(!empty($r['ok'])&&$saldo($vino)==='750.000','Cancelar compensa 300 ml originales');
    $r=Comercial::cancelarItem($item,'restaurante');$a(!empty($r['ok'])&&$saldo($vino)==='750.000','No compensar dos veces');
    $no(fn()=>$db->execute_query('UPDATE ticket_item_resoluciones SET huella=? WHERE ticket_item_id=?',[str_repeat('0',64),$item]),'Snapshot SQL inmutable');
    $no(fn()=>Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>1]],'comanda_panaderia_m2_01','panaderia'),'POS Panadería continúa cerrado');
    $sub=$db->query('SELECT * FROM subrecetas WHERE unidad_id=2 AND activo=1 ORDER BY id LIMIT 1')->fetch_assoc();
    $r=$motor->crearArticulo('global',['nombre'=>'Preparación vinculada M2','unidad'=>$sub['unidad'],'costo'=>'0.0000']);$vinculado=(int)$r['articulo_id'];
    $r=A::vincularPreparacion('restaurante',(int)$sub['id'],$vinculado,true);$a(!empty($r['ok']),'Asociación manual a artículo sin duplicar identidad');
    $a(!empty(A::vincularPreparacion('restaurante',(int)$sub['id'],$vinculado,true)['reintento']),'Vinculación repetida idempotente');
    $no(fn()=>$db->execute_query('UPDATE subrecetas SET rendimiento=? WHERE id=?',['1.000',$sub['id']]),'No mantener dos encabezados editables después de vincular');
    $no(fn()=>$db->execute_query('DELETE FROM subreceta_ingredientes WHERE subreceta_id=?',[$sub['id']]),'No mantener dos composiciones editables');
    $no(fn()=>$motor->editarArticulo('global',$vinculado,['unidad'=>$sub['unidad']==='ml'?'g':'ml']),'Unidad de composición publicada protegida');
    // Variantes reales sobre la receta y versiones de elaboraciones.
    $grupos=[['nombre'=>'Complemento','opciones'=>[['nombre'=>'Solo','precio_delta'=>'0.00','predeterminada'=>true,'activo'=>true,'ajustes'=>[]],['nombre'=>'Con crema','precio_delta'=>'5.25','predeterminada'=>false,'activo'=>true,'ajustes'=>[['accion'=>'agregar','tipo'=>'ingrediente','ref_id'=>$crema,'cantidad'=>'10.000']]]]]];
    $vr=Services\Menu\Variantes::guardar($oferta,$grupos,'restaurante');$a(!empty($vr['ok']),'Conservar editor y grupos existentes');
    $opciones=Services\Menu\Variantes::deProducto($oferta,'restaurante');$baseId=(int)$opciones[0]['opciones'][0]['id'];$cremaId=(int)$opciones[0]['opciones'][1]['id'];
    $r=Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>1,'variantes'=>[$cremaId]]],'comanda_mixta_variante_m2','restaurante');$a(!empty($r['ok']),'Variante de servicio consume complemento');
    $a($saldo($crema)==='190.000','Consumo de crema adicional exacto');$a($db->execute_query('SELECT precio FROM ticket_items WHERE id=?',[$r['item_ids'][0]])->fetch_row()[0]==='105.25','Delta de precio exacto');
    $no(fn()=>Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>1,'variantes'=>[$baseId,$cremaId]]],'comanda_grupo_excluyente','restaurante'),'Grupo excluyente validado en servidor');
    $no(fn()=>Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>1,'variantes'=>[999999]]],'comanda_variante_ajena_1','restaurante'),'Opción ajena rechazada');
    $db->execute_query('UPDATE producto_variantes SET activo=0 WHERE id=?',[$cremaId]);
    $no(fn()=>Comercial::enviarComanda($ticket,[['oferta_id'=>$oferta,'cantidad'=>1,'variantes'=>[$cremaId]]],'comanda_variante_inactiva','restaurante'),'Opción inactiva rechazada');
    // Global publica una elaboración compartida sin seleccionar ningún almacén.
    A::configurar('global',$masa,['componente'=>1,'elaborable'=>1,'almacenable'=>0],0);
    $g=['rendimiento'=>'100.000','unidad'=>'g','componentes'=>[['articulo_id'=>1001,'cantidad'=>'200.000','unidad'=>'g','modalidad'=>'almacenado']]];$prev=A::prever('global',$masa,$g);$g['huella']=$prev['huella'];
    $r=A::publicar('global',$masa,$g,1,'receta_articulo_global_m2',true);$a(!empty($r['ok']),'Publicación Global con revisión y huella');
    $hist=A::cargarReceta((int)$r['version_id'],C::unidad('panaderia'));$a(!empty($hist['global']),'Receta Global compartida sin inventario privado');
    $a(!method_exists(Services\Menu\Ofertas::class,'crear'),'M2 no expone un escritor para asociar ofertas entre negocios.');
    $a(!class_exists('Services\Menu\PresentacionesOferta'),'Presentaciones retiradas: un platillo tiene una sola receta.');
    foreach(['oferta_presentaciones','presentacion_versiones','presentacion_componentes','presentacion_estandares'] as $t)$a($db->query("SHOW TABLES LIKE '{$t}'")->num_rows===0,"Sin tabla {$t}.");
    $a((int)$db->execute_query('SELECT COUNT(*) FROM receta_origen_casa')->fetch_row()[0]>0,'Los registros heredados de recetas siguen presentes mientras M2 opera.');
    // Escenarios culinarios reales del modelo, exclusivamente de resolución.
    $movimientosAntes=(int)$db->query('SELECT COUNT(*) FROM movimientos_inventario')->fetch_row()[0];
    $publicar=static function(int $id,string $unidad,string $rendimiento,array $componentes,string $clave)use($a){$rev=(int)A::ficha('restaurante',$id)['configuracion']['revision'];$r=A::publicar('restaurante',$id,['rendimiento'=>$rendimiento,'unidad'=>$unidad,'componentes'=>$componentes],$rev,$clave,true);$a(!empty($r['ok']),'Publicar escenario '.$clave);return (int)$r['version_id'];};
    $node=static fn($id,$q,$unit,$version=null)=>['articulo_id'=>$id,'cantidad'=>$q,'unidad'=>$unit,'modalidad'=>$version?'desglosar':'almacenado','version_receta_id'=>$version];
    $loadA=static fn($id)=>A::cargarArticulo($id,2);$loadR=static fn($id)=>A::cargarReceta($id,2);$resolver=static fn($roots)=>Services\Inventory\ResolucionArticulos::resolver($roots,2,$loadA,$loadR,[],false);
    $avena=$nuevo('Leche de avena M2','ml','0.0300');$cafe=$nuevo('Café al momento M2','pza','0.0000');$vc=$publicar($cafe,'pza','1.000',[$node(1003,'18.000','g'),$node(1002,'120.000','ml')],'receta_cafe_variante_m2_1');
    $cafes=Services\Inventory\ResolucionArticulos::aplicarVariantes([$node($cafe,'1.000','pza',$vc)],[['accion'=>'sustituir','articulo_id'=>1002,'cantidad'=>'120.000','unidad'=>'ml','nuevo'=>$node($avena,'120.000','ml')]],2,$loadA,$loadR);$pc=$resolver($cafes);$a(in_array($avena,array_column($pc['lineas'],'articulo_id'),true)&&!in_array(1002,array_column($pc['lineas'],'articulo_id'),true),'Café cambia leche al preparar, sin consumir ambas');
    $papa=$nuevo('Papa M2','g','0.0100');$aceite=$nuevo('Aceite M2','ml','0.0200');$sal=$nuevo('Sal M2','g','0.0100');$lechuga=$nuevo('Lechuga M2','g','0.0100');$carne=$nuevo('Arrachera M2','g','0.1000');$papas=$nuevo('Papas preparadas M2','g','0.0000');$ensalada=$nuevo('Ensalada preparada M2','g','0.0000');$platillo=$nuevo('Plato de arrachera M2','pza','0.0000');
    $vp=$publicar($papas,'g','100.000',[$node($papa,'120.000','g'),$node($aceite,'10.000','ml'),$node($sal,'1.000','g')],'receta_papas_m2_0001');$ve=$publicar($ensalada,'g','100.000',[$node($lechuga,'100.000','g')],'receta_ensalada_m2_001');$va=$publicar($platillo,'pza','1.000',[$node($carne,'200.000','g'),$node($papas,'100.000','g',$vp)],'receta_arrachera_m2_01');
    $arrachera=Services\Inventory\ResolucionArticulos::aplicarVariantes([$node($platillo,'1.000','pza',$va)],[['accion'=>'sustituir','articulo_id'=>$papas,'cantidad'=>'100.000','unidad'=>'g','nuevo'=>$node($ensalada,'100.000','g',$ve)]],2,$loadA,$loadR);$plan=$resolver($arrachera);$a(in_array($lechuga,array_column($plan['lineas'],'articulo_id'),true)&&!in_array($papa,array_column($plan['lineas'],'articulo_id'),true),'Arrachera sustituye preparación y conserva su versión de elaboración');
    $plan=$resolver([$node($papas,'100.000','g')]);$a(count($plan['lineas'])===1&&$plan['lineas'][0]['articulo_id']===$papas,'Preparación almacenada detiene su desglose');
    $croissant=$nuevo('Croissant terminado M2','pza','0.0000');$vcr=$publicar($croissant,'pza','12.000',[$node(1001,'600.000','g')],'receta_croissant_m2_01');$mix=$resolver([$node($croissant,'1.000','pza'),$node($crema,'20.000','g')]);$a(count($mix['lineas'])===2&&!in_array(1001,array_column($mix['lineas'],'articulo_id'),true),'Croissant con crema consume pieza y complemento sin harina de producción');
    $no(fn()=>Services\Inventory\ResolucionArticulos::aplicarVariantes([$node($croissant,'1.000','pza')],[['accion'=>'quitar','articulo_id'=>1001,'cantidad'=>'20.000','unidad'=>'g']],2,$loadA,$loadR),'No cambiar relleno o ingredientes después de fabricar');
    $cocina=$nuevo('Platillo con vino M2','pza','0.0000');$vv=$publicar($cocina,'pza','1.000',[$node($vino,'80.000','ml')],'receta_vino_culinario_m2');$pv=$resolver([$node($cocina,'1.000','pza',$vv)]);$a($pv['lineas'][0]['articulo_id']===$vino&&$pv['lineas'][0]['cantidad']==='80.000','Vino como ingrediente no abre botella ni ejecuta su elaboración');
    $a((int)$db->query('SELECT COUNT(*) FROM movimientos_inventario')->fetch_row()[0]===$movimientosAntes,'Escenarios de preparación no simulan producción ni generan existencias');
    $race=$nuevo('Elaboración concurrente M2','g','0.0000');$rawRace=['rendimiento'=>'1.000','unidad'=>'g','componentes'=>[$node(1001,'1.000','g')]];$resultado=m12Carrera($db,'articulo_race',['restaurante',$race,$rawRace,1,'publicar_articulo_race_m2',true]);$a(count(array_filter($resultado,static fn($r)=>!empty($r['ok'])))===1,'Dos procesos con la misma revisión tienen un único ganador');$a((int)$db->execute_query('SELECT COUNT(*) FROM articulo_recetas WHERE articulo_id=?',[$race])->fetch_row()[0]===1,'Sin versiones parciales por concurrencia');
    // Lectura, edición parcial, IDs cruzados y revocación inmediata.
    $super=$_SESSION['id'];
    $lector=FixtureAutorizacion3B::usuario($db,'m2_lector',['restaurante'=>['permisos'=>['productos'=>'ver','menu'=>'ver']]]);
    $_SESSION['id']=$lector['id'];$a(A::ficha('restaurante',$masa)['articulo']['id']===$masa,'Lectura autorizada');
    $no(fn()=>A::configurar('restaurante',$masa,['elaborable'=>0],2),'Lectura no concede edición');$no(fn()=>A::ficha('panaderia',$masa),'Aislamiento de recetas por unidad');
    $editor=FixtureAutorizacion3B::usuario($db,'m2_editor',['restaurante'=>['permisos'=>['productos'=>'editar','menu'=>'ver']]]);$_SESSION['id']=$editor['id'];
    $no(fn()=>A::configurar('restaurante',$masa,['almacenable'=>0],2),'Editar receta no concede inventario');
    $precio=$db->execute_query('SELECT precio FROM ofertas_producto WHERE id=?',[$oferta])->fetch_row()[0];
    $a(!empty(RecetasOferta::guardar('restaurante',$oferta,$copa('120.000'))['ok'])&&$db->execute_query('SELECT precio FROM ofertas_producto WHERE id=?',[$oferta])->fetch_row()[0]===$precio,'Editar receta no concede ni toca precio');
    $db->execute_query('DELETE FROM usuario_unidad_permisos WHERE usuario_id=?',[$editor['id']]);$no(fn()=>A::ficha('restaurante',$masa),'Revocación efectiva sin nuevo login');$_SESSION['id']=$super;
    $a((int)$db->query('SELECT COUNT(*) FROM productos WHERE id<1000')->fetch_row()[0]===112,'112 productos preservados');
    foreach($legacyTables as $t)$a($hash($t)===$legacyBefore[$t],"M2 no modifica el histórico de {$t}.");
},'M2');
