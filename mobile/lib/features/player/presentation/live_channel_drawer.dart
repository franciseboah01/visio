import 'dart:ui';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../channels/models/channel_models.dart';
import '../../channels/providers/channels_provider.dart';

/// Tiroir latéral translucide inspiré de TiviMate / myCANAL / Molotov :
/// permet de parcourir les catégories, les favoris, rechercher et changer de chaîne
/// sans jamais quitter la lecture en cours.
class LiveChannelDrawer extends ConsumerStatefulWidget {
  const LiveChannelDrawer({
    super.key,
    required this.currentChannelId,
    required this.onSelectChannel,
    required this.onClose,
  });

  final int currentChannelId;
  final void Function(List<TvChannel> list, int index) onSelectChannel;
  final VoidCallback onClose;

  @override
  ConsumerState<LiveChannelDrawer> createState() => _LiveChannelDrawerState();
}

class _LiveChannelDrawerState extends ConsumerState<LiveChannelDrawer> {
  static const double _itemExtent = 66.0;

  final _searchController = TextEditingController();
  final _scrollController = ScrollController();
  int? _selectedCategoryId; // null = Toutes, -1 = Favoris
  String _search = '';
  bool _hasAutoScrolled = false;

  @override
  void dispose() {
    _searchController.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  void _scrollToCurrentChannel(List<TvChannel> list) {
    if (_hasAutoScrolled) return;
    final idx = list.indexWhere((c) => c.id == widget.currentChannelId);
    if (idx < 0) return;
    _hasAutoScrolled = true;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!_scrollController.hasClients) return;
      // Place 3 à 4 chaînes AVANT la chaîne en cours (ex: 46, 47, 48, 49, [50], 51, 52...)
      final targetOffset = ((idx - 4) * _itemExtent).clamp(
        0.0,
        _scrollController.position.maxScrollExtent,
      );
      _scrollController.jumpTo(targetOffset);
    });
  }

  @override
  Widget build(BuildContext context) {
    final screenWidth = MediaQuery.sizeOf(context).width;
    final drawerWidth = screenWidth < 600 ? screenWidth * 0.86 : 400.0;
    final categoriesAsync = ref.watch(categoriesProvider);

    final AsyncValue<List<TvChannel>> channelsAsync = _selectedCategoryId == -1
        ? ref.watch(favoritesProvider)
        : ref.watch(_drawerChannelsProvider((_selectedCategoryId, _search)));

    return Align(
      alignment: Alignment.centerLeft,
      child: ClipRRect(
        borderRadius: const BorderRadius.horizontal(right: Radius.circular(20)),
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
          child: Container(
            width: drawerWidth,
            height: double.infinity,
            decoration: BoxDecoration(
              color: const Color(0xDD0B0F1A),
              border: Border(
                right: BorderSide(color: Colors.white.withValues(alpha: 0.12)),
              ),
            ),
            child: SafeArea(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // En-tête du tiroir
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 8, 8),
                    child: Row(
                      children: [
                        const Icon(Icons.live_tv_rounded, color: VisioTheme.secondary, size: 22),
                        const SizedBox(width: 10),
                        const Expanded(
                          child: Text(
                            'Chaînes & Catégories',
                            style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                          ),
                        ),
                        IconButton(
                          tooltip: 'Fermer',
                          icon: const Icon(Icons.close, color: Colors.white70),
                          onPressed: widget.onClose,
                        ),
                      ],
                    ),
                  ),

                  // Recherche rapide sans quitter le flux
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                    child: TextField(
                      controller: _searchController,
                      onChanged: (v) => setState(() => _search = v.trim()),
                      style: const TextStyle(fontSize: 14),
                      decoration: InputDecoration(
                        isDense: true,
                        hintText: 'Rechercher une chaîne (RTI, France...)...',
                        prefixIcon: const Icon(Icons.search, size: 20),
                        suffixIcon: _search.isNotEmpty
                            ? IconButton(
                                icon: const Icon(Icons.clear, size: 18),
                                onPressed: () {
                                  _searchController.clear();
                                  setState(() => _search = '');
                                },
                              )
                            : null,
                        fillColor: Colors.white.withValues(alpha: 0.08),
                      ),
                    ),
                  ),

                  // Pilules Catégories (Toutes / Favoris / Catégories dynamiques)
                  SizedBox(
                    height: 46,
                    child: ListView(
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                      children: [
                        _CategoryPill(
                          label: 'Toutes',
                          selected: _selectedCategoryId == null,
                          onTap: () => setState(() => _selectedCategoryId = null),
                        ),
                        _CategoryPill(
                          label: '★ Favoris',
                          selected: _selectedCategoryId == -1,
                          onTap: () => setState(() => _selectedCategoryId = -1),
                        ),
                        ...categoriesAsync.maybeWhen(
                          data: (cats) => cats.map(
                            (cat) => _CategoryPill(
                              label: '${cat.name} (${cat.channelsCount})',
                              selected: _selectedCategoryId == cat.id,
                              onTap: () => setState(() => _selectedCategoryId = cat.id),
                            ),
                          ),
                          orElse: () => const <Widget>[],
                        ),
                      ],
                    ),
                  ),

                  const Divider(height: 1, color: Color(0x22FFFFFF)),

                  // Liste des chaînes
                  Expanded(
                    child: channelsAsync.when(
                      loading: () => const Center(child: CircularProgressIndicator()),
                      error: (e, _) => Center(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Text(e.toString(), textAlign: TextAlign.center),
                        ),
                      ),
                      data: (rawList) {
                        final list = (_selectedCategoryId == -1 && _search.isNotEmpty)
                            ? rawList
                                .where((c) => c.displayName.toLowerCase().contains(_search.toLowerCase()))
                                .toList()
                            : rawList;

                        if (list.isEmpty) {
                          return const Center(
                            child: Text(
                              'Aucune chaîne trouvée',
                              style: TextStyle(color: Colors.white54),
                            ),
                          );
                        }

                        _scrollToCurrentChannel(list);

                        return ListView.builder(
                          controller: _scrollController,
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          itemExtent: _itemExtent,
                          itemCount: list.length,
                          itemBuilder: (context, index) {
                            final channel = list[index];
                            final isPlaying = channel.id == widget.currentChannelId;

                            return Padding(
                              padding: const EdgeInsets.only(bottom: 4),
                              child: Material(
                              color: isPlaying
                                  ? VisioTheme.primary.withValues(alpha: 0.25)
                                  : Colors.white.withValues(alpha: 0.03),
                              borderRadius: BorderRadius.circular(12),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(12),
                                onTap: () => widget.onSelectChannel(list, index),
                                child: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                                  decoration: BoxDecoration(
                                    borderRadius: BorderRadius.circular(12),
                                    border: Border.all(
                                      color: isPlaying
                                          ? VisioTheme.primary
                                          : Colors.white.withValues(alpha: 0.06),
                                      width: isPlaying ? 1.6 : 1,
                                    ),
                                  ),
                                  child: Row(
                                    children: [
                                      if (channel.channelNumber != null)
                                        Container(
                                          width: 34,
                                          margin: const EdgeInsets.only(right: 8),
                                          padding: const EdgeInsets.symmetric(vertical: 4),
                                          alignment: Alignment.center,
                                          decoration: BoxDecoration(
                                            color: isPlaying
                                                ? VisioTheme.primary
                                                : Colors.white.withValues(alpha: 0.1),
                                            borderRadius: BorderRadius.circular(6),
                                          ),
                                          child: Text(
                                            '${channel.channelNumber}',
                                            style: const TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.bold,
                                              color: Colors.white,
                                            ),
                                          ),
                                        ),
                                      _MiniLogo(url: channel.logo, name: channel.displayName),
                                      const SizedBox(width: 10),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Row(
                                              children: [
                                                Expanded(
                                                  child: Text(
                                                    channel.displayName,
                                                    maxLines: 1,
                                                    overflow: TextOverflow.ellipsis,
                                                    style: TextStyle(
                                                      fontWeight: isPlaying
                                                          ? FontWeight.bold
                                                          : FontWeight.w600,
                                                      fontSize: 14,
                                                    ),
                                                  ),
                                                ),
                                                if (channel.quality != null)
                                                  Container(
                                                    margin: const EdgeInsets.only(left: 6),
                                                    padding: const EdgeInsets.symmetric(
                                                      horizontal: 5,
                                                      vertical: 1,
                                                    ),
                                                    decoration: BoxDecoration(
                                                      color: Colors.white.withValues(alpha: 0.12),
                                                      borderRadius: BorderRadius.circular(4),
                                                    ),
                                                    child: Text(
                                                      channel.quality!.toUpperCase(),
                                                      style: const TextStyle(
                                                        fontSize: 9,
                                                        fontWeight: FontWeight.bold,
                                                        color: VisioTheme.secondary,
                                                      ),
                                                    ),
                                                  ),
                                              ],
                                            ),
                                            const SizedBox(height: 2),
                                            Text(
                                              channel.currentProgram?.title ??
                                                  channel.categoryName ??
                                                  (channel.country ?? 'En direct'),
                                              maxLines: 1,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(
                                                color: Colors.white60,
                                                fontSize: 12,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      if (isPlaying)
                                        Container(
                                          margin: const EdgeInsets.only(left: 6),
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 7,
                                            vertical: 3,
                                          ),
                                          decoration: BoxDecoration(
                                            color: VisioTheme.danger,
                                            borderRadius: BorderRadius.circular(6),
                                          ),
                                          child: const Text(
                                            'LIVE',
                                            style: TextStyle(
                                              fontSize: 10,
                                              fontWeight: FontWeight.bold,
                                              color: Colors.white,
                                            ),
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                              ),
                            ),
                            );
                          },
                        );
                      },
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

final _drawerChannelsProvider =
    FutureProvider.family<List<TvChannel>, (int?, String)>((ref, args) {
  final (categoryId, search) = args;
  return ref.watch(channelRepositoryProvider).fetchChannels(
        categoryId: categoryId,
        search: search,
      );
});

class _CategoryPill extends StatelessWidget {
  const _CategoryPill({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 6),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          decoration: BoxDecoration(
            color: selected ? VisioTheme.primary : Colors.white.withValues(alpha: 0.08),
            borderRadius: BorderRadius.circular(20),
            border: Border.all(
              color: selected ? VisioTheme.secondary : Colors.white.withValues(alpha: 0.12),
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: selected ? FontWeight.bold : FontWeight.w500,
              color: Colors.white,
            ),
          ),
        ),
      ),
    );
  }
}

class _MiniLogo extends StatelessWidget {
  const _MiniLogo({required this.url, required this.name});

  final String? url;
  final String name;

  @override
  Widget build(BuildContext context) {
    if (url != null && url!.isNotEmpty) {
      return ClipRRect(
        borderRadius: BorderRadius.circular(8),
        child: CachedNetworkImage(
          imageUrl: url!,
          width: 36,
          height: 36,
          fit: BoxFit.contain,
          errorWidget: (_, _, _) => _fallback(),
        ),
      );
    }
    return _fallback();
  }

  Widget _fallback() {
    final initial = name.trim().isNotEmpty ? name.trim().substring(0, 1).toUpperCase() : 'V';
    return Container(
      width: 36,
      height: 36,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: VisioTheme.primary.withValues(alpha: 0.25),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        initial,
        style: const TextStyle(fontWeight: FontWeight.bold, color: VisioTheme.secondary),
      ),
    );
  }
}
