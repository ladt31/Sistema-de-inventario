<?php
// ============================================================
// modulo/models/Model.php
// Clase base abstracta para todos los modelos
// ============================================================

abstract class Model
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Ejecuta una consulta preparada y retorna el PDOStatement.
     */
    protected function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Retorna todos los registros que coinciden.
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Retorna un solo registro o null si no existe.
     */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row ?: null;
    }

    /**
     * Ejecuta y retorna true si se afectó al menos una fila.
     */
    protected function execute(string $sql, array $params = []): bool
    {
        return $this->query($sql, $params)->rowCount() > 0;
    }

    /**
     * Retorna el ID del último INSERT.
     */
    protected function lastInsertId(): int
    {
        return (int) $this->db->lastInsertId();
    }

    /**
     * Retorna el total de filas de una tabla.
     */
    public function countAll(string $table): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    }
}
