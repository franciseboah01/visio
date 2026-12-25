import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/platform_detector.dart';
import '../../../core/network/api_client.dart';
import '../../../core/providers.dart';
import '../../../core/storage/secure_storage.dart';
import '../models/auth_models.dart';

enum AuthStatus { loading, unauthenticated, authenticated }

class VisioAnnouncement {
  const VisioAnnouncement({
    required this.enabled,
    required this.title,
    required this.message,
  });

  final bool enabled;
  final String title;
  final String message;

  bool get shouldShow => enabled && (title.isNotEmpty || message.isNotEmpty);

  factory VisioAnnouncement.fromJson(Map<String, dynamic> json) {
    return VisioAnnouncement(
      enabled: json['enabled'] == true,
      title: (json['title'] ?? '').toString(),
      message: (json['message'] ?? '').toString(),
    );
  }
}

class AuthState {
  const AuthState({
    required this.status,
    this.user,
    this.subscription,
    this.maxDevices = 2,
    this.catalogVersion = 1,
    this.announcement,
    this.parentalUnlocked = false,
    this.errorMessage,
  });

  final AuthStatus status;
  final VisioUser? user;
  final VisioSubscription? subscription;
  final int maxDevices;
  final int catalogVersion;
  final VisioAnnouncement? announcement;
  final bool parentalUnlocked;
  final String? errorMessage;

  bool get isAuthenticated => status == AuthStatus.authenticated && user != null;
  bool get canWatch => isAuthenticated && (subscription?.canWatch ?? false);

  AuthState copyWith({
    AuthStatus? status,
    VisioUser? user,
    VisioSubscription? subscription,
    bool clearSubscription = false,
    int? maxDevices,
    int? catalogVersion,
    VisioAnnouncement? announcement,
    bool? parentalUnlocked,
    String? errorMessage,
    bool clearError = false,
  }) {
    return AuthState(
      status: status ?? this.status,
      user: user ?? this.user,
      subscription: clearSubscription ? null : (subscription ?? this.subscription),
      maxDevices: maxDevices ?? this.maxDevices,
      catalogVersion: catalogVersion ?? this.catalogVersion,
      announcement: announcement ?? this.announcement,
      parentalUnlocked: parentalUnlocked ?? this.parentalUnlocked,
      errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
    );
  }
}

class AuthNotifier extends StateNotifier<AuthState> {
  AuthNotifier(this._api, this._storage)
      : super(const AuthState(status: AuthStatus.loading));

  final ApiClient _api;
  final SecureStorageService _storage;

  Future<void> initialize() async {
    final token = await _storage.getToken();
    if (token == null || token.isEmpty) {
      state = const AuthState(status: AuthStatus.unauthenticated);
      return;
    }

    await refreshMe();
  }

  Future<void> refreshMe() async {
    try {
      final response = await _api.dio.get<Map<String, dynamic>>('/me');
      final data = response.data ?? {};
      final user = VisioUser.fromJson(data['user'] as Map<String, dynamic>);
      final subJson = data['subscription'];
      final subscription = subJson is Map<String, dynamic>
          ? VisioSubscription.fromJson(subJson)
          : null;

      final annJson = data['announcement'];
      final announcement = annJson is Map<String, dynamic>
          ? VisioAnnouncement.fromJson(annJson)
          : state.announcement;

      state = state.copyWith(
        status: AuthStatus.authenticated,
        user: user,
        subscription: subscription,
        clearSubscription: subscription == null,
        maxDevices: (data['max_devices'] as num?)?.toInt() ?? state.maxDevices,
        catalogVersion: (data['catalog_version'] as num?)?.toInt() ?? state.catalogVersion,
        announcement: announcement,
        clearError: true,
      );
    } catch (e) {
      final parsed = _api.parseError(e);
      if (parsed.statusCode == 401 || parsed.statusCode == 403) {
        await _storage.deleteToken();
        state = AuthState(
          status: AuthStatus.unauthenticated,
          errorMessage: parsed.message,
        );
      } else {
        state = state.copyWith(
          status: state.user != null ? AuthStatus.authenticated : AuthStatus.unauthenticated,
          errorMessage: parsed.message,
        );
      }
    }
  }

  Future<void> register({
    required String phone,
    required String password,
    required String passwordConfirmation,
    String? name,
  }) async {
    final runtime = await PlatformDetector.detect();
    final deviceId = await _storage.getOrCreateDeviceId();

    try {
      final response = await _api.dio.post<Map<String, dynamic>>(
        '/auth/register',
        data: {
          'name': name?.trim().isNotEmpty == true ? name!.trim() : null,
          'phone': phone.trim(),
          'password': password,
          'password_confirmation': passwordConfirmation,
          'device_id': deviceId,
          'device_name': runtime.deviceName,
          'platform': runtime.platform,
          'app_version': const String.fromEnvironment('APP_VERSION', defaultValue: '1.0.0'),
        },
      );

      final data = response.data ?? {};
      await _storage.saveToken(data['token'].toString());

      final user = VisioUser.fromJson(data['user'] as Map<String, dynamic>);
      final subJson = data['subscription'];
      final subscription = subJson is Map<String, dynamic>
          ? VisioSubscription.fromJson(subJson)
          : null;

      state = AuthState(
        status: AuthStatus.authenticated,
        user: user,
        subscription: subscription,
      );
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  /// Retourne `null` si la connexion réussit, ou un `DeviceLimitConflict` si 2 appareils sont déjà connectés.
  Future<DeviceLimitConflict?> login({
    required String phone,
    required String password,
    int? replaceDeviceId,
  }) async {
    final runtime = await PlatformDetector.detect();
    final deviceId = await _storage.getOrCreateDeviceId();

    try {
      final response = await _api.dio.post<Map<String, dynamic>>(
        '/auth/login',
        data: {
          'phone': phone.trim(),
          'password': password,
          'device_id': deviceId,
          'device_name': runtime.deviceName,
          'platform': runtime.platform,
          'app_version': const String.fromEnvironment('APP_VERSION', defaultValue: '1.0.0'),
          'replace_device_id': ?replaceDeviceId,
        },
      );

      final data = response.data ?? {};
      await _storage.saveToken(data['token'].toString());

      final user = VisioUser.fromJson(data['user'] as Map<String, dynamic>);
      final subJson = data['subscription'];
      final subscription = subJson is Map<String, dynamic>
          ? VisioSubscription.fromJson(subJson)
          : null;

      state = AuthState(
        status: AuthStatus.authenticated,
        user: user,
        subscription: subscription,
      );
      return null;
    } catch (e) {
      final parsed = _api.parseError(e);
      if (parsed.statusCode == 409 && parsed.code == 'DEVICE_LIMIT_REACHED') {
        final rawDevices = (parsed.data?['active_devices'] as List<dynamic>? ?? [])
            .map((d) => VisioDevice.fromJson(d as Map<String, dynamic>))
            .toList();
        return DeviceLimitConflict(
          message: parsed.message,
          maxDevices: (parsed.data?['max_devices'] as num?)?.toInt() ?? 2,
          activeDevices: rawDevices,
        );
      }
      throw parsed;
    }
  }

  Future<void> logout() async {
    try {
      await _api.dio.post('/auth/logout');
    } catch (_) {
      // Ignore network errors on logout
    } finally {
      await _storage.deleteToken();
      state = const AuthState(status: AuthStatus.unauthenticated);
    }
  }

  Future<List<VisioDevice>> fetchDevices() async {
    try {
      final res = await _api.dio.get<Map<String, dynamic>>('/devices');
      final list = res.data?['devices'] as List<dynamic>? ?? [];
      return list.map((e) => VisioDevice.fromJson(e as Map<String, dynamic>)).toList();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<void> revokeDevice(int id) async {
    try {
      await _api.dio.delete('/devices/$id');
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<void> setParentalPin({
    required String pin,
    String? currentPin,
    bool enabled = true,
  }) async {
    try {
      await _api.dio.post('/parental/pin', data: {
        'pin': pin,
        if (currentPin != null && currentPin.isNotEmpty) 'current_pin': currentPin,
        'enabled': enabled,
      });
      await refreshMe();
    } catch (e) {
      throw _api.parseError(e);
    }
  }

  Future<bool> verifyParentalPin(String pin) async {
    try {
      final res = await _api.dio.post<Map<String, dynamic>>(
        '/parental/verify',
        data: {'pin': pin},
      );
      final verified = res.data?['verified'] == true;
      if (verified) {
        state = state.copyWith(parentalUnlocked: true);
      }
      return verified;
    } catch (_) {
      return false;
    }
  }

  void forceUnauthenticated([String? message]) {
    state = AuthState(
      status: AuthStatus.unauthenticated,
      errorMessage: message ?? 'Session expirée ou appareil déconnecté.',
    );
  }

  void lockParental() {
    state = state.copyWith(parentalUnlocked: false);
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  final api = ref.watch(apiClientProvider);
  final storage = ref.watch(secureStorageProvider);
  final notifier = AuthNotifier(api, storage);

  api.onUnauthorized = () => notifier.forceUnauthenticated(
        'Cet appareil a été déconnecté. Veuillez vous reconnecter.',
      );
  api.onSubscriptionRequired = () => notifier.refreshMe();

  notifier.initialize();
  return notifier;
});
