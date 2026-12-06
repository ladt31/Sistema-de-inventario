<?php
// ============================================================
// modulo/models/Producto.php
// ============================================================

class Producto extends Model
{
    private string $table = 'productos';

    /** Todos los productos con nombre del productor y cantidad de departamentos. */
    public function getAll(): array
    {
        return $this->fetchAll(
            "SELECT p.*,
                    pr.productor_nombre,
                    (SELECT COUNT(*) FROM producto_departamento pd
                     WHERE pd.producto_id = p.producto_id) AS num_deps
             FROM {$this->table} p
             LEFT JOIN productores pr ON pr.productor_id = p.productor_id
             ORDER BY p.producto_nombre"
        );
    }

    /** Un producto por ID. */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM {$this->table} WHERE producto_id = ?",
            [$id]
        );
    }

    /** Verifica si el código ya está en uso (excluyendo un ID). */
    public function existsCodigo(string $codigo, int $excludeId = 0): bool
    {
        return $this->fetchOne(
            "SELECT producto_id FROM {$this->table}
             WHERE producto_codigo = ? AND producto_id <> ?",
            [$codigo, $excludeId]
        ) !== null;
    }

    /** Crea un producto y retorna su nuevo ID. */
    public function create(
        string  $nombre,
        string  $descripcion,
        string  $codigo,
        int     $stock,
        ?int    $productorId,
        ?string $fechaVencimiento = null
    ): int {
        $this->query(
            "INSERT INTO {$this->table}
                (producto_nombre, producto_descripcion, producto_codigo,
                 producto_stock, productor_id, producto_fecha_vencimiento)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$nombre, $descripcion, $codigo, $stock, $productorId, $fechaVencimiento]
        );
        return $this->lastInsertId();
    }

    /** Actualiza un producto. */
    public function update(
        int     $id,
        string  $nombre,
        string  $descripcion,
        string  $codigo,
        int     $stock,
        ?int    $productorId,
        int     $activo,
        ?string $fechaVencimiento = null
    ): bool {
        return $this->execute(
            "UPDATE {$this->table}
             SET producto_nombre = ?, producto_descripcion = ?, producto_codigo = ?,
                 producto_stock = ?, productor_id = ?,
                 producto_activo = ?, producto_fecha_vencimiento = ?
             WHERE producto_id = ?",
            [$nombre, $descripcion, $codigo, $stock, $productorId, $activo, $fechaVencimiento, $id]
        );
    }

    /** Desactiva o reactiva un producto (v18: ya no se eliminan). */
    public function setActivo(int $id, int $activo): bool
    {
        return $this->execute(
            "UPDATE {$this->table} SET producto_activo = ? WHERE producto_id = ?",
            [$activo, $id]
        );
    }

    /** Total de productos. */
    public function total(): int
    {
        return $this->countAll($this->table);
    }
}
