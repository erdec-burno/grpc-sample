<?php

namespace App\Http\Middleware;

use App\Support\Logging\PayloadRedactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenTelemetry\API\Trace\Span as ApiSpan;

class LogRequestPayload
{
    public function handle(Request $request, Closure $next)
    {
        if ($this->shouldLogPayload($request)) {
            $payload = $request->all();
            $summary = PayloadRedactor::summary($payload);
            $redactedPayload = PayloadRedactor::redact($payload);
            $span = ApiSpan::getCurrent();

            foreach ($summary as $attribute => $value) {
                $span->setAttribute($attribute, $value);
            }

            if (isset($redactedPayload['email']) && is_string($redactedPayload['email'])) {
                $span->setAttribute('payload.email.masked', $redactedPayload['email']);
            }

            Log::info('http.request.payload', [
                'trace_id' => app()->bound('trace_id') ? app('trace_id') : null,
                'span_id' => app()->bound('span_id') ? app('span_id') : null,
                'traceparent' => app()->bound('traceparent') ? app('traceparent') : null,
                'correlation_id' => app()->bound('correlation_id') ? app('correlation_id') : null,
                'http.method' => $request->method(),
                'url.path' => '/'.ltrim($request->path(), '/'),
                ...$summary,
                'payload.redacted' => $redactedPayload,
            ]);
        }

        return $next($request);
    }

    private function shouldLogPayload(Request $request): bool
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            return false;
        }

        return $request->all() !== [];
    }
}
