<?php
// ============================================================
// modulo/controllers/ProductoController.php
// ============================================================

class ProductoController extends Controller
{
    private Producto $model;

    public function __construct()
    {
        parent::__construct();
        $this->model = new Producto();
    }

    public function handle(): void
    {
        $this->validateCsrf();

        match ($this->postString('accion')) {
            'crear'      => $this->crear(),
            'editar'     => $this->editar(),
            // v18: ya no se eliminan; se desactivan (quedan en el historial)
            'desactivar' => $this->desactivar(),
            'eliminar'   => $this->desactivar(),   // compatibilidad con vistas viejas
            default      => $this->jsonError('Acción no reconocida.')
        };
    }

    private function crear(): void
    {
        $nombre          = $this->postString('producto_nombre');
        $descripcion     = $this->postString('producto_descripcion');
        $codigo          = strtoupper($this->postString('producto_codigo'));
        $stock           = $this->postInt('producto_stock');
        $productorId     = $this->postInt('productor_id') ?: null;
        $fechaVenc       = $this->postString('producto_fecha_vencimiento') ?: null;

        if ($nombre === '' || $codigo === '') {
            $this->jsonError('Nombre y código son obligatorios.');
        }

        if ($this->model->existsCodigo($codigo)) {
            $this->jsonError('Ya existe un producto con ese código.');
        }

        $id = $this->model->create($nombre, $descripcion, $codigo, $stock, $productorId, $fechaVenc);
        $this->jsonOk('Producto creado correctamente.', ['id' => $id]);
    }

    private function editar(): void
    {
        $id          = $this->postInt('producto_id');
        $nombre      = $this->postString('producto_nombre');
        $descripcion = $this->postString('producto_descripcion');
        $codigo      = strtoupper($this->postString('producto_codigo'));
        $stock       = $this->postInt('producto_stock');
        $productorId = $this->postInt('productor_id') ?: null;
        $activo      = $this->postBool('producto_activo');
        $fechaVenc   = $this->postString('producto_fecha_vencimiento') ?: null;

        if ($id <= 0 || $nombre === '' || $codigo === '') {
            $this->jsonError('Datos incompletos.');
        }

        if ($this->model->existsCodigo($codigo, $id)) {
            $this->jsonError('Ese código ya lo usa otro producto.');
        }

        $this->model->update($id, $nombre, $descripcion, $codigo, $stock, $productorId, $activo, $fechaVenc);
        $this->jsonOk('Producto actualizado.');
    }

    /** v18: DESHABILITAR un producto (nunca se borra). */
    private function desactivar(): void
    {
        $id = $this->postInt('producto_id');

        if ($id <= 0) {
            $this->jsonError('ID inválido.');
        }

        $prod = $this->model->findById($id);
        if (!$prod) {
            $this->jsonError('El producto ya no existe.');
        }
        if ((int) $prod['producto_activo'] !== 1) {
            $this->jsonOk('El producto «' . $prod['producto_nombre'] . '» ya estaba deshabilitado.');
        }

        $this->model->setActivo($id, 0);

        aud_registrar('medicamentos', 'desactivar',
            'Producto del catálogo organizativo «' . $prod['producto_nombre'] . '» deshabilitado (queda en el historial).',
            ['referencia_id' => $id]);

        $this->jsonOk('Producto «' . $prod['producto_nombre'] . '» deshabilitado. Para reactivarlo usa «Editar».');
    }
}
