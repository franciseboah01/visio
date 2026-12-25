import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

import '../config/api_config.dart';
import '../storage/secure_storage.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.statusCode, this.code, this.data});

  final String message;
  final int? statusCode;
  final String? code;
  final Map<String, dynamic>? data;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({
    required this.storage,
    this.onUnauthorized,
    this.onSubscriptionRequired,
  }) : dio = Dio(
          BaseOptions(
            baseUrl: ApiConfig.defaultBaseUrl,
            connectTimeout: const Duration(seconds: 12),
            receiveTimeout: const Duration(seconds: 20),
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
          ),
        ) {
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          if (kDebugMode) {
            final customUrl = await storage.getCustomApiUrl();
            options.baseUrl =
                (customUrl != null && customUrl.isNotEmpty) ? customUrl : ApiConfig.defaultBaseUrl;
          } else {
            options.baseUrl = ApiConfig.defaultBaseUrl;
          }

          final token = await storage.getToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }

          final deviceId = await storage.getOrCreateDeviceId();
          options.headers['X-Device-Id'] = deviceId;

          handler.next(options);
        },
        onError: (error, handler) async {
          final status = error.response?.statusCode;
          final data = error.response?.data;
          final code = data is Map<String, dynamic> ? data['code']?.toString() : null;

          if (status == 401) {
            await storage.deleteToken();
            onUnauthorized?.call();
          } else if (status == 403 && code == 'SUBSCRIPTION_REQUIRED') {
            onSubscriptionRequired?.call();
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio dio;
  final SecureStorageService storage;
  void Function()? onUnauthorized;
  void Function()? onSubscriptionRequired;

  ApiException parseError(Object error) {
    if (error is ApiException) return error;

    if (error is DioException) {
      final response = error.response;
      final data = response?.data;
      if (data is Map<String, dynamic>) {
        String message = (data['message'] ?? 'Erreur serveur.').toString();
        if (data['errors'] is Map<String, dynamic>) {
          final errors = data['errors'] as Map<String, dynamic>;
          final firstList = errors.values.first;
          if (firstList is List && firstList.isNotEmpty) {
            message = firstList.first.toString();
          }
        }
        return ApiException(
          message,
          statusCode: response?.statusCode,
          code: data['code']?.toString(),
          data: data,
        );
      }

      if (error.type == DioExceptionType.connectionTimeout ||
          error.type == DioExceptionType.connectionError) {
        return ApiException(
          'Connexion impossible. Vérifiez votre connexion Internet et réessayez.',
          code: 'NETWORK_ERROR',
        );
      }

      return ApiException(
        error.message ?? 'Erreur réseau inconnue.',
        statusCode: response?.statusCode,
      );
    }

    return ApiException(error.toString());
  }
}
