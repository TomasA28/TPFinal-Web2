<?php

namespace app\model;

class PerfilModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function getUsuario($idUsuario)
    {
        $sql = "SELECT
                    id,
                    nombre,
                    apellido,
                    fechaNacimiento,
                    sexo,
                    lat,
                    lng,
                    pais,
                    ciudad,
                    mail,
                    usuario,
                    fotoDePerfil,
                    rol
                FROM usuarios
                WHERE id = :id";

        return $this->database->queryOne($sql, [
            "id" => $idUsuario
        ]);
    }

    public function getPuntajeTotal($idUsuario)
    {
        $sql = "SELECT COALESCE(SUM(puntaje), 0) 
                AS puntajeTotal 
                FROM partida_jugador 
                WHERE usuario_id = :id";

        return $this->database->queryOne($sql, [
            "id" => $idUsuario
        ]);
    }

    public function getHistorialPartidas($idUsuario)
    {
        $idUsuario = (int) $idUsuario;

        $sql = "SELECT p.id AS partida_id,
                       p.fecha,
                       p.tipo,
                       p.estado,
                       p.ganador_id,
                       pj.puntaje AS puntaje,
                       (SELECT pj2.puntaje
                          FROM partida_jugador pj2
                         WHERE pj2.partida_id = p.id
                           AND pj2.usuario_id <> :id1
                         LIMIT 1) AS puntaje_rival,
                       (SELECT u.usuario
                          FROM partida_jugador pj3
                          JOIN usuarios u ON u.id = pj3.usuario_id
                         WHERE pj3.partida_id = p.id
                           AND pj3.usuario_id <> :id2
                         LIMIT 1) AS rival
                  FROM partida_jugador pj
                  JOIN partida p ON p.id = pj.partida_id
                 WHERE pj.usuario_id = :id3
                 ORDER BY p.fecha DESC, p.id DESC";

        $filas = $this->database->queryAll($sql, [
            "id1" => $idUsuario,
            "id2" => $idUsuario,
            "id3" => $idUsuario,
        ]);

        $historial = [];
        foreach ($filas as $fila) {
            $ganadorId = $fila["ganador_id"];
            $esVictoria = ($ganadorId !== null && (int) $ganadorId === $idUsuario);
            $esPartidaBot = ($fila["tipo"] === "vs_bot");
            $esEmpate = $esPartidaBot && ($fila["estado"] === "finalizada" && $ganadorId === null);
            $esDerrota = ($fila["estado"] === "finalizada" && $ganadorId !== null && (int) $ganadorId !== $idUsuario);
            $enCurso = ($fila["estado"] !== "finalizada");

            if ($enCurso) {
                $resultado = "En curso";
            } elseif (!$esPartidaBot) {
                $resultado = "Finalizada";
            } elseif ($esEmpate) {
                $resultado = "Empate";
            } elseif ($esVictoria) {
                $resultado = "Victoria";
            } else {
                $resultado = "Derrota";
            }

            $historial[] = [
                "partida_id"     => (int) $fila["partida_id"],
                "fecha"          => $fila["fecha"],
                "fechaCorta"     => date("d/m/Y", strtotime($fila["fecha"])),
                "hora"           => date("H:i", strtotime($fila["fecha"])),
                "tipo"           => $fila["tipo"],
                "estado"         => $fila["estado"],
                "puntaje"        => (int) $fila["puntaje"],
                "puntaje_rival"  => (int) ($fila["puntaje_rival"] ?? 0),
                "rival"          => $fila["rival"],
                "resultado"      => $resultado,
                "gano"           => $esVictoria,
                "empate"         => $esEmpate,
                "perdio"         => $esDerrota,
                "en_curso"       => $enCurso,
            ];
        }

        return $historial;
    }

    public function getPartidas($idUsuario)
    {
        return $this->getHistorialPartidas($idUsuario);
    }

    public function getHistorial($idUsuario)
    {
        return $this->getHistorialPartidas($idUsuario);
    }

    public function getTrampitas($idUsuario)
    {
        $trampitas = new \app\model\TrampitasModel($this->database);
        return $trampitas->getSaldo($idUsuario);
    }

    public function getEstadisticas($idUsuario)
    {
        $idUsuario = (int) $idUsuario;

        $respuestas = $this->database->queryOne(
            "SELECT COUNT(*) AS total, COALESCE(AVG(es_correcta) * 100, 0) AS tasa
             FROM respuestas WHERE usuario_id = ?",
            [$idUsuario]
        );

        $partidas = (int) $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM partida_jugador WHERE usuario_id = ?",
            [$idUsuario]
        )['total'];

        // Solo las partidas contra el bot tienen resultado (victoria/derrota/empate).
        // Las partidas del modo normal no se cuentan como empate.
        $victorias = (int) $this->database->queryOne(
            "SELECT COUNT(*) AS total
               FROM partida p
               JOIN partida_jugador pj ON pj.partida_id = p.id
              WHERE p.tipo = 'vs_bot'
                AND p.ganador_id = ?
                AND pj.usuario_id = ?",
            [$idUsuario, $idUsuario]
        )['total'];

        $empates = (int) $this->database->queryOne(
            "SELECT COUNT(*) AS total
               FROM partida p
               JOIN partida_jugador pj ON pj.partida_id = p.id
              WHERE p.tipo = 'vs_bot'
                AND p.estado = 'finalizada'
                AND p.ganador_id IS NULL
                AND pj.usuario_id = ?",
            [$idUsuario]
        )['total'];

        $derrotas = (int) $this->database->queryOne(
            "SELECT COUNT(*) AS total
               FROM partida p
               JOIN partida_jugador pj ON pj.partida_id = p.id
              WHERE p.tipo = 'vs_bot'
                AND p.estado = 'finalizada'
                AND p.ganador_id IS NOT NULL
                AND p.ganador_id <> ?
                AND pj.usuario_id = ?",
            [$idUsuario, $idUsuario]
        )['total'];

        return [
            "respuestas"  => (int) ($respuestas['total'] ?? 0),
            "tasaAcierto" => round((float) ($respuestas['tasa'] ?? 0), 1),
            "partidas"    => $partidas,
            "victorias"   => $victorias,
            "empates"     => $empates,
            "derrotas"    => $derrotas,
        ];
    }

}