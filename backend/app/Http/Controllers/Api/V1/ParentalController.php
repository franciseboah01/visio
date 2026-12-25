<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ParentalController extends Controller
{
    public function setPin(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^[0-9]{4}$/'],
            'current_pin' => ['nullable', 'string', 'regex:/^[0-9]{4}$/'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        if (filled($user->parental_pin)) {
            if (blank($validated['current_pin'] ?? null) || ! Hash::check($validated['current_pin'], $user->parental_pin)) {
                return response()->json([
                    'code' => 'INVALID_CURRENT_PIN',
                    'message' => 'Le code PIN actuel est incorrect.',
                ], 422);
            }
        }

        $user->forceFill([
            'parental_pin' => Hash::make($validated['pin']),
            'parental_enabled' => $validated['enabled'] ?? true,
        ])->save();

        return response()->json([
            'message' => 'Code PIN parental enregistré.',
            'enabled' => (bool) $user->parental_enabled,
            'has_pin' => true,
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^[0-9]{4}$/'],
        ]);

        if (blank($user->parental_pin) || ! Hash::check($validated['pin'], $user->parental_pin)) {
            return response()->json([
                'verified' => false,
                'code' => 'INVALID_PIN',
                'message' => 'Code PIN incorrect.',
            ], 422);
        }

        return response()->json([
            'verified' => true,
        ]);
    }
}
