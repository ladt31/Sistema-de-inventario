<?php
// php/modulo/departamentos.php — Endpoint AJAX para departamentos
session_start();
$base = realpath(__DIR__ . '/../..');
require_once $base . '/config/Database.php';
require_once $base . '/config/Security.php';
require_once $base . '/models/Model.php';
require_once $base . '/models/Departamento.php';
require_once $base . '/controllers/Controller.php';
require_once $base . '/controllers/DepartamentoController.php';

// Seguridad: el API solo responde al personal autenticado (admin o agregador).
$padre = $base;
if (!$padre || !is_file($padre . '/config/helpers.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => 'Configuración no disponible.']);
    exit;
}
require_once $padre . '/config/helpers.php';
require_once $padre . '/config/auth.php';
if (!usuario_actual() || (!puede_gestionar_usuarios() && !puede_agregar())) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => 'No has iniciado sesión o no tienes permisos.']);
    exit;
}

(new DepartamentoController())->handle();
