<?php

namespace app\model;

class GeocodingService
{
    /**
     * Resuelve país y ciudad a partir de lat/lng sin usar Google (no requiere
     * API key ni billing). Usa Nominatim / OpenStreetMap y, si falla,
     * BigDataCloud como respaldo. Nunca lanza excepciones.
     *
     * Devuelve ['pais' => ?string, 'ciudad' => ?string].
     */
    public static function resolver($lat, $lng)
    {
        $vacio = ['pais' => null, 'ciudad' => null];

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $vacio;
        }

        $lat = (float) $lat;
        $lng = (float) $lng;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return $vacio;
        }
        // Coordenadas 0,0 (bots / sin selección) no se geocodifican.
        if ($lat === 0.0 && $lng === 0.0) {
            return $vacio;
        }

        $cacheKey = number_format($lat, 4, '.', '') . ',' . number_format($lng, 4, '.', '');
        $cacheado = self::leerCache($cacheKey);
        if ($cacheado !== null) {
            return $cacheado;
        }

        // 1) Nominatim (OpenStreetMap). Respetar su política: máx. 1 req/s,
        //    User-Agent identificable y atribución "© OpenStreetMap contributors".
        $url = 'https://nominatim.openstreetmap.org/reverse?'
            . http_build_query([
                'format' => 'jsonv2',
                'lat' => $lat,
                'lon' => $lng,
                'zoom' => 18,
                'addressdetails' => 1,
                'accept-language' => 'es',
            ]);

        $body = self::httpGet($url, [
            'User-Agent: TriviaNight/1.0 (registro de usuarios; no-reply@trivianight.com)',
            'Accept-Language: es',
        ]);

        $geo = self::parsearNominatim($body);

        // 2) Respaldo sin clave: BigDataCloud.
        if ($geo['pais'] === null && $geo['ciudad'] === null) {
            $urlRespaldo = 'https://api.bigdatacloud.net/data/reverse-geocode-client?'
                . http_build_query([
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'localityLanguage' => 'es',
                ]);

            $bodyRespaldo = self::httpGet($urlRespaldo, ['Accept-Language: es']);
            $geo = self::parsearBigDataCloud($bodyRespaldo);
        }

        $geo = [
            'pais' => self::sanitizar($geo['pais']),
            'ciudad' => self::sanitizar($geo['ciudad']),
        ];

        self::guardarCache($cacheKey, $geo);

        return $geo;
    }

    private static function parsearNominatim($body)
    {
        $vacio = ['pais' => null, 'ciudad' => null];
        if ($body === null) {
            return $vacio;
        }

        $data = json_decode($body, true);
        if (!is_array($data) || empty($data['address']) || !is_array($data['address'])) {
            return $vacio;
        }

        $direccion = $data['address'];

        return [
            'pais' => self::valor($direccion, ['country']),
            'ciudad' => self::valor($direccion, ['city', 'town', 'village', 'state_district', 'county']),
        ];
    }

    private static function parsearBigDataCloud($body)
    {
        $vacio = ['pais' => null, 'ciudad' => null];
        if ($body === null) {
            return $vacio;
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            return $vacio;
        }

        return [
            'pais' => self::valor($data, ['countryName', 'country']),
            'ciudad' => self::valor($data, ['locality', 'city', 'principalSubdivision']),
        ];
    }

    /**
     * Devuelve el primer valor no vacío de $datos entre las claves dadas.
     */
    private static function valor(array $datos, array $claves)
    {
        foreach ($claves as $clave) {
            if (!empty($datos[$clave]) && is_string($datos[$clave])) {
                return $datos[$clave];
            }
        }

        return null;
    }

    private static function httpGet($url, array $headers = [])
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
            if ($headers !== []) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }

            $out = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($out === false || $code < 200 || $code >= 300) {
                return null;
            }

            return (string) $out;
        }

        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 6,
                    'header' => implode("\r\n", $headers),
                ],
            ]);
            $out = @file_get_contents($url, false, $ctx);

            return ($out === false) ? null : (string) $out;
        }

        return null;
    }

    /**
     * Caché local simple para no repetir consultas por la misma coordenada
     * (Nominatim pide máximo 1 request por segundo). Si no se puede escribir,
     * simplemente se omite la caché.
     */
    private static function rutaCache($cacheKey)
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'trivianight_geo_' . md5($cacheKey) . '.json';
    }

    private static function leerCache($cacheKey)
    {
        $archivo = self::rutaCache($cacheKey);
        if (!is_file($archivo) || !is_readable($archivo)) {
            return null;
        }

        $crudo = @file_get_contents($archivo);
        if ($crudo === false) {
            return null;
        }

        $data = json_decode($crudo, true);
        if (!is_array($data) || !isset($data['expira'], $data['pais'], $data['ciudad'])) {
            return null;
        }
        if ((int) $data['expira'] < time()) {
            @unlink($archivo);
            return null;
        }

        return [
            'pais' => self::sanitizar($data['pais']),
            'ciudad' => self::sanitizar($data['ciudad']),
        ];
    }

    private static function guardarCache($cacheKey, array $geo)
    {
        $archivo = self::rutaCache($cacheKey);
        $data = [
            'expira' => time() + 30 * 24 * 3600,
            'pais' => $geo['pais'],
            'ciudad' => $geo['ciudad'],
        ];

        @file_put_contents($archivo, json_encode($data), LOCK_EX);
    }

    private static function sanitizar($valor)
    {
        if ($valor === null) {
            return null;
        }

        $valor = trim(htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8'));
        if ($valor === '') {
            return null;
        }
        if (function_exists('mb_strlen')) {
            if (mb_strlen($valor) > 80) {
                $valor = mb_substr($valor, 0, 80);
            }
        } elseif (strlen($valor) > 80) {
            $valor = substr($valor, 0, 80);
        }

        return $valor;
    }
}
