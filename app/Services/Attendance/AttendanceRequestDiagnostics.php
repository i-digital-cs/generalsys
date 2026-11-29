<?php

namespace App\Services\Attendance;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Minimal structured logging for attendance HTTP failures (no secrets / GPS / files).
 */
class AttendanceRequestDiagnostics
{
    /**
     * @param  array<string, scalar|null>  $extra
     */
    public function logFailure(Request $request, string $category, int $status, array $extra = []): void
    {
        Log::warning('attendance.request_failure', array_merge([
            'ts' => now()->toIso8601String(),
            'method' => $request->getMethod(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status' => $status,
            'user_id' => $request->user()?->id,
            'category' => $category,
            'correlation_id' => $request->headers->get('X-Request-Id')
                ?? $request->headers->get('X-Correlation-Id'),
        ], $extra));
    }

    public function isClockMutationPath(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return in_array($path, ['clock/in', 'clock/out', 'clock/field-photos'], true);
    }
}
