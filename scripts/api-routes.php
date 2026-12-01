<?php
// Prints the API routes as JSON with the handler's doc summary. Used by generate-api-reference.py.
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$out = [];
foreach (app('router')->getRoutes() as $route) {
    $uri = $route->uri();
    if (! str_starts_with($uri, 'api/') && ! str_starts_with($uri, 'health')) {
        continue;
    }
    $action = $route->getActionName();
    $summary = null;
    $module = 'Platform';
    if (str_contains($action, '@')) {
        [$class, $method] = explode('@', $action);
        if (preg_match('/Modules\\\\([A-Za-z]+)\\\\/', $class, $m)) {
            $module = $m[1];
        }
        try {
            $doc = (new ReflectionMethod($class, $method))->getDocComment() ?: '';
            foreach (preg_split('/\R/', $doc) as $line) {
                $line = trim(preg_replace('#^/?\*+/?#', '', trim($line)));
                if ($line !== '' && $line[0] !== '@') { $summary = $line; break; }
            }
        } catch (Throwable) {
        }
    } elseif ($action === 'Closure') {
        $module = 'Workspace';
    }
    $mw = $route->gatherMiddleware();
    $access = in_array('auth:sanctum', $mw, true) ? (collect($mw)->contains(fn ($m) => str_contains($m, 'EnsurePlatformAdmin')) ? 'platform' : 'workspace') : (collect($mw)->contains(fn ($m) => $m === 'signed') ? 'signed-url' : 'public');
    foreach (array_diff($route->methods(), ['HEAD']) as $method) {
        $out[] = ['method' => $method, 'uri' => '/'.$uri, 'action' => class_basename(explode('@', $action)[0]).(str_contains($action, '@') ? '@'.explode('@', $action)[1] : ''), 'module' => $module, 'summary' => $summary, 'access' => $access, 'defaults' => $route->defaults];
    }
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
