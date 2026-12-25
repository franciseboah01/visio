import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

class SecureStorageService {
  SecureStorageService({FlutterSecureStorage? storage})
      : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  static const _tokenKey = 'visio_auth_token';
  static const _deviceIdKey = 'visio_device_id';
  static const _apiUrlKey = 'visio_api_base_url';

  Future<String?> getToken() => _storage.read(key: _tokenKey);

  Future<void> saveToken(String token) => _storage.write(key: _tokenKey, value: token);

  Future<void> deleteToken() => _storage.delete(key: _tokenKey);

  Future<String> getOrCreateDeviceId() async {
    final existing = await _storage.read(key: _deviceIdKey);
    if (existing != null && existing.isNotEmpty) {
      return existing;
    }
    final generated = const Uuid().v4();
    await _storage.write(key: _deviceIdKey, value: generated);
    return generated;
  }

  Future<String?> getCustomApiUrl() => _storage.read(key: _apiUrlKey);

  Future<void> saveCustomApiUrl(String? url) async {
    if (url == null || url.trim().isEmpty) {
      await _storage.delete(key: _apiUrlKey);
    } else {
      await _storage.write(key: _apiUrlKey, value: url.trim());
    }
  }
}
