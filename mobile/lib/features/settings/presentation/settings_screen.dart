import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../app/theme.dart';
import '../../../core/config/api_config.dart';
import '../../../core/providers.dart';
import '../../auth/models/auth_models.dart';
import '../../auth/providers/auth_provider.dart';
import '../../parental/presentation/parental_pin_dialog.dart';

class SettingsScreen extends ConsumerStatefulWidget {
  const SettingsScreen({super.key});

  @override
  ConsumerState<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends ConsumerState<SettingsScreen> {
  Future<List<VisioDevice>>? _devicesFuture;

  @override
  void initState() {
    super.initState();
    _reloadDevices();
  }

  void _reloadDevices() {
    setState(() {
      _devicesFuture = ref.read(authProvider.notifier).fetchDevices();
    });
  }

  Future<void> _editApiUrl() async {
    final storage = ref.read(secureStorageProvider);
    final current = await storage.getCustomApiUrl() ?? ApiConfig.defaultBaseUrl;
    final controller = TextEditingController(text: current);

    if (!mounted) return;
    final saved = await showDialog<String?>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: VisioTheme.surface,
        title: const Text('Serveur API Visio'),
        content: TextField(
          controller: controller,
          decoration: const InputDecoration(labelText: 'URL API'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Annuler')),
          ElevatedButton(
            onPressed: () => Navigator.pop(ctx, controller.text),
            child: const Text('Enregistrer'),
          ),
        ],
      ),
    );

    if (saved != null) {
      await storage.saveCustomApiUrl(saved);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final user = auth.user;
    final sub = auth.subscription;

    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Card(
          child: ListTile(
            leading: const CircleAvatar(
              backgroundColor: VisioTheme.primary,
              child: Icon(Icons.person, color: Colors.white),
            ),
            title: Text(user?.name?.isNotEmpty == true ? user!.name! : (user?.phone ?? 'Client')),
            subtitle: Text(user?.phone ?? ''),
            trailing: OutlinedButton.icon(
              onPressed: () => ref.read(authProvider.notifier).logout(),
              icon: const Icon(Icons.logout, size: 18),
              label: const Text('Déconnexion'),
            ),
          ),
        ),
        const SizedBox(height: 16),
        Card(
          child: ListTile(
            leading: Icon(
              sub?.canWatch == true ? Icons.verified : Icons.warning_amber,
              color: sub?.canWatch == true ? VisioTheme.success : VisioTheme.danger,
            ),
            title: Text(sub != null ? '${sub.planName} (${sub.statusLabel})' : 'Aucun abonnement'),
            subtitle: Text(
              sub != null ? '${sub.daysRemaining} jour(s) restant(s)' : 'Voir les tarifs en FCFA',
            ),
            trailing: ElevatedButton(
              onPressed: () => context.push('/subscription'),
              child: const Text('Tarifs'),
            ),
          ),
        ),
        const SizedBox(height: 16),
        Card(
          child: ListTile(
            leading: const Icon(Icons.child_care, color: VisioTheme.secondary),
            title: const Text('Contrôle parental'),
            subtitle: Text(
              user?.hasParentalPin == true
                  ? (auth.parentalUnlocked ? 'Déverrouillé pour cette session' : 'Protégé par code PIN')
                  : 'Aucun code PIN défini',
            ),
            trailing: TextButton(
              onPressed: () async {
                await showDialog<bool>(
                  context: context,
                  builder: (_) => const ParentalPinDialog(isSetup: true),
                );
              },
              child: Text(user?.hasParentalPin == true ? 'Modifier PIN' : 'Définir PIN'),
            ),
          ),
        ),
        const SizedBox(height: 16),
        Row(
          children: [
            Text(
              'Appareils connectés (max ${auth.maxDevices})',
              style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold),
            ),
            const Spacer(),
            IconButton(icon: const Icon(Icons.refresh), onPressed: _reloadDevices),
          ],
        ),
        const SizedBox(height: 8),
        FutureBuilder<List<VisioDevice>>(
          future: _devicesFuture,
          builder: (context, snapshot) {
            if (snapshot.connectionState == ConnectionState.waiting) {
              return const Center(child: Padding(padding: EdgeInsets.all(16), child: CircularProgressIndicator()));
            }
            if (snapshot.hasError) {
              return Text('Erreur : ${snapshot.error}');
            }
            final devices = snapshot.data ?? [];
            return Column(
              children: devices
                  .map(
                    (d) => Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        leading: Icon(
                          d.platform == 'android_tv'
                              ? Icons.tv
                              : d.platform == 'windows'
                                  ? Icons.desktop_windows
                                  : Icons.smartphone,
                          color: VisioTheme.primary,
                        ),
                        title: Text(d.isCurrent ? '${d.deviceName} (Cet appareil)' : d.deviceName),
                        subtitle: Text(d.platformLabel),
                        trailing: d.isCurrent
                            ? const Chip(label: Text('Actuel'))
                            : TextButton(
                                onPressed: () async {
                                  await ref.read(authProvider.notifier).revokeDevice(d.id);
                                  _reloadDevices();
                                },
                                child: const Text('Déconnecter', style: TextStyle(color: VisioTheme.danger)),
                              ),
                      ),
                    ),
                  )
                  .toList(),
            );
          },
        ),
        const SizedBox(height: 16),
        Card(
          child: ListTile(
            leading: const Icon(Icons.dns_outlined),
            title: const Text('Adresse du serveur API'),
            subtitle: const Text('Modifier pour pointer vers votre serveur local ou production'),
            trailing: TextButton(onPressed: _editApiUrl, child: const Text('Configurer')),
          ),
        ),
      ],
    );
  }
}
