<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = trim((string) $request->header('X-Correlation-ID', ''));

        if ($correlationId === '' || mb_strlen($correlationId) > 100) {
            $correlationId = (string) Str::uuid();
        }

        $request->attributes->set('correlation_id', $correlationId);
        $request->headers->set('X-Correlation-ID', $correlationId);

        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Correlation-ID', $correlationId);

        $durationMs = round((microtime(true) - $start) * 1000, 2);
        $path = $request->path();
        $isObservabilityEndpoint = in_array($path, ['api/health', 'api/ready'], true);

        if ($isObservabilityEndpoint) {
            $status = $response->getStatusCode();
            $result = 'ok';

            if ($path === 'api/ready') {
                $result = $status === 200 ? 'ready' : 'not_ready';
            }

            $context = [
                'correlation_id' => $correlationId,
                'timestamp' => now()->toIso8601String(),
                'route' => '/' . ltrim($path, '/'),
                'method' => $request->method(),
                'status_code' => $status,
                'instance_id' => config('observability.instance_id', 'local'),
                'response_time_ms' => $durationMs,
                'result' => $result,
            ];

            if ($path === 'api/ready' && $status !== 200) {
                // No exponer credenciales ni detalles internos de la base de datos.
                Log::warning('readiness_check_failed', $context);
            } else {
                Log::info('observability_request', $context);
            }
        }

        return $response;
    }
}
