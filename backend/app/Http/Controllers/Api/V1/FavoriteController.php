<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Favorite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()
            ->favorites()
            ->with(['channel' => fn ($q) => $q->active()->with('category:id,name')])
            ->latest('created_at')
            ->get()
            ->filter(fn (Favorite $f): bool => $f->channel !== null)
            ->map(function (Favorite $f): array {
                $c = $f->channel;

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
                    'is_favorite' => true,
                    'health_status' => $c->health_status->value,
                ];
            })
            ->values();

        return response()->json([
            'favorites' => $favorites,
        ]);
    }

    public function store(Request $request, int $channelId): JsonResponse
    {
        $channel = Channel::active()->find($channelId);

        if (! $channel) {
            return response()->json(['message' => 'Chaîne introuvable.'], 404);
        }

        Favorite::firstOrCreate([
            'user_id' => $request->user()->id,
            'channel_id' => $channel->id,
        ]);

        return response()->json([
            'message' => 'Ajoutée aux favoris.',
            'channel_id' => $channel->id,
            'is_favorite' => true,
        ], 201);
    }

    public function destroy(Request $request, int $channelId): JsonResponse
    {
        Favorite::where('user_id', $request->user()->id)
            ->where('channel_id', $channelId)
            ->delete();

        return response()->json([
            'message' => 'Retirée des favoris.',
            'channel_id' => $channelId,
            'is_favorite' => false,
        ]);
    }
}
