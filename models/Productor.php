<?php
// ============================================================
// modulo/models/Productor.php
// ============================================================

class Productor extends Model
{
    private string $table = 'productores';

    /** Todos los productores ordenados por nombre. */
    public function getAll(): array
    {
        return $this->fetchAll("SELECT * FROM {$this->table} ORDER BY productor_nombre");
    }

    /** Un productor por ID. */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM {$this->table} WHERE productor_id = ?",
            [$id]
        );
    }

    /**
     * Verifica si el productor tiene productos asociados.
     * Revisa la tabla real `producto` y, por compatibilidad, la antigua
     * `productos` (si existe en esta instalación).
     */
    public function tieneProductos(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM producto WHERE productor_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return true;
        }

        try {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM productos WHERE productor_id = ?');
            $stmt->execute([$id]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            return false;   // la tabla antigua no existe
        }
    }

    /** Crea un productor y retorna su nuevo ID. */
    public function create(
        string $nombre,
        string $contacto,
        string $email,
        string $telefono,
        string $pais
    ): int {
        $this->query(
            "INSERT INTO {$this->table}
                (productor_nombre, productor_contacto, productor_email, productor_telefono, productor_pais)
             VALUES (?, ?, ?, ?, ?)",
            [
                $nombre,
                $contacto ?: null,
                $email    ?: null,
                $telefono ?: null,
                $pais     ?: null,
            ]
        );
        return $this->lastInsertId();
    }

    /** Actualiza un productor. */
    public function update(
        int    $id,
        string $nombre,
        string $contacto,
        string $email,
        string $telefono,
        string $pais,
        int    $activo
    ): bool {
        return $this->execute(
            "UPDATE {$this->table}
             SET productor_nombre = ?, productor_contacto = ?, productor_email = ?,
                 productor_telefono = ?, productor_pais = ?, productor_activo = ?
             WHERE productor_id = ?",
            [
                $nombre,
                $contacto ?: null,
                $email    ?: null,
                $telefono ?: null,
                $pais     ?: null,
                $activo,
                $id,
            ]
        );
    }

    /** Desactiva o reactiva un productor (v18). */
    public function setActivo(int $id, int $activo): bool
    {
        return $this->execute(
            "UPDATE {$this->table} SET productor_activo = ? WHERE productor_id = ?",
            [$activo, $id]
        );
    }

    /** Total de productores. */
    public function total(): int
    {
        return $this->countAll($this->table);
    }
}
