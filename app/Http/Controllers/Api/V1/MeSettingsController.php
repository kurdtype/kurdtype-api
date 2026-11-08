<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Http\Resources\SettingsResource;

class MeSettingsController extends Controller
{
    /**
     * Save the whole settings object.
     */
    public function __invoke(UpdateSettingsRequest $request): SettingsResource
    {
        $request->user()->update(['settings' => $request->validated()]);

        return SettingsResource::make($request->user()->settings);
    }
}
