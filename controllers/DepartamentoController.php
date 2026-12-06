<?php
// ============================================================
// modulo/controllers/DepartamentoController.php  (v18)
// ============================================================

class DepartamentoController extends Controller
{
    private Departamento $model;

    public function __construct()
    {
        parent::__construct();
        $this->model = new Departamento();
    }

    public function handle(): void
    {
        $this->validateCsrf();

        match ($this->postString('accion')) {
            'crear'      => $this->crear(),
            'editar'     => $this->editar(),
            // v18: ya no se eliminan departamentos; se desactivan y su
            // mercancía vuelve al almacén. Reactivar está en Editar.
            'desactivar' => $this->desactivar(),
            'eliminar'   => $this->desactivar(),   // compatibilidad con vistas viejas
            default      => $this->jsonError('Acción no reconocida.')
        };
    }

    private function crear(): void
    {
        $nombre      = $this->postString('departamento_nombre');
        $descripcion = $this->postString('departamento_descripcion');
        $codigo      = strtoupper($this->postString('departamento_codigo'));

        if ($nombre === '' || $codigo === '') {
            $this->jsonError('Nombre y código son obligatorios.');
        }

        if ($this->model->existsCodigo($codigo)) {
            $this->jsonError('Ya existe un departamento con ese código.');
        }

        $id = $this->model->create($nombre, $descripcion, $codigo);
        $this->jsonOk('Departamento creado correctamente.', ['id' => $id]);
    }

    private function editar(): void
    {
        $id          = $this->postInt('departamento_id');
        $nombre      = $this->postString('departamento_nombre');
        $descripcion = $this->postString('departamento_descripcion');
        $codigo      = strtoupper($this->postString('departamento_codigo'));
        $activo      = $this->postBool('departamento_activo');

        if ($id <= 0 || $nombre === '' || $codigo === '') {
            $this->jsonError('Datos incompletos.');
        }

        if ($this->model->existsCodigo($codigo, $id)) {
            $this->jsonError('Ese código ya lo usa otro departamento.');
        }

        $this->model->update($id, $nombre, $descripcion, $codigo, $activo);
        $this->jsonOk('Departamento actualizado.');
    }

    /**
     * v18: DESHABILITAR un departamento. Su mercancía (lotes activos con
     * unidades) vuelve al almacén —un traslado por lote, que deja el
     * historial en movimiento_inventario— y el departamento queda
     * inactivo. Nada se borra: productos, lotes y movimientos se conservan.
     */
    private function desactivar(): void
    {
        $id = $this->postInt('departamento_id');

        if ($id <= 0) {
            $this->jsonError('ID inválido.');
        }

        $dep = $this->model->findById($id);
        if (!$dep) {
            $this->jsonError('El departamento ya no existe.');
        }
        if ((int) $dep['departamento_activo'] !== 1) {
            $this->jsonOk('El departamento «' . $dep['departamento_nombre'] . '» ya estaba deshabilitado.');
        }

        // La lógica de inventario vive en el sistema principal.
        $padre = realpath(__DIR__ . '/../..');
        require_once $padre . '/config/inventario.php';

        $pdo  = conexion();
        $u    = usuario_actual();
        $uid  = (int) ($u['id'] ?? 0);
        $movidos = 0;

        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                'SELECT lote_id, cantidad_actual FROM producto_lote
                  WHERE departamento_id = :d AND lote_activo = 1 AND cantidad_actual > 0
                  ORDER BY lote_id'
            );
            $st->execute([':d' => $id]);
            $lotes = $st->fetchAll();

            foreach ($lotes as $lote) {
                inv_trasladar($pdo, (int) $lote['lote_id'], 0, (int) $lote['cantidad_actual'],
                    'Deshabilitar departamento «' . $dep['departamento_nombre'] . '»', $uid);
                $movidos += (int) $lote['cantidad_actual'];
            }

            // MISMA conexión de la transacción: el modelo del módulo usa
            // otra conexión y aquello se auto-bloquearía (el FOR UPDATE de
            // inv_trasladar ya tomó la fila de departamentos).
            $pdo->prepare('UPDATE departamentos SET departamento_activo = 0 WHERE departamento_id = :d')
                ->execute([':d' => $id]);

            $pdo->commit();
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('DepartamentoController::desactivar: ' . $e->getMessage());
            $this->jsonError('No se pudo deshabilitar el departamento: ' . $e->getMessage());
        }

        aud_registrar('inventario', 'desactivar',
            'Departamento «' . $dep['departamento_nombre'] . '» deshabilitado'
            . ($movidos > 0 ? ': ' . $movidos . ' unidades volvieron al almacén' : '')
            . '. Los lotes y el historial se conservan.',
            ['referencia_id' => $id, 'detalle' => ['unidades_almacen' => $movidos]]);

        $this->jsonOk('Departamento «' . $dep['departamento_nombre'] . '» deshabilitado'
            . ($movidos > 0 ? ': ' . $movidos . ' unidades volvieron al almacén' : '')
            . '. Para reactivarlo usa «Editar».');
    }
}
