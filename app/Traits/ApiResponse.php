<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

trait ApiResponse
{
    protected function respond($data = null, string $message = null, int $statusCode = 200): JsonResponse
    {
        $response = [
            'success' => $statusCode >= 200 && $statusCode < 300,
            'message' => $message,
            'data' => $data
        ];

        return response()->json($response, $statusCode);
    }

    protected function respondCollection(Collection $collection, string $resourceType = 'items'): JsonResponse
    {
        return $this->respond([
            'type' => $resourceType,
            'count' => $collection->count(),
            $resourceType => $collection
        ]);
    }

    protected function respondPaginated(LengthAwarePaginator $paginator, string $resourceType = 'items'): JsonResponse
    {
        return $this->respond([
            'type' => $resourceType,
            $resourceType => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage()
            ]
        ]);
    }

    protected function respondError(string $message, int $statusCode = 400): JsonResponse
    {
        return $this->respond(null, $message, $statusCode);
    }

    protected function respondCreated($data = null, string $message = 'Resource created successfully'): JsonResponse
    {
        return $this->respond($data, $message, 201);
    }

    protected function respondNoContent(string $message = 'Resource deleted successfully'): JsonResponse
    {
        return $this->respond(null, $message, 204);
    }
}
