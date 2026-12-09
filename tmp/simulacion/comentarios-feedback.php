<?php
/**
 * Reparte comentarios en el feedback simulado: 80% de las respuestas con
 * comentario y 20% sin él. El tono sale de las calificaciones de cada fila,
 * que no se modifican. Determinista: misma semilla, mismo resultado.
 *
 *   php tmp/simulacion/comentarios-feedback.php
 */
declare(strict_types=1);

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
Dotenv\Dotenv::createImmutable('includes')->safeLoad();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($_ENV['DB_HOST'], $_ENV['DB_USER'], $_ENV['DB_PASS'], $_ENV['DB_NAME'], (int)$_ENV['DB_PORT']);
$db->set_charset('utf8mb4');
mt_srand(20261205);

$PLATOS = ['los chilaquiles', 'las enmoladas', 'el pan francés', 'la pizza de burrata', 'la hamburguesa', 'el spaguetti a la boloñesa',
    'los tacos de cochinita', 'las tostadas de atún', 'el filete en su jugo', 'la crema del día', 'los huevos Módena', 'la margarita',
    'el rigatoni al limón', 'los tacos de camarón', 'la tabla mixta', 'el toast de salmón'];
$BEBIDAS = ['el café de olla', 'el cappuccino', 'la mezcalita', 'el Aperol', 'el jugo verde', 'el espresso martini', 'el agua fresca', 'el chocolate caliente'];
$COCTELES = ['la mezcalita', 'el Aperol Spritz', 'el espresso martini', 'el negroni de la casa', 'la margarita', 'el gin tonic'];

$POSITIVOS = [
    'Todo delicioso, {plato} de lo mejor que he probado en la colonia.', 'Excelente atención, volveremos pronto.', 'Recomiendo mucho {bebida}.',
    'Súper recomendable pedir {plato}.', 'Ambiente muy agradable para desayunar con calma.', 'El mesero muy atento con los niños.',
    'Gran servicio y buena música, nada estridente.', 'Muy buena relación calidad-precio.', 'Rico todo; lo mejor, {plato}.',
    'Atención de diez, nos explicaron toda la carta.', 'Muy limpio y bonito el lugar.', 'Pedimos {plato} y nos encantó la sazón.',
    'Llegamos sin reservación y nos acomodaron rapidísimo.', 'Perfecto para una comida de trabajo.', 'Las porciones generosas y bien servidas.',
    'Se nota la mano del bartender, pidan {coctel}.', 'Celebramos un cumpleaños y nos trataron increíble.', 'Volvería solo por {plato}.',
    'Todo llegó a tiempo y caliente.', 'Muy amables desde que llegamos hasta que nos fuimos.', 'Gran lugar para el domingo en familia.',
    'Sabor casero pero con muy buena presentación.', 'El pan está buenísimo.', 'Nos recomendaron {plato} y fue un acierto.',
    'Excelente opción para desayunar antes de la oficina.', 'Muy buen servicio de {mesero}.', 'Todo muy fresco y bien sazonado.',
    'Primera vez que venimos y salimos encantados.', 'Me gustó que tengan opciones ligeras.', 'Rico, rápido y a buen precio.',
    'Buena carta de cócteles; {coctel} vale mucho la pena.', 'Ya es nuestro lugar favorito de la zona.', 'Gracias por la atención, todo excelente.',
    'Muy buena experiencia.', 'Delicioso.', 'Todo perfecto, gracias.', 'Excelente como siempre.', 'Muy recomendable.',
];
$MIXTOS = [
    'La comida muy rica pero tardaron en traerla.', 'Muy buena la sazón de {plato}, aunque esperamos casi media hora.', 'Buen sabor, pero el servicio fue lento por lo lleno que estaba.',
    'Todo bien, sólo que tardaron en tomarnos la orden.', 'Rico, pero tuvimos que pedir la cuenta dos veces.', 'Nos gustó mucho, aunque el fin de semana hay mucho ruido.',
    'La comida excelente, la espera por mesa no tanto.', 'Nos trajeron {bebida} después del platillo, pero todo rico.', 'Buena experiencia en general, el café llegó tibio.',
    'Volveremos, pero ojalá agilicen el servicio en horas pico.', 'Muy rico todo, sólo faltó que pasaran a ofrecer más bebidas.',
    'El lugar muy bonito, la cocina se tardó un poco.',
];
$NEGATIVOS = [
    'Tardaron bastante en traer la comida.', 'El café llegó frío.', 'Se equivocaron en un platillo y tardaron en corregirlo.',
    'La porción me pareció pequeña para el precio.', 'El término de la carne no fue el que pedí.', 'Tuvimos que pedir la cuenta varias veces.',
    'Tardaron en asignarnos mesa aunque había lugares libres.', 'La comida llegó fría; pedimos {plato}.', 'Mucho ruido, no se podía platicar.',
    'El servicio fue muy lento.', 'Esperábamos más por lo que nos habían recomendado.', 'No nos atendieron bien esta vez.',
];

$meseros = [];
$res = $db->query("SELECT t.id, u.nombre FROM tickets t JOIN usuarios u ON u.id = t.mesero_id");
while ($r = $res->fetch_assoc()) $meseros[(int)$r['id']] = explode(' ', $r['nombre'])[0];

function rellenar(string $t, array $platos, array $bebidas, ?string $mesero): string {
    global $COCTELES;
    $t = str_replace('{coctel}', $COCTELES[array_rand($COCTELES)], $t);
    $p = $platos[array_rand($platos)]; $b = $bebidas[array_rand($bebidas)];
    $t = str_replace(['{Plato}', '{plato}', '{Bebida}', '{bebida}'], [mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1), $p, mb_strtoupper(mb_substr($b, 0, 1)) . mb_substr($b, 1), $b], $t);
    return str_replace('{mesero}', $mesero ?? 'nuestro mesero', $t);
}

$filas = $db->query("SELECT id, ticket_id, calidad_sabor, atencion_mesero, tiempo_espera, experiencia_global FROM feedback ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$total = count($filas);
$conComentario = (int)round($total * 0.80);
$ids = array_column($filas, 'id');
shuffle($ids);
$elegidos = array_fill_keys(array_slice($ids, 0, $conComentario), true);

$db->begin_transaction();
$stmt = $db->prepare('UPDATE feedback SET comentario = ? WHERE id = ?');
$tonos = ['positivo' => 0, 'mixto' => 0, 'negativo' => 0];
foreach ($filas as $f) {
    $comentario = null;
    if (isset($elegidos[$f['id']])) {
        $global = (int)$f['experiencia_global']; $espera = (int)$f['tiempo_espera'];
        $peor = min((int)$f['calidad_sabor'], (int)$f['atencion_mesero'], $espera);
        if ($global <= 2 || $peor <= 1) { $tono = 'negativo'; $pool = $NEGATIVOS; }
        elseif ($global === 3 || $peor <= 3) { $tono = 'mixto'; $pool = $MIXTOS; }
        else { $tono = 'positivo'; $pool = $POSITIVOS; }
        $tonos[$tono]++;
        $comentario = rellenar($pool[array_rand($pool)], $PLATOS, $BEBIDAS, $meseros[(int)$f['ticket_id']] ?? null);
    }
    $id = (int)$f['id'];
    $stmt->bind_param('si', $comentario, $id);
    $stmt->execute();
}
$db->commit();
printf("%d respuestas · %d con comentario (%.1f%%) · %d sin comentario · tonos: %s\n",
    $total, $conComentario, 100 * $conComentario / $total, $total - $conComentario, json_encode($tonos));
