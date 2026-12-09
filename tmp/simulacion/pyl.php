<?php
// Estado de resultados por mes con las mismas fórmulas que AdminFinanzasController.
chdir('/Users/emilioguzman/Documents/casa-pestalozzi-alx');
require 'includes/app.php';
$db = Model\Producto::getDB();
$costo = []; $res = $db->query("SELECT id, nombre FROM productos");
while ($r = $res->fetch_assoc()) $costo[$r['nombre']] = Services\Inventory\Inventario::costoDeProducto((int)$r['id']);
$gastos = (float)$db->query("SELECT SUM(monto) FROM gastos_fijos WHERE activo=1")->fetch_row()[0];
printf("%-8s %11s %9s %6s %8s %11s %7s\n", 'mes', 'ingresos', 'cogs', 'cogs%', 'merma', 'neta', 'margen');
foreach (['2026-06','2026-07','2026-08','2026-09','2026-10','2026-11'] as $m) {
  $ini = "$m-01"; $fin = date('Y-m-t', strtotime($ini)); $dias = (int)date('t', strtotime($ini));
  $f = "AND COALESCE(t.hora_cierre,t.hora_apertura) BETWEEN '$ini 00:00:00' AND '$fin 23:59:59'";
  $ing = 0; $cogs = 0;
  $r = $db->query("SELECT ti.nombre, SUM(ti.cantidad) u, SUM(ti.precio*ti.cantidad) v FROM ticket_items ti JOIN tickets t ON t.id=ti.ticket_id WHERE t.estado='cerrado' AND ti.estado<>'cancelado' $f GROUP BY ti.nombre");
  while ($x = $r->fetch_assoc()) { $ing += $x['v']; $cogs += $costo[$x['nombre']] * $x['u']; }
  $merma = (float)$db->query("SELECT COALESCE(SUM(ABS(cantidad)*costo_unitario),0) FROM movimientos_inventario WHERE tipo='merma' AND created_at BETWEEN '$ini 00:00:00' AND '$fin 23:59:59'")->fetch_row()[0];
  $neta = $ing - $cogs - $merma - $gastos * $dias / 30;
  printf("%-8s %11s %9s %5.1f%% %8s %11s %6.1f%%\n", $m, number_format($ing), number_format($cogs), 100*$cogs/$ing, number_format($merma), number_format($neta), 100*$neta/$ing);
}
