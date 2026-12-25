import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../app/platform_detector.dart';
import 'network/api_client.dart';
import 'storage/secure_storage.dart';

final secureStorageProvider = Provider<SecureStorageService>((ref) {
  return SecureStorageService();
});

final apiClientProvider = Provider<ApiClient>((ref) {
  final storage = ref.watch(secureStorageProvider);
  return ApiClient(storage: storage);
});

final platformInfoProvider = FutureProvider<DeviceRuntimeInfo>((ref) {
  return PlatformDetector.detect();
});
