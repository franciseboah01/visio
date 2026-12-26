import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme.dart';
import '../../../core/providers.dart';
import '../../auth/providers/auth_provider.dart';
import '../../epg/presentation/guide_tv_view.dart';
import '../../player/presentation/player_screen.dart';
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
  int _index = 0; // 0: Accueil, 1: Guide TV, 2: Historique, 3: Favoris, 4: Paramètres
  final _searchFocusNode = FocusNode();
  bool _showSearchBar = false;
  Timer? _autoRefreshTimer;
  int? _lastCatalogVersion;

  @override
  void initState() {
    super.initState();
    _lastCatalogVersion = ref.read(authProvider).catalogVersion;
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

  void _openQuickLive() {
    final channels = ref.read(channelsProvider).valueOrNull;
    if (channels != null && channels.isNotEmpty) {
      Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => PlayerScreen(channels: channels, initialIndex: 0),
        ),
      );
    } else {
      setState(() => _index = 0);
    }
  }

  void _showAnnouncementDialog() {
    final ann = ref.read(authProvider).announcement;
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: VisioTheme.surface,
        title: Row(
          children: [
            const Icon(Icons.campaign_rounded, color: VisioTheme.secondary),
            const SizedBox(width: 10),
            Expanded(child: Text(ann?.title.isNotEmpty == true ? ann!.title : 'Annonces Visio TV')),
          ],
        ),
        content: Text(
          ann?.message.isNotEmpty == true
              ? ann!.message
              : 'Aucune nouvelle annonce pour le moment.',
          style: const TextStyle(color: Colors.white70),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Fermer')),
        ],
      ),
    );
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
    final auth = ref.watch(authProvider);
    final sub = auth.subscription;
    final width = MediaQuery.sizeOf(context).width;
    final useRail = (platform?.isTv ?? false) || (platform?.isDesktop ?? false) || width >= 840;

    final pages = [
      ChannelsView(
        searchFocusNode: _searchFocusNode,
        showSearchBar: _showSearchBar,
        onNavigateTab: (tabIndex) => setState(() => _index = tabIndex),
        onLaunchLive: _openQuickLive,
      ),
      const GuideTvView(),
      const HistoryView(),
      const FavoritesView(),
      const SettingsScreen(),
    ];

    final body = Column(
      children: [
        const GracePeriodBanner(),
        Expanded(child: pages[_index]),
      ],
    );

    final userInitial = (auth.user?.name?.isNotEmpty == true
            ? auth.user!.name!.substring(0, 1)
            : 'V')
        .toUpperCase();

    return Shortcuts(
      shortcuts: <ShortcutActivator, Intent>{
        const SingleActivator(LogicalKeyboardKey.keyK, control: true): const _FocusSearchIntent(),
      },
      child: Actions(
        actions: <Type, Action<Intent>>{
          _FocusSearchIntent: CallbackAction<_FocusSearchIntent>(
            onInvoke: (_) {
              setState(() {
                _index = 0;
                _showSearchBar = true;
              });
              WidgetsBinding.instance.addPostFrameCallback((_) {
                _searchFocusNode.requestFocus();
              });
              return null;
            },
          ),
        },
        child: Scaffold(
          appBar: AppBar(
            titleSpacing: 16,
            title: Row(
              children: [
                GestureDetector(
                  onTap: () => setState(() => _index = 4),
                  child: CircleAvatar(
                    radius: 15,
                    backgroundColor: VisioTheme.primary.withValues(alpha: 0.25),
                    child: Text(
                      userInitial,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.bold,
                        color: VisioTheme.secondary,
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                const Text(
                  'VISIO ',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.8,
                    fontSize: 18,
                  ),
                ),
                const Text(
                  'TV',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.8,
                    fontSize: 18,
                    color: VisioTheme.secondary,
                  ),
                ),
              ],
            ),
            actions: [
              if (sub != null && sub.isTrial)
                Padding(
                  padding: const EdgeInsets.only(right: 4),
                  child: Chip(
                    visualDensity: VisualDensity.compact,
                    backgroundColor: VisioTheme.primary.withValues(alpha: 0.18),
                    side: BorderSide(color: VisioTheme.secondary.withValues(alpha: 0.4)),
                    label: Text(
                      'Essai · ${sub.daysRemaining}j',
                      style: const TextStyle(color: VisioTheme.secondary, fontSize: 11),
                    ),
                  ),
                ),
              IconButton(
                tooltip: 'Rechercher',
                icon: const Icon(Icons.search_rounded),
                onPressed: () {
                  setState(() {
                    _index = 0;
                    _showSearchBar = !_showSearchBar;
                  });
                  if (_showSearchBar) {
                    WidgetsBinding.instance.addPostFrameCallback((_) {
                      _searchFocusNode.requestFocus();
                    });
                  }
                },
              ),
              IconButton(
                tooltip: 'Annonces',
                icon: Stack(
                  clipBehavior: Clip.none,
                  children: [
                    const Icon(Icons.notifications_none_rounded),
                    if (auth.announcement?.shouldShow == true)
                      Positioned(
                        right: 0,
                        top: 0,
                        child: Container(
                          width: 8,
                          height: 8,
                          decoration: const BoxDecoration(
                            color: VisioTheme.secondary,
                            shape: BoxShape.circle,
                          ),
                        ),
                      ),
                  ],
                ),
                onPressed: _showAnnouncementDialog,
              ),
              const SizedBox(width: 6),
            ],
          ),
          body: useRail
              ? Row(
                  children: [
                    NavigationRail(
                      backgroundColor: const Color(0xFF0A0F1C),
                      selectedIndex: _index,
                      extended: width >= 1100,
                      selectedIconTheme: const IconThemeData(color: VisioTheme.secondary),
                      selectedLabelTextStyle: const TextStyle(
                        color: VisioTheme.secondary,
                        fontWeight: FontWeight.bold,
                      ),
                      onDestinationSelected: (i) => setState(() => _index = i),
                      destinations: const [
                        NavigationRailDestination(
                          icon: Icon(Icons.home_outlined),
                          selectedIcon: Icon(Icons.home_rounded),
                          label: Text('Accueil'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.calendar_today_outlined),
                          selectedIcon: Icon(Icons.calendar_today_rounded),
                          label: Text('Guide TV'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.history_rounded),
                          selectedIcon: Icon(Icons.history_rounded),
                          label: Text('Historique'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.favorite_border_rounded),
                          selectedIcon: Icon(Icons.favorite_rounded),
                          label: Text('Favoris'),
                        ),
                        NavigationRailDestination(
                          icon: Icon(Icons.settings_outlined),
                          selectedIcon: Icon(Icons.settings_rounded),
                          label: Text('Paramètres'),
                        ),
                      ],
                    ),
                    const VerticalDivider(width: 1, color: VisioTheme.border),
                    Expanded(child: body),
                  ],
                )
              : body,
          bottomNavigationBar: useRail
              ? null
              : NavigationBar(
                  height: 66,
                  selectedIndex: _index,
                  onDestinationSelected: (i) => setState(() => _index = i),
                  destinations: const [
                    NavigationDestination(
                      icon: Icon(Icons.home_outlined),
                      selectedIcon: Icon(Icons.home_rounded),
                      label: 'Accueil',
                    ),
                    NavigationDestination(
                      icon: Icon(Icons.calendar_today_outlined),
                      selectedIcon: Icon(Icons.calendar_today_rounded),
                      label: 'Guide TV',
                    ),
                    NavigationDestination(
                      icon: Icon(Icons.history_rounded),
                      selectedIcon: Icon(Icons.history_rounded),
                      label: 'Historique',
                    ),
                    NavigationDestination(
                      icon: Icon(Icons.favorite_border_rounded),
                      selectedIcon: Icon(Icons.favorite_rounded),
                      label: 'Favoris',
                    ),
                    NavigationDestination(
                      icon: Icon(Icons.settings_outlined),
                      selectedIcon: Icon(Icons.settings_rounded),
                      label: 'Paramètres',
                    ),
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
