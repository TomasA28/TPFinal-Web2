<?php

namespace app\model;

class GeocodingService
{
    /**
     * Resuelve pais y ciudad a partir de lat/lng usando la Google Geocoding API.
     * Devuelve ['pais' => ?string, 'ciudad' => ?string]. Nunca lanza excepcion.
     */
    public static function resolver($lat, $lng)
    {
        $pais = null;
        $ciudad = null;

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }

        $lat = (float) $lat;
        $lng = (float) $lng;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }
        // Coordenadas 0,0 (bots / sin seleccion) no se geocodifican
        if ($lat === 0.0 && $lng === 0.0) {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }

        $key = self::apiKey();
        if ($key === '') {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }

        $url = 'https://maps.googleapis.com/maps/api/geocode/json?latlng='
            . urlencode($lat . ',' . $lng)
            . '&key=' . urlencode($key)
            . '&language=es';

        $body = self::httpGet($url);
        if ($body === null) {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }

        $data = json_decode($body, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'OK' || empty($data['results'][0]['address_components'])) {
            return ['pais' => $pais, 'ciudad' => $ciudad];
        }

        foreach ($data['results'][0]['address_components'] as $comp) {
            $types = $comp['types'] ?? [];
            if (in_array('country', $types, true)) {
                $pais = $comp['long_name'] ?? $pais;
            }
            if ($ciudad === null && (in_array('locality', $types, true) || in_array('postal_town', $types, true))) {
                $ciudad = $comp['long_name'] ?? $ciudad;
            }
            if ($ciudad === null && in_array('administrative_area_level_2', $types, true)) {
                $ciudad = $comp['long_name'] ?? $ciudad;
            }
        }

        return [
            'pais'   => self::sanitizar($pais),
            'ciudad' => self::sanitizar($ciudad),
        ];
    }

    private static function apiKey()
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }
        $key = '';
        $configFile = __DIR__ . '/../../config/config.ini';
        if (is_file($configFile)) {
            $cfg = @parse_ini_file($configFile);
            if (is_array($cfg) && !empty($cfg['google_maps_api_key'])) {
                $key = trim((string) $cfg['google_maps_api_key']);
            }
        }
        if ($key === '') {
            // Fallback a la clave embebida en el cliente (solo para no romper entornos sin config)
            $key = 'AIzaSyBchKh_N1E7t_yCvK6Cu3pUogZS-EATvTs';
        }
        return $key;
    }

    private static function httpGet($url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            $out = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($out === false || $code < 200 || $code >= 300) {
                return null;
            }
            return (string) $out;
        }
        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create(['http' => ['timeout' => 5]]);
            $out = @file_get_contents($url, false, $ctx);
            return ($out === false) ? null : (string) $out;
        }
        return null;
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
        if (mb_strlen($valor) > 80) {
            $valor = mb_substr($valor, 0, 80);
        }
        return $valor;
    }
}
