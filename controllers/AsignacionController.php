<?php
// ============================================================
// modulo/controllers/AsignacionController.php
// ============================================================

class AsignacionController extends Controller
{
    private Asignacion $model;

    public function __construct()
    {
        parent::__construct();
        $this->model = new Asignacion();
    }

    public function handle(): void
    {
        $this->validateCsrf();

        match ($this->postString('accion')) {
            'asignar' => $this->asignar(),
            'quitar'  => $this->quitar(),
            'obtener' => $this->obtener(),
            default   => $this->jsonError('Acción no reconocida.')
        };
    }

    /** Sincroniza todos los departamentos de un producto. */
    private function asignar(): void
    {
        $productoId   = $this->postInt('producto_id');
        $departamentos = $_POST['departamentos'] ?? [];

        if ($productoId <= 0) {
            $this->jsonError('Producto inválido.');
        }

        // Filtrar y limpiar IDs
        $ids = array_filter(
            array_map('intval', is_array($departamentos) ? $departamentos : []),
            fn(int $d) => $d > 0
        );

        $count = $this->model->sincronizar($productoId, array_values($ids));
        $this->jsonOk(
            "Asignación guardada ({$count} departamento" . ($count !== 1 ? 's' : '') . ').',
            ['count' => $count]
        );
    }

    /** Quita una única asignación por su pd_id. */
    private function quitar(): void
    {
        $pdId = $this->postInt('pd_id');

        if ($pdId <= 0) {
            $this->jsonError('ID de asignación inválido.');
        }

        $this->model->quitarUna($pdId);
        $this->jsonOk('Asignación removida.');
    }

    /** Retorna los departamentos actuales de un producto (para precargar el modal). */
    private function obtener(): void
    {
        $productoId = $this->postInt('producto_id');

        if ($productoId <= 0) {
            $this->jsonError('Producto inválido.');
        }

        $data = $this->model->getDepartamentosDeProducto($productoId);
        $this->jsonOk('OK', ['data' => $data]);
    }
}
