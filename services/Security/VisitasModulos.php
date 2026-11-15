<?php
declare(strict_types=1);
namespace Services\Security;

use Model\ActiveRecord;

/**
 * Última visita de cada persona a cada módulo, por ámbito. El inicio pone
 * primero lo que cada quien usó más recientemente (InicioAdministrativo::
 * ordenar), así que se va acomodando a su manera de trabajar.
 *
 * Sólo ordena: las teselas siguen saliendo del perfil vigente, y una visita
 * a un módulo que después se revoca no hace aparecer nada. Tampoco es una
 * bitácora: una fila por persona, ámbito y módulo que se sobrescribe.
 *
 * Es un adorno del inicio y nunca puede tumbar una página: si la tabla no
 * existe (una base sin reinstalar) o la escritura falla, se ignora y el
 * inicio cae al orden por frecuencia.
 */
final class VisitasModulos
{
    /**
     * Módulo del inicio al que pertenece una página, o null si no es uno.
     *
     * Parte de la clasificación de Permisos (los módulos que autorizan la
     * ruta) y afina los tres casos en que una tesela no es un permiso: la
     * caja de Panadería (la autorizan pdv o vitrina, pero su tesela es pdv),
     * la «Vitrina de la caja» (permiso de Menú) y Transferencias (permiso de
     * Almacenes, con ?vista=transferencias).
     *
     * @param list<string> $modulos los de Permisos::clasificarDirecto()
     */
    public static function moduloDe(string $ctx, string $ruta, array $query, array $modulos): ?string
    {
        if ($ruta === Contextos::CAJA_PANADERIA) return 'pdv';
        if ($ctx === 'panaderia' && preg_match('~^/admin/panaderia/menu/vitrina(?:/|$)~', $ruta) === 1) return 'vitrina';
        if ($modulos === ['inventario'] && ($query['vista'] ?? null) === 'transferencias') return 'transferencias';
        if (count($modulos) !== 1) return null;
        return in_array($modulos[0], InicioAdministrativo::FRECUENCIA, true) ? $modulos[0] : null;
    }

    /** Anota la visita (ahora). Silenciosa ante cualquier falla. */
    public static function registrar(int $usuarioId, int $unidadId, string $modulo, ?\mysqli $db = null): void
    {
        if ($usuarioId < 1 || $unidadId < 1 || !in_array($modulo, InicioAdministrativo::FRECUENCIA, true)) return;
        try {
            $db ??= ActiveRecord::getDB();
            if (!$db) return;
            $s = $db->prepare('INSERT INTO usuario_modulo_visitas(usuario_id,unidad_id,modulo,visitado_en) VALUES (?,?,?,NOW(3))
                ON DUPLICATE KEY UPDATE visitado_en=NOW(3)');
            if (!$s) return;
            $s->execute([$usuarioId, $unidadId, $modulo]);
            $s->close();
        } catch (\Throwable) {
            // Sin tabla o sin escritura el inicio sólo pierde el orden personal.
        }
    }

    /**
     * Visitas de una persona en un ámbito, de la más reciente a la más antigua.
     *
     * @return array<string,string> módulo → visitado_en ('Y-m-d H:i:s.v')
     */
    public static function recientes(int $usuarioId, int $unidadId, ?\mysqli $db = null): array
    {
        if ($usuarioId < 1 || $unidadId < 1) return [];
        try {
            $db ??= ActiveRecord::getDB();
            if (!$db) return [];
            $s = $db->prepare('SELECT modulo,visitado_en FROM usuario_modulo_visitas WHERE usuario_id=? AND unidad_id=? ORDER BY visitado_en DESC');
            if (!$s) return [];
            $s->execute([$usuarioId, $unidadId]);
            $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
            $s->close();
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($filas as $f) $out[(string) $f['modulo']] = (string) $f['visitado_en'];
        return $out;
    }
}
