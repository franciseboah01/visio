import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../app/theme.dart';
import '../../channels/models/channel_models.dart';
import '../../channels/providers/channels_provider.dart';
import '../../player/presentation/player_screen.dart';

/// Écran Guide TV (EPG) inspiré de la maquette :
/// sélecteur de jour, pilules de catégories bordées cyan, et grille chaînes + programmes LIVE.
class GuideTvView extends ConsumerStatefulWidget {
  const GuideTvView({super.key});

  @override
  ConsumerState<GuideTvView> createState() => _GuideTvViewState();
}

class _GuideTvViewState extends ConsumerState<GuideTvView> {
  int _selectedDayIndex = 0; // 0 = Aujourd'hui, 1 = Demain
  int? _selectedCategoryId;

  @override
  Widget build(BuildContext context) {
    final categoriesAsync = ref.watch(categoriesProvider);
    final channelsAsync = ref.watch(_guideChannelsProvider(_selectedCategoryId));
    final fmt = DateFormat('HH:mm');
    final now = DateTime.now();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 10),
          child: Row(
            children: [
              const Text(
                'Guide TV',
                style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold),
              ),
              const Spacer(),
              IconButton(
                tooltip: 'Actualiser le guide',
                icon: const Icon(Icons.refresh, color: Colors.white70),
                onPressed: () {
                  ref.invalidate(categoriesProvider);
                  ref.invalidate(_guideChannelsProvider(_selectedCategoryId));
                },
              ),
            ],
          ),
        ),

        // Sélecteur de jour segmenté (Aujourd'hui / Demain)
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Container(
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: VisioTheme.surface,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: VisioTheme.border),
            ),
            child: Row(
              children: [
                _DayTab(
                  label: "Aujourd'hui",
                  selected: _selectedDayIndex == 0,
                  onTap: () => setState(() => _selectedDayIndex = 0),
                ),
                _DayTab(
                  label: 'Demain',
                  selected: _selectedDayIndex == 1,
                  onTap: () => setState(() => _selectedDayIndex = 1),
                ),
              ],
            ),
          ),
        ),

        const SizedBox(height: 12),

        // Pilules catégories (bordure cyan sur l'actif)
        SizedBox(
          height: 36,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            children: [
              _GuideCategoryChip(
                label: 'Toutes',
                selected: _selectedCategoryId == null,
                onTap: () => setState(() => _selectedCategoryId = null),
              ),
              ...categoriesAsync.maybeWhen(
                data: (cats) => cats.map(
                  (c) => _GuideCategoryChip(
                    label: c.name,
                    selected: _selectedCategoryId == c.id,
                    onTap: () => setState(() => _selectedCategoryId = c.id),
                  ),
                ),
                orElse: () => const <Widget>[],
              ),
            ],
          ),
        ),

        const SizedBox(height: 12),

        // Bandeau horaire indicatif
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(
            children: [
              const SizedBox(width: 96),
              Expanded(
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      fmt.format(now),
                      style: const TextStyle(
                        color: VisioTheme.secondary,
                        fontWeight: FontWeight.bold,
                        fontSize: 12,
                      ),
                    ),
                    Text(
                      fmt.format(now.add(const Duration(minutes: 30))),
                      style: const TextStyle(color: Colors.white54, fontSize: 12),
                    ),
                    Text(
                      fmt.format(now.add(const Duration(hours: 1))),
                      style: const TextStyle(color: Colors.white54, fontSize: 12),
                    ),
                    Text(
                      fmt.format(now.add(const Duration(hours: 2))),
                      style: const TextStyle(color: Colors.white54, fontSize: 12),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        const Divider(height: 1, color: VisioTheme.border),

        // Grille des chaînes & programmes
        Expanded(
          child: channelsAsync.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (e, _) => Center(child: Text(e.toString())),
            data: (channels) {
              if (channels.isEmpty) {
                return const Center(
                  child: Text('Aucune chaîne disponible.', style: TextStyle(color: Colors.white54)),
                );
              }

              return ListView.separated(
                padding: const EdgeInsets.all(14),
                itemCount: channels.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final channel = channels[index];
                  final current = channel.currentProgram;
                  final next = channel.nextProgram;
                  final progress = _computeProgress(current);

                  return InkWell(
                    borderRadius: BorderRadius.circular(14),
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => PlayerScreen(channels: channels, initialIndex: index),
                      ),
                    ),
                    child: Row(
                      children: [
                        // Colonne chaîne à gauche
                        Container(
                          width: 92,
                          height: 76,
                          padding: const EdgeInsets.all(8),
                          decoration: BoxDecoration(
                            color: VisioTheme.surface,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: VisioTheme.border),
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              _GuideLogo(url: channel.logo, name: channel.displayName),
                              const SizedBox(height: 4),
                              Text(
                                channel.channelNumber != null
                                    ? '#${channel.channelNumber} ${channel.displayName}'
                                    : channel.displayName,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w600),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 10),
                        // Carte programme en cours
                        Expanded(
                          flex: 3,
                          child: Container(
                            height: 76,
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                            decoration: BoxDecoration(
                              color: VisioTheme.surfaceElevated,
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color: current != null
                                    ? VisioTheme.secondary.withValues(alpha: 0.45)
                                    : VisioTheme.border,
                              ),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Expanded(
                                      child: Text(
                                        current?.title ?? channel.displayName,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 13.5,
                                        ),
                                      ),
                                    ),
                                    Container(
                                      margin: const EdgeInsets.only(left: 6),
                                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                      decoration: BoxDecoration(
                                        color: VisioTheme.danger,
                                        borderRadius: BorderRadius.circular(5),
                                      ),
                                      child: const Text(
                                        '● LIVE',
                                        style: TextStyle(fontSize: 9, fontWeight: FontWeight.bold),
                                      ),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 3),
                                Text(
                                  current != null && current.startsAt != null && current.endsAt != null
                                      ? '${fmt.format(current.startsAt!.toLocal())} - ${fmt.format(current.endsAt!.toLocal())}'
                                      : (channel.categoryName ?? 'En direct'),
                                  style: const TextStyle(color: Colors.white60, fontSize: 11.5),
                                ),
                                const Spacer(),
                                ClipRRect(
                                  borderRadius: BorderRadius.circular(4),
                                  child: LinearProgressIndicator(
                                    value: progress,
                                    minHeight: 3.5,
                                    backgroundColor: Colors.white12,
                                    valueColor: const AlwaysStoppedAnimation(VisioTheme.secondary),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                        if (next != null) ...[
                          const SizedBox(width: 8),
                          Expanded(
                            flex: 2,
                            child: Container(
                              height: 76,
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                              decoration: BoxDecoration(
                                color: VisioTheme.surface,
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(color: VisioTheme.border),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  Text(
                                    next.title,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                      fontSize: 12.5,
                                    ),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    next.startsAt != null && next.endsAt != null
                                        ? '${fmt.format(next.startsAt!.toLocal())} - ${fmt.format(next.endsAt!.toLocal())}'
                                        : 'À suivre',
                                    style: const TextStyle(color: Colors.white54, fontSize: 11),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  );
                },
              );
            },
          ),
        ),
      ],
    );
  }

  double _computeProgress(EpgSlot? slot) {
    if (slot == null || slot.startsAt == null || slot.endsAt == null) return 0.45;
    final total = slot.endsAt!.difference(slot.startsAt!).inSeconds;
    if (total <= 0) return 0.5;
    final elapsed = DateTime.now().difference(slot.startsAt!).inSeconds;
    return (elapsed / total).clamp(0.05, 1.0);
  }
}

final _guideChannelsProvider = FutureProvider.family<List<TvChannel>, int?>((ref, categoryId) {
  return ref.watch(channelRepositoryProvider).fetchChannels(categoryId: categoryId);
});

class _DayTab extends StatelessWidget {
  const _DayTab({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(9),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 8),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: selected ? VisioTheme.surfaceHighlight : Colors.transparent,
            borderRadius: BorderRadius.circular(9),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontWeight: selected ? FontWeight.bold : FontWeight.w500,
              color: selected ? Colors.white : Colors.white60,
              fontSize: 13,
            ),
          ),
        ),
      ),
    );
  }
}

class _GuideCategoryChip extends StatelessWidget {
  const _GuideCategoryChip({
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

class _GuideLogo extends StatelessWidget {
  const _GuideLogo({required this.url, required this.name});

  final String? url;
  final String name;

  @override
  Widget build(BuildContext context) {
    if (url != null && url!.isNotEmpty) {
      return CachedNetworkImage(
        imageUrl: url!,
        width: 34,
        height: 34,
        fit: BoxFit.contain,
        errorWidget: (_, _, _) => _fallback(),
      );
    }
    return _fallback();
  }

  Widget _fallback() {
    final initial = name.trim().isNotEmpty ? name.trim().substring(0, 1).toUpperCase() : 'V';
    return Container(
      width: 34,
      height: 34,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: VisioTheme.primary.withValues(alpha: 0.2),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        initial,
        style: const TextStyle(fontWeight: FontWeight.bold, color: VisioTheme.secondary),
      ),
    );
  }
}
