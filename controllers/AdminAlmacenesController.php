<?php
declare(strict_types=1);
namespace Controllers;

use Classes\Auth;
use MVC\Router;
use Services\Inventory\AdministracionAlmacenes;
use Services\Inventory\Articulos as ArticulosM2;
use Services\Inventory\DirectorioProveedores;
use Services\Inventory\InventarioError;
use Services\Security\AdminCsrfService;
use Services\Security\ContextoNegocio;
use Services\Security\Contextos;

/** Una superficie administrativa compartida; el ámbito efectivo sale de la ruta. */
final class AdminAlmacenesController
{
    public static function index(Router $router): void
    {
        $ctx=ContextoNegocio::slug();
        ContextoNegocio::exigir('inventario','ver',$ctx);
        $base=self::base($ctx);
        $vista=is_string($_GET['vista']??null)?$_GET['vista']:'existencias';
        $alertas=[];$articuloContextual=null;$almacenesDisponiblesAsociacion=[];$almacenesAsociadosActuales=[];$abrirAsociacion=false;$mensajeAsociacion=null;
        if(isset($_GET['asociar'])){
            $asociar=filter_var($_GET['asociar'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$asociar){http_response_code(400);$asociar=null;$mensajeAsociacion='El artículo seleccionado no es válido.';}
            elseif(isset($_GET['articulo_id'])&&(!is_string($_GET['articulo_id'])||(int)$_GET['articulo_id']!==$asociar)){http_response_code(400);$asociar=null;$mensajeAsociacion='El artículo del filtro no coincide con el seleccionado.';}
            else{$_GET['articulo_id']=(string)$asociar;$vista='existencias';}
        }
        if (!in_array($vista,['existencias','almacenes','movimientos','catalogo','transferencias','faltantes'],true) || ($vista==='catalogo'&&$ctx!=='global')) { http_response_code(404); return; }
        if($vista==='catalogo'){
            $q=is_string($_GET['q']??null)?$_GET['q']:'';$volver=\Services\Security\RetornoAdministrativo::autorizado($_GET['volver']??null,$ctx);
            header('Location: '.$base.'/catalogo?'.http_build_query(array_filter(['q'=>$q,'volver'=>$volver])),true,302);return;
        }
        $filtros=[];
        foreach (['q','negocio','almacen_id','articulo_id','desde','hasta','tipo','pagina','transferencia_pagina'] as $campo) if (isset($_GET[$campo]) && $_GET[$campo]!=='') $filtros[$campo]=$_GET[$campo];
        if(array_key_exists('almacen_ids',$_GET) || isset($_GET['seleccion'])) $filtros['almacen_ids']=$_GET['almacen_ids']??[];
        if (isset($_GET['solo_alertas'])) $filtros['solo_alertas']=true;
        $alertas=$_SESSION['_almacenes_flash'][$ctx]??$alertas;
        unset($_SESSION['_almacenes_flash'][$ctx]);
        $datos=['existencias'=>['articulos'=>[],'total'=>0,'pagina'=>1,'por_pagina'=>25], 'almacenes'=>['almacenes'=>[],'total'=>0], 'movimientos'=>['movimientos'=>[],'total'=>0,'pagina'=>1,'por_pagina'=>25], 'catalogo'=>['articulos'=>[],'total'=>0,'pagina'=>1,'por_pagina'=>100], 'opcionesAlmacen'=>[], 'totalOpcionesAlmacen'=>0, 'faltantes'=>[], 'faltantesPendientes'=>0];
        try {
            foreach ($filtros as $campo=>$v) if ($campo!=='almacen_ids' && !is_scalar($v)) throw new InventarioError('FILTRO_INVALIDO','Los filtros no son válidos.');
            $datos=self::servicio()->consultar($ctx,$filtros,$vista);
        } catch (\Throwable $e) {
            http_response_code($e instanceof InventarioError && in_array($e->codigo,['PERMISO_DENEGADO','AMBITO_DENEGADO','RECURSO_NO_ENCONTRADO'],true)?403:422);
            $alertas['error'][]=$e instanceof InventarioError?$e->getMessage():'No se pudo consultar Almacenes.';
            foreach($filtros as $campo=>$valor) if(!is_scalar($valor)) unset($filtros[$campo]);
        }
        $articuloId=filter_var($filtros['articulo_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($articuloId&&isset($datos['catalogo']['articulos'])){
            foreach($datos['catalogo']['articulos'] as $item)if((int)$item['id']===$articuloId){$articuloContextual=$item;break;}
            if($articuloContextual){
                if(!(int)$articuloContextual['activo'])$mensajeAsociacion='El artículo está inactivo y no puede asociarse.';
                $estadoArticulo=ArticulosM2::estadoAdministrativo($ctx,(int)$articuloId);
                $almacenable=(int)($estadoArticulo['configuracion']['almacenable']??$estadoArticulo['efectivo']['almacenable']??0)===1;
                if((int)$articuloContextual['activo']===1&&!$almacenable){$mensajeAsociacion='Este artículo no tiene habilitada la capacidad de almacenamiento y no puede asociarse a un almacén.';$almacenesDisponiblesAsociacion=[];}
                $activosContexto=array_values(array_filter($datos['opcionesAlmacen']??[],static fn($a)=>(string)$a['slug']===$ctx&&(int)$a['activo']===1));
                $opcionesPorId=[];foreach($datos['opcionesAlmacen']??[] as $opcion)$opcionesPorId[(int)$opcion['almacen_id']]=$opcion;
                $relaciones=array_values(array_filter(ArticulosM2::usos($ctx,(int)$articuloId)['asociaciones']??[],static fn($a)=>(string)($a['slug']??'')===$ctx));
                $ids=[];foreach($relaciones as $relacion)$ids[(int)$relacion['id']]=true;
                foreach($relaciones as $relacion){$opcion=$opcionesPorId[(int)$relacion['id']]??null;if((int)$relacion['activo']!==1)$almacenesAsociadosActuales[]=$relacion['nombre'].' (asociación inactiva)';elseif($opcion&&(int)$opcion['activo']!==1)$almacenesAsociadosActuales[]=$relacion['nombre'].' (almacén inactivo)';elseif($opcion)$almacenesAsociadosActuales[]=$relacion['nombre'];}
                // Se ofrece todo almacén activo de los negocios donde el usuario edita y
                // que aún no maneja el artículo, no sólo los del contexto actual (§5).
                $propios=array_values(array_filter(self::servicio()->almacenesEditables((int)$articuloId),static fn($a)=>!$a['asociado']));
                $almacenesDisponiblesAsociacion=$almacenable?$propios:[];
                if(isset($asociar)&&$asociar){
                    if(!(int)$articuloContextual['activo'])$mensajeAsociacion='El artículo está inactivo y no puede asociarse.';
                    elseif(!$almacenable)$mensajeAsociacion='Este artículo no tiene habilitada la capacidad de almacenamiento y no puede asociarse a un almacén.';
                    elseif(!Auth::puede('inventario','editar',$ctx))$mensajeAsociacion='Para asociar artículos necesitas permiso de edición de Almacenes en este contexto.';
                    elseif(!$activosContexto&&!$propios)$mensajeAsociacion='No hay almacenes activos en este contexto. Configura uno antes de asociar el artículo.';
                    elseif(!$propios)$mensajeAsociacion='No hay almacenes activos disponibles para una asociación nueva. Revisa las asociaciones existentes de este artículo.';
                    else $abrirAsociacion=true;
                }
            }elseif(isset($asociar)&&$asociar){http_response_code(404);$mensajeAsociacion='No se encontró el artículo seleccionado.';}
        }
        $perfil=ContextoNegocio::exigir('inventario','ver',$ctx);
        $facultades=$perfil['ambitos'][$ctx]['facultades']??[];
        // El diálogo de Entrada ofrece los proveedores del ámbito; sin edición no hay entrada.
        $proveedoresEntrada=['proveedores'=>[],'porArticulo'=>[]];
        // Negocios donde el usuario edita Almacenes: en ellos puede asociar y dar entrada
        // desde esta pantalla. Cada entrada ofrece los proveedores del dueño del almacén.
        $contextosEditables=[];$proveedoresPorContexto=[];
        foreach(array_keys(Contextos::NOMBRES) as $slug){
            if(!Auth::puede('inventario','editar',$slug))continue;
            $contextosEditables[]=$slug;
            try{$proveedoresPorContexto[$slug]=(new DirectorioProveedores(ContextoNegocio::db(),ContextoNegocio::actorId(),ContextoNegocio::nivelAuth()))->paraEntradas($slug);}
            catch(\Throwable $e){error_log('AdminAlmacenesController::proveedores - '.$e->getMessage());}
        }
        $proveedoresEntrada=$proveedoresPorContexto[$ctx]??$proveedoresEntrada;
        $almacenesEditables=[];
        if($contextosEditables){try{$almacenesEditables=self::servicio()->almacenesEditables();}catch(\Throwable $e){error_log('AdminAlmacenesController::editables - '.$e->getMessage());}}
        // §20: almacén de consumo predeterminado por área (sólo en los negocios que venden).
        $almacenesPorArea=['areas'=>[],'almacenes'=>[]];
        if($ctx!=='global'){try{$almacenesPorArea=\Services\Inventory\AlmacenesConsumo::porArea($ctx);}catch(\Throwable $e){error_log('AdminAlmacenesController::porArea - '.$e->getMessage());}}
        $informeHref=null;$informeAviso=null;$informePeriodoTexto=null;
        if($ctx==='restaurante') {
            try {
                $entradaPeriodo=[];
                foreach (['desde','hasta'] as $campo) if (array_key_exists($campo,$_GET) && $_GET[$campo]!=='') $entradaPeriodo[$campo]=$_GET[$campo];
                $periodoInforme=\Services\Shared\RangoPeriodo::resolverInforme($entradaPeriodo);
                $informeHref='/admin/almacenes/informe.pdf?'.http_build_query(['desde'=>$periodoInforme['start'],'hasta'=>$periodoInforme['end']], '', '&', PHP_QUERY_RFC3986);
                $informePeriodoTexto=$periodoInforme['start'].' a '.$periodoInforme['end'];
            } catch (\InvalidArgumentException $e) {
                $informeAviso='Aplique ambas fechas de un periodo válido de hasta 366 días para generar el informe.';
            }
        }
        AdminController::render('almacenes/index',array_merge($datos,[
            'activeModule'=>'inventario','title'=>'Almacenes','topbarTitle'=>'Almacenes','topbarSection'=>'Almacenes',
            'contextoAlmacenes'=>$ctx,'nombreContexto'=>Contextos::NOMBRES[$ctx], 'base'=>$base,'vista'=>$vista,'filtros'=>$filtros,'alertas'=>$alertas,
            'informeHref'=>$informeHref,'informeAviso'=>$informeAviso,'informePeriodoTexto'=>$informePeriodoTexto,
            'volverContextual'=>\Services\Security\RetornoAdministrativo::autorizado($_GET['volver']??null,$ctx),
            'articuloContextual'=>$articuloContextual,'almacenesDisponiblesAsociacion'=>$almacenesDisponiblesAsociacion,'almacenesAsociadosActuales'=>$almacenesAsociadosActuales,'abrirAsociacion'=>$abrirAsociacion,'mensajeAsociacion'=>$mensajeAsociacion,
            'puedeEditar'=>Auth::puede('inventario','editar',$ctx),
            // Sólo anticipa en la vista que sus transferencias se aplican en un paso; el
            // motor lo vuelve a leer del perfil en cada operación.
            'transferenciasSuper'=>Auth::esSuperAdmin(),
            'puedeCrearAlmacen'=>$ctx==='global'&&Auth::puede('inventario','editar',$ctx)&&in_array('almacenes.crear',$facultades,true),
            'puedeNuevoArticulo'=>Auth::puede('inventario','editar',$ctx)&&Auth::puede('inventario','editar','global')&&in_array('catalogo.editar',$perfil['ambitos']['global']['facultades']??[],true),
            'puedeCatalogo'=>$ctx==='global'&&Auth::puede('inventario','editar',$ctx)&&in_array('catalogo.editar',$facultades,true),
            'contextosEditables'=>$contextosEditables,'almacenesEditables'=>$almacenesEditables,'almacenesPorArea'=>$almacenesPorArea,'proveedoresPorContexto'=>$proveedoresPorContexto,
            'proveedoresEntrada'=>$proveedoresEntrada,'proveedoresUrl'=>self::base($ctx).'/proveedores',
            'csrf'=>self::csrfContexto($ctx), 'styles'=>['/build/css/admin/inventario.css'], 'scripts'=>['/build/js/admin/inventario.js'],
        ]));
    }

    public static function informe(Router $router): void
    {
        try {
            if (!Auth::check() || ContextoNegocio::nivelAuth() !== 'contrasena') {
                http_response_code(403); echo 'No tienes permiso para generar este informe.'; return;
            }
            ContextoNegocio::exigir('inventario','ver','restaurante');
            foreach (['unidad_id','negocio','slug','almacen_id','almacen_ids','seleccion','articulo_id'] as $parametro) {
                if (array_key_exists($parametro,$_GET)) throw new \InvalidArgumentException('Parámetro no admitido.');
            }
            $rango=\Services\Shared\RangoPeriodo::resolverInforme($_GET);
            $db=ContextoNegocio::db();
            $actorId=ContextoNegocio::actorId();
            $nivelAuth=ContextoNegocio::nivelAuth();
            $ahora=date('Y-m-d H:i:s');
            $documento=\Services\Shared\LecturaConsistente::ejecutar($db, static function ($db) use ($actorId,$nivelAuth,$rango,$ahora): array {
                $alcance=new \Services\Inventory\AlcanceInventario($db,$actorId,$nivelAuth);
                return (new \Services\Inventory\ConsultasAlmacen($db,$alcance))->informe('restaurante',$rango,$ahora);
            });
            $archivo='informe-inventario-restaurante-'.$rango['start'].'_'.$rango['end'].'.pdf';
            Auth::liberarSesion();
            \Services\Shared\GeneradorPdf::emitir($documento,$archivo);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400); echo 'Seleccione un periodo válido de hasta 366 días.';
        } catch (InventarioError $e) {
            if (in_array($e->codigo,['NO_AUTORIZADO','NIVEL_AUTH_REQUERIDO','AMBITO_DENEGADO','PERMISO_DENEGADO'],true)) {
                http_response_code(403); echo 'No tienes permiso para generar este informe.';
            } else {
                http_response_code(500); error_log('No se pudo generar el informe de inventario.'); echo 'No se pudo generar el informe de inventario.';
            }
        } catch (\Throwable $e) {
            http_response_code(500); error_log('No se pudo generar el informe de inventario.'); echo 'No se pudo generar el informe de inventario.';
        }
    }

    public static function guardar(Router $router): void
    {
        $ctx=ContextoNegocio::slug();
        ContextoNegocio::exigir('inventario','editar',$ctx);
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') { http_response_code(405); return; }
        if (!is_string($_POST['admin_csrf']??null) || !hash_equals(self::csrfContexto($ctx),trim($_POST['admin_csrf']))) { http_response_code(403); echo 'La sesión del formulario venció. Recarga la página.'; return; }
        $accion=is_string($_POST['accion']??null)?$_POST['accion']:'';
        $payload=$_POST;unset($payload['volver_contextual']);
        $resultado=self::servicio()->guardar($ctx,$accion,$payload);
        $vista=is_string($_POST['volver_vista']??null)?$_POST['volver_vista']:'existencias';
        if (!in_array($vista,['existencias','almacenes','movimientos','catalogo','transferencias','faltantes'],true)||($vista==='catalogo'&&$ctx!=='global')) $vista='existencias';
        try {
            AdministracionAlmacenes::exigirResultado($resultado);
            // Una transferencia nueva puede quedar en tres estados distintos según quién la
            // registra: el aviso dice cuál, para que nadie busque un paso que ya no existe.
            $mensaje='Operación confirmada correctamente.';
            if($accion==='transferencia_solicitar'&&isset($resultado['transferencia_id'],$resultado['estado'])){
                $n=(int)$resultado['transferencia_id'];
                $mensaje=match($resultado['estado']){
                    'recibida'=>"Transferencia #{$n} realizada: las existencias ya están en el almacén destino.",
                    'enviada'=>"Transferencia #{$n} enviada. El negocio destino registrará la recepción.",
                    default=>"Transferencia #{$n} solicitada. El negocio dueño del origen la enviará.",
                };
                // El destino no manejaba el artículo: la transferencia lo asoció y se dice.
                if(!empty($resultado['asociados']['articulos'])){
                    $lista=implode(', ',array_map(static fn($x)=>'«'.$x.'»',(array)$resultado['asociados']['articulos']));
                    $mensaje.=' '.$lista.(count((array)$resultado['asociados']['articulos'])===1?' quedó asociado':' quedaron asociados').' a '.(string)$resultado['asociados']['almacen'].', con mínimo 0.';
                }
            }
            // Alta múltiple: el aviso cuenta los almacenes para que no parezca que sólo fue uno.
            if($accion==='asociar'&&!empty($resultado['almacenes_asociados']))$mensaje='Artículo asociado a '.count((array)$resultado['almacenes_asociados']).' almacenes. Empieza sin existencias en cada uno.';
            // §20: la entrada asoció sola el artículo a un almacén donde aún no estaba.
            if($accion==='entrada'&&!empty($resultado['asociados']))$mensaje='Entrada registrada. El artículo quedó asociado a este almacén, con mínimo 0.';
            if($accion==='entrada_conciliar')$mensaje='Entrada registrada y faltante conciliado.'.(!empty($resultado['asociados'])?' El artículo quedó asociado a ese almacén, con mínimo 0.':'');
            if($accion==='almacenes_area'){
                $n=(int)($resultado['asignados']??0);
                $mensaje='Almacenes por área guardados.'.($n>0?' Se asignó el origen de '.$n.($n===1?' ingrediente':' ingredientes').' en '.(int)$resultado['ofertas'].((int)$resultado['ofertas']===1?' producto.':' productos.'):'');
            }
            $_SESSION['_almacenes_flash'][$ctx]=['exito'=>[$mensaje]];
        } catch (\Throwable $e) { $_SESSION['_almacenes_flash'][$ctx]=['error'=>[$e instanceof InventarioError?$e->getMessage():'No se confirmó la operación.']]; }
        $volver=[];
        if(is_string($_POST['volver_filtros']??null) && strlen($_POST['volver_filtros'])<=8000) {
            parse_str($_POST['volver_filtros'],$volver);
            $volver=array_intersect_key($volver,array_flip(['q','negocio','almacen_id','almacen_ids','articulo_id','solo_alertas','desde','hasta','tipo','pagina']));
        }
        $retorno=\Services\Security\RetornoAdministrativo::autorizado($_POST['volver_contextual']??null,$ctx);if($retorno)$volver['volver']=$retorno;
        header('Location: '.self::base($ctx).'?'.http_build_query(['vista'=>$vista]+$volver),true,303);
    }

    public static function base(string $ctx): string { return '/admin/'.($ctx==='restaurante'?'':$ctx.'/').'almacenes'; }
    /** El mismo secreto CSRF existente, vinculado a la superficie y ámbito de destino. */
    private static function csrfContexto(string $ctx): string { return hash_hmac('sha256','almacenes:'.$ctx,AdminCsrfService::token()); }
    private static function servicio(): AdministracionAlmacenes { return new AdministracionAlmacenes(ContextoNegocio::db(),ContextoNegocio::actorId(),ContextoNegocio::nivelAuth()); }
}
