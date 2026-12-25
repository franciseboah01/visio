<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Channel;
use App\Models\EpgProgram;
use App\Models\WatchHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChannelController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        $includeAdult = $request->boolean('include_adult', false);

        $categories = Category::where('is_visible', true)
            ->when(! $includeAdult, fn ($q) => $q->where('is_adult', false))
            ->withCount('activeChannels')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (Category $c): bool => $c->active_channels_count > 0)
            ->map(fn (Category $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'icon' => $c->icon,
                'is_adult' => (bool) $c->is_adult,
                'channels_count' => $c->active_channels_count,
            ])
            ->values();

        return response()->json([
            'categories' => $categories,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $includeAdult = $request->boolean('include_adult', false);
        $favoritesOnly = $request->boolean('favorites_only', false);
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $categoryId = $request->query('category_id');

        $favoriteIds = $user->favorites()->pluck('channel_id')->flip()->all();

        $query = Channel::active()
            ->where(function ($q) use ($includeAdult): void {
                $q->whereNull('category_id')
                    ->orWhereHas('category', function ($catQ) use ($includeAdult): void {
                        $catQ->where('is_visible', true);
                        if (! $includeAdult) {
                            $catQ->where('is_adult', false);
                        }
                    });
            })
            ->when(! $includeAdult, fn ($q) => $q->where('is_adult', false))
            ->when(filled($categoryId), fn ($q) => $q->where('category_id', (int) $categoryId))
            ->when($favoritesOnly, fn ($q) => $q->whereIn('id', array_keys($favoriteIds)))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('display_name', 'like', "%{$search}%")
                        ->orWhere('country', 'like', "%{$search}%");
                    if (ctype_digit($search)) {
                        $sub->orWhere('sort_order', (int) $search);
                    }
                });
            })
            ->with('category:id,name,slug,is_adult')
            ->orderByRaw('CASE WHEN sort_order > 0 THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->orderBy('display_name');

        $perPage = min(200, max(10, (int) $request->query('per_page', 100)));
        $paginated = $query->paginate($perPage);

        // Charger EPG en cours & suivant en une seule requête groupée pour la page
        $tvgIds = collect($paginated->items())
            ->pluck('tvg_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $epgByTvgId = $this->loadCurrentAndNextEpg($tvgIds);

        $channels = collect($paginated->items())->map(function (Channel $channel) use ($favoriteIds, $epgByTvgId): array {
            $epg = $channel->tvg_id ? ($epgByTvgId[$channel->tvg_id] ?? ['current' => null, 'next' => null]) : ['current' => null, 'next' => null];

            return [
                'id' => $channel->id,
                'channel_number' => $channel->sort_order > 0 ? $channel->sort_order : null,
                'display_name' => $channel->display_name,
                'logo' => $channel->effectiveLogo(),
                'category_id' => $channel->category_id,
                'category_name' => $channel->category?->name,
                'country' => $channel->country,
                'language' => $channel->language,
                'quality' => $channel->quality,
                'is_geo_blocked' => (bool) $channel->is_geo_blocked,
                'is_not_247' => (bool) $channel->is_not_247,
                'is_adult' => (bool) ($channel->is_adult || $channel->category?->is_adult),
                'is_favorite' => isset($favoriteIds[$channel->id]),
                'health_status' => $channel->health_status->value,
                'current_program' => $epg['current'],
                'next_program' => $epg['next'],
            ];
        })->values();

        return response()->json([
            'channels' => $channels,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function stream(Request $request, int $id): JsonResponse
    {
        $channel = Channel::active()
            ->where(function ($q): void {
                $q->whereNull('category_id')
                    ->orWhereHas('category', fn ($catQ) => $catQ->where('is_visible', true));
            })
            ->find($id);

        if (! $channel) {
            return response()->json([
                'message' => 'Chaîne introuvable ou indisponible.',
            ], 404);
        }

        // Enregistre / met à jour l'historique récent (sauf lors d'un préchargement en avance)
        if (! $request->boolean('preload', false)) {
            WatchHistory::updateOrCreate(
                [
                    'user_id' => $request->user()->id,
                    'channel_id' => $channel->id,
                ],
                [
                    'watched_at' => now(),
                ]
            );
        }

        return response()->json([
            'channel_id' => $channel->id,
            'display_name' => $channel->display_name,
            'logo' => $channel->effectiveLogo(),
            'quality' => $channel->quality,
            'stream_url' => $channel->stream_url,
            'headers' => (object) $channel->httpHeaders(),
        ]);
    }

    public function epg(int $id): JsonResponse
    {
        $channel = Channel::active()
            ->where(function ($q): void {
                $q->whereNull('category_id')
                    ->orWhereHas('category', fn ($catQ) => $catQ->where('is_visible', true));
            })
            ->find($id);

        if (! $channel) {
            return response()->json([
                'message' => 'Chaîne introuvable.',
            ], 404);
        }

        if (blank($channel->tvg_id)) {
            return response()->json([
                'channel_id' => $channel->id,
                'programs' => [],
            ]);
        }

        $programs = EpgProgram::where('tvg_id', $channel->tvg_id)
            ->where('ends_at', '>=', now())
            ->where('starts_at', '<=', now()->addHours(24))
            ->orderBy('starts_at')
            ->limit(40)
            ->get()
            ->map(fn (EpgProgram $p): array => [
                'title' => $p->title,
                'description' => $p->description,
                'starts_at' => $p->starts_at->toIso8601String(),
                'ends_at' => $p->ends_at->toIso8601String(),
                'is_live' => $p->starts_at->lte(now()) && $p->ends_at->gt(now()),
            ])
            ->values();

        return response()->json([
            'channel_id' => $channel->id,
            'programs' => $programs,
        ]);
    }

    /**
     * @param  list<string>  $tvgIds
     * @return array<string, array{current: ?array<string, mixed>, next: ?array<string, mixed>}>
     */
    private function loadCurrentAndNextEpg(array $tvgIds): array
    {
        if ($tvgIds === []) {
            return [];
        }

        $now = now();
        $programs = EpgProgram::whereIn('tvg_id', $tvgIds)
            ->where('ends_at', '>', $now)
            ->where('starts_at', '<=', $now->copy()->addHours(6))
            ->orderBy('starts_at')
            ->get()
            ->groupBy('tvg_id');

        $result = [];

        foreach ($programs as $tvgId => $items) {
            $current = $items->first(fn (EpgProgram $p): bool => $p->starts_at->lte($now) && $p->ends_at->gt($now));
            $next = $items->first(fn (EpgProgram $p): bool => $p->starts_at->gt($now));

            $result[$tvgId] = [
                'current' => $current ? [
                    'title' => $current->title,
                    'starts_at' => $current->starts_at->toIso8601String(),
                    'ends_at' => $current->ends_at->toIso8601String(),
                ] : null,
                'next' => $next ? [
                    'title' => $next->title,
                    'starts_at' => $next->starts_at->toIso8601String(),
                    'ends_at' => $next->ends_at->toIso8601String(),
                ] : null,
            ];
        }

        return $result;
    }
}
