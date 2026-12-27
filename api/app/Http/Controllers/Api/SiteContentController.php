<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SiteContent;
use Illuminate\Http\JsonResponse;

class SiteContentController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(SiteContent::payload());
    }
}
