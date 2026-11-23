-- §20 (22 nov 2026): almacén de consumo predeterminado por área de producción.
-- Idempotente: añade la columna y su FK sólo si faltan. No asigna almacenes ni
-- toca saldos, asociaciones u orígenes; eso ocurre al configurarlo en Almacenes.
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='areas_produccion' AND COLUMN_NAME='almacen_consumo_id');
SET @sql := IF(@col=0, 'ALTER TABLE areas_produccion ADD COLUMN almacen_consumo_id BIGINT UNSIGNED NULL AFTER orden', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='areas_produccion' AND CONSTRAINT_NAME='fk_area_almacen_consumo');
SET @sql := IF(@fk=0, 'ALTER TABLE areas_produccion ADD CONSTRAINT fk_area_almacen_consumo FOREIGN KEY(almacen_consumo_id) REFERENCES almacenes(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
