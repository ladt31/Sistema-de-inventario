<?php
// ============================================================
// modulo/models/Asignacion.php
// ============================================================

class Asignacion extends Model
{
    private string $table = 'producto_departamento';

    /**
     * Departamentos asignados a un producto.
     */
    public function getDepartamentosDeProducto(int $productoId): array
    {
        return $this->fetchAll(
            "SELECT pd.pd_id, d.departamento_id, d.departamento_nombre, d.departamento_codigo
             FROM {$this->table} pd
             JOIN departamentos d ON d.departamento_id = pd.departamento_id
             WHERE pd.producto_id = ?
             ORDER BY d.departamento_nombre",
            [$productoId]
        );
    }

    /**
     * Resumen de asignaciones: cada departamento con su lista de productos.
     */
    public function getResumenPorDepartamento(): array
    {
        return $this->fetchAll(
            "SELECT d.departamento_id, d.departamento_nombre, d.departamento_codigo, d.departamento_activo,
                    COUNT(pd.producto_id) AS total_productos
             FROM departamentos d
             LEFT JOIN {$this->table} pd ON pd.departamento_id = d.departamento_id
             GROUP BY d.departamento_id, d.departamento_nombre, d.departamento_codigo, d.departamento_activo
             ORDER BY d.departamento_nombre"
        );
    }

    /**
     * Productos de un departamento específico.
     */
    public function getProductosDeDepartamento(int $departamentoId): array
    {
        return $this->fetchAll(
            "SELECT p.producto_nombre, p.producto_codigo, pd.pd_id
             FROM {$this->table} pd
             JOIN productos p ON p.producto_id = pd.producto_id
             WHERE pd.departamento_id = ?
             ORDER BY p.producto_nombre",
            [$departamentoId]
        );
    }

    /**
     * Reemplaza todas las asignaciones de un producto.
     * Borra las anteriores e inserta las nuevas.
     */
    public function sincronizar(int $productoId, array $departamentoIds): int
    {
        // Eliminar asignaciones previas
        $this->execute(
            "DELETE FROM {$this->table} WHERE producto_id = ?",
            [$productoId]
        );

        // Insertar nuevas
        $insertados = 0;
        if (!empty($departamentoIds)) {
            $stmt = $this->db->prepare(
                "INSERT IGNORE INTO {$this->table} (producto_id, departamento_id) VALUES (?, ?)"
            );
            foreach ($departamentoIds as $depId) {
                $stmt->execute([$productoId, (int) $depId]);
                $insertados++;
            }
        }

        return $insertados;
    }

    /**
     * Quita una única asignación por su ID de pivote (pd_id).
     */
    public function quitarUna(int $pdId): bool
    {
        return $this->execute(
            "DELETE FROM {$this->table} WHERE pd_id = ?",
            [$pdId]
        );
    }

    /** Total de asignaciones. */
    public function total(): int
    {
        return $this->countAll($this->table);
    }
}
