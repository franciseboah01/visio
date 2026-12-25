import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../player/presentation/player_screen.dart';
import '../providers/channels_provider.dart';
import 'channel_card.dart';

class FavoritesView extends ConsumerWidget {
  const FavoritesView({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final favsAsync = ref.watch(favoritesProvider);

    return favsAsync.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => Center(child: Text(e.toString())),
      data: (channels) {
        if (channels.isEmpty) {
          return const Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.star_border_rounded, size: 56, color: Colors.white38),
                SizedBox(height: 10),
                Text('Aucune chaîne en favori', style: TextStyle(color: Colors.white60)),
              ],
            ),
          );
        }

        return LayoutBuilder(
          builder: (context, constraints) {
            final width = constraints.maxWidth;
            final crossAxisCount = width >= 1200 ? 5 : width >= 900 ? 4 : width >= 600 ? 3 : 2;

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
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => PlayerScreen(channels: channels, initialIndex: index),
                    ),
                  ),
                  onToggleFavorite: () async {
                    await ref.read(channelRepositoryProvider).toggleFavorite(channel.id, true);
                    ref.invalidate(favoritesProvider);
                    ref.invalidate(channelsProvider);
                  },
                );
              },
            );
          },
        );
      },
    );
  }
}
