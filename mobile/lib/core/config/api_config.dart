import 'dart:io';

import 'package:flutter/foundation.dart';

class ApiConfig {
  static const String _envBaseUrl = String.fromEnvironment('API_BASE_URL');

  static String get defaultBaseUrl {
    if (_envBaseUrl.isNotEmpty) {
      return _envBaseUrl;
    }

    if (!kIsWeb && Platform.isAndroid) {
      // Adresse standard vers localhost depuis l'émulateur Android ;
      // sur appareil physique ou prod, surchargeable dans Paramètres ou via --dart-define=API_BASE_URL=...
      return 'http://10.0.2.2:8000/api/v1';
    }

    return 'http://127.0.0.1:8000/api/v1';
  }
}
