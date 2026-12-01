# Actualización segura: compras con varios ítems

Esta versión agrega `cash_receipt_items` y conserva `cash_receipts`, sus columnas, los movimientos y los pagos existentes. La migración copia cada recibo histórico sin ítems a una partida de posición 1. Para mantener el mismo total que mostraban los reportes antes de actualizar, usa el `subtotal` guardado y, en recibos antiguos sin ese campo, el valor de `cancelled_total` que ya usaba el reporte como respaldo. Las compras nuevas sí calculan cada partida con peso × precio/g. La copia es idempotente: si una partida ya existe, no vuelve a insertarla. No ejecuta seeders ni modifica recibos, pagos o movimientos históricos.

## Antes de actualizar producción

1. Programa la actualización en un periodo acordado con la operación de caja.
2. Confirma el último respaldo completo y pruébalo restaurándolo en una base aislada. Conserva una segunda copia sin acceso desde la aplicación.
3. Despliega esta revisión sin cambiar el `.env` de producción. No ejecutes `migrate:fresh`, seeders, ni un rollback de migraciones.
4. Revisa `php artisan migrate:status` y confirma que la única migración pendiente sea `2026_12_01_000001_create_cash_receipt_items_table`.
5. Ejecuta `php artisan migrate --force` una vez. La migración crea la tabla y completa las partidas históricas dentro del lote de migración; puede repetirse sin duplicar las filas ya copiadas.
6. Construye los assets con la versión de Node definida por el proyecto y ejecuta `npm run build`.
7. Verifica en la base recién actualizada que no existan recibos sin partida y que el total de las partidas coincida con el total guardado en el recibo:

```sql
SELECT COUNT(*) AS recibos_sin_partida
FROM cash_receipts AS r
WHERE NOT EXISTS (
    SELECT 1
    FROM cash_receipt_items AS i
    WHERE i.cash_receipt_id = r.id
);

SELECT r.id, COALESCE(r.subtotal, r.cancelled_total) AS total_recibo,
       SUM(i.subtotal) AS total_partidas
FROM cash_receipts AS r
JOIN cash_receipt_items AS i ON i.cash_receipt_id = r.id
GROUP BY r.id, r.subtotal, r.cancelled_total
HAVING COALESCE(r.subtotal, r.cancelled_total) <> SUM(i.subtotal);
```

El primer resultado debe ser `0`; la segunda consulta no debe devolver filas. Compara también el número de recibos, pagos y movimientos con el respaldo. Las partidas no crean pagos ni movimientos.

## Reversión que conserva las partidas nuevas

Para volver a la aplicación anterior, revierte el código y deja `cash_receipt_items` intacta. Los campos históricos del recibo conservan el peso total, el precio y la ley promedio, el subtotal, el estado de pago y los códigos; los detalles por partida siguen almacenados en la tabla nueva para una futura reinstalación.

No ejecutes `php artisan migrate:rollback` ni elimines `cash_receipt_items`: la migración impide el `down()` cuando la tabla contiene partidas para evitar pérdida de datos. Si la reversión se debe a un problema de datos, conserva el respaldo y prepara una migración correctiva; no restaures encima de operaciones posteriores sin reconciliarlas.

## Pruebas aisladas

- `php artisan test` ejecuta las pruebas sobre SQLite en memoria.
- `npm run test:e2e` crea una base MySQL aleatoria `sistema_oro_e2e_*`, corre los seeders de prueba solo allí y la elimina al finalizar. Usa un servidor MySQL local de pruebas; no apuntes `DB_HOST` a producción.
- La interfaz E2E guarda capturas reales en `storage/app/testing/visual/`.
