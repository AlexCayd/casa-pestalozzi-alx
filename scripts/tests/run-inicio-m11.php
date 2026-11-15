<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use Services\Security\InicioAdministrativo;
$n=0;$a=static function(bool $ok,string $m)use(&$n):void{if(!$ok)throw new RuntimeException($m);$n++;};
$p=['activo'=>true,'ambitos'=>['global'=>['permisos'=>['menu'=>'ver'],'facultades'=>[]],'panaderia'=>['permisos'=>['menu'=>'editar','inventario'=>'ver'],'facultades'=>[]]]];
$global=InicioAdministrativo::preparar($p,'global','contrasena');
$a(array_column($global['seccionesInicio'],'titulo')===['Negocios','Administración','Menús'],'Tres secciones Global');
$a(count($global['seccionesInicio'][0]['tarjetas'])===1,'Solo negocios autorizados');
$a($global['seccionesInicio'][0]['tarjetas'][0]['ruta']==='/admin/contexto?contexto=panaderia','Cambio por mecanismo existente');
$a($global['seccionesInicio'][1]['tarjetas']===[],'Global no muestra el Menú comercial retirado.');
$p['ambitos']['global']['permisos']=['menu'=>'ver','inventario'=>'ver'];
$global=InicioAdministrativo::preparar($p,'global','contrasena');
$adminGlobal=array_column($global['seccionesInicio'][1]['tarjetas'],'ruta');
$a(count($adminGlobal)===2,'Global conserva Inventario y transferencias sin adquirir permisos locales.');
$a($adminGlobal===['/admin/global/almacenes','/admin/global/almacenes?vista=transferencias'],'Global presenta únicamente los módulos transversales autorizados.');
$pan=InicioAdministrativo::preparar($p,'panaderia','contrasena');
$routes=array_column($pan['seccionesInicio'][0]['tarjetas'],'ruta');
$a(in_array('/admin/panaderia/menu',$routes,true),'Menú propio');
$a(in_array('/admin/panaderia/almacenes?vista=transferencias',$routes,true),'Transferencias usa recorrido existente');
// Con Menú se ofrece la vitrina de la caja; la caja misma sólo con su permiso de piso.
$a(in_array('/admin/panaderia/menu/vitrina',$routes,true),'Vitrina de la caja con permiso de Menú');
$a(count($routes)===4 && !in_array('/panaderia/caja',$routes,true),'Sin caja sin permiso de piso ni recetas pendientes');
$conCaja=$p;$conCaja['ambitos']['panaderia']['permisos']['pdv']='operar';
$a(in_array('/panaderia/caja',array_column(InicioAdministrativo::preparar($conCaja,'panaderia','contrasena')['seccionesInicio'][0]['tarjetas'],'ruta'),true),'Caja con permiso de piso');
$p['activo']=false;$empty=InicioAdministrativo::preparar($p,'panaderia','contrasena');
$a($empty['seccionesInicio'][0]['tarjetas']===[],'Revocación de cuenta');
$p['activo']=true;$nip=InicioAdministrativo::preparar($p,'panaderia','nip');
$a($nip['seccionesInicio'][0]['tarjetas']===[],'NIP no abre panel');
$catalogo=\Services\Security\PermisosUsuario::catalogo('restaurante');
$todos=[];foreach($catalogo as $mod=>$def)$todos[$mod]=$def['operativo']?'operar':'editar';
$p=['activo'=>true,'ambitos'=>['restaurante'=>['permisos'=>$todos,'facultades'=>['usuarios.gestionar']]]];
$rest=InicioAdministrativo::preparar($p,'restaurante','contrasena');
$cards=$rest['seccionesInicio'][0]['tarjetas'];
$a(count($cards)===15,'Restaurante: quince módulos existentes, sin acceso ficticio a roles o mapa');
$a(array_column($cards,'ruta')===array_values(array_map(static fn($d)=>$d['ruta'],array_diff_key($catalogo,['reservations_map'=>true]))),'Rutas del catálogo de permisos vigente');
$a($cards[3]['icono']==='products','Recetas usa el mismo SVG del sidebar');
$p['ambitos']['restaurante']['permisos']=['menu'=>'ver'];
$rest=InicioAdministrativo::preparar($p,'restaurante','contrasena');
$a(array_column($rest['seccionesInicio'][0]['tarjetas'],'ruta')===['/admin/menu'],'Inicio sin Analíticas no redirige ni amplía permisos');
$p['ambitos']['restaurante']['permisos']=['pdv'=>'operar'];
$rest=InicioAdministrativo::preparar($p,'restaurante','nip');
$a($rest['seccionesInicio'][0]['tarjetas']===[],'NIP exclusivamente operativo no obtiene tarjetas administrativas');
$a(\Services\Security\Contextos::inicio('restaurante')==='/admin','Selector de contexto apunta al Home Restaurante');
// El inicio ordena por frecuencia sin cambiar qué se ve: el piso primero y la
// configuración al final; lo que no es un módulo (negocios, cartas PDF) detrás.
$p=['activo'=>true,'ambitos'=>['restaurante'=>['permisos'=>$todos,'facultades'=>['usuarios.gestionar']]]];
$todas=InicioAdministrativo::preparar($p,'restaurante','contrasena')['seccionesInicio'][0]['tarjetas'];
$ordenadas=array_column(InicioAdministrativo::porFrecuencia($todas),'modulo');
$a(count($ordenadas)===15 && $ordenadas[0]==='pdv' && end($ordenadas)==='printers','Frecuencia: Punto de venta primero e Impresoras al final, sin perder tarjetas');
$a(array_search('menu',$ordenadas,true)<array_search('configuration',$ordenadas,true),'Frecuencia: el Menú antes que la Configuración');
$a(array_map(static fn($t)=>$t['modulo']??$t['titulo'],InicioAdministrativo::porFrecuencia([['titulo'=>'Negocio'],['modulo'=>'users'],['modulo'=>'inventario'],['titulo'=>'Carta']]))===['inventario','users','Negocio','Carta'],'Frecuencia: lo que no es módulo conserva su orden detrás');
$a(InicioAdministrativo::GRUPO_MODULO['vitrina']==='carta','La vitrina de la caja va con la carta, no con el sistema');
// Personal: lo último visitado primero; lo nunca abierto, por frecuencia.
$recientes=['configuration'=>'2026-11-07 10:00:00.000','menu'=>'2026-11-07 12:30:00.500','inventario'=>'2026-11-06 09:00:00.000','retirado'=>'2026-11-07 13:00:00.000'];
$personal=array_column(InicioAdministrativo::ordenar($todas,$recientes),'modulo');
$a(array_slice($personal,0,3)===['menu','configuration','inventario'],'Recientes: del más nuevo al más viejo');
$a($personal[3]==='pdv' && count($personal)===15 && end($personal)==='printers','Recientes: el resto conserva el orden por frecuencia, sin perder ni sumar tarjetas');
$a(!in_array('retirado',$personal,true),'Una visita a un módulo que el perfil no autoriza no hace aparecer nada');
$a(array_column(InicioAdministrativo::ordenar($todas,[]),'modulo')===$ordenadas,'Sin visitas, el orden es el de frecuencia');
$a(array_map(static fn($t)=>$t['modulo']??$t['titulo'],InicioAdministrativo::ordenar([['titulo'=>'Negocio'],['modulo'=>'users'],['modulo'=>'inventario']],['users'=>'2026-11-07 08:00:00.000']))===['users','inventario','Negocio'],'Recientes: lo que no es módulo sigue detrás');
// Qué página cuenta como visita a qué tesela.
$v=static fn(string $ctx,string $url,array $q=[]):?string=>\Services\Security\VisitasModulos::moduloDe($ctx,$url,$q,\Services\Security\Permisos::clasificarDirecto($url)['modulos']??[]);
$a($v('panaderia','/panaderia/caja')==='pdv','Visita: la caja de Panadería es su Punto de venta');
$a($v('panaderia','/admin/panaderia/menu/vitrina')==='vitrina' && $v('panaderia','/admin/panaderia/menu')==='menu','Visita: la vitrina de la caja no es el Menú');
$a($v('restaurante','/admin/almacenes',['vista'=>'transferencias'])==='transferencias' && $v('restaurante','/admin/almacenes')==='inventario','Visita: Transferencias se distingue de Almacenes');
$a($v('restaurante','/punto-de-venta')==='pdv' && $v('restaurante','/area/cocina')==='area' && $v('restaurante','/admin/menu/edit')==='menu' && $v('restaurante','/admin/configuracion/avisos')==='configuration','Visita: subpáginas cuentan para su módulo');
$a($v('restaurante','/admin')===null && $v('global','/admin/global/menus')===null,'Visita: el inicio y las páginas de varios módulos no cuentan');
echo "Inicio M1.1: {$n} comprobaciones OK.\n";
