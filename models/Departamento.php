<?php
// ============================================================
// modulo/models/Departamento.php
// ============================================================

class Departamento extends Model
{
    private string $table = 'departamentos';

    /** Todos los departamentos ordenados por nombre. */
    public function getAll(): array
    {
        return $this->fetchAll("SELECT * FROM {$this->table} ORDER BY departamento_nombre");
    }

    /** Un departamento por ID. */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM {$this->table} WHERE departamento_id = ?",
            [$id]
        );
    }

    /** Verifica si el código ya está en uso (excluyendo un ID). */
    public function existsCodigo(string $codigo, int $excludeId = 0): bool
    {
        return $this->fetchOne(
            "SELECT departamento_id FROM {$this->table}
             WHERE departamento_codigo = ? AND departamento_id <> ?",
            [$codigo, $excludeId]
        ) !== null;
    }

    /** Crea un departamento y retorna su nuevo ID. */
    public function create(string $nombre, string $descripcion, string $codigo): int
    {
        $this->query(
            "INSERT INTO {$this->table}
                (departamento_nombre, departamento_descripcion, departamento_codigo)
             VALUES (?, ?, ?)",
            [$nombre, $descripcion, $codigo]
        );
        return $this->lastInsertId();
    }

    /** Actualiza un departamento. */
    public function update(int $id, string $nombre, string $descripcion, string $codigo, int $activo): bool
    {
        return $this->execute(
            "UPDATE {$this->table}
             SET departamento_nombre = ?, departamento_descripcion = ?,
                 departamento_codigo = ?, departamento_activo = ?
             WHERE departamento_id = ?",
            [$nombre, $descripcion, $codigo, $activo, $id]
        );
    }

    /** Desactiva o reactiva un departamento (v18). */
    public function setActivo(int $id, int $activo): bool
    {
        return $this->execute(
            "UPDATE {$this->table} SET departamento_activo = ? WHERE departamento_id = ?",
            [$activo, $id]
        );
    }

    /** Total de departamentos. */
    public function total(): int
    {
        return $this->countAll($this->table);
    }
}
