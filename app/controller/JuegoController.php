<?php
namespace app\controller;

use Redirect;
use Request;

class JuegoController
{
    private const SEGUNDOS_POR_PREGUNTA = 30;

    private $juegoModel;
    private $render;
    private $trampitasModel;
    private $categorias;

    public function __construct($juegoModel, $render, $trampitasModel, $categoriasModel)
    {
        $this->juegoModel = $juegoModel;
        $this->render = $render;
        $this->trampitasModel = $trampitasModel;
        $this->categorias = $categoriasModel;
    }
    public function jugar()
    {
        $this->evitarCache();
        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
        if ($this->juegoModel->tienePartidaVsBotActiva($usuarioId)) {
            Redirect::to('/partida/jugar');
            return;
        }
        if (!isset($_SESSION['puntaje_actual'])) {
            $_SESSION['puntaje_actual'] = 0;
        }

        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
        $preguntaId = $this->juegoModel->getPreguntaIdActiva($usuarioId);
        if ($preguntaId !== null) {
            $_SESSION['partida_ruleta_en_curso'] = true;
            $pregunta = $this->juegoModel->getPreguntaActiva($usuarioId, $preguntaId);
            if ($pregunta !== null) {
                $_SESSION['pregunta_activa_id'] = $preguntaId;
                $_SESSION['pregunta_activa_expira_en'] = (int) $pregunta['expira_en'];
                $this->renderizarPregunta($pregunta, $_SESSION['pregunta_activa_expira_en']);
                return;
            }
        }

        $avisoModo = $_SESSION['aviso_modo'] ?? null;
        unset($_SESSION['aviso_modo']);
        $this->renderizarRuleta(['aviso_modo' => $avisoModo]);
    }

    public function nuevaPartida()
    {
        if (!isset($_SESSION['usuario_id'])) {
            Redirect::to('/login/show');
            return;
        }

        $this->evitarCache();
        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
        if ($this->juegoModel->tienePartidaVsBotActiva($usuarioId)) {
            if (!$this->juegoModel->cerrarPartidaVsBotActiva($usuarioId)) {
                Redirect::to('/partida/jugar');
                return;
            }
            unset(
                $_SESSION['preguntas_vistas'],
                $_SESSION['puntaje_actual'],
                $_SESSION['pregunta_activa_id'],
                $_SESSION['pregunta_activa_expira_en']
            );
            $_SESSION['partida_ruleta_en_curso'] = false;
            $_SESSION['aviso_modo'] = 'La partida contra el bot se cerró al iniciar el modo solo.';
        }
        if ($this->juegoModel->getPreguntaIdActiva($usuarioId) !== null) {
            Redirect::to('/juego/jugar');
            return;
        }
        if (!empty($_SESSION['partida_ruleta_en_curso'])) {
            Redirect::to('/juego/jugar');
            return;
        }
        $this->juegoModel->limpiarPreguntaActiva((int) $_SESSION['usuario_id']);
        unset($_SESSION['pregunta_activa_id'], $_SESSION['pregunta_activa_expira_en']);
        $_SESSION['preguntas_vistas'] = [];
        $_SESSION['puntaje_actual'] = 0;
        $_SESSION['partida_ruleta_en_curso'] = true;
        unset($_SESSION['ultimo_resumen'], $_SESSION['ultimo_resumen_puntaje']);
        $this->jugar();
    }

    public function procesarPregunta()
    {
        $this->evitarCache();
        if ($this->juegoModel->tienePartidaVsBotActiva((int) ($_SESSION['usuario_id'] ?? 0))) {
            Redirect::to('/partida/jugar');
            return;
        }
        if (isset($_SESSION['pregunta_activa_id'])) {
            $pregunta = $this->juegoModel->getPreguntaActiva(
                $_SESSION['usuario_id'],
                $_SESSION['pregunta_activa_id']
            );

            if ($pregunta !== null) {
                if (!isset($_SESSION['pregunta_activa_expira_en'])) {
                    $_SESSION['pregunta_activa_expira_en'] = (int) $pregunta['expira_en'];
                }

                $this->renderizarPregunta($pregunta, $_SESSION['pregunta_activa_expira_en']);
                return;
            }

            unset($_SESSION['pregunta_activa_id'], $_SESSION['pregunta_activa_expira_en']);
        }

        // El sorteo de la categoría se hace del lado del servidor para evitar
        // manipulaciones del cliente (anti-cheat). La ruleta del cliente es solo visual.
        $categoriasActivas = $this->categorias->listarActivas();
        if (empty($categoriasActivas)) {
            $this->renderizarRuleta([
                'error' => 'No hay categorías activas disponibles.',
            ]);
            return;
        }

        $categoria = $categoriasActivas[array_rand($categoriasActivas)];
        $categoriaId = (int) $categoria['id'];

        $_SESSION['partida_ruleta_en_curso'] = true;
        $pregunta = $this->juegoModel->getPreguntaAleatoria(
            $categoriaId,
            $_SESSION['usuario_id']
        );
        if ($pregunta === null) {
            $this->render->renderiza('juegoView', [
                'sin_pregunta' => true,
                'categoria_sin_preguntas' => $categoria['nombre'],
            ]);
            return;
        }

        $preguntaActiva = $this->juegoModel->guardarPreguntaActiva(
            $_SESSION['usuario_id'],
            $pregunta['id']
        );
        $_SESSION['pregunta_activa_id'] = (int) $preguntaActiva['id'];
        $_SESSION['pregunta_activa_expira_en'] = (int) $preguntaActiva['expira_en'];
        $this->renderizarPregunta($preguntaActiva, $_SESSION['pregunta_activa_expira_en']);
    }

    public function procesarRespuesta()
    {
        $this->evitarCache();
        if ($this->juegoModel->tienePartidaVsBotActiva((int) ($_SESSION['usuario_id'] ?? 0))) {
            Redirect::to('/partida/jugar');
            return;
        }

        $esAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $respuestaElegida = Request::post('respuesta');
        $preguntaId = Request::post('pregunta_id');

        if (
            !isset($_SESSION['pregunta_activa_id'])
            || (int) $_SESSION['pregunta_activa_id'] !== (int) $preguntaId
        ) {
            $mensajeError = 'La pregunta enviada ya no está activa. Volvé a elegir una pregunta.';
            if ($esAjax) {
                $this->responderAjax(['error' => $mensajeError], 409);
                return;
            }

            $this->render->renderiza('juegoView', [
                'error_respuesta' => $mensajeError,
            ]);
            return;
        }

        $resultado = $this->juegoModel->procesarRespuesta(
            $respuestaElegida,
            $_SESSION['usuario_id']
        );

        if ($resultado === null) {
            $mensajeError = 'No se pudo registrar la respuesta. Volvé a elegir una pregunta.';
            if ($esAjax) {
                $this->responderAjax(['error' => $mensajeError], 422);
                return;
            }

            $this->render->renderiza('juegoView', [
                'error_respuesta' => $mensajeError,
            ]);
            return;
        }

        $preguntaId = (int) $resultado['pregunta_id'];
        $esCorrecta = (bool) $resultado['es_correcta'];
        $tiempoAgotado = (bool) ($resultado['tiempo_agotado'] ?? false);
        $respuestaCorrecta = $resultado['respuesta_correcta'] ?? null;
        $respuestaCorrectaTexto = $resultado['respuesta_correcta_texto'] ?? null;

        unset($_SESSION['pregunta_activa_id'], $_SESSION['pregunta_activa_expira_en']);

        if (!isset($_SESSION['puntaje_actual'])) {
            $_SESSION['puntaje_actual'] = 0;
        }

        if (!isset($_SESSION['preguntas_vistas'])) {
            $_SESSION['preguntas_vistas'] = [];
        }

        if (!in_array((int) $preguntaId, $_SESSION['preguntas_vistas'], true)) {
            $_SESSION['preguntas_vistas'][] = (int) $preguntaId;
        }

        if ($esCorrecta) {
            $_SESSION['puntaje_actual']++;
            $puntaje = $_SESSION['puntaje_actual'];
            $urlRedireccion = '/juego/jugar';
            $data = [
                'resultado_modal' => true,
                'resultado_clase' => 'resultado-modal--correcta',
                'resultado_icono' => '✓',
                'resultado_titulo' => 'Respuesta Correcta!',
                'resultado_mensaje' => 'Tu puntaje actual es:',
                'puntaje_resultado' => $puntaje,
                'resultado_sufijo' => '',
                'resultado_url' => $urlRedireccion,
                'resultado_accion' => 'Siguiente pregunta',
                'pregunta_id' => (int) $preguntaId,
                'respuesta_correcta' => $respuestaCorrecta,
                'respuesta_correcta_texto' => $respuestaCorrectaTexto,
            ];
        } else {
            $usuarioId = $_SESSION['usuario_id'];
            $puntajeFinal = $_SESSION['puntaje_actual'];
            $puntajeFinal === null ? $puntajeFinal = 0 : $puntajeFinal;

            $this->juegoModel->guardarPartidaTerminada($usuarioId, $puntajeFinal, count($_SESSION['preguntas_vistas']));

            $resumen = $this->juegoModel->getPreguntasPorIds($_SESSION['preguntas_vistas']);

            $_SESSION['ultimo_resumen'] = $resumen;
            $_SESSION['ultimo_resumen_puntaje'] = $puntajeFinal;

            $puntaje = $puntajeFinal;
            $urlRedireccion = '/lobby/show';
            $iconoResultado = $tiempoAgotado ? '⏱' : '×';
            $tituloResultado = $tiempoAgotado ? '¡Se acabó el tiempo!' : 'Respuesta Incorrecta!';
            $mensajeResultado = $tiempoAgotado ? 'Tu puntaje final es:' : 'Hiciste un total de:';
            $data = [
                'resultado_modal' => true,
                'resultado_clase' => 'resultado-modal--incorrecta',
                'resultado_icono' => $iconoResultado,
                'resultado_titulo' => $tituloResultado,
                'resultado_mensaje' => $mensajeResultado,
                'puntaje_resultado' => $puntajeFinal,
                'resultado_sufijo' => ' puntos.',
                'resultado_url' => $urlRedireccion,
                'resultado_accion' => 'Volver al lobby',
                'pregunta_id' => (int) $preguntaId,
                'respuesta_correcta' => $respuestaCorrecta,
                'respuesta_correcta_texto' => $respuestaCorrectaTexto,
            ];

            unset($_SESSION['preguntas_vistas'], $_SESSION['puntaje_actual']);
            $_SESSION['partida_ruleta_en_curso'] = false;
        }

        if ($esAjax) {
            $respuesta = [
                'es_correcta' => (bool) $esCorrecta,
                'url_redireccion' => $urlRedireccion,
                'tiempo_agotado' => (bool) $tiempoAgotado,
                'respuesta_correcta' => $respuestaCorrecta,
                'respuesta_correcta_texto' => $respuestaCorrectaTexto,
            ];
            $respuesta[$esCorrecta ? 'puntaje_actual' : 'puntaje_final'] = $puntaje;
            $this->responderAjax($respuesta);
            return;
        }

        $this->render->renderiza('juegoView', $data);
    }

    private function responderAjax($datos, $codigoEstado = 200)
    {
        http_response_code($codigoEstado);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos);
    }
    /**
     * GET del resumen de la partida de la ruleta, para que el botón "Volver"
     * del reporte pueda volver al mismo lugar donde se generó el link.
     */
    public function resumen()
    {
        $this->evitarCache();
        if (!isset($_SESSION['usuario_id'])) {
            Redirect::to('/login/show');
            return;
        }

        if (empty($_SESSION['ultimo_resumen'])) {
            Redirect::to('/juego/jugar');
            return;
        }

        $this->render->renderiza('juegoView', [
            'es_incorrecta' => true,
            'puntaje_final' => (int) ($_SESSION['ultimo_resumen_puntaje'] ?? 0),
            'resumen_preguntas' => $_SESSION['ultimo_resumen'],
            'hay_resumen' => true,
        ]);
    }

    private function renderizarPregunta($pregunta, $expiraEn)
    {
        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
        $categoria = (string) ($pregunta['categoria'] ?? '');
        $color = (string) ($pregunta['color'] ?? '#7f8c8d');

        $this->render->renderiza('juegoView', [
            'id' => $pregunta['id'],
            'categoria' => $categoria,
            'color' => $color,
            'pregunta' => $pregunta['descripcion'],
            'opcionA' => $pregunta['opcion_a'],
            'opcionB' => $pregunta['opcion_b'],
            'opcionC' => $pregunta['opcion_c'],
            'opcionD' => $pregunta['opcion_d'],
            'expira_en_ms' => (int) $expiraEn * 1000,
            'segundos' => max(0, (int) $expiraEn - time()),
            'segundos_totales' => self::SEGUNDOS_POR_PREGUNTA,
            'usuario' => $_SESSION['usuario'] ?? '',
            'puntaje_actual' => (int) ($_SESSION['puntaje_actual'] ?? 0),
            'trampitas' => $this->trampitasModel->getSaldo($usuarioId),
        ]);
    }

    private function renderizarRuleta($extra = [])
    {
        $categorias = $this->categorias->listarActivas();

        $datos = array_merge([
            'categorias' => $categorias,
            'categoria_inicial' => $categorias[0]['id'] ?? '',
            'sin_categorias' => count($categorias) === 0,
        ], $extra);

        $this->render->renderiza('ruletaView', $datos);
    }


    public function usarTrampita()
    {
        $this->evitarCache();
        $uid = (int) $_SESSION['usuario_id'];
        if ($this->juegoModel->tienePartidaVsBotActiva($uid)) {
            Redirect::to('/partida/jugar');
            return;
        }
        $preguntaId = $this->juegoModel->getPreguntaIdActiva($uid);

        if ($preguntaId === null) {
            $this->render->renderiza('juegoView', [
                'error_respuesta' => 'La pregunta ya no está activa.',
            ]);
            return;
        }

        // Primero verificamos que la pregunta siga vigente, después gastamos
        if (!$this->trampitasModel->consumir($uid, null, $preguntaId)) {
            $this->render->renderiza('juegoView', [
                'error_respuesta' => 'No tenés trampitas disponibles.',
            ]);
            return;
        }

        if ($this->juegoModel->procesarRespuestaConTrampita($uid) === null) {
            $this->trampitasModel->devolver($uid);   // ver nota abajo
            $this->render->renderiza('juegoView', [
                'error_respuesta' => 'La pregunta expiró. No se descontó la trampita.',
            ]);
            return;
        }

        unset($_SESSION['pregunta_activa_id'], $_SESSION['pregunta_activa_expira_en']);
        $_SESSION['puntaje_actual'] = ($_SESSION['puntaje_actual'] ?? 0) + 1;

        $this->render->renderiza('juegoView', [
            'es_correcta' => true,
            'puntaje_actual' => $_SESSION['puntaje_actual'],
            'uso_trampita' => true,
        ]);
    }

    private function evitarCache()
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}
