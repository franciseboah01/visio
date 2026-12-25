import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../auth/providers/auth_provider.dart';
import '../../parental/presentation/parental_pin_dialog.dart';
import '../../player/presentation/player_screen.dart';
import '../models/channel_models.dart';
import '../providers/channels_provider.dart';
import 'channel_card.dart';

class ChannelsView extends ConsumerStatefulWidget {
  const ChannelsView({super.key, this.searchFocusNode});

  final FocusNode? searchFocusNode;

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
    final parentalUnlocked = ref.watch(authProvider.select((s) => s.parentalUnlocked));
    final announcement = ref.watch(authProvider.select((s) => s.announcement));

    return Column(
      children: [
        if (!_announcementDismissed && announcement != null && announcement.shouldShow)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [Color(0xFF312E81), Color(0xFF1E3A8A), Color(0xFF0E7490)],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: VisioTheme.secondary.withValues(alpha: 0.4)),
              ),
              child: Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(Icons.campaign_rounded, color: VisioTheme.secondary, size: 22),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (announcement.title.isNotEmpty)
                          Text(
                            announcement.title,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        if (announcement.message.isNotEmpty)
                          Text(
                            announcement.message,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(color: Colors.white70, fontSize: 12.5),
                          ),
                      ],
                    ),
                  ),
                  IconButton(
                    tooltip: 'Fermer',
                    visualDensity: VisualDensity.compact,
                    icon: const Icon(Icons.close, size: 18, color: Colors.white70),
                    onPressed: () => setState(() => _announcementDismissed = true),
                  ),
                ],
              ),
            ),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchController,
                  focusNode: widget.searchFocusNode,
                  onChanged: (value) =>
                      ref.read(channelSearchQueryProvider.notifier).state = value,
                  decoration: InputDecoration(
                    hintText: 'Rechercher une chaîne ou un pays (ex. RTI, CI, FR)...',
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
              const SizedBox(width: 8),
              IconButton(
                tooltip: parentalUnlocked ? 'Verrouiller contrôle parental' : 'Contrôle parental',
                icon: Icon(
                  parentalUnlocked ? Icons.lock_open : Icons.lock_outline,
                  color: parentalUnlocked ? VisioTheme.warning : Colors.white70,
                ),
                onPressed: _handleParentalToggle,
              ),
              IconButton(
                tooltip: 'Actualiser',
                icon: const Icon(Icons.refresh),
                onPressed: () {
                  ref.invalidate(categoriesProvider);
                  ref.invalidate(channelsProvider);
                },
              ),
            ],
          ),
        ),
        SizedBox(
          height: 46,
          child: categoriesAsync.when(
            loading: () => const SizedBox.shrink(),
            error: (_, _) => const SizedBox.shrink(),
            data: (categories) => ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: [
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: const Text('Toutes'),
                    selected: selectedCategoryId == null,
                    onSelected: (_) => ref.read(selectedCategoryIdProvider.notifier).state = null,
                  ),
                ),
                ...categories.map(
                  (cat) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text('${cat.name} (${cat.channelsCount})'),
                      selected: selectedCategoryId == cat.id,
                      onSelected: (_) =>
                          ref.read(selectedCategoryIdProvider.notifier).state = cat.id,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 8),
        Expanded(
          child: channelsAsync.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (e, _) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.wifi_off, size: 48, color: VisioTheme.danger),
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
            data: (channels) {
              if (channels.isEmpty) {
                return const Center(
                  child: Text(
                    'Aucune chaîne disponible pour ce filtre.\nVérifiez la synchronisation M3U dans l\'admin.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Colors.white60),
                  ),
                );
              }

              return LayoutBuilder(
                builder: (context, constraints) {
                  final width = constraints.maxWidth;
                  final crossAxisCount = width >= 1200
                      ? 5
                      : width >= 900
                          ? 4
                          : width >= 600
                              ? 3
                              : 2;

                  return GridView.builder(
                    padding: const EdgeInsets.all(16),
                    gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: crossAxisCount,
                      mainAxisSpacing: 12,
                      crossAxisSpacing: 12,
                      childAspectRatio: 1.45,
                    ),
                    itemCount: channels.length,
                    itemBuilder: (context, index) {
                      final channel = channels[index];
                      return ChannelCard(
                        channel: channel,
                        autofocus: index == 0,
                        onTap: () => _openPlayer(channels, index),
                        onToggleFavorite: () => _toggleFavorite(channel),
                      );
                    },
                  );
                },
              );
            },
          ),
        ),
      ],
    );
  }
}
