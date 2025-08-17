<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ApiResponseFormatter
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $data = $response->getData();

            if (is_object($data)) {
                if (!property_exists($data, 'status')) {
                    $data->status = $response->status();
                }
                if (!property_exists($data, 'success')) {
                    $data->success = $response->status() >= 200 && $response->status() < 300;
                }
            }

            $response->setData($data);
        }

        return $response;
    }
}
