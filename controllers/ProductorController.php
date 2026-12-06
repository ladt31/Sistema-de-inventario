<?php
// ============================================================
// modulo/controllers/ProductorController.php  (v18)
// ============================================================

class ProductorController extends Controller
{
    private Productor $model;

    public function __construct()
    {
        parent::__construct();
        $this->model = new Productor();
    }

    public function handle(): void
    {
        $this->validateCsrf();

        match ($this->postString('accion')) {
            'crear'      => $this->crear(),
            'editar'     => $this->editar(),
            // v18: los productores ya no se eliminan (ni siquiera sin
            // productos): se desactivan y quedan en el historial.
            'desactivar' => $this->desactivar(),
            'eliminar'   => $this->desactivar(),   // compatibilidad con vistas viejas
            default      => $this->jsonError('Acción no reconocida.')
        };
    }

    private function crear(): void
    {
        $nombre   = $this->postString('productor_nombre');
        $contacto = $this->postString('productor_contacto');
        $email    = $this->postString('productor_email');
        $telefono = $this->postString('productor_telefono');
        $pais     = $this->postString('productor_pais');

        if ($nombre === '') {
            $this->jsonError('El nombre del productor es obligatorio.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->jsonError('El correo electrónico no es válido.');
        }

        $id = $this->model->create($nombre, $contacto, $email, $telefono, $pais);
        $this->jsonOk('Productor registrado correctamente.', ['id' => $id]);
    }

    private function editar(): void
    {
        $id       = $this->postInt('productor_id');
        $nombre   = $this->postString('productor_nombre');
        $contacto = $this->postString('productor_contacto');
        $email    = $this->postString('productor_email');
        $telefono = $this->postString('productor_telefono');
        $pais     = $this->postString('productor_pais');
        $activo   = $this->postBool('productor_activo');

        if ($id <= 0 || $nombre === '') {
            $this->jsonError('Datos incompletos.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->jsonError('El correo electrónico no es válido.');
        }

        $this->model->update($id, $nombre, $contacto, $email, $telefono, $pais, $activo);
        $this->jsonOk('Productor actualizado.');
    }

    /** v18: DESHABILITAR un productor (nunca se borra). */
    private function desactivar(): void
    {
        $id = $this->postInt('productor_id');

        if ($id <= 0) {
            $this->jsonError('ID inválido.');
        }

        $prod = $this->model->findById($id);
        if (!$prod) {
            $this->jsonError('El productor ya no existe.');
        }
        if ((int) $prod['productor_activo'] !== 1) {
            $this->jsonOk('El productor «' . $prod['productor_nombre'] . '» ya estaba deshabilitado.');
        }

        $tiene = $this->model->tieneProductos($id);
        $this->model->setActivo($id, 0);

        aud_registrar('medicamentos', 'desactivar',
            'Productor «' . $prod['productor_nombre'] . '» deshabilitado: queda en el historial'
            . ($tiene ? ' con sus productos asociados.' : '.'),
            ['referencia_id' => $id, 'detalle' => ['con_productos' => $tiene]]);

        $this->jsonOk('Productor «' . $prod['productor_nombre'] . '» deshabilitado: queda en el historial'
            . ($tiene ? ' con sus productos asociados' : '')
            . '. Para reactivarlo usa «Editar».');
    }
}
