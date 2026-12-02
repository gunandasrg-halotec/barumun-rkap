<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;

// SRS-02
final class ApiResponse
{
    public static function success(mixed $data, ?string $message = null, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
    }

    public static function error(string $code, string $message, int $status, array $details = [], array $headers = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $code, 'message' => $message, 'details' => $details],
        ], $status, $headers);
    }
}
