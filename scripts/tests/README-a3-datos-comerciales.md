# A3: independencia comercial por negocio

`productos_oferta` proyecta `nombre`, `descripcion` e `img` desde
`oferta_datos_comerciales`: cada escritura local modifica sólo la fila de su
oferta, sin tocar la identidad técnica (`productos`) ni la oferta de otro negocio.
El código del menú falla cerrado (`DatosComercialesOferta::exigirA3()`) si la base
no tiene el marcador `a3-datos-comerciales-local-v1`.

## Esquema

A1 y A3 ya no son migraciones aparte: la tabla, la vista y los marcadores viven
en `database/ddl.sql`, y la fila comercial de cada oferta versionada se crea al
final de `database/deploy.sql` (menú preservado) y de `database/development.sql`
(fixtures). Una base anterior a A3 se reinstala con
`php scripts/desarrollo/instalar.php` sobre una base nueva; las migraciones y su
preflight siguen en el historial de git si alguna vez hiciera falta consultarlos.

Una oferta insertada en `development.sql` después del bloque final de datos
comerciales no aparece en `productos_oferta`: los fixtures nuevos van antes.

## Verificación aislada

El runner crea una base `cp_multinegocio_test_*` propia con los tres archivos,
comprueba el contrato de la vista y los datos comerciales de cada oferta, CRUD
independiente por negocio, permisos, rollback, lectores administrativo, público,
PDF y POS y snapshots de tickets, y elimina la base al terminar.

```powershell
npm run test:menu:a3:db -- --host HOST --base BASE --entorno development
```
