import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../auth/providers/auth_provider.dart';
import '../../channels/providers/channels_provider.dart';

class SubscriptionScreen extends ConsumerWidget {
  const SubscriptionScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authProvider);
    final plansAsync = ref.watch(plansProvider);
    final sub = auth.subscription;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Mon abonnement Visio'),
        actions: [
          IconButton(
            tooltip: 'Actualiser mon statut',
            icon: const Icon(Icons.refresh),
            onPressed: () {
              ref.read(authProvider.notifier).refreshMe();
              ref.invalidate(plansProvider);
            },
          ),
          IconButton(
            tooltip: 'Déconnexion',
            icon: const Icon(Icons.logout),
            onPressed: () => ref.read(authProvider.notifier).logout(),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Row(
                children: [
                  Icon(
                    sub?.canWatch == true ? Icons.verified : Icons.lock_clock,
                    size: 42,
                    color: sub?.canWatch == true ? VisioTheme.success : VisioTheme.danger,
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          sub != null ? '${sub.planName} — ${sub.statusLabel}' : 'Aucun abonnement actif',
                          style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          sub?.canWatch == true
                              ? 'Accès autorisé · ${sub!.daysRemaining} jour(s) restant(s)'
                              : 'Votre abonnement est expiré. Renouvelez pour retrouver toutes vos chaînes.',
                          style: const TextStyle(color: Colors.white70),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 20),
          Text(
            'Nos tarifs (Formule unique — toutes les chaînes)',
            style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 12),
          plansAsync.when(
            loading: () => const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator())),
            error: (e, _) => Text('Erreur chargement tarifs : $e'),
            data: (payload) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: payload.plans.map((plan) {
                    return SizedBox(
                      width: 220,
                      child: Card(
                        child: Padding(
                          padding: const EdgeInsets.all(18),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                plan.name,
                                style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                              ),
                              const SizedBox(height: 6),
                              Text(
                                plan.formattedPrice,
                                style: const TextStyle(
                                  fontSize: 22,
                                  fontWeight: FontWeight.bold,
                                  color: VisioTheme.secondary,
                                ),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                '${plan.durationDays} jours · jusqu\'à ${payload.maxDevices} appareils',
                                style: const TextStyle(color: Colors.white60, fontSize: 13),
                              ),
                            ],
                          ),
                        ),
                      ),
                    );
                  }).toList(),
                ),
                if (payload.paymentInstructions.isNotEmpty) ...[
                  const SizedBox(height: 20),
                  Card(
                    color: VisioTheme.primary.withValues(alpha: 0.14),
                    child: Padding(
                      padding: const EdgeInsets.all(18),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Row(
                            children: [
                              Icon(Icons.payments_outlined, color: VisioTheme.secondary),
                              SizedBox(width: 8),
                              Text('Comment payer / renouveler ?', style: TextStyle(fontWeight: FontWeight.bold)),
                            ],
                          ),
                          const SizedBox(height: 8),
                          Text(payload.paymentInstructions),
                          const SizedBox(height: 10),
                          Text(
                            'Votre numéro : ${auth.user?.phone ?? ''}',
                            style: const TextStyle(fontWeight: FontWeight.bold, color: VisioTheme.secondary),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: 18),
                ElevatedButton.icon(
                  onPressed: () => ref.read(authProvider.notifier).refreshMe(),
                  icon: const Icon(Icons.refresh),
                  label: const Text("J'ai renouvelé — Actualiser mon accès"),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
