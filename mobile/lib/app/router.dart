import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../features/auth/presentation/login_screen.dart';
import '../features/auth/presentation/register_screen.dart';
import '../features/auth/providers/auth_provider.dart';
import '../features/channels/presentation/home_shell_screen.dart';
import '../features/subscription/presentation/subscription_screen.dart';

/// Notifie GoRouter uniquement quand le statut d'auth ou le droit de lecture change,
/// sans JAMAIS recréer l'instance GoRouter (préserve la pile de navigation et PlayerScreen).
class _RouterRefreshNotifier extends ChangeNotifier {
  void refresh() => notifyListeners();
}

final routerProvider = Provider<GoRouter>((ref) {
  final refreshNotifier = _RouterRefreshNotifier();

  ref.listen<AuthState>(authProvider, (previous, next) {
    final statusChanged = previous?.status != next.status;
    final canWatchChanged = previous?.canWatch != next.canWatch;
    if (statusChanged || canWatchChanged) {
      refreshNotifier.refresh();
    }
  });

  final router = GoRouter(
    initialLocation: '/',
    refreshListenable: refreshNotifier,
    redirect: (context, state) {
      final authState = ref.read(authProvider);
      final path = state.matchedLocation;
      final isAuthRoute = path == '/login' || path == '/register';

      if (authState.status == AuthStatus.loading) {
        return path == '/splash' ? null : '/splash';
      }

      if (!authState.isAuthenticated) {
        return isAuthRoute ? null : '/login';
      }

      // Connecté : si abonnement expiré/inactif, rediriger vers /subscription
      if (!authState.canWatch) {
        return path == '/subscription' ? null : '/subscription';
      }

      if (isAuthRoute || path == '/splash') {
        return '/';
      }

      return null;
    },
    routes: [
      GoRoute(
        path: '/splash',
        builder: (_, _) => const Scaffold(
          body: Center(child: CircularProgressIndicator()),
        ),
      ),
      GoRoute(
        path: '/login',
        builder: (_, _) => const LoginScreen(),
      ),
      GoRoute(
        path: '/register',
        builder: (_, _) => const RegisterScreen(),
      ),
      GoRoute(
        path: '/',
        builder: (_, _) => const HomeShellScreen(),
      ),
      GoRoute(
        path: '/subscription',
        builder: (_, _) => const SubscriptionScreen(),
      ),
    ],
  );

  ref.onDispose(() {
    refreshNotifier.dispose();
    router.dispose();
  });

  return router;
});
