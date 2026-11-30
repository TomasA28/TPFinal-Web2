<?php
namespace app\model;

class SugerenciasModel
{
    private $database;
    private $categorias;

    public function __construct($database, $categoriasModel = null)
    {
        $this->database = $database;
        $this->categorias = $categoriasModel ?? new CategoriasModel($database);
    }

    public function sugerir($usuario_id, $descripcion, $opcion_a, $opcion_b, $opcion_c, $opcion_d, $respuesta_correcta, $categoria_id)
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
        $categoria = $this->categorias->getPorId($datos['categoria_id']);

        if ($categoria === null || (int) $categoria['activa'] !== 1) {
            return ["ok" => false, "error" => "La categoría seleccionada no está disponible.", "codigo" => "categoria"];
        }

        try {
            $this->database->execute(
                "INSERT INTO preguntas_sugeridas (usuario_id, descripcion, opcion_a, opcion_b, opcion_c, opcion_d, respuesta_correcta, categoria_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    (int) $usuario_id,
                    $datos['descripcion'],
                    $datos['opcion_a'],
                    $datos['opcion_b'],
                    $datos['opcion_c'],
                    $datos['opcion_d'],
                    $datos['respuesta_correcta'],
                    $datos['categoria_id']
                ]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo guardar la sugerencia. Probá de nuevo más tarde."];
        }

        return ["ok" => true];
    }

    public function listar($estado = 'pendiente', $pagina = 1, $porPagina = 10)
    {
        $sql = "SELECT ps.*, u.usuario AS usuario_nombre, r.usuario AS revisor_nombre,
                       c.nombre AS categoria, c.color AS color
                 FROM preguntas_sugeridas ps
                 INNER JOIN usuarios u ON u.id = ps.usuario_id
                 INNER JOIN categorias c ON c.id = ps.categoria_id
                 LEFT JOIN usuarios r ON r.id = ps.revisado_por";
        $parametros = [];

        if ($estado !== null && $estado !== 'todas') {
            $sql .= " WHERE ps.estado = ?";
            $parametros[] = $estado;
        }

        $sql .= " ORDER BY ps.creado_en DESC, ps.id DESC
                  LIMIT " . (int) $porPagina . " OFFSET " . (int) (($pagina - 1) * $porPagina);

        return $this->database->queryAll($sql, $parametros);
    }

    public function contarPorEstado()
    {
        $filas = $this->database->queryAll(
            "SELECT estado, COUNT(*) AS total FROM preguntas_sugeridas GROUP BY estado"
        );

        $conteos = ['pendiente' => 0, 'aprobada' => 0, 'rechazada' => 0];

        foreach ($filas as $fila) {
            $conteos[$fila['estado']] = (int) $fila['total'];
        }

        return $conteos;
    }

    public function getPorId($id)
    {
        return $this->database->queryOne(
            "SELECT ps.*, u.usuario AS usuario_nombre, c.nombre AS categoria, c.color AS color
             FROM preguntas_sugeridas ps
             INNER JOIN usuarios u ON u.id = ps.usuario_id
             INNER JOIN categorias c ON c.id = ps.categoria_id
             WHERE ps.id = ?",
            [(int) $id]
        );
    }

    public function aprobar($id, $revisorId, $datos = null)
    {
        $sugerencia = $this->getPorId($id);

        if ($sugerencia === null) {
            return ["ok" => false, "error" => "La sugerencia no existe.", "codigo" => "no_encontrado"];
        }

        if ($sugerencia['estado'] !== 'pendiente') {
            return ["ok" => false, "error" => "La sugerencia ya fue revisada.", "codigo" => "ya_revisado"];
        }

        $categoriaId = (int) ($datos['categoria_id'] ?? $sugerencia['categoria_id']);
        $categoria = $this->categorias->getPorId($categoriaId);

        if ($categoria === null) {
            return ["ok" => false, "error" => "La categoría seleccionada no existe.", "codigo" => "categoria"];
        }

        $validacion = ValidadorPregunta::validar(
            $datos['descripcion'] ?? $sugerencia['descripcion'],
            $datos['opcion_a'] ?? $sugerencia['opcion_a'],
            $datos['opcion_b'] ?? $sugerencia['opcion_b'],
            $datos['opcion_c'] ?? $sugerencia['opcion_c'],
            $datos['opcion_d'] ?? $sugerencia['opcion_d'],
            $datos['respuesta_correcta'] ?? $sugerencia['respuesta_correcta'],
            $categoriaId
        );

        if (!$validacion['ok']) {
            return $validacion;
        }

        $pregunta = $validacion['datos'];

        try {
            $this->database->execute(
                "INSERT INTO preguntas (descripcion, opcion_a, opcion_b, opcion_c, opcion_d, respuesta_correcta, categoria_id, creado_por, origen)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'sugerencia')",
                [
                    $pregunta['descripcion'],
                    $pregunta['opcion_a'],
                    $pregunta['opcion_b'],
                    $pregunta['opcion_c'],
                    $pregunta['opcion_d'],
                    $pregunta['respuesta_correcta'],
                    $pregunta['categoria_id'],
                    (int) $revisorId
                ]
            );

            $preguntaId = (int) $this->database->lastInsertId();

            $this->database->execute(
                "UPDATE preguntas_sugeridas
                 SET estado = 'aprobada', revisado_por = ?, revisado_en = NOW(), pregunta_id = ?
                 WHERE id = ? AND estado = 'pendiente'",
                [(int) $revisorId, $preguntaId, (int) $id]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo aprobar la sugerencia. Probá de nuevo más tarde.", "codigo" => "operacion"];
        }

        return [
            "ok" => true,
            "pregunta_id" => $preguntaId,
            "categoria_inactiva" => (int) $categoria['activa'] !== 1,
            "categoria_nombre" => $categoria['nombre'],
        ];
    }

    public function rechazar($id, $motivo, $revisorId)
    {
        $motivo = trim((string) $motivo);

        if ($motivo === '') {
            return ["ok" => false, "error" => "Tenés que indicar el motivo del rechazo.", "codigo" => "motivo"];
        }

        $filas = $this->database->execute(
            "UPDATE preguntas_sugeridas
             SET estado = 'rechazada', motivo_rechazo = ?, revisado_por = ?, revisado_en = NOW()
             WHERE id = ? AND estado = 'pendiente'",
            [$motivo, (int) $revisorId, (int) $id]
        );

        if ($filas < 1) {
            return ["ok" => false, "error" => "La sugerencia no existe o ya fue revisada.", "codigo" => "ya_revisado"];
        }

        return ["ok" => true];
    }
}
