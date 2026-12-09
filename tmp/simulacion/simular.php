<?php
/**
 * Simulación de operación de Casa Pestalozzi (1 jun 2026 → ahora).
 *
 *   php simular.php --dry      calcula y muestra el resumen, no escribe
 *   php simular.php --commit   escribe en la base del .env, en UNA transacción
 *
 * Determinista: misma semilla, mismos datos.
 */
declare(strict_types=1);

$ROOT = '/Users/emilioguzman/Documents/casa-pestalozzi-alx';
chdir($ROOT);
require 'vendor/autoload.php';
Dotenv\Dotenv::createImmutable('includes')->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Mexico_City');

$COMMIT = in_array('--commit', $argv, true);
$ESCALA = (float)(getenv('SIM_ESCALA') ?: 0.63);   // calibración de afluencia

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($_ENV['DB_HOST'], $_ENV['DB_USER'], $_ENV['DB_PASS'], $_ENV['DB_NAME'], (int)$_ENV['DB_PORT']);
$db->set_charset('utf8mb4');
$dbName = $db->query('SELECT DATABASE()')->fetch_row()[0];
if ($dbName !== $_ENV['DB_NAME']) { fwrite(STDERR, "Base inesperada\n"); exit(1); }

mt_srand(20261204);
function rnd(): float { return mt_rand() / mt_getrandmax(); }
function chance(float $p): bool { return rnd() < $p; }
function entre(int $a, int $b): int { return mt_rand($a, $b); }
function normal(float $mu, float $sd): float {
    $u = max(1e-9, rnd()); $v = rnd();
    return $mu + $sd * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
}
function poisson(float $l): int {
    if ($l <= 0) return 0;
    $L = exp(-$l); $k = 0; $p = 1.0;
    do { $k++; $p *= rnd(); } while ($p > $L);
    return $k - 1;
}
/** @param array<string,float> $w */
function elegir(array $w): string {
    $t = array_sum($w); $r = rnd() * $t;
    foreach ($w as $k => $v) { $r -= $v; if ($r <= 0) return (string)$k; }
    return (string)array_key_last($w);
}
function q(mysqli $db, $v): string {
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string)$v;
    return "'" . $db->real_escape_string((string)$v) . "'";
}

$ahora = new DateTimeImmutable('now');
$INICIO = new DateTimeImmutable('2026-06-01');

/* ───────────────────────── Catálogo ───────────────────────── */
$productos = [];   // nombre => [id, precio, cat, area_id, creado]
$res = $db->query("SELECT p.id, p.nombre, p.precio, p.area_id, c.nombre cat FROM productos p JOIN categorias c ON c.id=p.categoria_id WHERE p.activo=1 AND c.activo=1");
while ($r = $res->fetch_assoc()) {
    $productos[$r['nombre']] = ['id' => (int)$r['id'], 'precio' => (float)$r['precio'], 'cat' => $r['cat'], 'area' => (int)$r['area_id']];
}
// El Sándwich se dio de alta ayer por la tarde: no puede haberse vendido antes.
$altaSandwich = $db->query("SELECT MIN(created_at) FROM historial_precios WHERE entidad='producto' AND ref_id=300 AND motivo='alta'")->fetch_row()[0] ?? '2026-12-03 19:38:15';

$ingExist = [];   // nombre => [id, unidad, costo]
$res = $db->query("SELECT id, nombre, unidad, costo FROM ingredientes");
while ($r = $res->fetch_assoc()) $ingExist[$r['nombre']] = ['id' => (int)$r['id'], 'unidad' => $r['unidad'], 'costo' => (float)$r['costo']];

/* Ingredientes nuevos: [unidad, costo por unidad, costo al alta (jun) o null, proveedor, empaque] */
$ING_NUEVOS = [
 'Huevo' => ['pza', 3.20, 2.85, 'Lácteos La Vaquita', 180],
 'Cecina' => ['g', 0.34, null, 'Carnes Finas San Bernardino', 2000],
 'Chorizo' => ['g', 0.16, null, 'Carnes Finas San Bernardino', 2000],
 'Salsa de chile cascabel' => ['ml', 0.05, null, 'Abarrotes El Puente', 2000],
 'Masa de maíz' => ['g', 0.03, null, 'Abarrotes El Puente', 5000],
 'Arrachera' => ['g', 0.38, 0.35, 'Carnes Finas San Bernardino', 3000],
 'Queso fresco' => ['g', 0.14, null, 'Lácteos La Vaquita', 2000],
 'Pan de masa madre' => ['pza', 4.00, null, 'Panificadora Artesanal Coyoacán', 40],
 'Mantequilla' => ['g', 0.16, null, 'Lácteos La Vaquita', 1000],
 'Espinaca' => ['g', 0.06, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Champiñón' => ['g', 0.09, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Queso panela' => ['g', 0.12, null, 'Lácteos La Vaquita', 1000],
 'Miel de maple' => ['ml', 0.25, null, 'Abarrotes El Puente', 1000],
 'Jamón serrano' => ['g', 0.68, null, 'Carnes Finas San Bernardino', 1000],
 'Jitomate cherry' => ['g', 0.07, null, 'Frutas y Legumbres Central de Abasto', 2000],
 'Vinagre balsámico' => ['ml', 0.20, null, 'Abarrotes El Puente', 500],
 'Albahaca' => ['g', 0.40, null, 'Frutas y Legumbres Central de Abasto', 200],
 'Chistorra' => ['g', 0.30, null, 'Carnes Finas San Bernardino', 1000],
 'Jamón de pavo' => ['g', 0.16, null, 'Carnes Finas San Bernardino', 1000],
 'Baguette' => ['pza', 14.00, null, 'Panificadora Artesanal Coyoacán', 20],
 'Pechuga de pollo' => ['g', 0.14, 0.13, 'Carnes Finas San Bernardino', 5000],
 'Aceite de oliva' => ['ml', 0.18, null, 'Abarrotes El Puente', 5000],
 'Croissant' => ['pza', 13.00, null, 'Panificadora Artesanal Coyoacán', 24],
 'Hierbas finas' => ['g', 0.60, null, 'Frutas y Legumbres Central de Abasto', 200],
 'Cochinita pibil' => ['g', 0.17, null, 'Carnes Finas San Bernardino', 3000],
 'Cebolla morada' => ['g', 0.04, null, 'Frutas y Legumbres Central de Abasto', 3000],
 'Granola' => ['g', 0.12, null, 'Abarrotes El Puente', 2000],
 'Yogurt natural' => ['ml', 0.05, null, 'Lácteos La Vaquita', 4000],
 'Miel de abeja' => ['ml', 0.25, null, 'Abarrotes El Puente', 1000],
 'Atún fresco' => ['g', 0.42, null, 'Pescados y Mariscos La Nueva Viga', 2000],
 'Tostadas' => ['pza', 1.50, null, 'Abarrotes El Puente', 100],
 'Mayonesa chipotle' => ['ml', 0.08, null, 'Abarrotes El Puente', 1000],
 'Pepino' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 2000],
 'Salsa ponzu' => ['ml', 0.12, null, 'Abarrotes El Puente', 1000],
 'Limón' => ['g', 0.035, 0.028, 'Frutas y Legumbres Central de Abasto', 5000],
 'Chile serrano' => ['g', 0.05, null, 'Frutas y Legumbres Central de Abasto', 500],
 'Alcaparras' => ['g', 0.40, null, 'Abarrotes El Puente', 500],
 'Camarón' => ['g', 0.32, null, 'Pescados y Mariscos La Nueva Viga', 2000],
 'Ajo' => ['g', 0.08, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Chiles secos' => ['g', 0.18, null, 'Abarrotes El Puente', 500],
 'Espárragos' => ['g', 0.12, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Burrata' => ['pza', 62.00, null, 'Lácteos La Vaquita', 6],
 'Verduras mixtas' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 3000],
 'Ajonjolí' => ['g', 0.12, null, 'Abarrotes El Puente', 500],
 'Arroz' => ['g', 0.03, null, 'Abarrotes El Puente', 5000],
 'Salsa de habanero' => ['ml', 0.06, null, 'Abarrotes El Puente', 1000],
 'Vacío de res' => ['g', 0.36, null, 'Carnes Finas San Bernardino', 3000],
 'Harina de trigo' => ['g', 0.02, null, 'Abarrotes El Puente', 5000],
 'Col morada' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 2000],
 'Aceite vegetal' => ['ml', 0.04, null, 'Abarrotes El Puente', 20000],
 'Chimichurri' => ['ml', 0.15, null, 'Abarrotes El Puente', 1000],
 'Betabel' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 2000],
 'Ciruela' => ['g', 0.08, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Queso de cabra' => ['g', 0.42, null, 'Lácteos La Vaquita', 1000],
 'Nuez' => ['g', 0.32, null, 'Abarrotes El Puente', 1000],
 'Vinagreta de la casa' => ['ml', 0.10, null, 'Abarrotes El Puente', 2000],
 'Melón' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 3000],
 'Aceitunas' => ['g', 0.18, null, 'Abarrotes El Puente', 2000],
 'Corte New York' => ['g', 0.62, null, 'Carnes Finas San Bernardino', 2000],
 'Té en hoja' => ['pza', 3.50, null, 'Abarrotes El Puente', 100],
 'Refresco de vidrio' => ['pza', 13.00, 12.00, 'Grupo Distribuidor de Bebidas', 24],
 'Naranja' => ['g', 0.022, 0.018, 'Frutas y Legumbres Central de Abasto', 20000],
 'Piña' => ['g', 0.025, null, 'Frutas y Legumbres Central de Abasto', 5000],
 'Apio' => ['g', 0.04, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Nopal' => ['g', 0.03, null, 'Frutas y Legumbres Central de Abasto', 1000],
 'Fresa' => ['g', 0.07, null, 'Frutas y Legumbres Central de Abasto', 2000],
 'Coco natural' => ['pza', 22.00, null, 'Frutas y Legumbres Central de Abasto', 12],
 'Whisky single malt' => ['ml', 1.55, null, 'Distribuidora de Vinos del Valle', 2100],
 'Glenmorangie Original' => ['ml', 1.35, null, 'Distribuidora de Vinos del Valle', 2100],
 'Whisky blended' => ['ml', 0.95, null, 'Distribuidora de Vinos del Valle', 2100],
 'Tequila reposado' => ['ml', 0.62, null, 'Distribuidora de Vinos del Valle', 4500],
 'Tequila blanco' => ['ml', 0.45, null, 'Distribuidora de Vinos del Valle', 4500],
 'Ginebra' => ['ml', 0.62, null, 'Distribuidora de Vinos del Valle', 4500],
 'Jarabe natural' => ['ml', 0.03, null, 'Abarrotes El Puente', 2000],
 'Agua tónica' => ['ml', 0.06, null, 'Grupo Distribuidor de Bebidas', 4800],
 'Licor de naranja' => ['ml', 0.45, null, 'Distribuidora de Vinos del Valle', 1400],
 'Mezcal espadín' => ['ml', 0.58, null, 'Distribuidora de Vinos del Valle', 4500],
 'Aperol' => ['ml', 0.46, null, 'Distribuidora de Vinos del Valle', 3000],
 'Prosecco' => ['ml', 0.32, null, 'Distribuidora de Vinos del Valle', 4500],
 'Agua mineral' => ['pza', 13.50, null, 'Grupo Distribuidor de Bebidas', 24],
 'Licor de saúco' => ['ml', 1.05, null, 'Distribuidora de Vinos del Valle', 700],
 'Vodka' => ['ml', 0.34, null, 'Distribuidora de Vinos del Valle', 3000],
 'Vermut seco' => ['ml', 0.30, null, 'Distribuidora de Vinos del Valle', 1000],
 'Vermut rojo' => ['ml', 0.30, null, 'Distribuidora de Vinos del Valle', 1000],
 'Campari' => ['ml', 0.44, null, 'Distribuidora de Vinos del Valle', 1000],
 'Licor de café' => ['ml', 0.38, null, 'Distribuidora de Vinos del Valle', 1000],
 'Bourbon' => ['ml', 0.62, null, 'Distribuidora de Vinos del Valle', 1000],
 'Amargo de angostura' => ['ml', 1.00, null, 'Distribuidora de Vinos del Valle', 200],
 'Cerveza Modelo Especial' => ['pza', 22.00, 20.50, 'Grupo Distribuidor de Bebidas', 24],
 'Cerveza Victoria' => ['pza', 19.00, 18.00, 'Grupo Distribuidor de Bebidas', 24],
 'Cerveza Estrella Galicia' => ['pza', 26.00, null, 'Grupo Distribuidor de Bebidas', 24],
 'Cerveza 1906' => ['pza', 28.00, null, 'Grupo Distribuidor de Bebidas', 24],
 'Cerveza de barril' => ['ml', 0.07, null, 'Grupo Distribuidor de Bebidas', 30000],
 'Hierbabuena' => ['g', 0.30, null, 'Frutas y Legumbres Central de Abasto', 200],
 'Leche de coco' => ['ml', 0.09, null, 'Abarrotes El Puente', 2000],
 'Agua natural embotellada' => ['pza', 7.00, null, 'Grupo Distribuidor de Bebidas', 24],
];

/* Ajustes de costo de ingredientes existentes (cambio de proveedor / inflación). */
$AJUSTES_COSTO = [
 'Salmón fresco' => [0.52, '2026-07-14 11:20:00', 'proveedor', 'Pescados y Mariscos La Nueva Viga'],
 'Salmón ahumado' => [0.68, '2026-07-14 11:25:00', 'proveedor', 'Pescados y Mariscos La Nueva Viga'],
 'Calamar' => [0.30, '2026-07-14 11:30:00', 'proveedor', 'Pescados y Mariscos La Nueva Viga'],
];

/* Recetas de los platillos que no tienen. Cantidades por porción. '@' = subreceta. */
$RECETAS = [
 'Cecina y Huevo con Chorizo' => [['Cecina',120],['Huevo',2],['Chorizo',40],['Frijol refrito',80],['Tortilla de maíz',4]],
 'Cazuela Cascabel' => [['Huevo',2],['Salsa de chile cascabel',100],['Chorizo',40],['Cecina',50],['Queso gouda',40],['Frijol refrito',60],['Tortilla de maíz',4]],
 'Sopes con Cecina o Arrachera' => [['Masa de maíz',150],['Arrachera',110],['Frijol refrito',60],['Crema',30],['Queso fresco',40],['Salsa verde',40]],
 'Enfrijoladas' => [['Tortilla de maíz',4],['Frijol refrito',150],['Pollo deshebrado',80],['Crema',40],['Queso fresco',40],['Huevo',2]],
 'Huevos al Parmesano' => [['Huevo',3],['Queso parmesano',30],['Pan de masa madre',2],['Mantequilla',15],['Mezcla de lechugas',40]],
 'Omelette Fitness' => [['Huevo',3],['Espinaca',60],['Champiñón',60],['Queso panela',50],['Aguacate',50]],
 'Pan Francés Estilo C.P.' => [['Pan brioche',2],['Huevo',2],['Leche',100],['Frutos rojos',60],['Mantequilla',20],['Miel de maple',30]],
 'Huevos Módena' => [['Huevo',2],['Jamón serrano',30],['Pan de masa madre',2],['Jitomate cherry',50],['Vinagre balsámico',10]],
 'Huevos Italianos' => [['Huevo',2],['Salsa de tomate',80],['Queso mozzarella',50],['Pan de masa madre',2],['Albahaca',5]],
 'Huevos Pamplona' => [['Huevo',2],['Chistorra',60],['Papa',100],['Pan de masa madre',1]],
 'Huevos al Sano' => [['Huevo',2],['Espinaca',60],['Aguacate',60],['Pan de masa madre',1],['Jitomate cherry',40]],
 'Huevos al Gusto' => [['Huevo',3],['Jamón de pavo',40],['Frijol refrito',80],['Tortilla de maíz',3],['Salsa verde',40]],
 'Casa Pestalozzi' => [['Huevo',2],['Cecina',60],['Frijol refrito',80],['Tortilla de maíz',3],['Salsa verde',50]],
 'Baguette de Jamón Serrano' => [['Baguette',1],['Jamón serrano',60],['Jitomate cherry',40],['Mezcla de lechugas',30],['Aceite de oliva',10]],
 'Baguette de Magret de Pollo' => [['Baguette',1],['Pechuga de pollo',120],['Queso gouda',30],['Mezcla de lechugas',30],['Aguacate',40]],
 'Baguette con Arrachera' => [['Baguette',1],['Arrachera',110],['Queso gouda',30],['Mezcla de lechugas',30]],
 'Croissant con Jamón de Pavo' => [['Croissant',1],['Jamón de pavo',60],['Queso gouda',30],['Mezcla de lechugas',20]],
 'Croissant con Huevo y Estragón' => [['Croissant',1],['Huevo',2],['Mantequilla',15],['Hierbas finas',3]],
 'Baguette de Cochinita' => [['Baguette',1],['Cochinita pibil',140],['Cebolla morada',30],['Frijol refrito',50]],
 'Plato de Fruta Mixta' => [['Fruta de temporada',300],['Granola',30],['Yogurt natural',80],['Miel de abeja',15]],
 'Copa Antioxidante' => [['Frutos rojos',120],['Yogurt natural',120],['Granola',40],['Miel de abeja',15]],
 'Sándwich' => [['Pan de masa madre',2],['Jamón de pavo',60],['Queso gouda',40],['Mezcla de lechugas',20],['Papa',120]],
 'Tostadas de Atún' => [['Atún fresco',100],['Tostadas',3],['Aguacate',40],['Mayonesa chipotle',20],['Cebolla morada',20]],
 'Torreta de Salmón' => [['Salmón fresco',110],['Aguacate',60],['Pepino',40],['Salsa ponzu',20]],
 'Tiradito de Atún' => [['Atún fresco',120],['Limón',40],['Chile serrano',10],['Salsa ponzu',20],['Aceite de oliva',10]],
 'Carpaccio de Salmón' => [['Salmón fresco',90],['Alcaparras',10],['Aceite de oliva',10],['Mezcla de lechugas',20],['Limón',20]],
 'Camarones al Ajillo' => [['Camarón',150],['Ajo',15],['Mantequilla',20],['Chiles secos',5],['Baguette',0.5]],
 'Espárragos al Horno' => [['Espárragos',180],['Queso parmesano',25],['Aceite de oliva',10],['Jamón serrano',20]],
 'Queso Burrata con Jitomates Cherrys' => [['Burrata',1],['Jitomate cherry',100],['Albahaca',5],['Aceite de oliva',15],['Baguette',0.5]],
 'Sopa Especial de Fin de Semana' => [['Pollo deshebrado',60],['Verduras mixtas',150],['Tortilla de maíz',2],['Aguacate',40],['Crema',20],['Queso fresco',30]],
 'Fetuccini a los Cuatro Quesos y Camarones' => [['Pasta seca',120],['Camarón',100],['Crema',120],['Queso parmesano',25],['Queso gouda',25],['Queso mozzarella',25]],
 'Lasagna de Filete de Res' => [['Pasta seca',100],['Filete de res',90],['Salsa de tomate',120],['Queso mozzarella',60],['Queso parmesano',15],['Crema',50]],
 'Rigatoni al Limón con Camarones y Parmesano' => [['Pasta seca',120],['Camarón',110],['Mantequilla',25],['Limón',30],['Queso parmesano',25],['Crema',60]],
 "Spaguetti a l'Arrabbiata con Camarones y Parmesano" => [['Pasta seca',120],['Camarón',110],['Salsa de tomate',150],['Chiles secos',3],['Queso parmesano',20],['Aceite de oliva',15]],
 'Spaguetti al Pomodoro y Parmesano' => [['Pasta seca',120],['Salsa de tomate',150],['Queso parmesano',20],['Albahaca',4],['Aceite de oliva',15]],
 'Atún Sellado' => [['Atún fresco',180],['Ajonjolí',10],['Mezcla de lechugas',50],['Salsa ponzu',30],['Arroz',80]],
 'Tacos de Cochinita' => [['Tortilla de maíz',4],['Cochinita pibil',160],['Cebolla morada',40],['Frijol refrito',60],['Salsa de habanero',20]],
 'Tacos de Vacío' => [['Tortilla de maíz',4],['Vacío de res',180],['Aguacate',50],['Cebolla morada',20],['Salsa verde',30]],
 'Tacos de Camarón Rebozados' => [['Tortilla de maíz',3],['Camarón',130],['Harina de trigo',40],['Col morada',50],['Mayonesa chipotle',30],['Aceite vegetal',40]],
 'Vacío en Escalopas' => [['Vacío de res',250],['Papa',150],['Chimichurri',20]],
 'New York (450 grs.)' => [['Corte New York',450],['Papa',150],['Mantequilla',20]],
 'Ciruela Betabel' => [['Mezcla de lechugas',120],['Betabel',120],['Ciruela',60],['Queso de cabra',40],['Nuez',20],['Vinagreta de la casa',30]],
 'Magret de Pollo' => [['Mezcla de lechugas',120],['Pechuga de pollo',150],['Aguacate',50],['Jitomate cherry',60],['Queso parmesano',15],['Vinagreta de la casa',30]],
 'Jamón Serrano con Perlas de Melón' => [['Mezcla de lechugas',100],['Jamón serrano',60],['Melón',120],['Queso de cabra',25],['Vinagreta de la casa',25]],
 'Pasta Corta con Pollo' => [['Pasta seca',100],['Pechuga de pollo',120],['Mezcla de lechugas',60],['Jitomate cherry',50],['Queso parmesano',15],['Vinagreta de la casa',30]],
 'Camarones a los 4 Quesos' => [['Masa de pizza',1],['Camarón',90],['Queso mozzarella',80],['Queso gouda',30],['Queso parmesano',15],['Queso de cabra',20],['Crema',30]],
 'Aceitunas Temperadas con Aceite de Chile' => [['Aceitunas',150],['Aceite de oliva',30],['Chiles secos',3],['Baguette',0.5]],
 'Latte' => [['@Shot de espresso',60],['Leche',220]],
 'Té / Infusión' => [['Té en hoja',1],['Miel de abeja',10]],
 'Refresco' => [['Refresco de vidrio',1]],
 'Jugo de Naranja' => [['Naranja',600]],
 'Jugo Verde' => [['Nopal',60],['Piña',150],['Apio',60],['Espinaca',40],['Naranja',200],['Pepino',80]],
 'Limonada Natural' => [['Limón',80],['Azúcar',30],['Agua',300],['Hielo',150]],
 'Smoothie de Fresa' => [['Fresa',180],['Yogurt natural',120],['Leche',100],['Miel de abeja',15],['Hielo',100]],
 'Agua de Coco' => [['Coco natural',1]],
 'Regiones de Escocia' => [['Whisky single malt',90]],
 'Glenmorangie' => [['Glenmorangie Original',90]],
 'Los Grandes Clásicos' => [['Whisky blended',90]],
 'Clásicos del Tequila' => [['Tequila reposado',90]],
 'Cata Tequileño' => [['Tequila blanco',90]],
 'Gin Cocktails' => [['Ginebra',60],['Jarabe natural',15],['Limón',30],['Frutos rojos',20],['Hielo',150]],
 'Gin Tonic' => [['Ginebra',50],['Agua tónica',200],['Pepino',20],['Hielo',150]],
 'Margaritas' => [['Tequila blanco',60],['Licor de naranja',20],['Limón',40],['Hielo',150]],
 'Mezcalitas' => [['Mezcal espadín',60],['Limón',40],['Jarabe natural',15],['Fruta de temporada',40],['Hielo',150]],
 'Aperol Spritz' => [['Aperol',60],['Prosecco',90],['Agua mineral',0.25],['Naranja',30],['Hielo',150]],
 'St. Germain Spritz' => [['Licor de saúco',30],['Prosecco',90],['Agua mineral',0.25],['Hielo',150]],
 'Pestalozzi Martini' => [['Vodka',60],['Vermut seco',15],['Aceitunas',10]],
 'Pestalozzi Negroni' => [['Ginebra',30],['Campari',30],['Vermut rojo',30],['Hielo',100]],
 'Tequila Negroni' => [['Tequila reposado',30],['Campari',30],['Vermut rojo',30],['Hielo',100]],
 'Batanga Tequileño' => [['Tequila blanco',50],['Refresco de vidrio',0.5],['Limón',20],['Hielo',150]],
 'Espresso Martini' => [['Vodka',45],['Licor de café',30],['@Shot de espresso',30],['Jarabe natural',10]],
 'Coctelería Clásica' => [['Bourbon',60],['Amargo de angostura',2],['Jarabe natural',10],['Hielo',100]],
 'Modelo Especial' => [['Cerveza Modelo Especial',1]],
 'Victoria' => [['Cerveza Victoria',1]],
 'Estrella Galicia' => [['Cerveza Estrella Galicia',1]],
 '1906' => [['Cerveza 1906',1]],
 'Estrella Galicia de Barril' => [['Cerveza de barril',400]],
 'Mocktails' => [['Frutos rojos',60],['Jarabe natural',20],['Limón',30],['Agua mineral',0.5],['Hierbabuena',3],['Hielo',150]],
 'Piñada' => [['Piña',200],['Leche de coco',80],['Jarabe natural',15],['Hielo',150]],
 'Naranjada/Limonada' => [['Naranja',250],['Agua mineral',0.5],['Azúcar',25],['Hielo',150]],
 'Suero de Limón' => [['Limón',60],['Agua mineral',1]],
 'Agua Mineral' => [['Agua mineral',1]],
 'Agua Natural' => [['Agua natural embotellada',1]],
 'Refrescos de Barra' => [['Refresco de vidrio',1]],
];

/* Componentes que faltaban en recetas ya existentes. Sólo se AÑADEN. */
$ADICIONES = [
 'Enmoladas' => [['Frijol refrito',80],['Cebolla morada',15],['Ajonjolí',3]],
 'Enchiladas Suizas' => [['Frijol refrito',80],['Cebolla morada',15]],
 'Chilaquiles' => [['Frijol refrito',80],['Cebolla morada',15],['Huevo',1]],
 'Molletes' => [['Pan de masa madre',2],['Jitomate cherry',40],['Cebolla morada',15]],
 'Crema del Día' => [['Verduras mixtas',250],['Mantequilla',15],['Queso parmesano',10],['Pan de masa madre',1]],
 'Aros de Calamar' => [['Harina de trigo',40],['Aceite vegetal',60],['Mayonesa chipotle',30],['Limón',20]],
 'Spaguetti a la Boloñesa' => [['Albahaca',3],['Aceite de oliva',10],['Pan de masa madre',1]],
 'Filete de Res en su Jugo' => [['Mantequilla',20],['Verduras mixtas',100]],
 'Salmón al Horno' => [['Arroz',80],['Verduras mixtas',100]],
 'Hamburguesa de la Casa' => [['Mezcla de lechugas',20],['Jitomate cherry',30],['Cebolla morada',20],['Aceite vegetal',40],['Mayonesa chipotle',15]],
 'Frutos Rojos' => [['Vinagreta de la casa',30],['Nuez',15],['Queso de cabra',30]],
 'Margarita' => [['Albahaca',4],['Aceite de oliva',10]],
 'Burrata' => [['Burrata',0.5],['Jitomate cherry',50]],
 'Milano' => [['Jamón serrano',50]],
 'Mix de 3 Brusquetas' => [['Jitomate cherry',60],['Jamón serrano',20],['Albahaca',3],['Aceite de oliva',10]],
 'Tabla Mixta' => [['Jamón serrano',50],['Aceitunas',30],['Baguette',0.5]],
 'Papas a la Francesa con Parmesano' => [['Aceite vegetal',60],['Hierbas finas',2]],
];

/* ─────────── Costos (en memoria, como los calcularía Inventario::costoDeProducto) ─────────── */
$costoIng = [];   // nombre => costo vigente
foreach ($ingExist as $n => $i) $costoIng[$n] = $i['costo'];
foreach ($AJUSTES_COSTO as $n => $a) $costoIng[$n] = $a[0];
foreach ($ING_NUEVOS as $n => $d) { if (isset($ingExist[$n])) { fwrite(STDERR, "Ingrediente ya existe: $n\n"); exit(1); } $costoIng[$n] = $d[1]; }

$sub = [];   // subrecetas: nombre => [rendimiento, [ingNombre => cant]]
$res = $db->query("SELECT s.id, s.nombre, s.rendimiento, i.nombre ing, si.cantidad FROM subrecetas s JOIN subreceta_ingredientes si ON si.subreceta_id=s.id JOIN ingredientes i ON i.id=si.ingrediente_id");
$subId = [];
while ($r = $res->fetch_assoc()) {
    $sub[$r['nombre']][0] = (float)$r['rendimiento'];
    $sub[$r['nombre']][1][$r['ing']] = (float)$r['cantidad'];
    $subId[$r['nombre']] = (int)$r['id'];
}
$recetaExpl = [];   // producto => [ingNombre => cantidad por porción]
$res = $db->query("SELECT p.nombre prod, pc.tipo, pc.cantidad, i.nombre ing, s.nombre sub FROM producto_componentes pc JOIN productos p ON p.id=pc.producto_id LEFT JOIN ingredientes i ON pc.tipo='ingrediente' AND i.id=pc.ref_id LEFT JOIN subrecetas s ON pc.tipo='subreceta' AND s.id=pc.ref_id");
$conReceta = [];
while ($r = $res->fetch_assoc()) {
    $conReceta[$r['prod']] = true;
    if ($r['tipo'] === 'ingrediente') { $recetaExpl[$r['prod']][$r['ing']] = ($recetaExpl[$r['prod']][$r['ing']] ?? 0) + (float)$r['cantidad']; }
    else { [$rend, $ings] = $sub[$r['sub']]; foreach ($ings as $in => $c) $recetaExpl[$r['prod']][$in] = ($recetaExpl[$r['prod']][$in] ?? 0) + $c * (float)$r['cantidad'] / $rend; }
}
foreach ($RECETAS as $prod => $comps) {
    if (isset($conReceta[$prod])) { fwrite(STDERR, "Ya tiene receta: $prod\n"); exit(1); }
    if (!isset($productos[$prod])) { fwrite(STDERR, "Producto inexistente: $prod\n"); exit(1); }
    foreach ($comps as [$in, $c]) {
        if ($in[0] === '@') { $sn = substr($in, 1); [$rend, $ings] = $sub[$sn]; foreach ($ings as $i2 => $c2) $recetaExpl[$prod][$i2] = ($recetaExpl[$prod][$i2] ?? 0) + $c2 * $c / $rend; continue; }
        if (!isset($costoIng[$in])) { fwrite(STDERR, "Ingrediente inexistente: $in ($prod)\n"); exit(1); }
        $recetaExpl[$prod][$in] = ($recetaExpl[$prod][$in] ?? 0) + $c;
    }
}
foreach ($ADICIONES as $prod => $comps) {
    if (!isset($conReceta[$prod])) { fwrite(STDERR, "Adición sobre producto sin receta: $prod\n"); exit(1); }
    foreach ($comps as [$in, $c]) {
        if (!isset($costoIng[$in])) { fwrite(STDERR, "Ingrediente inexistente: $in ($prod)\n"); exit(1); }
        $recetaExpl[$prod][$in] = ($recetaExpl[$prod][$in] ?? 0) + $c;
    }
}
$sinReceta = array_diff(array_keys($productos), array_keys($recetaExpl));
if ($sinReceta) { fwrite(STDERR, "Sin receta: " . implode(', ', $sinReceta) . "\n"); exit(1); }
$costoProd = [];
foreach ($recetaExpl as $p => $ings) { $t = 0; foreach ($ings as $in => $c) $t += $c * $costoIng[$in]; $costoProd[$p] = $t; }

/* ───────────────────────── Comportamiento de compra ───────────────────────── */
$POP = [   // popularidad relativa dentro de su categoría (por defecto 3)
 'Chilaquiles'=>14,'Enmoladas'=>9,'Enchiladas Suizas'=>8,'Huevos al Gusto'=>7,'Molletes'=>6,'Casa Pestalozzi'=>6,'Huevos Módena'=>5,
 'Toast de Salmón Ahumado'=>5,'Pan Francés Estilo C.P.'=>6,'Omelette Fitness'=>5,'Enfrijoladas'=>5,'Cecina y Huevo con Chorizo'=>4,
 'Sopes con Cecina o Arrachera'=>4,'Huevos Pamplona'=>2,'Baguette de Jamón Serrano'=>2,'Baguette de Magret de Pollo'=>2,'Baguette con Arrachera'=>3,
 'Croissant con Huevo y Estragón'=>3,'Sándwich'=>2,
 'Hamburguesa de la Casa'=>10,'Tacos de Cochinita'=>7,'Tacos de Camarón Rebozados'=>6,'Filete de Res en su Jugo'=>5,'Salmón al Horno'=>2.5,
 'Atún Sellado'=>4,'Tacos de Vacío'=>5,'Vacío en Escalopas'=>3,'Rib Eye (450 grs.)'=>2,'New York (450 grs.)'=>1.2,
 'Spaguetti a la Boloñesa'=>9,'Fetuccini a los Cuatro Quesos y Camarones'=>6,'Rigatoni al Limón con Camarones y Parmesano'=>5,
 "Spaguetti a l'Arrabbiata con Camarones y Parmesano"=>4,'Spaguetti al Pomodoro y Parmesano'=>4,'Lasagna de Filete de Res'=>5,
 'Margarita'=>8,'Burrata'=>7,'Milano'=>6,'Camarones a los 4 Quesos'=>4,
 'Frutos Rojos'=>5,'Magret de Pollo'=>5,'Ciruela Betabel'=>3,'Jamón Serrano con Perlas de Melón'=>3,'Pasta Corta con Pollo'=>3,
 'Aros de Calamar'=>6,'Tostadas de Atún'=>8,'Torreta de Salmón'=>4,'Tiradito de Atún'=>5,'Carpaccio de Salmón'=>3,'Camarones al Ajillo'=>4,
 'Espárragos al Horno'=>2,'Queso Burrata con Jitomates Cherrys'=>6,
 'Mix de 3 Brusquetas'=>6,'Aceitunas Temperadas con Aceite de Chile'=>3,'Tabla Mixta'=>5,'Papas a la Francesa con Parmesano'=>8,
 'Café Americano'=>10,'Cappuccino'=>8,'Latte'=>8,'Café de Olla'=>5,'Té / Infusión'=>3,'Chocolate Caliente'=>3,
 'Jugo de Naranja'=>10,'Jugo Verde'=>7,'Smoothie de Fresa'=>4,'Limonada Natural'=>3,'Agua de Coco'=>2,
 'Aperol Spritz'=>8,'Margaritas'=>9,'Mezcalitas'=>7,'Gin Tonic'=>7,'Gin Cocktails'=>3,'St. Germain Spritz'=>3,'Pestalozzi Martini'=>3,
 'Pestalozzi Negroni'=>3,'Tequila Negroni'=>2,'Batanga Tequileño'=>3,'Espresso Martini'=>4,'Coctelería Clásica'=>3,
 'Modelo Especial'=>8,'Victoria'=>6,'Estrella Galicia'=>5,'1906'=>3,'Estrella Galicia de Barril'=>5,
 'Regiones de Escocia'=>2,'Glenmorangie'=>2,'Los Grandes Clásicos'=>3,'Clásicos del Tequila'=>4,'Cata Tequileño'=>3,
];
$porCat = [];
foreach ($productos as $n => $p) $porCat[$p['cat']][$n] = (float)($POP[$n] ?? 3);
unset($porCat['Desayunos']['Plato de Fruta Mixta'], $porCat['Desayunos']['Copa Antioxidante']);
$SIN_ALCOHOL_COMIDA = ['Agua Fresca'=>8,'Limonada Natural'=>5,'Naranjada/Limonada'=>4,'Refresco'=>6,'Refrescos de Barra'=>2,
  'Agua Mineral'=>6,'Agua Natural'=>3,'Mocktails'=>2,'Piñada'=>2,'Suero de Limón'=>2,'Jugo Verde'=>1.5];
$CAFE = ['Café Americano'=>10,'Cappuccino'=>8,'Latte'=>8,'Café de Olla'=>5,'Té / Infusión'=>3,'Chocolate Caliente'=>3];
$CAFE_SOBREMESA = ['Café Americano'=>9,'Cappuccino'=>6,'Latte'=>3,'Té / Infusión'=>3];
$JUGOS = ['Jugo de Naranja'=>10,'Jugo Verde'=>7,'Smoothie de Fresa'=>4,'Limonada Natural'=>3,'Agua de Coco'=>2];

function servicio(int $h): string { return $h < 13 ? 'desayuno' : ($h < 18 ? 'comida' : 'cena'); }

/** Devuelve [[nombre, comensal|null, cantidad, minutoDesdeApertura], …] */
function comanda(int $n, string $srv, int $dow, bool $llevar, int $hora, bool $sandwichOk): array {
    global $porCat, $SIN_ALCOHOL_COMIDA, $CAFE, $CAFE_SOBREMESA, $JUGOS;
    $out = [];
    $finde = in_array($dow, [0, 5, 6], true);
    $des = $porCat['Desayunos'];
    if (!$sandwichOk) unset($des['Sándwich']);

    if ($llevar) {
        if ($srv === 'desayuno') { $out[] = [elegir($des), null, 1, 2]; if (chance(.8)) $out[] = [elegir($CAFE), null, 1, 2]; }
        else { $out[] = [elegir(['Hamburguesa de la Casa'=>5,'Tacos de Cochinita'=>4,'Spaguetti a la Boloñesa'=>3,'Margarita'=>3,'Magret de Pollo'=>2,'Baguette con Arrachera'=>2]), null, 1, 2];
               if (chance(.6)) $out[] = [elegir($SIN_ALCOHOL_COMIDA + ['Café Americano'=>4]), null, 1, 2]; }
        return $out;
    }

    $platos = [];
    for ($c = 1; $c <= $n; $c++) {
        if ($srv === 'desayuno') {
            if (chance(.93)) { $pl = elegir($des); $out[] = [$pl, $c, 1, entre(4, 9)]; $platos[] = $pl; }
            else $out[] = [chance(.6) ? 'Plato de Fruta Mixta' : 'Copa Antioxidante', $c, 1, entre(4, 9)];
            if (chance(.07)) $out[] = ['Plato de Fruta Mixta', $c, 1, entre(3, 6)];
            if (chance(.78)) {
                $w = $CAFE;
                if (isset($pl) && in_array($pl, ['Chilaquiles','Enmoladas','Enchiladas Suizas','Casa Pestalozzi','Enfrijoladas'], true)) $w['Café de Olla'] *= 2.2;
                if (isset($pl) && in_array($pl, ['Pan Francés Estilo C.P.','Toast de Salmón Ahumado','Croissant con Huevo y Estragón'], true)) { $w['Cappuccino'] *= 2; $w['Latte'] *= 2; }
                $cf = elegir($w);
                $out[] = [$cf, $c, ($cf === 'Café Americano' && chance(.22)) ? 2 : 1, entre(2, 5)];
            }
            if (chance($finde ? .45 : .33)) $out[] = [elegir($JUGOS), $c, 1, entre(2, 6)];
            elseif (chance(.06)) $out[] = ['Agua Fresca', $c, 1, entre(2, 6)];
            unset($pl);
            continue;
        }
        // comida / cena
        if ($srv === 'comida' && chance($finde && $dow !== 5 ? .30 : .18)) {
            $sopa = ($dow === 0 || $dow === 6) && chance(.55) ? 'Sopa Especial de Fin de Semana' : 'Crema del Día';
            $out[] = [$sopa, $c, 1, entre(6, 12)];
        }
        if ($srv === 'comida' && $hora <= 13 && chance(.25)) { $pl = elegir($des); }
        else {
            $catW = $srv === 'comida' ? ['Platos Fuertes'=>34,'Pastas'=>25,'Pizzas'=>21,'Ensaladas'=>14] : ['Pizzas'=>32,'Platos Fuertes'=>30,'Pastas'=>25,'Ensaladas'=>8];
            $pl = ($srv === 'cena' && chance(.12)) ? null : elegir($porCat[elegir($catW)]);
        }
        if ($pl) { $out[] = [$pl, $c, 1, entre(12, 22)]; $platos[] = $pl; }
        $esPizza = $pl && isset($porCat['Pizzas'][$pl]);
        $pAlc = $srv === 'cena' ? .62 : ($finde ? .45 : .33);
        $rondas = 1 + (chance($srv === 'cena' ? .38 : .22) ? 1 : 0);
        for ($r = 0; $r < $rondas; $r++) {
            $min = $r === 0 ? entre(2, 6) : entre(30, 50);
            if (chance($pAlc)) {
                $cerveza = chance($esPizza ? .6 : .38);
                $bebida = $cerveza ? elegir($porCat['Cervezas']) : elegir($porCat['Cocktails']);
            } else {
                $bebida = elegir($SIN_ALCOHOL_COMIDA);
                if ($r > 0 && chance(.6)) continue;   // el refresco no suele repetirse
            }
            $out[] = [$bebida, $c, 1, $min];
        }
        if (chance($srv === 'comida' ? .28 : .12)) $out[] = [elegir($CAFE_SOBREMESA), $c, 1, entre(55, 75)];
    }
    if ($srv !== 'desayuno') {
        if (chance($srv === 'comida' ? .38 : .45)) {
            $k = $n >= 5 ? 2 : 1; $ent = $porCat['Entradas'];
            if (in_array('Tacos de Vacío', $platos, true) || in_array('Hamburguesa de la Casa', $platos, true)) $ent['Aros de Calamar'] *= 1.6;
            for ($i = 0; $i < $k; $i++) { $e = elegir($ent); unset($ent[$e]); $out[] = [$e, null, 1, entre(5, 10)]; }
        }
        if (chance($srv === 'comida' ? .18 : .40)) $out[] = [elegir($porCat['Para Picar']), null, $n >= 5 ? 2 : 1, entre(5, 12)];
        if ($srv === 'cena' && $n >= 2 && chance(in_array($dow, [5, 6], true) ? .06 : .03)) $out[] = [elegir($porCat['Tablas de Degustación']), null, 1, entre(40, 60)];
    }
    // Agrupa repeticiones del mismo platillo para el mismo comensal, como el POS.
    $agr = [];
    foreach ($out as [$nom, $com, $cant, $min]) {
        $k = $nom . '|' . ($com ?? 'g') . '|' . ($min > 25 ? 'r2' : 'r1');
        if (isset($agr[$k])) $agr[$k][2] += $cant; else $agr[$k] = [$nom, $com, $cant, $min];
    }
    return array_values($agr);
}

/* ───────────────────────── Calendario ───────────────────────── */
$horarios = [];
$res = $db->query("SELECT dia_semana, abierto, hora_apertura, hora_cierre FROM horarios_operacion");
while ($r = $res->fetch_assoc()) $horarios[(int)$r['dia_semana']] = $r;
$excepciones = [];
$res = $db->query("SELECT fecha, tipo, hora_apertura, hora_cierre FROM excepciones_operacion WHERE activo=1");
while ($r = $res->fetch_assoc()) $excepciones[$r['fecha']] = $r;

$PERFIL = [8=>3.2, 9=>7.0, 10=>8.0, 11=>6.0, 12=>3.5, 13=>5.0, 14=>8.5, 15=>6.5, 16=>3.0, 17=>2.2, 18=>2.8, 19=>4.5, 20=>5.5, 21=>2.5, 22=>0.8];
function multDia(int $dow, int $h): float {
    switch ($dow) {
        case 0: return $h < 13 ? 1.75 : 1.25;
        case 1: return 0.75;
        case 2: return 0.85;
        case 3: return 0.90;
        case 4: return 1.00;
        case 5: return $h < 13 ? 1.0 : ($h < 18 ? 1.10 : 1.45);
        case 6: return $h < 13 ? 1.65 : ($h < 18 ? 1.30 : 1.40);
    }
    return 1.0;
}
function rampa(DateTimeImmutable $d): float {
    // Arranque en junio, se asienta en otoño; diciembre sube por temporada.
    $pts = ['2026-06-01'=>.66,'2026-06-30'=>.72,'2026-07-31'=>.78,'2026-08-31'=>.80,'2026-09-30'=>.88,'2026-10-31'=>.96,'2026-11-30'=>1.03,'2026-12-31'=>1.10];
    $t = $d->getTimestamp(); $prevK = null; $prevV = null;
    foreach ($pts as $k => $v) {
        $kt = strtotime($k);
        if ($t <= $kt) { if ($prevK === null) return $v; $f = ($t - $prevK) / ($kt - $prevK); return $prevV + $f * ($v - $prevV); }
        $prevK = $kt; $prevV = $v;
    }
    return end($pts);
}
$ESPECIALES = [   // fecha => [multiplicador, desde hora]
 '2026-06-21' => [1.35, 0],   // Día del Padre
 '2026-09-15' => [1.55, 18],  // Noche mexicana
 '2026-09-16' => [0.85, 0],
 '2026-11-02' => [1.10, 0],
 '2026-11-14' => [1.12, 0], '2026-11-15' => [1.12, 0],   // Buen Fin
 '2026-11-16' => [1.20, 0],   // puente de la Revolución
 '2026-07-20' => [0.85, 0], '2026-08-10' => [0.88, 0], // semanas flojas de vacaciones
];
function aMin(string $hhmm): int { [$h, $m] = array_map('intval', explode(':', $hhmm)); return $h * 60 + $m; }

/* ───────────────────────── Personal ───────────────────────── */
function meseros(DateTimeImmutable $d, int $h): array {
    $f = $d->format('Y-m-d'); $dow = (int)$d->format('w');
    $p = [];
    if ($dow !== 1) $p[2] = $h < 16 ? 3 : 1;                       // Carlos, mañanas
    if ($dow !== 2) $p[3] = $h < 16 ? 2 : 2;                       // Valeria
    if ($f <= '2026-08-31' && $dow !== 3) $p[6] = $h >= 14 ? 3 : 1; // Daniel, tardes (se fue en agosto)
    if ($f >= '2026-08-18' && $dow !== 3) $p[5] = $h >= 14 ? 3 : 1; // Emilio entra en agosto
    if (!$p) $p = [2 => 1, 3 => 1];
    return $p;
}

$NOMBRES = ['Ana','Sofía','Valentina','Regina','Camila','Fernanda','Mariana','Daniela','Lucía','Paula','Andrea','Ximena','Renata','Gabriela','Alejandra','Patricia','Laura','Mónica','Isabel','Carmen',
 'Diego','Santiago','Sebastián','Mateo','Emiliano','Andrés','Rodrigo','Alejandro','Javier','Ricardo','Fernando','Jorge','Luis','Pablo','Arturo','Héctor','Eduardo','Iván','Óscar','Raúl'];
$APELLIDOS = ['García','Hernández','Martínez','López','González','Rodríguez','Pérez','Sánchez','Ramírez','Flores','Gómez','Morales','Vázquez','Jiménez','Reyes','Díaz','Torres','Gutiérrez','Ruiz','Mendoza',
 'Aguilar','Ortiz','Castillo','Romero','Álvarez','Chávez','Rivera','Juárez','Domínguez','Herrera','Medina','Castro','Vargas','Ramos','Navarro','Salazar','Cervantes','Ibarra','Sandoval','Fuentes'];
function persona(): string { global $NOMBRES, $APELLIDOS; return $NOMBRES[array_rand($NOMBRES)] . ' ' . $APELLIDOS[array_rand($APELLIDOS)]; }

/* ───────────────────────── Simulación ───────────────────────── */
$MESAS = []; for ($i = 1; $i <= 11; $i++) $MESAS[$i] = 4;
$BARRAS = [12 => 8, 15 => 6, 16 => 6];
$LLEVAR = 14;

$nextTicket = 1001;
$nextItem = (int)$db->query("SELECT COALESCE(MAX(id),0) FROM ticket_items")->fetch_row()[0] + 5001;
$tickets = []; $items = []; $tmesas = []; $pagos = []; $resvs = []; $resvMesas = [];
$perdidos = 0;

for ($d = $INICIO; $d <= $ahora; $d = $d->modify('+1 day')) {
    $f = $d->format('Y-m-d'); $dow = (int)$d->format('w');
    $hor = $horarios[$dow];
    $ap = $hor['hora_apertura']; $ci = $hor['hora_cierre']; $abierto = (int)$hor['abierto'] === 1;
    if (isset($excepciones[$f])) {
        if ($excepciones[$f]['tipo'] === 'cerrado') $abierto = false;
        else { $ap = $excepciones[$f]['hora_apertura']; $ci = $excepciones[$f]['hora_cierre']; }
    }
    if (!$abierto) continue;
    $apM = aMin(substr($ap, 0, 5)); $ciM = aMin(substr($ci, 0, 5));
    $ultimaEntrada = $ciM - 45;
    $ruido = exp(normal(0, 0.12));
    $quincena = in_array((int)$d->format('j'), [14, 15, 16, 29, 30, 31, 1], true) ? 1.07 : 1.0;
    $lluvia = ($f >= '2026-06-10' && $f <= '2026-09-30') && chance(.35);   // tarde de lluvia
    $esp = $ESPECIALES[$f] ?? null;

    $libreMesa = array_fill_keys(array_keys($MESAS), 0);
    $ocupBarra = [12 => [], 15 => [], 16 => []];   // lista de [fin, personas]

    for ($m = $apM; $m <= $ultimaEntrada; $m += 15) {
        $h = intdiv($m, 60);
        $tasa = ($PERFIL[$h] ?? 0) / 4 * $ESCALA * multDia($dow, $h) * rampa($d) * $ruido * $quincena;
        if ($lluvia && $h >= 16 && $h <= 20) $tasa *= 0.78;
        if ($esp && $h >= $esp[1]) $tasa *= $esp[0];
        // La primera media hora se llena despacio.
        if ($m - $apM < 30) $tasa *= 0.6;
        $llegadas = poisson($tasa);
        for ($a = 0; $a < $llegadas; $a++) {
            $min = $m + entre(0, 14);
            $momento = $d->setTime(intdiv($min, 60), $min % 60, entre(0, 59));
            $srv = servicio(intdiv($min, 60));
            $n = (int)elegir($srv === 'desayuno' ? ['1'=>15,'2'=>42,'3'=>18,'4'=>18,'5'=>4,'6'=>3] : ($srv === 'comida' ? ['1'=>10,'2'=>38,'3'=>18,'4'=>22,'5'=>6,'6'=>4,'8'=>2] : ['1'=>6,'2'=>46,'3'=>16,'4'=>22,'5'=>5,'6'=>4,'8'=>1]));
            $dur = $srv === 'desayuno' ? entre(48, 80) : ($srv === 'comida' ? entre(65, 110) : entre(80, 130));
            if ($n >= 5) $dur += 15;
            $fin = min($min + $dur, $ciM + 25);
            // Asignación de lugar.
            $asignadas = [];
            $barra = null;
            if ($n <= 2 && chance(.38)) {
                foreach ($BARRAS as $bid => $cap) {
                    $ocupBarra[$bid] = array_values(array_filter($ocupBarra[$bid], fn($o) => $o[0] > $min));
                    $usados = array_sum(array_column($ocupBarra[$bid], 1));
                    if ($usados + $n <= $cap) { $barra = $bid; break; }
                }
            }
            if ($barra === null) {
                $necesita = $n <= 4 ? 1 : 2;
                $libres = array_keys(array_filter($libreMesa, fn($t) => $t <= $min));
                shuffle($libres);
                if (count($libres) >= $necesita) $asignadas = array_slice($libres, 0, $necesita);
                elseif ($n <= 2) {
                    foreach ($BARRAS as $bid => $cap) {
                        $ocupBarra[$bid] = array_values(array_filter($ocupBarra[$bid], fn($o) => $o[0] > $min));
                        if (array_sum(array_column($ocupBarra[$bid], 1)) + $n <= $cap) { $barra = $bid; break; }
                    }
                }
            }
            if (!$asignadas && $barra === null) { $perdidos++; continue; }
            if ($barra !== null) { $ocupBarra[$barra][] = [$fin, $n]; $lugares = [$barra]; $dur = (int)round($dur * .85); }
            else { foreach ($asignadas as $mid) $libreMesa[$mid] = $fin + 5; $lugares = $asignadas; }

            $cierre = $momento->modify("+{$dur} minutes")->modify('+' . entre(0, 59) . ' seconds');
            if ($cierre > $ahora) continue;   // sigue en la mesa: no se inventan tickets abiertos
            $sandwichOk = $momento->format('Y-m-d H:i:s') >= $altaSandwich;
            $com = comanda($n, $srv, $dow, false, intdiv($min, 60), $sandwichOk);
            $tickets[] = compact('momento', 'cierre', 'n', 'srv', 'dow', 'lugares', 'com') + ['llevar' => false, 'h' => intdiv($min, 60)];
        }
    }
    // Pedidos para llevar.
    $nLlevar = poisson(4.5 * rampa($d));
    for ($i = 0; $i < $nLlevar; $i++) {
        $min = entre($apM + 20, $ciM - 60);
        $momento = $d->setTime(intdiv($min, 60), $min % 60, entre(0, 59));
        $cierre = $momento->modify('+' . entre(12, 24) . ' minutes');
        if ($cierre > $ahora) continue;
        $srv = servicio(intdiv($min, 60));
        $com = comanda(1, $srv, $dow, true, intdiv($min, 60), $momento->format('Y-m-d H:i:s') >= $altaSandwich);
        $tickets[] = compact('momento', 'cierre', 'srv', 'dow', 'com') + ['n' => 1, 'lugares' => [$LLEVAR], 'llevar' => true, 'h' => intdiv($min, 60)];
    }
    // Tickets abiertos por error y cancelados sin consumo (pasa en todo POS).
    if (chance(.12)) {
        $min = entre($apM + 30, $ciM - 90);
        $momento = $d->setTime(intdiv($min, 60), $min % 60, entre(0, 59));
        if ($momento->modify('+5 minutes') <= $ahora)
            $tickets[] = ['momento' => $momento, 'cierre' => $momento->modify('+' . entre(2, 9) . ' minutes'), 'n' => entre(1, 4), 'srv' => servicio(intdiv($min, 60)), 'dow' => $dow, 'lugares' => [entre(1, 11)], 'com' => [], 'llevar' => false, 'cancelado' => true, 'h' => intdiv($min, 60)];
    }
}
usort($tickets, fn($a, $b) => $a['momento'] <=> $b['momento']);

/* ─────────── Materializa tickets, items, pagos, reservaciones ─────────── */
$NOTAS = ['Sin cebolla','Sin picante','Término medio','Término tres cuartos','Bien cocido','Salsa aparte','Sin crema','Leche deslactosada','Leche de almendra','Sin hielo','Extra queso','Sin gluten si es posible','Para compartir','Aderezo aparte','Huevos estrellados','Huevos revueltos'];
$stats = [];   // por mes
foreach ($tickets as $t) {
    $id = $nextTicket++;
    $mo = $t['momento']; $ci = $t['cierre'];
    $mes = $mo->format('Y-m');
    $cancelado = !empty($t['cancelado']);
    $mPool = meseros($mo, $t['h']);
    $mesero = (int)elegir(array_map('floatval', $mPool));
    $nombre = null; $resvId = null;
    // Reservaciones: más frecuentes en cena de fin de semana y desayuno de domingo.
    if (!$cancelado && !$t['llevar'] && $t['n'] >= 2) {
        $pR = $t['srv'] === 'cena' ? (in_array($t['dow'], [5, 6], true) ? .24 : .12) : ($t['srv'] === 'comida' ? .10 : ($t['dow'] === 0 ? .16 : .05));
        if ($t['n'] >= 5) $pR += .25;
        if (chance($pR)) {
            $nombre = persona();
            $hReserva = $mo->modify('-' . entre(0, 12) . ' minutes');
            $minR = (int)$hReserva->format('i'); $hReserva = $hReserva->setTime((int)$hReserva->format('H'), $minR - $minR % 15, 0);
            $creada = $mo->modify('-' . entre(1, 9) . ' days')->setTime(entre(10, 21), entre(0, 59), entre(0, 59));
            $resvs[] = ['nombre' => $nombre, 'fecha' => $mo->format('Y-m-d'), 'hora' => $hReserva->format('H:i:s'), 'n' => $t['n'], 'estado' => 'completada', 'cambio' => $ci, 'creada' => $creada, 'ticket' => $id, 'mesas' => $t['lugares']];
            $resvId = count($resvs);   // índice provisional
        } elseif (chance(.28)) {
            $nombre = $GLOBALS['NOMBRES'][array_rand($GLOBALS['NOMBRES'])];
        }
    }
    $subtotal = 0.0; $tItems = [];
    foreach ($t['com'] as [$nom, $comensal, $cant, $minOff]) {
        $p = $productos[$nom];
        $creado = $mo->modify('+' . min($minOff, max(1, (int)(($ci->getTimestamp() - $mo->getTimestamp()) / 60) - 8)) . ' minutes');
        $estado = chance(.011) ? 'cancelado' : 'entregado';
        $nota = chance(.07) ? $NOTAS[array_rand($NOTAS)] : null;
        $iid = $nextItem++;
        $tItems[] = [$iid, $id, $nom, $p['precio'], $p['cat'], $p['area'], $comensal, $cant, $nota, $estado, $creado];
        if ($estado !== 'cancelado') $subtotal += $p['precio'] * $cant;
    }
    // Pago y propina.
    $metodo = null; $propina = 0.0; $tPagos = [];
    if (!$cancelado) {
        $metodo = $t['llevar'] ? (chance(.55) ? 'tarjeta' : 'efectivo') : elegir($t['n'] >= 2 ? ['tarjeta'=>62,'efectivo'=>24,'dividido'=>14] : ['tarjeta'=>70,'efectivo'=>30]);
        if ($t['llevar']) $propina = chance(.25) ? (float)entre(1, 3) * 10 : 0.0;
        elseif ($metodo === 'tarjeta') $propina = chance(.93) ? round($subtotal * max(.05, min(.2, normal(.112, .025)))) : 0.0;
        elseif ($metodo === 'efectivo') $propina = chance(.74) ? round($subtotal * max(.05, min(.15, normal(.10, .02))) / 10) * 10 : 0.0;
        else {
            $k = min($t['n'], entre(2, 4));
            $propina = round($subtotal * max(.08, min(.18, normal(.115, .02))));
            $totalPagar = $subtotal + $propina; $base = floor($totalPagar / $k * 100) / 100; $acum = 0.0;
            for ($c = 1; $c <= $k; $c++) {
                $monto = $c < $k ? $base : round($totalPagar - $acum, 2); $acum += $monto;
                $tPagos[] = [$id, $c, chance(.7) ? 'tarjeta' : 'efectivo', $monto, $ci];
            }
        }
    }
    $tickets2[] = [$id, $t['n'], $nombre, $mo, $ci, $cancelado ? 'cancelado' : 'cerrado', $metodo, $propina, $resvId, $mesero, $t['lugares'], $t['llevar']];
    foreach ($tItems as $x) $items[] = $x;
    foreach ($tPagos as $x) $pagos[] = $x;
    if (!$cancelado) {
        $s = &$stats[$mes];
        $s['tickets'] = ($s['tickets'] ?? 0) + 1;
        $s['covers'] = ($s['covers'] ?? 0) + $t['n'];
        $s['ventas'] = ($s['ventas'] ?? 0) + $subtotal;
        $s['propinas'] = ($s['propinas'] ?? 0) + $propina;
        foreach ($tItems as $x) if ($x[9] !== 'cancelado') $s['cogs'] = ($s['cogs'] ?? 0) + $costoProd[$x[2]] * $x[7];
        unset($s);
    }
}
// Reservaciones que no llegaron a ticket: canceladas y no-shows.
$extra = [];
foreach ($resvs as $r) {
    if (chance(.11)) { $c = $r; $c['estado'] = 'cancelada'; $c['ticket'] = null; $c['nombre'] = persona(); $c['cambio'] = (new DateTimeImmutable($r['fecha'] . ' ' . $r['hora']))->modify('-' . entre(2, 48) . ' hours'); $extra[] = $c; }
    if (chance(.07)) { $c = $r; $c['estado'] = 'no_show'; $c['ticket'] = null; $c['nombre'] = persona(); $c['cambio'] = (new DateTimeImmutable($r['fecha'] . ' ' . $r['hora']))->modify('+25 minutes'); $extra[] = $c; }
}

/* ───────────────────────── Resumen ───────────────────────── */
$totalItems = count($items);
printf("Tickets: %d  Items: %d  Pagos div: %d  Reservaciones: %d (+%d sin ticket)  Perdidos por aforo: %d\n",
    count($tickets2), $totalItems, count($pagos), count($resvs), count($extra), $perdidos);
ksort($stats);
printf("%-8s %7s %7s %12s %9s %10s %6s %8s\n", 'mes', 'tickets', 'comens', 'ventas', 'tkt prom', 'cogs', 'cogs%', 'propinas');
foreach ($stats as $mes => $s) {
    printf("%-8s %7d %7d %12s %9.0f %10s %5.1f%% %8s\n", $mes, $s['tickets'], $s['covers'], number_format($s['ventas']), $s['ventas'] / $s['tickets'], number_format($s['cogs']), 100 * $s['cogs'] / $s['ventas'], number_format($s['propinas']));
}
$costoMesPrecio = [];
foreach ($costoProd as $p => $c) $costoMesPrecio[] = sprintf('%s %.0f%%', $p, 100 * $c / $productos[$p]['precio']);

if (!$COMMIT) { echo "(seco: no se escribió nada)\n"; return; }

require __DIR__ . '/simular-escribir.php';
