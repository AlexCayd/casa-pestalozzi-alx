<?php
declare(strict_types=1);

require __DIR__ . '/soporte-m12.php';

/** @return array{unidad_id:int,categoria_id:int,area_id:int} */
function a3Destino(mysqli $db, string $ctx): array
{
    $fila = $db->execute_query(
        'SELECT u.id unidad_id,c.id categoria_id,a.id area_id
         FROM unidades u JOIN categorias c ON c.unidad_id=u.id AND c.activo=1
         JOIN areas_produccion a ON a.unidad_id=u.id
         WHERE u.slug=? ORDER BY c.id,a.id LIMIT 1', [$ctx]
    )->fetch_assoc();
    if (!$fila) throw new RuntimeException("Falta una categoría o área activa de {$ctx}.");
    return array_map('intval', $fila);
}

/** @return array{producto_id:int,oferta_id:int} */
function a3Crear(string $ctx, string $nombre, string $descripcion, ?string $img, array $destino): array
{
    $producto = new Model\Producto();
    $producto->sincronizar(['nombre'=>$nombre,'descripcion'=>$descripcion,'precio'=>'28.50','categoria_id'=>$destino['categoria_id'],'area_id'=>$destino['area_id'],'activo'=>1]);
    $producto->img = $img;
    $producto->tipo_venta = 'preparado'; // M3: el alta exige tipo de venta (§16).
    $resultado = Services\Security\ContextoNegocio::en($ctx, static fn() => $producto->crear());
    $ofertaId = (int) ($resultado['id'] ?? 0);
    $relacion = $ofertaId ? Model\ActiveRecord::getDB()->execute_query('SELECT producto_id FROM ofertas_producto WHERE id=?', [$ofertaId])->fetch_row() : null;
    return ['producto_id'=>(int)($relacion[0]??0),'oferta_id'=>$ofertaId];
}

function a3Editar(string $ctx, int $ofertaId, string $nombre, ?string $descripcion, ?string $img, ?string $precio=null, ?int $activo=null): bool
{
    return Services\Security\ContextoNegocio::en($ctx, static function () use ($ofertaId,$nombre,$descripcion,$img,$precio,$activo): bool {
        $producto = Model\Producto::find($ofertaId);
        if (!$producto) return false;
        $producto->nombre=$nombre; $producto->descripcion=$descripcion; $producto->img=$img;
        if ($precio!==null) $producto->precio=$precio;
        if ($activo!==null) $producto->activo=$activo;
        return (bool)$producto->actualizar();
    });
}

/** @return array<int,array{nombre:string,descripcion:string,img:?string}> */
function a3Comerciales(mysqli $db, array $ofertas): array
{
    if (!$ofertas) return [];
    $placeholders=implode(',',array_fill(0,count($ofertas),'?'));
    $rows=$db->execute_query("SELECT oferta_id,nombre,descripcion,img FROM oferta_datos_comerciales WHERE oferta_id IN ({$placeholders}) ORDER BY oferta_id",array_values($ofertas))->fetch_all(MYSQLI_ASSOC);
    $out=[];foreach($rows as $row)$out[(int)$row['oferta_id']]=['nombre'=>$row['nombre'],'descripcion'=>$row['descripcion'],'img'=>$row['img']];
    return $out;
}

function a3CrearTicketHistorico(mysqli $db, int $ofertaId): array
{
    $row=$db->execute_query(
        'SELECT o.id,o.producto_id,o.unidad_id,o.categoria_id,o.area_id,o.precio,p.nombre,c.nombre categoria,a.nombre area
         FROM ofertas_producto o JOIN productos_oferta p ON p.oferta_id=o.id
         JOIN categorias c ON c.id=o.categoria_id AND c.unidad_id=o.unidad_id
         JOIN areas_produccion a ON a.id=o.area_id AND a.unidad_id=o.unidad_id WHERE o.id=?',[$ofertaId]
    )->fetch_assoc();
    if(!$row)throw new RuntimeException('No se pudo preparar el ticket histórico de prueba.');
    $db->execute_query("INSERT INTO tickets(unidad_id,unidad_tipo,estado) VALUES (?, 'negocio','cerrado')",[(int)$row['unidad_id']]);
    $ticket=(int)$db->insert_id;
    $db->execute_query(
        'INSERT INTO ticket_items(unidad_id,ticket_id,oferta_id,producto_id,nombre,precio,categoria,categoria_id,area_id,area_nombre)
         VALUES (?,?,?,?,?,?,?,?,?,?)',
        [(int)$row['unidad_id'],$ticket,(int)$row['id'],(int)$row['producto_id'],$row['nombre'],$row['precio'],$row['categoria'],(int)$row['categoria_id'],(int)$row['area_id'],$row['area']]
    );
    return $db->execute_query('SELECT id,ticket_id,unidad_id,oferta_id,producto_id,nombre,precio FROM ticket_items WHERE ticket_id=?',[$ticket])->fetch_assoc();
}

function a3BuscarDish(array $grupos, string $nombre): ?array
{
    foreach($grupos as $grupo)foreach($grupo['dishes']??[] as $dish)if(($dish['n']??null)===$nombre)return $dish;
    return null;
}

m12Pruebas(static function (mysqli $db, string $root, callable $afirmar): void {
    $superadminId=(int)$_SESSION['id'];
    $sufijo=bin2hex(random_bytes(5));
    $rest=a3Destino($db,'restaurante');$pan=a3Destino($db,'panaderia');
    $legacyTables=['producto_estandares','producto_publicaciones','oferta_personalizaciones','producto_cambios_locales','recetas_casa','receta_casa_versiones','receta_casa_componentes','receta_origen_casa','presentacion_estandares'];
    $legacyAntes=[];foreach($legacyTables as $tabla)$legacyAntes[$tabla]=$db->query("SELECT * FROM {$tabla} ORDER BY 1")->fetch_all(MYSQLI_ASSOC);

    // A1/A3 viven en ddl.sql: una instalación nueva ya lee los datos propios de
    // cada oferta. No hay migración que aplicar ni proyección M1.2 que comparar.
    $afirmar(!is_dir($root.'/database/actualizaciones'),'A1/A3 sin migración aparte: el esquema está en ddl.sql.');
    $afirmar(Services\Menu\DatosComercialesOferta::a3Activa(),'La instalación nueva trae el marcador A3.');
    $afirmar(!method_exists(Services\Menu\DatosComercialesOferta::class,'sincronizarOfertaLegacy'),'A3 no expone el sincronizador de compatibilidad A2.');
    $afirmar($db->query('SELECT COUNT(*) FROM ofertas_producto o LEFT JOIN oferta_datos_comerciales d ON d.oferta_id=o.id WHERE d.oferta_id IS NULL')->fetch_row()[0]==0,'Cada oferta de deploy.sql y development.sql cuenta con datos comerciales.');
    $afirmar($db->query('SELECT COUNT(*) FROM oferta_datos_comerciales d LEFT JOIN ofertas_producto o ON o.id=d.oferta_id WHERE o.id IS NULL')->fetch_row()[0]==0,'No hay filas locales huérfanas.');
    $tiposVista=$db->query("SELECT COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='productos_oferta' ORDER BY ORDINAL_POSITION")->fetch_all(MYSQLI_ASSOC);
    $afirmar(array_column($tiposVista,'COLUMN_NAME')===['id','oferta_id','created_at','updated_at','nombre','descripcion','img']&&array_slice(array_column($tiposVista,'DATA_TYPE'),4)===['longtext','longtext','longtext'],'La vista conserva nombres, orden y tipos LONGTEXT del contrato de lectura: '.json_encode($tiposVista));
    $vistaLocal=$db->query('SELECT img FROM productos_oferta WHERE oferta_id=1207')->fetch_row()[0];
    $afirmar($vistaLocal==='build/images/panaderia-vitrina.webp'&&$vistaLocal!==$db->query('SELECT img FROM productos WHERE id=1207')->fetch_row()[0],'Los fixtures conservan la foto local de la Focaccia de Panadería.');
    $casos=['instalación nueva con datos comerciales por oferta y contrato de vista'];

    $standalone=a3Crear('panaderia','A3 Panadería '.$sufijo,'Producto nuevo Panadería',null,$pan);
    $afirmar($standalone['producto_id']>0&&$standalone['oferta_id']>0,'Crear un producto local desde Panadería inicializa su oferta.');
    $filaNueva=$db->execute_query('SELECT nombre,descripcion,img FROM oferta_datos_comerciales WHERE oferta_id=?',[$standalone['oferta_id']])->fetch_assoc();
    $afirmar($filaNueva===['nombre'=>'A3 Panadería '.$sufijo,'descripcion'=>'Producto nuevo Panadería','img'=>null],'La creación conserva imagen NULL y crea datos comerciales antes del commit.');

    $shared=a3Crear('restaurante','A3 Compartido '.$sufijo,'Identidad técnica original', 'build/images/a3-original.webp',$rest);
    // Fixture de fila cruzada heredada: A4 conserva su lectura, pero ya no ofrece
    // un escritor operativo para crear asociaciones entre negocios.
    $db->execute_query('INSERT INTO ofertas_producto(producto_id,unidad_id,categoria_id,precio,area_id,activo) VALUES(?,?,?,?,?,1)',[$shared['producto_id'],$pan['unidad_id'],$pan['categoria_id'],'28.50',$pan['area_id']]);
    $ofertaPan=(int)$db->insert_id;$ofertaRest=$shared['oferta_id'];
    $db->execute_query('INSERT INTO oferta_datos_comerciales(oferta_id,nombre,descripcion,img) VALUES(?,?,?,?)',[$ofertaPan,'A3 Compartido '.$sufijo,'Identidad técnica original','build/images/a3-original.webp']);
    $afirmar($ofertaPan>0,'Prepara una asociación comercial histórica compartida para verificar preservación A3/A4.');
    $relaciones=$db->execute_query('SELECT id,producto_id,unidad_id FROM ofertas_producto WHERE id IN (?,?) ORDER BY id',[$ofertaRest,$ofertaPan])->fetch_all(MYSQLI_ASSOC);
    $afirmar(count($relaciones)===2&&(int)$relaciones[0]['producto_id']===$shared['producto_id']&&(int)$relaciones[1]['producto_id']===$shared['producto_id'],'Ambas ofertas conservan producto_id y sus IDs propios.');
    $afirmar($db->execute_query('SELECT nombre FROM productos WHERE id=?',[$shared['producto_id']])->fetch_row()[0]==='A3 Compartido '.$sufijo,'La identidad técnica queda intacta al crear ofertas.');

    $ticketCompartido=a3CrearTicketHistorico($db,$ofertaRest);
    $usuarioLocal=FixtureAutorizacion3B::usuario($db,'a3_local',['restaurante'=>['permisos'=>['menu'=>'editar']]]);
    $_SESSION['id']=$usuarioLocal['id'];
    try {
        $edicionRest=a3Editar('restaurante',$ofertaRest,'A3 Restaurante local '.$sufijo,'Descripción solo Restaurante',null,'31.25',0);
        $cruce=Services\Security\ContextoNegocio::en('restaurante',static function()use($ofertaRest,$ofertaPan):bool{
            $p=Model\Producto::find($ofertaRest);if(!$p)return false;$p->id=$p->oferta_id=$ofertaPan;$p->nombre='Cruce prohibido';return (bool)$p->actualizar();
        });
    } finally { $_SESSION['id']=$superadminId; }
    $afirmar($edicionRest,'Restaurante edita nombre, descripción, imagen NULL, precio y disponibilidad sin facultad Global.');
    $afirmar(!$cruce,'El usuario limitado a Restaurante edita sin facultad Global.');
    $datosCompartidos=a3Comerciales($db,[$ofertaRest,$ofertaPan]);
    $afirmar($datosCompartidos[$ofertaRest]===['nombre'=>'A3 Restaurante local '.$sufijo,'descripcion'=>'Descripción solo Restaurante','img'=>null],'La edición local cambia nombre, descripción e imagen NULL de Restaurante.');
    $afirmar($datosCompartidos[$ofertaPan]===['nombre'=>'A3 Compartido '.$sufijo,'descripcion'=>'Identidad técnica original','img'=>'build/images/a3-original.webp'],'La oferta Panadería conserva sus propios datos comerciales.');
    $comercial=$db->execute_query('SELECT nombre,descripcion,img FROM productos WHERE id=?',[$shared['producto_id']])->fetch_assoc();
    $afirmar($comercial===['nombre'=>'A3 Compartido '.$sufijo,'descripcion'=>'Identidad técnica original','img'=>'build/images/a3-original.webp'],'La edición local no actualiza la identidad técnica compartida.');
    $precios=$db->execute_query('SELECT id,precio,activo FROM ofertas_producto WHERE id IN (?,?) ORDER BY id',[$ofertaRest,$ofertaPan])->fetch_all(MYSQLI_ASSOC);
    $afirmar($precios[0]['precio']==='31.25'&&(int)$precios[0]['activo']===0&&$precios[1]['precio']==='28.50'&&(int)$precios[1]['activo']===1,'Precio y disponibilidad permanecen propios de cada oferta.');
    $afirmar((int)$ticketCompartido['oferta_id']===$ofertaRest&&(int)$ticketCompartido['producto_id']===$shared['producto_id'],'El ticket conserva las claves compuestas de su oferta.');

    $afirmar(!$cruce&&$db->execute_query('SELECT nombre FROM oferta_datos_comerciales WHERE oferta_id=?',[$ofertaPan])->fetch_row()[0]==='A3 Compartido '.$sufijo,'Se rechaza una edición cruzada desde el contexto equivocado.');

    // Un fallo en la tabla fuente hace fallar la edición completa sin alterar filas locales ni precio.
    $db->query("CREATE TRIGGER trg_a3_falla_datos BEFORE UPDATE ON oferta_datos_comerciales FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fallo A3 intencional'");
    try { $rollback=!a3Editar('restaurante',$ofertaRest,'A3 debe revertirse','Cambio que no debe quedar','build/images/a3-no.webp','33.00',1); }
    finally { $db->query('DROP TRIGGER trg_a3_falla_datos'); }
    $afirmar($rollback,'Un error de escritura comercial provoca rollback de la edición.');
    $persistido=$db->execute_query('SELECT d.nombre,d.descripcion,d.img,o.precio,o.activo FROM oferta_datos_comerciales d JOIN ofertas_producto o ON o.id=d.oferta_id WHERE d.oferta_id=?',[$ofertaRest])->fetch_assoc();
    $afirmar($persistido===['nombre'=>'A3 Restaurante local '.$sufijo,'descripcion'=>'Descripción solo Restaurante','img'=>null,'precio'=>'31.25','activo'=>0],'El rollback deja intactos los datos comerciales y operativos anteriores.');

    $reactivada=a3Editar('restaurante',$ofertaRest,'A3 Restaurante local '.$sufijo,'Descripción solo Restaurante',null,'31.25',1);
    $afirmar($reactivada,'Restaurante vuelve a habilitar su oferta sin tocar Panadería.');
    $admin=Services\Security\ContextoNegocio::en('restaurante',static fn()=>Model\Producto::find($ofertaRest));
    $afirmar($admin&&$admin->nombre==='A3 Restaurante local '.$sufijo&&$admin->descripcion==='Descripción solo Restaurante'&&$admin->img===null,'El menú administrativo devuelve los datos propios de Restaurante.');
    $carta=a3BuscarDish(Services\Menu\Carta::publica(), 'A3 Restaurante local '.$sufijo);
    $afirmar($carta!==null&&$carta['d']==='Descripción solo Restaurante'&&$carta['img']===null,'La carta pública devuelve descripción local e imagen NULL.');
    $pdf=Services\Security\ContextoNegocio::en('restaurante',static fn()=>Services\Menu\MenuPdf::datosAdministrativos('restaurante','comida'));
    $pdfNombres=[];foreach($pdf['categorias'] as $grupo)foreach($grupo['platillos'] as $platillo)$pdfNombres[]=$platillo->nombre;
    $afirmar(in_array('A3 Restaurante local '.$sufijo,$pdfNombres,true),'El PDF administrativo imprime el nombre local de Restaurante.');
    $pos=Services\Security\ContextoNegocio::en('restaurante',static fn()=>Services\Menu\Carta::paraPos());
    $posNombres=[];foreach($pos as $grupo)foreach($grupo['dishes'] as $dish)$posNombres[]=$dish['n'];
    $afirmar(in_array('A3 Restaurante local '.$sufijo,$posNombres,true),'El catálogo POS muestra el nombre comercial local.');
    $ticketActual=$db->execute_query('SELECT id,ticket_id,unidad_id,oferta_id,producto_id,nombre,precio FROM ticket_items WHERE id=?',[(int)$ticketCompartido['id']])->fetch_assoc();
    $afirmar($ticketActual===$ticketCompartido,'Editar una oferta no reescribe snapshots históricos de tickets.');
    $casos[]='creación, independencia por negocio, permisos, rollback y lectores administrativo/público/PDF/POS';

    $afirmar(!class_exists(Services\Menu\ProductosCasa::class)&&!class_exists(Services\Menu\CatalogoComercial::class),'Los servicios de publicación comercial ya no forman parte del runtime.');
    foreach($legacyTables as $tabla)$afirmar($db->query("SELECT * FROM {$tabla} ORDER BY 1")->fetch_all(MYSQLI_ASSOC)===$legacyAntes[$tabla],"Las ediciones A3 no tocan las filas históricas de {$tabla}.");
    $casos[]='A3 activa la fuente local y mantiene los registros comerciales históricos sin escritores operativos';

    // La vista sólo proyecta la fila local, también después de las ediciones.
    foreach(['nombre','descripcion','img'] as $campo){
        $columnasPermitidas=['nombre'=>'nombre','descripcion'=>'descripcion','img'=>'img'];$col=$columnasPermitidas[$campo];
        $diff=$db->query("SELECT COUNT(*) FROM productos_oferta v JOIN oferta_datos_comerciales d ON d.oferta_id=v.oferta_id WHERE NOT (CAST(v.{$col} AS BINARY) <=> CAST(d.{$col} AS BINARY))")->fetch_row()[0];
        $afirmar((int)$diff===0,"La vista A3 coincide con oferta_datos_comerciales para {$campo} después de las ediciones.");
    }
    $afirmar($db->query('SELECT COUNT(*) FROM oferta_datos_comerciales d LEFT JOIN ofertas_producto o ON o.id=d.oferta_id WHERE o.id IS NULL')->fetch_row()[0]==0,'Las filas locales conservan integridad referencial después de las ediciones.');
    echo 'A3 casos: '.implode('; ',$casos)."\n";
},'A3');
