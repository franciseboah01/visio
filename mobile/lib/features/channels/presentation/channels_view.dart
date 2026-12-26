import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../../core/widgets/focusable_card.dart';
import '../../auth/providers/auth_provider.dart';
import '../../parental/presentation/parental_pin_dialog.dart';
import '../../player/presentation/player_screen.dart';
import '../models/channel_models.dart';
import '../providers/channels_provider.dart';
import 'channel_card.dart';

class ChannelsView extends ConsumerStatefulWidget {
  const ChannelsView({
    super.key,
    this.searchFocusNode,
    this.showSearchBar = false,
    this.onNavigateTab,
    this.onLaunchLive,
  });

  final FocusNode? searchFocusNode;
  final bool showSearchBar;
  final void Function(int tabIndex)? onNavigateTab;
  final VoidCallback? onLaunchLive;

  @override
  ConsumerState<ChannelsView> createState() => _ChannelsViewState();
}

class _ChannelsViewState extends ConsumerState<ChannelsView> {
  final _searchController = TextEditingController();
  bool _announcementDismissed = false;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _toggleFavorite(TvChannel channel) async {
    try {
      await ref.read(channelRepositoryProvider).toggleFavorite(channel.id, channel.isFavorite);
      ref.invalidate(channelsProvider);
      ref.invalidate(favoritesProvider);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  void _openPlayer(List<TvChannel> list, int index) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PlayerScreen(channels: list, initialIndex: index),
      ),
    );
  }

  Future<void> _handleParentalToggle() async {
    final auth = ref.read(authProvider);
    if (auth.parentalUnlocked) {
      ref.read(authProvider.notifier).lockParental();
      return;
    }

    if (!(auth.user?.hasParentalPin ?? false)) {
      await showDialog<bool>(
        context: context,
        builder: (_) => const ParentalPinDialog(isSetup: true),
      );
      return;
    }

    await showDialog<bool>(
      context: context,
      builder: (_) => const ParentalPinDialog(isSetup: false),
    );
  }

  @override
  Widget build(BuildContext context) {
    final categoriesAsync = ref.watch(categoriesProvider);
    final channelsAsync = ref.watch(channelsProvider);
    final selectedCategoryId = ref.watch(selectedCategoryIdProvider);
    final searchQuery = ref.watch(channelSearchQueryProvider);
    final parentalUnlocked = ref.watch(authProvider.select((s) => s.parentalUnlocked));
    final announcement = ref.watch(authProvider.select((s) => s.announcement));
    final isFiltering = selectedCategoryId != null || searchQuery.isNotEmpty;

    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(categoriesProvider);
        ref.invalidate(channelsProvider);
      },
      child: CustomScrollView(
        slivers: [
          // 1. Bannière d'annonces dynamique (pilotée depuis Admin Filament)
          if (!_announcementDismissed && announcement != null && announcement.shouldShow)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      colors: [Color(0xFF172554), Color(0xFF1E1B4B), Color(0xFF0E7490)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    ),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: VisioTheme.secondary.withValues(alpha: 0.4)),
                  ),
                  child: Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(7),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: const Icon(Icons.campaign_rounded, color: VisioTheme.secondary, size: 20),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            if (announcement.title.isNotEmpty)
                              Text(
                                announcement.title,
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5),
                              ),
                            if (announcement.message.isNotEmpty)
                              Text(
                                announcement.message,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(color: Colors.white70, fontSize: 12),
                              ),
                          ],
                        ),
                      ),
                      IconButton(
                        tooltip: 'Fermer',
                        visualDensity: VisualDensity.compact,
                        icon: const Icon(Icons.close, size: 17, color: Colors.white70),
                        onPressed: () => setState(() => _announcementDismissed = true),
                      ),
                    ],
                  ),
                ),
              ),
            ),

          // 2. Barre de recherche (si activée ou si texte présent)
          if (widget.showSearchBar || searchQuery.isNotEmpty)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _searchController,
                        focusNode: widget.searchFocusNode,
                        onChanged: (value) =>
                            ref.read(channelSearchQueryProvider.notifier).state = value,
                        decoration: InputDecoration(
                          isDense: true,
                          hintText: 'Rechercher une chaîne, un numéro ou un pays...',
                          prefixIcon: const Icon(Icons.search),
                          suffixIcon: _searchController.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.clear),
                                  onPressed: () {
                                    _searchController.clear();
                                    ref.read(channelSearchQueryProvider.notifier).state = '';
                                  },
                                )
                              : null,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    IconButton(
                      tooltip: parentalUnlocked ? 'Verrouiller contrôle parental' : 'Contrôle parental',
                      icon: Icon(
                        parentalUnlocked ? Icons.lock_open : Icons.lock_outline,
                        color: parentalUnlocked ? VisioTheme.warning : Colors.white70,
                      ),
                      onPressed: _handleParentalToggle,
                    ),
                  ],
                ),
              ),
            ),

          // 3. Tuiles d'accès rapide (style maquette : En Direct / Guide TV / Favoris / Historique / Parental)
          SliverToBoxAdapter(
            child: SizedBox(
              height: 86,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 6),
                children: [
                  _QuickTile(
                    icon: Icons.sensors_rounded,
                    label: 'En Direct',
                    highlighted: true,
                    onTap: () => widget.onLaunchLive?.call(),
                  ),
                  _QuickTile(
                    icon: Icons.view_list_rounded,
                    label: 'Guide TV',
                    onTap: () => widget.onNavigateTab?.call(1),
                  ),
                  _QuickTile(
                    icon: Icons.favorite_border_rounded,
                    label: 'Favoris',
                    onTap: () => widget.onNavigateTab?.call(3),
                  ),
                  _QuickTile(
                    icon: Icons.history_rounded,
                    label: 'Historique',
                    onTap: () => widget.onNavigateTab?.call(2),
                  ),
                  _QuickTile(
                    icon: parentalUnlocked ? Icons.lock_open : Icons.lock_outline,
                    label: 'Parental',
                    onTap: _handleParentalToggle,
                  ),
                ],
              ),
            ),
          ),

          // 4. Sections dynamiques (À la une + Populaires + Explorer)
          ...channelsAsync.when(
            loading: () => [
              const SliverFillRemaining(
                child: Center(child: CircularProgressIndicator()),
              ),
            ],
            error: (e, _) => [
              SliverFillRemaining(
                child: Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.wifi_off_rounded, size: 48, color: VisioTheme.danger),
                        const SizedBox(height: 12),
                        Text(e.toString(), textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        ElevatedButton(
                          onPressed: () => ref.invalidate(channelsProvider),
                          child: const Text('Réessayer'),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ],
            data: (channels) {
              if (channels.isEmpty) {
                return [
                  const SliverFillRemaining(
                    child: Center(
                      child: Text(
                        'Aucune chaîne disponible pour ce filtre.',
                        style: TextStyle(color: Colors.white60),
                      ),
                    ),
                  ),
                ];
              }

              final featured = channels.take(5).toList();
              final popular = channels.length > 5 ? channels.skip(0).take(12).toList() : channels;

              return [
                // Section "À la une - En Direct" (uniquement quand pas de filtre actif)
                if (!isFiltering) ...[
                  const SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(16, 12, 16, 10),
                      child: Text(
                        'À la une - En Direct',
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: SizedBox(
                      height: 174,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        itemCount: featured.length,
                        separatorBuilder: (_, _) => const SizedBox(width: 12),
                        itemBuilder: (context, idx) {
                          final ch = featured[idx];
                          return _FeaturedLiveCard(
                            channel: ch,
                            onTap: () => _openPlayer(channels, idx),
                          );
                        },
                      ),
                    ),
                  ),

                  // Section "Chaînes Populaires"
                  const SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(16, 18, 16, 10),
                      child: Text(
                        'Chaînes Populaires',
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: SizedBox(
                      height: 132,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        itemCount: popular.length,
                        separatorBuilder: (_, _) => const SizedBox(width: 10),
                        itemBuilder: (context, idx) {
                          final ch = popular[idx];
                          return _PopularMiniCard(
                            channel: ch,
                            onTap: () => _openPlayer(channels, idx),
                          );
                        },
                      ),
                    ),
                  ),
                ],

                // Section "Explorer les Chaînes" + pilules catégories
                const SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.fromLTRB(16, 18, 16, 8),
                    child: Text(
                      'Explorer les Chaînes',
                      style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                    ),
                  ),
                ),
                SliverToBoxAdapter(
                  child: SizedBox(
                    height: 38,
                    child: categoriesAsync.maybeWhen(
                      data: (categories) => ListView(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        children: [
                          _CategoryPill(
                            label: 'Toutes',
                            selected: selectedCategoryId == null,
                            onTap: () => ref.read(selectedCategoryIdProvider.notifier).state = null,
                          ),
                          ...categories.map(
                            (cat) => _CategoryPill(
                              label: '${cat.name} (${cat.channelsCount})',
                              selected: selectedCategoryId == cat.id,
                              onTap: () =>
                                  ref.read(selectedCategoryIdProvider.notifier).state = cat.id,
                            ),
                          ),
                        ],
                      ),
                      orElse: () => const SizedBox.shrink(),
                    ),
                  ),
                ),

                // Grille responsive complète
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 20),
                  sliver: SliverLayoutBuilder(
                    builder: (context, constraints) {
                      final width = constraints.crossAxisExtent;
                      final crossAxisCount = width >= 1200
                          ? 5
                          : width >= 900
                              ? 4
                              : width >= 600
                                  ? 3
                                  : 2;

                      return SliverGrid(
                        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                          crossAxisCount: crossAxisCount,
                          mainAxisSpacing: 12,
                          crossAxisSpacing: 12,
                          childAspectRatio: 1.45,
                        ),
                        delegate: SliverChildBuilderDelegate(
                          (context, index) {
                            final channel = channels[index];
                            return ChannelCard(
                              channel: channel,
                              autofocus: index == 0,
                              onTap: () => _openPlayer(channels, index),
                              onToggleFavorite: () => _toggleFavorite(channel),
                            );
                          },
                          childCount: channels.length,
                        ),
                      );
                    },
                  ),
                ),
              ];
            },
          ),
        ],
      ),
    );
  }
}

class _QuickTile extends StatelessWidget {
  const _QuickTile({
    required this.icon,
    required this.label,
    required this.onTap,
    this.highlighted = false,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool highlighted;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 10),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: Container(
          width: 74,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            gradient: highlighted
                ? const LinearGradient(
                    colors: [VisioTheme.secondary, VisioTheme.violet],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  )
                : null,
            color: highlighted ? null : VisioTheme.border,
          ),
          padding: const EdgeInsets.all(1.5),
          child: Container(
            decoration: BoxDecoration(
              color: highlighted ? const Color(0xFF10192D) : VisioTheme.surface,
              borderRadius: BorderRadius.circular(12.5),
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(
                  icon,
                  size: 22,
                  color: highlighted ? VisioTheme.secondary : Colors.white70,
                ),
                const SizedBox(height: 5),
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 10.5,
                    fontWeight: highlighted ? FontWeight.bold : FontWeight.w500,
                    color: highlighted ? Colors.white : Colors.white70,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _FeaturedLiveCard extends StatelessWidget {
  const _FeaturedLiveCard({required this.channel, required this.onTap});

  final TvChannel channel;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 288,
      child: FocusableCard(
        onTap: onTap,
        borderRadius: 16,
        child: Container(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            gradient: const LinearGradient(
              colors: [Color(0xFF162238), Color(0xFF0E1729), Color(0xFF0A1F2E)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
          ),
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  if (channel.channelNumber != null)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                      decoration: BoxDecoration(
                        color: VisioTheme.primary.withValues(alpha: 0.25),
                        borderRadius: BorderRadius.circular(6),
                        border: Border.all(color: VisioTheme.secondary.withValues(alpha: 0.5)),
                      ),
                      child: Text(
                        '#${channel.channelNumber}',
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.bold,
                          color: VisioTheme.secondary,
                        ),
                      ),
                    ),
                  const Spacer(),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                    decoration: BoxDecoration(
                      color: VisioTheme.danger,
                      borderRadius: BorderRadius.circular(6),
                    ),
                    child: const Text(
                      'DIRECT',
                      style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, letterSpacing: 0.5),
                    ),
                  ),
                ],
              ),
              const Spacer(),
              Row(
                children: [
                  if (channel.logo != null && channel.logo!.isNotEmpty)
                    ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: CachedNetworkImage(
                        imageUrl: channel.logo!,
                        width: 44,
                        height: 44,
                        fit: BoxFit.contain,
                        errorWidget: (_, _, _) => const SizedBox.shrink(),
                      ),
                    ),
                  if (channel.logo != null && channel.logo!.isNotEmpty) const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          channel.displayName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          channel.currentProgram?.title ?? channel.categoryName ?? 'Diffusion en direct',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.white70, fontSize: 12.5),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              ClipRRect(
                borderRadius: BorderRadius.circular(4),
                child: const LinearProgressIndicator(
                  value: 0.62,
                  minHeight: 3.5,
                  backgroundColor: Colors.white12,
                  valueColor: AlwaysStoppedAnimation(VisioTheme.secondary),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PopularMiniCard extends StatelessWidget {
  const _PopularMiniCard({required this.channel, required this.onTap});

  final TvChannel channel;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 124,
      child: FocusableCard(
        onTap: onTap,
        borderRadius: 14,
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  if (channel.channelNumber != null)
                    Text(
                      '#${channel.channelNumber}',
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.bold,
                        color: VisioTheme.secondary,
                      ),
                    ),
                  const Spacer(),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1.5),
                    decoration: BoxDecoration(
                      color: VisioTheme.danger,
                      borderRadius: BorderRadius.circular(4),
                    ),
                    child: const Text(
                      'DIRECT',
                      style: TextStyle(fontSize: 8.5, fontWeight: FontWeight.bold),
                    ),
                  ),
                ],
              ),
              const Spacer(),
              Center(
                child: channel.logo != null && channel.logo!.isNotEmpty
                    ? CachedNetworkImage(
                        imageUrl: channel.logo!,
                        width: 44,
                        height: 36,
                        fit: BoxFit.contain,
                        errorWidget: (_, _, _) => const Icon(Icons.tv, color: Colors.white54),
                      )
                    : const Icon(Icons.tv, size: 30, color: VisioTheme.secondary),
              ),
              const Spacer(),
              Text(
                channel.displayName,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
              ),
              Text(
                channel.currentProgram?.title ?? channel.categoryName ?? 'En direct',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: Colors.white54, fontSize: 10.5),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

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
      padding: const EdgeInsets.only(right: 8),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
          decoration: BoxDecoration(
            color: selected ? VisioTheme.primary.withValues(alpha: 0.16) : VisioTheme.surface,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
              color: selected ? VisioTheme.secondary : VisioTheme.border,
              width: selected ? 1.5 : 1,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12.5,
              fontWeight: selected ? FontWeight.bold : FontWeight.w500,
              color: selected ? VisioTheme.secondary : Colors.white70,
            ),
          ),
        ),
      ),
    );
  }
}
