import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../../core/providers.dart';
import '../../auth/providers/auth_provider.dart';
import '../../settings/presentation/settings_screen.dart';
import '../../subscription/presentation/grace_period_banner.dart';
import '../providers/channels_provider.dart';
import 'channels_view.dart';
import 'favorites_view.dart';
import 'history_view.dart';

class HomeShellScreen extends ConsumerStatefulWidget {
  const HomeShellScreen({super.key});

  @override
  ConsumerState<HomeShellScreen> createState() => _HomeShellScreenState();
}

class _HomeShellScreenState extends ConsumerState<HomeShellScreen> {
  int _index = 0;
  final _searchFocusNode = FocusNode();
  Timer? _autoRefreshTimer;
  int? _lastCatalogVersion;

  @override
  void initState() {
    super.initState();
    _lastCatalogVersion = ref.read(authProvider).catalogVersion;
    // Actualisation automatique silencieuse toutes les 2 minutes (détecte les mises à jour admin/M3U + EPG)
    _autoRefreshTimer = Timer.periodic(const Duration(minutes: 2), (_) => _silentSync());
  }

  Future<void> _silentSync() async {
    if (!mounted) return;
    await ref.read(authProvider.notifier).refreshMe();
    if (!mounted) return;

    final currentVersion = ref.read(authProvider).catalogVersion;
    if (_lastCatalogVersion != null && currentVersion != _lastCatalogVersion) {
      _lastCatalogVersion = currentVersion;
      ref.read(channelRepositoryProvider).clearStreamCache();
      ref.invalidate(categoriesProvider);
      ref.invalidate(channelsProvider);
      ref.invalidate(favoritesProvider);
    }
  }

  @override
  void dispose() {
    _autoRefreshTimer?.cancel();
    _searchFocusNode.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final platform = ref.watch(platformInfoProvider).valueOrNull;
    final sub = ref.watch(authProvider.select((s) => s.subscription));
    final width = MediaQuery.sizeOf(context).width;
    final useRail = (platform?.isTv ?? false) || (platform?.isDesktop ?? false) || width >= 840;

    final pages = [
      ChannelsView(searchFocusNode: _searchFocusNode),
      const FavoritesView(),
      const HistoryView(),
      const SettingsScreen(),
    ];

    final body = Column(
      children: [
        const GracePeriodBanner(),
        Expanded(child: pages[_index]),
      ],
    );

    return Shortcuts(
      shortcuts: <ShortcutActivator, Intent>{
        const SingleActivator(LogicalKeyboardKey.keyK, control: true): const _FocusSearchIntent(),
      },
      child: Actions(
        actions: <Type, Action<Intent>>{
          _FocusSearchIntent: CallbackAction<_FocusSearchIntent>(
            onInvoke: (_) {
              setState(() => _index = 0);
              _searchFocusNode.requestFocus();
              return null;
            },
          ),
        },
        child: Scaffold(
          appBar: AppBar(
            title: const Row(
              children: [
                Icon(Icons.live_tv_rounded, color: VisioTheme.primary),
                SizedBox(width: 10),
                Text('Visio TV', style: TextStyle(fontWeight: FontWeight.bold)),
              ],
            ),
            actions: [
              if (sub != null && sub.isTrial)
                Padding(
                  padding: const EdgeInsets.only(right: 12),
                  child: Chip(
                    backgroundColor: VisioTheme.primary.withValues(alpha: 0.25),
                    label: Text(
                      'Essai · ${sub.daysRemaining}j',
                      style: const TextStyle(color: VisioTheme.secondary, fontSize: 12),
                    ),
                  ),
                ),
            ],
          ),
          body: useRail
              ? Row(
                  children: [
                    NavigationRail(
                      backgroundColor: VisioTheme.surface,
                      selectedIndex: _index,
                      extended: width >= 1100,
                      onDestinationSelected: (i) => setState(() => _index = i),
                      destinations: const [
                        NavigationRailDestination(
                          icon: Icon(Icons.tv_outlined),
                          selectedIcon: Icon(Icons.tv),
                          label: Text('Chaînes'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.star_border_rounded),
                          selectedIcon: Icon(Icons.star_rounded),
                          label: Text('Favoris'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.history),
                          selectedIcon: Icon(Icons.history),
                          label: Text('Historique'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.person_outline),
                          selectedIcon: Icon(Icons.person),
                          label: Text('Compte'),
                        ),
                      ],
                    ),
                    const VerticalDivider(width: 1),
                    Expanded(child: body),
                  ],
                )
              : body,
          bottomNavigationBar: useRail
              ? null
              : NavigationBar(
                  backgroundColor: VisioTheme.surface,
                  selectedIndex: _index,
                  onDestinationSelected: (i) => setState(() => _index = i),
                  destinations: const [
                    NavigationDestination(icon: Icon(Icons.tv_outlined), selectedIcon: Icon(Icons.tv), label: 'Chaînes'),
                    NavigationDestination(icon: Icon(Icons.star_border), selectedIcon: Icon(Icons.star), label: 'Favoris'),
                    NavigationDestination(icon: Icon(Icons.history), label: 'Historique'),
                    NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Compte'),
                  ],
                ),
        ),
      ),
    );
  }
}

class _FocusSearchIntent extends Intent {
  const _FocusSearchIntent();
}
