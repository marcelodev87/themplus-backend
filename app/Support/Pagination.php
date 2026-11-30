<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Paginação opt-in: sem `per_page` na requisição a resposta continua exatamente
 * como era (lista completa); com `per_page` a lista vem paginada, acompanhada de `meta`.
 */
class Pagination
{
    public const MAX_PER_PAGE = 200;

    /**
     * Itens por página pedidos em `?per_page=`, ou null quando não foi pedido
     * (ou o valor é inválido). Limitado a MAX_PER_PAGE.
     */
    public static function perPage(Request $request): ?int
    {
        $perPage = $request->query('per_page');

        if (! is_numeric($perPage) || (int) $perPage < 1) {
            return null;
        }

        return min((int) $perPage, self::MAX_PER_PAGE);
    }

    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
