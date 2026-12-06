-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 01-12-2026 a las 02:44:47
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `farmacia`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `auditoria`
--

CREATE TABLE `auditoria` (
  `auditoria_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `usuario_nombre` varchar(120) NOT NULL DEFAULT '',
  `usuario_rol` varchar(30) NOT NULL DEFAULT '',
  `modulo` varchar(40) NOT NULL DEFAULT 'sistema',
  `accion` varchar(40) NOT NULL DEFAULT 'otro',
  `descripcion` varchar(255) NOT NULL DEFAULT '',
  `referencia_id` int(11) DEFAULT NULL,
  `resultado` varchar(10) NOT NULL DEFAULT 'exito',
  `detalle` text DEFAULT NULL,
  `pagina` varchar(160) NOT NULL DEFAULT '',
  `metodo` varchar(10) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `auditoria`
--

INSERT INTO `auditoria` (`auditoria_id`, `usuario_id`, `usuario_nombre`, `usuario_rol`, `modulo`, `accion`, `descripcion`, `referencia_id`, `resultado`, `detalle`, `pagina`, `metodo`, `ip`, `creado_en`) VALUES
(1, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-23 12:31:00'),
(2, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-23 12:48:59'),
(3, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-23 21:59:58'),
(4, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-24 19:00:33'),
(5, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-24 19:49:43'),
(6, NULL, 'Admin', 'Sistema', 'sesion', 'iniciar_sesion', 'Intento fallido de inicio de sesión con el usuario «Admin».', NULL, 'error', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-28 14:28:52'),
(7, 1, 'Administrador Principal', 'Administrador', 'sesion', 'iniciar_sesion', 'Inicio de sesión: @admin', NULL, 'exito', NULL, 'farmadescuento/login.php', 'POST', '::1', '2026-11-28 14:28:57');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `beneficio_laboral`
--

CREATE TABLE `beneficio_laboral` (
  `beneficio_id` int(11) NOT NULL,
  `empleado_id` int(11) NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `dias` int(11) NOT NULL DEFAULT 0,
  `monto` decimal(12,2) NOT NULL DEFAULT 0.00,
  `periodo` varchar(20) DEFAULT NULL,
  `observacion` varchar(255) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `carrito_pendiente`
--

CREATE TABLE `carrito_pendiente` (
  `carrito_pendiente_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `datos_carrito` longtext NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `categoria`
--

CREATE TABLE `categoria` (
  `categoria_id` int(11) NOT NULL,
  `categoria_nombre` varchar(100) NOT NULL,
  `categoria_descripcion` varchar(255) DEFAULT NULL,
  `iva_tipo` varchar(15) NOT NULL DEFAULT 'exento',
  `iva_porcentaje` decimal(5,2) DEFAULT NULL,
  `categoria_activo` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `categoria`
--

INSERT INTO `categoria` (`categoria_id`, `categoria_nombre`, `categoria_descripcion`, `iva_tipo`, `iva_porcentaje`, `categoria_activo`) VALUES
(1, 'Analgésicos', NULL, 'exento', NULL, 1),
(2, 'Antibióticos', NULL, 'exento', NULL, 1),
(3, 'Antiinflamatorios', NULL, 'exento', NULL, 1),
(4, 'Vitaminas', NULL, 'exento', NULL, 1),
(5, 'Primeros Auxilios', NULL, 'exento', NULL, 1),
(6, 'Material Médico Quirúrgico', 'Encuentra la más amplia selección de instrumental y material médico quirúrgico de alta precisión.', 'exento', NULL, 1),
(7, 'Pediatria', NULL, 'exento', NULL, 1),
(8, 'Dermocosmética', NULL, 'exento', NULL, 1),
(9, 'Cardiovascular', NULL, 'exento', NULL, 1);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clientes`
--

CREATE TABLE `clientes` (
  `cliente_documento` varchar(20) NOT NULL,
  `cliente_nombre` varchar(120) NOT NULL DEFAULT '',
  `compras` int(11) NOT NULL DEFAULT 1,
  `ultima_compra` datetime DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `configuracion`
--

CREATE TABLE `configuracion` (
  `clave` varchar(50) NOT NULL,
  `valor` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `configuracion`
--

INSERT INTO `configuracion` (`clave`, `valor`) VALUES
('esquema_version', '18'),
('tasa_cambio', '926.36'),
('tasa_cambio_fecha', '2026-11-28 14:29:35'),
('tasa_cambio_modo', 'auto'),
('tasa_cambio_origen', 'BCV (automatica)');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `departamentos`
--

CREATE TABLE `departamentos` (
  `departamento_id` int(11) NOT NULL,
  `departamento_nombre` varchar(100) NOT NULL,
  `departamento_descripcion` text DEFAULT NULL,
  `departamento_codigo` varchar(20) NOT NULL,
  `departamento_activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `departamentos`
--

INSERT INTO `departamentos` (`departamento_id`, `departamento_nombre`, `departamento_descripcion`, `departamento_codigo`, `departamento_activo`, `creado_en`, `actualizado_en`) VALUES
(10, 'Medicamentos Generales', 'Estante principal para almacenamiento de analgésicos, antibióticos y antiinflamatorios de alta rotación.', 'DEP-P1-E1', 1, '2026-10-28 20:37:17', NULL),
(11, 'Material Médico y Curaciones', 'Área destinada a gasas, inyectadoras, alcohol, antisépticos y suministros de primeros auxilios.', 'DEP-P1-E2', 1, '2026-10-28 20:37:55', NULL),
(12, 'Pediatría y Suplementos', 'Ubicación para medicamentos pediátricos, fórmulas lácteas, vitaminas y suplementos nutricionales.', 'DEP-P2-E1', 1, '2026-10-28 20:38:17', NULL),
(13, 'Cuidado de la Piel y Dermocosmética', 'Área exclusiva para cremas hidratantes, protectores solares, tratamientos dermatológicos y productos de higiene personal.', 'DEP-P2-E2', 1, '2026-10-28 20:38:55', NULL),
(14, 'Control y Enfermedades Crónicas', 'Estante de almacenamiento seguro para tratamientos de hipertensión, diabetes, anticonceptivos y medicamentos de control médico estricto.', 'DEP-P3-E1', 1, '2026-10-28 20:39:23', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `empleado`
--

CREATE TABLE `empleado` (
  `empleado_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `nombre_completo` varchar(120) NOT NULL,
  `cedula` varchar(20) DEFAULT NULL,
  `cargo` varchar(80) DEFAULT NULL,
  `fecha_ingreso` date NOT NULL,
  `salario_mensual` decimal(12,2) NOT NULL DEFAULT 0.00,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `entrada_correccion`
--

CREATE TABLE `entrada_correccion` (
  `correccion_id` int(11) NOT NULL,
  `movimiento_id` int(11) NOT NULL,
  `lote_id` int(11) DEFAULT NULL,
  `cantidad_antes` int(11) NOT NULL,
  `cantidad_despues` int(11) NOT NULL,
  `lote_antes` varchar(50) DEFAULT NULL,
  `lote_despues` varchar(50) DEFAULT NULL,
  `venc_antes` date DEFAULT NULL,
  `venc_despues` date DEFAULT NULL,
  `nota_antes` varchar(255) DEFAULT NULL,
  `nota_despues` varchar(255) DEFAULT NULL,
  `motivo` varchar(255) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `login_attempts`
--

CREATE TABLE `login_attempts` (
  `attempt_id` int(11) NOT NULL,
  `attempt_ip` varchar(45) NOT NULL,
  `attempt_usuario` varchar(60) NOT NULL DEFAULT '',
  `attempt_time` datetime NOT NULL DEFAULT current_timestamp(),
  `attempt_success` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `metodo_pago`
--

CREATE TABLE `metodo_pago` (
  `metodo_codigo` varchar(30) NOT NULL,
  `metodo_nombre` varchar(60) NOT NULL,
  `moneda` varchar(3) NOT NULL DEFAULT 'BS',
  `es_efectivo` tinyint(1) NOT NULL DEFAULT 0,
  `permite_vuelto` tinyint(1) NOT NULL DEFAULT 0,
  `lleva_referencia` tinyint(1) NOT NULL DEFAULT 0,
  `ref_tipo` varchar(12) NOT NULL DEFAULT 'numerica',
  `ref_min` int(11) NOT NULL DEFAULT 4,
  `ref_max` int(11) NOT NULL DEFAULT 20,
  `icono` varchar(40) NOT NULL DEFAULT 'fas fa-wallet',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `orden` int(11) NOT NULL DEFAULT 100,
  `sistema` tinyint(1) NOT NULL DEFAULT 0,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `metodo_pago`
--

INSERT INTO `metodo_pago` (`metodo_codigo`, `metodo_nombre`, `moneda`, `es_efectivo`, `permite_vuelto`, `lleva_referencia`, `ref_tipo`, `ref_min`, `ref_max`, `icono`, `activo`, `orden`, `sistema`, `creado_en`) VALUES
('EFECTIVO_BS', 'Efectivo (Bs.)', 'BS', 1, 1, 0, 'numerica', 4, 20, 'fas fa-coins', 1, 20, 1, '2026-11-04 01:47:01'),
('EFECTIVO_USD', 'Efectivo ($)', 'USD', 1, 1, 0, 'numerica', 4, 20, 'fas fa-money-bill-wave', 1, 10, 1, '2026-11-04 01:47:01'),
('PAGO_MOVIL', 'Pago Móvil', 'BS', 0, 1, 1, 'numerica', 4, 20, 'fas fa-mobile-screen-button', 1, 30, 1, '2026-11-04 01:47:01'),
('PUNTO_VENTA', 'Punto de venta (tarjeta)', 'BS', 0, 0, 1, 'numerica', 4, 12, 'fas fa-credit-card', 1, 50, 1, '2026-11-04 01:47:01'),
('TRANSFERENCIA', 'Transferencia', 'BS', 0, 0, 1, 'numerica', 4, 20, 'fas fa-building-columns', 1, 40, 1, '2026-11-04 01:47:01'),
('ZELLE', 'Zelle', 'USD', 0, 0, 1, 'alfanumerica', 6, 30, 'fas fa-bolt', 1, 60, 1, '2026-11-04 01:47:01');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `movimiento_inventario`
--

CREATE TABLE `movimiento_inventario` (
  `movimiento_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `lote_id` int(11) DEFAULT NULL,
  `tipo_movimiento` varchar(20) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `stock_anterior` int(11) NOT NULL,
  `stock_nuevo` int(11) NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `usuario_id` int(11) NOT NULL,
  `fecha_movimiento` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `movimiento_inventario`
--

INSERT INTO `movimiento_inventario` (`movimiento_id`, `producto_id`, `lote_id`, `tipo_movimiento`, `cantidad`, `stock_anterior`, `stock_nuevo`, `motivo`, `usuario_id`, `fecha_movimiento`) VALUES
(1, 1, NULL, 'ENTRADA', 20, 0, 20, 'Registro inicial', 6, '2026-06-13 23:31:35'),
(2, 1, NULL, 'SALIDA', 5, 20, 15, 'Venta #3', 6, '2026-06-14 00:07:04'),
(3, 1, NULL, 'SALIDA', 1, 15, 14, 'Venta #4', 6, '2026-06-14 00:11:22'),
(4, 1, NULL, 'SALIDA', 2, 14, 12, 'Venta #5', 11, '2026-06-14 00:22:34'),
(5, 1, NULL, 'SALIDA', 1, 12, 11, 'Venta #6', 1, '2026-06-15 23:34:03'),
(6, 1, NULL, 'RESERVA', 1, 11, 10, 'Reserva por carrito de compras', 1, '2026-06-17 22:34:47'),
(7, 1, NULL, 'CANCELACION', 1, 10, 11, 'Cancelación de reserva por vaciar carrito', 1, '2026-06-17 22:34:53'),
(8, 1, NULL, 'RESERVA', 1, 11, 10, 'Reserva por carrito de compras', 1, '2026-06-17 22:57:11'),
(9, 1, NULL, 'RESERVA', 1, 10, 9, 'Reserva por carrito de compras', 1, '2026-06-17 22:57:12'),
(10, 1, NULL, 'VENTA', 1, 9, 8, 'Venta #7 (FAC-950CC8)', 1, '2026-06-18 10:37:45'),
(11, 1, NULL, 'VENTA', 1, 8, 7, 'Venta #8 (FAC-0699DD)', 1, '2026-06-18 10:38:56'),
(12, 1, NULL, 'AJUSTE', 5, 7, 12, 'Ajuste por edicion', 1, '2026-06-18 13:08:49'),
(13, 1, NULL, 'VENTA', 1, 12, 11, 'Venta #12 (FAC-45F510)', 6, '2026-06-18 16:40:20'),
(14, 1, NULL, 'SALIDA', 2, 11, 9, 'Venta #13', 1, '2026-09-29 17:29:39'),
(15, 1, NULL, 'SALIDA', 9, 9, 0, 'Venta #14', 1, '2026-09-29 17:44:57'),
(16, 1, 1, 'BAJA', 10, 20, 10, 'Vencido · lote L-123437', 1, '2026-10-28 20:32:47'),
(17, 2, 6, 'ENTRADA', 50, 0, 50, 'Registro inicial · lote L-202601', 1, '2026-10-28 20:49:07'),
(18, 3, 7, 'ENTRADA', 30, 0, 30, 'Registro inicial · lote L-202602', 1, '2026-10-28 20:52:59'),
(19, 4, 8, 'ENTRADA', 60, 0, 60, 'Registro inicial · lote L-MED-01', 1, '2026-10-28 21:03:26'),
(20, 5, 9, 'ENTRADA', 25, 0, 25, 'Registro inicial · lote L-PED-02', 1, '2026-10-28 21:07:26'),
(21, 6, 10, 'ENTRADA', 15, 0, 15, 'Registro inicial · lote L-DER-01', 1, '2026-10-28 21:12:20'),
(22, 7, 11, 'ENTRADA', 40, 0, 40, 'Registro inicial · lote L-CRON-01', 1, '2026-10-28 21:15:40'),
(23, 2, 12, 'TRASLADO', 40, 184, 184, 'Traslado desde Almacén (asignación convertida) · lote L-202601', 1, '2026-10-28 21:23:29'),
(24, 3, 13, 'TRASLADO', 15, 1030, 1030, 'Traslado desde Almacén (asignación convertida) · lote L-202602', 1, '2026-10-28 21:26:49'),
(25, 4, 14, 'TRASLADO', 40, 60, 60, 'Traslado desde Almacén (asignación convertida) · lote L-MED-01', 1, '2026-10-28 21:28:02'),
(26, 5, 15, 'TRASLADO', 15, 25, 25, 'Traslado desde Almacén (asignación convertida) · lote L-PED-02', 1, '2026-10-28 21:29:00'),
(27, 6, 16, 'TRASLADO', 15, 15, 15, 'Traslado desde Almacén (asignación convertida) · lote L-DER-01', 1, '2026-10-28 21:29:47'),
(28, 7, 17, 'TRASLADO', 20, 40, 40, 'Traslado desde Almacén (asignación convertida) · lote L-CRON-01', 1, '2026-10-28 21:30:48'),
(29, 2, 6, 'TRASLADO', -40, 184, 184, 'Traslado a Medicamentos Generales (asignación convertida) · lote L-202601', 1, '2026-10-28 21:23:29'),
(30, 3, 7, 'TRASLADO', -15, 1030, 1030, 'Traslado a Medicamentos Generales (asignación convertida) · lote L-202602', 1, '2026-10-28 21:26:49'),
(31, 4, 8, 'TRASLADO', -40, 60, 60, 'Traslado a Material Médico y Curaciones (asignación convertida) · lote L-MED-01', 1, '2026-10-28 21:28:02'),
(32, 5, 9, 'TRASLADO', -15, 25, 25, 'Traslado a Pediatría y Suplementos (asignación convertida) · lote L-PED-02', 1, '2026-10-28 21:29:00'),
(33, 6, 10, 'TRASLADO', -15, 15, 15, 'Traslado a Cuidado de la Piel y Dermocosmética (asignación convertida) · lote L-DER-01', 1, '2026-10-28 21:29:47'),
(34, 7, 11, 'TRASLADO', -20, 40, 40, 'Traslado a Control y Enfermedades Crónicas (asignación convertida) · lote L-CRON-01', 1, '2026-10-28 21:30:48'),
(35, 3, 13, 'VENTA', 15, 1030, 1015, 'Venta #15 (FAC-B411C4) · lote L-202602', 1, '2026-11-04 02:06:19'),
(36, 3, 7, 'VENTA', 5, 1015, 1010, 'Venta #15 (FAC-B411C4) · lote L-202602', 1, '2026-11-04 02:06:19'),
(37, 3, 7, 'VENTA', 3, 1010, 1007, 'Venta #15 (FAC-B411C4) · lote L-202602', 1, '2026-11-04 02:06:19'),
(38, 3, 7, 'AJUSTE', 8, 1007, 1015, 'Anulacion de la venta de prueba #15 (FAC-B411C4)', 1, '2026-11-04 02:07:19'),
(39, 3, 13, 'AJUSTE', 15, 1015, 1030, 'Anulacion de la venta de prueba #15 (FAC-B411C4)', 1, '2026-11-04 02:07:19');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `password_reset`
--

CREATE TABLE `password_reset` (
  `reset_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expira_en` datetime NOT NULL,
  `usado` tinyint(1) NOT NULL DEFAULT 0,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `password_reset_codes`
--

CREATE TABLE `password_reset_codes` (
  `reset_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `reset_code` varchar(255) NOT NULL,
  `reset_email` varchar(100) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `reset_attempts` tinyint(1) NOT NULL DEFAULT 0,
  `reset_last_sent` datetime DEFAULT NULL,
  `reset_ip` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `producto`
--

CREATE TABLE `producto` (
  `producto_id` int(11) NOT NULL,
  `producto_codigo` varchar(50) NOT NULL,
  `producto_nombre` varchar(150) NOT NULL,
  `presentacion` varchar(100) DEFAULT NULL,
  `producto_precio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `producto_precio_bs` decimal(10,2) DEFAULT NULL,
  `producto_stock` int(11) NOT NULL DEFAULT 0,
  `producto_stock_minimo` int(11) NOT NULL DEFAULT 5,
  `producto_descripcion` text DEFAULT NULL,
  `principio_activo` varchar(100) DEFAULT NULL,
  `concentracion` varchar(50) DEFAULT NULL,
  `via_administracion` varchar(50) DEFAULT NULL,
  `laboratorio` varchar(100) DEFAULT NULL,
  `lote` varchar(50) DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `registro_sanitario` varchar(50) DEFAULT NULL,
  `requiere_receta` tinyint(1) NOT NULL DEFAULT 0,
  `requiere_refrigeracion` tinyint(1) NOT NULL DEFAULT 0,
  `categoria_id` int(11) DEFAULT NULL,
  `ubicacion` varchar(100) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `producto_foto` varchar(255) DEFAULT NULL,
  `creado_en` datetime DEFAULT current_timestamp(),
  `productor_id` int(11) DEFAULT NULL,
  `iva_tipo` varchar(15) NOT NULL DEFAULT 'categoria',
  `iva_porcentaje` decimal(5,2) DEFAULT NULL,
  `venta_tipo` varchar(10) NOT NULL DEFAULT 'individual',
  `unidades_por_paquete` int(11) DEFAULT NULL,
  `precio_unidad` decimal(10,2) DEFAULT NULL,
  `producto_activo` tinyint(1) NOT NULL DEFAULT 1,
  `producto_desactivado_en` datetime DEFAULT NULL,
  `producto_desactivado_por` int(11) DEFAULT NULL,
  `producto_baja_auto` tinyint(1) NOT NULL DEFAULT 0,
  `producto_stock_maximo` int(11) NOT NULL DEFAULT 0,
  `producto_baja_motivo` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `producto`
--

INSERT INTO `producto` (`producto_id`, `producto_codigo`, `producto_nombre`, `presentacion`, `producto_precio`, `producto_precio_bs`, `producto_stock`, `producto_stock_minimo`, `producto_descripcion`, `principio_activo`, `concentracion`, `via_administracion`, `laboratorio`, `lote`, `fecha_vencimiento`, `registro_sanitario`, `requiere_receta`, `requiere_refrigeracion`, `categoria_id`, `ubicacion`, `usuario_id`, `producto_foto`, `creado_en`, `productor_id`, `iva_tipo`, `iva_porcentaje`, `venta_tipo`, `unidades_por_paquete`, `precio_unidad`, `producto_activo`, `producto_desactivado_en`, `producto_desactivado_por`, `producto_baja_auto`, `producto_stock_maximo`, `producto_baja_motivo`) VALUES
(1, '2685509687658', 'IBUPROFENO', 'CAJA DE 10 PASTILLAS', 5.00, 2983.90, 0, 10, 'Analgésico y antiinflamatorio de alta rotación, indicado para el alivio sintomático del dolor leve a moderado (como dolores de cabeza, musculares, dentales o menstruales) y para la reducción de estados febriles. De venta libre, requiere almacenamiento en áreas secas y control de stock mínimo para evitar quiebres de inventario.', 'LORATAL', '500GM', 'ORAL', 'MILLAT', 'L-123437', '2060-02-05', 'INVIMA-121434', 0, 0, 2, 'ESTATE 2', 6, 'ibuprofeno_d8ad909d.jpg', '2026-06-13 23:31:35', NULL, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(2, '7501293847561', 'Acetaminofén 500mg', 'Caja con 20 Tabletas', 3.15, 2797.58, 117, 15, 'Analgésico y antipirético indicado para el alivio temporal de dolores leve a moderados y estados febriles.', 'Paracetamol', '500 mg', 'ORAL', 'Pfizer', 'L-123437', '2027-07-22', 'INVIMA-2025-0082', 0, 0, 1, 'Estante numero 4', 1, 'acetaminof_n_500mg_93b1f85e.jpg', '2026-10-28 20:49:07', 1, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(3, '7501482910342', 'Amoxicilina 500mg', 'Caja con 30 cápsulas', 8.00, 7104.96, 1030, 1050, 'Antibiótico de amplio espectro perteneciente al grupo de las penicilinas, indicado para infecciones bacterianas sensibles. Venta bajo fórmula médica.', 'Amoxicilina trihidrato', '500 mg', 'ORAL', 'Bayer', 'L-202602', '2027-10-20', 'INVIMA-2024-0193', 1, 0, 2, 'ESTATE B2', 1, 'amoxicilina_500mg_1297e88a.jpg', '2026-10-28 20:52:59', 5, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(4, '7501938274615', 'Gasas Esterilizadas 10x10cm', 'Paquete con 10 sobres estériles', 2.50, 2220.30, 60, 20, 'Gasas de tejido mallado 100% algodón, esterilizadas por óxido de etileno, indicadas para la limpieza de heridas, absorción de fluidos y curaciones generales.', 'Algodón hidrófilo y gasa tejida', NULL, 'Tópica / Externa', 'Surgical Care', 'L-MED-01', '2030-05-10', 'INVIMA-2023-0412', 0, 0, 6, 'ESTATE B1', 1, 'gasas_esterilizadas_10x10cm_d2aa6a64.jpg', '2026-10-28 21:03:26', 2, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(5, '750182736451', 'Acetaminofén Pediátrico', 'Frasco con 60 ml y gotero dosificador', 4.20, 3730.10, 25, 10, 'Suspensión oral analgésica y antipirética formulada especialmente para lactantes y niños, diseñada para el control de la fiebre y el alivio del dolor leve.', 'Paracetamol', '120 mg / 5 ml', 'ORAL', 'GlaxoSmithKline', 'L-PED-02', '2027-08-12', 'INVIMA-2024-0551', 0, 0, 7, 'ESTATE C1', 1, 'acetaminof_n_pedi_trico_2b2c1e7f.jpg', '2026-10-28 21:07:26', 1, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(6, '750171625340', 'Crema Hidratante Reparadora 200ml', 'Tubo dosificador de 200 ml', 12.50, 11101.50, 15, 8, 'Emulsión corporal y facial de alta tolerancia, indicada para pieles sensibles o secas, ayudando a restaurar la barrera cutánea natural.', 'Ceramidas y Pantenol', '10%', 'Tópica', 'La Roche-Posay', 'L-DER-01', '2029-01-30', 'NSOC-2023-9981', 0, 0, 8, 'ESTATE D1', 1, 'crema_hidratante_reparadora_200ml_2c80e0ad.jpg', '2026-10-28 21:12:20', 4, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL),
(7, '750160514238', 'Losartana Potásica 50mg', 'Caja con 30 tabletas recubiertas', 6.00, 5328.72, 40, 15, 'Antagonista de los receptores de angiotensina II, indicado estrictamente para el tratamiento de la hipertensión arterial sistémica y protección renal.', 'Losartana potásica', '50 mg', 'ORAL', 'Merck', 'L-CRON-01', '2028-09-18', 'INVIMA-2022-1104', 1, 0, 9, 'Estante E1', 1, 'losartana_pot_sica_50mg_a5fed59a.jpg', '2026-10-28 21:15:40', 5, 'categoria', NULL, 'individual', NULL, NULL, 1, NULL, NULL, 0, 0, NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productores`
--

CREATE TABLE `productores` (
  `productor_id` int(11) NOT NULL,
  `productor_nombre` varchar(120) NOT NULL,
  `productor_contacto` varchar(100) DEFAULT NULL,
  `productor_email` varchar(100) DEFAULT NULL,
  `productor_telefono` varchar(30) DEFAULT NULL,
  `productor_pais` varchar(60) DEFAULT NULL,
  `productor_activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `productores`
--

INSERT INTO `productores` (`productor_id`, `productor_nombre`, `productor_contacto`, `productor_email`, `productor_telefono`, `productor_pais`, `productor_activo`, `creado_en`, `actualizado_en`) VALUES
(1, 'Laboratorios Farmed', 'Juan Pérez', 'contacto@farmed.com', '+1-809-555-0101', 'República Dominicana', 1, '2026-04-08 22:06:01', NULL),
(2, 'Pfizer International', 'Ana López', 'ana@pfizer-int.com', '+1-212-555-0199', 'Estados Unidos', 1, '2026-04-08 22:06:01', NULL),
(3, 'Bayer HealthCare', 'Carlos Ruiz', 'carlos.r@bayer-hc.com', '+49-214-3000000', 'Alemania', 1, '2026-04-08 22:06:01', NULL),
(4, 'MedLab Caribe', 'María Santos', 'info@medlabcaribe.com', '+1-809-555-0202', 'República Dominicana', 1, '2026-04-08 22:06:01', NULL),
(5, 'GenFarma S.A.', 'Luis Herrera', 'lherrera@genfarma.com', '+1-829-555-0303', 'República Dominicana', 1, '2026-04-08 22:06:01', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos`
--

CREATE TABLE `productos` (
  `producto_id` int(11) NOT NULL,
  `producto_nombre` varchar(150) NOT NULL,
  `producto_descripcion` text DEFAULT NULL,
  `producto_codigo` varchar(30) DEFAULT NULL,
  `producto_precio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `producto_stock` int(11) NOT NULL DEFAULT 0,
  `producto_fecha_vencimiento` date DEFAULT NULL,
  `productor_id` int(11) DEFAULT NULL,
  `producto_activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `producto_departamento`
--

CREATE TABLE `producto_departamento` (
  `pd_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `departamento_id` int(11) NOT NULL,
  `asignado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `producto_lote`
--

CREATE TABLE `producto_lote` (
  `lote_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `lote_codigo` varchar(50) NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_inicial` int(11) NOT NULL DEFAULT 0,
  `cantidad_actual` int(11) NOT NULL DEFAULT 0,
  `ubicacion` varchar(100) DEFAULT NULL,
  `departamento_id` int(11) DEFAULT NULL,
  `lote_nota` varchar(255) DEFAULT NULL,
  `lote_activo` tinyint(1) NOT NULL DEFAULT 1,
  `usuario_id` int(11) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `producto_lote`
--

INSERT INTO `producto_lote` (`lote_id`, `producto_id`, `lote_codigo`, `fecha_vencimiento`, `cantidad_inicial`, `cantidad_actual`, `ubicacion`, `departamento_id`, `lote_nota`, `lote_activo`, `usuario_id`, `creado_en`, `actualizado_en`) VALUES
(2, 2, 'L-123437', '2027-07-22', 70, 67, 'Estante numero 4', NULL, 'Migrado desde la ficha del medicamento', 1, 1, '2026-10-12 00:23:36', '2026-10-12 21:02:15'),
(4, 3, 'L-123437', '2028-07-12', 1000, 950, 'ESTANTE 2', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-15 14:25:41', '2026-10-28 22:13:29'),
(5, 3, 'L-123438', NULL, 50, 50, 'Estante numero 4', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-15 14:30:15', '2026-10-28 22:13:29'),
(6, 2, 'L-202601', '2028-12-15', 50, 10, 'Estante A1', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 20:49:07', '2026-10-29 00:08:38'),
(7, 3, 'L-202602', '2027-10-20', 30, 15, 'ESTATE B2', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 20:52:59', '2026-11-04 02:07:19'),
(8, 4, 'L-MED-01', '2030-05-10', 60, 20, 'ESTATE B1', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 21:03:26', '2026-10-29 00:08:38'),
(9, 5, 'L-PED-02', '2027-08-12', 25, 10, 'ESTATE C1', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 21:07:26', '2026-10-29 00:08:38'),
(10, 6, 'L-DER-01', '2029-01-30', 15, 0, 'ESTATE D1', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 21:12:20', '2026-10-29 00:08:38'),
(11, 7, 'L-CRON-01', '2028-09-18', 40, 20, 'Estante E1', NULL, 'Asignacion inicial al registrar el medicamento', 1, 1, '2026-10-28 21:15:40', '2026-10-29 00:08:38'),
(12, 2, 'L-202601', '2028-12-15', 40, 40, 'Estante A1', 10, 'Factura de compra Nro. 00842 - Proveedor Farmacéutico C.A.', 1, 1, '2026-10-28 21:23:29', '2026-10-28 22:13:28'),
(13, 3, 'L-202602', '2027-10-20', 15, 15, 'ESTATE B2', 10, 'Recepción de lote inicial - Proveedor Farmacéutico Nacional', 1, 1, '2026-10-28 21:26:49', '2026-11-04 02:07:19'),
(14, 4, 'L-MED-01', '2030-05-10', 40, 40, 'ESTATE B1', 11, 'Compra de insumos quirúrgicos y de curación', 1, 1, '2026-10-28 21:28:02', '2026-10-28 22:13:28'),
(15, 5, 'L-PED-02', '2027-08-12', 15, 15, 'ESTATE C1', 12, 'Ingreso de jarabe infantil por reposición de stock', 1, 1, '2026-10-28 21:29:00', '2026-10-28 22:13:28'),
(16, 6, 'L-DER-01', '2029-01-30', 15, 15, 'ESTATE D1', 13, 'Entrada de productos dermocosméticos', 1, 1, '2026-10-28 21:29:47', '2026-10-28 22:13:28'),
(17, 7, 'L-CRON-01', '2028-09-18', 20, 20, 'ESTATE E1', 14, 'Lote de medicamentos para tratamiento crónico y control médico', 1, 1, '2026-10-28 21:30:48', '2026-10-28 22:13:28');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `roles`
--

CREATE TABLE `roles` (
  `rol_id` int(11) NOT NULL,
  `rol_administrador` tinyint(1) NOT NULL DEFAULT 0,
  `rol_visitante` tinyint(1) NOT NULL DEFAULT 0,
  `rol_agregador` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `roles`
--

INSERT INTO `roles` (`rol_id`, `rol_administrador`, `rol_visitante`, `rol_agregador`) VALUES
(1, 1, 0, 0),
(2, 0, 1, 0),
(3, 0, 1, 0),
(4, 0, 1, 0),
(5, 0, 1, 0),
(6, 0, 0, 1),
(8, 0, 1, 0),
(9, 0, 1, 0),
(10, 0, 1, 0),
(11, 0, 1, 0);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `stock_reserva`
--

CREATE TABLE `stock_reserva` (
  `reserva_id` int(11) NOT NULL,
  `sesion_id` varchar(64) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `unidades` int(11) NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `expira_en` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `tasa_cambio_historial`
--

CREATE TABLE `tasa_cambio_historial` (
  `tasa_id` int(11) NOT NULL,
  `tasa_fecha` date NOT NULL,
  `tasa_valor` decimal(12,4) NOT NULL,
  `tasa_origen` varchar(40) NOT NULL DEFAULT 'Manual',
  `tasa_nota` varchar(255) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `tasa_cambio_historial`
--

INSERT INTO `tasa_cambio_historial` (`tasa_id`, `tasa_fecha`, `tasa_valor`, `tasa_origen`, `tasa_nota`, `usuario_id`, `creado_en`) VALUES
(1, '2026-06-24', 817.6400, 'Inicial', 'Tasa vigente al instalar la version 5', NULL, '2026-10-12 00:23:36'),
(2, '2026-10-12', 875.6500, 'BCV (automatica)', NULL, 1, '2026-10-12 00:24:10'),
(3, '2026-10-12', 875.6500, 'Manual', NULL, 1, '2026-10-12 19:29:48'),
(4, '2026-10-12', 875.6500, 'BCV (automatica)', NULL, 1, '2026-10-12 19:29:51'),
(5, '2026-10-15', 879.1200, 'BCV (automatica)', NULL, 1, '2026-10-15 12:30:12'),
(6, '2026-10-28', 888.1200, 'BCV (automatica)', NULL, 1, '2026-10-28 19:06:14'),
(7, '2026-10-14', 596.7800, 'Manual', NULL, 1, '2026-10-14 19:09:38'),
(8, '2026-10-14', 880.0000, 'Manual', NULL, 1, '2026-10-14 19:09:51'),
(9, '2026-10-28', 880.0000, 'Manual', NULL, 1, '2026-10-28 20:42:29'),
(10, '2026-10-28', 888.1200, 'BCV (automatica)', NULL, 1, '2026-10-28 20:42:36'),
(11, '2026-10-28', 888.1200, 'Manual', NULL, 1, '2026-10-28 20:43:25'),
(12, '2026-11-04', 893.2200, 'BCV (automatica)', NULL, 1, '2026-11-04 01:57:47'),
(13, '2026-11-04', 893.2200, 'BCV (automatica)', NULL, 1, '2026-11-04 02:11:37'),
(14, '2026-11-04', 893.2200, 'BCV (automatica)', NULL, 1, '2026-11-04 19:58:25'),
(15, '2026-11-15', 911.6200, 'BCV (automatica)', NULL, 1, '2026-11-15 17:45:56'),
(16, '2026-11-28', 926.3600, 'BCV (automatica)', NULL, 1, '2026-11-28 14:29:35');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuario`
--

CREATE TABLE `usuario` (
  `usuario_id` int(11) NOT NULL,
  `usuario_nombre` varchar(40) NOT NULL,
  `usuario_apellido` varchar(40) NOT NULL,
  `usuario_usuario` varchar(20) NOT NULL,
  `usuario_clave` varchar(255) NOT NULL,
  `usuario_email` varchar(100) NOT NULL DEFAULT '',
  `rol_id` int(11) NOT NULL,
  `usuario_activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuario`
--

INSERT INTO `usuario` (`usuario_id`, `usuario_nombre`, `usuario_apellido`, `usuario_usuario`, `usuario_clave`, `usuario_email`, `rol_id`, `usuario_activo`, `creado_en`) VALUES
(1, 'Administrador', 'Principal', 'admin', '$2y$10$MRds7pUv8lF1KTsjicTFC.GFoqcdazRrGaSVYnMT98Vl9/xKn3r1q', 'admin@farmadescuento.com', 1, 1, '2026-03-27 22:42:45'),
(2, 'Test Name', 'Test', 'testuser67', '$2y$10$jCmmdtbTpgh49TPBEp9nae5Uflp63c.0YEX0pH.xm4kWE4D4XmnUG', 'test67@test.com', 2, 1, '2026-03-28 11:08:58'),
(3, 'TestName', 'TestLast', 'testuser78', '$2y$10$ikeV6V/wVz1WIQeaQHWElOM5EmEk0mpL/LcOjL3e0QJvMOco/qdM6', 'testtest12345@test.com', 3, 1, '2026-03-28 11:10:44'),
(4, 'TestName', 'TestLast', 'testuser992', '$2y$10$koHJ8y9hwu7ULf9Y61ypYOoCp9CZTl6mxhhn5W95q7QN6/VDKTMFu', 'test123456789@test.com', 4, 1, '2026-03-28 11:11:04'),
(5, 'saray', 'amir', 'sayami', '$2y$10$VKSPhfQZ61H/kbGKBOZBZeIyCIQpD5dZhC0OwDi0R/ME/.23.PMUK', 'satofrox@gmail.com', 5, 1, '2026-03-28 11:41:05'),
(6, 'pedri', 'materan', 'pedrimate', '$2y$10$rUDEaj88Wcy3qRpxyU7sReJQPP7Mqde1G1l8/9La1zwMoZgGn.neG', 'johanglaxd@gmail.com', 6, 1, '2026-03-28 11:41:48'),
(8, 'Cliente', 'Test', 'cliente_test', '$2y$10$zdgAKnoC1g4TaWPuzyD5UewnC6HwhIvslwubQo4Ypu3sVgvayQgOC', 'cliente@test.com', 8, 0, '2026-03-28 12:38:26'),
(9, 'iliud johan', 'Suarez', 'iliudsua', '$2y$10$faGEmYjxvv/DcqFHXLKQQ.PW9XxsmIaV7QwuFtcb.X7ixB/gQ9cyW', 'iliudjohan@gmail.com', 1, 1, '2026-03-28 13:14:48'),
(10, 'Test', 'User', 'testuser66', '$2y$10$3PRuRPnLEYGyybtc33x9d.z4ZIN09tPaGb9JQxooqLgeBHKLmX0OW', 'testuser66@test.com', 10, 1, '2026-03-28 14:56:44'),
(11, 'levid', 'delgado', 'Adner', '$2y$10$PKngmWDPk1nWkScnzJ8b6eAvYDImfwyMxBmhhBheOl5C8UzBd9rCi', 'leviddelgadotorrealba@gmail.com', 11, 1, '2026-04-08 21:30:38');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `usuario` varchar(80) NOT NULL,
  `contrasena` varchar(255) NOT NULL,
  `rol` enum('admin','empleado','cliente') NOT NULL DEFAULT 'cliente',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id`, `nombre`, `apellido`, `email`, `usuario`, `contrasena`, `rol`, `activo`, `creado_en`, `actualizado_en`) VALUES
(1, 'Admin', 'Farma', 'admin@farmadescuento.com', 'admin', '$2y$12$9Wz.kEnzNOBJKvSMXQ6VU.tL08bIEwmVnNB8GiaSMaeCZM8r2k3kS', 'admin', 1, '2026-03-27 22:03:24', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `venta`
--

CREATE TABLE `venta` (
  `venta_id` int(11) NOT NULL,
  `codigo_venta` varchar(20) DEFAULT NULL,
  `usuario_id` int(10) NOT NULL,
  `fecha` datetime NOT NULL,
  `total_usd` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_bs` decimal(10,2) NOT NULL DEFAULT 0.00,
  `tasa_cambio` decimal(10,2) NOT NULL DEFAULT 1.00,
  `metodo_pago` varchar(30) NOT NULL DEFAULT 'SIN_ESPECIFICAR',
  `referencia_pago` varchar(60) DEFAULT NULL,
  `vuelto_usd` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vuelto_metodo` varchar(30) DEFAULT NULL,
  `vuelto_monto` decimal(14,2) DEFAULT NULL,
  `vuelto_referencia` varchar(60) DEFAULT NULL,
  `vuelto_autorizado_por` int(11) DEFAULT NULL,
  `cliente_nombre` varchar(120) DEFAULT NULL,
  `cliente_documento` varchar(30) DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'COMPLETADA'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;

--
-- Volcado de datos para la tabla `venta`
--

INSERT INTO `venta` (`venta_id`, `codigo_venta`, `usuario_id`, `fecha`, `total_usd`, `total_bs`, `tasa_cambio`, `metodo_pago`, `referencia_pago`, `vuelto_usd`, `vuelto_metodo`, `vuelto_monto`, `vuelto_referencia`, `vuelto_autorizado_por`, `cliente_nombre`, `cliente_documento`, `estado`) VALUES
(3, NULL, 6, '2026-06-14 00:07:04', 25.00, 14565.50, 582.62, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(4, 'FAC-ACE7A0', 6, '2026-06-14 00:11:22', 5.00, 2913.10, 582.62, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(5, 'FAC-ACC182', 11, '2026-06-14 00:22:34', 10.00, 365.00, 36.50, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(6, 'FAC-B820B2', 1, '2026-06-15 23:34:03', 5.00, 2941.70, 588.34, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(7, 'FAC-950CC8', 1, '2026-06-18 10:37:45', 5.00, 2983.90, 596.78, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(8, 'FAC-0699DD', 1, '2026-06-18 10:38:56', 5.00, 2983.90, 596.78, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(12, 'FAC-45F510', 6, '2026-06-18 16:40:20', 5.00, 2983.90, 596.78, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(13, 'FAC-3071DD', 1, '2026-09-29 17:29:39', 10.00, 10.00, 1.00, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(14, 'FAC-9BA8C9', 1, '2026-09-29 17:44:57', 45.00, 1620.00, 36.00, 'SIN_ESPECIFICAR', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'COMPLETADA'),
(15, 'FAC-B411C4', 1, '2026-11-04 02:06:19', 20.66, 18453.93, 893.22, 'EFECTIVO_USD', NULL, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, 'ANULADA');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `venta_detalle`
--

CREATE TABLE `venta_detalle` (
  `detalle_id` int(11) NOT NULL,
  `venta_id` int(11) NOT NULL,
  `producto_id` int(10) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `modo` varchar(10) NOT NULL DEFAULT 'normal',
  `unidades` int(11) DEFAULT NULL,
  `precio_base` decimal(10,2) DEFAULT NULL,
  `iva_pct` decimal(5,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;

--
-- Volcado de datos para la tabla `venta_detalle`
--

INSERT INTO `venta_detalle` (`detalle_id`, `venta_id`, `producto_id`, `cantidad`, `precio_unitario`, `subtotal`, `modo`, `unidades`, `precio_base`, `iva_pct`) VALUES
(3, 3, 1, 5, 5.00, 25.00, 'normal', NULL, NULL, NULL),
(4, 4, 1, 1, 5.00, 5.00, 'normal', NULL, NULL, NULL),
(5, 5, 1, 2, 5.00, 10.00, 'normal', NULL, NULL, NULL),
(6, 6, 1, 1, 5.00, 5.00, 'normal', NULL, NULL, NULL),
(7, 7, 1, 1, 5.00, 5.00, 'normal', NULL, NULL, NULL),
(8, 8, 1, 1, 5.00, 5.00, 'normal', NULL, NULL, NULL),
(9, 12, 1, 1, 5.00, 5.00, 'normal', NULL, NULL, NULL),
(10, 13, 1, 2, 5.00, 10.00, 'normal', NULL, NULL, NULL),
(11, 14, 1, 9, 5.00, 45.00, 'normal', NULL, NULL, NULL),
(13, 15, 3, 2, 9.28, 18.56, 'paquete', 20, 8.00, 16.00),
(14, 15, 3, 3, 0.70, 2.10, 'unidad', 3, 0.60, 16.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `venta_pago`
--

CREATE TABLE `venta_pago` (
  `pago_id` int(11) NOT NULL,
  `venta_id` int(11) NOT NULL,
  `metodo` varchar(30) NOT NULL,
  `moneda` varchar(3) NOT NULL DEFAULT 'USD',
  `monto` decimal(14,2) NOT NULL,
  `monto_usd` decimal(12,2) NOT NULL DEFAULT 0.00,
  `referencia` varchar(60) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `venta_pago`
--

INSERT INTO `venta_pago` (`pago_id`, `venta_id`, `metodo`, `moneda`, `monto`, `monto_usd`, `referencia`, `creado_en`) VALUES
(5, 15, 'EFECTIVO_USD', 'USD', 20.66, 20.66, NULL, '2026-11-04 02:06:19');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `visitas`
--

CREATE TABLE `visitas` (
  `visita_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `visita_fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `visita_ip` varchar(45) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `visitas`
--

INSERT INTO `visitas` (`visita_id`, `usuario_id`, `visita_fecha`, `visita_ip`) VALUES
(1, 9, '2026-03-28 14:51:51', '::1'),
(2, 10, '2026-03-28 14:56:45', '::1'),
(3, 10, '2026-03-28 14:58:27', '::1'),
(4, 9, '2026-03-28 15:21:03', '::1'),
(5, 6, '2026-03-28 20:55:31', '::1'),
(6, 5, '2026-03-28 20:56:38', '::1'),
(7, 9, '2026-03-28 21:09:39', '::1'),
(8, 8, '2026-03-28 21:12:30', '::1'),
(9, 9, '2026-03-28 21:17:21', '::1'),
(10, 5, '2026-03-28 21:18:22', '::1'),
(11, 1, '2026-03-28 21:24:36', '::1'),
(12, 1, '2026-03-28 21:43:56', '192.168.0.103'),
(13, 5, '2026-03-28 21:47:48', '192.168.0.103'),
(14, 1, '2026-04-08 14:16:53', '::1'),
(15, 11, '2026-04-08 21:30:38', '::1'),
(16, 11, '2026-04-08 22:07:14', '::1'),
(17, 1, '2026-06-13 20:16:03', '::1'),
(18, 6, '2026-06-13 20:19:49', '::1'),
(19, 1, '2026-06-13 20:33:05', '::1'),
(20, 1, '2026-06-13 20:35:51', '::1'),
(21, 11, '2026-06-13 23:04:31', '::1'),
(22, 1, '2026-06-14 21:59:54', '::1'),
(23, 6, '2026-06-14 22:20:25', '::1'),
(24, 1, '2026-06-15 16:15:08', '::1'),
(25, 1, '2026-06-15 22:41:06', '::1'),
(26, 5, '2026-06-16 00:32:10', '::1'),
(27, 1, '2026-06-17 21:25:56', '::1'),
(28, 11, '2026-06-17 21:27:44', '::1'),
(29, 1, '2026-06-17 22:34:41', '::1'),
(30, 1, '2026-06-17 23:00:52', '::1'),
(31, 1, '2026-06-18 10:29:51', '::1'),
(32, 5, '2026-06-18 10:40:02', '::1'),
(33, 1, '2026-06-18 11:51:04', '::1'),
(34, 5, '2026-06-18 13:18:05', '::1'),
(35, 1, '2026-06-18 15:46:04', '::1'),
(36, 6, '2026-06-18 16:00:22', '::1'),
(37, 11, '2026-06-18 16:02:53', '::1'),
(38, 1, '2026-06-22 10:09:08', '::1'),
(39, 6, '2026-09-29 17:10:10', '::1'),
(40, 1, '2026-09-29 17:12:02', '::1'),
(41, 1, '2026-09-29 17:24:02', '::1'),
(42, 1, '2026-10-05 20:37:26', '::1'),
(43, 1, '2026-10-14 19:05:30', '::1'),
(44, 1, '2026-10-15 11:51:12', '::1'),
(45, 1, '2026-10-28 20:30:06', '::1'),
(46, 1, '2026-10-28 22:16:19', '::1'),
(47, 1, '2026-10-28 22:16:25', '::1'),
(48, 1, '2026-10-28 22:22:34', '::1'),
(49, 1, '2026-10-28 22:22:39', '::1'),
(50, 1, '2026-10-28 23:33:55', '::1'),
(51, 1, '2026-10-28 23:34:02', '::1'),
(52, 1, '2026-10-28 23:52:38', '::1'),
(53, 1, '2026-10-28 23:53:05', '::1'),
(54, 1, '2026-10-28 23:58:00', '::1'),
(55, 1, '2026-10-28 23:59:55', '::1'),
(56, 1, '2026-10-29 00:00:05', '::1'),
(57, 1, '2026-10-29 00:06:19', '::1'),
(58, 1, '2026-10-29 00:06:52', '::1'),
(59, 1, '2026-10-29 00:09:11', '::1'),
(60, 1, '2026-11-04 01:06:42', '::1'),
(61, 1, '2026-11-04 01:06:43', '::1'),
(62, 1, '2026-11-04 01:06:54', '::1'),
(63, 1, '2026-11-04 01:30:06', '::1'),
(64, 1, '2026-11-04 01:58:39', '::1'),
(65, 1, '2026-11-04 01:58:45', '::1'),
(66, 1, '2026-11-04 02:01:12', '::1'),
(67, 1, '2026-11-04 02:06:02', '::1'),
(68, 1, '2026-11-04 02:06:44', '::1'),
(69, 1, '2026-11-04 02:18:35', '::1'),
(70, 1, '2026-11-04 02:18:59', '::1'),
(71, 1, '2026-11-04 02:19:04', '::1'),
(72, 1, '2026-11-04 19:28:55', '::1'),
(73, 6, '2026-11-04 19:29:24', '::1'),
(74, 1, '2026-11-04 19:29:40', '::1'),
(75, 1, '2026-11-04 19:53:04', '::1'),
(76, 1, '2026-11-04 19:58:10', '::1'),
(77, 1, '2026-11-04 19:58:15', '::1'),
(78, 1, '2026-11-04 20:00:35', '::1'),
(79, 1, '2026-11-04 20:00:53', '::1'),
(80, 1, '2026-11-15 17:44:21', '::1'),
(81, 1, '2026-11-15 17:45:10', '::1'),
(82, 1, '2026-11-15 17:45:37', '::1'),
(83, 1, '2026-11-15 17:45:44', '::1'),
(84, 1, '2026-11-15 18:07:37', '::1'),
(85, 1, '2026-11-19 11:03:29', '::1'),
(86, 1, '2026-11-23 09:37:53', '::1'),
(87, 1, '2026-11-23 12:31:00', '::1'),
(88, 1, '2026-11-23 12:48:59', '::1'),
(89, 1, '2026-11-23 21:59:58', '::1'),
(90, 1, '2026-11-24 19:00:33', '::1'),
(91, 1, '2026-11-24 19:49:42', '::1'),
(92, 1, '2026-11-28 14:28:57', '::1');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `auditoria`
--
ALTER TABLE `auditoria`
  ADD PRIMARY KEY (`auditoria_id`),
  ADD KEY `idx_aud_fecha` (`creado_en`),
  ADD KEY `idx_aud_usuario` (`usuario_id`),
  ADD KEY `idx_aud_modulo` (`modulo`,`accion`);

--
-- Indices de la tabla `beneficio_laboral`
--
ALTER TABLE `beneficio_laboral`
  ADD PRIMARY KEY (`beneficio_id`),
  ADD KEY `idx_ben_empleado` (`empleado_id`);

--
-- Indices de la tabla `carrito_pendiente`
--
ALTER TABLE `carrito_pendiente`
  ADD PRIMARY KEY (`carrito_pendiente_id`),
  ADD UNIQUE KEY `usuario_id` (`usuario_id`);

--
-- Indices de la tabla `categoria`
--
ALTER TABLE `categoria`
  ADD PRIMARY KEY (`categoria_id`);

--
-- Indices de la tabla `clientes`
--
ALTER TABLE `clientes`
  ADD PRIMARY KEY (`cliente_documento`);

--
-- Indices de la tabla `configuracion`
--
ALTER TABLE `configuracion`
  ADD PRIMARY KEY (`clave`);

--
-- Indices de la tabla `departamentos`
--
ALTER TABLE `departamentos`
  ADD PRIMARY KEY (`departamento_id`),
  ADD UNIQUE KEY `uk_dep_codigo` (`departamento_codigo`);

--
-- Indices de la tabla `empleado`
--
ALTER TABLE `empleado`
  ADD PRIMARY KEY (`empleado_id`);

--
-- Indices de la tabla `entrada_correccion`
--
ALTER TABLE `entrada_correccion`
  ADD PRIMARY KEY (`correccion_id`),
  ADD KEY `idx_correccion_movimiento` (`movimiento_id`);

--
-- Indices de la tabla `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`attempt_id`),
  ADD KEY `idx_ip_time` (`attempt_ip`,`attempt_time`),
  ADD KEY `idx_time` (`attempt_time`);

--
-- Indices de la tabla `metodo_pago`
--
ALTER TABLE `metodo_pago`
  ADD PRIMARY KEY (`metodo_codigo`);

--
-- Indices de la tabla `movimiento_inventario`
--
ALTER TABLE `movimiento_inventario`
  ADD PRIMARY KEY (`movimiento_id`),
  ADD KEY `producto_id` (`producto_id`),
  ADD KEY `usuario_id` (`usuario_id`),
  ADD KEY `idx_mov_lote` (`lote_id`);

--
-- Indices de la tabla `password_reset`
--
ALTER TABLE `password_reset`
  ADD PRIMARY KEY (`reset_id`);

--
-- Indices de la tabla `password_reset_codes`
--
ALTER TABLE `password_reset_codes`
  ADD PRIMARY KEY (`reset_id`),
  ADD KEY `fk_reset_usuario` (`usuario_id`),
  ADD KEY `idx_reset_code` (`reset_code`),
  ADD KEY `idx_reset_expires` (`expires_at`);

--
-- Indices de la tabla `producto`
--
ALTER TABLE `producto`
  ADD PRIMARY KEY (`producto_id`),
  ADD UNIQUE KEY `producto_codigo` (`producto_codigo`),
  ADD KEY `categoria_id` (`categoria_id`),
  ADD KEY `usuario_id` (`usuario_id`),
  ADD KEY `productor_id` (`productor_id`),
  ADD KEY `productor_id_2` (`productor_id`),
  ADD KEY `productor_id_3` (`productor_id`);

--
-- Indices de la tabla `productores`
--
ALTER TABLE `productores`
  ADD PRIMARY KEY (`productor_id`),
  ADD KEY `idx_productor_nombre` (`productor_nombre`);

--
-- Indices de la tabla `productos`
--
ALTER TABLE `productos`
  ADD PRIMARY KEY (`producto_id`),
  ADD UNIQUE KEY `uk_prod_codigo` (`producto_codigo`),
  ADD KEY `fk_producto_productor` (`productor_id`),
  ADD KEY `producto_id` (`producto_id`);

--
-- Indices de la tabla `producto_departamento`
--
ALTER TABLE `producto_departamento`
  ADD PRIMARY KEY (`pd_id`),
  ADD UNIQUE KEY `uk_prod_dep` (`producto_id`,`departamento_id`),
  ADD KEY `fk_pd_producto` (`producto_id`),
  ADD KEY `fk_pd_departamento` (`departamento_id`);

--
-- Indices de la tabla `producto_lote`
--
ALTER TABLE `producto_lote`
  ADD PRIMARY KEY (`lote_id`),
  ADD KEY `fk_lote_departamento` (`departamento_id`),
  ADD KEY `idx_lote_ubicacion` (`producto_id`,`lote_activo`,`departamento_id`);

--
-- Indices de la tabla `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`rol_id`);

--
-- Indices de la tabla `stock_reserva`
--
ALTER TABLE `stock_reserva`
  ADD PRIMARY KEY (`reserva_id`),
  ADD KEY `idx_reserva_producto` (`producto_id`),
  ADD KEY `idx_reserva_expira` (`expira_en`);

--
-- Indices de la tabla `tasa_cambio_historial`
--
ALTER TABLE `tasa_cambio_historial`
  ADD PRIMARY KEY (`tasa_id`);

--
-- Indices de la tabla `usuario`
--
ALTER TABLE `usuario`
  ADD PRIMARY KEY (`usuario_id`),
  ADD UNIQUE KEY `usuario_usuario` (`usuario_usuario`),
  ADD KEY `fk_usuario_rol` (`rol_id`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `usuario` (`usuario`);

--
-- Indices de la tabla `venta`
--
ALTER TABLE `venta`
  ADD PRIMARY KEY (`venta_id`),
  ADD KEY `usuario_id` (`usuario_id`),
  ADD KEY `idx_venta_fecha` (`fecha`),
  ADD KEY `idx_venta_metodo` (`metodo_pago`);

--
-- Indices de la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  ADD PRIMARY KEY (`detalle_id`),
  ADD KEY `venta_id` (`venta_id`),
  ADD KEY `producto_id` (`producto_id`);

--
-- Indices de la tabla `venta_pago`
--
ALTER TABLE `venta_pago`
  ADD PRIMARY KEY (`pago_id`),
  ADD KEY `fk_pago_venta` (`venta_id`);

--
-- Indices de la tabla `visitas`
--
ALTER TABLE `visitas`
  ADD PRIMARY KEY (`visita_id`),
  ADD KEY `idx_visitas_usuario` (`usuario_id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `auditoria`
--
ALTER TABLE `auditoria`
  MODIFY `auditoria_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `beneficio_laboral`
--
ALTER TABLE `beneficio_laboral`
  MODIFY `beneficio_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `carrito_pendiente`
--
ALTER TABLE `carrito_pendiente`
  MODIFY `carrito_pendiente_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT de la tabla `categoria`
--
ALTER TABLE `categoria`
  MODIFY `categoria_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT de la tabla `departamentos`
--
ALTER TABLE `departamentos`
  MODIFY `departamento_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT de la tabla `empleado`
--
ALTER TABLE `empleado`
  MODIFY `empleado_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `entrada_correccion`
--
ALTER TABLE `entrada_correccion`
  MODIFY `correccion_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `attempt_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT de la tabla `movimiento_inventario`
--
ALTER TABLE `movimiento_inventario`
  MODIFY `movimiento_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT de la tabla `password_reset`
--
ALTER TABLE `password_reset`
  MODIFY `reset_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `password_reset_codes`
--
ALTER TABLE `password_reset_codes`
  MODIFY `reset_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `producto`
--
ALTER TABLE `producto`
  MODIFY `producto_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `productores`
--
ALTER TABLE `productores`
  MODIFY `productor_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `productos`
--
ALTER TABLE `productos`
  MODIFY `producto_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `producto_departamento`
--
ALTER TABLE `producto_departamento`
  MODIFY `pd_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT de la tabla `producto_lote`
--
ALTER TABLE `producto_lote`
  MODIFY `lote_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT de la tabla `roles`
--
ALTER TABLE `roles`
  MODIFY `rol_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT de la tabla `stock_reserva`
--
ALTER TABLE `stock_reserva`
  MODIFY `reserva_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `tasa_cambio_historial`
--
ALTER TABLE `tasa_cambio_historial`
  MODIFY `tasa_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT de la tabla `usuario`
--
ALTER TABLE `usuario`
  MODIFY `usuario_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `venta`
--
ALTER TABLE `venta`
  MODIFY `venta_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT de la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  MODIFY `detalle_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT de la tabla `venta_pago`
--
ALTER TABLE `venta_pago`
  MODIFY `pago_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `visitas`
--
ALTER TABLE `visitas`
  MODIFY `visita_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=93;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `movimiento_inventario`
--
ALTER TABLE `movimiento_inventario`
  ADD CONSTRAINT `movimiento_inventario_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `producto` (`producto_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `movimiento_inventario_ibfk_2` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`usuario_id`);

--
-- Filtros para la tabla `password_reset_codes`
--
ALTER TABLE `password_reset_codes`
  ADD CONSTRAINT `fk_reset_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`usuario_id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `producto`
--
ALTER TABLE `producto`
  ADD CONSTRAINT `producto_ibfk_1` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`categoria_id`),
  ADD CONSTRAINT `producto_ibfk_2` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`usuario_id`);

--
-- Filtros para la tabla `productos`
--
ALTER TABLE `productos`
  ADD CONSTRAINT `productos_ibfk_1` FOREIGN KEY (`productor_id`) REFERENCES `productores` (`productor_id`);

--
-- Filtros para la tabla `producto_departamento`
--
ALTER TABLE `producto_departamento`
  ADD CONSTRAINT `fk_pd_departamento` FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`departamento_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `producto_departamento_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`producto_id`);

--
-- Filtros para la tabla `producto_lote`
--
ALTER TABLE `producto_lote`
  ADD CONSTRAINT `fk_lote_departamento` FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`departamento_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_lote_producto` FOREIGN KEY (`producto_id`) REFERENCES `producto` (`producto_id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `stock_reserva`
--
ALTER TABLE `stock_reserva`
  ADD CONSTRAINT `fk_reserva_producto` FOREIGN KEY (`producto_id`) REFERENCES `producto` (`producto_id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `usuario`
--
ALTER TABLE `usuario`
  ADD CONSTRAINT `fk_usuario_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`rol_id`);

--
-- Filtros para la tabla `venta`
--
ALTER TABLE `venta`
  ADD CONSTRAINT `venta_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`usuario_id`);

--
-- Filtros para la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  ADD CONSTRAINT `venta_detalle_ibfk_1` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`venta_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `venta_detalle_ibfk_2` FOREIGN KEY (`producto_id`) REFERENCES `producto` (`producto_id`);

--
-- Filtros para la tabla `venta_pago`
--
ALTER TABLE `venta_pago`
  ADD CONSTRAINT `fk_pago_venta` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`venta_id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `visitas`
--
ALTER TABLE `visitas`
  ADD CONSTRAINT `fk_visita_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`usuario_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
