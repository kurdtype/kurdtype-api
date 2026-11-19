<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\VisitorCounter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VisitController extends Controller
{
    /**
     * Count a visit to the site.
     */
    public function __invoke(Request $request, VisitorCounter $counter): Response
    {
        $counter->record((string) $request->ip(), (string) $request->userAgent());

        return response()->noContent();
    }
}
