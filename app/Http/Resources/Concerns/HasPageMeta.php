<?php

namespace App\Http\Resources\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Trims a paginated collection's extras down to the contract's PageMeta.
 */
trait HasPageMeta
{
    /**
     * Keep only what the contract's PageMeta has. Laravel would add `links` and
     * several more `meta` fields that the frontend was never told about.
     *
     * @param  array<string, mixed>  $paginated
     * @param  array{links: array<string, mixed>, meta: array<string, mixed>}  $default
     * @return array{meta: array<string, mixed>}
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return ['meta' => Arr::only($default['meta'], ['current_page', 'last_page', 'per_page', 'total'])];
    }
}
