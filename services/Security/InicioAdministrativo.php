<?php
declare(strict_types=1);
namespace Services\Security;

/** Proyecta accesos reales desde el perfil vigente; no concede permisos. */
final class InicioAdministrativo
{
    /**
     * Grupos del inicio, en el orden en que se leen: de lo que se abre a diario
     * a lo que se toca una vez al mes. Todas las teselas pesan lo mismo; lo que
     * se usa más se encuentra antes porque está más arriba, no porque sea más
     * grande. Sólo ordenan la pantalla: no conceden ni ocultan nada; el acceso
     * lo decide el perfil, como siempre.
     */
    public const GRUPOS = [
        'operacion' => 'Operación',
        'carta' => 'Carta y almacén',
        'numeros' => 'Números',
        'clientes' => 'Clientes',
        'sistema' => 'Equipo y sistema',
    ];

    /** Módulo → grupo del inicio (clave del catálogo de permisos). */
    public const GRUPO_MODULO = [
        'pdv' => 'operacion', 'area' => 'operacion', 'reservations' => 'operacion', 'tickets' => 'operacion',
        'menu' => 'carta', 'productos' => 'carta', 'inventario' => 'carta', 'transferencias' => 'carta', 'vitrina' => 'carta',
        'catas' => 'clientes', 'feedback' => 'clientes',
        'finanzas' => 'numeros', 'analytics' => 'numeros', 'ia' => 'numeros',
        'users' => 'sistema', 'configuration' => 'sistema', 'printers' => 'sistema',
    ];

    /**
     * Frecuencia de uso: dentro de cada grupo (y en el bloque único de
     * Global), las teselas van en este orden. El piso primero —vender,
     * recibir, cocinar, revisar tickets—; luego lo que se ajusta cada semana;
     * al final lo que se configura una vez.
     */
    public const FRECUENCIA = [
        'pdv', 'reservations', 'area', 'tickets',
        'menu', 'inventario', 'vitrina', 'productos', 'transferencias',
        'finanzas', 'analytics', 'ia',
        'feedback', 'catas',
        'users', 'configuration', 'printers',
    ];

    /**
     * Ordena tarjetas por grupo (GRUPOS) y, dentro, por FRECUENCIA. Las que no
     * traen `modulo` (negocios y cartas PDF de Global) conservan su orden y van
     * detrás. Estable: dos con el mismo rango quedan como llegaron.
     */
    public static function porFrecuencia(array $tarjetas): array
    {
        $rango = array_flip(self::FRECUENCIA);
        $grupo = array_flip(array_keys(self::GRUPOS));
        $fin = count($rango);
        $con = [];
        foreach (array_values($tarjetas) as $i => $t) {
            $con[] = [$grupo[$t['grupo'] ?? ''] ?? -1, $rango[$t['modulo'] ?? ''] ?? $fin, $i, $t];
        }
        usort($con, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        return array_column($con, 3);
    }

    /**
     * El orden del inicio para una persona: primero los módulos que visitó,
     * del más reciente al más antiguo (VisitasModulos::recientes), y después
     * los que nunca abrió, por grupo y frecuencia. Así el inicio arranca
     * sensato para quien llega nuevo y se va pareciendo a cada quien.
     *
     * @param array<string,string> $recientes módulo → visitado_en
     */
    public static function ordenar(array $tarjetas, array $recientes = []): array
    {
        $base = self::porFrecuencia($tarjetas);
        if ($recientes === []) return $base;
        $vistas = [];
        $resto = [];
        foreach ($base as $t) {
            if (isset($t['modulo'], $recientes[$t['modulo']])) $vistas[] = $t;
            else $resto[] = $t;
        }
        // Estable: con la misma hora queda el orden por frecuencia.
        usort($vistas, static fn(array $a, array $b): int => strcmp($recientes[$b['modulo']], $recientes[$a['modulo']]));
        return array_merge($vistas, $resto);
    }

    public static function preparar(array $perfil, string $ctx, string $nivel, array $documentos = []): array
    {
        $puede = static fn(string $slug, string $mod): bool => $nivel==='contrasena' && PermisosUsuario::decidir($perfil, $slug, $mod, 'ver', $nivel)['ok'];
        if ($ctx==='restaurante') {
            return self::restaurante(static fn(string $mod):bool => $puede($ctx,$mod)
                && ($mod!=='users' || in_array('usuarios.gestionar',$perfil['ambitos'][$ctx]['facultades']??[],true)));
        }
        $administracion = [];
        $base = $ctx === 'restaurante' ? '/admin' : '/admin/'.$ctx;
        $defs = [
            'ia'=>['Asistente IA',$ctx==='global'?'Pregunta por los almacenes de la organización y las transferencias.':'Pregunta por las ventas en caja, los almacenes y el menú.','ia',$base.'/ia'],
            'analytics'=>['Análisis de datos',$ctx==='global'?'Compara ventas, tickets e indicadores por negocio.':'Ventas en caja, lo más vendido y las horas de más venta.','analytics',$base.'/analytics'],
            'finanzas'=>['Finanzas',$ctx==='global'?'Cómo van los dos negocios hoy y en el periodo, y el total de la organización.':'Ventas en caja, costos, merma y gastos fijos de Panadería.','finanzas',$base.'/finanzas'],
            'inventario'=>['Almacenes','Consulta existencias y registra operaciones físicas.','inventario',$base.'/almacenes'],
            'productos'=>['Artículos y preparaciones','Configura artículos, capacidades y recetas de preparación.','products',$base.'/recetas/articulos'],
            // La caja es piso: se abre desde aquí como Punto de venta en Restaurante.
            'pdv'=>['Caja','Vende en mostrador, cobra y registra horneadas.','pdv',Contextos::CAJA_PANADERIA],
            'vitrina'=>['Vitrina de la caja','Opciones de cada pan y la pieza que descuenta al venderse.','variantes',$base.'/menu/vitrina'],
            'transferencias'=>['Transferencias','Consulta envíos, recepciones e incidencias.','transferencias',$base.'/almacenes?vista=transferencias'],
            'users'=>['Usuarios','Consulta el equipo y sus accesos autorizados.','users',$base.'/usuarios'],
        ];
        if ($ctx !== 'global') $defs['menu']=['Menú','Organiza productos, precios y disponibilidad propios.','menu',$base.'/menu'];
        foreach ($defs as $mod=>$d) {
            if (in_array($mod,['pdv','vitrina'],true) && $ctx!=='panaderia') continue;
            if (!$puede($ctx,match($mod){'transferencias'=>'inventario','vitrina'=>'menu',default=>$mod})) continue;
            if ($mod==='users' && !in_array('usuarios.gestionar',$perfil['ambitos'][$ctx]['facultades']??[],true)) continue;
            // Global no se agrupa: su administración es un solo bloque.
            $administracion[]=['titulo'=>$d[0],'descripcion'=>$d[1],'icono'=>$d[2],'ruta'=>$d[3],'accion'=>'Abrir','modulo'=>$mod]
                +($ctx==='global'?[]:['grupo'=>self::GRUPO_MODULO[$mod]??'sistema']);
        }
        $secciones=[];
        if ($ctx==='global') {
            $negocios=[];
            foreach (['restaurante'=>'products','panaderia'=>'inventario'] as $slug=>$icono) {
                if (!$puede($slug,'menu') && !$puede($slug,'inventario') && !$puede($slug,'users')) continue;
                $negocios[]=['titulo'=>Contextos::NOMBRES[$slug],'descripcion'=>'Cambiar al ámbito de '.Contextos::NOMBRES[$slug].'.','icono'=>$icono,'ruta'=>'/admin/contexto?contexto='.$slug,'accion'=>'Cambiar contexto'];
            }
            $secciones[]=['titulo'=>'Negocios','tarjetas'=>$negocios,'vacio'=>'No tienes negocios con módulos autorizados.'];
        }
        $secciones[]=['titulo'=>$ctx==='global'?'Administración':'Tus módulos','tarjetas'=>$administracion,'vacio'=>'No hay módulos disponibles con tus permisos actuales.'];
        if ($ctx==='global') $secciones[]=['titulo'=>'Menús','tarjetas'=>$documentos,'vacio'=>'No hay cartas PDF disponibles para tus negocios autorizados.'];
        return ['inicioContexto'=>$ctx,'seccionesInicio'=>$secciones];
    }

    /** El mismo componente de tarjetas; las rutas proceden del catálogo autorizado. */
    public static function restaurante(callable $puede): array
    {
        $tarjetas=[];
        foreach (PermisosUsuario::catalogo('restaurante') as $mod=>$def) {
            if ($mod==='reservations_map' || !$puede($mod)) continue;
            $tarjetas[]=['titulo'=>$mod==='inventario'?'Almacenes':$def['titulo'],
                'descripcion'=>$mod==='inventario'?'Consulta existencias y registra operaciones físicas.':$def['detalle'],
                'icono'=>$mod==='productos'?'products':$mod,'ruta'=>$def['ruta'],'accion'=>'Abrir',
                'modulo'=>$mod,'grupo'=>self::GRUPO_MODULO[$mod]??'sistema'];
        }
        return ['inicioContexto'=>'restaurante','seccionesInicio'=>[['titulo'=>'Tus módulos','tarjetas'=>$tarjetas,'vacio'=>'No hay módulos disponibles con tus permisos actuales.']]];
    }
}
