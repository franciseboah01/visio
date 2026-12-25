import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../../../app/theme.dart';
import '../../../core/widgets/focusable_card.dart';
import '../models/channel_models.dart';

class ChannelCard extends StatelessWidget {
  const ChannelCard({
    super.key,
    required this.channel,
    required this.onTap,
    required this.onToggleFavorite,
    this.autofocus = false,
  });

  final TvChannel channel;
  final VoidCallback onTap;
  final VoidCallback onToggleFavorite;
  final bool autofocus;

  @override
  Widget build(BuildContext context) {
    return FocusableCard(
      autofocus: autofocus,
      onTap: onTap,
      onLongPress: onToggleFavorite,
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                if (channel.channelNumber != null)
                  Container(
                    margin: const EdgeInsets.only(right: 8),
                    padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                    decoration: BoxDecoration(
                      color: VisioTheme.primary,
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
                _ChannelLogo(url: channel.logo, name: channel.displayName),
                const Spacer(),
                if (channel.quality != null)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                    decoration: BoxDecoration(
                      color: VisioTheme.primary.withValues(alpha: 0.25),
                      borderRadius: BorderRadius.circular(6),
                    ),
                    child: Text(
                      channel.quality!.toUpperCase(),
                      style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: VisioTheme.secondary),
                    ),
                  ),
                const SizedBox(width: 4),
                InkWell(
                  onTap: onToggleFavorite,
                  borderRadius: BorderRadius.circular(20),
                  child: Padding(
                    padding: const EdgeInsets.all(4),
                    child: Icon(
                      channel.isFavorite ? Icons.star_rounded : Icons.star_border_rounded,
                      size: 20,
                      color: channel.isFavorite ? VisioTheme.warning : Colors.white54,
                    ),
                  ),
                ),
              ],
            ),
            const Spacer(),
            Text(
              channel.displayName,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
            ),
            const SizedBox(height: 3),
            Text(
              channel.currentProgram?.title ?? channel.categoryName ?? 'En direct',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Colors.white60, fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }
}

class _ChannelLogo extends StatelessWidget {
  const _ChannelLogo({required this.url, required this.name});

  final String? url;
  final String name;

  @override
  Widget build(BuildContext context) {
    if (url != null && url!.isNotEmpty) {
      return ClipRRect(
        borderRadius: BorderRadius.circular(8),
        child: CachedNetworkImage(
          imageUrl: url!,
          width: 44,
          height: 44,
          fit: BoxFit.contain,
          placeholder: (_, _) => _FallbackBadge(name: name),
          errorWidget: (_, _, _) => _FallbackBadge(name: name),
        ),
      );
    }
    return _FallbackBadge(name: name);
  }
}

class _FallbackBadge extends StatelessWidget {
  const _FallbackBadge({required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    final initials = name.trim().isNotEmpty ? name.trim().substring(0, 1).toUpperCase() : 'V';
    return Container(
      width: 44,
      height: 44,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: VisioTheme.primary.withValues(alpha: 0.2),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        initials,
        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18, color: VisioTheme.secondary),
      ),
    );
  }
}
