<?php
/**
 * Teselas del inicio: sólo icono y título; la tesela entera es el enlace.
 *
 * Espera $tarjetas (InicioAdministrativo), ya ordenadas. Todas iguales: el
 * icono en relleno de tinta arriba, el grupo como etiqueta a su lado, el
 * título al pie y la flecha que asoma al apuntar. Ninguna manda sobre otra por
 * tamaño; manda el orden. La etiqueta del grupo es contexto visual: el lector
 * de pantalla ya oye el título del enlace y no necesita el rótulo antes.
 */
$mdEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<ul class="admin-inicio__teselas" role="list">
    <?php foreach ($tarjetas as $tarjeta) : ?>
    <li>
        <a class="admin-modulo" href="<?= $mdEsc($tarjeta['ruta']) ?>">
            <span class="admin-modulo__icono" aria-hidden="true"><?= admin_icon($tarjeta['icono'], 22) ?></span>
            <?php if (($tarjeta['grupoNombre'] ?? '') !== '') : ?><span class="admin-modulo__grupo" aria-hidden="true"><?= $mdEsc($tarjeta['grupoNombre']) ?></span><?php endif; ?>
            <span class="admin-modulo__titulo"><?= $mdEsc($tarjeta['titulo']) ?></span>
            <span class="admin-modulo__flecha" aria-hidden="true"><?= admin_icon('flecha-derecha', 16) ?></span>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<?php unset($mdEsc); ?>
