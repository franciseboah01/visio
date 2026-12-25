import 'dart:io';

import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';

class DeviceRuntimeInfo {
  const DeviceRuntimeInfo({
    required this.platform,
    required this.deviceName,
    required this.isTv,
    required this.isDesktop,
  });

  /// Valeur attendue par l'API Laravel : android_mobile, android_tv, windows, ios, other
  final String platform;
  final String deviceName;
  final bool isTv;
  final bool isDesktop;
}

class PlatformDetector {
  static DeviceRuntimeInfo? _cached;

  static Future<DeviceRuntimeInfo> detect() async {
    if (_cached != null) return _cached!;

    if (kIsWeb) {
      _cached = const DeviceRuntimeInfo(
        platform: 'other',
        deviceName: 'Navigateur Web',
        isTv: false,
        isDesktop: true,
      );
      return _cached!;
    }

    final plugin = DeviceInfoPlugin();

    if (Platform.isAndroid) {
      try {
        final info = await plugin.androidInfo;
        final isTv = info.systemFeatures.contains('android.software.leanback');
        final brand = info.brand.isNotEmpty ? info.brand : 'Android';
        final model = info.model.isNotEmpty ? info.model : (isTv ? 'TV' : 'Mobile');
        _cached = DeviceRuntimeInfo(
          platform: isTv ? 'android_tv' : 'android_mobile',
          deviceName: '$brand $model',
          isTv: isTv,
          isDesktop: false,
        );
        return _cached!;
      } catch (_) {
        _cached = const DeviceRuntimeInfo(
          platform: 'android_mobile',
          deviceName: 'Android',
          isTv: false,
          isDesktop: false,
        );
        return _cached!;
      }
    }

    if (Platform.isWindows) {
      try {
        final info = await plugin.windowsInfo;
        _cached = DeviceRuntimeInfo(
          platform: 'windows',
          deviceName: info.computerName.isNotEmpty ? 'PC ${info.computerName}' : 'PC Windows',
          isTv: false,
          isDesktop: true,
        );
        return _cached!;
      } catch (_) {
        _cached = const DeviceRuntimeInfo(
          platform: 'windows',
          deviceName: 'PC Windows',
          isTv: false,
          isDesktop: true,
        );
        return _cached!;
      }
    }

    if (Platform.isIOS) {
      _cached = const DeviceRuntimeInfo(
        platform: 'ios',
        deviceName: 'iPhone / iPad',
        isTv: false,
        isDesktop: false,
      );
      return _cached!;
    }

    _cached = const DeviceRuntimeInfo(
      platform: 'other',
      deviceName: 'Visio Client',
      isTv: false,
      isDesktop: true,
    );
    return _cached!;
  }
}
