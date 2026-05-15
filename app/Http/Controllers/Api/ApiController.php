<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class ApiController extends Controller
{
    /**
     * Kirim response sukses
     */
    protected function success(
        mixed $data = null,
        string $message = 'Berhasil',
        int $code = 200
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $code);
    }

    /**
     * Kirim response error
     */
    protected function error(
        string $message = 'Terjadi kesalahan.',
        int $code = 400,
        mixed $errors = null
    ): JsonResponse {
        $response = [
            'success' => false,
            'message' => $message,
        ];
        if ($errors) {
            $response['errors'] = $errors;
        }
        return response()->json($response, $code);
    }

    /**
     * Kirim response validasi gagal
     */
    protected function validationError(mixed $errors): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Validasi gagal. Periksa kembali input Anda.',
            'errors'  => $errors,
        ], 422);
    }

    /**
     * Kirim response tidak ditemukan
     */
    protected function notFound(string $message = 'Data tidak ditemukan.'): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 404);
    }

    /**
     * Kirim response tidak diizinkan
     */
    protected function forbidden(string $message = 'Anda tidak memiliki akses.'): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 403);
    }
}
