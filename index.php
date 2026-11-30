<?php
use app\Configuration;

session_start();
require_once("app/Configuration.php");

$controller = Autorizacion::normalizar(Request::get("controller", "home"));

$method = Request::get("method", "show");
$method = is_string($method) ? preg_replace('/[^a-zA-Z0-9]/', '', $method) : '';
if ($method === '') {
    $method = "show";
}

// Único punto de control de acceso: se ejecuta antes de crear los objetos
// del controlador y de despachar la acción solicitada.
Autorizacion::verificar($controller);

$configuration = new Configuration();
$configuration->getRouter()->dispatch(
    $controller,
    $method
);
