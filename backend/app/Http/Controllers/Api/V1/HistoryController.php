<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WatchHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $favoriteIds = $request->user()->favorites()->pluck('channel_id')->flip()->all();

        $history = $request->user()
            ->watchHistories()
            ->with(['channel' => fn ($q) => $q->active()->with('category:id,name')])
            ->orderByDesc('watched_at')
            ->limit(20)
            ->get()
            ->filter(fn (WatchHistory $h): bool => $h->channel !== null)
            ->map(function (WatchHistory $h) use ($favoriteIds): array {
                $c = $h->channel;

                return [
                    'id' => $c->id,
                    'channel_number' => $c->sort_order > 0 ? $c->sort_order : null,
                    'display_name' => $c->display_name,
                    'logo' => $c->effectiveLogo(),
                    'category_id' => $c->category_id,
                    'category_name' => $c->category?->name,
                    'country' => $c->country,
                    'quality' => $c->quality,
                    'is_adult' => (bool) $c->is_adult,
                    'is_favorite' => isset($favoriteIds[$c->id]),
                    'health_status' => $c->health_status->value,
                    'watched_at' => $h->watched_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'history' => $history,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->watchHistories()->delete();

        return response()->json([
            'message' => 'Historique effacé.',
        ]);
    }
}
