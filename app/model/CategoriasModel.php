<?php
namespace app\model;

class CategoriasModel
{
    private const ACTIVAS_MINIMAS = 2;

    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function listarTodas()
    {
        return $this->database->queryAll(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.categoria_id = c.id) AS total_preguntas,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.categoria_id = c.id AND p.activa = 1) AS preguntas_activas
             FROM categorias c
             ORDER BY c.id"
        );
    }

    public function listarActivas()
    {
        return $this->database->queryAll(
            "SELECT c.*
             FROM categorias c
             WHERE c.activa = 1
             ORDER BY c.id"
        );
    }

    public function listarParaSelect($soloActivas = false)
    {
        $sql = "SELECT id, nombre, activa FROM categorias";

        if ($soloActivas) {
            $sql .= " WHERE activa = 1";
        }

        $sql .= " ORDER BY id";

        $filas = $this->database->queryAll($sql);
        foreach ($filas as &$fila) {
            $fila['inactiva'] = (int) $fila['activa'] !== 1;
        }
        unset($fila);

        return $filas;
    }

    public function getPorId($id)
    {
        return $this->database->queryOne(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.categoria_id = c.id) AS total_preguntas,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.categoria_id = c.id AND p.activa = 1) AS preguntas_activas
             FROM categorias c
             WHERE c.id = ?",
            [(int) $id]
        );
    }

    public function contarActivas()
    {
        $fila = $this->database->queryOne("SELECT COUNT(*) AS total FROM categorias WHERE activa = 1");
        return (int) ($fila['total'] ?? 0);
    }

    public function contarPreguntasActivas($categoriaId)
    {
        $fila = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM preguntas WHERE categoria_id = ? AND activa = 1",
            [(int) $categoriaId]
        );

        return (int) ($fila['total'] ?? 0);
    }

    public function crear($nombre, $color)
    {
        $validacion = $this->validarDatos($nombre, $color);
        if (!$validacion['ok']) {
            return $validacion;
        }

        if ($this->existeNombre($validacion['nombre'])) {
            return ["ok" => false, "error" => "Ya existe una categoría con ese nombre.", "codigo" => "duplicada"];
        }

        try {
            $this->database->execute(
                "INSERT INTO categorias (nombre, color, activa) VALUES (?, ?, 0)",
                [$validacion['nombre'], $validacion['color']]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo crear la categoría.", "codigo" => "operacion"];
        }

        return ["ok" => true, "id" => (int) $this->database->lastInsertId()];
    }

    public function actualizar($id, $nombre, $color)
    {
        $id = (int) $id;

        if ($this->getPorId($id) === null) {
            return ["ok" => false, "error" => "La categoría no existe.", "codigo" => "no_encontrado"];
        }

        $validacion = $this->validarDatos($nombre, $color);
        if (!$validacion['ok']) {
            return $validacion;
        }

        if ($this->existeNombre($validacion['nombre'], $id)) {
            return ["ok" => false, "error" => "Ya existe una categoría con ese nombre.", "codigo" => "duplicada"];
        }

        try {
            $this->database->execute(
                "UPDATE categorias
                 SET nombre = ?, color = ?, actualizado_en = NOW()
                 WHERE id = ?",
                [$validacion['nombre'], $validacion['color'], $id]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo actualizar la categoría.", "codigo" => "operacion"];
        }

        return ["ok" => true];
    }

    public function activar($id)
    {
        $categoria = $this->getPorId((int) $id);
        if ($categoria === null) {
            return ["ok" => false, "error" => "La categoría no existe.", "codigo" => "no_encontrado"];
        }

        if ((int) $categoria['activa'] === 1) {
            return ["ok" => true];
        }

        if ((int) $categoria['preguntas_activas'] < 1) {
            return [
                "ok" => false,
                "error" => "La categoría necesita al menos una pregunta activa para poder activarse.",
                "codigo" => "sin_preguntas_activas"
            ];
        }

        try {
            $this->database->execute(
                "UPDATE categorias SET activa = 1, actualizado_en = NOW() WHERE id = ?",
                [(int) $id]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo activar la categoría.", "codigo" => "operacion"];
        }

        return ["ok" => true];
    }

    public function desactivar($id)
    {
        $categoria = $this->getPorId((int) $id);
        if ($categoria === null) {
            return ["ok" => false, "error" => "La categoría no existe.", "codigo" => "no_encontrado"];
        }

        if ((int) $categoria['activa'] === 0) {
            return ["ok" => true];
        }

        if ($this->contarActivas() <= self::ACTIVAS_MINIMAS) {
            return [
                "ok" => false,
                "error" => "Debe haber al menos " . self::ACTIVAS_MINIMAS . " categorías activas.",
                "codigo" => "minimo_categorias"
            ];
        }

        try {
            $this->database->execute(
                "UPDATE categorias SET activa = 0, actualizado_en = NOW() WHERE id = ?",
                [(int) $id]
            );
        } catch (\PDOException $e) {
            return ["ok" => false, "error" => "No se pudo desactivar la categoría.", "codigo" => "operacion"];
        }

        return ["ok" => true];
    }

    /**
     * Se llama antes de desactivar/eliminar/mover una pregunta activa.
     * Si esa operación dejaría a la categoría sin preguntas activas y eso
     * rompería el mínimo de categorías activas, bloquea la operación.
     */
    public function validarQuitaDePregunta($categoriaId, $cantidad = 1)
    {
        $categoria = $this->getPorId((int) $categoriaId);
        if ($categoria === null || (int) $categoria['activa'] === 0) {
            return ["ok" => true];
        }

        if ((int) $categoria['preguntas_activas'] - (int) $cantidad > 0) {
            return ["ok" => true];
        }

        if ($this->contarActivas() <= self::ACTIVAS_MINIMAS) {
            return [
                "ok" => false,
                "error" => "No se puede hacer ese cambio: dejaría menos de " . self::ACTIVAS_MINIMAS . " categorías activas.",
                "codigo" => "minimo_categorias"
            ];
        }

        return ["ok" => true];
    }

    /**
     * Se llama después de desactivar/eliminar/mover una pregunta.
     * Desactiva la categoría si se quedó sin preguntas activas; si hacerlo
     * rompería el mínimo, devuelve error para que el llamador revierta.
     */
    public function sincronizarEstadoTrasCambio($categoriaId)
    {
        $categoria = $this->getPorId((int) $categoriaId);
        if ($categoria === null || (int) $categoria['activa'] === 0) {
            return ["ok" => true, "desactivada" => false];
        }

        if ((int) $categoria['preguntas_activas'] > 0) {
            return ["ok" => true, "desactivada" => false];
        }

        if ($this->contarActivas() <= self::ACTIVAS_MINIMAS) {
            return [
                "ok" => false,
                "desactivada" => false,
                "error" => "No se puede hacer ese cambio: dejaría menos de " . self::ACTIVAS_MINIMAS . " categorías activas.",
                "codigo" => "minimo_categorias"
            ];
        }

        $this->database->execute(
            "UPDATE categorias SET activa = 0, actualizado_en = NOW() WHERE id = ?",
            [(int) $categoriaId]
        );

        return ["ok" => true, "desactivada" => true];
    }

    private function existeNombre($nombre, $exceptoId = 0)
    {
        $fila = $this->database->queryOne(
            "SELECT id FROM categorias WHERE nombre = ? AND id <> ? LIMIT 1",
            [$nombre, (int) $exceptoId]
        );

        return $fila !== null;
    }

    private function validarDatos($nombre, $color)
    {
        $nombre = trim((string) $nombre);
        $color  = trim((string) $color);

        if ($nombre === '') {
            return ["ok" => false, "error" => "Falta ingresar el nombre de la categoría.", "codigo" => "nombre"];
        }

        if (mb_strlen($nombre) > 50) {
            return ["ok" => false, "error" => "El nombre de la categoría es demasiado largo.", "codigo" => "nombre"];
        }

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return ["ok" => false, "error" => "El color debe estar en formato hexadecimal (#RRGGBB).", "codigo" => "color"];
        }

        return ["ok" => true, "nombre" => $nombre, "color" => strtolower($color)];
    }
}
