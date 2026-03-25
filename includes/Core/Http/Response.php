<?php

declare(strict_types=1);

namespace Cosiana\Core\Http;

use Cosiana\Core\Exceptions\BusinessException;

class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        wp_send_json($data, $status);
    }

    public static function success(mixed $data = null, string $message = 'OK'): never
    {
        wp_send_json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], 200);
    }

    public static function error(
        string $message,
        int $status = 400,
        string $errorCode = 'ERROR',
        mixed $errors = null
    ): never {
        wp_send_json([
            'success'    => false,
            'error_code' => $errorCode,
            'message'    => $message,
            'errors'     => $errors,
        ], $status);
    }

    public static function fromException(BusinessException $e): never
    {
        self::error(
            $e->getMessage(),
            $e->getCode(),
            $e->getErrorCode()
        );
    }

    public static function redirect(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }
}
