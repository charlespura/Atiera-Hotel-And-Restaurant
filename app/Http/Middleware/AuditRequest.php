<?php

namespace App\Http\Middleware;

use App\Support\Audit\AuditTrail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Adds a sanitized audit entry for changing requests that did not log a named business action. */
final class AuditRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $uploads = $request->allFiles();
        if ($uploads !== []) {
            try {
                // Upload handlers may move the temporary files before the response is sent.
                $request->attributes->set('atiera.audit.files', $this->fileSummary($uploads));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || $request->attributes->get('atiera.audit.named')
            || $request->is('_migration/*', 'up')) {
            return;
        }

        try {
            $path = trim($request->path(), '/');
            $segments = array_values(array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== ''));
            $module = $segments[0] ?? 'system';
            $endpoint = (string) (end($segments) ?: 'request');
            $endpoint = preg_replace('/^[0-9a-f-]{8,}$/i', '{id}', $endpoint) ?: 'request';
            $verb = match (strtoupper($request->method())) {
                'POST' => 'submit',
                'PUT', 'PATCH' => 'update',
                'DELETE' => 'delete',
                default => 'change',
            };
            $routeName = $request->route()?->getName();
            $actionName = is_string($routeName) && $routeName !== ''
                ? preg_replace('/[^A-Za-z0-9_.-]/', '_', $routeName)
                : implode('.', array_slice($segments, 1));
            $actionName = trim((string) $actionName, '.') ?: $endpoint;

            $details = [
                'route' => $routeName,
                'input' => $request->except(array_keys($request->allFiles())),
                'files' => $request->attributes->get('atiera.audit.files', []),
                'response_status' => $response->getStatusCode(),
            ];

            app(AuditTrail::class)->log($module . '.' . $actionName . '.' . $verb, $details, [
                'module' => $module,
                'status' => $response->isSuccessful() || $response->isRedirection() ? 'success' : 'failed',
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param array<string, mixed> $files @return array<string, mixed>
     * @return array<string, array<mixed>>
     */
    private function fileSummary(array $files): array
    {
        $summary = [];
        foreach ($files as $field => $file) {
            if (is_array($file)) {
                $summary[$field] = $this->fileSummary($file);
                continue;
            }
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                $summary[$field] = ['upload' => 'failed'];
                continue;
            }
            $summary[$field] = [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime' => $file->getMimeType(),
            ];
        }

        return $summary;
    }
}
