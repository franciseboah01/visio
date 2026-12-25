import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../app/theme.dart';
import '../../auth/providers/auth_provider.dart';

class GracePeriodBanner extends ConsumerWidget {
  const GracePeriodBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sub = ref.watch(authProvider.select((s) => s.subscription));
    if (sub == null || !sub.isGracePeriod) {
      return const SizedBox.shrink();
    }

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      color: VisioTheme.warning.withValues(alpha: 0.2),
      child: Row(
        children: [
          const Icon(Icons.warning_amber_rounded, color: VisioTheme.warning),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              'Prolongation en cours (${sub.daysRemaining} jour(s) restant(s)). Pensez à renouveler votre abonnement.',
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w500),
            ),
          ),
          TextButton(
            onPressed: () => context.push('/subscription'),
            child: const Text('Voir tarifs'),
          ),
        ],
      ),
    );
  }
}
