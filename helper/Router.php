<?php

class Router
{
    private $config;
    private $defaultController;
    private $defaultMethod;

    public function __construct($config, $defaultController, $defaultMethod)
    {
        $this->config            = $config;
        $this->defaultController = $defaultController;
        $this->defaultMethod     = $defaultMethod;
    }

    public function dispatch($controllerName, $method)
    {
        $controller = $this->getController($controllerName);
        $method     = $this->getMethod($controller, $method);
        $controller->{$method}();
    }

    private function getController($controllerName)
    {
        $factoryMethod = $this->getFactoryMethodName($controllerName);

        if (!method_exists($this->config, $factoryMethod)) {
            $factoryMethod = $this->getFactoryMethodName($this->defaultController);
        }

        return $this->config->{$factoryMethod}();
    }

    private function getFactoryMethodName($controllerName)
    {
        return "get" . ucfirst($controllerName) . "Controller";
    }

    private function getMethod($controller, $method)
    {
        if (!is_string($method) || !method_exists($controller, $method)) {
            return $this->defaultMethod;
        }

        // method_exists() también devuelve true para métodos privados, que no
        // pueden despacharse desde acá. Solo se admiten acciones públicas.
        $accion = new ReflectionMethod($controller, $method);

        return $accion->isPublic() ? $method : $this->defaultMethod;
    }
}
