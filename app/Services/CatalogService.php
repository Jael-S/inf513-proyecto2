<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class CatalogService
{
    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.catalog_api.url', 'https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo');
    }

    /**
     * Obtiene el catálogo completo. Si la conexión con la API de Grupo 06 es exitosa,
     * retorna las ofertas en vivo. Si falla, retorna explícitamente los 2 programas Mock
     * con bandera de advertencia para transparencia en la evaluación.
     */
    public function getCatalogCompleto(): array
    {
        $backoffError = Cache::get('catalogo_api_backoff');
        if (is_string($backoffError)) {
            return $this->getMockData($backoffError);
        }

        $lastError = null;

        try {
            $data = $this->fetchRawCatalog($lastError);

            if ($data && (!empty($data['programas']) || !empty($data['modulos_sueltos']))) {
                Cache::forget('catalogo_api_backoff');
                return $this->procesarDatosEnVivo($data);
            }
        } catch (\Throwable $e) {
            $lastError = $e->getMessage();
            Log::warning("[CATALOGO] Excepción al consultar API externa del Proyecto 2 ({$this->baseUrl}): {$lastError}");
        }

        Cache::put('catalogo_api_backoff', $lastError ?: 'API externa no disponible', now()->addSeconds(30));

        // Si la conexión falló, retornar explícitamente los 2 Mocks de contingencia
        return $this->getMockData($lastError);
    }

    /**
     * Consulta la API del Proyecto 2 probando estrategias de red (directo y loopback local).
     * No utiliza proxies externos ni Render.
     */
    protected function fetchRawCatalog(?string &$lastError = null): ?array
    {
        $candidates = [];

        if (str_contains($this->baseUrl, 'tecnoweb.org.bo')) {
            // 1. Intento con CURLOPT_RESOLVE hacia 127.0.0.1 (evita bloqueo de NAT loopback)
            $candidates[] = [
                'url' => $this->baseUrl,
                'options' => [
                    'verify' => false,
                    'curl' => [
                        CURLOPT_RESOLVE => ['www.tecnoweb.org.bo:443:127.0.0.1', 'www.tecnoweb.org.bo:80:127.0.0.1'],
                    ],
                ],
            ];

            // 2. Loopback HTTP directo
            $path = parse_url($this->baseUrl, PHP_URL_PATH);
            $candidates[] = [
                'url' => 'http://127.0.0.1' . $path,
                'options' => [
                    'headers' => ['Host' => 'www.tecnoweb.org.bo'],
                ],
            ];

            // 3. Intento directo por dominio público
            $candidates[] = [
                'url' => $this->baseUrl,
                'options' => ['verify' => false],
            ];
        } else {
            $candidates[] = [
                'url' => $this->baseUrl,
                'options' => ['verify' => false],
            ];
        }

        $token = config('services.catalog_api.token');

        foreach ($candidates as $cand) {
            try {
                $http = Http::timeout(4)->withOptions($cand['options'] ?? []);
                if (!empty($token)) {
                    $http = $http->withHeaders([
                        'Authorization' => 'Bearer ' . $token,
                    ]);
                }
                $res = $http->get($cand['url']);
                if ($res->successful() && is_array($res->json())) {
                    $json = $res->json();
                    if (!empty($json['programas']) || !empty($json['modulos_sueltos'])) {
                        return $json;
                    }
                } else {
                    $lastError = "HTTP {$res->status()}: " . substr($res->body(), 0, 150);
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return null;
    }

    /**
     * Procesa los datos reales provenientes de la API en vivo de Grupo 06
     */
    protected function procesarDatosEnVivo(array $data): array
    {
        $estadosPermitidosCohorte = ['en_convocatoria', 'en_curso'];
        $estadosPermitidosGrupo = ['en_convocatoria', 'habilitado', 'en_curso'];

        $programas = collect($data['programas'] ?? [])->map(function ($programa) use ($estadosPermitidosCohorte) {
            $precioContado = (float) ($programa['precio_contado'] ?? 0);
            $cohortesValidas = collect($programa['cohortes'] ?? [])->filter(function ($cohorte) use ($estadosPermitidosCohorte) {
                $estado = strtolower(trim($cohorte['estado'] ?? ''));
                $admite = (bool) ($cohorte['admite_inscripciones'] ?? false);
                return in_array($estado, $estadosPermitidosCohorte) && $admite;
            });

            $programa['versiones'] = $cohortesValidas->map(function ($cohorte) use ($precioContado) {
                return [
                    'id' => $cohorte['id'],
                    'nombre' => $cohorte['nombre'],
                    'estado' => $cohorte['estado'] ?? 'en_convocatoria',
                    'fecha_inicio' => $cohorte['fecha_inicio'] ?? null,
                    'fecha_fin' => $cohorte['fecha_fin'] ?? null,
                    'admite_inscripciones' => true,
                    'precio' => $precioContado,
                ];
            })->values()->toArray();

            $programa['es_mock'] = false;
            return $programa;
        })->filter(function ($p) {
            return !empty($p['versiones']);
        })->values()->toArray();

        $modulosSueltos = collect($data['modulos_sueltos'] ?? [])->map(function ($modulo) use ($estadosPermitidosGrupo) {
            $gruposValidos = collect($modulo['grupos'] ?? [])->filter(function ($grupo) use ($estadosPermitidosGrupo) {
                $estado = strtolower(trim($grupo['estado'] ?? ''));
                $admite = (bool) ($grupo['admite_inscripciones'] ?? false);
                return in_array($estado, $estadosPermitidosGrupo) && $admite;
            })->values()->toArray();

            $modulo['grupos'] = $gruposValidos;
            $modulo['es_mock'] = false;
            return $modulo;
        })->filter(function ($m) {
            return !empty($m['grupos']);
        })->values()->toArray();

        return [
            'origen' => 'API_EN_VIVO',
            'conexion_exitosa' => true,
            'url_api' => $this->baseUrl,
            'error_conexion' => null,
            'mensaje' => 'Conexión activa y datos en vivo desde la API de Grupo 06',
            'programas' => $programas,
            'modulos_sueltos' => $modulosSueltos,
        ];
    }

    /**
     * Retorna los 2 programas Mock de contingencia aprobados cuando la API no responde
     */
    public function getMockData(?string $error = null): array
    {
        return [
            'origen' => 'MOCK_LOCAL',
            'conexion_exitosa' => false,
            'url_api' => $this->baseUrl,
            'error_conexion' => $error ?: 'Fallo de conexión de red hacia el servidor de Tecnoweb',
            'mensaje' => 'API externa no disponible. Mostrando los 2 Mocks locales de contingencia.',
            'programas' => [
                [
                    'id' => 1,
                    'codigo' => 'IAA-2026',
                    'nombre' => 'Inteligencia Artificial Aplicada',
                    'descripcion' => 'Programa para aplicar inteligencia artificial en el trabajo: fundamentos, Python, Machine Learning e IA generativa.',
                    'precio_contado' => 2600.00,
                    'cantidad_modulos' => 4,
                    'es_mock' => true,
                    'versiones' => [
                        [
                            'id' => 1,
                            'nombre' => 'IAA - Version 1, Noviembre 2026',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2026-11-09',
                            'fecha_fin' => '2027-02-28',
                            'admite_inscripciones' => true,
                            'precio' => 2600.00,
                        ],
                    ],
                ],
                [
                    'id' => 2,
                    'codigo' => 'MKD-2026',
                    'nombre' => 'Marketing Digital Profesional',
                    'descripcion' => 'Programa integral para planificar, ejecutar y medir estrategias de marketing digital y redes sociales.',
                    'precio_contado' => 1500.00,
                    'cantidad_modulos' => 3,
                    'es_mock' => true,
                    'versiones' => [
                        [
                            'id' => 2,
                            'nombre' => 'MKD - Version 1, Diciembre 2026',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2026-12-07',
                            'fecha_fin' => '2027-02-28',
                            'admite_inscripciones' => true,
                            'precio' => 1500.00,
                        ],
                    ],
                ],
            ],
            'modulos_sueltos' => [
                [
                    'id' => 1,
                    'codigo' => 'IAA-01',
                    'nombre' => 'Fundamentos de Inteligencia Artificial',
                    'descripcion' => 'Fundamentos teóricos y prácticos de inteligencia artificial y modelos de aprendizaje.',
                    'horas' => 20,
                    'precio' => 650.00,
                    'es_mock' => true,
                    'grupos' => [
                        [
                            'id' => 1,
                            'nombre' => 'Fundamentos de IA - Versión 1',
                            'modulo_codigo' => 'IAA-01',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2026-11-09',
                            'fecha_fin' => '2026-12-06',
                            'admite_inscripciones' => true,
                            'precio' => 650.00,
                        ],
                    ],
                ],
                [
                    'id' => 2,
                    'codigo' => 'IAA-02',
                    'nombre' => 'Python para IA',
                    'descripcion' => 'Programación en Python orientada a ciencia de datos y manipulación matricial.',
                    'horas' => 24,
                    'precio' => 700.00,
                    'es_mock' => true,
                    'grupos' => [
                        [
                            'id' => 2,
                            'nombre' => 'Python para IA - Versión 1',
                            'modulo_codigo' => 'IAA-02',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2026-12-07',
                            'fecha_fin' => '2027-01-03',
                            'admite_inscripciones' => true,
                            'precio' => 700.00,
                        ],
                    ],
                ],
                [
                    'id' => 3,
                    'codigo' => 'IAA-03',
                    'nombre' => 'Machine Learning',
                    'descripcion' => 'Modelos supervisados y no supervisados con scikit-learn y métricas de evaluación.',
                    'horas' => 32,
                    'precio' => 850.00,
                    'es_mock' => true,
                    'grupos' => [
                        [
                            'id' => 3,
                            'nombre' => 'Machine Learning - Versión 1',
                            'modulo_codigo' => 'IAA-03',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2027-01-04',
                            'fecha_fin' => '2027-01-31',
                            'admite_inscripciones' => true,
                            'precio' => 850.00,
                        ],
                    ],
                ],
                [
                    'id' => 4,
                    'codigo' => 'IAA-04',
                    'nombre' => 'IA Generativa y Prompting',
                    'descripcion' => 'Modelos LLM, ingeniería de prompts e integración en procesos empresariales.',
                    'horas' => 24,
                    'precio' => 750.00,
                    'es_mock' => true,
                    'grupos' => [
                        [
                            'id' => 4,
                            'nombre' => 'IA Generativa - Versión 1',
                            'modulo_codigo' => 'IAA-04',
                            'estado' => 'en_convocatoria',
                            'fecha_inicio' => '2027-02-01',
                            'fecha_fin' => '2027-02-28',
                            'admite_inscripciones' => true,
                            'precio' => 750.00,
                        ],
                    ],
                ],
            ],
        ];
    }
}
