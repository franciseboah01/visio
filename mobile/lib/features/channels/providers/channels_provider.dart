import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/providers.dart';
import '../../auth/providers/auth_provider.dart';
import '../../subscription/models/plan_model.dart';
import '../models/channel_models.dart';

class _CachedStream {
  _CachedStream(this.payload, this.cachedAt);

  final StreamPayload payload;
  final DateTime cachedAt;

  bool get isFresh => DateTime.now().difference(cachedAt) < const Duration(minutes: 5);
}

class ChannelRepository {
  ChannelRepository(this._api);

  final ApiClient _api;
  final Map<int, _CachedStream> _streamCache = {};

  Future<PlansPayload> fetchPlans() async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/plans');
      return PlansPayload.fromJson(res.data ?? {});
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<List<TvCategory>> fetchCategories({bool includeAdult = false}) async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>(
        '/categories',
        queryParameters: {'include_adult': includeAdult ? 1 : 0},
      );
      final list = res.data?['categories'] as List<dynamic>? ?? [];
      return list.map((e) => TvCategory.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<List<TvChannel>> fetchChannels({
    int? categoryId,
    String? search,
    bool favoritesOnly = false,
    bool includeAdult = false,
  }) async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>(
        '/channels',
        queryParameters: {
          'category_id': ?categoryId,
          if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
          if (favoritesOnly) 'favorites_only': 1,
          'include_adult': includeAdult ? 1 : 0,
          'per_page': 200,
        },
      );
      final list = res.data?['channels'] as List<dynamic>? ?? [];
      return list.map((e) => TvChannel.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<StreamPayload> fetchStream(int channelId, {bool useCache = true}) async {
    final cached = _streamCache[channelId];
    if (useCache && cached != null && cached.isFresh) {
      // Enregistre silencieusement dans l'historique en arrière-plan sans bloquer le démarrage
      _api.dio.get<Map<String, dynamic>>('/channels/$channelId/stream').then((_) {}, onError: (_) {});
      return cached.payload;
    }

    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/channels/$channelId/stream');
      final payload = StreamPayload.fromJson(res.data ?? {});
      _streamCache[channelId] = _CachedStream(payload, DateTime.now());
      return payload;
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  /// Précharge en avance l'URL et les headers d'une chaîne voisine sans polluer l'historique.
  Future<void> preloadStream(int channelId) async {
    final cached = _streamCache[channelId];
    if (cached != null && cached.isFresh) return;

    try {
      final res = await _api.dio.get<Map<String, dynamic>>(
        '/channels/$channelId/stream',
        queryParameters: {'preload': 1},
      );
      final payload = StreamPayload.fromJson(res.data ?? {});
      _streamCache[channelId] = _CachedStream(payload, DateTime.now());
    } catch (_) {
      // Préchargement silencieux : on ignore les erreurs réseau
    }
  }

  void clearStreamCache() => _streamCache.clear();

  Future<List<EpgSlot>> fetchEpg(int channelId) async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/channels/$channelId/epg');
      final list = res.data?['programs'] as List<dynamic>? ?? [];
      return list.map((e) => EpgSlot.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<List<TvChannel>> fetchFavorites() async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/favorites');
      final list = res.data?['favorites'] as List<dynamic>? ?? [];
      return list.map((e) => TvChannel.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<void> toggleFavorite(int channelId, bool currentlyFavorite) async {
    try {
      if (currentlyFavorite) {
        await _api.dio.delete('/favorites/$channelId');
      } else {
        await _api.dio.post('/favorites/$channelId');
      }
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<List<TvChannel>> fetchHistory() async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/history');
      final list = res.data?['history'] as List<dynamic>? ?? [];
      return list.map((e) => TvChannel.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<void> clearHistory() async {
    try {
      await _api.dio.delete('/history');
    } catch (e) {
      throw _api.parseError(e);
    }
  }
}

final channelRepositoryProvider = Provider<ChannelRepository>((ref) {
  return ChannelRepository(ref.watch(apiClientProvider));
});

final plansProvider = FutureProvider<PlansPayload>((ref) {
  return ref.watch(channelRepositoryProvider).fetchPlans();
});

final selectedCategoryIdProvider = StateProvider<int?>((ref) => null);
final channelSearchQueryProvider = StateProvider<String>((ref) => '');

final categoriesProvider = FutureProvider<List<TvCategory>>((ref) {
  final userId = ref.watch(authProvider.select((s) => s.user?.id));
  if (userId == null) return Future.value(const []);
  final includeAdult = ref.watch(authProvider.select((s) => s.parentalUnlocked));
  return ref.watch(channelRepositoryProvider).fetchCategories(includeAdult: includeAdult);
});

final channelsProvider = FutureProvider<List<TvChannel>>((ref) {
  final userId = ref.watch(authProvider.select((s) => s.user?.id));
  if (userId == null) return Future.value(const []);
  final categoryId = ref.watch(selectedCategoryIdProvider);
  final search = ref.watch(channelSearchQueryProvider);
  final includeAdult = ref.watch(authProvider.select((s) => s.parentalUnlocked));
  return ref.watch(channelRepositoryProvider).fetchChannels(
        categoryId: categoryId,
        search: search,
        includeAdult: includeAdult,
      );
});

final favoritesProvider = FutureProvider<List<TvChannel>>((ref) {
  final userId = ref.watch(authProvider.select((s) => s.user?.id));
  if (userId == null) return Future.value(const []);
  return ref.watch(channelRepositoryProvider).fetchFavorites();
});

final historyProvider = FutureProvider<List<TvChannel>>((ref) {
  final userId = ref.watch(authProvider.select((s) => s.user?.id));
  if (userId == null) return Future.value(const []);
  return ref.watch(channelRepositoryProvider).fetchHistory();
});
