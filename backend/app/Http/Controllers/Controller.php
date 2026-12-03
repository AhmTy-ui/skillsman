<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /** Page size from ?per_page, clamped to the configured maximum. */
    protected function perPage(Request $request, int $default = 20): int
    {
        $max = (int) config('skillsman.marketplace.max_page_size');

        return max(1, min((int) $request->integer('per_page', $default), $max));
    }
}
