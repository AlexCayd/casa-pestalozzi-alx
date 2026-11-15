<?php
/**
 * Inicio de cada ámbito (Restaurante, Panadería y Global): todos los módulos
 * autorizados, sin descripciones —icono y título— y con tres niveles de
 * lectura: el ámbito en grande, los grupos con su rótulo y las teselas.
 *
 * Todas las teselas pesan lo mismo. La estrategia está en el ORDEN, no en el
 * tamaño, y es personal: primero lo que esta persona abrió más recientemente
 * en este ámbito ($recientesInicio, de VisitasModulos) y después lo que nunca
 * ha abierto, de lo diario a lo ocasional —por grupo (InicioAdministrativo::
 * GRUPOS) y, dentro, por frecuencia (InicioAdministrativo::FRECUENCIA)—. Lo
 * que se usa queda en la primera fila, donde el ojo y el pulgar llegan
 * primero. El grupo viaja como etiqueta en cada tesela: separar los grupos en
 * bandas dejaba huecos al final de cada fila.
 *
 * Las tarjetas vienen de InicioAdministrativo (perfil vigente); aquí sólo se
 * ordenan. Las secciones de Global (negocios, administración, cartas) son de
 * naturaleza distinta y conservan cada una su bloque con título.
 */
use Services\Security\InicioAdministrativo;

require_once __DIR__.'/../partials/_icons.php';
$esc=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');

$bloques=[];
$totalAccesos=0;
foreach ($seccionesInicio as $seccion) {
    $totalAccesos+=count($seccion['tarjetas']);
    $tarjetas=[];
    foreach ($seccion['tarjetas'] as $tarjeta) {
        $tarjetas[]=$tarjeta+(isset($tarjeta['grupo'])?['grupoNombre'=>InicioAdministrativo::GRUPOS[$tarjeta['grupo']]??'']:[]);
    }
    $bloques[]=['titulo'=>$seccion['titulo'],'tarjetas'=>InicioAdministrativo::ordenar($tarjetas,$recientesInicio??[]),'vacio'=>$seccion['vacio']];
}
unset($tarjetas);
$hayModulos=false;
foreach ($bloques as $bloque) { if ($bloque['tarjetas']) { $hayModulos=true; break; } }
$cuenta=$inicioContexto==='global'
    ? $totalAccesos.' '.($totalAccesos===1?'acceso':'accesos')
    : $totalAccesos.' '.($totalAccesos===1?'módulo':'módulos');
?>
<section class="admin-inicio admin-page" aria-labelledby="inicio-titulo">
    <header class="admin-inicio__cabeza">
        <p class="admin-inicio__eyebrow">Inicio</p>
        <h1 class="admin-inicio__titulo" id="inicio-titulo"><?= $esc($nombreInicio) ?></h1>
        <p class="admin-inicio__cuenta admin-num"><?= $esc($cuenta) ?></p>
    </header>

    <?php if (!$hayModulos) : ?>
        <p class="admin-empty"><?= $esc($seccionesInicio[0]['vacio'] ?? 'No hay módulos disponibles con tus permisos actuales.') ?></p>
    <?php endif; ?>

    <?php /* Con un solo bloque (Restaurante y Panadería) su rótulo, «Tus
             módulos», no dice nada que no digan el titular y la cuenta, y su
             filete se apilaba bajo el de la cabecera: dos rayas seguidas y un
             renglón de teselas menos a la vista. Se queda para el lector de
             pantalla, que sí necesita el encabezado de la sección. */ ?>
    <?php $rotuloOculto=count($bloques)===1; ?>
    <?php foreach ($bloques as $i=>$bloque) : ?>
    <section class="admin-inicio__grupo" aria-labelledby="inicio-grupo-<?= (int) $i ?>">
        <h2 class="admin-inicio__grupo-titulo<?= $rotuloOculto ? ' admin-visually-hidden' : '' ?>" id="inicio-grupo-<?= (int) $i ?>">
            <span><?= $esc($bloque['titulo']) ?></span>
            <?php /* Con un solo bloque la cuenta ya está bajo el título. */ ?>
            <?php if ($bloque['tarjetas'] && count($bloques)>1) : ?><span class="admin-inicio__grupo-cuenta admin-num" aria-hidden="true"><?= count($bloque['tarjetas']) ?></span><?php endif; ?>
        </h2>
        <?php if (!$bloque['tarjetas']) : ?>
            <p class="admin-empty"><?= $esc($bloque['vacio']) ?></p>
        <?php else : ?>
            <?php $tarjetas=$bloque['tarjetas']; include __DIR__.'/_modulos.php'; unset($tarjetas); ?>
        <?php endif; ?>
    </section>
    <?php endforeach; ?>

    <?php if ($inicioContexto==='panaderia') : ?><p class="admin-inicio__nota">Puedes configurar artículos, recetas, presentaciones y variantes, y vender en la caja. La producción física todavía no está disponible.</p><?php endif; ?>
</section>
