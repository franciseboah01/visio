import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:media_kit/media_kit.dart';
import 'package:media_kit_video/media_kit_video.dart';

import '../../../app/theme.dart';
import '../../channels/models/channel_models.dart';
import '../../channels/providers/channels_provider.dart';
import 'live_channel_drawer.dart';

class PlayerScreen extends ConsumerStatefulWidget {
  const PlayerScreen({
    super.key,
    required this.channels,
    required this.initialIndex,
  });

  final List<TvChannel> channels;
  final int initialIndex;

  @override
  ConsumerState<PlayerScreen> createState() => _PlayerScreenState();
}

class _PlayerScreenState extends ConsumerState<PlayerScreen> {
  static const int _maxAutoReconnects = 5;

  late final Player _player;
  late final VideoController _videoController;
  late final FocusNode _keyboardFocusNode;
  late List<TvChannel> _playlist;
  late int _currentIndex;
  late bool _isFavorite;

  StreamSubscription<String>? _errorSub;
  StreamSubscription<bool>? _bufferingSub;
  StreamSubscription<bool>? _completedSub;
  Timer? _hideTimer;
  Timer? _stallWatchdogTimer;
  Timer? _reconnectTimer;

  bool _loadingStream = true;
  bool _isBuffering = false;
  bool _isReconnecting = false;
  bool _showOverlay = true;
  bool _showChannelDrawer = false;
  bool _isFullscreen = false;
  bool _muted = false;
  double _volume = 100.0;
  double _lastNonZeroVolume = 100.0;
  int _reconnectAttempts = 0;
  String? _error;
  List<EpgSlot> _epg = const [];

  TvChannel get _currentChannel => _playlist[_currentIndex];

  @override
  void initState() {
    super.initState();
    _playlist = List<TvChannel>.from(widget.channels);
    _currentIndex = widget.initialIndex;
    _isFavorite = _currentChannel.isFavorite;
    _keyboardFocusNode = FocusNode();

    _player = Player(
      configuration: const PlayerConfiguration(
        bufferSize: 32 * 1024 * 1024,
      ),
    );
    _configureAntiStutterBuffer();
    _videoController = VideoController(_player);
    _attachPlayerListeners();
    _loadChannel();
  }

  void _configureAntiStutterBuffer() {
    if (kIsWeb) return;
    final dynamic platform = _player.platform;
    if (platform == null) return;
    try {
      platform.setProperty('cache', 'yes');
      platform.setProperty('cache-secs', '30');
      platform.setProperty('demuxer-readahead-secs', '30');
      platform.setProperty('demuxer-max-bytes', '33554432');
      platform.setProperty('demuxer-max-back-bytes', '16777216');
      platform.setProperty('network-timeout', '12');
    } catch (_) {}
  }

  void _attachPlayerListeners() {
    _bufferingSub = _player.stream.buffering.listen((buffering) {
      if (!mounted) return;
      setState(() => _isBuffering = buffering);

      if (buffering) {
        _stallWatchdogTimer?.cancel();
        _stallWatchdogTimer = Timer(const Duration(seconds: 12), () {
          if (mounted && _isBuffering && !_loadingStream) {
            _scheduleAutoReconnect();
          }
        });
      } else {
        _stallWatchdogTimer?.cancel();
        if (_reconnectAttempts > 0 || _isReconnecting) {
          setState(() {
            _reconnectAttempts = 0;
            _isReconnecting = false;
          });
        }
      }
    });

    _completedSub = _player.stream.completed.listen((completed) {
      if (completed && mounted && !_loadingStream) {
        _scheduleAutoReconnect();
      }
    });

    _errorSub = _player.stream.error.listen((err) {
      if (err.isNotEmpty && mounted && !_loadingStream) {
        _scheduleAutoReconnect();
      }
    });
  }

  void _scheduleAutoReconnect() {
    if (!mounted) return;
    if (_reconnectAttempts >= _maxAutoReconnects) {
      setState(() {
        _isReconnecting = false;
        _error = 'Cette chaîne est momentanément indisponible.';
      });
      return;
    }

    _reconnectAttempts++;
    final delaySec = (_reconnectAttempts * 2).clamp(2, 8);
    setState(() => _isReconnecting = true);

    _reconnectTimer?.cancel();
    _reconnectTimer = Timer(Duration(seconds: delaySec), () {
      if (mounted) _loadChannel(isAutoReconnect: true);
    });
  }

  @override
  void dispose() {
    if (_isFullscreen) {
      _exitFullscreenSystemUi();
    }
    _hideTimer?.cancel();
    _stallWatchdogTimer?.cancel();
    _reconnectTimer?.cancel();
    _errorSub?.cancel();
    _bufferingSub?.cancel();
    _completedSub?.cancel();
    _keyboardFocusNode.dispose();
    _player.dispose();
    super.dispose();
  }

  Future<void> _toggleFullscreen() async {
    final next = !_isFullscreen;
    setState(() => _isFullscreen = next);

    if (next) {
      await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
      if (!kIsWeb) {
        await SystemChrome.setPreferredOrientations([
          DeviceOrientation.landscapeLeft,
          DeviceOrientation.landscapeRight,
        ]);
      } else {
        try {
          await defaultEnterNativeFullscreen();
        } catch (_) {}
      }
    } else {
      await _exitFullscreenSystemUi();
      if (kIsWeb) {
        try {
          await defaultExitNativeFullscreen();
        } catch (_) {}
      }
    }
    _scheduleOverlayHide();
  }

  Future<void> _exitFullscreenSystemUi() async {
    await SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    if (!kIsWeb) {
      await SystemChrome.setPreferredOrientations([
        DeviceOrientation.portraitUp,
        DeviceOrientation.portraitDown,
        DeviceOrientation.landscapeLeft,
        DeviceOrientation.landscapeRight,
      ]);
    }
  }

  Future<void> _loadChannel({bool isAutoReconnect = false}) async {
    _stallWatchdogTimer?.cancel();
    _reconnectTimer?.cancel();

    setState(() {
      _loadingStream = !isAutoReconnect;
      _error = null;
      if (!isAutoReconnect) {
        _epg = const [];
        _reconnectAttempts = 0;
        _isReconnecting = false;
        _showOverlay = true;
      }
    });
    if (!isAutoReconnect) _scheduleOverlayHide();

    try {
      final repo = ref.read(channelRepositoryProvider);
      final stream = await repo.fetchStream(
        _currentChannel.id,
        useCache: !isAutoReconnect,
      );

      await _player.open(
        Media(stream.streamUrl, httpHeaders: stream.headers),
        play: true,
      );

      if (mounted) setState(() => _loadingStream = false);

      if (!isAutoReconnect) {
        repo.fetchEpg(_currentChannel.id).then((programs) {
          if (mounted) setState(() => _epg = programs);
        }).catchError((_) {});

        _preloadAdjacentChannels(repo);
        ref.invalidate(historyProvider);
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _loadingStream = false;
          _isReconnecting = false;
          _error = e.toString();
        });
      }
    }
  }

  void _preloadAdjacentChannels(ChannelRepository repo) {
    final len = _playlist.length;
    if (len <= 1) return;
    final nextIndex = (_currentIndex + 1) % len;
    final prevIndex = (_currentIndex - 1 + len) % len;
    repo.preloadStream(_playlist[nextIndex].id);
    if (prevIndex != nextIndex) repo.preloadStream(_playlist[prevIndex].id);
  }

  void _zap(int delta) {
    if (_playlist.length <= 1) return;
    setState(() {
      _currentIndex = (_currentIndex + delta) % _playlist.length;
      if (_currentIndex < 0) _currentIndex += _playlist.length;
      _isFavorite = _currentChannel.isFavorite;
    });
    _loadChannel();
  }

  void _selectFromDrawer(List<TvChannel> list, int index) {
    setState(() {
      _playlist = List<TvChannel>.from(list);
      _currentIndex = index;
      _isFavorite = _currentChannel.isFavorite;
      _showChannelDrawer = false;
    });
    _loadChannel();
  }

  void _openChannelDrawer() {
    _hideTimer?.cancel();
    setState(() {
      _showChannelDrawer = true;
      _showOverlay = false;
    });
  }

  void _closeChannelDrawer() {
    setState(() {
      _showChannelDrawer = false;
      _showOverlay = true;
    });
    _scheduleOverlayHide();
  }

  Future<void> _toggleFavorite() async {
    final previous = _isFavorite;
    setState(() => _isFavorite = !previous);
    try {
      await ref.read(channelRepositoryProvider).toggleFavorite(_currentChannel.id, previous);
      ref.invalidate(favoritesProvider);
      ref.invalidate(channelsProvider);
    } catch (_) {
      if (mounted) setState(() => _isFavorite = previous);
    }
  }

  void _toggleOverlay() {
    if (_showChannelDrawer) {
      _closeChannelDrawer();
      return;
    }
    setState(() => _showOverlay = !_showOverlay);
    if (_showOverlay) _scheduleOverlayHide();
  }

  void _scheduleOverlayHide() {
    _hideTimer?.cancel();
    _hideTimer = Timer(const Duration(seconds: 5), () {
      if (mounted && _error == null && !_loadingStream && !_showChannelDrawer) {
        setState(() => _showOverlay = false);
      }
    });
  }

  void _toggleMute() {
    setState(() {
      if (_muted || _volume == 0) {
        _muted = false;
        _volume = _lastNonZeroVolume > 0 ? _lastNonZeroVolume : 100.0;
      } else {
        _lastNonZeroVolume = _volume;
        _muted = true;
        _volume = 0.0;
      }
    });
    _player.setVolume(_volume);
    _scheduleOverlayHide();
  }

  void _setVolume(double value) {
    setState(() {
      _volume = value.clamp(0.0, 100.0);
      _muted = _volume == 0;
      if (_volume > 0) _lastNonZeroVolume = _volume;
    });
    _player.setVolume(_volume);
    _scheduleOverlayHide();
  }

  IconData get _volumeIcon {
    if (_muted || _volume == 0) return Icons.volume_off;
    if (_volume < 50) return Icons.volume_down;
    return Icons.volume_up;
  }

  void _showEpgSheet() {
    final fmt = DateFormat('HH:mm');
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: VisioTheme.surface,
      builder: (ctx) => Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Guide TV — ${_currentChannel.displayName}',
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 12),
            if (_epg.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 20),
                child: Text(
                  'Aucun programme EPG disponible pour cette chaîne.',
                  style: TextStyle(color: Colors.white60),
                ),
              )
            else
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  itemCount: _epg.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (_, i) {
                    final item = _epg[i];
                    final range = (item.startsAt != null && item.endsAt != null)
                        ? '${fmt.format(item.startsAt!.toLocal())} - ${fmt.format(item.endsAt!.toLocal())}'
                        : '';
                    return ListTile(
                      dense: true,
                      leading: item.isLive
                          ? const Chip(label: Text('LIVE'), backgroundColor: VisioTheme.danger)
                          : Text(range, style: const TextStyle(color: VisioTheme.secondary)),
                      title: Text(item.title, style: const TextStyle(fontWeight: FontWeight.w600)),
                      subtitle: item.description != null ? Text(item.description!, maxLines: 2) : null,
                    );
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// Construit la liste centrée autour de la chaîne en cours pour le Zapping Rapide
  List<int> _nearbyIndices() {
    final total = _playlist.length;
    if (total == 0) return const [];
    final start = (_currentIndex - 2).clamp(0, total - 1);
    final end = (start + 12).clamp(0, total);
    return List.generate(end - start, (i) => start + i);
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    final isPortraitMobile = !_isFullscreen && size.height > size.width && size.width < 700;

    return KeyboardListener(
      focusNode: _keyboardFocusNode,
      autofocus: true,
      onKeyEvent: (event) {
        if (event is! KeyDownEvent) return;
        final key = event.logicalKey;

        if (_showChannelDrawer) {
          if (key == LogicalKeyboardKey.escape) _closeChannelDrawer();
          return;
        }

        if (key == LogicalKeyboardKey.arrowUp || key == LogicalKeyboardKey.channelUp) {
          _zap(1);
        } else if (key == LogicalKeyboardKey.arrowDown || key == LogicalKeyboardKey.channelDown) {
          _zap(-1);
        } else if (key == LogicalKeyboardKey.arrowLeft || key == LogicalKeyboardKey.keyL) {
          _openChannelDrawer();
        } else if (key == LogicalKeyboardKey.space) {
          _player.playOrPause();
          _scheduleOverlayHide();
        } else if (key == LogicalKeyboardKey.keyM) {
          _toggleMute();
        } else if (key == LogicalKeyboardKey.keyF) {
          _toggleFullscreen();
        } else if (key == LogicalKeyboardKey.escape) {
          if (_isFullscreen) {
            _toggleFullscreen();
          } else {
            Navigator.of(context).pop();
          }
        } else if (key == LogicalKeyboardKey.select || key == LogicalKeyboardKey.enter) {
          _toggleOverlay();
        }
      },
      child: Scaffold(
        backgroundColor: isPortraitMobile ? VisioTheme.background : Colors.black,
        body: Stack(
          fit: StackFit.expand,
          children: [
            if (isPortraitMobile)
              _buildPortraitLayout()
            else
              _buildFullscreenLayout(),

            // Tiroir latéral Chaînes & Catégories centré sur le live
            if (_showChannelDrawer)
              LiveChannelDrawer(
                currentChannelId: _currentChannel.id,
                onSelectChannel: _selectFromDrawer,
                onClose: _closeChannelDrawer,
              ),
          ],
        ),
      ),
    );
  }

  /// Mise en page Portrait inspirée de la maquette « LECTEUR DIRECT » :
  /// vidéo 16:9 en haut, barre de contrôles 2 lignes, carte « En cours », puis « Zapping Rapide »
  Widget _buildPortraitLayout() {
    final nearby = _nearbyIndices();
    final currentProgram = _epg.where((e) => e.isLive).firstOrNull ?? _currentChannel.currentProgram;

    return SafeArea(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Zone vidéo 16:9
          AspectRatio(
            aspectRatio: 16 / 9,
            child: Container(
              color: Colors.black,
              child: GestureDetector(
                onTap: _toggleOverlay,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    Video(controller: _videoController, controls: NoVideoControls),
                    if ((_loadingStream || _isBuffering || _isReconnecting) && _error == null)
                      const Center(
                        child: SizedBox(
                          width: 38,
                          height: 38,
                          child: CircularProgressIndicator(strokeWidth: 3, color: VisioTheme.secondary),
                        ),
                      ),
                    if (_error != null) _buildErrorOverlay(),
                    if (_showOverlay)
                      Positioned(
                        top: 0,
                        left: 0,
                        right: 0,
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
                          decoration: BoxDecoration(
                            gradient: LinearGradient(
                              begin: Alignment.topCenter,
                              end: Alignment.bottomCenter,
                              colors: [Colors.black.withValues(alpha: 0.78), Colors.transparent],
                            ),
                          ),
                          child: Row(
                            children: [
                              IconButton(
                                icon: const Icon(Icons.arrow_back, color: Colors.white),
                                onPressed: () => Navigator.of(context).pop(),
                              ),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Flexible(
                                          child: Text(
                                            _currentChannel.channelNumber != null
                                                ? '${_currentChannel.channelNumber} · ${_currentChannel.displayName}'
                                                : _currentChannel.displayName,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(
                                              fontWeight: FontWeight.bold,
                                              fontSize: 15,
                                            ),
                                          ),
                                        ),
                                        const SizedBox(width: 6),
                                        const Text(
                                          '- LIVE',
                                          style: TextStyle(
                                            color: VisioTheme.danger,
                                            fontWeight: FontWeight.bold,
                                            fontSize: 12,
                                          ),
                                        ),
                                      ],
                                    ),
                                    if (_currentChannel.quality != null)
                                      Text(
                                        _currentChannel.quality!.toUpperCase(),
                                        style: const TextStyle(color: Colors.white70, fontSize: 11),
                                      ),
                                  ],
                                ),
                              ),
                              IconButton(
                                tooltip: _isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris',
                                icon: Icon(
                                  _isFavorite ? Icons.star_rounded : Icons.star_border_rounded,
                                  color: _isFavorite ? VisioTheme.warning : Colors.white,
                                ),
                                onPressed: _toggleFavorite,
                              ),
                              IconButton(
                                tooltip: 'Chaînes & Catégories',
                                icon: const Icon(Icons.more_horiz_rounded, color: Colors.white),
                                onPressed: _openChannelDrawer,
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),

          // Barre de contrôles 2 lignes sous la vidéo (fidèle à la maquette)
          Container(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
            color: const Color(0xFF0C1220),
            child: Column(
              children: [
                Row(
                  children: [
                    StreamBuilder<bool>(
                      stream: _player.stream.playing,
                      initialData: _player.state.playing,
                      builder: (_, snapshot) {
                        final playing = snapshot.data ?? true;
                        return IconButton(
                          visualDensity: VisualDensity.compact,
                          icon: Icon(playing ? Icons.pause_rounded : Icons.play_arrow_rounded),
                          onPressed: () => _player.playOrPause(),
                        );
                      },
                    ),
                    const Text(
                      '● LIVE',
                      style: TextStyle(
                        color: VisioTheme.danger,
                        fontWeight: FontWeight.bold,
                        fontSize: 11.5,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(4),
                        child: const LinearProgressIndicator(
                          value: 0.72,
                          minHeight: 4,
                          backgroundColor: Colors.white12,
                          valueColor: AlwaysStoppedAnimation(VisioTheme.secondary),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      tooltip: 'Plein écran',
                      icon: const Icon(Icons.fullscreen_rounded, color: Colors.white),
                      onPressed: _toggleFullscreen,
                    ),
                  ],
                ),
                Row(
                  children: [
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      icon: Icon(_volumeIcon, size: 20, color: Colors.white70),
                      onPressed: _toggleMute,
                    ),
                    SizedBox(
                      width: 110,
                      child: _buildVolumeSlider(),
                    ),
                    const Spacer(),
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      tooltip: 'Chaînes & Catégories',
                      icon: const Icon(Icons.list_rounded, size: 22, color: Colors.white70),
                      onPressed: _openChannelDrawer,
                    ),
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      tooltip: 'Guide TV (EPG)',
                      icon: const Icon(Icons.calendar_today_rounded, size: 19, color: Colors.white70),
                      onPressed: _showEpgSheet,
                    ),
                    if (_currentChannel.quality != null)
                      Container(
                        margin: const EdgeInsets.only(left: 4),
                        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                        decoration: BoxDecoration(
                          color: VisioTheme.surfaceHighlight,
                          borderRadius: BorderRadius.circular(6),
                          border: Border.all(color: VisioTheme.border),
                        ),
                        child: Text(
                          _currentChannel.quality!.toUpperCase(),
                          style: const TextStyle(
                            fontSize: 10.5,
                            fontWeight: FontWeight.bold,
                            color: VisioTheme.secondary,
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),

          // Contenu sous les contrôles : Carte "En cours" + "Zapping Rapide"
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Carte "En cours"
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: VisioTheme.surface,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: VisioTheme.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        currentProgram != null
                            ? 'En cours : ${currentProgram.title}'
                            : 'En direct : ${_currentChannel.displayName}',
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        currentProgram?.description ??
                            'Diffusion en direct sur ${_currentChannel.displayName}'
                                '${_currentChannel.categoryName != null ? ' · ${_currentChannel.categoryName}' : ''}.',
                        style: const TextStyle(color: Colors.white70, fontSize: 13, height: 1.4),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          if (_currentChannel.country != null)
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: VisioTheme.surfaceHighlight,
                                borderRadius: BorderRadius.circular(6),
                              ),
                              child: Text(
                                _currentChannel.country!,
                                style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                              ),
                            ),
                          const Spacer(),
                          TextButton.icon(
                            onPressed: () => _zap(-1),
                            icon: const Icon(Icons.skip_previous, size: 18),
                            label: const Text('Préc.'),
                          ),
                          TextButton.icon(
                            onPressed: () => _zap(1),
                            icon: const Icon(Icons.skip_next, size: 18),
                            label: const Text('Suiv.'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),

                const SizedBox(height: 18),

                // Section "Zapping Rapide / Chaînes Similaires"
                Row(
                  children: [
                    const Text(
                      'Zapping Rapide / Chaînes',
                      style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.bold),
                    ),
                    const Spacer(),
                    TextButton(
                      onPressed: _openChannelDrawer,
                      child: const Text('Tout voir'),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                SizedBox(
                  height: 118,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: nearby.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 10),
                    itemBuilder: (_, i) {
                      final idx = nearby[i];
                      final ch = _playlist[idx];
                      final isCurrent = idx == _currentIndex;

                      return InkWell(
                        borderRadius: BorderRadius.circular(12),
                        onTap: () {
                          setState(() {
                            _currentIndex = idx;
                            _isFavorite = ch.isFavorite;
                          });
                          _loadChannel();
                        },
                        child: Container(
                          width: 106,
                          padding: const EdgeInsets.all(8),
                          decoration: BoxDecoration(
                            color: isCurrent ? VisioTheme.surfaceHighlight : VisioTheme.surface,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(
                              color: isCurrent ? VisioTheme.secondary : VisioTheme.border,
                              width: isCurrent ? 1.8 : 1,
                            ),
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              if (ch.channelNumber != null)
                                Align(
                                  alignment: Alignment.topLeft,
                                  child: Text(
                                    '#${ch.channelNumber}',
                                    style: const TextStyle(
                                      fontSize: 10,
                                      fontWeight: FontWeight.bold,
                                      color: VisioTheme.secondary,
                                    ),
                                  ),
                                ),
                              Expanded(
                                child: Center(
                                  child: ch.logo != null && ch.logo!.isNotEmpty
                                      ? CachedNetworkImage(
                                          imageUrl: ch.logo!,
                                          width: 42,
                                          height: 36,
                                          fit: BoxFit.contain,
                                          errorWidget: (_, _, _) =>
                                              const Icon(Icons.tv, color: Colors.white54),
                                        )
                                      : const Icon(Icons.tv, color: VisioTheme.secondary),
                                ),
                              ),
                              Text(
                                ch.displayName,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600),
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Mise en page Plein écran (Paysage Mobile / Android TV / Desktop)
  Widget _buildFullscreenLayout() {
    return GestureDetector(
      onTap: _toggleOverlay,
      child: Stack(
        fit: StackFit.expand,
        children: [
          Video(controller: _videoController, controls: NoVideoControls),
          if ((_loadingStream || _isBuffering || _isReconnecting) && _error == null)
            const Center(
              child: SizedBox(
                width: 44,
                height: 44,
                child: CircularProgressIndicator(strokeWidth: 3.5, color: VisioTheme.secondary),
              ),
            ),
          if (_error != null) _buildErrorOverlay(),
          if (_showOverlay && !_showChannelDrawer)
            Positioned.fill(
              child: Container(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [
                      Colors.black.withValues(alpha: 0.78),
                      Colors.transparent,
                      Colors.black.withValues(alpha: 0.86),
                    ],
                  ),
                ),
                child: SafeArea(
                  child: Column(
                    children: [
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                        child: Row(
                          children: [
                            IconButton(
                              tooltip: 'Retour',
                              icon: const Icon(Icons.arrow_back, color: Colors.white),
                              onPressed: () {
                                if (_isFullscreen) {
                                  _toggleFullscreen();
                                } else {
                                  Navigator.of(context).pop();
                                }
                              },
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: VisioTheme.danger,
                                borderRadius: BorderRadius.circular(6),
                              ),
                              child: const Text(
                                '● LIVE',
                                style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    _currentChannel.channelNumber != null
                                        ? '${_currentChannel.channelNumber} · ${_currentChannel.displayName}'
                                        : _currentChannel.displayName,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 19, fontWeight: FontWeight.bold),
                                  ),
                                  Text(
                                    _currentChannel.currentProgram?.title ??
                                        _currentChannel.categoryName ??
                                        'Diffusion en direct',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(color: VisioTheme.secondary, fontSize: 12),
                                  ),
                                ],
                              ),
                            ),
                            IconButton(
                              tooltip: _isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris',
                              icon: Icon(
                                _isFavorite ? Icons.star_rounded : Icons.star_border_rounded,
                                color: _isFavorite ? VisioTheme.warning : Colors.white,
                              ),
                              onPressed: _toggleFavorite,
                            ),
                            IconButton(
                              tooltip: 'Guide TV (EPG)',
                              icon: const Icon(Icons.calendar_today, color: Colors.white),
                              onPressed: _showEpgSheet,
                            ),
                            IconButton(
                              tooltip: _muted ? 'Activer le son' : 'Muet',
                              icon: Icon(_volumeIcon, color: Colors.white),
                              onPressed: _toggleMute,
                            ),
                            SizedBox(
                              width: MediaQuery.sizeOf(context).width < 520 ? 78 : 115,
                              child: _buildVolumeSlider(),
                            ),
                            IconButton(
                              tooltip: 'Chaînes & Catégories (L / ←)',
                              icon: const Icon(Icons.more_horiz_rounded, color: Colors.white, size: 28),
                              onPressed: _openChannelDrawer,
                            ),
                          ],
                        ),
                      ),
                      const Spacer(),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
                        child: Row(
                          children: [
                            OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: Colors.white,
                                side: BorderSide(color: Colors.white.withValues(alpha: 0.3)),
                                backgroundColor: Colors.black.withValues(alpha: 0.45),
                              ),
                              onPressed: _openChannelDrawer,
                              icon: const Icon(Icons.list_rounded, size: 20),
                              label: const Text('Chaînes'),
                            ),
                            const Spacer(),
                            IconButton.filledTonal(
                              tooltip: 'Chaîne précédente (Bas)',
                              icon: const Icon(Icons.skip_previous),
                              onPressed: () => _zap(-1),
                            ),
                            const SizedBox(width: 14),
                            StreamBuilder<bool>(
                              stream: _player.stream.playing,
                              initialData: _player.state.playing,
                              builder: (_, snapshot) {
                                final playing = snapshot.data ?? true;
                                return IconButton.filled(
                                  tooltip: 'Lecture / Pause (Espace)',
                                  icon: Icon(playing ? Icons.pause : Icons.play_arrow),
                                  onPressed: () {
                                    _player.playOrPause();
                                    _scheduleOverlayHide();
                                  },
                                );
                              },
                            ),
                            const SizedBox(width: 14),
                            IconButton.filledTonal(
                              tooltip: 'Chaîne suivante (Haut)',
                              icon: const Icon(Icons.skip_next),
                              onPressed: () => _zap(1),
                            ),
                            const Spacer(),
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                if (_currentChannel.quality != null)
                                  Container(
                                    margin: const EdgeInsets.only(right: 6),
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withValues(alpha: 0.14),
                                      borderRadius: BorderRadius.circular(6),
                                    ),
                                    child: Text(
                                      _currentChannel.quality!.toUpperCase(),
                                      style: const TextStyle(
                                        fontSize: 11,
                                        fontWeight: FontWeight.bold,
                                        color: VisioTheme.secondary,
                                      ),
                                    ),
                                  ),
                                IconButton(
                                  tooltip: _isFullscreen ? 'Quitter plein écran (F)' : 'Plein écran (F)',
                                  icon: Icon(
                                    _isFullscreen ? Icons.fullscreen_exit : Icons.fullscreen,
                                    color: Colors.white,
                                    size: 26,
                                  ),
                                  onPressed: _toggleFullscreen,
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildVolumeSlider() {
    return SliderTheme(
      data: SliderTheme.of(context).copyWith(
        trackHeight: 3,
        thumbShape: const RoundSliderThumbShape(enabledThumbRadius: 6),
        overlayShape: const RoundSliderOverlayShape(overlayRadius: 12),
        activeTrackColor: VisioTheme.secondary,
        inactiveTrackColor: Colors.white24,
        thumbColor: Colors.white,
      ),
      child: Slider(
        value: _volume,
        min: 0,
        max: 100,
        onChanged: _setVolume,
      ),
    );
  }

  Widget _buildErrorOverlay() {
    return Center(
      child: Container(
        padding: const EdgeInsets.all(20),
        margin: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          color: VisioTheme.surface.withValues(alpha: 0.94),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: VisioTheme.border),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.error_outline, size: 42, color: VisioTheme.danger),
            const SizedBox(height: 8),
            Text(_error ?? '', textAlign: TextAlign.center),
            const SizedBox(height: 14),
            Wrap(
              spacing: 10,
              runSpacing: 10,
              alignment: WrapAlignment.center,
              children: [
                ElevatedButton.icon(
                  onPressed: () => _loadChannel(),
                  icon: const Icon(Icons.refresh),
                  label: const Text('Réessayer'),
                ),
                OutlinedButton.icon(
                  onPressed: _openChannelDrawer,
                  icon: const Icon(Icons.list_rounded),
                  label: const Text('Choisir une chaîne'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
