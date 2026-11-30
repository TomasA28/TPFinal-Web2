<?php
namespace app\model;

class PreguntasModel
{
    private $database;
    private $categorias;

    public function __construct($database, $categoriasModel = null)
    {
        $this->database = $database;
        $this->categorias = $categoriasModel ?? new CategoriasModel($database);
    }

    public function crear($usuario_id, $descripcion, $opcion_a, $opcion_b, $opcion_c, $opcion_d, $respuesta_correcta, $categoria_id)
    {
        $validacion = ValidadorPregunta::validar(
            $descripcion,
            $opcion_a,
            $opcion_b,
            $opcion_c,
            $opcion_d,
            $respuesta_correcta,
            $categoria_id
        );

        if (!$validacion['ok']) {
            return $validacion;
        }

        $datos = $validacion['datos'];

        if ($this->categorias->getPorId($datos['categoria_id']) === null) {
            return ["ok" => false, "error" => "La categoría seleccionada no existe.", "codigo" => "categoria"];
        }

        try {
            $this->database->execute(
                "INSERT INTO preguntas (descripcion, opcion_a, opcion_b, opcion_c, opcion_d, respuesta_correcta, categoria_id, creado_por, origen)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'directa')",
                [
                    $datos['descripcion'],
                    $datos['opcion_a'],
                    $datos['opcion_b'],
                    $datos['opcion_c'],
                    $datos['opcion_d'],
                    $datos['respuesta_correcta'],
                    $datos['categoria_id'],
                    (int) $usuario_id
                ]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo guardar la pregunta. Probá de nuevo más tarde."];
        }

        return ["ok" => true];
    }

    public function actualizar($id, $descripcion, $opcion_a, $opcion_b, $opcion_c, $opcion_d, $respuesta_correcta, $categoria_id)
    {
        $id = (int) $id;
        $actual = $this->getPorId($id);

        if ($actual === null) {
            return ["ok" => false, "error" => "La pregunta no existe.", "codigo" => "no_encontrado"];
        }

        $validacion = ValidadorPregunta::validar(
            $descripcion,
            $opcion_a,
            $opcion_b,
            $opcion_c,
            $opcion_d,
            $respuesta_correcta,
            $categoria_id
        );

        if (!$validacion['ok']) {
            return $validacion;
        }

        $datos = $validacion['datos'];

        if ($this->categorias->getPorId($datos['categoria_id']) === null) {
            return ["ok" => false, "error" => "La categoría seleccionada no existe.", "codigo" => "categoria"];
        }

        $categoriaAnterior = (int) $actual['categoria_id'];
        $cambiaDeCategoria = $categoriaAnterior !== $datos['categoria_id'];
        $quitaActiva = $cambiaDeCategoria && (int) $actual['activa'] === 1;

        if ($quitaActiva) {
            $bloqueo = $this->categorias->validarQuitaDePregunta($categoriaAnterior, 1);
            if (!$bloqueo['ok']) {
                return $bloqueo;
            }
        }

        try {
            $this->database->execute(
                "UPDATE preguntas
                 SET descripcion = ?, opcion_a = ?, opcion_b = ?, opcion_c = ?, opcion_d = ?,
                     respuesta_correcta = ?, categoria_id = ?
                 WHERE id = ?",
                [
                    $datos['descripcion'],
                    $datos['opcion_a'],
                    $datos['opcion_b'],
                    $datos['opcion_c'],
                    $datos['opcion_d'],
                    $datos['respuesta_correcta'],
                    $datos['categoria_id'],
                    $id
                ]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo actualizar la pregunta. Probá de nuevo más tarde."];
        }

        if ($quitaActiva) {
            $this->categorias->sincronizarEstadoTrasCambio($categoriaAnterior);
        }

        return ["ok" => true];
    }

    public function listarTodas($pagina = 1, $porPagina = 10, $categoriaId = null)
    {
        $sql = "SELECT p.*, c.nombre AS categoria, c.nombre AS categoria_nombre,
                       c.color AS color, c.activa AS categoria_activa,
                       u.usuario AS creador
                FROM preguntas p
                INNER JOIN categorias c ON c.id = p.categoria_id
                LEFT JOIN usuarios u ON u.id = p.creado_por";
        $parametros = [];

        if ((int) $categoriaId > 0) {
            $sql .= " WHERE p.categoria_id = ?";
            $parametros[] = (int) $categoriaId;
        }

        $sql .= " ORDER BY p.id DESC
                  LIMIT " . (int) $porPagina . " OFFSET " . (int) (($pagina - 1) * $porPagina);

        return $this->database->queryAll($sql, $parametros);
    }

    public function getPorId($id)
    {
        return $this->database->queryOne(
            "SELECT p.*, c.nombre AS categoria, c.nombre AS categoria_nombre,
                    c.color AS color, c.activa AS categoria_activa,
                    u.usuario AS creador
             FROM preguntas p
             INNER JOIN categorias c ON c.id = p.categoria_id
             LEFT JOIN usuarios u ON u.id = p.creado_por
             WHERE p.id = ?",
            [(int) $id]
        );
    }

    public function cambiarActividad($id, $activa)
    {
        $pregunta = $this->getPorId((int) $id);
        if ($pregunta === null) {
            return ["ok" => false, "error" => "La pregunta no existe.", "codigo" => "no_encontrado"];
        }

        $activa = (int) $activa === 1 ? 1 : 0;
        $quitaActiva = (int) $pregunta['activa'] === 1 && $activa === 0;
        $categoriaId = (int) $pregunta['categoria_id'];

        if ($quitaActiva) {
            $bloqueo = $this->categorias->validarQuitaDePregunta($categoriaId, 1);
            if (!$bloqueo['ok']) {
                return $bloqueo;
            }
        }

        $this->database->execute(
            "UPDATE preguntas SET activa = ? WHERE id = ?",
            [$activa, (int) $id]
        );

        if ($quitaActiva) {
            $this->categorias->sincronizarEstadoTrasCambio($categoriaId);
        }

        return ["ok" => true];
    }

    public function eliminar($id)
    {
        $pregunta = $this->getPorId((int) $id);
        if ($pregunta === null) {
            return ["ok" => false, "error" => "La pregunta no existe.", "codigo" => "no_encontrado"];
        }

        $categoriaId = (int) $pregunta['categoria_id'];
        if ((int) $pregunta['activa'] === 1) {
            $bloqueo = $this->categorias->validarQuitaDePregunta($categoriaId, 1);
            if (!$bloqueo['ok']) {
                return $bloqueo;
            }
        }

        try {
            $this->database->execute("DELETE FROM preguntas WHERE id = ?", [(int) $id]);
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo eliminar la pregunta.", "codigo" => "operacion"];
        }

        $this->categorias->sincronizarEstadoTrasCambio($categoriaId);

        return ["ok" => true];
    }

    public function contarTodas($categoriaId = null)
    {
        $sql = "SELECT COUNT(*) AS total FROM preguntas";
        $parametros = [];

        if ((int) $categoriaId > 0) {
            $sql .= " WHERE categoria_id = ?";
            $parametros[] = (int) $categoriaId;
        }

        $fila = $this->database->queryOne($sql, $parametros);
        return (int) ($fila['total'] ?? 0);
    }

    public function contarActivas()
    {
        $fila = $this->database->queryOne("SELECT COUNT(*) AS total FROM preguntas WHERE activa = 1");
        return (int) ($fila['total'] ?? 0);
    }
}
