<?php

namespace DieEwigen\Core;

/**
 * Router – Simples URL-Routing
 *
 * Routen werden als Muster registriert. Benannte Parameter via {name}.
 *
 * Beispiel:
 *   $router->get('/portal/server/{slug}', [PortalController::class, 'server']);
 *   $router->post('/auth/login', [AuthController::class, 'login']);
 */
class Router
{
    private array $routes = [];

    // -------------------------------------------------------------------------
    // Route registrieren
    // -------------------------------------------------------------------------

    public function get(string $pattern, array|callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, array|callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function any(string $pattern, array|callable $handler): void
    {
        $this->add('GET|POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, array|callable $handler): void
    {
        $this->routes[] = [
            'method'  => $method,
            'pattern' => $pattern,
            'handler' => $handler,
            'regex'   => $this->patternToRegex($pattern),
        ];
    }

    // -------------------------------------------------------------------------
    // Dispatch
    // -------------------------------------------------------------------------

    public function dispatch(): void
    {
        $method   = $_SERVER['REQUEST_METHOD'];
        $rawPath  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

        // Unterordner-Betrieb: base_path aus Config entfernen
        $cfg      = require ROOT . '/config/portal.php';
        $basePath = rtrim($cfg['app']['base_path'] ?? '', '/');
        if ($basePath !== '' && str_starts_with($rawPath, $basePath)) {
            $rawPath = substr($rawPath, strlen($basePath));
        }

        $path = '/' . trim($rawPath, '/');

        foreach ($this->routes as $route) {
            // HTTP-Methode prüfen
            if (!in_array($method, explode('|', $route['method']))) {
                continue;
            }

            // URL-Muster prüfen
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            // Benannte Parameter extrahieren
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            // Handler aufrufen
            $this->call($route['handler'], $params);
            return;
        }

        // 404
        http_response_code(404);
        if (file_exists(ROOT . '/src/Views/404.php')) {
            require ROOT . '/src/Views/404.php';
        } else {
            echo '<h1>404 – Seite nicht gefunden</h1>';
        }
    }

    // -------------------------------------------------------------------------
    // Handler aufrufen
    // -------------------------------------------------------------------------

    private function call(array|callable $handler, array $params): void
    {
        if (is_callable($handler)) {
            $handler($params);
            return;
        }

        [$class, $method] = $handler;
        $controller = new $class();
        $controller->$method($params);
    }

    // -------------------------------------------------------------------------
    // Pattern → Regex
    // -------------------------------------------------------------------------

    private function patternToRegex(string $pattern): string
    {
        $pattern = rtrim($pattern, '/');
        $pattern = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $pattern);
        return '#^' . $pattern . '/?$#';
    }
}
