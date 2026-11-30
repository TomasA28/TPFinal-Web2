<?php

/**
 * Control de acceso centralizado.
 *
 * index.php llama a verificar() antes de despachar cualquier controller/method,
 * de modo que la política de roles vive en un solo lugar y no se repite en
 * cada controlador.
 */
class Autorizacion
{
    public const JUGADOR = 'jugador';
    public const EDITOR  = 'editor';
    public const ADMIN   = 'administrador';

    /** Cualquier usuario con sesión, sin importar el rol. */
    private const CON_SESION = '*';

    /**
     * Política de acceso por controlador.
     *
     * null          → público, no requiere sesión
     * CON_SESION    → requiere sesión, cualquier rol
     * string|array  → roles permitidos (también requiere sesión)
     *
     * La regla es por controlador porque todos sus métodos públicos exigen
     * lo mismo. Los controladores que no figuren acá se tratan como públicos,
     * igual que hace Router con un controlador desconocido.
     */
    private const PERMISOS = [
        // Públicos
        'home'           => null,
        'login'          => null,
        'registro'       => null,
        'ranking'        => null,
        'perfil'         => null,

        // Solo sesión
        'lobby'          => self::CON_SESION,
        'partida'        => self::CON_SESION,
        'trampitas'      => self::CON_SESION,
        'juego'          => self::CON_SESION,
        'reportes'       => self::CON_SESION,

        // Por rol
        'sugerencias'    => self::JUGADOR,
        'preguntas'      => [self::EDITOR, self::ADMIN],
        'administracion' => [self::EDITOR, self::ADMIN],
        'admin'          => self::ADMIN,
    ];

    public static function rol()
    {
        return $_SESSION['rol'] ?? null;
    }

    /** Normaliza el nombre del controlador que viene de la URL. */
    public static function normalizar($controller)
    {
        if (!is_string($controller)) {
            return 'home';
        }

        $controller = strtolower(preg_replace('/[^a-z0-9]/i', '', $controller));

        return $controller === '' ? 'home' : $controller;
    }

    /** Detecta pedidos AJAX para responder con JSON en vez de un redirect. */
    public static function esAjax()
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        return strpos($accept, 'application/json') !== false || $xhr === 'xmlhttprequest';
    }

    public static function verificar($controller)
    {
        $regla = self::PERMISOS[self::normalizar($controller)] ?? null;

        if ($regla === null) {
            return;
        }

        if (!isset($_SESSION['usuario_id'])) {
            self::denegar(true);
            return;
        }

        if ($regla === self::CON_SESION) {
            return;
        }

        $roles = is_array($regla) ? $regla : [$regla];
        if (in_array(self::rol(), $roles, true)) {
            return;
        }

        self::denegar(false);
    }

    private static function denegar($sinSesion)
    {
        $estado = $sinSesion ? 401 : 403;
        $mensaje = $sinSesion
            ? 'Tu sesión expiró. Iniciá sesión de nuevo.'
            : 'No tenés permiso para acceder a esta página.';

        if (self::esAjax()) {
            http_response_code($estado);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $mensaje]);
            exit();
        }

        Redirect::to($sinSesion ? '/login/show' : '/lobby/show');
    }
}
