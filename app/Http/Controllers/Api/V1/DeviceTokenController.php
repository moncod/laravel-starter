<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteDeviceTokenRequest;
use App\Http\Requests\DeviceTokenRequest;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;

class DeviceTokenController extends Controller
{
    public function store(DeviceTokenRequest $request): JsonResponse
    {
        DeviceToken::query()->updateOrCreate(
            ['token' => $request->string('token')->toString()],
            [
                'user_id' => $request->user()->getKey(),
                'platform' => $request->string('platform')->toString(),
                'device_name' => $request->string('device_name')->toString() ?: null,
                'last_used_at' => now(),
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Device token registered successfully.',
            'data' => null,
        ]);
    }

    public function destroy(DeleteDeviceTokenRequest $request): JsonResponse
    {
        DeviceToken::query()
            ->whereBelongsTo($request->user())
            ->where('token', $request->string('token')->toString())
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Device token removed successfully.',
            'data' => null,
        ]);
    }
}
